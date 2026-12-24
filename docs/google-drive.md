# Google Drive, Sheets, Docs and CSV sync

Settings → Google Drive (also in Settings → Integrations as "Google Drive and Sheets").

## What it does

1. **Connect:** an admin connects a Google account. The CRM asks Google for one permission, read-only Drive (`drive.readonly`). It never edits, moves or deletes files.
2. **Browse:** My Drive, "Shared with me", every shared drive the account belongs to, and search across all of them.
3. **Pick a list:**
   - A Google Sheet (and which tab).
   - A CSV, TSV or Excel (.xlsx) file.
   - The first table in a Google Doc.
   - A whole folder: every list in it syncs, including files added later, and columns are matched by name.
4. **Map columns:** the CRM guesses from the header row (Email, Phone, Company, First name…), and the admin can change any column. Columns that are not mapped are saved as a note on the lead (this can be turned off).
5. **Options:**
   - Which teammate owns the new leads.
   - How often the list is checked (15 minutes, hourly, every 6 hours, daily, or manual only).
   - Optionally, a deal in a pipeline stage for every new lead.
6. **Auto-sync:** `workspace:drive` runs every 5 minutes, in the main workspace and in every customer workspace, and queues each list that is due.
   - A file whose Drive version has not changed is skipped.
   - A row that has not changed since the last sync is skipped.
   - New rows become leads and contacts.
   - Changed rows update the contact they created: name, job title, extra emails or phones, and a note with the new details.

### No duplicates

- A row is the same person when its email or phone matches an existing contact, anywhere in the workspace.
- A company-only row matches by company name.
- Contacts owned by a teammate are never edited.
- Nothing is ever deleted. Stopping a list or disconnecting Google keeps everything already imported.

### Notifications

There is no "New lead" ping per row. The owner gets one "Google Drive sync finished: N created, M updated" notification, and one "sync failed" notification with the reason if a list stops working.

### Errors

- A turned-off API, missing permission, deleted file or rate limit is shown on the list in plain words.
- The list retries on its own; "Sync now" retries at once.

## Google Cloud setup (project 309576877740)

This is the project behind the CRM's Google sign-in. Its OAuth client is the one in `GOOGLE_CLIENT_ID`.

1. **Turn on two APIs.** Go to console.cloud.google.com, pick project 309576877740, then APIs & Services → Library.
   - Search "Google Drive API" and press Enable.
   - Search "Google Sheets API" and press Enable.
   - Google Docs are read through the Drive API, so the Docs API is not needed.
2. **Add the Drive scope.** Go to Google Auth Platform (or APIs & Services → OAuth consent screen) → Data access → Add or remove scopes.
   - Tick `.../auth/drive.readonly` ("See and download all your Google Drive files").
   - If it is not listed, paste `https://www.googleapis.com/auth/drive.readonly` under "Manually add scopes".
   - Press Update, then Save.
3. **Check the publishing status** in Google Auth Platform → Audience.
   - **If it says "Testing":** under Test users, add every Google account that will connect Drive (Zee's, and the Google account Nexlink will use).
     - Testing mode signs people out of Google every 7 days, which stops auto-sync until they reconnect. Step 4 avoids that.
   - **If it says "In production":** nothing to add. Until Google verifies the app, people see a "Google hasn't verified this app" screen and click Advanced → Go to crm.blacksync.ai. The app is capped at 100 users until verified.
4. **Recommended:** move to "In production" (Audience → Publish app). Connections then keep working without the weekly sign-out. The unverified warning screen stays until step 5.
5. **Before a public launch:** submit the app for verification (Google Auth Platform → Verification center).
   - `drive.readonly` is a "restricted" scope, like the Gmail scopes the CRM already uses.
   - Google asks for a privacy policy link, a short demo video of the Drive screens, a written reason for each scope, and a yearly third-party security assessment (CASA).
6. **Redirect URI:** nothing to do. Drive uses the same Google return address as Gmail and Calendar (`https://crm.blacksync.ai/admin/workspace/mailboxes/google/callback`), in every workspace.

## Code

- `Platform/GoogleDrive.php`: Drive and Sheets reads (browse, shared drives, tabs, rows from Sheets, CSV, Excel and Doc tables).
- `Platform/DriveSync.php`: column guessing, matching, create and update, row fingerprints, and errors.
- `Jobs/SyncDriveSource.php`: the queued job that syncs one list.
- `Console/DriveCommand.php` (`workspace:drive`): queues every list that is due.
- `Http/Controllers/Settings/GoogleDriveController.php` and `settings/google-drive.blade.php`: the settings page.
- Google sign-in reuses `MailboxController::connect` with `?drive=1`. Tokens are stored as `workspace_connections` rows of kind `drive`, and lists as `workspace_records` rows of kind `drive_source`. There is no migration.
- Tests: `tests/Feature/Workspace/GoogleDriveTest.php`.
