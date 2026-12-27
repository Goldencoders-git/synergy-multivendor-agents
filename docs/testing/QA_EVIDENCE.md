# QA Evidence — Synergy Multivendor Agents

> Canonical QA-evidence record ([GOVERNANCE.md](../governance/GOVERNANCE.md) §3). Every
> row identifies the runtime, test type, result and limitations. Evidence
> marked **[fresh]** was executed on 2026-11-16/17/18 in this repository;
> evidence marked **[history]** comes from prior mission records
> (conversation history) and is NOT re-verified here until re-run.
> Simulator evidence is never presented as real-infrastructure proof.

## Verified baseline & backups

| Backup | Purpose | Verification |
|---|---|---|
| `p9-implementation-20261203-182359` (19 files, 374,529 bytes) | **Pre-change backup for the Phase 9 central notification system implementation** — copy of every file known at mission start to be modified or deleted, taken 2026-12-03 **BEFORE any modification** | **VERIFIED 2026-12-03: 18 manifest rows + 1 deleted-file entry; `BAD=0`; 374,529 bytes.** Deleted `PortalNotificationService.php` SHA-256 `1948C90E63B79A021913B29061356DE56BF223A11E8912035BECB86D8E94E75C`; recovered security harness `A083825D…`; router-shell recovered and byte-identical to verified `p71b-stage2` (`E120D708…`). **Disclosed deviation:** three test-only files edited 2026-12-04 were not in the 18-file manifest — pre-edit security harness recovered from `p86-hardening-20261201-165617`, router-shell recovered/verified, pre-edit `portal-notifications.cy.jsx` not recoverable (implementation report §3.1). |
| `p9-podecisions-20261203-171752` (14 files, 504,618 bytes) | **Pre-change backup for the Phase 9 product-decision finalization** (documentation only) — copy of all 14 affected Phase 9 and governance documents (including the preserved historical `p9-scope-reconciliation.md`) taken 2026-12-03 **BEFORE any modification** | **VERIFIED 2026-12-03: 14 manifest rows; creation-time self-compare `same=14 bad=0 missing=0`.** Manifest `SHA256-MANIFEST.csv`. No source/test/build/config file was in scope or changed. |
| `p9-classify-20261203-155642` (13 files, 475,098 bytes) | **Pre-change backup for the Phase 9 final decision-classification reconciliation** (documentation only) — copy of all 13 affected Phase 9 and governance documents taken 2026-12-03 **BEFORE any modification** | **VERIFIED 2026-12-03: 13 manifest rows; creation-time self-compare `same=13 bad=0 missing=0`.** Manifest `SHA256-MANIFEST.csv`. No source/test/build/config file was in scope or changed. |
| `p9-docs-20261202-133756` (7 files, 247,755 bytes) | **Pre-change backup for the Phase 9 Central Notification System documentation mission** (documentation only) — copy of the 7 existing governance docs to be updated (`ROADMAP.md`, `PROJECT_STATUS.md`, `DECISIONS.md`, `CHANGELOG.md`, `QA_EVIDENCE.md`, `docs/decisions/open-decisions.md`, `docs/decisions/p9-scope-reconciliation.md`) taken 2026-12-02 **BEFORE any modification** | **VERIFIED 2026-12-02: 7 manifest rows; creation-time self-compare `same=7 bad=0 missing=0`.** Manifest `SHA256-MANIFEST.csv`. No source/test/build/config file was in scope or changed. |
| `p9-reconciliation-20261202-125818` (6 files, 221,092 bytes) | **Pre-change backup for the Phase 9 scope-reconciliation mission** (documentation only) — copy of the six governance docs to be updated, taken 2026-12-02 **BEFORE any modification** | **VERIFIED 2026-12-02: 6 manifest rows; creation-time self-compare `same=6 bad=0 missing=0`.** Manifest `SHA256-MANIFEST.csv`. No source/test/build/config file was in scope or changed. |
| `p86-hardening-20261201-165617` (76 files, 1,338,605 bytes) | **Pre-change backup for the Phase 8.6 hardening & final QA mission** — targeted copy of every affected existing file (`src/Portal`, `src/AdminApp`, `src/Plugin.php`, `frontend-portal/src`, `build/portal-app`, the admin-app REST harness, the static harness, and the 7 governance docs) taken 2026-12-01 **BEFORE any modification** | **VERIFIED 2026-12-01: 76 manifest rows; creation-time live+backup self-compare `same=76 bad=0 missing=0`.** Post-mission compare (final): `same=63`, `changed=11` (4 source/test: en/fa i18n, static harness, admin-app harness; 7 governance docs), `missing=2` (superseded hashed portal JS pair, replaced by rebuild), `badBackup=0`. Manifest `SHA256-MANIFEST.csv`. Honest coverage note: `cypress/components/portal-screens.cy.jsx` was modified after the snapshot and is not in it (single additive regression block). |
| `p85-notifications-20261201-153517` (36 files, 1,031,483 bytes) | **Pre-change backup for the Phase 8.5 existing-notifications display mission** — targeted copy of every affected existing file (PHP wiring/controller, portal API/app, en/fa i18n, static harness, the 7 governance docs, and every current `build/portal-app/**` artifact) taken 2026-12-01 **BEFORE any modification** | **VERIFIED 2026-12-01: 36 manifest rows; creation-time live+backup self-compare `badBackup=0`; post-mission `badBackup=0`.** Post-mission compare: `changed=14` (7 source/test + 7 docs), `same=20`, `missing=2` (the superseded hashed portal JS pair, replaced by the rebuild), `build/portal-app` 22 files before and after (2 added / 2 removed hashed JS pair). Manifest `SHA256-MANIFEST.csv` |
| `p8d10-docs-20261120-095532` (88,617 files, 405,271,658 bytes) | **Pre-change backup for the P8-D10 single-vendor Principal cardinality + final Phase 8.2 proposal documentation mission** (documentation/read-only) — full-tree copy taken 2026-11-20 BEFORE any documentation modification of this mission | **VERIFIED 2026-11-20: sourceFiles=88,617 backupFiles=88,617 srcBytes=bakBytes=405,271,658 missing=0 mismatch=0 extra=0** (manifest.csv alongside). Baseline chain: `p82-correct-docs-20261119-105433` → `p8d9-docs-20261119-120624` → this backup (current). **Post-mission live-tree compare: documented in "P8-D10 mission — documentation-only compare" below** |
| `p8d9-docs-20261119-120624` (88,616 files, 405,218,376 bytes) | **Pre-change backup for the P8-D9 Principal entity & delegated administration documentation mission** (documentation/read-only) — full-tree copy taken 2026-11-19 BEFORE any documentation modification of this mission | **VERIFIED 2026-11-19: sourceFiles=88,616 backupFiles=88,616 srcBytes=bakBytes=405,218,376 missing=0 mismatch=0 extra=0** (manifest.csv alongside). Baseline chain: `p82-impl-20261117-231421` → `p82-correct-docs-20261119-105433` → this backup (superseded by `p8d10-docs-20261120-095532`). **Post-mission live-tree compare: documented in "P8-D9 Principal-entity mission — documentation-only compare" below** |
| `p82-correct-docs-20261119-105433` (88,615 files, 405,147,526 bytes) | **Pre-change backup for the Phase 8.2 architecture correction & documentation rebaseline mission** (documentation/read-only) — full-tree copy taken 2026-11-19 BEFORE any documentation modification of this mission | **VERIFIED 2026-11-19: sourceFiles=88,615 backupFiles=88,615 srcBytes=bakBytes=405,147,526 missing=0 mismatch=0 extra=0** (manifest.csv alongside). Baseline chain: `p75-docs-20261116-165732` → `p8-docs-20261117-210324` → `p81-impl-20261117-214009` → `p81-cv-20261117-223220` → `p82-impl-20261117-231421` → this backup (superseded by `p8d9-docs-20261119-120624`). Post-mission compare: 10 changed / 0 missing / 1 added — see below |
| `p82-impl-20261117-231421` (88,571 files) | **Pre-change backup for the Milestone 8.2 implementation mission** — full-tree copy taken 2026-11-17 BEFORE any modification of this mission | **VERIFIED 2026-11-17: manifest self-compare baseline=88,571 changed=0 missing=0 added=0** (manifest.csv alongside). Baseline chain: `p75-docs-20261116-165732` → `p8-docs-20261117-210324` → `p81-impl-20261117-214009` → `p81-cv-20261117-223220` → this backup (superseded by `p82-correct-docs-20261119-105433`). **Live-tree compare after the mission (2026-11-18): changed=14, missing=0, added=44** — every path reconciled to 8.2 in the P8.2 battery section below (14 changed = 5 docs + 4 config + 5 PHP/test sources; 44 added = 2 `src/Portal` classes, 15 `frontend-portal` sources, 2 unit-test files, 3 Cypress files, 22 `build/portal-app` artifacts) |
| `p81-cv-20261117-223220` (88,566 files) | **Pre-change backup for the CV-8.1 corrective verification mission** — full-tree copy taken 2026-11-17 BEFORE any modification of this mission | **VERIFIED 2026-11-17: manifest self-compare baseline=88,566 changed=0 missing=0 added=0** (manifest.csv alongside). Baseline chain: `p75-docs-20261116-165732` → `p8-docs-20261117-210324` → `p81-impl-20261117-214009` → this backup (superseded by `p82-impl-20261117-231421`). Live-tree compare after that mission: exactly 9 changed, 0 missing, 0 added (see the CV-8.1 battery section below) |
| `p81-impl-20261117-214009` (88,566 files) | **Pre-change backup for the Phase 8.1 implementation mission** — full-tree copy taken 2026-11-17 BEFORE any source/test modification of that mission | **VERIFIED 2026-11-17: manifest self-compare baseline=88,566 changed=0 missing=0 added=0** (manifest.csv alongside). Live-tree compare after that mission: exactly 8 changed + 5 added, 0 missing (see the P8.1 battery section below) |
| `p8-docs-20261117-210324` (88,566 files) | **Pre-change backup for the Phase 8 final-scope documentation mission** (documentation-only) — full-tree copy taken 2026-11-17 BEFORE any documentation modification of that mission | **VERIFIED 2026-11-17: manifest self-compare baseline=88,566 changed=0 missing=0 added=0.** Live-tree compare after the mission: exactly 7 changed (ARCHITECTURE.md, CHANGELOG.md, DECISIONS.md, docs/decisions/p8-scope-proposal.md, PROJECT_STATUS.md, QA_EVIDENCE.md, ROADMAP.md), 0 missing, 0 added — documentation only |
| `p75-docs-20261116-165732` (385.53 MB, 88,556 files) | **Historical verified baseline** — full-tree copy taken 2026-11-16 BEFORE any documentation or source change of the documentation-governance + P7.5 mission | **VERIFIED 2026-11-16: manifest self-compare baseline=88,556 changed=0 missing=0 added=0.** Live-tree compare after Part A: exactly 8 changed + 9 added (the intended documentation scope); after Part B: see the final compare below |
| `p74d4-20261116-152606` | P74-D4 mission baseline (verified in that mission) | manifest + compare verified 2026-11-16 [history] |

## Phase 9 Central Notification System — implementation evidence (2026-12-04) [fresh]

- **Mission type:** implementation. PHP/JS/SCSS/tests/docs changed; no Git
  command; no dependency added; no next phase started; no acceptance declared.
- **Backup:** `p9-implementation-20261203-182359` (19 files, 374,529 bytes);
  `BAD=0`; deleted service hash recorded. Disclosed test-only deviation in the
  implementation report §3.1 (security harness recovered, router-shell
  reconstructed, pre-edit portal-notifications spec unrecoverable).
- **Delivered:** durable notification subsystem (19 tables), admin REST + UI,
  durable portal + Dokan/independent vendor inboxes, audit hash chain,
  analytics, bulk, preferences, actions, retention, en/fa localization.
- **Executed evidence (2026-12-03/04):**
  - `php tests/unit/run-p9-notifications.php` — **127/127 PASS**.
  - `php tests/unit/run-p85-notifications.php` — **10/10 PASS**.
  - `php tests/unit/run-p82-portal.php` — **37/37 PASS**.
  - `php tests/unit/run-p82-dokan-adapter.php` — **5/5 PASS**.
  - `php tests/unit/run.php` — **18/18 PASS**.
  - `php tests/security-phase1-static.php` — **733/733 PASS**.
  - `php -l` over changed trees — **61 files, BAD=0**.
  - `npm run build` — **2/2 compiled** (admin + portal, RTL CSS emitted).
  - `npm run lint` — **0 errors**, 10 pre-existing/unrelated warnings.
  - `npm run test:cypress:component` — **216/216 PASS** (33 specs).
- **Not executed / blocked:**
  - Cypress E2E — **22 pending / 0 executed** (self-skips without
    `SMA_E2E_BASE_URL`), so **NOT EXECUTED**.
  - Live WordPress/MySQL migration and integration — **BLOCKED** (no live DB
    runtime in this environment).
  - Real Dokan-present browser runtime — **BLOCKED** (Dokan inactive here);
    adapter/surface logic covered by unit tests.
- **Traceability:** 188/188 requirements and 199/199 AC contracts mapped;
  170/199 ACs additionally specify a live integration/E2E/load variant that is
  blocked. Full record:
  [docs/phases/phase-09/IMPLEMENTATION_REPORT.md](../phases/phase-09/IMPLEMENTATION_REPORT.md).
- **Verdict:** **IMPLEMENTED — NOT OWNER-ACCEPTED**.

## Phase 9 Central Notification System — documentation-only evidence (2026-12-02) [fresh]

- **Mission type:** documentation only. No PHP/JS/TS/CSS/migration/test/build
  change; no dependency, browser, service or infrastructure installed.
- **Backup:** `p9-docs-20261202-133756` (7 files, 247,755 bytes); creation-time
  self-compare `same=7 bad=0 missing=0`.
- **New documentation (6 files, `docs/phases/phase-09/`):**
  PRODUCT_SPECIFICATION.md, ARCHITECTURE.md, ACCEPTANCE_CRITERIA.md,
  DECISIONS.md, IMPLEMENTATION_READINESS.md, TRACEABILITY_MATRIX.md.
- **Updated documentation (7 files):** ROADMAP.md, PROJECT_STATUS.md,
  DECISIONS.md, CHANGELOG.md, QA_EVIDENCE.md, docs/decisions/open-decisions.md,
  docs/decisions/p9-scope-reconciliation.md.
- **Traceability verification (documentation check, not runtime):** 181
  normative requirement IDs; 191 acceptance-criteria IDs; every normative
  requirement appears in the matrix; every criterion is referenced by the
  matrix; internal links resolve (0 broken); all six files are UTF-8 without
  BOM and LF-terminated. (Corrected by the 2026-12-02 reconciliation from the
  earlier 174/189 counts; the 7 omitted IDs were `P9-I18N-01…07`.)
- **Not executed:** no PHP/JS/Cypress/PHPUnit/live test was run for this
  documentation mission; Phase 9 implementation has not started. No
  implementation evidence exists or is claimed.
- **Verdict:** **DOCUMENTATION COMPLETE — TECHNICAL DECISIONS REQUIRED**; not
  owner-accepted.

## Phase 9 — product-decision finalization (2026-12-03) [fresh]

- **Mission type:** documentation only. No PHP/JS/TS/CSS/migration/test/build
  change; no dependency, browser, service or infrastructure installed; no Git
  command.
- **Backup:** `p9-podecisions-20261203-171752` (14 files, 504,618 bytes);
  creation-time self-compare `same=14 bad=0 missing=0`.
- **Decisions recorded:** `PO-DEC-01…07` approved as `P9-PO-23…29`; all seven
  former product questions (`P9-PQ-01…04d`) closed. Prior 22 decisions unchanged;
  total 29 approved.
- **Engineering:** 4 former Group A sub-decisions resolved by PO decisions; 17
  Group B sub-decisions resolved as `ER-01…ER-15`; `TD-07b` remains deferred on
  the `wp_mail` baseline.
- **Counts:** 181→**188** normative requirements; 191→**199** acceptance
  criteria. Traceability: all 188 requirements mapped, all 199 criteria traced,
  0 gaps.
- **Not executed:** no PHP/JS/Cypress/PHPUnit/live test was run for this
  documentation mission; Phase 9 implementation has not started.
- **Verdict:** **DESIGN-READY — IMPLEMENTATION NOT AUTHORIZED**; remaining
  blockers are Product Owner authorization, deferred `TD-07b` and environment/test
  prerequisites.

## Phase 9 — final decision classification (2026-12-03) [fresh]

- **Mission type:** documentation only. No PHP/JS/TS/CSS/migration/test/build
  change; no dependency, browser, service or infrastructure installed.
- **Backup:** `p9-classify-20261203-155642` (13 files, 475,098 bytes);
  creation-time self-compare `same=13 bad=0 missing=0`.
- **Classification applied:** the Product Owner retained `PO-DEC-01…07` as the
  seven required Product Owner decisions. `PO-DEC-08` (audit protection level)
  was reclassified as engineering-resolvable (`P9-TD-11b`, Group B);
  `PO-DEC-09` (Email read-state UI) as an engineering/UI decision (`P9-TD-04b`,
  Group B); `PO-DEC-10` (email provider selection) as a deferred operational
  decision (`P9-TD-07b`). The optional consent/opt-in proposal remains outside
  approved requirements and acceptance criteria.
- **Counts (unchanged by classification):** 181 normative requirements, 191
  acceptance criteria, 22 approved Product Owner decisions. TD sub-decisions: 4
  Group A + 17 Group B + 1 deferred operational. Seven open product questions
  (`P9-PQ-01, -02, -03, -04a…04d`).
- **Not executed:** no PHP/JS/Cypress/PHPUnit/live test was run for this
  documentation mission; Phase 9 implementation has not started.
- **Verdict:** **RECONCILIATION COMPLETE — PRODUCT OWNER DECISIONS STILL
  REQUIRED**; not implementation-ready.

## P8-D10 mission — documentation-only compare (2026-11-20) [fresh]

| Item | Result |
|---|---|
| Baseline | `p8d10-docs-20261120-095532` — **88,617 files / 405,271,658 bytes**; self-compare `missing=0 mismatch=0 extra=0` → **VERIFIED** |
| Full-tree SHA-256 compare after the documentation edits | **baseline=88,617 changed=12 missing=0 added=2** |
| Changed (12) | `ARCHITECTURE.md`, `CHANGELOG.md`, `DECISIONS.md`, `GOVERNANCE.md`, `PROJECT_STATUS.md`, `QA_EVIDENCE.md`, `README.md`, `ROADMAP.md`, `docs/decisions/p8-d9-principal-entity-delegation.md`, `docs/decisions/p8-scope-proposal.md`, `docs/decisions/p82-scope-correction.md`, `docs/testing/test-matrix.md` |
| Added (2) | `docs/decisions/p8-d10-principal-cardinality.md`, `docs/decisions/p82-final-proposal.md` |
| Non-documentation paths changed | **NONE** — no `src/**`, `tests/**`, `frontend-*/**`, `build/**`, `vendor/**`, `node_modules/**`, package/composer/config/lockfile, database or `.git/**` path appears in the compare. `.git/index` is unchanged (no Git command was executed in this mission) |
| Implementation evidence | **NONE, by design** — no Principal entity, cardinality enforcement, delegation service, capability, role, schema, migration or Phase 8.2 code was created; the change is documentation and governance only |
| Tests run in this mission | **None required** — documentation-only change (test matrix: "Documentation-only change → No test required"). No acceptance criterion in the final proposal was executed; all are marked NOT EXECUTED |
| Link check | 255 relative documentation links checked (final run, after this section was added) across the 14 edited/new documents, **0 missing** |
| Table check | 0 malformed markdown table rows across the 14 edited/new documents |

The compare above ran after all substantive documentation edits; the only
subsequent change is the insertion of this evidence table itself (also
documentation, inside `QA_EVIDENCE.md`).

## P8-D9 Principal-entity mission — documentation-only compare (2026-11-19) [fresh]

| Item | Result |
|---|---|
| Baseline | `p8d9-docs-20261119-120624` — **88,616 files / 405,218,376 bytes**; self-compare `missing=0 mismatch=0 extra=0` → **VERIFIED** |
| Full-tree SHA-256 compare after the documentation edits | **baseline=88,616 changed=11 missing=0 added=1** |
| Changed (11) | `ARCHITECTURE.md`, `CHANGELOG.md`, `DECISIONS.md`, `GOVERNANCE.md`, `PROJECT_STATUS.md`, `QA_EVIDENCE.md`, `README.md`, `ROADMAP.md`, `docs/decisions/p8-scope-proposal.md`, `docs/decisions/p82-scope-correction.md`, `docs/testing/test-matrix.md` |
| Added (1) | `docs/decisions/p8-d9-principal-entity-delegation.md` |
| Non-documentation paths changed | **NONE in the documentation tree** — no `src/**`, `tests/**`, `frontend-*/**`, `build/**`, `vendor/**`, `node_modules/**`, package/composer/config/lockfile or database path appears in the compare. `.git/index` did change (stat-cache refresh by that mission's own `git status`); see "Git metadata observation after the P8-D9 mission" below. No Git content/history change is claimed as verified |
| Implementation evidence | **NONE, by design** — no Principal entity, grant, delegation/revocation service, capability, role, schema or migration was created; the change is documentation and read-only architecture analysis only |
| Tests run in this mission | **None required** — documentation-only change (test matrix: "Documentation-only change → No test required"). Historical 8.2 suites are not re-claimed as Principal/authorization proof; the missing Principal/delegation suite is recorded as a gap in [docs/testing/test-matrix.md](./test-matrix.md) |
| Link check | 195 relative documentation links checked (final run, after this section was added) across the 12 edited/new documents, **0 missing** |
| Table check | 0 malformed markdown table rows across the 12 edited/new documents |

## Git metadata observation after the P8-D9 mission (clarified 2026-11-20)

This subsection records evidence only. **No Git command was executed and no
`.git` file was modified in the P8-D10 mission.** It exists because the
P8-D9 report noted that `.git/index` stat-cache metadata had changed while
claiming no Git-content or history change.

| Item | Evidence |
|---|---|
| What was observed | `.git/index` last-write time `2026-11-20 13:00:14` (the `.git` directory carries the same time), after the P8-D9 mission's backup (2026-11-19 12:06:24). |
| Baseline record | The P8-D9 manifest recorded `.git/index` as SHA-256 `64FD64B37365A30A2F6D8F6FE98882CA900C55955CE7815027EDA52BB8FC6254`, **11,049,374 bytes**. |
| Current record | `.git/index` is SHA-256 `3DC029430C55F1BBAA87FFB7B016947402C77230025F2AA1772D6DE0E1E95E89`, **11,049,374 bytes** — same size, different hash. |
| Why the P8-D9 compare did not list it | The full-tree compare was started before the `git status` invocation and traverses/hashes the tree once; it had already hashed `.git/index` when the index was refreshed, so its `changed=11` list contained documentation files only. This is an inference from execution order, not a byte-level proof. |
| Established cause | The P8-D9 mission executed `git status --porcelain=v1` (recorded in its transcript and in its QA note). `git status` refreshes the index stat cache and rewrites `.git/index` when cached stat data is stale. This was a **direct** Git invocation by that mission, not an indirect side effect of documentation tooling. |
| Content/history effect | No `add`, `commit`, `checkout`, `reset`, `restore` or `stash` was run. A stat-cache refresh does not stage content or move `HEAD`; the index entry set is expected to be unchanged. **This expectation is not verified here**, because verification would require Git commands, which this mission forbids. |
| What remains unknown | The exact previous index bytes (only hash and size were recorded); whether any index entry beyond stat data changed; whether any other process (editor, IDE, filesystem tooling) also touched the file. |
| Current handling | No repair was attempted; `.git` was not modified in the P8-D10 mission. The new baseline `p8d10-docs-20261120-095532` includes `.git` and captures the current index hash. |

## Phase 8.2 correction mission — documentation-only compare (2026-11-19) [fresh]

| Item | Result |
|---|---|
| Baseline | `p82-correct-docs-20261119-105433` — **88,615 files / 405,147,526 bytes**; self-compare `missing=0 mismatch=0 extra=0` → **VERIFIED** |
| Full-tree SHA-256 compare after the documentation edits | **baseline=88,615 changed=10 missing=0 added=1** |
| Changed (10) | `ARCHITECTURE.md`, `CHANGELOG.md`, `DECISIONS.md`, `GOVERNANCE.md`, `PROJECT_STATUS.md`, `QA_EVIDENCE.md`, `README.md`, `ROADMAP.md`, `docs/decisions/p8-scope-proposal.md`, `docs/testing/test-matrix.md` |
| Added (1) | `docs/decisions/p82-scope-correction.md` |
| Non-documentation paths changed | **NONE** — no `src/**`, `tests/**`, `frontend-*/**`, `build/**`, `vendor/**`, `node_modules/**`, package/composer/config/lockfile path appears in the compare |
| Tests run in this mission | **None required** — documentation-only change (test matrix: "Documentation-only change → No test required"). The 8.2 results above are preserved historical execution evidence; they are not re-claimed as identity/authorization proof (see the validity boundary above). |
| Link check | 162 relative documentation links checked, **0 missing** |
| Table check | 0 malformed markdown table rows across the edited documents |

## Phase 8.4 client own-orders surface battery (2026-12-01) [fresh]

**Scope:** P8-D2; independent `synergy-client` My Account endpoint and one
new READABLE route `GET /portal/client-orders` in the existing
`sma-commercial/v1` namespace. §7-T4 treatment:
[p84-t4-client-attribution-status.md](../decisions/p84-t4-client-attribution-status.md).
Full report: [p84-implementation-report.md](../decisions/p84-implementation-report.md).

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 + 7.4.33 | Phase 8.4 isolation suite | `php tests/unit/run-p84-client.php` | **12/12 PASS on BOTH runtimes** — identity matrix (guest/unknown/admin/vendor/seller/Representative/Marketer excluded), vendor-capability exclusion, own-order projection, spoofed-identity refusal, unavailable order store fail-closed, factual attribution statuses (attributed/voided/refund/no-record/conflict-only/two-status ambiguous), single READABLE route + gate, request-scope immunity, three-field allow-list, host menu/mount/CTA dedup, legacy CTA suppression, scoped assets/localization/RTL. |
| PHP 8.2.27 + 7.4.33 | static security harness | `php tests/security-phase1-static.php` | **580/580 PASS on BOTH runtimes, 0 failures**. Adds 41 Phase 8.4 assertions: audience exclusions, buyer-scoped projection, 8.1 ownership re-check, factual attribution rule, READABLE single route, customer gate, session-only scope, unchanged six-route controller, CTA dedup ordering, boot/rest wiring order, RTL mirror, client i18n parity. |
| PHP 8.2.27 + 7.4.33 | Phase 8.1 access suite | `php tests/unit/run-p81-access.php` | **22/22 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | Phase 8.2 portal suite | `php tests/unit/run-p82-portal.php` | **37/37 PASS on BOTH runtimes** (six-route inventory and plain-customer `null` identity unchanged). |
| PHP 8.2.27 + 7.4.33 | Principal suite | `php tests/unit/run-p82-principal.php` | **17/17 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | real-Dokan adapter scenarios | `php tests/unit/run-p82-dokan-adapter.php` | **5/5 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | Phase 8.3 financial suite | `php tests/unit/run-p83-financials.php` | **15/15 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | commercial regression spot-check | `run-commercial-security.php`, `run-commercial-woo-lifecycle.php` | **16/16 and 8/8 PASS on BOTH runtimes**. |
| Node 26 / webpack 5.112.2 | production build | `npm run build` | **PASS** — `sma-admin` cached/unchanged; `sma-portal` emitted `js/sma-portal.c9ef92195a58baf45dc7.js`, `css/sma-portal.4c8b9564911e4e329719.css`, `css/sma-portal.rtl.css`. |
| ESLint | portal sources | `npx eslint frontend-portal` | **PASS, exit 0.** |
| Cypress 15.17 / Electron 138 | component battery | `npm run test:cypress:component` | **199/199 PASS across 31 specs** (191 prior + 8 new client cases); `portal-screens.cy.jsx` **22/22** unchanged. |
| WordPress 7.1.5 / WooCommerce 10.4.3 / PHP 8.2.27 | live read-only probe | `wp eval-file` | Class load true for all five new classes; `/sma-commercial/v1/portal/client-orders` registered; the six accepted routes unchanged; guest **401** (`unauthenticated`); administrator **403** (`no_client_identity`). No data written. |
| Cypress E2E | client E2E | `npm run test:cypress:e2e` | **NOT EXECUTED** — no authorized `SMA_E2E_BASE_URL`; specs self-skip and are never counted as passing. |

## Phase 8.5 existing-notifications display battery (2026-12-01) [fresh]

**Scope:** P8-D6; one new READABLE route `GET /portal/notifications` in the
existing `sma-commercial/v1` namespace, display-only. Factual T5 boundary:
[p85-t5-notification-source.md](../decisions/p85-t5-notification-source.md).
Full report:
[p85-implementation-report.md](../decisions/p85-implementation-report.md).

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 + 7.4.33 | Phase 8.5 notifications suite | `php tests/unit/run-p85-notifications.php` | **18/18 PASS on BOTH runtimes** — no-source/content-free-ledger/contract-unavailable/source-unavailable/`no_identity` states; ledger read never mutates; closed 5-key content-free shape with `items: []`; no mutation/registration surface; `NotificationRecord` exposes no content/recipient accessor; exactly one READABLE `/portal/notifications` route; guest 401 + non-audience 403 `no_identity`; honest unavailable for Representative/Marketer; unresolved Principal fails closed; request params cannot scope/leak; cross-user projections share no content; `notifications` additive to both accepted role section arrays. |
| PHP 8.2.27 + 7.4.33 | static security harness | `php tests/security-phase1-static.php` | **620/620 PASS on BOTH runtimes, 0 failures** (584 prior + 36 new Phase 8.5 pins). Adds: empty allow-list, honest read-only service with closed reasons and no Principal widening, no engine registration surface, single READABLE route + participant gate, server-side identity/Principal guard, request-ignoring callback, accepted six-route controller still six routes, additive context sections, wiring order, no pre-registered template/trigger/delivery, display-only screen with no transport/mutation, API facade, app section, en/fa keys. |
| PHP 8.2.27 + 7.4.33 | Phase 8.1 access suite | `php tests/unit/run-p81-access.php` | **22/22 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | Phase 8.2 portal suite | `php tests/unit/run-p82-portal.php` | **37/37 PASS on BOTH runtimes** (six-route inventory unchanged; `notifications` additive section assertions green). |
| PHP 8.2.27 + 7.4.33 | Principal suite | `php tests/unit/run-p82-principal.php` | **17/17 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | real-Dokan adapter scenarios | `php tests/unit/run-p82-dokan-adapter.php` | **5/5 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | Phase 8.3 financial suite | `php tests/unit/run-p83-financials.php` | **15/15 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | Phase 8.4 client suite | `php tests/unit/run-p84-client.php` | **12/12 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | `run-core-notifications.php` | engine contract | **15/15 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | `run-commercial-financial.php` | financial containment | **9/9 PASS on BOTH runtimes** (unchanged). |
| Node 26 / webpack 5.112.2 | production build | `npm run build` | **PASS** — `sma-portal` emitted `js/sma-portal.088bb5be20e0f7bbe103.js`, `css/sma-portal.4c8b9564911e4e329719.css`, `css/sma-portal.rtl.css`; `AgentPortalAssets::build_manifest()` discovers the new hashed JS/CSS/rtl. |
| ESLint | changed/added portal sources | `npx eslint frontend-portal/src/screens/NotificationsScreen.jsx frontend-portal/src/api.js frontend-portal/src/app/PortalApp.jsx` | **PASS, exit 0.** |
| Cypress 15.17 / Electron | new notifications component spec | `npx cypress run --component --browser electron --spec cypress/components/portal-notifications.cy.jsx` | **12/12 PASS** — honest unavailable, missing source ≠ empty, explicit empty, refusal of a non-empty payload (no `SECRET-*` text, no list items), GET + nonce + no scope query, no mutation affordance, terminal 403 denial, permission/session/network errors, retry recovery, fa RTL ↔ en LTR switch. |
| Cypress 15.17 / Electron | full component battery | `npx cypress run --component --browser electron` | **211/211 PASS across 32 specs** (199 prior + 12 new); `portal-screens.cy.jsx` **22/22** and `client-portal.cy.jsx` **8/8** unchanged. |
| WordPress 7.1.5 / WooCommerce 10.4.3 / PHP 8.2.27 | live read-only probe | `wp eval-file` + `rest_api_init` route dump | **PASS** — `/sma-commercial/v1/portal/notifications` registered as **GET** alongside the six accepted routes and the 8.4 client route (all GET). No `%notif%` tables/post types/user meta/post meta; only WooCommerce admin notice options; Dokan installed but **inactive**. No data written. |
| Cypress E2E | notifications E2E | `npm run test:cypress:e2e` | **NOT EXECUTED** — no authorized `SMA_E2E_BASE_URL`; specs self-skip and are never counted as passing. |
| Live positive notification read | — | — | **NOT EXECUTED / IMPOSSIBLE TODAY** — no per-user notification source exists; the typed `unavailable` projection is the verified outcome. No record was seeded or simulated. |
| Pre-change backup | SHA-256 manifest | `_backups/p85-notifications-20261201-153517` | **36/36 manifest rows, `badBackup=0`**; post-mission `changed=14`, `same=20`, `missing=2` (superseded hashed JS pair), build 22→22. |

**Security/isolation summary:** the accepted participant pipeline is re-used
(authenticated transport → Representative/Marketer identity → server-side
Principal). Guest → 401; Administrator/vendor/plain user/non-active Marketer
→ 403 `no_identity`; unresolved Principal fails closed. No request parameter,
recipient hint or Principal value can widen the projection; the response key
set is exactly `read_only/status/reason/items/total` with `items: []`, and no
title/body/payload/recipient/email is ever exposed. No mutation, no engine
registration, no storage/queue/worker/delivery.

**Verdict:** **READY FOR OWNER ACCEPTANCE** — no owner acceptance is claimed;
§7-T5 remains owner-unresolved.

## Phase 9 — scope reconciliation (2026-12-02) [fresh]

> **Historical note:** this section records the earlier scope-reconciliation
> mission. It was superseded by the Phase 9 Central Notification System
> documentation mission above (product scope documented; implementation still
> NOT started). The statements below describe the state at that earlier gate.

**No Phase 9 tests were executed because no Phase 9 implementation exists.**
The Product Owner authorized *starting* Phase 9, but `ROADMAP.md` records
**"No scope authorized"**, no Phase 9 specification/acceptance criteria exist,
and T5 remains owner-unresolved. Per the mission's scope discipline, no
notification capability was invented or implemented. Full record:
[p9-scope-reconciliation.md](../decisions/p9-scope-reconciliation.md).

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| — | Phase 9 implementation | — | **NOT EXECUTED** — no authorized scope; no code exists |
| — | Phase 9 live / Cypress / E2E | — | **NOT EXECUTED** — same |
| PHP 8.2.27 + 7.4.33 | accepted baseline (unchanged) | Phase 8.6 battery | **remains valid** (38/38 runners, 625/625 static, 212/212 components); no Phase 9 code to regress |

**Verdict:** **NOT READY FOR OWNER ACCEPTANCE** — blocked on the owner
decisions P9-R1 / P9-D1…P9-D8.

## Phase 8.6 hardening & final QA battery (2026-12-02) [fresh]

**Scope:** §8.6 hardening across the whole Phase 8 portal surface; no new
business decision. Full report:
[p86-implementation-report.md](../decisions/p86-implementation-report.md).

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 + 7.4.33 | full unit battery (framework-free) | `tests/unit/run-*.php` (38 scripts) | **38/38 exit 0 on BOTH runtimes; 2,158 assertions each, 0 failures.** `run-admin-app-rest.php` is now **19/19** after the harness parity fix (was the only pre-existing failure at 18/19). |
| PHP 8.2.27 + 7.4.33 | static security harness | `php tests/security-phase1-static.php` | **625/625 PASS on BOTH runtimes, 0 failures** (620 prior + 5 Phase 8.6 pins: `access.online`/`access.offline` in both catalogs + the supervision access-mode translation call). |
| PHP 8.2.27 + 7.4.33 | Phase 8.2 portal suite | `run-p82-portal.php` | **37/37 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | Principal suite | `run-p82-principal.php` | **17/17 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | Phase 8.3 financial suite | `run-p83-financials.php` | **15/15 PASS on BOTH runtimes** (read-only double refuses `exec`/`begin`). |
| PHP 8.2.27 + 7.4.33 | Phase 8.4 client suite | `run-p84-client.php` | **12/12 PASS on BOTH runtimes** (forged identity rejected; own orders `[1002,1001]`; one READABLE route behind `require_customer`). |
| PHP 8.2.27 + 7.4.33 | Phase 8.5 notifications suite | `run-p85-notifications.php` | **18/18 PASS on BOTH runtimes** (typed unavailable, `items: []`, refusal of non-empty payload). |
| PHP 8.2.27 + 7.4.33 | PHPUnit unit track | `vendor/bin/phpunit --testsuite unit` | **OK (18 tests, 18 assertions)** on both runtimes. |
| PHP 8.2.27 | PHPUnit integration track | `vendor/bin/phpunit --testsuite integration` | **BLOCKED** — 34 tests skipped, 0 assertions; requires `SMA_TESTS_WP=1` + isolated WP DB. Never a pass. |
| Cypress 15.17 / Electron | full component battery | `npx cypress run --component --browser electron` | **212/212 PASS across all specs**, 0 failing; `portal-screens.cy.jsx` **23/23** (new Offline regression), `portal-notifications.cy.jsx` 12/12, `client-portal.cy.jsx` 8/8. |
| Cypress 15.17 / Electron | E2E gate-run | `npx cypress run --e2e --browser electron` | **NOT EXECUTED** — 22 tests, 22 pending self-skips, 0 passing; no `SMA_E2E_BASE_URL`. |
| Node 26 / webpack 5.112.2 | production build | `npm run build` | **PASS** — `js/sma-portal.c3bb4487ce4a9c65c045.js` (250,406 B), `css/sma-portal.4c8b9564911e4e329719.css`, `css/sma-portal.rtl.css`; `build_manifest()` discovers all three; bundle contains `Offline`/`آفلاین`/`access.offline`. |
| ESLint | admin + portal | `npm run lint` | **exit 0, 0 errors** (9 pre-existing admin warnings, unrelated). |
| WordPress 7.1.5 / WooCommerce 10.4.3 / PHP 8.2.27 | live read-only probe | `wp eval-file` + `rest_api_init` route dump | **PASS** — exactly **8 GET-only** portal routes with permission callbacks; guest **401 `unauthenticated`**; Administrator **403 `no_identity`** (participant) / **403 `no_client_identity`** (client); HPOS **enabled** (created=yes, sync=no); Dokan **inactive**; 1 Principal row, 0 admin associations, 1 audit row, schema/migration v1; actors 1 admin / 0 representatives / 0 customers. No data written. |
| Localization | en/fa parity | catalog compare | **181/181 keys each, 0 missing**; `access.offline` en `Offline`, fa `آفلاین`. |
| Pre-change backup | SHA-256 manifest | `_backups/p86-hardening-20261201-165617` | **76/76 manifest rows; `badBackup=0`**; post-mission `same=70`, `changed=4`, `missing=2` (superseded hashed JS pair). |

**Security/isolation summary:** Administrator is never an implicit Principal
(live 403 `no_identity`); the Principal and identity are resolved server-side;
client ownership cannot be spoofed (forged identity rejected, buyer id never a
request value); financials are read-only/own-scope (read-only double refuses
writes); notifications stay unavailable without a recipient-specific source;
no portal route mutates; all failures fail closed.

**Verdict:** **READY FOR OWNER ACCEPTANCE** — no owner acceptance is claimed;
all deferred obligations (8.2 AC-16/A10/A11, P7 durable journal, Dokan-present,
Cypress E2E, 8.4 live positive client order, 8.5 T5, Phase 4.7 ledger) remain
preserved and open.

## Phase 8.3 read-only financial visibility battery (2026-11-30) [fresh]

**Scope:** P8-D3, Representative/Marketer audience only (P8-D7); one new
READABLE route `GET /portal/financials` in the existing `sma-commercial/v1`
namespace. Authoritative mapping:
[p83-t3-ledger-mapping.md](../decisions/p83-t3-ledger-mapping.md). Full report:
[p83-implementation-report.md](../decisions/p83-implementation-report.md).

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 + 7.4.33 | static security harness | `php tests/security-phase1-static.php` | **539/539 PASS on BOTH runtimes, 0 failures**. Includes the six-route READABLE pin, `require_participant` on every portal route, the financial service in the read-only loop, no financial-mutation calls, no customer-contact getters, the party-scoped callback pin, lazy durable-provider wiring and the exact-decimal screen pin. |
| PHP 8.2.27 + 7.4.33 | Phase 8.3 isolation suite | `php tests/unit/run-p83-financials.php` | **15/15 PASS on BOTH runtimes** — own exact multi-currency projection, paid-state filtering, representative allow-list aggregation, negative balance, idle durable zero, cross-user leakage, cross-Principal withholding, clean multivendor zero, durable unavailable, durable storage failure, unreadable amount, unsupported currency, missing identity, controller own-scoping, six-route inventory. |
| PHP 8.2.27 + 7.4.33 | Phase 8.2 portal suite | `php tests/unit/run-p82-portal.php` | **37/37 PASS on BOTH runtimes** (six-route inventory + financials sections for both roles; all prior 8.2 cases unchanged). |
| PHP 8.2.27 + 7.4.33 | Principal suite | `php tests/unit/run-p82-principal.php` | **17/17 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | real-Dokan adapter scenarios | `php tests/unit/run-p82-dokan-adapter.php` | **5/5 PASS on BOTH runtimes** (unchanged). |
| PHP 8.2.27 + 7.4.33 | commercial/financial suites | `run-commercial-*.php`, `run-core-financial*.php`, `run-commission-regression.php` | **ALL GREEN on BOTH runtimes**: affiliates 14/14, attribution 11/11, commission 20/20, financial 9/9, marketers 15/15, representatives 17/17, security 16/16, woo-lifecycle 8/8, commission-regression 16/16, core-financial 18/18, durable 175/175, journal 497/497, p72 450/450, p73 266/266, p74 294/294. |
| PHP 8.2.27 + 7.4.33 | full unit battery | `tests/unit/run-*.php` (36 scripts) | **35/36 exit 0 on BOTH runtimes; 1 pre-existing harness failure** — `run-admin-app-rest.php` 18/19 (`Class "SMA\AdminApp\PrincipalAdminApi" not found`). Neither `AdminRestApi.php` (last modified 2026-11-27), `PrincipalAdminApi.php` nor `tests/unit/support/admin-app-rest-case.php` (2026-11-05) is in the 8.3 change set or backup; the harness never requires the class that Phase 8.2 added to `AdminRestApi::register_routes`. Identical failure on both runtimes. **Not a Phase 8.3 regression.** |
| PHP 8.2.27 | aggregator + PHPUnit-mode contract | `tests/unit/run.php`, `tests/verify-phpunit-modes.php` | **18/18 PASS** and **5/5 PASS**, exit 0. |
| PHP 8.2.27 | syntax | `php -l` on all changed/new PHP | PASS (no syntax errors). |
| Node 26 / webpack 5.112.2 | production build | `npm run build` | **PASS** — `sma-admin` compiled successfully (admin hashes unchanged by the cached build); `sma-portal` emitted `js/sma-portal.58be8604e41b43e9bfaf.js` (239,280 B), `css/sma-portal.4c8b9564911e4e329719.css` (8,386 B), `css/sma-portal.rtl.css` (8,386 B). |
| ESLint | portal sources | `npx eslint frontend-portal/src` | **PASS, exit 0.** |
| Cypress 15.17 / Electron 138 | component battery | `npm run test:cypress:component` | **191/191 PASS across 30 specs** (185 prior + 6 new financial cases); `portal-screens.cy.jsx` **22/22**. One earlier full run hit transient Electron/`verifications-jest` flakes; both specs passed alone and the clean full re-run was 191/191. |
| Cypress E2E | portal E2E | `npm run test:cypress:e2e` | **NOT EXECUTED** — no authorized `SMA_E2E_BASE_URL`; specs self-skip and are never counted as passing. |
| Live WP 7.1.5 / Woo 10.4.3 / PHP 8.2.27 | `wp eval-file` runtime probe | route inventory + projection | **PASS** — `sma-commercial/v1/portal/financials` registered as **GET** with `require_participant`; portal route count **6**; the projection returns the exact 12-key read-only shape; an administrator identity returns `unavailable`/`no_identity`. **Live durable journal tables are ABSENT**, so the real payable read returns `null` and the projection correctly reports `durable_unavailable` (no fabricated zero) — a documented environment prerequisite, not a code defect. |
| Pre-change backup | SHA-256 manifest | `_backups/p83-financial-20261129-142559` | **84/84 files verified OK** (18 existing files + 66 `build/**`), `missing=0 mismatch=0`; manifest `SHA256-MANIFEST.csv`. |

**Security/isolation summary:** own-only reads; cross-user and cross-role
reads fail closed; beneficiary id never request-derived; no mutation route;
no admin-wide collection; cross-Principal span withholds every aggregate;
durable-unavailable and unreadable-amount conditions withhold amounts while
keeping own history. No customer contact, contract terms, provider evidence,
payment internals or actor ids are exposed (recursive allow-list assertion in
the isolation suite).

**Verdict:** **READY FOR OWNER ACCEPTANCE** — no owner acceptance is claimed.

## Milestone 8.2 vendor portal battery (2026-11-18) [fresh]

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 + 7.4.33 | static security harness | `php tests/security-phase1-static.php` | **447/447 PASS both runtimes** (429 prior + 4 passes from the Phase-1.4 whole-src credential tripwire, which scores 2 passes per clean file and now covers the two new `src/Portal/*.php` files, + 14 passes from 13 new P8.2 assertion call sites — 12 single-pass assertions + 1 `check_function` site scoring 1 + 1 closure. Fully reconciled: 429 + 4 + 14 = 447) |
| PHP 8.2.27 + 7.4.33 | Phase 8.2 vendor portal suite | `php tests/unit/run-p82-portal.php` | **22/22 PASS on BOTH runtimes** — endpoint registers unconditionally on `EP_ROOT\|EP_PAGES` + runs at most once per rewrite marker, query var, menu matrix (guest/customer/representative/plain admin unchanged; seller appended last; non-array passthrough), mount node only for sellers, scoped asset enqueue (portal view of My Account only; RTL mirror only on RTL sites; WC-absent and missing-artifact fail-safe), runtime config targets the EXISTING `sma-commercial/v1`, `/me/products` route shape + `require_participant` gate, guest 401 at transport + 403 at callback, non-sellers incl. plain admin 403, two-vendor author scoping, seller-capable admin sees only own products, drafts/pages/financial fields excluded, gateway fail-safe for invalid actors, legacy `RepresentativeDashboard` coexistence + ordering (P8-D5) |
| PHP 8.2.27 + 7.4.33 | **full unit battery — ALL 34 runner scripts** | `tests/unit/run*.php` | **34/34 exit 0 on BOTH runtimes** (33 prior + `run-p82-portal.php`); P7.1–P7.4 financial regression and the REP-WD-1 suite intact |
| PHP 8.2.27 + 7.4.33 | syntax | `php -l` on the 5 changed/new PHP files | PASS both runtimes |
| Node 26 / webpack 5.112.2 | production build | `npm run build` | **PASS** — admin + portal compilers both succeed; admin entry hashes byte-identical to the pre-mission build (`sma-admin.0876c5047346d0ed18bb.js`, `sma-admin.12f22d668183bd5c188d.css`); portal emits `build/portal-app/js/sma-portal.494c2dffd17ddaf0aff2.js`, `css/sma-portal.f65a85c9b0c0f9f858c7.css`, `css/sma-portal.rtl.css`, Vazirmatn fonts |
| ESLint 9 | JS lint | `npm run lint` | **0 errors** — 9 pre-existing warnings in `frontend-admin` (unchanged, out of scope); none in `frontend-portal` |
| Electron (Cypress 15.17.0) | component battery | `npx cypress run --component --browser electron` | **29 specs / 178 tests ALL PASS, exit 0** (27 prior specs + `portal-screens.cy.jsx` 12 + `portal-i18n.cy.jsx` 4) |
| Electron (Cypress 15.17.0) | E2E gate-run | `npx cypress run --e2e` | **NOT EXECUTED** — no `SMA_E2E_BASE_URL` in this environment; every spec SELF-SKIPS. Not simulated, never fake-passed |
| (env absent) | PHPUnit integration | `php vendor/bin/phpunit` | **BLOCKED** — no isolated WP env; skips cleanly, never fake-passed |
| (env absent) | real WooCommerce/Dokan integration | — | **BLOCKED / NOT EXECUTED — environment unavailable.** No WooCommerce page, My Account endpoint, Dokan seller page or live REST round-trip was exercised against a real WordPress instance in this mission. All portal/route evidence comes from the WP-free stub harness and the Cypress component harness with `cy.intercept`; it is never presented as real-infrastructure integration |

### P8.2 design notes recorded as evidence

- **Authorization is server-side at three independent layers:** the
  transport gate (`require_participant`), the callback capability gate
  (`synergyAgent` → `403 sma_commercial_forbidden`), and the ownership
  narrowing (author-scoped `get_posts`). The menu item and the asset
  enqueue are conveniences, never boundaries — pinned by
  `testProductsRouteRefusesGuestsAtTransportAndCallback` and
  `testSellerCapabilityNeverSubstitutesForOwnership`.
- **Cross-vendor isolation:** two seeded sellers with interleaved product
  ids; each receives only its own ids, and the symmetric assertion checks
  both directions plus the admin-owned and page-type rows.
- **P8-D3 (no financial data):** the gateway payload key set is asserted
  to be exactly `date/id/permalink/status/title`; the agreements screen
  never renders `terms`; Cypress asserts the rendered text cannot contain
  the seeded `987654` / `commission` markers.
- **P8-D5 (legacy coexistence):** the real `RepresentativeDashboard` and
  the portal are both booted; both menu filters stay registered and the
  composed order is legacy-prepended, portal-appended.
- **P8-D1 (Dokan optional):** `src/Portal/*.php` invoke no `dokan_*`
  function (static assertion); the only Dokan touchpoints in the plugin
  remain in `src/Plugin.php`.

### P8.2 evidence validity boundary (recorded 2026-11-19)

The 8.2 green results are preserved exactly as executed, but their
**authorization meaning** does not transfer to the clarified model:

- **Non-production identity fixture.**
  `tests/unit/run-p82-portal.php:139-147` seeds a plain Administrator
  **without** `synergyAgent`, a `seller` user **with** `synergyAgent`, and a
  `representative` role with **no capabilities at all**; `:163` seeds
  `representative_permitted_admin_roles` as a **top-level flat option**
  `['seller']`. Production is different in all four respects: `synergyAgent`
  is granted to `representative` + `administrator`
  (`src/Core/Identity/Roles.php:180-182`), Dokan's `seller` role does **not**
  carry it by default (live read-only inspection confirmed this), the
  `representative` role holds 21 capabilities, and the permitted-roles value
  lives inside the `synergy_representative_setting` option group
  (`src/functions.php:386`).
- **Masked option defect.**
  `tests/unit/support/commercial-wp-stubs.php:322-331` implements a
  2-argument `synergy_get_option()` that returns the raw option value, while
  the production signature is `synergy_get_option( $key, $group, $default =
  false )` (`src/functions.php:87`) reading a key **inside** a group array.
  The vendor-of-record path therefore never exercised production behavior
  (`C82-DEF-1`, below).
- **Consequence.** The 22/22 result is valid evidence that the implemented
  code paths behave as written (endpoint registration, menu matrix, route
  gating, author scoping, payload key set, legacy coexistence). It is **not**
  evidence that production identity or Vendor authorization is correct, and
  it must not be cited as such. A corrected suite must use
  production-faithful role fixtures (Representative + `synergyAgent`,
  Administrator + `synergyAgent`, Dokan `seller` without it, customer
  without it) and the 3-argument option stub.

### P8.2 recorded defect `C82-DEF-1` (not fixed)

| Item | Evidence |
|---|---|
| Defective call | `src/Commercial/Shared/CommercialGateway.php:498` — `synergy_get_option( 'representative_permitted_admin_roles', [] )` |
| Production signature | `src/functions.php:87` — `synergy_get_option( $key, $group, $default = false )` |
| Correct usage elsewhere | `src/functions.php:386` passes a real group |
| Consequence | Real `get_option( array() )` → `false`; `permittedSellerRoles()` → `[]`; `vendorOwnsProduct()` → always `false` |
| Masked by | 2-argument stub `tests/unit/support/commercial-wp-stubs.php:322-331` |
| Fix status | **Not fixed** — recorded corrective item; separate scope authorization required. Full assessment: [docs/decisions/p82-scope-correction.md](../decisions/p82-scope-correction.md) §6 |

### P8.2 live-tree reconciliation vs `p82-impl-20261117-231421` (full SHA-256 compare)

`changed=14`, `missing=0`, `added=44`, every path accounted for:

- **Changed (14)** — `src/Plugin.php` (portal property + post-`commercial_boot`
  wiring), `src/Commercial/Shared/CommercialGateway.php` (`vendorProducts()`),
  `src/Commercial/Shared/CommercialRestController.php` (`/me/products`),
  `tests/security-phase1-static.php` (P8.2 assertion block),
  `tests/unit/support/commercial-wp-stubs.php` (`author` arg + `get_data()`),
  `webpack.config.js` (two compilers), `cypress.config.js` (array guard),
  `eslint.config.js` + `package.json` (portal lint scope),
  `PROJECT_STATUS.md`, `ROADMAP.md`, `CHANGELOG.md`, `QA_EVIDENCE.md`,
  `docs/testing/test-matrix.md` (documentation).
- **Added (44)** — 2 `src/Portal/*.php`; 15 `frontend-portal/src/**`
  sources; 2 `tests/unit/**` files; 3 `cypress/**` files; 22
  `build/portal-app/**` artifacts (JS + LICENSE, hashed CSS, `.rtl.css`,
  18 Vazirmatn font files).
- **Zero unrelated paths, zero deletions.** Notably `build/admin-app/**`
  does **not** appear: the rebuilt admin bundle is byte-identical to the
  pre-mission artifacts (the two-compiler split did not disturb it).
- The compare's own output file was the only non-implementation path
  during the run; it was deleted immediately after, and the added set was
  re-derived from the manifest at the final tree state (88,615 live files
  = 88,571 baseline + 44), confirming the 14/0/44 verdict.

## CV-8.1 corrective verification battery (2026-11-17) [fresh]

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 + 7.4.33 | static security harness | `php tests/security-phase1-static.php` | **429/429 PASS both runtimes** (425 prior + 4 new CV-8.1 assertion call sites: core.access logging channel + fail-closed log message + two per-call Dokan guards; no new src files, so no tripwire delta. RED proven: live harness against a scratch copy of the pre-correction tree fails exactly those 4 assertions, exit 1) |
| PHP 8.2.27 + 7.4.33 | Phase 8.1 access & identity suite (extended) | `php tests/unit/run-p81-access.php` | **22/22 PASS on BOTH runtimes** (17 prior + 5 new CV-8.1 cases: resolver-wiring success is silent, wiring exception logged once with exception-class-only scrub-safe context, logging failure swallowed and never propagated, Dokan PARTIAL availability (guard function present, other two APIs missing) renders without fatal and skips the terms block, unexpected/incomplete Dokan form-data shapes (null/false/''/string/int/phone-only array) and empty/incomplete terms URLs render without fatal) |
| PHP 8.2.27 + 7.4.33 | **full unit battery — ALL 33 runner scripts** | `tests/unit/run*.php` | **33/33 exit 0 on BOTH runtimes** |
| PHP 8.2.27 + 7.4.33 | syntax | `php -l` on all 4 changed PHP files | PASS both runtimes |
| Electron (Cypress 15.17.0) | E2E gate-run | `npx cypress run --e2e` | **NOT EXECUTED** — no `SMA_E2E_BASE_URL` |
| (env absent) | PHPUnit integration | `php vendor/bin/phpunit` | **BLOCKED** — no isolated WP env |
| (env absent) | real WooCommerce/Dokan integration | — | **BLOCKED / NOT EXECUTED — environment unavailable** (all Dokan/WooCommerce evidence in this mission comes from the recorded stub/simulation harness, never claimed as real) |


## Phase 8.1 final QA battery (2026-11-17) [fresh — superseded counts; the CV-8.1 battery above re-ran the full set]

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 + 7.4.33 | static security harness | `php tests/security-phase1-static.php` | **425/425 PASS both runtimes** (403 prior + 16 new P8.1 assertion call sites; the +22 pass delta = +16 new sites + 6 from the Phase-1.4 whole-src credential tripwire, which scores 2 passes per clean file and now covers the 3 new `src/Core/Access/*.php` files — fully reconciled) |
| PHP 8.2.27 + 7.4.33 | Phase 8.1 access & identity suite | `php tests/unit/run-p81-access.php` | **17/17 PASS on BOTH runtimes** (registration discipline, unregistered types denied, order-store-unavailable fail-closed, client-order own/other/guest/missing, vendor-product own/other/non-product, anonymous UNAUTHENTICATED for all types, invalid refs, cross-user/cross-role matrix, withdraw_record contract unchanged, REAL `SMA\Plugin` boot wiring, Dokan-absent safety + Dokan-present rendering) |
| PHP 8.2.27 + 7.4.33 | **full unit battery — ALL 33 runner scripts** | `tests/unit/run*.php` | **33/33 exit 0 on BOTH runtimes** — P7.1–P7.4 financial regression intact, Phase 4/5/6 suites green, REP-WD-1 17/17, P8.1 suite 17/17 |
| PHP 8.2.27 + 7.4.33 | syntax | `php -l` on all 8 changed/new PHP files | PASS both runtimes |
| Electron (Cypress 15.17.0) | E2E gate-run | `npx cypress run --e2e` | **NOT EXECUTED** — no `SMA_E2E_BASE_URL` in this environment; every test would SELF-SKIP. Not simulated, never fake-passed |
| (env absent) | PHPUnit integration | `php vendor/bin/phpunit` | **BLOCKED** — no isolated WP env; skips cleanly, never fake-passed |

### P8.1 behavioral red/green (against the VERIFIED pre-change backup tree)

- **RED (PHP 8.2.27, backup tree `p81-impl-20261117-214009`):** the
  static-harness copy of the pre-change tree reported **403/403** — the
  16 new P8.1 assertions (Dokan `function_exists` guards in both
  callbacks, resolver-registry discipline, `client_order` /
  `vendor_product` contracts, boot wiring) did not exist and their
  expectations failed against the unguarded pre-change code.
- **GREEN (PHP 8.2.27 + 7.4.33, live tree):** 425/425 both runtimes.
- The backup-tree harness run itself re-verified the pre-change state:
  403 passed, 0 failed, exit 0.

## P7.5 final QA battery (2026-11-16/17) [fresh — superseded counts; the P8.1 battery above re-ran the full set]

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 + 7.4.33 | static security harness | `php tests/security-phase1-static.php` | **403/403 PASS both runtimes** (381 prior + 21 new P7.5 withdraw-surface assertions; RED pre-fix, GREEN post-fix) |
| PHP 8.2.27 + 7.4.33 | unit validation | `php tests/unit/run.php` | **18/18 PASS both** |
| PHP 8.2.27 + 7.4.33 | **full unit battery — ALL 32 runner scripts** | `tests/unit/run*.php` | **32/32 exit 0 on BOTH runtimes** — P7.1–P7.4 financial regression intact (p72/p73/p74/durable/journal suites), Phase 4/5/6 suites green, REP-WD-1 **17/17** (3 new P7.5-S5 cases) |
| PHP 8.2.27 + 7.4.33 | syntax | `php -l` on every changed PHP file | PASS |
| Electron (Cypress 15.17.0) | component battery | `npx cypress run --component --browser electron` | **27 specs / 162 tests ALL PASS, exit 0** (one environment-level false start — the Electron tab closed during the first launch; clean retry passed 100%) |
| Electron (Cypress 15.17.0) | E2E gate-run | `npx cypress run --e2e --browser electron` | NOT EXECUTED — without `SMA_E2E_BASE_URL` every test SELF-SKIPS (`cypress/support/e2e-gate.js`); gate-run recorded below |
| (env absent) | PHPUnit integration | `php vendor/bin/phpunit` | BLOCKED — skips cleanly until a dedicated WP env exists; never fake-passed |

### P7.5-S5 behavioral red/green (against the VERIFIED pre-fix backup tree)

- **RED (PHP 7.4.33, backup tree `p75-docs-20261116-165732`):** a
  non-numeric withdraw amount (`'not-a-number'`) produced NO error code
  (`p75_validation_result codes: []`) — the validation core silently
  ACCEPTED it (implicit numeric coercion → 0), after which the stored
  non-numeric meta reaches `number_format()` (fatal PHP 8 TypeError on the
  list/edit pages).
- **RED (PHP 8.2.27, backup tree):** the same input produced `codes:
  ["amount"]` only ACCIDENTALLY (non-numeric-string vs number comparison
  casts the number to string) — never by an actual numericity check.
- **GREEN (both runtimes, live tree):** the explicit scalar + `is_numeric`
  guard rejects both non-scalar and non-numeric amounts; legacy empty/'0'
  rejection and the balance decision are pinned unchanged (17/17).

### CV-8.1 behavioral red/green (against the VERIFIED pre-correction backup tree)

- **RED (PHP 8.2.27, scratch copy of backup tree `p81-cv-20261117-223220`
  + the live harness):** exactly the 4 new CV-8.1 assertions FAILED
  (`core.access` logging channel missing, fail-closed log message
  missing, `dokan_get_option` guard missing,
  `dokan_get_terms_condition_url` guard missing) — exit 1, 425 passed.
- **GREEN (PHP 8.2.27 + 7.4.33, live tree):** 429/429 both runtimes.

## Freshly verified runs (2026-11-16, Part A) [fresh]

| Runtime | Test type | Suite | Result |
|---|---|---|---|
| PHP 8.2.27 | static security harness | `php tests/security-phase1-static.php` | **381/381 PASS, exit 0** (superseded by the 403/403 P7.5 battery run) |
| PHP 8.2.27 | unit validation | `php tests/unit/run.php` | **18/18 PASS, exit 0** |
| (file census) | Cypress spec count | `cypress/components` + `cypress/unit` | **27 specs** (23 component + 4 unit); e2e: 9 specs |

### Static-harness count reconciliation (was a doc inconsistency)

`docs/testing/release-gates.md` gate 2 said "161 assertions" and
`docs/testing/test-matrix.md` said "173/173 (verified Phase 4.1)" — both
superseded: the harness grew with later phases and its live self-report is
authoritative (**447** as of the P8.2 battery 2026-11-18; 429 at the CV-8.1
battery 2026-11-17; 425 at the P8.1 battery; 403 at the P7.5 battery; 381
at Part A validation). The P8.1 delta was reconciled exactly: +16 new
assertion call sites + 6 extra passes from the Phase-1.4 whole-src
credential tripwire (2 passes per clean file × 3 new
`src/Core/Access/*.php` files). The CV-8.1 delta is exactly +4 call sites
(no new src files → no tripwire delta). The P8.2 delta is exactly +14
passes: 13 new call sites (12 single-pass assertions + 1 `check_function`
site scoring 1 + 1) plus 4 tripwire passes for the two new
`src/Portal/*.php` files → 429 + 4 + 14 = 447. Never record a stale
hard-coded count without a fresh run.

### Cypress component battery count reconciliation (resolved)

`docs/testing/release-gates.md` gate 9 said "9 specs / 25 tests" (stale).
**RESOLVED 2026-11-16/17:** 27 specs on disk (23 component + 4 unit) and a
real component run verified **162/162 tests passing, exit 0** — the
test-matrix 2026-11-09 consolidation record was accurate; the gate row was
stale. **Extended 2026-11-18 (P8.2):** the two new portal specs bring the
battery to **29 specs / 178 tests**, all passing in a real component run.
Both docs now agree.

## Prior-mission battery [history — to be re-run in the P7.5 battery]

Per the P74-D4 mission QA records (2026-11-16): all 31 unit runner scripts
in `tests/unit/` green on BOTH PHP 7.4.33 and 8.2.27, including
`run-core-financial-p72.php` (450), `run-core-financial-p73.php` (266),
`run-core-financial-p74.php` (294), durable-journal suite (497), durable
suite (175) and the full Phase 4/5/6 commercial suites. These counts are
carried from the mission report; the P7.5 final QA battery re-runs the
full set and supersedes this table.

## Standing evidence boundaries (honest scope)

1. **Simulator tier.** The P7.2/P7.3/P74-D3/P74-D4 lease/serialization
   tests run against the contract simulator (`tests/unit/support/p73-settlement-db.php`,
   loaded, never modified). This is SIMULATOR EVIDENCE ONLY — never
   real multi-process MySQL proof. That tier is DEFERRED.
2. **Payment provider.** Real payment-provider execution is BLOCKED / NOT
   EXECUTED (no approved provider/credentials/endpoints). The shipped
   adapter is the isolated, network-free `TestPaymentAdapter`. No
   real-money transactions.
3. **Integration suites.** PHPUnit integration tests skip cleanly until a
   dedicated WP+WooCommerce+Dokan environment exists (none does; Docker
   absent; live WAMP WordPress off-limits). Skips are never fake-passes.
4. **Cypress E2E.** Env-gated: without `SMA_E2E_BASE_URL` every test
   self-skips (`cypress/support/e2e-gate.js`), exit 0 with explicit skip
   reasons — reported NOT EXECUTED, never passing.
5. **PHPUnit default census.** Vendored PHPUnit 9.6.38; default run:
   Tests 52, Skipped 34, Assertions 18 (guarded by
   `tests/verify-phpunit-modes.php`).
6. **Out-of-repo findings.** SEC-006..011, SEC-013..017, SEC-019..021,
   D6/D9/D10/D12/D13 have authoritative write-ups OUTSIDE this repository —
   UNVERIFIED in-repo, no remediation evidence here. CRED-A/CRED-B owner
   rotation/revocation: status UNKNOWN (out of machine scope).

## Blocked / deferred register (current)

| Item | Status | Requirement to unblock |
|---|---|---|
| Real multi-process MySQL verification | DEFERRED | Separately authorized + properly provisioned environment |
| Real payment-provider execution | BLOCKED | Explicit provider + credential authorization (owner) |
| PHPUnit integration suite | BLOCKED (skips cleanly) | Isolated WP test env (Docker or manual isolated copy per `tests/integration/README.md`) |
| Cypress E2E | NOT EXECUTED (self-skip works) | Dedicated test WP via `SMA_E2E_BASE_URL` + credentials env |
| Credential rotation CRED-A/CRED-B | OPEN (owner-side) | Owner action outside this machine |
