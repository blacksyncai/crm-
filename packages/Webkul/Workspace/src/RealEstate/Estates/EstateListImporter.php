<?php

namespace Webkul\Workspace\RealEstate\Estates;

use Illuminate\Support\Facades\DB;
use Webkul\Workspace\Mcp\Context;
use Webkul\Workspace\Mcp\Tools\Companies;
use Webkul\Workspace\RealEstate\Land;
use Webkul\Workspace\RealEstate\PropertyStore;
use Webkul\Workspace\RealEstate\Providers\CensusGeocoder;
use Webkul\Workspace\RealEstate\Providers\WayneCountyAssessor;
use Webkul\Workspace\RealEstate\Wholesaling;

/**
 * Imports a county tax-forfeiture list of estate-owned homes into a wholesaling workspace: one property, one lead
 * (company named by the address), the heirs or estate as contacts, and a deal in the Wholesaling pipeline.
 * Each property is filled from free public records only (the county assessment roll and the Census geocoder);
 * a value the records do not have stays empty. Nothing is sent, called or bought. Running it again adds nothing twice.
 */
class EstateListImporter
{
    public const SOURCE = 'wayne_forfeit';

    public const LIST = [
        'label' => 'Wayne County Treasurer 2027 forfeited property list (estates named)',
        'published' => '2026-12-15',
        'via' => 'legalnews.com',
        'redeem_by' => '2027-03-31',
        'treasurer_url' => 'https://www.waynecountymi.gov/Government/Elected-Officials/Treasurer',
    ];

    public const TAGS = ['tax-forfeit-2027', 'estate'];

    public function __construct(protected PropertyStore $store, protected WayneCountyAssessor $assessor, protected ?CensusGeocoder $geocoder = null) {}

    /** @return array<int, array> rows of the CSV, cleaned */
    public static function read(string $file): array
    {
        $handle = fopen($file, 'r');
        $head = array_map('trim', fgetcsv($handle));
        $rows = [];
        while (($line = fgetcsv($handle)) !== false) {
            if (count($line) !== count($head) || trim($line[0]) === '') {
                continue;
            }
            $row = array_map(fn ($v) => trim(html_entity_decode((string) $v, ENT_QUOTES)), array_combine($head, $line));
            $row['heirs'] = array_values(array_filter(array_map('trim', explode(';', $row['estate_contact_or_heir'] ?? ''))));
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return array{rows: array<int, array>, created: int, existing: int, enriched: int, geocoded: int}
     */
    public function run(string $file, bool $apply, ?object $user = null): array
    {
        $pipeline = Wholesaling::pipeline();
        throw_unless($pipeline, \RuntimeException::class, 'This workspace has no Wholesaling pipeline.');
        $rows = self::read($file);
        $addressCount = array_count_values(array_map(fn ($r) => mb_strtolower($r['address'].'|'.$r['city']), $rows));
        $report = ['rows' => [], 'created' => 0, 'existing' => 0, 'enriched' => 0, 'geocoded' => 0];
        $context = $user ? new Context($user, ['read', 'write'], null, 'Estate list import') : null;

        foreach ($rows as $row) {
            $parcel = preg_replace('/\D/', '', $row['parcel_id']);
            $providerId = $parcel !== '' ? 'parcel:'.$parcel : 'address:'.mb_strtolower($row['address'].'|'.$row['city']);
            $name = $row['address'].', '.$row['city'].', MI';
            if (($addressCount[mb_strtolower($row['address'].'|'.$row['city'])] ?? 0) > 1 && $parcel !== '') {
                $name .= ' (parcel '.$parcel.')';
            }
            $assessment = rescue(fn () => $this->assessor->find($row['city'], $row['parcel_id'], $row['address']), null, false);
            $line = ['name' => $name, 'parcel' => $parcel ?: null, 'decedent' => $row['decedent'], 'heirs' => $row['heirs'],
                'assessor' => $assessment ? array_filter(array_intersect_key($assessment, array_flip(['apn', 'beds', 'baths', 'sqft', 'year_built', 'est_value', 'last_sale_price', 'last_sale_date']))) : null,
                'owner_of_record' => $assessment['owner_names'] ?? null];

            $existing = DB::table('re_properties')->where('source', self::SOURCE)->where('provider_id', $providerId)->first();
            $line['action'] = $existing ? 'refresh' : 'create';
            $report['rows'][] = $line;
            if (! $apply) {
                $existing ? $report['existing']++ : $report['created']++;

                continue;
            }

            DB::transaction(function () use ($row, $parcel, $providerId, $name, $assessment, $existing, $pipeline, $context, &$report) {
                $extra = $assessment['extra'] ?? [];
                $id = $existing?->id ?? $this->store->upsert(self::SOURCE, ['provider_id' => $providerId, 'address_line' => $row['address'], 'city' => $row['city'],
                    'state' => 'MI', 'county' => 'Wayne County', 'apn' => $parcel ?: null]);
                $this->forfeiture($id, $row);
                if ($assessment) {
                    $extra = $assessment['extra'];
                    unset($assessment['extra']);
                    $this->store->apply($id, WayneCountyAssessor::SOURCE, $assessment + ['events' => [[
                        'kind' => 'assessment', 'event_date' => WayneCountyAssessor::YEAR.'-01-01', 'data' => $extra + ['owner_of_record' => $assessment['owner_names'] ?? null],
                    ]]], WayneCountyAssessor::YEAR.'-05-01');
                    if (! empty($assessment['last_sale_date']) && ! empty($assessment['last_sale_price'])) {
                        $this->store->apply($id, WayneCountyAssessor::SOURCE, ['events' => [['kind' => 'sale', 'event_date' => $assessment['last_sale_date'], 'price' => $assessment['last_sale_price']]]], WayneCountyAssessor::YEAR.'-05-01');
                    }
                    $report['enriched']++;
                }
                Wholesaling::mark([$id], 'tax_delinquent', true);
                Wholesaling::mark([$id], 'probate', true);
                // A vacant class (102, 202, 302, 402, 502) on the roll is a lot, not a house.
                $isLand = $assessment && Land::tag($id, $assessment + ['extra' => $extra]);

                $property = DB::table('re_properties')->find($id);
                if (! $property->organization_id && $context) {
                    $contacts = $row['heirs'] ?: ['Estate of '.$row['decedent']];
                    $result = app(Companies::class)->create([
                        'name' => $name, 'address' => $name, 'tags' => self::TAGS,
                        // The CRM keeps one contact without a phone or email per lead; other heirs are named on it and on the property.
                        'contact' => ['name' => $contacts[0], 'job_title' => mb_substr(($row['heirs'] ? 'Heir / estate contact (county list)' : 'Estate (decedent: '.$row['decedent'].')')
                            .(count($contacts) > 1 ? '; also named: '.implode(', ', array_slice($contacts, 1)) : ''), 0, 190)],
                        'opportunity' => ['title' => $name, 'pipeline_id' => $pipeline->id, 'value' => 0, 'tags' => $isLand ? [...self::TAGS, Land::PIPELINE_TAG] : self::TAGS],
                    ], $context);
                    DB::table('re_properties')->where('id', $id)->update(['organization_id' => $result['id'], 'person_id' => $result['contact_id'] ?? null,
                        'opportunity_id' => $result['opportunity_id'] ?? null, 'saved_at' => now(), 'updated_at' => now()]);
                    $report['created']++;
                } else {
                    $isLand && $property->opportunity_id && Land::tagDeal($property->opportunity_id);
                    $report['existing']++;
                }
            });

            if ($this->geocoder) {
                $property = DB::table('re_properties')->where('source', self::SOURCE)->where('provider_id', $providerId)->first();
                if ($property && $property->lat === null) {
                    $point = rescue(fn () => $this->geocoder->lookup($row['address'].', '.$row['city'].', MI'), null, false);
                    if ($point) {
                        $this->store->apply($property->id, 'census', array_intersect_key($point, array_flip(['lat', 'lng', 'fips'])) + ($property->zip ? [] : ['zip' => $point['zip']]), now()->toDateString());
                        $report['geocoded']++;
                    }
                }
            }
        }

        return $report;
    }

    /** The list entry itself: decedent, heirs, what the list says about liens, and the redemption deadline. */
    protected function forfeiture(int $id, array $row): void
    {
        $this->store->apply($id, self::SOURCE, ['events' => [[
            'kind' => 'tax_forfeiture', 'event_date' => self::LIST['published'], 'data' => [
                'decedent' => $row['decedent'], 'heirs' => $row['heirs'],
                'free_and_clear' => $row['free_and_clear'] ?: 'unknown', 'liens_named' => is_numeric($row['liens_named']) ? (int) $row['liens_named'] : null,
                'list_score' => is_numeric($row['score']) ? (int) $row['score'] : null, 'notes' => $row['notes'] ?: null,
            ] + self::LIST,
        ]]], self::LIST['published']);
    }
}
