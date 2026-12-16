<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\User\Models\User;
use Webkul\Workspace\Jobs\ImportDialerCsv;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Services\DialerCsv;

uses(DatabaseTransactions::class);
beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    test()->actingAs(getDefaultAdmin(), 'user');
});
function csvUpload(string $content)
{
    $pipeline = app(PipelineRepository::class)->getDefaultPipeline();
    $stage = $pipeline->stages()->whereNotIn('code', ['won', 'lost'])->first();

    return test()->post(route('admin.workspace.parallel.csv.upload'), ['pipeline' => $pipeline->id, 'stage' => $stage->id, 'csv' => UploadedFile::fake()->createWithContent('leads.csv', $content)]);
}
function csvPreviewRecord()
{
    return Record::where('kind', 'dialer_import')->latest('id')->firstOrFail();
}

it('previews encrypted CSV rows without creating records or making calls', function () {
    $before = Person::count();
    csvUpload("company,contact_name,email,phone\nCSV Company,Alice,alice@csv.test,+14155550881\nCSV Company,Alice,alice@csv.test,+14155550881\n")->assertRedirect();
    $record = csvPreviewRecord();
    expect($record->status)->toBe('preview');
    expect($record->data['valid'])->toBe(1);
    expect($record->data['skipped'])->toBe(1);
    expect($record->getRawOriginal('data'))->not->toContain('alice@csv.test');
    expect(Person::count())->toBe($before);
    Queue::assertNothingPushed();
    Http::assertNothingSent();
    test()->get(route('admin.workspace.parallel.csv.preview', $record->id))->assertOk()->assertSee('Review your leads')->assertSee('alice@csv.test');
});

it('imports confirmed rows into the chosen pipeline and reuses repeat imports', function () {
    $csv = "company,contact_name,email,phone\nCSV Company,Alice,alice@csv.test,+14155550881\nCSV Second,Bob,bob@csv.test,+14155550882\n";
    csvUpload($csv)->assertRedirect();
    $record = csvPreviewRecord();
    test()->post(route('admin.workspace.parallel.csv.commit', $record->id))->assertRedirect();
    Queue::assertPushed(ImportDialerCsv::class);
    expect(app(DialerCsv::class)->page($record->id))->toBeFalse();
    $record->refresh();
    expect($record->status)->toBe('completed');
    expect($record->data['created'])->toBe(2);
    expect($record->data)->not->toHaveKey('rows');
    $before = Lead::count();
    csvUpload($csv)->assertRedirect();
    $second = csvPreviewRecord();
    test()->post(route('admin.workspace.parallel.csv.commit', $second->id));
    app(DialerCsv::class)->page($second->id);
    expect(Lead::count())->toBe($before);
    expect($second->fresh()->data['reused'])->toBe(2);
    test()->get(route('admin.workspace.parallel.index', ['source' => 'import', 'import' => $record->id]))->assertOk()->assertSee('CSV Company')->assertSee('CSV Second');
    Http::assertNothingSent();
});

it('keeps CSV progress and content private', function () {
    csvUpload("company,phone\nPrivate,+14155550881\n");
    $record = csvPreviewRecord();
    $user = User::create(['name' => 'Other', 'email' => uniqid().'@example.test', 'password' => bcrypt('test'), 'role_id' => getDefaultAdmin()->role_id, 'status' => 1, 'view_permission' => 'individual']);
    test()->actingAs($user, 'user');
    test()->get(route('admin.workspace.parallel.csv.preview', $record->id))->assertNotFound();
    test()->getJson(route('admin.workspace.parallel.csv.progress', $record->id))->assertNotFound();
    test()->post(route('admin.workspace.parallel.csv.commit', $record->id))->assertNotFound();
});

it('saves a pipeline stage pond and reloads its filter', function () {
    $pipeline = app(PipelineRepository::class)->getDefaultPipeline();
    $stage = $pipeline->stages()->whereNotIn('code', ['won', 'lost'])->first();
    $response = test()->post(route('admin.workspace.parallel.ponds.save'), ['name' => 'Discovery pond', 'pipeline' => $pipeline->id, 'stage' => $stage->id]);
    $response->assertRedirect();
    test()->get($response->headers->get('Location'))->assertOk()->assertSee('Discovery pond');
});

it('resumes CSV pages without duplicate records and keeps imported notes', function () {
    $csv = "company,contact_name,email,phone,notes\n";
    for ($i = 0; $i < 30; $i++) {
        $csv .= 'Paged Company,Contact '.$i.',paged'.$i.'@csv.test,+14155556'.str_pad((string) $i, 3, '0', STR_PAD_LEFT).",Remember this conversation\n";
    }
    csvUpload($csv)->assertRedirect();
    $record = csvPreviewRecord();
    test()->post(route('admin.workspace.parallel.csv.commit', $record->id));
    expect(app(DialerCsv::class)->page($record->id))->toBeTrue();
    expect($record->fresh()->data['processed'])->toBe(25);
    expect(app(DialerCsv::class)->page($record->id))->toBeFalse();
    expect($record->fresh()->data['processed'])->toBe(30);
    expect($record->fresh()->data['created'])->toBe(30);
    $lead = Lead::find($record->fresh()->data['lead_ids'][0]);
    test()->get(route('admin.workspace.leads.view', $lead->person->organization_id))->assertOk()->assertSee('Remember this conversation');
    expect(Activity::where('type', 'note')->where('comment', 'Remember this conversation')->count())->toBe(1);
});
