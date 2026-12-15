<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Webkul\Contact\Models\Organization;
use Webkul\Contact\Models\Person;
use Webkul\User\Models\User;
use Webkul\Workspace\Jobs\EnrichContactPhoto;
use Webkul\Workspace\Platform\AssetResolver;
use Webkul\Workspace\Platform\AssetSync;
use Webkul\Workspace\Repositories\LeadProfileRepository;
use Webkul\Workspace\Services\WebsiteScanner;

uses(DatabaseTransactions::class);
beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    WebsiteScanner::$resolver = fn ($host) => '8.8.8.8';
});
afterEach(function () {
    WebsiteScanner::$resolver = null;
});
function logoTestPng(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j8lEAAAAASUVORK5CYII=');
}

it('prefers declared company logos and icons rather than arbitrary page cover images', function () {
    $html = '<html><head><meta property="og:image" content="/random-cover.jpg"><link rel="icon" href="/icon.png"><link rel="apple-touch-icon" href="/touch.png"><script type="application/ld+json">{"@type":"Organization","logo":{"url":"/brand.png"}}</script></head></html>';
    $candidates = app(AssetResolver::class)->candidates($html, 'https://company.com/');
    expect(array_column($candidates, 'url'))->toBe(['https://company.com/brand.png', 'https://company.com/touch.png', 'https://company.com/icon.png']);
});

it('downloads and stores a verified declared image in durable encrypted storage', function () {
    $company = Organization::create(['name' => uniqid('Image test '), 'user_id' => getDefaultAdmin()->id]);
    app(LeadProfileRepository::class)->create(['organization_id' => $company->id, 'domain' => 'company.com']);
    Http::fake(['https://company.com/' => Http::response('<html><link rel="apple-touch-icon" href="/touch.png"></html>'), 'https://company.com/touch.png' => Http::response(logoTestPng(), 200, ['Content-Type' => 'image/png'])]);
    app(AssetResolver::class)->company($company->id);
    $asset = DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $company->id)->first();
    expect($asset->status)->toBe('ready');
    expect($asset->source)->toBe('website_icon');
    expect(base64_decode(Crypt::decryptString($asset->content)))->toBe(logoTestPng());
    Http::assertSentCount(2);
});

it('does not overwrite manual images or repeatedly enqueue a pending refresh', function () {
    $company = Organization::create(['name' => uniqid('Manual image '), 'user_id' => getDefaultAdmin()->id]);
    $sync = app(AssetSync::class);
    expect($sync->queue([$company->id], true))->toBe(1);
    expect($sync->queue([$company->id], true))->toBe(0);
    DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $company->id)->update(['source' => 'manual', 'status' => 'ready']);
    expect($sync->queue([$company->id], true))->toBe(0);
    app(AssetResolver::class)->company($company->id);
    Http::assertNothingSent();
});

it('keeps manual photos authoritative even when the website request was already in flight', function () {
    $company = Organization::create(['name' => uniqid('Image race '), 'user_id' => getDefaultAdmin()->id]);
    app(LeadProfileRepository::class)->create(['organization_id' => $company->id, 'domain' => 'company.com']);
    Http::fake(function ($request) use ($company) {
        if (str_ends_with($request->url(), '/')) {
            return Http::response('<html><link rel="icon" href="/icon.png"></html>');
        }
        DB::table('workspace_assets')->updateOrInsert(['entity_type' => 'organization', 'entity_id' => $company->id], app(AssetResolver::class)->store(logoTestPng()) + ['source' => 'manual', 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);

        return Http::response(logoTestPng(), 200, ['Content-Type' => 'image/png']);
    });
    app(AssetResolver::class)->company($company->id);
    expect(DB::table('workspace_assets')->where('entity_type', 'organization')->where('entity_id', $company->id)->value('source'))->toBe('manual');
});

it('imports only an explicitly supplied contact photo and serves it privately', function () {
    $person = Person::create(['name' => uniqid('Contact photo '), 'user_id' => getDefaultAdmin()->id, 'emails' => [['value' => uniqid().'@example.test', 'label' => 'work']], 'contact_numbers' => []]);
    Http::fake(['https://photos.com/photo.png' => Http::response(logoTestPng(), 200, ['Content-Type' => 'image/png'])]);
    (new EnrichContactPhoto($person->id, 'https://photos.com/photo.png'))->handle(app(AssetResolver::class));
    $asset = DB::table('workspace_assets')->where('entity_type', 'person')->where('entity_id', $person->id)->first();
    expect($asset->source)->toBe('provider_photo');
    expect($asset->source_url)->toBeNull();
    test()->actingAs(getDefaultAdmin(), 'user')->get(route('admin.workspace.assets.show', ['person', $person->id]))->assertOk()->assertHeader('Content-Type', 'image/png');
});

it('returns only authorized image URLs and never includes image bytes in sync status', function () {
    $user = User::create(['name' => 'Scoped image user', 'email' => uniqid().'@example.test', 'password' => bcrypt('test-only'), 'role_id' => getDefaultAdmin()->role_id, 'status' => 1, 'view_permission' => 'individual']);
    $own = Organization::create(['name' => uniqid('Own image '), 'user_id' => $user->id]);
    $foreign = Organization::create(['name' => uniqid('Other image '), 'user_id' => getDefaultAdmin()->id]);
    foreach ([$own, $foreign] as $company) {
        DB::table('workspace_assets')->insert(app(AssetResolver::class)->store(logoTestPng()) + ['entity_type' => 'organization', 'entity_id' => $company->id, 'source' => 'manual', 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
    }
    $response = test()->actingAs($user, 'user')->getJson(route('admin.workspace.assets.status', ['entity' => 'organization', 'ids' => [$own->id, $foreign->id]]))->assertOk()->assertJsonPath('available', 1)->assertJsonPath('total', 1);
    expect(array_keys($response->json('images')))->toBe([$own->id]);
    expect($response->getContent())->not->toContain(base64_encode(logoTestPng()));
});

it('changes the image version when bytes change even within the same timestamp', function () {
    $company = Organization::create(['name' => uniqid('Versioned image '), 'user_id' => getDefaultAdmin()->id]);
    $key = ['entity_type' => 'organization', 'entity_id' => $company->id];
    DB::table('workspace_assets')->insert($key + app(AssetResolver::class)->store(logoTestPng()) + ['source' => 'manual', 'status' => 'ready', 'created_at' => now(), 'updated_at' => now()]);
    test()->actingAs(getDefaultAdmin(), 'user');
    $query = ['entity' => 'organization', 'ids' => [$company->id]];
    $first = test()->getJson(route('admin.workspace.assets.status', $query))->assertOk()->json('images.'.$company->id);
    DB::table('workspace_assets')->where($key)->update(app(AssetResolver::class)->store(logoTestPng()."\n"));
    $second = test()->getJson(route('admin.workspace.assets.status', $query))->assertOk()->json('images.'.$company->id);
    expect($second)->not->toBe($first);
});

it('resizes a large real image before storing an avatar', function () {
    if (! function_exists('imagecreatetruecolor')) {
        test()->markTestSkipped('GD is required for image normalization.');
    }
    $image = imagecreatetruecolor(800, 400);
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    imagedestroy($image);
    $asset = app(AssetResolver::class)->store($bytes);
    $stored = base64_decode(Crypt::decryptString($asset['content']));
    $size = getimagesizefromstring($stored);
    expect($size[0])->toBe(256);
    expect($size[1])->toBe(128);
});

it('rejects a non-raster photo with a useful validation response', function () {
    $person = Person::create(['name' => uniqid('Invalid photo '), 'user_id' => getDefaultAdmin()->id, 'emails' => [['value' => uniqid().'@example.test', 'label' => 'work']], 'contact_numbers' => []]);
    $file = UploadedFile::fake()->createWithContent('image.svg', '<svg onload="alert(1)"></svg>');
    test()->actingAs(getDefaultAdmin(), 'user')->postJson(route('admin.workspace.assets.save', ['person', $person->id]), ['action' => 'upload', 'image' => $file])->assertUnprocessable()->assertJsonValidationErrors('image');
});
