<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;
use Webkul\Workspace\Ai\OpportunityAgent;
use Webkul\Workspace\Models\BlacksyncFit;
use Webkul\Workspace\Services\WebsiteScanner;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['workspace.ai.key' => null]);
    WebsiteScanner::$resolver = fn () => '93.184.216.34';
});

afterEach(fn () => WebsiteScanner::$resolver = null);

const REALTY_HTML = <<<'HTML'
<html><head><title>Acme Realty | Homes for sale in Austin</title>
<meta name="description" content="Austin real estate team helping buyers and sellers.">
<script src="//js.hs-scripts.com/123.js"></script><script>fbq('init', '1');</script></head>
<body><h1>Find your next home</h1><p>Austin's top real estate brokerage. Browse listings.</p>
<a href="tel:+15125550100">Call us</a><form action="/contact"><input name="email"></form></body></html>
HTML;

function blacksyncUser(string $scope = 'global', string $type = 'all', array $permissions = []): User
{
    $role = Role::create(['name' => 'bs-'.uniqid(), 'description' => 'test', 'permission_type' => $type, 'permissions' => $type === 'all' ? null : $permissions]);

    return User::create(['name' => 'Rep '.uniqid(), 'email' => uniqid('rep-').'@example.test', 'password' => Hash::make('a-strong-password'), 'status' => 1, 'view_permission' => $scope, 'role_id' => $role->id]);
}

function blacksyncCompany(User $owner, string $domain = 'acmerealty.com'): Organization
{
    $organization = Organization::create(['name' => 'Acme Realty '.uniqid(), 'user_id' => $owner->id]);

    Person::create([
        'name' => 'Dana Broker',
        'job_title' => 'Team lead',
        'emails' => [['value' => 'dana@'.$domain, 'label' => 'work']],
        'contact_numbers' => [['value' => '+15125550100', 'label' => 'work']],
        'organization_id' => $organization->id,
        'user_id' => $owner->id,
    ]);

    return $organization->fresh('persons');
}

it('reads tools, industry and lead capture from a homepage', function () {
    $signals = app(WebsiteScanner::class)->read(REALTY_HTML);

    expect($signals['tools'])->toHaveKeys(['hubspot', 'meta_pixel'])
        ->and(array_key_first($signals['industries']))->toBe('real_estate')
        ->and($signals['phone_links'])->toBe(1)
        ->and($signals['forms'])->toBe(1)
        ->and($signals['title'])->toContain('Acme Realty');
});

it('picks the company domain from business emails, never free mail or test domains', function () {
    $scanner = app(WebsiteScanner::class);

    expect($scanner->domainFor(null, ['a@gmail.com', 'b@acme.com', 'c@acme.com', 'd@other.com']))->toBe('acme.com')
        ->and($scanner->domainFor('https://www.Example-Site.io/about', ['a@acme.com']))->toBe('example-site.io')
        ->and($scanner->domainFor(null, ['a@gmail.com', 'b@company.test']))->toBeNull()
        ->and($scanner->domainFor(null, [], 'bigroofing.com'))->toBe('bigroofing.com')
        ->and($scanner->host('http://127.0.0.1/admin'))->toBeNull();
});

it('refuses to fetch websites that resolve to private addresses', function () {
    WebsiteScanner::$resolver = fn () => '10.0.0.5';

    Http::preventStrayRequests();
    Http::fake();

    $result = app(WebsiteScanner::class)->scan('internal-looking.com');

    expect($result['ok'])->toBeFalse()
        ->and($result['error'])->toContain('not public');

    Http::assertNothingSent();
});

it('checks every redirect hop', function () {
    Http::fake([
        'https://acmerealty.com' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        'http://acmerealty.com' => Http::response('', 301, ['Location' => 'http://localhost/admin']),
    ]);

    $result = app(WebsiteScanner::class)->scan('acmerealty.com');

    expect($result['ok'])->toBeFalse();

    Http::assertSentCount(2);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '169.254') || str_contains($request->url(), 'localhost'));
});

it('scores a strong fit without AI and tells the owner once in the daily digest', function () {
    Http::fake(['https://acmerealty.com' => Http::response(REALTY_HTML)]);

    $rep = blacksyncUser();
    $organization = blacksyncCompany($rep);

    $fit = app(OpportunityAgent::class)->analyze($organization, getDefaultAdmin()->id);

    expect($fit->source)->toBe('rules')
        ->and($fit->website)->toBe('acmerealty.com')
        ->and($fit->score)->toBeGreaterThanOrEqual(75)
        ->and($fit->fit)->toBe('hot')
        ->and(collect($fit->analysis['integration_points'])->pluck('system'))->toContain('HubSpot')
        ->and(collect($fit->analysis['use_cases'])->pluck('title'))->toContain('Speed to lead')
        ->and($fit->signals['crm']['contacts'])->toBe(1);

    // No alert per company: the owner hears once, in the daily digest.
    expect(DB::table('notifications')->where('user_id', $rep->id)->where('action', 'blacksync_hot')->count())->toBe(0);

    app(OpportunityAgent::class)->analyze($organization->fresh('persons'), getDefaultAdmin()->id);
    test()->artisan('workspace:hot-fits-digest')->assertSuccessful();
    test()->artisan('workspace:hot-fits-digest')->assertSuccessful();

    $digest = DB::table('notifications')->where('user_id', $rep->id)->where('action', 'blacksync_hot')->get();
    expect($digest)->toHaveCount(1)
        ->and($digest->first()->title)->toBe('1 new hot BlackSync fit')
        ->and($digest->first()->description)->toContain($organization->name);
});

it('caps the score when nothing is known about a company', function () {
    Http::fake();

    $organization = Organization::create(['name' => 'Mystery Holdings '.uniqid(), 'user_id' => getDefaultAdmin()->id]);

    $fit = app(OpportunityAgent::class)->analyze($organization);

    expect($fit->score)->toBeLessThanOrEqual(40)
        ->and($fit->analysis['confidence'])->toBe('low');
});

it('uses Mistral for a tailored analysis when configured', function () {
    config(['workspace.ai.key' => 'test-mistral']);

    Http::fake([
        'https://acmerealty.com' => Http::response(REALTY_HTML),
        'api.mistral.ai/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'score' => 91,
            'summary' => 'Austin brokerage running HubSpot and Meta ads.',
            'use_cases' => [['title' => 'Speed to lead', 'why' => 'Call Meta ad leads instantly.']],
            'integration_points' => [['system' => 'HubSpot', 'how' => 'Log calls to HubSpot.']],
            'pitch' => 'Your ad leads go cold in minutes.',
            'first_step' => 'Book a demo with Dana.',
            'objections' => ['Already have ISAs'],
            'decision_maker' => 'Dana Broker',
            'confidence' => 'high',
        ])]]]]),
    ]);

    $fit = app(OpportunityAgent::class)->analyze(blacksyncCompany(getDefaultAdmin()), getDefaultAdmin()->id);

    expect($fit->source)->toBe('ai')
        ->and($fit->score)->toBe(91)
        ->and($fit->analysis['decision_maker'])->toBe('Dana Broker')
        ->and($fit->analysis['pitch'])->toBe('Your ad leads go cold in minutes.')
        ->and($fit->signals['rule_score'])->toBeGreaterThan(0);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'mistral') && str_contains($request['messages'][0]['content'], 'AI phone agents'));
});

it('falls back to the rule score when the AI call fails', function () {
    config(['workspace.ai.key' => 'test-mistral']);

    Http::fake([
        'https://acmerealty.com' => Http::response(REALTY_HTML),
        'api.mistral.ai/*' => Http::response(['message' => 'down'], 500),
    ]);

    $fit = app(OpportunityAgent::class)->analyze(blacksyncCompany(getDefaultAdmin()));

    expect($fit->source)->toBe('rules')
        ->and($fit->score)->toBeGreaterThan(0)
        ->and($fit->error)->toContain('AI:');
});

it('shows the opportunity board and analyzes from the lead page', function () {
    Http::fake(['https://acmerealty.com' => Http::response(REALTY_HTML)]);

    $organization = blacksyncCompany(getDefaultAdmin());

    test()->actingAs(getDefaultAdmin(), 'user')
        ->get(route('admin.workspace.leads.view', $organization->id))
        ->assertOk()
        ->assertSee('BlackSync fit');

    test()->postJson(route('admin.workspace.blacksync.analyze', $organization->id), ['website' => 'https://acmerealty.com/'])
        ->assertOk()
        ->assertJsonPath('fit.fit', 'hot')
        ->assertJsonPath('fit.website', 'acmerealty.com');

    test()->get(route('admin.workspace.blacksync.index', ['fit' => 'hot']))
        ->assertOk()
        ->assertSee($organization->name)
        ->assertSee('Speed to lead');

    test()->get(route('admin.workspace.blacksync.index', ['fit' => 'pending']))
        ->assertOk()
        ->assertDontSee($organization->name);
});

it('keeps analysis inside the user\'s data scope', function () {
    Http::fake();

    $organization = blacksyncCompany(getDefaultAdmin());

    $rep = blacksyncUser('individual', 'custom', ['workspace', 'workspace.edit']);

    test()->actingAs($rep, 'user')
        ->postJson(route('admin.workspace.blacksync.analyze', $organization->id))
        ->assertUnauthorized();

    test()->get(route('admin.workspace.blacksync.index'))
        ->assertOk()
        ->assertDontSee($organization->name);

    test()->postJson(route('admin.workspace.blacksync.scan'))->assertOk();

    test()->actingAs(blacksyncUser('global', 'custom', ['workspace']), 'user')
        ->postJson(route('admin.workspace.blacksync.scan'))
        ->assertUnauthorized();
});

it('scans companies that were never analyzed', function () {
    Http::fake(['*' => Http::response('<html><title>x</title></html>')]);

    $organization = blacksyncCompany(getDefaultAdmin());

    BlacksyncFit::query()->where('organization_id', '!=', $organization->id)->update(['analyzed_at' => now()]);

    DB::table('organizations')->where('id', $organization->id)->update(['updated_at' => now()->addMinute()]);

    Artisan::call('workspace:blacksync-scan', ['--limit' => 1, '--now' => true]);

    expect(BlacksyncFit::find($organization->id)?->score)->not->toBeNull();
});
