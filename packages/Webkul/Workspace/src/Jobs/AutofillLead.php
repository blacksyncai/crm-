<?php

namespace Webkul\Workspace\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\Workspace\Platform\LeadAutofill;

/** Fills a lead's empty "About this lead" fields from its calls and website after a call arrives. */
class AutofillLead implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $organizationId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('lead-autofill:'.$this->organizationId))->expireAfter(120)->dontRelease()];
    }

    public function handle(LeadAutofill $autofill): void
    {
        try {
            $autofill->fill($this->organizationId);
        } catch (Throwable $e) {
            Log::warning('Lead autofill failed', ['organization_id' => $this->organizationId, 'error' => $e->getMessage()]);
        }
    }
}
