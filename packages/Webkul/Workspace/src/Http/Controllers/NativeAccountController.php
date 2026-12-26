<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Jobs\SyncNativeAccount;
use Webkul\Workspace\Platform\AttributionService;
use Webkul\Workspace\Platform\CampaignEnrollment;
use Webkul\Workspace\Platform\NativeClient;
use Webkul\Workspace\Repositories\ConnectionRepository;

class NativeAccountController extends Controller
{
    public function visible(ConnectionRepository $connections)
    {
        return $connections->getModel()->newQuery()->where('kind', 'native')->where(fn ($q) => $q->where('user_id', $this->currentUser()->id)->orWhereIn('id', DB::table('workspace_connection_grants')->where('user_id', $this->currentUser()->id)->select('connection_id')));
    }

    public function account(int $id, bool $write = false)
    {
        $c = $this->visible(app(ConnectionRepository::class))->findOrFail($id);
        if ($write) {
            abort_unless(($c->user_id === $this->currentUser()->id && ($c->data['allow_write'] ?? false)) || DB::table('workspace_connection_grants')->where('connection_id', $id)->where('user_id', $this->currentUser()->id)->where('can_write', 1)->exists(), 403, 'This connection permits read access only.');
        }

        return $c;
    }

    public function index(ConnectionRepository $connections)
    {
        // Accounts the user disconnected are gone from the list; their CRM history stays.
        return view('workspace::operations.native', ['accounts' => $this->visible($connections)->where('status', '!=', 'disconnected')->orderBy('id')->get()]);
    }

    public function connect()
    {
        $data = request()->validate(['account_type' => 'required|in:internal,self_serve,managed,enterprise', 'allow_write' => 'nullable|boolean', 'expected_account_id' => 'nullable|uuid']);
        $redirect = route('admin.workspace.native.callback');
        $registration = Http::timeout(25)->post(NativeClient::BASE.'/api/oauth/register', ['client_name' => 'BlackSync CRM', 'redirect_uris' => [$redirect], 'token_endpoint_auth_method' => 'none', 'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code']]);
        abort_unless($registration->successful() && $registration->json('client_id'), 502, 'BlackSync OAuth registration is unavailable.');
        $state = Str::random(64);
        $verifier = Str::random(64);
        session()->put('native.oauth', ['state' => $state, 'verifier' => $verifier, 'client_id' => $registration->json('client_id'), 'expires' => time() + 600, 'user_id' => $this->currentUser()->id, 'settings' => $data]);

        return redirect()->away(NativeClient::BASE.'/api/oauth/authorize?'.http_build_query(['client_id' => $registration->json('client_id'), 'redirect_uri' => $redirect, 'response_type' => 'code', 'scope' => 'blacksync offline_access', 'resource' => NativeClient::BASE.'/api/mcp', 'state' => $state, 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256']));
    }

    public function callback(ConnectionRepository $connections, NativeClient $client)
    {
        $pending = session()->pull('native.oauth');
        abort_unless($pending && $pending['expires'] >= time() && $pending['user_id'] === $this->currentUser()->id && hash_equals($pending['state'], (string) request('state')), 403, 'BlackSync connection expired. Start again.');
        abort_if(request('error'), 422, 'BlackSync access was not granted.');
        request()->validate(['code' => 'required|string|max:4000']);
        $token = Http::asForm()->timeout(25)->post(NativeClient::BASE.'/api/oauth/token', ['grant_type' => 'authorization_code', 'code' => request('code'), 'client_id' => $pending['client_id'], 'redirect_uri' => route('admin.workspace.native.callback'), 'code_verifier' => $pending['verifier'], 'resource' => NativeClient::BASE.'/api/mcp']);
        abort_unless($token->successful() && $token->json('access_token'), 422, 'BlackSync could not authorize this account.');
        $connection = $connections->create(['kind' => 'native', 'provider' => 'blacksync', 'user_id' => $this->currentUser()->id, 'address' => (string) Str::uuid(), 'credentials' => array_merge($token->json(), ['client_id' => $pending['client_id'], 'expires_at' => time() + (int) $token->json('expires_in', 3600)]), 'data' => array_merge($pending['settings'], ['allow_write' => (bool) ($pending['settings']['allow_write'] ?? false), 'enabled' => true]), 'status' => 'unverified']);
        try {
            $overview = $client->call($connection, 'get_started');
            $account = $overview['account'] ?? [];
            abort_unless(! empty($account['id']), 422, 'Select a BlackSync account during authorization.');
            if (! empty($pending['settings']['expected_account_id'])) {
                abort_unless($pending['settings']['expected_account_id'] === $account['id'], 422, 'The selected account does not match the expected account.');
            }$connection->data = array_merge($connection->data, ['account_id' => $account['id'], 'account_name' => $account['name'] ?? 'BlackSync account']);
            $connection->save();
        } catch (\Throwable $e) {
            $connection->delete();
            throw $e;
        }
        SyncNativeAccount::dispatch($connection->id)->afterCommit();
        AttributionService::audit('native.connected', 'connection', $connection->id, ['account_id' => $account['id']]);

        return redirect()->route('admin.workspace.native.index')->with('success', 'BlackSync account authorized. Live data sync queued.');
    }

    public function show(int $id, NativeClient $client)
    {
        $connection = $this->account($id);
        $tab = request('tab', 'agents');
        abort_unless(in_array($tab, ['agents', 'campaigns', 'calls', 'numbers', 'analytics', 'overview', 'meetings']), 404);

        return view('workspace::operations.native-account', ['connection' => $connection, 'tab' => $tab, 'records' => $client->records($connection, $tab)]);
    }

    public function sync(int $id)
    {
        $c = $this->account($id);
        SyncNativeAccount::dispatch($c->id)->afterCommit();

        return back()->with('success', 'Native sync queued.');
    }

    public function action(int $id, NativeClient $client)
    {
        $c = $this->account($id, true);
        $data = request()->validate(['action' => 'required|in:start_campaign,pause_campaign', 'campaign_id' => 'required|uuid', 'confirmed' => 'accepted']);
        $result = $client->call($c, $data['action'], ['campaign_id' => $data['campaign_id']], true);
        AttributionService::audit('native.'.$data['action'], 'connection', $id, ['campaign_id' => $data['campaign_id']]);

        return back()->with('success', 'BlackSync confirmed the campaign action.');
    }

    public function enrollment(int $id, CampaignEnrollment $enrollment)
    {
        $connection = $this->account($id, true);
        abort_unless(($connection->data['account_type'] ?? '') === 'internal', 403, 'Internal CRM contacts can only be exported to the explicitly connected internal sales account.');
        $data = request()->validate(['campaign_id' => 'required|uuid', 'person_ids' => 'nullable|array|max:20', 'person_ids.*' => 'integer|distinct', 'confirmed' => 'nullable|boolean', 'preview_token' => 'nullable|string|max:64']);
        $campaign = $enrollment->campaign($connection, $data['campaign_id']);
        $eligible = $this->scopeOwned(app(PersonRepository::class)->getModel()->newQuery());
        if (request()->boolean('intelligent')) {
            abort_unless(request()->filled('definition'), 422);
            $eligible->whereIn('organization_id', app(IntelligentListController::class)->callableIds());
        }
        $contacts = (clone $eligible)->with('organization')->orderBy('name')->limit(200)->get();
        $rows = [];
        $token = null;
        if (request()->isMethod('post')) {
            $ids = $data['person_ids'] ?? [];
            abort_if(! $ids, 422, 'Select at least one contact.');
            $people = $eligible->with('organization')->whereIn('id', $ids)->get();
            abort_unless($people->count() === count($ids), 403);
            $key = 'native.enrollment.'.$id;
            if (request()->boolean('confirmed')) {
                $plan = session()->pull($key);
                abort_unless($plan && $plan['expires'] >= time() && hash_equals($plan['token'], $data['preview_token'] ?? '') && $plan['campaign'] === $data['campaign_id'] && $plan['ids'] === $ids, 409, 'Preview expired or contacts changed. Preview again.');
                foreach ($people as $person) {
                    $rows[] = $enrollment->enroll($connection, $person, $data['campaign_id'], $this->currentUser()->id);
                }
            } else {
                foreach ($people as $person) {
                    $rows[] = $enrollment->preview($connection, $person, $data['campaign_id']);
                }
                $token = Str::random(64);
                session()->put($key, ['token' => $token, 'campaign' => $data['campaign_id'], 'ids' => $ids, 'expires' => time() + 600]);
            }
        }

        return view('workspace::operations.native-enrollment', compact('connection', 'campaign', 'contacts', 'rows', 'token'));
    }

    public function callDetail(int $id, string $callId, NativeClient $client)
    {
        $c = $this->account($id);
        abort_unless(Str::isUuid($callId), 404);
        $call = $client->call($c, 'get_call', ['call_id' => $callId]);
        $client->store($c, 'call_detail', $callId, $call);

        return view('workspace::operations.native-call', ['connection' => $c, 'call' => $call, 'callId' => $callId]);
    }

    public function webhook(int $id)
    {
        $c = $this->account($id);
        abort_unless($c->user_id === $this->currentUser()->id, 403);
        $data = request()->validate(['webhook_secret' => 'required|string|min:32|max:200']);
        $c->credentials = array_merge($c->credentials ?? [], $data);
        $c->save();

        return back()->with('success', 'Native webhook verification configured.');
    }

    public function disconnect(int $id)
    {
        $c = $this->account($id);
        abort_unless($c->user_id === $this->currentUser()->id, 403);
        $credentials = $c->credentials;
        try {
            Http::asForm()->timeout(15)->post(NativeClient::BASE.'/api/oauth/revoke', ['token' => $credentials['refresh_token'] ?? $credentials['access_token'] ?? '', 'client_id' => $credentials['client_id'] ?? '']);
        } finally {
            $c->credentials = [];
            $c->data = array_merge($c->data ?? [], ['enabled' => false]);
            $c->status = 'disconnected';
            $c->save();
        }

        return back()->with('success', 'Connection disabled. Existing CRM history remains intact.');
    }
}
