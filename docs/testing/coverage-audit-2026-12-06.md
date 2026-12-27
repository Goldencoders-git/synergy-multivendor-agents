# Product-Wide Test Coverage Audit — Synergy Multivendor Agents

> Date: 2026-12-06. Scope: the whole implemented plugin, both runtime
> configurations (WooCommerce only / WooCommerce + Dokan). This is a test
> audit, not a development phase and not a product acceptance decision.
> Machine-readable evidence: `docs/testing/evidence/coverage-audit-20261206.json`.

## A. Product inventory and test architecture inspected

**Runtime.** WordPress 7.1.5, PHP 8.2.27, MySQL 9.1.0, WooCommerce 10.4.3,
Dokan Lite 4.2.4 (active), site `http://projects.test`, `WPLANG=fa_IR`,
19 `wp_sma_notification*` tables, plugin active.

**Backend (195 PHP files under `src/`).** Core kernel/container/client
contracts, identity/access (resolvers, capability + ownership), events,
durable financial ledger (journal, recovery, schema), durable notification
engine (queue, delivery, retention, templates, recipients, authorizer,
analytics, audit chain, bulk campaigns, channels), Principals/lifecycle,
commercial modules (representatives, affiliates, marketers, settlement,
attribution, commission), portal layer (agent portal, client portal, vendor
notification REST, provider adapters), admin REST/AJAX surfaces,
representative legacy surfaces.

**Frontend.** `frontend-admin` (AppShell, PrincipalContext, router, 13
feature screens, RTK Query API, i18n fa/en, RTL theme) and
`frontend-portal` (agent PortalApp with six screens, client portal app,
i18n, state blocks).

**Test architecture (unchanged, extended).** Framework-free PHP runners
(`tests/unit/run*.php`) + static security harness + env-gated live harness
(`tests/live/`); Cypress component testing through the real webpack graph
(`cypress/components`, `cypress/unit`, shared `mountApp`/`mountPortal`/
`mountClient` + `mswInterop` island); Cypress E2E against the live
WordPress (`cypress/e2e`, `SMA_E2E_BASE_URL` gate). No new framework, no
Playwright/Jest, no dependency changes.

## B. Coverage traceability matrix

Legend: **CT** = Cypress component, **E2E** = Cypress E2E (live), **PHP** =
framework-free PHP runner. “New” marks tests added in this audit.

| # | Capability | Primary sources | Existing tests | Added / expanded | Result |
|---|---|---|---|---|---|
| 1 | Admin authentication & app shell | `AdminAppAssets`, `AdminRestApi` | PHP `run-admin-app-rest` (20), E2E 01 (4) | — | PASS |
| 2 | Dashboard KPIs, recent withdrawals, top reps, chart props | `features/Dashboard.jsx` | CT `dashboard-jest` (7) | 401 assertion corrected | PASS |
| 3 | Representatives list, sell/docs toggles, detail + metrics | `features/Representatives.jsx`, `RepresentativeRestController` | CT `representatives-jest` (7), E2E 04 | 401 assertion corrected | PASS |
| 4 | Verification queue, doc-kind filter, approve/delete gates | `features/Verifications.jsx`, `RepresentativeVerifyList` | CT `verifications-jest` (4) + `verifications` (1), E2E 05 (2) | 401 assertion corrected | PASS (1 E2E FAIL, AUD-03) |
| 5 | Withdrawals list + status write, whitelist rejection | `features/Withdraws.jsx`, `RepresentativeWithdraw*` | CT `withdraws-jest` (4) + dialog (2), E2E 06/12, PHP `run-representative-withdraw-security` (17), `run-withdraw-admin-delete-security` (6) | 401 assertion corrected | PASS |
| 6 | Products catalogue, price/stock edit, bot flag contract | `features/ProductsPage.jsx`, `UpdateProduct*Api` | CT `products-jest` (9) + `products-bot-flag` (2), E2E 08, PHP `run` (18) | 401 assertion corrected | PASS |
| 7 | Commission orders / settings | `features/CommissionOrders|Settings.jsx` | CT `commission-orders-jest` (4) + `commission-settings-jest` (6), E2E 02 | 401 assertion corrected | PASS |
| 8 | Reports charts + CSV export | `features/Reports.jsx` | CT `reports-jest` (3) | 401 assertion corrected | PASS |
| 9 | Notification administration list, filters, detail, config, bulk, analytics, localization | `features/Notifications.jsx`, `NotificationAdminApi` | CT `notifications-admin` (2), E2E 14 (8), PHP `run-p9-notifications` (139), `run-core-notifications` (15) | — | PASS |
| 10 | Notification configuration screen (classification, categories, retention, channels, templates, saves) | `features/NotificationSettings.jsx` | none | **New** `notifications-settings.cy.jsx` (5) | PASS |
| 11 | Notification bulk campaigns (preview/draft/execute, group/user targeting) | `features/NotificationBulk.jsx`, `BulkCampaignService` | none at UI layer | **New** `notifications-bulk.cy.jsx` (6) | PASS |
| 12 | Notification analytics + audit chain + CSV export | `features/NotificationAnalytics.jsx`, `AnalyticsService`, `AuditTrail` | none at UI layer | **New** `notifications-analytics.cy.jsx` (6) | PASS (AUD-01 recorded) |
| 13 | Principal context switcher, association validation, claim | `PrincipalContext.jsx`, `PrincipalAdminApi` | CT `principal-switcher` (3), E2E 13 (2), PHP `run-p82-principal` (17) | — | PASS |
| 14 | Agent portal (rep/marketer): overview, agreements, supervision, orders, financials, legacy, errors, RTL | `frontend-portal/screens/*`, `PortalRestController`, `PortalFinancialService` | CT `portal-screens` (12), `portal-i18n` (4), PHP `run-p82-portal` (37), `run-p83-financials` (15) | — | PASS |
| 15 | Portal durable notifications inbox (read, mark-read, actions, preferences) | `frontend-portal/screens/NotificationsScreen.jsx`, `PortalNotificationController` | CT `portal-notifications` (10), PHP `run-p85-notifications` (10) | — | PASS |
| 16 | Client portal own-orders projection | `frontend-portal/client/*`, `ClientPortalRestController` | CT `client-portal` (8), PHP `run-p84-client` (12) | — | PASS |
| 17 | Vendor notification inbox — Dokan active | `VendorNotificationController`, `DokanProviderAdapter`, `VendorSurfaceResolver` | PHP `run-p85-notifications`, `run-p82-dokan-adapter` (5), live harness | **New** E2E `15-vendor-notifications-dokan` (5) | PASS |
| 18 | Vendor notification inbox — Dokan absent fallback | `VendorNotificationController::guard`, `DokanProviderAdapter` | PHP `run-p82-dokan-adapter`, `run-p81-access` (22) | **New** E2E `16-dokan-absent-fallback` (4, env-gated) | PASS in the Dokan-absent window |
| 19 | Commercial representatives/affiliates/marketers agreements, assignments, settlements | `src/Commercial/**` | PHP `run-commercial-*` (17/14/15/9/16), `run-commission-regression` (16), `run-commercial-woo-lifecycle` (8) | — | PASS |
| 20 | Attribution + commission calculation | `src/Commercial/Attribution/**` | PHP `run-commercial-attribution` (11), `run-commercial-commission` (20) | — | PASS |
| 21 | Durable financial ledger (claims, journals, recovery, settlement tiers) | `src/Core/Financial/**` | PHP `run-core-financial` (18), `-durable` (175), `-journal` (497), `-p72` (450), `-p73` (266), `-p74` (294) | — | PASS (simulator tier; real MySQL multi-process BLOCKED) |
| 22 | Notification engine + durable pipeline, live load/drain/retention/audit | `src/Core/Notifications/**` | PHP `run-core-notifications` (15), `run-p9-notifications` (139), live harness 172 checks, E2E 14 | — | PASS |
| 23 | i18n / RTL / locale persistence | `i18n/*`, `LanguageToggle`, E2E 03 | CT `i18n-interpolation`, `unit/config-i18n` (4), `portal-i18n` (4), E2E 03 (4) | — | PASS |
| 24 | Lazy chunks and asset paths | `build/`, `AdminAppAssets` | E2E 11 | — | PASS |
| 25 | Static security invariants (nonce/capability/ownership/secret hygiene) | whole tree | `tests/security-phase1-static.php` (738) | — | PASS |

## C. Before / after statistics (actual runs, not estimates)

### Cypress component
| | Specs | Tests | Passing | Failing | Exit |
|---|---|---|---|---|---|
| Baseline (2026-12-06, pre-audit) | 33 | 217 | 210 | 7 | 7 |
| Final | 36 | 234 | 234 | 0 | 0 |
| Added | +3 | +17 | — | — | — |

Baseline failures were all one stale expectation repeated in seven specs:
they asserted the raw WordPress message (`Cookie nonce is invalid.`) on HTTP
401, while `ErrorState` deliberately renders the session-expired guidance for
every 401 (`frontend-admin/src/components/Atom.jsx`). The assertions were
corrected to the stronger security contract, not deleted. The 403 cases that
assert the server message were left unchanged and still pass.

### Cypress E2E (live WordPress)
| | Specs | Tests | Passing | Failing | Pending | Exit |
|---|---|---|---|---|---|---|
| Baseline | 12 | 31 | 30 | 1 | 0 | 1 |
| Final | 14 | 40 | 35 | 1 | 4 | 1 |
| Added | +2 | +9 | +5 active, +4 gated | — | — | — |

The single failure is the pre-existing legacy spec 05 (AUD-03), reproduced in
both runs. The four pending tests are the Dokan-absent spec, which self-skips
outside the deactivation window; they passed 4/4 while the window was open.

### PHP
| Suite family | Runners | Assertions | Result |
|---|---|---|---|
| Unit/domain/security runners | 40 | 2,308 | 0 failures |
| Static security harness | 1 | 738 | PASS |
| PHPUnit mode-contract verifier | 1 | 5 contract cases | PASS |
| **Total** | **42** | **3,046** | **all exit 0** |

No PHP source or test was changed; the suites were re-run after all edits.

### Lint / build
- `npx eslint frontend-admin frontend-portal` → 0 errors, 9 pre-existing
  warnings, exit 0.
- No build was required: no production JS/PHP file changed.
- Directly linting the new Cypress specs reports `no-undef` for
  `cy/describe/it/expect` — the repository ESLint config does not declare the
  Cypress globals for any spec (all 33 pre-existing specs behave identically).
  No suppression was added.

## D. Dokan compatibility results

| Configuration | What ran | Result |
|---|---|---|
| **B. Dokan 4.2.4 active** | Full component battery, full E2E suite, all PHP suites, new E2E spec 15, live REST probe | PASS. Vendor route returns 200 with `surface=dokan`; anonymous 401; forged notification read 404; preferences scoped to the caller; result stable across a reload. |
| **A. Dokan installed but inactive** | 8 Dokan-sensitive PHP suites, adapter capability probe, E2E 01 + 13 + new spec 16 | PASS. Adapter reports `available=false, operational=false`, `vendorIdForUser(181)=0`; admin app renders the dashboard; namespaces `sma-admin/v1` and `sma-commercial/v1` stay registered; vendor inbox refuses with 403 `no_identity`; portal host renders no mount node; site HTTP 200, no fatal. |
| **A'. Dokan not installed** | — | NOT EXECUTED. The plugin directory is present on disk; removing it is destructive, so this is BLOCKED by the safety rules. The inactive state above exercises the same `function_exists` fallbacks. |
| **C. State transitions** | Deactivate → absent run → reactivate | PASS. `active_plugins` digest `c04d9f60…` before, `a07f3941…` absent, restored **exactly** to `c04d9f60…`; Dokan 4.2.4 reloaded; the vendor route returned 200 `surface=dokan` again with the existing Principal still present (3 Principals). |

## E. Remaining coverage gaps

1. **Client portal E2E — BLOCKED.** The live database holds 0 customer-role
   users and 0 customer orders (read-only probe), so no genuine client journey
   can be created without seeding production-like data. The projection is
   covered at component level (8 tests) and PHP level (12 tests).
2. **Agent portal E2E as a Representative — BLOCKED.** User `sma_e2e_rep`
   (ID 183) exists, but no credentials were supplied for a representative
   browser session. Portal behavior is covered by 16 component tests and 37
   PHP tests.
3. **Vendor dashboard UI E2E — NOT APPLICABLE as a UI.** This repository does
   not mount a Dokan vendor-dashboard screen; the vendor inbox is a REST
   surface whose presentation is hosted by Dokan. The audit covers the real
   REST contract end-to-end in the browser session instead.
4. **Real MySQL multi-process ledger and real payment-provider execution —
   BLOCKED.** The durable suites run against the documented contract
   simulator and `TestPaymentAdapter`.
5. **PHPUnit integration suite — NOT EXECUTED.** Still needs a dedicated WP
   test installation; unchanged from the documented baseline.
6. **Error states of the notification configuration screen — no test
   possible** until AUD-02 is corrected; the screen has no error branch.

## F. Product defect register (not corrected — production-code boundary)

| ID | Severity | Area | Expected | Actual | Recommendation |
|---|---|---|---|---|---|
| AUD-01 | low-medium | Analytics CSV export | Export fetched on demand only | Opening the screen issues 2 `GET /notifications/analytics/export` calls before any click (auto-fetching `useQuery` + `refetch`) | Make the endpoint a lazy query or skip until clicked |
| AUD-02 | medium | Notification settings | Failed config read shows an error state with retry | `if (query.isLoading \|\| !config)` leaves an endless spinner; no ErrorState and no retry | Render `ErrorState` with `query.refetch` on `query.error` |
| AUD-03 | medium | Verification workflow (legacy E2E) | Confirm button `تأیید` exists in the dialog | Never appears within the 25 s budget; all other verification assertions pass; reproduced twice | Owner triage of the intended confirm label/i18n key |

Evidence: AUD-01 `/tmp/ct-new.log`; AUD-02 source inspection of
`NotificationSettings.jsx`; AUD-03 `cypress/screenshots/05-verification-workflow.spec.cy.js/`
and `/tmp/final-e2e.log`.

## G. Environment and backup evidence

- **Backup:** `D:\wamp64\wordpressProjects\_backups\p10-testaug-20261206-195942`
  (outside the source tree), containing `cypress/`, `tests/`, `docs/testing/`.
  171 files, `SHA256SUMS` verified 171 OK / 0 FAILED, exit 0.
- **Files changed:**
  - added `cypress/components/notifications-settings.cy.jsx`,
    `notifications-bulk.cy.jsx`, `notifications-analytics.cy.jsx`;
  - added `cypress/e2e/15-vendor-notifications-dokan.spec.cy.js`,
    `16-dokan-absent-fallback.spec.cy.js`;
  - edited `cypress.config.js` (expose `smaDokanState`);
  - corrected the 401 assertion in `commission-orders-jest`, `dashboard-jest`,
    `products-jest`, `reports-jest`, `representatives-jest`,
    `verifications-jest`, `withdraws-jest`;
  - docs: this report, the evidence JSON, and the test-matrix addendum.
- **Production code: zero changes.** No PHP/JS business logic, no dependency,
  no build configuration was modified.
- **Environment modifications and restoration:** Dokan deactivated for the
  audited window and restored byte-for-byte (digest above). WordPress users,
  roles, products and orders were not modified. The one new database row is
  `provider:dokan:181`, created by the product itself when the live vendor
  read resolved the signed-in test administrator as a Dokan vendor; the
  notification rows (5) and queue rows (4) are residue of the pre-existing
  live bulk-execute spec. The hash-linked audit chain (4,392 rows) was not
  edited or pruned.
- **Commands:** `npx cypress run --component --browser electron`;
  `SMA_E2E_BASE_URL=http://projects.test SMA_E2E_USER=… CI=1 npx cypress run
  --e2e --browser electron --config video=false` (plus `SMA_DOKAN_STATE=absent`
  for spec 16); `php tests/unit/run-*.php`, `php tests/security-phase1-static.php`,
  `php tests/verify-phpunit-modes.php`; `npx eslint frontend-admin frontend-portal`.

## H. Final assessment

- **Coverage quality:** the backend is densely covered (3,046 PHP assertions
  across 42 runners, including live integration), and the frontend now has
  component coverage for all 13 admin feature screens plus both portals.
  Before this audit three notification screens had no browser-level tests at
  all; seven component specs encoded a stale 401 expectation.
- **Critical uncovered risks:** the client journey and representative-portal
  journey are unproven in a real browser (no identities/credentials); the
  vendor inbox has REST end-to-end proof but no rendered UI proof because this
  repository owns no vendor dashboard view.
- **Regression readiness:** strong at unit/API/component level and for the
  admin E2E journeys; the full E2E suite remains red for one legacy scenario
  (AUD-03), and the three defects above should be triaged before a release
  gate is claimed.
- **Dokan compatibility confidence:** high. Both static configurations were
  executed on the same site with a byte-exact restore, and the transition
  (off → on) was verified. Only “Dokan deleted from disk” is untested by
  design.
- **Remaining blockers:** AUD-03 and the two known notification-screen defects
  need owner decisions; client/representative E2E needs dedicated accounts;
  real MySQL multi-process financial guarantees need infrastructure.
