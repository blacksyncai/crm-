<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Platform\ConnectionAccess;
use Webkul\Workspace\Services\Mailboxes;

class SyncMailbox implements ShouldQueue
{
    use Queueable;

    public $timeout = 120;

    public $tries = 3;

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function __construct(public int $accountId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('mailbox:'.$this->accountId))->expireAfter(180)->dontRelease()];
    }

    public function handle(Mailboxes $mailboxes): void
    {
        $account = Connection::query()->where('kind', 'mailbox')->find($this->accountId);
        if (! $account) {
            return;
        }
        $account->update(['status' => 'syncing']);
        try {
            app(ConnectionAccess::class)->assertActive($account);
            $mailboxes->sync($account);
        } catch (Throwable $exception) {
            $account->update(['status' => 'error', 'data' => array_merge($account->data ?? [], ['last_error' => 'Sync could not finish. Retry, or reconnect if access expired.'])]);
            throw $exception;
        }
    }
}
