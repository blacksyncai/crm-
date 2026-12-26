<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Repositories\AcquisitionSourceRepository;
use Webkul\Workspace\Repositories\AttributionRepository;
use Webkul\Workspace\Repositories\LeadProfileRepository;

class AttributionService
{
    public const SOURCES = ['website' => 'Website Lead / Web3Forms', 'ai_outbound' => 'BlackSync AI Outbound', 'ai_inbound' => 'BlackSync AI Inbound', 'cal_com' => 'Cal.com Self-Booked', 'calendly' => 'Calendly Self-Booked', 'registration' => 'BlackSync.si Registration', 'trial' => 'BlackSync.si Trial', 'manual' => 'Admin / Manual Entry', 'pipeline' => 'Pipeline Creation', 'csv' => 'CSV Import', 'google_drive' => 'Google Drive / Sheets', 'legacy_import' => 'Legacy CRM Import', 'email' => 'Email Outreach', 'referral' => 'Referral', 'partner' => 'Partner', 'api' => 'API / Webhook', 'unknown' => 'Unknown'];

    public function seed(): void
    {
        foreach (self::SOURCES as $code => $label) {
            app(AcquisitionSourceRepository::class)->getModel()->newQuery()->firstOrCreate(['code' => $code], ['label' => $label]);
        }
    }

    public function touch(int $organizationId, string $sourceCode, string $eventKey, string $type, array $metadata = [], $at = null): void
    {
        DB::transaction(function () use ($organizationId, $sourceCode, $eventKey, $type, $metadata, $at) {
            DB::table('organizations')->where('id', $organizationId)->lockForUpdate()->firstOrFail();
            $source = isset(self::SOURCES[$sourceCode])
                ? app(AcquisitionSourceRepository::class)->getModel()->newQuery()->firstOrCreate(['code' => $sourceCode], ['label' => self::SOURCES[$sourceCode]])
                : app(AcquisitionSourceRepository::class)->getModel()->newQuery()->where('code', $sourceCode)->firstOrFail();
            $events = app(AttributionRepository::class)->getModel()->newQuery();
            if ((clone $events)->where('event_key', $eventKey)->exists()) {
                return;
            }
            $events->create(['organization_id' => $organizationId, 'source_id' => $source->id, 'event_key' => $eventKey, 'event_type' => $type, 'metadata' => $metadata, 'occurred_at' => $at ?? now()]);
            $profile = app(LeadProfileRepository::class)->getModel()->newQuery()->firstOrNew(['organization_id' => $organizationId]);
            if (! $profile->original_source_id) {
                $profile->original_source_id = $source->id;
                $profile->acquired_at = $at ?? now();
            }
            $profile->latest_source_id = $source->id;
            $profile->save();
        });
    }

    public static function audit(string $action, string $entity, int $id, array $changes = [], string $actor = 'human'): void
    {
        DB::table('workspace_audit_log')->insert(['user_id' => auth()->guard('user')->id(), 'actor' => $actor, 'action' => $action, 'entity_type' => $entity, 'entity_id' => $id, 'changes' => json_encode($changes), 'created_at' => now()]);
    }
}
