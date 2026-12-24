<?php

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Webkul\Workspace\Platform\EventInbox;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\ExternalEventRepository;

uses(DatabaseTransactions::class);

function routingRep(string $name): int
{
    $role = DB::table('roles')->where('permission_type', 'all')->value('id');

    return DB::table('users')->insertGetId(['name' => $name, 'email' => Str::slug($name).'-'.uniqid().'@example.test', 'password' => bcrypt(Str::random(20)), 'status' => 1, 'role_id' => $role, 'view_permission' => 'global', 'created_at' => now(), 'updated_at' => now()]);
}

function routingLand($connection, array $payload): ?int
{
    $raw = json_encode($payload);
    test()->call('POST', route('workspace.ingest', $connection->address), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_BLACKSYNC_SIGNATURE' => hash_hmac('sha256', $raw, str_repeat('s', 40))], $raw)->assertStatus(202);
    $event = app(ExternalEventRepository::class)->getModel()->newQuery()->where('connection_id', $connection->id)->latest('id')->first();
    app(EventInbox::class)->process($event->id);

    return $event->fresh()->organization_id;
}

it('hands new website leads to teammates in turn and keeps returning contacts with their rep', function () {
    Queue::fake();
    $a = routingRep('Rep Alpha');
    $b = routingRep('Rep Beta');
    $connection = app(ConnectionRepository::class)->create(['kind' => 'ingestion', 'provider' => 'website', 'address' => (string) Str::uuid(), 'user_id' => getDefaultAdmin()->id, 'status' => 'unverified',
        'credentials' => ['webhook_secret' => str_repeat('s', 40)], 'data' => ['enabled' => true, 'followup_minutes' => 60, 'assign' => 'round_robin', 'round_robin' => [$a, $b]]]);

    $owners = [];
    $first = null;
    foreach (range(1, 4) as $i) {
        $payload = ['event_id' => uniqid('rr-'), 'name' => 'Round Robin '.uniqid(), 'email' => uniqid('rr').'@example.test', 'company' => 'RR Co '.uniqid(), 'message' => 'Hi'];
        $first ??= $payload;
        $org = routingLand($connection, $payload);
        $owners[] = (int) DB::table('organizations')->where('id', $org)->value('user_id');
    }
    expect($owners)->toBe([$a, $b, $a, $b]);

    $again = routingLand($connection, ['event_id' => uniqid('rr-'), 'name' => $first['name'], 'email' => $first['email'], 'message' => 'Back again']);
    expect((int) DB::table('organizations')->where('id', $again)->value('user_id'))->toBe($a);
    $followUps = DB::table('activities')->where('type', 'lunch')->whereIn('id', DB::table('workspace_organization_activities')->where('organization_id', $again)->pluck('activity_id'))->pluck('user_id')->unique()->values()->all();
    expect($followUps)->toBe([$a]);
});

it('needs at least two teammates for round robin', function () {
    $this->actingAs(getDefaultAdmin(), 'user');
    $this->post(route('admin.workspace.operations.ingestion.save'), ['provider' => 'website', 'label' => 'Site', 'owner_id' => getDefaultAdmin()->id, 'webhook_secret' => str_repeat('k', 40), 'followup_minutes' => 60, 'enabled' => 1, 'assign' => 'round_robin', 'round_robin' => [getDefaultAdmin()->id]])
        ->assertSessionHasErrors('round_robin');
});
