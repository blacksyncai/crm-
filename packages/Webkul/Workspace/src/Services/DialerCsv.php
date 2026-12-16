<?php

namespace Webkul\Workspace\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Activity\Repositories\ActivityRepository;
use Webkul\Contact\Repositories\OrganizationRepository;
use Webkul\Contact\Repositories\PersonRepository;
use Webkul\Lead\Repositories\LeadRepository;
use Webkul\Lead\Repositories\SourceRepository;
use Webkul\Lead\Repositories\StageRepository;
use Webkul\Lead\Repositories\TypeRepository;
use Webkul\User\Repositories\UserRepository;
use Webkul\Workspace\Platform\Suppression;
use Webkul\Workspace\Repositories\RecordRepository;

class DialerCsv
{
    public function stage(int $pipeline, int $stage)
    {
        return app(StageRepository::class)->getModel()->where('lead_pipeline_id', $pipeline)->whereNotIn('code', ['won', 'lost'])->findOrFail($stage);
    }

    private function phone(string $value): ?string
    {
        return DialerNumbers::normalize($value);
    }

    public function preview($file, int $pipeline, int $stage, $user)
    {
        $this->stage($pipeline, $stage);
        if (! mb_check_encoding(file_get_contents($file->getRealPath()), 'UTF-8')) {
            throw ValidationException::withMessages(['csv' => 'Save this file as UTF-8 CSV before uploading.']);
        }
        $stream = fopen($file->getRealPath(), 'r');
        $headers = fgetcsv($stream, 65536, ',', '"', '');
        if (! $headers) {
            throw ValidationException::withMessages(['csv' => 'The CSV is empty.']);
        }
        if (count($headers) > 30) {
            throw ValidationException::withMessages(['csv' => 'Use the template with at most 30 columns.']);
        }
        $headers = array_map(fn ($v) => strtolower(trim(preg_replace('/[^a-z0-9]+/i', '_', preg_replace('/^\xEF\xBB\xBF/', '', (string) $v)), '_')), $headers);
        $alias = ['company_name' => 'company', 'business' => 'company', 'organization' => 'company', 'name' => 'contact_name', 'full_name' => 'contact_name', 'email_address' => 'email', 'phone_number' => 'phone', 'mobile' => 'phone'];
        $headers = array_map(fn ($v) => $alias[$v] ?? $v, $headers);
        if (count(array_unique($headers)) !== count($headers)) {
            throw ValidationException::withMessages(['csv' => 'CSV column names must be unique.']);
        }
        if (! in_array('phone', $headers) || (! in_array('company', $headers) && ! in_array('contact_name', $headers))) {
            throw ValidationException::withMessages(['csv' => 'Include phone and company or contact_name columns. Download the template below.']);
        }
        $ignored = array_values(array_diff($headers, ['company', 'contact_name', 'email', 'phone', 'notes']));
        $rows = [];
        $errors = [];
        $seen = [];
        $line = 1;
        $skipped = 0;
        while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $line++;
            if ($line > 2001) {
                throw ValidationException::withMessages(['csv' => 'Import up to 2,000 rows per file. Split this file into smaller uploads.']);
            }
            if (! array_filter($values, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $raw = [];
            foreach ($headers as $i => $key) {
                $raw[$key] = trim((string) ($values[$i] ?? ''));
            }
            $row = ['company' => mb_substr($raw['company'] ?? $raw['contact_name'] ?? '', 0, 255), 'name' => mb_substr($raw['contact_name'] ?? $raw['company'] ?? '', 0, 255), 'email' => strtolower($raw['email'] ?? ''), 'phone' => $this->phone($raw['phone'] ?? ''), 'notes' => mb_substr($raw['notes'] ?? '', 0, 5000), 'line' => $line];
            $reason = null;
            if (! $row['company'] || ! $row['phone']) {
                $reason = 'Company/name and a valid phone are required.';
            } elseif ($row['email'] && ! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                $reason = 'Invalid email address.';
            } elseif (isset($seen[$row['phone']])) {
                $reason = 'Duplicate phone number in this file.';
            } else {
                try {
                    app(Suppression::class)->ensureAllowed('phone', $row['phone']);
                } catch (ValidationException $e) {
                    $reason = 'Do not contact: this phone is suppressed.';
                }
            }
            if ($reason) {
                $skipped++;
                if (count($errors) < 25) {
                    $errors[] = ['line' => $line, 'message' => $reason];
                }

                continue;
            }
            $seen[$row['phone']] = true;
            $rows[] = $row;
        }
        fclose($stream);
        if (! $rows) {
            throw ValidationException::withMessages(['csv' => 'No callable rows were found. Check the phone numbers and do-not-contact restrictions.']);
        }

        return app(RecordRepository::class)->create(['kind' => 'dialer_import', 'user_id' => $user->id, 'title' => mb_substr(basename($file->getClientOriginalName()), 0, 255), 'status' => 'preview', 'data' => ['rows' => Crypt::encryptString(json_encode($rows, JSON_THROW_ON_ERROR)), 'pipeline_id' => $pipeline, 'stage_id' => $stage, 'valid' => count($rows), 'ignored_columns' => $ignored, 'skipped' => $skipped, 'errors' => $errors, 'processed' => 0, 'created' => 0, 'reused' => 0, 'lead_ids' => [], 'expires_at' => time() + 86400]]);
    }

    private function match(array $row, $user)
    {
        $digits = ltrim($row['phone'], '+');
        $people = app(PersonRepository::class)->getModel()->where(function ($q) use ($row, $digits) {
            $q->whereRaw("REGEXP_REPLACE(contact_numbers, '[^0-9]', '') LIKE ?", ['%'.substr($digits, -10).'%']);
            if ($row['email']) {
                $q->orWhereRaw('LOWER(emails) LIKE ?', ['%"'.addcslashes($row['email'], '%_\\').'"%']);
            }
        })->limit(20)->get()->filter(function ($person) use ($row) {
            $emails = collect($person->emails ?? [])->map(fn ($e) => strtolower(is_array($e) ? ($e['value'] ?? '') : $e));
            $phones = collect($person->contact_numbers ?? [])->map(fn ($p) => $this->phone(is_array($p) ? ($p['value'] ?? '') : $p));

            return ($row['email'] && $emails->contains($row['email'])) || $phones->contains($row['phone']);
        });
        $owners = app(ParallelDialer::class)->owners($user);
        if ($people->count() > 1) {
            throw ValidationException::withMessages(['csv' => 'Multiple matching contacts require review.']);
        }
        $person = $people->first();
        if ($person && $owners !== null && (! in_array($person->user_id, $owners) || ($person->organization && ! in_array($person->organization->user_id, $owners)))) {
            throw ValidationException::withMessages(['csv' => 'A matching record requires administrator review.']);
        }

        return $person;
    }

    private function row(array $row, $pipeline, $stage, $user): array
    {
        app(Suppression::class)->ensureAllowed('phone', $row['phone']);
        $person = $this->match($row, $user);
        $organization = $person?->organization;
        $owners = app(ParallelDialer::class)->owners($user);
        if (! $organization) {
            $matches = app(OrganizationRepository::class)->getModel()->whereRaw('LOWER(name) = ?', [strtolower($row['company'])])->limit(2)->get();
            if ($matches->count() > 1 || ($matches->isNotEmpty() && $owners !== null && ! in_array($matches->first()->user_id, $owners))) {
                throw ValidationException::withMessages(['csv' => 'A matching company requires administrator review.']);
            }
            $organization = $matches->first() ?? app(OrganizationRepository::class)->create(['entity_type' => 'organizations', 'name' => $row['company'], 'user_id' => $user->id]);
        }
        if (! $person) {
            $person = app(PersonRepository::class)->create(['entity_type' => 'persons', 'name' => $row['name'] ?: $row['company'], 'organization_id' => $organization->id, 'user_id' => $user->id, 'emails' => $row['email'] ? [['value' => $row['email'], 'label' => 'work']] : [], 'contact_numbers' => [['value' => $row['phone'], 'label' => 'work']]]);
        } else {
            $values = [];
            if (! $person->organization_id) {
                $values['organization_id'] = $organization->id;
            }
            if (! collect($person->contact_numbers ?? [])->contains(fn ($p) => $this->phone(is_array($p) ? ($p['value'] ?? '') : $p) === $row['phone'])) {
                $values['contact_numbers'] = array_merge($person->contact_numbers ?? [], [['value' => $row['phone'], 'label' => 'work']]);
            }
            if ($row['email'] && ! collect($person->emails ?? [])->contains(fn ($e) => strtolower(is_array($e) ? ($e['value'] ?? '') : $e) === $row['email'])) {
                $values['emails'] = array_merge($person->emails ?? [], [['value' => $row['email'], 'label' => 'work']]);
            }
            if ($values) {
                $person->update($values);
            }
        }
        if ($row['notes'] !== '') {
            $noteQuery = app(ActivityRepository::class)->getModel()->where('type', 'note')->where('comment', $row['notes'])->whereIn('id', DB::table('workspace_organization_activities')->where('organization_id', $organization->id)->select('activity_id'));
            if (! $noteQuery->exists()) {
                $note = app(ActivityRepository::class)->getModel()->create(['type' => 'note', 'title' => 'CSV import note', 'comment' => $row['notes'], 'user_id' => $user->id, 'is_done' => 1]);
                DB::table('workspace_organization_activities')->insertOrIgnore(['organization_id' => $organization->id, 'activity_id' => $note->id]);
            }
        }
        $existing = app(LeadRepository::class)->getModel()->where('person_id', $person->id)->where('lead_pipeline_id', $pipeline)->orderByDesc('id')->first();
        if ($existing) {
            return [$existing->id, false];
        }
        $source = app(SourceRepository::class)->getModel()->firstOrCreate(['name' => 'CSV import']);
        $type = app(TypeRepository::class)->first();
        abort_unless($type, 422, 'Set up an opportunity type first.');
        $lead = app(LeadRepository::class)->getModel()->create(['title' => $organization->name, 'description' => $row['notes'], 'user_id' => $user->id, 'person_id' => $person->id, 'lead_pipeline_id' => $pipeline, 'lead_pipeline_stage_id' => $stage, 'lead_source_id' => $source->id, 'lead_type_id' => $type->id, 'lead_value' => 0, 'status' => 1]);

        return [$lead->id, true];
    }

    public function page(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $record = app(RecordRepository::class)->getModel()->where('kind', 'dialer_import')->lockForUpdate()->findOrFail($id);
            if (! in_array($record->status, ['queued', 'importing'])) {
                return false;
            }
            $user = app(UserRepository::class)->with('role')->find($record->user_id);
            abort_unless($user && $user->status && ($user->role->permission_type === 'all' || $user->hasPermission('workspace.edit')), 403);
            $data = $record->data;
            $this->stage($data['pipeline_id'], $data['stage_id']);
            $rows = json_decode(Crypt::decryptString($data['rows']), true, 512, JSON_THROW_ON_ERROR);
            foreach (array_slice($rows, $data['processed'], 25) as $row) {
                try {
                    [$leadId,$created] = DB::transaction(fn () => $this->row($row, $data['pipeline_id'], $data['stage_id'], $user));
                    $data[$created ? 'created' : 'reused']++;
                    $data['lead_ids'][] = $leadId;
                    $data['target_numbers'][$leadId] ??= $row['phone'];
                } catch (ValidationException $e) {
                    $data['skipped']++;
                    if (count($data['errors']) < 25) {
                        $data['errors'][] = ['line' => $row['line'], 'message' => $e->validator->errors()->first()];
                    }
                }
                $data['processed']++;
            }
            $done = $data['processed'] >= count($rows);
            if ($done) {
                unset($data['rows']);
            }
            $record->update(['status' => $done ? 'completed' : 'queued', 'data' => $data]);

            return ! $done;
        });
    }
}
