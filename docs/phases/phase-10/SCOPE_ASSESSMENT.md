# Phase 10 — Scope Assessment

> **Status:** updated 2026-12-25 for the Final Release Readiness workstream (see §6). Prior: assessment updated 2026-12-24 for WP10-4 — final RC evidence
package and Go/No-Go review (COMPLETE; recommendation GO WITH EXPLICIT
LIMITATIONS for a constrained release; see §5). WP10-1, WP10-2, WP10-3, the
WP10-3 corrective side phase and WP10-4 were executed under the Product
Owner's Phase 10 authorization. Accepted historical records are preserved.
No further Phase 10 step is authorized by this document alone; Phase 10 is
not declared accepted.
> **Date:** 2026-12-24.
> **Rule:** proposal documents authorize nothing
> ([GOVERNANCE.md](../../governance/GOVERNANCE.md) §1.2).
> **Precondition:** Phase 9 was accepted and closed on 2026-12-22
> ([ACCEPTANCE_RECORD.md](../phase-09/ACCEPTANCE_RECORD.md)).

## 1. Conclusion

**No approved Phase 10 scope exists.** The canonical roadmap states:

- Phase 10 is **Integration, QA & Release Candidate** — `not-started`.
- "No scope authorized. Final-integration and release-candidate work happens
  only here." ([ROADMAP.md](../../ROADMAP.md), "Phase 10 — Integration, QA &
  Release Candidate").

No document in the repository assigns approved requirements, deliverables or
acceptance criteria to Phase 10. Therefore this assessment does **not** invent
a scope. It classifies the documented open items and proposes a recommended
scope for Product Owner approval.

## 2. Sources inspected

- [ROADMAP.md](../../ROADMAP.md) — phase structure, Phase 9 status, Phase 10
  section, historical gaps.
- [PROJECT_STATUS.md](../../PROJECT_STATUS.md) — open issues, deferred
  limitations and blockers.
- [GOVERNANCE.md](../../governance/GOVERNANCE.md) — phase, decision, evidence
  and architecture gates.
- [open-decisions.md](../../decisions/open-decisions.md) — living open
  decisions register (OPEN-01…OPEN-24, P83–P86 items, §K Phase 9 items).
- [DECISIONS.md](../../decisions/DECISIONS.md) — approved decisions and
  recorded defects.
- [QA_EVIDENCE.md](../../testing/QA_EVIDENCE.md) — standing evidence
  boundaries and blocked/deferred register.
- [release-gates.md](../../testing/release-gates.md) — mandatory and
  conditional release gates.
- [ACCEPTANCE_RECORD.md](../phase-09/ACCEPTANCE_RECORD.md) — Phase 9
  acceptance, verified results and qualifications.
- [comprehensive-product-audit-and-e2e-coverage-report.md](../../reports/comprehensive-product-audit-and-e2e-coverage-report.md)
  §21.7 (remaining gaps), §21.10 (final verification).
- [role-based-e2e-coverage-matrix.md](../../reports/role-based-e2e-coverage-matrix.md)
  §1, §5, §6, §8, §10 — coverage totals, PARTIAL/BLOCKED rows, run record.
- [feature-to-test-evidence-traceability.md](../../reports/feature-to-test-evidence-traceability.md).
- [p9-scope-reconciliation.md](../../decisions/p9-scope-reconciliation.md) §13.
- [PRODUCT_SPECIFICATION.md](../phase-09/PRODUCT_SPECIFICATION.md) §4.2
  (Phase 10 out of Phase 9 scope).
- [LIVE_VERIFICATION_REPORT.md](../phase-09/LIVE_VERIFICATION_REPORT.md).
- [IMPLEMENTATION_REPORT.md](../phase-09/IMPLEMENTATION_REPORT.md) §15–17.
- [product-owner-decision-record-2026-12-14.md](../../reports/product-owner-decision-record-2026-12-14.md).

## 3. Classification of documented items

Classification keys: **approved Phase 10 scope**; **deferred requirement**;
**test-coverage improvement**; **environment limitation**; **separate
corrective-phase candidate**; **Product Owner decision required**.

### 3.1 Approved Phase 10 scope

| Item | Source | Finding |
| --- | --- | --- |
| Phase 10 requirements, deliverables, acceptance criteria | ROADMAP.md "Phase 10"; GOVERNANCE §1.1–1.2 | **None exist.** No approved Phase 10 scope was located. |

### 3.2 Deferred requirements (not automatically Phase 10)

| Item | Source | Classification | Note |
| --- | --- | --- | --- |
| OPEN-01…OPEN-05 — Representative/Marketer levels, evaluation formulas, inactivity thresholds, Rep–Principal termination/settlement | open-decisions.md §A | PO decision required; deferred requirement | Business criteria are not decided. Not implementation-ready. |
| OPEN-06…OPEN-08 — bonus oversight/payment-stop, non-cash bonus delivery, task workflow | open-decisions.md §B | PO decision required; deferred requirement | BIZ-D025/D026 accepted rules; mechanics open. |
| OPEN-10 remainder — general delegation, emergency access, onward re-delegation | open-decisions.md §C | PO decision required | Explicitly not approved beyond Phase 8.2 association/claim/selection (P-04/P-07/P-08). |
| OPEN-14 — `synergyAgent` final disposition | open-decisions.md §D | PO decision required | No approval granted. |
| OPEN-16 — legacy dashboard coexistence and retirement criteria | open-decisions.md §D; P8-D5 | Deferred requirement / PO decision | Legacy remains until parity plus separate owner approval. |
| OPEN-17, OPEN-18, OPEN-24 — Product Reference severity rules, schema, matching evidence | open-decisions.md §E | PO decision required; deferred requirement | BIZ-D017/D027 accepted governance; policy open. |
| OPEN-19, OPEN-20 — 8.2 scope/acceptance; additional portal capability | open-decisions.md §F | PO decision required | Not reopened by later milestones. |
| OPEN-21, OPEN-23 — Marketer exit/termination procedure; activity vocabulary and correction versions | open-decisions.md §G | PO decision required | BIZ-D022/D025 accepted rules; mechanics open. |
| 8.2 A10 correction workflow + delegation/emergency access; 8.2 A11 customer self-service | open-decisions.md P86-R2/R3 | PO decision required | Unchanged, not decided. |
| §7-T4 client attribution status presentation; §7-T5 notification source contract | open-decisions.md §H, §I, §K; p84-t4, p85-t5 | PO decision required | Phase 8.4 delivered factual status; Phase 9 implemented durable notifications under P9-PO decisions, but T5/Phase 4.7 obligation is still listed open in the register. Needs owner confirmation of status; not assumed closed. |
| TD-07b — commercial email-provider selection | open-decisions.md §K; report §21.1 | Deferred requirement / PO decision | `wp_mail` baseline remains; no provider selected. |

### 3.3 Test-coverage improvements (documented gaps)

| Item | Source | Classification | Note |
| --- | --- | --- | --- |
| Settlement reject/cancel UI branches not browser-tested | Matrix ADM-24, X-07; report §21.7 | Test-coverage improvement — **addressed by WP10-2** | Specs 41 (draft cancel via UI; ready reject via documented API; refusals; immutability; no payment) pass. The browser probe found WP10-2-D01: the admin UI cannot reject (no reason input -> 422 `invalid_reason`) or cancel (server 400 `terminal_state`) a ready batch; fail-closed, recorded for a corrective side phase (matrix ADM-37). Service rules unit-tested; no product fix in WP10-2. |
| WooCommerce refund/cancel and duplicate/idempotency browser branches | Matrix CUS-04, SYS-08, X-08; report §21.7 | Test-coverage improvement — **addressed by WP10-2** | Spec 42 passes: duplicate completion/update events add nothing; real `wc_create_refund` under Administrator keeps the obligation registered with one posted allocation and one refund Journal entry; duplicate refund event changes no financial state and adds one append-only history annotation (WP10-2-D03 observation, audit history only); cancel with obligation fails closed; cancel without obligation voids attribution. Test-only gateway, `refund_payment=false`, no real provider. |
| Marketer/Affiliate pending and terminated enrollment transitions | Matrix ADM-16, X-05; report §21.7 | Test-coverage improvement — **addressed by WP10-2** | Spec 43 passes with isolated fixture accounts (pending/active/suspended/terminated via admin UI, portal access follows, persistence after reload/reauthentication, profile/history preserved, self-service access-mode unchanged, invalid/unauthorized refused). WP10-2-D02 observation: the admin status route writes status directly without the service transition map/history; PO decision requested. |
| REP-10 Representative own-settings cross-user browser isolation | Matrix REP-10 | Test-coverage improvement — **addressed by WP10-2, definition ambiguity open** | Spec 44 passes: Representative refused (403) on admin Representatives/settings/defaults routes with no layer leak; stored layers/records unchanged; portal data self-scoped under foreign-id queries; guest 401. WP10-2-A01: REP-10 has a one-line definition and no Representative-facing own-settings endpoint exists; PO decision requested. |
| SYS-06 component suite is not a browser row | Matrix SYS-06 | Test-coverage improvement (documentation clarity) | Component evidence exists (38 specs, 256/256); matrix defines browser row rules. |
| Real SMTP handshake; real calendar-time retention expiry | Phase 9 LIVE_VERIFICATION_REPORT §17.6 | Test-coverage improvement / environment limitation | Mail intercepted by design; injected clock used. |
| PHPUnit integration suite execution | QA_EVIDENCE standing boundaries §3; release-gates gate 8 | Environment limitation | Integration tests skip (34 skips) until an isolated WP+WooCommerce+Dokan environment exists. |
| Full-suite repeatability procedure | Report §21.10 | Test-coverage improvement (process) | Seed verification fixture; avoid 21:58 UTC auto-update window; reset settlement/woo fixtures before and after. |
| WooCommerce integration tests in an isolated environment | release-gates gate 8; matrix SYS-08 | Test-coverage improvement / environment limitation | Current browser spec uses the test-only local gateway; integration suite blocked. |

### 3.4 Accepted limitations and environment risks

| Item | Source | Classification | Note |
| --- | --- | --- | --- |
| Dokan-absent fallback BLOCKED (spec 16, 4 pending) | Acceptance record §3.1; report §21.10; matrix DKN-02 | Environment limitation | Needs a separate isolated without-Dokan environment or PO decision. Pending never counts as passing. |
| WordPress daily auto-update maintenance window (~21:58 UTC) | Acceptance record §3.2; report §21.10 | Environment limitation | Up to 10 minutes of 503 Maintenance on unrelated specs. No configuration change authorized. |
| Verification fixture must be seeded before full E2E | Acceptance record §3.3; report §21.10 | Environment limitation / test prerequisite | Existing `tests/live/verification-fixture.php seed`. |
| MyISAM tables; prior MySQL OOM and Action Scheduler corruption | Acceptance record §3.4; report §21.7, §21.3 | Environment limitation | Recurrence risk; environment repair/backup procedure needed. |
| Real multi-process MySQL concurrency verification | PROJECT_STATUS deferred item 1; QA_EVIDENCE register | Environment limitation / deferred | Simulator evidence only; needs separately authorized provisioned infrastructure. |
| Real payment-provider execution | PROJECT_STATUS deferred item 2; QA_EVIDENCE register | Environment limitation / PO decision | `TestPaymentAdapter` and test-only local Woo gateway only; no real-money authorization. |
| No isolated WordPress test environment; PHPUnit integration skipped; Cypress E2E self-skips without base URL | PROJECT_STATUS deferred item 3 | Environment limitation | E2E now runs on the local site via `SMA_E2E_BASE_URL`; isolated environment still absent for integration suite. |
| Missing Phase 1–6 and P7.1–P7.3 discrete owner-acceptance records | ROADMAP historical gaps; DECISIONS historical recovery queue | Documentation/UX issue (historical gap) | Reported, not reconstructed by guessing. |
| Live P7 durable financial journal schema | Matrix P83-R1/P86-R4; report §21.3 item 5 | Environment limitation | Original blocker recorded. Report §21.3 records the durable schema installer and settlement E2E with Journal postings; live provisioning state was not re-verified in this planning mission. |
| Plugin-wide HPOS compatibility declaration absent | open-decisions P86-R10 | Compatibility/integration risk | Portal reads are HPOS-safe via CRUD; legacy-wide audit not performed; no declaration added. |
| Runtime version drift since WP10-1 inventory: WordPress 7.2 (DB revision 64486), Dokan 5.3.11; WooCommerce 10.4.5 unchanged; candidate source unchanged — **reassessed in corrective side phase 2026-12-23/24** | WP10-3 `wp-cli-versions-health.txt`, `wp-cli-readonly-probe.txt`; WP10-1 inventory (7.1.5 / 61833 / Dokan 4.2.4); corrective `e01-runtime-baseline.txt`, `e01-tooling-versions.txt`, `e01-timeline-compatibility.txt`, `e01-dokan-probe.txt`; `CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md` §7 | Environment limitation / compatibility risk — **baseline recorded; uncertainty explicit** | Current baseline: WP 7.2 / DB 64486; PHP 8.2.27 CLI+web (7.4.33 available); WC 10.4.5; Dokan Lite 5.3.11; MySQL 9.1.0; HPOS enabled/created, sync off; Node 26.13.1, npm 12.2.2, Cypress 15.17.0, PHPUnit 9.6.38. Timeline: WP core ctime 2026-12-22 17:13 UTC and Dokan files 17:33 UTC, both before WP10-2 start 22:37:23 UTC; no WP core/Dokan file newer than run start. Timeline supports applicability of WP10-2 evidence to current runtime, but WP10-2 did not log versions (not conclusive). Dokan probe available/operational; adapter 5/5; admin REST 20/20; headers compatible. Dokan-origin Follow Store notice observed (O-03); HPOS declaration absent (R-16 open) | Baseline recorded; pin/record runtime versions in WP10-4 runs; Dokan-absent spec 16 and PHPUnit integration remain BLOCKED; no configuration change made |

### 3.5 Separate corrective-phase candidates (recorded defects, NOT fixed)

| Item | Source | Classification | Note |
| --- | --- | --- | --- |
| C82-DEF-1 — `synergy_get_option()` signature mismatch in `CommercialGateway::permittedSellerRoles()` | DECISIONS.md "Recorded defects"; p82-scope-correction.md §6; matrix G.1 | Separate corrective-phase candidate | Verified file-cited. `permittedSellerRoles()` returns `[]` in production, so `vendorOwnsProduct()` returns `false` for every product. Requires separate scope authorization. Financial/attribution impact must be assessed in the corrective mission. |
| Legacy undefined helper references in `src/RepresentativeRestController.php` (`synergy_get_current_user_id()`, `synergya_admin_menu_capability()`, `synergy()`) | DECISIONS.md "Recorded defects"; p82-final-proposal.md §E.2; p8-d9 §6.7 | Separate corrective-phase candidate | Handlers cannot execute successfully in a clean install. Recorded, not fixed; separate authorization required. |
| WP10-2-D01 — Settlement ready-batch reject/cancel admin UI | WP10-2 spec 41 probe; see [WP10-2-EXECUTION-REPORT.md](./WP10-2-EXECUTION-REPORT.md) §8 | Separate corrective-phase candidate (Medium; fail-closed, no money movement) | UI offers Reject and Cancel batch on `ready_for_approval`; reject dialog collects no reason and posts `{}` (server 422 `invalid_reason`); cancel is refused by the server (400 `terminal_state`). Batch stays ready, reservation intact, no approval/payment/Journal entry. No product change in WP10-2. |
| WP10-3-D01 — Product-write REST endpoints fatal after save (High) — **fixed in corrective side phase 2026-12-23/24** | WP10-3 verification; [WP10-3-EXECUTION-REPORT.md](./WP10-3-EXECUTION-REPORT.md) §8; [CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md](./CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md) §4–§5 | Corrective side phase completed (High defect fixed; no financial movement) | `use stdClass;` added in both endpoint classes; directly related `get_items(): WP_REST_Response` returning `WP_Error` fatal also fixed (return type removed; docblock already `WP_REST_Response|WP_Error`; PHP 7.4 compatible). Both endpoints now return HTTP 200 `{"success":true}` with persisted state; invalid 400/404; guest 401; subscriber 403; no state change on refusal. Measured pre-fix response was HTTP 200 fatal HTML body (WP10-3 wording said HTTP 500; corrected in report). Spec 02 9/9; Specs 03/08 5/5; unit/static gates both runtimes pass. Endpoints remain capability-gated; WP10-2-D01 remains open |

### 3.6 Product Owner decisions required before or during Phase 10

1. Approve or change the recommended Phase 10 scope and execution plan
   ([EXECUTION_PLAN.md](./EXECUTION_PLAN.md)).
2. Approve an isolated test environment for:
   - Dokan-absent verification (spec 16);
   - PHPUnit integration execution.
3. Decide whether a separate corrective side phase is authorized for C82-DEF-1
   and the legacy undefined helpers. Because C82-DEF-1 can affect vendor
   ownership evaluation, it is flagged for prompt owner review.
4. Decide whether any deferred requirement (OPEN-01…08, OPEN-14, OPEN-16…21,
   OPEN-23, OPEN-24, 8.2 A10/A11, T4/T5 status, TD-07b) is added to Phase 10.
   By default they remain outside Phase 10.
5. Decide whether real payment-provider execution or real multi-process MySQL
   provisioning is in scope. Both remain BLOCKED/DEFERRED without authorization.
6. Approve any environment configuration change needed for risk mitigation
   (MyISAM/MySQL, auto-update window). No change is authorized by this
   document.
7. Decide whether a corrective side phase is authorized for WP10-2-D01
   (settlement ready-batch reject/cancel admin UI: missing reason input and
   unsupported cancel action offered on ready_for_approval).
8. Decide the intended admin lifecycle semantics for WP10-2-D02
   (`AdminUserApi::update_enrollment_status` writes status directly for every
   OD-M2 status and does not use the enrollment service transition map or
   append profile history; existing parent/level/history are preserved).
9. Define REP-10 (WP10-2-A01): the matrix has one line ("Representative
   own-settings isolation — cannot read another representative") and no
   Representative-facing own-settings endpoint exists. WP10-2 covered the
   nearest authorised surface (admin defaults/representatives routes and
   portal self-scoping); confirm whether that satisfies REP-10 or name the
   intended endpoint/workflow.
10. Decide whether duplicate refund-event annotations (WP10-2-D03: one
    append-only history entry per duplicate `woocommerce_order_refunded`
    delivery, no financial effect) should be deduplicated or kept as audit
    history.
11. WP10-2 final status: full 45-spec run passed 189/193 with 4 pending
    (DKN-02, BLOCKED); WP10-2 is complete for feasible in-scope coverage and
    awaits Product Owner acceptance decisions 7–10. WP10-3/WP10-4 not started.
12. WP10-3 status: release-candidate integration verification is COMPLETE with limitations; corrective side phase after WP10-3 executed 2026-12-23/24: WP10-3-D01 fixed, WP10-3-C01 corrected (Spec 02 9/9; Specs 03/08 5/5), WP10-3-E01 baseline recorded. Corrective phase COMPLETE; RC READY WITH EXPLICIT LIMITATIONS for WP10-4 review; WP10-4 not started. PO decisions still required for WP10-2-D01, D02, D03, A01 and for any WP10-4 authorization.

## 4. Recommended Phase 10 boundary (for approval only)

Because the roadmap assigns Phase 10 to **Integration, QA & Release Candidate**
(not new features), the recommended scope is:

- **In:** test-environment and prerequisite readiness; completion of documented
  test-coverage gaps; full regression, cross-role, localization/responsive,
  WooCommerce integration and Dokan-present verification; Dokan-absent
  verification only in a separate isolated environment; release-candidate
  evidence and go/no-go package.
- **Out:** any new business feature; any deferred requirement not explicitly
  approved; any corrective defect fix (separate corrective side phase); any
  real payment-provider or real-money operation; any Dokan configuration
  change; any historical evidence rewrite.

Details and sequencing are in [EXECUTION_PLAN.md](./EXECUTION_PLAN.md).

## 5. WP10-4 final RC review record (2026-12-24)

- **Scope executed:** final Release Candidate evidence package and formal
  Go/No-Go recommendation under the Product Owner authorization; no product
  code, test, fixture, database schema, configuration, Dokan, payment,
  PowerShell-helper or Git state change; no release deployment/publication.
- **Final candidate:** plugin source identified by 402/402 final manifest
  (`docs/reports/evidence/wp10-4-2026-12-24/candidate-source-manifest-final.sha256`);
  WP10-3 402-file manifest matches 400/402 with only `UpdateProductApi.php`
  and `UpdateProductByBotApi.php` changed (hash-identical to corrective
  evidence); build artifacts/package 12/12 OK; corrective changed files 4/4
  OK; plugin version 1.0.1 (package.json 1.0.0, O-02 unchanged).
- **Evidence integrity:** WP10-3 17/17, corrective 24/24, WP10-2 16/16 OK;
  Phase 9 evidence logs untouched (Phase 9 manifest 28 OK + 3 expected living
  report mismatches).
- **Runtime baseline:** WP 7.2/64486, WC 10.4.5, Dokan Lite 5.3.11, MySQL
  9.1.0, PHP 8.2.27 web+CLI and 7.4.33, HPOS enabled/created/sync no, Node
  26.13.1, npm 12.2.2, Cypress 15.17.0, PHPUnit 9.6.38; site health 200/200,
  maintenance absent, disk 21 GB free.
- **Checks:** lint both runtimes clean; all 46 unit runners exit 0; static
  harness 745 both runtimes; PHPUnit unit 18/18; integration 34 skipped
  (BLOCKED); read-only journal/probe balanced 122/122 lines at 3050.000000,
  0 defects, sequence 122; 7 unauth REST probes 401; cleanup verified; no
  new debug fatal (unrelated `synergy-order-rules` warnings O-06 noted).
- **Reused evidence:** final candidate corrective Spec 02 9/9, Specs 03/08
  5/5, live curl; WP10-2 full run 45 specs / 189 of 193 passed / 0 failed /
  4 pending BLOCKED / exit 0 (candidate delta two endpoint files; Spec 02
  now 9 tests; runtime versions not logged in WP10-2). No full final-candidate
  45-spec rerun was performed.
- **Recommendation:** **GO WITH EXPLICIT LIMITATIONS** for a constrained
  release (no real payment processing), subject to explicit PO acceptance and
  report §15–§17 conditions. R-12/C82-DEF-1 is a release condition for any
  real-money production use; WP10-2-D01 should be corrected or explicitly
  accepted; WP10-2-D02/D03/A01 remain decisions; Dokan-absent Spec 16 and
  PHPUnit integration remain BLOCKED; real provider out of scope.
- **Report:** `WP10-4-FINAL-GO-NO-GO-REPORT.md`; evidence folder:
  `docs/reports/evidence/wp10-4-2026-12-24/`. WP10-4 is COMPLETE; Phase 10 is
  not declared accepted and no further corrective phase or post-Phase-10 work
  is started. Product Owner decision requested in report §17.

## 6. Final Release Readiness workstream record (2026-12-25)

- **Scope executed:** remediation of R-12/C82-DEF-1, D-01, D-02, D-03, R-13,
  R-16 and D-08; provider-neutral payment gateway settings (test adapter
  only); automated verification; manual gateway test guide and result
  template; evidence package; living document updates. Report:
  `docs/phases/final-release-readiness/FINAL-RELEASE-READINESS-EXECUTION-REPORT.md`;
  guide and template in `docs/phases/final-release-readiness/`; evidence in
  `docs/reports/evidence/final-release-readiness-2026-12-24/`.
- **Out of scope and not done:** any WP/WC/Dokan/PHP/MySQL/server
  configuration change, dependency install, provisioning, new database, clone
  or Docker, Dokan activation change, real gateway connection or credentials,
  real financial transaction, PowerShell-helper change, Git state-changing
  command, rewrite of accepted records, release deployment or publication.
- **Results:** lint 352/0; static harness 745 both runtimes; 47/47 unit
  runners; PHPUnit unit 18/18; PHPUnit integration 34 skipped BLOCKED;
  component suite 38 specs, 257/257; focused E2E specs 02 (10/10), 24 (9/9),
  41 (4/4 attempt 3), 42 (3/3), 43 (3/3); cleanup verified; evidence 24/24
  checksums OK. Full 45-spec E2E rerun not executed.
- **Blocked/deferred:** Dokan-absent Spec 16 (4 pending), PHPUnit integration
  (34 skipped), real gateway connection and manual testing (Product Owner
  personal action; no real provider), R-11, R-15, B-03.
- **PO questions:** A01/REP-10 definition; D-02 and D-03 intent confirmation;
  visual check of the payment gateway card.
- **Classification:** workstream PARTIALLY COMPLETE; release readiness
  **READY FOR PRODUCT OWNER MANUAL GATEWAY TESTING**; not a release approval.
