# BIZ-D001…BIZ-D005 — Principal, Representative and Marketer model

> **Status:** Accepted (owner-approved business decisions supplied with the
> 2026-11-21 consolidation mission).
> **Approval date:** not stated in the supplied register. Recorded
> 2026-11-21; do not infer a different approval date.
> **Namespace:** `BIZ-D###` is the project-wide business-decision namespace
> introduced by the 2026-11-21 consolidation. It does **not** replace or
> renumber the phase namespaces (`P74-D*`, `P8-D*`, `P7-D05.3`). See
> [DECISIONS.md](./DECISIONS.md) and
> [GOVERNANCE.md](../governance/GOVERNANCE.md) §2.
> **Implementation authorization:** NONE. These decisions are recorded, not
> implemented.

This record groups five closely related decisions about who owns a business
relationship, how many Principals a Representative may serve, and where a
Marketer sits in the organisation. Each decision has its own stable ID and may
be cited independently.

---

## BIZ-D001 — A Representative may work with multiple Principals

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

P8-D7 described Representatives working "under that Principal" in the
single-vendor description. The corrected-8.2 correction record left open
whether a Representative may participate under more than one Principal
(question U2 / decision D3). The owner has now approved multi-Principal
participation for Representatives.

### Decision

A Representative **may work with multiple Principals**. Each
Representative–Principal relationship is an independent relationship with its
own agreement, scope and records. A Representative's activity, visibility and
commercial data are resolved **per Principal**, not globally.

This decision:

- does **not** change P8-D10 single-vendor cardinality: the single-vendor MVP
  still has exactly one active Principal per site;
- does **not** authorize a multi-Principal user interface (no switcher, no
  aggregation, no cross-Principal navigation) in the MVP;
- does **not** authorize multi-Principal single-vendor operation; it removes
  the assumption that a Representative is structurally limited to one
  Principal.

### Rationale

A Representative is an independent commercial actor; the same person may
legitimately serve more than one business owner. Binding a Representative to
one Principal in the data model would force a breaking redesign when a second
Principal appears.

### Consequences

- Principal-scoped resolution keys on **(Representative, Principal)**, never on
  the Representative alone.
- Any Representative-facing view must state which Principal's context it is
  showing, or fail closed when the context is ambiguous.
- Historical records remain bound to the Principal relationship under which
  they were created (BIZ-D019).
- The MVP must still render one unambiguous context; a Principal switcher is a
  separate, unapproved feature.

### Security and authorization implications

- Authorization must resolve the **specific Principal** for each request.
- An actor's membership in one Principal's context never grants access to
  another Principal's context.
- Ambiguous or missing Principal context fails closed.
- `synergyAgent` is not evidence of any Principal relationship (P8-D7/P8-D9).

### Related decisions and documents

- P8-D7, P8-D8, P8-D9, P8-D10 ([DECISIONS.md](./DECISIONS.md)).
- BIZ-D004, BIZ-D005 (this record); BIZ-D019 (historical integrity).
- [docs/domain/representatives.md](../domain/representatives.md).
- [docs/decisions/open-decisions.md](open-decisions.md) — U2 is resolved **in
  principle**; the authorization details remain OPEN.

### Supersession history

- Resolves the previously open question U2 ("may a Representative work under
  multiple Vendors/Principals?") in the affirmative.
- Supersedes the earlier **proposal-level assumption** that a Representative
  belongs to exactly one Principal. No formal decision record is superseded;
  P8-D7/P8-D9/P8-D10 remain in force and are not amended.

---

## BIZ-D002 — A Marketer has exactly one active Representative in the MVP

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Marketers are recruited and managed by Representatives. The MVP needs one
unambiguous supervisory relationship so that responsibility, performance and
transfer are deterministic.

### Decision

In the MVP a Marketer has **exactly one active Representative**. A Marketer
may have historical (inactive) Representative relationships, but only one
active relationship at a time. Moving to another Representative is a
**transfer** governed by BIZ-D006…BIZ-D009.

### Consequences

- The Marketer profile carries one active parent Representative.
- Transfer changes the active parent and preserves the previous relationship as
  history.
- No shared or joint Marketer supervision exists in the MVP.
- Multi-Representative Marketer supervision would require a new owner decision.

### Security and authorization implications

- Marketer-scoped data is resolved through the single active Representative.
- A previous Representative loses active access on transfer, except for the
  preserved historical/performance summary permitted by BIZ-D009.

### Related decisions and documents

- BIZ-D003, BIZ-D004, BIZ-D006…BIZ-D009 (this record and the transfer record).
- [docs/domain/marketers.md](../domain/marketers.md).

### Supersession history

- New decision; no earlier formal decision superseded.

---

## BIZ-D003 — Marketers are direct children of Representatives; nested Marketer parentage is excluded from the MVP

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

The existing commercial hierarchy option (`sma_marketer_hierarchy`) permits a
Marketer to be the parent of another Marketer, with a configurable depth. That
technical capability is not an owner-approved business model. The owner has
decided the MVP model.

### Decision

In the MVP, **Marketers are direct children of Representatives**. A Marketer
may **not** be the parent of another Marketer. Nested Marketer parentage is
excluded from the MVP.

### Consequences

- The Marketer supervision chain has depth 1 in the MVP: Marketer → active
  Representative.
- Existing configuration that permits deeper chains must not be read as MVP
  authorization; nested structures are out of the MVP model.
- A future nested-Marketer model requires a new owner decision and an
  additive design.
- The Marketer hierarchy is **not** rooted at a Principal: the Representative
  is the organisational parent (BIZ-D004).

### Security and authorization implications

- The supervision resolver terminates at the active Representative.
- A chain that does not terminate at a Representative of the relevant Principal
  is denied (consistent with the corrected-8.2 acceptance direction AC-19).
- No Marketer may supervise another Marketer in the MVP.

### Related decisions and documents

- BIZ-D002, BIZ-D004, BIZ-D005.
- [docs/domain/marketers.md](../domain/marketers.md).
- [docs/decisions/open-decisions.md](open-decisions.md) — U3 is resolved for
  the MVP; future nested support is a separate future decision.

### Supersession history

- Resolves the previously open question U3 ("are nested Marketers in the
  approved model?") for the MVP: **no**.
- Supersedes the earlier **proposal-level assumption** that the configurable
  depth (1..8) was the approved business model. The configuration remains a
  technical option; it is not an approval of nested Marketers.

---

## BIZ-D004 — Marketers remain organisationally and contractually associated with their Representative, not directly with a Principal

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

A Marketer works inside a Representative's organisation. The question is
whether the Marketer's contract and organisational loyalty attach to the
Representative or directly to the Principal.

### Decision

A Marketer remains **organisationally and contractually associated with their
Representative**, not directly with a Principal. The Marketer's agreement is
made with the Representative (the Marketer's sponsor/authority). A Principal
relationship is reached **through** the Representative, not held directly by
the Marketer.

### Consequences

- Marketer agreements are Representative-sponsored, not Principal-sponsored.
- Marketer visibility and performance are scoped to the Representative
  relationship.
- When a Representative's relationship with one Principal ends, the Marketer's
  relationship with the Representative is unaffected (BIZ-D005).
- A Marketer does not gain a direct Principal contract by working under a
  Representative who serves that Principal.

### Security and authorization implications

- Marketer authorization resolves the Marketer → Representative → Principal
  chain; the Marketer never receives a direct Principal grant.
- The Principal is not a substitute for the Representative in Marketer
  authorization.

### Related decisions and documents

- BIZ-D002, BIZ-D003, BIZ-D005.
- [docs/domain/marketers.md](../domain/marketers.md).

### Supersession history

- New decision; it fixes the organisational attachment that earlier proposals
  left ambiguous. No formal decision is superseded.

---

## BIZ-D005 — Ending a Representative–Principal relationship stops Marketer activity only within that Principal's scope

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

A Representative may serve several Principals (BIZ-D001) and may have
Marketers (BIZ-D002…BIZ-D004). Ending one Principal relationship must not
cascade into unrelated relationships.

### Decision

Ending a Representative–Principal relationship stops Marketer activity **only
within that Principal's scope**. It does **not**:

- terminate the Marketer's relationship with the Representative;
- terminate or suspend the Representative's other valid Principal
  relationships;
- rewrite historical orders, attribution, commissions, settlements,
  ownership or financial claims (BIZ-D019).

### Consequences

- The effect is a **scoped** suspension of activity for that Principal, not a
  global Marketer termination.
- The Marketer remains attached to the Representative and may continue activity
  in another Principal's scope where that scope exists.
- Historical records for the ended Principal relationship remain intact and
  readable.
- Detailed termination and settlement procedures remain OPEN (see the open
  register).

### Security and authorization implications

- Revocation is Principal-scoped and effective immediately for that Principal.
- Other Principal scopes are unaffected.
- No cross-Principal cascade is permitted.

### Related decisions and documents

- BIZ-D001, BIZ-D004, BIZ-D019.
- [docs/domain/representatives.md](../domain/representatives.md),
  [docs/domain/marketers.md](../domain/marketers.md),
  [docs/domain/portal-and-authorization.md](../domain/portal-and-authorization.md).

### Supersession history

- Supersedes the earlier **proposal-level reading** that ending a
  Representative–Principal relationship terminates the Marketer relationship.
  No formal decision is superseded.

---

## Cross-references

- Decision index: [DECISIONS.md](./DECISIONS.md).
- Open decisions: [docs/decisions/open-decisions.md](open-decisions.md).
- Architecture: [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) — "Business identity,
  Principals & portal audience".
- Principal decisions: P8-D9
  ([p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md)),
  P8-D10 ([p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md)).
