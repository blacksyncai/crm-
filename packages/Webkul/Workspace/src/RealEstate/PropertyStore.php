<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Saves normalised provider records with per-field provenance. Merge rules (documented in docs/real-estate.md):
 * a value someone typed (source manual) is never overwritten by a provider; otherwise the newest provider value is
 * stored and a different earlier value is kept under fields.{name}.conflicts so both stay visible.
 */
class PropertyStore
{
    public const FACTS = ['address_line', 'unit', 'city', 'state', 'zip', 'county', 'fips', 'apn', 'lat', 'lng', 'property_type', 'beds', 'baths', 'sqft', 'lot_sqft', 'year_built',
        'owner_names', 'owner_type', 'owner_mailing', 'owner_occupied', 'last_sale_date', 'last_sale_price', 'assessed_value', 'assessed_year'];

    public const ESTIMATES = ['est_value', 'est_value_low', 'est_value_high', 'rent_estimate'];

    public const JSON = ['owner_names', 'owner_mailing', 'boundary'];

    public function upsert(string $source, array $record, bool $demo = false): int
    {
        $existing = ! empty($record['provider_id']) ? DB::table('re_properties')->where('source', $source)->where('provider_id', $record['provider_id'])->first() : null;
        $existing ??= $this->sameAddress($record);
        $fields = $existing ? (json_decode($existing->fields ?? '[]', true) ?: []) : [];
        $row = [];
        $asOf = now()->toDateString();

        foreach (self::FACTS as $field) {
            if (! array_key_exists($field, $record) || $record[$field] === null || $record[$field] === '') {
                continue;
            }
            $this->set($row, $fields, $existing, $field, $record[$field], $source, 'observed', $asOf);
        }

        if ($existing) {
            DB::table('re_properties')->where('id', $existing->id)->update($row + ['fields' => json_encode($fields), 'refreshed_at' => now(), 'updated_at' => now()]);
            $id = $existing->id;
        } else {
            $id = DB::table('re_properties')->insertGetId($row + ['source' => $source, 'provider_id' => $record['provider_id'] ?? null, 'is_demo' => $demo,
                'fields' => json_encode($fields), 'user_id' => auth()->guard('user')->id(), 'refreshed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->events($id, $source, $record['events'] ?? []);

        return $id;
    }

    /** Facts (and estimates) from one more source onto a property that already exists, with the same merge rules. */
    public function apply(int $id, string $source, array $record, string $asOf): void
    {
        $property = DB::table('re_properties')->find($id);
        $fields = json_decode($property->fields ?? '[]', true) ?: [];
        $row = [];
        foreach (array_merge(self::FACTS, self::ESTIMATES) as $field) {
            if (! array_key_exists($field, $record) || $record[$field] === null || $record[$field] === '') {
                continue;
            }
            $this->set($row, $fields, $property, $field, $record[$field], $source, in_array($field, self::ESTIMATES, true) ? 'estimated' : 'observed', $asOf);
        }
        if (isset($row['est_value'])) {
            $row['est_value_as_of'] = $asOf;
        }
        DB::table('re_properties')->where('id', $id)->update($row + ['fields' => json_encode($fields), 'refreshed_at' => now(), 'updated_at' => now()]);
        $this->events($id, $source, $record['events'] ?? []);
    }

    public function valuation(int $id, string $source, array $valuation): void
    {
        $property = DB::table('re_properties')->find($id);
        $fields = json_decode($property->fields ?? '[]', true) ?: [];
        $row = ['est_value_as_of' => now()->toDateString()];
        foreach (['value' => 'est_value', 'low' => 'est_value_low', 'high' => 'est_value_high'] as $from => $to) {
            if (isset($valuation[$from])) {
                $this->set($row, $fields, $property, $to, $valuation[$from], $source, 'estimated', $row['est_value_as_of']);
            }
        }
        DB::table('re_properties')->where('id', $id)->update($row + ['fields' => json_encode($fields), 'updated_at' => now()]);

        if (isset($valuation['comps'])) {
            DB::table('re_property_comps')->where('property_id', $id)->where('source', $source)->delete();
            foreach ($valuation['comps'] as $comp) {
                DB::table('re_property_comps')->insert(Arr::only($comp, ['basis', 'address', 'lat', 'lng', 'beds', 'baths', 'sqft', 'price', 'event_date', 'distance_mi', 'status'])
                    + ['property_id' => $id, 'source' => $source, 'data' => json_encode($comp['data'] ?? []), 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function rent(int $id, string $source, ?int $rent): void
    {
        if ($rent === null) {
            return;
        }
        $property = DB::table('re_properties')->find($id);
        $fields = json_decode($property->fields ?? '[]', true) ?: [];
        $row = [];
        $this->set($row, $fields, $property, 'rent_estimate', $rent, $source, 'estimated', now()->toDateString());
        DB::table('re_properties')->where('id', $id)->update($row + ['fields' => json_encode($fields), 'updated_at' => now()]);
    }

    public function listing(int $id, string $source, array $listing): void
    {
        $property = DB::table('re_properties')->find($id);
        $fields = json_decode($property->fields ?? '[]', true) ?: [];
        $row = ['listing_status' => $listing['status'] ?? null, 'list_price' => $listing['price'] ?? null, 'listed_at' => $listing['listed_at'] ?? null, 'listing_as_of' => now()];
        foreach (['listing_status', 'list_price', 'listed_at'] as $field) {
            $fields[$field] = ['source' => $source, 'as_of' => now()->toDateString(), 'kind' => 'observed'];
        }
        DB::table('re_properties')->where('id', $id)->update($row + ['fields' => json_encode($fields), 'updated_at' => now()]);
        $this->events($id, $source, $listing['events'] ?? []);
    }

    /** A value typed by a user. It wins over providers until the user changes it again. */
    public function correct(int $id, string $field, $value): void
    {
        abort_unless(in_array($field, array_merge(self::FACTS, self::ESTIMATES, ['listing_status', 'list_price']), true), 422, 'This field cannot be edited.');
        $property = DB::table('re_properties')->find($id);
        $fields = json_decode($property->fields ?? '[]', true) ?: [];
        $previous = $property->{$field};
        $fields[$field] = ['source' => 'manual', 'as_of' => now()->toDateString(), 'kind' => in_array($field, self::ESTIMATES, true) ? 'estimated' : 'observed',
            'by' => auth()->guard('user')->id(), 'conflicts' => $previous !== null && (string) $previous !== (string) $value ? [['source' => $fields[$field]['source'] ?? 'unknown', 'value' => $previous]] : []];
        DB::table('re_properties')->where('id', $id)->update([$field => in_array($field, self::JSON, true) ? json_encode($value) : $value, 'fields' => json_encode($fields), 'updated_at' => now()]);
    }

    protected function set(array &$row, array &$fields, ?object $existing, string $field, $value, string $source, string $kind, string $asOf): void
    {
        $meta = $fields[$field] ?? null;
        if (($meta['source'] ?? null) === 'manual') {
            $fields[$field]['conflicts'] = $this->conflicts($meta['conflicts'] ?? [], $source, $value, $existing?->{$field});

            return;
        }
        $stored = in_array($field, self::JSON, true) ? json_encode($value) : $value;
        $conflicts = $meta['conflicts'] ?? [];
        if ($existing && $existing->{$field} !== null && (string) $existing->{$field} !== (string) $stored && ($meta['source'] ?? $source) !== $source) {
            $conflicts = $this->conflicts($conflicts, $meta['source'] ?? 'unknown', $existing->{$field}, null);
        }
        $row[$field] = $stored;
        $fields[$field] = ['source' => $source, 'as_of' => $asOf, 'kind' => $kind] + ($conflicts ? ['conflicts' => $conflicts] : []);
    }

    protected function conflicts(array $conflicts, string $source, $value, $current): array
    {
        $value = is_array($value) ? json_encode($value) : $value;
        if ($current !== null && (string) $current === (string) $value) {
            return $conflicts;
        }
        $conflicts = array_values(array_filter($conflicts, fn ($c) => $c['source'] !== $source));
        $conflicts[] = ['source' => $source, 'value' => $value];

        return array_slice($conflicts, -5);
    }

    protected function events(int $id, string $source, array $events): void
    {
        foreach ($events as $event) {
            if (empty($event['kind'])) {
                continue;
            }
            DB::table('re_property_events')->updateOrInsert(
                ['property_id' => $id, 'kind' => $event['kind'], 'event_date' => $event['event_date'] ?? null, 'source' => $source],
                ['price' => $event['price'] ?? null, 'arms_length' => $event['arms_length'] ?? null, 'document_ref' => $event['document_ref'] ?? null,
                    'data' => json_encode($event['data'] ?? []), 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    protected function sameAddress(array $record): ?object
    {
        // A street with no house number ("SHERMAN ST", common for vacant lots) names many parcels, not one.
        if (empty($record['address_line']) || empty($record['zip']) || ! preg_match('/^\d/', trim($record['address_line']))) {
            return null;
        }

        return DB::table('re_properties')->whereRaw('LOWER(address_line) = ?', [mb_strtolower(trim($record['address_line']))])
            ->where('zip', $record['zip'])->where(fn ($q) => $q->where('unit', $record['unit'] ?? null)->orWhereNull('unit'))->where('is_demo', false)
            // Parcels that share a site address (a farm's fields under its house number) stay separate.
            ->when(! empty($record['apn']), fn ($q) => $q->where(fn ($w) => $w->whereNull('apn')->orWhere('apn', '')->orWhere('apn', $record['apn'])))->first();
    }
}
