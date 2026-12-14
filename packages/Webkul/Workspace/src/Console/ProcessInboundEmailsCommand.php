<?php

namespace Webkul\Workspace\Console;

use Illuminate\Console\Command;
use Webkul\Email\InboundEmailProcessor\Contracts\InboundEmailProcessor;

class ProcessInboundEmailsCommand extends Command
{
    protected $signature = 'inbound-emails:process';

    protected $description = 'Poll configured legacy IMAP accounts; webhook and OAuth mailboxes use their own ingestion paths';

    public function handle(): int
    {
        $driver = config('mail-receiver.default');
        if ($driver === 'sendgrid') {
            $this->info('Inbound parsing uses provider webhooks; no mailbox polling is required.');

            return self::SUCCESS;
        }
        if ($driver !== 'webklex-imap') {
            $this->error('The configured legacy inbound driver is unsupported.');

            return self::FAILURE;
        }
        $username = core()->getConfigData('email.imap.account.username') ?: config('imap.accounts.default.username');
        $password = core()->getConfigData('email.imap.account.password') ?: config('imap.accounts.default.password');
        if (! $username && ! $password) {
            $this->info('No legacy IMAP mailbox configured. Personal Gmail/Microsoft accounts sync separately.');

            return self::SUCCESS;
        }
        if (! $username || ! $password) {
            $this->error('Legacy IMAP credentials are incomplete.');

            return self::FAILURE;
        }
        app(InboundEmailProcessor::class)->processMessagesFromAllFolders();
        $this->info('Legacy IMAP polling completed.');

        return self::SUCCESS;
    }
}
