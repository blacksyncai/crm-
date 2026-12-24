<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Platform\NameTidier;

uses(DatabaseTransactions::class);

function tidyOrg(string $name): int
{
    return DB::table('organizations')->insertGetId(['name' => $name, 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()]);
}

function tidyPerson(string $name, ?int $org, array $emails = []): int
{
    return DB::table('persons')->insertGetId(['name' => $name, 'organization_id' => $org, 'emails' => json_encode(array_map(fn ($e) => ['value' => $e, 'label' => 'work'], $emails)), 'contact_numbers' => json_encode([]), 'user_id' => getDefaultAdmin()->id, 'created_at' => now(), 'updated_at' => now()]);
}

it('recognises placeholder names and reads names only from good information', function () {
    expect(NameTidier::isPhoneName('+1 281-547-2707'))->toBeTrue()
        ->and(NameTidier::isPhoneName('Ben Lalez'))->toBeFalse()
        ->and(NameTidier::isPlaceholderCompany('Close lead 1tdKMhoZ — +12815472707'))->toBeTrue()
        ->and(NameTidier::isPlaceholderCompany('Close Brothers Realty'))->toBeFalse()
        ->and(NameTidier::withoutImportId('Lucas — zlrA7juE'))->toBe('Lucas')
        ->and(NameTidier::withoutImportId('Ram Real Estate Group — Rakesh Ram [izvL8FMw]'))->toBe('Ram Real Estate Group — Rakesh Ram')
        ->and(NameTidier::withoutImportId('Coldwell Banker — Beth Toomey'))->toBeNull()
        ->and(NameTidier::withoutImportId('Acme — Portland'))->toBeNull()
        ->and(NameTidier::nameFromEmail('ben.lalez@compass.com'))->toBe('Ben Lalez')
        ->and(NameTidier::nameFromEmail('info.sales@acme.com'))->toBeNull()
        ->and(NameTidier::nameFromEmail('jmcdanielsells@gmail.com'))->toBeNull()
        ->and(NameTidier::businessDomain('sal@corletolatinafh.com'))->toBe('corletolatinafh.com')
        ->and(NameTidier::businessDomain('x@gmail.com'))->toBeNull();
});

it('renames with old names kept, skips records without good information, and undoes', function () {
    $named = tidyOrg('Close lead AbCd1234 — +15125550100');
    $p1 = tidyPerson('+1 512-555-0100', $named, ['jane.doe@gmail.com']);
    $bare = tidyOrg('Close lead ZyXw9876 — +15125550199');
    $p2 = tidyPerson('+1 512-555-0199', $bare);
    $domain = tidyOrg('Close lead QwEr5678');
    tidyPerson('+1 512-555-0123', $domain, ['office@brightroofing.com']);
    $suffix = tidyOrg('Lucas — zlrA7juE');
    $real = tidyOrg('Real Company Inc');
    $dupA = tidyOrg('Premier Roofing — YE4RcxDI');
    $dupB = tidyOrg('Premier Roofing — iDd5yKqg');
    $lower = tidyOrg('+1 503-858-0587');
    tidyPerson('matthew isa hire', $lower);

    $tidier = app(NameTidier::class);
    $plan = collect($tidier->plan());
    expect(DB::table('organizations')->where('id', $named)->value('name'))->toBe('Close lead AbCd1234 — +15125550100');

    $batch = $tidier->apply($plan->all());
    expect(DB::table('persons')->where('id', $p1)->value('name'))->toBe('Jane Doe')
        ->and(DB::table('organizations')->where('id', $named)->value('name'))->toBe('Jane Doe')
        ->and(DB::table('organizations')->where('id', $domain)->value('name'))->toBe('brightroofing.com')
        ->and(DB::table('organizations')->where('id', $suffix)->value('name'))->toBe('Lucas')
        ->and(DB::table('organizations')->where('id', $bare)->value('name'))->toBe('Close lead ZyXw9876 — +15125550199')
        ->and(DB::table('persons')->where('id', $p2)->value('name'))->toBe('+1 512-555-0199')
        ->and(DB::table('organizations')->where('id', $real)->value('name'))->toBe('Real Company Inc')
        ->and(DB::table('organizations')->where('id', $dupA)->value('name'))->toBe('Premier Roofing — YE4RcxDI')
        ->and(DB::table('organizations')->where('id', $dupB)->value('name'))->toBe('Premier Roofing — iDd5yKqg')
        ->and(DB::table('organizations')->where('id', $lower)->value('name'))->toBe('+1 503-858-0587')
        ->and(DB::table('workspace_name_changes')->where('batch', $batch)->where('record_type', 'organization')->where('record_id', $named)->value('old_name'))->toBe('Close lead AbCd1234 — +15125550100');

    DB::table('organizations')->where('id', $suffix)->update(['name' => 'Lucas Realty']);
    $tidier->undo($batch);
    expect(DB::table('persons')->where('id', $p1)->value('name'))->toBe('+1 512-555-0100')
        ->and(DB::table('organizations')->where('id', $named)->value('name'))->toBe('Close lead AbCd1234 — +15125550100')
        ->and(DB::table('organizations')->where('id', $suffix)->value('name'))->toBe('Lucas Realty');
});

it('previews without changing anything', function () {
    $org = tidyOrg('Close lead PrEv1234');
    tidyPerson('+1 512-555-0111', $org, ['pat.lee@leeroofing.com']);
    test()->artisan('workspace:tidy-names', ['action' => 'preview'])->assertSuccessful();
    expect(DB::table('organizations')->where('id', $org)->value('name'))->toBe('Close lead PrEv1234');
});

it('matches deal titles to renamed companies, skips duplicates, and undoes', function () {
    $org = tidyOrg('Lucas — zlrA7juE');
    $person = tidyPerson('Lucas', $org, ['lucas@akgre.com']);
    $pipeline = DB::table('lead_pipelines')->value('id');
    $stage = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline)->value('id');
    $deal = fn (string $title) => DB::table('leads')->insertGetId(['title' => $title, 'person_id' => $person, 'user_id' => getDefaultAdmin()->id, 'lead_pipeline_id' => $pipeline, 'lead_pipeline_stage_id' => $stage, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $main = $deal('Lucas — zlrA7juE — SMB Sales');
    $clash = $deal('Lucas — zlrA7juE — Upsell');
    $deal('Lucas — Upsell');

    $tidier = app(NameTidier::class);
    $batch = $tidier->apply(collect($tidier->plan())->where('id', $org)->values()->all());
    test()->artisan('workspace:tidy-names', ['action' => 'deals', '--batch' => $batch])->assertSuccessful();
    expect(DB::table('leads')->where('id', $main)->value('title'))->toBe('Lucas — zlrA7juE — SMB Sales');

    $deals = $tidier->apply($tidier->dealPlan($batch));
    expect(DB::table('leads')->where('id', $main)->value('title'))->toBe('Lucas — SMB Sales')
        ->and(DB::table('leads')->where('id', $clash)->value('title'))->toBe('Lucas — zlrA7juE — Upsell');

    $tidier->undo($deals);
    expect(DB::table('leads')->where('id', $main)->value('title'))->toBe('Lucas — zlrA7juE — SMB Sales');
});
