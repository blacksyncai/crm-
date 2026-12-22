<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\MailLink;
use Webkul\Workspace\Platform\ConnectionAccess;
use Webkul\Workspace\Platform\Gmail;
use Webkul\Workspace\Services\Mailboxes;

class RefreshMailText implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public int $linkId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('mail-text:'.$this->linkId))->shared()->expireAfter(90)->dontRelease()];
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(): void
    {
        $link = MailLink::find($this->linkId);
        if (! $link || ($link->metadata['body_version'] ?? 0) >= 2) {
            return;
        }
        $account = Connection::where('kind', 'mailbox')->where('provider', 'google')->find($link->connection_id);
        if (! $account) {
            return;
        }
        app(ConnectionAccess::class)->assertActive($account);
        $response = app(Mailboxes::class)->google($account, 10)->get('https://gmail.googleapis.com/gmail/v1/users/me/messages/'.rawurlencode($link->remote_id), ['format' => 'full']);
        if (! $response->successful()) {
            throw new \RuntimeException('Message formatting could not be refreshed.');
        }
        app(Gmail::class)->persist($account, $response->json());
    }

    public function failed(?\Throwable $exception): void
    {
        if ($link = MailLink::find($this->linkId)) {
            $link->update(['metadata' => array_merge($link->metadata ?? [], ['format_refresh_pending' => false])]);
        }
    }
}
