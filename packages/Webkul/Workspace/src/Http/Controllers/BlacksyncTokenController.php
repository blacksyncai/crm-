<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Str;
use Webkul\Workspace\Http\Middleware\BlacksyncApiToken;
use Webkul\Workspace\Repositories\ConnectionRepository;
use Webkul\Workspace\Tenancy\Tenancy;

/** Settings → BlackSync AI: the one key for the calling app's API. */
class BlacksyncTokenController extends Controller
{
    public function __construct(protected ConnectionRepository $connections) {}

    public function index()
    {
        return view('workspace::settings.blacksync-ai', ['tokens' => $this->tokens()->latest()->get()]);
    }

    public function store()
    {
        $data = request()->validate(['name' => 'nullable|string|max:100']);
        $id = Str::lower(Str::random(20));
        $secret = Str::random(64);
        $this->connections->create([
            'kind' => BlacksyncApiToken::KIND, 'provider' => 'blacksync_ai', 'address' => $id, 'user_id' => auth()->guard('user')->id(), 'status' => 'connected',
            'credentials' => ['token_hash' => hash('sha256', $secret)],
            'data' => ['name' => trim((string) ($data['name'] ?? '')) ?: 'API key', 'last_used_at' => null],
        ]);

        return redirect()->route('admin.workspace.blacksync_ai.index')
            ->with('blacksync_token', 'bsc_'.BlacksyncApiToken::workspaceKey().'_'.$id.'_'.$secret);
    }

    /** Settings → Platform admin: BlackSync staff settings, kept out of everyday settings. */
    public function platform()
    {
        abort_unless(app(Tenancy::class)->isMain(), 404);

        return view('workspace::settings.platform');
    }

    public function disconnect()
    {
        $this->tokens()->delete();

        return redirect()->route('admin.workspace.blacksync_ai.index')->with('success', 'BlackSync AI is disconnected. Its key no longer works.');
    }

    public function destroy(int $id)
    {
        $this->tokens()->findOrFail($id)->delete();

        return redirect()->route('admin.workspace.blacksync_ai.index')->with('success', 'API key revoked. Anything using it stops syncing.');
    }

    protected function tokens()
    {
        return $this->connections->getModel()->newQuery()->where('kind', BlacksyncApiToken::KIND);
    }
}
