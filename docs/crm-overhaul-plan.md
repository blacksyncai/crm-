# CRM overhaul: audit and plan

Goal: 100 new users can sign up tonight and find no rough edges. Built for Zee, for realtors and wholesalers, and for any salesperson who joins.

Rules for every round: tests pass before deploy, every round ships live and is checked (sign-in, main pages, server logs), nothing is sent to anyone, no customer data is changed, and the time zone conversion waits for Zee's go.

## What the best CRMs get right

These notes come from product knowledge of the tools, not from a fresh look at their sites tonight.

| Product | What makes it feel great | What we take |
|---|---|---|
| Close | One inbox for calls, email and SMS. Every lead opens on a single timeline. Speed: keyboard first, nothing is more than one click away. Smart Views are saved filters that become call queues. | Timeline first. Saved views that turn into call lists. Fast pages. |
| Follow Up Boss | Speed-to-lead. New leads are routed straight to an agent (round robin, ponds, rules) and that agent is alerted. Action plans create tasks automatically. The rep's day is a simple "who to call now" list. | Lead routing and assignment rules. A clear "today" list. Auto-created follow-up tasks. |
| GoHighLevel | Everything in one place: pipelines, forms, calendars, automation and integrations. Sub-accounts let agencies switch between clients. Templates set up a whole account in one click. | Easy workspace switching. Industry templates. One integrations hub. |
| Wholesaling CRMs (REsimpli, InvestorFuse, Podio-based setups) | Property-first records, distress lists, an offer calculator (ARV, repairs, MAO), drip follow-ups, and a disposition flow to buyers. | Keep the existing Real Estate tools and make the core flow (list → skip trace → call → offer → contract) one straight line. |
| Pipedrive and Attio | Clean, quiet design. Pipeline boards you can read at a glance. Clear empty states that say what to do next. | Visual consistency and helpful empty states on every page. |

## Audit of BlackSync CRM (Dec 24, 2026)

Checked on live (crm.blacksync.ai) and in the code.

### First impression
- Sign-in page: it showed "Loading secure sign-in…", then a block of fine print, then the Clerk card popped in and pushed the layout down. Clerk's own "Sign in to CRM" title was shown. After sign-in the screen went blank with "Connecting your CRM account…". **Fixed in round 1.**
- Onboarding (new workspace): solid form with industry templates and a stage preview. It had no sense of progress, and the "Your focus" label was unclear. **Fixed in round 1.**
- The "Setting up your workspace" screen was a spinner and one sentence. **Fixed in round 1** with progress steps and a clear error state.

### Settings and integrations
- Integrations are spread across five places: BlackSync AI, API, Other CRMs, AI assistants, and Forms & bookings. A new user cannot find "connect my tools". → Round 2: one Integrations hub with a card per tool and its status.
- The "General" page shows internal details (the AI model name, "Background jobs") and shows them to everyone. → Round 2: keep the technical parts for admins, use plain language.
- The "Advanced" group holds nine items with jargon names ("Sync status", "Lead sources"). → Round 2: rename and regroup.
- Workspace switching only exists on the owner console. Someone who belongs to several workspaces has no switcher. → Round 2.

### Basics
- Leads takes about 6 seconds to load on live. Real Estate takes about 4.5 seconds. → Round 3: profile and speed up.
- Tasks: the board works and has points and a leaderboard. With one user, the leaderboard and an empty "In review" column add noise. → Round 3: a clean "Today / Upcoming / Overdue" view first.
- Lead routing: there are no assignment rules. New website and BlackSync leads land unassigned or with the owner. → Round 3: round robin or a default owner per source, with a notification to the assignee.
- Teammates and roles: invites and roles exist. Role names and what each one can see need to be clear on the Team page. → Round 3.

### Wholesale
- Distress lists, ARV and offer math, DataSkip (with free lookups first) and paused BlackSync campaigns all exist. → Round 4: walk the flow end to end and remove friction, such as dead ends and missing next steps.

## Rounds

1. **First impression** (shipped Dec 24): sign-in loading and progress, onboarding steps, workspace setup progress, this plan.
2. **Settings and integrations** (shipped Dec 24): Integrations hub, plain-language settings, admin-only technical panels. The workspace switcher is deferred: an email belongs to one workspace today, so it needs a membership model and a sign-in change first.
3. **Basics** (shipped Dec 24): cached company logos (Leads 6 s → 1.3 s on repeat visits), Tasks "Today" view, round-robin lead routing per source, Team and roles guide.
4. **Wholesale** (shipped Dec 24): no dead end when the tools are off (explainer plus switch); walked the flow end to end (distress filters → property → owner lookup, free first → analyze → save to CRM → deals board → cash buyers).

## Open items for Zee

- **Clerk is in Development mode.** Switch to a Clerk production instance (DNS records on blacksync.ai), then paste the production keys in Settings → Authentication. Test instances are capped on users and show a "Development mode" badge.
- **Time zone conversion** waits for Zee's go (see `docs/timezone-runbook.md`).
- **Workspace switcher** for people in several workspaces: needs a membership model.
- **Next ideas:** saved views that turn into call queues (Close), action plans that create follow-up tasks automatically (Follow Up Boss), a speed-to-lead alert to the assignee when a new lead lands.

After each round: tests, deploy, live check, report.
