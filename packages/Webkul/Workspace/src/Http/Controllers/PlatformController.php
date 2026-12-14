<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Workspace\Repositories\RecordRepository;

class PlatformController extends Controller
{
    public const KINDS = ['ticket', 'workflow', 'voice_agent', 'object_schema', 'object'];

    public function __construct(protected RecordRepository $records, protected OrganizationRepository $organizations) {}

    public function organization(int $id)
    {
        $organization = $this->organizations->findOrFail($id);
        $this->ensureOwnerVisible($organization->user_id);

        return $organization;
    }

    public function index(string $kind): View|RedirectResponse
    {
        abort_unless(in_array($kind, self::KINDS), 404);
        if ($kind === 'voice_agent') {
            return redirect()->route('admin.workspace.native.index');
        }
        $query = $this->records->getModel()->newQuery()->where('kind', $kind);
        if (in_array($kind, ['ticket', 'object'])) {
            $allowed = $this->scopeOwned($this->organizations->getModel()->newQuery())->select('id');
            $query->whereIn('organization_id', $allowed);
        }
        if ($q = trim((string) request('q'))) {
            $query->where('title', 'like', '%'.$q.'%');
        }

        return view('workspace::platform.index', [
            'kind' => $kind, 'records' => $query->latest()->paginate(30)->withQueryString(),
            'organizations' => $this->scopeOwned($this->organizations->getModel()->newQuery())->orderBy('name')->get(['id', 'name']),
            'schemas' => $this->records->getModel()->newQuery()->where('kind', 'object_schema')->orderBy('title')->get(),
        ]);
    }

    public function store(string $kind): JsonResponse
    {
        abort_unless(in_array($kind, self::KINDS), 404);
        abort_if($kind === 'voice_agent', 410, 'Manage agents through the connected BlackSync.si account. Legacy local drafts remain preserved.');
        $data = request()->validate([
            'title' => 'required|string|max:255', 'organization_id' => 'nullable|integer',
            'body' => 'nullable|string|max:40000', 'due_at' => 'nullable|date',
            'priority' => 'nullable|in:low,normal,high,urgent', 'fields' => 'nullable|string|max:4000',
            'schema_id' => 'nullable|integer', 'values' => 'nullable|array|max:50', 'values.*' => 'nullable|string|max:4000',
            'greeting' => 'nullable|string|max:1000',
        ]);
        if (in_array($kind, ['ticket', 'object'])) {
            $this->organization((int) ($data['organization_id'] ?? 0));
        } else {
            abort_unless(bouncer()->hasPermission('workspace.settings'), 403);
        }
        $payload = ['body' => $data['body'] ?? '', 'priority' => $data['priority'] ?? 'normal'];
        if ($kind === 'object_schema') {
            $payload['fields'] = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['fields'] ?? '')))));
            abort_unless(count($payload['fields']) > 0 && count($payload['fields']) <= 30, 422, 'Enter between 1 and 30 field names.');
        }
        if ($kind === 'object') {
            $schema = $this->records->getModel()->newQuery()->where('kind', 'object_schema')->findOrFail($data['schema_id'] ?? 0);
            $payload = ['schema_id' => $schema->id, 'values' => array_intersect_key($data['values'] ?? [], array_flip($schema->data['fields'] ?? []))];
        }
        if ($kind === 'workflow') {
            $steps = [];
            foreach (preg_split('/\r?\n/', $data['body'] ?? '') as $line) {
                if (! trim($line)) {
                    continue;
                }
                preg_match('/^(?:(\d+)\|)?(?:(note|ticket|task):)?(.*)$/i', trim($line), $parts);
                $steps[] = ['days' => min(365, (int) ($parts[1] ?? 0)), 'action' => strtolower($parts[2] ?: 'task'), 'title' => trim($parts[3])];
            }
            abort_unless(count($steps) > 0 && count($steps) <= 30, 422, 'Add between 1 and 30 workflow steps.');
            $payload['steps'] = $steps;
        }
        if ($kind === 'voice_agent') {
            $payload['greeting'] = $data['greeting'] ?? 'Hello, this is BlackSync. How can I help you today?';
        }
        $record = $this->records->create([
            'kind' => $kind, 'title' => $data['title'], 'organization_id' => $data['organization_id'] ?? null,
            'user_id' => $this->currentUser()->id, 'status' => in_array($kind, ['workflow', 'voice_agent']) ? 'draft' : 'open',
            'due_at' => $data['due_at'] ?? null, 'data' => $payload,
        ]);

        return response()->json(['message' => 'Saved.', 'id' => $record->id]);
    }

    public function update(int $id): JsonResponse
    {
        $record = $this->records->findOrFail($id);
        if ($record->organization_id) {
            $this->organization($record->organization_id);
        } else {
            abort_unless(bouncer()->hasPermission('workspace.settings'), 403);
        }
        $data = request()->validate(['status' => 'required|in:open,in_progress,waiting,resolved,draft,active,paused', 'title' => 'sometimes|required|string|max:255']);
        $this->records->update($data, $id);

        return response()->json(['message' => 'Updated.']);
    }

    public function important(int $id): JsonResponse
    {
        $organization = $this->organization($id);
        $data = request()->validate(['activity_id' => 'required|integer']);
        $activity = app(ActivityRepository::class)->getModel()->newQuery()->whereKey($data['activity_id'])->where(function ($query) use ($organization) {
            $query->whereHas('persons', fn ($people) => $people->where('organization_id', $organization->id))
                ->orWhereIn('activities.id', DB::table('workspace_organization_activities')->where('organization_id', $organization->id)->select('activity_id'));
        })->firstOrFail();
        $key = 'important:'.$organization->id.':'.$activity->id;
        $existing = $this->records->getModel()->newQuery()->where('external_key', $key)->first();
        if ($existing) {
            $existing->delete();
        } else {
            $this->records->create(['kind' => 'important', 'organization_id' => $organization->id, 'user_id' => $this->currentUser()->id, 'title' => $activity->title, 'external_key' => $key, 'data' => ['activity_id' => $activity->id]]);
        }

        return response()->json(['message' => $existing ? 'Removed from important.' : 'Marked important.']);
    }

    public function labels(int $id): JsonResponse
    {
        $this->organization($id);
        $data = request()->validate(['labels' => 'nullable|string|max:1500']);
        $labels = array_values(array_unique(array_filter(array_map(fn ($label) => mb_substr(trim($label), 0, 80), explode(',', $data['labels'] ?? '')))));
        abort_if(count($labels) > 20, 422, 'Use at most 20 tags.');
        DB::transaction(function () use ($id, $labels) {
            DB::table('workspace_lead_labels')->where('organization_id', $id)->delete();
            foreach ($labels as $label) {
                DB::table('workspace_lead_labels')->insert(['organization_id' => $id, 'label' => $label]);
            }
        });

        return response()->json(['message' => 'Tags updated.', 'labels' => $labels]);
    }

    public function enroll(int $id): JsonResponse
    {
        $workflow = $this->records->getModel()->newQuery()->where('kind', 'workflow')->findOrFail($id);
        $data = request()->validate(['organization_id' => 'required|integer']);
        $organization = $this->organization($data['organization_id']);
        abort_unless($workflow->status === 'active', 422, 'Activate this workflow before enrolling leads.');
        $key = 'workflow:'.$id.':lead:'.$organization->id;
        $count = DB::transaction(function () use ($workflow, $organization, $key) {
            if ($this->records->getModel()->newQuery()->where('external_key', $key)->exists()) {
                return 0;
            }
            $run = $this->records->create(['kind' => 'workflow_run', 'title' => $workflow->title, 'organization_id' => $organization->id, 'user_id' => $this->currentUser()->id, 'external_key' => $key, 'status' => 'active', 'data' => ['workflow_id' => $workflow->id]]);
            $person = $organization->persons()->orderBy('id')->first();
            foreach ($workflow->data['steps'] ?? [] as $step) {
                $title = Str::limit(str_replace('{{lead}}', $organization->name, $step['title']), 255, '');
                if ($step['action'] === 'ticket') {
                    $this->records->create(['kind' => 'ticket', 'title' => $title, 'organization_id' => $organization->id, 'user_id' => $organization->user_id, 'status' => 'open', 'due_at' => now()->addDays($step['days']), 'data' => ['workflow_run_id' => $run->id]]);
                } else {
                    $note = $step['action'] === 'note';
                    $at = now()->addDays($step['days']);
                    $activity = app(ActivityRepository::class)->create(['type' => $note ? 'note' : 'lunch', 'title' => $title, 'comment' => $note ? $title : 'Workflow: '.$workflow->title, 'user_id' => $organization->user_id ?? $this->currentUser()->id, 'is_done' => $note ? 1 : 0, 'schedule_from' => $note ? null : $at, 'schedule_to' => $note ? null : $at->copy()->addMinutes(30)]);
                    if ($person) {
                        $activity->persons()->attach($person->id);
                    }
                    DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organization->id, 'activity_id' => $activity->id]);
                }
            }

            return count($workflow->data['steps'] ?? []);
        });

        return response()->json(['message' => $count ? $count.' workflow steps created.' : 'This lead is already enrolled.']);
    }
}
