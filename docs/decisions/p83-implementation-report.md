# Phase 8.3 — Read-Only Financial Visibility — Implementation, Verification and Acceptance-Candidate Report

**Status:** IMPLEMENTED · VERIFIED ON BOTH PHP RUNTIMES · **READY FOR OWNER ACCEPTANCE** (no owner acceptance is claimed)
**Date:** 2026-11-30
**Authority:** P8-D3 + the Product Owner authorization to execute Phase 8.3.
**Baseline:** Phase 8.2 is unchanged (33 PASS / 0 FAIL / 0 BLOCKED / 1 NOT EXECUTED — AC-16). No 8.2 work was reopened or repeated.
**Repository:** `wp-content/plugins/synergy-multivendor-agents` (no Git command was executed; all changes are uncommitted by design).
**Scope record:** [p83-t3-ledger-mapping.md](p83-t3-ledger-mapping.md) · **Approved scope:** [p8-scope-proposal.md](p8-scope-proposal.md) §8.3

---

## 1. Executive summary

Phase 8.3 implements the Representative/Marketer half of P8-D3: a read-only
view of the caller's **own** commissions and statuses, **own** payable and
paid amounts, and **own** settlement/payment history. The vendor-facing half
of P8-D3 is void because P8-D7 reserves the Synergy My Account portal for
Representatives and Marketers (Vendors use the provider dashboard).

The work adds one READABLE route, `GET /portal/financials`, in the **existing**
`sma-commercial/v1` namespace (portal inventory 5 → 6), a pure read projection
service (`PortalFinancialService`), and one portal screen. It reuses the
already-approved P6/P7 records and the existing P7.3 durable rollup; it adds
**no** second balance algorithm, **no** financial mutation, **no** new
financial contract, and **no** admin-wide collection.

Every figure is an exact decimal string produced server-side. The client never
sums, converts, rounds or derives a financial value.

The T3 question (“which ledger reads and statuses define payable/paid/history”)
was recorded **before** implementation in
[p83-t3-ledger-mapping.md](p83-t3-ledger-mapping.md).

### Verdict

**READY FOR OWNER ACCEPTANCE.**

The acceptance criteria are met on both PHP runtimes, the read-only and
Principal-isolation contracts are proven by a new 15-case suite plus the static
harness, and the full regression battery is green except for one **pre-existing,
unrelated test-harness gap** documented in §8. Three environment-dependent
items remain **NOT EXECUTED** (Dokan-present acceptance, Cypress E2E, and the
live P7 durable-journal provisioning needed to display live amounts); they are
named, not hidden, and none is a Phase 8.3 code defect.

---

## 2. Scope and acceptance-criteria traceability

| Approved §8.3 element | Implementation | Evidence | Result |
|---|---|---|---|
| Own commissions/statuses (read-only) | `PortalFinancialService::commissions()` reads own commission posts and exposes a narrow allow-list (`commission_id`, `order_id`, `order_status`, `commission_base`, `commission_amount`, `commission_status`, `beneficiary_type`, `created_at`) | `run-p83-financials.php` own-projection + allow-list tests | **PASS** |
| Own payable + paid | Payable = signed POSTED `beneficiary_payable` minor units via `SettlementService::beneficiaryBalanceMinor()`; paid = `confirmed_success` + `reconciled_closed` payment records, both rendered exactly | Same suite; paid-state filtering; negative balance; durable zero | **PASS** |
| Own settlement/payment history | Recorded batch rows (visible only when every member is the caller under the Principal) + payment rows whose batch is visible; history allow-lists only | Same suite; cross-user and hidden-batch checks | **PASS** |
| Vocabulary-faithful statuses | `batchStatus.*` / `paymentState.*` / `commissionStatus.*` keys with recorded values passed through; unknown values fall back to the raw code, never invented | Cypress component cases; i18n parity | **PASS** |
| Exact ledger mapping designed/reviewed BEFORE implementation (T3) | [p83-t3-ledger-mapping.md](p83-t3-ledger-mapping.md), recorded 2026-11-29 before code | Document + code correspondence | **PASS** |
| **AC-1** Financial-isolation suite: cross-user/cross-role reads fail closed; only own records | New `tests/unit/run-p83-financials.php` | 15/15 on PHP 8.2.27 and 7.4.33 | **PASS** |
| **AC-2** Read-only proof: no participant financial-mutation route; `run-commercial-security.php` + financial suites unchanged-green | Six READABLE routes only; no mutation calls; unchanged commercial/financial suites | Static harness 539/539; `run-commercial-security.php` 16/16; financial suites all green | **PASS** |
| No mutations/operations via portal views | Controller exposes GET-only routes; service has no write path; screen has no form/button | Static pins + Cypress “no button/form” case | **PASS** |
| No cross-user/cross-vendor data | Beneficiary id from guarded identity only; Principal vendor scoping; cross-Principal span withholds aggregates | Isolation suite + controller 403/401 matrix | **PASS** |
| No admin settlement UI (P8-D5) | Nothing added to `wp-admin`; no settlement operation route | Route inventory; static harness | **PASS** |
| No financial contract changes | No change to P6/P7 services, vocabularies or journal rules; only read projections | `git`-free change set; financial suites unchanged | **PASS** |
| Settlement figures only as recorded (no computed/invented balances) | Payable is a durable rollup; paid sums recorded terminal payments; no estimate path; unreadable = withheld | Isolation suite fail-closed cases | **PASS** |
| Required evidence: new suite both runtimes; ALL financial suites both runtimes; static harness | Executed | §7 tables | **PASS** |

**Explicit non-scope (not implemented, not invented):** client portal (8.4),
notification display (8.5), 8.6 hardening mission, general delegation/emergency
access, Dokan-present live acceptance, E2E, any financial mutation or
provider execution.

---

## 3. Implemented functionality

### 3.1 Backend — `src/Portal/PortalFinancialService.php` (new)

- **Own-only projection.** The beneficiary id is `identity['userId']`; the
  role allow-list is fixed by identity (Representative → `representative`,
  `affiliate`; Marketer → `marketer`). No request parameter can choose a user.
- **Commissions.** Own commission records are read through
  `CommercialGateway::listCommissionIds()`/`readCommission()`; the
  participation type is the linked attribution `kind` (same source of truth as
  P7.2/P7.3) with the recorded commission type as a strict fallback. The vendor
  is `attribution.vendor` with `payerVendor` fallback.
- **Principal scoping.** Single-vendor mode accepts all own records. Multivendor
  mode requires `vendor === principal.providerVendorId()`. Because the durable
  balance has **no vendor dimension**, any own commission resolving outside the
  selected Principal raises `cross_principal_financials` and every aggregate is
  withheld. A batch is visible only when it has recorded members and every
  member is the caller under the selected Principal.
- **Payable.** Calls the existing
  `SettlementService::beneficiaryBalanceMinor($type, $userId, $currency)` — the
  same signed POSTED rollup P7.3 uses — and renders signed minor units at the
  currency's ISO exponent. No float conversion, no IRR↔IRT reinterpretation.
  A null/unreadable balance fails closed; a zero is shown only when the durable
  rollup actually returns zero.
- **Paid.** Sums own payment records whose state is
  `confirmed_success` or `reconciled_closed` only, with exact integer-string
  arithmetic. Pending/failed/reconciliation states never contribute. A batch
  `paid` status is history; the amount is not double-counted.
- **History.** Commissions, batches and payments are exposed through explicit
  allow-lists. Provider references, evidence, attempts, callbacks, approval
  snapshots, reconciliation payloads, contract terms, customer contact data and
  actor ids are never included.
- **Fail-closed statuses.**
  - `cross_principal_financials` — cross-Principal span; amounts withheld,
    own history retained.
  - `durable_unavailable` — durable boundary/amount unreadable; amounts
    withheld, own history retained.
  - `unavailable` with `currency_unavailable`, `amount_unreadable` or
    `no_identity`.
- **Response shape (exact 12 keys):** `read_only`, `status`, `reason`,
  `currency`, `payable`, `paid`, `multi_currency`, `balances`, `totals`,
  `commissions`, `settlements`, `payments`.

### 3.2 Backend — `src/Portal/PortalRestController.php` (modified)

- Adds a sixth constructor argument (`$durableProvider`) and the
  `PortalFinancialService` property.
- Registers `GET /portal/financials` with `permission_callback` =
  `require_participant` (the same transport gate as every portal route).
- `financials()` re-runs the full pipeline per request (transport → identity →
  Principal) and calls
  `financials( $guard['identity'], $guard['principal'] )` — no request-derived
  scope, no mutation.
- Adds `financials` to the allowed sections for both Representative and
  Marketer contexts.

### 3.3 Backend — `src/Plugin.php` (modified)

- Passes a **lazy** durable provider
  (`static fn() => new FinancialWpDbAdapter()`) as the sixth controller
  argument. Registration performs no connection/write; a missing durable schema
  fails closed inside the service, never at registration.

### 3.4 Frontend (modified/new)

- `frontend-portal/src/api.js` — `getFinancials()` (GET only).
- `frontend-portal/src/screens/FinancialsScreen.jsx` (new) — renders totals,
  per-participation balances, commissions, settlement history and payment
  history; shows the cross-Principal / durable-unavailable / unavailable
  notices; no form, button or mutation affordance.
- `frontend-portal/src/utils/format.js` — `formatDecimalAmount()` groups and
  localizes a canonical decimal string **without** converting to a JavaScript
  number; invalid input renders “Not available”, never a guess.
- `frontend-portal/src/app/PortalApp.jsx` — renders `FinancialsScreen` for the
  `financials` section; navigation remains presentational only.
- `frontend-portal/src/styles/index.scss` — financial section heading styles.
- `frontend-portal/src/i18n/en.json` / `fa.json` — full parity for
  `nav.financials`, `financials.*`, `beneficiaryType.*`, `batchStatus.*` and
  `paymentState.*` (every recorded batch/payment state is labelled).

### 3.5 Build

- `npm run build` regenerated `build/portal-app`: new content-hashed JS/CSS,
  updated RTL mirror. The admin build was cached/unchanged (62 of 66 build
  files byte-identical; see §5).

---

## 4. Files created / modified / deleted

All paths are relative to the plugin root. “Backup” = present in
`_backups/p83-financial-20261129-142559` before this mission.

### 4.1 Created (5)

| Path | SHA-256 |
|---|---|
| `src/Portal/PortalFinancialService.php` | `0ca908d2630275650c8b671f748df4d5c7cbf8738519de8f328bc0e5381928b9` |
| `frontend-portal/src/screens/FinancialsScreen.jsx` | `7aac3cf0a58298163f43ebf756443ca04594055cc11772eac9723195530b6785` |
| `tests/unit/run-p83-financials.php` | `7b785b62242e11b79e04d3922d9af291d9743a2c6cdf06850ff899159f763507` |
| `docs/decisions/p83-t3-ledger-mapping.md` | `feb0bcf51ada459e12445beea4d7c960b69ff5996eabec6459027e0c1fdcba27` |
| `docs/decisions/p83-implementation-report.md` | this document (not self-hashed) |

### 4.2 Modified — source/tests (11)

| Path | Backup | Current SHA-256 |
|---|---|---|
| `src/Portal/PortalRestController.php` | yes | `3c6a40afbaa4e3ef0477b18cc674a5b50f8f2fa277f02b5217c23542a7c986e2` |
| `src/Plugin.php` | yes | `dc94d85a1dc5befc56a3c9fc555f805847a156347544d97df177c6163fbde01a` |
| `frontend-portal/src/api.js` | yes | `23afeca5743874e5bd4268c21819d0e32aad74995c75d69f3d16ed49aefc8f30` |
| `frontend-portal/src/app/PortalApp.jsx` | yes | `7476bd6a98c6197c3d4a58874851001f49ee8cbf26babe4a08e68645dc2babfd` |
| `frontend-portal/src/utils/format.js` | yes | `6b7e035f9b855ce8e38da145516b2d5b09301b89380cb8191cdbe2fe8baf6018` |
| `frontend-portal/src/styles/index.scss` | yes | `254ab05593f8c6af24ce48d76ff70ab8e6bb290be78008b8c11a1ac5451d1929` |
| `frontend-portal/src/i18n/en.json` | yes | `8d98d1bd04c550c5dfde73d70d9d7571c9a8854d24cbf665eafecbc4b8f5c3c2` |
| `frontend-portal/src/i18n/fa.json` | yes | `e3b588767d2453b192d1bca9f023d79f0fdaf7c39faf5932d67a00953df38d7a` |
| `tests/unit/run-p82-portal.php` | yes | `ad87c5bc32c5ed7ea77da895580e8d5226de48b95eb9ef82001b6c0c9ef5921d` |
| `tests/security-phase1-static.php` | yes | `ebb09250bfe690dcbda3bccd85853eff2a0ad48e1194a7bc95356fa2f473a23b` |
| `cypress/components/portal-screens.cy.jsx` | yes | `be37bf687bdd9c160b8aa92bfe922c0a12a2b5c0d8fb22a53f6596cae79d0c95` |

(11 modified source/test files; all 11 were in the backup — 7 further
backup entries are the documentation files in §4.5.)

### 4.3 Modified — build (4)

| Path | State | SHA-256 |
|---|---|---|
| `build/portal-app/js/sma-portal.58be8604e41b43e9bfaf.js` | NEW | `3c230536444704919ca1ef5851c5b7d59465198587f1cc39496ef048dfd4c5c9` |
| `build/portal-app/js/sma-portal.58be8604e41b43e9bfaf.js.LICENSE.txt` | NEW | (emitted license sidecar) |
| `build/portal-app/css/sma-portal.4c8b9564911e4e329719.css` | NEW | `9c20768693331c0e914b0652ba6d469ade154bd3de2ffc449fe296d94d64b790` |
| `build/portal-app/css/sma-portal.rtl.css` | CHANGED (same name) | `9c20768693331c0e914b0652ba6d469ade154bd3de2ffc449fe296d94d64b790` |

### 4.4 Deleted (superseded content-hashed artifacts, 3)

| Path | Reason |
|---|---|
| `build/portal-app/js/sma-portal.39ce3f84ca19527447c6.js` | replaced by the new content hash |
| `build/portal-app/js/sma-portal.39ce3f84ca19527447c6.js.LICENSE.txt` | replaced by the new content hash |
| `build/portal-app/css/sma-portal.797927d8b6a146e1b6c4.css` | replaced by the new content hash |

No source file was deleted. No admin build file changed.

### 4.5 Modified — project documentation (7)

| Path | Current SHA-256 |
|---|---|
| `DECISIONS.md` | `b0fc5eec69eb324174ec76a36313ddc052e93968918da8d3831d3afe730285c7` |
| `docs/decisions/open-decisions.md` | `2754ae0d5966ad70a5611c1cd914aa1e85f0cc10bddd41a140b55f9d0a36c4af` |
| `ARCHITECTURE.md` | `5b45ff8ffd864b34404270c8e74f7ef4b2c007f65d80d50bb0a523f0fdb0d1f9` |
| `ROADMAP.md` | `2c6a47a41cf7156ac66d16d2963d70037f031d6d229f975ab2a9640af0992cae` |
| `PROJECT_STATUS.md` | `f112de0a1e52a0ae021cd077e2029bbf259cebb6a993d03184e8b641408930b5` |
| `CHANGELOG.md` | `e3b1b504e6665ac144e209aabd033c1fe9615ba3b0e6f02dae10d9710914af8c` |
| `QA_EVIDENCE.md` | `9cd2a78d4b171d77d098e3579f8e73bb5eb0d283a6739b9bce1839fa0c84cf9c` |

---

## 5. Backup and SHA-256 evidence

- **Backup directory:** `D:\wamp64\www\wordpressProjects\_backups\p83-financial-20261129-142559`
- **Manifest:** `SHA256-MANIFEST.csv` (Path / Bytes / Sha256).
- **Coverage:** all **18** existing files that this mission intended to modify,
  plus **66** `build/**` files = **84** entries.
- **Verification (re-run 2026-11-30):** `manifest_rows=84 verified_ok=84
  missing=0 mismatch=0`. No file was modified before the backup verified.
- **Backup contents (18 non-build entries):** `ARCHITECTURE.md`, `CHANGELOG.md`,
  `DECISIONS.md`, `PROJECT_STATUS.md`, `QA_EVIDENCE.md`, `ROADMAP.md`,
  `docs/decisions/open-decisions.md`, `cypress/components/portal-screens.cy.jsx`,
  `frontend-portal/src/api.js`, `frontend-portal/src/app/PortalApp.jsx`,
  `frontend-portal/src/i18n/en.json`, `frontend-portal/src/i18n/fa.json`,
  `frontend-portal/src/styles/index.scss`,
  `frontend-portal/src/utils/format.js`, `src/Plugin.php`,
  `src/Portal/PortalRestController.php`, `tests/security-phase1-static.php`,
  `tests/unit/run-p82-portal.php`.
- **Build-tree reconciliation:** of the 66 backed-up build files, **62 are
  byte-identical** (all admin assets + fonts + the portal license sidecar),
  **1 changed** (`sma-portal.rtl.css`), and **3 were replaced** by content-hashed
  rebuilds (§4.4). The build tree still contains 66 files.

---

## 6. Exact test results

### 6.1 PHP — both runtimes

PHP 8.2.27 (`php`) and PHP 7.4.33
(`D:\wamp64\bin\php\php7.4.33\php.exe`).

| Suite | 8.2.27 | 7.4.33 |
|---|---|---|
| `tests/unit/run-p83-financials.php` | **15/15 PASS** | **15/15 PASS** |
| `tests/unit/run-p82-portal.php` | **37/37 PASS** | **37/37 PASS** |
| `tests/unit/run-p82-principal.php` | **17/17 PASS** | **17/17 PASS** |
| `tests/unit/run-p82-dokan-adapter.php` | **5/5 PASS** | **5/5 PASS** |
| `tests/security-phase1-static.php` | **539/539 PASS** | **539/539 PASS** |
| `tests/unit/run.php` (aggregator) | **18/18 PASS** | — |
| `tests/verify-phpunit-modes.php` | **5/5 PASS** | — |
| `php -l` on all changed/new PHP | clean | clean |

### 6.2 Commercial / financial suites — both runtimes (all green)

`run-commercial-affiliates.php` 14/14 · `run-commercial-attribution.php` 11/11 ·
`run-commercial-commission.php` 20/20 · `run-commercial-financial.php` 9/9 ·
`run-commercial-marketers.php` 15/15 · `run-commercial-representatives.php`
17/17 · `run-commercial-security.php` 16/16 ·
`run-commercial-woo-lifecycle.php` 8/8 · `run-commission-regression.php` 16/16 ·
`run-core-financial.php` 18/18 · `run-core-financial-durable.php` 175/175 ·
`run-core-financial-journal.php` 497/497 · `run-core-financial-p72.php` 450/450 ·
`run-core-financial-p73.php` 266/266 · `run-core-financial-p74.php` 294/294.

### 6.3 Full unit battery

- **36 runner scripts** discovered.
- **35/36 exit 0 on both runtimes.**
- **1 pre-existing failure:** `run-admin-app-rest.php` 18/19
  (`Class "SMA\AdminApp\PrincipalAdminApi" not found`). See §8.

### 6.4 Frontend

| Check | Result |
|---|---|
| `npm run build` | **PASS** — `sma-admin` cached/unchanged; `sma-portal` compiled; new JS 239,280 B, CSS 8,386 B, RTL 8,386 B |
| `npx eslint frontend-portal/src` | **PASS**, exit 0 |
| `npm run test:cypress:component` | **191/191 PASS across 30 specs** |
| `cypress/components/portal-screens.cy.jsx` | **22/22 PASS** (16 prior + 6 new) |
| `npm run test:cypress:e2e` | **NOT EXECUTED** — no `SMA_E2E_BASE_URL`; self-skips, never counted as pass |

New Cypress cases: exact totals + multi-currency hint; cross-Principal notice
with history retained; durable-unavailable notice; idle durable zero + empty
history; privacy/no-contact/no-mutation; Persian digit/separator rendering
without float parsing.

**Flake note:** the first full Cypress run hit a transient Electron
connection failure and a transient `verifications-jest` failure. Both specs
passed when run alone and the clean full re-run passed **191/191**. Neither
flake touches the financial code.

### 6.5 Live-stack runtime probe (`wp eval-file`, read-only)

Environment: WP 7.1.5 · WooCommerce 10.4.3 · PHP 8.2.27 · Dokan inactive.

| Probe | Result |
|---|---|
| `SMA\Portal\PortalFinancialService` / controller / durable adapter classes load | **yes / yes / yes** |
| `sma-commercial/v1/portal/financials` registered | **yes** |
| Route method | **GET** |
| Route permission callback | **require_participant** |
| Portal route count | **6** |
| Projection key shape | exact 12 keys, `read_only=true` |
| Administrator identity | `unavailable` / `no_identity` (correctly not an audience) |
| Durable journal tables on the live DB | **absent** (`SHOW TABLES LIKE 'wp_sma_financial%'` → none) |
| Live payable read | `null` → projection `durable_unavailable` (no fabricated zero) |

This confirms the **fail-closed** contract on the actual stack. The absence of
the P7 durable journal is an environment prerequisite, not an 8.3 defect.

---

## 7. Security and Principal-isolation evidence

### 7.1 New isolation suite (15/15, both runtimes)

1. Exact own multi-currency projection (IRR `1000.50` payable / `225.00` paid;
   USD `20.00` / `10.00`) with no single-currency aggregate when multi-currency.
2. Paid counts confirmed terminal states only (pending `999.00` and failed
   `1.00` excluded).
3. Representative allow-list aggregates only `representative`+`affiliate`; a
   marketer-kind commission owned by the Representative is hidden.
4. Negative payable rendered exactly (`-20.00`).
5. Idle account reports the durable zero, not “unavailable”.
6. Cross-user reads never leak another party's commission/batch/payment.
7. Cross-Principal span withholds every aggregate and keeps only the selected
   vendor's own history.
8. Clean multivendor Principal exposes its own durable zero.
9. Durable unavailable withholds amounts but keeps own history.
10. A thrown durable storage failure is caught and fails closed.
11. An unreadable confirmed amount fails closed (`amount_unreadable`); no
    partial paid total.
12. An unsupported recorded currency fails closed (`currency_unavailable`).
13. Missing identity is refused (`no_identity`) with no records.
14. Controller projection is own-scoped; another Marketer sees different rows;
    administrator/non-portal user → 403; guest → 401.
15. Route inventory is exactly six READABLE portal routes, all behind
    `require_participant`.

The suite recursively rejects any forbidden key (`providerRef`, `evidence`,
`attempts`, `callbacks`, `approval`, `reconciliation`, `history`,
`idempotencyKey`, `actor`, `basis`, `payer*`, `customer`, `email`, `phone`,
`address`, `terms`, `secret`, `notes`, `vendor`).

### 7.2 Static security harness (539/539, both runtimes)

- Exactly **six** `READABLE` portal routes; all in `sma-commercial/v1`; all
  behind `require_participant`.
- Financial service: uses `beneficiaryBalanceMinor()`; paid states pinned to
  `confirmed_success` + `reconciled_closed`; cross-Principal constant pinned;
  no payment/settlement mutation call; no customer-contact getters.
- Controller `financials` callback pinned to
  `financials( $guard['identity'], $guard['principal'] )`; forbids
  `get_param`/`get_json_params`/`$_GET`/`$_POST`/`$_REQUEST` and mutation calls.
- Lazy durable provider wiring pinned.
- Financial screen performs no POST/`fetch` and uses `formatDecimalAmount`.
- Financial service included in the read-only service loop.

### 7.3 Principal isolation model

| Concern | Enforcement |
|---|---|
| Who is the beneficiary? | authenticated user id from the guarded identity; never a request parameter |
| Which participation types? | fixed by role allow-list |
| Which vendor? | `attribution.vendor` (fallback `payerVendor`) compared to the selected Principal |
| What if records span Principals? | `cross_principal_financials`; all aggregates withheld; no cross-Principal arithmetic |
| What if the durable ledger is unavailable? | `durable_unavailable`; amounts withheld; history stays read-only |
| Which batches/payments? | only batches whose every member is the caller under the selected Principal; payments only on visible batches |
| Admin-wide reads? | none — no route, parameter or service method returns a site-wide collection |

There is **no hidden menu item as authorization**: every callback re-runs
transport → identity → Principal resolution and fails closed.

---

## 8. The one non-green runner (pre-existing, unrelated)

`tests/unit/run-admin-app-rest.php` fails test
`test_register_routes_binds_permission_callback_to_require_admin_on_every_route`
with `Class "SMA\AdminApp\PrincipalAdminApi" not found` (18/19).

Evidence that this is **pre-existing and outside 8.3**:

1. `src/AdminApp/AdminRestApi.php` (last modified **2026-11-27**, Phase 8.2)
   instantiates `PrincipalAdminApi` inside its existing `rest_api_init`
   callback.
2. `tests/unit/support/admin-app-rest-case.php` (last modified **2026-11-05**)
   requires `AdminRestApi` but never requires `PrincipalAdminApi`.
3. Neither file is in the 8.3 change set or the 8.3 backup.
4. The failure is **identical on PHP 8.2.27 and 7.4.33** — the 7.4 runtime was
   never touched by this mission.

No production code was modified to “make the test pass”. The gap is recorded
here so it is not mistaken for a Phase 8.3 regression.

---

## 9. Blockers and deferred obligations (non-blocking for this verdict)

| ID | Item | Status | Impact / requirement |
|---|---|---|---|
| P83-E1 | Live P7 durable journal schema absent on the WAMP stack | **ENVIRONMENT PREREQUISITE** | Live payable reads fail closed (`durable_unavailable`); no fabricated zero. Provisioning the P7 durable journal is required to display live amounts. Not an 8.3 code change. |
| P83-E2 | Dokan-present live acceptance | **NOT EXECUTED / DEFERRED** | Dokan is inactive; no activation performed. Guards and the adapter suite pass, but no live multivendor run exists. |
| P83-E3 | Cypress E2E for the portal | **NOT EXECUTED / DEFERRED** | No authorized `SMA_E2E_BASE_URL`; E2E self-skips. Component battery executed (191/191). |
| 8.2 AC-16 | Live legacy-link HTTP battery | **NOT EXECUTED (from 8.2)** | Unchanged by 8.3; recorded in the 8.2 record. |
| 8.2 A10/A11 | Correction proposals / customer self-service | **DEFERRED (from 8.2)** | Unchanged; not part of 8.3. |
| OPEN-10 remainder | General delegation / emergency access / onward re-delegation | **OPEN / NOT AUTHORIZED** | Unchanged; not part of 8.3. |
| 8.4–8.6 | Client portal / notification display / hardening | **NOT STARTED** | Out of the approved 8.3 scope. |
| P83-E4 | Pre-existing `run-admin-app-rest.php` harness gap | **KNOWN, NON-BLOCKING** | §8; not a 8.3 regression. |

No item above depends on a Phase 8.3 code change. The only item that affects
what a user sees on the live site is P83-E1 (durable journal provisioning),
which is environment/infrastructure, not portal code.

---

## 10. Compliance notes

- **No Git commands** were executed; no history was inspected.
- **No browser, dependency or infrastructure install** was performed.
- **No database write** was performed by the runtime check (read-only
  `SELECT`/`SHOW TABLES` only; the portal service is read-only and the durable
  provider is lazy).
- **No Phase 6/7 financial contract, vocabulary, journal rule or settlement
  transition** was changed.
- **No Phase 8.2 work** was reopened or repeated.
- The live DB was not modified.
- Markdown changes were limited to the seven project records listed in §4.5
  plus the two new decision records.

---

## 11. Verdict

**READY FOR OWNER ACCEPTANCE.**

Phase 8.3 delivers the approved read-only own-financial visibility on top of
the unchanged 8.2 baseline. Both acceptance criteria are met on both PHP
runtimes; the new isolation suite, the static harness, the commercial/financial
suites, and the portal component battery are green; the build and lint are
clean; and the live stack demonstrates the intended fail-closed behavior when
the durable ledger is absent. The remaining **NOT EXECUTED** items are
environment-dependent (Dokan-present acceptance, E2E, and live P7 durable
journal provisioning) and are named here rather than papered over.

**No Product Owner acceptance is claimed by this report.** The owner should
decide the environment prerequisites in §9 before treating live amount display
as accepted.

---

*End of Phase 8.3 report.*
