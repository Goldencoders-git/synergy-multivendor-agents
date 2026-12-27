# P7.5 — Security, Configuration, UX & Final QA — Scope & Acceptance

> Authorized by the owner instruction of 2026-11-16 ("authorized to
> begin"). This document defines the authorized scope, binding constraints
> and acceptance criteria for P7.5, the FINAL sub-phase of Phase 7
> (Financial Engine & Settlement). Phase 7 closes only after the owner
> reviews and explicitly accepts P7.5. Phase 8 must not start as part of
> P7.5. Governance: [GOVERNANCE.md](../governance/GOVERNANCE.md).

## 1. Authorized scope

### 1.1 Security

- Authorization and capability enforcement across financial surfaces.
- Financial operation access boundaries (who may trigger which operation).
- Input validation and sanitization.
- Nonce, REST API and administrative endpoint security.
- Sensitive data exposure and error handling.
- Audit integrity and unauthorized state-transition prevention.
- Abuse, replay, idempotency and privilege-escalation risk review.

### 1.2 Configuration

- Configuration validation and safe defaults.
- Missing, malformed, conflicting or unsupported configuration handling.
- Currency and monetary precision configuration.
- Environment-dependent behavior.
- Secret and credential handling.
- Fail-closed behavior when critical configuration is unavailable.
- Clear separation between test and production configurations.

### 1.3 UX

- Financial status visibility and understandable lifecycle states.
- Error and validation messages.
- Administrative workflows and operational clarity.
- Safe handling of pending, failed, rejected and completed operations.
- Consistency of labels, feedback and user-facing states.
- Accessibility and RTL compatibility where applicable.

### 1.4 Final QA

- Unit, component, integration and E2E tests (per the release-gates
  contract: unavailable prerequisites are reported BLOCKED / NOT EXECUTED,
  never fake-passed).
- Security and authorization tests.
- Financial invariants and data integrity.
- Idempotency and duplicate-request behavior.
- Failure, recovery and exception scenarios.
- Regression across P7.1 through P7.4.
- Cross-runtime verification where supported (PHP 7.4.33 + 8.2.27).
- Final evidence report and release-readiness assessment.

## 2. Binding constraints (hardening does NOT change contracts)

All previously owner-approved financial decisions remain binding:
P74-D1 (max 3 attempts; conditions), P74-D2 (lifecycle vocabulary;
terminal states), P74-D3 (representative funding & payout accounting
correction), P74-D4 (shared representative lease on representative-debiting
refunds), P7-D05.3 settlement eligibility, and the standing P7 contracts
(payer-aware accounting, rep funding gate + no negative rep balances,
mixed-payer refusal, all-or-nothing shortfall, payment lifecycle, pending/
unknown never auto-retried, inquiry-before-retry, stable idempotency keys,
paid/cancelled terminal).

**P7.5 must not change** financial semantics, accounting mappings, balance
policies, lifecycle contracts or owner-approved decisions. Any required
change that would alter an approved contract is STOPPED and reported for
owner authorization BEFORE implementation.

## 3. Operational restrictions

- No Git commands or history operations.
- No unapproved dependencies or infrastructure installation.
- npm + Webpack remain the frontend build standard; Cypress remains the
  frontend component/E2E standard; PHP component + E2E testing remains
  required.
- No Chromium/browser-binary or other test-infrastructure installs.
  Missing prerequisites → BLOCKED / NOT EXECUTED reporting.
- No real-money transactions; no real payment-provider execution.
- Real multi-process MySQL verification remains DEFERRED.
- No database schema changes or migrations without explicit authorization.
- Verified backup + manifest before source changes (the Part A baseline
  `p75-docs-20261116-165732` serves as the pre-source baseline).
- Existing tests are preserved; never delete, weaken or bypass assertions.

## 4. Acceptance criteria (agent-executable; owner acceptance is separate)

P7.5 is complete when ALL of the following are true and recorded:

1. **Audit coverage** — every financial surface
   (`src/Commercial/Attribution/**`, `src/Commercial/Settlement/**`,
   the financial engine `src/Core/Financial/**`) and its admin/REST entry
   points reviewed against §1.1–1.3, with findings recorded (finding ID,
   surface, risk, disposition: remediated / proposal-only / accepted-risk).
2. **Remediations safe** — every applied remediation preserves the §2
   contracts and is covered by a regression test that fails against the
   pre-fix behavior where feasible.
3. **Full test battery green** —
   - `test:php` (static + unit) on BOTH runtimes;
   - the complete financial suite set (`run-core-financial-p71*`/`p72`/
     `p73`/`p74` and the P4/5/6 suites) on BOTH runtimes;
   - Cypress component battery executed (with the verified spec/test
     count) on the installed toolchain;
   - Cypress E2E gate-run reported NOT EXECUTED (env absent) — or executed
     if an authorized environment exists;
   - PHPUnit/integration reported BLOCKED (no isolated WP env).
4. **No unapproved contract changes** — diff review confirms no financial
   semantic/mapping/lifecycle changes; any needed change reported as an
   owner decision request.
5. **Evidence recorded** — [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md),
   [PROJECT_STATUS.md](../PROJECT_STATUS.md),
   [ROADMAP.md](../ROADMAP.md) and this record updated with results,
   limitations and the exact modified/added/deleted file list.
6. **Release-readiness assessment** delivered to the owner with remaining
   risks listed. Phase 7 closure remains an explicit owner decision.

## 5. Out of scope

- Phase 8 (or any later phase) work.
- Real provider integration, production credentials, migrations.
- Changing the deferred/blocked items in
  [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md) without authorization.

## 6. Execution record (2026-11-16/17)

### 6.1 Security findings & remediations

Verified-verified audit of the financial surfaces (CommercialRestController
route table, financial-engine authorization ports, nonce/AJAX/admin-post
families, payment-callback chain) plus the legacy Management withdraw
surface. Full details in [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md); summary:

| ID | Surface | Risk | Disposition |
|---|---|---|---|
| P75-S1 | `templates/admin/withdraw-new.php`, `templates/admin/withdraw-edit.php`, `templates/representative-withdraw-new.php` — unescaped `$_GET['results']['errors']` echoes | Reflected XSS (URL-controlled arrays echoed raw; the redirect handlers serialize the WP_Error `errors` property into the URL, and the templates trust it blindly) | **REMEDIATED** — `esc_html()` on every error-list echo; regression: static harness P7.5-S1 assertions (RED pre-fix, GREEN post) |
| P75-S2 | `templates/admin/withdraw-edit.php` — raw `$_GET['wid']` echoed in the heading and a single-quoted attribute | Reflected XSS on a `manage_options` page | **REMEDIATED** — `absint()` coercion at line 3 + `esc_html`/`esc_attr` at every use |
| P75-S3 | `templates/representative-withdraw-list.php`, `...-archive.php`, `templates/admin/withdraw-edit.php` — unescaped stored withdraw description | Stored-XSS chain (representative-supplied description breaks out to the admin edit textarea) | **REMEDIATED** — `esc_html()` on list/archive cells, `esc_textarea()` in the admin textarea |
| P75-S4 | Same three front templates + `...-new.php` — raw `$wpdb->last_error` echoed to agent users | Sensitive data exposure (DB internals to the client) | **REMEDIATED** — generic localized message, no internals |
| P75-S5 | `RepresentativeWithdraw::check_synergy_representative_withdraw` + amount display in 3 templates | Input-validation defect: numericity never actually checked — on PHP 7.4 a non-numeric amount was silently ACCEPTED (implicit coercion → 0) and stored; on PHP 8 it was rejected only by accidental string-comparison semantics. Stored non-numeric meta later reaches `number_format()` — a fatal PHP 8 TypeError on the list/edit pages. | **REMEDIATED** — explicit scalar+`is_numeric` guard before the balance comparison (legacy empty/'0' rejection and balance decisions preserved); display sites guard `is_numeric($amount) ? number_format((float)$amount) : $amount`. Regression: 21 static assertions + 3 new child-process cases (`run-representative-withdraw-security.php`, 17/17 both runtimes); behavioral RED demonstrated against the verified pre-fix backup tree (PHP 7.4.33: non-numeric amount accepted, `codes: []`; PHP 8.2: accidental rejection) |
| P75-S6 | Payment-callback chain (`CommercialRestController::payment_callback` → `TestPaymentAdapter::verifyCallback` → `SettlementService::recordCallback`) | Abuse/replay review | **VERIFIED SOUND — no change.** HMAC-SHA256 keyed verification (secret never concatenated), empty secret refuses ALL callbacks (fail-closed), uniform 401s with no oracle, durable replay ledger (duplicate event = receipt-only, zero financial effect), payment+batch leases held across processing, outcome/routing keys strictly validated |
| P75-S7 | `CommercialRestController` route table + financial-engine authorization ports | Access boundaries | **VERIFIED SOUND — no change.** Every financial-writing route is `require_admin` (manage_options, fail-closed 401/403); every engine-mediated financial operation requires `manage_options`; disabled-module access fails closed (503); service failures surface as opaque codes with conservative HTTP status mapping — no exception messages/SQL/paths in any payload; engine logs record exception class names only |
| P75-S8 | `src/RepresentativeRestController.php` (`synergy/v1/represetative`) | Data exposure | **NO STANDALONE EXPOSURE.** The controller is never instantiated in this repository and extends the out-of-repo parent-suite class — same parent-deployment-dependent family as the known Market/Ajax finding (SEC-class, OPEN ledger). Registered callbacks (`calculate`/`toggle_calculate`/`get_calculated`) are not defined in this tree |
| P75-S9 | `/settlement/holds` — `reason` arg has no `sanitize_callback` | Input sanitization | **ACCEPTED OBSERVATION** (admin-only route; value consumed as a string with a JSON-body array guard; appending a sanitizer would alter a pinned route shape) — recorded, not changed |

No approved financial contract (P74-D1..D4, P7-D05.3, payer-aware
accounting, lifecycle vocabulary, idempotency) was touched: all
remediations are output-encoding/input-validation fixes on the legacy
Management surface, outside the financial engine.

### 6.2 Configuration findings

All key configuration surfaces audited; all fail closed — **no changes
required**:

| Surface | Behavior verified |
|---|---|
| `sma_commercial_modules` | missing/non-array → ALL modules OFF (fail-closed); strict `=== true` activation; written only by the admin REST route |
| `sma_financial_journal_currencies` (FinancialCurrencies) | code-owned ISO-4217 active table; unknown code = cannot be enabled; empty/absent/malformed setting → `[IRR]` floor; amounts validated posting-time only (exact decimal strings, scale ≤ exponent, no floats) |
| `sma_commercial_payment_callback_secret` | empty default → every callback refused (fail-closed); owner-provisioned; no network endpoints in the test adapter |
| `sma_commission_pool_distribution` | absent/invalid → `[]` and distribution BLOCKED (fail-closed, recorded owner decision) |
| `sma_marketer_hierarchy` | non-array → conservative default; depth clamped 1..8; titles sanitized |
| `sma_financial_schema_version` (FinancialSchemaInstaller) | `CREATE TABLE IF NOT EXISTS` only, idempotent; marker written ONLY after statement-clean success; partial v2 upgrade keeps journal disabled (split gate); final structure verified via `verifyStorage()`/`verifyJournalStorage()` |

Observation (recorded, no change): unknown currency codes in the setting
are silently dropped by the table intersection — fail-closed and safe, but
worth surfacing in a future admin UI (proposal, not required).

### 6.3 UX findings

| ID | Finding | Disposition |
|---|---|---|
| P75-U1 | Label typos: `'Submited'` (`src/functions.php` L556), menu `'Commisions'`/`'Managemet Admin'` (`RepresentativeAdmin.php`) | **PROPOSAL — NOT IMPLEMENTED.** The fa_IR translation files key on the source strings; fixing requires .po/.mo regeneration and `msgfmt` is not available on this machine (no gettext toolchain). Owner decision required (translation regeneration step) |
| P75-U2 | The 12-state settlement batch lifecycle (P7.3/P7.4) has NO admin UI — REST/JSON only | **PROPOSAL — NOT IMPLEMENTED** (building an admin page is a feature decision, owner prioritization needed). Withdraw/commission statuses themselves ARE visible (WP list tables + React `Withdraws.jsx`/`CommissionOrders.jsx` with bilingual fa/en labels, RTL-aware) |
| P75-U3 | `get_withdraw_status()` renders `'---'` for unknown statuses silently | **VERIFIED, ACCEPTED** — no invented labels; unknown statuses never fabricated in the React app either (`withdrawStatusKey()` returns null) |
| P75-U4 | Withdraw-form error feedback | **IMPROVED via S1 remediation** — validation errors still render (from the URL contract) but now escaped; the intended UX is preserved while the XSS is closed |

### 6.4 Final QA battery (2026-11-16/17)

| Gate | Runtime | Result |
|---|---|---|
| Static security harness (403 assertions incl. 21 new P7.5) | PHP 8.2.27 + 7.4.33 | **403/403 PASS both** |
| Unit validation (`tests/unit/run.php`) | PHP 8.2.27 + 7.4.33 | **18/18 both** |
| Full unit battery — ALL 32 runner scripts under `tests/unit/` | PHP 8.2.27 + 7.4.33 | **32/32 exit 0 BOTH runtimes** (P7.1–P7.4 regression: p72/p73/p74/durable/journal suites green; REP-WD-1 now 17/17) |
| `php -l` on every changed PHP file | both | PASS |
| Cypress component battery | Electron (installed) | see [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md) |
| Cypress E2E gate-run | env absent | NOT EXECUTED (self-skip contract) |
| PHPUnit/integration | env absent | BLOCKED (skips cleanly) |
| Change-scope diff vs baseline | — | exactly the recorded files |
