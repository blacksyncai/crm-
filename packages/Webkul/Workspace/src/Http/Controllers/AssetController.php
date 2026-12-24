<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Workspace\Jobs\EnrichCompany;
use Webkul\Workspace\Platform\AssetResolver;
use Webkul\Workspace\Platform\AssetSync;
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

    public function status()
    {
        $data = request()->validate(['entity' => 'required|in:organization,person', 'ids' => 'required|array|min:1|max:300', 'ids.*' => 'required|integer']);
        $repo = $data['entity'] === 'organization' ? OrganizationRepository::class : PersonRepository::class;
        $visible = $this->scopeOwned(app($repo)->getModel()->newQuery())->whereIn('id', $data['ids'])->pluck('id');
        $assets = DB::table('workspace_assets')->where('entity_type', $data['entity'])->whereIn('entity_id', $visible)->select(['entity_id', 'status', 'updated_at', 'checksum'])->selectRaw('content IS NOT NULL AS has_content')->get();
        $images = [];
        foreach ($assets as $asset) {
            if ($asset->has_content && in_array($asset->status, ['ready', 'queued'])) {
                $images[$asset->entity_id] = route('admin.workspace.assets.show', [$data['entity'], $asset->entity_id, 'v' => $asset->checksum ?? strtotime($asset->updated_at)]);
            }
        }

        return response()->json(['images' => (object) $images, 'pending' => $assets->where('status', 'queued')->count(), 'available' => count($images), 'total' => $visible->count()]);
    }

    public function sync(AssetSync $sync)
    {
        $data = request()->validate(['pipeline_id' => 'nullable|integer|exists:lead_pipelines,id']);
        $query = $this->scopeOwned(app(OrganizationRepository::class)->getModel()->newQuery());
        if (! empty($data['pipeline_id'])) {
            $query->whereIn('organizations.id', DB::table('persons')->join('leads', 'leads.person_id', '=', 'persons.id')->where('leads.lead_pipeline_id', $data['pipeline_id'])->select('persons.organization_id'));
        }
        $ids = $query->where(fn ($q) => $q->whereIn('organizations.id', DB::table('workspace_blacksync_fits')->whereNotNull('website')->select('organization_id'))->orWhereIn('organizations.id', DB::table('workspace_lead_profiles')->where(fn ($p) => $p->whereNotNull('domain')->orWhereNotNull('data->website'))->select('organization_id')))->orderBy('id')->limit(100)->pluck('id');
        $count = $sync->queue($ids, true);

        return back()->with('success', $count.' company image refreshes queued. Available images appear after processing; manual photos are preserved.');
    }

    public function show(string $type, int $id)
    {
        $this->entity($type, $id);
        $asset = DB::table('workspace_assets')->where('entity_type', $type)->where('entity_id', $id)->whereIn('status', ['ready', 'queued'])->first();
        abort_unless($asset && ! empty($asset->content), 404);
        // The URL carries the image's checksum, so a versioned URL never changes content: let the browser keep it.
        $etag = '"'.($asset->checksum ?? md5((string) $asset->updated_at)).'"';
        $cache = request()->filled('v') ? 'private, max-age=31536000, immutable' : 'private, max-age=3600';
        $headers = ['ETag' => $etag, 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => $cache];
        if (trim((string) request()->header('If-None-Match')) === $etag) {
            return response('', 304, $headers);
        }

        return response(base64_decode(Crypt::decryptString($asset->content)), 200, ['Content-Type' => $asset->mime] + $headers);
    }

    public function save(string $type, int $id, AssetResolver $assets)
    {
        $this->entity($type, $id);
        $data = request()->validate(['action' => 'required|in:upload,refresh,remove', 'image' => 'required_if:action,upload|file|max:2048']);
        $key = ['entity_type' => $type, 'entity_id' => $id];
        if ($data['action'] === 'upload') {
            try {
                $values = $assets->store(file_get_contents(request()->file('image')->getRealPath()));
            } catch (\RuntimeException $e) {
                throw ValidationException::withMessages(['image' => $e->getMessage()]);
            }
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
