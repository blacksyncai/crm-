<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Workspace\Repositories\IndustryRepository;

/** Conservative local evidence classification. Never changes source records or manual decisions. */
class IndustryClassifier
{
    protected ?array $rules = null;

    public function seed(): void
    {
        foreach (array_keys(require __DIR__.'/../Config/industries.php') as $name) {
            $repository = app(IndustryRepository::class);
            if (! $repository->getModel()->newQuery()->where('classification_key', Str::slug($name))->exists()) {
                $repository->named($name)->update(['classification_key' => Str::slug($name)]);
            }
        }
    }

    public function classify(array $sources): array
    {
        if ($this->rules === null) {
            $this->rules = require __DIR__.'/../Config/industries.php';
            foreach (app(IndustryRepository::class)->getModel()->newQuery()->get(['name', 'classification_key']) as $industry) {
                $canonical = collect(array_keys($this->rules))->first(fn ($name) => Str::slug($name) === $industry->classification_key) ?? $industry->name;
                $this->rules[$canonical][] = $industry->name;
            }
        }
        $rules = $this->rules;
        $strong = [];
        $weak = [];
        $proof = [];
        foreach ($sources as $source) {
            $text = Str::lower(strip_tags((string) $source['text']));
            foreach ($rules as $name => $terms) {
                foreach (array_unique(array_merge([$name], $terms)) as $term) {
                    if (preg_match('/(?<![a-z])'.preg_quote(Str::lower($term), '/').'(?:s)?(?![a-z])/u', $text)) {
                        // Conversation mentions alone can refer to a customer or an unrelated company.
                        if (in_array($source['kind'], ['name', 'tag', 'industry'], true)) {
                            $strong[$name] = true;
                        } else {
                            $weak[$name][$source['kind']] = true;
                        }
                        $proof[] = ['source' => $source['kind'], 'match' => $term, 'industry' => $name];
                        break;
                    }
                }
            }
        }
        foreach ($weak as $name => $kinds) {
            if (isset($kinds['description']) && (isset($kinds['website']) || isset($kinds['conversation']))) {
                $strong[$name] = true;
            }
        }
        // Explicit custom industry fields/tags are authoritative, including industries outside the starter list.
        $explicit = collect($sources)->where('kind', 'industry')->pluck('text')->map(fn ($name) => trim(strip_tags($name)))->filter(fn ($name) => $name !== '' && mb_strlen($name) <= 120)->unique(fn ($name) => Str::lower($name))->values();
        if ($explicit->count() === 1 && in_array(Str::lower($explicit->first()), ['unclassified', 'unknown', 'n/a', 'not specified', 'other'])) {
            return ['name' => null, 'evidence' => [['source' => 'review', 'match' => 'Existing industry needs review']]];
        }
        if ($explicit->count() === 1) {
            return ['name' => $explicit->first(), 'evidence' => [['source' => 'industry', 'match' => $explicit->first()]]];
        }
        if ($explicit->count() > 1) {
            return ['name' => null, 'evidence' => [['source' => 'review', 'match' => 'Conflicting explicit industries']]];
        }

        return ['name' => count($strong) === 1 ? array_key_first($strong) : null, 'evidence' => array_slice($proof, 0, 30) ?: [['source' => 'review', 'match' => 'Insufficient verified evidence']]];
    }

    public function run(?array $organizationIds = null): int
    {
        $this->rules = null;
        $count = 0;
        // Batched queries keep the migration and repeated scans bounded. The unique assignment key makes reruns idempotent.
        DB::table('organizations')->when($organizationIds !== null, fn ($q) => $q->whereIn('id', $organizationIds))->orderBy('id')->chunkById(150, function ($companies) use (&$count) {
            $ids = $companies->pluck('id');
            $labels = DB::table('workspace_lead_labels')->whereIn('organization_id', $ids)->get()->groupBy('organization_id');
            $people = DB::table('persons')->whereIn('organization_id', $ids)->pluck('organization_id', 'id');
            $deals = DB::table('leads')->whereIn('person_id', $people->keys())->get()->groupBy(fn ($deal) => $people[$deal->person_id]);
            $notes = DB::table('activities')->join('workspace_organization_activities', 'activities.id', '=', 'workspace_organization_activities.activity_id')->whereIn('organization_id', $ids)->where('activities.type', 'note')->select('organization_id', 'comment')->get()->groupBy('organization_id');
            $history = DB::table('activities')->join('person_activities', 'activities.id', '=', 'person_activities.activity_id')->whereIn('person_id', $people->keys())->select('person_id', 'comment')->get();
            foreach ($history as $entry) {
                $organizationId = $people[$entry->person_id];
                $items = collect($notes->get($organizationId, []));
                $items->push((object) ['comment' => $entry->comment]);
                $notes[$organizationId] = $items;
            }
            $dealOwners = DB::table('leads')->whereIn('person_id', $people->keys())->pluck('person_id', 'id');
            foreach (DB::table('activities')->join('lead_activities', 'activities.id', '=', 'lead_activities.activity_id')->whereIn('lead_id', $dealOwners->keys())->select('lead_id', 'comment')->get() as $entry) {
                $organizationId = $people[$dealOwners[$entry->lead_id]];
                $items = collect($notes->get($organizationId, []));
                $items->push((object) ['comment' => $entry->comment]);
                $notes[$organizationId] = $items;
            }
            $calls = DB::table('workspace_communications')->whereIn('organization_id', $ids)->select('organization_id', 'body', 'data')->get()->groupBy('organization_id');
            $sites = DB::table('workspace_blacksync_fits')->whereIn('organization_id', $ids)->get()->keyBy('organization_id');
            $fields = DB::table('attribute_values')->join('attributes', 'attributes.id', '=', 'attribute_values.attribute_id')->where('attribute_values.entity_type', 'organizations')->whereIn('entity_id', $ids)->whereIn('attributes.code', ['industry', 'sector', 'description'])->leftJoin('attribute_options', function ($join) {
                $join->on('attribute_options.attribute_id', '=', 'attributes.id')->on('attribute_options.id', '=', 'attribute_values.integer_value');
            })->select('entity_id', 'attributes.code', 'text_value', 'attribute_options.name as option_name')->get()->groupBy('entity_id');
            $coreTags = DB::table('tags')->join('person_tags', 'tags.id', '=', 'person_tags.tag_id')->whereIn('person_id', $people->keys())->select('person_id', 'tags.name')->get();
            foreach ($coreTags as $tag) {
                $orgId = $people[$tag->person_id];
                $items = collect($labels->get($orgId, []));
                $items->push((object) ['label' => $tag->name]);
                $labels[$orgId] = $items;
            }
            foreach (DB::table('tags')->join('lead_tags', 'tags.id', '=', 'lead_tags.tag_id')->whereIn('lead_id', $dealOwners->keys())->select('lead_id', 'tags.name')->get() as $tag) {
                $orgId = $people[$dealOwners[$tag->lead_id]];
                $items = collect($labels->get($orgId, []));
                $items->push((object) ['label' => $tag->name]);
                $labels[$orgId] = $items;
            }
            foreach ($companies as $company) {
                $sources = [['kind' => 'name', 'text' => $company->name]];
                foreach ($labels->get($company->id, []) as $label) {
                    $explicit = preg_match('/^(?:industry|sector)\s*:\s*(.{1,120})$/i', $label->label, $m);
                    $sources[] = ['kind' => $explicit ? 'industry' : 'tag', 'text' => $explicit ? $m[1] : $label->label];
                }
                foreach ($fields->get($company->id, []) as $field) {
                    if ($value = $field->option_name ?: $field->text_value) {
                        $sources[] = ['kind' => $field->code === 'description' ? 'description' : 'industry', 'text' => $value];
                    }
                }
                foreach ($deals->get($company->id, []) as $deal) {
                    $sources[] = ['kind' => 'description', 'text' => $deal->description ?? ''];
                }
                foreach ($notes->get($company->id, []) as $note) {
                    $sources[] = ['kind' => 'conversation', 'text' => $note->comment];
                }
                foreach ($calls->get($company->id, []) as $call) {
                    $data = json_decode($call->data ?? '{}', true);
                    $sources[] = ['kind' => 'conversation', 'text' => ($call->body ?? '').' '.($data['transcript'] ?? '')];
                }
                $signals = json_decode($sites->get($company->id)?->signals ?? '{}', true);
                if (! empty($signals['website_ok'])) {
                    $sources[] = ['kind' => 'website', 'text' => ($signals['title'] ?? '').' '.collect($signals['industries'] ?? [])->pluck('label')->implode(' ')];
                }
                $count += $this->save('organization', $company->id, $sources);
            }
        });
        if ($organizationIds === null) {
            DB::table('persons')->whereNull('organization_id')->orderBy('id')->chunkById(150, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    $count += $this->save('person', $row->id, [['kind' => 'name', 'text' => $row->name], ['kind' => 'description', 'text' => $row->job_title ?? '']]);
                }
            });
            DB::table('leads')->whereNull('person_id')->orderBy('id')->chunkById(150, function ($rows) use (&$count) {
                foreach ($rows as $row) {
                    $count += $this->save('lead', $row->id, [['kind' => 'name', 'text' => $row->title], ['kind' => 'description', 'text' => $row->description ?? '']]);
                }
            });
        }

        return $count;
    }

    protected function save(string $type, int $id, array $sources): int
    {
        return DB::transaction(function () use ($type, $id, $sources) {
            // Lock the source record as well so a concurrent manual assignment always wins.
            if (! DB::table(['organization' => 'organizations', 'person' => 'persons', 'lead' => 'leads'][$type])->where('id', $id)->lockForUpdate()->first()) {
                return 0;
            }
            $existing = DB::table('workspace_industry_assignments')->where('entity_type', $type)->where('entity_id', $id)->first();
            if ($existing?->method === 'manual') {
                return 0;
            }
            $result = $this->classify($sources);
            $repository = app(IndustryRepository::class);
            $industry = $result['name'] ? ($repository->getModel()->newQuery()->where('classification_key', Str::slug($result['name']))->first() ?? $repository->named($result['name'])) : null;
            $repository->assign($type, $id, $industry?->id, 'automatic', $result['evidence']);

            return 1;
        });
    }
}
