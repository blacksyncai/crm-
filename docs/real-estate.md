# Real Estate workspace

Map → property intelligence → lists → CRM → deal analysis → outreach drafts, inside the existing CRM
(`packages/Webkul/Workspace`). Sidebar: **Real Estate** (Explore, Deal analysis, Data sources).

## What is built (milestone 1, most of 3, the safe part of 4)

| Area | Status |
|---|---|
| Explore map (MapLibre GL JS), synchronized list, filters, sort, colour by score / listing / CRM / years owned, legend | Built |
| Map ⇄ list selection, draw area, radius, select in view, bulk add to list, outreach preview | Built |
| Server-side bounding box + point-in-polygon search, server clustering over 3,000 points, cursor paging, request cancellation, debounced viewport | Built |
| Views: Map, Aerial (MapTiler), Tilted 3D with terrain and building shapes (MapTiler), Photo 3D (CesiumJS + Google Photorealistic 3D Tiles, lazy-loaded) | Built; aerial/3D need keys |
| Property drawer: value range, last sale, rent, equity (always *Unknown* without loan data), facts with Reported / Estimate / Unknown and source + date, conflicting sources, sale vs transfer history, comparables with include/exclude | Built |
| Save to CRM (lead named by address, owner contact, opportunity), task, call consent record | Built |
| Lists: create, add, remove, filter by list, CSV export (sample rows left out, formulas neutralised, owner columns only with permission) | Built |
| Explainable opportunity score (property facts + buy box only) | Built |
| Deal analysis: editable assumptions, gross / net spread, buyer profit, break-even and target-margin prices, ARV × repairs sensitivity, versions, approval, status, document checklist | Built |
| AI summary: rule-based, or Mistral when configured; every reason must cite a fact key or it is dropped | Built |
| Outreach: preview + **draft only**. Leaves out sample data, contacts not in the CRM, no phone, DNC / opt-out, no recorded consent, consent not covering AI voice, duplicates | Built; activation stays in BlackSync AI |
| Pipeline presets: Acquisitions, Listings | Built |
| RentCast adapter (facts, owner of record, sale history, tax assessments, AVM + comparables, rent, sale listing) | Built, fixture-tested; not run against the live API |
| Regrid parcels, ATTOM, MLS/RESO, contact enrichment, buyer buy boxes and matching, alerts, CSV import with column mapping, bulk enrichment jobs | Not built yet |

## Turning it on

Nothing is bought or switched on automatically. Paid lookups run only when someone clicks them and confirms.

1. **RentCast** (property data). Create a key at app.rentcast.io → API. Paste it in Settings → Property data,
   or set `RENTCAST_API_KEY`. Set a monthly request limit (default 50). Each address lookup is 1 request; *Refresh data* is 3.
   Check your plan's coverage and redistribution terms before exporting RentCast data.
2. **MapTiler** (optional: aerial imagery, terrain and MapTiler street styles; without a key the map uses free OpenFreeMap / OpenStreetMap streets, which allow commercial use). Create a key at cloud.maptiler.com, restrict it
   to `crm.blacksync.ai`, then paste it or set `MAPTILER_KEY`. This key is sent to the browser by design.
3. **Google Photorealistic 3D Tiles** (real 3D cities). Enable the Map Tiles API in Google Cloud, restrict the key to
   `crm.blacksync.ai`, then paste it or set `GOOGLE_MAP_TILES_KEY`. Shown with Google's attribution and not cached. Coverage varies.
4. `REAL_ESTATE_ENABLED=false` hides the whole workspace (404).

Environment variables (names only): `REAL_ESTATE_ENABLED`, `RENTCAST_API_KEY`, `MAPTILER_KEY`, `GOOGLE_MAP_TILES_KEY`, `REGRID_TOKEN` (reserved).

## Data rules

- **Observed vs estimated vs missing**: every fact stores `{source, as_of, kind}` in `re_properties.fields`. Unknown is null, never zero.
- **Merge priority**: a value a person typed (`manual`) is never overwritten by a provider. Otherwise the newest provider value is
  stored and a different earlier value from another source is kept under `conflicts` and shown.
- **Sales vs transfers**: a sale is a recorded event with a reported price; transfers without a price are counted separately.
  `arms_length` stays null unless a source reports it. Reported loan amounts are original principal, not balance.
- **Comparables**: RentCast AVM comparables are listings (asking prices) and are labelled so. None are invented.
- **Equity** is shown as unknown until a loan-balance source is connected. Value change since the last sale is not equity.
- **Score** uses property and transaction facts and the buy box only. No people's characteristics, demographics or inferred circumstances.
- **Sample data** is opt-in, labelled "(Sample)" everywhere, kept out of normal searches and exports, and can never be called.
- **Privacy**: the map payload has no owner names, mailing addresses or contacts. Owner fields need the
  *Real Estate: see owner names* permission.

## Permissions (Settings → Roles)

`workspace.real_estate` (view) · `.edit` (save, look up, analyze, lists, drafts) · `.owners` · `.approve` · `.export` · `.settings`.

## Storage

Migration `2026_12_20_000001_create_real_estate_tables` adds `re_properties`, `re_property_events`, `re_property_comps`,
`re_lists`, `re_list_members`, `re_deal_analyses`, `re_provider_usage`. Additive only; `down()` drops them.
Each workspace has its own database, so there are no cross-workspace ids to guard against; consent and outreach drafts
reuse `workspace_records` (kinds `call_consent`, `re_outreach_draft`), provider keys reuse `workspace_connections`
(kind `re_provider`, encrypted).

MySQL here has no PostGIS: areas use the indexed `(lat, lng)` bounding box, then an exact point-in-polygon check.
Measured locally with 50,000 properties: whole-area count 60 ms, clustering 75 ms, a neighbourhood 4 ms, a polygon selection
of 4,210 homes 30 ms. Move to PostGIS or vector tiles once a parcel provider brings county-scale geometry.

## API (session-authenticated, under `/admin/workspace/real-estate`)

`GET search` (bbox, filters, sort, cursor) · `GET rows` · `POST area` (ring or circle) · `POST lookup` (address, confirm) · `POST listings/import` (location, type, days, limit) ·
`GET properties/{id}` · `PATCH properties/{id}` (field, value) · `POST properties/{id}/refresh` (confirm) · `POST properties/{id}/crm` ·
`POST properties/{id}/task` · `POST properties/{id}/consent` · `POST properties/{id}/summary` · `POST properties/{id}/comps/{comp}` ·
`GET|POST properties/{id}/analysis` · `PUT properties/{id}/analysis/{analysis}` · `POST calculate` · `GET|POST lists` ·
`POST|DELETE lists/{id}/members` · `DELETE lists/{id}` · `GET lists/{id}/export` · `POST outreach/preview` · `POST outreach/drafts`.
Paid calls answer `{needs_confirmation, requests, used_this_month, monthly_limit}` until repeated with `confirm: true`.

## Outreach and compliance

Drafts never place calls. Before activating anything in BlackSync AI, have counsel review your outreach policy:
AI-generated voice is treated as artificial/prerecorded voice under the TCPA (FCC 24-17), state rules and calling hours apply,
and Fair Housing rules forbid targeting by protected class. Record only consent you actually hold.


## Free sources

- **Realtor.com listings (HomeHarvest)** — built in, no key, no per-request bill. Uses our fork of HomeHarvest
  ([blacksyncai/lead-finder-re](https://github.com/blacksyncai/lead-finder-re)), installed into the app image by the
  Dockerfile at `/opt/homeharvest` (pinned by `HOMEHARVEST_REF`; override the interpreter with `HOMEHARVEST_PYTHON`).
  PHP runs `docker/homeharvest/bridge.py` with a timeout and caches answers for 6 hours.
  - *Address lookups* try it first: value estimate, beds, baths, size, lot, year built, listing status and price, last sale and tax history. No owner of record (RentCast still supplies that).
  - *Get property details* / *Refresh* on an address-only property uses it first, then RentCast only if it finds nothing and RentCast is connected.
  - *Pull listings* (next to the search box) adds for-sale, pending, sold, for-rent or **expired & withdrawn** listings for a city, ZIP or neighborhood, up to 200 at a time. Expired means Realtor.com off-market sale listings whose MLS status is Expired, Withdrawn or Cancelled; rentals under $10,000 are left out.
  - It reads Realtor.com's public site, which may rate-limit or block server traffic; the CRM then says so and nothing else breaks. Check Realtor.com's terms for how you use the data. Every call is counted in Settings → Property data.
- **US Census address lookup** — built in, no key. Search a full street address with city and state or ZIP; it is placed on the map with its county. Address only: no owner or property facts. Some landmarks and traffic circles have no Census match.
- **HUD Fair Market Rents** — free. Create a HUD User account at huduser.gov, generate an access token, and paste it in Settings → Property data → HUD Fair Market Rents (or set `HUD_API_TOKEN`). Shown on each property as an area benchmark, not that property's rent. Cached 30 days per county.
