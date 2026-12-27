# BIZ-D019 — Historical data and financial integrity

> **Status:** Accepted (owner-approved business decision supplied with the
> 2026-11-21 consolidation mission).
> **Approval date:** not stated in the supplied register. Recorded
> 2026-11-21.
> **Implementation authorization:** NONE.

---

## BIZ-D019 — Historical orders, attribution, commissions, settlements, ownership and financial claims must not be rewritten

### Context

Transfers, termination, suspension, catalogue changes and Principal changes
are organisational events. They must not silently alter the commercial and
financial history that already exists.

### Decision

**Historical orders, attribution, commissions, settlements, ownership and
financial claims must not be rewritten** as a side effect of:

- Marketer transfer between Representatives;
- Representative–Principal termination or suspension;
- Marketer suspension or termination;
- catalogue / Product Reference changes;
- Principal administration or delegation changes.

Historical records remain bound to the relationship, Principal and
product/variation under which they were created.

### Consequences

- A transfer does not move, merge or extinguish the previous Representative's
  claims (BIZ-D008).
- Ending a Representative–Principal relationship does not rewrite that
  Principal's historical records (BIZ-D005).
- Catalogue merges/archives do not alter historical order lines, attribution
  or commission amounts (BIZ-D016/BIZ-D017).
- Corrections, where needed, are additive/auditable — never a silent rewrite.
- The exact correction/adjustment mechanics remain governed by the existing
  financial and settlement contracts and any separately approved decision.

### Security and authorization implications

- No commercial operation may use a write path that mutates historical
  financial records as a side effect.
- Any correction is explicitly authorized, attributable and auditable.
- Read-only financial visibility remains read-only (P8-D3).

### Related decisions and documents

- BIZ-D005, BIZ-D008, BIZ-D016, BIZ-D017.
- P8-D3, P74-D3, P74-D4 ([DECISIONS.md](./DECISIONS.md)).
- [docs/domain/attribution-and-commissions.md](../domain/attribution-and-commissions.md),
  [docs/domain/marketers.md](../domain/marketers.md),
  [docs/domain/product-catalog.md](../domain/product-catalog.md).

### Supersession history

- New decision. It states the historical-integrity rule that the earlier
  records treated as an implementation constraint; it does not supersede any
  formal decision.

---

## Cross-references

- Decision index: [DECISIONS.md](./DECISIONS.md).
- Open decisions: [docs/decisions/open-decisions.md](open-decisions.md).
- Architecture: [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) — financial engine and
  commercial layer.
