<?php

namespace Webkul\Workspace\Http\Controllers\Settings;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Webkul\Workspace\Http\Controllers\Controller;
use Webkul\Workspace\Jobs\SyncDriveSource;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Platform\DriveSync;
use Webkul\Workspace\Platform\GoogleDrive;
use Webkul\Workspace\Platform\IntegrationException;
use Webkul\Workspace\Services\Connections;

/**
 * Settings → Google Drive: connect a Google account, browse its Drive, and turn Sheets, CSV and Excel files, Doc
 * tables or whole folders into lists that keep the CRM's leads and contacts in step.
 */
class GoogleDriveController extends Controller
{
    public function __construct(protected GoogleDrive $drive, protected DriveSync $sync) {}

    public function index()
    {
        $client = app(Connections::class)->settings('google');
        $sources = Record::query()->where('kind', DriveSync::KIND)->orderByDesc('id')->get();

        return view('workspace::settings.google-drive', [
            'configured' => ! empty($client['client_id']) && ! empty($client['client_secret']),
            'accounts' => Connection::query()->where('kind', GoogleDrive::KIND)->orderBy('id')->get(),
            'sources' => $sources,
            'users' => DB::table('users')->where('status', 1)->orderBy('name')->get(['id', 'name']),
            'pipelines' => DB::table('lead_pipelines')->orderBy('id')->get(['id', 'name']),
            'stages' => DB::table('lead_pipeline_stages')->whereNotIn('code', ['won', 'lost'])->orderBy('sort_order')->get(['id', 'name', 'lead_pipeline_id']),
            'fields' => DriveSync::FIELDS,
            'intervals' => DriveSync::INTERVALS,
        ]);
    }

    /** One folder (or a search) in the connected Drive, as JSON for the file browser. */
    public function browse()
    {
        $data = request()->validate(['account' => 'required|integer', 'where' => 'nullable|string|max:200', 'q' => 'nullable|string|max:120', 'page' => 'nullable|string|max:500']);
        $account = $this->account((int) $data['account']);
        try {
            $result = $this->drive->browse($account, $data['where'] ?? 'root', $data['q'] ?? null, $data['page'] ?? null);
            if (($data['where'] ?? 'root') === 'root' && empty($data['q']) && empty($data['page'])) {
                $result['drives'] = $this->drive->drives($account);
            }
        } catch (IntegrationException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($result);
    }

    /** The first rows of a file and a suggested column mapping, so the person can check it before syncing. */
    public function preview()
    {
        $data = request()->validate(['account' => 'required|integer', 'file' => 'required|string|max:200', 'tab' => 'nullable|string|max:200']);
        $account = $this->account((int) $data['account']);
        try {
            $file = $this->drive->file($account, $data['file']);
            if ($file['kind'] === 'folder') {
                $files = $this->drive->listFiles($account, $file['id']);

                return response()->json(['file' => $file, 'files' => array_slice($files, 0, 50)]);
            }
            abort_unless($file['kind'] === 'list', 422, 'Pick a Google Sheet, CSV, Excel file or Google Doc.');
            $tabs = $file['mime'] === GoogleDrive::SHEET ? $this->drive->tabs($account, $file['id']) : [];
            $tab = $data['tab'] ?? ($tabs[0] ?? null);
            $rows = $this->drive->rows($account, $file, $tab);
        } catch (IntegrationException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        $header = $rows[0] ?? [];

        return response()->json(['file' => $file, 'tabs' => $tabs, 'tab' => $tab, 'header' => $header, 'sample' => array_slice($rows, 1, 5), 'count' => max(0, count($rows) - 1), 'mapping' => (object) $this->sync->guess($header)]);
    }

    public function store()
    {
        $data = $this->validated(true);
        $account = $this->account((int) $data['account']);
        try {
            $file = $this->drive->file($account, $data['file']);
        } catch (IntegrationException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
        $type = $file['kind'] === 'folder' ? 'folder' : 'file';
        abort_unless($type === 'folder' || $file['kind'] === 'list', 422, 'Pick a Google Sheet, CSV, Excel file, Google Doc or a folder.');
        $key = 'drive:'.md5($file['id'].'|'.($data['tab'] ?? ''));
        if (Record::query()->where('external_key', $key)->exists()) {
            throw ValidationException::withMessages(['file' => 'This list is already syncing. Press Sync now on it below.']);
        }
        $mapping = $type === 'file' ? $this->mapping($data['mapping'] ?? []) : [];
        $source = Record::query()->create([
            'kind' => DriveSync::KIND, 'user_id' => (int) $data['owner_id'], 'title' => mb_substr($file['name'].(! empty($data['tab']) ? ' · '.$data['tab'] : ''), 0, 190),
            'status' => 'active', 'external_key' => $key, 'due_at' => null,
            'data' => [
                'connection_id' => $account->id, 'file_id' => $file['id'], 'mime' => $file['mime'], 'type' => $type, 'link' => $file['link'],
                'tab' => $data['tab'] ?? null, 'mapping' => $mapping, 'interval' => (int) $data['interval'], 'keep_other' => (bool) ($data['keep_other'] ?? true),
                'pipeline_id' => $data['pipeline_id'] ?? null, 'stage_id' => $data['stage_id'] ?? null, 'syncing' => true,
            ],
        ]);
        SyncDriveSource::dispatch($source->id, true)->afterCommit();

        return response()->json(['message' => 'Syncing '.$file['name'].' now. New rows become leads and contacts; this page updates when it finishes.', 'id' => $source->id]);
    }

    public function update(int $id)
    {
        $source = $this->source($id);
        $data = $this->validated(false);
        $settings = $source->data ?? [];
        if (array_key_exists('mapping', $data) && ($settings['type'] ?? 'file') === 'file') {
            $settings['mapping'] = $this->mapping($data['mapping'] ?? []);
            // A new mapping means every row is read again; unchanged rows still never duplicate.
            $settings['hashes'] = [];
            $settings['versions'] = [];
        }
        foreach (['interval', 'pipeline_id', 'stage_id', 'keep_other'] as $field) {
            if (array_key_exists($field, $data)) {
                $settings[$field] = $field === 'interval' ? (int) $data[$field] : $data[$field];
            }
        }
        $source->data = $settings;
        if (! empty($data['owner_id'])) {
            $source->user_id = (int) $data['owner_id'];
        }
        if (array_key_exists('paused', $data)) {
            $source->status = $data['paused'] ? 'paused' : 'active';
        }
        $source->due_at = $source->status === 'paused' ? null : $this->sync->nextDue($settings);
        $source->save();

        return response()->json(['message' => $source->status === 'paused' ? 'Paused. Nothing changes in the CRM until you resume it.' : 'Saved.']);
    }

    public function run(int $id)
    {
        $source = $this->source($id);
        $data = $source->data ?? [];
        $data['syncing'] = true;
        $source->forceFill(['data' => $data])->save();
        SyncDriveSource::dispatch($source->id, true)->afterCommit();

        return response()->json(['message' => 'Sync started.']);
    }

    /** Live status for the page while a sync runs. */
    public function status()
    {
        return response()->json(Record::query()->where('kind', DriveSync::KIND)->get()->map(fn ($s) => ['id' => $s->id, 'status' => $s->status, 'syncing' => ! empty($s->data['syncing']), 'last' => $s->data['last_run'] ?? null, 'error' => $s->data['last_error'] ?? null, 'synced_at' => $s->data['last_synced_at'] ?? null])->values());
    }

    /** Stops syncing a list. Leads and contacts it already brought in stay in the CRM. */
    public function destroy(int $id)
    {
        $this->source($id)->delete();

        return response()->json(['message' => 'Stopped syncing. The leads and contacts it brought in stay in the CRM.']);
    }

    /** Forgets a Google account's Drive access. Its lists stop syncing; nothing already imported is removed. */
    public function disconnect(int $id)
    {
        $account = $this->account($id);
        Record::query()->where('kind', DriveSync::KIND)->get()->filter(fn ($s) => (int) ($s->data['connection_id'] ?? 0) === $account->id)
            ->each(fn ($s) => $s->forceFill(['status' => 'paused', 'due_at' => null])->save());
        $account->delete();

        return response()->json(['message' => 'Google Drive disconnected. Its lists are paused; leads and contacts already imported stay.']);
    }

    protected function validated(bool $creating): array
    {
        $stages = request('pipeline_id') ? DB::table('lead_pipeline_stages')->where('lead_pipeline_id', request('pipeline_id'))->pluck('id')->all() : [];

        return request()->validate([
            'account' => [$creating ? 'required' : 'nullable', 'integer'],
            'file' => [$creating ? 'required' : 'nullable', 'string', 'max:200'],
            'tab' => 'nullable|string|max:200',
            'mapping' => 'nullable|array|max:200',
            'mapping.*' => ['nullable', Rule::in(array_merge([''], array_keys(DriveSync::FIELDS)))],
            'owner_id' => [$creating ? 'required' : 'nullable', 'integer', Rule::exists('users', 'id')->where('status', 1)],
            'interval' => [$creating ? 'required' : 'nullable', Rule::in(array_keys(DriveSync::INTERVALS))],
            'pipeline_id' => ['nullable', 'integer', Rule::exists('lead_pipelines', 'id')],
            'stage_id' => ['nullable', 'integer', Rule::in($stages)],
            'keep_other' => 'nullable|boolean',
            'paused' => 'nullable|boolean',
        ]);
    }

    /** Column index → CRM field, without blanks; every list needs something to match a person by. */
    protected function mapping(array $mapping): array
    {
        $clean = collect($mapping)->filter(fn ($field) => $field !== null && $field !== '')->mapWithKeys(fn ($field, $index) => [(string) (int) $index => $field]);
        if ($clean->duplicates()->isNotEmpty()) {
            throw ValidationException::withMessages(['mapping' => 'Each CRM field can come from one column only: '.$clean->duplicates()->map(fn ($f) => DriveSync::FIELDS[$f])->unique()->implode(', ').'.']);
        }
        if (! $clean->intersect(['email', 'email2', 'phone', 'phone2', 'company'])->count()) {
            throw ValidationException::withMessages(['mapping' => 'Pick the column with an email, a phone or a company, so the CRM can tell people apart and never duplicate them.']);
        }

        return $clean->all();
    }

    protected function account(int $id): Connection
    {
        return Connection::query()->where('kind', GoogleDrive::KIND)->findOrFail($id);
    }

    protected function source(int $id): Record
    {
        return Record::query()->where('kind', DriveSync::KIND)->findOrFail($id);
    }
}
