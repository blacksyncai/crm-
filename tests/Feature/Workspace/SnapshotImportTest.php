<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Webkul\Workspace\Models\Integration;

uses(DatabaseTransactions::class);

it('imports distinct source contacts and pipelines once without sending mail', function () {
    getDefaultAdmin();
    Mail::fake();
    $key = uniqid('snapshot-');
    $payload = [
        'companies' => [
            ['id' => $key.'-company-a', 'name' => $key.' A', 'owner' => null],
            ['id' => $key.'-company-b', 'name' => $key.' B', 'owner' => null],
        ],
        'contacts' => [
            ['id' => $key.'-contact-a', 'company_id' => $key.'-company-a', 'name' => 'First contact', 'emails' => [$key.'@example.test']],
            ['id' => $key.'-contact-b', 'company_id' => $key.'-company-b', 'name' => 'Second contact', 'emails' => [$key.'@example.test']],
        ],
        'deals' => [
            ['id' => $key.'-deal-a', 'company_id' => $key.'-company-a', 'contact_id' => $key.'-contact-a', 'pipeline' => 'SMB Sales', 'stage' => 'New Prospect', 'value' => 0],
            ['id' => $key.'-deal-b', 'company_id' => $key.'-company-b', 'contact_id' => $key.'-contact-b', 'pipeline' => 'Inbound / Front Desk AI', 'stage' => 'Qualified', 'value' => 1250],
        ],
        'pipelines' => [
            ['name' => 'SMB Sales', 'stages' => [['name' => 'New Prospect', 'state' => 'open']]],
            ['name' => 'Inbound / Front Desk AI', 'stages' => [['name' => 'Qualified', 'state' => 'open']]],
        ],
    ];
    $file = tempnam(sys_get_temp_dir(), 'crm-snapshot');
    file_put_contents($file, json_encode($payload));
    try {
        expect(Artisan::call('workspace:import-snapshot', ['file' => $file]))->toBe(0);
        $links = DB::table('workspace_sync_links')->whereIn('external_id', [$key.'-contact-a', $key.'-contact-b'])->get();
        expect($links->pluck('entity_id')->unique())->toHaveCount(2);
        $lead = DB::table('leads')->where('person_id', $links->last()->entity_id)->first();
        expect((float) $lead->lead_value)->toBe(1250.0)
            ->and(DB::table('lead_pipelines')->where('id', $lead->lead_pipeline_id)->value('name'))->toBe('Inbound / Front Desk AI');
        $before = DB::table('workspace_sync_links')->count();
        expect(Artisan::call('workspace:import-snapshot', ['file' => $file]))->toBe(0)
            ->and(DB::table('workspace_sync_links')->count())->toBe($before);
        Mail::assertNothingSent();
    } finally {
        unlink($file);
    }
});

it('rolls back incomplete snapshot imports', function () {
    getDefaultAdmin();
    $count = Integration::query()->count();
    $file = tempnam(sys_get_temp_dir(), 'crm-snapshot');
    file_put_contents($file, json_encode([
        'companies' => [['id' => uniqid('invalid-'), 'name' => '', 'owner' => null]],
        'contacts' => [], 'deals' => [], 'pipelines' => [],
    ]));
    try {
        expect(fn () => Artisan::call('workspace:import-snapshot', ['file' => $file]))->toThrow(RuntimeException::class);
        expect(Integration::query()->count())->toBe($count);
    } finally {
        unlink($file);
    }
});
