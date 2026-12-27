# P8-D10 — Single-Vendor Principal Cardinality (MVP Constraint)

> **STATUS: OWNER-APPROVED DECISION — DOCUMENTATION ONLY — NOTHING
> IMPLEMENTED OR AUTHORIZED**
>
> Recorded 2026-11-20 during a documentation-only governance mission. This
> record states an **owner-approved decision** (P8-D10) and the design
> implications that follow from it. It authorizes **no** Principal entity,
> storage, cardinality enforcement, resolver, grant, migration, test or UI
> work. Phase 8.2 implementation remains **NOT AUTHORIZED**.
>
> Related records: [DECISIONS.md](./DECISIONS.md) (index),
> [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md)
> (standalone Principal and delegated administration),
> [p82-scope-correction.md](p82-scope-correction.md) (correction record),
> [p82-final-proposal.md](p82-final-proposal.md) (Phase 8.2 proposal),
> [ARCHITECTURE.md](../architecture/ARCHITECTURE.md),
> [GOVERNANCE.md](../governance/GOVERNANCE.md).
>
> **Resolution note (2026-11-22):** PC-Q4 / PC-D2 / OPEN-13 (mode-transition
> semantics) were resolved by **BIZ-D020**. The single-vendor Principal
> remains active after multivendor activation and may continue business;
> Vendor Principals are independent and history is not transferred. The
> historical open question is annotated here, not deleted.

## 1. Requirement provenance

| Class | Content in this document | Authority |
|---|---|---|
| Owner-approved decision | §2 (P8-D10) — single-vendor Principal cardinality and the future multi-Principal path | Owner instruction of 2026-11-20 (recorded as an owner statement) |
| Previously approved decisions | P8-D7 (business/portal model), P8-D8 (provider adapter), P8-D9 (standalone Principal, delegated administration) | Owner instructions 2026-11-19, as recorded in [DECISIONS.md](./DECISIONS.md) |
| Verified codebase facts | §6 — every claim is file-cited from read-only inspection | Read-only source inspection (2026-11-19/20) |
| Agent proposals | §5 (design implications), §7 (integrity rules), §8 (risks) | Proposal only — no implementation authority |
| Unresolved | §9 (PC-Q1…PC-Q6, PC-D1…PC-D3) | Open questions; never silently converted into decisions |

## 2. The owner-approved decision (P8-D10)

### 2.1 Core statement

In **single-vendor mode**, the MVP has **exactly one active Principal per
site**. The Principal remains the standalone business-ownership identity
approved in P8-D9 — it is **not** a WordPress user, role or capability, and
it is **not** the System Administrator account. The **business** (the site
owner in the business sense) is the Principal; the WordPress administrator
account that administers it is not.

This is an **MVP cardinality constraint**, not an architectural ceiling:
the architecture must **not** be inherently limited to one Principal, and a
future path to multiple independent Principals must remain open.

### 2.2 Single-vendor mode (normative)

1. **Exactly one active Principal exists per site** during the MVP.
2. The Principal is a standalone record (P8-D9); its existence is
   independent of any WordPress administrator account.
3. Changing, deleting or replacing the WordPress administrator does **not**
   change the Principal, its cardinality or its ownership.
4. The System Administrator administers that Principal; administration is
   not ownership and does not create a second Principal.
5. Representatives and Marketers operate within that Principal's business
   structure; a Representative may have their own Marketers (P8-D7).
6. The single-vendor Principal is **not** modelled as "the site
   administrator's user id", "the first administrator", or "whichever user
   currently holds `manage_options`".

### 2.3 Future multi-Principal path (normative constraint)

1. The architecture must not encode "there can only ever be one Principal"
   as a structural assumption in identifiers, storage keys, resolver
   signatures or query shapes.
2. Cardinality is enforced as an **MVP policy/invariant at the Principal
   lifecycle boundary**, not as a reason to hard-code a singleton global.
3. Every Principal-scoped operation must be expressed in terms of an
   explicit **Principal reference** (identifier), so that adding a second
   Principal later is an additive change rather than a redesign of
   ownership, authorization or financial referencing.
4. The MVP must not introduce multi-Principal **operational** complexity:
   no Principal switcher, no multi-Principal navigation, no cross-Principal
   aggregation, no multi-Principal administration UI.
5. How a second Principal would eventually be created remains **undecided**
   (see PC-Q1…PC-Q3, PC-Q5, PC-Q6). The **mode transition is decided**
   (BIZ-D020): the single-vendor Principal remains active after multivendor
   activation and may continue business alongside independent Vendor
   Principals.

### 2.4 Multivendor mode (normative)

Each **valid Vendor** is an independent Principal, subject to the approved
provider-adapter and Vendor-validation rules (P8-D8). In multivendor mode
the "one active Principal per site" constraint does **not** apply; each
validated Vendor maps to its own Principal. Vendor administration stays
inside the provider dashboard (P8-D7), and no Synergy Vendor Portal is
introduced.

### 2.5 What this decision explicitly does NOT decide

- The Principal **storage shape** (post type, meta, option, table) — still
  P8-D9 Q8 / DP-1.
- The **enforcement mechanism** for the one-active-Principal invariant
  (PC-Q1).
- **Mode-transition semantics** when a multivendor provider is activated or
  deactivated (PC-Q4). **Resolved 2026-11-22 by BIZ-D020:** the single-vendor
  Principal remains active and may continue business; Vendor Principals are
  independent and history is not transferred.
- Whether the plugin must behave identically on WordPress multisite
  (PC-Q2).
- Archival/reactivation rules for an inactive Principal (PC-Q3, PC-Q5).
- Any migration of existing vendor-user-id records (P8-D9 DP-6).
- Delegation policy, grant cardinality or emergency access (P8-D9
  DP-2…DP-5).
- Any UI, REST route, capability or schema change.

## 3. Why cardinality is a separate concept

P8-D9 separates **ownership**, **administration** and **delegation**.
P8-D10 adds a fourth, narrower dimension: **how many ownership identities
may be active at once**.

| Concept | Question | MVP answer |
|---|---|---|
| Ownership (P8-D9) | Whose business relationship is this? | The Principal record |
| Administration (P8-D9) | May this account manage it? | Explicit Principal-scoped grant |
| Delegation (P8-D9) | May this account extend administration? | Owner policy (undecided) |
| **Cardinality (P8-D10)** | How many active Principals may exist? | **Exactly one in single-vendor MVP; one per valid Vendor in multivendor** |

Cardinality must not be confused with identity:

- A **single** Principal does not mean a single administrator, a single
  Representative or a single Marketer.
- Multiple WordPress administrators do **not** imply multiple Principals.
- Multiple Vendors in multivendor mode **do** imply multiple Principals
  (each validated Vendor), and that is not a violation of P8-D10.

## 4. Relationship to previously approved decisions

| Decision | Relationship |
|---|---|
| **P8-D7** | **Extended, not superseded.** P8-D7 fixes the business model and portal audience; P8-D10 fixes the MVP cardinality of the single-vendor Principal. Every P8-D7 clause stands. |
| **P8-D8** | **Unaffected.** The provider-adapter boundary and Dokan-only authorization are unchanged; multivendor Principals are still created only through validated Vendor identities. |
| **P8-D9** | **Complemented.** P8-D9 defines what a Principal is and how it is administered; P8-D10 states how many may be active in the MVP and forbids a structural single-Principal assumption. The ownership/administration separation is unchanged. |
| **P8-D4** | **Unaffected (Vendor portion already superseded by P8-D7).** The unified My Account entry, identity-aware sections, React and no-wp-admin-for-ordinary-users clauses stand; the portal remains Rep/Marketer-only. |
| **P8-D5** | **Reaffirmed.** Legacy interfaces (including the legacy Representative dashboard) remain until behavioral parity is demonstrated and retirement is separately approved. |

No decision is deleted or rewritten. P8-D10 is additive.

## 5. Design implications (proposal — not implementation)

These are **proposed** consequences for any future authorized
implementation. They are not code and authorize nothing.

1. **Principal reference, not a global singleton.** Resolution returns a
   Principal identifier (or an explicit "no Principal" result). Call sites
   take the reference as an argument; they must not read a single global
   "current Principal" option implicitly.
2. **Cardinality enforced at the lifecycle boundary.** Creation/activation
   of a single-vendor Principal is the only place the MVP invariant is
   enforced; read paths assume at most one *active* Principal and must
   still fail closed if they observe more.
3. **Queries are Principal-scoped.** Agreements, attribution, supervision
   and reporting queries filter by Principal reference, never by "the
   site's Principal" implicitly, so a second Principal later does not
   require changing every query.
4. **No multi-Principal UX in the MVP.** One portal context per
   Representative/Marketer; no switcher, no aggregation, no
   cross-Principal lists.
5. **Uniqueness is server-side.** A hidden UI control, a disabled button or
   a menu condition is never the enforcement of the one-Principal
   invariant.
6. **Detection of an inconsistent state fails closed.** If the MVP resolver
   observes zero or multiple active single-vendor Principals, it denies
   Principal-scoped operations and records a diagnostic through the
   existing Core logging channel; it does not pick one arbitrarily.
7. **No storage decision is implied.** The mechanism (PC-Q1) and the record
   shape (P8-D9 DP-1) remain owner decisions.

## 6. Verified current-state findings (read-only)

| # | Finding | Evidence | Consequence for P8-D10 |
|---|---|---|---|
| 1 | No Principal record exists anywhere in the plugin. | No owner/principal option, meta key, post type or table was found by full-source search (P8-D9 §6). | Cardinality has nothing to enforce yet; both the record (DP-1) and the mechanism (PC-Q1) are blockers. |
| 2 | Identity and ownership are WordPress-user-centric. | `IdentityInterface::id()` returns a WP user id (`src/Core/Identity/IdentityInterface.php:22-27`); `CurrentUser` wraps `wp_get_current_user()`; `AccessManager` compares `post_author` to `identity->id()` (`src/Core/Access/AccessManager.php:283`). | A Principal reference must be introduced additively; today "owner" is a user id. |
| 3 | Commercial records bind vendor/party to WP user ids. | `src/Commercial/Shared/CommercialGateway.php:842-848, 880-883, 916-923, 1074-1084, 1183, 1546`. | Existing rows cannot be counted or de-duplicated as Principals without a mapping (P8-D9 DP-6). |
| 4 | The financial layer is reference-based, not user-id-typed. | `FinancialJournalLine` typed subledgers + `beneficiary_ref` (up to 64 chars) — `src/Commercial/.../FinancialJournalLine.php:52-55, 66, 130-133` (P8-D9 §6.3). | A Principal reference can be carried without changing ledger math, but historical references are user ids. |
| 5 | Administrator authority is capability-based, not ownership-based. | `manage_options` gates (`AdminAppAssets.php:66,79`; `RepresentativeAdmin.php:198-280`; `RepresentativeAjax.php:39`). | "One administrator" and "one Principal" are unrelated; P8-D10 does not change admin gates. |
| 6 | `synergyAgent` is shared by Representatives and Administrators. | `src/Core/Identity/Roles.php:130-137, 180-182`; `src/functions.php:276-282`. | No capability may be used to infer Principal existence or cardinality. |
| 7 | Marketer hierarchy is not Principal-rooted. | `sma_marketer_hierarchy` parent chain, depth 1..8, may contain a Marketer as parent (P8-D9 §6; 8.2 U3). | Cardinality does not fix supervision ambiguity; supervision resolution remains a separate blocker. |
| 8 | No cardinality invariant is expressed anywhere. | No code or option enforces "one active Principal"; the concept does not exist in the repository. | The invariant is entirely prospective and must be designed before implementation. |

## 7. Security and integrity requirements (normative for any future work)

1. **Server-side uniqueness.** The one-active-Principal invariant is
   enforced in server-side code paths (and, if storage permits, a storage
   constraint), never only in the UI or REST request validation.
2. **Fail closed on ambiguity.** Zero or multiple active single-vendor
   Principals in the MVP must deny Principal-scoped access, not select a
   default.
3. **No implicit creation.** A Principal is never created as a side effect
   of an administrator login, a role grant, a provider activation or a
   portal request.
4. **Ownership continuity.** Deleting/replacing the WordPress administrator
   must not delete, replace, duplicate or re-point the Principal (P8-D9).
5. **Attribution.** Any future Principal lifecycle action (create, archive,
   reactivate) must be attributable to the acting account.
6. **Audit candidates (not a schema).** Principal created / archived /
   reactivated / invariant violation detected; actor, Principal reference,
   timestamp, mode. Retention and storage are undecided.
7. **No capability-based inference.** `manage_options`, `synergyAgent`, a
   Dokan `seller` role or provider presence never proves Principal
   existence, count or identity.

## 8. Migration and compatibility risks

| # | Risk | Why it matters | Mitigation direction (proposal only) |
|---|---|---|---|
| PC-R1 | The one-Principal MVP invariant is encoded as a **singleton option/meta** holding the Principal id. | Future multi-Principal support would require a data migration and every call site would need rewriting. | Keep the invariant at the lifecycle boundary; store/return Principal references; do not hard-code a single global id in business queries. |
| PC-R2 | Call sites read "the Principal" implicitly. | A second Principal later becomes a breaking redesign instead of an additive change. | Require an explicit Principal reference argument in resolver/query APIs. |
| PC-R3 | Existing records have no Principal dimension. | Cardinality cannot be reconciled with historical agreements/commissions/financial references without mapping. | Mapping strategy is P8-D9 DP-6; never rewrite historical money. |
| PC-R4 | Mode transition (single-vendor ↔ multivendor) changes the active Principal set. | **Resolved by BIZ-D020:** the single-vendor Principal stays active alongside Vendor Principals; history is not transferred. | Implement the approved coexistence rule when separately authorized; do not silently convert Principals. |
| PC-R5 | Uniqueness enforced only in UI/REST validation. | Direct DB/CLI/code paths could create a second active Principal. | Enforce server-side; fail closed on violation. |
| PC-R6 | Archiving a Principal for cardinality reasons could orphan financial history. | Ownership continuity and immutable financial records are approved requirements. | Separate "inactive" from "deleted"; never delete records with financial references. |
| PC-R7 | Test fixtures assume exactly one Principal. | Multi-Principal defects would stay invisible, and the future path would be unproven. | Fixtures must include a "second Principal" negative case even while the MVP rejects it. |

## 9. Open questions and owner decisions

### 9.1 Open questions (recorded, not decided)

| # | Question | Consequence if unresolved |
|---|---|---|
| PC-Q1 | What mechanism enforces "exactly one **active** single-vendor Principal" (unique option, singleton-guarded post type, table constraint, lifecycle service), and what happens on a second creation attempt (reject, require archive, error)? | Blocks any Principal implementation and any cardinality test. |
| PC-Q2 | Is the invariant per **site**, per **network** or per **blog** on WordPress multisite? | Changes the enforcement point and the storage model. |
| PC-Q3 | Can an inactive/archived single-vendor Principal be reactivated, and does reactivation interact with the one-active invariant? | Determines lifecycle API and error semantics. |
| PC-Q4 | When a multivendor provider becomes active (single-vendor → multivendor), does the single-vendor Principal remain active, become inactive, or coexist with Vendor Principals? | **RESOLVED 2026-11-22 by BIZ-D020:** the single-vendor Principal remains active and may continue business alongside independent Vendor Principals. Retained for history. |
| PC-Q5 | Do **historical** Principals (kept only for financial/agreement history) count against cardinality? | Determines whether "active" is a status field or a record-count rule. |
| PC-Q6 | Must the MVP resolver API already expose a **list** lookup (even if it returns at most one), or is a single nullable reference sufficient for the future path? | Determines the resolver signature and how additive the future change is. |

### 9.2 Owner decisions required before implementation

Numbered **PC-D1…PC-D3** to avoid colliding with the corrected-8.2 decisions
D1–D10 and the P8-D9 decisions DP-1–DP-8.

| ID | Decision |
|---|---|
| PC-D1 | Approve the enforcement mechanism and second-creation behaviour for the one-active-Principal invariant (PC-Q1, PC-Q3, PC-Q5). |
| PC-D2 | Approve mode-transition semantics for the single-vendor Principal (PC-Q4). **Resolved by BIZ-D020 (2026-11-22).** |
| PC-D3 | Confirm the multisite scope of the invariant (PC-Q2). |

PC-Q6 is a design question that can be resolved by the implementation
proposal once PC-D1 is decided.

### 9.3 Resolution note (2026-11-28, Phase 8.2 scope)

**PC-D1 is RESOLVED by P-02**
([p82-principal-decisions.md](p82-principal-decisions.md)). The enforcement
mechanism is a dedicated durable Core-owned Principal table with:

- a **controlled installation/migration pass** that creates the P0 once;
- a `active_scope` generated column (`single_vendor` + `active` only) with a
  `UNIQUE KEY uq_active_single_vendor`, so a second active P0 is rejected at the
  storage layer as well as by `PrincipalLifecycleService`;
- fail-closed resolution: zero or multiple active P0 records deny access with a
  diagnostic and never pick arbitrarily.

PC-Q1, PC-Q3 and PC-Q5 are answered for Phase 8.2. PC-Q2 (network scope) remains
a WordPress-multisite design question; the implementation keys P0 by the current
site id (`single_vendor:site:<blog_id>`), which is the Phase 8.2 single-site
behaviour. PC-Q6 is satisfied by the list lookup
(`WpPrincipalRepository::activeSingleVendors()`), which returns zero, one or
(misconfigured) many for fail-closed handling.

## 10. Authorization boundary

This record does **not** authorize:

- creating a Principal record, storage, option, meta key or table;
- implementing the one-active-Principal invariant or any lifecycle service;
- adding Principal references to commercial, attribution or financial
  records;
- changing resolvers, capabilities, roles or `manage_options` usage;
- building a Principal switcher or any multi-Principal UI;
- implementing Phase 8.2, 8.3 or any later milestone;
- any provider adapter or any provider other than Dokan;
- any test, migration, schema or database change.

Phase 8.2 remains **NOT AUTHORIZED / NOT STARTED**. P8-D10 is design input
for the owner's review of
[p82-final-proposal.md](p82-final-proposal.md).

## 11. References

- [DECISIONS.md](./DECISIONS.md) — P8-D1..D10 index and annotations.
- [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md) — standalone Principal, ownership/administration/delegation, Q1–Q8 / DP-1–DP-8.
- [p82-scope-correction.md](p82-scope-correction.md) — Phase 8.2 correction record and provenance.
- [p82-final-proposal.md](p82-final-proposal.md) — consolidated Phase 8.2 proposal (proposal only).
- [p8-scope-proposal.md](p8-scope-proposal.md) — Phase 8 consolidated scope.
- [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) — ownership, administration, delegation and cardinality.
- [GOVERNANCE.md](../governance/GOVERNANCE.md) — owner-approval and evidence rules.
- [PROJECT_STATUS.md](../PROJECT_STATUS.md) — current status and blockers.
