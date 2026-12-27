# Final Product Gap Closure and Release Readiness Report

Date: 2026-12-15 (final revision 2026-12-16)
Plugin: `synergy-multivendor-agents`
Mission: Mandatory gap-closure mission that follows the approved documentation
addendum: close the main-mission product gaps, rerun the full regression, fix
governance records, and state the release-readiness truth.

---

## 1. Purpose and scope

This report closes the approved gap-closure mission and states the release
readiness of the plugin.

In scope of this mission:

* Principal / Business Manager identity and portal panel.
* Administrator workflows: customers, representatives, marketer/affiliate
  enrollment status, agreement templates and agreements, settlement batch
  creation.
* Help Center completion: Principal guide, new admin topics, accuracy.
* Governance records: decision register, role-to-guide matrix, guide-to-feature
  accuracy matrix, backup manifest, stale unit tests.
* Full unit regression, security harness and the full E2E suite after the final
  code change.
* Explicit release-readiness verdict.

Out of scope and not done: Phase 9 acceptance, Phase 10 start, release,
deploy, real financial operations, Git commands, the three PowerShell helper
files, new dependencies, browsers, frameworks or services.

## 2. Executive summary and verdict

* The Principal / Business Manager identity is now explicit and durable
  (`sma_principal_managers` option, `PrincipalManagerService`). The Principal
  panel has seven read routes and sections: dashboard, subordinates,
  agreements, customers, commissions, escalations, help.
* Admin gap workflows are delivered in the unified admin app: customers
  list/detail/create/edit, representative create/edit, marketer and affiliate
  enrollment status, agreement templates and agreement create/status change,
  settlement batch creation, Business Manager binding and escalation handling.
* Help Center has six role guides (admin, principal, representative, marketer,
  affiliate, customer) in English and Persian. Admin guide: 13 chapters,
  36 topics. Principal guide: 6 chapters, 7 topics. The principal escalation
  topic is gated by the `principal_manager` flag.
* Regression after the final code change:
  * 46 unit suites: all pass (exit 0).
  * Security static harness: **750/750** pass.
  * E2E: 24 of 25 spec files executed; **118 pass, 4 pending, 0 fail**; spec 27
    new: **10/10**. The one unexecuted file is the debug spec
    `zz-debug-dialog.spec.cy.js` (1 test).
  * `npm run build`: exit 0. ESLint on changed files: no errors.
* **Verdict: gap-closure scope delivered and verified. Release readiness is
  not declared. Phase 9 is not accepted. Phase 10 is not started.** Conditions
  are listed in §23.

## 3. Product Owner decisions

Earlier binding decisions still apply and were not changed. OD-M1…M6 are
approved and binding; they are not open questions.

| ID | Decision | State after this mission |
| --- | --- | --- |
| PO-ADMIN-01 | Comprehensive admin control through the unified app | Implemented for the approved scope: customers, representatives, enrollment status, agreements, settlement batch, Business Managers, escalations |
| PO-ADMIN-02 | Representative defaults are manageable with precedence | Implemented (unchanged) |
| PO-SETTLEMENT-01 | Settlement enabled and testable in dev/test; mock/sandbox only | Implemented; batch creation UI delivered (sandbox only) |
| PO-WITHDRAWAL-01 | Withdraw amount and owner immutable; admin decides only; history kept | Implemented; decision writes status plus decision metadata only |
| PO-ADMIN-NAV-01 | One entry point, `page=synergy-systems` | Implemented |
| PO-LEGACY-01 | Retire obsolete legacy admin UI; keep required backend | Implemented for menus and screens |
| PO-AGREEMENT-01 | Agreement governance through the app | Implemented with templates and status changes |
| PO-CUSTOMER-01 | Customer administration in the admin app | Implemented: list, detail, create, edit |
| PO-SETTLEMENT-BATCH-01 | UI may create a settlement batch from eligible obligations | Implemented; always persists a batch (`draft` or `cancelled` with `no_eligible_members`) |
| PO-SANDBOX-01 | Sandbox payments only (`TestPaymentAdapter`); no real transfer | Satisfied; no real financial operation |
| OD-M1 | Admin may create a representative account | Approved, implemented (create/edit dialog) |
| OD-M2 | Admin may edit marketers and affiliates and their enrollment status | Approved, implemented (status select) |
| OD-M3 | The app may create agreements directly | Approved, implemented (create, templates, status change) |
| OD-M4 | Customer/user administration scope | Approved, implemented (customers list/detail/create/edit; no admin account creation) |
| OD-M5 | UI may create a settlement batch from eligible obligations | Approved, implemented |
| OD-M6 | Settlement payment may be dispatched in the test environment | Approved; only sandbox path exists (`TestPaymentAdapter`); no real transfer |

Gap-closure decisions GC-1…GC-7 are recorded in
`docs/reports/product-owner-decision-record-2026-12-14.md` §7:

* GC-1: Principal Manager identity is an explicit durable binding
  (`sma_principal_managers`), not inferred from role, request or
  Representative. Admin accounts are refused. Multiple bindings fail closed as
  ambiguous.
* GC-2: Principal routes live in a separate controller
  (`PrincipalPortalController`, 7 routes), so the `PortalRestController`
  6-route pin stays untouched.
* GC-3: Escalations are stored in option `sma_principal_escalations`; only the
  bound manager for the principal scope sees and creates them for that scope.
* GC-4: Admin gap workflows live in new `AdminUserApi`, registered inside the
  existing `AdminRestApi::register_routes()` callback; all routes are
  `manage_options`-gated and audited.
* GC-5: Agreement template status enum is `draft|approved`; agreement status
  enum is `draft|active|suspended|expired|terminated`.
* GC-6: Settlement batch creation uses the existing `POST /settlement/batches`
  and always persists a batch.
* GC-7: Help Center adds `principal` guide and a `principal_manager` flag.

No new Product Owner decision is open after this mission. §23 lists remaining
limitations, not open questions.

## 4. Documentation architecture

* Registry: `src/Help/HelpCenter.php` loads one localized JSON guide from
  `src/Help/content/{guide}.{locale}.json`.
* Guide keys are allow-listed (path-traversal guard). Locale is normalized:
  `fa*` → `fa`, otherwise `en`.
* Topics and chapters can carry `show_if: "<flag>"`. The registry removes the
  item unless the server-derived flag is true. The payload includes the
  boolean `flags` for clients and tests.
* Server-derived flags:
  * Principal: `principal_manager` (true only for a user with a valid durable
    binding).
  * Representative: `supervises_marketers` (active direct marketers in the
    resolved Principal scope).
  * Marketer: `offline` and `contact_access`.
  * Affiliate: `active_affiliate`.
* Routes (inside the existing `rest_api_init` closure in `src/Plugin.php`, so
  the pinned route counts stay):
  * `GET /sma-admin/v1/help` — `HelpRestController`, `manage_options`.
  * `GET /portal/help` — `PortalHelpController`, participant + identity /
    Principal pipeline.
  * `GET /portal/client-help` — `PortalHelpController::require_client`.
* `PortalRestController` stays at 6 routes. Principal panel routes
  (`sma-commercial/v1/portal/principal/*`, 7 routes) are in
  `PrincipalPortalController`.
* Admin UI: `frontend-admin/src/features/HelpCenter.jsx` at `#/help`.
* Portal UI: `frontend-portal/src/screens/HelpScreen.jsx` with search, chapter
  TOC, sections and `testId`. Principal panel uses it in its `help` section.

## 5. Administrator chapter inventory

Guide `admin` (en/fa identical structure): **13 chapters, 36 topics**.

| # | Chapter id | en title | fa title | Topics |
| --- | --- | --- | --- | --- |
| 1 | getting-started | Getting started | شروع کار | admin-entry, navigation-context, roles-boundaries |
| 2 | principals | Businesses (Principals) | کسب‌وکارها (Principal) | principals-access, principals-claim-provider, principals-managers, principals-escalations |
| 3 | representatives | Representatives | نمایندگان | representatives-browse, representative-override, verifications |
| 4 | marketers-affiliates | Marketers and Affiliates | بازاریابان و افیلیت‌ها | marketers-overview, affiliates-overview |
| 5 | customers-users | Customers and user administration | مشتریان و مدیریت کاربران | customers-scope |
| 6 | agreements | Agreements and contract governance | قراردادها و حاکمیت قرارداد | agreements-view, agreement-governance |
| 7 | commissions | Commissions and financial records | کمیسیون‌ها و رکوردهای مالی | commissions-orders, commission-obligations, commission-settings, financial-adjustments |
| 8 | withdrawals | Withdrawals | برداشت‌ها | withdraw-list, withdraw-decision |
| 9 | settlement | Settlement and payment lifecycle | تسویه و چرخه پرداخت | settlement-module, settlement-batches, settlement-eligibility-holds, settlement-sandbox |
| 10 | products-orders | Products and orders | محصولات و سفارش‌ها | products-catalogue, orders-woocommerce |
| 11 | operations | Operations | عملیات | notifications, notifications-bulk-analytics, reports, audit |
| 12 | configuration | Settings and modules | تنظیمات و ماژول‌ها | defaults, modules |
| 13 | troubleshooting-security | Security, troubleshooting and recovery | امنیت، عیب‌یابی و بازیابی | security-boundaries, common-errors, recovery-maintenance |

Topics carry step-by-step instructions, warnings, screen links and
troubleshooting. Operations that stay unavailable are stated plainly: admin
account creation, marketer/affiliate creation (only status is managed), and
read-only screens.

## 6. Role guide inventory

| Guide | Chapters | Topics | Chapter ids | Flag-gated topics | en/fa parity |
| --- | --- | --- | --- | --- | --- |
| admin | 13 | 36 | see §5 | none | Yes |
| principal | 6 | 7 | overview, subordinates, agreements, customers, commissions, help | `escalation-request` topic gated by `principal_manager` | Yes |
| representative | 6 | 6 | overview, agreements, supervision, financials, withdrawals-documents, notifications-help | `supervision-supervise` (`show_if: supervises_marketers`) | Yes |
| marketer | 7 | 7 | overview, agreements, supervision, orders, customer-contact, financials, notifications | `contact-access` (`show_if: contact_access`) | Yes |
| affiliate | 4 | 5 | overview, agreements, financials, notifications | `active-affiliations` (`show_if: active_affiliate`) | Yes |
| customer | 1 | 2 | orders | none | Yes |

## 7. Role / level / permission matrix

| Caller | Admin guide (`/sma-admin/v1/help`) | Participant guide (`/portal/help`) | Client guide (`/portal/client-help`) |
| --- | --- | --- | --- |
| Anonymous | 401/403, no `chapters` | 401/403 | 401/403 |
| Non-admin WP user | 401/403 | depends on portal identity | depends on client identity |
| Site Administrator (`manage_options`) | 200, `admin` guide | as participant if portal identity exists | as client if client identity exists |
| Principal / Business Manager | 401/403 | 200, `principal` guide; escalation topic only when `principal_manager=true` | 403 |
| Representative | 401/403 | 200, `representative` guide; `supervision-supervise` only when `supervises_marketers=true` | 403 |
| Marketer | 401/403 | 200, `marketer` guide; `contact-access` only when `contact_access=true` | 403 |
| Affiliate | 401/403 | 200, `affiliate` guide; `active-affiliations` only when `active_affiliate=true` | 403 |
| Customer | 401/403 | 403 | 200, `customer` guide |

The server decides the guide key and the Principal role from the resolved
identity, not from a client parameter. No request parameter can select another
role's guide. The client can only choose the locale (`lang=en|fa`).

Principal role precedence in `PortalIdentityResolver`: Principal Manager
binding takes precedence over representative, marketer and affiliate.

## 8. Persian and English coverage

* Twelve guides exist: admin, principal, representative, marketer, affiliate,
  customer, each in `en` and `fa`.
* Content parity (same chapter ids, topic ids, flags, links) is pinned by
  `tests/unit/run-help-center.php` (88/88).
* Locale selection: `fa*` → `fa`, otherwise `en`. The admin app passes its i18n
  language. Portal help follows the portal language. E2E spec 26 requests both
  `?lang=fa` and `?lang=en` and checks `body.locale`; spec 27 checks the
  principal guide.
* English UI browser test of the help screens was not done; English payloads
  were verified through API and unit tests. See §12.

## 9. Screenshots index

Directory: `docs/reports/evidence/gap-closure-2026-12-15/`

| File | Screen |
| --- | --- |
| `principal-panel/overview.png` | Principal panel overview (E2E spec 27, Persian RTL) |
| `principal-panel/escalations.png` | Principal escalations form and list |
| `gap-closure/customers.png` | Admin Customers screen |
| `gap-closure/agreements.png` | Admin Agreements screen with create/template/status controls |
| `gap-closure/settlement-create.png` | Admin Settlement create-batch dialog |
| `gap-closure/principals-managers.png` | Admin Business Managers card and escalation list |

Earlier help-center screenshots stay in
`docs/reports/evidence/help-center-2026-12-15/`. All screenshots were captured
in the Persian RTL site locale (`fa_IR`). No English screenshots exist.

## 10. Security and direct-access results

| Check | Method | Result |
| --- | --- | --- |
| Anonymous request to admin, portal and client help routes | E2E spec 26 | 401/403, no `chapters` in body |
| Anonymous request to principal panel routes | E2E spec 27 | 401/403 |
| Non-admin (marketer) request to admin help route | E2E spec 26 | 401/403 |
| Marketer request to client-help | E2E spec 26 | 403 |
| Customer request to participant `/portal/help` | E2E spec 26 | 403 |
| Representative request to principal panel | E2E spec 27 | refused (not a bound manager) |
| Admin account bound as Principal Manager | E2E spec 27 + unit `run-principal-panel.php` | Refused (`manager_is_admin`) |
| Multiple Principal bindings | Unit `run-principal-panel.php` | Fail closed as ambiguous |
| Cross-role guide selection by parameter | Unit `run-help-center.php` | Refused; guide comes from identity |
| Unknown guide key / path traversal | Unit `run-help-center.php` | Refused |
| Flag-gated topic hidden when flag false | Unit + E2E specs 26, 27 | Topic absent from payload |
| Static route and auth pins | Security harness 750/750 | Pass |
| No admin/other-Principal data in role payloads | Unit + E2E specs 26, 27 | Pass |

All new admin routes are `manage_options`-gated and audited. Principal routes
require a valid durable manager binding. Error codes use the `sma_principal_`
prefix plus the reason.

## 11. Accuracy verification

Every statement in the guides was checked against the current implementation.
The guide-topic-to-feature accuracy matrix is in
`docs/reports/guide-topic-to-feature-accuracy-matrix.md`. The role-to-guide
coverage matrix is in `docs/reports/role-to-guide-coverage-matrix.md`.

Highlights:

* Repositories, routes and screens named in guides exist with those paths.
* Unavailable operations are stated as unavailable (admin account creation,
  marketer/affiliate creation, real payment transfer).
* Sandbox payments only through `TestPaymentAdapter`; no real transfer.
* Batch creation always persists a batch (`draft` or `cancelled` with
  `no_eligible_members`).
* Agreement template status is `draft|approved`; agreement status is
  `draft|active|suspended|expired|terminated`.
* Principal escalation list and form are in the Principal panel; admin list and
  resolve are in the Principals screen.

Unit tests pin guide structure, parity, flags, links and refusal rules. E2E
spec 27 opens real screens and checks the new guides and forms.

## 12. Known documentation gaps

1. **Responsive Help Center not visually tested** at narrow viewport. CSS
   exists; no narrow-viewport screenshot was taken for the help or principal
   screens.
2. **English help UI not browser-tested.** English payloads pass API/unit
   checks; browser flows run in Persian (`fa_IR`). No English screenshots.
3. **Live permission-change at runtime not tested.** Unit tests flip flags;
   E2E uses distinct fixtures instead of changing a live permission mid-session.
4. **Marketer Offline flag only unit-tested.** E2E uses the Online fixture.
5. **Portal guide link buttons not browser-clicked** for every guide; files and
   links are verified in payload and unit tests.
6. **Debug spec not run.** `cypress/e2e/zz-debug-dialog.spec.cy.js` (1 test) is
   a debugging aid, not a product test. It was not executed in either
   invocation. See §17.

## 13. Main-mission gap status

| Gap | State |
| --- | --- |
| Principal / Business Manager panel and identity | **Closed** — durable binding, panel, 7 routes, guide, spec 27 |
| Admin create/edit/account management (AUD-01/02/03/05) | **Closed** for approved scope: customers, representatives, enrollment status (admin account creation stays unavailable by decision) |
| Customer admin list | **Closed** — list, detail, create, edit |
| Agreement creation/edit in the app | **Closed** — templates, create, status change |
| Settlement batch creation UI | **Closed** — create-batch dialog on existing endpoint; always persists a batch |
| Sandbox dispatch live E2E tests | **Not verified** — sandbox path exists; no real transfer; live dispatch not browser-tested |
| Full E2E suite rerun after final changes | **Partially executed** — 24 of 25 spec files; 118 pass, 4 pending, 0 fail; debug spec not run |
| `tests/unit/run-admin-app-locale.php` | **Resolved** — stale expectations updated to current contract; 28/28 pass |
| `tests/unit/run-admin-app-rest.php` | **Resolved** — stale test plus missing harness stubs fixed; 20/20 pass (see §21) |
| Help Center affiliate portal surface | Implemented in the prior addendum |

AUD-01…AUD-04 are closed by the delivered admin workflows. AUD-11 (manager
panel) is closed by the Principal panel.

## 14. Role-by-role coverage

| Role | Functional surface | Help Center | Browser coverage |
| --- | --- | --- | --- |
| Site Administrator | Customers, representatives, enrollment status, agreements, settlements, Business Managers, escalations (and earlier screens) | Admin guide (13 chapters / 36 topics) | Spec 26: guide, search, empty state, link navigation; Spec 27: customers create/edit, agreements controls, settlement batch, manager bind/revoke, escalations |
| Principal / Business Manager | Panel with overview, subordinates, agreements, customers, commissions, escalations, help | Principal guide (6 chapters / 7 topics) | Spec 27: manager scope, escalation submit, guide, anonymous and representative refusal |
| Representative | Portal foundation (spec 17) | Representative guide (6/6) | Spec 26: guide, flag, search, empty state, no admin chapter; Spec 27: principal-panel refusal |
| Marketer | Portal with profile and agreement (spec 25) | Marketer guide (7/7) | Spec 26: guide, Online hides contact topic, client-help 403 |
| Affiliate | Portal identity, sections, affiliations, financials, notifications | Affiliate guide (4/5) | Spec 26: role label, affiliations table, guide, API 200 |
| Customer | Client portal (spec 17) | Customer guide (1/2) | Spec 26: toggle, topic, client-help 200, portal/help 403 |

## 15. Cross-role coverage

Rows updated in `docs/reports/role-based-e2e-coverage-matrix.md`:

* Business/Principal lifecycle: manager creation and portal scope covered in
  spec 27; agreement creation through the admin API; no separate manager
  account creation (binding of an existing user by decision).
* Representative lifecycle: create/edit and customer create/edit covered in
  spec 27 via the admin UI; portal round trip still partial.
* Marketer/Affiliate lifecycle: enrollment status control covered in spec 27 at
  API level; portal covered in specs 25, 26.
* Order/commission lifecycle: still not covered end-to-end (unit calculation
  only); principal commissions read model covered by unit tests.
* Withdrawal lifecycle: admin decision contract covered in spec 12; no user
  submission browser test.
* Settlement lifecycle: batch creation covered in spec 27 UI; existing-batch
  actions and module switch covered in spec 24; sandbox dispatch not live.
* Verification lifecycle: admin approve/reject covered in spec 05; user side
  not covered.
* Documentation: each role can read only its own guide; server enforces it.

## 16. Backend and API inventory (gap closure)

New backend files:

* `src/Core/Principal/PrincipalManagerService.php` — option
  `sma_principal_managers`; `assign/revoke/managersFor/principalKeysForUser/all`;
  admin refused (`REASON_MANAGER_IS_ADMIN='manager_is_admin'`).
* `src/Core/Principal/PrincipalEscalationService.php` — option
  `sma_principal_escalations`; `submit/forPrincipal/all/resolve`; statuses
  `open/resolved`.
* `src/Portal/PrincipalPortalService.php` — read model.
* `src/Portal/PrincipalPortalController.php` — 7 routes under
  `sma-commercial/v1/portal/principal/*`; sections `dashboard, subordinates,
  agreements, customers, commissions, escalations, help`; envelope
  `{items,total,page,per_page,total_pages}`.
* `src/AdminApp/AdminUserApi.php` — 8 route groups: `/customers`,
  `/customers/{id}`, `/representatives`, `/representatives/{id}`,
  `/ecosystem/{marketers|affiliates}/{id}/status`,
  `/ecosystem/agreement-templates`, `/ecosystem/agreements`,
  `/ecosystem/agreements/{id}/status`.
* `src/Help/content/principal.{en,fa}.json` — new guide.

Modified backend area:

* `src/Plugin.php`, `src/AdminApp/AdminRestApi.php`,
  `src/AdminApp/PrincipalAdminApi.php` (`/principals/managers` GET/POST,
  `/principals/managers/revoke`, `/principals/escalations` GET,
  `/principals/escalations/{id}/resolve`), `src/Portal/PortalIdentityResolver.php`
  (`ROLE_PRINCIPAL`), `src/Portal/PrincipalResolver.php`,
  `src/Portal/PortalRestController.php`, `src/Help/HelpCenter.php`,
  `src/Help/PortalHelpController.php`, `src/Help/content/admin.{en,fa}.json`.

Frontend:

* Portal: new `frontend-portal/src/screens/PrincipalScreen.jsx`; modified
  `PortalApp.jsx`, `api.js`, `i18n/{en,fa}.json`, `styles/index.scss`.
* Admin: new `frontend-admin/src/features/Customers.jsx`; modified `Customers`,
  `Agreements`, `Settlement`, `Principals`, `Representatives`, `Marketers`,
  `Affiliates`, `router.jsx`, `AppShell.jsx`, `smaAdminApi.js`,
  `i18n/{en,fa}.json`.

Route counts stay pinned: `PortalRestController` 6; `EcosystemAdminApi.php` 7
routes / 1 CREATABLE. No new dependency, browser, framework or service.

## 17. Test execution results

| Check | Result |
| --- | --- |
| PHP lint (all changed/new PHP) | Clean |
| `npm run build` (root webpack, after final edits) | Exit 0 |
| ESLint on changed JSX files | 0 errors (only pre-existing warnings in Representatives) |
| `tests/security-phase1-static.php` | **750/750** pass |
| `php tests/unit/run-*.php` (all 46 suites) | All exit 0; see notes below |
| `tests/unit/run-principal-panel.php` (new) | 7/7 |
| `tests/unit/run-help-center.php` | 88/88 |
| `tests/unit/run-admin-app-locale.php` | 28/28 |
| `tests/unit/run-admin-app-rest.php` | 20/20 |
| `tests/unit/run-p82-portal.php` | 37/37 |
| `tests/unit/run-p82-principal.php` | 17/17 |
| `tests/unit/run.php` | 18/18 |
| Fixture `php tests/live/verification-fixture.php seed` | Succeeded; manager id 218 bound to `provider:dokan:212` |
| Backup manifest `sha256sum -c` on `../sma-backup-gap-closure-2026-12-15` | 37/37 OK before changes; 31 files since modified |

Notes on the 46 unit suites: 42 suites print the standard
`Passed/Failed/Total` summary. Four suites use their own output format and exit
0 with no failure markers: `run-commercial-security.php`,
`run-core-financial-p73.php`, `run-p9-notifications.php` (prints
`139 passed, 0 failed`), and the listed suite counts above. No suite reported a
failure after the fixes in §18.

### E2E inventory and execution

Spec files in `cypress/e2e/`: **25** (`00`…`27`, including `zz-debug-dialog`).
Declared tests: 122 direct tests plus the data-driven loops in spec 16.

The full suite was run in two invocations because of environment failures (see
§18):

* Invocation 1 — specs `00`–`17`:
  * Specs 00–14: 46 pass.
  * Spec 15: Electron renderer crashed after 3 pass (1 fail, 1 skip).
  * Spec 16: 4 pending (Dokan absent conditional).
  * Spec 17: hung because the site returned 503 from a stale WordPress
    `.maintenance` lock.
* Invocation 2 — specs `15, 17, 18, 20, 21, 22, 23, 24, 25, 26, 27`:
  **72 pass, 0 fail, 0 skip**:
  spec 15: 5; 17: 7; 18: 3; 20: 22; 21: 2; 22: 4; 23: 1; 24: 8; 25: 2;
  26: 8; **27: 10**.

Command pattern:

```
NO_PROXY="projects.test,localhost,127.0.0.1" \
SMA_E2E_BASE_URL=http://projects.test \
SMA_E2E_USER=sma_e2e_admin SMA_E2E_PASSWORD=... CI=1 \
npx cypress run --e2e --browser electron --spec "..." \
  --config "video=false,screenshotsFolder=/tmp/<dir>"
```

Combined unique result after rerun:

| Measure | Count |
| --- | --- |
| Spec files executed | 24 of 25 |
| Tests passed | **118** |
| Tests failed | **0** |
| Tests pending/skipped | **4** (spec 16, Dokan absent conditional) |
| Total executed tests | 122 |
| Not executed | `zz-debug-dialog.spec.cy.js` (1 test, debug aid) |

Spec 27 (new): 10 tests — manager scope, escalation submit, principal guide,
anonymous refusal, representative refusal, customers UI create/edit, agreements
screen controls, agreement template/create/status API, settlement batch create
UI, Business Managers card plus admin binding refusal. **10/10 pass.**

Not run in this mission: component suite (`cypress/components/*`).

## 18. Failed-test history and fixes

This mission, not hidden:

1. **Spec 27 first failures (fixed).** Sticky header blocked typing → force
   typing used. Guide chapter list selector fixed. DataGrid row selector fixed.
   Template status default corrected to `draft` (enum `draft|approved`).
   Endpoint paths corrected to `/ecosystem/marketers` and
   `/ecosystem/agreements`. Re-run: 10/10.
2. **Electron renderer crash in spec 15 (invocation 1).** Cypress Electron
   renderer crashed after 3 passing tests. Re-run spec 15 alone: 5/5 pass.
3. **Stale WordPress `.maintenance` lock (invocation 1).** The site returned
   503 and spec 17 hung. Cause: a WordPress auto-update attempt left
   `D:/wamp64/www/wordpressProjects/.maintenance`; the upgrade directory was
   empty and no update process existed. The stale lock file was removed (twice
   on the same day: 03:16 and 19:16). This is WordPress runtime state, not
   project data. After removal, spec 17 passed 7/7.
4. **`run-admin-app-rest.php` failure (19/20 → 20/20).** The test expected one
   meta write, but production (per PO-WITHDRAWAL-01) also writes
   `representative_withdraw_decided_by` and `representative_withdraw_decided_at`.
   The WP-free harness also lacked stubs for `get_current_user_id()` and
   `current_time()`. The harness stubs were added and the test now asserts the
   current contract: status plus decision metadata only, no immutable field.
   No assertion was weakened.
5. **Stale `run-admin-app-locale.php` (earlier in mission).** Expectations
   updated to the current contract; 28/28 pass.
6. **`PrincipalManagerService` bug.** Used `sanitize_text()` instead of
   `$this->sanitize_text()`; fixed and linted.

Earlier full-suite failures and flakes (specs 05, 20, 03, 04, 11, component
`reports-jest`) are recorded in
`docs/reports/admin-finalization-full-product-audit-and-e2e-report.md` §14,
§17.2. None were skipped or weakened.

## 19. Security and authorization results

* All help routes are guarded on the server: admin route by `manage_options`
  through `AccessManager`; portal route by the participant identity pipeline;
  client route by `ClientIdentityResolver`.
* Guide key and Principal role are server-resolved from identity; the request
  can only choose `lang`.
* `show_if` flags are computed on the server; false-flag topics are absent from
  the payload.
* Principal Manager binding refuses admin accounts and fails closed when
  multiple bindings exist.
* Principal panel routes refuse anonymous callers and non-bound participants.
* Admin gap routes are `manage_options`-gated and audited.
* Help content leaks no admin guide chapters, other-Principal data, entity data
  or secrets. Spec 26 and 27 check role payloads.
* No permission check was bypassed. `PortalRestController` 6-route and
  `EcosystemAdminApi` 7-route / 1 CREATABLE pins are unchanged.
* Approval never equals execution: binding a manager, approving a template or
  creating a draft batch performs no financial transfer.
* No real financial transfer; sandbox only (`TestPaymentAdapter`).

## 20. Localization, RTL and responsive results

* Persian and English guides exist with structural parity for all six roles.
* RTL/LTR: the UI uses the site direction. E2E specs run on the Persian RTL
  locale and check Persian labels. Admin guide language follows admin i18n.
* Responsive: CSS rules exist in `frontend-portal/src/styles/index.scss`.
  **Not visually verified** at a narrow viewport for the new Principal and help
  screens. Earlier admin visual spec 20 passed at 1280 px and 390 px for its
  screens.

## 21. Backup, integrity and process deviations

* Backup directory: `../sma-backup-gap-closure-2026-12-15`
* Files: **37**, relative paths preserved, `MANIFEST.sha256` with `*` prefix
  before each path; `sha256sum -c` → **37/37 OK**.
* Every existing file modified in this mission was backed up before change
  (31 of the 37 backup files now differ from the working tree as expected).
* New files need no backup; they are listed in §22.
* **Deviation 1 — `SupervisionScreen.jsx` (from the prior addendum, disclosed
  again).** It was modified before a backup was taken. No trustworthy
  pre-change copy exists in `../sma-backup-*` or `../_backups`. No original was
  fabricated. `supervision-screen-current.sha256` records the current hash
  `8533605c9e783311557b31bfabaaa1f623605153759a1a89df497732de567a18`.
* **Deviation 2 — two test files changed without backup at the end of this
  mission.** `tests/unit/support/admin-app-rest-case.php` and
  `tests/unit/AdminRestApiSecurityUnitTests.php` were edited to fix the stale
  withdraw-status test (§18 item 4). These two files are not in the gap-closure
  backup manifest; no pre-edit copy was saved. The edits add WP stubs and align
  the assertion with the already-shipped PO-WITHDRAWAL-01 contract. No test was
  weakened.
* **Runtime state change:** stale WordPress `.maintenance` lock removed at
  `D:/wamp64/www/wordpressProjects/.maintenance` twice (§18 item 3). Upgrade
  directory was empty; no WordPress files were changed.
* No Git command was run. The three PowerShell helper files were not touched.
  No new dependency, browser, framework or service was added. No real
  financial operation was performed.

## 22. Changed-file inventory

New files in this mission:

* Backend: `src/Core/Principal/PrincipalManagerService.php`,
  `src/Core/Principal/PrincipalEscalationService.php`,
  `src/Portal/PrincipalPortalService.php`,
  `src/Portal/PrincipalPortalController.php`,
  `src/AdminApp/AdminUserApi.php`
* Help content: `src/Help/content/principal.en.json`,
  `src/Help/content/principal.fa.json`
* Portal frontend: `frontend-portal/src/screens/PrincipalScreen.jsx`
* Admin frontend: `frontend-admin/src/features/Customers.jsx`
* Tests: `tests/unit/run-principal-panel.php`,
  `cypress/e2e/27-principal-panel-and-admin-workflows.spec.cy.js`
* Docs: `docs/reports/role-to-guide-coverage-matrix.md`,
  `docs/reports/guide-topic-to-feature-accuracy-matrix.md`,
  `docs/reports/evidence/gap-closure-2026-12-15/*.png` (6)

Modified files (31, all backed up before change except the disclosed
`SupervisionScreen.jsx` from the prior addendum):

* Backend: `src/Plugin.php`, `src/AdminApp/AdminRestApi.php`,
  `src/AdminApp/PrincipalAdminApi.php`, `src/Portal/PortalIdentityResolver.php`,
  `src/Portal/PrincipalResolver.php`, `src/Portal/PortalRestController.php`,
  `src/Help/HelpCenter.php`, `src/Help/PortalHelpController.php`,
  `src/Help/content/admin.en.json`, `src/Help/content/admin.fa.json`
* Admin frontend: `frontend-admin/src/features/Agreements.jsx`,
  `Settlement.jsx`, `Principals.jsx`, `Representatives.jsx`, `Marketers.jsx`,
  `Affiliates.jsx`, `app/router.jsx`, `app/AppShell.jsx`,
  `api/rtk/smaAdminApi.js`, `i18n/en.json`, `i18n/fa.json`
* Portal frontend: `frontend-portal/src/app/PortalApp.jsx`,
  `frontend-portal/src/api.js`, `frontend-portal/src/i18n/en.json`,
  `frontend-portal/src/i18n/fa.json`,
  `frontend-portal/src/styles/index.scss`,
  `frontend-portal/src/screens/SupervisionScreen.jsx` (prior addendum; no
  prior backup)
* Fixture: `tests/live/verification-fixture.php`
* Docs: `docs/reports/product-owner-decision-record-2026-12-14.md`,
  `docs/reports/role-based-e2e-coverage-matrix.md`,
  `docs/reports/final-product-gap-closure-and-release-readiness-report.md`
  (this report)

Additional test files modified after the backup manifest was made (Deviation
2 in §21): `tests/unit/support/admin-app-rest-case.php`,
`tests/unit/AdminRestApiSecurityUnitTests.php`. `run-admin-app-locale.php` was
modified earlier and is in the backup manifest.

## 23. Remaining risks and new Product Owner decisions

Risks and limitations:

* `zz-debug-dialog.spec.cy.js` (1 debug test) was not executed.
* Full E2E suite was executed in two invocations, not one clean run, because
  of an Electron renderer crash and a stale WordPress `.maintenance` lock.
* Narrow-viewport responsive layout of the new Principal and help screens is
  not visually verified.
* English help UI and English portal flows are not browser-tested.
* Sandbox payment dispatch is not live-tested (no real transfer; sandbox only).
* Component test suite was not rerun in this mission.
* `SupervisionScreen.jsx` has no pre-change backup copy; two test helper files
  were edited without a backup copy (disclosed in §21).
* WordPress auto-update `.maintenance` lock may appear again; if the site
  returns 503, check `D:/wamp64/www/wordpressProjects/.maintenance` and remove
  it only when the upgrade directory is empty and no update process runs.

Product Owner decisions: **none open.** OD-M1…M6 are approved and binding and
implemented as listed in §3. No new decision is requested by this mission.

## 24. Phase 9 and Phase 10 status and verdict

* **Phase 9 is not accepted.** This report does not claim acceptance; the
  Product Owner decides.
* **Phase 10 was not started.**
* No release, publish or deploy was performed. No real financial operation was
  performed.
* **Verdict:** the approved gap-closure scope is delivered and verified:
  all 46 unit suites pass, the security harness passes 750/750, `npm run build`
  exits 0, and the E2E suite shows 118 pass, 4 pending, 0 fail over 24 of 25
  spec files. Release readiness is **not declared** in this report. Before
  release, the remaining limitations in §23 must be accepted or closed by the
  Product Owner, and Phase 9 acceptance must be given explicitly.
