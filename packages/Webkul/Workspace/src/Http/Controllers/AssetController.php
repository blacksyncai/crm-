<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Jobs\EnrichCompany;
use Webkul\Workspace\Platform\AssetResolver;
use Webkul\Workspace\Platform\AttributionService;

class AssetController extends Controller
{
    protected function entity(string $type, int $id)
    {
        abort_unless(in_array($type, ['organization', 'person']), 404);
        $repo = $type === 'organization' ? OrganizationRepository::class : PersonRepository::class;
        $record = app($repo)->findOrFail($id);
        $this->ensureOwnerVisible($record->user_id);

        return $record;
    }

    public function show(string $type, int $id)
    {
        $this->entity($type, $id);
        $asset = DB::table('workspace_assets')->where('entity_type', $type)->where('entity_id', $id)->where('status', 'ready')->first();
        abort_unless($asset && ! empty($asset->content), 404);

        return response(base64_decode(Crypt::decryptString($asset->content)), 200, ['Content-Type' => $asset->mime, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, max-age=3600']);
    }

    public function save(string $type, int $id, AssetResolver $assets)
    {
        $this->entity($type, $id);
        $data = request()->validate(['action' => 'required|in:upload,refresh,remove', 'image' => 'required_if:action,upload|file|max:2048']);
        $key = ['entity_type' => $type, 'entity_id' => $id];
        if ($data['action'] === 'upload') {
            $values = $assets->store(file_get_contents(request()->file('image')->getRealPath()));
            DB::table('workspace_assets')->updateOrInsert($key, $values + ['source' => 'manual', 'status' => 'ready', 'error' => null, 'source_url' => null, 'resolved_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        } elseif ($data['action'] === 'remove') {
            DB::table('workspace_assets')->updateOrInsert($key, ['path' => null, 'content' => null, 'source' => 'removed', 'status' => 'unavailable', 'updated_at' => now()]);
        } else {
            abort_unless($type === 'organization', 422, 'Connect an authorized contact-image provider or upload a verified photo.');
            DB::table('workspace_assets')->updateOrInsert($key, ['source' => 'initials', 'status' => 'queued', 'error' => null, 'updated_at' => now()]);
            EnrichCompany::dispatch($id)->afterCommit();
        }
        AttributionService::audit('asset.'.$data['action'], $type, $id);

        return back()->with('success', $data['action'] === 'refresh' ? 'Company image refresh queued.' : 'Image updated.');
    }
}
