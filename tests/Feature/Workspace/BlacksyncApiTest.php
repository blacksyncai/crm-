<?php

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Platform\Suppression;

uses(DatabaseTransactions::class);

function bscToken(): array
{
    $role = Role::create(['name' => 'bsc-'.uniqid(), 'description' => 'test', 'permission_type' => 'all', 'permissions' => null]);
    $user = User::create(['name' => 'Admin '.uniqid(), 'email' => uniqid('bsc-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $role->id]);
    test()->actingAs($user, 'user')->post(route('admin.workspace.blacksync_tokens.store'), ['name' => 'Calling app'])->assertRedirect();
    $token = session('blacksync_token');
    auth()->guard('user')->logout();

    return [$user, $token];
}

function bsc(string $token, string $method, string $uri, array $body = [])
{
    return test()->withHeader('Authorization', 'Bearer '.$token)->json($method, '/api/blacksync/v1/'.$uri, $body);
}

it('creates a bsc_ token once in settings, checks it on /me and stops it when revoked', function () {
    [$user, $token] = bscToken();
    expect($token)->toMatch('/^bsc_main_[a-z0-9]{20}_[A-Za-z0-9]{64}$/');

    $this->getJson('/api/blacksync/v1/me')->assertStatus(401)->assertJsonStructure(['message']);
    // A token naming another workspace never reaches this one.
    bsc(preg_replace('/^bsc_main_/', 'bsc_no-such-workspace_', $token), 'GET', 'me')->assertStatus(401);
    bsc($token, 'GET', 'me')->assertOk()->assertJsonPath('data.user.id', $user->id)->assertJsonPath('data.workspace.id', 'main');

    // One place: Create API key shows the key once, keys are listed with Revoke.
    $this->actingAs($user, 'user')->get(route('admin.workspace.blacksync_ai.index'))->assertOk()->assertSee($token)->assertSee('blacksync.si → Integrations → BlackSync CRM', false);
    $this->get(route('admin.workspace.blacksync_ai.index'))->assertOk()->assertSee('In use')->assertSee('Revoke')->assertDontSee($token);
    $this->get(route('admin.workspace.settings.integrations.index'))->assertOk()->assertDontSee('bsc_');
    $this->get(route('admin.workspace.platform_admin'))->assertOk()->assertSee('Sign-in (Clerk)');
    $this->post(route('admin.workspace.blacksync_tokens.store'))->assertRedirect(route('admin.workspace.blacksync_ai.index'));
    $second = session('blacksync_token');
    $id = DB::table('workspace_connections')->where('kind', 'blacksync_api_token')->where('user_id', $user->id)->orderBy('id')->value('id');
    $this->delete(route('admin.workspace.blacksync_tokens.delete', $id))->assertRedirect();
    auth()->guard('user')->logout();
    bsc($token, 'GET', 'me')->assertStatus(401);
    bsc($second, 'GET', 'me')->assertOk();
    $this->actingAs($user, 'user')->delete(route('admin.workspace.blacksync_tokens.delete', DB::table('workspace_connections')->where('kind', 'blacksync_api_token')->where('user_id', $user->id)->value('id')))->assertRedirect();
    expect(DB::table('workspace_connections')->where('kind', 'blacksync_api_token')->where('user_id', $user->id)->count())->toBe(0);
    auth()->guard('user')->logout();
    bsc($second, 'GET', 'me')->assertStatus(401);
});

it('creates, finds and updates persons with normalised phones, tags and do not call', function () {
    [, $token] = bscToken();
    $email = uniqid('ana-').'@example.test';
    $suffix = (string) random_int(1000, 9999);

    $created = bsc($token, 'POST', 'persons', [
        'name' => 'Ana Ruiz', 'contact_numbers' => [['value' => '(512) 555-'.$suffix, 'label' => 'mobile']],
        'emails' => [['value' => $email, 'label' => 'work']], 'organization_name' => 'Ruiz Homes '.uniqid(), 'source' => 'Zillow',
    ])->assertCreated()->json('data');
    expect($created['contact_numbers'][0]['value'])->toBe('+1512555'.$suffix)
        ->and($created['organization']['name'])->toStartWith('Ruiz Homes')
        ->and($created['source'])->toBe('Zillow')
        ->and($created['do_not_call'])->toBeFalse();

    // The same email again returns the existing person.
    bsc($token, 'POST', 'persons', ['name' => 'Ana R', 'emails' => [$email]])->assertOk()->assertJsonPath('data.id', $created['id']);

    bsc($token, 'GET', 'persons?phone=%2B1512555'.$suffix)->assertOk()->assertJsonPath('data.0.id', $created['id'])->assertJsonPath('meta.next_cursor', null);
    bsc($token, 'GET', 'persons?email='.urlencode(strtoupper($email)))->assertOk()->assertJsonPath('data.0.id', $created['id']);

    $updated = bsc($token, 'PATCH', 'persons/'.$created['id'], ['tags' => ['Seller', 'Hot'], 'do_not_call' => true])->assertOk()->json('data');
    expect($updated['tags'])->toBe(['Hot', 'Seller'])->and($updated['do_not_call'])->toBeTrue();
    $tagId = collect(bsc($token, 'GET', 'tags')->assertOk()->json('data'))->firstWhere('name', 'Seller')['id'];
    expect(collect(bsc($token, 'GET', 'persons?tag='.$tagId)->json('data'))->pluck('id'))->toContain($created['id']);

    // The CRM's own dialer now refuses the number.
    expect(fn () => app(Suppression::class)->ensureAllowed('phone', '+1512555'.$suffix))->toThrow(ValidationException::class);
    bsc($token, 'PATCH', 'persons/'.$created['id'], ['do_not_call' => false])->assertOk()->assertJsonPath('data.do_not_call', false);
    app(Suppression::class)->ensureAllowed('phone', '+1512555'.$suffix);

    bsc($token, 'PATCH', 'persons/999999999', ['name' => 'X'])->assertNotFound()->assertJsonStructure(['message']);
    bsc($token, 'POST', 'persons', [])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['name']]);
});

it('upserts the calling pipeline by name and moves leads through it', function () {
    [, $token] = bscToken();
    securityTestPipeline();
    $name = 'BlackSync AI '.uniqid();

    $pipeline = bsc($token, 'PUT', 'pipelines/by-name', ['name' => $name, 'stages' => [['code' => 'queue', 'name' => 'Call queue'], ['code' => 'interested', 'name' => 'Interested']]])->assertOk()->json('data');
    expect(collect($pipeline['stages'])->pluck('code')->all())->toBe(['queue', 'interested', 'won', 'lost']);

    // Again with one more stage: reuses the pipeline and adds only what is missing, before won and lost.
    $again = bsc($token, 'PUT', 'pipelines/by-name', ['name' => strtoupper($name), 'stages' => [['code' => 'queue', 'name' => 'Call queue'], ['code' => 'booked', 'name' => 'Booked']]])->assertOk()->json('data');
    expect($again['id'])->toBe($pipeline['id'])->and(collect($again['stages'])->pluck('name')->all())->toBe(['Call queue', 'Interested', 'Booked', 'Won', 'Lost']);
    expect(collect(bsc($token, 'GET', 'pipelines')->json('data'))->pluck('id'))->toContain($pipeline['id']);

    $person = bsc($token, 'POST', 'persons', ['name' => 'Lee Park', 'contact_numbers' => ['+1212555'.random_int(1000, 9999)]])->assertCreated()->json('data');
    $queue = $again['stages'][0]['id'];
    $lead = bsc($token, 'POST', 'leads', ['title' => 'Lee Park (BlackSync AI)', 'person_id' => $person['id'], 'pipeline_id' => $pipeline['id'], 'stage_id' => $queue, 'source' => 'BlackSync AI'])->assertCreated()->json('data');
    expect($lead)->toMatchArray(['person_id' => $person['id'], 'stage_id' => $queue, 'status' => 'open', 'source' => 'BlackSync AI']);

    $list = bsc($token, 'GET', 'leads?stage_id='.$queue.'&include=person')->assertOk()->json('data');
    expect($list[0]['id'])->toBe($lead['id'])->and($list[0]['person']['name'])->toBe('Lee Park');
    expect(collect(bsc($token, 'GET', 'persons?pipeline_id='.$pipeline['id'])->json('data'))->pluck('id')->all())->toBe([$person['id']]);

    $won = collect($again['stages'])->firstWhere('code', 'won')['id'];
    $closed = bsc($token, 'PATCH', 'leads/'.$lead['id'], ['stage_id' => $won])->assertOk()->json('data');
    expect($closed['status'])->toBe('won')->and($closed['closed_at'])->not->toBeNull();
    expect(bsc($token, 'GET', 'leads?stage_id='.$queue)->json('data'))->toBe([]);
    bsc($token, 'GET', 'leads/'.$lead['id'])->assertOk()->assertJsonPath('data.status', 'won');
});

it('logs an AI call once per external_id and shows it with its transcript and in person stats', function () {
    [$user, $token] = bscToken();
    $pipeline = securityTestPipeline();
    $person = bsc($token, 'POST', 'persons', ['name' => 'Maya Client', 'contact_numbers' => ['+1415555'.random_int(1000, 9999)], 'organization_name' => 'Client Co '.uniqid()])->json('data');
    $lead = bsc($token, 'POST', 'leads', ['title' => 'Client lead', 'person_id' => $person['id'], 'pipeline_id' => $pipeline->id])->json('data');
    $call = [
        'type' => 'call', 'external_id' => 'blacksync-call-'.uniqid(), 'is_done' => true, 'title' => 'AI call: Interested',
        'comment' => "BlackSync AI call: Interested\nAgent: Maya · Duration 1:35\n\nWants a quote.",
        'person_id' => $person['id'], 'lead_id' => $lead['id'],
        'schedule_from' => '2026-12-18T15:00:00+00:00', 'schedule_to' => '2026-12-18T15:01:35+00:00',
        'additional' => ['outcome' => 'interested', 'outcome_label' => 'Interested', 'direction' => 'outbound', 'duration_seconds' => 95, 'agent' => 'Maya',
            'summary' => 'Wants a quote.', 'transcript' => "Agent: Hello\nCustomer: Hi there, send me a quote", 'call_url' => 'https://blacksync.si/calls/1', 'connected' => true],
    ];

    $first = bsc($token, 'POST', 'activities', $call)->assertCreated()->json('data');
    $retry = bsc($token, 'POST', 'activities', ['title' => 'AI call: Booked'] + $call)->assertOk()->json('data');
    expect($retry['id'])->toBe($first['id'])->and($retry['title'])->toBe('AI call: Booked')->and($first['schedule_from'])->toBe('2026-12-18T15:00:00+00:00');
    expect(DB::table('person_activities')->join('activities', 'activities.id', '=', 'person_activities.activity_id')->where('person_id', $person['id'])->where('activities.type', 'call')->count())->toBe(1)
        ->and(DB::table('lead_activities')->where('lead_id', $lead['id'])->where('activity_id', $first['id'])->count())->toBe(1)
        ->and(json_decode(DB::table('activities')->where('id', $first['id'])->value('additional'), true))->toMatchArray(['outcome' => 'interested', 'agent' => 'Maya', 'connected' => true, 'external_id' => $call['external_id']]);

    $recent = bsc($token, 'GET', 'activities?person_id='.$person['id'].'&limit=5')->assertOk()->json('data');
    expect($recent)->toHaveCount(1)->and($recent[0])->toHaveKeys(['id', 'type', 'title', 'comment', 'created_at']);

    $withStats = bsc($token, 'GET', 'persons?email=&phone='.urlencode($person['contact_numbers'][0]['value']).'&include=stats,lead')->assertOk()->json('data.0');
    expect($withStats['stats'])->toMatchArray(['calls' => 1, 'connected_calls' => 1, 'last_call_result' => 'Interested'])
        ->and($withStats['lead']['id'])->toBe($lead['id'])->and($withStats['last_activity_at'])->not->toBeNull();

    $companyId = Person::find($person['id'])->organization_id;
    $this->actingAs($user, 'user')->get(route('admin.workspace.leads.view', $companyId))->assertOk()
        ->assertSee('Outbound AI call · Maya Client')->assertSee('Interested')->assertSee('Wants a quote.')->assertSee('Hi there, send me a quote')->assertSee('https://blacksync.si/calls/1');
});

it('pages with an opaque cursor and rate limits with Retry-After', function () {
    [, $token] = bscToken();
    foreach (range(1, 3) as $i) {
        bsc($token, 'POST', 'persons', ['name' => 'Page '.$i, 'emails' => [uniqid('p').'@example.test']])->assertCreated();
    }
    $page = bsc($token, 'GET', 'persons?limit=2&order=created_at_desc')->assertOk()->json();
    expect($page['data'])->toHaveCount(2)->and($page['meta']['next_cursor'])->toBeString();
    $next = bsc($token, 'GET', 'persons?limit=2&order=created_at_desc&cursor='.$page['meta']['next_cursor'])->assertOk()->json('data');
    expect(collect($next)->pluck('id')->intersect(collect($page['data'])->pluck('id')))->toBeEmpty();
    bsc($token, 'GET', 'persons?limit=101')->assertStatus(422);
    bsc($token, 'GET', 'persons?cursor=nope')->assertStatus(422);

    RateLimiter::for('blacksync-api', fn ($r) => Limit::perMinute(1)->by('test-'.$r->bearerToken()));
    bsc($token, 'GET', 'tags')->assertOk();
    bsc($token, 'GET', 'tags')->assertStatus(429)->assertHeader('Retry-After')->assertJsonStructure(['message']);
});
