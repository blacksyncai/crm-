<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Webkul\Contact\Models\Person;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Services\Connections;
use Webkul\Workspace\Services\Mailboxes;

afterEach(function () {
    Connection::query()->where('kind', 'settings')->where('provider', 'google')->delete();
});

it('uses Google OAuth keys from deployment variables over saved settings', function () {
    app(Connections::class)->saveSettings('google', ['client_id' => 'saved-id', 'client_secret' => 'saved-secret']);
    config(['workspace.mailboxes.google' => ['client_id' => 'env-id.apps.googleusercontent.com', 'client_secret' => 'env-secret']]);

    expect(app(Connections::class)->settings('google'))->toMatchArray(['client_id' => 'env-id.apps.googleusercontent.com', 'client_secret' => 'env-secret']);

    $user = getDefaultAdmin();
    $response = test()->actingAs($user, 'user')->get(route('admin.workspace.mailboxes.connect', 'google'));
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('accounts.google.com')->toContain('client_id=env-id.apps.googleusercontent.com')->toContain('gmail.send');
});

it('falls back to saved Google keys when no variables are set', function () {
    config(['workspace.mailboxes.google' => ['client_id' => null, 'client_secret' => '']]);
    app(Connections::class)->saveSettings('google', ['client_id' => 'saved-id', 'client_secret' => 'saved-secret']);

    expect(app(Connections::class)->settings('google'))->toMatchArray(['client_id' => 'saved-id', 'client_secret' => 'saved-secret']);
});

it('attaches synced Gmail messages to unassigned imported contacts', function () {
    $user = getDefaultAdmin();
    // A fresh address each run, so a contact left by an earlier failed run can never take the match.
    $address = 'buyer-'.uniqid().'@example.test';
    $person = Person::create(['name' => 'Imported Lead', 'emails' => [['value' => ucfirst($address), 'label' => 'work']], 'user_id' => null]);
    test()->beforeApplicationDestroyed(fn () => [DB::table('emails')->where('person_id', $person->id)->delete(), Person::query()->whereKey($person->id)->delete()]);
    $account = Connection::create(['kind' => 'mailbox', 'user_id' => $user->id, 'provider' => 'google', 'address' => 'rep-'.uniqid().'@example.test', 'credentials' => ['access_token' => 'fake', 'expires_at' => time() + 3600], 'data' => []]);
    $body = rtrim(strtr(base64_encode('Interested in a demo'), '+/', '-_'), '=');
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/messages?*' => Http::response(['messages' => [['id' => 'm1']]]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1*' => Http::response(['id' => 'm1', 'labelIds' => ['INBOX'], 'internalDate' => (string) (time() * 1000), 'payload' => ['mimeType' => 'text/plain', 'headers' => [['name' => 'From', 'value' => 'Buyer <'.$address.'>'], ['name' => 'To', 'value' => 'rep@example.test'], ['name' => 'Subject', 'value' => 'Demo']], 'body' => ['data' => $body]]]),
    ]);

    expect(app(Mailboxes::class)->sync($account))->toBe(1);
    $this->assertDatabaseHas('emails', ['subject' => 'Demo', 'person_id' => $person->id]);

    $account->delete();
});
