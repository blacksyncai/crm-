<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\EventInbox;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\ExternalEventRepository;
use Webkul\Workspace\Repositories\LeadProfileRepository;

uses(DatabaseTransactions::class);
function platformIntake(string $provider = 'website')
{
    return app(ConnectionRepository::class)->create(['kind' => 'ingestion', 'provider' => $provider, 'address' => (string) Str::uuid(), 'user_id' => getDefaultAdmin()->id, 'status' => 'unverified', 'credentials' => ['webhook_secret' => str_repeat('s', 40)], 'data' => ['enabled' => true, 'followup_minutes' => 60]]);
}
function platformFormPayload(): array
{
    return ['event_id' => uniqid('form-'), 'name' => uniqid('Website Prospect '), 'email' => uniqid().'@example.test', 'message' => 'Please tell me about front desk AI', 'utm_source' => 'test-campaign'];
}
function platformSigned($connection, array $payload, ?string $signature = null)
{
    $raw = json_encode($payload);

    return test()->call('POST', route('workspace.ingest', $connection->address), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_BLACKSYNC_SIGNATURE' => $signature ?? hash_hmac('sha256', $raw, str_repeat('s', 40))], $raw);
}
beforeEach(function () {
    Queue::fake();
});
it('preserves original acquisition when later interactions arrive', function () {
    $org = Organization::create(['name' => uniqid('Attribution '), 'user_id' => getDefaultAdmin()->id]);
    $service = app(AttributionService::class);
    $service->touch($org->id, 'ai_outbound', 'test:first:'.$org->id, 'call.interested', ['campaign' => 'Campaign A'], now()->subDays(10));
    $service->touch($org->id, 'cal_com', 'test:second:'.$org->id, 'booking.created');
    $service->touch($org->id, 'cal_com', 'test:second:'.$org->id, 'booking.created');
    $profile = app(LeadProfileRepository::class)->getModel()->newQuery()->where('organization_id', $org->id)->first();
    expect(DB::table('workspace_acquisition_sources')->where('id', $profile->original_source_id)->value('code'))->toBe('ai_outbound');
    expect(DB::table('workspace_acquisition_sources')->where('id', $profile->latest_source_id)->value('code'))->toBe('cal_com');
    expect(DB::table('workspace_attribution_events')->where('organization_id', $org->id)->count())->toBe(2);
    expect($profile->acquired_at->toDateString())->toBe(now()->subDays(10)->toDateString());
});
it('validates signatures and idempotently creates a real lead activity and follow-up', function () {
    $connection = platformIntake();
    $payload = platformFormPayload();
    platformSigned($connection, $payload, 'wrong')->assertUnauthorized();
    platformSigned($connection, $payload)->assertStatus(202);
    platformSigned($connection, $payload)->assertStatus(202);
    $events = app(ExternalEventRepository::class)->getModel()->newQuery()->where('connection_id', $connection->id);
    expect($events->count())->toBe(1);
    $event = $events->first();
    app(EventInbox::class)->process($event->id);
    app(EventInbox::class)->process($event->id);
    $event->refresh();
    expect($event->status)->toBe('processed');
    expect(DB::table('workspace_task_triggers')->where('source_type', 'external_event')->where('source_id', (string) $event->id)->count())->toBe(1);
    expect(DB::table('workspace_organization_activities')->where('organization_id', $event->organization_id)->count())->toBe(2);
    $profile = app(LeadProfileRepository::class)->getModel()->newQuery()->where('organization_id', $event->organization_id)->first();
    expect(DB::table('workspace_acquisition_sources')->where('id', $profile->original_source_id)->value('code'))->toBe('website');
    $payload['message'] = 'different';
    platformSigned($connection, $payload)->assertConflict();
    expect(DB::table('workspace_external_events')->where('id', $event->id)->value('payload'))->not->toContain($payload['email']);
});
it('lands a website form with ambiguous contacts on the newest matching contact without duplicating it', function () {
    $connection = platformIntake();
    $payload = platformFormPayload();
    $people = [];
    foreach ([1, 2] as $i) {
        $people[] = Person::create(['name' => 'Ambiguous '.$i, 'user_id' => $connection->user_id, 'emails' => [['value' => $payload['email'], 'label' => 'work']]]);
    }
    DB::table('persons')->where('id', $people[1]->id)->update(['updated_at' => now()->addMinute()]);
    platformSigned($connection, $payload)->assertStatus(202);
    $event = app(ExternalEventRepository::class)->getModel()->newQuery()->where('connection_id', $connection->id)->first();
    $persons = DB::table('persons')->count();
    app(EventInbox::class)->process($event->id);
    expect($event->fresh()->status)->toBe('processed')->and(DB::table('persons')->count())->toBe($persons)
        ->and(DB::table('persons')->where('id', $people[1]->id)->value('organization_id'))->not->toBeNull();
});
it('renders source routing and lead pages with source filters and scoped CSV export', function () {
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.operations.sources'))->assertOk()->assertSee('BlackSync AI Outbound');
    test()->get(route('admin.workspace.operations.ingestion'))->assertOk()->assertSee('Ingestion log');
    $org = Organization::create(['name' => uniqid('Source fixture '), 'user_id' => getDefaultAdmin()->id]);
    app(AttributionService::class)->touch($org->id, 'referral', 'test:referral:'.$org->id, 'lead.created');
    $source = DB::table('workspace_acquisition_sources')->where('code', 'referral')->value('id');
    test()->get(route('admin.workspace.leads.index', ['source' => [$source]]))->assertOk()->assertSee($org->name)->assertSee('Lead Source');
    test()->get(route('admin.workspace.leads.view', $org->id))->assertOk()->assertSee('Original source:')->assertSee('Referral');
    test()->get(route('admin.workspace.leads.export', ['source' => [$source]]))->assertOk()->assertDownload();
});
