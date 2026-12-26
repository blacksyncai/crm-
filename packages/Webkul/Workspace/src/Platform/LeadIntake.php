<?php

namespace Webkul\Workspace\Platform;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\LeadProfileRepository;

class LeadIntake
{
    public function process($connection, $event): int
    {
        $p = $event->payload;
        $config = $connection->data ?? [];
        $cal = in_array($connection->provider, ['cal_com', 'calendly'], true);
        $native = $connection->provider === 'blacksync';
        $data = $cal ? ['name' => $p['payload']['attendees'][0]['name'], 'email' => $p['payload']['attendees'][0]['email'], 'company' => $p['payload']['responses']['company']['value'] ?? null, 'message' => $p['payload']['title'] ?? 'Discovery booking', 'landing_page' => null] : $p;
        $email = ContactIdentity::email($data['email'] ?? null);
        $phone = ContactIdentity::phone($data['phone'] ?? null);
        if (! $email && ! $phone) {
            throw ValidationException::withMessages(['contact' => 'A valid email or E.164 phone is required.']);
        }
        // The configured owner is the explicit intake boundary; never attach another rep/customer's contact arbitrarily.
        // With round robin on, the source's team shares that boundary: a returning contact stays with whoever has it.
        $router = app(LeadRouter::class);
        $members = $router->members($connection);
        $owner = (int) $connection->user_id;
        // Website forms: a repeat or duplicate submitter still lands on the Inbound board, matched to their best contact.
        $website = ! $cal && ! $native && $connection->provider === 'website';
        $person = $website ? app(ContactIdentity::class)->best($email, $phone, $members) : app(ContactIdentity::class)->one($email, $phone, $members);
        $organization = $person?->organization_id ? app(OrganizationRepository::class)->find($person->organization_id) : null;
        if ($organization && ! in_array((int) $organization->user_id, $members, true)) {
            throw new \RuntimeException('Contact company belongs to another owner; review required.');
        }
        if ($organization) {
            $owner = (int) $organization->user_id;
        } elseif ($person) {
            $owner = in_array((int) $person->user_id, $members, true) ? (int) $person->user_id : $owner;
        } else {
            $owner = $router->next($connection);
        }
        if (! $organization) {
            $name = trim($data['company'] ?? $data['name'] ?? $email ?? $phone);
            // Company-name similarity is never an automatic match. Preserve existing named companies for human review.
            if ($website && DB::table('organizations')->where('name', $name)->exists()) {
                $name = mb_substr($name.' ('.($email ?? $phone).')', 0, 190);
            }
            if (DB::table('organizations')->where('name', $name)->exists()) {
                throw new \RuntimeException('Company name already exists but contact identity did not resolve uniquely.');
            }
            $organization = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => $name, 'user_id' => $owner]);
            if ($person) {
                app(PersonRepository::class)->update(['entity_type' => 'persons', 'organization_id' => $organization->id], $person->id, ['organization_id']);
            }
        }
        if (! $person) {
            $person = app(PersonRepository::class)->create(['entity_type' => 'persons', 'name' => $data['name'] ?? $email ?? $phone, 'organization_id' => $organization->id, 'user_id' => $owner, 'emails' => $email ? [['value' => $email, 'label' => 'work']] : [], 'contact_numbers' => $phone ? [['value' => $phone, 'label' => 'work']] : []]);
        }
        $source = $cal ? $connection->provider : ($native ? (($data['call_type'] ?? '') === 'inbound' ? 'ai_inbound' : 'ai_outbound') : 'website');
        $eventKey = 'ingest:'.$event->id;
        app(AttributionService::class)->touch($organization->id, $source, $eventKey, $event->event_type, collect($data)->only(['campaign', 'agent', 'landing_page', 'referring_url', 'utm_source', 'utm_medium', 'utm_campaign', 'form_name', 'product_interest'])->all(), $event->received_at);
        $profile = app(LeadProfileRepository::class)->getModel()->newQuery()->where('organization_id', $organization->id)->firstOrFail();
        if (! $profile->product_interest && ! empty($data['product_interest'])) {
            $profile->product_interest = $data['product_interest'];
            $profile->save();
        }
        if (! empty($config['industry_id'])) {
            app(IndustryRepository::class)->assign('organization', $organization->id, (int) $config['industry_id'], 'manual', [['source' => 'form_routing', 'match' => $connection->address]], $owner);
        }
        // A website form that names an industry the CRM already knows files the lead under it, unless it already has one.
        elseif (! $cal && ! $native && ! empty($data['industry']) && ($industryId = DB::table('workspace_industries')->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['industry']))])->value('id'))
            && ! DB::table('workspace_industry_assignments')->where('entity_type', 'organization')->where('entity_id', $organization->id)->exists()) {
            app(IndustryRepository::class)->assign('organization', $organization->id, (int) $industryId, 'manual', [['source' => 'website_form', 'value' => $data['industry']]], $owner);
        }
        $note = app(ActivityRepository::class)->create(['type' => $native ? 'call' : 'note', 'title' => $native ? 'BlackSync AI call · '.($data['outcome'] ?? 'completed') : ($cal ? 'Cal.com booking event' : 'Website form submission'), 'comment' => $native ? mb_substr(($data['message'] ?? '')."\nBlackSync call: ".($data['source_call_id'] ?? ''), 0, 64000) : json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), 'user_id' => $owner, 'is_done' => 1]);
        DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organization->id, 'activity_id' => $note->id]);
        $note->persons()->attach($person->id);
        if ($native) {
            $at = ! empty($data['started_at']) ? Carbon::parse($data['started_at']) : $event->received_at;
            $profile->last_contact_at = $profile->last_contact_at && $profile->last_contact_at->gt($at) ? $profile->last_contact_at : $at;
            $profile->save();
        }

        if ($cal) {
            $this->meeting($connection, $event, $organization, $person);
        }
        if (! empty($config['pipeline_id']) && (! $cal || $event->event_type !== 'BOOKING_CANCELLED')) {
            $this->opportunity($connection, $organization, $person, $cal);
        }
        if (($native && in_array($data['outcome'] ?? '', ['interested', 'qualified', 'callback', 'information_requested', 'meeting_booked'])) || (! $native && (! $cal || $event->event_type === 'BOOKING_CREATED'))) {
            app(FollowUps::class)->create('event:'.$event->id.':followup', $organization->id, $owner, $native ? 'Human follow-up after AI call' : ($cal ? 'Prepare discovery call' : 'Follow up on website inquiry'), 'Source: '.$event->event_type.' #'.$event->id, now()->addMinutes((int) ($config['followup_minutes'] ?? 60)), 'external_event', (string) $event->id);
        }
        AttributionService::audit('event.processed', 'organization', $organization->id, ['event_id' => $event->id, 'provider' => $connection->provider], 'integration:'.$connection->id);

        return $organization->id;
    }

    protected function opportunity($connection, $organization, $person, bool $cal): void
    {
        $pipeline = (int) $connection->data['pipeline_id'];
        $stage = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline)->when(! empty($connection->data['stage_id']), fn ($q) => $q->where('id', $connection->data['stage_id']))->orderBy('sort_order')->first();
        if (! $stage) {
            throw new \RuntimeException('Configured pipeline stage is unavailable.');
        }
        $existing = app(LeadRepository::class)->getModel()->newQuery()->where('person_id', $person->id)->where('lead_pipeline_id', $pipeline)->whereHas('stage', fn ($q) => $q->whereNotIn('code', ['won', 'lost']))->first();
        if (! $existing) {
            app(LeadRepository::class)->create(['entity_type' => 'leads', 'title' => $organization->name.' — '.($cal ? 'Discovery' : 'Website inquiry'), 'person_id' => $person->id, 'user_id' => $connection->user_id, 'lead_value' => 0, 'lead_pipeline_id' => $pipeline, 'lead_pipeline_stage_id' => $stage->id, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id')]);
        } elseif ($cal && ! empty($connection->data['stage_id'])) {
            $existing->lead_pipeline_stage_id = $stage->id;
            $existing->save();
        }
    }

    protected function meeting($connection, $event, $organization, $person): void
    {
        $p = $event->payload['payload'];
        $key = 'cal:'.$connection->id.':'.$p['uid'];
        $link = DB::table('workspace_task_triggers')->where('trigger_key', $key)->first();
        $meeting = $link ? app(ActivityRepository::class)->find($link->activity_id) : null;
        if ($event->event_type === 'BOOKING_CANCELLED') {
            if ($meeting) {
                $meeting->update(['is_done' => 1, 'comment' => 'Cancelled in '.($connection->provider === 'calendly' ? 'Calendly' : 'Cal.com').'. '.$p['uid']]);
            }

            return;
        }
        $values = ['type' => 'meeting', 'title' => mb_substr($p['title'] ?? 'Discovery call', 0, 255), 'comment' => ($connection->provider === 'calendly' ? 'Calendly ' : 'Cal.com ').$p['uid'].' · '.($p['location'] ?? ''), 'user_id' => $connection->user_id, 'schedule_from' => Carbon::parse($p['startTime']), 'schedule_to' => Carbon::parse($p['endTime']), 'is_done' => 0];
        if ($meeting) {
            $meeting->update($values);
        } else {
            $meeting = app(ActivityRepository::class)->create($values);
            $meeting->persons()->attach($person->id);
            DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organization->id, 'activity_id' => $meeting->id]);
            DB::table('workspace_task_triggers')->insert(['trigger_key' => $key, 'activity_id' => $meeting->id, 'source_type' => $connection->provider, 'source_id' => $p['uid'], 'created_at' => now()]);
        }
        // Cal.com already owns the provider calendar event. Never create a second Google event here.
    }
}
