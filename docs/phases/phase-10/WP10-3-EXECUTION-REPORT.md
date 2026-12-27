# WP10-3 — Release-Candidate Integration Verification — Execution Report

> **Mission:** WP10-3 — Release-Candidate Integration Verification (Phase 10),
> under the Product Owner authorization of 2026-12-23.
> **Date:** 2026-12-23.
> **Status:** **COMPLETE** — all feasible approved WP10-3 verification is
> finished, with limitations recorded. **RC candidate: NOT READY for WP10-4**
> pending a Product Owner decision on new confirmed High defect WP10-3-D01.
> **Mission type:** read-only verification and documentation/evidence only.
> No product fix, no test change, no configuration change, no Git operation.
> **Stop condition:** WP10-4 is NOT started. Wait for Product Owner review and
> authorization.

---

## 1. Executive summary

WP10-3 verified the integration integrity and technical readiness of the
current release-candidate source and build on the shared
`http://projects.test` site.

**Candidate.** The candidate source and build artifacts are unchanged since
the WP10-2 full run: the 402-file source manifest and the build artifact
hashes verify OK. Plugin header version is 1.0.1. The runtime environment has
drifted since the WP10-1 inventory: WordPress is now 7.2 (DB revision 64486),
Dokan Lite is 5.3.11, WooCommerce is 10.4.5, PHP is 8.2.27 / 7.4.33. WP10-1
recorded WordPress 7.1.5 (DB revision 61833) and Dokan 4.2.4. The WP10-2 full
run did not record its runtime versions.

**Checks executed (all read-only).** PHP lint passes on 211 files under both
PHP 8.2.27 and 7.4.33. ESLint reports 0 errors and 10 existing warnings. All
46 PHP unit runner suites pass with exit 0. The PHPUnit unit mode passes 18
tests / 18 assertions. The static harness passes 745 assertions. The PHPUnit
integration suite remains **BLOCKED** (34 skipped). Read-only WP-CLI probes
confirm active plugins, route registration, permission callbacks, options,
table health, Principal rows and Journal balance. Unauthenticated REST
probes return 401 on all tested data and Help routes. A read-only reflection
reproduction confirms the new defect on both PHP runtimes.

**New confirmed defect — WP10-3-D01 (High, not fixed).** Both product-write
REST endpoints, `GET /wp-json/synergy/v1/updateproduct` (price/sale/stock)
and `GET /wp-json/synergy/v1/updateproductbybot` (bot flag), save the product
and then throw a `TypeError` in `build_response()`: the declared return type
`stdClass` resolves in namespace `SMA\Management` to
`SMA\Management\stdClass`, but the method returns a global `stdClass`. Two
PHP fatal entries exist in the WordPress debug log during the WP10-2 full run
(22-Dec-2026 22:40:13 and 22:40:24 UTC). The product change persists, the
response is HTTP 500, and the admin UI shows an error. Specification 02 did
not catch this because its product tests assert only the request URL, not
the response status or saved state (WP10-3-C01).

**Reused evidence.** The WP10-2 full run (45 specs, 193 tests, 189 passed,
0 failed, 4 pending, 0 skipped, exit 0) is reused. A new Cypress run was not
performed because the candidate is unchanged, the new defect is already
proven by the run's own debug-log entries and by reflection, and calling the
product endpoints in a browser would write to the shared site. The 4 pending
Dokan-absent tests stay **BLOCKED** and are never counted as passing.

**Security and financial integrity.** Journal integrity is clean: 122 posted
entries, 244 lines, debit sum = credit sum = 3050.000000, zero defect rows,
sequence 122. All sampled data routes have permission callbacks; unauthenticated
requests return 401; Principal isolation evidence remains valid; only the
network-free `TestPaymentAdapter` is shipped. No security bypass,
cross-Principal leakage, data corruption, incorrect financial calculation,
duplicate financial obligation or unintended financial execution was found
in WP10-3.

**Carried-forward WP10-2 findings.** WP10-2-D01 (Medium defect, fail-closed),
WP10-2-D02, WP10-2-D03 and WP10-2-A01 remain open and are not reclassified.

**Recommendation.** WP10-3 is **COMPLETE with limitations**. The RC candidate
is **NOT READY for WP10-4** until the Product Owner decides on WP10-3-D01
(authorize a corrective side phase or formally accept it as a known
limitation) and on the runtime version drift. Do not start WP10-4 without
explicit Product Owner authorization. This report does not make the final
Phase 10 release go/no-go decision.

---

## 2. Product Owner authorization and scope

### 2.1 Authorized and performed

- Read-only inspection of application code, configuration, build artifacts,
  evidence, database state, options, routes and logs.
- Verification of integration boundaries across WordPress/WooCommerce,
  Principal/role architecture, financial settlement, role portals, Dokan and
  the admin/frontend surfaces.
- Safe build and integration checks: PHP lint on both runtimes, ESLint, PHP
  unit runners, PHPUnit unit mode, static security harness, read-only WP-CLI
  probes, unauthenticated HTTP/REST probes.
- Read-only reflection reproduction of the product-write return-type failure.
- Creation of the WP10-3 report, evidence folder, evidence manifest and the
  related register updates.

### 2.2 Not authorized and not done

- No application code change; no product fix; WP10-3-D01 was not fixed.
- No test or assertion change; D-01 tests were not weakened.
- No database schema or data change; no test fixture record was created.
- No WordPress, WooCommerce, Dokan, payment, server or MySQL configuration
  change.
- No dependency install, infrastructure provisioning, new database,
  environment clone or Docker environment.
- No real payment-provider call, credential or money movement.
- No Dokan deactivation, uninstall or setting change.
- No Git operation, commit, branch, tag or repository-state change; WP10-4
  was not started.
- No new Cypress run (see §6.3).

### 2.3 Side effects observed

- The PHPUnit runner updated `.phpunit.result.cache` (test-tool cache file) at
  2026-12-23 04:04 UTC. No product, test or build file was changed.
- No other project file was written except the WP10-3 evidence and
  documentation files listed in this report.

---

## 3. RC candidate identity and verification baseline

### 3.1 Candidate identity

| Item | Recorded identity | Evidence |
| --- | --- | --- |
| Plugin header version | `1.0.1` (`synergy-multivendor-agents.php`) | `candidate-artifact-hashes.txt`; plugin header |
| Package metadata | `package.json` version `1.0.0` (metadata mismatch only; observation O-02) | `candidate-artifact-hashes.txt` |
| Admin app build | `build/admin-app/js/sma-admin.d2309fb7ebb0daf2072c.js`; `build/admin-app/css/sma-admin.68c109773bf6fa669c9b.css`; `sma-admin.rtl.css` | SHA-256 in `candidate-artifact-hashes.txt` |
| Portal app build | `build/portal-app/js/sma-portal.fcf0737935e07ee90864.js`; `build/portal-app/css/sma-portal.b1c51be749a1c17075c2.css`; `sma-portal.rtl.css` | SHA-256 in `candidate-artifact-hashes.txt` |
| Source manifest | 402 files; SHA-256 captured 2026-12-23T04:16 UTC, re-verified 402/402 OK at 2026-12-23T21:17 UTC | `candidate-source-manifest.sha256` |
| Change check | No application, test, fixture or build file is newer than the WP10-2 full-run end (2026-12-22T23:46:33Z); no such file is newer than the manifest capture (04:16:30 UTC) | file timestamp check; manifest re-verification |
| Build reproducibility | Build artifacts unchanged; `npm run build` was not re-run in WP10-3 | artifact hashes |

The candidate is identified by the recorded file hashes, not only by the
plugin version number. The plugin header (1.0.1) and `package.json` (1.0.0)
disagree; this is a metadata observation only (O-02).

### 3.2 Verification baseline documents inspected

- `docs/phases/phase-10/WP10-1-EXECUTION-REPORT.md`
- `docs/phases/phase-10/WP10-1-READINESS-ASSESSMENT.md`
- `docs/phases/phase-10/WP10-1-ENVIRONMENT-INVENTORY.md`
- `docs/phases/phase-10/WP10-2-EXECUTION-REPORT.md`
- `docs/phases/phase-10/SCOPE_ASSESSMENT.md`
- `docs/phases/phase-10/RISK_AND_TECHNICAL_DEBT_REGISTER.md`
- `docs/phases/phase-10/EXECUTION_PLAN.md`
- `docs/phases/phase-09/ACCEPTANCE_RECORD.md`
- `docs/reports/comprehensive-product-audit-and-e2e-coverage-report.md`
- `docs/reports/role-based-e2e-coverage-matrix.md`
- `docs/reports/feature-to-test-evidence-traceability.md`
- `docs/reports/independent-product-audit-2026-12-14.md`
- `docs/testing/release-gates.md`; `docs/reports/evidence/wp10-2-2026-12-22/EVIDENCE-MANIFEST.md`

### 3.3 Runtime environment baseline (2026-12-23)

| Item | Current state | Baseline comparison |
| --- | --- | --- |
| WordPress | `7.2`; `$wp_db_version` 64486 | WP10-1 inventory: 7.1.5, DB revision 61833. Exact update time is not recorded in WP10-3 evidence |
| WooCommerce | `10.4.5` (active) | Same version as WP10-1 |
| Dokan Lite | `5.3.11` (active); main file mtime 2026-12-22 17:33 UTC | WP10-1 inventory: 4.2.4 |
| Plugin | `synergy-multivendor-agents` 1.0.1, active | Unchanged |
| HPOS | custom order tables enabled = yes, created = yes, sync = no | Unchanged |
| PHP | 8.2.27 and 7.4.33 available | Unchanged |
| Site health | `home=200`, `rest=200`, `maintenance=no`; all checked plugin tables OK | Healthy at WP10-3 probe time |
| Active plugins | 8, including Dokan Lite, WooCommerce, plugin, synergy-order-rules, synergy-role-manager and synergy-test | Dokan and WooCommerce active |

Baseline limitation (WP10-3-E01): the candidate source is unchanged, but the
runtime environment changed after the WP10-1 inventory and the WP10-2 report
did not record its runtime versions. The WP10-2 full-suite result therefore
cannot be tied with certainty to the current WordPress 7.2 and Dokan 5.3.11
versions.

### 3.4 Data-plane baseline (read-only)

- 32 `sma` tables present; key tables pass read-only `CHECK` status.
- `wp_sma_principals`: 4 rows (1 `single_vendor`, 3 `provider_vendor` with
  provider `dokan`, all `active`).
- `wp_sma_principal_admins`: 2 rows for 2 distinct users; the site has 3
  administrator accounts.
- `wp_sma_principal_audit`: 14 rows. Schema markers: Principal schema 1,
  migration 1, financial schema 2.
- Financial journal: 122 posted entries; 244 lines; debit count 122 with sum
  3050.000000; credit count 122 with sum 3050.000000; zero defect rows;
  `sma_financial_journal_defects` rows 0; sequence last 122 for both journal
  entries and financial records; reversal entries 0.
- `wp_sma_financial_idempotency`: 123 rows; `wp_sma_financial_attempts`: 123
  rows; `wp_sma_financial_records`: 122 rows.

---

## 4. Integration architecture and boundaries inspected

| Boundary | Components and code inspected | Verification coverage |
| --- | --- | --- |
| WordPress / WooCommerce | Plugin bootstrap, active plugins, `AdminAppAssets`, `RepresentativeAdmin`, `Plugin.php` (module and adapter wiring), REST route inventory, HPOS options | Activation, init, menu entry, route registration, permission callbacks, HPOS behavior evidence |
| Principal / role architecture | `PortalIdentityResolver`, `PrincipalResolver`, `PrincipalAccessService`, `PrincipalManagerService` references, `Roles`, Principal DB rows and admin associations | Admin exclusion from portal identity, stored associations, context switching, cross-Principal refusal evidence |
| Financial settlement | `CommercialRestController`, `SettlementService`, `PaymentAdapterInterface`, `TestPaymentAdapter`, `Plugin.php` adapter construction, Journal tables | Route gating, approval/execution separation evidence, sandbox adapter isolation, Journal balance |
| Role portals | Portal REST routes, portal context, help routes, role portal specs 25/28/30/31/32/34/43/44 | Route registration, 401 unauth probes, reused role workflow evidence |
| Dokan | Active plugin list, Dokan routes, `DokanProviderAdapter` behavior references, provider Principals, Dokan seller count, specs 15/28/29/35/43 | Dokan-present state; Dokan-absent remains BLOCKED |
| Admin / frontend | `AdminAppAssets` (canonical/legacy slug), `ProductsPage.jsx`, `smaAdminApi.js`, `HelpRestController`, `PortalHelpController`, admin/help/RTL/responsive specs | Admin entry and legacy redirect, UI/API product-write contract, Help permissions, RTL and responsive reuse |

---

## 5. Verification areas and procedures

### A. WordPress and WooCommerce integration

- **Activation and initialization.** Plugin active; WooCommerce active; Dokan
  active; 32 `sma` tables present; read-only table health checks OK.
- **Admin menu and unified entry.** `AdminAppAssets` defines canonical slug
  `synergy-systems` and legacy slug `sma-admin` with `load-admin_page_sma-admin`
  redirect; `RepresentativeAdmin` registers the `synergy-systems` menu page.
  Reused browser evidence: spec 00 12/12 (one entry, legacy redirect, retired
  pages refused).
- **REST namespace and permission enforcement.** Read-only route inventory:
  `sma-admin/v1` 59 routes, `sma-commercial/v1` 83 routes, `synergy/v1` 3
  routes. Every data route has `permission_callback=yes`; the namespace index
  route returns route metadata only. Unauthenticated probes: dashboard 401
  (`sma_admin_rest_forbidden`), portal context 401 (`sma_portal_forbidden`,
  reason unauthenticated), modules 401 (`sma_commercial_forbidden`), admin
  help 401, portal help 401, client help 401
  (`sma_client_portal_forbidden`). `GET /sma-admin/v1` returned 200 with
  namespace route metadata only.
- **WooCommerce dependency handling.** No explicit dependency guard or
  WooCommerce-missing branch was found in `Plugin.php`/`src`; the plugin uses
  WooCommerce functions and APIs. WooCommerce 10.4.5 is active on the site and
  the reused WP10-2 browser flows passed with it. No dependency change was
  made in WP10-3.
- **HPOS declarations and behavior.** No `FeaturesUtil` or
  `declare_compatibility` usage is present (plugin-wide declaration absent;
  R-16 remains). HPOS is enabled on the site (custom order tables enabled and
  created; sync disabled). Portal order reads use WooCommerce CRUD
  (`wc_get_orders`/`wc_get_order` per code comments). Reused browser evidence
  on this HPOS-enabled site: spec 40 (real Checkout Block order) 1/1 and spec
  42 (real WooCommerce refund/cancel/duplicate) 3/3.
- **Checkout → attribution → commission → obligation.** Reused evidence:
  spec 40 1/1 and spec 42 3/3 (one attribution, one obligation, one allocation
  `25.00`, one registration Journal entry).
- **Refund and cancellation lifecycle.** Reused evidence: spec 42 3/3. Partial
  refund posts one refund Journal entry; duplicate events do not duplicate
  financial effects; cancel with a registered obligation fails closed; cancel
  before completion voids attribution.
- **Duplicate obligations / Journal entries.** Journal probe: balanced
  122/122 lines, 0 defects, 0 reversals; spec 42 duplicate events add no
  financial entry (WP10-2-D03 append-only history annotation only).

**New finding in this area:** WP10-3-D01 — both product-write endpoints fatal
after saving the product (see §8.1).

### B. Principal and role architecture

- **Principal is an independent entity.** `wp_sma_principals` has 4 rows with
  `principal_type`, `status`, `provider` and `active_scope`; 3 are
  `provider_vendor` rows for Dokan. Schema markers: evidence is stored in the
  Principals tables with 2 admin associations and 14 audit rows.
- **Site Administrator is not implicitly a Principal.** `PortalIdentityResolver::resolve()`
  returns `null` for any user with `manage_options` before role or enrollment
  checks. An administrator cannot be bound as a business manager
  (`manager_is_admin` refusal; matrix ADM-13, spec 27). Of 3 administrator
  accounts, only 2 distinct users hold Principal-admin associations; the
  association is a stored record, not the role.
- **Context selection and server-side authorization.** Route inventory lists
  `/sma-admin/v1/principals/context` (POST, permission_callback=yes), claim,
  grant, revoke, managers and escalation routes with permission callbacks.
  Reused browser evidence: spec 13 2/2 (forged Principal key refused
  server-side; context changes view).
- **Boundary preservation.** Portal identity resolves from WordPress role
  `representative`, active Marketer/Affiliate enrollment, or stored
  Principal-manager binding; it excludes `manage_options`, `synergyAgent` and
  Dokan seller role by code. Reused evidence: spec 28 9/9, spec 29 9/9, spec
  43 3/3, spec 44 2/2; guest 401 probes pass.
- **Cross-Principal leakage.** Reused evidence: spec 13 (forged key refused),
  spec 44 (Representative refused 403 on admin Representatives/settings/defaults
  with no layer leak; portal context/financials ignore foreign IDs). No
  cross-Principal leak was observed in WP10-3 read-only probes.
- **Admin-wide authority is not unrestricted real financial execution.**
  `Approval` and execution are separate (`SettlementService`); only the
  network-free `TestPaymentAdapter` implements `PaymentAdapterInterface`
  (Plugin.php constructs it); no real payment provider options are set
  (`sma_e2e_mock_gateway_enabled`, `sma_commercial_payment_test_script`,
  `sma_e2e_payment_adapter_secret` absent). Reused evidence: spec 39 family
  6/6, spec 41 4/4; matrix ADM-17/ADM-24.

### C. Financial and settlement integration

- **Obligation eligibility and registration.** Route inventory lists
  `/sma-commercial/v1/settlement/eligibility` and batch lifecycle routes with
  permission callbacks. Reused evidence: spec 40 1/1; spec 42 3/3; spec 41
  eligibility restored after draft cancel.
- **Settlement batch creation and consistency.** Reused evidence: spec 41 4/4,
  spec 39 family 6/6, spec 27/29/24 refusals. Read-only route inventory shows
  create, calculate, reserve, finalize, cancel, retry, approve, reject,
  dispatch, payment retry/inquire/reconcile routes. No batch data was changed.
- **Approval and execution separation.** Reused evidence: spec 39 success,
  failure, timeout and lifecycle runs (6/6); spec 41 4/4; guest 401 and
  Representative 403 leave state unchanged.
- **Sandbox / Test Adapter isolation.** `TestPaymentAdapter` is the only
  shipped `PaymentAdapterInterface` implementation; `SettlementService` uses
  the adapter boundary; no network/provider call exists in the shipped code.
  Reused evidence: specs 39/40/42 use scripted sandbox outcomes or the
  test-only local gateway; no real provider.
- **Financial Journal consistency.** 122 posted entries, 244 lines, debit and
  credit sums both 3050.000000, zero journal-defect rows, zero reversals,
  sequence last 122 matching financial records. No duplicate or unbalanced
  entry found.
- **Withdrawal amount and owner immutability.** Reused evidence: matrix
  ADM-07/ADM-08 (spec 12 5/5; 400 immutable/out-of-range, 404 unknown),
  REP-05/spec 33 2/2. No change in WP10-3.
- **Idempotency and duplicate-event protection.** `wp_sma_financial_idempotency`
  has 123 rows; reused spec 39 idempotent create/dispatch replays, spec 41
  repeat reject 422 `invalid_status_transition`, spec 42 duplicate completion
  and refund events do not change financial state.
- **Fail-closed behavior on invalid transitions and unauthorized actions.**
  Reused spec 39 failure/timeout outcomes, spec 41 refusals, spec 12 and 29
  immutable/repeat refusals; WP10-2-D01 remains fail-closed with no state
  change and no money movement. WP10-3 unauth probes return typed 401 errors.

### D. Role portal integration

The portal routes are registered and permission-gated; all tested
unauthenticated portal calls return 401. The WP10-2 full run covers all six
actors:

| Actor | Reused browser evidence (full run) |
| --- | --- |
| Site Administrator | specs 00–14, 18, 20–24, 26, 27, 29, 30, 41–44 (admin re-read), 39 family |
| Principal / Business Manager | spec 27 10/10, 28 9/9, 35 2/2 |
| Representative | spec 17 7/7, 26, 28 9/9, 31 3/3, 32 3/3, 37 2/2, 38 2/2, 44 2/2 |
| Marketer | spec 25 2/2, 28, 31 3/3, 34 3/3, 36 2/2, 43 3/3 |
| Affiliate | spec 15 5/5, 28 9/9, 29 9/9, 43 3/3 |
| Customer / Client | spec 17 7/7, 28 9/9, 42 3/3 |

Authentication, authorization, navigation, server-side enforcement, data
scoping and state persistence are covered by those specs; no new portal
browser run was made in WP10-3. The environment drift caveat applies (§3.3).

### E. Dokan integration

- Dokan Lite 5.3.11 is active; `dokan/v1`, `dokan/v1/admin`, `dokan/v2`,
  `dokan/v3` namespaces are registered; `dokan_seller_users=1`; 3
  `provider_vendor` Principals use provider `dokan`.
- Reused Dokan-present evidence: spec 15 5/5 (vendor notifications Dokan),
  spec 28 9/9, spec 29 9/9, spec 35 2/2, spec 43 3/3 (affiliate portal resolves
  `provider:dokan:212`).
- No Dokan setting was changed, and Dokan was not deactivated or uninstalled.
- **Dokan-absent compatibility remains BLOCKED**: spec 16 has 4 pending tests
  and no isolated Dokan-absent environment exists. These tests are never
  counted as passing.
- Version note: Dokan changed from 4.2.4 (WP10-1 inventory) to 5.3.11; see
  WP10-3-E01 (§8.3).

### F. Admin and frontend integration

- **Admin navigation and legacy route retirement.** `AdminAppAssets` keeps the
  canonical `synergy-systems` page; the retired `admin.php?page=sma-admin` URL
  is redirected on load and is not a second menu. Reused evidence: spec 00
  12/12 and spec 01 4/4.
- **Frontend portal routing.** Portal routes are registered with permission
  callbacks; Help and client Help routes return 401 typed errors for guests.
  Reused evidence: specs 25, 28, 30, 31, 32, 34, 43, 44.
- **API/UI contract consistency.** `ProductsPage.jsx` calls
  `useUpdateProductMutation` and `useUpdateProductByBotMutation`, which send
  `GET` requests to `/synergy/v1/updateproduct` and
  `/synergy/v1/updateproductbybot`. Both endpoints accept the request,
  validate it, save the product, then return HTTP 500 from the
  `build_response()` `TypeError`. The UI catches the error and shows a
  failure message while the saved change remains. This is confirmed defect
  WP10-3-D01 (§8.1). Existing record D-08 (state-changing GET) also applies
  and is unchanged.
- **Help Center role and permission consistency.** Routes registered:
  `/sma-admin/v1/help` (manage_options gate via `AccessManager`; guest 401),
  `/sma-commercial/v1/portal/help` and `/portal/client-help` (guest 401 with
  typed codes). Reused evidence: spec 26 8/8, spec 30 14/14; unit Help tests
  pass in the 46-suite run.
- **Localization and RTL integration.** Reused evidence: spec 03 4/4
  (document direction `rtl`, locale `fa-IR`), spec 21 2/2, spec 30 14/14.
- **Responsive layout and critical browser workflows.** Reused evidence:
  spec 20 22/22 (screens at 1280 px and 390 px), spec 30 14/14.
- **No obvious regression introduced by the RC candidate.** The candidate
  source is unchanged since the WP10-2 full run; live site health, route
  inventory, table health and journal balance are normal. The new defect
  pre-exists in the candidate and was exposed by the WP10-2 run's debug log,
  not introduced by WP10-3.

---

## 6. Tests executed and exact results

### 6.1 Executed in WP10-3

Evidence folder: `docs/reports/evidence/release-candidate-2026-12-23/`.

| Check | Procedure | Exact result | Evidence file |
| --- | --- | --- | --- |
| Candidate source manifest | `sha256sum -c` on 402 entries | 402/402 OK | `candidate-source-manifest.sha256` |
| Candidate artifact hashes | `sha256sum -c` on build/config entries | All OK | `candidate-artifact-hashes.txt` |
| PHP lint (8.2.27 and 7.4.33) | `php -l` on all `src` PHP files under both runtimes | 211 files each runtime, 0 failed | `php-lint.log` |
| ESLint | `npm run eslint frontend-admin frontend-portal` | 0 errors, 10 warnings (pre-existing) | `eslint.log` |
| PHP unit runner suites | All `tests/unit/run-*.php` | 46 suites, 46 exit 0, 0 failed | `php-unit-all-runners.log` |
| Validation unit runner (18) | `tests/unit/run.php` | 18 passed, 0 failed | `php-unit-runners.log` |
| PHPUnit unit mode | PHPUnit 9.6.38, PHP 8.2.27 | OK (18 tests, 18 assertions) | `phpunit-unit.log` |
| PHPUnit integration/default mode | PHPUnit default configuration | Tests: 34, Assertions: 0, Skipped: 34 — **BLOCKED** | `phpunit-integration-default.log` |
| Static security harness | `tests/security-phase1-static.php` | Passed: 745; all assertions passed. Harness `preg_match` warning at line 67 is pre-existing (O-01) | `static-harness.log` |
| Read-only WP-CLI probe | `wp eval-file` for options, plugins, tables, routes, permission callbacks | 32 sma tables; 59 `sma-admin/v1` routes, 83 `sma-commercial/v1` routes, 3 `synergy/v1` routes; permission callbacks on all data routes | `wp-cli-readonly-probe.txt` |
| DB integrity probe | Read-only options, Principal rows, admin associations, schema markers | Principal schema 1, migration 1, financial 2; 4 Principals; 2 admin associations / 2 users; 3 admins; 14 Principal audit rows; 0 journal defects | `wp-cli-db-integrity-probe.txt` |
| Journal write probe | Read-only SQL over Journal tables | 122 posted entries; 244 lines; debit/credit sums both 3050.000000; 0 defects; sequence 122; 0 reversals | `wp-cli-journal-probe.txt` |
| Versions and health probe | Read-only options and table checks | WP 7.2; WC 10.4.5; Dokan 5.3.11; plugin 1.0.1; all checked tables OK; 1 Dokan seller user; fixture admin exists | `wp-cli-versions-health.txt` |
| Unauthenticated REST probes | `curl --noproxy '*'` to `wp-json` routes | Namespace index 200 (route metadata only); dashboard, portal context, modules, admin help, portal help, client help all 401 | `rest-unauth-probe.txt` |
| Defect reflection reproduction | Read-only `ReflectionClass` call of private `build_response` on both classes | TypeError on both classes under PHP 8.2.27 and PHP 7.4.33: declared `SMA\Management\stdClass`, property returns global `stdClass` | `defect-wp10-3-d01-reproduction.log` |
| WordPress debug log extraction | Grep read-only log for product-write fatals | 2 fatals on 22-Dec-2026: UpdateProductApi at 22:40:13 UTC (line 465) and UpdateProductByBotApi at 22:40:24 UTC (line 192) | `wp-debug-log-fatal-extract.txt` |

### 6.2 Not executed in WP10-3

- No new Cypress browser run. Reason: the candidate source/build is unchanged
  since the WP10-2 full run; the new defect is proven by the run's own debug
  log and by read-only reflection; and calling the product-write endpoints
  from a browser would write to the shared site (unauthorized product data
  change). The WP10-2 full-run evidence is reused (§7).
- No PHPUnit integration run (BLOCKED; 34 skipped).
- No build (`npm run build`) in WP10-3; build artifact hashes verify against
  the recorded candidate.
- No database write, fixture seed or reset, optional probe of product data.

### 6.3 Completion classification

**WP10-3: COMPLETE** — all feasible approved WP10-3 verification is complete,
and the limitations in §10 are recorded. The environment blockers and the
unfixed WP10-3-D01 are recorded rather than hidden.

---

## 7. Existing evidence reused

| Evidence | Source | Result reused | Limit of reuse |
| --- | --- | --- | --- |
| WP10-2 full 45-spec regression run | `docs/reports/evidence/wp10-2-2026-12-22/e2e-full-wp10-2.log` | 45 specs, 193 tests, 189 passed, 0 failed, 4 pending, 0 skipped, exit 0, 1:07:09; preflight 22:37:23Z HTTP 200; post-run resets. | Runtime versions were not recorded; spec 02 product tests assert request URL only (WP10-3-C01) |
| WP10-2 focused specs 41–44 | `41-settlement-reject-cancel.log`, `42-woo-refund-cancel-duplicate.log`, `43-marketer-affiliate-lifecycle-gaps.log`, `44-representative-own-settings-isolation.log` | 41 4/4, 42 3/3, 43 3/3, 44 2/2 | Same candidate; no new run in WP10-3 |
| WP10-2 execution report and evidence manifest | `WP10-2-EXECUTION-REPORT.md`; `wp10-2-2026-12-22/EVIDENCE-MANIFEST.md` | WP10-2 findings, role coverage, fixture cleanup | Accepted record preserved, not rewritten |
| Phase 9 acceptance record | `docs/phases/phase-09/ACCEPTANCE_RECORD.md` | Accepted Phase 9 scope, qualifications and limitations | Preserved unchanged |
| Phase 9 evidence logs | `docs/reports/evidence/readiness-2026-12-19/` (component, unit, build, lint, security-static) | Prior baseline evidence; static harness warning also present there (O-01) | Not modified |
| Phase 9 live integration evidence | WP-json/route/portal probes and QA_EVIDENCE records cited in Phase 9 | Portal identity (administrator returns no identity), HPOS and Principal context behavior | Historical; used as context |
| WP10-1 inventory and readiness | `WP10-1-ENVIRONMENT-INVENTORY.md`, `WP10-1-READINESS-ASSESSMENT.md`, `WP10-1-EXECUTION-REPORT.md` | Baseline versions (WP 7.1.5 / DB 61833, Dokan 4.2.4, WC 10.4.5), Dokan-present and Dokan-absent strategy, blockers | Current runtime differs (WP10-3-E01) |
| Component suite | `cypress/components/*.cy.jsx`, final 2026-12-21 run | 38 specs, 256/256 pass, exit 0 | Component evidence only; not a browser row (SYS-06) |
| Audit, matrix and traceability | `independent-product-audit-2026-12-14.md`, `role-based-e2e-coverage-matrix.md`, `feature-to-test-evidence-traceability.md` | Coverage map and rows for all actors | Matrix/traceability updated with WP10-3-D01 row in WP10-3 |
| Release gates | `docs/testing/release-gates.md` | Gate definitions (unit, lint, integration blocker) | Used as context |

---

## 8. Integration findings and severity

### 8.1 WP10-3-D01 — Confirmed defect — High (new; not fixed)

**Product-write REST endpoints fatal after saving the product: admin product
edit (price/sale/stock) and bot-flag toggle return HTTP 500 while the change
is already saved.**

- **Affected boundary:** Site Administrator panel → product-write API
  (API/UI contract). Endpoints:
  - `GET /wp-json/synergy/v1/updateproduct` — price, sale price, stock
    (`UpdateProductApi`), permission: logged in and `manage_woocommerce` or
    `edit_products` (object-level `edit_post` check on the target product).
  - `GET /wp-json/synergy/v1/updateproductbybot` — bot flag
    (`UpdateProductByBotApi`), permission: logged in and `manage_woocommerce`.
- **Defect (code read, not modified):** each class declares
  `private function build_response( object $product ): stdClass` and returns
  `(object) [ 'success' => true ]`. In namespace `SMA\Management`, the
  unqualified `stdClass` return type resolves to `SMA\Management\stdClass`,
  not the global `stdClass`. The method returns a global `stdClass`, so PHP
  throws a `TypeError`.
- **Save order:** `UpdateProductApi::get_items()` calls `$product->save()`
  before `$this->build_response( $product )` (line 285 call). The
  `UpdateProductByBotApi::get_items()` calls `update_post_meta()` and
  `$product->save()` before `$this->build_response( $product )` (line 149
  call). The TypeError is thrown at line 465 (`UpdateProductApi`) and line
  192 (`UpdateProductByBotApi`), after the write has committed.
- **Reproduction (read-only):** reflection invocation of the private
  `build_response()` on both classes:
  - PHP 8.2.27: `TypeError: SMA\Management\UpdateProductApi::build_response():
    Return value must be of type SMA\Management\stdClass, stdClass returned`;
    same message for `UpdateProductByBotApi`.
  - PHP 7.4.33: `TypeError: Return value of
    SMA\Management\UpdateProductApi::build_response() must be an instance of
    SMA\Management\stdClass, instance of stdClass returned`; same for
    `UpdateProductByBotApi`.
  - Evidence: `defect-wp10-3-d01-reproduction.log`.
- **Observed in WordPress debug log during the WP10-2 full run:**
  - `[22-Dec-2026 22:40:13 UTC] PHP Fatal error: Uncaught TypeError:
    SMA\Management\UpdateProductApi::build_response(): Return value must be of
    type SMA\Management\stdClass, stdClass returned in
    .../src/Management/UpdateProductApi.php:465` (stack through
    `WP_REST_Server->dispatch` / `rest_api_loaded`).
  - `[22-Dec-2026 22:40:24 UTC] PHP Fatal error: Uncaught TypeError:
    SMA\Management\UpdateProductByBotApi::build_response(): Return value must
    be of type SMA\Management\stdClass, stdClass returned in
    .../src/Management/UpdateProductByBotApi.php:192` (same stack shape).
  - Count of PHP fatal entries in the 22:40 UTC window: 2. Both coincide with
    the spec 02 product tests in the WP10-2 full run ("products: the edit
    dialog ..." and "products: the bot flag ...").
  - Evidence extract: `wp-debug-log-fatal-extract.txt`.
- **Impact:**
  - A valid admin product edit (price, sale price, stock) and a bot-flag
    toggle save the change and then return HTTP 500. `ProductsPage.jsx`
    catches the rejection and shows an error message; the saved change
    remains in the store.
  - The administrator cannot tell whether the write succeeded. Price and
    stock are storefront-critical values; a later retry or misreading can
    apply the wrong price/stock state.
  - The endpoints are capability-gated, so this is not an authorization
    bypass. No Journal entry, settlement batch or payment operation is
    involved.
  - Classification: confirmed defect, **High** (functional gap and misleading
    committed write). It is escalated to the Product Owner because it is a
    confirmed release-candidate integration defect. It is not a security
    breach, data corruption, incorrect financial calculation, duplicate
    financial obligation or unintended financial execution.
- **Why earlier gates missed it:** PHP unit tests cover `parse_product_id()`
  and `normalize_price()` only; the static harness has no runtime call;
  component tests mock the API; browser spec 08 covers product search only;
  browser spec 02 waits for the request and asserts only the request URL
  (no response status, no persisted state); PHP lint accepts the unresolved
  namespace type because the error occurs at runtime.
- **Records:** matrix row ADM-38 (new, DEFECT), traceability ADM-24 (new),
  risk R-27, scope §3.5.
- **Status:** **not fixed in WP10-3** (verification-only scope).

### 8.2 WP10-3-C01 — Test-coverage gap — Medium (observation; corresponds R-28)

- Existing browser tests for product writes (`02-manager-flows.spec.cy.js`)
  assert only that the request URL contains `updateproduct` or
  `update_by_bot=`; they do not assert the response status or the saved state.
- Traceability row ADM-08 ("Products search and update — Search param;
  guarded price/stock") cites spec 08, which tests only the search parameter.
- Consequence: the WP10-2 full 45-spec pass (0 failures) did not detect the
  HTTP 500 on both product-write endpoints. The WP10-2 result remains accurate
  for what was asserted; it is not proof of successful product writes.
- Treatment: test hardening needs a separate Product Owner authorization; no
  test file was changed in WP10-3.

### 8.3 WP10-3-E01 — Runtime environment drift — Medium (integration/baseline limitation; corresponds R-29)

- Current runtime: WordPress 7.2 (DB revision 64486), WooCommerce 10.4.5,
  Dokan Lite 5.3.11, PHP 8.2.27 / 7.4.33.
- WP10-1 inventory (2026-12-22): WordPress 7.1.5 (DB revision 61833),
  Dokan Lite 4.2.4, WooCommerce 10.4.5.
- `dokan-lite/dokan.php` mtime is 2026-12-22 17:33 UTC (before the WP10-2
  full run start at 22:37 UTC). The exact WordPress core update time is not
  recorded in the available evidence; WordPress `version.php` mtime reflects
  the release package, not the install time. The WP10-2 report/evidence did
  not record the runtime versions.
- Consequence: candidate source is unchanged, but the WP10-2 full-suite result
  cannot be tied with certainty to the current WordPress 7.2 / Dokan 5.3.11
  runtime. WP10-3 read-only checks pass on the current runtime (health,
  routes, permissions, tables, Journal, unit/static suites). No new browser
  run was authorized or made.
- Treatment: record and pin runtime versions in WP10-4 runs, or authorize a
  targeted browser smoke on the current runtime. No configuration change in
  WP10-3.

### 8.4 Observation O-01 — Static harness PHP warning (Low; pre-existing)

- `Warning: preg_match(): Delimiter must not be alphanumeric, backslash, or
  NUL` in `tests/security-phase1-static.php` line 67 during the P9 rank-column
  assertion. The same warning exists in Phase 9 evidence logs
  (`docs/reports/evidence/readiness-2026-12-19/security-static-final.log`).
- The harness still reports 745 assertions passed. This is a test-harness
  issue, not a product defect; not changed in WP10-3.

### 8.5 Observation O-02 — Version metadata mismatch (Low)

- The plugin header says `Version: 1.0.1`; `package.json` says `"version":
  "1.0.0"`. Candidate identity in WP10-3 relies on the recorded SHA-256
  manifest and artifact hashes. Metadata only; not changed.

### 8.6 Classification summary

| Item | Class | Severity | Fixed? | Owner action |
| --- | --- | --- | --- | --- |
| WP10-3-D01 | Confirmed defect | High (committed write + HTTP 500; no Journal/payment impact) | No | Authorize corrective side phase or formally accept as known limitation |
| WP10-3-C01 | Test-coverage gap | Medium | No | Authorize test hardening (response status + persistence assertions) |
| WP10-3-E01 | Environment / baseline limitation | Medium | No | Pin/record runtime versions or authorize a targeted browser smoke |
| O-01 | Observation (test harness warning) | Low | No | Pre-existing; note only |
| O-02 | Observation (version metadata mismatch) | Low | No | Metadata only; note only |

---

## 9. WP10-2 findings carried forward

All WP10-2 findings remain visible and unchanged. They were not reclassified,
not silently closed and not fixed in WP10-3.

| ID | Classification | Severity | Status in WP10-3 | Record |
| --- | --- | --- | --- | --- |
| WP10-2-D01 | Confirmed defect: settlement ready-for-approval batch admin UI reject posts `{}` → 422 `invalid_reason`, UI cancel → 400 `terminal_state`; fail-closed (batch stays ready, reservation intact, no approval/payment/Journal entry) | Medium | Classification unchanged; candidate code unchanged; remains open for a corrective side phase | Matrix ADM-37; traceability ADM-23; risk R-23; scope §3.5 |
| WP10-2-D02 | Product observation: admin enrollment status route writes any OD-M2 status directly, bypassing service transition map/history; parent/level/history preserved | Medium (semantics/audit) | Open Product Owner decision | Risk R-24; scope §3.6 item 8 |
| WP10-2-D03 | Product observation: duplicate `woocommerce_order_refunded` event appends one append-only history annotation (`registered` → `registered`, actor 0); no allocation, amount, Journal, sequence, status or order-total change | Low (audit history only) | Open Product Owner decision | Risk R-26; scope §3.6 item 10 |
| WP10-2-A01 | Definition question: REP-10 has no Representative-facing own-settings endpoint; nearest authorised isolation surface passed (spec 44 2/2) | Low | Open Product Owner decision | Matrix REP-10; traceability REP-08; risk R-25; scope §3.6 item 9 |
| Dokan-absent (DKN-02) | Environment blocker: spec 16 4 tests pending (0 passing); Dokan is active and no isolated without-Dokan environment exists | — | **BLOCKED**; never counted as passing | Matrix DKN-02; risk R-01; scope §3.4 |
| PHPUnit integration | Environment blocker: 34 tests skipped without isolated WordPress + WooCommerce + Dokan test environment | — | **BLOCKED**; not counted as passing | Risk R-09; release-gates gate 8 |
| Real payment provider | Scope/safety boundary: only `TestPaymentAdapter` and the test-only local WooCommerce gateway exist; no real credentials, provider or money movement | — | Out of scope; remains BLOCKED/forbidden | Risk R-10; matrix SYS-07 |

**Effect of WP10-2-D01 on RC readiness:** recorded Medium defect, fail-closed
behavior, no money movement and no data corruption. It remains a corrective
side-phase candidate. It does not by itself explain the new WP10-3-D01 and
does not lower that severity.

---

## 10. Environment limitations and blocked checks

- **Dokan-absent fallback — BLOCKED.** Spec 16 has 4 pending tests (0
  passing); Dokan is active on the shared site and no isolated Dokan-absent
  environment exists. Dokan was not changed.
- **PHPUnit integration suite — BLOCKED.** 34 tests skip without an isolated
  WordPress + WooCommerce + Dokan environment and test database. Never
  counted as passing.
- **Real payment provider — out of scope.** Only `TestPaymentAdapter` and
  the test-only local gateway exist; no real provider, credentials or money
  movement.
- **Shared site only.** No isolated staging/clone was available in WP10-3,
  and no environment clone, database or infrastructure provisioning was
  authorized. Verification was read-only.
- **Runtime drift (WP10-3-E01).** WordPress 7.2 / DB revision 64486 and Dokan
  5.3.11 differ from the WP10-1 inventory; WP10-2 run versions were not
  recorded.
- **No new browser run in WP10-3.** Rationale in §6.2. Reused WP10-2 full-run
  evidence carries the limitations above.
- **WordPress auto-update window (risk R-02).** The daily ~21:58 UTC (and
  09:58 UTC) window can put the site in maintenance mode. WP10-3 probes ran
  at 21:17–21:26 UTC with HTTP 200 and `maintenance=no`. No configuration was
  changed.
- **Database/log environment risk (risk R-04).** The debug log still contains
  old out-of-memory fatals from 20-Dec-2026 (environment history); no new
  out-of-memory fatal occurred during WP10-3. The log is large and was read
  in bounded excerpts. Table checks pass; 32 sma tables present.
- **Test-tool side effect.** `.phpunit.result.cache` was updated by the PHPUnit
  runner at 04:04 UTC. No product or test source changed.
- **Real multi-process MySQL concurrency, real SMTP and real calendar-time
  retention expiry** remain deferred Phase 9 limitations (unchanged).
- **HPOS plugin-wide declaration is absent** (risk R-16); actual behavior was
  verified only for the reused browser flows and code-read portal CRUD.
- **Static harness warning O-01** is pre-existing in Phase 9 logs; it did not
  fail the harness.

---

## 11. Security and financial integrity assessment

### 11.1 Security

- **Authentication.** All tested unauthenticated data and Help routes return
  401 with typed error codes. The namespace index
  (`GET /wp-json/sma-admin/v1`) returns 200 with route metadata only; this is
  the standard WordPress REST index behavior and exposes no data rows.
- **Route authorization.** All 59 `sma-admin/v1`, 83 `sma-commercial/v1` and
  3 `synergy/v1` routes have a `permission_callback` in the live route
  inventory except the namespace base index routes (metadata only).
- **Principal independence.** `PortalIdentityResolver` returns `null` for
  `manage_options` users before role or binding checks; Principal-manager
  bindings are stored associations. Only 2 of 3 administrator accounts hold
  Principal-admin associations. An administrator cannot be bound as a
  business manager (`manager_is_admin` refusal; spec 27).
- **Cross-Principal isolation.** Reused evidence: spec 13 2/2 (forged
  Principal key refused server-side), spec 44 2/2 (Representative refused 403
  on admin Representative/settings/defaults with no layer leak; portal
  context/financials ignore foreign IDs). No cross-Principal leak observed in
  WP10-3.
- **Product-write endpoints and WP10-3-D01.** Both endpoints require login
  and capability, and object-level product edit authorization is checked in
  `UpdateProductApi`; the defect is a return-type `TypeError`, not an
  authorization bypass. The endpoints are state-changing `GET` requests:
  pre-existing record D-08 is unchanged.
- **Other pre-existing security records.** R-12 (C82-DEF-1) and R-13
  (legacy undefined helper references) remain recorded corrective-phase
  candidates; they were not changed or re-evaluated as fixed in WP10-3. No
  new security bypass was found.

### 11.2 Financial integrity

- **Journal integrity.** 122 posted entries; 244 lines; debit sum and credit
  sum are both `3050.000000`; 0 journal-defect rows; 0 reversals; sequence
  last `122` equals the 122 posted entries. No duplicate or unbalanced entry.
- **Duplicate protection.** `wp_sma_financial_idempotency` has 123 rows.
  Reused evidence: spec 39 idempotent create/dispatch replays; spec 41 repeat
  reject 422; spec 42 duplicate WooCommerce events add no financial entry.
- **Approval / execution separation.** Reused evidence: spec 39 family 6/6
  (success, failure, timeout, lifecycle) and spec 41 4/4; only the
  network-free `TestPaymentAdapter` is shipped. No real provider option is
  set. No real payment operation occurred.
- **Withdrawal immutability.** Reused evidence: spec 12 5/5 (anonymous,
  amount, owner, unknown ID) and spec 33 2/2.
- **Settlement fail-closed behavior.** WP10-2-D01 batches stay in
  `ready_for_approval` with reservation intact and no Journal entry on the
  refused UI actions.
- **WP10-3-D01 financial relevance.** The defect is in product price/stock
  and bot-flag admin writes, not in Journal, settlement or payment code. It
  does not create a duplicate obligation, wrong commission, wrong Journal
  entry or money movement. A committed product price/stock change reported as
  a failure is a functional/data-integrity concern for storefront pricing; it
  is recorded as High and escalated to the Product Owner.
- **Escalation statement.** No critical security, cross-Principal leakage,
  data corruption, incorrect financial calculation, duplicate financial
  obligation or unintended financial execution was found in WP10-3. The new
  confirmed High defect WP10-3-D01 is reported here for immediate Product
  Owner attention.

---

## 12. RC technical readiness assessment

### 12.1 WP10-3 completion classification

**COMPLETE** — all feasible approved WP10-3 verification is finished.
Limitations, blockers and the new defect are recorded with evidence. No
required WP10-3 check was left silently undone.

### 12.2 RC candidate readiness

**NOT READY for WP10-4** in the current state, pending Product Owner decision.

Reasons:

1. **WP10-3-D01 (High, confirmed, not fixed):** both admin product-write
   endpoints save the product and then return HTTP 500. Product edit
   (price/sale/stock) and bot-flag toggle are broken for every valid request.
   The save persists while the UI reports failure. This is a release-blocking
   integration defect unless the Product Owner formally accepts it as a known
   limitation.
2. **Evidence gap:** the existing browser tests for product writes did not
   assert response status or saved state (WP10-3-C01), so the 45-spec pass
   does not cover the broken contract.
3. **Runtime drift (WP10-3-E01):** the WP10-2 full-run evidence is not tied to
   the current WordPress 7.2 and Dokan 5.3.11 runtime; WP10-1 recorded
   7.1.5 / 4.2.4.
4. **Carried items:** the Medium fail-closed defect WP10-2-D01, the open
   Product Owner decisions (D-02, D-03, A-01), and the environment blockers
   (Dokan-absent 4 pending; PHPUnit integration 34 skipped; real provider out
   of scope) remain unchanged.

Positive readiness facts:

- Candidate source and build are unchanged since the WP10-2 full run
  (402-file manifest and artifact hashes OK).
- Lint (both PHP runtimes), ESLint, 46 unit runner suites, PHPUnit unit mode
  and the 745-assertion static harness pass.
- Site health, route registration, permission callbacks, table health,
  Principal records and Journal integrity are normal.
- No cross-Principal leakage, authorization bypass, duplicate financial
  obligation or unexpected money movement was observed.

If the Product Owner formally accepts WP10-3-D01 as a known limitation and
accepts or pins the runtime drift, the candidate could then be described as
technically ready with documented limitations for WP10-4 evidence
preparation. This report does not make that acceptance and does not make the
final Phase 10 release go/no-go decision.

---

## 13. Remaining prerequisites for WP10-4

1. **Product Owner decision on WP10-3-D01:** authorize a corrective side
   phase (for example `use stdClass;` or a fully qualified return type on both
   `UpdateProductApi` and `UpdateProductByBotApi`, with response-status and
   persistence tests), or formally accept the defect as a known limitation.
   Corrective work is outside WP10-3 scope and was not done here.
2. **Re-verification after any fix:** run the affected checks (PHP lint both
   runtimes, unit/static suites, targeted product-write browser checks without
   weakened assertions) and record the evidence before WP10-4 relies on it.
3. **Product Owner decision on runtime drift:** accept or pin WP 7.2 / DB
   revision 64486, Dokan 5.3.11 and WC 10.4.5 for WP10-4; authorize a
   targeted browser smoke on the current runtime if browser proof is required.
4. **Product Owner decisions on carried items:** WP10-2-D01 corrective side
   phase, WP10-2-D02 status-write semantics, WP10-2-D03 duplicate annotation
   deduplication, WP10-2-A01 REP-10 definition.
5. **Environment authorization:** isolated Dokan-absent environment for spec
   16 (4 pending, BLOCKED) and isolated WordPress + WooCommerce + Dokan
   environment for PHPUnit integration (34 skipped, BLOCKED), or keep both
   explicitly BLOCKED.
6. **Test-hardening authorization:** product-write response/persistence
   assertions (WP10-3-C01 / R-28) and any cleanup of the pre-existing static
   harness warning (O-01) require a separate scope.
7. **Explicit WP10-4 authorization:** WP10-4 is not started and is not
   authorized by this report. After Product Owner review, decide whether to
   authorize WP10-4 evidence preparation with the above items closed or
   carried as documented limitations.

---

## Appendix A — WP10-3 evidence inventory

Folder: `docs/reports/evidence/release-candidate-2026-12-23/`.

| File | Role | Result |
| --- | --- | --- |
| `candidate-source-manifest.sha256` | SHA-256 of 402 candidate source files (captured 2026-12-23T04:16 UTC) | 402/402 OK at 21:17 UTC |
| `candidate-artifact-hashes.txt` | SHA-256 of build artifacts and config files | All OK |
| `php-lint.log` | PHP lint, 211 files, PHP 8.2.27 and 7.4.33 | 0 failed on both runtimes |
| `eslint.log` | ESLint admin and portal source | 0 errors, 10 warnings |
| `php-unit-runners.log` | Validation unit runner (18 cases) | 18 passed |
| `php-unit-all-runners.log` | All unit runner suites | 46 suites, 46 exit 0, 0 failed |
| `phpunit-unit.log` | PHPUnit unit mode | OK (18 tests, 18 assertions) |
| `phpunit-integration-default.log` | PHPUnit default/integration mode | Tests 34, Skipped 34 — BLOCKED |
| `static-harness.log` | Static security regression harness | 745 passed (pre-existing harness warning O-01) |
| `wp-cli-readonly-probe.txt` | Options, plugins, tables, route inventory | Route counts and permission callbacks; tables present |
| `wp-cli-db-integrity-probe.txt` | Schema/principal/defect read-only probe | 4 Principals; 0 journal defects |
| `wp-cli-journal-probe.txt` | Journal balance and sequence read-only probe | 122 posted; balanced 3050.000000; 0 defects |
| `wp-cli-versions-health.txt` | Runtime versions and table check | WP 7.2; WC 10.4.5; Dokan 5.3.11; tables OK |
| `rest-unauth-probe.txt` | Unauthenticated REST probes | All tested data/Help routes 401 |
| `defect-wp10-3-d01-reproduction.log` | Reflection reproduction of the return-type failure | TypeError both classes, both PHP runtimes |
| `wp-debug-log-fatal-extract.txt` | Extracted fatal entries from the WordPress debug log | 2 product-write fatals on 22-Dec-2026 |

Evidence manifest: `EVIDENCE-MANIFEST.md` and `SHA256SUMS` in the same folder.
WP10-3 evidence is read-only except for these files and the documentation and
register updates named in §2.
