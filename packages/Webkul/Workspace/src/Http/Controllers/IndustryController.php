<?php

namespace Webkul\Workspace\Http\Controllers;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Webkul\Workspace\Repositories\IndustryRepository;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Services\IndustryClassifier;
use Webkul\Workspace\Services\IndustryExplorer;

class IndustryController extends Controller
{
    public function index(IndustryExplorer $explorer, IndustryRepository $industries)
    {
        $groups = $explorer->groups($this->authorizedUserIds());
        $cards = $industries->all()->sortBy('name')->map(fn ($industry) => ['id' => $industry->id, 'name' => $industry->name, 'metrics' => $explorer->metrics($groups->where('industry_id', $industry->id))])->values();
        $cards->prepend(['id' => 'unclassified', 'name' => 'Unclassified', 'metrics' => $explorer->metrics($groups->whereNull('industry_id'))]);

        return view('workspace::industries.index', ['cards' => $cards, 'totals' => $explorer->metrics($groups)]);
    }

    public function show(string $id, IndustryExplorer $explorer, IndustryRepository $industries)
    {
        $industry = $id === 'unclassified' ? null : $industries->findOrFail($id);
        $filters = request()->validate(['q' => 'nullable|string|max:150', 'stage' => 'nullable|integer', 'status' => 'nullable|integer', 'tag' => 'nullable|string|max:80', 'owner' => 'nullable|integer', 'source' => 'nullable|integer', 'last_from' => 'nullable|date_format:Y-m-d', 'last_to' => 'nullable|date_format:Y-m-d', 'never_contacted' => 'nullable|boolean', 'missing' => 'nullable|in:email,phone,any,contact', 'tab' => 'nullable|in:companies,contacts,opportunities', 'page' => 'nullable|integer|min:1']);
        if (! empty($filters['last_from']) && ! empty($filters['last_to'])) {
            abort_if($filters['last_to'] < $filters['last_from'], 422, 'Last contact end date must be after the start date.');
        }
        $all = $explorer->groups($this->authorizedUserIds());
        $groups = $explorer->filter($all->filter(fn ($g) => $g['industry_id'] === $industry?->id), $filters);
        $tab = $filters['tab'] ?? 'companies';
        $rows = $tab === 'companies' ? $groups->where('type', 'organization')->values() : $groups->flatMap(fn ($g) => collect($g[$tab])->map(fn ($row) => $row + ['group' => $g]))->values();
        if ($tab === 'opportunities') {
            $rows = $rows->filter(fn ($deal) => (empty($filters['stage']) || (string) $deal['stage_id'] === (string) $filters['stage']) && (empty($filters['source']) || (string) $deal['source_id'] === (string) $filters['source']))->values();
        }
        $page = (int) request('page', 1);

        return view('workspace::industries.show', ['industry' => $industry, 'industryKey' => $id, 'filters' => $filters, 'tab' => $tab, 'metrics' => $explorer->metrics($groups), 'rows' => new LengthAwarePaginator($rows->forPage($page, 30), $rows->count(), 30, $page, ['path' => request()->url(), 'query' => request()->query()]), 'industries' => $industries->all()->sortBy('name'), 'statuses' => app(LeadStatusRepository::class)->ordered(), 'stages' => DB::table('lead_pipeline_stages')->join('lead_pipelines', 'lead_pipelines.id', '=', 'lead_pipeline_stages.lead_pipeline_id')->select('lead_pipeline_stages.id', 'lead_pipeline_stages.name', 'lead_pipelines.name as pipeline')->orderBy('lead_pipeline_stages.sort_order')->get(), 'sources' => DB::table('lead_sources')->orderBy('name')->get(), 'owners' => $all->map(fn ($g) => ['id' => $g['owner_id'], 'name' => $g['owner']])->whereNotNull('id')->unique('id')->sortBy('name'), 'tags' => $all->flatMap(fn ($g) => $g['tags'])->unique()->sort()]);
    }

    public function store(IndustryRepository $industries)
    {
        $data = request()->validate(['name' => 'required|string|max:120']);
        $name = trim(preg_replace('/\s+/u', ' ', $data['name']));
        abort_if($name === '' || Str::lower($name) === 'unclassified', 422, 'Choose a distinct industry name.');
        $industry = $industries->named($name);

        return redirect()->route('admin.workspace.industries.show', $industry->id)->with('success', 'Industry ready.');
    }

    public function update(int $id, IndustryRepository $industries)
    {
        $industry = $industries->findOrFail($id);
        $data = request()->validate(['name' => 'required|string|max:120']);
        $name = trim(preg_replace('/\s+/u', ' ', $data['name']));
        request()->merge(['normalized_name' => Str::lower($name)]);
        request()->validate(['normalized_name' => ['required', Rule::unique('workspace_industries')->ignore($id), Rule::notIn(['unclassified'])]]);
        $industries->update(['name' => $name, 'normalized_name' => Str::lower($name)], $industry->id);

        return back()->with('success', 'Industry renamed.');
    }

    public function bulk(IndustryExplorer $explorer, IndustryRepository $industries)
    {
        $data = request()->validate(['records' => 'required|array|min:1|max:300', 'records.*' => ['required', 'string', 'regex:/^(organization|person|lead):[1-9][0-9]*$/'], 'industry_id' => 'nullable|integer|exists:workspace_industries,id', 'set_industry' => 'nullable|boolean', 'status_id' => 'nullable|integer|exists:workspace_lead_statuses,id', 'owner_id' => 'nullable|integer|exists:users,id', 'add_tags' => 'nullable|string|max:800', 'remove_tags' => 'nullable|string|max:800']);
        $groups = $explorer->groups($this->authorizedUserIds());
        $keys = array_unique($data['records']);
        sort($keys);
        abort_unless(collect($keys)->every(fn ($key) => $groups->has($key)), 403, 'Some records are outside your access. No changes were made.');
        if (! empty($data['owner_id']) && $this->authorizedUserIds() !== null) {
            abort_unless(in_array((int) $data['owner_id'], $this->authorizedUserIds()), 403);
        }
        $tags = fn ($value) => collect(explode(',', $value ?? ''))->map(fn ($tag) => trim($tag))->filter()->unique()->values();
        $add = $tags($data['add_tags'] ?? '');
        $remove = $tags($data['remove_tags'] ?? '');
        abort_if($add->merge($remove)->contains(fn ($tag) => mb_strlen($tag) > 80), 422, 'Tags must be 80 characters or fewer.');
        DB::transaction(function () use ($keys, $data, $industries, $add, $remove) {
            foreach ($keys as $key) {
                [$type, $id] = explode(':', $key);
                $table = ['organization' => 'organizations', 'person' => 'persons', 'lead' => 'leads'][$type];
                $record = DB::table($table)->where('id', $id)->lockForUpdate()->first();
                abort_unless($record, 404);
                $this->ensureOwnerVisible($record->user_id);
                if (! empty($data['set_industry'])) {
                    $industries->assign($type, (int) $id, $data['industry_id'] ?? null, 'manual', [['source' => 'manual', 'match' => 'Assigned by team member']], $this->currentUser()->id);
                }
                if (! empty($data['owner_id'])) {
                    DB::table($table)->where('id', $id)->update(['user_id' => $data['owner_id'], 'updated_at' => now()]);
                }
                if ($type === 'organization') {
                    if (! empty($data['status_id'])) {
                        app(LeadStatusRepository::class)->assign([(int) $id], (int) $data['status_id']);
                    }
                    DB::table('workspace_lead_labels')->where('organization_id', $id)->whereIn('label', $remove)->delete();
                    foreach ($add as $label) {
                        DB::table('workspace_lead_labels')->insertOrIgnore(['organization_id' => $id, 'label' => $label]);
                    }
                }
            }
        });

        return back()->with('success', count($keys).' records updated. Contacts, activities and opportunity history preserved.');
    }

    public function classify(IndustryExplorer $explorer, IndustryClassifier $classifier)
    {
        $ids = $explorer->groups($this->authorizedUserIds())->where('type', 'organization')->pluck('id')->all();
        $classifier->run($ids);

        return back()->with('success', 'Classification refreshed. Manual assignments were preserved.');
    }
}
