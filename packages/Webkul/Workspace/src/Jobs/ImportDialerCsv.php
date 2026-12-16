<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\DialerCsv;

class ImportDialerCsv implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 3;

    public function __construct(public int $id)
    {
        $this->onQueue('dialer-imports');
    }

    public function backoff(): array
    {
        return [15, 60, 180];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('dialer-csv:'.config('database.connections.'.config('database.default').'.database')))->shared()->releaseAfter(5)->expireAfter(180)];
    }

    public function handle(DialerCsv $csv): void
    {
        if ($csv->page($this->id)) {
            self::dispatch($this->id)->delay(now()->addSecond());
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $record = app(RecordRepository::class)->find($this->id);
        if ($record && $record->status !== 'completed') {
            $record->update(['status' => 'error']);
        }
    }
}
