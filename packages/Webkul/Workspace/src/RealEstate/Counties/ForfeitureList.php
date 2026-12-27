<?php

namespace Webkul\Workspace\RealEstate\Counties;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Webkul\Workspace\RealEstate\Providers\ProviderException;

/**
 * A county's tax foreclosure or forfeiture list (the show cause notice, the forfeited list, the foreclosure publication)
 * read into rows of parcel number, owners named and amount due. Takes the county's PDF (as text, via pdftotext) or a
 * CSV. Michigan counties print these in different layouts, often two columns to a page, so rows are found by the
 * parcel number pattern rather than by column position.
 */
class ForfeitureList
{
    /** Column names a CSV list may use. */
    public const COLUMNS = [
        'parcel' => ['PARCEL', 'PARCELID', 'PARCELNUMBER', 'PARCELNO', 'PIN', 'TAXID', 'PROPERTYNO', 'PROPERTYNUMBER', 'PARCELNUM'],
        'owner' => ['OWNER', 'OWNERNAME', 'NAME', 'TAXPAYER', 'TAXPAYERNAME', 'OWNEROFRECORD'],
        'amount' => ['AMOUNT', 'AMOUNTDUE', 'TOTALDUE', 'TOTAL', 'BALANCE', 'DUE', 'TOTALAMOUNTDUE', 'REDEMPTIONAMOUNT'],
        'years' => ['YEARS', 'YEARSDELINQUENT', 'TAXYEARS', 'DELINQUENTYEARS', 'YEAR'],
    ];

    /** Dashed or dotted Michigan parcel numbers (02-503-003-00, 51-11-21-376-012) or packed ones of 10 to 16 digits. */
    protected const PARCEL = '/(?<![\w$.,-])(\d{2,3}(?:[-.]\d{1,4}){3,5}|\d{10,16})(?![\w-]|\.\d)/';

    protected const AMOUNT = '/\$?\s?(\d{1,3}(?:,\d{3})*\.\d{2}|\d+\.\d{2})/';

    /** @return array<string, array{parcel: string, display: string, owners: array<int, string>, amount: ?float, decedent: ?string}> */
    public static function fromUpload(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 5);
        if ($ext === 'pdf' || str_starts_with($head, '%PDF')) {
            return self::parse(self::pdfText($file->getRealPath()));
        }
        $text = (string) file_get_contents($file->getRealPath());

        return in_array($ext, ['csv', 'tsv'], true) || self::looksLikeCsv($text) ? self::fromCsv($text) : self::parse($text);
    }

    public static function pdfText(string $path): string
    {
        $result = Process::timeout(120)->run(['pdftotext', '-layout', '-enc', 'UTF-8', $path, '-']);
        if (! $result->successful()) {
            throw new ProviderException('That PDF could not be read as text. A scanned list needs typing up or a CSV from the treasurer.', 422);
        }

        return $result->output();
    }

    /** Rows from the text of a printed list: every parcel number, the name before it in its column and the amount after it. */
    public static function parse(string $text): array
    {
        $rows = [];
        $pending = null;
        foreach (preg_split('/\R/', $text) as $line) {
            if (! preg_match_all(self::PARCEL, $line, $m, PREG_OFFSET_CAPTURE)) {
                // A name too long for its column sits alone on the line above its parcel number.
                $trimmed = trim($line);
                $pending = $trimmed !== '' && preg_match('/^[A-Z][A-Z0-9&\',.()\/ -]{3,}$/', $trimmed) && ! preg_match(self::AMOUNT, $trimmed) ? preg_split('/\s{3,}/', $trimmed)[0] : null;

                continue;
            }
            $hits = $m[1];
            $cursor = 0;
            foreach ($hits as $k => [$raw, $at]) {
                if (preg_match('/^\d{3}-\d{3}-\d{4}$/', $raw)) {
                    continue; // a phone number
                }
                $end = $hits[$k + 1][1] ?? strlen($line);
                $after = substr($line, $at + strlen($raw), $end - $at - strlen($raw));
                $before = trim(substr($line, $cursor, $at - $cursor));
                $cursor = $at + strlen($raw);
                $amount = preg_match(self::AMOUNT, $after, $a, PREG_OFFSET_CAPTURE) ? (float) str_replace(',', '', $a[1][0]) : null;
                if ($amount !== null) {
                    $cursor += $a[0][1] + strlen($a[0][0]);
                }
                // Notices also list each parcel's street address: "07102210001000 1900 E MILLER RD, LINCOLN".
                $site = $amount === null && preg_match('/^(.{3,60}?),\s*([A-Z][A-Z .\'-]{1,30})$/', trim(preg_split('/\s{3,}/', trim($after))[0] ?? ''), $am) ? [trim($am[1]), trim($am[2])] : null;
                if ($site) {
                    $cursor = $end;
                    self::add($rows, $raw, null, null, $site);

                    continue;
                }
                // The name is what sits in this column before the number: drop amounts and tax ids left of it.
                $before = trim(preg_replace([self::AMOUNT, '/^\d+\s+/'], '', $before));
                $name = $before !== '' ? preg_split('/\s{3,}/', $before)[array_key_last(preg_split('/\s{3,}/', $before))] : ($k === 0 ? $pending : null);
                self::add($rows, $raw, $name, $amount);
            }
            $pending = null;
        }

        return $rows;
    }

    public static function fromCsv(string $text): array
    {
        $lines = array_values(array_filter(preg_split('/\R/', $text), fn ($l) => trim($l) !== ''));
        if (count($lines) < 2) {
            return [];
        }
        $delimiter = substr_count($lines[0], "\t") > substr_count($lines[0], ',') ? "\t" : ',';
        $header = array_map(fn ($h) => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $h)), str_getcsv($lines[0], $delimiter));
        $col = [];
        foreach (self::COLUMNS as $role => $names) {
            foreach ($names as $n) {
                if (($i = array_search($n, $header, true)) !== false) {
                    $col[$role] = $i;
                    break;
                }
            }
        }
        throw_unless(isset($col['parcel']), ProviderException::class, 'The CSV needs a parcel number column (Parcel, Parcel ID, PIN or Tax ID).', 422);
        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            $cells = str_getcsv($line, $delimiter);
            $parcel = trim((string) ($cells[$col['parcel']] ?? ''));
            if ($parcel === '') {
                continue;
            }
            $amount = isset($col['amount']) ? preg_replace('/[^0-9.]/', '', (string) ($cells[$col['amount']] ?? '')) : '';
            self::add($rows, $parcel, isset($col['owner']) ? trim((string) ($cells[$col['owner']] ?? '')) : null, $amount !== '' ? (float) $amount : null);
        }

        return $rows;
    }

    protected static function add(array &$rows, string $parcel, ?string $name, ?float $amount, ?array $site = null): void
    {
        $key = EsriParcelLayer::normalise($parcel);
        if (strlen($key) < 8) {
            return;
        }
        $row = $rows[$key] ?? ['parcel' => $key, 'display' => trim($parcel), 'owners' => [], 'amount' => null, 'decedent' => null, 'address' => null, 'city' => null];
        if ($site && ! $row['address']) {
            [$row['address'], $row['city']] = [mb_substr($site[0], 0, 120), ucwords(strtolower(mb_substr($site[1], 0, 40)))];
        }
        $name = $name ? trim(preg_replace('/\s+/', ' ', $name), ' ,') : null;
        if ($name && mb_strlen($name) >= 3 && ! in_array($name, $row['owners'], true)) {
            $row['owners'][] = mb_substr($name, 0, 120);
            // "SMITH (ESTATE), JOHN", "HEIRS OF", "DECEASED": the owner of record has died.
            if (! $row['decedent'] && preg_match('/\bESTATE\b|\bHEIRS?\b|\bDECEASED\b|\bDEC\'?D\b/i', $name)) {
                $row['decedent'] = $name;
            }
        }
        $row['amount'] = $amount !== null ? max($row['amount'] ?? 0, $amount) : $row['amount'];
        $rows[$key] = $row;
    }

    protected static function looksLikeCsv(string $text): bool
    {
        $first = strtok($text, "\n");

        return $first !== false && (substr_count($first, ',') >= 2 || substr_count($first, "\t") >= 2) && preg_match('/parcel|pin|tax\s*id/i', $first);
    }
}
