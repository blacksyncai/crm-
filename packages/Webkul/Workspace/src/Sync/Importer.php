<?php

namespace Webkul\Workspace\Sync;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use Webkul\Activity\Models\ActivityProxy;
use Webkul\Contact\Models\OrganizationProxy;
use Webkul\Contact\Models\PersonProxy;
use Webkul\Email\Models\EmailProxy;
use Webkul\Lead\Models\LeadProxy;
use Webkul\Lead\Models\PipelineProxy;
use Webkul\Lead\Models\SourceProxy;
use Webkul\Lead\Models\StageProxy;
use Webkul\Lead\Models\TypeProxy;
use Webkul\User\Models\UserProxy;
use Webkul\Workspace\Jobs\EnrichContactPhoto;
use Webkul\Workspace\Models\BlacksyncFitProxy;
use Webkul\Workspace\Models\Integration;
use Webkul\Workspace\Models\SyncLinkProxy;
use Webkul\Workspace\Models\SyncRun;
use Webkul\Workspace\Platform\AssetSync;
use Webkul\Workspace\Repositories\LeadStatusRepository;
use Webkul\Workspace\Services\WebsiteScanner;

/**
 * Writes normalized provider records into Krayin, idempotently.
 *
 * Every imported record is remembered in `workspace_sync_links`, so a re-run
 * updates what it created before instead of duplicating it. Records that were
 * already in the CRM are matched by company name and contact email.
 */
class Importer
{
    /**
     * Per-kind counts: created, updated, skipped, failed.
     */
    protected array $stats = [];

    /**
     * The first few record errors, for the run log.
     */
    protected array $errors = [];

    /**
     * Source user id => local user id.
     */
    protected array $users = [];

    /**
     * Link cache: "type:externalId" => local id.
     */
    protected array $links = [];

    /**
     * Status label => workspace lead status id.
     */
    protected array $statuses = [];

    /**
     * Pipeline cache: name => pipeline.
     */
    protected array $pipelines = [];

    protected ?int $sourceId = null;

    protected ?int $typeId = null;

    protected int $processed = 0;

    public function __construct(
        protected Integration $integration,
        protected Provider $provider,
        protected SyncRun $run
    ) {}

    /**
     * Import everything, or what changed since a date.
     */
    public function run(?CarbonInterface $since = null): array
    {
        $this->mapUsers();

        $this->stage('companies', $this->provider->companies($since), fn ($record) => $this->importCompany($record));

        $this->stage('contacts', $this->provider->contacts($since), fn ($record) => $this->importContact($record));

        $this->stage('deals', $this->provider->deals($since), fn ($record) => $this->importDeal($record));

        $this->stage('activities', $this->provider->activities($since), fn ($record) => $this->importActivity($record));

        $this->stage('emails', $this->provider->emails($since), fn ($record) => $this->importEmail($record));

        $this->flush();

        return $this->stats;
    }

    /**
     * Import one kind of record, counting outcomes and keeping going past bad records.
     */
    protected function stage(string $kind, iterable $records, callable $import): void
    {
        $this->stats[$kind] ??= ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($records as $record) {
            try {
                $result = DB::transaction(fn () => $import($record));
            } catch (SyncException $exception) {
                throw $exception;
            } catch (Throwable $exception) {
                $result = 'failed';

                if (count($this->errors) < 20) {
                    $this->errors[] = Str::singular($kind).' '.($record['id'] ?? '?').': '.mb_substr($exception->getMessage(), 0, 300);
                }

                report($exception);
            }

            $this->stats[$kind][$result]++;

            if (++$this->processed % 50 === 0) {
                $this->flush();
            }
        }
    }

    /**
     * Save progress on the run so the UI can show it.
     */
    protected function flush(): void
    {
        $this->run->forceFill(['stats' => $this->stats + ($this->errors ? ['errors' => $this->errors] : [])])->save();
    }

    /**
     * Match source users to local users by email.
     */
    protected function mapUsers(): void
    {
        $local = UserProxy::modelClass()::query()->pluck('id', 'email')->mapWithKeys(fn ($id, $email) => [strtolower($email) => $id]);

        foreach ($this->provider->users() as $user) {
            if (! empty($user['email']) && isset($local[strtolower($user['email'])])) {
                $this->users[(string) $user['id']] = $local[strtolower($user['email'])];
            }
        }
    }

    /**
     * The local owner for a source owner id.
     */
    protected function owner(mixed $externalId): ?int
    {
        if ($externalId !== null && isset($this->users[(string) $externalId])) {
            return $this->users[(string) $externalId];
        }

        return $this->integration->user_id ?? $this->integration->created_by;
    }

    /**
     * A company: a Krayin organization with a sales status.
     */
    protected function importCompany(array $record): string
    {
        $name = $this->clean($record['name'] ?? null, 255);

        if (! $name) {
            return 'skipped';
        }

        $model = OrganizationProxy::modelClass();

        $organization = $this->linked('company', $record['id'], $model);

        $result = 'updated';

        if (! $organization) {
            $organization = $model::query()->where('name', $name)->first();

            if (! $organization) {
                $organization = new $model;

                $result = 'created';
            }
        }

        // Organization names are unique: keep the old name rather than collide with another record.
        if ($organization->name !== $name && ! $model::query()->where('name', $name)->where('id', '!=', $organization->id ?? 0)->exists()) {
            $organization->name = $name;
        }

        if (! empty($record['address'])) {
            $organization->address = $record['address'];
        }

        if ($result === 'created' || $record['owner'] !== null) {
            $organization->user_id = $this->owner($record['owner'] ?? null);
        }

        if ($result === 'created' && ! empty($record['created_at'])) {
            $organization->created_at = $record['created_at'];
        }

        $organization->save();

        $this->remember('company', $record['id'], 'organization', $organization->id);

        // The company's website feeds the BlackSync opportunity agent.
        if ($host = app(WebsiteScanner::class)->host($record['url'] ?? null)) {
            $fit = BlacksyncFitProxy::modelClass()::query()->firstOrNew(['organization_id' => $organization->id]);

            if (! $fit->website) {
                $fit->website = $host;
                $fit->save();
            }
            app(AssetSync::class)->queue([$organization->id]);
        }

        if (! empty($record['status'])) {
            app(LeadStatusRepository::class)->assign([$organization->id], $this->statusId($record['status']));
        } elseif ($result === 'created') {
            app(LeadStatusRepository::class)->assign([$organization->id], app(LeadStatusRepository::class)->ordered()->first()?->id);
        }

        return $result;
    }

    /**
     * A contact: a Krayin person, matched to an existing one by email.
     */
    protected function importContact(array $record): string
    {
        $emails = array_values(array_unique(array_filter(array_map(fn ($email) => strtolower(trim((string) $email)), $record['emails'] ?? []))));

        $phones = array_values(array_unique(array_filter(array_map(fn ($phone) => trim((string) $phone), $record['phones'] ?? []))));

        $name = $this->clean($record['name'] ?? null, 255) ?: ($emails[0] ?? $phones[0] ?? null);

        if (! $name) {
            return 'skipped';
        }

        $model = PersonProxy::modelClass();

        $person = $this->linked('contact', $record['id'], $model);

        $result = 'updated';

        if (! $person && $emails && $this->provider->matchContactsByEmail()) {
            $person = $model::query()->where('emails', 'like', '%"'.str_replace(['%', '_'], ['\%', '\_'], $emails[0]).'"%')->first();
        }

        if (! $person) {
            $person = new $model;

            $result = 'created';
        }

        $organizationId = $this->linkedId('company', $record['company_id'] ?? null);

        if (! $organizationId && ! empty($record['company_name'])) {
            $organizationId = $this->organizationByName($record['company_name'], $record['owner'] ?? null);
        }

        $person->name = $name;
        $person->job_title = $this->clean($record['title'] ?? null, 255) ?? $person->job_title;
        $person->emails = array_map(fn ($email) => ['value' => $email, 'label' => 'work'], $emails) ?: ($person->emails ?? []);
        $person->contact_numbers = array_map(fn ($phone) => ['value' => $phone, 'label' => 'work'], $phones) ?: ($person->contact_numbers ?? []);
        $person->organization_id = $organizationId ?? $person->organization_id;

        if ($result === 'created' || ($record['owner'] ?? null) !== null) {
            $person->user_id = $this->owner($record['owner'] ?? null);
        }

        if ($result === 'created' && ! empty($record['created_at'])) {
            $person->created_at = $record['created_at'];
        }

        $person->unique_id = $this->personUniqueId($person, $record['id']);

        $person->save();

        $this->remember('contact', $record['id'], 'person', $person->id);

        if (is_string($record['photo_url'] ?? null) && str_starts_with($record['photo_url'], 'https://') && strlen($record['photo_url']) <= 2000) {
            EnrichContactPhoto::dispatch($person->id, $record['photo_url'])->afterCommit();
        }

        return $result;
    }

    /**
     * A deal: a Krayin lead on a matching pipeline and stage.
     */
    protected function importDeal(array $record): string
    {
        $model = LeadProxy::modelClass();

        $lead = $this->linked('deal', $record['id'], $model);

        $result = $lead ? 'updated' : 'created';

        $lead ??= new $model;

        $organizationId = $this->linkedId('company', $record['company_id'] ?? null);

        $personId = $this->linkedId('contact', $record['contact_id'] ?? null)
            ?? ($organizationId ? $this->companyContact($organizationId) : null);

        $pipeline = $this->pipeline($record['pipeline'] ?? null);

        $stage = $this->stageFor($pipeline, $record['state'] ?? 'open', $record['stage'] ?? null, $record['probability'] ?? null);

        $title = $this->clean($record['title'] ?? null, 255)
            ?: trim(($record['company_name'] ?? ($organizationId ? OrganizationProxy::modelClass()::find($organizationId)?->name : null) ?? $this->provider::label()).' '.trans('workspace::app.integrations.deal-suffix'));

        $closed = in_array($stage->code, ['won', 'lost']);

        $lead->fill([
            'title' => $title,
            'description' => $record['description'] ?? $lead->description,
            'lead_value' => (float) ($record['value'] ?? 0),
            'status' => 1,
            'lost_reason' => ($record['state'] ?? 'open') === 'lost' ? ($record['lost_reason'] ?? $lead->lost_reason) : null,
            'expected_close_date' => ! $closed ? ($record['close_date'] ?? null) : $lead->expected_close_date,
            'closed_at' => $closed ? (! empty($record['close_date']) ? Carbon::parse($record['close_date']) : ($lead->closed_at ?? now())) : null,
            'person_id' => $personId ?? $lead->person_id,
            'lead_pipeline_id' => $pipeline->id,
            'lead_pipeline_stage_id' => $stage->id,
            'lead_source_id' => $lead->lead_source_id ?? $this->sourceId(),
            'lead_type_id' => $lead->lead_type_id ?? $this->typeId(),
        ]);

        if ($result === 'created' || ($record['owner'] ?? null) !== null) {
            $lead->user_id = $this->owner($record['owner'] ?? null);
        }

        if ($result === 'created' && ! empty($record['created_at'])) {
            $lead->created_at = $record['created_at'];
        }

        $lead->save();

        $this->remember('deal', $record['id'], 'lead', $lead->id);

        return $result;
    }

    /**
     * A note, call, meeting or task: a Krayin activity linked to its contact and deal.
     */
    protected function importActivity(array $record): string
    {
        $types = ['note' => 'note', 'call' => 'call', 'meeting' => 'meeting', 'task' => 'lunch'];

        $type = $types[$record['type'] ?? 'note'] ?? 'note';

        if ($type === 'note' && empty($record['body'])) {
            return 'skipped';
        }

        $model = ActivityProxy::modelClass();

        $activity = $this->linked('activity', $record['id'], $model);

        $result = $activity ? 'updated' : 'created';

        $activity ??= new $model;

        $organizationId = $this->linkedId('company', $record['company_id'] ?? null);

        $personId = $this->linkedId('contact', $record['contact_id'] ?? null)
            ?? ($organizationId ? $this->companyContact($organizationId) : null);

        $leadId = $this->linkedId('deal', $record['deal_id'] ?? null);

        $dueAt = $record['due_at'] ?? null;

        $activity->fill([
            'title' => $this->clean($record['title'] ?? null, 255) ?? trans('workspace::app.activities.default-titles.'.$type),
            'type' => $type,
            'comment' => $record['body'] ?? null,
            'schedule_from' => $type === 'note' ? null : ($dueAt ?? $record['created_at'] ?? null),
            'schedule_to' => $type === 'note' ? null : ($record['ends_at'] ?? $dueAt ?? $record['created_at'] ?? null),
            'is_done' => $type === 'note' ? 1 : (int) (bool) ($record['done'] ?? false),
            'user_id' => $this->owner($record['owner'] ?? null),
        ]);

        if ($result === 'created' && ! empty($record['created_at'])) {
            $activity->created_at = $record['created_at'];
        }

        $activity->save();

        if ($personId) {
            DB::table('person_activities')->updateOrInsert(['activity_id' => $activity->id, 'person_id' => $personId]);
        }

        if ($leadId) {
            DB::table('lead_activities')->updateOrInsert(['activity_id' => $activity->id, 'lead_id' => $leadId]);
        }

        $this->remember('activity', $record['id'], 'activity', $activity->id);

        return $result;
    }

    /**
     * An email: a Krayin mail thread entry, shown in conversations and on the lead.
     */
    protected function importEmail(array $record): string
    {
        if (empty($record['subject']) && empty($record['body'])) {
            return 'skipped';
        }

        $model = EmailProxy::modelClass();

        $messageId = 'sync-'.$this->integration->id.'-'.Str::slug((string) $record['id']).'@'.$this->integration->provider.'.import';

        $email = $this->linked('email', $record['id'], $model)
            ?? $model::query()->where('message_id', $messageId)->first();

        $result = $email ? 'updated' : 'created';

        $email ??= new $model;

        $organizationId = $this->linkedId('company', $record['company_id'] ?? null);

        $incoming = ($record['direction'] ?? 'outgoing') === 'incoming';

        $email->forceFill([
            'subject' => $this->clean($record['subject'] ?? null, 255) ?? trans('workspace::app.conversations.no-subject'),
            'source' => $incoming ? 'email' : 'web',
            'user_type' => $incoming ? 'person' : 'admin',
            'name' => $this->clean($record['from_name'] ?? null, 255),
            'reply' => nl2br(e((string) ($record['body'] ?? ''))),
            'is_read' => $email->exists ? $email->is_read : 1,
            'folders' => [$incoming ? 'inbox' : 'sent'],
            'from' => $record['from'] ?? config('mail.from.address'),
            'reply_to' => $record['to'] ?? [],
            'unique_id' => $messageId,
            'message_id' => $messageId,
            'reference_ids' => [$messageId],
            'person_id' => $this->linkedId('contact', $record['contact_id'] ?? null) ?? ($organizationId ? $this->companyContact($organizationId) : null),
            'lead_id' => $this->linkedId('deal', $record['deal_id'] ?? null),
        ]);

        if (! $email->exists && ! empty($record['sent_at'])) {
            $email->created_at = $record['sent_at'];
        }

        $email->save();

        $this->remember('email', $record['id'], 'email', $email->id);

        return $result;
    }

    /**
     * The local record linked to an external id, if it still exists.
     */
    protected function linked(string $type, mixed $externalId, string $model)
    {
        $id = $this->linkedId($type, $externalId);

        return $id ? $model::query()->find($id) : null;
    }

    /**
     * The local id linked to an external id.
     */
    protected function linkedId(string $type, mixed $externalId): ?int
    {
        if ($externalId === null || $externalId === '') {
            return null;
        }

        $key = $type.':'.$externalId;

        if (! array_key_exists($key, $this->links)) {
            $this->links[$key] = SyncLinkProxy::modelClass()::query()
                ->where('integration_id', $this->integration->id)
                ->where('external_type', $type)
                ->where('external_id', (string) $externalId)
                ->value('entity_id');
        }

        return $this->links[$key];
    }

    /**
     * Remember which local record an external id became.
     */
    protected function remember(string $type, mixed $externalId, string $entityType, int $entityId): void
    {
        SyncLinkProxy::modelClass()::query()->updateOrCreate([
            'integration_id' => $this->integration->id,
            'external_type' => $type,
            'external_id' => (string) $externalId,
        ], [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ]);

        $this->links[$type.':'.$externalId] = $entityId;
    }

    /**
     * The workspace lead status with a label, created if it is new.
     */
    protected function statusId(string $label): int
    {
        $label = $this->clean($label, 100);

        $key = strtolower($label);

        if (! isset($this->statuses[$key])) {
            $repository = app(LeadStatusRepository::class);

            $status = $repository->getModel()->newQuery()->whereRaw('lower(name) = ?', [$key])->first()
                ?? $repository->create([
                    'name' => $label,
                    'color' => ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6', '#64748b'][crc32($key) % 8],
                    'sort_order' => (int) $repository->getModel()->newQuery()->max('sort_order') + 1,
                ]);

            $this->statuses[$key] = $status->id;
        }

        return $this->statuses[$key];
    }

    /**
     * The pipeline with a name, or the default pipeline; created if it is new.
     */
    protected function pipeline(?string $name)
    {
        $name = $this->clean($name, 255);

        $key = strtolower((string) $name);

        if (isset($this->pipelines[$key])) {
            return $this->pipelines[$key];
        }

        $model = PipelineProxy::modelClass();

        $pipeline = $name ? $model::query()->whereRaw('lower(name) = ?', [$key])->first() : null;

        $pipeline ??= $name ? null : ($model::query()->where('is_default', 1)->first() ?? $model::query()->first());

        if (! $pipeline) {
            $pipeline = $model::query()->create([
                'name' => $name ?? 'Sales Pipeline',
                'is_default' => $model::query()->exists() ? 0 : 1,
                'rotten_days' => 30,
            ]);
        }

        return $this->pipelines[$key] = $pipeline;
    }

    /**
     * The stage for a deal: the pipeline's won or lost stage, or an open stage by name.
     */
    protected function stageFor($pipeline, string $state, ?string $name, ?int $probability)
    {
        $model = StageProxy::modelClass();

        $stages = $model::query()->where('lead_pipeline_id', $pipeline->id)->orderBy('sort_order')->get();

        if (in_array($state, ['won', 'lost'])) {
            return $stages->firstWhere('code', $state) ?? $model::query()->create([
                'code' => $state,
                'name' => ucfirst($state),
                'probability' => $state === 'won' ? 100 : 0,
                'sort_order' => 1000 + ($state === 'won' ? 1 : 2),
                'lead_pipeline_id' => $pipeline->id,
            ]);
        }

        $open = $stages->reject(fn ($stage) => in_array($stage->code, ['won', 'lost']));

        $name = $this->clean($name, 255);

        if (! $name) {
            return $open->first() ?? $this->createStage($pipeline, 'New', $probability, $stages);
        }

        return $open->first(fn ($stage) => strtolower($stage->name) === strtolower($name))
            ?? $this->createStage($pipeline, $name, $probability, $stages);
    }

    /**
     * Add an open stage ahead of the won and lost stages.
     */
    protected function createStage($pipeline, string $name, ?int $probability, $stages)
    {
        $model = StageProxy::modelClass();

        $code = Str::slug($name) ?: 'stage';

        $base = $code;

        $suffix = 2;

        while ($stages->contains('code', $code) || in_array($code, ['won', 'lost'])) {
            $code = $base.'-'.$suffix++;
        }

        $order = (int) $stages->reject(fn ($stage) => in_array($stage->code, ['won', 'lost']))->max('sort_order') + 1;

        foreach ($stages->whereIn('code', ['won', 'lost']) as $closed) {
            if ($closed->sort_order <= $order) {
                $closed->update(['sort_order' => $order + ($closed->code === 'won' ? 100 : 101)]);
            }
        }

        return $model::query()->create([
            'code' => $code,
            'name' => $name,
            'probability' => $probability ?? 50,
            'sort_order' => $order,
            'lead_pipeline_id' => $pipeline->id,
        ]);
    }

    /**
     * A contact to hang company-level deals and activities on.
     *
     * Krayin reaches a company's deals and timeline through its contacts, so a company
     * without contacts gets one, named after it, the first time something needs it.
     */
    protected function companyContact(int $organizationId): int
    {
        $key = 'company-contact:'.$organizationId;

        if (isset($this->links[$key])) {
            return $this->links[$key];
        }

        $model = PersonProxy::modelClass();

        $person = $model::query()->where('organization_id', $organizationId)->orderBy('id')->first();

        if (! $person) {
            $organization = OrganizationProxy::modelClass()::query()->findOrFail($organizationId);

            $person = new $model;
            $person->name = $organization->name;
            $person->emails = [];
            $person->contact_numbers = [];
            $person->organization_id = $organizationId;
            $person->user_id = $organization->user_id;
            $person->unique_id = $this->personUniqueId($person, 'company-'.$organizationId);
            $person->save();
        }

        return $this->links[$key] = $person->id;
    }

    /**
     * An organization by name, created if missing.
     */
    protected function organizationByName(string $name, mixed $owner): ?int
    {
        $name = $this->clean($name, 255);

        if (! $name) {
            return null;
        }

        $model = OrganizationProxy::modelClass();

        return ($model::query()->where('name', $name)->first()
            ?? $model::query()->create(['name' => $name, 'user_id' => $this->owner($owner)]))->id;
    }

    /**
     * Krayin's person unique id, made distinct when another person already has it.
     */
    protected function personUniqueId($person, string $externalId): string
    {
        $parts = array_filter([
            $person->user_id,
            $person->organization_id,
            $person->emails[0]['value'] ?? null,
        ]);

        $uniqueId = implode('|', $parts);

        if (! empty($person->contact_numbers[0]['value'])) {
            $uniqueId .= '|'.$person->contact_numbers[0]['value'];
        }

        $taken = $uniqueId === '' || PersonProxy::modelClass()::query()
            ->where('unique_id', $uniqueId)
            ->when($person->exists, fn ($query) => $query->where('id', '!=', $person->id))
            ->exists();

        if ($taken) {
            $uniqueId .= '|'.$this->integration->provider.':'.$externalId;
        }

        return mb_substr($uniqueId, 0, 255);
    }

    /**
     * The lead source named after the provider.
     */
    protected function sourceId(): int
    {
        return $this->sourceId ??= SourceProxy::modelClass()::query()->firstOrCreate(['name' => $this->provider::label()])->id;
    }

    /**
     * The first lead type.
     */
    protected function typeId(): ?int
    {
        return $this->typeId ??= TypeProxy::modelClass()::query()->orderBy('id')->value('id')
            ?? TypeProxy::modelClass()::query()->create(['name' => 'New Business'])->id;
    }

    /**
     * Trim a string and cap its length, or null when empty.
     */
    protected function clean(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim(preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
