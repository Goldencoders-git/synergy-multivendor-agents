# Phase 8.2 Principal Decisions — Persistence, Cardinality, Authorization, Selection and Legacy Mapping

> **STATUS: OWNER-APPROVED AND IMPLEMENTED (Phase 8.2 scope only)**
> **Recorded:** 2026-11-28
> **Provenance:** Product Owner approval for the Phase 8.2 Principal blocker-closure mission.
> **Supersedes nothing.** These decisions implement the approved direction in
> [P8-D9](p8-d9-principal-entity-delegation.md) and
> [P8-D10](p8-d10-principal-cardinality.md); they close only the Phase 8.2
> persistence/selection/mapping questions and explicitly do **not** authorize a
> general delegation or organization system.
> **Authority:** [DECISIONS.md](./DECISIONS.md) is the index; the P8-D9/P8-D10
> records remain authoritative for provenance.

## 1. Purpose and scope

The Phase 8.2 portal was already implemented and verified, but AC-2 and AC-5 were
**BLOCKED** because no Principal record existed: the single-vendor Principal was
derived from the site id, cardinality could not be enforced at storage level, no
explicit Administrator–Principal association existed, and no per-Principal
context could be selected safely. The owner approved the decisions below to close
exactly those blockers.

The decisions are deliberately **narrow**:

- They authorize a durable Principal record, its lifecycle, explicit
  Administrator associations, a server-validated context selection and a
  controlled legacy-mapping report.
- They **do not** authorize a general delegation model, an organization/tenant
  system, emergency-access policy, a Vendor portal, additional providers, or any
  Phase 8.3+ financial surface.

## 2. The approved decisions

### P-01 — Durable, Core-owned Principal identity; wire keys preserved

**Decision.** A Principal is a **business-ownership identity** stored in its own
Core-owned durable table. It is never a WordPress user, role, capability, option,
post type or the System Administrator account. The approved wire keys are
preserved verbatim:

- single-vendor Principal (P0): `single_vendor:site:<blog_id>`
- Vendor Principal: `provider:<provider>:<provider_vendor_id>`

The provider vendor id is used to build the key but is **never serialized** in
the portal/admin wire payloads.

**Resolves.** OPEN-09 (persistence/creation model), DP-1 (storage shape).

**Implementation.** `src/Core/Principal/Principal.php`,
`PrincipalRepositoryInterface.php`, `WpPrincipalRepository.php`,
`PrincipalSchemaInstaller.php`.

**Evidence.** Runtime `sma_principals=1`, P0 key `single_vendor:site:1`; unit
`testPrincipalValueObjectIsNarrowAndValidated`; wire-shape assertions in
`run-p82-principal.php` and the runtime check.

### P-02 — Exactly one active P0 per site; controlled creation; fail closed

**Decision.** Exactly **one active single-vendor Principal** exists per site.
Creation happens through a **controlled installation/migration pass**, never as a
side effect of a request, login or resolver call. A second active P0 is rejected
by both the lifecycle service and a storage-level unique constraint. Zero or
multiple active P0 records **deny** access with a diagnostic; the resolver never
picks arbitrarily. P0 survives multivendor activation and continues to exist
alongside independent Vendor Principals (BIZ-D020).

**Resolves.** OPEN-09 (creation policy), PC-D1 (enforcement mechanism and
second-creation behaviour), AC-2/AC-5.

**Implementation.** `PrincipalLifecycleService::bootstrapSingleVendor()`;
`PrincipalSchemaInstaller` (`active_scope` generated column +
`uq_active_single_vendor`); `PrincipalResolver` zero/multiple denial;
`WpPrincipalRepository::activeSingleVendors()`.

**Evidence.** Runtime exactly one active P0; unit
`testBootstrapCreatesExactlyOneP0AndIsIdempotent`,
`testSchemaCreatesFiveTablesAndOneActiveP0Invariant`, `testZeroP0FailsClosed`,
`testMultipleP0FailsClosed`; storage unique index verified by the installer and
runtime schema check.

### P-03 — Independent Vendor Principals behind an optional, isolated adapter

**Decision.** Each valid Vendor is an **independent Principal**. Vendor
Principals are created **idempotently only after** the provider adapter has
validated the Vendor identity; they are never converted to/from P0. Dokan
remains optional and isolated behind the provider boundary. An invalid,
deleted, partial or unavailable Dokan identity **fails closed**; a Principal is
never silently re-bound to a different provider identity. Vendor Principals are
accessible only while their last revalidation state is `valid`.

**Resolves.** The Vendor-context portion of OPEN-12 and the behavioural portion
of OPEN-22; DP-7 is scoped to "no Synergy-side Vendor delegation in 8.2".

**Implementation.** `PrincipalLifecycleService::ensureProviderVendor()` /
`revalidateProvider()`; `Principal::isValidForAccess()`;
`PrincipalResolver` provider branch; `DokanProviderAdapter`.

**Evidence.** Adapter suite 5/5; unit
`testVendorCreationIsIdempotentAndRevalidationFailsClosed`,
`testProviderMismatchFailsClosed`; runtime "Dokan absent → single-vendor, no
derived Vendor identity".

### P-04 — Administrator–Principal authorization is explicit, never automatic

**Decision.** A WordPress Administrator is **never automatically** a Principal
or authorized to manage one. Authorization is an explicit, audited association
row. **Multiple Administrators may be associated with one Principal.** One
Administrator may manage multiple Principals **only** through explicit grants.
Holding `manage_options` is a transport gate only and never grants Principal
access.

**Resolves.** OPEN-10 (authorization data model and permission boundaries, to the
extent Phase 8.2 needs) and the authorization portion of OPEN-12.

**Implementation.** `PrincipalAccessService` (`authorize`, `principalsFor`,
`grant`, `revoke`); `sma_principal_admins` table;
`PrincipalAdminApi::require_admin()` (transport gate) followed by per-callback
`authorize()`.

**Evidence.** Runtime: administrator 1 is **not** auto-authorized before an
explicit association and lists zero Principals; unit
`testAdministratorIsNeverAutomaticallyAuthorized`,
`testExplicitClaimGrantAndRevoke`,
`testOneAdministratorMayManageMultiplePrincipalsWithoutCrossLeakage`.

### P-05 — Authorized-only context switcher with server-side revalidation

**Decision.** The Principal Context Switcher shows **only** Principals the
signed-in Administrator is explicitly authorized for (plus an explicit claim
offer for an unassociated P0). The selected Principal is sent as
`X-SMA-Principal` and is **revalidated server-side on every protected
operation**; a stale, revoked or forged context is denied, never trusted, and
cannot leak another Principal's data. The client treats a rejected selection as
inactive and clears it.

**Resolves.** OPEN-12 (multi-Principal selection and enforcement) for Phase 8.2.

**Implementation.** `PrincipalAdminApi` (`GET /principals`,
`POST /principals/context`); `PrincipalAccessService::context()`;
`frontend-admin/src/app/PrincipalContext.jsx`,
`frontend-admin/src/components/PrincipalSwitcher.jsx`,
`frontend-admin/src/api/client.js` (`X-SMA-Principal`).

**Evidence.** Cypress component `principal-switcher.cy.jsx` 3/3 PASS; runtime
"context resolves after claim", "forged provider context denied", "context
payload hides provider vendor id"; unit
`testAdminApiShowsOnlyAuthorizedPrincipalsAndValidatesContext`.

### P-06 — Deterministic, idempotent legacy mapping; never guess; never rewrite

**Decision.** Legacy records are mapped to Principals by a **safe, deterministic,
idempotent** pass that records evidence per legacy record. Ambiguous records are
reported as `ambiguous` and **never guessed**. Historical commercial/financial
records are **never rewritten**; mapping is a separate evidence table, not a
mutation of the legacy record. Re-running the scan is idempotent.

**Resolves.** OPEN-11 (legacy→Principal mapping without rewriting history); DP-6
(migration strategy) to the extent Phase 8.2 needs.

**Implementation.** `LegacyPrincipalMapper` (`scan`, `mapRecord`, `report`);
`sma_principal_legacy_map` and `sma_principal_legacy_alias` tables;
`PrincipalAdminApi` (`GET /principals/legacy-mappings`,
`POST /principals/legacy-scan`).

**Evidence.** Unit `testLegacyMappingNeverGuesses`,
`testLegacyScanEnumeratesEveryRecordTypeAndIsIdempotent`; the mapper writes only
to the legacy map/alias tables (no post, meta or ledger writes); runtime
legacy-map rows = 0 on the live site (no records to map, no fabricated
mappings).

### P-07 — Delegation limited to Phase 8.2 needs; no general system

**Decision.** Only the minimum delegation needed for Phase 8.2 is authorized:
explicitly associating/disassociating Administrators with a Principal, the
one-time audited first-association claim, and per-Principal context selection.
A **general delegation model, organization/tenant hierarchy, emergency-access
policy and onward re-delegation are NOT authorized.** DP-2…DP-5 remain outside
this decision except where restated above.

**Resolves.** OPEN-10/OPEN-12 **only** to Phase 8.2 scope; leaves general
delegation unapproved.

**Implementation.** No delegation hierarchy, no re-delegation, no emergency
access, no organization tables. `grant`/`revoke` operate on a single explicit
Principal–Administrator pair and require the actor to already be authorized for
that Principal.

**Evidence.** Unit `testExplicitClaimGrantAndRevoke` (an unassociated actor
cannot grant), and the route inventory exposes only `claim`/`grant`/`revoke`
with no onward-delegation route; static pins confirm no organization/hierarchy
code was added. `PrincipalAccessService::grant()` actor-authorization check; §4
of this record records the explicit non-authorization.

### P-08 — Explicit, audited first-association claim

**Decision.** `claim` bootstraps the **first** association for any **active,
unassociated** Principal (P0 or Vendor). It is **never automatic**, requires an
Administrator caller, is refused once any active association exists, and is
audited. Subsequent grants require the actor to already be authorized for that
Principal.

**Resolves.** The bootstrap gap in OPEN-10/OPEN-12 without creating an implicit
association.

**Implementation.** `PrincipalAccessService::claim()`;
`PrincipalAdminApi::claim()`; `sma_principal_audit`.

**Evidence.** Runtime "explicit claim by administrator 1 succeeds", "a second
claim cannot take over the managed P0", "non-administrator claim is denied";
unit `testExplicitClaimGrantAndRevoke`,
`testOneAdministratorMayManageMultiplePrincipalsWithoutCrossLeakage`.

## 3. Resolved open items

| Ref | Before | Now | Scope note |
|---|---|---|---|
| OPEN-09 | OPEN — no approval | **RESOLVED by P-01/P-02** | Durable record + controlled P0 creation |
| OPEN-10 | OPEN — no approval | **PARTIALLY RESOLVED by P-04/P-07/P-08** | Explicit association + claim only; general delegation still unapproved |
| OPEN-11 | OPEN — no approval | **RESOLVED by P-06 (mapping mechanics)** | Mapping evidence only; historical records untouched |
| OPEN-12 | OPEN — no approval | **RESOLVED by P-05 (Phase 8.2 selection)** | Authorized-only switcher; no general multi-Principal UX beyond it |
| OPEN-22 | OPEN — mechanics | **RESOLVED for Phase 8.2 by P-03** | Revalidation state + fail-closed; evidence/audit schema limited to lifecycle audit |
| PC-D1 | OPEN — no approval | **RESOLVED by P-02** | `active_scope` unique index + lifecycle rejection |
| DP-1 | OPEN — no approval | **RESOLVED by P-01/P-02** | Storage shape and creation policy |
| DP-6 | OPEN — no approval | **RESOLVED by P-06** | Mapping strategy; no history rewrite |

**Still not approved:** a general delegation/authorization model beyond the
Phase 8.2 association+claim contract (OPEN-10 remainder), any organization or
tenant hierarchy, emergency access, and onward re-delegation.

## 4. What these decisions do NOT authorize

- A general delegation or organization/tenant system (P-07).
- Emergency-access or missing-Administrator recovery policy (DP-4/DP-5).
- Onward re-delegation or scope widening (DP-2/DP-3 remainder).
- A Synergy-side Vendor administration UI or Vendor portal (P8-D7/P8-D8 stand).
- Any additional provider beyond Dokan.
- Rewriting, re-keying or deleting historical agreements, attribution,
  commissions, settlements or ledger rows (BIZ-D019 stands).
- Phase 8.3+ financial visibility or management.

## 5. References

- [DECISIONS.md](./DECISIONS.md) — index entries P-01…P-08.
- [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md) — DP-1…DP-8 resolution notes.
- [p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md) — PC-D1 resolution note.
- [open-decisions.md](open-decisions.md) — OPEN status updates.
- [p82-implementation-report.md](p82-implementation-report.md) — implementation evidence, AC matrix and verdict.
- [portal-and-authorization.md](../domain/portal-and-authorization.md) — implemented authorization boundary.
- [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) — implemented Principal architecture.
