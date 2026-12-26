<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Webkul\Lead\Repositories\PipelineRepository;
use Webkul\Lead\Repositories\StageRepository;
use Webkul\Workspace\Platform\PipelineRules;

class PipelineController extends Controller
{
    public function __construct(protected PipelineRepository $pipelines, protected StageRepository $stages) {}

    public function index()
    {
        abort_unless(bouncer()->hasPermission('workspace.settings'), 403);

        $templates = require __DIR__.'/../../Config/onboarding.php';
        $template = $templates[(string) request('template')] ?? null;
        $templateStages = $template ? collect($template['stages'])->map(fn ($name, $index) => ['name' => $name, 'type' => 'open', 'probability' => min(90, 10 + $index * 15)])->push(['name' => $template['won'], 'type' => 'won', 'probability' => 100])->push(['name' => $template['lost'], 'type' => 'lost', 'probability' => 0]) : null;

        $pipelines = $this->pipelines->getModel()->with('stages')->get();
        $stageCounts = DB::table('leads')->whereNotNull('lead_pipeline_stage_id')->groupBy('lead_pipeline_stage_id')->pluck(DB::raw('count(*)'), 'lead_pipeline_stage_id');
        $old = old('_pipeline_key');
        $selected = $old ?? ($template || request()->has('new') ? 'new' : (string) (request('pipeline') ?: ($pipelines->firstWhere('is_default', true) ?? $pipelines->first())?->id ?? 'new'));

        return view('workspace::pipelines.index', ['template' => $template, 'templateStages' => $templateStages, 'pipelines' => $pipelines, 'stageCounts' => $stageCounts, 'selected' => $selected, 'rules' => app(PipelineRules::class)->all()]);
    }

    public function storeRule()
    {
        abort_unless(bouncer()->hasPermission('workspace.settings'), 403);
        $data = request()->validate(['from_stage_id' => 'required|integer|exists:lead_pipeline_stages,id', 'to_stage_id' => 'required|integer|exists:lead_pipeline_stages,id']);
        app(PipelineRules::class)->save((int) $data['from_stage_id'], (int) $data['to_stage_id'], auth()->guard('user')->id());

        return back()->with('success', 'Move rule saved. It applies to deals that land in that stage from now on; deals already there stay put.');
    }

    public function toggleRule(int $id)
    {
        abort_unless(bouncer()->hasPermission('workspace.settings'), 403);
        app(PipelineRules::class)->toggle($id);

        return back()->with('success', 'Move rule updated.');
    }

    public function deleteRule(int $id)
    {
        abort_unless(bouncer()->hasPermission('workspace.settings'), 403);
        app(PipelineRules::class)->delete($id);

        return back()->with('success', 'Move rule removed. No deals were moved back.');
    }

    public function save(?int $id = null)
    {
        abort_unless(bouncer()->hasPermission('workspace.settings'), 403);
        $data = request()->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('lead_pipelines', 'name')->ignore($id)],
            'rotten_days' => 'required|integer|min:0|max:3650',
            'stages' => 'required|array|min:3|max:50',
            'stages.*.id' => 'nullable|integer|distinct',
            'stages.*.name' => 'required|string|max:100|distinct:ignore_case',
            'stages.*.type' => 'required|in:open,won,lost',
            'stages.*.probability' => 'required|integer|min:0|max:100',
        ]);
        // Validation rebuilds the rows with existing stages first: put them back in the order they were sent.
        ksort($data['stages']);
        $types = collect($data['stages'])->pluck('type');
        if ($types->filter(fn ($v) => $v === 'won')->count() !== 1 || $types->filter(fn ($v) => $v === 'lost')->count() !== 1 || ! $types->contains('open')) {
            throw ValidationException::withMessages(['stages' => 'Include at least one open stage, exactly one won stage and exactly one lost stage.']);
        }
        $pipeline = DB::transaction(function () use ($data, $id) {
            $pipeline = $id ? $this->pipelines->getModel()->lockForUpdate()->findOrFail($id) : $this->pipelines->getModel()->create(['name' => $data['name'], 'rotten_days' => $data['rotten_days'], 'is_default' => false]);
            $existing = $pipeline->stages()->lockForUpdate()->get()->keyBy('id');
            $submitted = collect($data['stages'])->pluck('id')->filter()->map(fn ($v) => (int) $v);
            if ($submitted->diff($existing->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['stages' => 'One or more stages belong to another pipeline.']);
            }
            foreach ($existing as $stage) {
                if (! $submitted->contains($stage->id) && ($stage->leads()->exists() || DB::table('workspace_stage_history')->where('previous_stage_id', $stage->id)->orWhere('new_stage_id', $stage->id)->exists())) {
                    throw ValidationException::withMessages(['stages' => 'A stage with opportunities or history cannot be removed. Rename or reorder it instead.']);
                }
            }
            foreach (array_values($data['stages']) as $order => $row) {
                $stage = ! empty($row['id']) ? $existing->get($row['id']) : null;
                $oldType = $stage ? (in_array($stage->code, ['won', 'lost']) ? $stage->code : 'open') : null;
                if ($stage && $oldType !== $row['type']) {
                    throw ValidationException::withMessages(['stages' => 'Existing stage types cannot be changed. Add a new stage instead.']);
                }
                $values = ['name' => $row['name'], 'code' => $stage?->code ?? ($row['type'] === 'open' ? 'open_'.Str::lower(Str::random(12)) : $row['type']), 'sort_order' => $order + 1, 'probability' => $row['type'] === 'won' ? 100 : ($row['type'] === 'lost' ? 0 : $row['probability']), 'lead_pipeline_id' => $pipeline->id];
                $stage ? $this->stages->update($values, $stage->id) : $this->stages->create($values);
            }
            foreach ($existing->keys()->diff($submitted) as $stageId) {
                $this->stages->delete($stageId);
            }
            $pipeline->update(['name' => $data['name'], 'rotten_days' => $data['rotten_days']]);

            return $pipeline;
        });

        return redirect()->route('admin.workspace.pipelines.index', ['pipeline' => $pipeline->id])->with('success', 'Pipeline saved.');
    }
}
