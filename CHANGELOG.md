# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 2.0.111 - 2026-12-25

### Fixed

- Mobile "My entries": `billingStatus=all`/`outstanding` now pass through unchanged — the values used to collapse to `open`, hiding excluded entries (meeting/overhead).
- Mobile catalog project writes with a scoped agent token now carry the validated acting user instead of rediscovering the actor from session state; the agent self-mint policy is classified in config transfer.
- Performance and cache managers are wired directly in JS.
- Spanish help and login copy corrected.

## 2.0.110 - 2026-12-17

### Fixed

- render owner display name, not raw uid, on detail view
- resync self-contained dropzone focus ring
- complete and fix Chinese (zh_CN/zh_TW) translations
- converge time-entry source schema
- allow occ app:remove in UninstallRepairFlow (pack sync)
- sync license companion-device Polish copy
- counter-gate invoicing settle actions, one primary CTA
- add missing app-side ApiTrait contract for synced TransferApiController
- name mis-cased controller alias by string; bump OCP stub to v35

### Added

- fill store descriptions + summaries to 15 locales
- deployed-tree repair gate; project picker fields for MemoCheck refcards

### Changed

- sync pending worktree changes
- resync config-transfer
- commit pending worktree changes
- resync app-feedback, config-transfer and support-us consumer copies
- refresh localized app metadata
- resync config-transfer hidden-input pin
- resync config-transfer disclosure affordance
- resync shared engine (apply locks released post-commit, REPLACE wipe in locked window)
- rewrite ZH-Hant app-store texts (summary/description)
- rewrite ZH app-store texts (summary/description)
- rewrite RU app-store texts (summary/description)
- rewrite TR app-store texts (summary/description)
- rewrite NB app-store texts (summary/description)
- rewrite DA app-store texts (summary/description)
- rewrite SV app-store texts (summary/description)
- rewrite PT app-store texts (summary/description)
- rewrite PL app-store texts (summary/description)
- rewrite IT app-store texts (summary/description)
- rewrite NL app-store texts (summary/description)
- rewrite ES app-store texts (summary/description)
- rewrite FR app-store texts (summary/description)
- rewrite DE+EN app-store texts (summary/description)
- license-page resync + app registration updates
- waive styled file picker + resynced packs
- register harmonization — cohort-aligned address forms, key-order sync
- re-sync pack drift (config-transfer/license-page/support-us)
- re-sync agent-auth pack (drift repair)
- Expose linked project identities to capture integrations

## 2.0.108 - 2026-11-26

### Fixed

- heal copy-sweep residuals and emitted-class coverage
- mint missing msgstrs for invoicing-app suite-flange msgids
- restore color-scheme pins in synced check-shell tokens
- heal post-sync dead tokens, key order, de license cell
- differentiate pt time-entry-logged template (checker r3)
- round-2 dup differentiation + license-pack parity
- heal catalog quality + transfer donor resync (r2 delta heal)
- re-sync config-transfer pack; register n() plural msgids in l10n catalogs
- ATLAS delta-reverify — pack resync, l10n parity, dead licenseI18n removal
- close untranslated gaps — license-page pack propagation, hand-translated headers, sbdlicenseops zh_TW catalog

### Added

- mobile v1 catalog API: `GET/POST /mobile/v1/projects` and
  `GET/POST /mobile/v1/customers` — licensed mobile clients (and
  integrations like the GitHub→timesheet agent) can now list and create
  catalog entries, with idempotent `clientRequestId` semantics

### Security

- hardened the mobile v1 request boundary: non-scalar JSON fields and
  non-digit project ids are rejected with 422 instead of being silently
  coerced by PHP casts (wrong-id writes, "Array" literals)
- query params on read endpoints reject array syntax (`?q[]=x`) with 422
  instead of a 500
- invalid project dates now error instead of silently storing NULL or
  normalizing impossible dates (e.g. "2026-02-30")
- add Russian (ru) catalog
- converge on shared family license page (_shared/license-page)

### Changed

- commit pending workspace changes (bulk sync)
- use generic phrasing for suite sibling references
- define --pc-mono + muted-on-tint tokens (check-shell sync)
- re-sync shared packs (config-transfer, view-components) + l10n catalog regen
- l10n: formal register + identical-gap cleanup, zh_TW vocabulary flip
- re-sync config-transfer pack + css/test tidy

## 2.0.107 - 2026-11-13

### Fixed

- form-border token on overlay dismiss + label-in-name deps
- pc-btn variant armor + overlay close/dismiss armor
- parity roster covers zh_CN/zh_TW + shipped-vs-roster guard
- catalog + translate 89 transfer-pack runtime strings
- re-sync pack — promote <=480px sheet rule to dialog.pc-dialog
- margin:auto on pack dialog — NC core reset uncenters top-layer dialogs
- sync config-transfer pack — schema cache, file-input specificity, sheet clip
- sync config-transfer pack — positional t() interpolation
- nl beheerder dependents + pl german-cell repair + plural mirrors
- tr app-keywords cell translation — complete tr catalog
- common components/entity-picker + l10n parity
- register widget-snapshot inside routes array + CSRF parity
- org user search never offers deactivated accounts

### Added

- config & data transfer — encrypted test→prod pack
- widget-snapshot endpoint

### Changed

- settings sections list covers transfer
- stub covers transfer section URL
- pack re-sync — replace-confirm token width (cramped_form_controls)
- l10n: zh-Hant/zh_TW catalog + locale wiring
- l10n: complete translations across the app language set

## 2.0.106 - 2026-11-06

### Changed

- Internal improvements and maintenance.

## 2.0.104 - 2026-10-25

### Fixed

- strip zero-width doubled tokens, repair donor bleed, catalogue plurals
- mobile-owns-768 media boundary migration + stale test literal + mutation baseline guard
- select centring, error-state paint, modal focus restore, media-boundary normalization
- delegate JS regen to app canonical emitter
- dark-theme accent-ink token + e2e user-state reset
- local-day export filename + license valid-until; add pt to l10n regen list
- wrong-sense/dup-token MT corrections + e2e instance-lock harness
- Fix stale Nextcloud version range in store descriptions (32–34 → 32–35)

### Changed

- sync canonical runtime-scan, sync and regen tooling
- repoint stale icon-host comment after donor-css removal
- remove dead donor ProjectControl stylesheets (8 files, 4.5k LOC)
- assert intro substitutes %s, never literal (shared pack re-sync)
- normalize tarball modes + host-side signature audit (GH #47)
- catalog sync
- seal projectcheck 3.5.15 — NavGate, native dialogs, landmark uniqueness, probe preflight
- upgrade-backup integration hardening; l10n sync
- uninstall-purge family — drop UpgradeBackupStateGuard + fleet sync
- l10n: escape literal % as %% in .json values (PHP vsprintf safety); fix untranslated/case-only values

## 2.0.103 - 2026-10-10

### Changed

- shared app-feedback render (focus-ring + toast-dedup SSOT)
- Atlas farm v3.5.15: projectcheck exit_met seal

## 2.0.102 - 2026-10-04

### Fixed

- API hardening: stricter request validation and error paths.
- Localization fixes.

### Changed

- Atlas v3.5.14 verification pass: expanded contract coverage; store screenshot URLs corrected.

## Unreleased

### Fixed

- **Files sidebar listener:** removed the `LoadSidebar` registration and the dead `LoadSidebarScripts` listener. It requested `js/sidebar.js` + `css/sidebar.css`, which do not exist in the package, so `jsresourceloader` logged a level-3 "Could not find resource" error on every Files page load (#13).

## 2.0.101 - 2026-09-16

### Fixed

- **Mobile companion bootstrap:** restore `projectcheck.companion.min` (and `serverNow`) in `/mobile/v1` bootstrap. The 2.0.100 packaging pass dropped the floor advertisement and hard-blocked official ProjectCheck Mobile against licensed servers.
- **Project file API:** map `PermissionDeniedException` to HTTP 403 instead of generic 400/404.
- **Mobile booking:** atomic create + idempotency, entry-list `hasMore` pagination signal, and `serverNow` on rate preview so companions stay calendar-aligned.
- **Symfony Console (NC35):** `CleanupCommand::execute()` declares `: int`.

### Changed

- **Nextcloud:** `max-version` raised to **35** (current stable **35.0.0**).
- **Get the App:** dedicated `/get-the-app` page route for the store / companion CTA.

## 2.0.100 - 2026-09-10

### Fixed
- Unified search ranking no longer calls private SearchResultEntry APIs (Nextcloud compatibility).
- Atlas residual coverage / UX hardening (offline, dialogs, farm proofs).

### Changed
- Packaging release for apps.nextcloud.com (integrity-signed archive + App Store signature).

## 2.0.99 - 2026-08-25

### Fixed (Dashboard — ProjectCheck desklet not loading)
- Honour widget `limit` in `getProjectsByUser` (was returning 100+ rows + N+1 budget lookups and hanging the dashboard)
- Fix scrambled `WidgetItem` / swapped `WidgetButton` constructor args (links were budget text; buttons showed labels as URLs)
- Implement `IAPIWidgetV2` + empty states, absolute URLs, theme-safe `app-dashboard.svg` + `desklet-nextcloud.css`
- Keep legacy widget id `projectcontrol-projects` so existing dashboard layouts keep the desklet

## 2.0.98 - 2026-08-19

### Improved

- **Feedback footer UX:** cleaner layout and interaction for the in-app feedback footer.

### Changed

- **l10n glossary alignment:** corrected wrong translations and standardised button labels across all shipped locales to match the cross-app glossary.
- **Help, Support & Us / Get the App:** WCAG 2.1 AA hardening and translated footer copy for all website footer locales.
- **CI:** collapsed GitHub Actions to a single PHP syntax-only smoke job; full test suites stay local.
- **Nextcloud:** `max-version` remains **34** (current stable **34.0.3**).

## 2.0.97 - 2026-08-13

### Fixed

- **App Store `info.xml` language codes:** store listing `summary` / `description` use `lang="pt-br"` (App Store XSD enumeration). In-app catalogs remain `l10n/pt_BR.*`; only the store metadata attribute changed.

## 2.0.96 - 2026-08-13

### Added

- **Brazilian Portuguese (pt_BR):** full UI catalog (`l10n/pt_BR.json` / `pt_BR.js`) with printf/named-placeholder parity, product-name preservation, and `nplurals=2` plural rule. Regional locale codes `pt_BR` and `pt-BR` resolve via `JsL10nCatalogBuilder`. Store listing summary/description in `info.xml`.

### Fixed

- **l10n parity:** backfilled eight CustomerCheck CRM-link strings into fr/es/da/nl/it/pl/sv/nb so all locale catalogs share the same msgid set as English.
- **Locale file resolution:** hyphenated regional tags (e.g. `pt-BR`) now map to underscore catalog files (`pt_BR.json`).
- **Time entry unit mocks:** rate-resolution tests stub `canUserAddTimeEntryForProject` (parity with create ACL).
- **Version files:** `appinfo/version` aligned with `info.xml` / `package.json`.
- **Lucide catalog:** register `arrow-down` and `check` used by the project form (audit gate).

## 2.0.95 - 2026-08-10

### Fixed

- **Project edit save (Nordhues):** full-form updates no longer fail for name, description, dates, status, priority, or category when a legacy project already has a budget with hourly rate 0. Empty capacity is display-only (not submitted); decimals are staged via `ProjectFormPayload` / `FormDecimal` before merge so `""` never hits MariaDB DECIMAL columns.
- **Budget changes without a rate:** still rejected with a clear message when the user changes budget/rate into an invalid project-rate state; the edit form shows an on-page error banner (no silent redirect to the list) and a pricing gate callout.
- **Create parity:** `createProject` stages the same full-form payload (empty decimals → 0) before validation/insert.
- **API update:** invalid decimal payloads return HTTP 400 instead of bubbling to a 500.
- **Error reflection (Argus):** `toSafeProjectErrorMessage` no longer allowlists broad `/Cannot …/` / `/must be …/` patterns that could echo MariaDB/PDO text; known validation strings only; user-facing messages clipped to 280 chars (incl. query `error_text` on the form).
- **Service-layer authz:** `updateProject` re-checks session + `canUserEditProject` after terminal-state guards (defense in depth); **optimistic concurrency** via `updated_at` predicate (conflict if another writer won).
- **Create + files:** file upload failure no longer reports total create failure (orphan + duplicate risk); success with warning / `created_files_partial` banner.
- **Time entry create ACL:** `createTimeEntry` requires `canUserAddTimeEntryForProject` (parity with mobile/AZC — closes PROJECT_MEMBER bypass via access-only).
- **Mobile idempotency:** orphan cleanup failure returns HTTP 409 (never “success” while a billed duplicate may remain).
- **Companion booking (soft-priced projects):** mobile API promotes `rate_unresolved` as a stable error code on rate preview and create/update so companions can show a clear preview/save failure instead of a generic seat message.
- **Team member null rates:** nullable `hourly_rate` binds with `PARAM_NULL` (not empty string) on member insert/reactivate.
- **HTML/API create double-submit:** `pc_form_nonce` / `Idempotency-Key` mapped via `FormSubmitIdempotencyService` (**`ILockingProvider` exclusive lock** + distributed cache replay); create-in-progress surfaces a safe localized error.
- **Activity audit:** `logProjectCreated` / `logProjectUpdated` on web + API create/update (best-effort; allowlisted field names only).
- **DoS brake (Zeus):** web `TimeEntryController`, `CustomerController`, and `EmployeeController` mutating endpoints carry `UserRateLimit` (parity with project + mobile).
- **DoS brake (Argus):** project **delete** / **team** mutators (`addAllTeamMembers` 10/min; delete family 20/min; other team ops 60/min) and `ProjectMemberController` remove paths carry `UserRateLimit`; contract tests extended.
- **License mutators (Argus):** `LicenseController` apply/remove/assignSeat/removeSeat carry `UserRateLimit` (admin DoS brake).
- **Create idempotency (Argus):** after a successful insert, cache persist failures no longer clear the nonce mapping (prevents duplicate projects on refresh); mapping write is verified with one retry.
- **Locked pricing UX:** when time is already logged, show one clear “Current method” summary instead of three faded disabled radio cards (fixes unreadable contrast and broken radio chrome).
- **Invoicing list cell:** compact settlement progress uses a single wrapping line (`0% paid · 0% invoiced or paid`) + bar instead of two overflowing stat cards.
- **Create validation UX:** HTML5 `invalid` events open the enclosing advanced `<details>` so closed classification fields cannot trap the user.
- **Safe required-field errors:** only allowlisted keys (`name`, `short_description`, `customer_id`) map to localized labels; unknown `Field '…' is required` strings fall back (no snake_case leak).

### Changed

- Status on the edit form is a first-class save field again (hint updated); overview “Change status” remains available. Locale decimal commas (`1,50`) are accepted by `FormDecimal`.
- **Bachus form UX:** exactly **one** primary action — sticky **Save project**. Removed the second mid-form Save after quick-add (replaced with secondary “Go to Save” helper), demoted team CTA from primary button to a text link, collapsed the 4-step create wizard into one tip line, and unified create/update labels to “Save project”. Quick-add focuses footer Save (Go to Save remains a nearby helper); double-submit / double quick-add guarded client-side.
- **Bachus density pass:** create form keeps Basics above the fold; schedule/status, short description, classification, pricing, and budget sit in closed `<details>` (open on edit). Short description is optional (auto-fills from name client + server). Detailed description, portfolio stats, year-by-year, and time-entry budget impact are opt-in disclosures. Quick-add focuses footer **Save project**. Project detail section CTAs (files / log time / team) are secondary so header Edit stays the clear primary. Time-entry rate/total is collapsed; form errors sit above Submit. List notices use `role="status"` / `role="alert"`.
- **Rate limits:** `store` / `apiStore` (30/min) and `update` / `updatePost` / `apiUpdate` (60/min) carry `UserRateLimit`.

### Tests

- Unit: `FormDecimal` locale commas; `ProjectFormPayload` full-form vs API staging (whitespace / explicit zero); safe error message non-leak; mutating endpoint rate-limit contract; `FormSubmitIdempotencyService` claim/replay/release; activity create/update audit; create-form `pc_form_nonce` contract; locked pricing and settlement progress template contracts.
- Integration: soft pricing name/status save; budget change without rate rejected; omit `available_hours` still saves; create with empty decimals.
- Mutation gauntlet extended (partial-API omit; form create idempotency); JS contract for creating/submitting guards; E2E capacity display-only + pricing gate + cost-pricing workflows (open advanced create panels before fill).
- **`npm run e2e:auth`:** actually invokes global setup (previously only loaded the module and exited).

## 2.0.94 - 2026-08-07

### Fixed

- **Form focus jump (desktop):** selecting dropdowns, date fields, or text inputs no longer yanks the page. The soft-keyboard helper (`keep-focused-visible`) only scrolls when the on-screen keyboard has shrunk the visual viewport, skips non-IME controls (select/checkbox/date/time), uses `scrollIntoView({ block: 'nearest' })` instead of `center`, and clears leftover IME padding when the keyboard closes.
- **Validation / form messages:** first-error and status message scrolls use `nearest` (with reduced-motion respect) and focus errors with `preventScroll` so long forms stay calm.
- **Global smooth scroll footgun:** `html { scroll-behavior }` defaults to `auto` so CSS does not amplify programmatic focus scrolls.

### Tests

- Keep-focused unit + fleet contract + mutation gauntlet (desktop gate, select skip, nearest-only, keyboard-close pad clear).
- E2E: time-entry create focus must not change window/`#app-content` scroll; UX journeys + axe smoke remain green.

## 2.0.93 - 2026-08-06

### Fixed

- **Project customer reassignment:** empty `available_hours` / decimal fields no longer abort the whole project UPDATE (MariaDB empty DECIMAL), so changing the customer on edit persists correctly even with zero budget.
- **Danger / delete actions (WCAG 1.4.3):** solid danger buttons and row delete controls use `--color-element-error` via `--pc-danger-fill` (not pale `--color-error` with on-fill text), so trash/delete stays readable in Light, Dark, and High Contrast.
- **Empty progress tracks:** list progress cells no longer render a blank 0% bar; they show “No hours logged yet” until consumption is greater than zero.

### Changed

- **Project type icons:** Lucide chips replace emoji glyphs across projects, dashboard, and related views (theme-safe).
- **Project form quick-add customer:** secondary “Add to list” plus a clear next-step Save control so quick-add no longer competes with the primary Create/Update action.

### Tests

- FormDecimal / customer-reassign integration + mutation gauntlet; ProgressCellPresentation unit + mutation; danger-button and type-chip CSS/theme contracts; theme × viewport axe and UX journey E2E coverage expanded.

## 2.0.92 - 2026-08-04

### Fixed

- **Project file upload / multi-word routes (GitHub #8):** route controller segments now use underscores (`project_file`, `time_entry`, `project_member`) so Nextcloud resolves `ProjectFileController` / `TimeEntryController` / `ProjectMemberController` instead of the non-existent `ProjectfileController` (Linux PSR-4). All `linkToRoute` call sites updated; contract + container resolution tests and a mutation gauntlet added. Companion `/mobile/v1/*` paths stay on `mobile#` / `MobileController` (web rename is isolated); server↔companion route parity contract + client URL contract cover the full surface.
- **Project file upload redirect:** non-AJAX upload success/error redirects always use `linkToRoute('projectcheck.project.show')` — client-supplied `redirect` parameters are ignored (open-redirect hardening now that uploads resolve again).

## 2.0.91 - 2026-08-03

### Added

- **Inline customer quick-add** on the project form: create and select a customer without leaving the page (keeps draft fields); full customer form link for email/address.
- **Grouped app navigation** (`pc-nav`): Overview / Work / Governance sections with short hints, Lucide icons via `IconCatalog`, and clearer empty-state guidance on list and time-entry pages.

### Changed

- Sidebar shell uses main background (the mobility app parity) instead of a dark fill; theme/CSS compliance contracts and UX journey e2e coverage expanded.

## 2.0.90 - 2026-08-02

### Added

- **the invoicing app unpaid strip** on project detail: when the invoicing app exposes `CrmInvoiceReadFacade::summarizeUnpaidByPcProject`, shows remaining €, open invoice count, and overdue count (soft feature-detect; never invents amounts). Clarifies that ProjectCheck “Not yet paid” is open + invoiced hours still unpaid in ProjectCheck.

## 2.0.89 - 2026-07-31

### Changed

- **In-app Settings:** multipage `/settings/{section}` (Access, App admins, Defaults, License, Support us) per SETTINGS-PAGES-STANDARD; `/settings` redirects to Access; scoped `savePolicy` (`settings_section`) so Access/Admins/Defaults saves cannot wipe sibling lists; NC admin mega-form kept with `settings_section=all`.

### Security / integrity

- Unknown `settings_section` values are rejected with HTTP 400 (never coerced to full `all` wipe).
- NC Administration Support CTA deep-links to `/settings/license` (not `/settings#…` after redirect).
- In-app settings load policy/license scripts only on the sections that need them.
- Multipage Access/Admins/Defaults demote duplicate panel H2s (page H1 remains the title).

## 2.0.88 - 2026-07-31

### Changed

- Packaging release: bumped version for App Store / GitHub republish; confirmed Nextcloud `max-version` **34** against latest stable **34.0.2**.

## 2.0.87 - 2026-07-30

### Added

- **Public `/health` probe** for mobile login reachability and ops (no version fingerprint; advertises `mobileApi: true`). App-access ACL does not block this public endpoint.

## 2.0.86 - 2026-07-27

### Fixed

- **Schema repair:** runtime/post-migration ensurer now creates `pc_mob_idem` (same path as license tables) so a marked-complete migration without the table cannot brick SchemaGuard / all ProjectCheck HTTP.
- **Mobile settlement list:** returns `hasMore` + `limit` when the outstanding list is truncated at 200 entries (no silent incomplete AR view).
- **Mobile settlement apply:** response no longer invents `totalHours`/`totalAmount` zeros after apply (counts only; money stays on preview).
- **Project list settlement filter:** stop TypeError on PHP 8.4 when filtering `?settlement=outstanding` (named parameters are IParameter objects, not strings).
- **License panel:** stop claiming the mobile app is “coming soon” — seats copy matches `MOBILE_APP_STATUS = available`.
- **Settings page crash:** `LicenseUiStrings::forPanel()` no longer calls `$l->t()` with `%1$s` placeholders and zero arguments (PHP 8 / Nextcloud LazyL10N vsprintf fatal).
- **User delete DI:** `UserDeletedListenerTest` mocks `MobileIdempotencyMapper` so seat + idempotency cleanup stay covered after mobile v1.1.
- **Icon gate:** `IconCatalog` includes every template `data-lucide` name; Lucide validator uses `rg --no-filename` so path prefixes cannot false-fail.
- **Audit gates:** PHPUnit prefers Docker `nextcloud` service when the host has no MariaDB socket.
- **A5 analytics:** yearly/productivity cost aggregates use `SUM(ROUND(hours * rate, 2))`; user totals use `Money::mul`; rollups no longer float-add costs.
- **A6 mobile:** resolve-hourly-rate is self-only (parity with web), blocking teammate rate preview leakage.

## 2.0.85 - 2026-07-27

### Added

- **Mobile v1.1 settlement API** (PC2 seat-gated): list settleable outstanding entries, per-entry billing transitions, project settle preview/apply — ACL via `canUserSettleProject` (managers / creators / admins).
- **Offline create idempotency:** `clientRequestId` on `POST /mobile/v1/time-entries` backed by `pc_mob_idem` (unique per user) so queue retries never double-book.
- Bootstrap advertises `capabilities.{settlement,offlineCreate,push}`, `pushAvailable` (notifications app), and `canSettle`.
- **Push / bell notifications** when a settler changes someone else’s entry billing status (`Notifier` + `NotificationService`).

### Security

- Settlement list filters by settleable project scope then re-checks `canUserSettleProject` per row (defence in depth against IDOR).
- Mobile settlement mutations require the same Basic/Bearer or CSRF channel as other mobile writes.

## 2.0.83 - 2026-07-26

### Added

- **ProjectCheck Mobile JSON API** under `/mobile/v1/*`: bootstrap (PC2 envelope + seat state), bookable projects, hourly-rate preview, and CRUD for the caller’s own **open** time entries.
- **License gate** for mobile routes only (`license_missing` / `license_expired` / `seat_required` / `seat_limit_exceeded` → HTTP 402). Web UI remains ungated.
- Bootstrap `licensing.mobile.{enabledForUser,expiresAt}` for official companion LicenseGate / Settings copy.
- Admin docs: `docs/Admin-License.en.md`, `docs/Admin-License.de.md`.

### Changed

- `LicenseService::MOBILE_APP_STATUS` is now `available` (companion API shipped).
- `LicenseService::gateState()` exposes seat-within-limit ranking for the mobile gate.
- `LicenseService::assertMobileAccess()` uses the same gate codes as `MobileGateService` (no divergent `NO_MOBILE_SEAT` mapping for over-limit seats).
- Removing a license clears all mobile seats in the same transaction (no orphan seat rows).
- Deleting a Nextcloud user frees that user’s mobile seat (seat accounting / GDPR).

### Fixed

- Seat-limit exceeded now returns `seat_limit_exceeded` consistently on the assert path.

## 2.0.82 - 2026-07-26

### Added

- **Polished license admin panel** at `#projectcheck-license` (server admin form and in-app settings): status badge, valid-until, an accessible seats meter (`role="meter"`), a 30-day expiry callout, and a PC2 key paste/save/remove flow with a focus-trapped confirm dialog before removing a license.
- **Mobile seat management UI:** an accessible combobox to search Nextcloud users and assign named seats, plus a seat table with per-row removal — all rendered with `textContent` (never `innerHTML`) to keep display names XSS-safe.

### Changed

- License panel now renders from shared SSR data (`LicenseService::status()` / `listSeats()`) wrapped in `try`/`catch` so the settings page never fatals if the license schema is missing mid-migration.

## 2.0.77 - 2026-07-17

### Added

- **Shared list filter toolbar:** projects, customers, employees, and time entries use one equal-width filter grid (search beside the selects) with consistent select chrome, visible labels, and theme-safe focus styles (WCAG 2.1 AA).
- **Theme-safe productivity / project-type year panels:** reusable partials and CSS tokens so analysis blocks stay readable in light, dark, and high-contrast themes.

### Changed

- **Settlement summary strip:** borderless single-line metrics row under the time-entry filters; bulk settlement bar matches the same chrome.
- **Icons:** Lucide / `currentColor` masks replace fragile Nextcloud `icon-*` + white-stroke tiles so budget alerts and list chrome render correctly across themes.
- **Nextcloud compatibility:** `max-version` kept aligned with current stable server major **34**.

### Fixed

- **Settlement bucket math:** outstanding (not yet paid) is computed with decimal-safe `Money` addition in the billing service; mapper/recompute accumulate when legacy status labels normalize to the same bucket so totals cannot be silently overwritten.
- **Broken CSS selectors** from earlier icon migration (orphan braces / truncated rules in list and dashboard stylesheets).

## 2.0.76 - 2026-07-17

### Added

- **Filter-mode settle on time entries:** when Settlement is filtered to an exact status (Open / Invoiced / Paid / Not billable), settlers can preview and apply the change to every matching entry across all pages (preview token, 500 cap) — not only the current page selection.
- **Project close-out wizard:** “Close out (invoice, then mark paid)…” runs the honest two-step path with a fresh preview after invoicing (no `open → paid` shortcut).
- **Settlement progress %:** projects and customers show paid / invoiced-or-paid shares of chargeable hours (stacked bar + export columns), derived from existing counters.

### Fixed

- **Project settlement list filter:** unknown `settlement=` URL values now match **nothing** (fail closed), consistent with the customer settlement filter — typos no longer silently show every project.
- **List tables / associated projects layout:** responsive full-width grids and scroll containment so project tables and customer project cards no longer clip or stretch oddly on desktop.
- **Dialog and section action buttons:** flat Nextcloud-style footer/header actions without legacy gradient/lift chrome.

## 2.0.75 - 2026-07-17

### Added

- **Settlement tracking:** time entries carry a billing status (`open` / `invoiced` / `paid` / `excluded`); projects and customers show derived invoicing posture and outstanding hours/amounts from transactional counters. Admins and project managers can settle entries (single + bulk) and run project-level “invoice all open” / “mark all invoiced paid” actions. Customer list/detail and the dashboard (settlers only) surface outstanding AR with filters and deep links. After upgrade, migration + repair recompute counters and promote project creators to the Manager role — operators can re-run with `occ projectcheck:settlement-recompute`.
- **Richer list exports:** projects, time entries, customers, and employees can now be exported as **CSV** (Excel-friendly) or **JSON**. A clear Export menu next to the filters lets you pick the format; the download always respects the active filters (and project sort order), covers every page, stays scoped to what the user may see, and remains rate-limited.
- **Customer and employee export:** new export endpoints and buttons on the customers and employees lists (parity with projects and time entries).
- **Export settlement columns:** time-entry, project, and customer exports include settlement posture / billing status and outstanding figures.

### Security

- **Time entries by project:** `getForProject` now filters with `canUserViewTimeEntry` so ordinary Members no longer receive teammates’ hours, rates, or settlement fields (Managers / global viewers still see the full project set).
- **Customer AR scope:** Managers’ customer outstanding rollups sum **settleable** projects only (not every project they merely Member on), matching the dashboard scope and blocking lateral AR enumeration.
- **Preview tokens:** filter-mode settlement confirms claim the nonce atomically (`IMemcache::add`) after the recount, so concurrent double-submit cannot both apply.

### Fixed

- **Schema guard:** HTTP traffic no longer treats “core tables exist” as ready when settlement counters have not been bootstrapped (`settlement_counters_ready`); runtime repair now runs the settlement ensurer/recompute path.
- **Overhead backfill:** open, never-billed entries on overhead project types are marked `excluded` during settlement bootstrap / `occ projectcheck:settlement-recompute`.
- **AZC delete race:** concurrent content edits on unlocked rows are reported as a conflict (409), not misclassified as a billing lock.
- **Content updates:** owner/AZC guarded updates no longer write `billing_status` (settlement remains on the billing service path only).
- **Customer settlement filter:** unknown filter codes match nothing instead of everything.
- **UX / a11y:** settlement checkbox hit targets are 44×44px; project list outstanding copy spacing fixed; EN/DE settlement action strings completed.

### Changed

- **Shared export builder:** `ListExportService` centralises CSV/JSON serialisation for all list exports (formula sanitisation, currency headers, English column names for CSV, numeric values for JSON).
- **Export UX hardening:** list pages receive a dedicated `exportUrl`; templates fail closed if the URL is missing; the menu restores focus after choosing a format, sanitises download filenames, rejects cross-origin export URLs, and surfaces rate-limit (429) errors clearly.
- **Streamed file downloads:** list exports return `DataDownloadResponse` (raw CSV/JSON with `Content-Disposition: attachment`) instead of wrapping the whole file in a JSON body. CSV gets a single server-side UTF-8 BOM; responses send `Cache-Control: no-store`, row-count/format headers for the toast, and refuse exports above 100 000 rows with a clear 422.

## 2.0.74 - 2026-07-16

### Added

- **Project export:** the project list can be exported to CSV via a new Export button next to the filters (parity with the time-entry export). The export honours the active search, status, priority, project-type, and customer filters plus the current sort order, always covers every page, is scoped server-side to the projects the user may see, and is rate-limited like the time-entry export. Columns: name, customer, type, status, priority, category, tags, start/end date, total/used/remaining budget, budget-used %, hours logged, remaining hours, hourly rate, pricing mode, short description, created by/at.

### Fixed

- **Time-entry export:** the CSV no longer contains a double UTF-8 BOM (server and client each prepended one, leaving a stray zero-width character in the first header cell for some spreadsheet parsers); the success toast no longer counts the header line as an entry and uses a proper translatable message instead of concatenated fragments.
- **Routing:** `/projects/search` and `/projects/filter` were unreachable because the `/projects/{id}` wildcard was registered first and swallowed them; static project routes are now registered before the wildcard.

### Changed

- **Shared CSV helper:** new `Util\Csv` centralises cell quoting and formula-injection sanitisation for all exports; sanitisation now also neutralises leading tab/CR characters that some spreadsheet parsers skip before formula detection.

## 2.0.73 - 2026-07-16

### Fixed

- **Project budget edits:** saving a project no longer fails with a generic error when the input is rejected server-side. Users now see the actual, localized reason (for example: hourly rate required when the project has a budget and uses one rate for the whole project, or budget too low for the hourly rate).
- **Same-day project dates:** projects with the same start and end date are accepted again; the server now matches the form's "end date must be on or after the start date" rule instead of rejecting equal dates.
- **Project form:** the edit form flags a missing/zero project hourly rate before submitting when the project has a budget and uses the one-rate-for-the-whole-project pricing method (a pre-filled rate of `0.00` previously slipped past the browser's required check).
- **l10n:** completed missing translations for the time-entry deletion hint and the start-date validation message in fr/es/da/nl/it/pl/sv/nb.

## 2.0.72 - 2026-07-15

### Added

- **Shared list panels:** new `list-table.css` and `stats-panel.css` unify filters, data tables, footers, and summary panels across time entries, projects, customers, and employees.
- **Time entry delete from edit/detail:** delete URL wired on the time entry form and detail pages with the shared deletion modal.

### Fixed

- **Time entry ownership checks:** `TimeEntry::isOwnedBy()` uses a timing-safe compare for access control on show, edit, update, and delete.
- **Stylesheet loading:** shell, layout, and mobile-nav CSS load as linked stylesheets (via `EnrichTemplateNavigationContext`) instead of `@import` in `app.css`, so theme tokens apply reliably.

### Changed

- **Page header:** inline breadcrumbs, meta strips, and action button styling aligned across list and detail pages.
- **Time entries UI:** refactored list JavaScript (shared hour formatting, export guard, row action icons, deletion modal integration).
- **Time entry form:** refreshed layout and styling consistent with the shared panel system.

## 2.0.71 - 2026-07-11

### Added

- **Upgrade backup:** Pre-migration repair step snapshots ProjectCheck data before schema migrations run; `occ projectcheck:upgrade-backup` for manual backups and restore workflows.

### Fixed

- **Disable vs uninstall:** `UninstallRepairFlow` preserves tables when the app is disabled (including auto-disable during server upgrade); data is dropped only on explicit app removal.
- **Project list filters:** Qualified SQL column names fix filtered project queries on some database backends.
- **Admin settings:** ProjectCheck settings moved to the Additional settings section (fixes broken sidebar icons in Nextcloud 34).
- **Upgrade safety:** Repair-step classes registered in `Application.php` to prevent `ArgumentCountError` during `occ upgrade`.

### Changed

- **UI:** Shared page header section and refreshed list view l10n.

## 2.0.70 - 2026-06-12

### Fixed

- **Data loss after Nextcloud upgrade:** `UninstallDropTables` preserves tables on disable (including auto-disable during server upgrade). Tables are dropped only on explicit app removal (`occ app:remove` or Apps settings uninstall), not on a second disable. Re-enabling after upgrade keeps existing data.

## 2.0.69 - 2026-06-04

### Changed

- Release metadata aligned with the latest stable Nextcloud 33 server line (`max-version` verified against upstream).

## 2.0.68 - 2026-06-01

### Changed

- **Mobile layout:** responsive CSS converted to mobile-first `min-width` breakpoints across shell, navigation, projects, time entries, settings, and shared components; desktop (≥1024px) layout preserved.
- **Mobile navigation:** replaced the core floating menu toggle with an in-page **Menu** button in the page header and a slide-in drawer (no dimming backdrop); drawer sits below the Nextcloud header with focus trap and Escape / tap-outside to close.

### Fixed

- **Shell layout:** page title and main content stack correctly above each other on desktop (fixes flex row regression on `.pc-shell` pages).

## 2.0.67 - 2026-06-01

### Added

- **Time entries list:** summary panel below the table shows total hours for all entries matching the active filters (same scope as export), plus a per-page subtotal when results are paginated. Totals update after deleting a row; server uses `SUM(hours)` with the same filter logic as count/export.

## 2.0.66 - 2026-06-01

### Fixed

- **Employees list at `/employees/all`:** reserved slug `all` (and `index` / `list`) no longer hit the detail route; redirects to the employee index so the table and layout render correctly.
- **Navigation links:** sidebar URLs (`dashboard`, `employees`, etc.) are injected on every ProjectCheck page so templates do not rely on hard-coded paths.

## 2.0.65 - 2026-05-31

### Fixed

- **Employee detail page crashed for admins:** hourly rate section called non-existent `OCP\Util::getLocale()`; now uses injected `htmlLang` like other date fields.
- **Hourly rate workflow:** locale-aware rate history display, client-side validation, future-date guard on effective-from, read-only rate history for removed accounts, and API rejection when adding rates for deleted users.

### Changed

- **Employee hourly rate section:** clearer layout, WCAG-oriented form structure (fieldset, hints, table caption), and responsive styling aligned with project team rate UI.

## 2.0.64 - 2026-05-30

### Fixed

- **Search field magnifier sat at the top of the input:** global `.lucide-icon-host { height: 1.125em }` overrode the search icon’s full-height positioning. The search icon host now uses `height: auto` with `top`/`bottom: 0` so it centres on the input. Moved the screen-reader hint outside `.employees-search` so it cannot affect layout.

## 2.0.63 - 2026-05-30

### Fixed

- **Employees table metric icons misaligned:** hours, revenue and rate cells now wrap icon + value in `.employees-metric` (inline-flex, centred on the cap-height). Replaces `inline-block` / `vertical-align: middle` rules that left clock, euro and trending-up glyphs high or low relative to the figures.

## 2.0.62 - 2026-05-30

### Fixed

- **Button icons sat below their labels:** hydrated icons render as `<i class="lucide-icon"><svg class="lucide-icon">…</svg></i>`. Global `vertical-align: baseline` left the SVG at the bottom of the host box (e.g. “View Details”). Icon hosts are now flex-centred (`lucide-icon-host` class from `icons.js`, with CSS fallbacks for direct-child `<i data-lucide>` in buttons).

## 2.0.61 - 2026-05-30

### Fixed

- **Revenue icon showed a flame, not a euro:** the shared `euro` icon used the Lucide *flame* path. Replaced it with the correct euro glyph, fixing the employees revenue column (and every other `icon-money-custom` usage).
- **Search magnifier misalignment:** the input icon inherited the global `-2px` icon nudge and was centred with a `transform`, leaving it visibly off. It now sits in a full-height flex box (perfectly centred on both axes) with the input's left padding matched to the icon box width.
- **Button icon/label alignment:** button glyphs now render as block SVGs with the `-2px` nudge neutralised, so the icon centres on the label cap-height.

### Changed

- **Search and table now share one panel:** the search toolbar, the ranked table and the pagination footer live in a single card (header → body → footer) instead of three stacked sections. The no-match empty state renders inside the same panel; when there is no data and no active search, a single clean empty card is shown without a pointless search box. Removed orphaned `.employees-filters--accessible` CSS.

## 2.0.60 - 2026-05-30

### Fixed

- **Employees page rendered unstyled:** the table and search CSS was scoped to an `.employees-page` wrapper that no longer existed in the DOM, so none of it applied. Rules are now scoped to the real `.pc-app--employees` shell class (matching the time-entries convention). The page-actions block also had an unclosed `<div>` that broke the layout; the markup is now balanced.
- **Team Overview totals were wrong with pagination:** the overview cards summed only the current page. Totals (employees, hours, revenue) are now computed server-side across the full, search-filtered result set.
- **Wrong empty state for no search matches:** searching with no results showed "No employees have logged time entries yet" instead of a dedicated "No employees match your search" state with a reset action.
- **Rank restarted on each page:** ranks are now continuous across paginated pages.
- **Search hardened:** non-string `search` params (e.g. `?search[]=`) are coerced safely before filtering.

### Changed

- **Employees page UX & accessibility (WCAG 2.1 AA):** native GET search `<form>` that works without JavaScript; labelled, keyboard-scrollable table with row headers and `scope` attributes; responsive stacked-card layout on small screens; decorative icons hidden from assistive technology; accessible per-row "View details for …" labels; visible focus styles and 44px touch targets. Added `search`, `search-x` and `rotate-ccw` icons to the shared icon catalog.

## 2.0.59 - 2026-05-30

### Fixed

- **Deletion modal close crash:** `ProjectCheckModalA11y.detach()` no longer re-enters `closeDeletionModal()` with a null `currentModal` reference.
- **Dependency load errors:** impact fetch handles non-JSON and HTTP error responses instead of throwing parse errors.
- **Customer delete with projects:** delete action available for editable customers; modal enforces cascade/reassign when projects exist; clearer server error messages.
- **Strategy radio layout:** overrides Nextcloud core `input { width: 130px }` so radios align inline with labels.

## 2.0.58 - 2026-05-30

### Fixed

- **Customer delete 403:** list template now substitutes `CUSTOMER_ID` in `data-delete-url` (same as show/edit links); JS resolves the placeholder before opening the deletion modal.

## 2.0.57 - 2026-05-30

### Fixed

- **Project delete returned 400** on active projects with team members: removed a guard that contradicted the deletion modal’s cascade (time entries and members are removed in the same transaction). Uploaded project files are purged before the project row is deleted.

## 2.0.56 - 2026-05-30

### Fixed

- **All destructive UI actions** now use `POST` + `FormData` `requesttoken` (files, employee project unassign, customers legacy path); removed remaining `DELETE` fetch paths in time-entries, project files fallback, and unreliable `_method=DELETE` on customer delete.
- **Deletion modal:** normalizes delete URLs for customers, files, and employee unassign; delete button gets an explicit `aria-label`.

### Added

- Routes/controllers: `projectfile#deletePost`, `employee#unassignProjectPost`.
- `ProjectCheckApi.postDelete()`; `del()` delegates to POST delete for CSP/CSRF safety.

## 2.0.55 - 2026-05-30

### Fixed

- **Project/time-entry/member deletion:** mutating deletes use `POST` + `FormData` `requesttoken` (`/projects/{id}/delete`, `/time-entries/{id}/delete`, `/members/{userId}/remove`) instead of `DELETE` with token in the query string (Nextcloud CSRF returned 400).
- **Deletion modal:** success path no longer shows a follow-up error toast after a successful delete.
- **Service worker:** register only on `/apps/projectcheck/` pages over HTTPS or localhost (avoids insecure registration when assets load from `custom_apps`).

### Changed

- **Templates:** project-detail team removal and time-entry detail use POST delete routes.

## 2.0.54 - 2026-05-30

### Added

- **Security tests:** controller tests ensure rate-resolution JSON never echoes raw `RateResolutionException` text (`ProjectController`, `EmployeeController`).

### Verified

- **221 PHPUnit** and **audit gates** (l10n, DB naming, Lucide) pass on host.
- **31 Playwright smoke/workflow tests** pass against Docker (`e2e/run-smoke.sh`).

## 2.0.53 - 2026-05-30

### Fixed

- **Feedback UI (XSS):** `messaging.js`, `components.js`, and `validation.js` build toasts, alerts, and modals with DOM APIs via shared `common/dom-ui.js` (no `innerHTML` for dynamic content).
- **Validation:** removed inline `onclick` dismiss handlers on form submission alerts (CSP-safe listeners).

### Changed

- **Modals:** `components.js` skips duplicate Escape/backdrop handlers when `ProjectCheckModalA11y` is loaded.

## 2.0.52 - 2026-05-30

### Fixed

- **Deletion modal:** rebuilt with DOM APIs only (no `innerHTML`); integrates `ProjectCheckModalA11y` focus trap; validates customer reassign strategy before submit.
- **Projects team modal:** member removal uses roster `id` for impact analysis URL (was incorrectly using `user_id` when impact fetch was enabled).
- **Projects list:** removed unused legacy `deleteProject()` path that surfaced raw API errors in `alert()`.

### Changed

- **Deletion modal UX:** `:focus-visible` styles, `prefers-reduced-motion`, `hidden` for reassign panel, `aria-live` on body.

## 2.0.51 - 2026-05-30

### Fixed

- **Security:** rate-resolution JSON APIs map errors by `code` via `RateResolutionMessage` (no raw exception text in responses).
- **XSS hardening:** team modal in `projects.js` builds roster rows with DOM APIs; shared `common/escape.js` for escaping.
- **Service worker:** removed unimplemented background-sync, IndexedDB queue, and push-notification stubs (cache + offline fallback only).
- **Offline page:** aligned with status-page layout, WCAG focus styles, and webroot-aware connectivity probe.

### Added

- **Tests:** `RateResolutionMessageTest`.

## 2.0.50 - 2026-05-30

### Fixed

- **Runtime schema repair:** `SchemaGuardMiddleware` and `SchemaGuardService` reconcile missing `pc_*` tables (including `pc_time_entries`) on the first app request, dashboard widget load, search, and cleanup job — fixes 500s when migrations were marked complete without creating every table.
- **Schema completeness:** `ProjectCheckTableCatalog` lists all runtime-required tables; repair also renames legacy rate tables and runs on fresh install (`repair-steps` install), matching BudgetCheck.
- **Schema repair concurrency:** exclusive lock prevents parallel DDL from concurrent requests; wait/retry when another request is repairing.
- **Security:** dashboard stats API no longer returns raw exception messages; schema-guard JSON uses translated user text only.
- **Error UX:** unified `templates/error.php` and `access-denied.php` with `status-pages.css`, CSP on schema errors, and `ErrorPageParams` helper.
- **Dashboard JS:** aligned with `overview-stat-compact` / `dashboard-card` DOM; live stat refresh via `data-dashboard-stat` attributes.
- **Dashboard widget:** “Add project” only when `canUserCreateProject`; schema failures logged instead of silent empty lists.
- **Error pages:** all controllers use `ErrorPageParams` / `ErrorPageTrait` (consistent layout, home + contextual back links, no raw exception text).
- **Customer pages:** untranslated error strings fixed; `EmployeeController` API errors no longer leak internal exception messages.

### Changed

- **Accessibility:** overview stats `aria-live="polite"`; recent project cards keyboard-activatable with visible `:focus-visible` styles.

### Added

- **Tests:** `ErrorPageParamsTest`, dashboard stats API security test (no SQL/internal leak on failure).

## 2.0.49 - 2026-05-27

### Added

- **Project edit — team callout:** Prominent callout on the project form deep-links to the team section on project detail, with permission-aware copy, member count, and secondary footer links.

### Changed

- **Time entries:** Clearer admin override messaging on project detail and the time-entry form; tighter server-side checks when adding time on behalf of others.
- **Team roster:** Improved rate-mode handling and project mapper hydration for member lists.

### Fixed

- **Tests:** `ProjectMapperHydrationTest`, `HourlyRateServiceTest`, and `ProjectServiceTest` cover team roster and rate-mode edge cases.

## 2.0.48 - 2026-05-26

### Fixed

- **Pricing mode cards:** disabled cards no longer show the primary focus ring; styles use `:has(:disabled)` so locked modes stay visually inactive over `:checked` / `:hover`.
- **Project files:** refreshed upload/dropzone layout and project-detail files UX.

### Changed

- **Rate history migrations:** consolidated rate-table bootstrap into `RateHistoryTables` / `RateTableRenamer`; added migration `Version2011Date20260526120000`.
- **`info.xml` dependencies:** declare `mysql` and `pgsql` under `<dependencies>` for DB standards linting.

## 2.0.47 - 2026-05-25

### Changed

- **DB-standards alignment (Oracle/MySQL/PostgreSQL portability):** every migration declares `: ?ISchemaWrapper` and wraps `createTable` / column additions in `hasTable` / `hasColumn` guards (idempotent across replays). Primary keys and indexes use explicit short names (`pc_*_pk`, `pc_*_idx`). `PcCoreSchemaBootstrap` helpers now return `false` instead of bailing early so re-runs after partial failures finish the schema.
- **Budget display: "Over by X" instead of negative remaining.** `BudgetService` now returns `over_budget_amount` alongside `is_over_budget` (computed via Money fixed-point so display never drifts). Project detail and budget bar both flip to "Over by X" via the new shared `templates/parts/budget-remaining-line.php` partial; the duplicate "Over Budget" breakdown row is removed.
- **Time entries:** moved the filter container CSS out of an inline `<style>` block (with CSP nonce) into `css/time-entries.css`.

### Added

- **`OCA\ProjectCheck\Repair\UninstallDropTables` + `<repair-steps><uninstall>` in `appinfo/info.xml`:** auto-generated drop list keeps every projectcheck table ever created in sync. Disabling the app now drops all `pc_*` (and legacy) tables, `migrations` rows, and app config — no orphan data on remove. Regenerate with `php scripts/check-nextcloud-db-standards.php sync-uninstall --app=projectcheck`.
- **l10n:** `Over by %s` (en: `Over by %s`, de: `Überschreitung um %s`).
- **Tests:** `BudgetServiceTest` covers the new `over_budget_amount` field.

### Bumped

- **Nextcloud `max-version`:** `33` (latest stable major).

## 2.0.46 - 2026-05-23

### Fixed

- **Automatic schema repair on every upgrade:** Post-migration repair step `EnsureProjectCheckSchema` runs on each `occ upgrade` (idempotent), reconciling legacy→`pc_*` renames, missing tables, and columns skipped when migrations 2007/2009 ran before `pc_projects` existed.
- **Centralized guard:** `ProjectCheckSchemaEnsurer` shared by migration `Version2010` and the repair step; fails loudly if core tables are still missing after repair.

## 2.0.45 - 2026-05-23

### Fixed

- **PostgreSQL / fresh installs:** Repair migration `Version2010` bootstraps core `pc_*` tables when neither legacy nor prefixed schema exists, and re-runs legacy→`pc_*` renames when only `oc_projects` (etc.) are present — fixes `relation "oc_pc_projects" does not exist` on Hub/AIO after upgrade from 2.0.36.
- **PostgreSQL:** Project list/detail queries no longer use `p.*` (invalid SQL `"p".,` on PostgreSQL); explicit column list via `ProjectQueryColumns`.

### Changed

- **Migrations:** Table rename logic extracted to `LegacyTableRenamer` (shared by `Version2006` and repair step).

## 2.0.44 - 2026-05-23

### Fixed

- **Team add (`project_member`):** Server error message matches client l10n (`Enter an hourly rate for this person before adding them to the project.`).

### Added

- **`scripts/run-all-release-gates.sh`:** One command for audit gates + Docker PHPUnit + E2E (when configured).

## 2.0.43 - 2026-05-23

### Security / UX

- **Team add (`project_member`):** Client validates hourly rate before POST (matches server); clear error in `#add-team-member-error`.

### Added

- **E2E:** UAT 5 (add member without rate); project form `type="date"` (UAT 14); mobile modal in dedicated describe (no desktop skip).

## 2.0.42 - 2026-05-23

### Security / WCAG

- **`ProjectCheckNotify`:** Centralized non-blocking feedback in `js/common/api.js` (`OC.Notification` + `#pc-alert-region`); removed `window.alert` fallbacks from project detail, files, rates, and employee assign flows.

### Added

- **E2E:** Employee-mode project create (UAT 2); native `type="date"` check (UAT 14); mobile add-member modal width (UAT 12); Escape closes team picker (UAT 4).
- **Release:** `release/AUDIT-EVIDENCE.md` for external audit.

## 2.0.41 - 2026-05-23

### Changed

- **Org settings:** Uses shared `page-start` / `page-end` shell (skip link, live regions, one `h1`, `#projectcheck-org-main` preserved for anchors/E2E).
- **Shell:** `page-start.php` supports optional kicker, custom main id, and wrapper classes.

### Added

- **E2E:** Project-mode create with rate (UAT 1); pricing mode locked on edit after time entry (UAT 9 / E6).

## 2.0.40 - 2026-05-23

### Fixed

- **Employee detail assign:** `project_member` projects show a proactive hint and an accessible **Open project team page** link (not a raw URL in notifications); assign `<option>` elements expose `data-cost-rate-mode` and team URL.

### Added

- **E2E:** `cost-pricing-uat.spec.js` — keyboard team picker (UAT 4), employee `project_member` assign API + UI hint (UAT 11), `prefers-reduced-motion` scroll (UAT 15); full suite **22 tests**.
- **PHPUnit:** `EmployeeControllerTest::testAssignProjectRejectedForProjectMemberMode`.

## 2.0.39 - 2026-05-23

### Fixed

- **Time entry resolve API:** `GET /api/projects/{id}/resolve-hourly-rate` marked `NoCSRFRequired` (read-only, session + access checks) so the time-entry form can load rates without “CSRF check failed”.
- **Time entry form:** Project `<option>` elements expose `data-cost-rate-mode` for clients and E2E.
- **E2E harness:** `run-smoke.sh` runs `occ upgrade` when `needsDbUpgrade`, refreshes auth cookies every run, and detects the Nextcloud “App update required” screen; `mutations.spec.ts` targets personal settings (`/settings/user/projectcheck`) so validation returns 400, not stale HTML 200.

### Added

- **E2E:** `cost-pricing-workflows.spec.js` (create `project_member`, detail pricing badge, resolve rate poll); `auth-guard.js` `gotoApp()` helper; 19 Playwright tests in `bash e2e/run-smoke.sh` (smoke + workflows + mutations + route guards).

## 2.0.38 - 2026-05-23

### Added

- **E2E:** Playwright `e2e/cost-pricing-smoke.spec.js` (320px + desktop): app shell, pricing cards, readonly hourly rate, settings hint, unauthenticated resolve API (E21). Run: `bash e2e/run-smoke.sh`.

### Fixed

- **Icons:** All legacy `icon-*-custom` classes (calendar, user, chart, add, edit, delete, folder, file, …) hydrate via `js/common/icons.js` without loading `custom-icons.css`.
- **WCAG:** Destructive actions use `projectcheckDeletionModal` only — removed remaining `window.confirm()` on time entry detail, team removal, file delete, and project list fallbacks.
- **Time entry form:** Hourly rate field uses `aria-required` instead of HTML `required` so the browser does not block submit before server resolve completes.
- **Org settings:** Skip link and `pc-live-region` / `pc-alert-region` for screen-reader parity with other pages.

## 2.0.37 - 2026-05-22

### Added

- **Cost pricing (M1–M5):** `cost_rate_mode` on projects (`project`, `employee`, `project_member`); append-only `pc_employee_hourly_rates` and `pc_project_member_hourly_rates`; `HourlyRateService` resolves bill rates on the server for time entries; GET `/api/projects/{id}/resolve-hourly-rate`; employee rate admin API.
- **UX:** Project form pricing cards, post-create banner → team section, per-person rate on add-member modal and inline team list, employee rate history (admin), locked hourly rate on time entry form with live resolve, budget preview includes current entry cost (B7).
- **Shell (M6):** `page-start` / `page-end`, `scope-strip-project`, `css/app.css` (tokens + shell + colors); primary pages use one `h1` + skip link + live regions; customer detail + employees use page shell; extracted `project-detail.js`, `project-detail-files.js`, `project-detail-rates.js`; `js/common/entity-picker.js` for accessible team user search; `scripts/validate-lucide-icons.sh`, `scripts/sync-l10n-missing.php`.
- **Tests:** PHPUnit suite includes all `tests/Unit/Service/*`; resolve API (A6), `projectHasLoggedTime`, E6 mode lock on update, employee rates, E15/E16 re-resolve, `addAll` blocked for `project_member` (T2.07); **170 tests** green.
- **Release:** `scripts/run-audit-gates.sh` for §15.3 gates; `release/COST-PRICING-MIGRATION.md` for operators/upgrades.
- **Dates (WCAG §10):** Native `<input type="date">` with `lang` on time entry form, project form (start/end), and time entries list filters; `htmlLang` injected on all enriched templates.
- **l10n:** 97+ pricing/security strings added to `en.json` / `de.json` with parity check.

### Security

- **P0 A1–A6:** Time entries no longer trust client `hourly_rate`; tamper check (±0.009); re-resolve on project/date change; project cost totals use `Money` row sums; resolve API requires project access; IDOR checks on rate APIs.

### Changed

- **Team:** `add-all` disabled for `project_member` mode; member rate updates append history rows instead of remove/re-add.
- **Mode lock:** `cost_rate_mode` locked after first time entry on a project (unlocks when all entries removed); locked-mode hidden field moved outside disabled fieldset so HTML submit is reliable.
- **Icons:** Legacy `icon-time-custom` / `icon-money-custom` hydrated centrally in `js/common/icons.js` (removed per-page inline scripts and `custom-icons.css` on customer detail).

## 2.0.36 - 2026-05-12

### Fixed

- **App Store:** `donation`, `website`, and author `homepage` in `appinfo/info.xml` use `https://` URLs so they validate against the store schema (`donation` requires pattern `https://.+`).

### Changed

- **Release:** Nextcloud `max-version` set to current stable major **33** (upstream lookup during release prep).

## 2.0.35 - 2026-05-12

### Fixed

- **App Store:** `donation`, `website`, and author `homepage` in `appinfo/info.xml` use `https://` URLs so they validate against the store schema (`donation` requires pattern `https://.+`).

## 2.0.34 - 2026-05-12

### Fixed

- **PostgreSQL:** Yearly and project-type statistics no longer use MySQL-only `YEAR()`; portable `EXTRACT(YEAR FROM …)` (and SQLite `strftime`) via `SqlPortableExpressions` so dashboard and analytics load on PostgreSQL.
- **PostgreSQL:** Raw SQL in `createFunction()` no longer uses MySQL identifier backticks for display-name `COALESCE` fragments; migration `Version2008` name-trim `UPDATE` is ANSI-quoted (`*PREFIX*` only) so it runs on PostgreSQL.
- **Time entries list:** `findWithProjectInfo` uses `selectAlias` + portable coalesce; `count()` applies the same joins and filters as the list when searching or filtering by `project_type`, so pagination totals stay consistent.
- **Search:** `findAll` uses case-insensitive `iLike` with `escapeLikeParameter`, matching list/count behaviour on PostgreSQL.

### Changed

- **`project_type`:** Runtime assumes migration `Version2007` has run (column always present); defensive `columnExists` / insert-retry paths removed from `ProjectService` and `TimeEntryMapper` in favour of a single clear schema contract after `occ upgrade`.
- **Release metadata:** App Store prep script aligned `package.json` and `info.xml` to **2.0.34**; Nextcloud `max-version` set to current stable major **33** (per upstream lookup). PHPUnit suite includes `tests/Unit/Db`.

### Removed

- `ColumnIntrospectionTrait` (superseded by the migration-backed `project_type` column).

## 2.0.32 - 2026-05-08

### Fixed

- Budget overview: clearer UI state handling when loading or when data is empty.
- Organization currency settings: stricter validation and safer persistence of the default currency.

### Changed

- Dashboard widgets: prefer dark-themed app icons where the server exposes them, for better contrast on the dashboard.
- Release metadata for App Store: version `2.0.32`, package alignment, and Nextcloud `32–33` compatibility (`max-version` aligned with current stable server major `33`).

## 2.0.31 - 2026-05-06

### Fixed

- Time entries page (`/apps/projectcheck/time-entries`) crashed with
  `SQLSTATE[42S22] Unknown column ':dcValue1'` on installs whose
  `pc_projects.project_type` column was missing. The fallback `SELECT`
  branch in `TimeEntryMapper::findWithProjectInfo()` was emitting a named
  parameter placeholder as if it were a column identifier; that branch is
  now removed in favour of the existing PHP-level fallback to `'client'`.

### Added

- New migration `Version2007Date20260506180000` ensures that
  `pc_projects.project_type` always exists (`varchar(32) NOT NULL DEFAULT
  'client'`) and is indexed (`pc_proj_type_idx`) on every install,
  including fresh installs and partial upgrades from the legacy
  `projectcontrol` schema. Idempotent and cross-database safe.

### Changed

- Consolidated the two divergent `columnExists()` helpers in
  `TimeEntryMapper` and `ProjectService` into a shared
  `ColumnIntrospectionTrait`. The new helper is portable across MySQL,
  PostgreSQL and SQLite, immune to false negatives on empty tables, and
  caches results for the request lifetime so a typical request now
  performs at most one introspection probe per `(table, column)` pair.

## 2.0.30 - 2026-05-05

### Changed

- Database migration hardening for production upgrades: legacy generic table and
  identifier names are normalized to `pc_*` names with idempotent upgrade-safe
  migrations and cross-database compatibility safeguards.

## 2.0.29 - 2026-05-03

### Changed

- Prepared ProjectCheck `2.0.29` release metadata for App Store publishing with aligned package versioning and Nextcloud `32-33` compatibility.

## 2.0.28 - 2026-04-30

### Changed

- Finalized organization-scoped settings and deletion workflow hardening across controllers, templates, listener wiring, and localization payloads.
- Release operator guidance now explicitly requires a new app version for each published update to ensure upgrade visibility in Nextcloud instances.

## 2.0.27 - 2026-04-26

### Changed

- Release metadata alignment for App Store publishing: bumped `appinfo/info.xml` and `package.json` to `2.0.27`, and aligned declared Nextcloud compatibility to `32-33` for this validated release line.
- Release documentation refreshed (`README.md`, `release/APPSTORE-RELEASE.md`) to match the current support policy and current release placeholder examples.

## 2.0.25 - 2026-04-05

### Changed

- Documentation: public-facing bilingual **README** (German / English), aligned with ArbeitszeitCheck-style structure; screenshots and install/support sections for the standalone repository.

## 2.0.24 - 2026-04-05

### Fixed

- `info.xml` screenshot URLs: use `refs/heads/main` (standalone repo default branch), not `master`, so `raw.githubusercontent.com` links resolve.

## 2.0.23 - 2026-04-05

### Added

- Nine App Store screenshots (`screenshots/projectcheck-screenshot-01.png` … `09.png`), referenced in `info.xml` with HTTPS `raw.githubusercontent.com` URLs (same pattern as ArbeitszeitCheck).

## 2.0.22 - 2026-04-05

### Added

- `appinfo/info.xml`: `<donation>` (same destination as ArbeitszeitCheck `.github/FUNDING.yml` custom link) for App Store listing parity.
- `release/build-appstore-archive.sh` to build a signed-upload-ready `.tar.gz` (npm + webpack + `composer install --no-dev`, excludes `node_modules`, tests, and extra release artifacts).
- PHPUnit layout under `tests/Unit/Controller` with `composer.json` / `nextcloud/ocp` dev tooling; `composer test` runs the controller unit suite.

### Changed

- `composer.json`: valid package name, reproducible `composer.lock`, dev dependencies for tests (PHPUnit, OCP stubs, Doctrine DBAL for interface constants).
- `appinfo/info.xml`: SPDX licence `AGPL-3.0-or-later`; author `mail` / `homepage` aligned with ArbeitszeitCheck.
- `README.md` and `release/APPSTORE-RELEASE.md`: aligned with the official [App Developer Guide](https://nextcloudappstore.readthedocs.io/en/latest/developer.html) (certificate, register app, upload release, metadata, blacklisted files).

### Removed

- Unused CSP debug `TestController` and `templates/test.php`; tests moved out of `lib/` into `tests/`.

## 2.0.21 - 2026-03-27

### Added

- Standalone repository layout (private `nextcloud-projectcheck`): root `README.md`, `LICENSE`, `SECURITY.md`, `.github/FUNDING.yml`, and this changelog for App Store / SaaS-style publishing.

### Fixed

- Database API compatibility: use `executeQuery()` / `executeStatement()` instead of removed `QueryBuilder::execute()` on newer Nextcloud/DBAL.
- Safer date handling (`SafeDateTime`, services/mappers) to avoid `DateTime` construction from invalid or null values.
- JSON API error responses on time-entry routes when PHP throws `Error`/`Throwable` (avoid HTML 500 bodies on API calls).

### Changed

- `appinfo/info.xml` repository and bugs URLs now point at the **`nextcloud-projectcheck`** GitHub repository (canonical public home for ProjectCheck only; optional monorepo layout: `ready2publish/REPOSITORY-LAYOUT.md`).

## [2.0.105] — 2026-11-05

### Added

- + hardened test-state guard + shared-lock jobs

### Fixed

- indexes
- index
- runs
- gallery
- modal
- — wrong-sense forbid check in ok()
- — horas/liquidação/lançamento canon
- wrong-sense, feedback tpl resync, swallowed-write triage
- filter; promote rate error codes
- + card-edge oracle
- + label-in-name stales
- break-word)
- SchemaTableCatalog
- classifier
- minmax(0,1fr) grid tracks + compound wrap on header/callout/scope-banner
- copy

### Changed

- select
- Refresh App Store screenshots from clean marketing captures

