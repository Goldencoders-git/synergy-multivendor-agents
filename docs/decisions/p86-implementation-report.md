# Phase 8.6 — Hardening & Final QA — Verification and Acceptance-Candidate Report

> **Mission:** final hardening and comprehensive quality verification of the
> Phase 8 participant portals (P8 scope, `docs/decisions/p8-scope-proposal.md`
> §8.6).
> **Authorized by:** the Product Owner (explicit Phase 8.6 authorization after
> accepting Phase 8.5).
> **Baselines:** Phase 8.1–8.5 remain binding and unchanged in business
> behaviour. This mission changed no accepted business rule.
> **Status:** executed 2026-12-02. **Verdict: READY FOR OWNER ACCEPTANCE** —
> no Product-Owner acceptance is claimed.

---

## 1. Executive summary

Phase 8.6 executed the consolidated hardening battery over the whole Phase 8
portal surface: Principal isolation, Administrator-vs-Principal separation,
Representative/Marketer/Client portals, read-only financials, notification
unavailable-state, REST authorization/route boundaries, WordPress/WooCommerce
integration, HPOS order access, localization/RTL, frontend build/assets, and
fail-closed error handling.

**Two genuine in-scope defects were found and fixed**, each with focused
regression coverage:

1. **Test-harness parity defect** in the Phase 2 `sma-admin/v1` REST harness
   (pre-existing full-battery failure, `run-admin-app-rest.php` 18/19). The
   Phase 8.2 `PrincipalAdminApi` chain exits on a missing `ABSPATH`, and the
   Phase 2 harness defined neither `ABSPATH` nor the Composer autoloader.
   Production satisfies both. Fixed in test infrastructure only; the suite is
   now **19/19 on both runtimes**. **No production behaviour changed.**
2. **Reachable localization defect:** the Marketer `offline` access mode
   (`MarketerAccessMode::MODE_OFFLINE`) rendered as the raw token `offline`
   because `access.offline` was absent from both catalogs. Added to en + fa
   with a Cypress regression and static pins. **Translation completeness only;
   no business behaviour changed.**

All other apparent gaps were verified as intentional graceful degradation (the
financials `reason` family deliberately falls back to `financials.status.*`,
whose keys exist).

**Broadest feasible battery executed and green:**

- **38/38** framework-free unit runners on **both** PHP 8.2.27 and 7.4.33
  (**2,158 assertions each**, 0 failures).
- **625/625** static security harness on **both** runtimes.
- **212/212** Cypress component tests across all specs.
- PHPUnit unit track **18/18** on both runtimes; PHPUnit integration
  **BLOCKED** (34 skips, 0 assertions — no isolated WP DB).
- Cypress E2E gate-run **NOT EXECUTED** (22 pending self-skips, 0 passes).
- ESLint **0 errors**; production build **PASS**; en/fa **181/181** parity.
- Live read-only probe: 8 GET-only portal routes, guest 401, Administrator 403
  `no_identity`, HPOS enabled, Dokan inactive, 1 Principal row / 0 admin
  associations.

**Deferred obligations were preserved, not closed** (see §9): 8.2 AC-16,
8.2 A10/A11, missing live P7 durable journal, Dokan-present acceptance,
Cypress E2E, 8.4 live positive client order, 8.5 T5, Phase 4.7 durable ledger,
and the open decisions register.

---

## 2. Acceptance-criteria traceability (§8.6)

| AC | Requirement (scope doc §8.6) | Result | Evidence |
|---|---|---|---|
| AC-8.6.1 | Reproduce the P7.5 full-battery standard: static harness + **all** unit runner scripts on **both** runtimes | **PASS** | 38/38 runners × 2 runtimes (2,158 assertions each); static 625/625 × 2 (§6) |
| AC-8.6.2 | Cypress component battery | **PASS** | 212/212 across all specs (§6.2) |
| AC-8.6.3 | E2E gate-run self-skip contract | **PASS (contract only)** | 22 tests, 22 pending self-skips, 0 passing (§6.3) — E2E itself **NOT EXECUTED** |
| AC-8.6.4 | PHPUnit integration BLOCKED-reported unless an isolated env exists | **PASS (reported BLOCKED)** | 34 tests skipped, 0 assertions, actionable reason (§6.4) |
| AC-8.6.5 | QA_EVIDENCE updated with runtime/type/result/limitations per row | **PASS** | QA_EVIDENCE §"Phase 8.6 hardening battery" + backup row |
| AC-8.6.6 | Consolidated security & data-isolation suite (cross-user, cross-role, guest, ownership) | **PASS** | §7; p82-portal / p84-client / p85-notifications suites + static pins |
| AC-8.6.7 | Failure-handling / fail-closed tests | **PASS** | §7; guest 401, admin 403, unresolved-Principal fail-closed, unavailable order store ⇒ empty, read-only financial double refuses writes |
| AC-8.6.8 | RTL/i18n audit | **PASS** | 181/181 key parity; `access.offline` defect fixed; RTL CSS emitted and discovered (§8) |
| AC-8.6.9 | Legacy-regression confirmation | **PASS** | All legacy runners green on both runtimes; legacy coexistence untouched |
| AC-8.6.10 | Documentation + acceptance record with exact file lists | **PASS** | This report §4; governance docs updated |

**Explicit exclusions honored:** no infrastructure installs, no new business
decisions, no Phase 9 work. Environment-dependent checks are reported as
NOT EXECUTED / BLOCKED, never as passes.

---

## 3. Portal-by-portal verification

| Portal surface | Verification | Result |
|---|---|---|
| **Principal isolation / context** | `run-p82-principal.php` 17/17; `run-p82-portal.php` 37/37; live route dump: 8 GET routes, all with permission callbacks | **PASS** |
| **Administrator vs Principal separation** | Live probe: Administrator (`manage_options`) receives `403 no_identity` on every participant route and `403 no_client_identity` on the client route; Principal is resolved from the persisted record, never from the admin id | **PASS** |
| **Representative portal** | `run-p82-portal.php` 37/37; supervision/agreements/orders/customers/financials projections scoped to the resolved identity + Principal; Cypress `portal-screens.cy.jsx` 23/23 | **PASS (live positive read NOT EXECUTED — 0 representative actors)** |
| **Marketer portal** | Supervision projection (supervisor, access mode, contact access); `access.offline` fix + Cypress regression; `run-p82-portal.php` | **PASS (live positive read NOT EXECUTED — 0 marketer actors)** |
| **Client portal / own-order access** | `run-p84-client.php` 12/12 — forged identity array never projects another buyer; non-client role never projects orders; own orders exactly `[1002,1001]` desc; vendor-capability account does not resolve as client; unavailable store ⇒ empty; one READABLE `/portal/client-orders` behind `require_customer`; Cypress `client-portal.cy.jsx` 8/8 | **PASS (live positive client order NOT EXECUTED — 0 customer actors)** |
| **Financials read-only** | `run-p83-financials.php` 15/15 — read-only financial double refuses `exec`/`begin`, canonical decimal strings, own-scope only; no mutation surface | **PASS** |
| **Notifications unavailable-state** | `run-p85-notifications.php` 18/18 — typed `unavailable`, `items: []`, closed reasons, refusal of non-empty payload, no recipient/content disclosure; Cypress `portal-notifications.cy.jsx` 12/12 | **PASS** |
| **REST authorization / route boundaries** | Live: exactly 8 `GET` portal routes with permission callbacks; `run-p82-portal.php` six-route controller unchanged; `run-admin-app-rest.php` 19/19 (9 principal routes all `require_admin`) | **PASS** |
| **WordPress/WooCommerce integration** | Live WP 7.1.5 / WC 10.4.3 / PHP 8.2.27; routes register after `rest_api_init`; portal order reads use CRUD (`wc_get_orders`/`wc_get_order`) | **PASS** |
| **HPOS** | Live HPOS **enabled** (`woocommerce_custom_orders_table_enabled=yes`, created=yes, sync=no); portal reads use CRUD APIs; no direct order-meta/SQL order queries in `src/Portal` | **PASS (portal scope)** — see §10 observation on legacy-wide declaration |
| **Localization / RTL/LTR** | en/fa **181/181** parity; RTL CSS `css/sma-portal.rtl.css` emitted + discovered; bundle contains `Offline`/`آفلاین`/`access.offline` | **PASS** |
| **Frontend build/assets** | `npm run build` PASS; `AgentPortalAssets::build_manifest()` discovers hashed JS/CSS/RTL; ESLint 0 errors | **PASS** |
| **Fail-closed error handling** | Guest 401; non-audience 403; unresolved Principal fails closed; unavailable order/financial/notification stores return honest empty/unavailable, never a guess | **PASS** |

---

## 4. Defects found and fixes applied

### D1 — Test-harness parity defect (test infrastructure only)

- **Symptom:** pre-existing full-battery failure `run-admin-app-rest.php`
  18/19 on both runtimes: `Class "SMA\AdminApp\PrincipalAdminApi" not found`.
- **Root cause:** Phase 8.2 wires `PrincipalAdminApi` into
  `AdminRestApi::register_routes()`. The `Principal*` classes carry the standard
  `if ( ! defined( 'ABSPATH' ) ) exit;` guard, and the Phase 2 harness defined
  neither `ABSPATH` nor loaded `vendor/autoload.php`. Production satisfies both
  (`synergy-multivendor-agents.php` runs under WordPress, which defines
  `ABSPATH`, and requires `vendor/autoload.php`). The harness therefore exited
  silently before the route-registration assertion.
- **Classification:** Phase 8.2-caused **test-harness** defect, **not** a
  production defect. No production code was changed.
- **Fix:** `tests/unit/support/admin-app-rest-case.php` now guards
  `define( 'ABSPATH', dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR )` and
  conditionally `require_once vendor/autoload.php`.
- **Regression:** the existing `test_register_routes_binds_permission_callback_
  to_require_admin_on_every_route` now executes; `run-admin-app-rest.php` is
  **19/19 on both runtimes**. A probe confirmed **9** principal routes, all
  bound to `[ $this, 'require_admin' ]`, namespace `sma-admin/v1`.

### D2 — Missing `access.offline` localization key

- **Symptom:** `MarketerAccessMode::MODE_OFFLINE = 'offline'` is a real Marketer
  state (BIZ-D021). `SupervisionScreen.jsx` renders
  `t('access.' + data.access_mode, { defaultValue: access_mode })`, but only
  `access.online` existed in en + fa, so the Offline state rendered the raw
  token `offline`.
- **Fix:** added `"access.offline": "Offline"` (en) and
  `"access.offline": "آفلاین"` (fa). Catalogs remain **181/181** parity, no BOM,
  LF line endings.
- **Regression:** new Cypress test in `cypress/components/portal-screens.cy.jsx`
  (`access_mode: 'offline'` ⇒ `portal-access-mode` text `Offline`; spec
  23/23); five static pins in `tests/security-phase1-static.php` (both access
  keys in both catalogs + the screen translation call).

### Not a defect (verified intentional)

- `financials.reason.cross_principal_financials` / `durable_unavailable` keys
  absent: `FinancialsScreen::statusMessageKey()` deliberately falls back to
  `financials.status.*` (keys exist). Graceful degradation by design; no change.

---

## 5. Files created / modified

**Modified (intentional):**

- `tests/unit/support/admin-app-rest-case.php` — harness parity fix (D1).
- `frontend-portal/src/i18n/en.json`, `frontend-portal/src/i18n/fa.json` —
  `access.offline` (D2).
- `cypress/components/portal-screens.cy.jsx` — Offline regression.
- `tests/security-phase1-static.php` — five Phase 8.6 pins.
- `build/portal-app/js/sma-portal.<hash>.js` (+ `.LICENSE.txt`) — regenerated by
  `npm run build` (old hash removed by `clean:true`).
- Governance docs: `QA_EVIDENCE.md`, `ROADMAP.md`, `PROJECT_STATUS.md`,
  `ARCHITECTURE.md`, `CHANGELOG.md`, `DECISIONS.md`,
  `docs/decisions/open-decisions.md`.

**Created:** `docs/decisions/p86-implementation-report.md` (this report).

**Deleted:** none.

---

## 6. Exact test results

### 6.1 PHP unit runners (framework-free, no DB/WP/network)

Command pattern: `php tests/unit/run-<suite>.php` (and the same via
`D:\wamp64\bin\php\php7.4.33\php.exe`).

| Runtime | Runners | Assertions | Failures |
|---|---|---|---|
| PHP 8.2.27 | **38 / 38 pass** | **2,158** | **0** |
| PHP 7.4.33 | **38 / 38 pass** | **2,158** | **0** |

Highlights (both runtimes): `run-admin-app-rest.php` **19/19** (fixed);
`run-p82-portal.php` 37/37; `run-p82-principal.php` 17/17;
`run-p83-financials.php` 15/15; `run-p84-client.php` 12/12;
`run-p85-notifications.php` 18/18; `run-p81-access.php` 22/22;
`run-p82-dokan-adapter.php` 5/5; `run-core-financial-journal.php` 497/497;
`run-core-financial-p72/p73/p74` 450/266/294; `run-core-financial-durable.php`
175/175; all representative/withdraw security suites green.

### 6.2 Static security harness

| Runtime | Result |
|---|---|
| PHP 8.2.27 | **625 / 625 PASS**, 0 failures (620 prior + 5 Phase 8.6 pins) |
| PHP 7.4.33 | **625 / 625 PASS**, 0 failures |

### 6.3 PHP syntax

`php -l` clean on 24 portal/admin/plugin/harness files (0 failures).

### 6.4 PHPUnit (separate track)

| Runtime | Suite | Result |
|---|---|---|
| 8.2.27 | unit | **OK (18 tests, 18 assertions)** |
| 7.4.33 | unit | **OK (18 tests, 18 assertions)** |
| 8.2.27 | integration | **BLOCKED** — 34 tests skipped, 0 assertions; requires `SMA_TESTS_WP=1` + isolated WordPress test DB |

### 6.5 Cypress (15.17 / Electron)

| Suite | Result |
|---|---|
| Full component battery (all specs) | **212 / 212 PASS**, 0 failing |
| `portal-screens.cy.jsx` | **23 / 23** (incl. new Offline regression) |
| `portal-notifications.cy.jsx` | 12 / 12 |
| `client-portal.cy.jsx` | 8 / 8 |
| E2E gate-run (`--e2e`) | **NOT EXECUTED** — 22 tests, 22 pending self-skips, 0 passing |

### 6.6 Frontend lint / build

| Check | Result |
|---|---|
| `npm run lint` (admin + portal) | **exit 0, 0 errors**, 9 pre-existing admin warnings (unrelated) |
| `npx eslint frontend-portal/src` | exit 0 |
| `npm run build` (webpack 5.112.2, production) | **PASS** |
| Portal artifacts | `js/sma-portal.c3bb4487ce4a9c65c045.js` (250,406 B), `css/sma-portal.4c8b9564911e4e329719.css`, `css/sma-portal.rtl.css`, `fonts/*` |
| `build_manifest()` discovery | **PASS** — js/css/rtl discovered, `version` = `filemtime` |

### 6.7 Localization

| Check | Result |
|---|---|
| en / fa key count | **181 / 181** |
| Missing in fa / missing in en | **none / none** |
| `access.offline` present | en `Offline`, fa `آفلاین` |
| Bundle contains new strings | `Offline`, `آفلاین`, `access.offline` all present |

---

## 7. Security and Principal-isolation evidence

| Property | Evidence |
|---|---|
| No cross-Principal leakage | Portal projections resolve the identity + Principal server-side; `run-p82-portal.php` asserts per-Principal scoping; no request value selects a Principal |
| No cross-user / cross-role / cross-vendor leakage | `run-p84-client.php`: forged identity array never projects another buyer; non-client role never projects orders; vendor-capability account does not resolve as client |
| Administrator never implicitly a Principal | Live: Administrator receives `403 no_identity` (participant) / `403 no_client_identity` (client); Principal comes from the persisted record |
| Selected Principal validated server-side | `run-p82-principal.php` 17/17; `PrincipalAdminApi` re-resolves from the `principal` request value; `run-admin-app-rest.php` confirms 9 routes all `require_admin` |
| Client order ownership not spoofable | Buyer id = resolved identity id, never a request value; own orders exactly `[1002,1001]` desc; forged identity rejected |
| Financials read-only / own-scope | `run-p83-financials.php`: read-only double refuses `exec`/`begin`; canonical decimals; no mutation surface |
| Notifications unavailable without recipient source | `run-p85-notifications.php`: typed `unavailable`, `items: []`, closed reasons, refuses non-empty payload, no content/recipient accessor |
| No unauthorized mutation / admin exposure | Portal routes are all `GET`; client route `require_customer`; admin routes all `require_admin`; no write/mark-read route exists |
| Identity/authorization fail-closed | Guest 401 `unauthenticated`; non-audience 403; unresolved Principal fails closed; unavailable stores ⇒ empty/unavailable, never a guess |

---

## 8. Build and localization verification

- Production build succeeded for both compilers; portal JS hash advanced to
  `c3bb4487…` (the only changed artifact family), CSS hash unchanged.
- `AgentPortalAssets::build_manifest()` returns
  `{ js: js/sma-portal.c3bb4487ce4a9c65c045.js, css: css/sma-portal.4c8b9564911e4e329719.css,
  rtl_css: css/sma-portal.rtl.css, version: <filemtime> }`; every referenced
  file exists.
- RTL mirror emitted; en/fa parity 181/181; new strings present in the bundle.

---

## 9. Backup and SHA-256 integrity

**Backup location:**
`D:\wamp64\www\wordpressProjects\_backups\p86-hardening-20261201-165617`
(created **before any modification**).

- **Files:** 76; **bytes:** 1,338,605.
- **Manifest:** `SHA256-MANIFEST.csv` (path + SHA-256 per file).
- **Creation-time verification:** live and backup hashes matched the manifest;
  `same=76, bad=0, missing=0` — **BACKUP VERIFIED OK**.
- **Post-mission re-verification (final, after all edits):**
  `MANIFEST_ROWS=76, same=63, changed=11, missing=2, badBackup=0`.
  - **11 changed as intended:**
    - 4 source/test files: `frontend-portal/src/i18n/en.json`,
      `frontend-portal/src/i18n/fa.json`, `tests/security-phase1-static.php`,
      `tests/unit/support/admin-app-rest-case.php`;
    - 7 governance docs: `QA_EVIDENCE.md`, `ROADMAP.md`, `PROJECT_STATUS.md`,
      `ARCHITECTURE.md`, `CHANGELOG.md`, `DECISIONS.md`,
      `docs/decisions/open-decisions.md`.
  - **2 missing:** the superseded hashed portal JS pair
    (`sma-portal.088bb5…js` + `.LICENSE.txt`), replaced by the rebuild
    (`clean:true`); the backup preserves the originals.
  - `badBackup=0` — every backed-up file still matches its recorded hash.
- **Coverage note (honest):** the pre-edit snapshot covered `src/Portal`,
  `src/AdminApp`, `src/Plugin.php`, `frontend-portal/src`, `build/portal-app`,
  the harness, the static harness and the seven governance docs.
  `cypress/components/portal-screens.cy.jsx` was modified after the snapshot was
  taken and was **not** in the snapshot; its change is a single additive
  regression test block and no other line was altered.
- **New files with no prior version:** the regenerated portal JS pair and this
  report.

---

## 10. Remaining-obligations register (preserved, not closed)

| Ref | Obligation | Status after 8.6 | Requirement to close |
|---|---|---|---|
| 8.2 AC-16 | Live legacy-link HTTP resolution battery | **NOT EXECUTED** (unchanged) | Authorized live legacy-link probe |
| 8.2 A10 | Correction workflow + remaining delegation / emergency-access questions | **OPEN — owner decision** | Owner decision (delegation/emergency access) |
| 8.2 A11 | Customer self-service (if still applicable) | **OPEN per authoritative records** | Owner confirmation / decision |
| 8.3 | Missing live P7 durable journal schema | **BLOCKED** (env) | Provision the durable journal schema |
| 8.3 / 8.4 / 8.5 | Dokan-present acceptance | **NOT EXECUTED** — Dokan inactive; no activation performed | Authorized Dokan-active environment |
| 8.3 / 8.4 / 8.5 | Cypress E2E | **NOT EXECUTED** — no `SMA_E2E_BASE_URL`; self-skips only | Authorized E2E WP + credentials |
| 8.4 | Live positive client-order read | **NOT EXECUTED** — 0 customer accounts; no data created | Live customer account / authorized seed |
| 8.5 T5 | Notification source/categories/ownership/read semantics/privacy | **OPEN — owner decision** | Owner decision (`p85-t5-notification-source.md`) |
| Phase 4.7 | Durable notification-ledger persistence | **BLOCKED** by the Phase 4.7 owner decision | Phase 4.7 decision |
| OPEN-14 | Final disposition of `synergyAgent` | **OPEN** | Owner decision |
| OPEN-15 | `C82-DEF-1` / `CommercialGateway` remediation | **OPEN** — recorded defect, not fixed | Separate authorization |
| OPEN-16 | Legacy dashboard coexistence / replacement criteria | **DEFERRED** | Owner decision (parity criteria) |
| 8.6 observation | No plugin-wide HPOS compatibility declaration | **Observation** — portal reads are HPOS-safe via CRUD; legacy code outside `src/Portal` was not audited for HPOS | Separate legacy-wide HPOS audit / declaration |

**Environment observation:** no live positive Representative/Marketer/Customer
read was possible (0 such accounts); this mission deliberately created no
accounts or data. Those positive paths remain covered by the WP-free suites and
Cypress component specs, never claimed as live passes.

---

## 11. Unexecuted checks and precise reasons

| Check | Status | Reason | Verification still required |
|---|---|---|---|
| Cypress E2E (all specs) | **NOT EXECUTED** | No authorized `SMA_E2E_BASE_URL` / credentials; specs self-skip (22 pending, 0 pass) | Authorized E2E WordPress instance |
| PHPUnit integration suite | **BLOCKED** | Requires `SMA_TESTS_WP=1` + isolated WP test DB; none provisioned (34 skipped, 0 assertions) | Isolated WP+WooCommerce(+Dokan) test environment |
| Live positive Representative/Marketer read | **NOT EXECUTED** | 0 representative/marketer accounts; no data mutation permitted | Authorized test accounts |
| Live positive Client own-order read | **NOT EXECUTED** | 0 customer accounts / no order; no data mutation permitted | Authorized customer + order |
| Dokan-present acceptance | **NOT EXECUTED** | Dokan inactive; no activation performed | Authorized Dokan-active environment |
| 8.2 AC-16 live legacy-link battery | **NOT EXECUTED** | Deferred from 8.2; unchanged | Authorized live legacy-link probe |
| Real multi-process MySQL | **DEFERRED** | No provisioned multi-process DB | Separately authorized environment |
| Real payment-provider execution | **BLOCKED** | No approved provider/credentials/endpoints | Owner provider authorization |
| Mobile/other browsers, full a11y audit | **NOT EXECUTED** | No authorized environment | Dedicated environment |

No environment limitation is reported as a pass.

---

## 12. Verdict

**READY FOR OWNER ACCEPTANCE**

Phase 8.6 completed the authorized hardening and QA of the Phase 8 participant
portals: the full feasible battery is green on both supported runtimes, the
component battery is green, the two genuine in-scope defects are fixed with
focused regressions, security and Principal isolation are verified, the live
environment confirms the route/authorization/HPOS facts, and the build and
localization are correct. All deferred and environment-dependent obligations
are preserved honestly and are not claimed as complete.

This report does **not** claim Product-Owner acceptance. Phase 9 is not started.
