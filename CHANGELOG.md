# CHANGELOG for 2.2

This changelog consists of the bug & security fixes and new features being included in the releases listed below.

## **v2.2.9 (Upcoming)**

* #fix - Wholesale max offers no longer show $0 on cheap houses: the repair estimate is held under a share of the after-repair value (10% light, 25% medium, 40% heavy), so a $64k house in heavy condition gets a real number instead of repairs eating the whole offer. When the numbers still leave nothing, it says "No room at this %" instead of $0.

* #fix - A recap whose company name fits several leads is matched to the call booked in the 12 hours before it; calls logged before their contact existed get linked once a match turns up; note-taker plan and upgrade emails are no longer offered as calls.

* #feature - Meeting recaps from Fathom, Fireflies, Otter and other note-takers are logged as sales calls on their own every 15 minutes (in every workspace), with the notes and recording link, instead of waiting for someone to click "Log this call". Logs call records only: sends nothing and creates no leads.
* #fix - Recaps find their lead even when the note-taker names the company differently ("Lake Shore Lending" is LakeShore Lending), by a contact's email in the message, or by a contact named in the notes.
* #fix - Account and marketing mail from note-takers and booking tools (API key notices, privacy updates, upgrade nudges) no longer shows up as calls to log.

* #feature - Admin console (sidebar "Admin", owners only): each client account has its own page with team, pending invites, contacts, companies, deals, pipelines with stage counts, connected apps and recent activity, plus a search that finds a contact or company in every account. Read only; "Open to set it up" still steps inside.
* #fix - The Admin console is limited to the emails in `WORKSPACE_OWNER_EMAILS` (default hamza@blacksync.ai) instead of every full admin of the main workspace.

* #fix - Board columns show 20 cards each (the column's "more" link opens the rest), so the Opportunities page opens faster.
* #fix - The invite page no longer jumps into the name field when Google sign-in is offered, so phones don't open the keyboard over the Google button.

* #feature - A thin loading bar now shows along the top when a page takes a moment to open, and a submitted form's button locks with a spinner so it can't be sent twice.
* #feature - Real Estate Explore shows placeholder rows while properties load, instead of "0 in view".
* #fix - The Opportunities board loads its columns with a handful of queries instead of about eleven per stage, so big pipelines open faster.
* #fix - The invite and sign-in pages say "Continue with Google" instead of naming the sign-in vendor, and the invite page no longer mentions a migration.

* [feature] Search settings and workspace tools by category, with a collapsible settings menu on smaller screens and clearer empty states for custom records, workflows and tickets.
* [feature] Dashboard shortcuts, resumable workspace setup, a server-rendered sales summary and a single query for monthly pipeline totals.
* [feature] Free county land importer for Michigan counties outside Wayne. The Land tab reads a county's public ArcGIS parcel layer (owner, mailing address, acres, class, SEV and the parcel outline) for Lake, Ottawa and the West Michigan Shoreline layer (Muskegon, Mason, Newaygo, Oceana), labels vacant classes as Land with the same facts, markers, comps and letters as Wayne, and shows each county's terms. Counties whose terms need permission or say nothing import only after someone confirms they have it, and that confirmation is kept with the import record.
* [feature] County foreclosure or forfeiture lists: upload the treasurer's PDF or a CSV, and parcels are matched to the county layer by parcel number, marked tax delinquent with the amount owed, and marked inherited when an owner is listed as an estate. Two-column printed notices and site addresses are read. Counties with no layer can upload a parcel CSV instead.
* [fix] Vacant lots with only a street name, and separate parcels that share one site address, are no longer merged into one property on import. Land comps for parcels with no street address search the town or county.
* [feature] Land deals next to houses on the wholesaling side. Vacant county classes (102, 202, 302, 402, 502) are now Land with their use (agricultural, commercial, industrial, residential, timber) instead of showing as houses. A new Land tab brings a city's vacant lots in from the free Wayne County roll (narrow by ZIP, acres, out-of-state or company owner) with acres, frontage, land value, SEV, owner state and map points from the free Census batch geocoder.
* [feature] Explore has a Houses/Land switch with land filters (acres, land use, max $/acre, out-of-state, tax delinquent, inherited, company owner, no mortgage holder where a list says so) and four one-tap lists: Vacant land, Out-of-state land owners, Delinquent land, Inherited land. New motivation markers: Out-of-state owner and Inherited.
* [feature] Land pricing: sold land nearby from Realtor.com in the lot's acreage band gives the median $/acre and market value, with twice the assessed value as the floor; the opening offer defaults to 25% and can be changed. Portfolio sales count once, sales outside the state or radius are dropped, and comps far above the county value (often lots sold with a new house) fall back to the county figure with a warning.
* [feature] A lot goes onto the Wholesaling pipeline as a company, the owner of record as contact, and a deal tagged land valued at the offer. Blind-offer letter CSV for any saved list (owner, mailing address, lot, market value, offer). Find land buyers in a ZIP from the county roll, and the owners next door to each lot. Nothing is mailed, called or bought.
* [feature] Vacant parcels on the Wayne 2027 forfeited list are labeled land (with inherited and delinquent markers and a land tag on their deal) when imported, or with one button on the Land tab for ones already in.
* [fix] Large Wayne County roll files (Detroit is over 250 MB) are unpacked to disk instead of into memory.
* [feature] Swarm leads go straight onto a pipeline: "+ Pipeline" on each listing card, or "Add to" any pipeline (Wholesaling first) from the property sheet. The deal gets the max offer as its value, a company named for the address and an owner contact to fill in; a property already on a pipeline keeps its one deal.
* [feature] Real estate deals show the house photo on top of their pipeline card and on the Wholesale deals page.
* [feature] Connect apps through Nango in Settings → Integrations, with separate authorization and sync controls for each workspace.

* [fix] Signing in no longer fails with "400 Bad Request: Size of a request header field exceeds server limit" when the browser holds sign-in cookies from both the old and new login setups; the server now accepts larger cookie headers.
* [feature] Intelligent Lists adds daily queues, grouped rules, shared definitions and reviewed dialer and campaign handoffs.
* [fix] MCP call logs advance last contact only for confirmed conversation outcomes.

* [feature] Calendar & booking settings page: connect Google Calendar, Cal.com or Calendly with real app logos and numbered, paste-and-go steps. Calendly bookings come in as leads and meetings like Cal.com ones, and cancellations close the meeting.
* [feature] "Book a meeting" on every lead: pick the contact, the calendar app and the meeting type, then a day and time. Cal.com books it straight from the CRM (Cal.com sends the invite); Calendly opens your booking page with their name and email filled in.
* [feature] Integrations page shows each app's real logo, with separate Google Calendar, Cal.com, Calendly, Texting and Payments cards.
* [feature] Inbox has bold Email, Calls, Texts and Missed tabs across the top, with unread and today counts.
* [fix] The floating Jarvis bar steps aside while a popup window is open, so it can't cover the popup's buttons on phones.
* [feature] Switch pipelines from Opportunities, save Intelligent Lists with profile filters, and review a guided workspace setup with Jarvis.

* [feature] Browse synced meetings in Month view and select a date to open its daily schedule.
* [feature] Move a deal to any stage of any pipeline from the lead's page ("Move to" under each deal). Stage history, audit, follow-up triggers and move rules all run as for a board move.
* [fix] Follow-ups can't be turned on while their text steps have no texting connected, or their email steps no mailbox; the page says what to connect instead of every lead silently stopping at the first step.
* [fix] New workspaces: the stock "Default Pipeline" is removed when the workspace gets its own industry pipeline (only if it has no deals), and an empty pipeline shows its open stages with an "Add your first deal" prompt instead of folding every stage into a bar.
* [fix] Toasts sit above the Jarvis button and the phone's bottom bar instead of under them; the Follow-ups editor has an "All follow-ups" link back to the list on phones.
* [improvement] Tasks, ClickUp-style: the task window is now a two-column task page (big title, Status / Assignee / Due date / Priority / Client / Board / Points fields, description and checklist on the left; an Activity panel on the right with the change history and comments). Status can be changed from the task, and the list has a Status column with colored pills that open a Move to menu, plus an Add task row at the bottom of Today, Tomorrow and No due date.
* [improvement] Tasks Today view redesigned as a clean table: one panel per group (Overdue, Today, Tomorrow, This week, Later, No due date) with collapsible headers, columns for name, client, due, owner and priority, a round check to finish a task, plain due dates (red only when late) instead of pills, and long groups trimmed to 8 rows with Show more.
* [feature] Tasks: each task now holds a checklist (progress bar, and a 2/5 chip on the card) and a comment thread. Commenting on someone else's task notifies them (a new "Someone comments on a task of mine" notification setting). Deleting a task removes its checklist and comments.
* [feature] Payments (Settings, Payments): one page to connect how a workspace gets paid. Stripe (restricted read key, with step-by-step setup and its webhook URL), Square (new: access token, live or sandbox; customers and the last 90 days of payments sync, then hourly), or something else (record PayPal, QuickBooks, bank or cash payments on the customer). Payments match customers by email and show on each customer and in Revenue, with the last 30 days collected per account, a review list for customers that didn't match, and disconnect that keeps synced history. Read-only: nothing can charge or refund.
* [fix] New workspaces start with only their own industry instead of BlackSync's prospecting industries (Business Brokers, Funeral Homes and so on). Existing workspaces are unchanged.
* [feature] Follow-ups (sidebar, Follow-ups): build a sequence of timed texts, emails and reminder tasks once, with merge fields, then start it from a lead's card or automatically when a deal lands in a chosen stage. New follow-ups start as drafts and send nothing until turned on. Each lead's run stops on its own when they reply by text or email, opt out, or the deal is won or lost; texts and emails only go out 8am to 8pm; do-not-contact numbers and addresses are never contacted, and a step whose delivery is unconfirmed stops the run instead of retrying. Texts send from the workspace's Twilio number and emails from the owner's connected mailbox. Leads show their follow-ups (step, next send, stop) on their card.
* [fix] The hourly A2P status check now runs for every client workspace, not only BlackSync's own.
* [feature] Pipeline move rules (Settings, Pipelines & stages, Move rules): when a deal lands in a stage, move it to a chosen stage in another pipeline, for example AI agents, Appointment booked to SMB sales, Discovery call. Works for deals moved by hand, by integrations or created straight into the stage. Rules act only from the moment they are saved, can be paused, refuse loops, and record each move in the stage history and audit log.
* [feature] Texting with your own Twilio account (Settings, Texting (SMS)). Paste your Account SID and Auth Token (checked with Twilio before saving, stored encrypted), pick a text-capable number, and texts from a lead go out through your account, billed by Twilio directly. Replies land on the lead in Conversations, delivery results show plain reasons ("not yet registered for A2P"), and STOP or START replies update the do-not-contact list. Calls stay on the current provider.
* [feature] A2P 10DLC registration wizard: business, representative, campaign and review steps, prefilled from your setup, with a "Draft it for me" campaign description, opt-in wording and samples. It checks the usual rejection reasons before anything is filed (EIN format, missing STOP wording, link shorteners, missing privacy or terms links, an unreachable website, a privacy policy that never mentions texts). Submitting files the business profile, brand, messaging service and campaign on your own Twilio account after you confirm Twilio's fees, and resumes from the failed step without duplicates. A tracker checks Twilio hourly, files the campaign as soon as the brand is approved, and switches sending to the registered service once approved.
* [feature] Missed-call text-back (Settings, Texting): when nobody picks up an inbound call, the caller gets one text from your Twilio number. Off until you switch it on, at most once every 12 hours per caller, never to do-not-contact numbers or your team's phones, and the text must keep the STOP line.
* [feature] Saved texts: save texts you reuse in Settings, Texting. They show as one-tap chips in every lead's Text box, filled with that lead's first name, company, your name and business (fields we don't have are left out, never guessed). The Text box also counts characters and how many texts the carrier will bill.
* [fix] Swarm uses BlackSync orange instead of green; money in your favour (a positive spread) stays green.
* [feature] Wholesaling: new Swarm screen (Real Estate, Swarm tab, wholesale workspaces only). Type a city or ZIP, pick On or Off market and 10 to 250 listings, and deals stream in from free Realtor.com data, each with photos, an ARV, a rough repair cost, a max offer at 70% of ARV minus repairs, the spread against the asking price and motivation signs from the listing ("handyman", "bring offers", 90+ days, expired). Land and lots are left out. Nothing is saved until you press Save.
* [feature] Swarm property sheet: photo gallery, big ARV, an offer slider (50 to 90% of ARV) with the math spelled out, light, medium or heavy repairs, an AI repair list from the listing photos (with its confidence and a reminder to check in person), and free sold comps from the last 6 months with photos, distance and $/sqft on a map. Tap a comp to keep or drop it and the ARV follows the median $/sqft. Save puts the property on the Explore map and opens it in the deal analyzer.
* [fix] Jarvis on screen can no longer save anything you did not allow. While he drives the screen, the page holds every request that could change data (form submits, JavaScript saves, autosaves, inline edits, toggles) unless that step was allowed, and the held step comes back to you as an Allow. Your own clicks keep working, but never while he is acting. He also no longer opens pages that act when opened (sign out, OAuth callbacks, imports, downloads, marking notifications read). New tests fail the build if a page gains a data-changing control or a GET route gains a side effect that slips past these gates.
* [fix] Deals show idle time as whole days ("83 Days"), not "83.625999765382 Days".
* [fix] Jarvis on screen finds a task by its title, and refuses to propose completing a task other than the one you named. After you allow a change he confirms it in one line and stops, instead of checking or proposing it again.
* [feature] Jarvis on screen opens a list of records one after another without stopping to think between them, so "find the 5 best and open each" takes seconds, not a minute.
* [feature] The sidebar's Leads item is now Opportunities, and lists every pipeline (with its open deal count) underneath, so one click opens any board. Double-click Opportunities, or use its arrow, to show or hide the list.
* [fix] The pipeline board starts much higher: the big title is gone, and the views, totals and actions share one slim row, with the filters and fold buttons on the next, so each stage shows more cards.
* [fix] Jarvis's small bar now speaks on phones without opening the full panel: the first tap unlocks sound for it.
* [feature] Hands-free is now the default for Jarvis voice, in the bar and the panel: after each spoken answer he listens again, until you say "that's all", tap the mic or stay quiet. Tap-to-talk is one switch away in the help sheet.
* [feature] Jarvis's cursor glides to the menu link and taps it before each page he opens, and stays on screen a moment after he answers.
* [fix] Brief me in a wholesale workspace says how many leads nobody has contacted yet and when the next deadline is, even when no deadline is close.
* [feature] "How to use Jarvis": press the ? button in his bar, or ask "help", for what to say, Brief me, Allow, Don't and Undo, Stop and the mic. It is also listed in the keyboard shortcuts.
* [fix] Jarvis on screen: buttons that keep a change (Save, Create, Add, Update, Done, Complete, Move, Assign and the like) now wait for Allow even when they save with JavaScript outside a form, as do dropdowns outside a form, which can save the moment they change. After you say no to a change he stops and says he left it, instead of proposing it again or doing it by hand.
* [feature] Jarvis on screen is faster: he runs on a fast model that does not reason at length (`JARVIS_PILOT_MODEL`, default mistral-medium-latest), several lookups go out in one turn, and each step streams to the bar as it happens ("Checked tasks", "Ranked the wholesale leads") before the answer. The answer opens with a one-line headline, then the detail and links, and shows how long it took.
* [feature] Jarvis on screen talks: tap or hold the mic to speak a goal (it sends when you let go, tap again or pause). In the main workspace he says the short headline in the Draco voice while the full answer and links stay on screen. Pressing the mic, or talking over him after a spoken goal, stops him speaking; a stop button shows while he talks.
* [feature] Jarvis on screen can make five changes, each behind Allow: add a note, create a task on a chosen board, complete a task, move a deal to another stage, and set a follow-up. Before Allow he shows exactly what changes (from and to). Changes go through the MCP tools, so each is in the AI activity log, and an Undo button puts it back. He never sends emails or texts, calls, imports or deletes.
* [feature] Brief me (a button in the Jarvis bar, or ask for it): today's plan in one answer, ranked, with links. It covers wholesale redemption deadlines, emails waiting on a reply, overdue tasks by board, tasks due today and deals gone quiet (the new daily_plan lookup).
* [fix] Jarvis answers no longer come back empty on long questions: the model now has room to answer after it thinks (agent_max_tokens, default 4000; 6000 on screen), long or cut-off answers are read, a lookup asked twice in one step is answered from the first, and stage moves come from the stage history.
* [feature] Jarvis on screen digs: each step he can look things up directly with the same read-only tools as the chat (deals, leads, tasks, task boards, recent activity, reports, email history, deals that moved stage, ranked wholesale leads) and only drives the screen to show you or to act. Answers come with links to the records. The step count shows in the bar; after 40 steps he pauses and asks before carrying on, and he retries a failed request and tries another way when a click or page fails. New lookups: stage_changes, wholesale_leads, task_boards, recent_emails, and a board filter on list_tasks. A third identical click in a row is refused and he answers or tries another way.
* [feature] Jarvis on screen: a small bar at the top of every CRM page that can be dragged anywhere. Type or speak a goal and Jarvis does it in front of you with his own cursor: he opens pages, clicks, types and picks options one step at a time, with a caption of what he is doing and a Stop button (or Esc). He reads each page as a numbered list of its controls. A rule set outside the model checks every step: anything that could send, delete, spend, call, invite or save waits for an "Allow once"; passwords, file uploads, other sites, signing out and switching workspaces are refused. The chat stays one click away.
* [feature] Wholesale command center at the top of Real Estate > Wholesale: the next redemption deadline, open leads and how many are not contacted yet, county value in the pipeline, leads needing a phone or a title check, a ranked "Call these first" list with the reasons for each rank, tasks due today, deadline buckets and the pipeline by stage.
* [feature] Wholesaling property workspace on the lead page: house facts, county market value, assessed and taxable value, owner of record, estate and heirs, the tax redemption countdown, an offer worksheet and an heir call script, with every value's source and empty fields where public records have nothing. New `workspace:import-estate-list` imports a county tax-forfeiture estate list into the Wholesaling pipeline, filled from the free Wayne County assessment roll; `workspace:tenants run --only=<slug>` runs a command in one workspace.
* [fix] Sign-in right after sign-up no longer fails with "could not verify this sign-in": Clerk tokens get 60 seconds of clock tolerance (expiry is still strict), and the sign-in page retries once with a fresh token while Clerk activates a new session, and reloads on an expired page token.
* [fix] Test suite is green: tests now run on the in-memory cache (`CACHE_DRIVER`, which the app reads, was unset, so rate-limit counts leaked between tests and runs), mail-count assertions read the table instead of the per-mailbox scoped model, and the Gmail-attach and notification tests no longer depend on rows left by earlier runs. No application behaviour changed.
* [feature] Jarvis speaks with a Deepgram Aura-2 voice (Draco, a warm British baritone; set `DEEPGRAM_VOICE` to change it) in the main workspace, falling back to Cartesia, then the browser voice. Client workspaces never use the Deepgram key.
* [feature] Urgent tasks and tasks on the Admin work board send their assignee a CRM notification when created, made urgent, moved onto the board or reassigned, even when the assignee created the task (for example through the AI tools). The notification setting "A task of mine is urgent or on the Admin work board" mutes it. `workspace:notify-flagged-tasks` alerts existing tasks once.
* [fix] The legacy deals board (`/admin/leads`) no longer renders blank: the workspace layout now carries the language tag the price formatter reads.
* [fix] Dashboard "Today's agenda" shows a readable date ("Thursday, Dec 24") and 12-hour times instead of "2026-12-24 · Asia/Amman" and "14:30".
* [feature] "Hot BlackSync fit" alerts arrive as one daily digest per owner (8:00 UTC) listing the new hot companies, instead of one alert each. The existing notification setting still mutes it.
* [feature] `workspace:tidy-names` gives contacts named only by a phone number, and companies with import placeholder names such as "Close lead 1tdKMhoZ", a real name from information already on the record (a name in the email address, the contact's name, the website or a business email domain). Records without good information are left alone. Every old name is kept in `workspace_name_changes`, and `workspace:tidy-names undo --batch=` puts a batch back. `workspace:tidy-names deals --batch=` matches deal titles to a batch's renamed companies (preview first, `--apply` to change, same undo). On Railway, set `WORKSPACE_TIDY_NAMES=preview` or `apply` for one deploy.
* [fix] Polish pass, round 2. Settings: page descriptions sit under the title instead of squeezed beside it, Integrations no longer looks selected on every page, Email & calling opens with its title and two clear links (Calendar, BlackSync voice agents), phone numbers read "+1 (737) 365-7688 · Texas, United States", team counts are neutral instead of red alerts, a status pill on Integrations no longer cuts off, and developer wording on General and Sign-in & security is plain. Dialer: two clear start cards with icons and a plain tip.
* [fix] A BlackSync account you disconnect stays disconnected even if a sync was running at that moment, and it leaves the BlackSync list. Real Estate only uses an enabled, signed-in BlackSync account.
* [fix] Polish pass. Lead page: the bare "Company image" file picker is gone (click the avatar to change the logo, which now shows on the page), "Source & qualification" is a tidy card with an Edit sheet, empty ticket, custom record and estimate cards are hidden, call headers no longer squash, "unknown" details and "503 Service Unavailable" errors read as plain words. Contacts: the avatar changes the photo instead of a "Photo" label. Activities: no more machine headers, raw links or "hung_up", with a Recording button instead. BlackSync, Revenue, records pages and Customers get clear labels, friendly times and real empty states.
* [fix] A last-sync time in the future (written in India time by the old server during the time zone switch) no longer pauses calendar, CRM, billing, Cal.com or stuck Gmail syncs for hours: it counts as stale and syncs again.
* [fix] Calendar showed raw template code instead of each meeting's time. The page is rebuilt: agenda, day and week views, meeting cards with local time, length, guests, Join and a menu for edit or cancel, one connection line ("Synced 4 minutes ago"), and New meeting, Edit and Cancel in sheets.
* [feature] Phones: pages scroll as one page instead of inside a box, buttons and inputs are thumb sized, inputs use 16px so iPhone does not zoom, tables turn into cards, modals open as bottom sheets, task board tabs scroll sideways.
* [fix] `workspace:tenants run` prints each workspace's command output and exit code in the logs, and takes `--all` to include paused or expired workspaces; the time zone steps in the Railway start script use it.
* [feature] Tasks added from a lead's Task tab now have a Board picker (Client work by default), the inbox follow-up form has one too (Sales and follow-up by default), and "Remind me" reminders land on Sales and follow-up. Any board can be picked, or General.
* [feature] CRM MCP: new list_task_boards, create_task_board, update_task_board, delete_task_board and move_task tools; create_task, update_task and list_tasks take a board (by id or name) and column, tasks show their board and column, and schedule_follow_up uses the Sales and follow-up board. New read-only list_integrations (the Integrations hub, plus whether wholesaling is on), list_drive_syncs and get_lead_routing tools; get_crm_schema lists task boards.
* [feature] Task boards: Tasks now has a row of boards, each with its own columns. Every workspace starts with Client work, Sales and follow-up, and Admin work, shown as large tabs at the top of Tasks on both the Today and Board views; anyone who can edit tasks can add more, rename them, change, reorder or remove columns and pick which column means done. Existing tasks stay on the General board with To do, In progress, In review and Done. Deleting a board moves its tasks back to General. Points, the leaderboard and the Today view work across every board.
* [feature] Google Drive: connect a Google account in Settings → Google Drive, browse My Drive, shared drives and "Shared with me", and sync a Google Sheet, CSV, Excel file, Google Doc table or a whole folder into leads and contacts. Columns are matched for you and can be changed; new rows come in on a schedule, changed rows update, and nobody is added twice. Shows in the Integrations hub with live status.
* [fix] A call or text from the team's own phones (the CRM's numbers, the forwarding number, each person's caller ID and "My phone") no longer sends a "New lead" alert.
* [fix] Wholesale pages no longer end in a 404 when the wholesaling tools are off: they explain the four steps (find sellers, reach them, make the offer, sell the contract) and offer a "Turn on wholesaling" button to admins, which lands straight on the Wholesale deals board.
* [fix] File pickers (such as the cash buyer import) match the rest of the app instead of showing the browser's plain button.
* [feature] Tasks open on a Today view: open tasks grouped into Overdue, Today, Tomorrow, Later this week, Later and No due date, with counts on top and one-tap Done. The Board is one click away and the choice is remembered.
* [feature] Lead routing: a website form or booking source can hand new leads to chosen teammates in turn (round robin). Returning contacts stay with whoever already has them, and the follow-up task and reminder go to the person who got the lead.
* [fix] Company logos load once and stay cached (versioned URLs are kept by the browser, repeat requests answer "not modified"), so the Leads board stops waiting on dozens of logo requests.
* [fix] Team page: a short "What can each person see and do?" guide, no red 0 on empty invitations, and email notes without server setting names.
* [feature] Settings → Integrations: one page with every tool you can plug in (BlackSync AI, Gmail or Outlook, Calendar, phone numbers, website forms, other CRMs, Zapier and other apps, ChatGPT and Claude, property data), each with its live status and one button to set it up or manage it. It sits at the top of the settings menu; technical tools are shown to admins only.
* [fix] Settings speak plainly: the General page is titled General, no longer shows the AI model name, and shows the background queue only to BlackSync staff. Advanced items are renamed (Import from another CRM, Sync health, Lead source tracking).
* [feature] Sign-in feels finished: a card-shaped placeholder holds the place while secure sign-in loads (no text flash or layout jump), the heading matches the mode (Welcome back / Create your account), and after sign-in a short progress list shows until the dashboard opens. Errors explain what happened and offer a password sign-in.
* [feature] New-workspace setup shows where you are (Account → Your business → Workspace) and the "Setting up" screen shows real progress steps and a clear message if something goes wrong.
* [docs] `docs/crm-overhaul-plan.md`: audit of the CRM against the best sales and real estate CRMs, with the round-by-round plan.
* [feature] Call recordings: the playback link blacksync.si sends with each call is stored (under any common key) and plays on the call card through the CRM, which fetches a fresh signed link when the stored one has expired. Older BlackSync calls get their recording link filled in every ten minutes (`workspace:blacksync-recordings`).
* [feature] "Remind me" on the lead header and on call cards: one tap for in 1 hour, 3 hours, tomorrow 9 AM, 3 days, next week or a picked time, with an optional note. It creates a follow-up task, and the usual notification arrives 15 minutes before.
* [feature] "About this lead" fills itself after a call, from the lead's recent calls and company website, and with a "Fill from calls & website" button. Only empty fields are filled; anything a person typed is kept.
* [fix] Adding a task from a lead: the Tasks card now sits at the top with an "Add task" button, and saving says what was added and when it's due, instead of only "Activity saved."
* [feature] Settings → API is split into three sections: Connect BlackSync (app token), Zapier and other apps (REST keys with the full reference), and AI tools (ChatGPT and Claude through MCP).
* [feature] Inbox: a Focused tab hides newsletters, receipts and automatic alerts, and keyboard shortcuts work (j/k to move, e to archive, u for read or unread, / to search).
* [fix] BlackSync's own owner shows as Hamza Basal instead of the installer's placeholder "Example Admin".
* [fix] Login no longer fails with a server error after a deploy: a startup job ran as root and left cache folders the web server could not write to. It now runs as the web user, and storage ownership is fixed again before the server starts.
* [feature] Settings → API: one visible page for the CRM's API. It creates, names, shows once, copies and revokes REST API keys (read or read+write, one year) and BlackSync app tokens. It shows the base URLs (REST /api/v1, BlackSync app /api/blacksync/v1, MCP /mcp), every endpoint with curl examples, and a "Connect blacksync.si" section with the token steps. Jarvis knows the page and opens it when asked about the API.
* [fix] Jarvis voice on iPhone: the level meter's audio context is now made and resumed on the tap (Safari kept it paused, so it read silence and threw the recording away after 8 s); a flat meter switches to tap-to-stop, quiet speech isn't discarded (after 10 s it is still sent), lower thresholds for iPhone mic levels, and "I heard you but couldn't make out the words" instead of silently giving up. Transcription replies say which engine did it (engine / X-Transcriber), and a Deepgram answer is final.
* [feature] Workspace colour palette (Mono, Pastel, Ocean, Sage) is set by an admin for the whole workspace and saved on the server; everyone in it, invited people included, sees that palette and can't change it. Light or dark stays each person's own.
* [feature] Owner console invites: each workspace has "Invite", which makes a join link (admin or team member) to copy and send yourself; emailing it is an opt-in box. Someone who already has access gets the sign-in link.
* [fix] Home's greeting in a client workspace names the workspace ("Here's how Blackridge Property Group is doing") instead of the signed-in user's first name.
* [feature] Jarvis for new accounts: a welcome that offers to set the account up instead of reporting an empty CRM; it offers a CSV import (it can open the import page), adding leads by voice, and building the pipeline from how they describe their deals, as a "Create a pipeline" card to Confirm (admins only, stages one per line, optional main pipeline).
* [feature] Jarvis listening: with Deepgram set, every browser records and transcribes with Deepgram nova-3 (not only iPhone), with your lead and pipeline names as keyterms, and end of speech judged against the room's own noise so short thinking pauses don't cut you off (60 s limit).
* [feature] Jarvis does every part of a multi-part spoken request in one answer (up to 12 steps and 15 cards, with Confirm all).
* [feature] Owner console (crm.blacksync.ai/owner, BlackSync admins only): every workspace with its type, owner, status, users, companies, deals and pipelines; create a workspace for a client (its own industry pipeline, no email sent); open a workspace as its owner to set it up before inviting the client, with a "Back to BlackSync" banner while inside.
* [fix] Workspace scoping: Home's pipeline tabs were hard-coded to BlackSync's "SMB Sales" and "Inbound / Front Desk AI" in every workspace; they now show each workspace's own pipelines. New workspaces start with a pipeline for the industry they picked (Real Estate Wholesaling added), made their default. The Inbound board is BlackSync's only: an empty copy an earlier migration added to client workspaces is taken out (never one holding deals), and client website forms land in their own default pipeline.
* [feature] Jarvis speech-to-text uses Deepgram (nova-3) first when DEEPGRAM_API_KEY is set, then Mistral, then Cartesia. BlackSync's workspace only.
* [feature] Settings → Sync status: one page showing every sync (scheduler, job queue, mailboxes, calendars, BlackSync calls and recordings, website forms, Stripe, other CRMs, real estate data providers) as working, needs a look, down or off, with its last success and last error. It only reads. A new every-minute heartbeat shows whether the scheduler itself is running.
* [feature] Pipeline board: the newest cards now sit at the top of each stage (by when the deal entered the stage, else when it was created). Empty and closed stages (won, lost, churned, already has a solution) fold into thin rails; click a stage name to fold or unfold it, remembered per pipeline, and "Show all stages" opens them all. "Compact cards" shows one line per deal, with its actions on hover. No stage is removed and no deal moves.
* [fix] Picking "Inbound" in the pipeline's inbound/outbound filter now opens the Inbound board with its own short stages, instead of filtering the current pipeline and showing all of its stages.
* [feature] Inbound board: a new "Inbound" pipeline for website form leads only, with the stages New inbound lead, Contact attempted, Contacted and Discovery call booked. Every website form now lands in New inbound lead, including people who are already contacts (matched to their email, or else their newest contact) instead of being held for review. Cards on the board have To pipeline (moves the deal into the main pipeline's first stage) and Close. A "Bring in" button moves untouched website deals from the main pipeline onto the board when you choose to. Website connections keep their earlier pipeline on record.
* [feature] Real Estate wholesaling: one-tap lists (absentee owners, likely high equity, owned 15+ years, stale listings, expired and withdrawn, company-owned, and each distress marker) filter the map and save every match as a list in one tap. Each property shows ARV (from 3+ kept comps, else the estimated value), a 70% max offer and an opening offer. A list can go into a paused BlackSync campaign: skip-traced owners become CRM contacts first, Do Not Call numbers are never used, and nothing starts calling. Skip-traced US numbers are stored as +1 numbers.
* [fix] Website forms: the CRM made a new "Web3Forms (website emails)" connection every time the forms page loaded, because a JSON text match never matched on MySQL. It lost track of which submissions were already leads and never added new ones on its own. The lookup now reads the JSON properly, and a migration merges the copies into one, keeping a backup of each removed row. The same spacing flaw is fixed where it hid BlackSync AI calls (lead summary, inbound/outbound, Conversations), booked meetings in email memory, and the "has email" contact filter.
* [feature] Jarvis hands-free: a Hands-free switch in Jarvis's header keeps him listening after every reply with no taps. Pages he opens, and with hands-free on the pages you open, load inside a persistent shell instead of reloading the browser, so his mic and voice carry on across pages and the browser never asks for another tap. The address bar, title and Back button follow the page.
* [fix] Inbound events that need a person to decide (for example a phone that matches several contacts) now show that reason instead of "Processing failed". They no longer mark the whole connection as broken or retry on their own.
* [fix] Pipeline cards: Note, Task and Email started from a deal card now link to that deal. The Email button only shows when the contact has an email address. Website form submissions read as fields instead of raw JSON, and the email composer has its own From row.

* [feature] Real Estate skip tracing: a property's Owner phone & email section checks free data first (the linked CRM contact, contacts with the owner's name, earlier lookups) and only then offers a paid DataSkip lookup (4¢ per match, misses free), which runs after the passcode is entered. Do-not-call numbers are flagged and added to the contact with that mark; a whole list can be skip traced at once, skipping properties that already have numbers. Five wrong passcodes lock lookups for 10 minutes. The key and passcode hash live in the server settings, and only the BlackSync workspace can use them.

* [feature] Sales calls: rebuilt as cards with a 0-100 call score from six buying signals (interest, need, budget, timeline, decision maker, next step), each with the words from the notes or transcript that show it. The AI model scores calls when it is set up, with an instant keyword read until then. Sort by highest score, see hot calls not closed yet, and open a call for the score breakdown, recording, notes, follow-up and transcript side by side.

* [fix] Call recordings play inside the CRM: an audio link plays in the call card with the transcript beside it, a recording that is a web page says so instead of pretending to play, and BlackSync AI calls no longer send you to BlackSync to listen. Their audio plays in place as soon as BlackSync includes it with the call.

* [feature] Cal.com: Settings › Email & calling › Cal.com bookings. Each person pastes their own Cal.com API key; their bookings show on the CRM calendar and add or update the lead and contact with a deal at the stage they pick (Discovery Booked by default) and a prep task. Reschedules and cancellations follow every few minutes. Booking stays on Cal.com's own page.

* [fix] Google Calendar reads every calendar the person owns or can edit (not only the primary one) until they choose calendars, and a calendar that lost access is skipped instead of stopping the sync.

* [feature] Jarvis: hands-free conversation (tap once and talk; after each reply he listens again until you say "that's all", tap End, press Esc or go quiet). He stays open as you move between pages, can open pages and leads for you ("open Linwood's sales calls", "show my calendar"), and changes still wait for Confirm. The particle figure is back as his face, reacting to your voice.

* [feature] More menu: pages in groups (Customers & sales, AI & automation, Records, Settings) with a "Find a page" box; pages already in the sidebar are left out on desktop.

* [fix] Safer deploys: the Docker build checks every PHP file and compiles and checks every Blade view, so broken code fails the build and the running version stays live. Railway now waits for /up before switching traffic.

* [feature] Lead drawer: opening a lead slides it in at about 90% of the screen, with the lead's name, shortcuts to Activity, Calls, Sales calls, Emails and Files, an animated open/close toggle and Esc to close. The left column's sections fold open and shut and remember it, and the lead has a Sales calls tab.

* [feature] Lead profile: an "About this lead" card on every lead groups what's known (business, tools & leads, their needs, reaching them), with new fields for brokerage, team, track record, markets, database size, lead sources, team roles, marketing, pain points, competitors, decision timeline, pricing discussed and best times. Logging a sales call from an email attaches that email and related booking emails to the contact. The Sales calls tab now finds every call marked as a sales call, and hides an email suggestion once that contact has a sales call logged around that time.

* [feature] Conversations › Sales calls: log discovery and sales calls with a result (Closed, Follow up, Not closed, No show), notes, a recording link and a follow-up email draft (AI-written when available, moved to Inbox › Jarvis drafts, never sent). Calls found in meeting-notes and booking emails (Bubbles, Fathom, Cal.com…) are suggested with the notes filled in. Each call shows on the lead.

* [feature] Wholesaling for real estate workspaces (hidden in every other workspace; Real Estate › Property data has the on/off switch):
  - Cash buyers with buy boxes (zips, states, property types, price range, funding) and a reliability score that drops when a buyer backs out.
  - Wholesale deals: a Wholesaling pipeline (New seller lead → Contacted → Appointment → Offer made → Under contract → Dispositions → Assigned → Closed), contract terms with the assignment fee, and a 48-hour due-diligence countdown that starts when a deal reaches Under contract.
  - Deals in Dispositions list matched buyers, ranked by zip, property type, price and state. A deal blast puts one draft per buyer in Inbox › Jarvis drafts; nothing is sent.
  - Seller motivation on the map: distress markers (pre-foreclosure, tax delinquent, probate, vacant, code violation) and list stacking (3+ lists), with a "Most motivated" sort.
  - Seller lead rotation: new seller leads saved from the map or Field Scout go to chosen teammates in turn.
  - Field Scout: a phone-friendly drive-by form that puts a spotted house on the map, in a "Field Scout" list, with what you saw.
  - Calling hours: call drafts note each contact's time zone, and the outreach preview says how many are outside 8 AM–9 PM local time right now.
  - Find investor buyers: scan a ZIP's purchase records for companies and absentee owners who bought this past year, merged across LLC names and ranked hot, warm or cold, then add them with their buy box in one click (method from cash-buyer-scraper, Apache-2.0).
  - Import a buyer list from CSV (PropStream, Excel or Sheets exports).
  - The daily brief lists motivated sellers (score 50+) not yet turned into deals.
  - Explore can pull foreclosure listings (bank-owned and auction homes for sale) and stale listings (90+ days on market) from Realtor.com for free; foreclosures are marked for seller motivation.
  - Matching and motivation follow InsulaCRM (MIT license).
* [feature] Email memory on every lead, including leads moved over from an old CRM: the synced mailbox and calendar are searched by the contacts' addresses, their company domain and their names, and the lead file shows who reached out first, replies, meetings, proposals, the last email and how long it has been quiet. Jarvis reads it when he answers, briefs or drafts (new "email history" tool). Only your own mailbox counts; nothing is sent.
* [feature] Suggested stage moves: from each lead's emails and meetings Jarvis suggests where its deal belongs (contacted, replied, meeting booked or held, proposal sent), shows the dated evidence, and moves nothing until you approve, one by one, from the lead file, or all at once under Pipeline › Suggested moves. Only forward, never into or out of won/lost, and "Not right" hides a suggestion until new mail arrives.
* [feature] Inbound or outbound for every lead, worked out from its first touch (website form, booking, inbound or outbound call, who emailed first): tabs with counts on Leads, a filter on the pipeline board and a chip on the lead file.
* [feature] Website leads from Web3Forms: submission emails in a synced mailbox become leads (contact, Website source, the industry they picked when it matches, a deal in the "New Lead" stage, a follow-up task). New ones go in by themselves; older ones are listed under Settings › Forms & bookings to tick and add. Job applications and your own team's tests are left out.
* [fix] Calendar shows meeting times in your time zone instead of raw timestamps.
* [feature] Inbox shows email as it was written: formatting, images, tables and clickable links (opened in a new tab), in a sandboxed frame with no scripts, and quoted history folded behind "Show quoted text". Plain-text mail gets clickable links too.
* [feature] Jarvis drafts in the inbox: every email Jarvis writes is kept under "Jarvis drafts" (with a count) to review, edit, discard or send. Nothing sends until you press Send and confirm; edits are kept when you close the review.
* [fix] "Needs reply" is more accurate: calendar notices (Accepted, Proposed new time, forwarded meetings), automated senders (no-reply, notifications), teammates on your own domain and "thanks / sounds good" sign-offs no longer show as waiting on you. The daily brief uses the same rules.
* [feature] Stronger Gmail sync: the HTML version of each email is kept (cleaned) instead of only its plain text; mail you send is filed under the first known contact among all recipients (To and CC); a reply from an unknown address joins its conversation's contact; and older synced mail is re-read from Gmail a few messages at a time so it gets its formatting and links back.
* [feature] Leads opens on the Pipeline board (first tab), and pipeline cards are redesigned: company and value on top, deal and contact under it, close-date and quiet chips, a win-probability bar, and compact actions. On phones the filters and totals take one short band so the board starts on the first screen.
* [fix] Conversations now lists BlackSync AI calls with the same call card as the lead file: recording player (when BlackSync sends a recording link), summary, details, searchable transcript and editable notes.
* [feature] Jarvis talks while he thinks: replies stream in as they are written (`agent/stream`), and each sentence is spoken as soon as it is complete, so he starts talking in about two seconds. A glowing orb pulses with his voice (and yours while listening), captions roll in word by word, and the deals, leads and tasks he names pop up as cards beside him. Tap the orb, press Stop or Esc, or start talking or typing to cut him off at once. He opens with a warm hello and gives ideas when asked ("Give me ideas"), keeps small talk short, and says what he is doing ("Let me pull up your deals") while a longer job runs. Voice is on by default (speaker button to turn it off). He no longer re-runs the same lookup over and over.
* [feature] Pipeline board: every card has a "Move to stage" menu, so deals can be moved on phones, tablets and with the keyboard (drag and drop needs a mouse). Dragging a card near the board's edge scrolls to stages off screen. A failed move puts the card back.
* [feature] Keyboard shortcuts: press ? for the list; g then h, i, l, p, t or c goes to Home, Inbox, Leads, Pipeline, Tasks or Calendar.
* [fix] Bulk edit on Leads says how many leads it will change ("Apply to 2 leads").
* [feature] Jarvis researches: ask "prep me for my call with Acme" and it checks the CRM, searches the web (Mistral web search, at most 2 per answer and `JARVIS_SEARCH_DAILY_LIMIT` per day, 40 by default) and reads the company's site, keeping to business facts. The sources are listed under the answer and open in a new tab.
* [feature] Daily brief ("Give me ideas"): a short summary of tasks due today, new email replies waiting on you, overdue follow-ups, hot leads and quiet deals, with one-tap actions (Draft replies, Plan my day, Move them to tomorrow, Revive the top 3).
* [feature] Jarvis is now an agent. With the AI model connected (mistral-large-latest by default, `JARVIS_MODEL`), it plans and calls tools in a loop until a whole request is done, for example "find my 3 hottest quiet deals, draft follow-ups and set tasks for Friday". Tools: search the CRM, read a lead's full history, find deals (hottest, quiet, closing, won, by stage or value, with AI-call signals), list tasks, recent activity, reports, prepare changes, draft emails, remember or forget preferences, and read public web pages (private and internal addresses refused). Every change is still an editable card that saves only on Confirm (or "Confirm all", which saves them in order), drafts are never sent, and every tool stays inside the person's data scope. It knows the lead, deal or contact on screen, follows the conversation, remembers each person's preferences, can reschedule or complete tasks, and links a follow-up to a lead created in the same request. The briefing gets one-tap follow-ups. If the model fails, Jarvis falls back to the simple assistant. Jarvis's Cartesia voice is now 30894953-bcce-41fe-892c-15ce19c843ff by default.

* [fix] Inbox speed: the inbox picked each thread's latest email with a correlated subquery that slowed to tens of seconds on large mailboxes; it now uses a window function (same results, well under a second on 8,000 emails). The opportunities list loads attribute values in bulk instead of one query per deal and contact.

* [feature] First run: a "Get started with BlackSync" checklist on the dashboard (add leads, connect email and calendar, invite the team, make a first call, meet Jarvis). Steps tick themselves from real data, and it can be hidden. A brand-new Leads list says "No leads yet" with New lead, Import CSV and Connect email; Contacts and Activities explain what will appear there instead of mentioning filters.

* [fix] Errors: refused requests (400, 405, 409, 410, 413, 422, 423, 429) now show their real status and a plain reason on a branded page instead of "500 Internal Server Error". Settings no longer shows the placeholder sender address when email delivery is not configured.

* [feature] Jarvis can make changes behind a confirm step: create or update leads, contacts and deals, add notes, log calls and schedule tasks, calls or meetings. Each request becomes an editable card, and nothing is saved until you press Confirm. The server rechecks permission (Workspace edit), the lead's visibility and every value. Jarvis also answers questions about the data from fixed read-only queries (quiet deals, closing soon, overdue, new leads, pipeline by stage, top deals, won, calls) and summarizes a lead's whole history.

* [fix] Jarvis on iPhone: a denied microphone no longer leaves Jarvis stuck on "Listening"; the mic resets and shows the Safari steps to allow it, and works again without a reload. On iPhone and iPad, voice is recorded and transcribed on the server (Mistral, then Cartesia) instead of Safari's unreliable speech recognition, and stops by itself after a pause. The voice panel fits the phone screen and its field no longer zooms the page.

* [feature] Time zones, ready to switch on: `php artisan workspace:timezone go` backs up the database, loads MySQL's named zones and moves every stored time from the old app zone (Asia/Kolkata) to UTC; `rollback` swaps the backup back. With `WORKSPACE_USER_TIMEZONES=1`, each person then sees their own zone, reported by their browser (fallback `WORKSPACE_DEFAULT_TIMEZONE`, America/New_York). Off until run; see docs/timezone-runbook.md.

* [feature] Jarvis (the agent) talks: tap the mic to ask out loud (browser speech recognition), and turn on the speaker to hear replies. Replies use the Cartesia voice when `CARTESIA_API_KEY` is set on the server (optional `CARTESIA_VOICE_ID`, `CARTESIA_MODEL`), and the browser's own voice otherwise.

* [enhancement] On phones the leads list starts right under the page title: filters, columns, export and saved views move behind a Filters button or stay on desktop, and the agent opens from a header icon instead of a floating button that covered card actions.

* [feature] An agent sits in the corner of every workspace page (click it, or press Ctrl/⌘+J). It tells you what needs attention (overdue tasks and calls, hot BlackSync calls with no follow-up, today's schedule, missed calls, untouched leads, deals gone quiet and connections that need you), drafts follow-up emails that open in the lead's composer for you to review and send, and proposes tasks with a due date that you add with one click. It never sends, deletes or spends anything.

* [feature] The dashboard has a Reminders card with your open tasks from the Tasks board: check them off, add one with +, double-click to rename, drag to reorder, and delete with a few seconds to undo. Every change saves to the CRM task.

* [bug] AI features (email drafts, rewrites, summaries and the agent) failed with "unusable answer" because the default Mistral model now reasons before answering and ran out of room. The default is now `mistral-medium-latest`, reasoning parts of a reply are skipped, a reply cut off while reasoning is retried once with more room, and JSON with raw line breaks is repaired. Set `MISTRAL_MODEL` to choose another model.

* [bug] Google Calendar sync now says why it failed (the Calendar API turned off in Google Cloud, calendar permission not granted, or sign-in expired) instead of a generic error, and gets a fresh token once when Google reports the old one expired.

* [feature] Calls on a lead file are now one call card each, wherever they came from (BlackSync AI, the CRM phone, or logged by hand): the recording player comes first (play, seek, 1×/1.5×/2× speed, download), then the summary, the meeting booked and the agreed next step in the contact's own words, then Notes, a searchable transcript shown as a conversation, and the details the AI collected. The latest call sits at the top of the file, and the Calls & texts tab and call count now include BlackSync AI calls.

* [feature] Notes can be written on any call and save in place; BlackSync resending a call keeps them.

* [feature] Past BlackSync AI calls come into lead files: with a BlackSync account connected under Settings → BlackSync voice platform, opening a lead (and a half-hourly run, `workspace:blacksync-calls`) looks up its phone numbers in BlackSync and adds calls the CRM doesn't have yet, with summary, outcome and transcript. A Check BlackSync button in the Calls tab does it on demand.

* [enhancement] The lead file is less cramped: one-row stats, a one-line composer that opens when you write, and a narrower side column in the lead drawer.

* [feature] Real Estate gets free Realtor.com data through HomeHarvest (our fork, blacksyncai/lead-finder-re): address lookups and Get property details fill in the value estimate, facts, listing status and sale and tax history at no cost, and a new Pull listings button adds for-sale, pending, sold, for-rent or expired & withdrawn listings for a city or ZIP. RentCast remains for owners of record.

* [feature] Incoming calls pop up a caller card over whatever page is open: for a known number it shows the person, company, owner, open deals, the last call's outcome and summary and the next task, with Open file, Decline and Answer; an unknown number shows the number with "No contact".

* [feature] The dashboard shows upcoming sales calls and meetings for the next 14 days (when, who, which lead, assigned to, and a Join link for video meetings, including Google Calendar and Cal.com bookings), calls this week with outcomes and missed calls to return, and new leads nobody has touched.

* [feature] Conversations is in the sidebar and lists every call, voicemail, text and email in one feed, with Calls, Missed, Voicemail, Texts and Email tabs, search by name, number or transcript, and each call opening to its recording, AI summary, outcome and transcript with Call back.

* [fix] Error pages were sent with HTTP status 200; they now carry their real status code.

* [feature] Pipelines & stages is now an editor instead of collapsed sections: pipelines are listed with their stage and deal counts, and the selected one shows every stage as a row to rename, drag to reorder, set its win % or remove (stages that still hold deals can't be removed). Saving stays on the page.

* [fix] A new stage added between existing stages was saved after Won and Lost; it now keeps its place.

* [fix] Real Estate: a looked-up address now shows on the map and in the list (the search kept filtering on the full typed address, and the map searched the wrong area after the property panel opened). The property panel shows one clear next step when only the address is known instead of a page of "Unknown", hides views and setup messages that need admin keys, and Data sources moved to Settings → Property data (admins only). A RentCast account without an active API plan now says so.
* [fixed] Completed Gmail connections directly into Inbox, checked mailbox consent and workspace-bound OAuth state, and made platform OAuth application settings available to new business workspaces without sharing personal mailbox tokens.

* [fixed] Made email URLs clickable and preserved HTML-only message rows, paragraphs and link destinations. Clarified Gmail connection and history-import state, and retained deployment overlap during release handovers.

* [feature] Call outcomes: every call gets an outcome from one list of 25 (no answer, left voicemail, busy, wrong number, connected, call back later, interested, meeting booked, not interested, already has a provider, do not call and more). The phone network sets unanswered ones, the AI picks one from each transcript with its reason, confidence and any callback time, and a person can change it on the call or in a "How did the call go?" card after each browser call, with a note and an optional follow-up task. A person's pick is never overwritten; Do not call suppresses the number (from the AI only when it is sure). Reports show the outcome mix, and the app API and MCP accept and return outcome codes.

* [feature] Real Estate: free address lookup with the US Census geocoder (no key) places any US address on the map with its county, without using RentCast; when RentCast is connected you choose per lookup, and an address RentCast doesn't know falls back to it. Each property can show HUD Fair Market Rents by bedroom count for its county or ZIP once a free HUD token (`HUD_API_TOKEN` or Data sources) is added.

* [fix] The Real Estate map shows streets without any key, using free OpenFreeMap (OpenStreetMap) tiles. A MapTiler key now only adds aerial imagery, terrain and its own street styles.

* [feature] Customers now tracks revenue you enter yourself. Type MRR straight into the list (it saves as you go and overrides Stripe's figure for that customer), log payments with an amount, date, method and note, and see cash collected per customer and in total. The list keeps its simple table, with sortable columns, inline lifecycle and start-date edits, lifecycle filter chips with counts, and headline figures: MRR and ARR, cash collected this month (with a six-month trend) and all time, average per customer, at-risk MRR and top accounts. Export CSV and Import CSV use the same columns, so a list can be exported, edited in a spreadsheet and imported back; imports show a preview first, match companies by name, can create missing companies, and treat cash collected as a total so re-importing never double counts. Each customer page shows MRR, cash, a twelve-month chart, the payment history with Stripe charges, health reasons and editable details (renewal date, notes). Revenue includes the entered MRR and payments. Money stays behind the finance permission.

* [feature] Added a Real Estate workspace: a property map with a synchronized list, area and radius selection, a property drawer that separates reported, estimated and unknown facts with their sources, sale-versus-transfer history and comparables, saving a property to the CRM as a lead, contact and opportunity, property lists with CSV export, an explainable opportunity score, a versioned deal analyzer with approval, and outreach drafts that leave out anyone without recorded consent or on do-not-call. RentCast, MapTiler and Google Photorealistic 3D Tiles connect in Real Estate → Data sources; nothing paid runs without a confirmation. See docs/real-estate.md.

* [feature] One navigation instead of two. The top bar's page links are gone; a labelled sidebar (Home, Inbox, Leads, Tasks, Dialer, Customers, Calendar, Reports, Settings, More) is the only menu, and the header keeps a search field and actions. Leads and Pipeline are one Leads item with All leads / Pipeline / Opportunities tabs, and the pipeline's extra buttons (CSV upload, dialer, stages, new pipeline, logos) sit under one More menu.

* [feature] Simplified Settings. A new BlackSync AI page at the top connects the calling app: Create API key, copy it (shown once), and paste it into blacksync.si → Integrations → BlackSync CRM. Keys are listed with when they were last used and a Revoke button. Settings are now grouped into Workspace (business setup, team, email & calling, phone numbers, notifications, plan, general) and a collapsed Advanced section (other CRMs, AI assistants, lead sources, forms). Stripe, Clerk sign-in and workspace management moved to a staff-only Platform admin page in BlackSync's own workspace; customer workspaces never see them.

* [feature] Added the BlackSync AI calling app's native API at /api/blacksync/v1, with tokens made in Settings → Integrations → BlackSync AI. A token is shown once and works only in its own workspace. The app can find and create people (phones matched in E.164 form), set tags and Do not call (which also blocks the CRM's own dialer), create or reuse its calling pipeline by name, list and move leads, and log AI calls as activities. A call is logged once per external_id, and its transcript and recording link show on the company timeline. Errors come back as plain JSON messages, and rate-limited responses include Retry-After.

* [feature] Added a REST API (/api/v1) for apps that connect natively, starting with the BlackSync AI calling app. It signs in with the same API keys and OAuth tokens as the AI connections and covers pipelines, contacts, companies, opportunities, tasks, notes, a call queue for Radar, and calls: an app can push a call with its transcript, recording, summary and outcome, have the contact matched or created, put them in a pipeline stage and schedule a follow-up, and retrying with the same call id updates it instead of duplicating it. The same call tools (record_call, list_calls, get_call, call_queue) are available over MCP.

* [bugfix] New workspace sign-ups no longer get stuck on "Setting up" when the server restarts mid-setup: setup keeps retrying for up to 30 minutes, a lost setup is restarted from the setup page, and a setup that truly fails is marked failed with its reason.

* [feature] Redesigned the company profile: a header with status, industry, owner, address, tags, one-click Call, Email, SMS, Note, Task and Meeting buttons and quick stats (emails, calls, files, open deals, last touch, next task), a tidier sidebar, and tabs for Activity, Emails, Calls & texts and Files. Emails can be read in place with their attachments; calls show the recording player, AI summary and full transcript; the Files tab lists every uploaded document, email attachment, activity file and call recording in one searchable, filterable list.

* [feature] PDFs, images, audio, video and text files on a lead now open in the browser; other file types, and anything that could run script, still download.

* [bugfix] A call or text on a company profile no longer shows the wrong message's details when the page also lists calls elsewhere.

* [feature] Settings → Workspaces & trials now has a place to paste the Stripe secret key used for workspace subscriptions. The key is checked with Stripe before saving, stored encrypted, shown only as its last four characters, and can be replaced or removed. A STRIPE_SECRET server variable still takes priority.

* [feature] Rebuilt the inbox as a full email app: a resizable three-pane layout (mailboxes and accounts, conversation list, reader) that switches to list and detail on phones, with unread counts, search, CRM filters, sorting, collapsible messages, the linked company beside each thread, inline reply, reply all and forward, drafts, AI writing help and a two-step send confirmation.

* [bugfix] Gmail sync no longer stops on a single failure: expired access is refreshed and the request retried, Google rate limits and temporary errors are retried with backoff, one unreadable message is skipped instead of failing the whole sync, and errors now say which HTTP status and reason Google returned. Mailbox accounts in an error state show Retry and Reconnect in the inbox.

* [bugfix] The inbox's AI reply, shorten, improve and tone buttons work again, and email bodies no longer show CSS left over from stripped style tags or double-encoded characters such as `&zwnj;`.

* [feature] Businesses can now sign up from the website and start right away: each one gets its own private workspace and database on a 30-day free trial with no card, then $14 per user a month through Stripe Checkout, with seats kept in step with active users. Owners manage billing under Settings → Plan & billing; the main CRM lists every workspace under Settings → Workspaces & trials, where trials can be extended and workspaces suspended or resumed.

* [feature] Each self-serve workspace has its own MCP address (`/t/{workspace}/mcp`), webhooks and phone callbacks, and scheduled work runs in every workspace.

* [feature] Expanded the MCP server for ChatGPT, Claude and other AI agents with read, change and full-management access: search, create, update, delete and merge companies and contacts, create and move opportunities, mark them won or lost, design pipelines, add notes, calls, tasks, follow-ups and tickets, assign records and bulk-import contacts with duplicate detection. Every change returns record ids with previous and new values, is logged, can be repeated safely with an idempotency key and can be undone; deletes, merges and large bulk changes ask for confirmation first.

* [feature] Added Settings → AI Integrations with connection status, setup steps, per-connection access, revoke, available tools, recent AI activity and diagnostics.

* [bug] Fixed AI connector approval granting read-only access even when "allow changes" was ticked.

* [feature] Added business and industry onboarding with live stage previews, reviewed pipeline templates, and private administrator review of public access requests.

* [feature] Added a public BlackSync website at the site root with a product tour of real CRM screens, calling, reports, tasks, AI agent and integration sections, and create-account and sign-in links.

* [enhancement] Held accounts created from the website for admin approval: new Clerk sign-ups without an invitation start deactivated with no permissions, and admins are notified to activate them and pick a role.
* [fixed] Downloaded native Gmail attachments using provider identifiers instead of legacy attachment model bindings, and kept imported notes visible above system updates.

* [feature] Added native CSV preview and background imports to Dialer, pipeline/stage ponds and recorded-number selection, preserving existing contacts and opportunity stages.

* [feature] Unified lead conversations with address-matched private email, email attachments, activity files and encrypted document uploads.

* [feature] Added a dedicated Dialer navigation section and native Gmail history import controls with resumable background pages, real sync progress and a direct Gmail connection from Inbox.

* [fixed] Kept the parallel dialer filters visible when long lead lists fill the workspace.

* [enhancement] Added explicit three-, five-, eight- and ten-line dialing choices and direct lead creation and CSV import links from the dialing and pipeline screens.

* [feature] Added selected-lead parallel dialing with five or ten lines, provider-managed first-answer bridging, caller-ID and suppression checks, call history, stop controls and automatic winner record display.

* [feature] Added pipeline creation and stage management to the workspace, including ordering, probabilities and protected historical stages.

* [fixed] Detected browser offline state before phone registration and explained the available phone-to-phone calling alternative.

* [fixed] Completed Clerk organization selection, password-reset and MFA tasks before attempting CRM sign-in, preventing pending sessions from getting stuck on a generic verification error.

* [fixed] Added a bounded Clerk application migration using verified matching email addresses, preserving existing CRM accounts, roles and original identity links. Provider sessions and caches are isolated by application, and identity writes from older replicas retain their source application during deployment.

* [fixed] Moved pipeline actions into a permanent footer with clear Call and Email buttons, keeping long company names unobstructed. Calling uses a fixed phone panel with a close control.

* [feature] Automatically refresh company logos from recorded websites using a dedicated image worker, preferring declared logos and touch icons before favicons. Added pipeline logo refresh, cache-busted images, existing assignee profile photos and verified contact-photo upload; manual images remain protected.

* [fixed] Showed actionable connection-recovery messages for Gmail, Calendar and native account failures instead of generic server errors.

* [feature] Replaced the oversized dashboard gauge with live attention counts and a personal agenda using the existing design.

* [fixed] Applied per-opportunity probability overrides to pipeline weighting and enforced mailbox ownership in the legacy mail grid, with regression coverage for private company timelines.

* [feature] Expanded ChatGPT/Claude MCP access to scoped source counts, customer relationships and explicitly authorized native account snapshots, with finance-only verified revenue metrics and lead acquisition context.

* [fixed] Preserved the industry filter when saving an opportunity smart view.

* [feature] Added confirmed Google Calendar meeting edits with conflict checks, stale-event protection and attendee notifications; existing guests, descriptions and Meet links are retained.

* [fixed] Skipped legacy mailbox polling for webhook-based inbound email and unconfigured IMAP accounts, avoiding repeated scheduled-command failures while personal Gmail/Microsoft synchronization continues.

* [feature] Added acquisition sources, immutable attribution, signed form/booking ingestion, qualification and bulk lead tools; opportunity financial estimates and history; private company assets; Customers and read-only Stripe projections; personal Gmail conversation and Google Calendar screens; and pinned BlackSync.si OAuth accounts with verified call events and reviewed campaign actions/enrollment.

* [fixed] Rechecked canonical native call outcomes before creating interested prospects or follow-ups and retained the newest contact timestamp when delayed events arrive.

* [fixed] Preserved follow-up inbox bookmarks, required explicit email-send confirmation, prevented duplicate compose submissions and cancelled bookings advancing opportunities, retained expired native authorization state, and enforced recorded suppression before outbound contacts.

* [feature] Inbound calls to CRM numbers now ring in the browser: calls to a number a rep claimed ring that rep's phone panel (and their own phone in "My phone" mode) with Answer/Decline, the caller's lead and a flashing tab; unanswered calls go to voicemail and show as missed. Every CRM number is accepted for inbound calls and texts, not just the team default, and the browser phone signs in on each page so it can ring.

* [feature] Settings → Phone numbers now claims numbers just for the CRM: search by state (and optionally area code), then claim one at a time after confirming the price. The phone panel's caller ID list shows only CRM numbers (plus your current pick) with a "Claim a number" shortcut; voice-agent numbers sit in a collapsed list.

* [fixed] Signing in no longer ends on every deploy: added a `sessions` table so `SESSION_DRIVER=database` can be used instead of container-local files.

* [fixed] Browser calling failed with a server error because Plivo rejects application and endpoint names with spaces; the CRM now uses `blacksync_crm`/`blacksync_crm_browser` and shows Plivo's own reason when setup fails. Picking a number in Settings → Phone numbers now also makes it your caller ID in the phone panel, and numbers answered by the voice agents are labelled.

* [feature] Added a Tasks board: assign tasks to teammates, attach them to a client, set a due date, priority and points, and move them across To do, In progress, In review and Done by dragging or one click. Finishing a task awards its points to the assignee (20% bonus when done by the due date, taken back if reopened), with levels, a weekly/monthly leaderboard, filters by person, client and text, and a board that stays in sync. Tasks completed from the inbox or a lead count too.

* [feature] Added a phone panel to the top bar: each rep picks their caller ID from the Plivo account's numbers, turns auto-recording on or off, chooses output, ringing and microphone devices with a live mic level, and dials from the browser (Plivo browser SDK, with mute, keypad and hang up) or by ringing their own phone first. Browser calls are logged on the matching lead's timeline with status, duration and recordings, and leads gain a "Call from browser" button.

* [fixed] Listed all of a Plivo account's numbers instead of only the first 20.

* [feature] Added Settings → Phone numbers: pick the caller ID for calls and texts from the Plivo account's numbers, or search available numbers by area code and rent one after confirming its price; rented numbers route inbound calls and texts to the CRM. Plivo can be configured with `PLIVO_AUTH_ID`/`PLIVO_AUTH_TOKEN`, and click-to-call remembers each rep's own phone number.

* [fixed] Kept the mobile pipeline board readable below wrapped filters, with page scrolling, independently scrollable stages and space above the bottom navigation.

* [feature] Added Industry Explorer with shared evidence-based classification, manual industry management, live industry metrics, scoped record filters and bulk editing that preserves CRM history.

* [feature] Allowed the Gmail and Outlook mailbox apps to be configured with `GOOGLE_CLIENT_ID`/`GOOGLE_CLIENT_SECRET` and `MICROSOFT_CLIENT_ID`/`MICROSOFT_CLIENT_SECRET` deployment variables, which take precedence over keys saved in settings.

* [fixed] Attached synced mailbox messages to unassigned contacts (such as those imported from another CRM) and matched contact emails case-insensitively, so they appear on the lead timeline.

* [fixed] Stopped Railway deploys from resetting the administrator's password to `ADMIN_PASSWORD`; it now only replaces the stock installer login, or any login when `ADMIN_PASSWORD_FORCE=1`.
* [fixed] Return clear session-expiry responses for invitation requests instead of a generic 500, with a sign-in recovery link.

* [feature] Added Manager, Sales Rep and Viewer team roles, permission-aware invite access choices and a least-privilege invitation default.

* [feature] Added Clerk sign-in and account security, verified-email linking to existing members or invitations, server-side session verification and revocation, with encrypted setup and the existing login retained during migration.

* [fixed] Restricted automatic email alerts to newly created leads, kept fit scores and routine activity in-app, and suppressed previously queued non-lead alerts at delivery time.

* [feature] Added the BlackSync opportunity agent: every company is scored 0-100 on how well BlackSync's AI phone agents fit it, from its CRM history and public website (CRM, chat, booking and ad tools, lead capture, industry), with use cases, integration points, an opening pitch and next step. Uses Mistral when `MISTRAL_API_KEY` is set and a rule-based score otherwise; runs hourly on unanalyzed or stale companies, shows on a ranked board and the lead page, and notifies owners of hot fits.

* [feature] Expanded the ChatGPT/Claude MCP server with `search`/`fetch` (for ChatGPT deep research), BlackSync opportunities and analysis, pipeline summary, my tasks, creating leads, logging calls and moving deals, plus tool annotations and setup steps for both apps.

* [fixed] Fixed signing in during a ChatGPT or Claude connection landing on the dashboard instead of returning to the approval page, and allowed granting write access on the approval page.

* [enhancement] Applied the Corbel design across CRM navigation, pipeline boards, lead drawers, inbox, settings and core forms, with shared palettes, dark mode and responsive navigation.

* [fixed] Kept workspace assets available alongside core CRM assets and removed obsolete header offsets from quotes and contact pages.

* [fixed] Deliver invitations, password resets and system notifications through Resend's HTTPS API so Railway SMTP restrictions do not block delivery.

* [fixed] Restored the supplied 21st.dev Corbel dashboard design, including its floating dock, pill navigation, glass panels, original typography, palettes and chart styling, with real CRM metrics.

* [feature] Unified the CRM under the BlackSync workspace, with a React sales dashboard using real pipeline metrics and a Close-style lead drawer.

* [feature] Added lead tags, important notes, client tickets, internal workflows, custom objects, personal Google/Microsoft mailboxes, Plivo calling/SMS and call transcript analysis.

* [feature] Added revocable MCP access for ChatGPT and Claude with OAuth PKCE, scoped tools and encrypted provider settings.

* [feature] Added transactional connector snapshot imports with external ID verification, explicit pipeline and stage mapping, muted notifications and safe restart retries.

* [enhancement] Applied BlackSync branding to sign-in, password recovery, workspace navigation, invitations, email layouts, page titles and favicons, with responsive authentication screens.

* [fixed] Kept the installer locked after Railway redeployments when the container has no `.env` file or persistent installation marker.

* [enhancement] Added a workspace setup overview for CRM connections, team invitations and provider readiness; prevented test emails from reporting success without configured delivery.

* [feature] Added an actionable daily follow-up plan with overdue, today, upcoming and unscheduled views, plus quick follow-up creation.

* [enhancement] Added bulk completion and mark-read actions to the inbox, retaining failed items for retry.

* [fixed] Prevented stale global search results, duplicate inbox actions and background keyboard shortcuts while dialogs are open; improved keyboard focus and reduced-motion support.

* #2798[fixed] Fixed the dashboard open leads by stages chart including leads from other pipelines when a pipeline is selected.

* #2771[fixed] Fixed the city missing from the billing and shipping addresses on quote PDFs.

* [fixed] Fixed importing persons failing with `Trying to access array offset on null` when a row has no contact number.

* [feature] Added the Sales Workspace, a focused selling view with an inbox of follow-ups and unread mail, a drag-and-drop pipeline board, leads with sales statuses, a lead page with a call, note and task composer, saved smart views, global search and sales reports.

* [feature] Added a Dockerfile and Railway config so the CRM can be deployed to Railway with a MySQL database; migrations and the first-run seed happen on start, and `ADMIN_EMAIL`/`ADMIN_PASSWORD` replace the default admin login.

* [feature] Added CRM sync to the Sales Workspace: connect Close, HubSpot or Pipedrive under Settings → Integrations to import companies, contacts, opportunities with their pipelines and stages, notes, calls, meetings, tasks and emails, then keep them in step with scheduled incremental syncs.

* [feature] Added team invitations to the Sales Workspace: invite teammates by email with a role and data scope (capped at the inviter's own access), share or revoke invite links, and change members' roles, scope and status.

* [feature] Added workspace notifications for assigned leads, opportunities and tasks, won deals, replies from contacts, due tasks, accepted invitations and finished syncs, shown in the bell, the core notification list and by email, with per-user preferences.

* [feature] Added Mistral-powered AI to the Sales Workspace lead page: account briefs, email drafts and rewrites (set `MISTRAL_API_KEY`), and sending email to contacts from the lead page through Resend (set `RESEND_API_KEY`).

* [feature] The Railway container now runs the queue workers and scheduler alongside the web server.

## **v2.2.8 (5th of Nov 2026)**

* [security] Fixed Sercurity issue.

## **v2.2.7 (16th of Oct 2026)**

* [fixed] Fixed a web form submission creating a duplicate contact when the address differed only in case.

* [fixed] Fixed an empty web form submission answering with a server error.

* [feature] Added quotes to Quick Add.

* [fixed] Fixed creating a quote without line items failing with `Undefined array key "items"`. 

* [fixed] Fixed the leads settings control moving when switching between the kanban and table views.

* [feature] Added notifications.

* [feature] Update data filter at dashboard.

* [feature] Mega Search Will open into modal.

* [feature] Added a per-section record count to the mega search. 

* [fixed] Fixed the lookup field's search field.

* [fixed] Fixed saving a contact with the phone left blank answering with a server error.

* [fixed] Fixed picking a lead on a quote leaving the quote unsaveable and unlinked from that lead.

* [fixed] Fixed picking a lead on a quote replacing the existing items instead of adding to them.

* [fixed] Fixed a lead's page erroring when its contact had no phone number.

* [fixed] Fixed removing a quote from a lead failing with no such lead.

* [fixed] Fixed a lead and its quote not holding the same products.

* [fixed] Fixed opening a mail outside drafts erroring under any locale but English.

* [fixed] Added the missing Spanish and Brazilian Portuguese translations.

* [fixed] Fixed the language file test passing while a translation was missing.

* [security] Improved in Security.

## **v2.2.6 (10th of Sept 2026)**

* [security] Improved in Security.

* [feature] Added MariaDB support.

* [feature] Added customizable lead card information. Datagrid columns and Kanban lead card fields can now be chosen per user through new column and card settings components.

* [feature] Added PDF export for dashboard reports, available from the dashboard alongside the existing views.

* [feature] Added Japanese (`ja`) translation for the Admin, Installer, GoogleContact and WebForm packages.

* [feature] Added an associated group column to the users grid in Settings > Users.

* [fixed] Fixed duplicated activity handling across the lead, person, product and warehouse activity controllers by consolidating the shared logic, and added the missing Japanese activity translations.

* [fixed] Fixed the data transfer import queue processing inconsistently, and corrected the form control group rendering used by the import screen.

* [fixed] Fixed the Google Contact settings screen erroring when no account was connected, and added the corresponding translations.

* [fixed] Fixed the mail ACL mapping so email actions are checked against the correct permission.

* [fixed] Fixed people created from a lead being saved with a null `user_id`, which hid them from the person listing for users restricted to group or individual data scope. They are now assigned to the lead owner, falling back to the acting user.

* [fixed] Fixed the stage API resource omitting `lead_pipeline_id`, so stages could not be matched to their pipeline.

* [fixed] Fixed email attachment downloads being blocked by the URL sanitizer middleware.

* [fixed] Added the missing Chinese translations for the users grid's associated group column.

* [fixed] Fixed flaky admin end-to-end tests around organization owner lookup, lead creation and rich-text comment fields.

* [fixed] Fixed creating or updating a lead failing with a server error (HTTP 500) when a product row was submitted without a `product_id`. The request is now rejected with a validation error.

* [fixed] Fixed the expected close date of a lead being cleared when its stage was changed (Kanban drag and drop, the stage bar, won/lost) or another field was edited inline from the lead view.

* [security] Fixed user and role listings not being scoped by the acting user's data scope, which allowed users to see records outside their own group. Roles now track their creator via a new `created_by` column.

* [security] Hardened the admin ACL middleware to fail closed. An administrative route with no ACL mapping is now denied rather than allowed, inheriting the permission of its nearest mapped ancestor, with a narrow allow-list for authentication, self-service account management and generic UI helpers.

* [security] Removed SVG from the allowed upload types for the admin logo and favicon configuration fields.

* [security] Fixed a security issue configuration file uploads.

* [security] Fixed a security issue activity notes and the TinyMCE editor component.

* [security] Fixed a security issue in the web form embed view.

* [security] Fixed a security issue in attribute downloads.

* [security] Fixed a security issue in mail links.

* [security] Fixed broken tag handling in the tag settings controller.

* [security] Fixed SVG sanitization bypasses in media and configuration file uploads.

* [security] Secured installer APIs.

## **v2.2.5 (4th of Aug 2026)**

* #2631[fixed] Fixed the persons CSV import creating duplicate records and dropping select attribute values on re-import. Existing people are now updated by matched email regardless of a changed phone or organization (so the reported count is accurate), and select/multiselect option labels (or ids) are resolved to their option ids instead of being stored as `0`.

* #2630[fixed] Fixed date attributes in the persons CSV import silently saving as `0000-00-00`. Spreadsheet serial numbers and regional formats such as `DD/MM/YYYY` are now normalised to a valid date, and a value that cannot be parsed is reported as a row error instead of being stored as a zero date.

* [feature] Added Chinese (Simplified) `zh_CN` translation for the Admin, Installer, DataTransfer, WebForm and Core packages.

* [feature] Added a configurable default dashboard date range — 1 month, 3 months, 9 months, 1 year, 2 years or a custom number of days — under Configuration > General > Settings > Dashboard Configurations.

* [fixed] Fixed menu item names set in Configuration not applying to section pages, breadcrumbs and the mobile sidebar. Previously only the desktop sidebar reflected a rename.

* [fixed] Fixed renaming the "Mail" and "Contacts" menu items having no effect anywhere, as their configuration fields did not match the actual menu keys.

* [fixed] Fixed the dashboard date range label omitting the year on ranges spanning more than one calendar year, which rendered as "30 Jul - 30 Jul".

* [fixed] Fixed Arabic DataTransfer translations never loading, as the file was named `ar/ar.php` instead of `ar/app.php`.

* [fixed] Fixed the missing Korean translation for the "None" input validation option on the create and edit attribute forms.

* [enhancement] Moved the Core and DataTransfer package translations into the Admin package. Only packages that ship their own Blade views now carry a `Resources/lang` directory.

* [enhancement] Reduced database queries on every admin page by loading the configured menu names in a single query instead of one per menu item.

* [enhancement] Documented the localization convention in the `crm-package-development` agent skill and in AGENTS.md.
* [feature] Added a collapse/expand toggle to the admin sidebar, matching the Bagisto admin. The choice is remembered across page loads, and page content now reflows to the sidebar width instead of being overlaid by it. The sidebar no longer expands on hover; it is controlled by the toggle only.
* #2614[security] Fixed unauthenticated installer access and executable email attachment upload vulnerabilities.

* #2612[feature] Added import and export support for custom attributes for Leads and Persons.

* #2609[feature] Added Google Contacts export for Persons with Google account connection, duplicate detection, queued export progress, and result summary.

* #2608[fixed] Added missing "none" key to the Korean locale for attribute validation.

* #2606[feature] Added a collapse/expand toggle to the admin sidebar, matching the Bagisto admin. The choice is remembered across page loads, and page content now reflows to the sidebar width instead of being overlaid by it. The sidebar no longer expands on hover; it is controlled by the toggle only.

* #2606[feature] Added an option to show or hide the "Powered by" bar under Configuration > General > Settings > Powered by Section Configurations.

* #2603[feature] Added Korean translations for the Installer, DataTransfer, WebForm, and Core packages.

* #2602[feature] Added Korean translation support for the Admin package.

* #2600[fixed] Fixed invalid activity calendar .ics date-times by emitting UTC RFC 5545 values.

* #2592[security] Fixed webhook validation to reject internal endpoint URLs.

* #2580[enhancement] Added a "None" option to input validation for text attributes.

## **v2.2.4 (20th of July 2026)** *Release*

* #2590[fixed] Fixed page does not refresh after creating a record via Quick Add.

* #2589[fixed] Fixed Quick Add not working for users with group and individual permissions.

* #2582[fixed] Fixed pipeline field visible on public webform.

* #2581[enhancement] Fixed responsive UI issues when page is zoomed.

* #2579[feature] Allow group selection for individual view permission users.

* #2575[enhancement] Added previous month's sales update in Kanban view.

* #2573[enhancement] Added dashboard support for multiple pipelines.

* #2572[enhancement] Added filter by tag option in Contacts > Persons.

* #2571[fixed] Fixed issue with lead creation.

* #2570[fixed] Fixed auto-fill lead email issue.

* #2567[fixed] Fixed IDOR agent record access control vulnerability.

* #2563[fixed] Fixed Kanban infinite scroll duplicates issue.

* #2583[fixed] Fixed SQL injection in rotten lead filter.

* #2585[security] Fixed unrestricted file upload vulnerability (CVE-2026-38526).

* #2559[fixed] Fixed agent record access control issue.

* #2556[fixed] Fixed installation config save issue.

* #2550[fixed] Fixed Kanban infinite scroll duplicates.

* #2549[enhancement] Added support tab feature.

* #2548[enhancement] Allow search by phone and email when creating a lead.

* #2546[feature] Quick Attribute now available at lead form.

* #2545[feature] Added agent skills functionality.

* #2544[enhancement] Added validate skills.

* #2543[enhancement] Added Agents Skills folder.

* #2542[fixed] Fixed stored XSS vulnerability in notes field.

* #2541[fixed] Fixed quote description truncation issue.

* #2539[fixed] Fixed lost revenue arrow UI issue.

* #2538[fixed] Fixed missing translations.

* #2501[fixed] Fixed sales owner not saved in organization.

* #2500[fixed] Fixed activities date filter range issue.

* #2479[fixed] Fixed textarea field not rendered in WebForm.

* #2471[fixed] Fixed missing translations for lead won/lost modal.

* #2420[fixed] Added missing mega search translations for settings and configurations.

* #2533[fixed] Fixed GUI installation issue.

* #2419[security] Fixed stored XSS vulnerability in notes field.

* #2454[fixed] Fixed quote description truncation.

* #2407[fixed] Fixed missing translations.

* #2157[fixed] Fixed auto-fill lead email when creating a lead.

* #2258[fixed] Fixed issue with same-as-billing-address field.

## **v2.2.3 (1st of May 2026)** *Release*

* [fixed] Pipline critical issue resolved.

## **v2.2.2 (1st of May 2026)** *Release*

* [fixed] Update Change Log and version.

## **v2.2.1 (1st of May 2026)** *Release*

* [fixed] Quote fields now auto-fill correctly when a quote is linked to a lead.

* [fixed] Fixed price formatting issue.

* [fixed] Fixed Lead Kanban list ordering.

* [fixed] Fixed header block position at the top.

* [fixed] Updated Activity UI.

* [fixed] Admins can now view and share quote details to a person from the quote list.

* [fixed] Fixed submission issue on the web form.

* [fixed] Fixed activity display issue in the Calendar view.

* [fixed] Logo update issue resolved.

* [enhancement] Drag-and-drop support added to Activity. Admins can now change date and time directly from the Calendar view.

* [feature] Quick App feature added for faster access to key CRM actions.

* [feature] Admins can now add or update a person directly from the lead view page.

* [security] Resolved an authentication bypass vulnerability caused by improper access control in the installer.

## **v2.2.0 (17th of March 2026)** *Release*

* **[Laravel 12 Upgrade]** Upgraded framework to Laravel 12

* #2480[enhancement] Codebase updates and refinements.

* #2478[enhancement] Improved class instantiation handling.

* #2472[enhancement] Upgrade to Laravel 12.

* #2470[enhancement] Updated auto_commits.yml configuration.

* #2469[enhancement] General enhancements and optimizations.

* #2468[enhancement] Documentation updates (MD files).

* #2450[fixed] Added ACL support for warehouses.

* #2444[fixed] Improved global search functionality for organizations.
