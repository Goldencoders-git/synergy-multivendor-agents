# Decision Index — Synergy Multivendor Agents

> Canonical index of owner-approved decisions ([GOVERNANCE.md](../governance/GOVERNANCE.md)
> §2). Detailed records live in [docs/decisions/](../..). Decision
> IDs are stable; superseded decisions are annotated, never deleted.

> **Namespace note (2026-11-21).** The established decision namespaces are the
> phase namespaces (`P74-D*`, `P8-D*`, `P7-D05.3`). A full-text inspection of
> this repository found **no `DEC-001…DEC-024` records**; that series could not
> be located and is **not reconstructed or renumbered** here. The 2026-11-21
> consolidation introduces the project-wide business namespace **`BIZ-D###`**
> for owner-approved business-model decisions that are not scoped to a single
> phase. `BIZ-D###` records are cross-referenced with the phase decisions and
> do not replace them. Domain specifications live in
> [docs/domain/](../domain); open matters live in
> [docs/decisions/open-decisions.md](./open-decisions.md).

## Owner-approved decisions

| ID | Date | Phase | Summary | Detailed record |
|---|---|---|---|---|
| P74-D1 | 2026-11-15 | P7.4 | `MAX_PAYMENT_ATTEMPTS = 3` approved with mandatory conditions: only safe re-issuance counts; pending/unknown never auto-retried; provider-ref-present payments are inquired before re-initiation; same stable idempotency key on retries; exhaustion fails safely. | [docs/decisions/p74-owner-decisions.md](./p74-owner-decisions.md) |
| P74-D2 | 2026-11-15 | P7.4 | Lifecycle vocabulary + transition policy approved; `ready_for_approval → cancelled` allowed (rejection path); `paid` and `cancelled` are TERMINAL — no reopen/reverse. | [docs/decisions/p74-owner-decisions.md](./p74-owner-decisions.md) |
| P74-D3 | 2026-11-15 | P7.4 | Representative funding & payout accounting correction (8 binding policies): rep-funded registration posting shape; `rep_available_balance >= amount` funding gate with exact equality permitted; confirmed-success payout posts Dr `beneficiary_payable` / Cr `platform_cash` for BOTH payers (payer mandatory, unsupported payers fail-closed); funding debit stays committed (implicit restore via future earnings); rep-payer refunds mirror the original funding; ONE shared representative-scoped lease for all rep-balance-decreasing operations (acquired last/standalone, never re-entrant); crash-recovery committed-key probe BEFORE the funding gate; P7.4 payment policy unchanged. | [docs/decisions/p74-owner-decisions.md](./p74-owner-decisions.md) |
| P74-D4 | 2026-11-16 | P7.4 | Shared Representative advisory lease (`sma_settle_ben_representative_<repId>`) extends to refund operations whose posting debits the Representative subledger: per-obligation lease first, shared rep lease second on the same durable session; reverse-order release; busy/unavailable = typed fail-closed refusal before any posting; NO new balance restriction; defensive reachability (engine produces only affiliate/marketer kinds today). | [docs/decisions/p74-owner-decisions.md](./p74-owner-decisions.md) |
| P8-D1 | 2026-11-17 | P8 | Dokan is OPTIONAL, not a mandatory dependency. All Dokan integrations must be guarded; missing Dokan must not cause fatal errors or disrupt independent plugin functionality. | [docs/decisions/p8-scope-proposal.md](./p8-scope-proposal.md) |
| P8-D2 | 2026-11-17 | P8 | A Client is an authenticated WooCommerce customer. Access restricted to orders owned by that customer. No anonymous access; no access based solely on possession of an order link. | [docs/decisions/p8-scope-proposal.md](./p8-scope-proposal.md) |
| P8-D3 | 2026-11-17 | P8 | Vendor/Representative financial visibility is READ-ONLY: own commissions/statuses, own payable+paid amounts, own settlement+payment history. No other users'/vendors' financial data. No financial mutations or operations through portal views. **Annotated 2026-11-19:** the VENDOR-facing half of this decision is annotated, not deleted: Vendors do not use the Synergy portal (P8-D7), so its audience requires owner clarification before 8.3; the Representative/Marketer read-only requirement and all prohibitions stand. | [docs/decisions/p8-scope-proposal.md](./p8-scope-proposal.md) |
| P8-D4 | 2026-11-17 | P8 | WooCommerce My Account is the unified portal entry point for Clients, Vendors, Representatives; sections determined by identity/role/capabilities. React where compatible with existing architecture. Ordinary users must not need wp-admin; no separate user-facing administration panel. **VENDOR PORTION SUPERSEDED 2026-11-19 by P8-D7:** the Synergy My Account portal serves Representatives and Marketers only; Clients remain an approved My Account audience (P8-D2); Vendors use the multivendor provider's dashboard; the System Administrator uses `wp-admin`. The client entry, identity-aware sections, React, no-wp-admin-for-ordinary-users and no-separate-admin-panel clauses stand. **P8-D10 (2026-11-20)** confirms the single-vendor Principal cardinality and does not change the client entry or the Representative/Marketer portal entry. | [docs/decisions/p8-scope-proposal.md](./p8-scope-proposal.md) |
| P8-D5 | 2026-11-17 | P8 | Legacy interface coexistence: new plugin pages/endpoints/menu entries added WITHIN My Account; legacy pages/templates/routes preserved. No removal/replacement until behavioral parity is demonstrated and separately owner-approved. P7.5 settlement-lifecycle admin UI stays OUTSIDE Phase 8 (separate decision). **Reaffirmed 2026-11-20 by P8-D10** (and by P8-D7/P8-D9): the legacy Representative dashboard, routes, templates and handlers remain available until parity is demonstrated and retirement is separately approved; the Phase 8.2 MVP is additive and removes nothing. | [docs/decisions/p8-scope-proposal.md](./p8-scope-proposal.md) |
| P8-D6 | 2026-11-17 | P8 | Phase 8 may DISPLAY existing notifications relevant to the authenticated user (subject to authorization). New notification generation/management/configuration and broader notification-system development are DEFERRED to Phase 9. | [docs/decisions/p8-scope-proposal.md](./p8-scope-proposal.md) |
| P8-D7 | 2026-11-19 | P8 | **Clarified business model & portal audience.** Single-vendor mode: the System Administrator is the sole Principal *(**refined 2026-11-19 by P8-D9**: the System Administrator is the initially authorized **administrator of** a standalone Principal, not the Principal itself — every other clause of P8-D7 stands)*; Representatives work under that Principal and may have their own Marketers; the administrator works in `wp-admin` and gets no Synergy portal. Multivendor mode: each valid Vendor is an independent Principal with its own Representatives (who may have their own Marketers); Vendors use the multivendor provider's own dashboard and do NOT use the Synergy My Account portal; the System Administrator remains global administrator in `wp-admin`. The Synergy My Account portal is exclusively for Representatives and Marketers in both modes, and must not become a Vendor or Administrator portal. Identity is distinct from capabilities: `synergyAgent` is never proof of Vendor, Representative or Marketer identity; all authorization is server-side. The legacy Representative dashboard/routes/templates remain intact (P8-D5 reaffirmed); a new portal is developed alongside, and migration/replacement requires demonstrated parity + separate owner approval. **Extended 2026-11-21 by BIZ-D001/BIZ-D003/BIZ-D004:** a Representative may serve **multiple Principals** (each relationship independent; P8-D10 cardinality unchanged); a Marketer remains attached to the Representative, not directly to a Principal; nested Marketer parentage is excluded from the MVP. | [docs/decisions/p82-scope-correction.md](./p82-scope-correction.md) |
| P8-D8 | 2026-11-19 | P8 | **Provider-adapter architecture.** Multivendor integration must go through a provider-neutral adapter boundary that separates core identity/access, Principal & ownership resolution, provider detection, provider-specific Vendor identity validation, and provider-specific integration logic. The core must not depend on any provider's classes/functions/tables outside its adapter. **Dokan is the ONLY initially authorized provider**; it is optional, and single-vendor mode must work when it is absent/inactive/partial. Provider detection is never proof of a valid Vendor. Missing/partial provider APIs and invalid/deleted Vendor identities must fail safely (no fatal, fail closed). Future providers (WCFM, WC Vendors, MultiVendorX, YITH, MarketKing, Webkul) are possibilities only, NOT authorized. Documentation/architecture planning only — no adapter implementation authorized. | [docs/decisions/p82-scope-correction.md](./p82-scope-correction.md) |
| P8-D9 | 2026-11-19 | P8 | **Standalone Principal entity and delegated administration.** The Principal (business-ownership identity) must be a **separate entity from the WordPress System Administrator account**. Single-vendor mode: a standalone Principal represents the business owner/seller; the WordPress System Administrator is **initially authorized to administer** it; administration may be delegated to another authorized person. Delegating administration does **not** transfer ownership; revoking it does **not** affect the Principal's ownership, commercial relationships, agreements, commissions or financial history; changing the WordPress administrator must **not** automatically change the Principal identity or its ownership. The Principal is a business identity — not a WordPress role or capability. In multivendor mode each valid Vendor is an independent Principal whose administration stays inside the provider dashboard (single-vendor delegation is not assumed to apply); no Vendor dashboard or Synergy Vendor Portal is introduced. Ownership, administration and delegation are three separate concepts; administration is Principal-scoped, operation-scoped, revocable and attributable, and "WordPress administrator" does not imply unrestricted Principal access. **Documentation/architecture direction only — no entity, grant, delegation, capability, schema or migration is implemented or authorized.** | [docs/decisions/p8-d9-principal-entity-delegation.md](./p8-d9-principal-entity-delegation.md) |
| P8-D10 | 2026-11-20 | P8 | **Single-vendor Principal cardinality (MVP constraint).** In single-vendor mode exactly **one active Principal exists per site** for the MVP. The architecture must **not** be inherently limited to one Principal: a future path to multiple independent Principals must remain open, without introducing multi-Principal operational complexity into the MVP (no switcher, no aggregation, no multi-Principal administration UI). Cardinality is enforced as an MVP policy at the Principal lifecycle boundary, never as a hard-coded singleton in identifiers, resolver signatures or query shapes; every Principal-scoped operation uses an explicit Principal reference. This decision does **not** change the P8-D9 separation between Principal ownership and WordPress administration, and it does not change the System Administrator's administrative role. In multivendor mode each valid Vendor is an independent Principal, subject to the approved provider-adapter and Vendor-validation rules (P8-D8). **Documentation/architecture direction only — no Principal entity, cardinality enforcement, schema or migration is implemented or authorized.** **Extended 2026-11-21 by BIZ-D001:** a Representative may participate under multiple Principals when more than one exists; this does not change the single-vendor one-active-Principal-per-site MVP constraint and does not authorize multi-Principal UX. **Mode transition resolved 2026-11-22 by BIZ-D020:** the single-vendor Principal remains active after multivendor activation and may continue business; Vendor Principals are independent and history is not transferred. PC-Q4/OPEN-13 are annotated as resolved, not deleted. | [docs/decisions/p8-d10-principal-cardinality.md](./p8-d10-principal-cardinality.md) |

## Phase 8.2 Principal decisions — `P-01…P-08` (recorded 2026-11-28)

These owner-approved decisions close the Phase 8.2 Principal persistence,
cardinality, authorization, selection and legacy-mapping blockers. They
implement the P8-D9/P8-D10 direction and **supersede nothing**. They resolve
OPEN-09, PC-D1, DP-1 and DP-6, and only the Phase 8.2 portions of
OPEN-10/OPEN-11/OPEN-12/OPEN-22. A general delegation or organization system
remains **NOT authorized**. Detailed record:
[docs/decisions/p82-principal-decisions.md](./p82-principal-decisions.md).

| ID | Date | Summary | Resolves |
|---|---|---|---|
| P-01 | 2026-11-28 | Durable Core-owned Principal identity in its own table; never a WP user/role/capability/option/post type. Wire keys preserved: `single_vendor:site:<blog_id>`, `provider:<provider>:<provider_vendor_id>`; provider vendor id never serialized. | OPEN-09 (persistence), DP-1 |
| P-02 | 2026-11-28 | Exactly one active P0 per site; creation only through a controlled installation/migration pass; zero/multiple active P0 fail closed; P0 survives multivendor activation (BIZ-D020). | OPEN-09 (creation), PC-D1, AC-2, AC-5 |
| P-03 | 2026-11-28 | Vendor Principals are independent; created idempotently only after adapter validation; Dokan optional/isolated; invalid/deleted/partial/unavailable identity fails closed and is never silently re-bound. | OPEN-12 (Vendor context), OPEN-22 (behaviour), DP-7 (no Synergy Vendor delegation) |
| P-04 | 2026-11-28 | Administrator–Principal authorization is explicit and audited, never automatic; multiple Administrators may share one Principal; one Administrator may manage several only through explicit grants; `manage_options` is a transport gate only. | OPEN-10 (authorization), OPEN-12 (authorization) |
| P-05 | 2026-11-28 | Principal Context Switcher shows only authorized Principals; the selected context rides `X-SMA-Principal` and is revalidated server-side on every protected operation; stale/forged/revoked context is denied; no cross-Principal leakage. | OPEN-12 (selection/enforcement) |
| P-06 | 2026-11-28 | Deterministic, idempotent legacy mapping recorded as separate evidence; ambiguous records reported, never guessed; historical records are never rewritten. | OPEN-11, DP-6 |
| P-07 | 2026-11-28 | Delegation is limited to Phase 8.2 needs (explicit association/claim/selection); no general delegation, organization/tenant hierarchy, emergency access or onward re-delegation. | OPEN-10/OPEN-12 (scope limit) |
| P-08 | 2026-11-28 | `claim` bootstraps the first association for an active unassociated Principal; never automatic, Administrator-only, refused once associated, audited; subsequent grants require an already-authorized actor. | OPEN-10 (bootstrap) |

## Phase 8.3 implementation record — read-only financial visibility (2026-11-30)

**Status:** implemented and verified; **READY FOR OWNER ACCEPTANCE** (no
acceptance is claimed). Authority: P8-D3 and the Product Owner authorization
to execute Phase 8.3. Phase 8.2 is the unchanged baseline (33 PASS / 0 FAIL /
0 BLOCKED / 1 NOT EXECUTED, AC-16); nothing in 8.2 was reopened or repeated.

| ID | Date | Summary |
|---|---|---|
| P83-1 | 2026-11-30 | Audience is Representative/Marketer only (P8-D7); the vendor-facing half of P8-D3 is void. Own commissions/statuses, own payable+paid and own settlement/payment history are exposed read-only. |
| P83-2 | 2026-11-30 | **T3 resolved** by read-only projection over existing P6/P7 records: payable = POSTED `beneficiary_payable` journal lines via `SettlementService::beneficiaryBalanceMinor()`; paid = `confirmed_success` + `reconciled_closed` payments; history = recorded batch/payment/commission allow-lists. No new financial contract, status vocabulary or balance algorithm. Detailed record: [docs/decisions/p83-t3-ledger-mapping.md](./p83-t3-ledger-mapping.md). |
| P83-3 | 2026-11-30 | One new READABLE route `GET /portal/financials` in the existing `sma-commercial/v1` namespace (portal route inventory 5 → 6). No mutation route; no admin-wide branch; beneficiary id never request-derived. |
| P83-4 | 2026-11-30 | Fail-closed statuses: `cross_principal_financials` (cross-Principal span withholds every aggregate because the durable balance has no vendor dimension), `durable_unavailable`, and `unavailable` (`currency_unavailable`, `amount_unreadable`, `no_identity`). Own history stays visible where amounts are withheld. |
| P83-5 | 2026-11-30 | Principal scoping: commissions resolve through `attribution.vendor` (fallback `payerVendor`); a batch is visible only when every recorded member is the caller under the selected Principal. Role allow-lists: Representative → `representative`/`affiliate`; Marketer → `marketer`. |

Full evidence and the exact battery:
[docs/decisions/p83-implementation-report.md](./p83-implementation-report.md).

## Phase 8.4 implementation record — client own-orders surface (2026-12-01)

**Status:** implemented and verified; **READY FOR OWNER ACCEPTANCE** (no
acceptance is claimed). Authority: P8-D2 and the Product Owner authorization
to execute Phase 8.4. Phases 8.2/8.3 are unchanged baselines; nothing in
either was reopened, reclassified or repeated.

| ID | Date | Summary |
|---|---|---|
| P84-1 | 2026-12-01 | The client surface is an **independent** My Account endpoint (`synergy-client`) and one route, not an extension of `PortalIdentityResolver`. Plain customers therefore still resolve to `null` in the accepted Representative/Marketer portal, and its six-route inventory is unchanged. |
| P84-2 | 2026-12-01 | Client identity is data-driven: authenticated, non-Administrator (`manage_options`), non-vendor (`synergyAgent` or `seller` role), non-Representative and never a Marketer (any enrollment profile). No capability is an ownership proof. |
| P84-3 | 2026-12-01 | `GET /portal/client-orders` (READABLE only) returns the authenticated buyer's own orders. The buyer id comes from the session, never a request parameter; every order is re-checked through the accepted Phase 8.1 `client_order` ownership contract. Guest orders, other customers' orders and an unavailable order store are excluded, never guessed. |
| P84-4 | 2026-12-01 | Payload allow-list per order: `order_id`, `order_status`, `attribution_status`. No commission, amount, payment, settlement, vendor, party, contact, billing or shipping field exists on the client surface. |
| P84-5 | 2026-12-01 | **§7-T4 remains owner-unresolved and is NOT decided here.** `attribution_status` is the factual single distinct non-conflict lifecycle status (`attributed` / `voided` / `refund_observed`); no record or conflicting records produce `null`, rendered as an explicit "no attribution record" state. Conflict records are fact statements, not claims, and are excluded. No business label or precedence is invented. Record: [docs/decisions/p84-t4-client-attribution-status.md](./p84-t4-client-attribution-status.md). |

Full evidence and the exact battery:
[docs/decisions/p84-implementation-report.md](./p84-implementation-report.md).

## Phase 8.5 implementation record — existing notifications display (2026-12-01)

**Status:** implemented and verified; **READY FOR OWNER ACCEPTANCE** (no
acceptance is claimed). Authority: P8-D6 and the Product Owner authorization
to execute Phase 8.5. Phases 8.1–8.4 are unchanged baselines; nothing was
reopened, reclassified or repeated.

| ID | Date | Summary |
|---|---|---|
| P85-1 | 2026-12-01 | Existing notifications are displayed display-only through one new READABLE route `GET /portal/notifications` in the existing `sma-commercial/v1` namespace, served by its own controller. The accepted `PortalRestController` keeps exactly six routes; `notifications` is added additively to both role section arrays. |
| P85-2 | 2026-12-01 | **T5 factual finding:** no durable per-user notification source exists. The only capability is the Phase 4.7 `NotificationEngine`, whose ledger is content-free, recipient-less and in-process; durable persistence is BLOCKED and no delivery handler is registered. The projection therefore returns `read_only: true`, `status: unavailable`, a closed reason and `items: []`. No item, category, ownership rule, status or read semantic is invented. |
| P85-3 | 2026-12-01 | Authorization re-uses the accepted pipeline: authenticated transport → Representative/Marketer identity (`PortalIdentityResolver`) → server-side Principal (`PrincipalResolver`). Guest 401; Administrator/vendor/plain/non-active Marketer 403 `no_identity`; unresolved Principal fails closed. No request parameter, recipient hint or Principal value can widen or alter the projection. |
| P85-4 | 2026-12-01 | No new engine template/trigger/delivery, no storage, queue, worker or delivery, and no create/edit/delete/mark-read operation. The React section supports loading/denied/error+retry/unavailable/empty, en/fa + RTL/LTR, and refuses unexpected non-empty payloads. **§7-T5 remains owner-unresolved**; the exact source/contract, categories, ownership, read semantics and privacy questions are isolated in [docs/decisions/p85-t5-notification-source.md](./p85-t5-notification-source.md). |

Full evidence and the exact battery:
[docs/decisions/p85-implementation-report.md](./p85-implementation-report.md).

## Business-model decisions — project-wide `BIZ-D###` (recorded 2026-11-21)

These owner-approved business decisions were supplied with the 2026-11-21
consolidation mission. **Approval dates were not stated in the supplied
register**; the records state that explicitly and are dated only as *recorded
2026-11-21*. They are **Accepted** as business decisions and **NOT
implemented**. Detailed records are grouped by domain; each ID is independently
citable.

| ID | Status | Domain | Summary | Detailed record |
|---|---|---|---|---|
| BIZ-D001 | Accepted | Representatives / Principal | A Representative **may work with multiple Principals**; each relationship is independent and Principal-scoped. Does not change P8-D10 single-vendor cardinality or authorize multi-Principal UX. Resolves U2 in principle; authorization details remain OPEN. | [biz-d001-d005](./biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D002 | Accepted | Marketers | A Marketer has **exactly one active Representative** in the MVP. | [biz-d001-d005](./biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D003 | Accepted | Marketers | Marketers are **direct children of Representatives**; **nested Marketer parentage is excluded from the MVP**. Resolves U3 for the MVP. | [biz-d001-d005](./biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D004 | Accepted | Marketers | A Marketer remains **organisationally and contractually associated with their Representative**, not directly with a Principal. | [biz-d001-d005](./biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D005 | Accepted | Representatives / Marketers | Ending a Representative–Principal relationship stops Marketer activity **only within that Principal's scope**; it does not terminate the Marketer–Representative relationship or the Representative's other Principal relationships. | [biz-d001-d005](./biz-d001-d005-principal-representative-marketer-model.md) |
| BIZ-D006 | Accepted | Marketers | Marketer transfer requires approval from the **Marketer, previous Representative and new Representative**. | [biz-d006-d009](./biz-d006-d009-marketer-transfer.md) |
| BIZ-D007 | Accepted | Marketers | **Administrator approval is NOT required** for a Marketer transfer. Supersedes the earlier proposal-level requirement. | [biz-d006-d009](./biz-d006-d009-marketer-transfer.md) |
| BIZ-D008 | Accepted | Marketers / financial | **Full financial settlement is NOT a prerequisite** for transfer; previous claims remain independent and preserved. Supersedes the earlier proposal-level requirement. | [biz-d006-d009](./biz-d006-d009-marketer-transfer.md) |
| BIZ-D009 | Accepted | Marketers / financial | The new Representative may see the Marketer's previous **performance summary and level**, but **not confidential financial details** from the previous relationship. | [biz-d006-d009](./biz-d006-d009-marketer-transfer.md) |
| BIZ-D010 | Accepted | Representatives | Representative demotion may be **Administrator-approved or automatic**, per the policy selected by the Administrator. Supersedes the earlier Administrator-only proposal. | [biz-d010-d015](./biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D011 | Accepted | Marketers | Marketer demotion is **automatic**; the Administrator may **suspend** the process or **grant a remediation period**. Supersedes the earlier manual-decision proposal. | [biz-d010-d015](./biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D012 | Accepted (scope clarified by BIZ-D022) | Marketers | Marketers have **no independent appeal right** against their performance/level calculation or automatic demotion. This does **not** remove the separate Representative-mediated **suspension appeal** recorded in BIZ-D022. Supersedes only the earlier general appeal proposal. | [biz-d010-d015](./biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D013 | Accepted | Marketers | Marketer **suspension does not terminate the Marketer agreement automatically**. | [biz-d010-d015](./biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D014 | Accepted (structure) | Representatives | Representative levels: **Basic, Senior, Elite**. Numerical criteria are OPEN. | [biz-d010-d015](./biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D015 | Accepted (structure) | Marketers | Marketer levels: **Basic, Silver, Gold, Elite**. Numerical criteria are OPEN. | [biz-d010-d015](./biz-d010-d015-performance-levels-demotion.md) |
| BIZ-D016 | Accepted | Product catalogue | **WooCommerce remains the source of truth** for product information, attributes and variations; Synergy must not replace or modify that data. Supersedes the earlier product-replacement proposal. | [biz-d016-d018](./biz-d016-d018-product-catalog.md) |
| BIZ-D017 | Accepted | Product catalogue | **Shared Product References are separate identity/matching records**, not replacements for WooCommerce products. Supersedes the earlier replacement reading. | [biz-d016-d018](./biz-d016-d018-product-catalog.md) |
| BIZ-D018 | Accepted | Product catalogue | **Product Reference approval does not require separate Administrator approval for every Offer.** Supersedes the earlier per-Offer approval proposal. | [biz-d016-d018](./biz-d016-d018-product-catalog.md) |
| BIZ-D019 | Accepted | Financial / historical integrity | Historical orders, attribution, commissions, settlements, ownership and financial claims **must not be rewritten** by transfers, termination, suspension, catalogue changes or Principal/delegation changes. | [biz-d019](./biz-d019-historical-integrity.md) |
| BIZ-D020 | Accepted | Principal / provider | **P0 (the single-vendor Principal) remains active after multivendor activation** and may continue business. Vendor Principals are independent; no P0↔Vendor conversion; history preserved. Dokan disable/re-enable and Vendor deactivate/reactivate preserve Principals/Offers/history and require revalidation before access is restored. Resolves OPEN-13. | [biz-d020-d027](./biz-d020-d027-business-operations.md) |
| BIZ-D021 | Accepted | Marketers / customer privacy | Online Marketers see only own attributed orders and approved limited fields; **never customer contact details, address or phone**. Offline Marketers see contact data only for attributed/assigned customers. Customer ownership stays with the Principal; assignment and attribution are separate; revocation is immediate and auditable. | [biz-d020-d027](./biz-d020-d027-business-operations.md) |
| BIZ-D022 | Accepted | Marketers / contracts | Marketer contracts are Marketer–Representative; formation requires their agreement (no Admin approval); changes require both parties and preserve versions. Transfer has an explicit effective date, new contract/rate acceptance, level retention and independent evaluation. Exit and Representative-initiated termination are distinct; suspension is separate, appealable to the Representative, with Admin only for serious unresolved disputes. | [biz-d020-d027](./biz-d020-d027-business-operations.md) |
| BIZ-D023 | Accepted | Representatives / levels | Representative probation (Admin-defined duration/criteria; Admin-approved entry to Basic), promotion criteria/mandatory conditions/final Admin approval, warning/objection/remediation/requalification, global performance with confidential Principal-specific inputs, and no silent commission change on level change. | [biz-d020-d027](./biz-d020-d027-business-operations.md) |
| BIZ-D024 | Accepted | Marketers / levels | Marketer promotion criteria/mandatory conditions/final Admin approval, continuous criteria visibility, automatic demotion with Admin suspend/remediation, Representative suspension authority with no mandatory maximum and early lift, and no silent commission change on level change. | [biz-d020-d027](./biz-d020-d027-business-operations.md) |
| BIZ-D025 | Accepted (task workflow OPEN) | Activity / goals | Activity outcomes are recordable; Marketers edit until Representative review, then corrections preserve history. Multiple concurrent daily/weekly/monthly goals of approved types; Marketers see progress but cannot edit goals; changes preserve old/new/time/reason. Assessments are managerial, not automatic commission/termination. **Task workflow remains OPEN-08.** | [biz-d020-d027](./biz-d020-d027-business-operations.md) |
| BIZ-D026 | Accepted (oversight OPEN) | Bonuses | Representative sets/pays own Marketer bonuses; Principal sets/pays within its collaboration; Administrator sets/pays Representative bonuses, not Marketer bonuses. Cash/non-cash, evidence, eligibility, status and audit history recorded; fulfilled bonuses cannot be unilaterally cancelled/reduced. Admin oversight/payment-stop details remain OPEN-06. | [biz-d020-d027](./biz-d020-d027-business-operations.md) |
| BIZ-D027 | Accepted (schema/severity OPEN) | Product catalogue | New Product References require Admin approval; rejected References cannot publish dependent Offers; resubmission preserves history; duplicate detection covers approved and pending References; no automatic merge and only Admin approves merge; merge/archive preserve identity and financial history. Schema OPEN-18, severity OPEN-17, matching details OPEN-24. | [biz-d020-d027](./biz-d020-d027-business-operations.md) |

**Domain specifications:** [Representatives](../domain/representatives.md),
[Marketers](../domain/marketers.md),
[Customer management](../domain/customer-management.md),
[Attribution & commissions](../domain/attribution-and-commissions.md),
[Goals & bonuses](../domain/bonuses-and-goals.md),
[Product catalogue](../domain/product-catalog.md),
[Portal & authorization](../domain/portal-and-authorization.md).

## Open decisions register

All unresolved matters are tracked in
[docs/decisions/open-decisions.md](./open-decisions.md). **No entry
there is an approved decision.** The register records, among others: level
criteria/weights (OPEN-01/02/03), inactivity thresholds (OPEN-04),
Representative–Principal termination/settlement (OPEN-05), bonus
oversight/payment-stop and non-cash delivery (OPEN-06/07), the
Representative-to-Marketer task workflow (OPEN-08), `synergyAgent` disposition
(OPEN-14), `C82-DEF-1` remediation (OPEN-15), legacy dashboard
coexistence/replacement (OPEN-16), Product Reference severity/schema/matching
(OPEN-17/18/24) and Phase 8.2 scope/acceptance (OPEN-19). **OPEN-13 (mode
transition) was resolved by BIZ-D020 on 2026-11-22** and is retained in the
register as RESOLVED for history. **On 2026-11-28 the Phase 8.2 Principal
decisions (P-01…P-08) resolved OPEN-09, OPEN-11, OPEN-12, OPEN-22, PC-D1, DP-1
and DP-6, and the Phase 8.2 portion of OPEN-10; the general delegation model
(OPEN-10 remainder) remains OPEN and unapproved.** New procedural details remain
OPEN-21 (Marketer exit/termination) and OPEN-23 (activity-field vocabulary).

## Standing approved contracts referenced by owner instruction

These contracts are binding per owner instructions but **no dedicated
detailed record was located in the repository**; they are recorded here as
contracts preserved by all phases and carried into
[docs/decisions/p75-scope-acceptance.md](./p75-scope-acceptance.md).
(Flagged as a historical recovery item.)

| ID | Phase | Contract |
|---|---|---|
| P7-D05.3 | P7 | Settlement eligibility rules (all-or-nothing shortfall policy: a settlement batch with a shortfall is not partially settled). |

Other standing P7 contracts carried from owner instructions (payer-aware
refund accounting; representative sufficient-funding gate with prohibition
of negative rep balances; mixed-payer batch refusal; stable idempotency-key
reuse; approved payment lifecycle) are encoded in P74-D1..D4 above and in
the P7.2/P7.3 suite behavior pinned by
`tests/unit/run-core-financial-p72.php` and `run-core-financial-p73.php`.

## Explicitly NOT approved / unresolved

Per [docs/decisions/p74-owner-decisions.md](./p74-owner-decisions.md)
("Explicitly NOT approved at this stage" — read together with P74-D3, which
supersedes the payout-posting part of that section on 2026-11-15):

- The **callback signature scheme** remains an implementation choice /
  unresolved owner decision.
- Any contract change identified during P7.5 hardening MUST be reported
  for owner authorization before implementation
  ([docs/decisions/p75-scope-acceptance.md](./p75-scope-acceptance.md)).

> **Reconciliation note (recorded 2026-11-16):** the decision record's
> "Explicitly NOT approved" section predates P74-D3 and lists the payout
> accounting mapping as unapproved; P74-D3(3) subsequently approved the
> confirmed-success payout posting shape for BOTH payers and marked the
> prior assumption SUPERSEDED. Read P74-D3 as the later, controlling
> approval for that mapping. The remainder of the "NOT approved" list
> (callback signature scheme) still stands.

> **Consolidated open register (recorded 2026-11-21):** the authoritative list
> of unresolved matters is
> [docs/decisions/open-decisions.md](./open-decisions.md). It
> consolidates the scattered open lists for navigation only; the original
> records remain authoritative for their provenance. The 2026-11-21 business
> decisions resolve the following previously open items: U2 / multi-Principal
> participation (BIZ-D001, in principle — authorization details still OPEN),
> U3 / nested Marketers (BIZ-D003, excluded from the MVP), Marketer-transfer
> Administrator approval (BIZ-D007), transfer settlement prerequisite
> (BIZ-D008), Marketer demotion mode (BIZ-D011), Representative demotion mode
> (BIZ-D010), Marketer appeal right (BIZ-D012), Product Reference vs
> WooCommerce (BIZ-D016/BIZ-D017) and per-Offer Administrator approval
> (BIZ-D018). **Everything else remains OPEN** and is listed in the register.

> **Correction register update (recorded 2026-11-22):** BIZ-D020…BIZ-D027
> additionally resolve the mode-transition question (**OPEN-13 / PC-Q4 → P0
> remains active**, BIZ-D020) and record the approved operational rules for
> Marketer access, contracts, exits/suspension, Representative/Marketer
> levels, activity/goals, bonuses and catalogue governance. BIZ-D012 is
> narrowed to level calculation/automatic demotion; the suspension appeal is
> BIZ-D022. New unresolved procedural details are **OPEN-21…OPEN-24**; OPEN-06
> and OPEN-17 remain open. See
> [docs/decisions/open-decisions.md](./open-decisions.md).

> **Principal register update (recorded 2026-11-28):** the owner-approved
> Phase 8.2 Principal decisions **P-01…P-08**
> ([docs/decisions/p82-principal-decisions.md](./p82-principal-decisions.md))
> resolve **OPEN-09, OPEN-11, OPEN-12, OPEN-22, PC-D1, DP-1 and DP-6**, and the
> Phase 8.2 portion of **OPEN-10**. The general delegation model (OPEN-10
> remainder), emergency access and onward re-delegation remain **OPEN and NOT
> approved**. See
> [docs/decisions/open-decisions.md](./open-decisions.md).

## Recorded defects (corrective items — not fixed)

| ID | Recorded | Defect | Status |
|---|---|---|---|
| C82-DEF-1 | 2026-11-19 | `CommercialGateway::permittedSellerRoles()` calls `synergy_get_option( 'representative_permitted_admin_roles', [] )` (`src/Commercial/Shared/CommercialGateway.php:498`) while the production signature is `synergy_get_option( $key, $group, $default = false )` (`src/functions.php:87`). In real WordPress the array is read as the option GROUP: `get_option( array(), [] )` returns `false` on the installed WP (older WPs may warn on PHP 7.4 or raise a `TypeError` on PHP 8), `permittedSellerRoles()` returns `[]`, and `vendorOwnsProduct()` returns `false` for every product. The unit stub `tests/unit/support/commercial-wp-stubs.php:322-331` implements a 2-argument signature and masks the mismatch. | **RECORDED — requires separate scope authorization; NOT fixed.** Full assessment: [docs/decisions/p82-scope-correction.md](./p82-scope-correction.md) §6 |

**Observed legacy inconsistency (recorded 2026-11-19, not fixed, not a
defect-ID decision):** `src/RepresentativeRestController.php` calls
`synergy_get_current_user_id()`, `synergya_admin_menu_capability()` and the
`synergy()` container accessor, none of which is defined anywhere in this
plugin (verified by full-source search excluding `vendor/` and
`node_modules/`). Those handlers therefore cannot execute successfully in a
clean install of this plugin alone. Recorded for a future corrective scope;
nothing was changed. Details:
[docs/decisions/p8-d9-principal-entity-delegation.md](./p8-d9-principal-entity-delegation.md)
§6.7.

## Proposals (never approvals)

- **P8 consolidated scope proposal (open, 2026-11-17):**
  [docs/decisions/p8-scope-proposal.md](./p8-scope-proposal.md)
  — Phase 8 "Vendor & Client Portals" consolidated scope incorporating the
  approved owner decisions P8-D1..D6 (above). Status: **PENDING OWNER
  FINAL APPROVAL — IMPLEMENTATION NOT AUTHORIZED**. Ten unresolved
  technical questions (T1–T10) recorded in the proposal §7 — none may be
  silently converted into decisions. The 8.2 milestone text is corrected by
  the next bullet.
- **P8.2 architecture/scope correction (open, 2026-11-19):**
  [docs/decisions/p82-scope-correction.md](./p82-scope-correction.md)
  — records P8-D7/P8-D8, the assessment of the delivered 8.2 Vendor Portal,
  and the proposed **corrected 8.2 — Unified My Account and
  Representative/Marketer Portal MVP** with acceptance criteria, reuse/
  replacement recommendations, provider contract and downstream impact.
  Status: **PROPOSAL ONLY — CORRECTED 8.2 IMPLEMENTATION NOT AUTHORIZED**.
  Open questions U1–U9 and owner decisions D1–D10 are recorded there; none
  may be silently converted into decisions.
- **Phase 8.2 final proposal (open, 2026-11-20):**
  [docs/decisions/p82-final-proposal.md](./p82-final-proposal.md)
  — the implementation-ready consolidated proposal for the owner's review
  (scope/users, MVP capabilities, authorization, API/UI, legacy coexistence,
  Dokan boundary, dependency classification, acceptance criteria, explicit
  exclusions). It **replaces the proposal portion** of the correction
  record (§7–§9) as the implementation reference; the correction record
  remains the authoritative provenance/assessment record. Status:
  **PROPOSAL ONLY — IMPLEMENTATION NOT AUTHORIZED — NOT STARTED**.
- **P8-D9 Principal-entity architecture record (decision recorded, model
  proposed, 2026-11-19):**
  [docs/decisions/p8-d9-principal-entity-delegation.md](./p8-d9-principal-entity-delegation.md)
  — records the owner-approved separation of business ownership from the
  WordPress administrator account, the ownership/administration/delegation
  separation, the conceptual Principal model, verified current-state
  findings, security properties, migration risks and open questions
  Q1–Q8 / owner decisions DP-1–DP-8. Status: **DIRECTION APPROVED — NOTHING
  IMPLEMENTED OR AUTHORIZED**.
- **P8-D10 Principal-cardinality record (decision recorded, design
  implications proposed, 2026-11-20):**
  [docs/decisions/p8-d10-principal-cardinality.md](./p8-d10-principal-cardinality.md)
  — records the owner-approved single-vendor cardinality (exactly one active
  Principal per site in the MVP), the future multi-Principal constraint, the
  verified current-state findings, integrity requirements, risks PC-R1…PC-R7
  and open questions PC-Q1…PC-Q6 / owner decisions PC-D1…PC-D3. Status:
  **DIRECTION APPROVED — NOTHING IMPLEMENTED OR AUTHORIZED**.
- P7.5 proposals (closed, recorded in the P7.5 execution record §6.3):
  label typos requiring fa_IR translation regeneration (msgfmt
  unavailable); settlement-lifecycle admin UI. Not implemented; owner
  prioritization. The settlement-UI question is explicitly OUT of Phase 8
  per P8-D5 (separate decision required).

## Phase 8.6 hardening & final QA record (2026-12-02)

- **P86-1 — Phase 8.6 executed; no new business decision.** The Product Owner
  authorized Phase 8.6 after accepting Phase 8.5. The mission re-verified the
  whole Phase 8 portal surface and changed no accepted business rule. Status:
  **READY FOR OWNER ACCEPTANCE — not owner-accepted; Phase 9 not started.**
  Record: [docs/decisions/p86-implementation-report.md](./p86-implementation-report.md).
- **P86-2 — Defect D1 (test harness only):** the Phase 2 `sma-admin/v1`
  harness now defines `ABSPATH` and loads `vendor/autoload.php` (matching
  production), so the Phase 8.2 `PrincipalAdminApi` route-registration test
  executes; `run-admin-app-rest.php` is **19/19** on both runtimes (was the
  sole pre-existing full-battery failure at 18/19). No production behaviour
  changed.
- **P86-3 — Defect D2 (localization):** added `access.offline` (en `Offline`,
  fa `آفلاین`) for the reachable Marketer `offline` access mode; catalogs
  remain **181/181**. Regression: Cypress `portal-screens.cy.jsx` (23/23) +
  5 static pins. Translation completeness only; no business behaviour changed.
- **P86-4 — Preserved obligations (not closed):** 8.2 AC-16, 8.2 A10/A11,
  missing live P7 durable journal, Dokan-present acceptance, Cypress E2E, 8.4
  live positive client order, 8.5 T5, and Phase 4.7 durable ledger remain
  open/deferred exactly as recorded. No environment limitation was reported as
  a pass.

## Phase 9 — documentation and engineering design record (2026-12-03)

- **P9-R1 — RECONCILED at product-scope level.** The earlier scope
  reconciliation (below) found no authorized scope. The Product Owner then
  supplied the approved Phase 9 product scope, most recently finalizing
  `PO-DEC-01…07` as **P9-PO-23…P9-PO-29** on 2026-12-03. **29 approved product
  decisions** (`P9-PO-01…P9-PO-29`) are recorded in
  [docs/phases/phase-09/DECISIONS.md](../phases/phase-09/DECISIONS.md) §3 and
  expressed as **188 normative requirements** in
  [docs/phases/phase-09/PRODUCT_SPECIFICATION.md](../phases/phase-09/PRODUCT_SPECIFICATION.md).
  Implementation remains **NOT STARTED and NOT AUTHORIZED**.
- **Documentation set complete:** PRODUCT_SPECIFICATION.md, ARCHITECTURE.md,
  ACCEPTANCE_CRITERIA.md (**199** planned criteria), DECISIONS.md,
  IMPLEMENTATION_READINESS.md and TRACEABILITY_MATRIX.md under
  [docs/phases/phase-09/](../phases/phase-09). All 188 normative requirements
  are traced to at least one criterion. The 2026-12-02 reconciliation corrected
  the earlier 174 count (the 7 omitted `P9-I18N-01…07`) and split PQ-04; the
  2026-12-03 finalization recorded `P9-PO-23…29` and closed all seven former
  questions; see
  [RECONCILIATION_REPORT.md](../phases/phase-09/RECONCILIATION_REPORT.md).
- **P9-TD-01…P9-TD-15 — technical decisions RESOLVED.** The four Group A
  sub-decisions are resolved by `P9-PO-24` (TD-03b), `P9-PO-25` (TD-03c),
  `P9-PO-28` (TD-08b) and `P9-PO-29` (TD-09b). The 17 Group B sub-decisions are
  resolved by engineering as `ER-01…ER-15`
  ([ARCHITECTURE.md](../phases/phase-09/ARCHITECTURE.md) §22.2). TD-04b (Email
  read-state UI) → ER-04b and TD-11b (audit protection level) → ER-11b, with
  residual risk documented. TD-07b (email provider selection) remains a deferred
  operational decision on the `wp_mail` baseline.
- **P9-PQ-01, -02, -03, -04a…04d — product questions RESOLVED** as `P9-PO-23…29`
  (Vendor In-App surface, Principal/Vendor human mapping, relationship-change
  behaviour, predefined categories + category access, Impact defaults,
  retention/expiry/archive/delete, per-category field allow-list). The former
  PQ-05 (audit protection level) and PQ-06 (Email read-state UI presentation)
  remain engineering decisions (`ER-11b`, `ER-04b`), not product questions. No
  consent requirement is approved or introduced.
- **Historical reconciliation (preserved, not deleted):** P9-D1…P9-D8 were
  answered at the product level by P9-PO-01…P9-PO-29; their remaining technical
  parts are resolved by the P9-TD/ER items above. The original
  scope-reconciliation record remains at
  [docs/decisions/p9-scope-reconciliation.md](./p9-scope-reconciliation.md).
- **Verdict:** **DESIGN-READY — IMPLEMENTATION NOT AUTHORIZED**; not
  owner-accepted. T5 and the Phase 4.7 durable-ledger obligation remain visible;
  environment/test prerequisites remain.
- **Deferred obligations unchanged:** 8.2 AC-16, 8.2 A10/A11, missing live P7
  durable journal, Dokan-present acceptance, Cypress E2E, 8.4 live positive
  client order, 8.5 T5, and Phase 4.7 durable ledger remain open/deferred.

## Phase 9 — Product Owner acceptance (2026-12-22)

- **Decision:** the Product Owner formally **accepted Phase 9 on 2026-12-22**
  and closed it. This is an owner acceptance decision, not a new business
  decision; no new decision ID is assigned. Dated record:
  [docs/phases/phase-09/ACCEPTANCE_RECORD.md](../phases/phase-09/ACCEPTANCE_RECORD.md).
- **Verified basis:** final full E2E regression 41 specs / 181 tests / 177
  passed / 0 failed / 4 pending (spec 16 Dokan absent, BLOCKED) / 0 skipped,
  exit 0; spec 28 9/9 in the full suite; settlement specs 39 and WooCommerce
  spec 40 passed; component suite 256/256; PHP unit suites 46/46; static
  checks 745 assertions; PHP lint 16 files; build successful; final evidence
  manifest 31/31 verified (report §21.10; matrix §10).
- **Qualifications preserved:** Dokan-absent BLOCKED (pending never counts as
  passing); WordPress auto-update maintenance window; verification fixture
  seed prerequisite; MyISAM/MySQL OOM risk.
- **Corrective work policy:** later defects are handled through a separate
  authorized corrective side phase; Phase 9 is not reopened for ordinary
  discoveries; critical security, data-integrity or financial-safety defects
  are escalated immediately.
- **Phase 10:** not started; scope not authorized. Initialization package under
  [docs/phases/phase-10/](../phases/phase-10/PHASE_TRANSITION_REPORT.md).
- **Preserved open items and recorded defects:** unchanged. In particular
  C82-DEF-1 and the legacy undefined helpers remain recorded, not fixed, and
  are candidates for the separate corrective side phase.

## Historical recovery queue

- Phase 1–6 per-phase owner-acceptance records: not located in the
  repository (see [ROADMAP.md](../ROADMAP.md) historical gaps).
- P7-D05.3 detailed record (see standing-contracts table above).
- Detailed write-ups of SEC-006..011, SEC-013..021 (partially),
  D6/D9/D10/D12/D13 are outside the repository; treated as UNVERIFIED
  in-repo (see [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md)).
