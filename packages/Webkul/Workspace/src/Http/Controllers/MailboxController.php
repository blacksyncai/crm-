<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Workspace\Jobs\SyncCalendar;
use Webkul\Workspace\Jobs\SyncMailbox;
use Webkul\Workspace\Models\MailLink;
use Webkul\Workspace\Platform\GoogleDrive;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Repositories\RecordRepository;
use Webkul\Workspace\Services\ClerkAuth;
use Webkul\Workspace\Services\Connections;
use Webkul\Workspace\Tenancy\Tenancy;

class MailboxController extends Controller
{
    public function __construct(protected ConnectionRepository $accounts, protected Connections $settings) {}

    public function index()
    {
        $configured = [];
        foreach (['google', 'microsoft', 'plivo', 'ai'] as $provider) {
            $values = $this->settings->settings($provider);
            $configured[$provider] = $provider === 'ai' ? ! empty($values['api_key']) : ($provider === 'plivo' ? ! empty($values['auth_id']) && ! empty($values['auth_token']) : ! empty($values['client_id']) && ! empty($values['client_secret']));
        }

        return view('workspace::settings.connections', [
            'accounts' => $this->accounts->getModel()->newQuery()->where('kind', 'mailbox')->where('user_id', $this->currentUser()->id)->get(),
            'configured' => $configured,
            'voiceAgents' => app(RecordRepository::class)->getModel()->newQuery()->where('kind', 'voice_agent')->get(),
        ]);
    }

    public function settings(string $provider)
    {
        abort_unless(bouncer()->hasPermission('workspace.settings'), 403);
        abort_unless(in_array($provider, ['google', 'microsoft', 'plivo', 'ai', 'clerk']), 404);
        $data = request()->validate([
            'publishable_key' => ['nullable', 'string', 'max:1000', 'regex:/^pk_(test|live)_[A-Za-z0-9_+\/=\-]+$/'],
            'secret_key' => ['nullable', 'string', 'max:1000', 'regex:/^sk_(test|live)_[A-Za-z0-9_\-]+$/'],
            'client_id' => 'nullable|string|max:500', 'client_secret' => 'nullable|string|max:4000',
            'auth_id' => 'nullable|alpha_num|max:100', 'auth_token' => 'nullable|string|max:500',
            'api_key' => 'nullable|string|max:4000', 'model' => 'nullable|string|max:100', 'voice_agent_id' => 'nullable|integer',
            'forward_number' => ['nullable', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'from_number' => ['nullable', 'regex:/^\+[1-9][0-9]{7,14}$/'],
        ]);
        if ($provider === 'clerk' && ! empty($data['publishable_key'])) {
            try {
                app(ClerkAuth::class)->issuer($data['publishable_key']);
            } catch (\RuntimeException $exception) {
                throw ValidationException::withMessages(['publishable_key' => $exception->getMessage()]);
            }
        }
        $this->settings->saveSettings($provider, $data);

        return response()->json(['message' => 'Provider settings saved.']);
    }

    public function connect(string $provider)
    {
        abort_unless(in_array($provider, ['google', 'microsoft']), 404);
        $client = $this->settings->settings($provider);
        if (empty($client['client_id']) || empty($client['client_secret'])) {
            return redirect()->route('admin.workspace.mailboxes.index')->with('error', 'Email connection is not configured yet. Your workspace administrator can finish provider setup below.');
        }
        $state = Str::random(64);
        $verifier = Str::random(64);
        session()->put('workspace.mail.oauth.'.$provider, ['state' => $state, 'verifier' => $verifier, 'user_id' => $this->currentUser()->id, 'expires' => time() + 600, 'tenant' => app(Tenancy::class)->key()]);
        $calendar = request()->boolean('calendar');
        $drive = request()->boolean('drive');
        abort_if(($calendar || $drive) && $provider !== 'google', 422, 'Calendar and Drive connections currently support Google.');
        abort_if($drive && ! bouncer()->hasPermission('workspace.settings'), 403);
        session()->put('workspace.mail.oauth.'.$provider.'.kind', $drive ? GoogleDrive::KIND : ($calendar ? 'calendar' : 'mailbox'));
        $query = [
            'client_id' => $client['client_id'], 'redirect_uri' => route('admin.workspace.mailboxes.callback', $provider),
            'response_type' => 'code', 'state' => $state, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256',
            'scope' => $provider === 'google' ? ($drive ? GoogleDrive::SCOPES : ($calendar ? 'openid email profile https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.readonly' : 'openid email profile https://www.googleapis.com/auth/gmail.modify https://www.googleapis.com/auth/gmail.send')) : 'openid email offline_access User.Read Mail.ReadWrite Mail.Send',
            'prompt' => $provider === 'google' ? 'consent select_account' : 'select_account',
        ];
        if ($provider === 'google') {
            $query['access_type'] = 'offline';
            $query['include_granted_scopes'] = 'true';
        }

        return redirect()->away(($provider === 'google' ? 'https://accounts.google.com/o/oauth2/v2/auth' : 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize').'?'.http_build_query($query));
    }

    public function callback(string $provider)
    {
        abort_unless(in_array($provider, ['google', 'microsoft']), 404);
        $pending = session()->pull('workspace.mail.oauth.'.$provider);
        $tenant = app(Tenancy::class)->key();
        if (! $pending || $pending['expires'] < time() || $pending['user_id'] !== $this->currentUser()->id || ($pending['tenant'] ?? Tenancy::MAIN) !== $tenant || ! hash_equals($pending['state'], (string) request('state'))) {
            return redirect()->route('admin.workspace.mailboxes.index')->with('error', 'This email connection expired or belongs to another workspace. Start Connect Gmail again.');
        }
        $drive = ($pending['kind'] ?? null) === GoogleDrive::KIND;
        if (request('error')) {
            return $drive
                ? redirect()->route('admin.workspace.drive.index')->with('error', 'Google Drive access was not granted.')
                : redirect()->route('admin.workspace.mailboxes.index')->with('error', 'Mailbox access was not granted.');
        }
        request()->validate(['code' => 'required|string|max:4000']);
        $client = $this->settings->settings($provider);
        try {
            $tokens = Http::asForm()->connectTimeout(5)->timeout(10)->post($provider === 'google' ? 'https://oauth2.googleapis.com/token' : 'https://login.microsoftonline.com/common/oauth2/v2.0/token', [
                'client_id' => $client['client_id'], 'client_secret' => $client['client_secret'], 'code' => request('code'), 'grant_type' => 'authorization_code',
                'redirect_uri' => route('admin.workspace.mailboxes.callback', $provider), 'code_verifier' => $pending['verifier'],
            ]);
            if (! $tokens->successful() || ! $tokens->json('access_token')) {
                return redirect()->route('admin.workspace.mailboxes.index')->with('error', 'The provider could not authorize this mailbox. Please try again.');
            }
            $scope = $tokens->json('scope');
            if ($provider === 'google' && ($pending['kind'] ?? 'mailbox') === 'mailbox' && is_string($scope) && ! array_intersect(['https://www.googleapis.com/auth/gmail.modify', 'https://mail.google.com/'], explode(' ', $scope))) {
                return redirect()->route('admin.workspace.mailboxes.index')->with('error', 'Google sign-in succeeded, but Gmail access was not granted. Connect again and approve the Gmail permissions.');
            }
            $profile = Http::withToken($tokens->json('access_token'))->connectTimeout(5)->timeout(10)->get($provider === 'google' ? 'https://www.googleapis.com/oauth2/v2/userinfo' : 'https://graph.microsoft.com/v1.0/me');
            $address = $provider === 'google' ? $profile->json('email') : ($profile->json('mail') ?: $profile->json('userPrincipalName'));
        } catch (ConnectionException $exception) {
            return redirect()->route('admin.workspace.mailboxes.index')->with('error', 'The email provider could not finish connecting. Your mailbox has not been changed. Try Connect account again.');
        }
        if (! $profile->successful() || ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return redirect()->route('admin.workspace.mailboxes.index')->with('error', 'The email provider could not confirm the mailbox address. Try connecting again.');
        }
        $account = $this->accounts->getModel()->newQuery()->firstOrNew(['kind' => $pending['kind'] ?? 'mailbox', 'user_id' => $this->currentUser()->id, 'provider' => $provider, 'address' => strtolower($address)]);
        if (! $account->exists && $provider === 'google' && ($pending['kind'] ?? 'mailbox') === 'mailbox') {
            $account->data = ['sync_since' => 0, 'history_import' => 'all'];
        }
        $account->credentials = array_merge($account->credentials ?? [], $tokens->json(), ['expires_at' => time() + (int) $tokens->json('expires_in', 3600)]);
        $account->status = $drive ? 'connected' : 'queued';
        $account->save();
        if ($drive) {
            $granted = explode(' ', (string) $tokens->json('scope'));

            return redirect()->route('admin.workspace.drive.index')->with(
                in_array('https://www.googleapis.com/auth/drive.readonly', $granted, true) || ! $tokens->json('scope') ? 'success' : 'error',
                in_array('https://www.googleapis.com/auth/drive.readonly', $granted, true) || ! $tokens->json('scope') ? 'Google Drive connected as '.strtolower($address).'. Pick a sheet, CSV or folder to sync.' : 'Google Drive connected, but Google did not grant file access. Disconnect, connect again, and tick the Drive box on Google\'s screen.'
            );
        }
        if (($pending['kind'] ?? 'mailbox') === 'calendar') {
            SyncCalendar::dispatch($account->id)->afterCommit();

            return redirect()->route('admin.workspace.calendar.index')->with('success', 'Google Calendar authorized. Synchronization queued.');
        }
        SyncMailbox::dispatch($account->id)->onQueue('mail-history')->afterCommit();

        return redirect()->route('admin.workspace.inbox.index', ['account' => $account->id])->with('success', $account->address.' is connected. Your email history is importing in the background; you do not need to connect again.');
    }

    public function progress(int $id)
    {
        $account = $this->own($id);

        return response()->json(['address' => $account->address, 'status' => $account->status, 'messages' => MailLink::where('connection_id', $account->id)->count(), 'more_history' => ! empty($account->data['cursor']), 'last_error' => $account->data['last_error'] ?? null]);
    }

    public function history(int $id)
    {
        $account = $this->own($id);
        abort_unless($account->provider === 'google', 422, 'Historical import currently supports Gmail.');
        $data = request()->validate(['range' => 'required|in:all,year,90days', 'action' => 'nullable|in:import,pause']);
        $middleware = (new WithoutOverlapping('mailbox:'.$id))->shared();
        $lock = Cache::lock($middleware->getLockKey(new SyncMailbox($id)), 180);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['mailbox' => 'An email page is being saved. Try again in a moment.']);
        }
        try {
            $account->refresh();
            if (($data['action'] ?? 'import') === 'pause') {
                $account->update(['status' => 'paused']);

                return back()->with('success', 'Email synchronization paused. Imported mail is still available.');
            }
            $state = $account->data ?? [];
            unset($state['history_id'], $state['history_page'], $state['cursor'], $state['bootstrap_history_id'], $state['history_import_completed_at']);
            $state['sync_since'] = match ($data['range']) {
                'year' => now()->subYear()->timestamp, '90days' => now()->subDays(90)->timestamp, default => 0
            };
            $state['history_import'] = $data['range'];
            $state['last_error'] = null;
            $account->update(['data' => $state, 'status' => 'queued']);
            SyncMailbox::dispatch($account->id)->onQueue('mail-history')->afterCommit();

            return back()->with('success', 'Email history import queued. Existing copies are updated without duplicating messages.');
        } finally {
            $lock->release();
        }
    }

    public function sync(int $id)
    {
        $account = $this->own($id);
        if (! in_array($account->status, ['queued', 'syncing'])) {
            $account->update(['status' => 'queued']);
            SyncMailbox::dispatch($account->id)->onQueue('mail-history')->afterCommit();
        }

        return response()->json(['message' => 'Mailbox sync queued.']);
    }

    public function destroy(int $id)
    {
        $account = $this->own($id);
        DB::transaction(function () use ($account) {
            $ids = DB::table('workspace_mail_links')->where('connection_id', $account->id)->pluck('email_id');
            DB::table('emails')->whereIn('id', $ids)->delete();
            $account->delete();
        });

        return response()->json(['message' => 'Disconnected. Local synced copies were removed; your provider mailbox is unchanged.']);
    }

    protected function own(int $id)
    {
        return $this->accounts->getModel()->newQuery()->where('kind', 'mailbox')->where('user_id', $this->currentUser()->id)->findOrFail($id);
    }
}
