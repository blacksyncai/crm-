<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Workspace\Jobs\SyncMailbox;
use Webkul\Workspace\Models\Connection;

class MailboxesCommand extends Command
{
    protected $signature = 'workspace:mailboxes';

    protected $description = 'Queue incremental sync pages for connected personal mailboxes';

    public function handle(): int
    {
        Connection::query()->where('kind', 'mailbox')->where(function ($query) {
            $query->where('status', 'connected')->orWhere(fn ($stale) => $stale->whereIn('status', ['queued', 'syncing'])->where(fn ($t) => $t->where('updated_at', '<', now()->subMinutes(10))->orWhere('updated_at', '>', now()->addMinutes(2))));
        })->each(function ($account) {
            $account->update(['status' => 'queued']);
            SyncMailbox::dispatch($account->id)->onQueue('mail-history');
        });

        return self::SUCCESS;
    }
}
