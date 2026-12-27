# BIZ-D016…BIZ-D018 — Product data and Shared Product References

> **Status:** Accepted (owner-approved business decisions supplied with the
> 2026-11-21 consolidation mission).
> **Approval date:** not stated in the supplied register. Recorded
> 2026-11-21.
> **Implementation authorization:** NONE.
> **Schema boundary:** the final Product Reference schema is **not** approved
> by these decisions. The approved direction is an evolving minimal entity
> whose structure will be refined using real product evidence.

---

## BIZ-D016 — WooCommerce remains the source of truth for actual product information

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Synergy adds commercial relationships on top of WooCommerce. It must not fork
or overwrite the catalogue of record.

### Decision

**WooCommerce remains the source of truth** for actual product information,
attributes and variations. Synergy **must not replace or modify** that product
data.

### Consequences

- Product titles, descriptions, attributes, variations, prices and stock remain
  WooCommerce-owned.
- Synergy records reference WooCommerce products; they do not become the
  product record.
- Catalogue synchronisation must be one-way (read from WooCommerce) unless a
  separate, owner-approved write integration exists.
- Any Synergy-side product-like record is an identity/matching aid, not a
  replacement (BIZ-D017).

### Security and authorization implications

- Synergy code must not write WooCommerce product data as a side effect of
  commercial operations.
- Catalogue reads are authorized server-side; hiding UI is not a boundary.

### Related decisions and documents

- BIZ-D017, BIZ-D018, BIZ-D019.
- [docs/domain/product-catalog.md](../domain/product-catalog.md).

### Supersession history

- **Supersedes** the earlier proposal-level assumption that a Synergy product
  reference could replace or own the actual product data. The current rule is
  WooCommerce-owned product data.

---

## BIZ-D017 — Shared Product References are separate identity and matching records, not replacements for WooCommerce products

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Different Principals may sell equivalent products. A shared identity helps
matching and reporting without merging the underlying WooCommerce products.

### Decision

**Shared Product References** are **separate identity and matching records**.
They are **not replacements** for WooCommerce products. A Product Reference
may group or match equivalent offerings across Principals/Offers, but the
actual products remain WooCommerce records.

### Consequences

- A Product Reference has its own identity and lifecycle, distinct from any
  WooCommerce product id.
- Offers remain Principal-owned and independent; a shared reference does not
  merge offers or prices.
- Matching may use exact identifiers and similarity signals; the final
  matching rules and schema remain OPEN.
- Historical orders and financial records remain bound to the actual
  WooCommerce product/variation used (BIZ-D019).

### Security and authorization implications

- A shared reference must not become a cross-Principal data-sharing channel.
- Principal-scoped offer data stays Principal-scoped.
- Reference approval does not grant access to another Principal's confidential
  offer terms.

### Related decisions and documents

- BIZ-D016, BIZ-D018, BIZ-D019.
- [docs/domain/product-catalog.md](../domain/product-catalog.md).

### Supersession history

- **Supersedes** the earlier proposal-level reading that a Shared Product
  Reference is a product replacement. The current rule is separate
  identity/matching.

---

## BIZ-D018 — Product Reference approval does not require separate Administrator approval for every Offer

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Earlier proposals required an Administrator to approve every Offer attached to
an approved Product Reference. That would make the catalogue operationally
unworkable.

### Decision

**Product Reference approval does not require separate Administrator approval
for every Offer.** Once the reference-level rules are satisfied, Offers do not
each need an Administrator gate.

### Consequences

- Offer publication follows the approved reference/offer rules without a
  per-Offer Administrator approval step.
- Administrator involvement, where it exists, is at the reference/policy level
  or in exception handling — not a per-Offer default.
- Duplicate detection, rejection/resubmission, revision, merge and severity
  rules remain to be specified (OPEN where not already decided).
- Historical orders and financial records are unaffected by later catalogue
  changes (BIZ-D019).

### Security and authorization implications

- The absence of a per-Offer Administrator gate does not remove server-side
  authorization for the Principal/Representative publishing the Offer.
- Reference-level approval must not be treated as blanket permission to modify
  another Principal's Offer.

### Related decisions and documents

- BIZ-D016, BIZ-D017.
- [docs/domain/product-catalog.md](../domain/product-catalog.md).

### Supersession history

- **Supersedes** the earlier proposal-level requirement of per-Offer
  Administrator approval. That proposal was not a formal decision record; the
  current rule is BIZ-D018.

---

## Cross-references

- Decision index: [DECISIONS.md](./DECISIONS.md).
- Open decisions: [docs/decisions/open-decisions.md](open-decisions.md).
- Historical integrity: [biz-d019-historical-integrity.md](biz-d019-historical-integrity.md).
