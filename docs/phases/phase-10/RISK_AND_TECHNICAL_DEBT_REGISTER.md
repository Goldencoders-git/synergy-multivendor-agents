# Phase 10 — Risk and Technical Debt Register

> **Status:** updated 2026-12-25 for the Final Release Readiness workstream (see §6; R-12, R-13, R-16 and R-23/D-01 remediated; R-24/D-02 and R-26/D-03 implemented pending PO confirmation; new R-30/R-31; R-25/A01 open). Prior: planning record updated 2026-12-24 for WP10-4 — final RC evidence package and Go/No-Go review (COMPLETE; report `WP10-4-FINAL-GO-NO-GO-REPORT.md`; recommendation GO WITH EXPLICIT LIMITATIONS for a constrained release; see §5; Phase 10 not accepted; no further corrective phase started). Prior: 2026-12-24 corrective side phase after WP10-3 (WP10-3-D01 fixed, C01 corrected, E01 baseline recorded; COMPLETE; accepted by Product Owner). Earlier: 2026-12-23 WP10-3 results (new High defect WP10-3-D01); 2026-12-22 WP10-2 results and the
> completed 45-spec full regression run (193 tests, 189 passed, 0 failed,
> 4 pending BLOCKED, exit 0). WP10-1 and WP10-2 were executed under the
> Product Owner's Phase 10 authorization; WP10-2 is delivered for Product
> Owner review. WP10-3 was executed read-only on 2026-12-23 (COMPLETE with limitations; new High defect WP10-3-D01 recorded). WP10-3 corrective side phase executed 2026-12-23/24 (COMPLETE; see §4 and `CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md`; accepted by Product Owner). WP10-4 executed 2026-12-24 (COMPLETE; see §5); Phase 10 is not declared accepted.
> **Date:** 2026-12-24.
> **Basis:** evidence already recorded in the repository. This register does
> not claim any new defect without evidence. WP10-2 discovered WP10-2-D01
> (evidence: spec 41 browser probe and `WP10-2-EXECUTION-REPORT.md` §8), the
> WP10-2-D02 observation, the REP-10 ambiguity WP10-2-A01 and the WP10-2-D03
> audit-history observation.
> **Separation rule:** WP10-3 added R-27, R-28 and R-29. Known Phase 9 accepted limitations and pre-existing
> recorded items are kept separate from new defects. New defects, if found
> later, must be recorded with evidence and classified for the separate
> corrective side phase (acceptance record §4).

## 1. Register

Severity: **High**, **Medium**, **Low** (planning severity, not a product
severity claim). Categories use the required set: Critical
security/data-integrity/financial-safety; Major functional gap;
Test-coverage gap; Environment/infrastructure risk; Compatibility/integration
risk; Documentation/UX issue; Deferred enhancement.

| ID | Description | Evidence / source | Severity | Category | Impact | Proposed treatment | Blocks Phase 10? | PO approval required? |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| R-01 | Dokan-absent fallback is BLOCKED; spec 16 has 4 pending tests | Acceptance record §3.1; report §21.10; matrix DKN-02 | High | Test-coverage gap | Dokan-absent behavior is not proven in a browser; pending is never passing | Provide a separate isolated without-Dokan environment; execute spec 16 there (WP10-1/WP10-3); otherwise keep BLOCKED | No (planning can proceed; verification of this scenario is blocked) | Yes — environment decision |
| R-02 | WordPress daily auto-update window near 21:58 UTC can put the site in maintenance mode up to 10 minutes | Acceptance record §3.2; report §21.10 attempt-1 log | Medium | Environment/infrastructure risk | Full-suite run overlapping the window fails with HTTP 503 on unrelated specs | Schedule runs outside the window; document in run procedure (WP10-1); no configuration change without approval | No | Yes for any configuration change |
| R-03 | Verification fixture must be seeded before full E2E (spec 05 prerequisite) | Acceptance record §3.3; report §21.10; `tests/live/verification-fixture.php` | Medium | Environment/infrastructure risk | Spec 05 fails if fixture status is left `approved` | Include `verification-fixture.php seed` in the documented run procedure and pre-run checklist | No | No |
| R-04 | MyISAM site tables; prior MySQL OOM crash corrupted Action Scheduler tables | Acceptance record §3.4; report §21.3 item 9, §21.7 | High | Environment/infrastructure risk | Possible DB corruption, disk exhaustion, fatal errors, long page waits and maintenance mode | Backup before runs; monitor DB health; define repair procedure in WP10-1; configuration/storage change requires owner approval | No | Yes for any configuration/storage change |
| R-05 | Settlement reject/cancel UI branches are not browser-tested | Matrix ADM-24, X-07; report §21.7 | Medium | Test-coverage gap — **addressed by WP10-2** | Closed for draft cancel via UI and ready reject via documented API (spec 41, 4/4). Browser probe found WP10-2-D01 (R-23): the admin UI cannot reject/cancel a ready batch | Done in WP10-2; remaining product fix is R-23 for a corrective side phase | No | Yes for R-23 fix authorization |
| R-06 | WooCommerce refund/cancel and duplicate/idempotency browser branches are unit-only | Matrix CUS-04, SYS-08, X-08; report §21.7 | Medium | Test-coverage gap — **addressed by WP10-2** | Closed by spec 42 (3/3): refund, cancel, duplicate events, allocation/Journal integrity; test-only gateway, `refund_payment=false`, no real provider | Done in WP10-2 | No | No |
| R-07 | Marketer/Affiliate pending and terminated enrollment transitions are not browser-tested | Matrix ADM-16, X-05; report §21.7 | Low | Test-coverage gap — **addressed by WP10-2** | Closed by spec 43 (3/3) with isolated lifecycle fixture accounts; admin route observation recorded as R-24 | Done in WP10-2; resolve R-24 | No | Yes for R-24 decision |
| R-08 | REP-10 Representative own-settings cross-user isolation is unit-only | Matrix REP-10, §8 | Low | Test-coverage gap — **addressed by WP10-2; definition ambiguity open** | Closed on the nearest authorised surface by spec 44 (2/2); REP-10 definition ambiguity recorded as R-25 | Done in WP10-2; resolve R-25 | No | Yes for R-25 decision |
| R-23 | WP10-2-D01: settlement ready-batch reject/cancel admin UI cannot complete the documented reject/cancel workflow | WP10-2 spec 41 probe (4/4 pass asserting refusals); `WP10-2-EXECUTION-REPORT.md` §8 | Medium (functional gap; fail-closed, no money movement, no data corruption) | Major functional gap (corrective side phase) | `ConfirmDialog` collects no rejection reason while `runSettlementAction` posts `{}` -> server 422 `invalid_reason`; UI offers `cancel` on `ready_for_approval` while the server refuses 400 `terminal_state`. Batch stays ready, reservation intact, no approval/payment/Journal entry | Do not fix in WP10-2. Authorize a corrective side phase: add a required reason input to reject; remove or gate cancel on ready (or align the documented state machine). Keep fail-closed behavior | No | Yes |
| R-24 | WP10-2-D02: admin enrollment status route writes status directly for every OD-M2 status without the service transition map or profile history | WP10-2 spec 43; `AdminUserApi::update_enrollment_status`; OD-M2 | Medium (data/audit consistency question; PO decision) | Compatibility/integration risk / PO decision | Admin route accepts all four statuses from any state (including terminated -> active) and persists without appending history or service events; existing parent/level/history are preserved. OD-M2 says admin may change among all four, so this may be intended; service-level terminal semantics differ | PO decision on intended semantics; no change in WP10-2 | No | Yes |
| R-25 | WP10-2-A01: REP-10 definition is ambiguous and no Representative-facing own-settings endpoint exists | Matrix REP-10; WP10-2 spec 44; `WP10-2-EXECUTION-REPORT.md` §8 | Low (documentation/definition) | Documentation/UX issue / PO decision | The one-line REP-10 definition does not map to a Representative-facing endpoint. WP10-2 verified the nearest authorised surface (admin Representatives/settings/defaults refused 403; portal self-scoped; stored layers unchanged) | PO to confirm REP-10 is satisfied or name the intended endpoint/workflow | No | Yes |
| R-26 | WP10-2-D03: duplicate WooCommerce `woocommerce_order_refunded` delivery appends an extra append-only history annotation to the registered obligation | WP10-2 spec 42 duplicate-event assertion; `AttributionService::observeRefund` | Low (audit history noise; no financial effect) | Compatibility/integration risk | Duplicate event adds one history entry (`registered` -> `registered`, actor 0); allocation count, allocation amount, Journal registration/refund entry counts, financial sequence, status and order total stay unchanged | PO to decide if unauthenticated duplicate event annotations should be deduplicated; no change in WP10-2. Duplicate commission/allocation/Journal prevention itself passed | No | Yes (if a behavior change is wanted) |
| R-09 | No isolated WP+WooCommerce+Dokan environment; PHPUnit integration suite skips | PROJECT_STATUS deferred item 3; QA_EVIDENCE standing boundary §3; release-gates gate 8 | Medium | Environment/infrastructure risk | Integration/REST/AJAX security suite is BLOCKED (34 skips) | Provide isolated environment (WP10-1); otherwise report gate 8 BLOCKED with exact blocker | No | Yes — environment decision |
| R-10 | Real payment-provider execution is BLOCKED; only `TestPaymentAdapter` and test-only local Woo gateway exist | PROJECT_STATUS deferred item 2; QA_EVIDENCE register; matrix SYS-07 | High | Compatibility/integration risk | No production payment-provider integration has been proven; no real-money operation is authorized | Keep sandbox-only; Product Owner decision required before any provider work; do not authorize real payments in Phase 10 by assumption | No | Yes — provider/credential authorization |
| R-11 | Real multi-process MySQL concurrency verification is DEFERRED; simulator evidence only | PROJECT_STATUS deferred item 1; QA_EVIDENCE register | Medium | Environment/infrastructure risk | Lease/serialization behavior is proven only against the contract simulator | Keep visible; provision infrastructure only with separate authorization; do not present simulator evidence as real DB proof | No | Yes — infrastructure authorization |
| R-12 | C82-DEF-1 — `CommercialGateway::permittedSellerRoles()` calls `synergy_get_option()` with a wrong signature | DECISIONS.md "Recorded defects"; p82-scope-correction.md §6; p82-final-proposal.md G.1 | High | Major functional gap (potential financial/attribution impact) | In real WordPress the option group is read as an array, `permittedSellerRoles()` returns `[]`, and `vendorOwnsProduct()` returns `false` for every product. Unit stub masks it | Separate corrective side phase with explicit authorization; first assess attribution/commission impact; do not fix inside Phase 10; escalate to Product Owner for prompt review | No | Yes — corrective scope authorization |
| R-13 | Legacy undefined helper references in `src/RepresentativeRestController.php` | DECISIONS.md "Recorded defects"; p82-final-proposal.md §E.2; p8-d9 §6.7 | Medium | Major functional gap | Those handlers cannot execute successfully in a clean install of this plugin alone | Separate corrective side phase; keep out of Phase 10 unless authorized; do not silently fix | No | Yes — corrective scope authorization |
| R-14 | TD-07b commercial email-provider selection is deferred; `wp_mail` baseline in use | open-decisions.md §K; report §21.1; phase-09 DECISIONS | Low | Deferred enhancement | Email delivery depends on the site `wp_mail` configuration; no provider integration exists | Keep baseline; owner decision required to select a provider | No | Yes |
| R-15 | Real SMTP handshake and real calendar-time retention expiry were not executed | Phase 9 LIVE_VERIFICATION_REPORT §17.6 | Low | Test-coverage gap | Mail was intercepted by design; retention used an injected clock | Accept as recorded limitation; add verification only if an approved environment/provider exists | No | No (unless provider selected) |
| R-16 | Plugin-wide HPOS compatibility declaration is absent | open-decisions P86-R10; matrix P86-R10 | Medium | Compatibility/integration risk | Portal reads are HPOS-safe via CRUD; legacy code outside `src/Portal` was not audited | Keep visible; consider a compatibility audit as a separate authorized item; no declaration without evidence | No | Yes if added to scope |
| R-17 | Live P7 durable financial journal schema state | Matrix P83-R1, P86-R4; report §21.3 item 5 | Medium | Environment/infrastructure risk | Register records the durable journal as an environment blocker; report §21.3 records the schema installer and settlement E2E with Journal postings. Live provisioning was not re-verified in this planning mission | Verify live schema and durable financial reads in WP10-1 (read-only check); do not modify schema without authorization | No | Yes for any schema change |
| R-18 | Missing discrete owner-acceptance records for Phases 1–6 and P7.1–P7.3 | ROADMAP historical gaps; DECISIONS historical recovery queue | Low | Documentation/UX issue | Historical acceptance provenance is incomplete | Report explicitly; recover and link only if authoritative records exist; never reconstruct by guessing | No | Yes only if owner confirms records |
| R-19 | Open business decisions remain open (OPEN-01…08, OPEN-14, OPEN-16, OPEN-17…21, OPEN-23, OPEN-24; 8.2 A10/A11; T4/T5 status; §7-T4/T5) | open-decisions.md §A–§K | Medium | Deferred enhancement | Related features are not implementation-ready and must not be treated as approved | Keep open; do not add to Phase 10 without explicit Product Owner decision | No | Yes — decision required |
| R-20 | Representative onboarding has no resend-invitation UI button | Matrix X-04, §21.7 | Low | Documentation/UX issue | Creation sends the standard WordPress new-user notification; resend is not exposed in the UI | Record as limitation; add only if Product Owner approves it as scope | No | Yes if added to scope |
| R-21 | Legacy Representative dashboard remains registered | P8-D5; open-decisions OPEN-16 | Low | Deferred enhancement | Legacy coexistence continues until parity is demonstrated and retirement approved | Keep legacy unchanged; no removal in Phase 10 | No | Yes for any retirement decision |
| R-22 | Legacy withdrawal retirement already completed (historical context) | DECISIONS PO 2026-12-17; matrix REP-06 | Low | Documentation/UX issue | Earlier defect is closed by retirement; legacy withdraw pages 302 to the portal withdrawals section | Preserve as closed; no action | No | No |
| R-27 | WP10-3-D01: both product-write REST endpoints fatal after saving the product (`/synergy/v1/updateproduct`, `/synergy/v1/updateproductbybot`); **fixed in corrective side phase 2026-12-23/24** | WP10-3 debug-log extraction (`22-Dec-2026 22:40:13` and `22:40:24 UTC`); reflection reproduction; corrective `prefix-reproduction.log`, `postfix-verification.log`; `CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md` §4–§5, §12 | High (functional gap; committed write with fatal response; no Journal/payment impact) — **RESOLVED corrective phase** | Major functional gap (corrective side phase) | `build_response(): stdClass` resolved to `SMA\Management\stdClass`; both endpoints saved then threw TypeError. Measured pre-fix response: HTTP 200 with fatal HTML body (WP10-3 wording said HTTP 500; corrected in corrective report). Also fixed directly related `get_items(): WP_REST_Response` returning `WP_Error` fatal on invalid input. After fix both endpoints return HTTP 200 `{"success":true}` with persisted state; invalid 400/404; guest 401; subscriber 403; no false success. Endpoints capability-gated; no authorization bypass; no financial entry | Fixed with `use stdClass;` and removal of `get_items()` return type in both classes (PHP 7.4 compatible); verification in `postfix-verification.log`, Spec 02 9/9, Specs 03/08 5/5, unit/static gates both runtimes. PO review of completion classification still required | No — fixed; RC READY WITH EXPLICIT LIMITATIONS for WP10-4 review | Yes — PO review/acceptance |
| R-28 | WP10-3-C01: browser tests for product writes assert only the request URL; no response status or persisted state — **corrected in corrective side phase 2026-12-23/24** | WP10-3 evidence review of `02-manager-flows.spec.cy.js`, `08-products-search-param.spec.cy.js`; corrective `cypress-02-corrected.log`, `cypress-03-08-dependent.log`; `CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md` §6 | Medium (Test-coverage gap) — **RESOLVED corrective phase** | Test-coverage gap | A 45-spec pass did not detect the fatal product-write response. Spec 02 now has 6 product-write tests using fixture `tests/live/product-write-fixture.php`: method/URL/params, HTTP status, JSON body, persisted state, forced-500 error no-false-success, guest 401 / subscriber 403 refusal, invalid 400/404 without persistence. Existing manager tests unchanged; fixture cleanup verified. Spec 02 9/9, Specs 03/08 5/5 pass | Done in corrective side phase. Optional residual: PHP unit coverage of `build_response()`/`get_items()` success paths not added (outside authorized scope); no assertion weakened | No — corrected; residual optional | Yes — PO review |
| R-29 | WP10-3-E01: runtime version drift since WP10-1 inventory (WordPress 7.2 / DB revision 64486 and Dokan 5.3.11; WP10-1 recorded 7.1.5 / 61833 and Dokan 4.2.4) — **investigated/recorded in corrective side phase 2026-12-23/24** | `e01-runtime-baseline.txt`, `e01-tooling-versions.txt`, `e01-timeline-compatibility.txt`, `e01-dokan-probe.txt`; WP10-1 inventory; WP10-2 log; `CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md` §7 | Medium (Compatibility/integration risk) — **baseline recorded; historical uncertainty remains explicit** | Compatibility/integration risk | Current baseline: WP 7.2 / DB 64486; PHP 8.2.27 CLI+web (7.4.33 available); WC 10.4.5; Dokan Lite 5.3.11; MySQL 9.1.0; HPOS enabled/created, sync off; Node 26.13.1, npm 12.2.2, Cypress 15.17.0, PHPUnit 9.6.38. Timeline: WP core ctime 2026-12-22 17:13 UTC and Dokan files 17:33 UTC, both before WP10-2 start 22:37:23 UTC; no WP core/Dokan file newer than run start. Supports WP10-2 applicability to current runtime, but WP10-2 did not log versions (timestamp evidence only). Dokan probe available/operational; Dokan adapter 5/5; admin REST 20/20; headers compatible (Dokan Lite requires WC 8.5.0+, tested to 11.0.1; our plugin WP 5.2+/PHP 7.4+). Dokan-origin Follow Store notice observed (O-03); HPOS declaration absent (R-16 stays open) | Baseline recorded; pin/record runtime versions in any WP10-4 run; Dokan-absent spec 16 and PHPUnit integration remain BLOCKED; no configuration change made | No (baseline limitation; explicit in RC assessment) | Yes — PO review |

## 2. Risk summary

- **Highest-priority owner review:** R-27 (WP10-3-D01, High RC defect), R-12 (C82-DEF-1, potential
  attribution/commission impact) and R-04 (environment corruption risk).
- **Verification-blocking (not planning-blocking):** R-01 (Dokan absent), R-09
  (integration environment), R-10 (real provider), R-11 (multi-process MySQL).
- **Coverage gaps targeted by WP10-2:** R-05, R-06, R-07, R-08 — addressed
  (specs 41–44; see `WP10-2-EXECUTION-REPORT.md`).
- **New findings from WP10-3 — corrective side phase update (2026-12-24):** R-27 fixed (both product-write endpoints now return 200 JSON with persisted state; directly related `get_items()` return-type fatal also fixed); R-28 corrected (Spec 02 product-write tests assert status, body, persisted state, error handling and refusals; 9/9 pass; dependent Specs 03/08 5/5); R-29 baseline recorded and timeline documented (WP 7.2 core 17:13 UTC and Dokan 5.3.11 17:33 UTC on 2026-12-22 before WP10-2 start 22:37:23 UTC; historical versions not logged). Corrective phase: COMPLETE; RC: READY WITH EXPLICIT LIMITATIONS for WP10-4 review; WP10-4 NOT started; PO review required. New low observations: O-03 Dokan Follow Store notice; O-04 fatal HTML displayed with HTTP 200 in this debug environment; D-08 state-changing GET remains documented only.
- **New findings from WP10-2:** R-23 (WP10-2-D01, settlement ready-batch
  reject/cancel UI defect, fail-closed; corrective side phase candidate),
  R-24 (WP10-2-D02, admin status route semantics observation), R-25
  (WP10-2-A01, REP-10 definition ambiguity), R-26 (WP10-2-D03, duplicate
  refund-event history annotation observation; audit history only, no
  financial effect). All await Product Owner action; none was silently closed
  or fixed in WP10-2.
- **Process risks addressed by WP10-1:** R-02, R-03, R-17.
- **Open decisions not to be silently converted:** R-19 (and related R-21).

## 3. Boundary statement

No item in this register authorizes implementation, configuration change,
schema change or dependent upgrades. No new defect is claimed beyond the
evidence cited. Known Phase 9 limitations remain recorded in the acceptance
record and coverage matrix.

## 4. Corrective side phase update — WP10-3 findings (2026-12-24)

Under the separate Product Owner authorization, the corrective side phase
fixed WP10-3-D01, corrected WP10-3-C01 and completed the WP10-3-E01 baseline
and compatibility investigation. Evidence:
`docs/reports/evidence/wp10-3-corrective-2026-12-23/`; report:
`docs/phases/phase-10/CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md`.

- **R-27 (D01) — fixed:** added `use stdClass;` and removed the conflicting
  `: WP_REST_Response` return type on `get_items()` in
  `UpdateProductApi` and `UpdateProductByBotApi`. Verified with real HTTP
  calls (200 `{"success":true}`, persisted state; invalid 400/404; guest 401;
  subscriber 403; no state change on refusal), reflection on PHP 8.2.27 and
  7.4.33, Spec 02 (9/9), dependent Specs 03/08 (5/5), unit/static gates on
  both runtimes.
- **Correction to WP10-3 wording:** the measured pre-fix response was HTTP
  200 with a fatal HTML body, not HTTP 500. The write persisted. WP10-3 report
  and evidence files are preserved unchanged.
- **R-28 (C01) — corrected:** Spec 02 now covers response, persistence,
  forced server errors, unauthorized refusal and invalid input without
  persistence, using fixture `tests/live/product-write-fixture.php`; cleanup
  verified. No assertion weakened; existing manager tests unchanged.
- **R-29 (E01) — baseline recorded:** current runtime versions, timeline
  timestamps, compatibility headers/declarations, Dokan read-only probe and
  targeted compatibility runners captured. Historical version uncertainty is
  explicit (WP10-2 did not log runtime versions). No environment change made.
- **New observations:** O-03 Dokan Follow Store module admin notice observed
  (Dokan-origin; only Dokan Lite 5.3.11 installed; no change made); O-04
  PHP fatal HTML displayed with HTTP 200 under the current debug environment;
  O-05 unrelated WooCommerce admin-ajax timeout fatal observed at
  24-Dec-2026 11:36:25 UTC in `class-wc-brands-brand-settings-manager.php:69`
  (outside corrective tests and this plugin's code; site health home=200,
  REST=200 afterward; recorded only); D-08 state-changing GET design remains
  documented only.
- **Unchanged carried items:** WP10-2-D01 (Medium, fail-closed), WP10-2-D02,
  WP10-2-D03, WP10-2-A01, R-12, R-13, R-16, R-19, Dokan-absent spec 16
  (BLOCKED, 4 pending), PHPUnit integration (BLOCKED, 34 skipped), real
  payment provider (out of scope), O-01, O-02.
- **Classification:** corrective phase **COMPLETE**; RC **READY WITH
  EXPLICIT LIMITATIONS** for WP10-4 review. No Phase 10 go/no-go decision;
  WP10-4 not started.

## 5. WP10-4 final RC review update (2026-12-24)

WP10-4 verified the exact final candidate, evidence integrity, current
runtime baseline and safe gates, and delivered the final recommendation.
Report: `docs/phases/phase-10/WP10-4-FINAL-GO-NO-GO-REPORT.md`; evidence:
`docs/reports/evidence/wp10-4-2026-12-24/`. PO acceptance of WP10-3
completion and the corrective side phase is recorded; historical reports and
evidence are preserved unchanged. No new defect was found in WP10-4.

- **Overall recommendation:** **GO WITH EXPLICIT LIMITATIONS** for a
  constrained release (no real payment processing), subject to explicit PO
  acceptance and the conditions in report §15–§17. Not an unconditional GO;
  no critical security/data-corruption/financial-safety defect was found.
- **Final candidate:** 402/402 source manifest OK; WP10-3 402-file manifest
  400/402 OK with only the two D01 endpoint files changed; build/artifact
  hashes 12/12 OK; corrective changed files 4/4 OK; plugin header 1.0.1
  (package.json 1.0.0, O-02 unchanged). Evidence: WP10-3 17/17, corrective
  24/24, WP10-2 16/16; Phase 9 evidence logs untouched.
- **Runtime baseline (2026-12-24T15:32Z):** WP 7.2/64486, WC 10.4.5, Dokan
  Lite 5.3.11, MySQL 9.1.0, PHP 8.2.27 web+CLI and 7.4.33, HPOS
  enabled/created/sync no, Node 26.13.1, npm 12.2.2, Cypress 15.17.0,
  PHPUnit 9.6.38; home/REST 200; maintenance absent; disk 21 GB free.
- **WP10-4 gates:** lint both runtimes clean; all 46 unit runners exit 0;
  static harness 745 both runtimes; PHPUnit unit 18/18; integration default
  34 skipped (BLOCKED); read-only journal 122 entries/244 lines balanced
  3050.000000/3050.000000, 0 defects, sequence 122; probed tables OK; 7
  unauthenticated REST probes typed 401; cleanup verified; debug-log bounded
  read shows no new fatal (unrelated `synergy-order-rules` warnings at
  15:37:45 UTC, observation O-06).
- **Reuse limitation:** no full final-candidate 45-spec rerun (delta is the
  two fixed endpoint files; Spec 02 changed from 5 to 9 tests; recorded
  `sma_e2e_admin` credential unavailable; temporary fixture admin lacks Dokan
  metadata for Spec 15). Final-candidate corrective evidence is hash-identical
  (Spec 02 9/9, Specs 03/08 5/5, live curl). WP10-2 full-run evidence remains
  applicable under E01 with explicit timestamp-only uncertainty.
- **Release classification of open items:** R-12/C82-DEF-1 (High; potential
  attribution/commission ownership impact) is a release condition for any
  real-money production release; WP10-2-D01 (Medium, fail-closed) should be
  corrected or explicitly accepted; WP10-2-D02/D03/A01 remain PO decisions;
  R-13, R-16, R-19, D-08 remain recorded limitations; R-01/DKN-02 (Spec 16
  4 pending) and R-09 (PHPUnit integration 34 skipped) remain BLOCKED;
  R-10 real provider out of scope; R-11 concurrency deferred; O-03/O-04/O-05
  and O-01/O-02 remain low observations. No item was silently closed.
- **New observation O-06 (Low, environment, unrelated):** bounded tail of
  `wp-content/debug.log` at 2026-12-24T15:37:47Z shows PHP warnings from the
  unrelated `synergy-order-rules` plugin (`SORCart.php` lines 421/424–426)
  triggered by the WP10-4 health request at 15:37:45 UTC; no fatal, site
  home=200/REST=200. Recorded only; no change made.
- **Boundary:** WP10-4 made no application, test, fixture-code, database
  schema, configuration, Dokan, payment, PowerShell-helper or Git
  state-changing change; no release deployment or publication; Phase 10 not
  declared accepted. WP10-4 stops here.

## 6. Final Release Readiness workstream update (2026-12-25)

Report: `docs/phases/final-release-readiness/FINAL-RELEASE-READINESS-EXECUTION-REPORT.md`;
evidence: `docs/reports/evidence/final-release-readiness-2026-12-24/`.
This section changes no earlier register row and claims no defect beyond its
evidence. No critical security, authorization, cross-entity leakage, data
corruption or financial-safety defect was found in this workstream.

- **R-12 / C82-DEF-1 — remediated:** production `CommercialGateway.php` was
  already 3-argument-correct; the unit stub, fixtures and regression tests were
  fixed. All 47 PHP unit runners pass.
- **R-13 — remediated:** deleted the dead, broken, unloaded
  `src/RepresentativeRestController.php`. Static harness 745 passes on both
  PHP runtimes.
- **R-16 — remediated:** replaced HPOS-unsafe `get_posts(shop_order)` reads
  with `wc_get_orders`; added the HPOS declaration in the main plugin file.
- **R-23 / WP10-2-D01 — remediated (D-01):** removed `cancel` from
  `ALLOWED_ACTIONS.ready_for_approval`; reject requires a reason and sends
  `{reason}`; confirm is disabled without a reason; i18n updated. Spec 41
  passed 4/4 on attempt 3. Attempts 1–2 failed because of a test-call bug
  (`verifyBatch(created)` ran before `created` was assigned), fixed without
  changing assertions; the product behavior was correct.
- **R-24 / WP10-2-D02 — implemented (D-02), PO confirmation requested:**
  `adminChangeEnrollmentStatus` added to both enrollment services; admin may
  move among all 4 statuses (OD-M2); history appended on real change only;
  same-status is a no-op; admin route delegates to the service; audit only on
  change. Spec 43 passed 3/3.
- **R-26 / WP10-2-D03 — implemented (D-03), PO confirmation requested:**
  `appendCommissionHistory` accepts an optional `$refundId`; replay of the same
  refund id/status skips the append; distinct refund ids append. Spec 42
  passed 3/3.
- **D-08 — remediated:** legacy GET routes kept; POST added to both product
  endpoints; frontend uses POST JSON; component and E2E tests updated.
  Spec 02 10/10; component API tests 21/21.
- **R-25 / WP10-2-A01 — open:** REP-10 definition question is with the Product
  Owner (§14 of the report). No new endpoint was built.
- **New R-30 (Low, documentation/UX / compatibility):** the payment gateway
  settings layer exists with a provider-neutral admin UI and filters, but the
  only adapter is the network-free `test_adapter`; no real provider is
  selected or connected (`real_gateway_connected=false`). R-10 remains open
  and real gateway testing is Product Owner personal action.
- **New R-31 (Low, documentation/UX):** the new payment gateway card in the
  admin Settings page was not viewed in a browser during this workstream. Spec
  24 checks the settings response contract through the fixture mock; that is
  not a visual check.
- **Test-side observations (not product defects, fixed in the tests):** (O-07)
  three component tests in `smaAdminApi-jest` still asserted the old GET product
  contract; updated to the D-08 POST JSON contract and one disable-flag test
  added (21/21 pass). (O-08) one `commission-settings-jest` test was timing
  sensitive (initial GET count was 2, not 1); changed to compare before/after
  counts; final component run 38 specs, 257/257 pass, exit 0.
- **Evidence observations:** financial journal now 133 entries / 266 lines,
  balanced 3325.000000/3325.000000, 0 defects, 0 non-posted entries,
  sequence 133 (grew from 122 at WP10-4 because fixture-backed E2E runs posted
  entries; append-only). Sequence table has an unused row `scope_key = x`,
  `last_sequence = 0`; recorded only. Temporary admin ID 479 deleted; fixture
  resets exit 0; home/REST 200; no maintenance file; bounded debug-log extract
  shows no fatal line.
- **Still BLOCKED/DEFERRED (not passed):** Dokan-absent Spec 16 (4 pending),
  PHPUnit integration (34 skipped), real provider, multi-process MySQL
  concurrency, real SMTP/retention, verified DB backup/restore. No full
  45-spec E2E rerun and no package manifest re-verification in this workstream.
- **Boundary:** no WP/WC/Dokan/PHP/MySQL/server configuration change, no
  dependency install/provisioning, no new database/clone/Docker, no Dokan
  activation change, no real financial transaction, no PowerShell-helper
  change, no Git state-changing command, no rewrite of accepted records.
- **Classification:** workstream PARTIALLY COMPLETE; release readiness
  **READY FOR PRODUCT OWNER MANUAL GATEWAY TESTING**; not a release approval.
