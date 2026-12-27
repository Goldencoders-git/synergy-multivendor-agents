# Representatives — Domain Specification

> **Status:** Current approved business specification. Detailed decision
> records are authoritative for the decisions cited; this document summarises
> the current rule and links to them.
> **Implementation authorization:** NONE. This specification does not authorize
> code, schema or migrations.
> **Related:** [DECISIONS.md](../decisions/DECISIONS.md),
> [ARCHITECTURE.md](../architecture/ARCHITECTURE.md),
> [open-decisions.md](../decisions/open-decisions.md).

## 1. Identity and lifecycle

A **Representative** is a commercial actor who works with one or more
Principals and may have their own Marketers.

- Identity is resolved from Representative profile/agreement records scoped to
  a Principal. It is **never** inferred from `synergyAgent`, a WordPress role,
  or the current administrator account (P8-D7, P8-D9).
- Enrollment, agreement and lifecycle state remain governed by the existing
  commercial contracts until a separately authorized implementation changes
  them.
- No new Representative entity, table or migration is authorized by this
  document.

**Verified current-state note:** the existing code models a Representative as a
WordPress user with a `representative` role and agreement/enrollment records;
`synergyAgent` is held by `representative` and `administrator`
(`src/Core/Identity/Roles.php:130-137, 180-182`). This is a technical fact, not
the approved identity model.

## 2. Multiple Principal relationships

A Representative **may work with multiple Principals** (BIZ-D001). Each
Representative–Principal relationship is independent:

- own agreement and scope;
- own evaluation context;
- own visibility boundary.

A Representative's activity is resolved **per Principal**. There is no
Principal switcher or aggregation in the MVP. Ambiguous or missing Principal
context fails closed.

> The single-vendor MVP still has exactly one active Principal per site
> (P8-D10). BIZ-D001 removes the structural assumption that a Representative is
> limited to one Principal; it does not authorize multi-Principal single-vendor
> operation or multi-Principal UI. After multivendor activation, the
> single-vendor Principal (P0) remains active alongside independent Vendor
> Principals (BIZ-D020).

Ending one Representative–Principal relationship does **not** globally suspend
or terminate the Representative. Only activity under the affected Principal
stops; other valid Principal relationships continue. Historical contracts,
attribution, orders, commissions and claims are preserved (BIZ-D005,
BIZ-D019).

## 3. Contracts with Principals

- A Representative's contract is with a **Principal**.
- The contract record is Principal-scoped; it must not be inferred from the
  WordPress administrator account (P8-D9).
- Existing agreement records bind a legacy vendor WP-user id; that value is a
  **legacy vendor-account reference**, not a Principal id
  (`src/Commercial/Shared/CommercialGateway.php:960-972`; P8-D9 R1/R2).
- Mapping legacy records to Principals is **OPEN** (OPEN-11) and must not
  rewrite historical money (BIZ-D019).

## 4. Collaboration termination

Ending a Representative–Principal relationship:

- stops Marketer activity **only within that Principal's scope** (BIZ-D005);
- does **not** terminate the Marketer's relationship with the Representative;
- does **not** affect the Representative's other valid Principal relationships;
- does **not** rewrite historical orders, attribution, commissions,
  settlements, ownership or financial claims (BIZ-D019).

The detailed termination and settlement procedure is **OPEN** (OPEN-05).

## 5. Probation, inactivity and suspension

- **Probation** is an approved initial state for a new Representative
  (BIZ-D023).
  - The Administrator defines the probation **duration and criteria**.
  - Probation permits the approved limited commercial activity and Marketer
    recruitment.
  - Entry into **Basic requires Administrator approval**.
- **Inactive** and **suspended** states are distinct from termination and from
  each other, with their own authority and effects (BIZ-D023).
- A suspended Representative does not automatically lose unrelated Principal
  relationships or historical records.
- The exact inactivity thresholds and durations are **OPEN** (OPEN-04).
- Probation values (duration, criteria) are Administrator-configured; the
  approved existence and approval gate are not open.

## 6. Levels and performance

### 6.1 Levels

The approved Representative levels are **Basic, Senior, Elite** (BIZ-D014).

- The level is **global** to the Representative, while Principal-specific
  evaluations remain confidential to that Principal relationship.
- The numerical criteria, weights, evaluation periods and thresholds are
  **OPEN** (OPEN-01, OPEN-03). They must not be presented as approved.

### 6.2 Promotion

- The Administrator configures promotion criteria and weights (BIZ-D023).
- **All mandatory promotion criteria must be met.**
- Final promotion approval requires the **Administrator**.
- Promotion is attributable and recorded.

### 6.3 Demotion, warning and remediation

Representative demotion may be:

- **Administrator-approved**, or
- **automatic**, according to the policy selected by the Administrator
  (BIZ-D010).

The approved remediation lifecycle (BIZ-D023) is:

- a warning and remediation process applies before or alongside demotion as
  configured by the approved policy;
- the Representative may **object and provide evidence**;
- the Administrator may **extend remediation** or **pause demotion**;
- the Representative may **requalify later**;
- low performance triggers **review**, not automatic demotion, unless an
  explicitly approved rule states otherwise.

The exact trigger criteria are **OPEN**. Every level change is attributable
(actor or policy rule).

### 6.4 Evaluation and confidentiality

- Representative performance is **global** to the Representative (BIZ-D023).
- Principal-specific evaluations contribute to the global result while
  remaining **confidential to that Principal relationship**.
- Evaluation criteria and weights are standardized and
  Administrator-configured.
- Weights may reflect **collaboration volume and duration**.
- Performance reporting is available to the Representative for their own
  record, including the permitted evaluation breakdown.
- One Principal must not see another Principal's evaluation of the same
  Representative.
- A Marketer may submit **confidential feedback about their own
  Representative**.
- A new Representative receiving a transferred Marketer may see the Marketer's
  previous performance summary and level, but **not** confidential financial
  details from the previous relationship (BIZ-D009).

### 6.5 Commission and Marketer capacity

- A level change does **not** silently alter active commission agreements; a
  new agreement is required (BIZ-D023).
- A Representative's level does **not** limit Marketer recruitment or
  management capacity.

## 7. Bonus eligibility and responsibility

- Bonus eligibility follows the approved level and performance rules.
- The approved setter/funding matrix, conditional/non-cash rules, evidence,
  earned-bonus protection and dispute path are specified in
  [bonuses-and-goals.md](bonuses-and-goals.md) and BIZ-D026.
- A Representative may set bonuses for their own Marketers within the approved
  scope and is responsible for paying/delivering them.
- A Principal may set bonuses for a Representative within its own
  collaboration and is responsible for paying/delivering them.
- Administrator oversight and payment-stop details remain **OPEN** (OPEN-06).
- No bonus formula or amount is approved by this document.

## 8. Marketer management responsibilities

A Representative:

- recruits and manages their own Marketers;
- is the Marketer's organisational and contractual parent (BIZ-D004);
- has exactly one active Representative per Marketer in the MVP (BIZ-D002);
- may transfer a Marketer only with the three-party consent in BIZ-D006 and
  the execution rules in BIZ-D022;
- does not need Administrator approval for a transfer (BIZ-D007);
- does not need full settlement before a transfer (BIZ-D008);
- may suspend their own Marketer under BIZ-D022, with no mandatory maximum
  duration and the ability to lift early.

Nested Marketer parentage is excluded from the MVP (BIZ-D003).

## 9. Historical records and financial claims

- Historical performance, evaluation, order, attribution, commission,
  settlement, ownership and financial-claim records are preserved (BIZ-D019).
- Transfer, termination and suspension are organisational events; they are not
  historical rewrites.
- Financial visibility is read-only (P8-D3).

## 10. Boundaries and non-goals

- This document does not authorize a Representative entity, schema, migration,
  portal, endpoint or UI.
- It does not define numerical evaluation formulas (OPEN).
- It does not define the final `synergyAgent` disposition (OPEN-14).
- It does not authorize Phase 8.2 or any implementation phase.

## 11. Related documents

- Decisions: [BIZ-D001…D005](../decisions/biz-d001-d005-principal-representative-marketer-model.md),
  [BIZ-D010…D015](../decisions/biz-d010-d015-performance-levels-demotion.md),
  [BIZ-D020…D027](../decisions/biz-d020-d027-business-operations.md),
  [BIZ-D019](../decisions/biz-d019-historical-integrity.md).
- Principal: P8-D9
  ([p8-d9-principal-entity-delegation.md](../decisions/p8-d9-principal-entity-delegation.md)),
  P8-D10 ([p8-d10-principal-cardinality.md](../decisions/p8-d10-principal-cardinality.md)).
- Marketers: [marketers.md](marketers.md).
- Portal/authorization: [portal-and-authorization.md](portal-and-authorization.md).
