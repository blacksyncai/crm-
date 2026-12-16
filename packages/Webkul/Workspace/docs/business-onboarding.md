# Business and industry onboarding

Settings → Team invites teammates to the current CRM using the chosen role and data scope. Public Clerk sign-ups remain inactive with the no-permission Pending access role. They receive a restricted, one-hour setup session bound to the verified Clerk issuer, user and active session; it never logs them into the CRM. Approval changes require a fresh sign-in.

`/admin/workspace/onboarding` lets the current person save a business name, industry, custom industry, team size and inbound/outbound focus. It stores one private onboarding record per person using an existing table. It does not change company classifications or customer records. Full administrators can see submitted business/industry details in Team; other teammates cannot read the application.

Supported templates include General Sales, Real Estate, Mortgage, Business Brokers, Equipment Finance, Home Services, Insurance, Legal, Funeral Homes, Staffing and Other/custom. Industry selection previews suggested stages. An authorized administrator can open the existing pipeline editor with that template, review names, probabilities and outcomes, then explicitly create the pipeline. Suggested probabilities are editable defaults, not conversion metrics. Existing pipelines, contacts and history remain unchanged.

Invited users enter onboarding after accepting an invitation or on their first Clerk sign-in until they complete setup. Existing members can reopen it from Settings → Business & industry setup. Setup completion never grants permissions or activates an applicant.

## Current boundary

This release does not enable self-service isolated business provisioning. Approving a user in Team gives access to the current CRM under their assigned role/scope; it does not create a tenant. The separate client database foundation remains unenabled. Independent businesses must not be approved into the shared CRM as a substitute for private workspace provisioning.

Verification: `OnboardingTest`, `ClerkAuthTest`, invitation cases in `PlatformTest`, and `node tests/browser/onboarding.mjs`. Tests make no live invitations, provider calls or production writes.
