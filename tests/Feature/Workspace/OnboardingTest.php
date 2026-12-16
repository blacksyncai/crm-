<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Webkul\Lead\Models\Pipeline;
use Webkul\Workspace\Models\Record;

uses(DatabaseTransactions::class);

it('requires authentication or a verified restricted signup session', function () {
    test()->get(route('admin.workspace.onboarding.show'))->assertUnauthorized();
    test()->post(route('admin.workspace.onboarding.save'), ['user_id' => getDefaultAdmin()->id])->assertUnauthorized();
});

it('saves private industry preferences without modifying pipelines and previews an editable template', function () {
    $user = getDefaultAdmin();
    test()->actingAs($user, 'user');
    $count = Pipeline::count();
    test()->get(route('admin.workspace.onboarding.show'))->assertOk()->assertSee('General Sales')->assertSee('Mortgage');
    test()->post(route('admin.workspace.onboarding.save'), ['business_name' => 'Home Lending', 'industry' => 'mortgage', 'team_size' => '6-10', 'goal' => 'inbound', 'user_id' => 999])->assertRedirect(route('admin.workspace.onboarding.show'));
    $profile = Record::where('kind', 'onboarding')->where('user_id', $user->id)->firstOrFail();
    expect($profile->data['industry'])->toBe('mortgage')->and($profile->title)->toBe('Home Lending')->and(Pipeline::count())->toBe($count);
    test()->get(route('admin.workspace.onboarding.show'))->assertOk()->assertSee('Review pipeline template');
    test()->get(route('admin.workspace.pipelines.index', ['template' => 'mortgage']))->assertOk()->assertSee('Pre-qualification')->assertSee('Clear to close')->assertSee('Funded');
    expect(Pipeline::count())->toBe($count);
    test()->post(route('admin.workspace.onboarding.save'), ['business_name' => 'Home Lending', 'industry' => 'real-estate', 'team_size' => '1', 'goal' => 'outbound'])->assertRedirect();
    expect(Record::where('kind', 'onboarding')->where('user_id', $user->id)->count())->toBe(1);
});

it('validates supported industries and custom business descriptions', function () {
    test()->actingAs(getDefaultAdmin(), 'user');
    $base = ['business_name' => 'My business', 'team_size' => '1', 'goal' => 'both'];
    test()->postJson(route('admin.workspace.onboarding.save'), $base + ['industry' => 'fake'])->assertUnprocessable()->assertJsonValidationErrors('industry');
    test()->postJson(route('admin.workspace.onboarding.save'), $base + ['industry' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('custom_industry');
    test()->post(route('admin.workspace.onboarding.save'), $base + ['industry' => 'other', 'custom_industry' => 'Pet care'])->assertRedirect();
    test()->get(route('admin.workspace.settings.team.index'))->assertOk()->assertSee('Pet care');
});
