<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Jobs\SyncMailbox;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Repositories\MailLinkRepository;
use Webkul\Workspace\Services\Mailboxes;
use Webkul\Workspace\Services\MailHtml;

class Gmail
{
    public function request(Connection $account)
    {
        if ($account->provider !== 'google') {
            throw new IntegrationException('This operation requires a connected Gmail account.');
        }

        return app(Mailboxes::class)->google($account);
    }

    public function attachments(array $part, string $path = '0'): array
    {
        $items = [];
        if (! empty($part['filename']) && ! empty($part['body']['attachmentId'])) {
            $items[] = ['id' => $part['body']['attachmentId'], 'name' => mb_substr($part['filename'], 0, 255), 'mime' => $part['mimeType'] ?? 'application/octet-stream', 'size' => $part['body']['size'] ?? null];
        } elseif (! empty($part['filename']) && isset($part['body']['data'])) {
            $items[] = ['id' => 'inline:'.$path, 'inline_path' => $path, 'name' => mb_substr($part['filename'], 0, 255), 'mime' => $part['mimeType'] ?? 'application/octet-stream', 'size' => $part['body']['size'] ?? null];
        }
        foreach ($part['parts'] ?? [] as $index => $child) {
            $items = array_merge($items, $this->attachments($child, $path.'.'.$index));
        }

        return $items;
    }

    /** The message as written: its HTML part when there is one (cleaned), otherwise its text. */
    public function rich(array $part): array
    {
        $html = $this->part($part, 'text/html');
        $text = $this->body($part);

        return ['html' => $html !== '' ? app(MailHtml::class)->render($html) : null, 'text' => $text];
    }

    protected function part(array $part, string $mime): string
    {
        if (($part['mimeType'] ?? '') === $mime && ! empty($part['body']['data']) && empty($part['filename'])) {
            return base64_decode(strtr($part['body']['data'], '-_', '+/')) ?: '';
        }
        foreach ($part['parts'] ?? [] as $child) {
            if (($value = $this->part($child, $mime)) !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * Re-read older messages from Gmail so they keep their formatting and links
     * (mail synced before formatting was kept). A few per run, newest first.
     */
    public function upgradeBodies(Connection $account, int $limit = 20): int
    {
        $state = $account->data ?? [];
        if (! empty($state['bodies_done'])) {
            return 0;
        }
        $links = app(MailLinkRepository::class)->getModel()->newQuery()->where('connection_id', $account->id)
            ->when(! empty($state['bodies_before']), fn ($q) => $q->where('id', '<', $state['bodies_before']))
            ->orderByDesc('id')->limit($limit)->get();
        $done = 0;
        foreach ($links as $link) {
            $response = $this->request($account)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages/'.rawurlencode($link->remote_id), ['format' => 'full']);
            if ($response->successful()) {
                $rich = $this->rich($response->json('payload') ?? []);
                if ($rich['html']) {
                    DB::table('emails')->where('id', $link->email_id)->update(['reply' => $rich['html']]);
                    $done++;
                }
            } elseif (in_array($response->status(), [401, 403, 429], true)) {
                break;
            }
            $state['bodies_before'] = $link->id;
        }
        if ($links->count() < $limit) {
            $state['bodies_done'] = now()->toIso8601String();
        }
        $account->forceFill(['data' => array_merge($account->fresh()->data ?? [], array_intersect_key($state, array_flip(['bodies_before', 'bodies_done'])))])->save();

        return $done;
    }

    public function body(array $part): string
    {
        if (($part['mimeType'] ?? '') === 'text/plain' && ! empty($part['body']['data'])) {
            return base64_decode(strtr($part['body']['data'], '-_', '+/')) ?: '';
        }foreach ($part['parts'] ?? [] as $child) {
            $value = $this->body($child);
            if ($value !== '') {
                return $value;
            }
        }

        return isset($part['body']['data']) ? html_entity_decode(strip_tags(base64_decode(strtr($part['body']['data'], '-_', '+/')) ?: '')) : '';
    }

    public function persist(Connection $account, array $message, array $extra = []): void
    {
        $headers = collect($message['payload']['headers'] ?? [])->mapWithKeys(fn ($h) => [strtolower($h['name']) => $h['value']]);
        $addresses = fn ($header) => preg_match_all('/[A-Z0-9.!#$%&\x27*+\/=?^_`{|}~-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $header, $m) ? array_values(array_unique(array_map('strtolower', $m[0]))) : [];
        $from = $addresses($headers['from'] ?? '')[0] ?? '';
        $labels = $message['labelIds'] ?? [];
        $folder = in_array('DRAFT', $labels) ? 'draft' : (in_array('SENT', $labels) ? 'sent' : (in_array('INBOX', $labels) ? 'inbox' : 'archived'));
        app(Mailboxes::class)->persist($account, $message['id'], ['subject' => $headers['subject'] ?? '(No subject)', 'from' => $from, 'name' => trim(str_replace(['<'.$from.'>', '"'], '', $headers['from'] ?? $from)), 'to' => $addresses($headers['to'] ?? ''), 'cc' => $addresses($headers['cc'] ?? ''), 'body' => $this->body($message['payload'] ?? []), 'html' => $this->rich($message['payload'] ?? [])['html'], 'read' => ! in_array('UNREAD', $labels), 'folder' => $folder, 'at' => date('Y-m-d H:i:s', (int) (($message['internalDate'] ?? time() * 1000) / 1000)), 'thread_id' => $message['threadId'] ?? null, 'metadata' => array_merge(['labels' => $labels, 'rfc_message_id' => $headers['message-id'] ?? null, 'references' => $headers['references'] ?? null, 'list_unsubscribe' => ! empty($headers['list-unsubscribe']) ? 'present' : null, 'attachments' => $this->attachments($message['payload'] ?? [])], $extra)]);
    }

    public function history(Connection $account): int
    {
        $state = $account->data ?? [];
        $query = ['startHistoryId' => $state['history_id'], 'maxResults' => 50];
        if (! empty($state['history_page'])) {
            $query['pageToken'] = $state['history_page'];
        }
        $response = $this->request($account)->get('https://gmail.googleapis.com/gmail/v1/users/me/history', $query);
        if ($response->status() === 404) {
            unset($state['history_id'],$state['history_page'],$state['cursor'],$state['bootstrap_history_id']);
            $state['sync_since'] = 0;
            $state['history_import'] = 'all';
            $state['reconcile_pending'] = true;
            $state['last_error'] = 'Gmail history cursor expired. Mail history reconciliation is queued.';
            $account->update(['data' => $state, 'status' => 'queued']);

            return 0;
        }
        if (! $response->successful()) {
            throw new IntegrationException('Gmail incremental history failed (HTTP '.$response->status().': '.app(Mailboxes::class)->googleReason($response).').');
        }
        $ids = [];
        foreach ($response->json('history', []) as $change) {
            foreach (['messages', 'messagesAdded', 'labelsAdded', 'labelsRemoved'] as $field) {
                foreach ($change[$field] ?? [] as $item) {
                    $id = $item['message']['id'] ?? $item['id'] ?? null;
                    if ($id) {
                        $ids[$id] = true;
                    }
                }
            }foreach ($change['messagesDeleted'] ?? [] as $item) {
                $id = $item['message']['id'] ?? null;
                if ($id) {
                    $link = app(MailLinkRepository::class)->getModel()->newQuery()->where('connection_id', $account->id)->where('remote_id', $id)->first();
                    if ($link) {
                        DB::table('emails')->where('id', $link->email_id)->update(['folders' => json_encode(['archived'])]);
                    }
                }
            }
        }
        foreach (array_keys($ids) as $id) {
            $message = $this->request($account)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages/'.rawurlencode($id), ['format' => 'full']);
            if ($message->status() === 404) {
                continue;
            }if (! $message->successful()) {
                throw new IntegrationException('Gmail message reconciliation failed.');
            }$this->persist($account, $message->json());
        }
        if ($response->json('nextPageToken')) {
            $state['history_page'] = $response->json('nextPageToken');
        } else {
            unset($state['history_page']);
            $state['history_id'] = $response->json('historyId') ?? $state['history_id'];
            $account->synced_at = now();
        }
        $state['last_error'] = null;
        $state['last_attempt_at'] = now()->toIso8601String();
        $account->update(['data' => $state, 'status' => isset($state['history_page']) ? 'queued' : 'connected']);

        return count($ids);
    }

    public function modify(Connection $account, string $id, array $add, array $remove): array
    {
        $r = $this->request($account)->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/'.rawurlencode($id).'/modify', ['addLabelIds' => $add, 'removeLabelIds' => $remove]);
        if (! $r->successful()) {
            throw new IntegrationException('Gmail did not confirm the change. Reconnect if modify permission is missing.');
        }$detail = $this->request($account)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages/'.rawurlencode($id), ['format' => 'full']);
        if ($detail->successful()) {
            $this->persist($account, $detail->json());
        }

        return $r->json();
    }

    public function findDraft(Connection $account, string $messageId): string
    {
        $page = null;
        for ($i = 0; $i < 5; $i++) {
            $r = $this->request($account)->get('https://gmail.googleapis.com/gmail/v1/users/me/drafts', array_filter(['maxResults' => 100, 'pageToken' => $page]));
            if (! $r->successful()) {
                throw new IntegrationException('Gmail drafts could not be checked.');
            }foreach ($r->json('drafts', []) as $draft) {
                if (($draft['message']['id'] ?? '') === $messageId) {
                    return $draft['id'];
                }
            }$page = $r->json('nextPageToken');
            if (! $page) {
                break;
            }
        }throw new IntegrationException('This Gmail draft cannot be resolved safely. Open it in Gmail.');
    }

    public function compose(Connection $account, array $data, ?array $reply = null): array
    {
        $subject = mb_encode_mimeheader(str_replace(["\r", "\n"], '', $data['subject']), 'UTF-8');
        $mime = ($data['format'] ?? 'plain') === 'html' ? 'text/html' : 'text/plain';
        $body = $data['body'].($account->data['signature'] ?? '');
        $headers = ['From: '.$account->address, 'To: '.$data['to'], 'Subject: '.$subject, 'MIME-Version: 1.0', 'Content-Type: '.$mime.'; charset=UTF-8', 'Content-Transfer-Encoding: base64'];
        if (! empty($data['cc'])) {
            $headers[] = 'Cc: '.$data['cc'];
        }if (! empty($reply['rfc_message_id'])) {
            $rfc = str_replace(["\r", "\n"], '', $reply['rfc_message_id']);
            $headers[] = 'In-Reply-To: '.$rfc;
            $headers[] = 'References: '.str_replace(["\r", "\n"], '', $reply['references'] ?? '').' '.$rfc;
        }
        $raw = implode("\r\n", $headers)."\r\n\r\n".chunk_split(base64_encode($body), 76, "\r\n");
        $message = ['raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=')];
        if (! empty($reply['thread_id'])) {
            $message['threadId'] = $reply['thread_id'];
        }
        $draft = ($data['action'] ?? 'draft') === 'draft';
        if (! empty($reply['draft_id'])) {
            $r = $this->request($account)->put('https://gmail.googleapis.com/gmail/v1/users/me/drafts/'.rawurlencode($reply['draft_id']), ['message' => $message]);
            if (! $draft && $r->successful()) {
                $r = $this->request($account)->post('https://gmail.googleapis.com/gmail/v1/users/me/drafts/send', ['id' => $reply['draft_id']]);
            }
        } else {
            $r = $this->request($account)->post('https://gmail.googleapis.com/gmail/v1/users/me/'.($draft ? 'drafts' : 'messages/send'), $draft ? ['message' => $message] : $message);
        }
        if (! $r->successful()) {
            throw new IntegrationException('Gmail did not confirm this action. Check Drafts and Sent before trying again.');
        }
        $sent = $draft ? $r->json('message') : $r->json();
        $id = $sent['id'] ?? null;
        if (! $id) {
            throw new IntegrationException('Gmail did not return a confirmed message identity.');
        }
        try {
            $detail = $this->request($account)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages/'.rawurlencode($id), ['format' => 'full']);
            if ($detail->successful()) {
                $this->persist($account, $detail->json(), $draft ? ['draft_id' => $r->json('id')] : []);
            }
        } catch (\Throwable $e) {
            report($e);
            SyncMailbox::dispatch($account->id)->afterCommit();
        }

        return ['message_id' => $id, 'draft_id' => $draft ? $r->json('id') : null, 'status' => $draft ? 'draft' : 'sent'];
    }
}
