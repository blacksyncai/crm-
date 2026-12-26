<?php

namespace Webkul\Workspace\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;
use Webkul\Contact\Models\PersonProxy;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Platform\Gmail;
use Webkul\Workspace\Repositories\MailLinkRepository;

class Mailboxes
{
    public function __construct(protected Connections $settings, protected EmailRepository $emails, protected MailLinkRepository $links) {}

    /**
     * A Gmail API client that refreshes an expired token once and retries
     * rate limits and Google's temporary errors before giving up.
     */
    public function google(Connection $account, int $timeout = 25): PendingRequest
    {
        $refreshed = false;

        return Http::withToken($this->token($account))->timeout($timeout)->withOptions(['allow_redirects' => false])
            ->retry(4, fn (int $attempt) => min(8000, 500 * 2 ** $attempt), function (Throwable $exception, PendingRequest $request) use ($account, &$refreshed) {
                if ($exception instanceof ConnectionException) {
                    return true;
                }
                $status = $exception instanceof RequestException ? $exception->response->status() : 0;
                if ($status === 401 && ! $refreshed) {
                    $refreshed = true;
                    try {
                        $request->withToken($this->token($account, true));
                    } catch (Throwable) {
                        return false; // The refresh token is revoked: report Google's 401.
                    }

                    return true;
                }

                return in_array($status, [429, 500, 502, 503, 504], true) || ($status === 403 && str_contains($exception->response->body(), 'ateLimitExceeded'));
            }, throw: false);
    }

    public function token(Connection $account, bool $refresh = false): string
    {
        $credentials = $account->credentials;
        if (isset($credentials['nango'])) {
            return app(\Webkul\Workspace\Platform\Nango::class)->token($credentials['nango'], $refresh);
        }
        if (! $refresh && ($credentials['expires_at'] ?? 0) > time() + 60) {
            return $credentials['access_token'];
        }
        $client = $this->settings->settings($account->provider);
        $response = Http::asForm()->timeout(25)->post($account->provider === 'google' ? 'https://oauth2.googleapis.com/token' : 'https://login.microsoftonline.com/common/oauth2/v2.0/token', [
            'client_id' => $client['client_id'] ?? '', 'client_secret' => $client['client_secret'] ?? '',
            'grant_type' => 'refresh_token', 'refresh_token' => $credentials['refresh_token'] ?? '',
        ]);
        if (! $response->successful() || ! $response->json('access_token')) {
            throw ValidationException::withMessages(['mailbox' => 'Mailbox access expired. Reconnect this account.']);
        }
        $account->credentials = array_merge($credentials, $response->json(), ['expires_at' => time() + (int) $response->json('expires_in', 3600)]);
        $account->save();

        return $account->credentials['access_token'];
    }

    /** Google's short error reason, never the response body. */
    public function googleReason(Response $response): string
    {
        return (string) ($response->json('error.errors.0.reason') ?? $response->json('error.status') ?? $response->json('error') ?? 'unknown');
    }

    public function send(Connection $account, string $to, array $cc, string $subject, string $body): string
    {
        $token = $this->token($account);
        if ($account->provider === 'google') {
            $subject = mb_encode_mimeheader(str_replace(["\r", "\n"], '', $subject), 'UTF-8');
            $raw = 'From: '.$account->address."\r\nTo: ".$to."\r\n".($cc ? 'Cc: '.implode(', ', $cc)."\r\n" : '').'Subject: '.$subject."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n".$body;
            $response = Http::withToken($token)->timeout(30)->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', ['raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=')]);
            if (! $response->successful()) {
                throw ValidationException::withMessages(['mailbox' => 'Google did not confirm delivery. Check your Sent folder before retrying.']);
            }

            return (string) $response->json('id');
        }
        $message = ['subject' => $subject, 'body' => ['contentType' => 'Text', 'content' => $body], 'toRecipients' => [['emailAddress' => ['address' => $to]]], 'ccRecipients' => array_map(fn ($email) => ['emailAddress' => ['address' => $email]], $cc)];
        $draft = Http::withToken($token)->withHeaders(['Prefer' => 'IdType="ImmutableId"'])->timeout(30)->post('https://graph.microsoft.com/v1.0/me/messages', $message);
        if (! $draft->successful() || ! $draft->json('id')) {
            throw ValidationException::withMessages(['mailbox' => 'Microsoft could not create the message.']);
        }
        $id = $draft->json('id');
        $sent = Http::withToken($token)->withHeaders(['Prefer' => 'IdType="ImmutableId"'])->timeout(30)->post('https://graph.microsoft.com/v1.0/me/messages/'.rawurlencode($id).'/send');
        if (! $sent->successful()) {
            throw ValidationException::withMessages(['mailbox' => 'Microsoft did not confirm delivery. Check Drafts and Sent before retrying.']);
        }

        return $id;
    }

    /** Process one bounded page; the scheduler resumes any remaining pages. */
    public function sync(Connection $account): int
    {
        $token = $this->token($account);
        $state = $account->data ?? [];
        unset($state['reconcile_pending']);
        $since = $state['sync_since'] ?? ($account->synced_at?->timestamp ?? now()->subDays(30)->timestamp);
        $next = null;
        $count = 0;
        if ($account->provider === 'google') {
            if (! empty($state['history_id']) && empty($state['cursor'])) {
                $count = app(Gmail::class)->history($account);
                app(Gmail::class)->upgradeBodies($account->fresh());

                return $count;
            }
            if (! empty($state['history_id']) && ! empty($state['cursor'])) {
                // Catch new mail while older pages continue importing.
                app(Gmail::class)->history($account);
                $state = $account->fresh()->data ?? [];
                unset($state['reconcile_pending']);
                $since = $state['sync_since'] ?? 0;
            }
            if (empty($state['bootstrap_history_id'])) {
                $profile = $this->google($account, 20)->get('https://gmail.googleapis.com/gmail/v1/users/me/profile');
                if ($profile->successful()) {
                    $state['bootstrap_history_id'] = $profile->json('historyId');
                }
            }
            $response = $this->google($account)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages', array_filter(['q' => ($since > 0 ? 'after:'.max(0, $since - 300).' ' : '').'-in:trash -in:spam', 'maxResults' => 50, 'pageToken' => $state['cursor'] ?? null]));
            if (! $response->successful()) {
                throw new \RuntimeException('Google mailbox sync failed (HTTP '.$response->status().': '.$this->googleReason($response).').');
            }
            $failed = 0;
            $listed = $response->json('messages', []);
            foreach ($listed as $message) {
                $detail = $this->google($account)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages/'.rawurlencode($message['id']), ['format' => 'full']);
                if ($detail->status() === 404) {
                    continue;
                }
                if (! $detail->successful()) {
                    // One unreadable message must not stop the whole mailbox from syncing.
                    $failed++;
                    logger()->warning('Gmail message skipped.', ['connection_id' => $account->id, 'status' => $detail->status(), 'reason' => $this->googleReason($detail)]);
                    if (in_array($detail->status(), [401, 403], true) || $failed === count($listed)) {
                        throw new \RuntimeException('Google message fetch failed (HTTP '.$detail->status().': '.$this->googleReason($detail).').');
                    }

                    continue;
                }
                $value = $detail->json();
                $headers = collect($value['payload']['headers'] ?? [])->mapWithKeys(fn ($header) => [strtolower($header['name']) => $header['value']]);
                $from = $this->addresses($headers['from'] ?? '')[0] ?? '';
                $labels = $value['labelIds'] ?? [];
                $this->persist($account, $message['id'], [
                    'subject' => $headers['subject'] ?? '(No subject)', 'from' => $from, 'name' => trim(str_replace(['<'.$from.'>', '"'], '', $headers['from'] ?? $from)),
                    'to' => $this->addresses($headers['to'] ?? ''), 'cc' => $this->addresses($headers['cc'] ?? ''),
                    'body' => $this->googleBody($value['payload'] ?? []), 'html' => app(Gmail::class)->rich($value['payload'] ?? [])['html'], 'read' => ! in_array('UNREAD', $labels),
                    'folder' => in_array('DRAFT', $labels) ? 'draft' : (in_array('SENT', $labels) ? 'sent' : (in_array('INBOX', $labels) ? 'inbox' : 'archived')),
                    'thread_id' => $value['threadId'] ?? null, 'metadata' => ['labels' => $labels, 'rfc_message_id' => $headers['message-id'] ?? null, 'references' => $headers['references'] ?? null, 'list_unsubscribe' => ! empty($headers['list-unsubscribe']) ? 'present' : null, 'attachments' => app(Gmail::class)->attachments($value['payload'] ?? [])], 'at' => date('Y-m-d H:i:s', (int) (($value['internalDate'] ?? time() * 1000) / 1000)),
                ]);
                $count++;
            }
            $next = $response->json('nextPageToken');
        } else {
            $excluded = [];
            foreach (['deleteditems', 'junkemail'] as $folder) {
                $folderResponse = Http::withToken($token)->withHeaders(['Prefer' => 'IdType="ImmutableId"'])->timeout(15)->get('https://graph.microsoft.com/v1.0/me/mailFolders/'.$folder, ['$select' => 'id']);
                if (! $folderResponse->successful() || ! $folderResponse->json('id')) {
                    throw new \RuntimeException('Microsoft folders could not be checked.');
                }
                $excluded[] = $folderResponse->json('id');
            }
            $url = $state['cursor'] ?? 'https://graph.microsoft.com/v1.0/me/messages';
            if (! str_starts_with($url, 'https://graph.microsoft.com/v1.0/')) {
                throw new \RuntimeException('Invalid Microsoft sync cursor.');
            }
            $response = Http::withToken($token)->withHeaders(['Prefer' => 'IdType="ImmutableId", outlook.body-content-type="text"'])->timeout(25)->get($url, isset($state['cursor']) ? [] : ['$top' => 30, '$orderby' => 'lastModifiedDateTime desc', '$filter' => 'lastModifiedDateTime ge '.gmdate('Y-m-d\TH:i:s\Z', max(0, $since - 300)), '$select' => 'id,subject,from,toRecipients,ccRecipients,body,isRead,isDraft,parentFolderId,sentDateTime,receivedDateTime,conversationId']);
            if (! $response->successful()) {
                throw new \RuntimeException('Microsoft mailbox sync failed.');
            }
            foreach ($response->json('value', []) as $value) {
                if (in_array($value['parentFolderId'] ?? '', $excluded, true)) {
                    continue;
                }
                $from = $value['from']['emailAddress']['address'] ?? '';
                $this->persist($account, $value['id'], [
                    'subject' => $value['subject'] ?? '(No subject)', 'from' => $from, 'name' => $value['from']['emailAddress']['name'] ?? $from,
                    'to' => array_column(array_column($value['toRecipients'] ?? [], 'emailAddress'), 'address'), 'cc' => array_column(array_column($value['ccRecipients'] ?? [], 'emailAddress'), 'address'),
                    'body' => strip_tags($value['body']['content'] ?? ''), 'read' => $value['isRead'] ?? false,
                    'folder' => ($value['isDraft'] ?? false) ? 'draft' : (strtolower($from) === strtolower($account->address) ? 'sent' : 'inbox'), 'thread_id' => $value['conversationId'] ?? null, 'at' => $value['receivedDateTime'] ?? $value['sentDateTime'] ?? now(),
                ]);
                $count++;
            }
            $next = $response->json('@odata.nextLink');
        }
        $state['last_error'] = null;
        if ($next) {
            $state['cursor'] = $next;
            $state['sync_since'] = $since;
            if ($account->provider === 'google' && empty($state['history_id']) && ! empty($state['bootstrap_history_id'])) {
                $state['history_id'] = $state['bootstrap_history_id'];
            }
        } else {
            unset($state['cursor'], $state['sync_since']);
            if ($account->provider === 'google' && ! empty($state['bootstrap_history_id'])) {
                $state['history_id'] ??= $state['bootstrap_history_id'];
                unset($state['bootstrap_history_id']);
            }
            $account->synced_at = now();
        }
        $state['synced_message_count'] = $this->links->getModel()->where('connection_id', $account->id)->count();
        if (! $next && ! empty($state['history_import'])) {
            $state['history_import_completed_at'] = now()->toIso8601String();
        }
        $account->data = $state;
        $account->status = ($next || ! empty($state['history_page'])) ? 'queued' : 'connected';
        $account->save();

        return $count;
    }

    public function persist(Connection $account, string $remote, array $message): void
    {
        DB::transaction(function () use ($account, $remote, $message) {
            $link = $this->links->getModel()->newQuery()->where('connection_id', $account->id)->where('remote_id', $remote)->first();
            // Who the conversation is with: the sender of mail that came in; for mail you sent, each
            // recipient in turn (To, then CC). Match the mailbox owner's contacts first, then unassigned
            // ones (e.g. imported from another CRM).
            $mine = strtolower($account->address);
            $people = $message['folder'] === 'sent' || strtolower($message['from']) === $mine ? array_merge($message['to'] ?? [], $message['cc'] ?? []) : [$message['from']];
            $candidates = collect();
            $person = null;
            foreach (array_unique(array_filter(array_map('strtolower', $people), fn ($a) => $a !== '' && $a !== $mine)) as $address) {
                $candidates = PersonProxy::modelClass()::query()
                    ->where(fn ($query) => $query->where('user_id', $account->user_id)->orWhereNull('user_id'))
                    ->whereRaw('LOWER(emails) like ?', ['%"'.addcslashes($address, '%_\\').'"%'])->limit(3)->get();
                if ($candidates->count() === 1) {
                    $person = $candidates->first();
                    break;
                }
            }
            // A reply from an address we don't know still belongs to the conversation's contact.
            if (! $person && $candidates->count() < 2 && ! empty($message['thread_id'])) {
                $threadPerson = DB::table('workspace_mail_links as l')->join('emails as e', 'e.id', '=', 'l.email_id')
                    ->where('l.connection_id', $account->id)->where('l.remote_thread_id', $message['thread_id'])->whereNotNull('e.person_id')->value('e.person_id');
                $person = $threadPerson ? PersonProxy::modelClass()::query()->find($threadPerson) : null;
            }
            $metadata = array_merge(array_filter($message['metadata'] ?? [], fn ($v) => $v !== null), ['association_status' => $candidates->count() > 1 ? 'ambiguous' : ($person ? 'matched' : 'unknown')]);
            $values = ['subject' => mb_substr($message['subject'], 0, 255), 'name' => mb_substr($message['name'], 0, 255), 'from' => [$message['from']], 'sender' => [$message['from']], 'reply_to' => $message['to'], 'cc' => $message['cc'], 'folders' => [$message['folder']], 'is_read' => (int) $message['read'], 'reply' => ! empty($message['html']) ? $message['html'] : nl2br(e($message['body'])), 'person_id' => $person?->id, 'source' => $account->provider, 'created_at' => $message['at']];
            if ($link) {
                $this->emails->update($values, $link->email_id);
                $link->update(['remote_thread_id' => $message['thread_id'] ?? $link->remote_thread_id, 'metadata' => array_merge($link->metadata ?? [], $metadata)]);
            } else {
                $unique = 'mailbox-'.$account->id.'-'.hash('sha256', $remote);
                $email = $this->emails->create($values + ['unique_id' => $unique, 'message_id' => $unique]);
                $this->links->create(['connection_id' => $account->id, 'remote_id' => $remote, 'email_id' => $email->id, 'remote_thread_id' => $message['thread_id'] ?? null, 'metadata' => $metadata]);
            }
        });
    }

    protected function addresses(string $header): array
    {
        preg_match_all('/[A-Z0-9.!#$%&\x27*+\/=?^_`{|}~-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $header, $matches);

        return array_values(array_filter(array_map('trim', $matches[0] ?? []), fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL)));
    }

    protected function googleBody(array $part): string
    {
        if (($part['mimeType'] ?? '') === 'text/plain' && isset($part['body']['data'])) {
            return base64_decode(strtr($part['body']['data'], '-_', '+/')) ?: '';
        }
        foreach ($part['parts'] ?? [] as $child) {
            $body = $this->googleBody($child);
            if ($body !== '') {
                return $body;
            }
        }
        if (isset($part['body']['data'])) {
            return html_entity_decode(strip_tags(base64_decode(strtr($part['body']['data'], '-_', '+/')) ?: ''));
        }

        return '';
    }
}
