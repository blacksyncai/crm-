<?php

namespace Webkul\Workspace\RealEstate;

class Geo
{
    /** [west, south, east, north] from a list of [lng, lat] points. */
    public static function bounds(array $ring): array
    {
        $lngs = array_column($ring, 0);
        $lats = array_column($ring, 1);

        return [min($lngs), min($lats), max($lngs), max($lats)];
    }

    /** Ray casting. $ring is a list of [lng, lat]. */
    public static function contains(array $ring, float $lng, float $lat): bool
    {
        $inside = false;
        $count = count($ring);
        for ($a = 0, $b = $count - 1; $a < $count; $b = $a++) {
            [$x1, $y1] = $ring[$a];
            [$x2, $y2] = $ring[$b];
            if (($y1 > $lat) !== ($y2 > $lat) && $lng < ($x2 - $x1) * ($lat - $y1) / (($y2 - $y1) ?: 1e-12) + $x1) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /** Miles between two points. */
    public static function miles(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 3958.8;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($h)));
    }

    /** A polygon approximating a circle, for radius selection. */
    public static function circle(float $lat, float $lng, float $miles, int $steps = 48): array
    {
        $ring = [];
        for ($s = 0; $s <= $steps; $s++) {
            $angle = 2 * M_PI * $s / $steps;
            $ring[] = [$lng + ($miles / (69.172 * cos(deg2rad($lat)))) * cos($angle), $lat + ($miles / 69.0) * sin($angle)];
        }

        return $ring;
    }

    /** Validates a GeoJSON-style ring from the browser: 3 to 500 points, within valid coordinates. */
    public static function ring($value): ?array
    {
        if (! is_array($value) || count($value) < 3 || count($value) > 500) {
            return null;
        }
        $ring = [];
        foreach ($value as $point) {
            if (! is_array($point) || count($point) < 2 || ! is_numeric($point[0]) || ! is_numeric($point[1])) {
                return null;
            }
            [$lng, $lat] = [(float) $point[0], (float) $point[1]];
            if ($lng < -180 || $lng > 180 || $lat < -90 || $lat > 90) {
                return null;
            }
            $ring[] = [$lng, $lat];
        }

        return $ring;
    }
}
