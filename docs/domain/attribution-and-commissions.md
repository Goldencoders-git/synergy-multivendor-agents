# Attribution and Commissions — Domain Specification

> **Status:** Current approved business specification for attribution,
> commission entitlement and financial visibility boundaries.
> **Implementation authorization:** NONE.
> **Important:** the existing commission engine implements `percent` and
> `fixed` modes. That is a **verified implementation fact**, not a new business
> approval. No formula, rate or entitlement change is approved by this
> document. Financial visibility remains governed by P8-D3 and the separately
> authorized 8.3 scope.
> **Related:** [DECISIONS.md](../decisions/DECISIONS.md),
> [open-decisions.md](../decisions/open-decisions.md),
> [product-catalog.md](product-catalog.md).

## 1. Attribution ownership

Attribution is **Principal-scoped**. An attribution record belongs to the
Principal whose commercial relationship produced it.

- Attribution is bound to the records in force when the order was completed.
- Attribution is never inferred from the current WordPress administrator, from
  `synergyAgent`, or from a provider role (P8-D7, P8-D9).
- A later transfer, suspension or termination does not move an existing
  attribution to another Principal/Representative (BIZ-D019).

## 2. Representative attribution

- A Representative is attributed through the Representative–Principal
  relationship in force at the time of the order.
- A Representative who serves multiple Principals (BIZ-D001) has attribution
  resolved per Principal; records must not be aggregated across Principals.
- Representative-beneficiary obligations are governed by the existing
  financial/settlement contracts (P74-D3, P74-D4); no new accounting mapping is
  approved here.

## 3. Marketer attribution

- A Marketer is attributed through the active Representative relationship and
  the assignment in force at the time of the order.
- A Marketer has exactly one active Representative in the MVP (BIZ-D002).
- Marketer transfer does not move historical attribution to the new
  Representative (BIZ-D008, BIZ-D019).
- The new Representative sees the Marketer's previous performance summary and
  level, but not confidential financial details from the previous relationship
  (BIZ-D009).
- Marketer sponsorship/assignment records use legacy WP-user fields; those are
  not Principal references (verified implementation fact; mapping is OPEN-11).

## 4. Order visibility and privacy

- A customer sees their own orders only (P8-D2).
- A Representative sees only orders attributed to themselves and their
  Marketers within their authorized Principal scope.
- A Marketer sees only orders attributed to themselves.
- A Marketer must not see another Marketer's orders.
- Neither a Representative nor a Marketer receives unnecessary customer
  contact, address or phone information.
- **Online Marketers** see only their own attributed orders and the approved
  limited order/commission fields; they must never see customer contact
  details, address or phone (BIZ-D021).
- **Offline Marketers** see contact information only for customers whose orders
  are attributed to them or who are explicitly assigned to them for approved
  operational follow-up (BIZ-D021).
- A Principal's other Representatives/Marketers must not see another
  Representative's or Marketer's confidential data.
- No endpoint may enumerate another Principal's orders (fail-closed,
  server-side).

## 5. Financial visibility

- Financial visibility is **read-only** (P8-D3).
- The approved audience and exact fields for 8.3 remain subject to owner
  clarification; the vendor-facing half of P8-D3 is annotated, not deleted.
- A Representative/Marketer may see their own commissions, statuses, payable/
  paid amounts and settlement/payment history where the authorized scope
  permits.
- No financial mutation is available through a portal view (P8-D3).
- Confidential financial detail from another Representative relationship is
  never exposed (BIZ-D009).

## 6. Commission calculation and entitlement boundaries

- The existing engine calculates commission from the approved agreement terms
  (`percent` on discounted line totals / `fixed` per aggregated row) and the
  existing allocation/settlement contracts. This is **current implementation
  behaviour**, not a new business decision.
- Entitlement is bounded by:
  - the Principal relationship;
  - the Representative/Marketer relationship;
  - the assignment/agreement in force;
  - the order completion event.
- A level change does **not** silently change an active commission agreement;
  a new agreement is required (BIZ-D023, BIZ-D024).
- No new formula, rate, rounding rule or entitlement change is approved by this
  document. Any such change requires an owner decision and must respect the
  financial-boundary governance rule (GOVERNANCE §1.4).

## 7. Historical attribution preservation

- Historical attribution is preserved (BIZ-D019).
- Transfers, termination, suspension and catalogue changes are organisational
  events; they do not rewrite attribution.
- A correction, if required, is additive and auditable; it is never a silent
  overwrite.
- Historical financial records remain immutable under the existing durable
  journal/settlement contracts.

## 8. Orders completed after exit or suspension

- An order completed **after** a Representative/Marketer exit or suspension is
  attributed according to the relationship/assignment in force at completion.
- **Orders completed later can still generate valid commission claims** under
  the attribution rules in force when the order was completed.
- The exact rule for orders completed during a transition window is **OPEN**;
  do not invent it.
- No historical claim is transferred to the successor as a side effect.
- The previous party's existing claims remain independent and preserved
  (BIZ-D008).

## 9. Customer reassignment

- Reassigning a customer changes future responsibility, not historical
  attribution.
- Orders completed before the reassignment remain attributed to the party in
  force at completion (BIZ-D019).
- The exact effective-time rule for in-flight orders is **OPEN**.
- Reassignment must not create duplicate claims.

## 10. Marketer transfer between Representatives

- A transfer changes the active Representative for **future** activity
  (BIZ-D006…BIZ-D009).
- Historical attribution and commissions stay with the previous relationship
  (BIZ-D008, BIZ-D019).
- Full settlement is not a transfer prerequisite (BIZ-D008).
- The new Representative does not inherit the previous Representative's
  financial claims or confidential financial detail (BIZ-D009).

## 11. Principal relationship termination

- Ending a Representative–Principal relationship stops activity only within
  that Principal's scope (BIZ-D005).
- Historical attribution, commissions, settlements and claims for that
  Principal remain intact (BIZ-D019).
- The Representative's other Principal relationships are unaffected.
- The detailed termination/settlement procedure is **OPEN** (OPEN-05).

## 12. Financial claims and settlements

- Claims remain independent and preserved across transfers/termination
  (BIZ-D008, BIZ-D019).
- Settlement follows the existing approved financial contracts (P74-D1…D4,
  P7-D05.3) and is not redefined by this document.
- No automatic transfer, netting or rewriting of historical claims is
  permitted.
- A financial correction requires a **separate, explicitly authorized,
  auditable correction process**; it is never a silent overwrite and never a
  side effect of a transfer, suspension, termination or reassignment
  (BIZ-D019).
- No unauthorized financial mutation is introduced by an attribution,
  assignment or portal view.
- The settlement-lifecycle admin UI remains outside Phase 8 (P8-D5).

## 13. Read-only visibility boundaries

- Portal financial views are read-only (P8-D3).
- Server-side authorization scopes every read.
- A hidden UI element is not an authorization boundary.
- Cross-Principal and cross-Representative financial reads are denied.

## 14. Boundaries and non-goals

- This document does not authorize code, schema, migration, endpoint or UI.
- It does not approve a commission formula, rate or rounding change.
- It does not close OPEN-05, OPEN-11 or OPEN-19.
- It does not authorize Phase 8.2/8.3 or any implementation phase.

## 15. Related documents

- P8-D2, P8-D3, P74-D1…D4, P7-D05.3 in [DECISIONS.md](../decisions/DECISIONS.md).
- [BIZ-D006…D009](../decisions/biz-d006-d009-marketer-transfer.md),
  [BIZ-D020…D027](../decisions/biz-d020-d027-business-operations.md),
  [BIZ-D019](../decisions/biz-d019-historical-integrity.md).
- [representatives.md](representatives.md), [marketers.md](marketers.md),
  [customer-management.md](customer-management.md),
  [product-catalog.md](product-catalog.md).
- Existing engine architecture: [ARCHITECTURE.md](../architecture/ARCHITECTURE.md)
  "Commercial layer" and "Financial engine & settlement".
