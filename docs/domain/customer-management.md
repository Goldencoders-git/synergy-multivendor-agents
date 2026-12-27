# Customer Management — Domain Specification

> **Status:** Current approved business specification for customer ownership,
> assignment and Marketer access.
> **Implementation authorization:** NONE.
> **Approval basis:** the structural and access rules below are recorded from
> the 2026-11-21 consolidation and the 2026-11-22 correction decisions. Where
> an exact detail is not settled, it is marked **OPEN**; no detail has been
> invented. Customer access to their own orders remains governed by P8-D2.
> **Related:** [DECISIONS.md](../decisions/DECISIONS.md),
> [open-decisions.md](../decisions/open-decisions.md),
> [attribution-and-commissions.md](attribution-and-commissions.md).

## 1. Customer ownership by Principal

A **customer** is owned by a **Principal**. The customer relationship belongs
to the Principal's business, not to the WordPress administrator account and not
to whichever Representative or Marketer first interacted with the customer.

- Ownership is Principal-scoped.
- A customer's orders and commercial history remain bound to the Principal
  under which they were created (BIZ-D019).
- The Principal is a standalone business identity (P8-D9); the current
  WordPress administrator is not the customer owner.
- A customer is an authenticated WooCommerce customer for self-service access
  to their own orders (P8-D2); customer ownership by a Principal is a separate
  commercial concept.

## 2. Customer identity and duplicate detection

- Customer identity is resolved from the WooCommerce customer record and the
  Principal's customer relationship.
- Duplicate detection is required before creating a second relationship for the
  same person.
- Duplicate detection considers **approved and pending** records and uses the
  approved matching evidence (BIZ-D027).
- The exact matching keys (email, phone, national id, account id), similarity
  signals and thresholds are **OPEN** (OPEN-24); do not treat any single field
  as the approved identity key.
- A detected duplicate must not silently overwrite or merge historical orders
  or claims (BIZ-D019).
- Concurrent acquisition must resolve deterministically and preserve auditable
  evidence; the exact conflict-resolution rule is **OPEN**.

## 3. Online and Offline Marketer access

The approved MVP types are **Online** and **Offline** (BIZ-D021). The
Representative assigns the type; it may change later, and a change affects
future access and activities only.

### 3.1 Online Marketer

- May see **only their own attributed orders** and the approved limited
  order/commission fields.
- **Must never see customer contact details, address or phone number.**
- May acquire customers through their own link/code **without receiving
  private customer details**.
- May be assigned customers but **must not receive contact/address access**.
- May request customer-data corrections **through the Representative**.

### 3.2 Offline Marketer

- May access contact information **only** for customers whose orders are
  attributed to them or who are explicitly assigned to them for operational
  follow-up.
- May perform approved operational order-taking and follow-up activities.
- May propose customer contact/address corrections, subject to
  **Representative approval** and audited history.

### 3.3 Shared access rules

- Access is always server-side authorized and scoped to the Principal and the
  assigned/attributed Marketer.
- Customer ownership remains with the **Principal**.
- **Assignment and order attribution are separate concepts.** Assignment
  controls operational responsibility; attribution controls historical
  commercial entitlement.
- A Marketer must not see another Marketer's customer data or another
  Principal's customer data.
- The exact "approved limited order/commission fields" are an implementation
  detail constrained by the privacy boundary; they must not include contact,
  address or phone.

## 4. Assignment and reassignment

- A customer is assigned to a **single current primary responsible Marketer**
  where applicable.
- Reassignment changes the primary responsible Marketer while preserving the
  assignment history.
- A Representative may **assign, reassign, revoke or take back responsibility**
  for a customer.
- Assignment, revocation, reassignment and access changes must be attributable
  (who, when, why) and auditable.
- Revocation **immediately** removes the previous Marketer's operational
  access.
- Reassignment does **not** rewrite historical attribution and does **not**
  grant unauthorized order-mutation rights.
- The exact approval rules for reassignment (whether the previous Marketer, the
  new Marketer, or the Representative must approve) are **OPEN**; only the
  single-primary-Marketer and auditable-revocation rules are fixed here.

## 5. Assignment history and audit trail

- Every assignment, reassignment and take-back is recorded with timestamp,
  actor and reason.
- History is append-only in effect: a later assignment does not erase the
  earlier one.
- Historical orders and attribution remain bound to the assignment in force
  when they occurred (BIZ-D019).
- The audit trail is Principal-scoped and must not leak across Principals.

## 6. Customer data correction workflow

- A customer data correction is an explicit, auditable operation.
- A **Representative** may correct customer data within their scope.
- An **Offline Marketer** may propose contact/address corrections; the
  Representative approves them (BIZ-D021).
- An **Online Marketer** may request a correction through the Representative
  without seeing the private customer details.
- A correction must not silently rewrite historical orders, attribution,
  commissions or financial claims (BIZ-D019).
- The exact field-level rules and approval UI remain **OPEN**; do not invent
  them.

## 7. Customer self-service data updates

- A customer may update their own account data through the approved
  WooCommerce/My Account surface (P8-D2).
- Self-service updates must not grant access to another customer's data and
  must not alter commercial ownership.
- Self-service changes preserve an auditable history; the exact set of
  self-service-editable fields and verification rules are **OPEN** where not
  already governed by WooCommerce.

## 8. Concurrent customer acquisition

- Two Marketers/Representatives may attempt to acquire the same customer
  concurrently.
- The system must resolve the conflict deterministically; the customer must not
  end up with two primary responsible Marketers.
- The exact conflict-resolution rule (first-recorded, Representative
  arbitration, or another policy) is **OPEN**; do not assume one.
- The losing attempt must not create duplicate historical claims.
- Duplicate/concurrent acquisition must preserve auditable evidence (BIZ-D027;
  OPEN-24).

## 9. Assignment after Marketer suspension or termination

- When a Marketer is suspended or terminated, customer responsibility is
  handled explicitly.
- The approved default is that responsibility **returns to the
  Representative** unless the Representative reassigns it (BIZ-D022).
- Operational access is revoked immediately on suspension (BIZ-D022).
- Historical financial access and valid claims remain available as approved
  (BIZ-D019).
- Suspension does not automatically terminate the Marketer agreement
  (BIZ-D013).
- Historical attribution remains bound to the assignment in force at the time
  of the order (BIZ-D019).

## 10. Immediate access revocation

- When a Marketer's access to a customer ends (reassignment, suspension,
  termination, or Principal-scope termination), access is revoked
  **immediately** for that scope.
- Revocation is server-side; hiding a menu is not revocation.
- Revocation does not rewrite history (BIZ-D019).
- The exact revocation propagation and caching rules are technical design
  matters, provided revocation is effective immediately.

## 11. Notifications and privacy boundaries

- Notifications about a customer must respect the Principal, assignment and
  Online/Offline privacy scope (BIZ-D021).
- A Marketer must not receive another Marketer's customer data.
- A Representative must not receive another Principal's customer data.
- Online Marketers must not receive contact details, address or phone in any
  notification.
- Offline Marketers receive only the contact information needed for their
  approved operational follow-up.
- The exact notification channels, templates and consent rules are **OPEN**
  (and notification generation is deferred to Phase 9 by P8-D6).
- Privacy boundaries are enforced server-side.

## 12. Boundaries and non-goals

- This document does not authorize a customer entity, schema, migration,
  endpoint or UI.
- It does not define duplicate-matching keys, reassignment approvals, conflict
  resolution or notification templates (OPEN).
- It does not authorize Phase 8.2 or any implementation phase.

## 13. Related documents

- P8-D2 (client = authenticated customer; own orders only) in
  [DECISIONS.md](../decisions/DECISIONS.md).
- BIZ-D021, BIZ-D022, BIZ-D027 and BIZ-D019 in
  [biz-d020-d027-business-operations.md](../decisions/biz-d020-d027-business-operations.md)
  and [biz-d019-historical-integrity.md](../decisions/biz-d019-historical-integrity.md).
- [representatives.md](representatives.md), [marketers.md](marketers.md),
  [attribution-and-commissions.md](attribution-and-commissions.md),
  [portal-and-authorization.md](portal-and-authorization.md).
