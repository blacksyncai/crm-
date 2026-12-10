# Clerk authentication

Use the existing Clerk application. No application or Clerk users are created during installation.

Configure `CLERK_PUBLISHABLE_KEY` and `CLERK_SECRET_KEY` on the Railway CRM service, or save the same keys under **Settings → Sign-in & security**. Environment variables take precedence. Stored credentials are encrypted and secret keys are never rendered back to the browser. Development and production instances have separate users and keys.

The login screen exposes **Continue with Clerk** after both keys are configured. Clerk handles sign-in, sign-up, social providers, email verification and MFA according to its application settings. The CRM verifies the JWT signature against that instance's JWKS, expiry, issuer, authorized origin, and active provider session. The secret key is only used server-side. `APP_URL` must match the public CRM origin exactly.

A verified primary email links to an existing CRM member without changing that member's ID, role, ownership or scope. A new member needs a valid CRM invitation and receives only its assigned permissions. Uninvited sign-ups, unverified addresses and disabled members cannot access CRM data. Linked identity IDs are unique, and a different Clerk identity cannot silently replace an existing link.

Protected CRM pages revalidate Clerk sessions (cached for at most 30 seconds), and sign-out revokes the provider session and clears the CRM session. **Sign-in & MFA** opens Clerk's account security UI for signed-in members. Google/Microsoft mailbox connections remain separate.

The local password login stays available during migration. Existing CRM passwords are not automatically imported into Clerk. Bulk password/user migration must use the Clerk migration tooling, with a dry run against the selected instance before any import. Switching a linked development instance to production requires migration of its identity links as well.

Before making Clerk the only login, test with the actual application keys: an existing administrator, an invited restricted member, Google/Microsoft providers that are enabled in Clerk, MFA, logout, provider revocation and password recovery. The automated suite uses signed test tokens and mocked provider responses; it does not sign into a real Clerk account.
