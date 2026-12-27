# Marketers — Domain Specification

> **Status:** Current approved business specification. Detailed decision
> records are authoritative for the decisions cited.
> **Implementation authorization:** NONE.
> **Related:** [DECISIONS.md](../decisions/DECISIONS.md),
> [ARCHITECTURE.md](../architecture/ARCHITECTURE.md),
> [open-decisions.md](../decisions/open-decisions.md).

## 1. Identity and Representative ownership

A **Marketer** is a commercial actor recruited and managed by a
**Representative**.

- A Marketer is **organisationally and contractually associated with their
  Representative**, not directly with a Principal (BIZ-D004).
- The Marketer's agreement is made with the Representative (the sponsor/
  authority), not with the Principal.
- A Marketer reaches a Principal relationship **through** the Representative.
- A Marketer never receives a direct Principal grant.

**Verified current-state note:** the existing marketer module stores a
`parent` in the Marketer profile and supports a Representative or Marketer as
parent (`src/Commercial/Marketers/MarketerEnrollmentService.php:261-271`). It
also stores the sponsoring authority in the agreement's `vendor` field
(`src/Commercial/Marketers/MarketerAgreementService.php:170`), which is an
overloaded legacy field, not a Principal reference.

## 2. One active Representative (MVP)

A Marketer has **exactly one active Representative** in the MVP (BIZ-D002).

- Historical (inactive) Representative relationships may exist.
- Moving to another Representative is a **transfer** (section 6).
- No shared or joint Marketer supervision exists in the MVP.
- Multi-Representative Marketer supervision requires a new owner decision.

## 3. Direct hierarchy (MVP)

Marketers are **direct children of Representatives** (BIZ-D003).

- A Marketer may **not** be the parent of another Marketer in the MVP.
- Nested Marketer parentage is excluded from the MVP.
- The supervision chain has depth 1: Marketer → active Representative.
- The existing configurable hierarchy depth (`sma_marketer_hierarchy`, 1..8)
  is a **technical option**, not an approval of nested Marketers. It must not
  be read as MVP authorization.
- A future nested-Marketer model requires a new owner decision.

## 4. Marketer types

The approved MVP types are **Online** and **Offline** (BIZ-D021).

- The **Representative assigns** the type; it may change later.
- A type change affects **future access and activities only**; it does not
  rewrite historical orders, attribution or financial records.
- The type is not an authorization model by itself. The approved access and
  privacy rules are in [customer-management.md](customer-management.md) §3 and
  BIZ-D021.
- Online Marketers must never receive customer contact details, address or
  phone number.
- Offline Marketers receive contact information only for attributed/assigned
  customers, for approved operational follow-up.

## 5. Contracts and agreement lifecycle

- The Marketer agreement is Representative-sponsored (BIZ-D004).
- Contract formation requires the **Marketer's and Representative's**
  agreement. Administrator approval is **not required** for normal formation
  (BIZ-D022).
- Contract changes require **both parties' agreement** and preserve prior
  versions (BIZ-D022).
- **Suspension does not terminate the Marketer agreement automatically**
  (BIZ-D013). Suspension restricts activity; termination is a separate
  lifecycle action.
- Historical agreement records and prior versions are preserved (BIZ-D019,
  BIZ-D022).

## 6. Transfer between Representatives

### 6.1 Required approvals

A transfer requires approval from **all three**:

1. the Marketer;
2. the previous Representative;
3. the new Representative (BIZ-D006).

### 6.2 Administrator approval

**Administrator approval is not required** for a Marketer transfer (BIZ-D007).

### 6.3 Financial settlement

**Full financial settlement with the previous Representative is not a
prerequisite** (BIZ-D008). Previous claims remain independent and preserved.

### 6.4 Information boundary

The new Representative may see the Marketer's **previous status, performance
summary** and **level**, but **not** confidential detailed financial
information from the previous relationship (BIZ-D009). The summary is
server-side filtered.

### 6.5 Execution

- The old contract closes and the new contract starts on an **explicit
  effective date** (BIZ-D022).
- The Marketer **sees and agrees to the new contract and commission rate**
  before the transfer takes effect.
- The Marketer's **level is preserved** on transfer.
- Evaluation under the new Representative is **independent**.
- Attribution and commissions do not cross the transfer boundary; historical
  claims remain with the previous relationship (BIZ-D008, BIZ-D019).
- The exact approval UI/workflow and notification timing are technical design
  matters constrained by these decisions. Any business ambiguity remains
  **OPEN**; do not invent a workflow.

## 7. Exit, suspension, reactivation and termination

### 7.1 Marketer exit and Representative-initiated termination

- A **Marketer's own exit** and a **Representative-initiated termination** are
  distinct procedures (BIZ-D022).
- Each has its own notification, response and **Administrator final-decision**
  procedure.
- The exact timelines, templates and evidence requirements remain **OPEN-21**.

### 7.2 Suspension

- Representative-initiated suspension is **separate from termination and from
  performance demotion** (BIZ-D022).
- Suspension records the **reason, duration and history**.
- The Representative may **lift the suspension early**.
- There is **no mandatory maximum suspension duration**.
- Operational access is revoked **immediately**.
- Customer responsibility returns to the Representative unless reassigned
  (BIZ-D021).
- The Marketer retains access to their own historical financial information
  and valid claims, as approved (BIZ-D019).
- A suspended Marketer may **appeal**; the **Representative responds**, and
  **Administrator involvement is reserved for serious unresolved disputes**
  (BIZ-D022).
- This suspension appeal is distinct from the **absence of an independent
  appeal right against level calculation or automatic demotion** (BIZ-D012).

### 7.3 Reactivation and termination

- **Reactivation** is possible without recreating the agreement.
- **Termination** is a separate lifecycle action with its own authorization.
- **Account retention** after termination: the historical account/record is
  retained for audit and historical integrity (BIZ-D019); the exact retention
  period and data-minimisation rules are **OPEN** where not already governed by
  platform policy.
- Termination preserves account history, valid commission claims, contracts and
  performance records (BIZ-D019).

## 8. Levels and performance

### 8.1 Levels

The approved Marketer levels are **Basic, Silver, Gold, Elite** (BIZ-D015).

The numerical criteria, weights, evaluation periods and thresholds are
**OPEN** (OPEN-02, OPEN-03).

### 8.2 Promotion and automatic demotion

- The Administrator defines upgrade criteria and **all mandatory upgrade
  conditions must be met** (BIZ-D024).
- Final promotion approval requires the **Administrator** (BIZ-D024).
- A Marketer can **continuously see their status and criteria**.
- Marketer demotion is **automatic** (BIZ-D011).
- The Administrator may **suspend** the demotion process or **grant a
  remediation period** (BIZ-D011).
- The exact automatic criteria and remediation duration are **OPEN**.
- Marketers have **no independent appeal right** against their performance
  calculation or automatic demotion (BIZ-D012).
- A level change does **not** silently alter active commission agreements; a
  new agreement is required (BIZ-D024).
- The Representative may suspend their own Marketer; see §7.2.

### 8.3 Performance reporting

- A Marketer sees their own performance/level information and criteria.
- The supervising Representative sees the Marketer's performance within their
  relationship.
- Confidential financial detail from another Representative relationship is
  not exposed (BIZ-D009).
- Historical evaluation records and relationship-specific evaluation history
  are preserved.
- A Marketer can see and respond to their assessment; ordinary assessment
  disputes are handled by the Representative (BIZ-D025).

## 9. Relationship with Representative and Principal

- The Marketer's organisational and contractual loyalty is to the
  **Representative**, not the Principal (BIZ-D004).
- When a Representative's relationship with one Principal ends, Marketer
  activity stops **only within that Principal's scope** (BIZ-D005). The
  Marketer–Representative relationship and the Representative's other Principal
  relationships are unaffected.
- The Marketer does not gain a direct Principal contract by working under a
  Representative who serves that Principal.

## 10. Commission and bonus visibility

- Marketer commission/bonus visibility is read-only and scoped to the
  Marketer's own relationship (P8-D3 direction; financial visibility details
  remain subject to the approved 8.3 scope).
- The new Representative's visibility is limited by BIZ-D009.
- No commission formula, rate or amount is approved by this document; the
  existing engine behaviour is an implementation fact, not a new business
  decision.
- A level change does not silently change an active commission agreement.
- Historical financial records are not rewritten by transfer, suspension or
  termination (BIZ-D019).

## 11. Boundaries and non-goals

- This document does not authorize a Marketer entity, schema, migration,
  portal, endpoint or UI.
- It does not define numerical level criteria (OPEN).
- It does not define the task workflow (OPEN-08).
- It does not define the exact exit/termination procedure (OPEN-21).
- It does not define the final `synergyAgent` disposition (OPEN-14).
- It does not authorize Phase 8.2 or any implementation phase.

## 12. Related documents

- Decisions: [BIZ-D001…D005](../decisions/biz-d001-d005-principal-representative-marketer-model.md),
  [BIZ-D006…D009](../decisions/biz-d006-d009-marketer-transfer.md),
  [BIZ-D010…D015](../decisions/biz-d010-d015-performance-levels-demotion.md),
  [BIZ-D020…D027](../decisions/biz-d020-d027-business-operations.md),
  [BIZ-D019](../decisions/biz-d019-historical-integrity.md).
- Representatives: [representatives.md](representatives.md).
- Attribution/commissions: [attribution-and-commissions.md](attribution-and-commissions.md).
- Goals/bonuses: [bonuses-and-goals.md](bonuses-and-goals.md).
- Portal/authorization: [portal-and-authorization.md](portal-and-authorization.md).
