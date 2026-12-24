<?php

namespace Webkul\Workspace\Platform;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds contacts named only by a phone number and companies named by an import placeholder ("Close lead 1tdKMhoZ"),
 * and proposes a better name from information already on the record. A record without good information keeps its
 * name. Nothing here guesses from call transcripts or outside lookups.
 */
class NameTidier
{
    public const FREE_MAIL = ['gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.ca', 'ymail.com', 'hotmail.com', 'hotmail.ca', 'outlook.com', 'live.com', 'live.ca', 'msn.com', 'aol.com', 'icloud.com', 'me.com', 'mac.com', 'protonmail.com', 'proton.me', 'mail.com', 'gmx.com', 'comcast.net', 'bellsouth.net', 'att.net', 'verizon.net', 'sbcglobal.net', 'cox.net', 'charter.net', 'example.com'];

    private const ROLE_WORDS = ['info', 'admin', 'sales', 'contact', 'contactus', 'office', 'team', 'support', 'hello', 'service', 'services', 'mail', 'help', 'billing', 'noreply', 'no', 'reply', 'biz', 'test'];

    public static function isPhoneName(?string $name): bool
    {
        $name = trim((string) $name);

        return $name !== '' && preg_match('/^[\s+().\-\d]+$/', $name) === 1 && preg_match_all('/\d/', $name) >= 7;
    }

    public static function isPlaceholderCompany(?string $name): bool
    {
        $name = trim((string) $name);

        return $name === '' || $name === '(unnamed)' || self::isPhoneName($name)
            || preg_match('/^Close lead [A-Za-z0-9]{6,12}(\s*[—–-]\s*[\s+().\-\d]*)?$/u', $name) === 1;
    }

    /** "Lucas — zlrA7juE" or "Ram Real Estate Group [izvL8FMw]" lose the import ID; anything else stays as it is. */
    public static function withoutImportId(string $name): ?string
    {
        foreach (['/^(.+?)\s+[—–-]\s+([A-Za-z0-9]{8})$/u', '/^(.+?)\s*\[([A-Za-z0-9]{8})\]$/u'] as $pattern) {
            if (preg_match($pattern, $name, $m) && self::looksRandom($m[2]) && trim($m[1]) !== '') {
                return self::withoutImportId(trim($m[1])) ?? trim($m[1]);
            }
        }

        return null;
    }

    private static function looksRandom(string $token): bool
    {
        // Mixed case with a lower-case letter after an upper-case one, or letters and digits together: not a word.
        return (preg_match('/[a-z][A-Z]|[A-Z].*[A-Z]/', $token) && preg_match('/[a-z]/', $token)) || (preg_match('/\d/', $token) && preg_match('/[A-Za-z]/', $token));
    }

    /** "ben.lalez@compass.com" gives "Ben Lalez"; "info@", "jmcdanielsells@" or one-word addresses give nothing. */
    public static function nameFromEmail(?string $email): ?string
    {
        $local = Str::lower(Str::before(trim((string) $email), '@'));
        $parts = preg_split('/[._-]+/', $local) ?: [];
        if (count($parts) < 2 || count($parts) > 3) {
            return null;
        }
        foreach ($parts as $part) {
            if (! preg_match('/^[a-z]{2,20}$/', $part) || in_array($part, self::ROLE_WORDS, true)) {
                return null;
            }
        }

        return implode(' ', array_map('ucfirst', $parts));
    }

    public static function businessDomain(?string $emailOrDomain): ?string
    {
        $value = Str::lower(trim((string) $emailOrDomain));
        $domain = str_contains($value, '@') ? Str::after($value, '@') : preg_replace('#^(https?://)?(www\.)?#', '', $value);
        $domain = Str::before((string) $domain, '/');
        if (! preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domain) || in_array($domain, self::FREE_MAIL, true)) {
            return null;
        }

        return $domain;
    }

    /** @return list<array{type:string,id:int,old:string,new:string,reason:string}> */
    public function plan(): array
    {
        $changes = [];
        $personNames = [];
        foreach (DB::table('persons')->select('id', 'name', 'emails', 'organization_id')->orderBy('id')->cursor() as $person) {
            $personNames[$person->id] = $person->name;
            if (! self::isPhoneName($person->name)) {
                continue;
            }
            foreach ($this->emails($person->emails) as $email) {
                if ($name = self::nameFromEmail($email)) {
                    $changes[] = ['type' => 'person', 'id' => (int) $person->id, 'old' => $person->name, 'new' => $name, 'reason' => 'name in email '.$email];
                    $personNames[$person->id] = $name;
                    break;
                }
            }
        }

        // Removing an import ID must not leave two companies with the same name: the ID is what tells them apart.
        $taken = DB::table('organizations')->pluck('name')->map(fn ($n) => Str::lower(trim((string) $n)))->countBy();
        $stripped = DB::table('organizations')->pluck('name')->map(fn ($n) => self::withoutImportId((string) $n))->filter()->map(fn ($n) => Str::lower($n))->countBy();
        foreach (DB::table('organizations')->select('id', 'name')->orderBy('id')->cursor() as $org) {
            $name = (string) $org->name;
            if (! self::isPlaceholderCompany($name)) {
                $clean = self::withoutImportId($name);
                if ($clean && ! $taken->has(Str::lower($clean)) && $stripped->get(Str::lower($clean)) === 1) {
                    $changes[] = ['type' => 'organization', 'id' => (int) $org->id, 'old' => $name, 'new' => $clean, 'reason' => 'removed import ID'];
                }

                continue;
            }
            $people = DB::table('persons')->where('organization_id', $org->id)->get(['id', 'emails']);
            // Only a name that looks like one: it has a capital letter and no digits.
            $real = $people->map(fn ($p) => $personNames[$p->id] ?? null)->filter(fn ($n) => $n && ! self::isPhoneName($n) && preg_match('/\p{Lu}/u', $n) && ! preg_match('/\d/', $n))->unique()->values();
            $domains = $people->flatMap(fn ($p) => $this->emails($p->emails))->map(fn ($e) => self::businessDomain($e))->filter()->unique()->values();
            $website = self::businessDomain(DB::table('workspace_lead_profiles')->where('organization_id', $org->id)->value('domain'));
            if ($real->count() === 1) {
                $changes[] = ['type' => 'organization', 'id' => (int) $org->id, 'old' => $name, 'new' => $real->first(), 'reason' => 'contact name'];
            } elseif ($website) {
                $changes[] = ['type' => 'organization', 'id' => (int) $org->id, 'old' => $name, 'new' => $website, 'reason' => 'website'];
            } elseif ($domains->count() === 1) {
                $changes[] = ['type' => 'organization', 'id' => (int) $org->id, 'old' => $name, 'new' => $domains->first(), 'reason' => 'email domain'];
            }
        }

        return array_map(fn ($c) => array_merge($c, ['new' => mb_substr($c['new'], 0, 190)]), $changes);
    }

    /** Where each kind of record keeps its name. */
    private const COLUMNS = ['person' => ['persons', 'name'], 'organization' => ['organizations', 'name'], 'deal' => ['leads', 'title']];

    /**
     * Deal titles that still carry a company's old name after a rename batch: "Lucas — zlrA7juE — SMB Sales" becomes
     * "Lucas — SMB Sales". A title that would match another deal's title is left alone.
     *
     * @return list<array{type:string,id:int,old:string,new:string,reason:string}>
     */
    public function dealPlan(string $batch): array
    {
        $taken = DB::table('leads')->pluck('title')->map(fn ($t) => Str::lower(trim((string) $t)))->countBy();
        $changes = [];
        $planned = [];
        $renames = DB::table('workspace_name_changes')->where('batch', $batch)->where('record_type', 'organization')->whereNull('undone_at')->get();
        foreach ($renames as $rename) {
            $deals = DB::table('leads')->join('persons', 'persons.id', '=', 'leads.person_id')
                ->where('persons.organization_id', $rename->record_id)->select('leads.id', 'leads.title')->orderBy('leads.id')->get();
            foreach ($deals as $deal) {
                $title = (string) $deal->title;
                if (! str_contains($title, $rename->old_name)) {
                    continue;
                }
                $new = trim(Str::replaceFirst($rename->old_name, $rename->new_name, $title));
                $key = Str::lower($new);
                if ($new === '' || $new === $title || $taken->has($key) || isset($planned[$key])) {
                    continue;
                }
                $planned[$key] = true;
                $changes[] = ['type' => 'deal', 'id' => (int) $deal->id, 'old' => $title, 'new' => mb_substr($new, 0, 190), 'reason' => 'company renamed in batch '.$batch];
            }
        }

        return $changes;
    }

    /** Applies a plan, recording each old name under one batch id. Returns the batch id. */
    public function apply(array $changes): string
    {
        $batch = now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        DB::transaction(function () use ($changes, $batch) {
            foreach ($changes as $c) {
                [$table, $column] = self::COLUMNS[$c['type']];
                $updated = DB::table($table)->where('id', $c['id'])->where($column, $c['old'])->update([$column => $c['new'], 'updated_at' => now()]);
                if ($updated) {
                    DB::table('workspace_name_changes')->insert(['batch' => $batch, 'record_type' => $c['type'], 'record_id' => $c['id'], 'old_name' => $c['old'], 'new_name' => $c['new'], 'reason' => mb_substr($c['reason'], 0, 120), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });

        return $batch;
    }

    /** Puts old names back for a batch, but only where nobody renamed the record since. Returns how many. */
    public function undo(string $batch): int
    {
        $count = 0;
        DB::transaction(function () use ($batch, &$count) {
            foreach (DB::table('workspace_name_changes')->where('batch', $batch)->whereNull('undone_at')->get() as $row) {
                [$table, $column] = self::COLUMNS[$row->record_type];
                $count += DB::table($table)->where('id', $row->record_id)->where($column, $row->new_name)->update([$column => $row->old_name, 'updated_at' => now()]);
                DB::table('workspace_name_changes')->where('id', $row->id)->update(['undone_at' => now()]);
            }
        });

        return $count;
    }

    private function emails($raw): array
    {
        $list = is_string($raw) ? json_decode($raw, true) : $raw;

        return collect(is_array($list) ? $list : [])->map(fn ($e) => is_array($e) ? ($e['value'] ?? null) : $e)->filter(fn ($e) => is_string($e) && str_contains($e, '@'))->values()->all();
    }
}
