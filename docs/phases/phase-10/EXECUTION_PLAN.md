# Phase 10 — Recommended Execution Plan

> **Status:** RECOMMENDED — **NOT AUTHORIZED**. Phase 10 has not started.
> **Date:** 2026-12-22.
> **Basis:** No approved Phase 10 scope exists
> ([SCOPE_ASSESSMENT.md](./SCOPE_ASSESSMENT.md)). This plan proposes a scope
> for Product Owner approval. Documented requirements are cited; all
> recommendations are marked **[recommendation]**.

## 1. Scope basis and distinctions

- **Documented requirements:** roadmap location and title "Integration, QA &
  Release Candidate" ([ROADMAP.md](../../ROADMAP.md) "Phase 10"); release
  gates ([release-gates.md](../../testing/release-gates.md)); documented
  coverage gaps ([coverage matrix](../../reports/role-based-e2e-coverage-matrix.md)
  §5–§8; [report](../../reports/comprehensive-product-audit-and-e2e-coverage-report.md)
  §21.7); acceptance qualifications
  ([ACCEPTANCE_RECORD.md](../phase-09/ACCEPTANCE_RECORD.md) §3); corrective
  work policy (acceptance record §4).
- **Recommendations:** the four work packages and their acceptance criteria
  below. They do not authorize themselves.
- **Excluded:** new product features, deferred requirements without approval,
  corrective defect fixes (separate corrective side phase), real payment
  operations, Dokan configuration changes.

## 2. Sequenced work packages

### WP10-1 — Test environment and prerequisite readiness

**Objective:** Create or confirm the test environments and run prerequisites
needed by later Phase 10 verification, with no product code change.

- **User/business outcome:** verification can run reliably and produce
  trustworthy release-candidate evidence.
- **Requirements and source references:** acceptance qualifications §3.1–3.4;
  report §21.10; QA_EVIDENCE standing boundaries; release-gates gates 8 and
  10; OPEN matrix DKN-02; P83-R1/P86-R4.
- **Tasks [recommendation]:**
  1. Approve and provide an isolated without-Dokan copy for spec 16
     (Dokan-absent verification).
  2. Approve and provide an isolated WP + WooCommerce (+ Dokan) environment
     for the PHPUnit integration suite.
  3. Document the repeatable full-suite run procedure: reset settlement and
     Woo fixtures, run `verification-fixture.php seed`, avoid the daily
     auto-update window near 21:58 UTC, and verify post-run cleanup.
  4. Confirm the live durable financial journal schema state (P83-R1/P86-R4)
     without changing configuration.
  5. Confirm or plan a backup/repair procedure for the MyISAM/Action Scheduler
     risk. Any configuration change needs separate approval.
- **Dependencies:** Product Owner approval of environment provisioning; for
  risky environment changes, explicit owner authorization.
- **Affected roles:** Administrator (test operator), all verification actors.
- **Backend/API/frontend/database impact:** none in application code. No
  schema, dependency or configuration change is executed by this package
  without separate approval.
- **Authorization and data-isolation requirements:** isolated environments
  must not expose production-like business data; no real payment provider;
  test fixtures only.
- **Positive/negative/edge tests [recommendation]:** environment smoke check;
  Dokan-absent spec 16 executes with 0 pending and all tests passing; PHPUnit
  integration suite executes (0 skips); full-suite run outside maintenance
  window.
- **Cross-role E2E coverage:** prerequisite for all cross-role E2E runs.
- **Acceptance criteria [recommendation]:** both isolated environments exist
  and are documented; run procedure is recorded; no product code changed.
- **Risks/rollback:** environment provisioning may be unavailable or delayed;
  no rollback needed for documentation-only steps. Do not alter Dokan or
  WordPress settings without approval.

### WP10-2 — Regression coverage completion

**Objective:** Close documented browser test-coverage gaps with new or extended
tests only.

- **User/business outcome:** release-candidate evidence covers the complete
  documented lifecycle, not only the main paths.
- **Requirements and source references:** matrix ADM-24, X-07, CUS-04, SYS-08,
  X-08, ADM-16, X-05, REP-10, §8; report §21.7; open-decisions P86-R10;
  matrix §10.
- **Covered gaps [recommendation]:**
  1. Settlement reject/cancel browser branches (spec 39 family), including
     typed refusal and state persistence.
  2. WooCommerce refund/cancel and duplicate/idempotency browser branches
     (spec 40 family), using only the test-only local gateway.
  3. Marketer/Affiliate pending and terminated enrollment transitions
     (specs 29/36 family) within existing status vocabulary only.
  4. Representative own-settings cross-user browser isolation (REP-10).
- **Dependencies:** WP10-1 run procedure; existing fixtures. No product change
  expected. If a real product defect is found, record it with evidence and
  route it to the separate corrective side phase; do not fix it inside Phase
  10.
- **Affected roles:** Administrator, Representative, Marketer, Affiliate,
  Customer (fixture), guest.
- **Backend/API/frontend/database impact:** test files only. No application
  code, schema or runtime behavior change.
- **Authorization and data-isolation requirements:** keep existing negative
  assertions; cross-role and cross-user refusals must remain asserted; tests
  must not weaken prior assertions.
- **Positive/negative/edge tests:** each new browser scenario includes the
  main path and the refusal/edge path named in its matrix row.
- **Cross-role E2E coverage:** cross-role checks for each changed workflow
  (Admin decision → affected role sees the result).
- **Acceptance criteria [recommendation]:** new tests pass on the current code
  state; full E2E suite produces 0 failed and 0 skipped; pending tests are
  only the Dokan-absent cases (or 0 after WP10-1); no existing assertion is
  deleted or relaxed.
- **Risks/rollback:** possible discovery of defects (route to corrective side
  phase); fixture state must be reset after runs. Rollback is test-file only.

### WP10-3 — Release-candidate integration verification

**Objective:** Execute the complete verification strategy against the
release-candidate code state and produce traceable evidence.

- **User/business outcome:** all release gates and conditional gates are
  either passed or documented with an approved blocker.
- **Requirements and source references:** release-gates.md; testing strategy
  §4 below; QA_EVIDENCE standing boundaries; acceptance record §2.
- **Tasks [recommendation]:**
  1. Run PHP unit suites, static security harness, PHP lint (both supported
     runtimes where required), React component suite, production build, ESLint.
  2. Run PHPUnit integration suite in the WP10-1 isolated environment.
  3. Run the full browser E2E suite in one invocation outside the maintenance
     window.
  4. Run Dokan-present tests in the current environment; run Dokan-absent
     tests only in the separate isolated environment.
  5. Run cross-role workflow verification, localization (en/fa, RTL/LTR) and
     responsive checks.
  6. Verify WooCommerce integration and settlement lifecycle using the
     sandbox/test adapter only.
  7. Re-check documentation and Help Center accuracy against implemented
     behavior.
  8. Verify traceability requirement-to-test-to-evidence coverage; test counts
     alone are not acceptance proof.
- **Dependencies:** WP10-1 (isolated environments, run procedure); WP10-2 for
  new coverage; approval of any scope decisions needed for gaps.
- **Affected roles:** all product roles.
- **Backend/API/frontend/database impact:** verification only; no code
  change. Environment changes only as approved in WP10-1.
- **Authorization and data-isolation requirements:** no real payment
  operations; no real-money provider; no Dokan configuration change; evidence
  preserved in a new dated evidence folder, never overwriting Phase 9
  evidence.
- **Positive/negative/edge tests:** full suite plus refusal, boundary,
  timeout, failure, idempotency and cross-Principal isolation checks from the
  existing matrix.
- **Cross-role E2E coverage:** all X-01…X-10 workflows recorded in the matrix.
- **Acceptance criteria [recommendation]:** every mandatory gate passes;
  conditional gates either pass or are listed with exact environmental
  blocker; coverage matrix and traceability updated with current evidence;
  no pending test counted as passing.
- **Risks/rollback:** environment failures (maintenance window, MySQL OOM)
  handled by documented rerun procedure; any defect found is recorded and
  routed to the corrective side phase. No rollback for read-only verification.

### WP10-4 — Release-candidate evidence package and go/no-go review

**Objective:** Prepare the final release-candidate evidence and a Product
Owner go/no-go decision.

- **User/business outcome:** the Product Owner can decide release readiness
  from traceable, honest evidence.
- **Requirements and source references:** GOVERNANCE §3, §5; release-gates
  release closing checklist; acceptance record §4.
- **Tasks [recommendation]:** produce an RC verification report with exact
  commands, runtimes, counts and limitations; known limitations and blockers;
  risk register updates; coverage totals; release notes input; preservation
  of all prior evidence and manifests.
- **Dependencies:** WP10-3.
- **Affected roles:** Product Owner (decision), maintainers.
- **Backend/API/frontend/database impact:** documentation only.
- **Authorization and data-isolation requirements:** no acceptance declared
  by the agent; release decision belongs to the Product Owner.
- **Positive/negative/edge tests:** verification completeness check against
  the release-gates checklist.
- **Cross-role E2E coverage:** summary of WP10-3 cross-role results.
- **Acceptance criteria [recommendation]:** RC report delivered; all open
  blockers and limitations visible; Product Owner decision requested.
- **Risks/rollback:** none; documentation only.

### Excluded from Phase 10 — corrective side-phase candidates

These recorded defects are **not** in the recommended Phase 10 scope:

- C82-DEF-1 — `synergy_get_option()` signature mismatch in
  `CommercialGateway::permittedSellerRoles()`.
- Legacy undefined helper references in `src/RepresentativeRestController.php`.

The Product Owner approved handling later defects through a separate
corrective side phase (acceptance record §4). C82-DEF-1 is flagged for prompt
owner review because it affects vendor ownership evaluation. A separate
authorization is required before any fix.

## 3. Recommended sequence and gates

1. **Product Owner approval gate:** approve scope, execution plan, environment
   provisioning, and corrective side-phase decision.
2. **WP10-1** — environment and prerequisite readiness.
3. **WP10-2** — regression coverage completion (can start in the current
   environment while isolated environments are prepared).
4. **WP10-3** — release-candidate integration verification.
5. **WP10-4** — RC evidence package and go/no-go review.

Dependencies:

- WP10-3 depends on WP10-1 and WP10-2.
- WP10-4 depends on WP10-3.
- WP10-2 does not depend on Dokan-absent provisioning; it can run in the
  current site environment.
- Any product defect found in WP10-2/WP10-3 stops that item, is recorded, and
  goes to the corrective side-phase decision. Critical security,
  data-integrity or financial-safety findings are escalated immediately.

## 4. Testing strategy

Principle: **test counts alone do not prove feature completeness.** Use
requirement-to-test-to-evidence traceability
([feature-to-test-evidence-traceability.md](../../reports/feature-to-test-evidence-traceability.md))
and the coverage matrix rows. Pending, skipped and BLOCKED tests are never
counted as passing.

**Phase 9 regression baseline (reference):**

| Layer | Baseline on accepted Phase 9 code |
| --- | --- |
| PHP unit suites | 46/46 suites exit 0 |
| Static security harness | 745 assertions passed |
| PHP lint | 16 changed PHP files clean |
| React component suite | 38 specs, 256/256 passed |
| Cypress browser E2E | 41 specs, 181 tests, 177 passed, 0 failed, 4 pending (spec 16 Dokan absent, BLOCKED), 0 skipped, exit 0 |
| PHPUnit integration | BLOCKED (skipped; no isolated WP environment) |
| Production build | Exit 0 |
| Final evidence manifest | 31/31 verified |
| Dokan-absent browser | BLOCKED (4 pending, never passing) |
| Dokan-present browser | Executed on the live Dokan-active site (e.g. spec 15) |

**Phase 10 verification layers:**

1. **PHP unit tests** — all `tests/unit/run-*.php` suites; required for any
   PHP change and as regression baseline even for test-only missions.
2. **API and authorization tests** — existing REST/authorization coverage
   plus refusal, cross-role, cross-Principal and guest checks; every
   Principal-scoped operation requires server-side revalidation.
3. **React component tests** — all `cypress/components/**` suites; component
   evidence is not a substitute for browser evidence.
4. **Full browser E2E tests** — one Cypress invocation of all specs, with
   the documented fixture reset/seed procedure and outside the auto-update
   window.
5. **Cross-role workflow testing** — matrix §5 workflows X-01…X-10, with the
   gaps in WP10-2 added.
6. **Localization and responsive UI checks** — en/fa parity, RTL/LTR, 1280 px
   and 390 px checks (existing specs 20, 21, 30).
7. **WooCommerce integration tests** — PHPUnit integration suite in the
   isolated environment; browser checkout-to-commission (spec 40) with the
   test-only local gateway; refund/cancel/duplicate branches from WP10-2.
8. **Dokan-present tests** — run where Dokan is active, without changing
   Dokan settings.
9. **Dokan-absent tests** — only in a separate isolated environment; spec 16
   must execute without pending tests there. Otherwise it stays BLOCKED.
10. **Settlement verification** — sandbox/test adapter only; reject/cancel
    browser coverage from WP10-2; no real payment operation.

**Evidence rules:** exact commands, runtimes and versions, counts, exit
codes, limitations and blockers; new evidence stored under a new dated folder
(e.g. `docs/reports/evidence/release-candidate-<date>/`); Phase 9 evidence and
manifests are never modified.

## 5. Pre-conditions before any implementation starts

1. Product Owner approves the Phase 10 scope and execution plan.
2. Product Owner decides the corrective side-phase question (C82-DEF-1,
   legacy helpers) or confirms it stays separate.
3. Environment provisioning is approved for isolated Dokan-absent and
   integration environments (or those items remain BLOCKED and are reported
   honestly).
4. Any environment configuration change receives explicit authorization.
5. No application code, schema, dependency or configuration change is made
   under the planning-only rule.

---

*This plan is a recommendation only. Phase 10 has not started and will not
start until the Product Owner approves the scope and plan.*
