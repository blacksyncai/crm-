# Gmail connection and reader recovery

Observed incident: the Gmail authorization callback returned 302 successfully, followed by a successful account-progress request. The subsequent Connect click and progress poll received Railway 502s at deployment handover (2026-12-22 16:51:35–36 UTC). The service recovered afterward. This was a transient release handover, not evidence that Google rejected the first authorization.

Successful mailbox authorization now returns directly to Inbox with the selected account and an explicit history-import status. OAuth state is bound to the user and business workspace, consumed once, and expires after ten minutes. Missing Gmail permissions, expired state and provider connection failures produce a recoverable message instead of an ambiguous error page. Calendar connections retain their separate destination.

Google/Microsoft OAuth application settings may fall back to the main workspace when a new business has no application configuration. Only the application client ID and secret are read; personal account tokens, mailbox contents, Plivo credentials and other provider settings are never inherited. Deployment variables remain authoritative.

The reader preserves sanitized rich HTML in its sandboxed email frame, with clickable links. Its plain-text fallback also supports explicit HTTP(S) and email links. Message scripts never execute. MIME parsing prefers the actual plain-text alternative, ignores attachment parts as bodies, and preserves rows, paragraphs and safe link destinations when converting HTML-only email. Lead-profile email readers use escaped link rendering too.

Older flattened Gmail messages are refreshed asynchronously when opened, with owner checks, a per-message lock and a bounded refresh interval. Existing text remains visible if the refresh cannot complete. The reader briefly polls for the refreshed text; it never waits on Google in the page request. This does not send email.

Deployment configuration retains the old release for 60 seconds of overlap and allows 30 seconds for draining. Existing /up readiness remains in place.

Validation: 23 focused PHP checks (134 assertions), URL-rendering JS tests, TypeScript, production asset build, and desktop/mobile browser assertions against local fixtures. A broader suite run recorded pre-existing notification configuration, role-fixture and rate-limit failures; the unchanged branch reproduced the notification/role failures. No live OAuth consent, live mailbox sending or live phone calls were performed.
