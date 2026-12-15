# Clerk authentication

Use the existing Clerk application. No application or Clerk users are created during installation.

Configure `CLERK_PUBLISHABLE_KEY` and `CLERK_SECRET_KEY` on the Railway CRM service, or save the same keys under **Settings → Sign-in & security**. Environment variables take precedence. Stored credentials are encrypted and secret keys are never rendered back to the browser. Development and production instances have separate users and keys.

The login screen exposes **Continue with Clerk** after both keys are configured. Clerk handles sign-in, sign-up, social providers, email verification and MFA according to its application settings. The CRM verifies the JWT signature against that instance's JWKS, expiry, issuer, authorized origin, and active provider session. The secret key is only used server-side. `APP_URL` must match the public CRM origin exactly.

A verified primary email links to an existing CRM member without changing that member's ID, role, ownership or scope. A new member needs a valid CRM invitation and receives only its assigned permissions. Uninvited sign-ups, unverified addresses and disabled members cannot access CRM data. Linked identity IDs are unique, and a different Clerk identity cannot silently replace an existing link.

Protected CRM pages revalidate Clerk sessions (cached for at most 30 seconds), and sign-out revokes the provider session and clears the CRM session. **Sign-in & MFA** opens Clerk's account security UI for signed-in members. Google/Microsoft mailbox connections remain separate.

The local password login stays available during migration. Existing CRM passwords are not automatically imported into Clerk. Bulk password/user migration must use the Clerk migration tooling, with a dry run against the selected instance before any import. Switching a linked development instance to production requires migration of its identity links as well.

Before making Clerk the only login, test with the actual application keys: an existing administrator, an invited restricted member, Google/Microsoft providers that are enabled in Clerk, MFA, logout, provider revocation and password recovery. The automated suite uses signed test tokens and mocked provider responses; it does not sign into a real Clerk account.


## Changing Clerk applications without replacing CRM accounts

1. Deploy the issuer-namespace migration **with the source application's keys still active**. It labels all existing identity links with that application's issuer, preserves their rows, and permits one link per CRM user per issuer. Verify the migration completed before changing keys.
2. Verify the destination publishable/secret keys belong to the same instance (its backend and frontend JWKS must match). Keep the existing CRM password login available.
3. Atomically set the destination `CLERK_PUBLISHABLE_KEY` and `CLERK_SECRET_KEY`, plus `CLERK_MIGRATION_FROM` (exact source HTTPS issuer), `CLERK_MIGRATION_TO` (exact destination HTTPS issuer) and `CLERK_MIGRATION_UNTIL` (an explicit ISO-8601 expiry).
4. Existing members sign in or sign up in the destination application with the **same verified primary email**. The CRM adds a destination identity link to the same CRM user; IDs, password hashes, roles, ownership and history are unchanged. The source identity link remains available for rollback. Disabled users, unverified emails, unrelated source applications and replacement identities in the same application are denied. New users still require invitations.
5. Old Clerk sessions require one fresh sign-in. Native CRM password sessions remain available. Destination Clerk passwords/social connections are managed by that application; source passwords are not copied or invented.
6. Once all members have linked, remove the three migration variables or let the window expire. Already-linked destination users continue signing in after expiry. Unmigrated members retain the native login and require an administrator to authorize any later transfer.

Switching keys back restores source-application authentication using the original links. Do not roll back the schema while multiple application links exist; its down migration refuses to delete them. Tests exercise the JWT/email/scope gates and do not create live Clerk users or send mail.


## Required Clerk session tasks

B2B applications may issue a pending session until the member chooses or creates an organization. Password reset and MFA can also be required tasks. The sign-in controller mounts Clerk's corresponding task component and sends completion back to the same CRM sign-in URL. It exchanges a token only when the session is active and has no outstanding task. Pending sessions are also rejected on the backend with `setup_required`; choosing an organization does not grant additional CRM permissions or change the existing member's workspace/data scope.

Run `node tests/browser/clerk-session-tasks.mjs` for the browser-controller regression. It uses a mocked provider, exercises organization/password/MFA completion and duplicate listener events, and makes no live provider changes.
