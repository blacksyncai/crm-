<?php

namespace Webkul\Workspace\Platform;

use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Moving stored times from the old application time zone to UTC, and showing each
 * person their own zone afterwards.
 *
 * Before: Laravel wrote wall-clock times in config('app.timezone') (Asia/Kolkata) to
 * columns that MySQL read as UTC. migrate() shifts every TIMESTAMP and DATETIME value
 * back by that zone's offset, turns the few DATETIME columns into TIMESTAMP, and
 * records the run. Afterwards each request sets PHP and the MySQL session to the
 * person's zone, so MySQL converts TIMESTAMP values both ways and every screen,
 * query and "today" follows that person without any view changing.
 */
class Timezones
{
    public const DEFAULT_ZONE = 'America/New_York';

    /** The lowest and highest values a TIMESTAMP column can hold. */
    protected const TS_MIN = '1970-01-02 00:00:00';

    protected const TS_MAX = '2038-01-18 00:00:00';

    public function database(): string
    {
        return (string) DB::connection()->getDatabaseName();
    }

    /** Minutes the source zone is ahead of UTC; only zones without daylight saving can be shifted by one amount. */
    public function offsetMinutes(string $zone): int
    {
        $tz = new DateTimeZone($zone);
        $transitions = $tz->getTransitions(CarbonImmutable::parse('1990-01-01')->getTimestamp(), CarbonImmutable::parse('2037-01-01')->getTimestamp());
        $offsets = collect($transitions)->pluck('offset')->unique();
        if ($offsets->count() !== 1) {
            throw new RuntimeException("{$zone} changes its offset during the year, so its times can't be shifted by one amount.");
        }

        return intdiv((int) $offsets->first(), 60);
    }

    /** @return array<string, array<int, array{column: string, type: string, nullable: bool}>> date-time columns by table */
    public function columns(): array
    {
        return collect(DB::select("SELECT c.TABLE_NAME t, c.COLUMN_NAME c, c.DATA_TYPE d, c.IS_NULLABLE n
            FROM information_schema.COLUMNS c JOIN information_schema.TABLES tb ON tb.TABLE_SCHEMA = c.TABLE_SCHEMA AND tb.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = ? AND tb.TABLE_TYPE = 'BASE TABLE' AND c.DATA_TYPE IN ('timestamp', 'datetime') AND c.EXTRA NOT LIKE '%GENERATED%'
            AND c.TABLE_NAME NOT IN ('workspace_timezone_state', 'migrations', 'failed_jobs', 'jobs', 'job_batches', 'cache', 'cache_locks', 'sessions')
            ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION", [$this->database()]))
            ->groupBy('t')
            ->map(fn ($cols) => $cols->map(fn ($c) => ['column' => $c->c, 'type' => $c->d, 'nullable' => $c->n === 'YES'])->values()->all())
            ->all();
    }

    public function state(): ?object
    {
        if (! Schema::hasTable('workspace_timezone_state')) {
            return null;
        }

        return DB::table('workspace_timezone_state')->orderByDesc('id')->first();
    }

    public function migrated(): bool
    {
        $state = $this->state();

        return (bool) ($state?->migrated_at && ! $state->rolled_back_at);
    }

    /** Whether per-person zones are on for this database (cached briefly; cleared by migrate and rollback). */
    public function perUserActive(): bool
    {
        if (! config('workspace.timezone.per_user')) {
            return false;
        }

        return Cache::remember('workspace-tz-migrated:'.$this->database(), 300, fn () => rescue(fn () => $this->migrated(), false, false));
    }

    public function backupName(?string $name = null): string
    {
        return $name ?: substr($this->database(), 0, 50).'_tzbak';
    }

    public function backupExists(string $name): bool
    {
        return (bool) DB::selectOne('SELECT 1 AS ok FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$name]);
    }

    /** What migrate() would change, without changing anything. */
    public function plan(string $from): array
    {
        $offset = $this->offsetMinutes($from);
        $tables = [];
        foreach ($this->columns() as $table => $columns) {
            $rows = (int) DB::table($table)->count();
            $tables[$table] = ['rows' => $rows, 'columns' => collect($columns)->map(fn ($c) => $c['column'].($c['type'] === 'datetime' ? ' (datetime → timestamp)' : ''))->all()];
            foreach ($columns as $c) {
                if ($c['type'] === 'datetime') {
                    $out = DB::table($table)->whereNotNull($c['column'])->where(fn ($q) => $q->where($c['column'], '<', self::TS_MIN)->orWhere($c['column'], '>', self::TS_MAX))->count();
                    $tables[$table]['out_of_range'][$c['column']] = $out;
                }
            }
        }

        return [
            'database' => $this->database(),
            'from' => $from,
            'shift_minutes' => -$offset,
            'app_timezone' => config('app.timezone'),
            'session_time_zone' => DB::selectOne('SELECT @@session.time_zone AS tz')->tz,
            'zones_loaded' => $this->zonesLoaded(),
            'already_migrated' => $this->migrated(),
            'tables' => $tables,
        ];
    }

    /** A full copy of this database in another database on the same server. Returns row counts checked on both sides. */
    public function backup(string $name, bool $replace = false): array
    {
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $name)) {
            throw new RuntimeException('Backup database names may use letters, digits and underscores only.');
        }
        if ($this->backupExists($name)) {
            if (! $replace) {
                throw new RuntimeException("The backup database {$name} already exists. Pass --replace-backup to make a fresh one.");
            }
            DB::statement("DROP DATABASE `{$name}`");
        }
        $source = $this->database();
        DB::statement("CREATE DATABASE `{$name}`");
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        $counts = [];
        try {
            foreach (DB::select("SELECT TABLE_NAME t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$source]) as $row) {
                $columns = collect(DB::select("SELECT COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND EXTRA NOT LIKE '%GENERATED%' ORDER BY ORDINAL_POSITION", [$source, $row->t]))
                    ->map(fn ($c) => '`'.$c->c.'`')->implode(', ');
                DB::statement("CREATE TABLE `{$name}`.`{$row->t}` LIKE `{$source}`.`{$row->t}`");
                DB::statement("INSERT INTO `{$name}`.`{$row->t}` ({$columns}) SELECT {$columns} FROM `{$source}`.`{$row->t}`");
                $here = (int) DB::selectOne("SELECT COUNT(*) n FROM `{$source}`.`{$row->t}`")->n;
                $there = (int) DB::selectOne("SELECT COUNT(*) n FROM `{$name}`.`{$row->t}`")->n;
                if ($here !== $there) {
                    throw new RuntimeException("Backup of {$row->t} has {$there} rows, the table has {$here}.");
                }
                $counts[$row->t] = $here;
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $counts;
    }

    /**
     * Shift every stored time from $from to UTC. Needs the backup first, and the app already set to UTC.
     *
     * @return array<string, int> rows updated by table
     */
    public function migrate(string $from, string $backup): array
    {
        if ($this->migrated()) {
            throw new RuntimeException('This database is already on UTC. Nothing was changed.');
        }
        if (config('app.timezone') !== 'UTC') {
            throw new RuntimeException('Set APP_TIMEZONE=UTC before migrating, or new times would be written in the old zone.');
        }
        if (! $this->backupExists($backup)) {
            throw new RuntimeException("No backup database {$backup}. Run workspace:timezone backup first.");
        }
        $minutes = $this->offsetMinutes($from);
        $columns = $this->columns();
        DB::statement("SET time_zone = '+00:00'");

        foreach ($columns as $table => $cols) {
            foreach ($cols as $c) {
                if ($c['type'] !== 'datetime') {
                    continue;
                }
                $out = DB::table($table)->whereNotNull($c['column'])->where(fn ($q) => $q->where($c['column'], '<', self::TS_MIN)->orWhere($c['column'], '>', self::TS_MAX))->count();
                if ($out) {
                    throw new RuntimeException("{$table}.{$c['column']} has {$out} values a TIMESTAMP can't hold. Nothing was changed.");
                }
            }
        }

        $updated = [];
        DB::transaction(function () use ($columns, $minutes, &$updated) {
            foreach ($columns as $table => $cols) {
                // Every date-time column of a row in one statement, so ON UPDATE CURRENT_TIMESTAMP never fires.
                $sets = collect($cols)->map(fn ($c) => "`{$c['column']}` = CASE WHEN `{$c['column']}` >= '".self::TS_MIN."' THEN `{$c['column']}` - INTERVAL {$minutes} MINUTE ELSE `{$c['column']}` END")->implode(', ');
                $updated[$table] = DB::update("UPDATE `{$table}` SET {$sets}");
            }
        });

        foreach ($columns as $table => $cols) {
            foreach ($cols as $c) {
                if ($c['type'] === 'datetime') {
                    DB::statement("ALTER TABLE `{$table}` MODIFY `{$c['column']}` TIMESTAMP NULL DEFAULT NULL");
                }
            }
        }

        DB::table('workspace_timezone_state')->insert([
            'from_zone' => $from, 'backup_database' => $backup, 'migrated_at' => now(), 'report' => json_encode($updated), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::forget('workspace-tz-migrated:'.$this->database());

        return $updated;
    }

    /**
     * Put the backup's tables back. The converted tables are kept in "{database}_tzrolled", not deleted.
     *
     * @return array<int, string> tables restored
     */
    public function rollback(string $backup): array
    {
        if (! $this->backupExists($backup)) {
            throw new RuntimeException("No backup database {$backup} to roll back to.");
        }
        $source = $this->database();
        $aside = substr($source, 0, 50).'_tzrolled';
        if ($this->backupExists($aside)) {
            throw new RuntimeException("{$aside} already exists from an earlier rollback. Rename or remove it first.");
        }
        DB::statement("CREATE DATABASE `{$aside}`");
        $tables = collect(DB::select("SELECT TABLE_NAME t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [$backup]))->pluck('t')->all();
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $renames = [];
            foreach ($tables as $t) {
                if (DB::selectOne('SELECT 1 ok FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$source, $t])) {
                    $renames[] = "`{$source}`.`{$t}` TO `{$aside}`.`{$t}`";
                }
                $renames[] = "`{$backup}`.`{$t}` TO `{$source}`.`{$t}`";
            }
            // One RENAME is atomic: every table swaps, or none does.
            DB::statement('RENAME TABLE '.implode(', ', $renames));
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        Cache::forget('workspace-tz-migrated:'.$source);

        return $tables;
    }

    public function zonesLoaded(): bool
    {
        return rescue(fn () => DB::selectOne("SELECT CONVERT_TZ('2026-07-01 12:00:00', 'UTC', 'America/New_York') AS t")->t === '2026-07-01 08:00:00', false, false);
    }

    /**
     * Load the server's named time zones (mysql.time_zone*) from PHP's own zone database,
     * so CONVERT_TZ and SET time_zone = 'America/Chicago' work, daylight saving included.
     */
    public function loadZones(): int
    {
        $from = CarbonImmutable::parse('1970-01-01 00:00:00', 'UTC')->getTimestamp();
        $to = CarbonImmutable::parse('2038-01-19 00:00:00', 'UTC')->getTimestamp();
        $names = array_merge(DateTimeZone::listIdentifiers(), ['UTC']);
        $loaded = 0;
        Cache::forget('workspace-tz-zones:'.$this->database());
        DB::transaction(function () use ($names, $from, $to, &$loaded) {
            foreach (array_unique($names) as $name) {
                if (DB::table('mysql.time_zone_name')->where('Name', $name)->exists()) {
                    continue;
                }
                $id = DB::table('mysql.time_zone')->insertGetId(['Use_leap_seconds' => 'N'], 'Time_zone_id');
                DB::table('mysql.time_zone_name')->insert(['Name' => $name, 'Time_zone_id' => $id]);
                $transitions = (new DateTimeZone($name))->getTransitions($from, $to) ?: [];
                $types = [];
                $typeOf = function ($t) use (&$types) {
                    $key = $t['offset'].'|'.(int) $t['isdst'].'|'.$t['abbr'];
                    if (! isset($types[$key])) {
                        $types[$key] = ['Transition_type_id' => count($types), 'Offset' => $t['offset'], 'Is_DST' => (int) $t['isdst'], 'Abbreviation' => substr($t['abbr'], 0, 8)];
                    }

                    return $types[$key]['Transition_type_id'];
                };
                // The first entry is the state at 1970: MySQL uses type 0 before the first transition.
                $first = array_shift($transitions);
                $typeOf($first ?: ['offset' => 0, 'isdst' => false, 'abbr' => 'UTC']);
                $rows = [];
                foreach ($transitions as $t) {
                    $rows[] = ['Time_zone_id' => $id, 'Transition_time' => $t['ts'], 'Transition_type_id' => $typeOf($t)];
                }
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table('mysql.time_zone_transition')->insert($chunk);
                }
                DB::table('mysql.time_zone_transition_type')->insert(array_map(fn ($type) => $type + ['Time_zone_id' => $id], array_values($types)));
                $loaded++;
            }
        });

        return $loaded;
    }

    /** The zone a person sees: theirs, or the workspace default. */
    public function zoneFor(?int $userId): string
    {
        $zone = $userId ? rescue(fn () => DB::table('workspace_user_preferences')->where('user_id', $userId)->value('timezone'), null, false) : null;

        return $this->valid($zone) ? $zone : $this->defaultZone();
    }

    public function defaultZone(): string
    {
        $zone = config('workspace.timezone.default');

        return $this->valid($zone) ? $zone : self::DEFAULT_ZONE;
    }

    public function valid(?string $zone): bool
    {
        return is_string($zone) && in_array($zone, DateTimeZone::listIdentifiers(), true);
    }

    /** Show this request in $zone: PHP dates and the MySQL session both. */
    public function apply(string $zone): void
    {
        config(['app.timezone' => $zone]);
        date_default_timezone_set($zone);
        $loaded = Cache::remember('workspace-tz-zones:'.$this->database(), 3600, fn () => $this->zonesLoaded());
        $session = $loaded ? $zone : CarbonImmutable::now($zone)->format('P');
        foreach (array_keys(config('database.connections')) as $name) {
            if (config("database.connections.{$name}.driver") === 'mysql') {
                config(["database.connections.{$name}.timezone" => $session]);
            }
        }
        DB::statement('SET time_zone = ?', [$session]);
    }
}
