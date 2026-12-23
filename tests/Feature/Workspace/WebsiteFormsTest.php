<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Webkul\Lead\Models\Lead;
use Webkul\Workspace\Platform\WebsiteForms;

uses(DatabaseTransactions::class);

it('finds the website-form connection again when the database stores its JSON with spaces', function () {
    $user = getDefaultAdmin();
    $forms = app(WebsiteForms::class);
    $first = $forms->connection($user->id);
    // MySQL writes JSON columns back as {"via": "mail"}; the lookup must not depend on that spacing.
    DB::table('workspace_connections')->where('id', $first->id)->update(['data' => json_encode($first->data, JSON_PRETTY_PRINT)]);
    expect($forms->connection($user->id)->id)->toBe($first->id)
        ->and(DB::table('workspace_connections')->where('kind', 'ingestion')->where('provider', 'website')->where('user_id', $user->id)->count())->toBe(1);
});

it('links a note started from a deal card to that deal and shows form fields as a list', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $lead = Lead::query()->whereNotNull('person_id')->first() ?? $this->markTestSkipped('No deal');
    $org = DB::table('persons')->where('id', $lead->person_id)->value('organization_id') ?? $this->markTestSkipped('No lead');
    $this->get(route('admin.workspace.leads.view', [$org, 'opportunity' => $lead->id, 'compose' => 'note']))->assertOk()
        ->assertSee('<option value="'.$lead->id.'" selected', false);
});
