# Time zones: moving to UTC (runbook)

## Why

The CRM ran on `Asia/Kolkata`, Krayin's default `APP_TIMEZONE`. Every stored time is an
India wall-clock time, so "today", due dates and meeting times are about 10–13 hours off
for a US team.

## What "go" does

`php artisan workspace:timezone go` (run by `docker/railway/start.sh` when
`WORKSPACE_TIMEZONE_MIGRATE=go`), for the main database and then every self-serve
workspace database:

1. **Backup**: a full copy of the database into `{database}_tzbak` on the same MySQL
   server. Row counts are checked table by table, and the run stops on any mismatch.
2. **Zones**: loads named time zones (daylight saving included) into MySQL's
   `mysql.time_zone*` tables from PHP's zone database. MySQL images ship these empty.
3. **Migrate**: in one transaction, every TIMESTAMP and DATETIME value moves back 5h30m
   (India has no daylight saving, so one fixed amount is exact). Then the seven
   DATETIME columns become TIMESTAMP, so MySQL converts them per person too:
   - `activities.schedule_from` and `schedule_to`
   - `leads.closed_at`
   - `quotes.expired_at`
   - `attribute_values.datetime_value`
   - `imports.started_at` and `completed_at`

   It refuses to run unless `APP_TIMEZONE=UTC`, unless the backup exists, or if any
   DATETIME value falls outside 1970–2038. A row in `workspace_timezone_state` records
   the run, so a second "go" does nothing.

Afterwards each request sets PHP and the MySQL session to the person's own zone. MySQL
converts TIMESTAMP values both ways, so every screen, report, query and "today" follows
that person without changing any view. Queue workers and the scheduler run in UTC.

## Each person's zone

- Each browser reports its zone on the first page load (`Intl`), saved in
  `workspace_user_preferences`. This is already collecting before "go".
- A later change made on purpose (`manual: true`) is kept.
- Anyone not yet seen gets `WORKSPACE_DEFAULT_TIMEZONE`, default **America/New_York**:
  Eastern is the most common US business zone and covers about half the US population.
  It is only a fallback until that person's first page load.

## Tested

On a copy of the local database (114 tables, 642 activities):

- **Values:** every value moved exactly −5h30m; the DATETIME columns became TIMESTAMP;
  a second "go" was a no-op.
- **Reading and writing:** a task read in New York showed 23:30 EST for a 10:00 IST
  original. A task saved as 17:00 New York read back as 14:00 Los Angeles and was
  stored as 22:00 UTC. A fresh `created_at` was true UTC.
- **Zone rules:** New York in July → UTC−4, Los Angeles in January → UTC−8.
- **Pages:** all 22 main pages loaded without errors with a Chicago browser, and the
  Chicago zone was saved.
- **Rollback:** all 114 tables restored; `CHECKSUM TABLE` matched the original for every
  table.

Live data was never copied out of Railway (the database has no public endpoint); the
migration makes its own backup inside the Railway MySQL before changing anything.

## Go (morning)

In Railway → crm service → Variables, set all three at once (one redeploy):

```
APP_TIMEZONE=UTC
WORKSPACE_USER_TIMEZONES=1
WORKSPACE_TIMEZONE_MIGRATE=go
```

Optional: `WORKSPACE_DEFAULT_TIMEZONE=America/Chicago` (or another zone).

- **Logs:** the deploy logs show
  `Backed up N tables… Loaded N time zones… moved N rows… to UTC.` for the main database, then one
  line per client workspace (`slug: …moved N rows…` or `slug: … already on UTC`). Client workspaces
  run with `--all`, so paused or expired ones are converted too. "Loaded 0 time zones" means the
  MySQL server already had them.
- **Failure:** if the main database fails, `set -e` stops the deploy and the previous
  deployment keeps running. Nothing is half-done, because the data shift is one
  transaction.
- **Timing:** do it at a quiet time. Anything the old deployment writes during the
  minute or two of the switch is stored in India time and will read 5h30m off.

Leaving `WORKSPACE_TIMEZONE_MIGRATE=go` set is harmless: later deploys see the state
row and skip.

## Done on live

Ran on 2026-12-24 after a Railway volume backup (`eea09570-1c6c-403f-a01b-03d31a4bed96`) and the
in-database backup `railway_tzbak` (121 tables, 43,345 rows). Main database: 32,106 rows in 93 tables
moved to UTC.

## Check

- Open Tasks and the calendar: times should match your local clock.
- Jarvis "what needs my attention?": "Due 2 hours ago" and similar should be right.

## Rollback

Set all three at once:

```
APP_TIMEZONE=Asia/Kolkata
WORKSPACE_USER_TIMEZONES=0
WORKSPACE_TIMEZONE_MIGRATE=rollback
```

The tables from `{database}_tzbak` swap back in with one atomic `RENAME TABLE`. The
converted tables move to `{database}_tzrolled`; nothing is dropped. Anything written
between "go" and the rollback is only in `_tzrolled`, and can be copied back by hand if
needed. After the rollback deploy, remove `WORKSPACE_TIMEZONE_MIGRATE`.

## Clean up later

Once you're happy (a week or so), the `_tzbak` and `_tzrolled` databases can be dropped
in the Railway MySQL console. Nothing drops them automatically.
