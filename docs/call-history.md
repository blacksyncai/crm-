# Calls on the lead file

Every call on a lead shows as one call card, whatever made it:

| Source | How it gets here | Recording |
|---|---|---|
| BlackSync AI | BlackSync logs each finished call through `POST /api/blacksync/v1/activities` (Settings → BlackSync AI token). | A link to the call on BlackSync.si; plays in the CRM when BlackSync sends `additional.recording_url`. |
| BlackSync AI, older calls | `BlacksyncCallHistory` looks up the lead's numbers through the connected BlackSync account (Settings → BlackSync voice platform) and stores what is missing. | Same as above. |
| CRM phone (Plivo) | The phone system records `workspace_communications`. | Plays in the CRM. |
| Logged by hand | The composer's Log call tab. | None. |

`Services/CallRecords` turns all of them into one shape; `leads/_call.blade.php` draws it.

## Why a BlackSync call can be missing

BlackSync only logs a call when the number is already in the CRM, unless "create contacts"
is turned on for the BlackSync CRM integration in BlackSync.si. Calls to numbers added later
are brought in by the history look-up:

* opening a lead queues it (at most every 6 hours per lead);
* `php artisan workspace:blacksync-calls` queues up to 150 leads, newest first, every 30 minutes;
* `php artisan workspace:blacksync-calls --organization=ID` looks up one lead now;
* the Check BlackSync button in the Calls tab does the same from the lead file.

History calls are stored with `external_id = blacksync-call-{id}`, the same key BlackSync uses,
so a call is never stored twice. Notes written in the CRM live in `additional.notes` and survive
BlackSync sending the call again.
