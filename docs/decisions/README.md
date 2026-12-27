# Decision Records — Navigation

> **The authoritative decision register is [DECISIONS.md](./DECISIONS.md)**
> (project root), per [GOVERNANCE.md](../governance/GOVERNANCE.md) §2.4. This file is a
> navigation aid for the detailed records in this directory; it does not
> replace the canonical index and must not be treated as a second source of
> authority.
>
> **Owner approval is the only authority** for business and architectural
> decisions. Proposals, implementation behaviour and configuration options are
> never approvals.

## Purpose and governance

- **Detailed records** live in this directory (`docs/decisions/`).
- **The canonical index** is [DECISIONS.md](./DECISIONS.md): it carries the
  authoritative ID/date/status/summary table and the supersession annotations.
- **Domain specifications** live in [`docs/domain/`](../domain/) and summarise
  the current rule with a link back to the decision ID.
- **Architecture** is recorded in [ARCHITECTURE.md](../architecture/ARCHITECTURE.md).
- **Status/roadmap** are [PROJECT_STATUS.md](../PROJECT_STATUS.md) and
  [ROADMAP.md](../ROADMAP.md).
- **Open matters** are tracked in [open-decisions.md](open-decisions.md) and
  are never presented as accepted.

Decision IDs are stable. Superseded decisions are annotated, never deleted.
Phase namespaces (`P74-D*`, `P8-D*`, `P7-D05.3`) and the project-wide business
namespace (`BIZ-D###`) are preserved side by side; they are cross-referenced,
not merged.

## Decision records in this directory

### Phase namespaces (existing, preserved)

| ID | Title | Status | Approval date | Domain | Related specification | File |
|---|---|---|---|---|---|---|
| P74-D1 | Maximum payment attempts | Accepted | 2026-11-15 | Financial / settlement | — (financial contract record) | [p74-owner-decisions.md](p74-owner-decisions.md) |
| P74-D2 | Lifecycle vocabulary and transition policy | Accepted | 2026-11-15 | Financial / settlement | — (financial contract record) | [p74-owner-decisions.md](p74-owner-decisions.md) |
| P74-D3 | Representative funding & payout accounting correction | Accepted | 2026-11-15 | Financial / settlement | [attribution-and-commissions.md](../domain/attribution-and-commissions.md) | [p74-owner-decisions.md](p74-owner-decisions.md) |
| P74-D4 | Representative lease extends to Representative-debiting refunds | Accepted | 2026-11-15 | Financial / settlement | [attribution-and-commissions.md](../domain/attribution-and-commissions.md) | [p74-owner-decisions.md](p74-owner-decisions.md) |
| P8-D1 | Dokan is optional, not mandatory | Accepted | 2026-11-17 | Provider / integration | [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) (provider boundary) | [p8-scope-proposal.md](p8-scope-proposal.md) |
| P8-D2 | Client = authenticated customer, own orders only | Accepted | 2026-11-17 | Customer / portal | [customer-management.md](../domain/customer-management.md), [portal-and-authorization.md](../domain/portal-and-authorization.md) | [p8-scope-proposal.md](p8-scope-proposal.md) |
| P8-D3 | Read-only own financial visibility | Accepted (vendor half annotated) | 2026-11-17 | Financial visibility | [attribution-and-commissions.md](../domain/attribution-and-commissions.md) | [p8-scope-proposal.md](p8-scope-proposal.md) |
| P8-D4 | My Account as unified portal entry | Accepted (vendor portion superseded by P8-D7) | 2026-11-17 | Portal | [portal-and-authorization.md](../domain/portal-and-authorization.md) | [p8-scope-proposal.md](p8-scope-proposal.md) |
| P8-D5 | Legacy interface coexistence | Accepted (reaffirmed by P8-D10) | 2026-11-17 | Portal / legacy | [portal-and-authorization.md](../domain/portal-and-authorization.md) | [p8-scope-proposal.md](p8-scope-proposal.md) |
| P8-D6 | Notification display only; generation deferred to Phase 9 | Accepted | 2026-11-17 | Notifications | — (Phase 9) | [p8-scope-proposal.md](p8-scope-proposal.md) |
| P8-D7 | Clarified business model & portal audience | Accepted (single-vendor wording refined by P8-D9) | 2026-11-19 | Principal / portal | [portal-and-authorization.md](../domain/portal-and-authorization.md), [representatives.md](../domain/representatives.md) | [p82-scope-correction.md](p82-scope-correction.md) |
| P8-D8 | Provider-adapter architecture; Dokan only initially authorized | Accepted | 2026-11-19 | Provider / architecture | [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) (provider adapters) | [p82-scope-correction.md](p82-scope-correction.md) |
| P8-D9 | Standalone Principal entity and delegated administration | Accepted (direction only) | 2026-11-19 | Principal / authorization | [portal-and-authorization.md](../domain/portal-and-authorization.md) | [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md) |
| P8-D10 | Single-vendor Principal cardinality (MVP) | Accepted (direction only) | 2026-11-20 | Principal / architecture | [portal-and-authorization.md](../domain/portal-and-authorization.md) | [p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md) |

### Project-wide business namespace (`BIZ-D###`, introduced 2026-11-21)

| ID | Title | Status | Approval date | Domain | Related specification | File |
|---|---|---|---|---|---|---|
| BIZ-D001 | Representative may work with multiple Principals | Accepted | Not stated (recorded 2026-11-21) | Representatives / Principal | [representatives.md](../domain/representatives.md) | [biz-d001-d005-principal-representative-marketer-model.md](biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D002 | Marketer has exactly one active Representative (MVP) | Accepted | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d001-d005-principal-representative-marketer-model.md](biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D003 | Marketers are direct children of Representatives; nested parentage excluded (MVP) | Accepted | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d001-d005-principal-representative-marketer-model.md](biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D004 | Marketer associated with Representative, not directly with Principal | Accepted | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d001-d005-principal-representative-marketer-model.md](biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D005 | Ending Rep–Principal relationship scopes Marketer suspension | Accepted | Not stated (recorded 2026-11-21) | Representatives / Marketers | [representatives.md](../domain/representatives.md), [marketers.md](../domain/marketers.md) | [biz-d001-d005-principal-representative-marketer-model.md](biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D006 | Marketer transfer requires Marketer + previous + new Representative approval | Accepted | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d006-d009-marketer-transfer.md](biz-d006-d009-marketer-transfer.md) |
| BIZ-D007 | Administrator approval NOT required for Marketer transfer | Accepted | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d006-d009-marketer-transfer.md](biz-d006-d009-marketer-transfer.md) |
| BIZ-D008 | Full settlement NOT a transfer prerequisite; prior claims preserved | Accepted | Not stated (recorded 2026-11-21) | Marketers / financial | [marketers.md](../domain/marketers.md), [attribution-and-commissions.md](../domain/attribution-and-commissions.md) | [biz-d006-d009-marketer-transfer.md](biz-d006-d009-marketer-transfer.md) |
| BIZ-D009 | New Representative sees previous performance summary/level, not confidential financials | Accepted | Not stated (recorded 2026-11-21) | Marketers / financial | [marketers.md](../domain/marketers.md), [attribution-and-commissions.md](../domain/attribution-and-commissions.md) | [biz-d006-d009-marketer-transfer.md](biz-d006-d009-marketer-transfer.md) |
| BIZ-D010 | Representative demotion: Administrator-approved or automatic per selected policy | Accepted | Not stated (recorded 2026-11-21) | Representatives | [representatives.md](../domain/representatives.md) | [biz-d010-d015-performance-levels-demotion.md](biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D011 | Marketer demotion automatic; Administrator may suspend or grant remediation | Accepted | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d010-d015-performance-levels-demotion.md](biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D012 | No independent appeal right against Marketer level calculation/automatic demotion (suspension appeal is BIZ-D022) | Accepted (narrowed by BIZ-D022) | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d010-d015-performance-levels-demotion.md](biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D013 | Marketer suspension does not terminate the agreement automatically | Accepted | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d010-d015-performance-levels-demotion.md](biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D014 | Representative levels: Basic, Senior, Elite (criteria OPEN) | Accepted (structure) | Not stated (recorded 2026-11-21) | Representatives | [representatives.md](../domain/representatives.md) | [biz-d010-d015-performance-levels-demotion.md](biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D015 | Marketer levels: Basic, Silver, Gold, Elite (criteria OPEN) | Accepted (structure) | Not stated (recorded 2026-11-21) | Marketers | [marketers.md](../domain/marketers.md) | [biz-d010-d015-performance-levels-demotion.md](biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D016 | WooCommerce is the source of truth for product data | Accepted | Not stated (recorded 2026-11-21) | Product catalogue | [product-catalog.md](../domain/product-catalog.md) | [biz-d016-d018-product-catalog.md](biz-d016-d018-product-catalog.md) |
| BIZ-D017 | Shared Product References are separate identity/matching records | Accepted | Not stated (recorded 2026-11-21) | Product catalogue | [product-catalog.md](../domain/product-catalog.md) | [biz-d016-d018-product-catalog.md](biz-d016-d018-product-catalog.md) |
| BIZ-D018 | No per-Offer Administrator approval required | Accepted | Not stated (recorded 2026-11-21) | Product catalogue | [product-catalog.md](../domain/product-catalog.md) | [biz-d016-d018-product-catalog.md](biz-d016-d018-product-catalog.md) |
| BIZ-D019 | Historical orders/attribution/commissions/settlements/claims not rewritten | Accepted | Not stated (recorded 2026-11-21) | Financial / historical integrity | [attribution-and-commissions.md](../domain/attribution-and-commissions.md) | [biz-d019-historical-integrity.md](biz-d019-historical-integrity.md) |

### Project-wide business namespace — 2026-11-22 correction decisions

| ID | Title | Status | Approval date | Domain | Related specification | File |
|---|---|---|---|---|---|---|
| BIZ-D020 | Single-vendor Principal (P0) remains active after multivendor activation; Vendor lifecycle preserves history | Accepted | Not stated (recorded 2026-11-22) | Principal / provider | [portal-and-authorization.md](../domain/portal-and-authorization.md), [representatives.md](../domain/representatives.md) | [biz-d020-d027-business-operations.md](biz-d020-d027-business-operations.md) |
| BIZ-D021 | Online/Offline Marketer customer access, privacy and assignment | Accepted | Not stated (recorded 2026-11-22) | Marketers / customer privacy | [customer-management.md](../domain/customer-management.md), [marketers.md](../domain/marketers.md) | [biz-d020-d027-business-operations.md](biz-d020-d027-business-operations.md) |
| BIZ-D022 | Marketer contracts, transfer execution, exit, termination and suspension appeal | Accepted | Not stated (recorded 2026-11-22) | Marketers / contracts | [marketers.md](../domain/marketers.md) | [biz-d020-d027-business-operations.md](biz-d020-d027-business-operations.md) |
| BIZ-D023 | Representative probation, promotion, remediation, evaluation and inactivity | Accepted | Not stated (recorded 2026-11-22) | Representatives / levels | [representatives.md](../domain/representatives.md) | [biz-d020-d027-business-operations.md](biz-d020-d027-business-operations.md) |
| BIZ-D024 | Marketer levels, promotion, automatic demotion, suspension authority and commission | Accepted | Not stated (recorded 2026-11-22) | Marketers / levels | [marketers.md](../domain/marketers.md) | [biz-d020-d027-business-operations.md](biz-d020-d027-business-operations.md) |
| BIZ-D025 | Activity reporting, goals, assessments; task workflow remains OPEN | Accepted (task workflow OPEN) | Not stated (recorded 2026-11-22) | Activity / goals | [bonuses-and-goals.md](../domain/bonuses-and-goals.md) | [biz-d020-d027-business-operations.md](biz-d020-d027-business-operations.md) |
| BIZ-D026 | Bonus setter/funding responsibility and earned-bonus protection | Accepted (oversight OPEN) | Not stated (recorded 2026-11-22) | Bonuses | [bonuses-and-goals.md](../domain/bonuses-and-goals.md) | [biz-d020-d027-business-operations.md](biz-d020-d027-business-operations.md) |
| BIZ-D027 | Product Reference approval, Offer lifecycle, merge and archive governance | Accepted (schema/severity OPEN) | Not stated (recorded 2026-11-22) | Product catalogue | [product-catalog.md](../domain/product-catalog.md) | [biz-d020-d027-business-operations.md](biz-d020-d027-business-operations.md) |

## Supersession summary

The `BIZ-D###` decisions correct earlier **proposal-level** assumptions; no
formal phase decision is superseded. Details are in each record's
"Supersession history" section and in the canonical
[DECISIONS.md](./DECISIONS.md).

| Current rule | Earlier proposal-level assumption replaced |
|---|---|
| BIZ-D007 | Marketer transfer required Administrator approval |
| BIZ-D008 | Marketer transfer required full financial settlement first |
| BIZ-D011 | Marketer demotion was a manual Administrator decision |
| BIZ-D010 | Representative demotion was Administrator-only |
| BIZ-D012 | Marketers had a general independent appeal right (now narrowed: no appeal against level calculation/automatic demotion; suspension appeal stands under BIZ-D022) |
| BIZ-D005 | Ending a Rep–Principal relationship terminated the Marketer relationship |
| BIZ-D016 / BIZ-D017 | A Product Reference replaced/owned product data |
| BIZ-D018 | Every Offer needed separate Administrator approval |
| BIZ-D020 | The single-vendor Principal's fate on multivendor activation was undecided (OPEN-13); now P0 remains active |
| BIZ-D021 | Online/Offline Marketer access differences were OPEN; now fixed with privacy boundaries |
| BIZ-D022 | Marketer contract formation/transfer/exit/suspension execution was unspecified |
| BIZ-D023 | Representative probation/promotion/remediation were OPEN |
| BIZ-D024 | Marketer promotion/suspension authority/commission non-change were unspecified |
| BIZ-D025 | Activity reporting/goal types/assessments were unspecified (task workflow stays OPEN-08) |
| BIZ-D026 | Bonus setter/funding allocation was OPEN; now fixed with earned-bonus protection |
| BIZ-D027 | Reference approval/rejection/duplicate/merge/archive governance was OPEN |

## Open questions

See [open-decisions.md](open-decisions.md). No entry there is approved.

## Adding a future decision

1. Inspect all existing IDs first; never reuse or renumber.
2. Create a new record in this directory using the next available ID in the
   correct namespace (phase namespace for phase-scoped decisions; `BIZ-D###`
   for project-wide business decisions).
3. Include: ID, title, status, approval date (or "not stated"), context,
   decision, rationale (if known), consequences, security/authorization
   implications, related decisions, related domain specs, supersession history.
4. Update the domain specification with a summary + link to the decision ID.
5. Update [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) if architecture is affected.
6. Update [open-decisions.md](open-decisions.md) (mark RESOLVED with the new ID
   and preserve the history).
7. Update the canonical [DECISIONS.md](./DECISIONS.md) table.
8. Update [ROADMAP.md](../ROADMAP.md) / [PROJECT_STATUS.md](../PROJECT_STATUS.md)
   only as needed to reflect status; never change implementation authorization
   without explicit owner instruction.
9. Preserve prior versions; annotate superseded decisions; never silently
   rewrite an original record.
