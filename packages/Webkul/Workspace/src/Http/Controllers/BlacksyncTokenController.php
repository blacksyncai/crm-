<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Str;
use Webkul\Workspace\Http\Middleware\BlacksyncApiToken;
use Webkul\Workspace\Repositories\ConnectionRepository;

/** Settings → Integrations → BlackSync AI: tokens for the calling app's API. */
class BlacksyncTokenController extends Controller
{
    public function __construct(protected ConnectionRepository $connections) {}

    public function store()
    {
        $data = request()->validate(['name' => 'nullable|string|max:100']);
        $id = Str::lower(Str::random(20));
        $secret = Str::random(64);
        $this->connections->create([
            'kind' => BlacksyncApiToken::KIND, 'provider' => 'blacksync_ai', 'address' => $id, 'user_id' => auth()->guard('user')->id(), 'status' => 'connected',
            'credentials' => ['token_hash' => hash('sha256', $secret)],
            'data' => ['name' => trim((string) ($data['name'] ?? '')) ?: 'BlackSync AI', 'last_used_at' => null],
        ]);

        return redirect()->to(route('admin.workspace.settings.integrations.index').'#blacksync-ai')
            ->with('blacksync_token', 'bsc_'.BlacksyncApiToken::workspaceKey().'_'.$id.'_'.$secret)
            ->with('success', 'Token created. Copy it now: it is shown only once.');
    }

    public function destroy(int $id)
    {
        $this->connections->getModel()->newQuery()->where('kind', BlacksyncApiToken::KIND)->findOrFail($id)->delete();

        return redirect()->to(route('admin.workspace.settings.integrations.index').'#blacksync-ai')->with('success', 'Token revoked. The app can no longer use it.');
    }
}
