# Open Decisions Register — Synergy Multivendor Agents

> **Status:** Living register of unresolved matters. **Nothing in this file is
> an approved decision.** Each entry states what is missing and explicitly
> records that no approval has been granted.
> **Established:** 2026-11-21 (consolidation mission).
> **Authority:** owner approval is the only authority that can close an entry.
> An implementation behaviour, an existing configuration option, or a proposal
> never closes an entry.

## How to use this register

1. An entry is closed **only** by a new owner-approved decision record; the
   closing decision ID is then recorded in the entry's "Resolved by" field and
   the entry is marked **RESOLVED** (history is preserved, not deleted).
2. Entries may be marked **BLOCKED** when an external prerequisite is missing
   (for example a real provider environment), or **DEFERRED** when the owner
   has explicitly postponed them.
3. A technical design choice is not a business decision. If an entry needs an
   owner policy, it stays OPEN until the owner decides.
4. The authoritative decision index is [DECISIONS.md](./DECISIONS.md).

## Status key

| Status | Meaning |
|---|---|
| **OPEN** | No owner decision; must not be implemented as if approved. |
| **BLOCKED** | Cannot be decided/verified until an external prerequisite exists. |
| **DEFERRED** | Owner has postponed; not currently actionable. |
| **RESOLVED** | Closed by an owner-approved decision (ID recorded). |

---

## A. Performance, levels and evaluation

| Ref | Topic | Missing decision | Domain | Dependencies | Status | Resolved by |
|---|---|---|---|---|---|---|
| OPEN-01 | Representative level criteria | Exact numerical criteria and weights for Basic → Senior → Elite; evaluation periods | Representatives | BIZ-D014; P8-D9/D10 only where Principal-scoped | **OPEN** — no approval granted | — |
| OPEN-02 | Marketer level criteria | Exact numerical criteria and weights for Basic → Silver → Gold → Elite; evaluation periods | Marketers | BIZ-D015; BIZ-D011 | **OPEN** — no approval granted | — |
| OPEN-03 | Evaluation formulas and thresholds | Detailed formulas, rounding, threshold boundaries, tie-breaking | Representatives, Marketers | OPEN-01, OPEN-02 | **OPEN** — no approval granted | — |
| OPEN-04 | Inactivity thresholds and durations | What counts as inactivity; how long before a state change; grace rules | Representatives, Marketers, Customers | OPEN-01, OPEN-02 | **OPEN** — no approval granted | — |
| OPEN-05 | Representative–Principal termination and settlement | Detailed termination procedure and any settlement mechanics | Representatives, Attribution | BIZ-D005, BIZ-D008, BIZ-D019 | **OPEN** — no approval granted | — |

## B. Bonuses, goals and rewards

| Ref | Topic | Missing decision | Domain | Dependencies | Status | Resolved by |
|---|---|---|---|---|---|---|
| OPEN-06 | Administrator oversight, intervention and payment-stop authority for bonuses | When and how an Administrator may intervene in, pause or stop a bonus payment; the approved setter/payer matrix is recorded in BIZ-D026 | Bonuses & goals | BIZ-D026; BIZ-D010, BIZ-D011 | **OPEN** — no approval granted | — |
| OPEN-07 | Non-cash bonus delivery | How non-cash rewards are delivered, tracked and confirmed | Bonuses & goals | OPEN-06 | **OPEN** — no approval granted | — |
| OPEN-08 | Representative-to-Marketer task workflow | Whether/how Representatives assign tasks to Marketers and how completion is verified | Bonuses & goals | OPEN-01, OPEN-02 | **OPEN** — no approval granted. **Do not invent a workflow.** | — |

## C. Principal, ownership and delegation

| Ref | Topic | Missing decision | Domain | Dependencies | Status | Resolved by |
|---|---|---|---|---|---|---|
| OPEN-09 | Principal creation and persistence model | Storage shape, creation policy, lifecycle record for the standalone Principal | Principal / architecture | P8-D9 DP-1; P8-D10 PC-Q1 | **RESOLVED — P-01/P-02** (2026-11-28): durable Core-owned table; controlled P0 creation; one active P0 per site | P-01, P-02 |
| OPEN-10 | Delegation data model and permission boundaries | Grant schema, delegable operations, revocation, emergency access | Principal / authorization | P8-D9 DP-2…DP-5 | **PARTIALLY RESOLVED — P-04/P-07/P-08** (2026-11-28): explicit association, audited first-association claim and revocation are implemented for Phase 8.2; general delegation, emergency access and onward re-delegation remain **OPEN / NOT approved** | P-04, P-07, P-08 |
| OPEN-11 | Mapping legacy records to Principal | How existing WP-user-bound agreements/attribution/commissions map to Principals without rewriting history | Principal / commercial / financial | P8-D9 DP-6; BIZ-D019 | **RESOLVED — P-06** (2026-11-28): deterministic idempotent evidence mapping; ambiguous reported, never guessed; history never rewritten | P-06 |
| OPEN-12 | Multi-Principal authorization details | How a Representative's per-Principal context is selected and enforced; no switcher approved | Authorization | BIZ-D001; P8-D10 | **RESOLVED — P-05 (Phase 8.2)** (2026-11-28): authorized-only context switcher; server-side revalidation on every protected operation; no general multi-Principal UX beyond it | P-05 |
| OPEN-13 | Mode transition (single-vendor ↔ multivendor) | Whether the single-vendor Principal stays active alongside Vendor Principals | Principal / provider | P8-D10 PC-Q4 | **RESOLVED — BIZ-D020** (2026-11-22): P0 remains active; Vendor Principals independent; history preserved | BIZ-D020 |

## D. Capabilities and legacy defects

| Ref | Topic | Missing decision | Domain | Dependencies | Status | Resolved by |
|---|---|---|---|---|---|---|
| OPEN-14 | Final disposition of `synergyAgent` | Retain, replace or supplement the shared capability; how identity is resolved instead | Authorization | P8-D7; P8-D9 | **OPEN** — no approval granted | — |
| OPEN-15 | `C82-DEF-1` / `CommercialGateway` remediation | Whether and how to fix `permittedSellerRoles()`; separate authorization required | Commercial / attribution | P8-D7; BIZ-D019 | **OPEN** — recorded defect, not fixed | — |
| OPEN-16 | Legacy dashboard coexistence and replacement criteria | What counts as behavioural parity; when (if ever) legacy may be retired | Portal / legacy | P8-D5 | **DEFERRED** — legacy stays until parity + separate owner approval | — |

## E. Catalogue

| Ref | Topic | Missing decision | Domain | Dependencies | Status | Resolved by |
|---|---|---|---|---|---|---|
| OPEN-17 | Product Reference discrepancy severity rules | Detailed severity levels, review triggers and temporary sales restrictions. The approved dependency of purchase availability on severity and Administrator decision is recorded in BIZ-D027; the policy itself remains open. | Product catalogue | BIZ-D016…BIZ-D018; BIZ-D027 | **OPEN** — no approval granted for the detailed policy | — |
| OPEN-18 | Product Reference schema | Final structure of the evolving minimal entity | Product catalogue | BIZ-D017 | **OPEN** — deliberately not fixed; refine with real product evidence | — |

## F. Phase 8.2 and portal scope

| Ref | Topic | Missing decision | Domain | Dependencies | Status | Resolved by |
|---|---|---|---|---|---|---|
| OPEN-19 | Phase 8.2 scope and acceptance criteria | Final authorized scope and acceptance criteria for corrected 8.2 | Portal / roadmap | P8-D7…P8-D10; BIZ-D001…D019 | **OPEN** — proposal only; implementation NOT AUTHORIZED / NOT STARTED | — |
| OPEN-20 | Portal audience details beyond the approved boundary | Any additional portal capability not already approved | Portal | P8-D7; P8-D3 | **OPEN** — no approval granted | — |

## G. Operational procedural details (approved rule recorded; exact mechanics OPEN)

| Ref | Topic | Missing decision | Domain | Dependencies | Status | Resolved by |
|---|---|---|---|---|---|---|
| OPEN-21 | Marketer exit and Representative-initiated termination procedure | Exact notification timelines, response windows, evidence requirements and the Administrator final-decision procedure. BIZ-D022 fixes the distinction and the decision authority, not the detailed workflow. | Marketers | BIZ-D022; BIZ-D019 | **OPEN** — no approval granted for the detailed procedure | — |
| OPEN-22 | Vendor identity revalidation mechanics | Exact evidence, audit record and failure handling used when Dokan is re-enabled or a Vendor is reactivated. BIZ-D020 fixes the revalidation requirement and the no-automatic-rebinding rule. | Principal / provider | BIZ-D020; P8-D8 | **RESOLVED for Phase 8.2 — P-03** (2026-11-28): revalidation state persisted (`valid`/`invalid`/`unavailable`), access denied unless valid, lifecycle audit recorded, no automatic re-binding | P-03 |
| OPEN-23 | Activity-report field vocabulary and correction-version mechanics | Exact activity fields/statuses and the format of a post-review correction request/version. BIZ-D025 fixes the record/review/history rule. | Bonuses & goals | BIZ-D025 | **OPEN** — no approval granted for the vocabulary | — |
| OPEN-24 | Product Reference matching evidence and thresholds | Exact identifiers, similarity signals, thresholds and conflict-resolution evidence used by duplicate detection. BIZ-D027 fixes approved+pending scope and the no-auto-merge rule. | Product catalogue | BIZ-D027; OPEN-18 | **OPEN** — no approval granted for the matching rules | — |

---

## Resolved by the 2026-11-21 decisions (history preserved)

These were previously open in the corrected-8.2 / P8-D9 / P8-D10 records. They
are recorded here as **RESOLVED** so the historical open lists are not read as
still current. The original records remain authoritative for their provenance.

| Previous ref | Topic | Resolution | Decision |
|---|---|---|---|
| U2 (correction record) | May a Representative work with multiple Principals? | **Yes**, in principle. Authorization details remained OPEN-12 at the time; **resolved for Phase 8.2 by P-05 on 2026-11-28**. | BIZ-D001 |
| U3 (correction record) | Are nested Marketers (Marketer parent of Marketer) approved? | **No** for the MVP; direct Representative→Marketer only. | BIZ-D003 |
| Marketer transfer — Administrator approval | Was Administrator approval required? | **No.** | BIZ-D007 |
| Marketer transfer — settlement prerequisite | Was full settlement required first? | **No**; prior claims preserved independently. | BIZ-D008 |
| Marketer demotion mode | Manual Administrator decision or automatic? | **Automatic**, with Administrator suspend/remediation. | BIZ-D011 |
| Representative demotion mode | Administrator-only? | **Either** Administrator-approved or automatic, per Administrator-selected policy. | BIZ-D010 |
| Marketer appeal right | Independent appeal against level calculation/automatic demotion? | **No** independent appeal right for level calculation or automatic demotion. The separate Representative-mediated **suspension** appeal is BIZ-D022. | BIZ-D012, BIZ-D022 |
| Product Reference vs WooCommerce | Does a Product Reference replace product data? | **No**; WooCommerce is the source of truth. | BIZ-D016, BIZ-D017 |
| Per-Offer Administrator approval | Required for every Offer? | **No.** | BIZ-D018 |

## Resolved by the 2026-11-22 correction decisions (history preserved)

These were open when the 2026-11-21 register was created. They are recorded
here as **RESOLVED** so the earlier open lists are not read as current.

| Previous ref | Topic | Resolution | Decision |
|---|---|---|---|
| OPEN-13 / PC-Q4 | Does the single-vendor Principal remain active after multivendor activation? | **Yes.** P0 remains active and may continue business; Vendor Principals are independent; history is not transferred. | BIZ-D020 |
| Marketer type privacy | What may Online/Offline Marketers see? | **Online:** own attributed orders/limited fields only; no contact/address/phone. **Offline:** contact data only for attributed/assigned customers. | BIZ-D021 |
| Marketer contract formation | Is Administrator approval required? | **No** for normal formation; both parties agree; changes preserve versions. | BIZ-D022 |
| Marketer transfer execution | When does the new contract start? | **Explicit effective date**; Marketer sees/agrees new contract/rate; level preserved; evaluation independent. | BIZ-D022 |
| Marketer suspension appeal | Is there an appeal? | **Yes for suspension** — Representative responds; Administrator only for serious unresolved disputes. This is distinct from no appeal against level calculation/automatic demotion. | BIZ-D022, BIZ-D012 |
| Representative probation | Is there probation? | **Yes** — Administrator-defined duration/criteria; entry into Basic requires Administrator approval. | BIZ-D023 |
| Bonus setter/funding | Who sets and pays? | **Setter pays/delivers**; Representative/Principal/Administrator matrix recorded. Fulfilled bonuses cannot be unilaterally reduced. | BIZ-D026 |
| Product Reference approval | Who approves a new Reference? | **Administrator**, before it becomes official; rejected References cannot publish Offers. | BIZ-D027 |
| Product merge | Is merge automatic? | **No**; only the Administrator approves a merge. | BIZ-D027 |

---

## Resolved by the 2026-11-28 Principal decisions (history preserved)

These Principal blockers were open when the corrected-8.2 work was reported.
They are recorded here as **RESOLVED** (or partially resolved, with the remaining
scope named) so the earlier open lists are not read as current.

| Previous ref | Topic | Resolution | Decision |
|---|---|---|---|
| OPEN-09 / DP-1 / PC-D1 | Principal persistence, creation and one-active-P0 enforcement | **Durable Core-owned Principal table; P0 created only by a controlled installation/migration pass; zero/multiple active P0 fail closed; `active_scope` unique index enforces one active P0.** | P-01, P-02 |
| OPEN-10 (Phase 8.2 portion) | Explicit Administrator–Principal authorization and bootstrap | **Explicit, audited association; multiple Administrators may share one Principal; `claim` bootstraps the first association only; subsequent grants require an authorized actor.** General delegation/emergency access/onward re-delegation remain **OPEN**. | P-04, P-07, P-08 |
| OPEN-11 / DP-6 | Legacy→Principal mapping | **Deterministic idempotent evidence mapping; ambiguous records reported, never guessed; historical records never rewritten.** | P-06 |
| OPEN-12 | Multi-Principal selection/enforcement | **Authorized-only context switcher; `X-SMA-Principal` revalidated server-side on every protected operation; no cross-Principal leakage.** | P-05 |
| OPEN-22 | Vendor revalidation mechanics | **Persisted revalidation state; access denied unless `valid`; lifecycle audit recorded; no automatic re-binding.** | P-03 |

---

## G. Phase 8.3 — read-only financial visibility (implemented 2026-11-30)

Phase 8.3 was authorized by the Product Owner and executed on top of the
unchanged 8.2 baseline. It created **no new business decision** and changed
no Phase 6/7 financial contract; the technical T3 question is resolved by a
read-only projection record.

| Ref | Topic | Resolution | Record |
|---|---|---|---|
| T3 (`p8-scope-proposal` §7) | Exact mapping of payable/paid and settlement/payment history to durable/settlement records | **RESOLVED** — payable = POSTED `beneficiary_payable` journal lines through `SettlementService::beneficiaryBalanceMinor()`; paid = `confirmed_success`/`reconciled_closed` payment records; history = recorded batch/payment/commission allow-lists. No invented or computed balance. | [p83-t3-ledger-mapping.md](p83-t3-ledger-mapping.md) |
| P83-R1 | Live payable/paid amount acceptance on the current WAMP stack | **ENVIRONMENT PREREQUISITE** — the live stack has no P7 durable journal schema, so the portal correctly fails closed (`durable_unavailable`); it does not fabricate a zero. Provisioning the P7 durable journal is not Phase 8.3 code work. | [p83-implementation-report.md](p83-implementation-report.md) |
| P83-R2 | Dokan-present 8.3 acceptance | **DEFERRED** — Dokan is inactive on the live site; no activation was performed. | [p83-implementation-report.md](p83-implementation-report.md) |
| P83-R3 | Cypress E2E for the portal | **DEFERRED / NOT EXECUTED** — no authorized `SMA_E2E_BASE_URL` environment; E2E self-skips and is never counted as passing. Component specs were executed. | [p83-implementation-report.md](p83-implementation-report.md) |
| P83-R4 | 8.2 AC-16 live legacy-link HTTP battery | **REMAINS NOT EXECUTED** from 8.2; unchanged by 8.3. | [p82-implementation-report.md](p82-implementation-report.md) |

`OPEN-19` (8.2 scope/acceptance) is not reopened or re-scoped here; 8.3 is a
separate authorized milestone.

---

## H. Phase 8.4 — client own-orders surface (implemented 2026-12-01)

Phase 8.4 was authorized by the Product Owner and executed on top of the
unchanged 8.2/8.3 baselines. It created **no new business decision**: the
client audience, ownership rule and data prohibitions are P8-D2.

| Ref | Topic | Resolution | Record |
|---|---|---|---|
| T4 (`p8-scope-proposal` §7) | Client-visible attribution status | **STILL OWNER-UNRESOLVED; NOT DECIDED HERE.** The delivered UI reports only the factual state: exactly one distinct non-conflict attribution lifecycle status (`attributed` / `voided` / `refund_observed`), or `null` when no record exists or records conflict. `null` renders as an explicit "no attribution record" state. Conflict records are fact statements, not claims, and are excluded. No business label, precedence rule or customer-facing wording decision is invented. | [p84-t4-client-attribution-status.md](p84-t4-client-attribution-status.md) |
| P84-R1 | Cypress E2E for the client surface | **DEFERRED / NOT EXECUTED** — no authorized `SMA_E2E_BASE_URL`; E2E self-skips and is never counted as passing. Component spec executed (8/8). | [p84-implementation-report.md](p84-implementation-report.md) |
| P84-R2 | Live client with real own orders | **PARTIAL** — the live probe confirms route registration and guest/admin fail-closed behaviour; the live DB had no `customer`-role account to exercise a positive read, and no account was created (no DB mutation). The positive path is covered by the WP-free suite and the Cypress component spec. | [p84-implementation-report.md](p84-implementation-report.md) |
| P84-R3 | Dokan-present client acceptance | **DEFERRED** — Dokan is inactive on the live site; no activation was performed. The client surface references no provider function. | [p84-implementation-report.md](p84-implementation-report.md) |
| P84-R4 | 8.2 AC-16 / 8.3 environment items | **UNCHANGED** — remain deferred exactly as recorded in G. | [p83-implementation-report.md](p83-implementation-report.md) |

`OPEN-19` is not reopened or re-scoped; 8.4 is a separate authorized
milestone. §7-T4 remains an owner decision and is listed here as unresolved.

---

## I. Phase 8.5 — existing notifications display (implemented 2026-12-01)

Phase 8.5 was authorized by the Product Owner and executed on top of the
unchanged 8.1–8.4 baselines. It created **no new business decision** and no
notification system: P8-D6 authorizes display only, and Phase 9 owns
notification-system development.

| Ref | Topic | Resolution | Record |
|---|---|---|---|
| T5 (`p8-scope-proposal` §7) | Which per-user notifications exist today and their semantics | **STILL OWNER-UNRESOLVED; NOT DECIDED HERE.** The repository and live DB contain no durable per-user notification source; the Phase 4.7 ledger is content-free, recipient-less and in-process, with durable persistence BLOCKED and no delivery handler. The delivered surface therefore reports a typed `unavailable` with `items: []` and refuses unexpected non-empty payloads. No category, ownership rule, status, read semantic or privacy rule is invented. Exact owner questions: source/contract, categories/types, recipient ownership, read/unread semantics, privacy/retention, durable engine persistence. | [p85-t5-notification-source.md](p85-t5-notification-source.md) |
| P85-R1 | Live positive notification read | **NOT EXECUTED / IMPOSSIBLE TODAY** — no notification source exists; the honest unavailable projection is the verified outcome. No record was seeded or simulated. | [p85-implementation-report.md](p85-implementation-report.md) |
| P85-R2 | Cypress E2E for the notifications surface | **DEFERRED / NOT EXECUTED** — no authorized `SMA_E2E_BASE_URL`; E2E self-skips and is never counted as passing. Component spec executed (12/12). | [p85-implementation-report.md](p85-implementation-report.md) |
| P85-R3 | Dokan-present notification acceptance | **DEFERRED** — Dokan is installed but inactive on the live site; no activation was performed. The notification surface references no provider function. | [p85-implementation-report.md](p85-implementation-report.md) |
| P85-R4 | Durable Phase 4.7 ledger persistence | **BLOCKED** by the Phase 4.7 owner decision; not started. Any recipient-aware persistence is a Phase 9 / architecture decision. | [p85-t5-notification-source.md](p85-t5-notification-source.md) |
| P85-R5 | 8.2 AC-16 / 8.3–8.4 environment items | **UNCHANGED** — remain deferred exactly as recorded in G and H. | [p84-implementation-report.md](p84-implementation-report.md) |

`OPEN-19` is not reopened or re-scoped; 8.5 is a separate authorized
milestone. §7-T5 remains an owner decision and is listed here as unresolved.

## J. Phase 8.6 — hardening & final QA (executed 2026-12-02)

Phase 8.6 was authorized by the Product Owner and executed on top of the
unchanged 8.1–8.5 baselines. It created **no new business decision** and
changed no accepted business rule. Two in-scope defects were fixed (test
harness parity; `access.offline` localization). Every item below remains
open/deferred; none is closed by this mission.

| Ref | Topic | Resolution | Record |
|---|---|---|---|
| P86-R1 | Phase 8.2 AC-16 live legacy-link battery | **UNCHANGED — NOT EXECUTED.** Remains deferred exactly as recorded in G. | [p86-implementation-report.md](p86-implementation-report.md) |
| P86-R2 | Phase 8.2 A10 correction workflow + delegation/emergency access | **OPEN — owner decision.** Not decided here. | [p86-implementation-report.md](p86-implementation-report.md) |
| P86-R3 | Phase 8.2 A11 customer self-service | **OPEN per authoritative records.** Not decided here. | [p86-implementation-report.md](p86-implementation-report.md) |
| P86-R4 | Missing live P7 durable journal schema | **BLOCKED (environment).** 8.3 financial reads still fail closed. | [p86-implementation-report.md](p86-implementation-report.md) |
| P86-R5 | Dokan-present acceptance (8.3/8.4/8.5) | **NOT EXECUTED** — Dokan inactive; no activation performed. | [p86-implementation-report.md](p86-implementation-report.md) |
| P86-R6 | Cypress E2E (8.3/8.4/8.5) | **NOT EXECUTED** — no authorized `SMA_E2E_BASE_URL`; 22 self-skips, 0 passes. | [p86-implementation-report.md](p86-implementation-report.md) |
| P86-R7 | Phase 8.4 live positive client-order read | **NOT EXECUTED** — 0 customer accounts; no data created. | [p86-implementation-report.md](p86-implementation-report.md) |
| P86-R8 | Phase 8.5 T5 notification source/categories/ownership/read/privacy | **OPEN — owner decision** (unchanged from §I). | [p85-t5-notification-source.md](p85-t5-notification-source.md) |
| P86-R9 | Phase 4.7 durable notification-ledger persistence | **BLOCKED** by the Phase 4.7 owner decision; not started. | [p86-implementation-report.md](p86-implementation-report.md) |
| P86-R10 | Plugin-wide HPOS compatibility declaration | **OBSERVATION** — portal reads are HPOS-safe via CRUD; legacy code outside `src/Portal` was not audited; no declaration added. | [p86-implementation-report.md](p86-implementation-report.md) |

`OPEN-14`, `OPEN-15` and `OPEN-16` remain unchanged (see D). No entry in this
register is closed by Phase 8.6.

## K. Phase 9 — implemented (2026-12-04); NOT owner-accepted

### K.1 Implementation status

**Status: IMPLEMENTED — NOT OWNER-ACCEPTED.** The complete approved Phase 9
scope (188 requirements, 199 acceptance criteria, `P9-PO-01…P9-PO-29`) is
implemented and verified with executed automated suites. Full evidence:
[../phases/phase-09/IMPLEMENTATION_REPORT.md](../phases/phase-09/IMPLEMENTATION_REPORT.md).
Remaining items are verification/acceptance actions, not missing features:

| Ref | Topic | Status |
|---|---|---|
| P9-LIVE | Live WordPress/MySQL migration + integration execution | **BLOCKED** — no live DB runtime in this environment |
| P9-E2E | Cypress E2E against a real site | **NOT EXECUTED** — 22 self-skips without `SMA_E2E_BASE_URL` |
| P9-DOKAN | Real Dokan-present browser runtime | **BLOCKED** — Dokan inactive; adapter/surface covered by unit tests |
| TD-07b | Commercial email-provider selection | **DEFERRED** — `wp_mail` baseline in use; no provider selected |
| P9-ACCEPT | Product Owner acceptance | **OPEN — not granted** |

### K.2 Historical design record (2026-12-03)

The Product Owner approved the Phase 9 product scope through 29 decisions. The
complete documentation set exists under
[docs/phases/phase-09/](../phases/phase-09/): PRODUCT_SPECIFICATION.md
(**P9-PO-01…P9-PO-29**; **188** normative requirements), ARCHITECTURE.md,
ACCEPTANCE_CRITERIA.md (**199** criteria), DECISIONS.md,
IMPLEMENTATION_READINESS.md and TRACEABILITY_MATRIX.md. The 2026-12-03
finalization recorded `PO-DEC-01…07` as `P9-PO-23…29`, closed all seven former
product questions, and resolved the engineering decisions as `ER-01…ER-15`. The
earlier scope-reconciliation record is reconciled, not deleted.

**Legacy reconciliation (preserved):** P9-R1 is resolved at the product-scope
level; P9-D1…P9-D8 are answered at the product level, and their remaining
technical parts are resolved by the P9-TD/ER items below.

| Ref | Topic | Resolution | Record |
|---|---|---|---|
| P9-R1 | Authoritative Phase 9 scope, deliverables and acceptance criteria | **IMPLEMENTED — NOT OWNER-ACCEPTED** — 188/188 requirements and 199/199 AC contracts; live integration/E2E/Dokan-present variants remain blocked. | [../phases/phase-09/IMPLEMENTATION_REPORT.md](../phases/phase-09/IMPLEMENTATION_REPORT.md) |
| P9-D1 | Notification source and contract (T5.1) | Product answered; schema/store = **ER-02**, engine = **ER-01**. | [../phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §6 |
| P9-D2 | Notification categories, types and labels (T5.2) | Product answered; predefined categories = **P9-PO-26**, Impact defaults = **P9-PO-27**. | [../phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §6 |
| P9-D3 | Recipient ownership/visibility, incl. change-of-supervisor/Principal (T5.3) | Resolved; human mapping = **P9-PO-24**, relationship change = **P9-PO-25**, Vendor surface = **P9-PO-23**, storage = **ER-03a**. | [../phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §6 |
| P9-D4 | Read/unread semantics and allowed operations (T5.4) | Product answered; storage = **ER-04a**, Email UI presentation = **ER-04b**. | [../phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §6 |
| P9-D5 | Privacy, retention and localization specifics (T5.5) | Resolved; durations/expiry = **P9-PO-28**, allow-list = **P9-PO-29**, audit protection = **ER-11a/ER-11b**, localization = **ER-15**. No consent requirement exists. | [../phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §6 |
| P9-D6 | Persistence architecture — durable ledger vs separate store (T5.6) | Product answered; architecture = **ER-01/ER-02**. | [../phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §6 |
| P9-D7 | Delivery channels / providers | Resolved; queue = **ER-06**, email adapter = **ER-07a**, provider selection = **TD-07b** (deferred operational), Vendor In-App = **P9-PO-23**. | [../phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §6 |
| P9-D8 | Administrative management capabilities | Product answered; no extra operations may be invented. | [../phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §6 |

**Technical decisions resolved:** P9-TD-01…P9-TD-15. The four Group A
sub-decisions are resolved by **P9-PO-24**, **P9-PO-25**, **P9-PO-28** and
**P9-PO-29**; the 17 Group B sub-decisions are resolved as **ER-01…ER-15**
([ARCHITECTURE.md](../phases/phase-09/ARCHITECTURE.md) §22.2); **TD-07b** (email
provider selection) remains deferred operational on the `wp_mail` baseline.
**No open Product Owner question remains.**

**Readiness:** **IMPLEMENTED — NOT OWNER-ACCEPTED.** Remaining items: live
WordPress/MySQL integration, Cypress E2E, real Dokan-present runtime, deferred
`TD-07b`, and Product Owner acceptance. No consent requirement is approved or
introduced.

`OPEN-14`, `OPEN-15`, `OPEN-16`, `OPEN-20`, `OPEN-21`, `OPEN-23`, `OPEN-24`
and all Phase 8 deferred items remain unchanged. T5 and the Phase 4.7
durable-ledger obligation remain open.

---

## Cross-references

- Decision index: [DECISIONS.md](./DECISIONS.md).
- P8-D9 open questions Q1–Q8 / DP-1–DP-8:
  [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md).
- P8-D10 open questions PC-Q1…PC-Q6 / PC-D1…PC-D3:
  [p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md).
- Corrected-8.2 open questions U1–U9 / D1–D10:
  [p82-scope-correction.md](p82-scope-correction.md).
- Phase 8.2 proposal acceptance criteria:
  [p82-final-proposal.md](p82-final-proposal.md).
