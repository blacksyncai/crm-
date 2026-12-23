<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;
use Webkul\Workspace\Platform\EventInbox;
use Webkul\Workspace\Platform\NativeAuthException;
use Webkul\Workspace\Repositories\ExternalEventRepository;

class ProcessExternalEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 90;

    public function __construct(public int $eventId) {}

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(EventInbox $inbox): void
    {
        $event = app(ExternalEventRepository::class)->find($this->eventId);
        if (! $event || $event->status === 'processed') {
            return;
        }
        $event->increment('attempts');
        try {
            $inbox->process($this->eventId);
        } catch (ValidationException $e) {
            // Needs a person to decide (e.g. the phone matches several contacts): say why, keep the connection healthy, don't retry on our own.
            $event->refresh()->update(['status' => 'retry', 'error' => mb_substr(collect($e->errors())->flatten()->implode(' '), 0, 1000), 'available_at' => now()->addYears(10)]);
        } catch (Throwable $e) {
            $event->refresh()->update(['status' => $event->attempts >= 5 ? 'dead_letter' : 'retry', 'error' => 'Processing failed. Review record matching, routing permissions and connection access before retrying.', 'available_at' => now()->addSeconds($this->backoff()[min(3, $event->attempts - 1)])]);
            DB::table('workspace_connections')->where('id', $event->connection_id)->update(['status' => $e instanceof NativeAuthException ? 'auth_expired' : 'error']);
            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        app(ExternalEventRepository::class)->getModel()->newQuery()->where('id', $this->eventId)->where('status', '!=', 'processed')->update(['status' => 'dead_letter', 'error' => 'Retry limit reached; manual review required.']);
    }
}
