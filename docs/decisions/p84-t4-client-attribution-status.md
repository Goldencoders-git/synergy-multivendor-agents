# Phase 8.4 — §7-T4 client-visible attribution status — factual treatment record

**Status:** §7-T4 **remains an OWNER-UNRESOLVED decision**. This record
does **not** decide it; it documents the factual, non-inventive behaviour
implemented in Phase 8.4 so the owner can decide the customer-facing policy
later without rework of the ownership or data boundary.

**Date:** 2026-12-01
**Authority:** P8-D2 + the Product Owner authorization to execute Phase 8.4.
**Scope source:** [p8-scope-proposal.md](p8-scope-proposal.md) §7-T4.
**Implementation:** [p84-implementation-report.md](p84-implementation-report.md).

---

## 1. The unresolved question

§7-T4 asks what a **client** should see about their order's attribution
(and, by extension, any customer-facing wording or precedence when records
disagree). The owner has not answered it. Phase 8.4 therefore must not
present a business interpretation as if it were approved.

## 2. What the implementation reports (factual only)

`ClientOrderService::attributionStatus()` reads the order's existing
attribution records through the accepted Phase 6 gateway
(`listAttributionIds` + `readAttribution`) and applies exactly three
factual rules:

1. **Conflict records are excluded.** In the accepted Phase 6 vocabulary a
   `conflict` record is a fact statement, not a claim. It is not an
   attribution lifecycle status and is never reported as one.
2. **Only the closed lifecycle vocabulary is reportable.** The value must
   be one of `attributed`, `voided`, `refund_observed`
   (`AttributionVocabulary::ATTR_STATUSES`). Nothing outside the vocabulary
   is ever emitted.
3. **Exactly one distinct status, otherwise `null`.** Two records that
   agree produce that status. Zero non-conflict records, or records with
   more than one distinct lifecycle status, produce `null`. No precedence,
   recency or "winning record" rule is invented.

The payload key is `attribution_status`; `null` is an honest "not
available" value, not an error and not a fabricated status.

## 3. What the client UI shows

- A known status renders with the shared `attributionStatus.*` label
  (`Attributed` / `Voided` / `Refund observed`, with Persian parity).
- `null` renders as the explicit sentence **"No attribution record"**
  (`client.orders.attributionNone`). It never renders a blank cell, a
  guessed status, a commission figure or a party/vendor name.

## 4. What is deliberately NOT decided here

The following remain owner decisions and are not implemented:

- whether a client should see attribution at all (the scope approves an
  "attribution status where available" display, and this delivery is the
  factual minimum for that wording);
- customer-facing business labels or explanations beyond the neutral
  lifecycle names;
- precedence when multiple distinct records exist (the implementation
  refuses to choose and shows the explicit unavailable state);
- whether conflict records should ever be surfaced to the client in any
  form;
- any link between attribution visibility and commission/financial
  visibility (none exists; the client surface has no financial field).

## 5. Change impact if the owner later decides

A later owner decision is confined to:

- `ClientOrderService::attributionStatus()` (selection/precedence), and
- `frontend-portal/src/client/ClientPortalApp.jsx` + the `client.*` /
  `attributionStatus.*` i18n keys (presentation wording).

Ownership, API shape, audience separation and the no-financial-data rule
are independent of §7-T4 and would not need to change.
