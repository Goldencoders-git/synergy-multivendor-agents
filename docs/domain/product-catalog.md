# Shared Product Catalog — Domain Specification

> **Status:** Current approved business specification for Product References
> and Offers.
> **Implementation authorization:** NONE.
> **Schema boundary:** the final Product Reference schema is **not approved**.
> The approved direction is an evolving minimal entity refined with real
> product evidence. Do not define a final schema here.
> **Related:** [DECISIONS.md](../decisions/DECISIONS.md),
> [open-decisions.md](../decisions/open-decisions.md),
> [attribution-and-commissions.md](attribution-and-commissions.md).

## 1. Separation of Product Reference from WooCommerce products

- **WooCommerce remains the source of truth** for actual product information,
  attributes and variations (BIZ-D016).
- Synergy **must not replace or modify** that product data (BIZ-D016).
- A **Shared Product Reference** is a separate identity/matching record, not a
  replacement for a WooCommerce product (BIZ-D017).
- A Product Reference may group/match equivalent offerings across
  Principals/Offers, but the actual products remain WooCommerce records.

## 2. Product Reference identity and matching role

- A Product Reference has its own identity, distinct from any WooCommerce
  product id.
- Its role is **identity and matching**, not catalogue ownership.
- Matching may use exact identifiers and similarity signals; the exact rules
  and thresholds are **OPEN-24**.
- The final schema is **OPEN** (OPEN-18).

## 3. Shared Product Reference

- A Shared Product Reference is shared across the approved scope so that
  equivalent products can be recognised.
- Sharing a reference does **not** merge Offers, prices, stock or Principal
  commercial terms (BIZ-D027).
- A shared reference must not become a cross-Principal data-sharing channel.

## 4. Principal-owned independent Offers

- An **Offer** is owned by a **Principal** and is independent of other
  Principals' Offers (BIZ-D017).
- An Offer references the Principal's own WooCommerce product/variation and,
  where applicable, a Shared Product Reference.
- Each Offer retains its **own price, stock, SKU, orders and financial data**
  (BIZ-D027).
- Offer terms (price, commission, eligibility) are Principal-scoped and must
  not be exposed to another Principal.
- A shared Reference never moves or rewrites another Principal's Offer data.

## 5. WooCommerce parent-product association

- An Offer is associated with the relevant WooCommerce **parent product**.
- The association is a reference; it does not transfer product ownership to
  Synergy.
- The parent-product Reference and WooCommerce Variation relationships must
  follow the approved model; **no duplicate Synergy Variation records are
  created** (BIZ-D027).
- The exact association rules (one Offer per parent product, multiple Offers,
  etc.) are **OPEN** where not stated.

## 6. Offer-to-Variation association

- An Offer may be associated with a specific WooCommerce **variation**.
- Attributes and variations remain **WooCommerce-owned** (BIZ-D016).
- Synergy must not invent or modify variation attributes.
- Synergy must not create a duplicate Variation record alongside the
  WooCommerce variation (BIZ-D027).
- The exact variation-matching rule is **OPEN**.

## 7. WooCommerce-owned attributes and variations

- Product attributes, variation definitions, prices and stock are WooCommerce
  data (BIZ-D016).
- Synergy reads them; it does not own or overwrite them.
- Any future write integration requires a separate owner-approved decision.

## 8. Product Reference proposal and approval

- Existing approved References **should be reused** when suitable rather than
  proposing a duplicate (BIZ-D027).
- A **new** Product Reference is proposed and must be **approved by the
  Administrator** before it becomes official (BIZ-D027).
- **Product Reference approval does not require separate Administrator
  approval for every Offer** (BIZ-D018).
- Approval, rejection and resubmission history is preserved (BIZ-D027).
- The exact proposer roles and reviewer evidence requirements are **OPEN**
  where not stated; the Administrator approval gate is not open.

## 9. Offer publication rules

- An Offer may be published once the applicable reference/offer rules are
  satisfied.
- An Offer whose Product Reference is **rejected** (or is still an unapproved
  proposal) **cannot be published** (BIZ-D027).
- Publication does not require a per-Offer Administrator approval (BIZ-D018).
- Publication must still be server-side authorized for the owning Principal/
  Representative.
- The exact remaining publication preconditions are **OPEN** where not stated.

## 10. Duplicate detection

- The catalogue detects likely duplicate products/references.
- Duplicate detection must consider **both approved and pending Reference
  proposals** (BIZ-D027).
- Detection may use exact identifiers and similarity signals.
- The exact keys, similarity measures and thresholds are **OPEN-24**.
- A detected duplicate is **reviewed**; it is **not automatically merged**
  (BIZ-D027).

## 11. Exact identifiers and similarity signals

- Exact identifiers (for example a provider product id, SKU or GTIN where
  available) take precedence over similarity signals (BIZ-D027).
- Similarity signals are advisory; they do not by themselves authorise a merge.
- The exact identifier set, similarity algorithm and evidence requirement are
  **OPEN-24**.

## 12. Concurrent proposals

- Two Principals/Representatives may propose the same or similar reference
  concurrently.
- The system must resolve the conflict deterministically and must not create
  duplicate approved references.
- The exact conflict-resolution rule is **OPEN**; do not assume one.

## 13. Rejection and resubmission

- A proposal may be **rejected by the Administrator** with a recorded reason
  (BIZ-D027).
- An Offer depending on a rejected Reference cannot be published (§9).
- A rejected proposal may be **corrected and resubmitted**, and the
  rejection/resubmission history is preserved (BIZ-D027).
- The exact reason vocabulary and reviewer evidence are **OPEN**; the approval
  authority is the Administrator.

## 14. Reference revision and correction

- A Product Reference may be revised or corrected through the approved process.
- Approved Reference corrections, reassignment requests and revisions follow
  the approved rules and are attributable (BIZ-D027).
- Affected Offers are identified and a **compatibility review** is performed
  before the change takes effect where required (BIZ-D027).
- A revision does not silently rewrite historical orders or financial records
  (BIZ-D019).
- The exact revision/versioning mechanic is **OPEN**.

## 15. Merge

- Duplicate references may be merged **only when the Administrator approves the
  merge**; there is **no automatic merge** (BIZ-D027).
- A merge preserves the old Reference's **identity and history** (BIZ-D027).
- A merge must **not rewrite** Offer ownership, price, stock, orders or
  financial history (BIZ-D027, BIZ-D019).
- A merge must not move another Principal's Offer without authorization.
- The exact merge procedure and reversibility are **OPEN**.

## 16. Archive and deprecation

- A reference/Offer may be archived or deprecated.
- Archiving/deprecation must **not physically delete historical identity** or
  rewrite records (BIZ-D027, BIZ-D019).
- Archived records remain readable for audit.
- The exact archive/deprecation workflow is **OPEN**.

## 17. Offer impact review and purchase pause

- Before a catalogue change that could affect live Offers, the impact is
  reviewed (BIZ-D027).
- Where an approved discrepancy or correction affects purchase availability,
  the purchase-pause decision follows the approved severity and Administrator
  decision path (BIZ-D027).
- The review scope and approval level beyond the approved rules are **OPEN**
  where not stated.
- A review must not become a hidden per-Offer Administrator approval
  (BIZ-D018).

## 18. Historical order and financial integrity

- Catalogue changes (revision, merge, archive, deprecation, severity
  restriction) do **not** rewrite historical orders, attribution, commissions,
  settlements, ownership or financial claims (BIZ-D019).
- Historical records remain bound to the actual WooCommerce
  product/variation used.
- Corrections are additive and auditable.

## 19. Severity-based review and temporary sales restrictions

- Discrepancies may be classified by severity, with review and possibly
  temporary sales restrictions.
- The approved rule is that purchase availability may depend on the severity
  and the Administrator's decision (BIZ-D027).
- The exact **severity levels, triggers and restriction rules** remain **OPEN**
  (OPEN-17).
- A temporary restriction must be recorded, attributable and reversible.
- A restriction must not rewrite history.

## 20. Boundaries and non-goals

- This document does not define the final Product Reference schema (OPEN-18).
- It does not define the exact severity policy (OPEN-17) or matching evidence
  (OPEN-24).
- It does not authorise code, schema, migration, endpoint or UI.
- It does not authorise Phase 8.2 or any implementation phase.

## 21. Related documents

- [BIZ-D016…D018](../decisions/biz-d016-d018-product-catalog.md),
  [BIZ-D020…D027](../decisions/biz-d020-d027-business-operations.md),
  [BIZ-D019](../decisions/biz-d019-historical-integrity.md).
- [attribution-and-commissions.md](attribution-and-commissions.md),
  [portal-and-authorization.md](portal-and-authorization.md).
- [open-decisions.md](../decisions/open-decisions.md).
