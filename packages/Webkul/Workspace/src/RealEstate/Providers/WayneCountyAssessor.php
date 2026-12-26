<?php

namespace Webkul\Workspace\RealEstate\Providers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Wayne County (Michigan) annual assessment roll: free public CSV files, one per city or township, published by the
 * county's Assessment & Equalization division. Gives building facts, the county's estimated market value, assessed
 * and taxable values, the last recorded sale and the owner of record. It has no tax balances, liens or mortgages.
 *
 * Files are downloaded once per city and kept on disk; nothing here costs money.
 */
class WayneCountyAssessor
{
    public const SOURCE = 'wayne_assessor';

    public const YEAR = 2026;

    public const PAGE = 'https://www.waynecountymi.gov/Government/Departments/Management-Budget/Assessment-Equalization/Annual-Assessment-Data';

    protected const BASE = 'https://www.waynecountymi.gov/files/assets/mainsite/v/1/management-amp-budget/documents/assessment-data/';

    /** City names the county files use differently from a plain "{name}-city". */
    protected const SLUGS = ['garden city' => 'garden-city', 'grosse pointe farms' => 'grosse-pointe-farms', 'grosse pointe park' => 'grosse-pointe-park',
        'grosse pointe shores' => 'grosse-pointe-shores', 'grosse pointe woods' => 'grosse-pointe-woods'];

    /** @var array<string, array{parcels: array<string, array>, addresses: array<string, array>}> */
    protected array $loaded = [];

    public function __construct(protected ?string $directory = null)
    {
        $this->directory ??= storage_path('app/wayne-assessor/'.self::YEAR);
    }

    public static function slug(string $city): string
    {
        $city = mb_strtolower(trim(preg_replace('/\s+/', ' ', $city)));
        if (isset(self::SLUGS[$city])) {
            return self::SLUGS[$city];
        }

        return Str::slug($city).(str_ends_with($city, 'township') ? '' : '-city');
    }

    public static function url(string $city): string
    {
        return self::BASE.self::YEAR.'/'.self::YEAR.'-wayne-county-assessments-'.self::slug($city).'.zip';
    }

    /** The assessment row for a parcel number (any formatting), or else for a street address in that city. */
    public function find(string $city, ?string $parcel, string $address): ?array
    {
        $index = $this->index($city);
        $digits = preg_replace('/\D/', '', (string) $parcel);
        if ($digits !== '' && isset($index['parcels'][$digits])) {
            return $this->normalise($this->row($index, $index['parcels'][$digits]), $city);
        }
        $key = self::addressKey($address);
        $offsets = $key ? ($index['addresses'][$key] ?? []) : [];

        // Only a single match by address is trusted; two parcels at one address need the parcel number.
        return count($offsets) === 1 ? $this->normalise($this->row($index, $offsets[0]), $city) : null;
    }

    /** "15073 Philomene Blvd" and "15073 PHILOMENE" both become "15073 PHILOMENE". */
    public static function addressKey(string $address): ?string
    {
        if (! preg_match('/^\s*(\d+)\s+(.+)$/', strtoupper($address), $m)) {
            return null;
        }
        $words = preg_split('/[^A-Z0-9]+/', $m[2], -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_filter($words, fn ($w) => ! in_array($w, ['ST', 'STREET', 'AVE', 'AVENUE', 'RD', 'ROAD', 'DR', 'DRIVE', 'CT', 'COURT', 'BLVD', 'LN', 'LANE', 'WAY', 'PL', 'CIR', 'N', 'S', 'E', 'W'], true)));

        return $words ? $m[1].' '.implode(' ', $words) : null;
    }

    public function normalise(array $r, string $city): array
    {
        $int = fn ($key) => ($v = (int) round((float) ($r[$key] ?? 0))) > 0 ? $v : null;
        $baths = (int) ($r['ParcelMaster.resb_fullbaths'] ?? 0) + 0.5 * (int) ($r['ParcelMaster.resb_halfbaths'] ?? 0);
        $acres = (float) ($r['ParcelMaster.totalacres'] ?? 0);
        $sale = $int('ParcelMaster.lastSalePrice');
        $saleDate = $this->date($r['ParcelMaster.lastSaleDate'] ?? null);
        $owners = array_values(array_filter([trim((string) ($r['ParcelMaster.ownername1'] ?? '')), trim((string) ($r['ParcelMaster.ownername2'] ?? ''))]));
        $mailing = array_filter(['line' => trim((string) ($r['ParcelMaster.ownerstreetaddr'] ?? '')), 'city' => trim((string) ($r['ParcelMaster.ownercity'] ?? '')),
            'state' => trim((string) ($r['ParcelMaster.ownerstate'] ?? '')), 'zip' => trim((string) ($r['ParcelMaster.ownerzip'] ?? ''))]);
        $class = (string) ($r['Parcels.propclass'] ?? '');

        return [
            'apn' => trim((string) ($r['Parcels.pnum'] ?? '')) ?: null,
            'zip' => substr(trim((string) ($r['ParcelMaster.propzip'] ?? '')), 0, 5) ?: null,
            'county' => 'Wayne County',
            'state' => 'MI',
            // Vacant classes (102, 202, 302, 402, 502) are land, whatever their use.
            'property_type' => match (true) {
                self::landUse($class) !== null => 'Land',
                str_starts_with($class, '4') => 'Residential', str_starts_with($class, '2') => 'Commercial', str_starts_with($class, '3') => 'Industrial', default => null,
            },
            'beds' => $int('ParcelMaster.resb_nbed'),
            'baths' => $baths > 0 ? $baths : null,
            'sqft' => $int('ParcelMaster.resb_floorarea'),
            'lot_sqft' => $acres > 0 ? (int) round($acres * 43560) : null,
            'year_built' => ($y = (int) ($r['ParcelMaster.resb_yearbuilt'] ?? 0)) > 1700 ? $y : null,
            'owner_names' => $owners ?: null,
            'owner_mailing' => $mailing ?: null,
            'last_sale_date' => $sale ? $saleDate : null,
            'last_sale_price' => $sale,
            'assessed_value' => $int('ParcelReadonly.ass_1'),
            'assessed_year' => self::YEAR,
            'est_value' => $int('ParcelMaster.esttcv'),
            'extra' => array_filter([
                'taxable_value' => $int('ParcelReadonly.tax_1'),
                'sev' => $int('ParcelReadonly.mborsev_1'),
                'homestead_pct' => is_numeric($r['ParcelReadonly.AdjPRE_0_3'] ?? null) ? (int) $r['ParcelReadonly.AdjPRE_0_3'] : null,
                'style' => trim((string) ($r['ParcelMaster.resb_style'] ?? '')) ?: null,
                'basement_sqft' => $int('ParcelMaster.resb_basementarea'),
                'garage_sqft' => $int('ParcelMaster.resb_garagearea'),
                'garage' => trim((string) ($r['ParcelMaster.resb_garType_String'] ?? '')) ?: null,
                'heat' => trim((string) ($r['ParcelMaster.resb_heat_String'] ?? '')) ?: null,
                'exterior' => trim((string) ($r['ParcelMaster.resb_exterior_String'] ?? '')) ?: null,
                'condition_depreciation_pct' => $int('ParcelMaster.resb_depr'),
                'building_value' => $int('ParcelMaster.bldgimprval'),
                'land_value' => $int('ParcelMaster.landvalue'),
                'frontage_ft' => $int('ParcelMaster.frontage'),
                'prop_class' => $class ?: null,
                'land_use' => self::landUse($class),
                'status' => trim((string) ($r['Parcels.propstatus'] ?? '')) ?: null,
                'legal' => trim((string) ($r['ParcelReadonly.legalDescription'] ?? '')) ?: null,
                'source_file' => self::url($city),
            ], fn ($v) => $v !== null && $v !== ''),
        ];
    }

    /** Michigan's vacant class codes and what the land is zoned for; null for any parcel with a building class. */
    public const LAND_USES = ['102' => 'agricultural', '202' => 'commercial', '302' => 'industrial', '402' => 'residential', '502' => 'timber'];

    /** @return array<int, string> the vacant class codes, as strings (PHP turns numeric array keys into integers) */
    public static function landClasses(): array
    {
        return array_map('strval', array_keys(self::LAND_USES));
    }

    public static function landUse(?string $class): ?string
    {
        return self::LAND_USES[trim((string) $class)] ?? null;
    }

    /**
     * Every parcel in one city's roll, read row by row from disk, normalised, with its street address and city.
     * Pass a class filter to read only those (for example the vacant classes).
     *
     * @param  array<int, string>|null  $classes
     * @return \Generator<int, array{address: string, city: string, record: array}>
     */
    public function parcels(string $city, ?array $classes = null): \Generator
    {
        $handle = fopen($this->file($city), 'r');
        $head = fgetcsv($handle);
        $classAt = array_search('Parcels.propclass', $head, true);
        $streetAt = array_search('ParcelMaster.propstreetcombined', $head, true);
        try {
            while (($line = fgetcsv($handle)) !== false) {
                if (count($line) !== count($head) || ($classes !== null && ! in_array(trim((string) $line[$classAt]), $classes, true))) {
                    continue;
                }
                $row = array_combine($head, array_map(fn ($v) => mb_convert_encoding((string) $v, 'UTF-8', 'ISO-8859-1'), $line));
                $address = $streetAt !== false ? trim(preg_replace('/\s+/', ' ', (string) $row['ParcelMaster.propstreetcombined'])) : '';
                if ($address === '') {
                    continue;
                }
                yield ['address' => Str::title(Str::lower($address)), 'city' => Str::title(Str::lower(trim($city))), 'record' => $this->normalise($row, $city)];
            }
        } finally {
            fclose($handle);
        }
    }

    protected function date(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            $date = Carbon::parse($value);

            return $date->year > 1900 ? $date->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Where each row of one city's file starts, keyed by parcel digits and by address. Only positions are kept (a city
     * can have 50,000 parcels), and only one city at a time; rows are read back from disk when matched.
     */
    protected function index(string $city): array
    {
        $slug = self::slug($city);
        if (isset($this->loaded[$slug])) {
            return $this->loaded[$slug];
        }
        $this->loaded = [];
        $file = $this->file($city);
        $handle = fopen($file, 'r');
        $head = fgetcsv($handle);
        $parcelAt = array_search('Parcels.pnum', $head, true);
        $streetAt = array_search('ParcelMaster.propstreetcombined', $head, true);
        $index = ['file' => $file, 'head' => $head, 'parcels' => [], 'addresses' => []];
        while (true) {
            $offset = ftell($handle);
            $line = fgetcsv($handle);
            if ($line === false) {
                break;
            }
            if (count($line) !== count($head)) {
                continue;
            }
            $index['parcels'][preg_replace('/\D/', '', (string) $line[$parcelAt])] = $offset;
            if ($streetAt !== false && ($key = self::addressKey((string) $line[$streetAt]))) {
                $index['addresses'][$key][] = $offset;
            }
        }
        fclose($handle);

        return $this->loaded[$slug] = $index;
    }

    protected function row(array $index, int $offset): array
    {
        $handle = fopen($index['file'], 'r');
        fseek($handle, $offset);
        $line = fgetcsv($handle);
        fclose($handle);

        return array_combine($index['head'], array_map(fn ($v) => mb_convert_encoding((string) $v, 'UTF-8', 'ISO-8859-1'), $line));
    }

    /** The city's CSV on disk, downloaded from the county the first time. */
    protected function file(string $city): string
    {
        $slug = self::slug($city);
        $csv = $this->directory.'/'.$slug.'.csv';
        if (is_file($csv)) {
            return $csv;
        }
        if (! is_dir($this->directory)) {
            mkdir($this->directory, 0775, true);
        }
        $zip = $this->directory.'/'.$slug.'.zip';
        $response = Http::timeout(180)->retry(2, 1000, throw: false)->sink($zip)->get(self::url($city));
        if (! $response->successful()) {
            @unlink($zip);
            throw new ProviderException("Wayne County has no assessment file for {$city} (HTTP {$response->status()}).", 404);
        }
        $archive = new \ZipArchive;
        throw_unless($archive->open($zip) === true, ProviderException::class, "The Wayne County file for {$city} could not be opened.", 502);
        $name = null;
        for ($i = 0; $i < $archive->numFiles; $i++) {
            if (str_ends_with(strtolower($archive->getNameIndex($i)), '.csv')) {
                $name = $archive->getNameIndex($i);
                break;
            }
        }
        throw_unless($name, ProviderException::class, "The Wayne County file for {$city} has no CSV in it.", 502);
        // Stream it out: Detroit's file is over 250 MB, too big to hold in memory.
        $in = $archive->getStream($name);
        $out = fopen($csv.'.part', 'w');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        rename($csv.'.part', $csv);
        $archive->close();
        @unlink($zip);
        Registry::record('wayne_assessor', $slug, 'ok', 0);

        return $csv;
    }
}
