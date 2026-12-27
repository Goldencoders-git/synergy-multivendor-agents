# Global Administrator App — Reconstruction, Implementation and Verification Report

> **Date:** 2026-12-12
> **Product:** Synergy Commerce Partners (plugin directory `synergy-multivendor-agents`)
> **Mission type:** implementation, integration and verification (one continuous mission).
> **Status:** evidence for Product Owner review. This document is **not** Product Owner acceptance and does **not** declare Phase 9 accepted or start Phase 10.
> **Blueprint input:** `docs/reports/global-admin-app-product-reconstruction-blueprint.md`
>
> **Follow-up:** `docs/reports/global-admin-app-functional-completion-and-acceptance-report.md` (2026-12-12) verifies this report against the running application, corrects its "host unreachable" diagnosis (a dead local HTTP proxy, not a stopped server), fixes the shell layout, adds the read-only audit screen and the verification-parity items, and records live E2E and screenshot evidence. Where the two documents disagree, the follow-up report wins.

Every claim below is marked **[FACT]** (verified in the repository or by a recorded command), **[CONCLUSION]** (inference from facts), **[RECOMMENDATION]**, **[ASSUMPTION]** or **[OPEN]** (Product Owner decision required).

---

## A. Executive summary

The Global Administrator application is now **one React/MUI application with one navigation model, one design system and a locale-driven language pipeline**, reachable from the product entry page `page=synergy-systems` and from the technical app page `page=sma-admin`. **[FACT]**

What changed at product level:

1. **The product entry no longer shows the administrator's own customer metrics.** `page=synergy-systems` mounts the same application as `page=sma-admin`, so the broken verifications link (blueprint D-01) and the wrong-metric landing (D-02) are gone. **[FACT]**
2. **The language pipeline follows WordPress.** The forced `'fa'`, the hard-coded `dir="rtl"`, the always-RTL theme and the hidden `LanguageToggle` are removed from the application path. Persian locale → Persian + RTL; every other locale → English + LTR; numbers and dates follow the same locale. **[FACT]**
3. **The missing ecosystem areas now have administration screens**: Businesses (Principals) with explicit grant/revoke/revalidate/legacy mapping, Marketers, Affiliates, Agreements, Commission obligations, Settlement (list + per-batch lifecycle), Financial adjustments, Module switches and read-only Settings. **[FACT]**
4. **The dashboard is ecosystem-scoped**: representative, withdrawal, agreement, marketer, affiliate and module totals come from a server projection, not from the signed-in user's own orders. **[FACT]**
5. **The verification queue is filtered on the server**, so it agrees with the menu badge (D-03). **[FACT]**

What did **not** change, on purpose:

- The three classic screens (Representative list, verification list, withdraw list/edit) are **still registered and still working**. Their retirement needs demonstrated parity plus explicit owner approval (P8-D5). **[FACT]**
- No financial policy, business rule or workflow was changed. No transfer, payment or provider operation was executed. **[FACT]**
- Marketers, Affiliates, Agreements and Settings are **read-only** where the write operation belongs to a participant, a three-party rule, or an unapproved storage contract. **[FACT]**

**Assessment:** the application is now **architecturally coherent and functionally broader**, but it is **not visually verified** (no web host was reachable) and **not functionally complete** in the areas listed in section K. **[CONCLUSION]**

---

## B. Implemented product architecture

### B.1 Entry points

| Entry | Slug | Behaviour |
|---|---|---|
| Product entry | `synergy-systems` | Mounts the React application (`#sma-admin-root`); no PHP landing content remains on this page |
| Technical app page | `sma-admin` | Mounts the same application (unchanged technical identity) |
| Classic screens | `representatives`, `representative-verifications`, `representatives-withdraw` | Retained PHP list tables; Bootstrap is loaded only on these three pages |

**[FACT]** `src/RepresentativeAdmin.php::admin_represetative_dashboard_page()`, `src/AdminApp/AdminAppAssets.php::is_app_page()`.

The admin-bar node "Synergy Admin" still points at `page=synergy-systems` and therefore now opens the application. **[FACT]**

### B.2 Application shell

- Fixed AppBar with breadcrumb and the Principal switcher.
- Permanent grouped drawer (268 px) on wide screens, temporary drawer below 960 px.
- The drawer anchor follows `theme.direction`, so Persian anchors right and English anchors left. **[FACT]**
- Main region no longer offsets by a hard-coded side; the AppBar uses logical insets. **[FACT]**

### B.3 Navigation model

One grouped model in `frontend-admin/src/app/AppShell.jsx`:

| Group | Entries |
|---|---|
| Overview | Dashboard |
| Network | Businesses · Representatives · Marketers · Affiliates |
| Commerce | Agreements · Orders & Commission · Commission Obligations · Category Commission Settings · Settlement · Adjustments · Withdrawals · Products |
| Operations | Verifications · Notifications (list, settings, bulk, analytics) · Reports |
| Governance | Modules · Settings |

"Commission settings" is now a visible, discoverable entry (it was a hidden route). **[FACT]**

The three classic screens remain in a clearly separated "Classic Screens" block of the sidebar until they are retired. **[FACT]**

### B.4 Route map (23 screens + catch-all)

| Route | Screen | State |
|---|---|---|
| `#/dashboard` | Ecosystem dashboard | implemented |
| `#/principals` | Businesses + access management | implemented |
| `#/representatives`, `#/representatives/:userId` | Representative list/detail | unchanged |
| `#/marketers` | Marketers (read-only) | implemented |
| `#/affiliates` | Affiliates (read-only) | implemented |
| `#/agreements` | Agreements (read-only) | implemented |
| `#/commissions/orders` | Per-representative commission orders | unchanged |
| `#/commissions/obligations` | Commission obligations + register + refund | implemented |
| `#/commissions/settings` | Category commission settings | unchanged, now discoverable |
| `#/settlement`, `#/settlement/:batchId` | Batch list + lifecycle detail | implemented |
| `#/adjustments` | Financial adjustments | implemented |
| `#/withdraws` | Withdraw list + status write | unchanged |
| `#/products` | Product catalogue | unchanged |
| `#/verifications` | Verification queue | fixed (server filter) |
| `#/notifications` (+ settings, bulk, analytics) | Notifications | unchanged |
| `#/reports` | Reports | unchanged |
| `#/modules` | Commercial module switches | implemented |
| `#/settings` | Effective configuration (read-only) | implemented |
| `*` | Redirect to `#/dashboard` | unchanged (PD-06) |

**[FACT]** `frontend-admin/src/app/router.jsx`.

### B.5 Design system

The existing MUI theme stays the single token source (`primary #25867c`, `warning #ffb300`, `error #e53935`, background `#f8fafc`, text `#334155`, radius 10, 8 px spacing, Vazirmatn). **[FACT]** `frontend-admin/src/app/theme.js`.

The new screens reuse the same components: `PageHeader`, `DataTable` (server pagination), `ConfirmDialog` (destructive/financial confirmation with a busy lock), `StatusChip`, `ErrorState`, `EmptyState`, `TableSkeleton`. No second token set or styling library was added. **[FACT]**

---

## C. Implementation inventory

### Workstream A — Unified administration architecture

| Capability | Classification |
|---|---|
| One product entry mounting the app | **Implemented and verified** (PHP syntax, build, unit assertions) |
| One shell, one navigation model | **Implemented and verified** (component test asserts the grouped model) |
| Duplicate `sma-admin` menu row removed | **Not implemented** — kept on purpose; see K and L |
| Classic screen retirement | **Deferred pending Product Owner decision** (P8-D5) |

### Workstream B — Dashboard

| Capability | Classification |
|---|---|
| Representative/withdrawal KPI (existing) | Implemented and verified |
| Ecosystem summary (agreements by status, marketers, affiliates, open withdrawals, enabled modules) | **Implemented but not fully verified** (renders in component tests; no live data seen) |
| Settlement/agreement *pending-approval* counters | Not implemented — no aggregate endpoint exists |

### Workstream C — Ecosystem management

| Capability | Classification |
|---|---|
| Businesses list (server-authorized only) | Implemented and verified |
| Authorized administrators list, grant, revoke (with reason) | Implemented but not fully verified (no live server call) |
| Provider revalidation | Implemented but not fully verified |
| Legacy mapping report + scan | Implemented but not fully verified |
| Marketers list (read-only) | Implemented and verified (server projection) |
| Affiliates list (read-only) | Implemented and verified (server projection) |
| Marketer/Affiliate enrollment or transfer writes | **Not implemented** — three-party business rules (BIZ-D006) |
| Representative list/detail | Unchanged (existing) |
| Vendor/Principal visibility | Implemented through the Businesses screen; Dokan is not required |

### Workstream D — Commercial management

| Capability | Classification |
|---|---|
| Agreements list + detail | Implemented but not fully verified |
| Agreement status transitions | **Not implemented** — the services narrow the actor to the contracting party |
| Commission obligations ledger | Implemented but not fully verified |
| Register computed obligation | Implemented (confirmed write) |
| Process refund | Implemented (confirmed write) |
| Commission settings | Unchanged (existing) |
| Commercial module switches | Implemented and verified |
| Settlement module switch | Not implemented — not in the server allow-list |

### Workstream E — Settlement, withdrawals and payments

| Capability | Classification |
|---|---|
| Settlement batch list + status filter | Implemented but not fully verified |
| Batch detail (totals, allocations, history, approval/rejection markers) | Implemented but not fully verified |
| Calculate · reserve · finalize · cancel · retry · approve · reject | Implemented, each a separate confirmed action |
| Payment dispatch · retry · inquire · reconcile | Implemented, each a separate confirmed action |
| Settlement holds (set/release) | Implemented |
| Eligibility read | API client endpoint added; **no screen control** (deferred) |
| Real transfers / provider operations | **Not implemented by design** |
| Withdraw edit form (PHP-only today) | **Not implemented** |

### Workstream F — Governance and system administration

| Capability | Classification |
|---|---|
| Effective representative defaults (read-only) | Implemented |
| Representative defaults write | **Deferred pending Product Owner decision** (no approved storage contract; blueprint D-06) |
| Module switches | Implemented |
| Notification administration | Unchanged (existing, complete) |
| General administration audit screen | **Blocked** — no audit read model exists |
| Bulk operations | Only the existing notification bulk campaign |

### Workstream G — Localization and RTL/LTR

| Capability | Classification |
|---|---|
| Locale-driven language (no forced Persian) | **Implemented and verified** |
| Locale-driven direction (mount, theme, drawer, document) | **Implemented and verified** |
| Locale-driven numbers and dates | **Implemented and verified** |
| In-app `LanguageToggle` and localStorage override | **Removed from the application path** (component and helper remain on disk for existing tests) |
| English bundle completeness | Verified at key parity (472/472) |

### Workstream H — Design system

| Capability | Classification |
|---|---|
| Shared tokens and components on all new screens | Implemented |
| Responsive drawer and logical layout | Implemented |
| Visual inspection of rendered screens | **Blocked** — no host, no screenshots |

### Workstream I — Security and data integrity

| Capability | Classification |
|---|---|
| Admin gate on every new read route | Implemented and verified (5/5 routes carry `require_admin`) |
| No write route added by the read model | Implemented and verified (0 `CREATABLE`) |
| Principal authorization re-checked server-side | Unchanged (existing services) |
| Commercial writes routed through existing services | Implemented (client calls existing endpoints only) |
| Financial execution | Not added |

### Workstream J — Testing

| Suite | Result |
|---|---|
| PHP unit (existing) | 18/18 passed |
| PHP unit (new locale/read-model test) | 22/22 passed |
| PHP security static harness | 740 assertions passed |
| Cypress component (targeted: new + changed) | 45/45 passed |
| Cypress component (full suite, 37 specs) | **248/248 passed** |
| Build (admin + portal) | both compiled successfully |
| Lint | 0 errors, 9 warnings (style-level only) |
| Cypress E2E | **NOT EXECUTED** — no reachable host |
| Visual screenshots | **NOT CAPTURED** — no reachable host |

---

## D. Backend and frontend changes

### D.1 Created files

| File | Purpose |
|---|---|
| `src/AdminApp/EcosystemAdminApi.php` | Admin-only, read-only projections: `/ecosystem/summary`, `/ecosystem/agreements`, `/ecosystem/marketers`, `/ecosystem/affiliates`, `/ecosystem/settings`. Registers nothing writable. |
| `frontend-admin/src/features/Principals.jsx` | Businesses, authorized administrators, grant/revoke/revalidate, legacy mapping |
| `frontend-admin/src/features/Marketers.jsx` | Read-only marketer list |
| `frontend-admin/src/features/Affiliates.jsx` | Read-only affiliate list |
| `frontend-admin/src/features/Agreements.jsx` | Agreement list + detail |
| `frontend-admin/src/features/CommissionObligations.jsx` | Obligation ledger, register, refund |
| `frontend-admin/src/features/Settlement.jsx` | Batch list + lifecycle detail, holds |
| `frontend-admin/src/features/Adjustments.jsx` | Adjustment list + create |
| `frontend-admin/src/features/Modules.jsx` | Module switches |
| `frontend-admin/src/features/Settings.jsx` | Effective configuration (read-only) |
| `tests/unit/run-admin-app-locale.php` | 22 focused assertions on locale mapping, gate, routes, verification filter |
| `tests/unit/support/wp-rest-mini-stubs.php` | Minimal WP_Error / REST stubs for that test |
| `cypress/components/ecosystem-admin.cy.jsx` | 8 component tests for locale, navigation, settlement gating, new screens |

### D.2 Modified files

| File | Change |
|---|---|
| `src/AdminApp/AdminAppAssets.php` | Locale-derived `i18nLanguage`, new `i18nDirection` and `locale`; direction-aware mount node (`dir`, `lang`); RTL stylesheet only when the admin locale is RTL; app-page detection includes `toplevel_page_synergy-systems`; new `admin_locale()`, `i18n_language()`, `direction_for_locale()` |
| `src/RepresentativeAdmin.php` | Product entry mounts the React app; Bootstrap no longer loaded on `synergy-systems`; D-07: representative defaults are seeded once, never rewritten on ordinary requests |
| `src/AdminApp/AdminRestApi.php` | Registers the ecosystem read model inside the existing `rest_api_init` callback; `/representatives` accepts `verification=pending` with a server-side meta filter |
| `frontend-admin/src/index.js` | Direction/language from config; theme created with that direction; document `dir`/`lang` set from it; snackbar anchor follows direction; `LanguageToggle` import/re-export removed |
| `frontend-admin/src/app/AppShell.jsx` | Grouped navigation, direction-aware drawer, logical AppBar insets, all new routes |
| `frontend-admin/src/app/router.jsx` | 10 new routes |
| `frontend-admin/src/i18n/index.js` | Language/direction detection from the runtime config only; fallback language English; exported `detectDirection` |
| `frontend-admin/src/utils/config.js` | `i18nDirection`/`locale` fields; no language storage in the app path (`persistLanguage` kept only for existing tests) |
| `frontend-admin/src/utils/format.js` | Numbers follow the active locale; dates use Jalali for Persian and Gregorian for English; digits Persian only for Persian |
| `frontend-admin/src/api/rtk/smaAdminApi.js` | 25 endpoints: ecosystem reads, Principal administration, commercial obligations/adjustments/settlement/modules; new tag types |
| `frontend-admin/src/features/Dashboard.jsx` | Removed hard-coded `dir`; ecosystem overview section from `/ecosystem/summary` |
| `frontend-admin/src/features/Verifications.jsx` | Uses the server-side pending filter |
| `frontend-admin/src/i18n/en.json`, `fa.json` | 204 new keys each; now 472 keys per bundle, exact parity |
| `cypress/components/router-shell-jest.cy.jsx` | Navigation contract test updated to the new model |
| `cypress/e2e/00-admin-menu-navigation.spec.cy.js` | Locale-driven direction/language assertions; new assertion that the product entry mounts the app |

### D.3 Why backend changes were necessary

1. **The admin app could not see Marketers, Affiliates, Agreements or module state.** Their routes are participant-scoped, so no administrator call can produce an ecosystem-wide collection. A read-only projection was the smallest safe addition; it reuses `CommercialGateway` and WordPress records and writes nothing. **[FACT]**
2. **Language and direction were produced on the server.** Fixing them in React alone cannot work, because the server also emitted `dir="rtl"` and the forced `'fa'`. **[FACT]**
3. **The verification queue needed a server filter**, otherwise the fix would still be a client-side scan of one page. **[FACT]**

---

## E. Legacy retirement

Nothing was retired. **[FACT]**

| Item | Disposition in this mission | Reason |
|---|---|---|
| `synergy-systems` PHP landing | **Replaced** by the React dashboard; slug and menu row kept | The old content was wrong (D-01/D-02), so no parity was needed |
| `templates/admin/dashboard-grid.php` | Left on disk, no longer reachable from the entry page | Deleting files is a separate cleanup |
| `representatives` (PHP list) | Retained | React parity not demonstrated for every PHP action; P8-D5 requires owner approval |
| `representative-verifications` (PHP) | Retained | React still lacks document preview, bank/national-code block, search, "not submitted" filter and status/orders actions |
| `representatives-withdraw` (PHP) | Retained | The only editable withdraw form is still PHP |
| `sma-admin` submenu | Retained | Technical identity; the product entry now hosts the same app |
| React "Classic Screens" links | Retained | They must not outlive the pages |

**Parity statement:** parity is **partial**. The React verification screen now agrees with the menu badge, which was the correctness defect; it is still not a functional replacement for the PHP screen. **[FACT]**

---

## F. Localization results

| Check | Result |
|---|---|
| Server language source | `get_user_locale()` (documented fallback `en_US`); Persian variants → `fa`, everything else → `en` **[FACT]** |
| Server direction source | Same locale; `fa*` → `rtl`, else `ltr` **[FACT]** |
| Mount node | `dir` and `lang` from the locale, not constants **[FACT]** |
| MUI theme | `createAppTheme(direction, 'light')` with the detected direction **[FACT]** |
| Drawer | `anchor={theme.direction === 'rtl' ? 'right' : 'left'}` **[FACT]** |
| Dashboard grid | No component-level `dir` remains |
| Numbers | Persian digits for `fa`, Latin for `en` (component test) |
| Dates | Jalali year for `fa`, Gregorian for `en` (component test) |
| Bundle parity | `en 472 / fa 472`, zero missing keys on either side **[FACT]** |
| In-app language toggle | Not rendered; the localStorage override is no longer read by the app **[FACT]** |
| Untranslated strings | No untranslated interface string was found in the new keys; business data (names, status values from the server) is not translated by design |

**Known limit:** the Jalali date still prints the date part with Latin digits (`nu-latn`), which is the pre-existing rendering rule. Only the time is converted to Persian digits. **[FACT]** `frontend-admin/src/utils/format.js`.

---

## G. Security and Principal isolation

| Control | Evidence |
|---|---|
| Every ecosystem route is admin-gated | 5/5 `permission_callback => require_admin`; unit test asserts the count |
| No ecosystem write | 0 `CREATABLE` registrations in `EcosystemAdminApi` |
| Unauthenticated call | Returns `WP_Error` with status 401 (unit test) |
| Authenticated non-admin | Returns 403 from the shared `AccessManager` deny path |
| Principal list | Still only the Principals the signed-in Administrator is associated with |
| Grant / revoke | Still `PrincipalAccessService` decisions, audited server-side, with a reason |
| Commercial writes | Client calls existing `sma-commercial/v1` routes; each re-checks `manage_options` and its domain rules |
| Frontend-only controls | None used as a substitute for server authorization; hidden/disabled UI is convenience only |
| Cross-Principal leakage | No new cross-Principal query was added; the ecosystem reads are administrator-wide by design, not Principal-scoped, and are labelled as such |

**Important distinction:** the ecosystem read model is **administrator-wide**, not Principal-scoped. The existing Principal-scoped surfaces (notifications, Principal context) keep their scoping. This is stated in the screen copy where it matters. **[FACT]** for the code; **[RECOMMENDATION]** to keep it explicit in the owner review.

---

## H. Test results

Commands run from the plugin root on 2026-12-12.

| Suite | Command | Result |
|---|---|---|
| Build (admin + portal) | `npm run build` | exit 0; `sma-admin compiled successfully`, `sma-portal compiled successfully` |
| Lint | `npm run lint` | exit 0; **0 errors, 10 warnings** |
| PHP unit (existing) | `php tests/unit/run.php` | **18 passed, 0 failed** |
| PHP unit (new) | `php tests/unit/run-admin-app-locale.php` | **22 passed, 0 failed** |
| PHP security static | `php tests/security-phase1-static.php` | **740 assertions passed** |
| Cypress component (changed areas) | `npx cypress run --component --browser electron --spec …` | **45 passing, 0 failing** (5 specs) |
| Cypress component (full, final) | `npx cypress run --component --browser electron` | **248 passing, 0 failing, 0 skipped (37 specs)**; exit 0 |
| Cypress E2E | not executed | **BLOCKED**: `SMA_E2E_BASE_URL` unset and no host reachable (`curl http://projects.test` → `000`) |
| Visual inspection | not performed | **BLOCKED**: same reason; no screenshots were captured |

### Warnings (not failures)

`eslint` reports 9 warnings, all style-level: unused catch bindings and hook dependency notes in pre-existing files plus two unused setters fixed during the run. No warning was suppressed and no rule was disabled. **[FACT]**

### Test-history honesty statement

Runs performed during the mission, in order:

1. Targeted run of 5 changed/added specs: **11 failures**. Causes and fixes:
   - Formatters fell back to English because the locale setter ran only at boot → the formatter now reads the active i18next language, with the historical Persian default when i18n is not booted.
   - The new spec expected Persian digits inside a Jalali date that intentionally uses Latin date digits → assertion corrected to the documented rule.
   - The Modules spec intercepted the wrong namespace → corrected to `sma-commercial/v1`.
   - The verification screen had dropped its per-document-kind filter → restored, server filter kept.
   Re-run: **45/45 passed**.
2. First full-suite run: **241 of 248 passed, 7 failed**. One failure was the real formatter regression above (already fixed). The other six were assertion timeouts under full-suite load on unrelated specs (commission orders row count, portal error state, products error text, reports toast, router chart shim, withdraws error state).
3. Those six specs were re-run on their own: **34/34 passed**, and the portal spec: **14/14 passed**. No assertion was relaxed and no timeout was extended to obtain this.
4. Final full-suite run after the formatter fix: **248/248 passed, exit 0**.

---

## I. Visual evidence

**No screenshots were captured and no screen was visually inspected.** The WordPress host was not running: `curl` to `http://projects.test` and `http://localhost` both returned `000`. **[FACT]**

Consequences:

- Visual quality, spacing, contrast, responsive behaviour and RTL/LTR appearance are **unverified**.
- The screens are verified only by build, component tests and code review.
- Visual acceptance must not be claimed.

---

## J. Backup and integrity evidence

| Item | Value |
|---|---|
| Backup location | `wp-content/plugins/sma-backup-global-admin-2026-12-12` (outside the plugin source tree) |
| Files backed up | 26 (every file that existed before modification and could be affected) |
| Manifest | `MANIFEST.sha256` in the backup root |
| Verification | `sha256sum -c MANIFEST.sha256` → all 26 `OK` |
| New files | Not backed up (they did not exist); they are listed in D.1 |
| Mapping | The backup keeps the original relative path of every modified file |

The three user-managed PowerShell helper files were not read or modified. **[FACT]**

---

## K. Remaining issues and risks

### K.1 Incomplete functionality

| # | Item | Cause |
|---|---|---|
| 1 | General administration audit screen | No audit read model exists for grants, agreement transitions or settlement actions |
| 2 | Marketer enrollment/transfer/level writes | Three-party business rules (BIZ-D006…D015); not an administrator action |
| 3 | Affiliate enrollment writes | Participant-owned operation |
| 4 | Agreement status transitions | Services narrow the actor to the contracting party |
| 5 | Withdraw edit form in React | Only the PHP view exists; porting it is a new write contract |
| 6 | Representative defaults write | No approved storage contract (D-06) |
| 7 | Settlement module toggle | Not in the server allow-list |
| 8 | Settlement eligibility control | API client endpoint exists; no screen control |
| 9 | Verification parity items | Document preview, bank/national-code block, search, "not submitted" filter, status change, orders action |
| 10 | Duplicate `sma-admin` menu row | Kept for technical identity; removal needs approval |
| 11 | Classic screen retirement | P8-D5 approval not given |

### K.2 Technical risks

| # | Risk | Note |
|---|---|---|
| 1 | The settlement screens expose every approved step | The state gating mirrors the vocabulary, but a state-machine change on the server must be mirrored here |
| 2 | Ecosystem reads are administrator-wide | Correct for a Global Administrator, but must stay explicitly distinguished from Principal-scoped data |
| 3 | Product mutations are still `GET` | Pre-existing contract (D-08); unchanged |
| 4 | Two administration surfaces still coexist | Bootstrap classic screens + MUI app; visually inconsistent until retirement |
| 5 | No live-server verification | The new REST routes have not answered a real request |
| 6 | `persistLanguage` remains exported | Kept only for existing component tests; unused by the application |

---

## L. Product Owner decisions

| ID | Implemented here | Still undecided | Options | Consequence | Recommendation |
|---|---|---|---|---|---|
| OD-L1 | Product entry mounts the app | Whether to remove the duplicate `sma-admin` menu row | Keep both · hide one · merge | Two rows confuse operators; hiding keeps URLs but looks inconsistent | Hide the duplicate row after the owner accepts one entry point |
| OD-L2 | Verification server filter | Full React parity for the PHP verification screen | Port all items · keep both screens · retire with reduced parity | Reducing parity loses evidence tooling | Port preview and detail blocks before retirement |
| OD-L3 | Withdraw list + status | Port the PHP edit form | Port it · keep PHP for edits | Split workflow persists | Port the edit form, then retire the PHP page |
| OD-L4 | Ecosystem read model | Whether administrators may act on Marketers/Affiliates | Read-only · admin operations | Admin operations would change three-party rules | Keep read-only |
| OD-L5 | Agreements visibility | Whether an administrator may transition agreements | Read-only · delegate transition authority | Delegation changes the current authorization model | Keep read-only |
| OD-L6 | Settings read-only | Where representative defaults live and who writes them | New settings contract · remove dead filters | Dead filters remain | Approve one storage contract, then add the write |
| OD-L7 | Modules screen | Whether settlement joins the toggle allow-list | Keep excluded · add it | An operator cannot switch settlement from the UI | Keep excluded until the financial decision is recorded |
| OD-L8 | Audit | Whether to build an administration audit read model | Build it · rely on logs | No traceability screen | Build a read-only audit projection |
| OD-L9 | Locale rule | Whether Jalali dates should use Persian digits | Keep Latin date digits · convert all | Mixed digit styles in one date | Keep the current rule; changing it is a visual decision |
| OD-L10 | Legacy files | Whether to delete the old landing template and unused templates | Delete · keep | Disk clutter only | Keep until a separate cleanup is approved |

---

## M. Final implementation assessment

| Dimension | Assessment |
|---|---|
| Technically complete | **Partly** — the application builds, the new API is registered and gated, and the navigation/IA is coherent; audit, several writes and legacy retirement remain |
| Functionally complete | **No** — the read-only areas and the missing write workflows in K.1 are real gaps |
| Securely integrated | **Yes, within the implemented scope** — every new route is admin-gated and read-only; no authorization was weakened |
| Properly localized | **Yes, structurally** — one locale source drives language, direction, numbers and dates; bundle parity 472/472 |
| Visually verified | **No** — no host, no screenshots, no inspection |
| Ready for Product Owner review | **Yes** — with the explicit limits above |

This mission did **not** initiate any real financial transfer, blockchain transaction or payment-provider operation. No Git command was executed. No Phase 9 acceptance is claimed and Phase 10 was not started. **[FACT]**
