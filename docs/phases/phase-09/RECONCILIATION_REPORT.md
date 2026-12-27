# Phase 9 — Central Notification System — Reconciliation Report

> **Mission type:** Documentation-only corrective reconciliation and product-decision finalization.
> **Status:** Reconciliation and finalization complete; **Phase 9 implementation is
> NOT authorized and NOT started.**
> **Date:** 2026-12-03 (final product-decision finalization; original reconciliation 2026-12-02).
> **Scope:** Phase 9 documents plus the minimum affected governance records.
> **Authority:** Product Owner Phase 9 documentation mission, the 22 approved
> decisions `P9-PO-01…P9-PO-22`, and the 2026-12-03 approval of `P9-PO-23…P9-PO-29`
> (`PO-DEC-01…07`). No approved decision was reopened or weakened.

---

## 1. Executive summary

A targeted, documentation-only reconciliation was performed on the existing
Phase 9 Central Notification System documentation. No application code, tests,
build configuration, dependencies, schemas, migrations or runtime behaviour were
touched, and no implementation was started.

The reconciliation:

1. Corrected the requirement count from **174 to 181**. The seven omitted IDs are
   `P9-I18N-01…P9-I18N-07`; they already existed in the Product Specification
   (§6.19) and the Traceability Matrix (§20). The error was a counting defect,
   not missing requirements.
2. Reconciled **PQ-06** so that it no longer reopens the approved Email read-state
   decision. The approved model is fixed; only UI presentation remains open.
3. Decomposed **PQ-04** into four independent questions (`P9-PQ-04a…04d`) and
   removed the bundled consent wording. **No consent requirement is approved or
   introduced.**
4. Made **Principal ownership**, **notification recipient** and **authorized
   viewer** explicit, independent concepts in the architecture, data model and
   audit model.
5. Classified all 15 technical decisions (`P9-TD-01…P9-TD-15`) into **Group A**
   (Product Owner approval) and **Group B** (engineering-resolvable), splitting
   mixed TDs into independently classified sub-decisions while preserving the
   original TD identifiers.
6. Applied the Product Owner's **final classification** of the decision register:
   ten proposed decisions became **seven required Product Owner decisions**
   (`PO-DEC-01…07`). `PO-DEC-08` (audit protection) reverted to a Group B
   engineering-resolvable decision (`P9-TD-11b`); `PO-DEC-09` (Email read-state
   UI) became a Group B engineering/UI decision (`P9-TD-04b`); `PO-DEC-10`
   (email provider selection) became a deferred operational decision
   (`P9-TD-07b`, no provider selected). The optional consent/opt-in proposal
   remains outside approved requirements and acceptance criteria.
7. Verified that all 22 approved Product Owner decisions remain intact.

**Finalization pass (2026-12-03):**

8. Recorded the Product Owner's approval of `PO-DEC-01…07` as `P9-PO-23…29`,
   preserving every qualification (Vendor independence from Dokan, provisional
   Administrator mapping, historical snapshots with current re-authorization,
   predefined categories with server-side category access, four Impact levels,
   retention defaults/precedence/expiry, per-category field allow-lists).
9. Closed `P9-PQ-01…04d`; no Product Owner question remains open.
10. Resolved all 17 Group B engineering sub-decisions as `ER-01…ER-15`; the single
    deferred operational item remains `TD-07b` (no provider selected, `wp_mail`
    baseline).
11. Added the justified normative content: requirements **181 → 188** and
    acceptance criteria **191 → 199** (seven requirements and eight criteria,
    listed in §3.1 and §3.2).

**Final outcome:**

> **DOCUMENTATION AND ENGINEERING DESIGN READY — IMPLEMENTATION NOT AUTHORIZED**

This is the correct outcome because the documentation is internally consistent,
every product decision is approved and every engineering decision is resolved or
explicitly deferred. Phase 9 is **design-ready** but has **not** been authorized
for implementation; that authorization is solely the Product Owner's decision.

---

## 2. The 174-to-181 discrepancy

### 2.1 Old count vs corrected count

| Item | Value |
|---|---:|
| Previously reported normative requirements | **174** |
| Correct canonical normative requirements | **181** |
| Difference | **+7** |

### 2.2 Exact cause

The prior count was produced with a pattern equivalent to
`P9-[A-Z]+-[0-9]+`. That pattern cannot match identifiers whose middle segment
contains a digit. The seven localization identifiers have the segment `I18N`,
which contains the digit `8`, so they were silently excluded from the count:

- `P9-I18N-01`
- `P9-I18N-02`
- `P9-I18N-03`
- `P9-I18N-04`
- `P9-I18N-05`
- `P9-I18N-06`
- `P9-I18N-07`

These seven requirements already existed in
[PRODUCT_SPECIFICATION.md](PRODUCT_SPECIFICATION.md) §6.19 and were already
mapped in [TRACEABILITY_MATRIX.md](TRACEABILITY_MATRIX.md) §20. No requirement was
missing from the specification; only the aggregate count statements were wrong.

### 2.3 What was corrected

All affected count statements were updated to **181** in:

- `PRODUCT_SPECIFICATION.md` (count not asserted there; requirements unchanged)
- `TRACEABILITY_MATRIX.md` §29 (total and coverage result)
- `ACCEPTANCE_CRITERIA.md` (criteria count updated for the two added criteria)
- `DECISIONS.md` (Phase 9 documentation record)
- `ROADMAP.md`, `PROJECT_STATUS.md`, root `DECISIONS.md`, `CHANGELOG.md`,
  `QA_EVIDENCE.md`, and `docs/decisions/open-decisions.md`

No requirement was fabricated to make the numbers match. The requirement ID set
is byte-for-byte identical to the pre-reconciliation backup (181 = 181, diff 0).

---

## 3. Canonical counts

| Measure | Canonical value |
|---|---:|
| Normative product requirements | **188** |
| Acceptance criteria | **199** |
| Approved Product Owner decisions | **29** (`P9-PO-01…29`) |
| Original technical decisions (TDs) | **15** |
| TD sub-decisions after split | **22** (4 Group A resolved + 17 Group B resolved + 1 deferred operational) |
| Open product questions | **0** (`P9-PQ-01…04d` closed) |
| Legacy reconciliation IDs | 9 (`P9-R1`, `P9-D1…P9-D8`) |
| Deferred features | 10 |

Historical baseline: before the 2026-12-03 finalization the canonical counts were
**181 requirements / 191 criteria / 22 approved decisions / 7 open questions**.
The 174→181 correction in §2 is retained as history.

### 3.1 Verification results (executed, not assumed)

The following checks were run against the live files after the finalization:

| Check | Result |
|---|---:|
| Normative requirement IDs extracted from the specification | **188** |
| Acceptance-criteria IDs extracted from the criteria document | **199** |
| Requirements with no matrix row or no AC reference | **0** |
| Acceptance criteria not referenced by the matrix | **0** |
| Acceptance criteria with no mapped requirement | **0** |
| §29 group totals sum | **188** across 26 groups |
| §29 declared total row | **188 requirements / 199 criteria** |
| Approved PO decisions present | **29 / 29** |
| Open Product Owner questions | **0** |

Every requirement is counted exactly once, maps to at least one acceptance
criterion, and every acceptance criterion maps back to at least one requirement.
No requirement or criterion was silently dropped.

**Finalization pass (2026-12-03):** requirements increased by **+7**
(`P9-AUD-05`, `P9-OWN-11`, `P9-OWN-12`, `P9-CAT-06`, `P9-IMPT-05`, `P9-RET-11`,
`P9-SEC-13`) and acceptance criteria by **+8** (`AC-OWN-13`, `AC-OWN-14`,
`AC-CAT-06`, `AC-IMPT-05`, `AC-RET-11`, `AC-RET-12`, `AC-RET-13`, `AC-SEC-13`).
Three criteria were rewritten (`AC-AUD-04`, `AC-OWN-09`, `AC-CAT-04`) to match
the approved decisions. These are justified additions, not count adjustments for
appearance.

### 3.2 Added acceptance criteria

Finalization additions (all map to the new approved requirements):

| ID | Verifies |
|---|---|
| `AC-OWN-13` | Administrator eligibility + server-side category restriction (`P9-OWN-11`, `P9-CAT-06`) |
| `AC-OWN-14` | Historical snapshot preserved; current-access re-authorization (`P9-OWN-12`) |
| `AC-CAT-06` | Default all-category access and server-side restriction (`P9-CAT-06`) |
| `AC-IMPT-05` | Low/Medium/High/Severe defaults, independent of Importance (`P9-IMPT-05`) |
| `AC-RET-11` | 30/90/180/365/permanent defaults; future-only admin changes (`P9-RET-11`) |
| `AC-RET-12` | Delete vs archive vs manual delete vs permanent (`P9-RET-11`) |
| `AC-RET-13` | Deterministic one-policy precedence (`P9-RET-03/04/06/11`) |
| `AC-SEC-13` | Per-category allow-list, no secret leakage, no implied record access (`P9-SEC-13`) |

Earlier reconciliation additions (`AC-OWN-11`, `AC-OWN-12`) and the refined
`AC-RD-05` remain in place.

---

## 4. PQ-06 reconciliation (now a reclassified engineering/UI decision)

### 4.1 What was already decided (authoritative, not reopened)

The approved Email read-state model is:

- Email delivery success does **not** imply Email read (`P9-PO-06`).
- Notification-level read state is distinct from channel delivery/read state
  (`P9-RD-05`).
- Email-open tracking must not be assumed or fabricated (`P9-RD-06`).
- Email read state remains **unknown / not tracked** unless the selected provider
  supplies a reliable receipt.

This model is fixed by `P9-PO-06`, `P9-RD-04…RD-06`, and the Product
Specification §11.6. It is not reopened by this reconciliation.

### 4.2 Final classification (engineering/UI, not a Product Owner question)

`P9-PQ-06` was **reclassified by the Product Owner** as an engineering/UI
decision (`P9-TD-04b`), not an open product question. It is limited to how the UI
presents the already-decided state. The available presentation options are:

- (a) show **"unknown / not tracked"**;
- (b) show **delivery status only**;
- (c) hide the Email read indicator.

No option changes the underlying model, and engineering/UI may choose among them
within the approved requirements. No email-open tracking, pixel tracking,
read receipts, external tracking provider or consent requirement is introduced.
Architecture §11.3 and Acceptance Criterion `AC-RD-05` use the same terminology:
delivery state ≠ notification read state ≠ Email read state.

---

## 5. PQ-04 decomposition and consent-scope findings

### 5.1 Decomposition

The former bundled `P9-PQ-04` combined several independent concerns. It is now:

| New ID | Independent question | Type |
|---|---|---|
| `P9-PQ-04a` | Default category seed list | Product configuration/content |
| `P9-PQ-04b` | Default impact labels/levels | Product configuration/content |
| `P9-PQ-04c` | Default retention durations + archive-versus-delete default | Product policy |
| `P9-PQ-04d` | Per-category field allow-list | Product policy / privacy content |

These are independent: an answer to one does not require or imply an answer to
another. Administrators can configure all of them, but no default product
catalogue may be invented by engineering.

### 5.2 Explicit consent / opt-in / opt-out inspection

All Phase 9 documents were inspected for `consent`, `opt-in`, `opt-out` and
consent-collection language.

**Finding:** No approved Product Owner decision (`P9-PO-01…P9-PO-22`) establishes
a consent requirement, consent workflow, consent database, mandatory opt-in or
user-facing consent prompt. The only prior mention was bundled inside `P9-PQ-04`.
That mention has been removed.

**Decision:** Consent is **not** an approved Phase 9 requirement. It is not added
to requirements, acceptance criteria, architecture obligations or data model.
Existing approved controls remain intact:

- Administrator-configured policies and mandatory notifications (`P9-PO-13`);
- In-App and Email as approved channels (`P9-PO-04`);
- user preference boundaries within administrator restrictions (`P9-PO-13`).

Using Email as a delivery channel does **not** imply a consent requirement.

**If the Product Owner later wants a consent model**, it is a *proposed new
product decision* requiring explicit approval before it may enter requirements or
acceptance criteria. It is recorded as an optional proposed decision in §11.2,
clearly separated from the required decisions.

---

## 6. Ownership, recipient and authorized viewer

The architecture now distinguishes three independent concepts (ARCHITECTURE.md
§6.1; Product Specification §5.1.1; data model §7.1).

| Concept | Question answered | Representation |
|---|---|---|
| **Principal ownership** | Which Principal owns the notification context? | `sma_notifications.principal_id` |
| **Notification recipient** | Which user/account is designated to receive it? | `sma_notification_recipients` rows (`principal_id`, `user_id`, resolution basis) |
| **Authorized viewer** | Which authenticated actor may read it now? | Re-evaluated per request from actor + selected Principal context + explicit association; actor recorded on read/action audit |

Relationship rules (all restate approved requirements):

1. **Ownership does not imply delivery.** The owning Principal is recorded; it
   does not automatically create a recipient. A notification with no resolved
   recipient is not delivered. (`P9-OWN-03`, `P9-OWN-08`, `P9-LC-03`)
2. **Delivery does not imply viewing authorization.** Being a recipient or
   receiving a delivery grants no access to the owning Principal, the entity or
   any protected resource. The viewer is re-authorized on every read.
   (`P9-ACT-05`, `P9-SEC-05`, `P9-NFR-01`)
3. **Possession is never authorization.** Holding a notification id is
   insufficient. (`P9-ACT-05`, `P9-SEC-01`)
4. **Recipient ≠ viewer.** Recipient resolution is a generation-time delivery
   decision; viewer authorization is a request-time authorization decision.
5. **Multi-Principal users.** A user associated with several Principals acts
   under exactly one selected Principal context per request (`P-05`). The viewer
   check is scoped to that context; no implicit cross-Principal access is created.
   (`P9-OWN-05`, `P9-OWN-07`, `P9-SEC-04`)
6. **Audit separation.** Ownership, recipient resolution and viewer/action are
   recorded as distinct audit facts. (`P9-AUDT-02`, `P9-AUDT-05`)

Principal isolation and server-side authorization are preserved. Receiving a
notification never grants access to the associated Principal, entity or protected
resource, and no new roles or automatic cross-Principal access were invented.

Where an edge case needs a product rule, it is identified explicitly rather than
assumed: human recipient mapping (`P9-PQ-02`), relationship-change behaviour
(`P9-PQ-03`) and Vendor surface (`P9-PQ-01`).

---

## 7. Technical-decision classification (all 15 TDs)

Each original TD is accounted for. Six were split into independently classified
sub-decisions while preserving the original identifier. The final classification
is **Group A** (resolved by an approved Product Owner decision), **Group B**
(resolved by engineering within the approved requirements), and one **D**
(deferred operational) sub-decision. The table preserves the original
classification and its resolution.

| TD | Title | Group A (PO) | Group B (engineering) | D (deferred operational) |
|---|---|---|---|---|
| `P9-TD-01` | Extend vs replace Phase 4.7 engine | — | Engine structure/extension | — |
| `P9-TD-02` | Durable persistence | — | Schema/store design | — |
| `P9-TD-03` | Recipient/Principal ownership | `TD-03b` human mapping (PQ-02); `TD-03c` relationship change (PQ-03) | `TD-03a` storage/isolation | — |
| `P9-TD-04` | Read-state storage | — | `TD-04a` storage; `TD-04b` Email read UI (engineering/UI, reclassified) | — |
| `P9-TD-05` | Delivery-state storage | — | Storage/attempt history | — |
| `P9-TD-06` | Queue/recovery | — | Queue substrate/recovery | — |
| `P9-TD-07` | Email provider | — | `TD-07a` adapter contract | `TD-07b` provider selection |
| `P9-TD-08` | Retention snapshot/expiry | `TD-08b` default durations + archive/delete (PQ-04c) | `TD-08a` mechanics | — |
| `P9-TD-09` | Template/placeholders | `TD-09b` field allow-list (PQ-04d) | `TD-09a` rendering safety | — |
| `P9-TD-10` | Action authorization | — | Authorization/idempotency mechanism | — |
| `P9-TD-11` | Audit integrity | — | `TD-11a` mechanism; `TD-11b` protection level (engineering-resolvable, reclassified) | — |
| `P9-TD-12` | Bulk performance | — | Batching/checkpointing | — |
| `P9-TD-13` | Analytics performance | — | Rollups/query strategy | — |
| `P9-TD-14` | Provider extension contracts | — | Interface/registry | — |
| `P9-TD-15` | Multilingual/RTL | — | Implementation (copy is content work) | — |

**Counts:** 4 Group A sub-decisions (`TD-03b`, `-03c`, `-08b`, `-09b`);
17 Group B sub-decisions; 1 deferred operational (`TD-07b`). Total 22 sub-decisions
from 15 original TDs.

**Final status (2026-12-03):** the four Group A sub-decisions are resolved by
`P9-PO-24` (`TD-03b`), `P9-PO-25` (`TD-03c`), `P9-PO-28` (`TD-08b`) and
`P9-PO-29` (`TD-09b`). The 17 Group B sub-decisions are resolved by engineering as
`ER-01…ER-15` (see [ARCHITECTURE.md](ARCHITECTURE.md) §22.2). `TD-07b` remains a
deferred operational decision (`wp_mail` baseline; no provider selected). No
technical decision remains open, and none was implemented.

---

## 8. Verification of the 22 approved Product Owner decisions

A focused preservation check compared §3 of `DECISIONS.md` against the pre-edit
backup:

| Check | Result |
|---|---|
| Prior 22 approved decisions unchanged | **TRUE** (`P9-PO-01…P9-PO-22` text unchanged) |
| Approved PO IDs present after finalization | **29 / 29** (`P9-PO-01…P9-PO-29`) |
| Previously approved IDs changed, removed or reworded | **0** |
| New approvals added | **7** (`P9-PO-23…29`) |

No prior approved decision was modified, reinterpreted, weakened or reversed. The
seven new decisions are additive approvals of `PO-DEC-01…07`, preserving the
Product Owner's stated qualifications. Specifically, the following approved
decisions were checked against the changes:

- centralized generation/management (`P9-PO-02`);
- event-driven first-release scope (`P9-PO-03`);
- approved audience (`P9-PO-01`);
- In-App + Email channels (`P9-PO-04`);
- independent channel delivery/failure (`P9-PO-12`);
- configurable importance/categories (`P9-PO-07`, `P9-PO-08`);
- separate importance/impact (`P9-PO-09`);
- safe placeholders (`P9-PO-07`, `P9-TD-09`);
- one retention policy (`P9-PO-10`);
- configurable retention defaults/overrides (`P9-PO-10`);
- admin/user preferences (`P9-PO-13`);
- mandatory notifications (`P9-PO-13`);
- interactive actions + server-side authorization (`P9-PO-14`);
- protected audit trail (`P9-PO-17`);
- analytics/reporting (`P9-PO-18`);
- en/fa + RTL/LTR (`P9-PO-19`);
- async queue/recovery (`P9-PO-20`);
- controlled extension/provider architecture (`P9-PO-22`);
- excluded first-release features (`P9-PO-01`, `P9-PO-03`).

---

## 9. Changed files and reasons

All changes are documentation-only and uncommitted. No Git command was used to
change files or history; the reconciliation used direct file edits only.

### 9.1 Phase 9 documents

| File | Reason for change |
|---|---|
| `docs/phases/phase-09/PRODUCT_SPECIFICATION.md` | Added §5.1.1 (ownership/recipient/viewer clarification); split PQ-04 into 04a–04d and removed consent; reframed PQ-06 as UI-only. Requirement set unchanged (181). |
| `docs/phases/phase-09/ARCHITECTURE.md` | Added §6.1 three-concept model (renumbered 6.2–6.6); data-model rows (`resolution_basis`, `event_type`); §7.1 storage rule; §11.3 Email presentation; §22.1 TD classification; updated mixed-TD status lines; §19.2 and §23 exit criteria. |
| `docs/phases/phase-09/ACCEPTANCE_CRITERIA.md` | Added `AC-OWN-11`, `AC-OWN-12`; refined `AC-RD-05`; count 189→191. |
| `docs/phases/phase-09/DECISIONS.md` | Added Class column and split sub-rows to §4; §4.1 Group B; split PQ-04 and reframed PQ-06 in §5; added §5.1 consent finding; updated §6 legacy references; §10 summary counts. |
| `docs/phases/phase-09/IMPLEMENTATION_READINESS.md` | Removed consent from T5.5; split PQ-04 and reframed PQ-06; classified TD blockers; updated decision gate and exit criteria. |
| `docs/phases/phase-09/TRACEABILITY_MATRIX.md` | §28.2 PQ rows (PQ-04 split, PQ-06 UI-only); §29 totals 174→181 and 189→191; Ownership range → AC-OWN-01…12; added new ACs to affected requirement rows. |
| `docs/phases/phase-09/RECONCILIATION_REPORT.md` | **New** — this report. |

### 9.2 Governance documents (minimum necessary)

| File | Reason for change |
|---|---|
| `ROADMAP.md` | Phase 9 counts 174→181, 189→191; TD/PQ status wording. |
| `PROJECT_STATUS.md` | Phase 9 counts 174→181, 189→191; TD/PQ status wording. |
| `DECISIONS.md` (root) | Phase 9 record counts and TD/PQ status. |
| `CHANGELOG.md` | Phase 9 delivered counts; added reconciliation entry. |
| `QA_EVIDENCE.md` | Traceability counts 174→181, 189→191 with correction note. |
| `docs/decisions/open-decisions.md` | §K counts, PQ split, TD classification, legacy references. |

### 9.3 Explicitly not changed

- `docs/decisions/p9-scope-reconciliation.md` — historical/superseded; retained
  unchanged.
- Any application source, test, build, dependency, schema, migration or runtime
  file.
- Any approved decision wording.

### 9.4 Final decision-classification mission (2026-12-03)

The Product Owner's final classification changed only classification and
cross-references — no requirement or acceptance criterion was added or removed.
Files changed in that pass:

| File | Reason for change |
|---|---|
| `docs/phases/phase-09/DECISIONS.md` | TD-04b/-07b/-11b reclassified; §4 legend, §5 seven open questions, new §5.2 reclassified table; §6/§9/§10 counts. |
| `docs/phases/phase-09/ARCHITECTURE.md` | §22.1 classification column (A/B/D); TD-04/-07/-11 status; §11.3 Email presentation; §23 exit criteria. |
| `docs/phases/phase-09/PRODUCT_SPECIFICATION.md` | §14 removed PQ-05/PQ-06 rows, added reclassified note. |
| `docs/phases/phase-09/ACCEPTANCE_CRITERIA.md` | `AC-RD-05` reference `P9-PQ-06` → `P9-TD-04b`; count remains 191. |
| `docs/phases/phase-09/IMPLEMENTATION_READINESS.md` | §1 counts, T5.4/T5.5, §5 blocker tables, checklist, §6 gate, §9 exit criteria. |
| `docs/phases/phase-09/TRACEABILITY_MATRIX.md` | §28.2 PQ table, §29 coverage result (seven questions). |
| `docs/phases/phase-09/RECONCILIATION_REPORT.md` | This report — §1/§3/§4/§7/§9/§10/§11/§12/appendices. |
| `ROADMAP.md`, `PROJECT_STATUS.md`, `DECISIONS.md`, `CHANGELOG.md`, `QA_EVIDENCE.md`, `docs/decisions/open-decisions.md` | Governance counts and status: 9→7 product questions; 7→4 Group A / 15→17 Group B / 1 deferred; reclassification notes. |

### 9.5 Product-decision finalization mission (2026-12-03)

Recorded the seven approved decisions and reconciled the resulting requirements,
criteria, architecture and governance status. Files changed in this pass:

| File | Reason for change |
|---|---|
| `docs/phases/phase-09/DECISIONS.md` | Recorded `P9-PO-23…29`; closed `P9-PQ-01…04d`; TD resolutions and counts; §10 now 29 approved. |
| `docs/phases/phase-09/PRODUCT_SPECIFICATION.md` | Added 7 requirements; amended `P9-CAT-04/05`; Vendor surface, retention defaults, Impact defaults, allow-lists; §14 resolved questions. |
| `docs/phases/phase-09/ACCEPTANCE_CRITERIA.md` | Added 8 criteria; rewrote `AC-AUD-04`, `AC-OWN-09`, `AC-CAT-04`; count 191→199. |
| `docs/phases/phase-09/TRACEABILITY_MATRIX.md` | Added 7 requirement rows; updated sources; §28.2 resolved; §29 totals 181→188 and 191→199. |
| `docs/phases/phase-09/ARCHITECTURE.md` | Vendor surface, Impact defaults, retention precedence/defaults, field allow-lists, Email UI, §22.1 resolutions, new §22.2 ER table, §23 exit criteria. |
| `docs/phases/phase-09/IMPLEMENTATION_READINESS.md` | Readiness verdict, T5, decision-status tables, gate, exit criteria, final verdict. |
| `docs/phases/phase-09/RECONCILIATION_REPORT.md` | This report — finalization counts, decision status, ER summary, backup evidence. |
| `ROADMAP.md`, `PROJECT_STATUS.md`, `DECISIONS.md`, `CHANGELOG.md`, `QA_EVIDENCE.md`, `docs/decisions/open-decisions.md` | Governance counts 181→188 / 191→199, 22→29 approved decisions, no open POs, design-ready/not-authorized status. |
| `docs/decisions/p9-scope-reconciliation.md` | Preserved unchanged (historical/superseded). |

---

## 10. Backup and SHA-256 verification evidence

Before any edit, a complete backup of every affected file was created outside the
source tree.

| Mission | Backup location | Files | Total bytes | Pre-edit verification |
|---|---|---|---:|---|
| Product-decision finalization (2026-12-03) | `D:\wamp64\www\wordpressProjects\_backups\p9-podecisions-20261203-171752` | **14** | **504,618** | `same=14 bad=0 missing=0` → **BACKUP VERIFIED OK** |
| Final decision classification (2026-12-03) | `D:\wamp64\www\wordpressProjects\_backups\p9-classify-20261203-155642` | 13 | 475,098 | `same=13 bad=0 missing=0` → **BACKUP VERIFIED OK** |
| Prior reconciliation (2026-12-02) | `D:\wamp64\www\wordpressProjects\_backups\p9-reconcile-20261202-145128` | 12 | 424,407 | `same=12 bad=0 missing=0` → **BACKUP VERIFIED OK** |

Every file modified by these missions is present in the corresponding manifest
(`SHA256-MANIFEST.csv`). The finalization backup was verified again after editing;
see Appendix A.

---

## 11. Consolidated Product Owner Decision Register

All seven required Product Owner decisions were **approved on 2026-12-03** and
recorded as `P9-PO-23…29`. This section retains the decision history, rationale,
scope and qualifications. Engineering-only decisions are in §12. No Product
Owner decision remains open.

### 11.1 Approved decisions (seven)

| Decision | Former question | Approved as | Status |
|---|---|---|---|
| `PO-DEC-01` | Vendor In-App surface (`P9-PQ-01`) | `P9-PO-23` | **APPROVED** |
| `PO-DEC-02` | Principal/Vendor human mapping (`P9-PQ-02`, `TD-03b`) | `P9-PO-24` | **APPROVED** |
| `PO-DEC-03` | Relationship-change behaviour (`P9-PQ-03`, `TD-03c`) | `P9-PO-25` | **APPROVED** |
| `PO-DEC-04` | Default categories + category access (`P9-PQ-04a`) | `P9-PO-26` | **APPROVED** |
| `PO-DEC-05` | Default Impact levels (`P9-PQ-04b`) | `P9-PO-27` | **APPROVED** |
| `PO-DEC-06` | Retention/expiry/archive/delete (`P9-PQ-04c`, `TD-08b`) | `P9-PO-28` | **APPROVED** |
| `PO-DEC-07` | Per-category field allow-list (`P9-PQ-04d`, `TD-09b`) | `P9-PO-29` | **APPROVED** |

**PO-DEC-01 — Vendor In-App surface (`P9-PQ-01`) → `P9-PO-23`**
- **Approved decision:** Vendors have an in-app Synergy notification inbox;
  integrated into the Dokan vendor dashboard when Dokan is active, otherwise an
  independent Synergy Vendor panel and inbox. WooCommerce is the only mandatory
  dependency; Dokan is optional; Email is an additional channel. Vendor access
  must not depend on Dokan or WooCommerce My Account alone.
- **Rationale/scope:** Vendor notifications cannot be gated on an optional
  provider. Both surfaces share one Principal-scoped authorization service.
- **Requirements:** `P9-AUD-05`, `P9-CHN-01`; `AC-AUD-04`, `AC-OWN-09`.

**PO-DEC-02 — Principal/Vendor human mapping (`P9-PQ-02`, `TD-03b`) → `P9-PO-24`**
- **Approved decision:** All Administrators explicitly and validly associated
  with a Principal are eligible recipients. By default every associated
  Administrator sees all categories; authorized administration may restrict by
  category, enforced server-side. Association does not grant access beyond actual
  authorization.
- **Qualification (preserved):** this is the current policy and may be revisited.
- **Requirements:** `P9-OWN-11`, `P9-CAT-06`; `AC-OWN-13`, `AC-CAT-06`.

**PO-DEC-03 — Relationship-change behaviour (`P9-PQ-03`, `TD-03c`) → `P9-PO-25`**
- **Approved decision:** Preserve the original recipient and Principal/
  relationship snapshot at generation; do not retroactively re-resolve,
  transfer or rewrite historical recipients. Re-authorize historical access
  against current permissions and current Principal context.
- **Rationale/scope:** Historical ownership and current authorization are
  separate concepts; history is immutable, access is not.
- **Requirements:** `P9-OWN-12`; `AC-OWN-14`.

**PO-DEC-04 — Default categories + category access (`P9-PQ-04a`) → `P9-PO-26`**
- **Approved decision:** The first release provides predefined categories for
  the system's event domains; administrators manage them as permitted.
  Authorized administration configures which associated Administrators access
  which categories (default all, then restrict). Category access is actual
  server-side authorization, not a preference/UI filter. No additional business
  categories are invented without documented approval.
- **Scope:** uses the existing category model; `P9-CAT-04` remains illustrative,
  `P9-CAT-05` now requires predefined categories.
- **Requirements:** `P9-CAT-04/05/06`, `P9-OWN-11`; `AC-CAT-04`, `AC-CAT-06`.

**PO-DEC-05 — Default Impact levels (`P9-PQ-04b`) → `P9-PO-27`**
- **Approved decision:** Impact is independent of Importance. Default Impact
  levels are **Low, Medium, High, Severe**, configurable and manageable within
  authorized scope; sufficient for now, future revision possible. Importance and
  Impact are never merged.
- **Requirements:** `P9-IMPT-05`; `AC-IMPT-05`.

**PO-DEC-06 — Retention/expiry/archive/delete (`P9-PQ-04c`, `TD-08b`) → `P9-PO-28`**
- **Approved decision:** exactly one definitive retention policy resolved at
  creation and recorded; future changes affect future notifications only;
  permanent retention supported. Defaults: 30/90/180/365 days and permanent.
  Expiry: ordinary/low-impact and medium auto-delete; important or higher-impact
  archive and remain available for authorized manual deletion; permanent never
  auto-expires/deletes/archives and is deleted only manually by an authorized
  Administrator. Overlaps resolve deterministically; the precedence is documented
  as an engineering resolution.
- **Precedence resolution:** higher retention rank of Importance/Impact wins, as
  documented in [ARCHITECTURE.md](ARCHITECTURE.md) §8.3 (`AC-RET-13`).
- **Requirements:** `P9-RET-11`; `AC-RET-11`, `AC-RET-12`, `AC-RET-13`.

**PO-DEC-07 — Per-category field allow-list (`P9-PQ-04d`, `TD-09b`) → `P9-PO-29`**
- **Approved decision:** each category has its own field/placeholder allow-list;
  start minimal and non-sensitive; expand only with system-approved, vetted
  fields; passwords/tokens/credentials/secrets never exposed. Field inclusion
  does not grant access to the underlying record; details/actions require separate
  current authorization. Existing escaping/validation requirements preserved.
- **Requirements:** `P9-SEC-13`; `AC-SEC-13`.

### 11.2 Reclassified decisions (final status)

By explicit Product Owner classification, the following were **not** Product
Owner decisions. Their engineering resolutions are now recorded.

**ENG-DEC-08 — Audit protection level (`P9-PQ-05` → `P9-TD-11b`) — RESOLVED (ER-11b)**
- **Resolution:** application-level tamper-evidence (append-only + hash chain +
  verification + restricted privileges) satisfying the approved protected Audit
  Trail (`P9-PO-17`).
- **Residual risk:** a privileged DB administrator could still alter storage and
  the chain if they also control verification; documented, not claimed absolute.
- **Boundary:** no external-compliance requirement is introduced.
- **Relates to:** `P9-PO-17`, `P9-AUDT-03`, `P9-AUDT-08`, `ER-11a`.

**ENG-DEC-09 — Email read-state UI (`P9-PQ-06` → `P9-TD-04b`) — RESOLVED (ER-04b)**
- **Resolution:** present the approved state as "Unknown / not read" (or localised
  equivalent); never render delivery as read.
- **Boundary:** no tracking, pixel, read receipts, external provider or consent;
  approved model unchanged.
- **Relates to:** `P9-PO-06`, `P9-RD-05`, `P9-RD-06`.

**OPS-DEC-10 — Email provider selection (`P9-TD-07b`) — DEFERRED OPERATIONAL**
- **Status:** deferred; no provider selected or integrated.
- **Preserved architecture:** provider-neutral adapter with the `wp_mail`
  baseline (`ER-07a`).
- **Boundary:** no open-tracking assumption; non-blocking for design readiness.

### 11.3 Optional proposed decision (not required, not approved)

**PO-DEC-OPT-01 — Consent/opt-in model (proposed only)**
- **Status:** **Not an approved requirement. Not added to requirements or
  acceptance criteria.**
- **Question:** Does the Product Owner want a consent/opt-in/opt-out model for
  notifications?
- **Why it is separate:** No approved decision establishes consent, and using
  Email does not imply it. It would be a new product decision.
- **If desired:** specify scope, channels, mandatory-vs-optional behaviour and how
  it interacts with `P9-PO-13` administrator policies.
- **Recommendation:** do not introduce a consent model unless the Product Owner
  explicitly requires one; existing preference and mandatory-notification
  controls already cover the approved behaviour.

---

## 12. Engineering-resolvable decisions and recommended next steps

### 12.1 Group B (resolved by engineering)

These do not change approved product behaviour, scope, security/privacy policy or
business rules. All 17 Group B sub-decisions are resolved as `ER-01…ER-15`; the
full approach, implications and verification are in
[ARCHITECTURE.md](ARCHITECTURE.md) §22.2.

| TD | Technical question | Recorded resolution | Compliance | Verification |
|---|---|---|---|---|
| `TD-01` | Extend vs replace engine | Keep registry/intake; add durable orchestration; replace in-process ledger; adapt old handlers | Preserves central engine (`P9-PO-02`) | Integration tests; no duplicate generation |
| `TD-02` | Persistence | Dedicated notification/delivery tables; audit separate | Durable persistence required | Schema/migration tests; restart recovery |
| `TD-03a` | Ownership storage | `(user_id, principal_id)` recipient rows; explicit Principal reference | Isolation (`P9-OWN-08`) | Cross-Principal denied-case tests |
| `TD-04a` | Read-state storage | Recipient `read_at`; channel read state only where reliable | `P9-PO-06`, `P9-RD-05` | Per-recipient independence tests |
| `TD-04b` | Email read-state UI (reclassified) | Present the approved "unknown/not tracked" state; never render delivery as read | `P9-PO-06`, `P9-RD-05`, `P9-RD-06` | UI assertion: delivery shown separately from read |
| `TD-05` | Delivery-state storage | One row per recipient/channel + attempt history | `P9-PO-12` | Retry/terminal-state tests |
| `TD-06` | Queue/recovery | Provider-neutral queue; Action Scheduler adapter; DB fallback | `P9-PO-20` | Interruption/recovery tests |
| `TD-07a` | Email adapter | Provider-neutral adapter; `wp_mail` baseline; no open tracking | `P9-PO-04` | Adapter contract tests |
| `TD-08a` | Retention mechanics | Snapshot policy + expiry; fail closed if unresolved | `P9-PO-10` | One-policy invariant tests |
| `TD-09a` | Rendering safety | Strict allow-list, context escaping, preview, no eval | `P9-PO-07` | XSS/injection tests |
| `TD-10` | Action authorization | Mandatory server-side authorization callback + idempotency token | `P9-PO-14` | Denied/duplicate-action tests |
| `TD-11a` | Audit mechanism | Append-only + hash chain + verification + restricted privileges | `P9-PO-17` | Tamper-detection tests |
| `TD-11b` | Audit protection level (reclassified) | Engineering selects the level satisfying the approved protected Audit Trail; residual risk documented | `P9-PO-17`, `P9-AUDT-03`, `P9-AUDT-08` | Residual-risk statement; tamper-detection tests |
| `TD-12` | Bulk performance | Campaign record + chunked idempotent batches + checkpoints | `P9-PO-15` | Large-audience tests |
| `TD-13` | Analytics performance | Daily rollups + indexed detail queries; scoped exports | `P9-PO-18` | Query/load tests |
| `TD-14` | Extension contracts | Explicit interfaces + claim-bound registry + version validation | `P9-PO-22` | Contract/version tests |
| `TD-15` | Multilingual/RTL | Per-locale templates + shared placeholder schema + locale formatting | `P9-PO-19` | en/fa + RTL/LTR tests |

### 12.2 Recommended next steps

1. **Product Owner authorization** — all seven decisions are approved and no
   Product Owner question remains; the only governance step left is explicit
   authorization to begin implementation.
2. After authorization, engineering implements within `ER-01…ER-15`; no
   resolution may alter an approved product behaviour or reopen a decision.
3. Satisfy the environment/test prerequisites in
   [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md) §4.8/§5.3, marking
   unexecuted items NOT EXECUTED.
4. `TD-07b` (provider selection) remains deferred on the `wp_mail` baseline and
   does not block design readiness.
5. Re-run traceability after any authorized implementation change to affected
   criteria.

---

## 13. No-implementation statement

**This mission was limited to documentation reconciliation and product-decision finalization. No implementation authorization was granted, no application code was changed, and Phase 9 remains subject to explicit Product Owner authorization.**

No source, test, build, dependency, schema, migration or runtime file was
modified. No implementation was started. Phase 9 is **design-ready** but
**not authorized** for implementation.

---

## Appendix A — Post-edit backup verification

The finalization backup was compared against its manifest and the live files
after editing.

- **Primary backup location:**
  `D:\wamp64\www\wordpressProjects\_backups\p9-podecisions-20261203-171752`
  (**14 files, 504,618 bytes**).
- **Manifest:** `SHA256-MANIFEST.csv` in the same directory.
- **Backup integrity:** all 14 backup files match their manifest SHA-256
  (`same=14 bad=0 missing=0`). The backup copy is the immutable pre-edit
  original.
- **Live files differing from backup:** exactly **13** — the documents listed in
  §9.5; the fourteenth backed-up file
  (`docs/decisions/p9-scope-reconciliation.md`) is intentionally preserved
  unchanged as historical/superseded.
- **Files modified outside the documented set:** **0**.
- **Application source/test/build/config files modified by this mission:** **0**.

Prior verified backups retained:

- `...\_backups\p9-classify-20261203-155642` — 13 files, 475,098 bytes,
  `same=13 bad=0 missing=0`.
- `...\_backups\p9-reconcile-20261202-145128` — 12 files, 424,407 bytes,
  `same=12 bad=0 missing=0`.

## Appendix B — Traceability verification summary

- Normative requirements: **188** (each counted once; 7 objectives excluded).
- Acceptance criteria: **199**.
- Requirements with no mapped criterion: **0**.
- Criteria with no mapped requirement: **0**.
- Criteria not referenced by the matrix: **0**.
- §29 group totals: **188** across 26 groups.
- Approved decisions present: **29 / 29**; prior 22 unchanged.
- Open Product Owner questions: **0**.
- Technical decisions: 4 Group A resolved, 17 Group B resolved, 1 deferred
  (`TD-07b`).
