# Parallel dialing

Open **Pipeline → Parallel dialer**, or use its link in the phone panel. Select a pipeline and choose up to five or ten distinct phone numbers. **Select next available** skips numbers already attempted on this page and duplicate destinations. Starting a round is an explicit action; subsequent rounds require another click.

Select the caller ID and **This browser** or **Call my phone** in the phone panel first. Browser calling requires an online browser, microphone permission and access to Plivo's signaling service. The SDK refuses registration when `navigator.onLine` is false; the CRM reports that condition before requesting credentials. Call my phone rings the rep's saved number first and starts the lead legs only after the rep answers.

The provider's documented simultaneous `<Dial><Number>…</Number></Dial>` connects the first answer and terminates the competing legs. Voicemail can win; this feature does not claim human-answer detection. A signed `DialAction=connected` callback identifies the winning number. The owner's page polls the round and opens its company in the existing lead drawer. Embedded drawers reuse the parent phone rather than registering another SIP client.

All target IDs, company access, current user permissions, caller-ID ownership, open opportunity stages and do-not-contact suppressions are checked. Numbers are normalized and deduplicated. Targets and suppressions are checked again immediately before the provider receives dialing XML. Rounds belong to individual users. One unresolved round per user, immutable request keys, conditional provider submission and row locks prevent accidental retries. An unconfirmed provider request is not resubmitted. A failed stop remains locked until termination is confirmed; a late agent-ring callback after cancellation is hung up.

Call attempts are stored in existing communication records. The winning record receives actual provider call identifiers, duration, recording and transcript callbacks when recording is enabled, followed by the existing call-analysis job. Callback URLs are signed and expire after one day. Stopping a round cancels its agent leg; a canceled round cannot issue new lead-dial XML.

Verification:

- `vendor/bin/pest tests/Feature/Workspace/ParallelDialerTest.php`: provider requests mocked, signatures and access enforced, callback winner, suppression, deduplication, privacy, cancellation and uncertain provider responses covered.
- `node tests/browser/parallel-dialer.mjs`: local CRM, provider requests mocked; selection, one submission, winner drawer, parent phone reuse, stop and mobile layout.
- No live calls are placed by these checks. A live audio/answer test requires an explicitly chosen test number.

Provider reference: https://www.plivo.com/docs/voice/xml/dial — Simultaneous Dialing and Dial Callback URL Parameters.
