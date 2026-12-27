# Portal, Access and Authorization — Domain Specification

> **Status:** Current approved business specification for portal audience and
> authorization boundaries.
> **Implementation authorization:** The **Phase 8.2 Principal layer**
> (persistence, cardinality, explicit Administrator authorization, context
> selection and legacy mapping) is **owner-authorized and implemented** per
> [P-01…P-08](../decisions/p82-principal-decisions.md) (2026-11-28). A **general
> delegation/organization system is NOT authorized**. Portal scope beyond the
> Phase 8.2 MVP remains as recorded in the
> [implementation report](../decisions/p82-implementation-report.md).
> **Related:** [DECISIONS.md](../decisions/DECISIONS.md),
> [ARCHITECTURE.md](../architecture/ARCHITECTURE.md),
> [open-decisions.md](../decisions/open-decisions.md).

## 1. Portal audience

The Synergy My Account portal is **exclusively for Representatives and
Marketers** (P8-D7).

- **Clients** remain a separate approved My Account audience for their own
  orders (P8-D2; milestone 8.4).
- **Vendors** do **not** use the Synergy portal; they use the multivendor
  provider's own dashboard (initially Dokan) (P8-D7).
- The **System Administrator** uses `wp-admin`, not the Synergy portal (P8-D7).
- There is **no Vendor portal** inside Synergy My Account (P8-D7).

| Audience | Surface | Data scope |
|---|---|---|
| Administrator | `wp-admin` | platform administration |
| Vendor (provider Principal) | provider dashboard (Dokan) | own vendor data |
| Representative | Synergy portal (WooCommerce My Account) | Principal-scoped |
| Marketer | Synergy portal (WooCommerce My Account) | Representative-scoped |
| Client | WooCommerce My Account | own orders only |

A Vendor's existence and validity depend on the approved provider-adapter and
Vendor-validation rules (P8-D8); the presence of the provider plugin alone does
**not** establish a Vendor identity or Principal (BIZ-D020).

## 2. Representative portal boundary

A Representative sees:

- their own Representative context for the Principal(s) they serve;
- their own agreements and status;
- their own supervision summary and Marketer relationships;
- their own performance/level information;
- read-only financial visibility where the authorized scope permits (P8-D3).

A Representative does **not** see:

- another Principal's context without an explicit relationship;
- another Representative's confidential data;
- the System Administrator's platform administration;
- a Vendor dashboard.

**Legacy coexistence (P8-D5):** the legacy Representative dashboard, routes,
templates and handlers remain available until behavioral parity is demonstrated
and retirement is **separately owner-approved**. The portal is additive and
removes nothing.

## 3. Marketer portal boundary

A Marketer sees:

- their own enrollment/agreement status;
- their own goals/progress and level;
- their supervising Representative;
- their own commission/bonus visibility where authorized (P8-D3 direction).

A Marketer does **not** see:

- another Marketer's data;
- another Representative's data;
- a Principal's confidential commercial/financial data directly;
- a Vendor dashboard.

The Marketer's access is **Representative-scoped** (BIZ-D004); the Marketer
does not receive a direct Principal grant.

## 4. Principal-scoped authorization

- Every Principal-scoped operation resolves an **explicit Principal reference**
  (P8-D9, P8-D10).
- No operation may hard-code a singleton Principal or infer the Principal from
  the current WordPress administrator (P8-D9/P8-D10).
- Zero or multiple active Principals in single-vendor mode is a
  **deny-and-diagnose** state (P8-D10).
- Authorization is enforced server-side on every request; a hidden menu is not
  a boundary.

### 4.1 Single-vendor Principal (P0) and Vendor Principals

- **P0** is the single-vendor Principal. After a multivendor provider becomes
  active, **P0 remains active and may continue conducting business**
  (BIZ-D020).
- Each valid Vendor is an **independent Principal**; a Vendor Principal is
  never converted into P0 and P0 is never converted into a Vendor Principal
  (BIZ-D020).
- P0's history (attribution, orders, commissions, settlements, ownership) is
  preserved and never transferred to a Vendor Principal (BIZ-D020, BIZ-D019).
- P0's continued activity must **not** create cross-Principal access to Vendor
  data.

### 4.2 Provider and Vendor lifecycle

- **Dokan disabled:** the site returns to single-vendor mode; P0 remains
  active; Vendor Principals, Offers and history are preserved; Vendor-scoped
  access is denied while the provider is unavailable; there is no fallback to
  `synergyAgent` and no deletion or conversion (BIZ-D020).
- **Dokan re-enabled:** a Vendor's provider identity is **revalidated before
  access is restored**; an invalid or unverifiable identity is denied and no
  automatic re-binding occurs (BIZ-D020). The Phase 8.2 mechanics are fixed by
  **P-03** (persisted `valid`/`invalid`/`unavailable` revalidation state, access
  denied unless `valid`, lifecycle audit, no automatic re-binding); see
  [p82-principal-decisions.md](../decisions/p82-principal-decisions.md).
- **Vendor deactivated or removed:** Vendor-scoped access is denied; the Vendor
  Principal, Offers, orders, commissions, settlements and ownership history are
  preserved; the Vendor is not deleted and not converted into P0; reactivation
  requires revalidation (BIZ-D020).
- A disabled or invalid provider must **fail closed** for Vendor-scoped
  access, and no capability, role or `synergyAgent` grant may substitute for a
  validated Vendor identity (P8-D8, BIZ-D020).

### 4.3 Implemented Phase 8.2 Principal boundary (P-01…P-08)

The Phase 8.2 Principal layer is implemented and verified:

- **Durable identity.** Five Core-owned tables: `{prefix}sma_principals`,
  `{prefix}sma_principal_admins`, `{prefix}sma_principal_legacy_map`,
  `{prefix}sma_principal_legacy_alias`, `{prefix}sma_principal_audit`. The
  Principal is a business identity, never a WordPress user/role/capability.
- **Cardinality.** Exactly one active P0 per site; a controlled
  installation/migration pass creates it; `active_scope` + a unique index rejects
  a second active P0; zero/multiple P0 deny with a diagnostic.
- **Explicit administration.** A WordPress Administrator is never automatically
  authorized. Association is an explicit, audited row; multiple Administrators
  may share one Principal; one Administrator may manage several only through
  explicit grants. `manage_options` is the transport gate only.
- **First-association claim.** `claim` bootstraps the first association for an
  active, unassociated Principal (P0 or Vendor); it is Administrator-only,
  refused once associated, and audited.
- **Context selection.** The Principal Context Switcher lists only authorized
  Principals (plus an explicit claim offer for an unassociated P0). The selected
  key rides `X-SMA-Principal` and is **revalidated server-side on every protected
  operation**; stale/forged/revoked context is denied and cannot leak another
  Principal's data.
- **Legacy mapping.** Deterministic, idempotent evidence mapping in the legacy
  map/alias tables; ambiguous records are reported, never guessed; historical
  agreements, attribution, commissions and ledger rows are never rewritten.

The admin REST surface lives in the existing `sma-admin/v1` namespace:
`GET /principals`, `POST /principals/context`, `POST /principals/claim`,
`POST /principals/grant`, `POST /principals/revoke`, `GET /principals/admins`,
`POST /principals/revalidate`, `GET /principals/legacy-mappings` and
`POST /principals/legacy-scan`.

## 5. Representative multi-Principal access

A Representative may work with multiple Principals (BIZ-D001).

- Each request resolves the specific Principal context.
- A Representative's access in one Principal's context never grants access to
  another Principal's context.
- The MVP does not add Representative-facing aggregation or cross-Principal
  navigation. Phase 8.2 adds an **Administrator-facing** Principal Context
  Switcher that lists only authorized Principals (P-05); it does not widen
  Representative access.
- Ambiguous context fails closed.
- The Phase 8.2 selection/enforcement contract is fixed by **P-05**; broader
  multi-Principal UX remains out of scope.

## 6. Marketer Representative-scoped access

- A Marketer's access is derived from the Marketer → active Representative
  relationship (BIZ-D002, BIZ-D004).
- The Marketer does not hold a direct Principal grant.
- Nested Marketer parentage is excluded from the MVP (BIZ-D003), so the
  supervision chain terminates at the active Representative.
- When the Representative's relationship with a Principal ends, the Marketer's
  activity stops only within that Principal's scope (BIZ-D005).

## 7. Customer and order privacy

- A customer sees only their own orders (P8-D2).
- A Representative/Marketer sees only the customer/order data within their
  authorized Principal/assignment scope.
- Cross-Principal and cross-Representative customer/order reads are denied.
- No anonymous access; no access based solely on possession of an order link
  (P8-D2).
- **Online Marketers** must never see customer contact details, address or
  phone number; they see only their own attributed orders and approved limited
  fields (BIZ-D021).
- **Offline Marketers** may access contact information only for customers whose
  orders are attributed to them or who are explicitly assigned to them for
  approved operational follow-up (BIZ-D021).
- Customer ownership remains with the Principal; assignment and attribution
  are separate concepts (BIZ-D021).
- The detailed customer access, assignment, correction, self-service and
  duplicate rules are specified in
  [customer-management.md](customer-management.md) §3–§11.

## 8. Financial read-only visibility

- Portal financial views are **read-only** (P8-D3).
- No financial mutation or settlement operation is available through a portal
  view (P8-D3).
- The vendor-facing half of P8-D3 is annotated, not deleted; the 8.3 audience
  requires owner clarification.
- Confidential financial detail from another Representative relationship is
  never exposed (BIZ-D009).

## 9. Delegation and revocation

- Ownership, administration and delegation are three separate concepts
  (P8-D9).
- Administration is Principal-scoped, operation-scoped, revocable and
  attributable.
- Delegation cannot transfer ownership, widen the delegator's scope, or permit
  self-elevation.
- Revocation stops authorizing new requests immediately.
- **Phase 8.2 scope (P-04/P-07/P-08):** explicit Administrator association,
  audited first-association claim and revocation are implemented. A **general
  delegation model, organization/tenant hierarchy, emergency access and onward
  re-delegation remain OPEN and NOT authorized** (OPEN-10 remainder).
- Multivendor Vendor administration stays inside the provider dashboard; no
  Synergy-side Vendor delegation is built in Phase 8.2 (P-03/P-07).

## 10. Fail-closed behavior

- Missing/ambiguous identity, Principal, relationship or resource ownership
  fails closed.
- Invalid provider state, invalid/deleted Vendor identity and partial provider
  APIs fail safely (P8-D8).
- `manage_options` alone never implies unrestricted Principal access (P8-D9).
- Unknown resource types are denied (the existing AccessManager contract).

## 11. Immediate access revocation

Access is revoked **immediately** when:

- a Representative–Principal relationship ends (within that Principal's scope,
  BIZ-D005);
- a Marketer is suspended or terminated for the relevant scope (BIZ-D013);
- a customer assignment ends (customer-management §10);
- a delegation is revoked (P8-D9).

Revocation is server-side and does not rewrite history (BIZ-D019).

## 12. `synergyAgent` is not a business identity

- `synergyAgent` is a shared capability, not proof of Vendor, Representative or
  Marketer identity (P8-D7, P8-D9).
- It is held by `representative` and `administrator` in the current code
  (`src/Core/Identity/Roles.php:130-137, 180-182`); Dokan's `seller` does not
  carry it by default.
- No portal or authorization rule may use `synergyAgent` as the identity
  boundary.
- The **final disposition** of `synergyAgent` (retain, replace or supplement)
  remains **OPEN** (OPEN-14). This document does not decide it.

## 13. Phase 8.2 status

- Phase 8.2 remains **NOT AUTHORIZED / NOT STARTED**.
- The delivered 8.2 Vendor Portal is **NOT ACCEPTED**.
- The corrected 8.2 is a **PROPOSAL ONLY**
  ([p82-final-proposal.md](../decisions/p82-final-proposal.md)).
- Nothing in this document authorizes implementation.

## 14. Boundaries and non-goals

- This document does not authorize code, schema, migration, endpoint or UI.
- It does not close OPEN-10, OPEN-12, OPEN-14 or OPEN-19.
- It does not authorize Phase 8.2/8.3/8.4/8.5 or any implementation phase.

## 15. Related documents

- P8-D2, P8-D3, P8-D5, P8-D7, P8-D8, P8-D9, P8-D10 in
  [DECISIONS.md](../decisions/DECISIONS.md).
- [BIZ-D001…D005](../decisions/biz-d001-d005-principal-representative-marketer-model.md),
  [BIZ-D020…D027](../decisions/biz-d020-d027-business-operations.md),
  [BIZ-D019](../decisions/biz-d019-historical-integrity.md).
- [representatives.md](representatives.md), [marketers.md](marketers.md),
  [customer-management.md](customer-management.md),
  [attribution-and-commissions.md](attribution-and-commissions.md).
- [ARCHITECTURE.md](../architecture/ARCHITECTURE.md).
