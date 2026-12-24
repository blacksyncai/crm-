<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Platform\DriveSync;
use Webkul\Workspace\Platform\GoogleDrive;
use Webkul\Workspace\Platform\IntegrationException;
use Webkul\Workspace\Services\Connections;

uses(DatabaseTransactions::class);

function driveAccount(?int $userId = null): Connection
{
    return Connection::query()->create(['kind' => GoogleDrive::KIND, 'provider' => 'google', 'user_id' => $userId ?? getDefaultAdmin()->id, 'address' => 'lists@example.test', 'status' => 'connected',
        'credentials' => ['access_token' => 'test-token', 'refresh_token' => 'test-refresh', 'expires_at' => time() + 3600]]);
}

/** A fake Drive with one Sheet whose rows the test can change between syncs. */
function fakeDrive(array &$sheet, string $version = '1'): void
{
    Http::fake(function ($request) use (&$sheet, &$version) {
        $url = $request->url();

        return match (true) {
            str_contains($url, '/drive/v3/drives') => Http::response(['drives' => [['id' => 'team1', 'name' => 'Sales Team']]]),
            str_contains($url, '/drive/v3/files/sheet1?') || str_ends_with(parse_url($url, PHP_URL_PATH), '/files/sheet1') => Http::response(['id' => 'sheet1', 'name' => 'Q1 prospects', 'mimeType' => GoogleDrive::SHEET, 'modifiedTime' => '2026-12-20T10:00:00Z', 'version' => $sheet['version'] ?? '1', 'webViewLink' => 'https://docs.google.com/spreadsheets/d/sheet1']),
            str_contains($url, '/drive/v3/files') => Http::response(['files' => [
                ['id' => 'folder1', 'name' => 'Lists', 'mimeType' => GoogleDrive::FOLDER],
                ['id' => 'sheet1', 'name' => 'Q1 prospects', 'mimeType' => GoogleDrive::SHEET, 'modifiedTime' => '2026-12-20T10:00:00Z', 'version' => '1'],
                ['id' => 'pic1', 'name' => 'logo.png', 'mimeType' => 'image/png'],
            ]]),
            str_contains($url, '/values/') => Http::response(['values' => $sheet['rows']]),
            str_contains($url, 'sheets.googleapis.com') => Http::response(['sheets' => [['properties' => ['title' => 'Leads']], ['properties' => ['title' => 'Old']]]]),
            default => Http::response([], 404),
        };
    });
}

it('lists Drive folders and list files, and guesses the columns of a sheet', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $account = driveAccount();
    $sheet = ['rows' => [['First Name', 'Last Name', 'Email', 'Mobile', 'Company', 'Favorite color'], ['Ada', 'Lovelace', 'ada@example.test', '(734) 555-0101', 'Engines Inc', 'Blue']]];
    fakeDrive($sheet);

    $browse = $this->getJson(route('admin.workspace.drive.browse', ['account' => $account->id]))->assertOk();
    expect(collect($browse->json('files'))->pluck('kind', 'name')->all())->toBe(['Lists' => 'folder', 'Q1 prospects' => 'list', 'logo.png' => 'other'])
        ->and($browse->json('drives.0.name'))->toBe('Sales Team');

    $preview = $this->getJson(route('admin.workspace.drive.preview', ['account' => $account->id, 'file' => 'sheet1']))->assertOk();
    expect($preview->json('tabs'))->toBe(['Leads', 'Old'])->and($preview->json('count'))->toBe(1)
        ->and($preview->json('mapping'))->toBe(['0' => 'first_name', '1' => 'last_name', '2' => 'email', '3' => 'phone', '4' => 'company']);
});

it('syncs a sheet into leads and contacts, updates changed rows and never duplicates', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $admin = getDefaultAdmin();
    $account = driveAccount();
    $tag = Str::lower(Str::random(6));
    $sheet = ['version' => '1', 'rows' => [
        ['Name', 'Email', 'Phone', 'Company', 'Title', 'Source list'],
        ['Grace Hopper', "grace-{$tag}@example.test", '734-555-0199', "Navy Labs {$tag}", 'Admiral', 'Expo'],
        ['Alan Turing', "alan-{$tag}@example.test", '', '', '', 'Expo'],
        ['Nobody', '', '', '', '', 'No way to tell who this is'],
    ]];
    fakeDrive($sheet);
    $notificationsBefore = DB::table('notifications')->where('user_id', $admin->id)->count();

    $this->postJson(route('admin.workspace.drive.store'), ['account' => $account->id, 'file' => 'sheet1', 'tab' => 'Leads', 'owner_id' => $admin->id, 'interval' => 60,
        'mapping' => ['0' => 'name', '1' => 'email', '2' => 'phone', '3' => 'company', '4' => 'title']])->assertOk();

    $source = Record::query()->where('kind', DriveSync::KIND)->latest('id')->first();
    expect($source->data['last_run'])->toMatchArray(['created' => 2, 'skipped' => 1, 'updated' => 0])
        ->and($source->status)->toBe('active')->and($source->due_at)->not->toBeNull();
    $grace = DB::table('persons')->where('emails', 'like', "%grace-{$tag}%")->first();
    expect($grace->name)->toBe('Grace Hopper')->and($grace->job_title)->toBe('Admiral')
        ->and($grace->contact_numbers)->toContain('+17345550199')
        ->and(DB::table('organizations')->where('id', $grace->organization_id)->value('name'))->toBe("Navy Labs {$tag}");
    // A company-less row becomes its own lead, named after the person.
    $alan = DB::table('persons')->where('emails', 'like', "%alan-{$tag}%")->first();
    expect(DB::table('organizations')->where('id', $alan->organization_id)->value('name'))->toBe('Alan Turing');
    // Extra columns are kept on a note; one summary notification instead of a ping per lead.
    expect(DB::table('activities')->where('title', 'Imported from Q1 prospects')->where('comment', 'like', '%Source list: Expo%')->count())->toBe(2)
        ->and(DB::table('notifications')->where('user_id', $admin->id)->count() - $notificationsBefore)->toBe(1);

    // Same file version again: nothing is read or changed.
    app(DriveSync::class)->sync($source->fresh());
    expect($source->fresh()->data['last_run'])->toMatchArray(['created' => 0, 'updated' => 0]);

    // The sheet changes: one row edited, one row added. The edit updates; the new row is created; nothing doubles.
    $sheet['version'] = '2';
    $sheet['rows'][1][4] = 'Rear Admiral';
    $sheet['rows'][] = ['Katherine Johnson', "kj-{$tag}@example.test", '', "Navy Labs {$tag}", 'Mathematician', 'Expo'];
    app(DriveSync::class)->sync($source->fresh());
    expect($source->fresh()->data['last_run'])->toMatchArray(['created' => 1, 'updated' => 1, 'unchanged' => 1])
        ->and(DB::table('persons')->where('emails', 'like', "%grace-{$tag}%")->count())->toBe(1)
        ->and(DB::table('persons')->where('emails', 'like', "%grace-{$tag}%")->value('job_title'))->toBe('Rear Admiral')
        ->and(DB::table('organizations')->where('name', "Navy Labs {$tag}")->count())->toBe(1)
        ->and(DB::table('persons')->where('emails', 'like', "%kj-{$tag}%")->value('organization_id'))->toBe($grace->organization_id);
});

it('leaves a teammate\'s contact alone and can add a deal for each new lead', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $admin = getDefaultAdmin();
    $role = DB::table('roles')->where('permission_type', 'all')->value('id');
    $mate = DB::table('users')->insertGetId(['name' => 'Teammate', 'email' => uniqid('mate').'@example.test', 'password' => bcrypt(Str::random(20)), 'status' => 1, 'role_id' => $role, 'view_permission' => 'global', 'created_at' => now(), 'updated_at' => now()]);
    $tag = Str::lower(Str::random(6));
    $org = app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => "Mate Co {$tag}", 'user_id' => $mate]);
    app(PersonRepository::class)->create(['entity_type' => 'persons', 'name' => 'Old Name', 'organization_id' => $org->id, 'user_id' => $mate, 'emails' => [['value' => "taken-{$tag}@example.test", 'label' => 'work']], 'contact_numbers' => []]);
    $pipeline = DB::table('lead_pipelines')->value('id');
    $account = driveAccount();
    $sheet = ['rows' => [['Email', 'Name'], ["taken-{$tag}@example.test", 'New Name'], ["fresh-{$tag}@example.test", 'Fresh Person']]];
    fakeDrive($sheet);

    $this->postJson(route('admin.workspace.drive.store'), ['account' => $account->id, 'file' => 'sheet1', 'owner_id' => $admin->id, 'interval' => 0, 'pipeline_id' => $pipeline, 'mapping' => ['0' => 'email', '1' => 'name']])->assertOk();

    $source = Record::query()->where('kind', DriveSync::KIND)->latest('id')->first();
    expect($source->data['last_run'])->toMatchArray(['created' => 1, 'teammate' => 1])->and($source->due_at)->toBeNull()
        ->and(DB::table('persons')->where('emails', 'like', "%taken-{$tag}%")->value('name'))->toBe('Old Name');
    $fresh = DB::table('persons')->where('emails', 'like', "%fresh-{$tag}%")->first();
    expect(DB::table('leads')->where('person_id', $fresh->id)->where('lead_pipeline_id', $pipeline)->count())->toBe(1);
});

it('needs a column to tell people apart and refuses the same list twice', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $account = driveAccount();
    $sheet = ['rows' => [['Name', 'Email'], ['A', 'a@example.test']]];
    fakeDrive($sheet);

    $this->postJson(route('admin.workspace.drive.store'), ['account' => $account->id, 'file' => 'sheet1', 'owner_id' => getDefaultAdmin()->id, 'interval' => 60, 'mapping' => ['0' => 'name']])->assertJsonValidationErrors('mapping');
    $this->postJson(route('admin.workspace.drive.store'), ['account' => $account->id, 'file' => 'sheet1', 'owner_id' => getDefaultAdmin()->id, 'interval' => 60, 'mapping' => ['0' => 'email', '1' => 'email']])->assertJsonValidationErrors('mapping');
    $this->postJson(route('admin.workspace.drive.store'), ['account' => $account->id, 'file' => 'sheet1', 'owner_id' => getDefaultAdmin()->id, 'interval' => 60, 'mapping' => ['1' => 'email']])->assertOk();
    $this->postJson(route('admin.workspace.drive.store'), ['account' => $account->id, 'file' => 'sheet1', 'owner_id' => getDefaultAdmin()->id, 'interval' => 60, 'mapping' => ['1' => 'email']])->assertJsonValidationErrors('file');
});

it('reads CSV, Excel-style US phones and Google Doc tables', function () {
    $drive = app(GoogleDrive::class);
    expect($drive->csv("\xEF\xBB\xBFName;Email\nAda;ada@example.test\n"))->toBe([['Name', 'Email'], ['Ada', 'ada@example.test']])
        ->and(DriveSync::phone('(734) 972-8569'))->toBe('+17349728569')
        ->and(DriveSync::phone('1-734-972-8569 ext 22'))->toBe('+17349728569')
        ->and(DriveSync::phone('+44 20 7946 0958'))->toBe('+442079460958')
        ->and(DriveSync::phone('12'))->toBeNull();

    $account = driveAccount();
    Http::fake(fn ($request) => Http::response(str_contains($request->url(), 'doc1')
        ? '<html><body><p>Intro</p><table><tr><td>Name</td><td>Email</td></tr><tr><td>Ada  L</td><td>ada@example.test</td></tr></table></body></html>'
        : '<html><body><p>No table</p></body></html>'));
    expect($drive->rows($account, ['id' => 'doc1', 'mime' => GoogleDrive::DOC]))->toBe([['Name', 'Email'], ['Ada L', 'ada@example.test']]);

    expect(fn () => $drive->rows($account, ['id' => 'doc2', 'mime' => GoogleDrive::DOC]))->toThrow(IntegrationException::class, 'no table');
});

it('marks a list that lost access, and explains a turned-off API', function () {
    $account = driveAccount();
    $source = Record::query()->create(['kind' => DriveSync::KIND, 'user_id' => getDefaultAdmin()->id, 'title' => 'Gone', 'status' => 'active', 'external_key' => 'drive:test-'.uniqid(), 'data' => ['connection_id' => $account->id, 'file_id' => 'gone', 'type' => 'file', 'interval' => 60]]);
    Http::fake(['*' => Http::response(['error' => ['errors' => [['reason' => 'accessNotConfigured']], 'code' => 403]], 403)]);

    app(DriveSync::class)->sync($source);

    expect($source->fresh()->status)->toBe('error')->and($source->fresh()->data['last_error'])->toContain('Google Drive API is turned off');
});

it('asks Google for read-only Drive access and shows Drive in Settings and the Integrations hub', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    app(Connections::class)->saveSettings('google', ['client_id' => 'test-client.apps.googleusercontent.com', 'client_secret' => 'test-secret']);

    $redirect = $this->get(route('admin.workspace.mailboxes.connect', ['google', 'drive' => 1]))->assertRedirect();
    expect(urldecode($redirect->headers->get('Location')))->toContain('https://www.googleapis.com/auth/drive.readonly')->not->toContain('gmail');

    $this->get(route('admin.workspace.drive.index'))->assertOk()->assertSee('Connect Google Drive')->assertSee('only reads your Drive');
    driveAccount();
    $this->get(route('admin.workspace.hub.index'))->assertOk()->assertSee('Google Drive and Sheets')->assertSee('Connected, no lists yet');
    $this->get(route('admin.workspace.drive.index'))->assertOk()->assertSee('lists@example.test')->assertSee('Pick a list to sync');
});
