<?php

namespace Webkul\Workspace\RealEstate;

use Illuminate\Support\Facades\DB;

/**
 * Clearly synthetic sample properties for trying the workspace before a data provider is connected.
 * Every address ends in "(Sample)", owners are "Sample Owner N", the source is "demo" and is_demo is set, so they never
 * appear in normal searches, CSV exports or outreach. They sit on a made-up grid, not on real parcels.
 */
class SampleData
{
    public const CENTER = [39.7684, -86.1581];

    public function load(): int
    {
        if (DB::table('re_properties')->where('is_demo', true)->exists()) {
            return 0;
        }
        mt_srand(20261220);
        $store = app(PropertyStore::class);
        $streets = ['Sample Ave', 'Example St', 'Demo Ln', 'Placeholder Rd', 'Test Ct', 'Specimen Way'];
        $types = ['Single Family', 'Single Family', 'Single Family', 'Townhouse', 'Condo', 'Multi-Family'];
        $count = 0;
        [$lat0, $lng0] = self::CENTER;

        for ($row = 0; $row < 12; $row++) {
            for ($col = 0; $col < 14; $col++) {
                $lat = $lat0 + ($row - 6) * 0.0009;
                $lng = $lng0 + ($col - 7) * 0.0011;
                $number = 100 + $col * 8 + ($row % 2);
                $sqft = mt_rand(850, 2600);
                $years = mt_rand(1, 28);
                $salePrice = (int) round($sqft * mt_rand(55, 120) / 500) * 500;
                $value = (int) round($salePrice * (1 + $years * mt_rand(2, 6) / 100) / 1000) * 1000;
                $absentee = mt_rand(1, 100) <= 28;
                $listing = [null, null, null, null, 'active', 'off_market', 'pending', 'sold'][mt_rand(0, 7)];
                $half = 0.00028;
                $id = $store->upsert('demo', [
                    'provider_id' => "sample-$row-$col", 'address_line' => "$number {$streets[$row % 6]} (Sample)", 'city' => 'Sampletown', 'state' => 'IN', 'zip' => '00000',
                    'county' => 'Sample County', 'apn' => sprintf('SAMPLE-%02d-%02d', $row, $col), 'lat' => $lat, 'lng' => $lng,
                    'property_type' => $types[mt_rand(0, 5)], 'beds' => mt_rand(2, 5), 'baths' => mt_rand(2, 7) / 2, 'sqft' => $sqft, 'lot_sqft' => mt_rand(3500, 12000),
                    'year_built' => mt_rand(1920, 2015), 'owner_names' => ['Sample Owner '.($count + 1)], 'owner_type' => mt_rand(1, 10) === 1 ? 'organization' : 'individual',
                    'owner_mailing' => $absentee ? ['formattedAddress' => 'PO Box '.(1000 + $count).', Sampletown, IN 00000 (Sample)'] : null, 'owner_occupied' => ! $absentee,
                    'last_sale_date' => now()->subYears($years)->subDays(mt_rand(0, 300))->toDateString(), 'last_sale_price' => $salePrice,
                    'assessed_value' => (int) round($value * 0.8 / 100) * 100, 'assessed_year' => (int) now()->year - 1,
                    'events' => [
                        ['kind' => 'sale', 'event_date' => now()->subYears($years)->toDateString(), 'price' => $salePrice, 'arms_length' => true, 'document_ref' => 'SAMPLE-DOC-'.$count],
                        ['kind' => 'transfer', 'event_date' => now()->subYears($years + mt_rand(3, 9))->toDateString(), 'price' => null, 'arms_length' => false, 'data' => ['note' => 'Sample non-sale transfer (e.g. quitclaim)']],
                        ['kind' => 'assessment', 'event_date' => (now()->year - 1).'-01-01', 'price' => (int) round($value * 0.8 / 100) * 100],
                    ],
                ], true);
                DB::table('re_properties')->where('id', $id)->update(['boundary' => json_encode(['type' => 'Polygon', 'coordinates' => [[
                    [$lng - $half * 1.3, $lat - $half], [$lng + $half * 1.3, $lat - $half], [$lng + $half * 1.3, $lat + $half], [$lng - $half * 1.3, $lat + $half], [$lng - $half * 1.3, $lat - $half],
                ]]])]);
                $store->valuation($id, 'demo', ['value' => $value, 'low' => (int) ($value * 0.9), 'high' => (int) ($value * 1.1), 'comps' => $this->comps($lat, $lng, $value, $sqft)]);
                $store->rent($id, 'demo', (int) round($value * 0.0085 / 25) * 25);
                if ($listing) {
                    $store->listing($id, 'demo', ['status' => $listing, 'price' => in_array($listing, ['active', 'pending'], true) ? (int) round($value * 1.03 / 1000) * 1000 : null,
                        'listed_at' => now()->subDays(mt_rand(5, 160))->toDateString()]);
                }
                $count++;
            }
        }

        return $count;
    }

    public function remove(): int
    {
        return DB::table('re_properties')->where('is_demo', true)->delete();
    }

    protected function comps(float $lat, float $lng, int $value, int $sqft): array
    {
        $comps = [];
        for ($i = 0; $i < 5; $i++) {
            $size = (int) ($sqft * mt_rand(85, 115) / 100);
            $comps[] = ['basis' => 'sale', 'address' => (200 + $i * 12).' Comparable Dr (Sample)', 'lat' => $lat + mt_rand(-30, 30) / 10000, 'lng' => $lng + mt_rand(-30, 30) / 10000,
                'beds' => mt_rand(2, 4), 'baths' => mt_rand(2, 5) / 2, 'sqft' => $size, 'price' => (int) round($value * $size / $sqft * mt_rand(92, 108) / 100 / 500) * 500,
                'event_date' => now()->subDays(mt_rand(20, 330))->toDateString(), 'distance_mi' => mt_rand(5, 90) / 100, 'status' => 'sold', 'data' => ['sample' => true]];
        }

        return $comps;
    }
}
