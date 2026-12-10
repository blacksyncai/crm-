<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Models\PersonProxy;
use Webkul\Email\Repositories\EmailRepository;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Repositories\MailLinkRepository;

class Mailboxes
{
    public function __construct(protected Connections $settings, protected EmailRepository $emails, protected MailLinkRepository $links) {}

    public function token(Connection $account): string
    {
        $credentials = $account->credentials;
        if (($credentials['expires_at'] ?? 0) > time() + 60) {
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
        $since = $state['sync_since'] ?? ($account->synced_at?->timestamp ?? now()->subDays(30)->timestamp);
        $next = null;
        $count = 0;
        if ($account->provider === 'google') {
            $response = Http::withToken($token)->timeout(25)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages', array_filter(['q' => 'after:'.max(0, $since - 300).' -in:trash -in:spam -in:drafts', 'maxResults' => 30, 'pageToken' => $state['cursor'] ?? null]));
            if (! $response->successful()) {
                throw new \RuntimeException('Google mailbox sync failed.');
            }
            foreach ($response->json('messages', []) as $message) {
                $detail = Http::withToken($token)->timeout(25)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages/'.rawurlencode($message['id']), ['format' => 'full']);
                if (! $detail->successful()) {
                    throw new \RuntimeException('Google message fetch failed.');
                }
                $value = $detail->json();
                $headers = collect($value['payload']['headers'] ?? [])->mapWithKeys(fn ($header) => [strtolower($header['name']) => $header['value']]);
                $from = $this->addresses($headers['from'] ?? '')[0] ?? '';
                $labels = $value['labelIds'] ?? [];
                $this->persist($account, $message['id'], [
                    'subject' => $headers['subject'] ?? '(No subject)', 'from' => $from, 'name' => trim(str_replace(['<'.$from.'>', '"'], '', $headers['from'] ?? $from)),
                    'to' => $this->addresses($headers['to'] ?? ''), 'cc' => $this->addresses($headers['cc'] ?? ''),
                    'body' => $this->googleBody($value['payload'] ?? []), 'read' => ! in_array('UNREAD', $labels),
                    'folder' => in_array('SENT', $labels) ? 'sent' : 'inbox', 'at' => date('Y-m-d H:i:s', (int) (($value['internalDate'] ?? time() * 1000) / 1000)),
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
            $response = Http::withToken($token)->withHeaders(['Prefer' => 'IdType="ImmutableId", outlook.body-content-type="text"'])->timeout(25)->get($url, isset($state['cursor']) ? [] : ['$top' => 30, '$orderby' => 'lastModifiedDateTime desc', '$filter' => 'lastModifiedDateTime ge '.gmdate('Y-m-d\TH:i:s\Z', max(0, $since - 300)), '$select' => 'id,subject,from,toRecipients,ccRecipients,body,isRead,isDraft,parentFolderId,sentDateTime,receivedDateTime']);
            if (! $response->successful()) {
                throw new \RuntimeException('Microsoft mailbox sync failed.');
            }
            foreach ($response->json('value', []) as $value) {
                if (($value['isDraft'] ?? false) || in_array($value['parentFolderId'] ?? '', $excluded, true)) {
                    continue;
                }
                $from = $value['from']['emailAddress']['address'] ?? '';
                $this->persist($account, $value['id'], [
                    'subject' => $value['subject'] ?? '(No subject)', 'from' => $from, 'name' => $value['from']['emailAddress']['name'] ?? $from,
                    'to' => array_column(array_column($value['toRecipients'] ?? [], 'emailAddress'), 'address'), 'cc' => array_column(array_column($value['ccRecipients'] ?? [], 'emailAddress'), 'address'),
                    'body' => strip_tags($value['body']['content'] ?? ''), 'read' => $value['isRead'] ?? false,
                    'folder' => strtolower($from) === strtolower($account->address) ? 'sent' : 'inbox', 'at' => $value['receivedDateTime'] ?? $value['sentDateTime'] ?? now(),
                ]);
                $count++;
            }
            $next = $response->json('@odata.nextLink');
        }
        $state['last_error'] = null;
        if ($next) {
            $state['cursor'] = $next;
            $state['sync_since'] = $since;
        } else {
            unset($state['cursor'], $state['sync_since']);
            $account->synced_at = now();
        }
        $account->data = $state;
        $account->status = 'connected';
        $account->save();

        return $count;
    }

    protected function persist(Connection $account, string $remote, array $message): void
    {
        DB::transaction(function () use ($account, $remote, $message) {
            $link = $this->links->getModel()->newQuery()->where('connection_id', $account->id)->where('remote_id', $remote)->first();
            $address = $message['folder'] === 'sent' ? ($message['to'][0] ?? '') : $message['from'];
            // Match the mailbox owner's contacts first, then unassigned ones (e.g. imported from another CRM).
            $person = $address ? PersonProxy::modelClass()::query()
                ->where(fn ($query) => $query->where('user_id', $account->user_id)->orWhereNull('user_id'))
                ->whereRaw('LOWER(emails) like ?', ['%"'.addcslashes(strtolower($address), '%_\\').'"%'])
                ->orderByRaw('user_id is null')
                ->first() : null;
            $values = ['subject' => mb_substr($message['subject'], 0, 255), 'name' => mb_substr($message['name'], 0, 255), 'from' => [$message['from']], 'sender' => [$message['from']], 'reply_to' => $message['to'], 'cc' => $message['cc'], 'folders' => [$message['folder']], 'is_read' => (int) $message['read'], 'reply' => nl2br(e($message['body'])), 'person_id' => $person?->id, 'source' => $account->provider, 'created_at' => $message['at']];
            if ($link) {
                $this->emails->update($values, $link->email_id);
            } else {
                $unique = 'mailbox-'.$account->id.'-'.hash('sha256', $remote);
                $email = $this->emails->create($values + ['unique_id' => $unique, 'message_id' => $unique]);
                $this->links->create(['connection_id' => $account->id, 'remote_id' => $remote, 'email_id' => $email->id]);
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
