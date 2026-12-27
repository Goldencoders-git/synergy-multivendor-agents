# WP10-2 — Regression Coverage Completion — Execution Report

> **Mission:** WP10-2 — Regression Coverage Completion (Phase 10), under the
> Product Owner-approved Phase 10 scope.
> **Date:** 2026-12-22 (documentation reconciled 2026-12-22 after the full
> 45-spec regression run finished).
> **Status:** **COMPLETE — ALL FEASIBLE IN-SCOPE COVERAGE CLOSED**, with **one
> recorded Medium defect (WP10-2-D01)** and **PO decisions on WP10-2-D02,
> WP10-2-D03 and WP10-2-A01** open. Not accepted yet; delivered for Product
> Owner review.
> **Mission type:** tests, test fixtures and documentation only (original
> execution) plus documentation/evidence reconciliation (this final pass).
> No product fix, no WP10-3 or WP10-4 work.
> **Stop condition:** delivered for Product Owner review. WP10-3 has NOT
> started and no further Phase 10 step is authorized by this document alone.

---

## 1. Executive summary

WP10-2 closed the four feasible browser/API regression gaps named by the
approved Phase 10 plan:

1. Settlement reject/cancel branches → spec 41, 4/4 pass.
2. WooCommerce refund, cancel and duplicate/idempotency processing → spec 42,
   3/3 pass.
3. Marketer/Affiliate pending/terminated lifecycle → spec 43, 3/3 pass.
4. REP-10 Representative own-settings isolation → spec 44, 2/2 pass.

The full single-invocation regression run finished with **45 specs, 193 tests,
189 passed, 0 failed, 4 pending, 0 skipped, exit code 0, duration 1:07:09**.
All four new specs passed in the full run. The four pending tests are all in
`16-dokan-absent-fallback.spec.cy.js` and stay **BLOCKED** (Dokan is installed
and active; no isolated Dokan-absent environment exists).

The new tests found one product defect and three items for Product Owner
decision:

- **WP10-2-D01 — confirmed Medium defect, not fixed:** the admin UI offers
  Reject and Cancel batch on a `ready_for_approval` settlement batch, but the
  reject dialog has no reason field and posts `{}` (server 422
  `invalid_reason`), and cancel is refused (server 400 `terminal_state`).
  Fail-closed: no state change, no money movement, no Journal entry.
- **WP10-2-D02 — product observation, PO decision:** the admin enrollment
  status route writes any OD-M2 status directly and bypasses the enrollment
  service transition map and history append.
- **WP10-2-A01 — definition question, PO decision:** REP-10 has a one-line
  definition and no Representative-facing own-settings endpoint exists; the
  nearest authorised isolation surface passed (spec 44).
- **WP10-2-D03 — observation, not a financial defect:** a duplicate
  `woocommerce_order_refunded` delivery adds one append-only history annotation
  to the registered obligation; allocation, amount, Journal entries, financial
  sequence, status and order total do not change.

Matrix totals moved from 84 to 85 rows: PASS (browser) 75 → 79, PARTIAL 3 → 0,
DEFECT 0 → 1 (ADM-37, D-01), PASS (unit/static) 2, NOT COVERED (browser) 1
(SYS-06), BLOCKED 1 (DKN-02), N/A 1.

**Recommendation:** WP10-2 is **ready for Product Owner review**. The
remaining items are recorded defects, observations, decisions and environment
blockers, not missing WP10-2 work. WP10-2 is not blocked as a package.

---

## 2. Scope and authorization boundaries

### 2.1 Authorized and performed

- Tests and live test fixtures needed to close the WP10-2 gaps.
- Phase 10 documentation updates and WP10-2 evidence reconciliation:
  execution report, comprehensive report §22, coverage matrix §11,
  traceability, scope/risk registers, evidence manifest.
- Read-only inspection of existing logs, reports, fixtures and code references
  for root-cause evidence of D-01.

### 2.2 Not authorized and not done

- No start of WP10-3 or WP10-4.
- No product fix; D-01 remains open for a corrective side phase.
- No weakening of assertions; no mock replacing a real workflow.
- No change to WordPress, WooCommerce, Dokan, payment or server settings.
- No real payment provider, credential or money movement.
- No full Cypress suite rerun in this reconciliation pass; the existing
  `e2e-full-wp10-2.log` is the authoritative full-run evidence.
- No application code, test code, fixture, database record or configuration
  change in the reconciliation pass.
- No Git state change or Git operation in the reconciliation pass.
- No PHPUnit integration run (34 skipped, blocked). Spec 16 not counted as
  passed.
- Phase 9 evidence `docs/reports/evidence/readiness-2026-12-19/` was not
  modified; the Phase 9 manifest is left unchanged.

### 2.3 Execution constraints respected

- Serial Cypress runs only (one spec at a time; one Electron invocation for the
  full suite).
- Preflight before every run: `curl --noproxy '*'` HTTP 200 on
  `http://projects.test/`, no `.maintenance`.
- Full suite started 2026-12-22T22:37:23Z, outside the 21:58 UTC and 09:58 UTC
  automatic-update windows.
- `tests/live/verification-fixture.php seed` was run before the full suite;
  settlement, WooCommerce and lifecycle fixtures were reset before and after.

---

## 3. Work completed

### 3.1 New browser specs

| Spec | Tests | What it verifies |
| --- | --- | --- |
| `cypress/e2e/41-settlement-reject-cancel.spec.cy.js` | 4 | Real UI draft cancel (zero allocations, eligibility restored); ready-batch UI reject probe (`{}` → 422 `invalid_reason`, D-01); ready-batch UI cancel probe (400 `terminal_state`, D-01); documented API reject with reason succeeds; repeat reject → 422 `invalid_status_transition`; eligibility restored; guest 401 and Representative 403 leave state unchanged. |
| `cypress/e2e/42-woo-refund-cancel-duplicate.spec.cy.js` | 3 | Real WooCommerce Checkout block order (test-only local gateway enabled only by fixture option `sma_e2e_mock_gateway_enabled`) → admin registration → partial refund → duplicate `completed` and `refunded` redelivery: one attribution, one obligation, one allocation `25.00`, one registration Journal entry, one refund Journal entry, obligation stays `registered`, attribution `refund_observed`, order total `100`, admin UI reload still `registered`. Cancel with a registered obligation fails closed (attribution `attributed`, commission `calculated`, no void, no new obligation). Cancel of a pending order voids attribution and creates no obligation. |
| `cypress/e2e/43-marketer-affiliate-lifecycle-gaps.spec.cy.js` | 3 | Real admin UI status changes for a fixture Marketer and a fixture Affiliate: pending removes portal access, active restores it, suspended/terminated removes it again; profile, level parent and learned history survive reloads and reauthentication; same-mode self-service access-mode POST is a no-op (`changed:false`) for an active Marketer and refused after termination. |
| `cypress/e2e/44-representative-own-settings-isolation.spec.cy.js` | 2 | Signed-in Representative refused 403 on admin Representatives list/own/other, ecosystem settings read and representative-defaults writes (valid scopes `system`, `principals`, `representatives`) with no layer leak in refusal bodies; stored layers and Representatives records unchanged; portal context/financials ignore foreign `user_id`/`representative_id` query parameters and return the same own payload; guest 401 on admin resources. |

### 3.2 Test fixtures (original execution, unchanged in reconciliation)

- `tests/live/woo-checkout-fixture.php` — extended (existing `status` and
  `reset` shape preserved): `inspect`, `new-completed`, `new-pending`,
  `cancel`, `update-order`, `redeliver-completed`, `refund`,
  `redeliver-refund`, `checkout_record_order`. Fixed `redeliver-completed` to
  pass the 4th `$order` argument to WooCommerce
  `OrderCountCacheService::update_on_order_status_changed()`. `php -l` passes.
- `tests/live/lifecycle-fixture.php` — new: `seed | inspect <id> | reset`.
  Creates fixture Marketer `sma_e2e_life_mkt` (parent `sma_e2e_mapped_rep`
  id 213) and Affiliate `sma_e2e_life_aff`, plus a fixture-owned Affiliates
  agreement with `sma_e2e_portal_vendor` (option `_sma_e2e_life_aff_agreement`)
  so the affiliate portal principal resolves (`provider:dokan:212`). Reset
  deletes only those two users and that agreement. IDs change each seed/reset;
  tests read IDs from fixture JSON.
- `tests/live/settlement-fixture.php` — unchanged.
- `tests/live/verification-fixture.php` — used as-is for the full-run seed;
  `tests/live/onboarding-fixture.php` — used as-is by spec 38.

### 3.3 Documentation finalized

- `docs/phases/phase-10/WP10-2-EXECUTION-REPORT.md` — this report (13 sections).
- `docs/reports/comprehensive-product-audit-and-e2e-coverage-report.md` §22
  (full-run result and reconciliation).
- `docs/reports/role-based-e2e-coverage-matrix.md` — totals, rows, §7, §8,
  new §11 WP10-2 full-run record.
- `docs/reports/feature-to-test-evidence-traceability.md` — header and rows
  ADM-17, ADM-23 (new), ADM-22, REP-08, AFF-01, CUS-02.
- `docs/phases/phase-10/SCOPE_ASSESSMENT.md` — status, §3.3, §3.5, §3.6.
- `docs/phases/phase-10/RISK_AND_TECHNICAL_DEBT_REGISTER.md` — R-05..R-08,
  R-23..R-26, §2 summary.
- `docs/reports/evidence/wp10-2-2026-12-22/SHA256SUMS` and
  `EVIDENCE-MANIFEST.md` — WP10-2 evidence inventory and checksums (new).

---

## 4. Full regression results

Authoritative evidence:
`docs/reports/evidence/wp10-2-2026-12-22/e2e-full-wp10-2.log` and
`e2e-full-postrun.log`.

### 4.1 Invocation

- Command type: single serial Cypress invocation, Electron 138 headless,
  Cypress 15.17.0, Node v26.13.1.
- Spec selector: `cypress/e2e/**/*.spec.cy.js` (45 spec files).
- Config: `video=false`, `experimentalMemoryManagement=true`,
  `numTestsKeptInMemory=0`.
- Preflight: `2026-12-22T22:37:23Z HTTP=200 maintenance=no`.
- Start/finish: started 22:37:23Z; `CYPRESS_EXIT=0 END_UTC=2026-12-22T23:46:33Z`.
- Duration: **1:07:09** (1 hour, 7 minutes, 9 seconds).

### 4.2 Totals

| Metric | Result |
| --- | --- |
| Specs | 45 |
| Tests | 193 |
| Passed | 189 |
| Failed | 0 |
| Pending | 4 |
| Skipped | 0 |
| Exit code | 0 |

The 4 pending tests are all in `16-dokan-absent-fallback.spec.cy.js` (spec 14
of 45 in the run): 0 passing, 4 pending. They are **BLOCKED** because Dokan is
active on the shared site and no isolated Dokan-absent environment exists.
They are never counted as passed.

### 4.3 Post-run verification

From `e2e-full-postrun.log`:

- `checkout_fixture_reset=1`
- `settlement_fixture_reset=1`
- `lifecycle_fixture_reset=1`
- `POST 2026-12-22T23:46:45Z HTTP=200 maintenance=no`

### 4.4 Per-spec results (full run)

| Spec | Duration | Tests | Passing | Pending |
| --- | --- | --- | --- | --- |
| 00-admin-menu-navigation | 01:14 | 12 | 12 | - |
| 01-admin-auth-access | 00:26 | 4 | 4 | - |
| 02-manager-flows | 01:01 | 5 | 5 | - |
| 03-navigation-rtl-errors | 00:23 | 4 | 4 | - |
| 04-representatives-detail | 00:13 | 1 | 1 | - |
| 05-verification-workflow | 00:19 | 2 | 2 | - |
| 06-withdraws-list-status | 00:11 | 1 | 1 | - |
| 08-products-search-param | 00:12 | 1 | 1 | - |
| 11-lazy-chunks-assets | 00:08 | 1 | 1 | - |
| 12-withdraw-status-write | 00:38 | 5 | 5 | - |
| 13-principal-switcher | 00:18 | 2 | 2 | - |
| 14-notifications-admin | 02:18 | 8 | 8 | - |
| 15-vendor-notifications-dokan | 01:07 | 5 | 5 | - |
| 16-dokan-absent-fallback | 00:00 | 4 pending | 0 | 4 |
| 17-portals-representative-client | 00:52 | 7 | 7 | - |
| 18-notification-screens | 00:40 | 3 | 3 | - |
| 20-visual-acceptance | 02:55 | 22 | 22 | - |
| 21-locale-direction | 00:18 | 2 | 2 | - |
| 22-read-model-endpoints | 00:34 | 4 | 4 | - |
| 23-dashboard-data | 00:20 | 1 | 1 | - |
| 24-admin-defaults-and-settlement | 01:13 | 8 | 8 | - |
| 25-marketer-portal | 00:12 | 2 | 2 | - |
| 26-help-center | 01:31 | 8 | 8 | - |
| 27-principal-panel-and-admin-workflows | 02:27 | 10 | 10 | - |
| 28-portal-roles-full-workflows | 02:16 | 9 | 9 | - |
| 29-admin-workflows-and-boundaries | 03:16 | 9 | 9 | - |
| 30-help-localization-and-responsive | 01:57 | 14 | 14 | - |
| 31-legacy-representative-pages | 01:13 | 3 | 3 | - |
| 32-portal-withdrawals-workflow | 01:49 | 3 | 3 | - |
| 33-admin-withdraw-decision-dialog | 01:08 | 2 | 2 | - |
| 34-marketer-access-mode-self-service | 02:06 | 3 | 3 | - |
| 35-manager-binding-revocation-ui | 01:26 | 2 | 2 | - |
| 36-marketer-lifecycle-admin | 01:35 | 2 | 2 | - |
| 37-representative-documents-workflow | 02:22 | 2 | 2 | - |
| 38-representative-onboarding-invitation | 01:42 | 2 | 2 | - |
| 39-settlement-lifecycle | 05:34 | 3 | 3 | - |
| 39Failure-only | 01:27 | 1 | 1 | - |
| 39Success-only | 01:32 | 1 | 1 | - |
| 39Timeout-only | 01:15 | 1 | 1 | - |
| 40-woo-checkout-to-commission | 01:35 | 1 | 1 | - |
| 41-settlement-reject-cancel | 03:55 | 4 | 4 | - |
| 42-woo-refund-cancel-duplicate | 04:02 | 3 | 3 | - |
| 43-marketer-affiliate-lifecycle-gaps | 05:31 | 3 | 3 | - |
| 44-representative-own-settings-isolation | 01:28 | 2 | 2 | - |
| zz-debug-dialog | 00:11 | 1 | 1 | - |
| **Total** | **1:07:09** | **193** | **189** | **4** |

Sum check: 189 passing + 4 pending = 193 tests; 0 failed, 0 skipped.

---

## 5. Focused WP10-2 test results

Environment: `SMA_E2E_BASE_URL=http://projects.test`, `SMA_E2E_USER=sma_e2e_admin`,
Electron headless, serial runs, `curl --noproxy '*'` preflight HTTP 200 and no
`.maintenance`. Evidence folder:
`docs/reports/evidence/wp10-2-2026-12-22/`.

| Spec | Focused result | Duration | Exit | End UTC | Focused log |
| --- | --- | --- | --- | --- | --- |
| 41-settlement-reject-cancel | 4/4 pass | 04:28 | 0 | 2026-12-22T21:37:41Z | `41-settlement-reject-cancel.log` |
| 44-representative-own-settings-isolation | 2/2 pass | 01:27 | 0 | 2026-12-22T22:26:52Z | `44-representative-own-settings-isolation.log` |
| 42-woo-refund-cancel-duplicate | 3/3 pass | 03:44 | 0 | 2026-12-22T22:36:18Z | `42-woo-refund-cancel-duplicate.log` |
| 43-marketer-affiliate-lifecycle-gaps | 3/3 pass | 05:55 | 0 | 2026-12-22T22:24:50Z | `43-marketer-affiliate-lifecycle-gaps.log` |

All four specs also passed in the full run (§4.4): 41 4/4, 42 3/3, 43 3/3,
44 2/2.

Development attempts preserved as `*.dev-attemptN.log` were test/fixture
iteration only, not product changes:

- Spec 41: earlier failing draft replaced; passing run is
  `41-settlement-reject-cancel.log`.
- Spec 42: (1) `fx` sequencing fixed by chaining `completeCheckout(fx)` inside
  the enable `.then`; (2) fixture `redeliver-completed` fixed to pass the 4th
  `$order` argument (WooCommerce `OrderCountCacheService` signature);
  (3) after-refund admin check changed from a same-URL hash `visit` (page-load
  timeout) to `cy.reload()`; (4) duplicate-refund history assertion corrected
  to the observed append-only annotation (D-03).
- Spec 43: (1) removed a `portal-access-mode` DOM assertion that does not exist
  on the dashboard and added a same-mode API no-op check; (2) cleared saved
  Cypress sessions in `beforeEach` after fixture reset deletes/recreates users;
  (3) added the fixture-owned affiliate agreement so the portal principal
  resolves.
- Spec 44: (1) use search row `id` (not `user_id`); (2) scope label
  `representatives` (plural); (3) replaced nested `cy.window().then` calls
  inside a promise chain with plain `portalCall` promises on one captured
  window.

No assertion was weakened to obtain a pass; each change corrected fixture
sequencing, selector truth or observed product behaviour recorded in §8.

---

## 6. Requirement-to-test traceability

Each WP10-2 requirement is mapped below to its implementation/existing
behaviour, the specific evidence, the result, and the remaining limitation.
Matrix and traceability row IDs are given for cross-reference. Aggregate test
counts are not used as a substitute for this feature-level mapping.

| WP10-2 requirement | Implementing / existing behaviour verified | Test evidence (spec and cases) | Result | Remaining limitation / blocker |
| --- | --- | --- | --- | --- |
| Settlement draft cancel through the real admin UI | `Settlement.jsx` action list; server cancel allowed only from `draft`; cancel releases reservation and allocations | `41-settlement-reject-cancel.spec.cy.js` test 1: admin UI draft cancel; inspect shows `allocations.length === 0`; eligibility restored. Also covered by spec 39 combined/split and 24/27/29 refusals. | PASS (full run 4/4; focused 4/4) | None for draft cancel. |
| Settlement ready-batch reject through the admin UI | `Settlement.jsx` offers `reject` on `ready_for_approval`; `ConfirmDialog` has no reason input; `runSettlementAction` posts `data: {}`; REST controller requires non-empty JSON `reason` | `41-settlement-reject-cancel.spec.cy.js` ready-batch probe: UI reject → 422 `invalid_reason`; batch stays `ready_for_approval` with allocation `25.00` unchanged, no payment/Journal. Matrix ADM-37 / traceability ADM-23. | **DEFECT WP10-2-D01** (probe test passes by asserting the typed refusal and no state change) | Admin UI cannot reject a ready batch; fail-closed, no money movement; corrective side phase not authorized in WP10-2. |
| Settlement ready-batch cancel through the admin UI | `ALLOWED_ACTIONS.ready_for_approval` includes `cancel`; server only allows cancel in `draft`, returns 400 `terminal_state` | `41-settlement-reject-cancel.spec.cy.js` ready-batch probe: UI cancel → 400 `terminal_state`; state and eligibility unchanged. Matrix ADM-37 / ADM-24 / X-07. | **DEFECT WP10-2-D01** (fail-closed) | Action/state mismatch in UI; corrective side phase needed. |
| Settlement ready-batch reject through documented API with reason; repeat reject; refusals | REST `reject_batch` reads JSON `reason`; service requires non-empty reason; repeat reject returns 422 `invalid_status_transition`; guest 401; Representative 403; reject approval/rejection JSON empty/null | `41-settlement-reject-cancel.spec.cy.js` tests 2–4: API reject with reason succeeds; repeat reject → 422 `invalid_status_transition`; eligibility restored; guest 401, Representative 403; no state change. Also `39` approve/dispatch separation and sandbox lifecycle, `24/27/29` refusal checks. Matrix ADM-17/ADM-24/X-07; traceability ADM-17. | PASS (full run 4/4; focused 4/4) | Sandbox outcomes scripted by fixture; no real provider. |
| WooCommerce checkout → attribution → commission → admin obligation registration | Real Checkout block order with test-only local gateway; fixture enables gateway only through option `sma_e2e_mock_gateway_enabled`; commission 25 computed by plugin; admin registers obligation through UI with durable Journal posting | `40-woo-checkout-to-commission.spec.cy.js` (full run 1/1); `42-woo-refund-cancel-duplicate.spec.cy.js` test 1 setup (order → attribution → commission → admin registration). Traceability CUS-02; matrix CUS-04/SYS-08/X-08. | PASS (40 1/1; 42 test 1 included in 3/3) | Test-only gateway; `refund_payment=false`; no real provider or money movement. |
| WooCommerce refund: one attribution, one obligation, one allocation, one refund Journal entry; duplicate events do not duplicate financial effects | Real `wc_create_refund` under Administrator; `AttributionService::observeRefund`; `RefundService`; Journal entries queried from `sma_financial_journal_entries`; duplicate completion/update/refund hooks re-fired | `42-woo-refund-cancel-duplicate.spec.cy.js` test 1: partial refund yields allocation `{refund:<id>, amount:'25.00', state:'posted', party, at}`; memo Journal registration count = 1 and refund count = 1; obligation stays `registered`; attribution `refund_observed`; duplicate completions/updates add nothing; duplicate refund keeps allocation count 1, amount `25.00`, state `posted`, financial sequence unchanged, Journal counts 1/1, order total `100`, admin UI reload still `registered`; adds one history annotation (`registered`→`registered`, actor 0) — D-03. Traceability CUS-02; matrix CUS-04/SYS-08/X-08. | PASS (full run 3/3; focused 3/3) | Test-only gateway, `refund_payment=false`; D-03 duplicate history annotation recorded for PO. |
| WooCommerce cancel with a commission obligation fails closed | Cancellation of an order with a registered obligation keeps attribution `attributed` and commission `calculated`; no void, no new obligation | `42-woo-refund-cancel-duplicate.spec.cy.js` test 2. Traceability CUS-02; matrix CUS-04/X-08. | PASS (full run 3/3) | Test-only gateway; no real provider. |
| WooCommerce cancel before completion voids attribution, creates no obligation | Pending order cancelled before completion; attribution voided; no obligation/commission | `42-woo-refund-cancel-duplicate.spec.cy.js` test 3. Traceability CUS-02; matrix CUS-04/X-08. | PASS (full run 3/3) | Test-only gateway; no real provider. |
| Marketer pending/active/terminated lifecycle through real admin UI | Admin status route writes OD-M2 status; portal access server-enforced; suspension/restore covered by spec 36; pending/terminated and persistence covered by spec 43 | `43-marketer-affiliate-lifecycle-gaps.spec.cy.js` test 1: Marketer pending removes portal access, active restores it, terminated removes it again; profile, level parent and learned history survive reloads and reauthentication. Also `36-marketer-lifecycle-admin.spec.cy.js` 2/2 and `29`/`28` role checks. Traceability ADM-22; matrix ADM-16/X-05. | PASS (full run 3/3; focused 3/3) | WP10-2-D02 observation: direct status write bypasses enrollment service transitions/history; PO decision. |
| Affiliate pending/active/suspended/terminated lifecycle through real Affiliates screen | Real admin UI status select; portal access server-enforced through affiliate principal (`provider:dokan:212`); suspend/restore covered by spec 29; pending/terminated by spec 43 | `43-marketer-affiliate-lifecycle-gaps.spec.cy.js` test 2: Affiliate pending removes portal access, active restores it, suspended/terminated removes it again; same server-enforced portal behaviour. Also `28`/`29` Affiliate role checks, `15` Dokan notifications. Traceability AFF-01/ADM-22; matrix AFF-03/AFF-05/X-05. | PASS (full run 3/3; focused 3/3) | Isolated fixture accounts; D-02 observation applies to admin status route; PO decision. |
| Marketer access-mode self-service permission unchanged during lifecycle | Existing active Marketer may POST same mode as no-op (`changed:false`); after termination the route is refused | `43-marketer-affiliate-lifecycle-gaps.spec.cy.js` test 3 (asserts same-mode POST `changed:false` and refusal after termination). Also `34-marketer-access-mode-self-service.spec.cy.js` 3/3. Traceability MKT-03/ADM-21; matrix ADM-21/X-05. | PASS (full run 3/3) | Fixture has no assigned customer rows for customer-contact state; supervisor `setMode` remains read-only for Representative (existing limitation). |
| REP-10 Representative isolation from admin Representatives/settings/defaults | Admin REST permission callbacks require admin capability; refusal envelopes carry no stored layers; stored layers/records read back unchanged | `44-representative-own-settings-isolation.spec.cy.js` test 1: signed-in Representative refused 403 on Representatives list/own/other, `/ecosystem/settings`, and `representative-defaults` writes for valid scopes `system`, `principals`, `representatives`; no layer leak in refusal bodies; admin re-read shows stored settings and Representatives records unchanged. Traceability REP-08; matrix REP-10. | PASS (full run 2/2; focused 2/2) | WP10-2-A01: no Representative-facing own-settings endpoint exists; nearest authorised surface verified; PO to confirm REP-10 definition. |
| REP-10 portal self-scoping and guest refusal | Portal context/financials derive the actor from the authenticated session and ignore foreign id query parameters; admin resources refuse guest 401 | `44-representative-own-settings-isolation.spec.cy.js` test 2: own context/financials accepted 200; foreign `user_id`/`representative_id` query returns identical own payload; no `sma_e2e_admin` leak; guest refused 401 on Representatives list/own and ecosystem settings. Also `28`/`17` portal scoping checks. Traceability REP-08; matrix REP-10. | PASS (full run 2/2; focused 2/2) | REP-10 definition ambiguity A-01 open; no Representative-facing settings endpoint. |
| Dokan-present compatibility (regression context) | Existing Dokan integration and vendor context unchanged | `15-vendor-notifications-dokan.spec.cy.js` 5/5; `02-manager-flows`, `27`, `28`, `29`, `35` role/manager checks; `43` affiliate portal uses `provider:dokan:212`. | PASS (full run) | Dokan-present only. |
| Dokan-absent fallback | Graceful absence without Dokan | `16-dokan-absent-fallback.spec.cy.js` 4 tests pending (0 passing). Traceability DKN-02; matrix DKN-02. | **BLOCKED** (4 pending, never counted as passing) | Dokan is active; no isolated Dokan-absent environment approved/provisioned. |
| PHPUnit integration suite | Integration/REST/AJAX security suite | Not run in WP10-2; recorded as 34 skipped. Risk R-09. | **BLOCKED** (not run) | No isolated WP+WooCommerce+Dokan environment. |
| Component suite (evidence only, not browser) | Admin and portal component suites | `cypress/components/*.cy.jsx` 38 specs, 256/256 pass, exit 0 (2026-12-21 run). Traceability SYS-04; matrix SYS-06. | PASS — component only | Not a browser row; matrix SYS-06 stays NOT COVERED (browser). |
| PHP unit suites and static harness (regression context) | Unit suites 46/46 exit 0; static harness 745 assertions pass (2026-12-21 run). | Not rerun in WP10-2; recorded in traceability SYS-02/SYS-03. | PASS — existing evidence | Not browser evidence; no new run in WP10-2. |

---

## 7. Role coverage

All six actors are covered by the full 45-spec run (189 passing tests) and the
WP10-2 specs; guest refusal checks are cross-cutting.

| Actor | Primary browser evidence (full run) | WP10-2 evidence | Coverage assessment |
| --- | --- | --- | --- |
| Administrator | `00` 12/12, `01` 4/4, `02` 5/5, `03` 4/4, `04` 1/1, `05` 2/2, `06` 1/1, `08` 1/1, `11` 1/1, `12` 5/5, `13` 2/2, `14` 8/8, `18` 3/3, `20` 22/22, `21` 2/2, `22` 4/4, `23` 1/1, `24` 8/8, `26` 8/8, `27` 10/10, `29` 9/9, `30` 14/14, `33` 2/2, `35` 2/2, `36` 2/2, `37` 2/2, `38` 2/2, `39` family 6/6, `40` 1/1, `zz` 1/1 | `41` 4/4, `42` 3/3, `43` 3/3, `44` admin re-read checks (2/2) | Strong. Known UI gap: ready-batch reject/cancel (D-01). |
| Representative | `17` 7/7, `21`, `22`, `26`, `27`, `28` 9/9, `29`, `31` 3/3, `32` 3/3, `37` 2/2, `38` 2/2 | `43` portal refusal after termination; `44` 2/2 isolation/refusals | Strong. REP-10 definition ambiguity A-01 open. |
| Marketer | `25` 2/2, `28` 9/9, `31` 3/3, `34` 3/3, `36` 2/2 | `43` test 1 lifecycle and test 3 self-service no-op/refusal | Strong for lifecycle and access mode; fixture has no assigned-customer rows for contact list detail (existing limitation). |
| Affiliate | `15` 5/5, `28` 9/9, `29` 9/9 | `43` test 2 pending/active/suspended/terminated | Strong. Uses isolated fixture accounts and existing fixture vendor principal; D-02 applies to admin status route. |
| Customer / Client | `17` 7/7, `28` 9/9 | `42` real WooCommerce Checkout block order and refund/cancel scenarios (fixture checkout customer) | Checkout-to-commission and refund/cancel paths covered with test-only local gateway; no real provider. |
| Business Manager | `02` 5/5, `27` 10/10, `28` 9/9, `35` 2/2 | — (no new WP10-2 Manager test needed) | Covered by existing full-suite evidence; provider-principal binding is fixture-seeded (existing limitation). |
| Guest (cross-cutting) | `28`, `29`, `36`, `37`, `38` and others | `41` 401 refusals; `43` refused after termination; `44` 401 guest refusals | Covered. |

The full run proves broad role coverage, but it does not imply every possible
workflow is fully covered: deferred business decisions, real provider
execution, Dokan-absent fallback, PHPUnit integration and the recorded
defect/decisions remain outside or open.

---

## 8. Defects and observations

Classification is kept explicit: confirmed defect, product observation,
coverage limitation, environment blocker, or Product Owner decision.

### 8.1 Confirmed defect — WP10-2-D01 (Medium; not fixed)

**Settlement ready-for-approval batch: UI Reject sends no reason (422
`invalid_reason`); UI Cancel is refused (400 `terminal_state`).**

- Evidence: `41-settlement-reject-cancel.spec.cy.js` ready-batch probe;
  focused log `41-settlement-reject-cancel.log`; full-run log
  `e2e-full-wp10-2.log` (spec 41 4/4).
- Root cause (code read, not modified):
  - `frontend-admin/src/features/Settlement.jsx`: `ALLOWED_ACTIONS.ready_for_approval`
    includes `cancel`; the `ConfirmDialog` for actions has no reason input.
  - `frontend-admin/src/api/rtk/smaAdminApi.js` line 427–433:
    `runSettlementAction` posts `data: {}`.
  - REST `reject_batch` reads JSON `reason`; service requires non-empty reason.
    Cancel is allowed only from draft.
- Impact: Administrator cannot reject (422) or cancel (400) a ready batch
  from the UI. Fail-closed: batch stays `ready_for_approval`, allocation
  `25.00` unchanged, reservation intact, no approval/payment/Journal entry.
  The documented API reject with reason works (spec 41); draft UI cancel works.
- Records: matrix ADM-37 (DEFECT), traceability ADM-23 (DEFECT), risk R-23,
  scope §3.5, PO decision 7 (corrective side phase).
- Status: **not fixed in WP10-2** (tests-only scope).

### 8.2 Product observation — WP10-2-D02 (Medium; PO decision required)

**Admin enrollment status write bypasses service transitions and history.**

- `src/AdminApp/AdminUserApi.php::update_enrollment_status` writes any
  `AgreementVocabulary::ENROLLMENT_STATUSES` value directly, bypassing the
  service `TRANSITIONS` table and transition history, while preserving
  parent/level/history (existing records are unchanged).
- OD-M2 says an admin may change among all four statuses, so this is recorded
  as an observation, not a contract violation.
- Evidence: `43-marketer-affiliate-lifecycle-gaps.spec.cy.js` verifies the
  browser behaviour through the real UI; source inspection of the admin route.
- Records: risk R-24, scope §3.6 decision 8, traceability ADM-22/ADM-17
  cross-reference.
- Status: **PO decision required**; not fixed/reinterpreted.

### 8.3 Product observation — WP10-2-D03 (Low; audit history only; not a financial defect)

**Duplicate refund event appends one append-only history annotation.**

- Evidence: `42-woo-refund-cancel-duplicate.spec.cy.js` test 1 duplicate refund
  step; `AttributionService::observeRefund` annotates a `registered` obligation
  (`registered` → `registered`, actor 0) each time the refund hook is
  delivered.
- Verified non-effects: allocation count stays 1, allocation amount `25.00`,
  state `posted`, financial sequence unchanged, registration Journal count 1,
  refund Journal count 1, obligation status `registered`, attribution
  `refund_observed`, attribution history unchanged, order total `100`.
- Records: risk R-26; this report §5/§8.3; traceability CUS-02; scope §3.3.
- Status: **observation only**; no financial effect, no fix; PO to decide if
  duplicate annotations should be deduplicated.

### 8.4 Definition question — WP10-2-A01 (Low; PO decision required)

**REP-10 has no Representative-facing own-settings endpoint.**

- Matrix REP-10 definition is one line ("Representative own-settings isolation
  — cannot read another representative"). No Representative-facing own-settings
  workflow exists in the plugin.
- Evidence: `44-representative-own-settings-isolation.spec.cy.js` (2/2) covers
  the nearest authorised surface: Representative refused 403 on admin
  Representatives list/own/other, ecosystem settings read and defaults writes;
  no stored-layer leak; stored layers/records unchanged; portal
  context/financials self-scoped under foreign-id queries; guest 401.
- Records: matrix REP-10, traceability REP-08, risk R-25, scope §3.3/§3.6
  decision 9.
- Status: **PO decision required** to confirm REP-10 is satisfied or name the
  intended endpoint/workflow.

### 8.5 Classification summary

| Item | Class | Severity | Fixed? | Owner action |
| --- | --- | --- | --- | --- |
| WP10-2-D01 | Confirmed defect | Medium (fail-closed, no money movement) | No | Authorize corrective side phase |
| WP10-2-D02 | Product observation | Medium (semantics/audit) | No | Confirm intended admin lifecycle semantics |
| WP10-2-D03 | Product observation | Low (audit history only) | No | Decide whether to deduplicate duplicate annotations |
| WP10-2-A01 | Coverage/definition question | Low | No | Confirm REP-10 definition or name endpoint |
| DKN-02 (4 pending) | Environment blocker | — | No | Approve isolated Dokan-absent environment or keep BLOCKED |
| PHPUnit integration (34 skipped) | Environment blocker | — | No | Approve isolated WP+WooCommerce+Dokan environment |
| SYS-06 | Coverage limitation | — | — | Component evidence is not a browser row |
| Real payment provider | Scope/safety boundary | — | — | Separate PO decision |

---

## 9. Environment limitations and blocked tests

- **Dokan-absent fallback — BLOCKED.** Dokan is active on the shared
  `http://projects.test` site. `16-dokan-absent-fallback.spec.cy.js` has 4
  pending tests (0 passing) in the full run. No isolated Dokan-absent
  environment was authorized or provisioned; Dokan was not changed. These tests
  are never counted as passing (matrix DKN-02, traceability DKN-02, risk R-01).
- **PHPUnit integration suite — BLOCKED.** 34 tests skip without an isolated
  WordPress + WooCommerce + Dokan environment; not run in WP10-2 (risk R-09,
  release gate 8).
- **Real payment provider — out of scope.** Only the test-only local Woo
  gateway and the settlement sandbox adapter run; no real credentials, real
  provider or money movement (risk R-10).
- **WordPress auto-update window.** The daily ~21:58 UTC (and 09:58 UTC)
  automatic-update window can leave `.maintenance` for up to 10 minutes. The
  full run started at 22:37:23Z, outside the window, and finished clean
  (risk R-02).
- **Verification fixture prerequisite.** `verification-fixture.php seed` was
  run before the full suite; fixtures were reset after (`e2e-full-postrun.log`).
- **Component suite (SYS-06).** 38 specs, 256/256 pass is component evidence,
  not a browser row (risk/coverage limitation).
- **Real multi-process MySQL concurrency — deferred** (simulator evidence
  only; risk R-11). **Real SMTP / real calendar-time retention expiry —
  existing Phase 9 limitations.** **HPOS plugin-wide declaration — absent**
  (risk R-16). **Deferred business decisions** (OPEN items, risk R-19) remain
  open and were not treated as covered.
- **Other environment risks (not triggered in this run):** MyISAM tables and
  prior MySQL OOM/Action Scheduler corruption (R-04); disk at 16 GB free
  before the full run; debug log growth monitored. No environment or
  configuration change was made.

---

## 10. Evidence inventory

Folder: `docs/reports/evidence/wp10-2-2026-12-22/`.

| File | Role / content | Result |
| --- | --- | --- |
| `fixtures-pre-full.log` | Pre-full preflight 2026-12-22T22:36:50Z: HTTP 200, maintenance=no, 45 specs; settlement/woo/lifecycle resets all `=1`; verification fixture seeded (representatives 210–213, vendor 212, agreements 787/791/792, marketer 216, affiliate 217, clients 214–215, manager 218); disk 16 GB free | OK |
| `e2e-full-wp10-2.log` | Full serial single invocation, 45 specs, Electron/Cypress 15.17.0; preflight 22:37:23Z HTTP=200 maintenance=no; end 2026-12-22T23:46:33Z | 193 tests, 189 passed, 0 failed, 4 pending, 0 skipped, exit 0, 1:07:09 |
| `e2e-full-postrun.log` | Post-run resets and site check | `checkout_fixture_reset=1`, `settlement_fixture_reset=1`, `lifecycle_fixture_reset=1`; POST 23:46:45Z HTTP=200 maintenance=no |
| `41-settlement-reject-cancel.log` | Focused passing run | 4/4, exit 0, 04:28, end 21:37:41Z |
| `42-woo-refund-cancel-duplicate.log` | Focused passing run | 3/3, exit 0, 03:44, end 22:36:18Z |
| `43-marketer-affiliate-lifecycle-gaps.log` | Focused passing run | 3/3, exit 0, 05:55, end 22:24:50Z |
| `44-representative-own-settings-isolation.log` | Focused passing run | 2/2, exit 0, 01:27, end 22:26:52Z |
| `42-woo-refund-cancel-duplicate.dev-attempt1..4.log`, `43-marketer-affiliate-lifecycle-gaps.dev-attempt1..2.log`, `44-representative-own-settings-isolation.dev-attempt1..3.log` | Preserved development attempts (test/fixture fixes only; §5); no preserved 41 dev log (the passing run is `41-settlement-reject-cancel.log`) | Historical; not final evidence |
| `SHA256SUMS` | SHA-256 checksums of the WP10-2 evidence files (excluding itself) | New manifest; see below |
| `EVIDENCE-MANIFEST.md` | Human-readable WP10-2 evidence inventory and verification note | New manifest |

Evidence manifest verification: run
`(cd docs/reports/evidence/wp10-2-2026-12-22 && sha256sum -c SHA256SUMS)` from
the plugin root; it lists all 16 log files as `OK` (see `EVIDENCE-MANIFEST.md`
for scope).

Related reports:

- `docs/reports/role-based-e2e-coverage-matrix.md` — §1 totals, rows ADM-16,
  ADM-24, ADM-37, REP-10, AFF-03, AFF-05, CUS-04, X-05, X-07, X-08, SYS-08,
  §7, §8, §11 full-run record.
- `docs/reports/feature-to-test-evidence-traceability.md` — header and rows
  ADM-17, ADM-23, ADM-22, REP-08, AFF-01, CUS-02.
- `docs/reports/comprehensive-product-audit-and-e2e-coverage-report.md` §22.
- `docs/phases/phase-10/SCOPE_ASSESSMENT.md`; `RISK_AND_TECHNICAL_DEBT_REGISTER.md`.
- Phase 9 baseline evidence: `docs/reports/evidence/readiness-2026-12-19/` and
  `docs/reports/final-evidence-manifest-2026-12-19.sha256` — untouched by
  WP10-2. Current check of the unchanged Phase 9 manifest: 28 `OK` and 3
  expected mismatches only for the three reports WP10-2 updated on purpose
  (comprehensive report §22, coverage matrix §11, traceability). Before the
  comprehensive report §22 edit the check was 29 OK and 2 expected mismatches
  (matrix, traceability). No Phase 9 evidence log or manifest entry was
  edited.

---

## 11. Risk assessment

- **Regression execution risk — LOW.** One serial 45-spec run passed with 0
  failures and 4 known pending tests; post-run fixture cleanup and HTTP 200
  confirmed. No rerun was needed for the final evidence.
- **Coverage risk — LOW to MEDIUM, explicit.** Feasible WP10-2 gaps are closed
  and traceable; PARTIAL rows are 0. Remaining gaps are explicit: Dokan-absent
  scenario (BLOCKED, 4 pending), component-not-browser row (SYS-06), PHPUnit
  integration (BLOCKED, 34 skipped), real provider execution (out of scope),
  and deferred business decisions (existing risks).
- **Product defect risk — MEDIUM, contained.** D-01 breaks the ready-batch
  reject/cancel admin UI workflow, but fails closed with no money movement,
  no data corruption and no unauthorized transition. Corrective work needs a
  separate authorization.
- **Semantics/audit risk — MEDIUM, PO decision.** D-02 admin direct status
  write may be intended by OD-M2; recorded without changing behaviour.
- **Audit noise risk — LOW.** D-03 duplicate refund annotation adds one
  history row only, no financial effect.
- **Definition risk — LOW.** A-01 REP-10 ambiguity recorded; nearest isolation
  surface passed.
- **Environment risk — MEDIUM, known.** Auto-update maintenance window, MyISAM/
  MySQL health, disk usage and the required verification fixture seed remain
  standing operational risks with existing mitigations; none affected this
  run.
- **Pre-existing higher-priority risks (unchanged, not part of WP10-2):**
  R-12 (C82-DEF-1 potential attribution/commission impact) and R-04
  (environment corruption risk) remain the top owner-review risks in the Phase
  10 register.

---

## 12. Acceptance readiness recommendation

**Recommendation: WP10-2 is READY FOR PRODUCT OWNER REVIEW.**

- Regression execution is complete for this package: 45 specs, 193 tests,
  189 passed, 0 failed, 4 pending (Dokan absent, BLOCKED), 0 skipped, exit 0,
  1:07:09.
- Approved WP10-2 scope is complete for all feasible browser/API coverage:
  specs 41–44 pass focused and in the full run; matrix PARTIAL = 0.
- Every material WP10-2 requirement has feature-level traceability to actual
  specs, assertions, results and limitations (§6).
- All findings are preserved without silent closure or downgrade: D-01
  confirmed Medium defect, not fixed; D-02 observation; D-03 observation (not
  a financial defect); A-01 definition question.
- Remaining limits are explicit and not hidden behind the passing total:
  Dokan-absent fallback (4 pending BLOCKED), PHPUnit integration (34 skipped
  BLOCKED), SYS-06 non-browser row, real payment provider excluded.

**Conditions for acceptance (Product Owner decisions):**

1. Accept WP10-2 execution and evidence as recorded, with D-01 recorded as a
   known fail-closed Medium defect.
2. Decide on a corrective side phase for WP10-2-D01 (required reason input for
   reject; remove/gate cancel on `ready_for_approval` or align the documented
   state machine; keep fail-closed behaviour).
3. Confirm intended admin lifecycle semantics for WP10-2-D02.
4. Confirm whether duplicate refund-event annotations (WP10-2-D03) should be
   deduplicated or kept as append-only history.
5. Confirm REP-10 definition (WP10-2-A01): accept the tested isolation
   surface, or name the intended Representative-facing workflow/endpoint.
6. Decide whether to authorize an isolated Dokan-absent environment and
   PHPUnit integration environment (DKN-02 and 34 skipped tests stay BLOCKED
   until then).

WP10-2 acceptance does not equal Phase 10 acceptance and does not authorize
WP10-3 or WP10-4.

---

## 13. Explicit exclusions and deferred work

- **Not in WP10-2:** any product code fix, including WP10-2-D01; Dokan,
  WooCommerce, payment or server configuration change; database or fixture
  behavior change in this reconciliation pass.
- **Not started:** WP10-3 and WP10-4; release-candidate preparation; any
  Phase 10 acceptance record for later work packages.
- **Blocked and deferred:** Dokan-absent fallback (spec 16, 4 pending);
  PHPUnit integration suite (34 skipped); real payment provider; real
  multi-process MySQL concurrency; real SMTP handshake and real calendar-time
  retention expiry.
- **Deferred business decisions:** OPEN items and TD-07b as listed in
  `SCOPE_ASSESSMENT.md` §3.2 and risk R-19; none added to scope.
- **Recorded defect candidates outside WP10-2:** C82-DEF-1 (R-12) and legacy
  undefined helper references (R-13) remain separate corrective-phase
  candidates unchanged.
- **Stop condition:** after delivery of this report and its reconciliation,
  STOP. Do not begin WP10-3 or WP10-4. Do not assume acceptance. Wait for
  explicit Product Owner review and authorization.
