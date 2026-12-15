# BlackSync CRM platform upgrade: architecture audit and execution plan

Audit date: 2026-12-14. Baseline: 634428ba on claude/practical-rubin-qkqyu2 (includes the existing mobile fix, Tasks/points/leaderboard, browser phone and persistent sessions).

## Reuse
- Laravel 12/Krayin Workspace extension; repository/Concord models, ACL routes and owner scopes. Existing install is one CRM workspace, not a shared multi-workspace SaaS: BlackSync customer connections require explicit account grants, not a claim of blanket tenant access.
- Companies are organizations, contacts are persons, opportunities are leads. Preserve their IDs and pivots. Tasks are activities type lunch plus workspace_task_states; reuse, including points.
- Shared Blade/React Corbel shell, existing lead iframe drawer, composer, pipeline filters, industry classification, timeline and saved views.
- Encrypted workspace_connections, existing CRM import links/runs, database queue, scheduler, notification preferences, MCP OAuth/PKCE and read/write scopes, Clerk server verification.
- Gmail/Microsoft OAuth and multi-account send/read exist. Missing Gmail history/thread storage, proper conversation operations and calendar support. Existing matcher arbitrarily picks first contact; fix ambiguity.
- WebsiteScanner already performs pinned public-IP fetches and bounded downloads; extend rather than use arbitrary URL downloads.
- Current voice_agent objects are local drafts. Human Plivo calling is separate, working functionality to retain; local AI agent creation must be deprecated in favor of BlackSync.si.

## Schema and service order
1. Add configurable acquisition-source taxonomy, immutable first-touch profile plus interaction history, qualification fields, stage history, finance metadata, audit ledger and durable integration event inbox. Backfill existing companies as Legacy CRM Import only with import-link evidence; otherwise Unknown. Never call migration time the acquisition date.
2. Add verified form/Cal.com ingestion, event dedup/retry/dead-letter records and task idempotency. A CRM-hosted server-to-server form adapter is supported; do not imply Web3Forms has a particular webhook plan enabled.
3. Add safe image assets/enrichment and manual controls, consistent avatars; pipeline quick actions and opportunity context within existing drawer.
4. Extend Gmail operations/history and unified inbox; add Calendar OAuth with separate consent and sync; provider errors stay visible. No email sends or calendar invitations in tests against real people.
5. Native BlackSync connections: verified per-account authentication and grants, read-through agents/campaigns/calls/usage and audited, confirmed enrollment/actions. Inspect authoritative backend before implementing HTTP endpoints.
6. Add customers, subscription/payment event projections and explainable health. Stripe remains authoritative; missing billing integration => unavailable metrics, not fabricated zero MRR. Preserve won opportunities.
7. Reuse task board for reviewed AI commitments, agenda and attention; extend workflows with persisted versions/runs, delayed retries and action allowlist. Sensitive outbound actions require explicit rule authorization.
8. Replace oversized gauge with attention center, date-consistent source/revenue reports, scope-safe search and MCP tools. Keep existing monochrome Corbel visual identity.

## Integration evidence / activation requirements
- Railway has Google OAuth app, Clerk, Mistral, Resend and Plivo variable names (values were not retrieved). Gmail/Calendar still need each user's consent and required scopes.
- Stripe secret/webhook secret and Cal.com webhook secret were not present in Railway variable names; support encrypted setup. Website form routing secrets must be configured per form.
- Connected BlackSync admin plugin resolves to Lions Gate Real Estate, a customer account, not the internal BlackSync sales account. Do not silently bind it to this CRM. Its real supported tool surface includes accounts, agents, campaigns, calls, meetings, phone numbers, suppression and usage. Plugin OAuth is not an API credential that can be exported to Railway.
- User confirmed the live backend is `blacksyncai/AICALLING`, production branch `claude/determined-fermat-t1fn4e`. Verified source at `a042da0`: FastAPI backend, OAuth dynamic registration + PKCE + pinned-account MCP at `/api/mcp`, outgoing SHA-256 signed webhooks. Public OAuth metadata agrees. Earlier main-branch Pounce files are not the production backend.
- API-contract blocker is resolved. Live activation still requires the account owner to choose the correct account in the CRM OAuth connection screen. Existing plugin authorization cannot be exported as an app credential. Native recent-call API is bounded at 100; verified webhooks extend history from activation onward, and the UI states that limitation.

## Migration risk and verification
Only additive migrations; foreign keys/indexes, unique external identities and transactional writes. No destructive merges, stage/probability overwrite, billing mutation or campaign start. Source migration is idempotent. Integration secrets encrypted; account IDs/grants checked server-side in workers and web routes. Queue payloads reference persisted encrypted event payloads. External content is data, never AI instructions. Suppression outranks scoring.

Test each phase: happy/failed/auth expired provider requests, duplicate deliveries/concurrent retry, ambiguous contacts, owner/account denial, unchanged source data, immutable original attribution, stage/financial calculations, mobile drawer and focus. Final: Pest suite, JS tests, TypeScript, Pint, skill validator and production build. Fixtures/mocked HTTP verify contracts but are not evidence of real provider activation; report those separately.

## Implementation checkpoint — December 14, 2026

Additive migrations `200001` through `200005` add immutable acquisition history, encrypted event inbox, financial estimates and stage history, private raster assets, pinned native connections and enrollments, customer/billing projections, and Gmail thread metadata. Existing activities, contact fields, imports, points, phone numbers and won opportunity records are preserved. Migration rollback is for development only; production roll-forward is preferred.

### Delivered in this checkpoint
- Sources and multi-source filters, qualification, scoped CSV export and bulk tags/assignment/pipeline actions. Unknown legacy acquisition dates remain unknown.
- Signed form/Cal.com event ingestion, durable deduplication, queued processing/retries/dead letters and shared lead/task attribution. Cal cancellations do not advance opportunities.
- Protected company logos with HTTPS/public-IP validation and encrypted durable image storage; no guessed contact portraits.
- Separate recurring/implementation/pilot estimates, stage history and pipeline quick actions.
- BlackSync.si account OAuth, read-only snapshots, calls/transcripts/deep links, signed business-event ingestion, explicit campaign start/pause confirmation. Preview and confirmed enrollment for up to 20 contacts into paused internal outbound campaigns checks DNC, identity collisions and prior activity; uncertain provider outcomes are never automatically resubmitted.
- Customer relationship records and read-only Stripe SDK integration, reconciliation and signed webhooks. Actual fixed subscription MRR and captured payments remain separate from opportunity estimates. Missing or stale billing data is unavailable. Variable/discounted pricing does not become fabricated MRR.
- Personal Gmail thread center with labels/read/archive, reply/reply-all/forward, provider drafts, signatures, attachment download, account isolation and reviewed AI task suggestions. Existing Microsoft sync/lead composer is retained. Sender matching is exact and ambiguous matches require review.
- Personal Google Calendar selection, incremental synchronization and cursor recovery, timezone-aware availability, confirmed booking/cancellation and Google Meet creation. Calendar access requests reuse the registered Google callback.
- Shared responsive shell retained; Customers, Intelligence, Calendar and Revenue are reachable. Suppressions apply before human Plivo calls/SMS and email sends.

### Verification
Full Pest suite after enrollment, suppression and worker-permission checks: **657 passed, 1,872 assertions**. Native enrollment/communication tests: **9 passed, 44 assertions**. Production build, TypeScript and JS tests pass. Existing desktop/tablet/mobile shared-design regression and the nine new integration-route screens pass at 390, 768 and 1440px. Provider tests use fake responses; no real customer email, booking, paid call, subscription change or campaign launch was performed.

### Activation and remaining scope
Owner consent is needed for each native, Gmail and Calendar account. Stripe restricted read-only key/webhook secret, per-form secret and Cal.com secret must be configured before those integrations show connected. Native webhook endpoint and required event names are displayed in-account.

This checkpoint is not the entire platform specification: advanced workflow execution/versioning, recurring task dependencies/templates, duplicate merge review, admin trial/account lifecycle sync, historical MRR movement snapshots, advanced analytics/attention scoring, richer logo discovery/contact-photo management, Microsoft advanced thread operations and outgoing mail attachments remain subsequent work. Gmail push notifications are also not yet delivered. No UI should imply those capabilities are activated.

## Second checkpoint — calendar, attention and AI access

- Added confirmed single-meeting edits with provider ETag preconditions, conflict checks that exclude the edited event, and provider attendee updates. Recurring and all-day event edits remain delegated to Google Calendar. No attendees, description or conference fields are replaced by the patch.
- Replaced the live oversized dashboard gauge with database-backed attention counts (personal overdue/due items, new website prospects, failed/expired personal connections) and a timezone-labelled personal agenda. Existing design, win-rate KPI and graphs remain.
- MCP read tools now expose scoped source counts, customers, pinned native snapshots and finance-permitted verified revenue, with acquisition context in lead details. No new external write action is exposed.
- Fixed legacy raw mail-grid access to apply the same mailbox-owner restriction as ORM reads; verified private company timelines remain private.
- Applied per-opportunity probability overrides to weighted pipeline totals, including valid 0% overrides, and preserved industry in saved pipeline filters.
- Replaced the legacy inbound polling command through the Workspace extension: webhook-based SendGrid mail and unconfigured IMAP are not polled; configured IMAP errors remain visible. Google/Microsoft account sync is unaffected.

First deployment verified: Railway deployment `7f746110-1ef1-4d71-8278-137f2cf16385` reached SUCCESS, no pending work, all five migrations DONE, `/up` returned 200. Pre-migration backup `90e9a184-ee41-411e-ab5e-60d62083102c` is available. The legacy poller failure was observed in live logs and addressed in this second checkpoint.

Second checkpoint validation: full Pest suite **666 passed (1,921 assertions)**; calendar edit/render contract checks **4 passed (17 assertions)**. TypeScript, JavaScript tests, production build, Blade cache and desktop/tablet/mobile browser checks pass. The repository skills validator still reports the pre-existing `.cursor/skills` symlink mismatch. Safe provider errors render actionable 422 recovery screens instead of generic 500s.

## Card and image repair

The pipeline action toolbar is now normal-flow content in a dedicated footer, with always-visible Call and Email actions, accessible labels, a separate fixed phone panel and repeated-call submission protection. Long titles cannot sit behind action icons. Meeting actions open the real calendar.

Image enrichment now runs automatically on its own queue/worker, on deployment and in bounded scheduled batches, and follows newly imported recorded websites. Declared organization logos/touch icons precede favicons; network requests retain public-IP pinning, redirect and size limits. Source-provided contact-photo URLs are accepted from supported imports and encrypted in queue payloads. No guessed person portraits or random cover images are assigned. Manual pictures are protected even during concurrent refreshes. Large files are normalized to 256px; a checksum prevents stale thumbnail caching, and visible avatars refresh as jobs finish. Contact photo upload is exposed in the contact list.

Verification: full suite **674 passed (1,952 assertions)** at the pre-resize checkpoint; expanded image checks **9 passed (28 assertions)** after normalization/upload validation. Desktop/mobile browser geometry checks prove card actions are below the title without hovering; phone/photo controls work without making a real call. Shared design, TypeScript, JavaScript, build and shell syntax checks pass.

Client-workspace architecture is separate work on `work/client-workspaces-foundation` (`16a02ae9`), not a claim of public multi-tenant readiness. User clarified every business must be able to sign up for its own private workspace, with explicit BlackSync oversight—not merely agency-managed client records. That still requires central identity/session routing, workspace switching, invitation mapping, job/file/cache and callback isolation before enabling signup.
