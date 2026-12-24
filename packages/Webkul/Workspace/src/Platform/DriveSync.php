<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Workspace\Models\Connection;
use Webkul\Workspace\Models\Record;
use Webkul\Workspace\Notifications\Notifier;
use Webkul\Workspace\Repositories\AcquisitionSourceRepository;

/**
 * Turns a list in Google Drive (a Sheet, CSV, Excel file or a Doc's table), or every list in a folder, into CRM leads
 * and contacts, and keeps them in step. A row is the same person when its email or phone matches; a row that has not
 * changed since the last sync is skipped; a changed row updates the contact it created. Nothing is ever deleted, and
 * contacts that belong to a teammate are never edited.
 */
class DriveSync
{
    public const KIND = 'drive_source';

    public const SOURCE = 'google_drive';

    /** CRM fields a column can feed, in the order the mapping screen lists them. */
    public const FIELDS = [
        'name' => 'Full name', 'first_name' => 'First name', 'last_name' => 'Last name',
        'email' => 'Email', 'email2' => 'Other email', 'phone' => 'Phone', 'phone2' => 'Other phone',
        'company' => 'Company', 'title' => 'Job title', 'website' => 'Website',
        'address' => 'Street address', 'city' => 'City', 'state' => 'State', 'zip' => 'ZIP',
        'notes' => 'Notes',
    ];

    /** How often a source re-reads its file, in minutes, and the words for it. */
    public const INTERVALS = [15 => 'Every 15 minutes', 60 => 'Every hour', 360 => 'Every 6 hours', 1440 => 'Once a day', 0 => 'Only when I press Sync'];

    protected array $stats = [];

    public function __construct(protected GoogleDrive $drive) {}

    /** The CRM field each header most likely means. Columns it cannot place are left out (their values go in the note). */
    public function guess(array $header): array
    {
        $patterns = [
            'email' => '/^(e-?mail|email address|work email|primary email|contact email)$/',
            'email2' => '/(secondary|other|personal|alt).{0,6}e-?mail/',
            'phone' => '/^(phone|phone number|mobile|cell|mobile phone|cell phone|telephone|tel|primary phone|work phone|direct( dial)?|contact phone|phone 1|wireless 1)$/',
            'phone2' => '/(phone|mobile|cell|landline|wireless).{0,4}(2|two)$|^(other|secondary|home|alt).{0,6}(phone|mobile|cell)|^landline/',
            'first_name' => '/^(first|first name|firstname|given name|owner first name)$/',
            'last_name' => '/^(last|last name|lastname|surname|family name|owner last name)$/',
            'name' => '/^(name|full name|contact|contact name|owner|owner name|person|lead name|client|client name)$/',
            'company' => '/^(company|company name|organization|organisation|business|business name|account|account name|brokerage|firm|employer)$/',
            'title' => '/^(title|job title|position|role|job)$/',
            'website' => '/^(website|web site|url|domain|company website|site)$/',
            'address' => '/^(address|street|street address|property address|mailing address|address 1|address line 1)$/',
            'city' => '/^(city|town|property city|mailing city)$/',
            'state' => '/^(state|province|region|st|property state|mailing state)$/',
            'zip' => '/^(zip|zip code|zipcode|postal code|postcode|property zip|mailing zip)$/',
            'notes' => '/^(notes?|comments?|description|details|message)$/',
        ];
        $mapping = [];
        $used = [];
        foreach ($header as $index => $label) {
            $label = mb_strtolower(trim(preg_replace('/[_\s]+/', ' ', (string) $label)));
            foreach ($patterns as $field => $pattern) {
                if (! in_array($field, $used, true) && preg_match($pattern, $label)) {
                    $mapping[(string) $index] = $field;
                    $used[] = $field;
                    break;
                }
            }
        }

        return $mapping;
    }

    /** Re-read a source's file (or every list in its folder) and bring the CRM in step. Returns the run's counts. */
    public function sync(Record $source, bool $force = false): array
    {
        $data = $source->data ?? [];
        $account = Connection::query()->where('kind', GoogleDrive::KIND)->find($data['connection_id'] ?? 0);
        if (! $account) {
            return $this->fail($source, 'The Google account this list was connected through was disconnected. Reconnect Google Drive and pick the list again.');
        }
        $this->stats = ['rows' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'teammate' => 0, 'files' => 0];
        $skippedReasons = [];
        try {
            $files = ($data['type'] ?? 'file') === 'folder'
                ? $this->drive->listFiles($account, $data['file_id'])
                : [$this->drive->file($account, $data['file_id'])];
            $versions = $data['versions'] ?? [];
            $hashes = $data['hashes'] ?? [];
            foreach ($files as $file) {
                $this->stats['files']++;
                if (! $force && isset($versions[$file['id']]) && $versions[$file['id']] === $file['version']) {
                    $this->stats['unchanged'] += count($hashes[$file['id']] ?? []);

                    continue;
                }
                $rows = $this->drive->rows($account, $file, ($data['type'] ?? 'file') === 'folder' ? null : ($data['tab'] ?? null));
                $header = array_shift($rows) ?? [];
                $mapping = ($data['type'] ?? 'file') === 'folder' ? $this->guess($header) : ($data['mapping'] ?? []);
                if (! array_intersect($mapping, ['email', 'phone', 'phone2', 'email2', 'company', 'name', 'first_name'])) {
                    $skippedReasons[] = $file['name'].': no column looks like a name, email, phone or company';

                    continue;
                }
                $fileHashes = $hashes[$file['id']] ?? [];
                Notifier::muted(function () use ($rows, $header, $mapping, $source, $file, &$fileHashes) {
                    foreach ($rows as $row) {
                        $this->stats['rows']++;
                        $this->row($source, $file, $header, $mapping, $row, $fileHashes);
                    }
                });
                $hashes[$file['id']] = $fileHashes;
                $versions[$file['id']] = $file['version'];
            }
        } catch (IntegrationException $exception) {
            return $this->fail($source, $exception->getMessage());
        }

        $data['versions'] = $versions;
        $data['hashes'] = $hashes;
        $data['last_synced_at'] = now()->toIso8601String();
        $data['last_error'] = null;
        $data['last_run'] = $this->stats + ['notes' => array_slice($skippedReasons, 0, 5)];
        $data['totals'] = [
            'created' => ($data['totals']['created'] ?? 0) + $this->stats['created'],
            'updated' => ($data['totals']['updated'] ?? 0) + $this->stats['updated'],
        ];
        $source->data = $data;
        $source->status = $source->status === 'paused' ? 'paused' : 'active';
        $source->due_at = $this->nextDue($data);
        $source->save();

        if ($this->stats['created'] + $this->stats['updated'] > 0 && $source->user_id) {
            app(Notifier::class)->send($source->user_id, 'sync_completed', ['provider' => 'Google Drive ('.$source->title.')', 'created' => $this->stats['created'], 'updated' => $this->stats['updated']], route('admin.workspace.drive.index'), null);
        }

        return $this->stats;
    }

    public function nextDue(array $data)
    {
        $minutes = (int) ($data['interval'] ?? 60);

        return $minutes > 0 ? now()->addMinutes($minutes) : null;
    }

    protected function fail(Record $source, string $message): array
    {
        $data = $source->data ?? [];
        $first = empty($data['last_error']);
        $data['last_error'] = $message;
        $data['last_error_at'] = now()->toIso8601String();
        $source->data = $data;
        $source->status = $source->status === 'paused' ? 'paused' : 'error';
        // Try again later on its own; the person can also press Sync now once it is fixed.
        $source->due_at = now()->addMinutes(max(60, (int) ($data['interval'] ?? 60)));
        $source->save();
        if ($first && $source->user_id) {
            app(Notifier::class)->send($source->user_id, 'sync_failed', ['provider' => 'Google Drive ('.$source->title.')', 'error' => $message], route('admin.workspace.drive.index'), null);
        }

        return ['error' => $message];
    }

    /** One row: create, update or leave it, and remember its fingerprint so an unchanged row costs nothing next time. */
    protected function row(Record $source, array $file, array $header, array $mapping, array $row, array &$hashes): void
    {
        $v = [];
        $extra = [];
        foreach ($row as $index => $value) {
            if ($value === '') {
                continue;
            }
            $field = $mapping[(string) $index] ?? null;
            if ($field && ! isset($v[$field])) {
                $v[$field] = mb_substr($value, 0, 2000);
            } elseif (! empty($header[$index]) && ($source->data['keep_other'] ?? true)) {
                $extra[(string) $header[$index]] = mb_substr($value, 0, 500);
            }
        }
        $emails = array_values(array_unique(array_filter([ContactIdentity::email($v['email'] ?? null), ContactIdentity::email($v['email2'] ?? null)])));
        $phones = array_values(array_unique(array_filter([self::phone($v['phone'] ?? null), self::phone($v['phone2'] ?? null)])));
        $company = trim($v['company'] ?? '');
        $name = trim($v['name'] ?? trim(($v['first_name'] ?? '').' '.($v['last_name'] ?? '')));
        if (! $emails && ! $phones && $company === '') {
            $this->stats['skipped']++;

            return;
        }
        $key = $emails[0] ?? ($phones[0] ?? 'co:'.mb_strtolower($company).'|'.mb_strtolower($name));
        $hash = substr(md5(json_encode([$v, $extra])), 0, 12);
        if (($hashes[$key] ?? null) === $hash) {
            $this->stats['unchanged']++;

            return;
        }
        $owner = (int) $source->user_id;
        $detail = collect(['Website' => $v['website'] ?? null, 'Address' => trim(implode(', ', array_filter([$v['address'] ?? null, $v['city'] ?? null, trim(($v['state'] ?? '').' '.($v['zip'] ?? ''))])))])->filter()->all();
        $noteBody = trim(implode("\n", array_filter([
            $v['notes'] ?? null,
            collect($detail + $extra)->map(fn ($value, $label) => $label.': '.$value)->implode("\n"),
        ])));

        DB::transaction(function () use ($source, $file, $emails, $phones, $company, $name, $v, $key, $owner, $noteBody, $hashes) {
            $person = $this->match($emails, $phones, $company, $name);
            if ($person) {
                $organization = $person->organization_id ? app(OrganizationRepository::class)->find($person->organization_id) : null;
                if ((int) $person->user_id !== $owner && (! $organization || (int) $organization->user_id !== $owner)) {
                    // Someone else's contact: already in the CRM, so no duplicate, and no edits to a teammate's record.
                    $this->stats['teammate']++;

                    return;
                }
                $changed = $this->update($person, $organization, $emails, $phones, $company, $name, $v, $owner);
                // A row seen before whose details changed gets a fresh note; the first sight of a known contact does not.
                if ($noteBody !== '' && isset($hashes[$key])) {
                    $this->note($person, $organization, $owner, 'Updated in '.$file['name'], $noteBody);
                    $changed = true;
                }
                $this->stats[$changed ? 'updated' : 'unchanged']++;

                return;
            }
            $organization = $this->organization($company, $name, $emails[0] ?? $phones[0] ?? null, $owner);
            $person = app(PersonRepository::class)->create([
                'entity_type' => 'persons', 'name' => mb_substr($name !== '' ? $name : ($emails[0] ?? $phones[0] ?? $company), 0, 190),
                'organization_id' => $organization->id, 'user_id' => $owner, 'job_title' => $v['title'] ?? null,
                'emails' => array_map(fn ($e) => ['value' => $e, 'label' => 'work'], $emails),
                'contact_numbers' => array_map(fn ($p) => ['value' => $p, 'label' => 'work'], $phones),
            ]);
            $sourceId = app(AcquisitionSourceRepository::class)->getModel()->newQuery()->firstOrCreate(['code' => self::SOURCE], ['label' => 'Google Drive / Sheets'])->id;
            if ($sourceId) {
                app(AttributionService::class)->touch($organization->id, self::SOURCE, 'drive:'.$source->id.':'.$key, 'drive_row', ['file' => $file['name'], 'file_id' => $file['id']]);
            }
            $this->note($person, $organization, $owner, 'Imported from '.$file['name'], $noteBody);
            if (! empty($source->data['pipeline_id'])) {
                $this->opportunity($source, $organization, $person, $file);
            }
            $this->stats['created']++;
        });
        $hashes[$key] = $hash;
    }

    /** The existing contact this row is: by email, then phone; a company-only row by company and person name. */
    protected function match(array $emails, array $phones, string $company, string $name)
    {
        $identity = app(ContactIdentity::class);
        foreach ($emails as $email) {
            if ($person = $identity->best($email, null)) {
                return $person;
            }
        }
        foreach ($phones as $phone) {
            if ($person = $identity->best(null, $phone)) {
                return $person;
            }
        }
        if ($company === '') {
            return null;
        }
        $organization = DB::table('organizations')->whereRaw('LOWER(name) = ?', [mb_strtolower($company)])->first();

        return $organization ? app(PersonRepository::class)->getModel()->newQuery()->where('organization_id', $organization->id)->when($name !== '', fn ($q) => $q->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]))->first() : null;
    }

    protected function update($person, $organization, array $emails, array $phones, string $company, string $name, array $v, int $owner): bool
    {
        $currentEmails = collect($person->emails ?? [])->map(fn ($e) => ContactIdentity::email($e['value'] ?? null))->filter()->all();
        $currentPhones = collect($person->contact_numbers ?? [])->map(fn ($p) => self::phone($p['value'] ?? null) ?? ($p['value'] ?? null))->filter()->all();
        $newEmails = array_values(array_diff($emails, $currentEmails));
        $newPhones = array_values(array_diff($phones, $currentPhones));
        $data = [
            'entity_type' => 'persons',
            'name' => $name !== '' ? mb_substr($name, 0, 190) : $person->name,
            'job_title' => ($v['title'] ?? '') !== '' ? $v['title'] : $person->job_title,
            'user_id' => $person->user_id, 'organization_id' => $person->organization_id,
            'emails' => array_merge($person->emails ?? [], array_map(fn ($e) => ['value' => $e, 'label' => 'work'], $newEmails)),
            'contact_numbers' => array_merge($person->contact_numbers ?? [], array_map(fn ($p) => ['value' => $p, 'label' => 'work'], $newPhones)),
        ];
        if (! $organization && $company !== '') {
            $data['organization_id'] = $this->organization($company, $name, $emails[0] ?? $phones[0] ?? null, $owner)->id;
        }
        $changed = $data['name'] !== $person->name || $data['job_title'] !== $person->job_title || $newEmails || $newPhones || $data['organization_id'] !== $person->organization_id;
        if ($changed) {
            app(PersonRepository::class)->update($data, $person->id, ['name', 'emails', 'contact_numbers', 'job_title']);
        }

        return $changed;
    }

    /** The company for a new contact: the existing one with that exact name, or a new one owned by the list's owner. */
    protected function organization(string $company, string $name, ?string $identity, int $owner)
    {
        $repository = app(OrganizationRepository::class);
        if ($company !== '') {
            $existing = $repository->getModel()->newQuery()->whereRaw('LOWER(name) = ?', [mb_strtolower($company)])->first();

            return $existing ?: $repository->create(['entity_type' => 'organizations', 'name' => mb_substr($company, 0, 190), 'user_id' => $owner]);
        }
        // No company column: the person is the lead, as with website forms. Never merge two people by a shared name.
        $label = mb_substr($name !== '' ? $name : (string) $identity, 0, 190);
        if ($repository->getModel()->newQuery()->where('name', $label)->exists()) {
            $label = mb_substr($label.' ('.$identity.')', 0, 190);
        }

        return $repository->create(['entity_type' => 'organizations', 'name' => $label, 'user_id' => $owner]);
    }

    protected function note($person, $organization, int $owner, string $title, string $body): void
    {
        if ($body === '' || ! $organization) {
            return;
        }
        $note = app(ActivityRepository::class)->create(['type' => 'note', 'title' => mb_substr($title, 0, 190), 'comment' => mb_substr($body, 0, 64000), 'user_id' => $owner, 'is_done' => 1]);
        DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organization->id, 'activity_id' => $note->id]);
        $note->persons()->attach($person->id);
    }

    protected function opportunity(Record $source, $organization, $person, array $file): void
    {
        $pipeline = (int) $source->data['pipeline_id'];
        $stage = DB::table('lead_pipeline_stages')->where('lead_pipeline_id', $pipeline)
            ->when(! empty($source->data['stage_id']), fn ($q) => $q->where('id', $source->data['stage_id']))->orderBy('sort_order')->first();
        if (! $stage) {
            return;
        }
        $open = app(LeadRepository::class)->getModel()->newQuery()->where('person_id', $person->id)->where('lead_pipeline_id', $pipeline)
            ->whereHas('stage', fn ($q) => $q->whereNotIn('code', ['won', 'lost']))->exists();
        if (! $open) {
            app(LeadRepository::class)->create(['entity_type' => 'leads', 'title' => mb_substr($organization->name.' · '.Str::limit($file['name'], 60), 0, 190), 'person_id' => $person->id, 'user_id' => $source->user_id, 'lead_value' => 0, 'lead_pipeline_id' => $pipeline, 'lead_pipeline_stage_id' => $stage->id, 'lead_source_id' => DB::table('lead_sources')->value('id'), 'lead_type_id' => DB::table('lead_types')->value('id')]);
        }
    }

    /** A phone in E.164. Ten-digit numbers are read as US/Canada (+1), the usual shape of a US list. */
    public static function phone(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $value = preg_replace('/\s*(x|ext\.?|extension)\s*\d+$/i', '', $value);
        $digits = preg_replace('/\D/', '', $value);
        if (! str_starts_with(ltrim($value), '+') && ! str_starts_with($digits, '00')) {
            if (strlen($digits) === 10) {
                $digits = '1'.$digits;
            }
            if (strlen($digits) === 11 && $digits[0] === '1') {
                return '+'.$digits;
            }
        }

        return ContactIdentity::phone($value);
    }
}
