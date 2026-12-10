<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Webkul\Contact\Models\Organization;
use Webkul\User\Models\User;
use Webkul\Workspace\Models\NotificationSetting;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Notifications\WorkspaceNotification;

uses(DatabaseTransactions::class);

it('emails only new leads while retaining routine updates in the CRM', function () {
    Notification::fake();
    config(['workspace.notifications.email' => true]);
    $user = getDefaultAdmin();
    foreach (['blacksync_hot', 'task_due', 'sync_completed', 'lead_assigned', 'opportunity_assigned', 'deal_won'] as $type) {
        app(Notifier::class)->send($user, $type, ['name' => 'Existing company', 'score' => 95, 'provider' => 'Close', 'created' => 0, 'updated' => 1, 'value' => '$100', 'due' => 'today'], null, 0);
    }
    Notification::assertNothingSent();
    expect(DB::table('notifications')->where('user_id', $user->id)->where('entity_type', 'workspace')->count())->toBeGreaterThanOrEqual(6);
    app(Notifier::class)->send($user, 'lead_created', ['name' => 'New inbound lead'], null, 0);
    Notification::assertSentToTimes($user, WorkspaceNotification::class, 1);
});

it('discards queued hot-fit and reminder emails at delivery time', function () {
    config(['workspace.notifications.email' => true]);
    $user = getDefaultAdmin();
    foreach (['blacksync_hot', 'task_due', 'sync_completed', 'lead_assigned'] as $type) {
        expect((new WorkspaceNotification($type, 'Old queued notification'))->shouldSend($user, 'mail'))->toBeFalse();
    }
    expect((new WorkspaceNotification('lead_created', 'New lead'))->shouldSend($user, 'mail'))->toBeTrue();
    NotificationSetting::updateOrCreate(['user_id' => $user->id], ['email_enabled' => false]);
    expect((new WorkspaceNotification('lead_created', 'New lead'))->shouldSend($user, 'mail'))->toBeFalse();
});

it('does not treat reassigning an existing company as a new-lead email', function () {
    Notification::fake();
    config(['workspace.notifications.email' => true]);
    $first = getDefaultAdmin();
    $second = User::create(['name' => 'Rep', 'email' => uniqid().'@example.test', 'password' => bcrypt('password'), 'status' => 1, 'view_permission' => 'global', 'role_id' => $first->role_id]);
    $company = Notifier::muted(fn () => Organization::create(['name' => 'Existing lead', 'user_id' => $first->id]));
    $company->update(['user_id' => $second->id]);
    Notification::assertNothingSent();
});
