<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Workspace\Tenancy\Tenancy;

/**
 * Owner phones and emails for a property. Free sources come first: the CRM contact already linked to the property,
 * CRM contacts with the owner's name, and any earlier skip trace of the address (never paid for twice). Only then,
 * and only after the passcode is entered, a paid DataSkip lookup (4 cents a match, misses free). Numbers on the
 * Do Not Call registry stay flagged everywhere they are shown or saved.
 */
class SkipTrace
{
    public const ENDPOINT = 'https://app.dataskip.io/api/v1/skip-trace';

    public const BULK_ENDPOINT = 'https://app.dataskip.io/api/v1/skip-trace-bulk';

    /** Paid lookups are for the BlackSync workspace only, with a key and a passcode set. */
    public static function available(): bool
    {
        return ! app(Tenancy::class)->current() && filled(config('workspace.dataskip.key')) && filled(config('workspace.dataskip.passcode_hash'));
    }

    public static function passcodeOk(?string $passcode): bool
    {
        $hash = (string) config('workspace.dataskip.passcode_hash');

        return $hash !== '' && is_string($passcode) && $passcode !== '' && Hash::check($passcode, $hash);
    }

    /** Free owner contact data, or null when none is on file. */
    public function free(object $property): ?array
    {
        $earlier = DB::table('re_skip_traces')->where('property_id', $property->id)->where('found', true)->latest('id')->first();
        if ($earlier) {
            return $this->fromTrace($earlier, 'earlier');
        }
        $people = collect();
        if ($property->person_id) {
            $people = DB::table('persons')->where('id', $property->person_id)->get(['id', 'name', 'contact_numbers', 'emails']);
        }
        $owners = array_filter(json_decode((string) ($property->owner_names ?? '[]'), true) ?: [], 'is_string');
        if ($people->isEmpty() && $owners) {
            $people = DB::table('persons')->whereIn(DB::raw('LOWER(name)'), array_map(fn ($n) => mb_strtolower(trim($n)), $owners))->limit(3)->get(['id', 'name', 'contact_numbers', 'emails']);
        }
        $phones = $people->flatMap(fn ($p) => collect(json_decode((string) $p->contact_numbers, true) ?: [])->map(fn ($n) => ['number' => (string) ($n['value'] ?? ''),
            'type' => str_contains(strtolower((string) ($n['label'] ?? '')), 'land') ? 'landline' : 'mobile', 'dnc' => str_contains(strtolower((string) ($n['label'] ?? '')), 'dnc')]))
            ->filter(fn ($n) => $n['number'] !== '')->unique('number')->values()->all();
        $emails = $people->flatMap(fn ($p) => collect(json_decode((string) $p->emails, true) ?: [])->pluck('value'))->filter()->unique()->values()->all();
        if (! $phones && ! $emails) {
            return null;
        }

        return ['source' => 'crm', 'source_label' => 'Already in your CRM (free)', 'found' => true, 'owner_name' => $people->first()?->name, 'phones' => $phones,
            'emails' => $emails, 'mailing' => null, 'charged_cents' => 0, 'person_id' => $people->first()?->id];
    }

    /** A paid DataSkip lookup for one property. Returns the result as stored. */
    public function paid(object $property, int $userId): array
    {
        $response = Http::withToken((string) config('workspace.dataskip.key'))->acceptJson()->timeout(30)
            ->post(self::ENDPOINT, array_filter(['address' => trim($property->address_line.($property->unit ? ' '.$property->unit : '')),
                'city' => $property->city, 'state' => $property->state, 'zip' => $property->zip ? substr((string) $property->zip, 0, 5) : null]));
        $this->usage($response->successful() ? 'ok' : 'error', $userId);
        if (! $response->successful()) {
            throw new \RuntimeException(match ($response->status()) {
                401 => 'DataSkip did not accept the API key.',
                402 => 'The DataSkip balance is too low. Add funds in DataSkip, then try again.',
                429 => 'DataSkip is busy. Try again in a minute.',
                default => 'DataSkip answered '.$response->status().'. Nothing was charged.',
            });
        }

        return $this->store($property->id, $response->json() ?? [], $userId);
    }

    /** Paid lookups for many properties, 100 at a time, skipping any with free data. Returns counts. */
    public function bulk(array $propertyIds, int $userId): array
    {
        $properties = DB::table('re_properties')->whereIn('id', $propertyIds)->where('is_demo', false)->get()->filter(fn ($p) => ! $this->free($p))->values();
        $found = $cents = 0;
        foreach ($properties->chunk(100) as $chunk) {
            $chunk = $chunk->values();
            $response = Http::withToken((string) config('workspace.dataskip.key'))->acceptJson()->timeout(120)->post(self::BULK_ENDPOINT, ['addresses' => $chunk->map(fn ($p) => array_filter([
                'address' => trim($p->address_line.($p->unit ? ' '.$p->unit : '')), 'city' => $p->city, 'state' => $p->state, 'zip' => $p->zip ? substr((string) $p->zip, 0, 5) : null]))->all()]);
            $this->usage($response->successful() ? 'ok' : 'error', $userId, $chunk->count());
            if (! $response->successful()) {
                throw new \RuntimeException($response->status() === 402 ? 'The DataSkip balance is too low for this list.' : 'DataSkip answered '.$response->status().'.');
            }
            foreach ($response->json('results') ?? [] as $i => $result) {
                if (isset($chunk[$i])) {
                    $row = $this->store($chunk[$i]->id, $result, $userId);
                    $found += $row['found'] ? 1 : 0;
                    $cents += $row['charged_cents'];
                }
            }
        }

        return ['looked_up' => $properties->count(), 'found' => $found, 'charged_cents' => $cents, 'skipped_free' => count($propertyIds) - $properties->count()];
    }

    /** Add the numbers and emails to the property's CRM contact, flagging Do Not Call numbers. */
    public function attach(int $personId, array $result): void
    {
        $person = DB::table('persons')->where('id', $personId)->first(['contact_numbers', 'emails']);
        if (! $person) {
            return;
        }
        $numbers = json_decode((string) $person->contact_numbers, true) ?: [];
        $have = collect($numbers)->pluck('value')->map(fn ($v) => preg_replace('/\D/', '', (string) $v))->all();
        foreach ($result['phones'] as $phone) {
            if (! in_array(preg_replace('/\D/', '', $phone['number']), $have, true)) {
                $numbers[] = ['value' => $phone['number'], 'label' => $phone['type'].($phone['dnc'] ? ' dnc' : '')];
            }
        }
        $emails = json_decode((string) $person->emails, true) ?: [];
        $haveEmails = collect($emails)->pluck('value')->map(fn ($v) => strtolower((string) $v))->all();
        foreach ($result['emails'] as $email) {
            if (! in_array(strtolower($email), $haveEmails, true)) {
                $emails[] = ['value' => $email, 'label' => 'home'];
            }
        }
        DB::table('persons')->where('id', $personId)->update(['contact_numbers' => json_encode($numbers), 'emails' => json_encode($emails), 'updated_at' => now()]);
    }

    /** US numbers come back as 10 digits; store them as +1… so calling and campaigns can use them. */
    public static function e164(string $number): string
    {
        $digits = preg_replace('/\D/', '', $number);

        return match (true) {
            strlen($digits) === 10 => '+1'.$digits,
            strlen($digits) === 11 && $digits[0] === '1' => '+'.$digits,
            str_starts_with(trim($number), '+') => '+'.$digits,
            default => $number,
        };
    }

    protected function store(int $propertyId, array $data, int $userId): array
    {
        $contact = is_array($data['contact'] ?? null) ? $data['contact'] : [];
        $phones = collect(is_array($data['phones'] ?? null) ? $data['phones'] : [])->filter(fn ($p) => is_array($p) && ! empty($p['number']))
            ->map(fn ($p) => ['number' => self::e164((string) $p['number']), 'type' => ($p['type'] ?? '') === 'landline' ? 'landline' : 'mobile', 'dnc' => (bool) ($p['dnc'] ?? false)])
            ->sortBy(fn ($p) => [$p['dnc'] ? 1 : 0, $p['type'] === 'mobile' ? 0 : 1])->values()->all();
        $mailing = array_filter(['address' => $contact['mailingAddress'] ?? null, 'city' => $contact['mailingCity'] ?? null, 'state' => $contact['mailingState'] ?? null, 'zip' => $contact['mailingZip'] ?? null]);
        $found = (bool) ($data['found'] ?? false);
        $id = DB::table('re_skip_traces')->insertGetId([
            'property_id' => $propertyId, 'source' => 'dataskip', 'found' => $found,
            'owner_name' => Str::limit((string) ($contact['fullName'] ?? trim(($contact['firstName'] ?? '').' '.($contact['lastName'] ?? ''))), 190, '') ?: null,
            'phones' => json_encode($phones), 'emails' => json_encode(array_values(array_filter((array) ($data['emails'] ?? []), 'is_string'))),
            'mailing' => $mailing ? json_encode($mailing) : null, 'charged_cents' => $found ? (int) ($data['charged'] ?? 4) : 0,
            'user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->fromTrace(DB::table('re_skip_traces')->find($id), 'new');
    }

    protected function fromTrace(object $row, string $when): array
    {
        return ['source' => 'dataskip', 'source_label' => $when === 'new' ? 'DataSkip ('.($row->charged_cents ? $row->charged_cents.'¢' : 'no charge').')' : 'Earlier DataSkip lookup (free)',
            'found' => (bool) $row->found, 'owner_name' => $row->owner_name, 'phones' => json_decode((string) $row->phones, true) ?: [],
            'emails' => json_decode((string) $row->emails, true) ?: [], 'mailing' => json_decode((string) $row->mailing, true) ?: null,
            'charged_cents' => $when === 'new' ? (int) $row->charged_cents : 0, 'at' => $row->created_at];
    }

    protected function usage(string $status, int $userId, int $units = 1): void
    {
        DB::table('re_provider_usage')->insert(['provider' => 'dataskip', 'endpoint' => 'skip-trace', 'units' => min($units, 65535), 'status' => $status, 'user_id' => $userId, 'created_at' => now()]);
    }
}
