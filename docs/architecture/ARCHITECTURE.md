# Architecture — Synergy Multivendor Agents

> Canonical verified architecture record (established 2026-11-16). The
> detailed test-architecture layer status lives in
> [docs/testing/architecture.md](../testing/architecture.md); the suite
> inventory in [docs/testing/test-matrix.md](../testing/test-matrix.md).
> This document describes the production architecture and the important
> technical contracts that phases must preserve.

## Runtime shape

WordPress ≥ 5.2 + WooCommerce (required). A multivendor marketplace plugin
is **optional**: **Dokan is the only initially authorized provider**
(P8-D8) and may only be reached through a provider-adapter boundary. The
plugin must operate normally in single-vendor mode with no provider
installed, inactive, partially available or broken. No other provider is
supported or claimed. (PHP ≥ 7.4; developed and verified on PHP 7.4.33
**and** 8.2.27.) Composer PSR-4 autoload (`SMA\` → `src/`); a single plugin
bootstrap (`synergy-multivendor-agents.php`) instantiates `SMA\Plugin`,
which boots the Core kernel.

## Core kernel (Phase 4)

The kernel boots services in a pinned order (pinned by
`tests/unit/run-core-kernel.php`): 9 legacy services, then Phase 4.2
`core.identity` + `core.access` (dependency access→identity), Phase 4.3
`core.events`, Phase 4.4/4.5 contracts + `core.modules`, and
`core.financial` last (depends exactly on `core.access` + `core.events`;
singleton). Registered hook surface and boot order are regression-pinned —
intentional changes update the pins in the same change, never by weakening.

| Service | Contract highlights |
|---|---|
| `core.identity` / `core.access` | Identity state + capability decisions; invalid/degraded requests fail closed; consumers' observable WP_Error/HTTP contracts stay byte-identical (P4.2 suite). |
| `core.events` | Synchronous, bounded-depth (MAX_DEPTH 10) dispatcher; throwing-subscriber isolation; duplicate registration refused; value-free logging on the `core.events` channel. |
| Contracts + Module Manager | Validated manifests/metadata; registration-order-stable topological activation; transactional service registration with owner-exact rollback; `core.`-protected service claims; extension-point claims; disabled-module API/frontend access fails closed. |
| `core.financial` (FinancialEngine, `final`) | Claim-bound operation registration (Core `core.*` / full-module-id); **every Throwable is contained internally** — structured outcomes, never naked throws; in-process duplicate-operation protection (a committed idempotency key is consumed FOREVER; retries reference the original record — `STATUS_DUPLICATED`); append-only attempt ledger with injected clock; event publication exactly once per terminal state (`core.financial.operation.committed/failed/refused`); unauthorized calls produce structured `unauthenticated`/`forbidden` denials. NO database persistence is claimed at this layer — durable storage was documented BLOCKED at P4.6 and became durable in Phase 7.1. |
| `core.notifications` (NotificationEngine) | Engine-issued claim surfaces for templates/triggers/deliveries; dangling trigger→template references structurally impossible; lazy idempotent dispatcher subscription; unavailable-owner probes fail closed as owner-skips. |

## Business identity, Principals & portal audience (P8-D7 / P8-D8)

### Operating modes

| Mode | Principal (business seller) | Vendor management UI | Synergy My Account portal audience |
|---|---|---|---|
| **Single-vendor** (no supported multivendor system active) | A **standalone Principal** representing the site's business; the **System Administrator initially administers** it (P8-D9) | WordPress `wp-admin` | Representatives + Marketers |
| **Multivendor** (a supported provider is active and enabled) | **Each valid Vendor** is an independent Principal; the single-vendor Principal (**P0**) **remains active** and may continue business (BIZ-D020) | The **provider's own dashboard** (initially Dokan) | Representatives + Marketers |

Hierarchy: `Principal → (authorized administrators) → Representatives → their
Marketers`. A Representative may serve **multiple Principals** (BIZ-D001); each
relationship is independent and Principal-scoped. A Marketer is a **direct
child of a Representative** (BIZ-D003) and remains organisationally and
contractually associated with that Representative, not directly with a
Principal (BIZ-D004); the MVP allows exactly one active Representative per
Marketer (BIZ-D002). In multivendor mode the System Administrator remains the
**global** platform administrator and continues to use `wp-admin`; it is not
a portal identity and not a substitute for a Vendor Principal.

**Mode transition (BIZ-D020, 2026-11-22):** when a multivendor provider becomes
active, **P0 remains active** and may continue conducting business alongside
independent Vendor Principals. P0 is never converted into a Vendor Principal
and no P0 history is transferred. When the provider is disabled, the site
returns to single-vendor mode with P0 active and Vendor Principals/Offers/
history preserved; Vendor-scoped access is denied while the provider is
unavailable. Re-enabling the provider or reactivating a Vendor requires
identity revalidation before access is restored (no automatic re-binding).

The Synergy My Account portal is **exclusively** for Representatives and
Marketers in both modes. It must not become a Vendor Portal or a System
Administrator Portal. Clients remain a separate approved My Account audience
(P8-D2, milestone 8.4) — not part of the Synergy Rep/Marketer portal.

### Ownership, administration and delegation (P8-D9)

The Principal is a **business identity, not a WordPress account**. Three
concepts are modelled separately and must never collapse into one another:

| Concept | Answers | Belongs to | Must survive |
|---|---|---|---|
| **Ownership** | *Whose business relationship is this?* | The Principal record | Administrator changes, delegation grants/revocations, participant turnover |
| **Administration** | *May this account manage this Principal's operations?* | A **grant** naming (Principal, account, operations) | Grant changes only; never implied by role alone |
| **Delegation** | *May this account extend administration to another account?* | A policy plus explicit grants | Revocation; never transfers ownership |

Rules:

1. **Ownership is anchored on the Principal**, never on
   `get_current_user_id()`, on `manage_options`, on `synergyAgent`, or on
   "whoever is site administrator right now".
2. **Administration is Principal-scoped and operation-scoped**, revocable,
   and attributable to the actual acting account. Holding the WordPress
   `administrator` role does **not** by itself grant unrestricted
   Principal-level access (P8-D9).
3. **Delegation cannot transfer ownership, widen the delegator's scope, or
   permit self-elevation**, and revoked delegation must stop authorizing new
   requests immediately.
4. **Multivendor Vendor administration stays inside the provider dashboard**;
   the single-vendor delegation mechanism is **not** assumed to apply to
   Vendor Principals, and no Vendor portal is introduced.

The full concept model, security properties, audit candidates, migration
risks and open questions are recorded in
[docs/decisions/p8-d9-principal-entity-delegation.md](../decisions/p8-d9-principal-entity-delegation.md).
**Phase 8.2 (2026-11-28) implemented the scoped version:** a durable Principal
record, explicit Administrator associations, audited first-association `claim`,
revocation and server-validated context selection (P-01…P-08). A **general
delegation or organization system is still not implemented or authorized**;
DP-2…DP-5 remain open beyond the Phase 8.2 contract.

### Principal cardinality (P8-D10)

Cardinality is a separate dimension from identity, ownership and
administration:

- **Single-vendor MVP: exactly one active Principal exists per site**
  (owner-approved 2026-11-20). It is the standalone Principal of P8-D9,
  administered by the System Administrator — never the administrator's
  user id.
- **The architecture must not be inherently limited to one Principal.** A
  future path to multiple independent Principals stays open: Principal-scoped
  APIs take an explicit **Principal reference**, queries filter by it, and no
  global singleton is hard-coded into identifiers, resolver signatures or
  storage keys.
- **Cardinality is enforced at the Principal lifecycle boundary**, not in
  menus, UI or request validation. If the MVP observes zero or more than one
  active single-vendor Principal, it fails closed and records a diagnostic.
- **No cross-Principal operation is implicit in the MVP.** Phase 8.2 adds an
  **Administrator-facing** Principal Context Switcher that lists only authorized
  Principals and revalidates the selection server-side (P-05). There is no
  Representative-facing aggregation or cross-Principal navigation, and no
  multi-Principal administration UI beyond that switcher.
- **Multivendor mode is not subject to the one-Principal limit**: each
  validated Vendor is an independent Principal (P8-D7/P8-D8), and P0 remains
  active alongside them (BIZ-D020).
- **Implemented (2026-11-28):** a durable Core-owned Principal table; P0 created
  by a controlled installation/migration pass; `active_scope` + a unique index
  enforce one active P0; zero/multiple P0 fail closed. **Mode-transition
  semantics are decided** (PC-Q4 / PC-D2 resolved by BIZ-D020, 2026-11-22): P0
  remains active after multivendor activation and history is not transferred.
  Full records:
  [docs/decisions/p8-d10-principal-cardinality.md](../decisions/p8-d10-principal-cardinality.md),
  [docs/decisions/p82-principal-decisions.md](../decisions/p82-principal-decisions.md).

### Identity vs capabilities

Identity (WHO) is resolved from records and relationships; capabilities
(WHAT) only refine what an already-identified actor may do.

| Identity | Resolved from | Never inferred from |
|---|---|---|
| System Administrator / platform owner | WP administration capability + `wp-admin` context | portal capabilities |
| Principal | mode + provider adapter (multivendor) or the persisted standalone single-vendor Principal record (P8-D9; exactly one active in the MVP — P8-D10; P-01/P-02) | `synergyAgent`, the current WordPress administrator |
| Vendor | provider adapter's **Vendor identity validation** | plugin presence, role name, `synergyAgent` |
| Representative | representative profile/agreement records scoped to a Principal | `synergyAgent` (shared with administrators) |
| Marketer | marketer profile + hierarchy parent chain | any generic capability |

**Verified current state:** `synergyAgent` is granted to the plugin's
`representative` role **and** `administrator`
(`src/Core/Identity/Roles.php:180-182`), and
`synergy_is_user_seller()` is only that capability
(`src/functions.php:276-282`). It is therefore held by the two identities
that must **not** receive a Vendor portal. Dokan's `seller` role does not
carry it by default. A generic capability shared across business identities
is never an authorization boundary.

### Ownership resolution chain (implemented for Phase 8.2)

```
actor identity → Principal membership → (administrative grant) → resource ownership → decision
```

- **Principal resolver** — determines the operating mode and the Principal
  for the request; fail-closed when ambiguous. The single-vendor Principal is
  a **persisted standalone record**, **not** the current administrator's user
  id (P8-D9, P-01). It returns a Principal **reference** (not a global
  singleton) and asserts the one-active-Principal invariant for single-vendor
  mode (P8-D10, P-02); zero or multiple active Principals is a
  deny-and-diagnose state.
- **Administration resolver** — whether the acting account holds an explicit,
  in-scope, non-revoked grant for this Principal and operation. Not implied
  by `manage_options` alone.
- **Representative→Principal resolver** — which Principal a Representative
  belongs to (from existing agreement/enrollment records).
- **Marketer supervision resolver** — which Representative supervises a
  Marketer (from the existing hierarchy parent chain).
- **Resource ownership** — extends the P4.2 `AccessManager` resolver
  registry (already `client_order` / `vendor_product`), registering new
  resource types fail-closed.

All decisions are enforced server-side on every request. Hidden menus and
non-rendered UI are presentation only.

### Provider-adapter boundary (P8-D8)

Separated layers — each may depend on the layer above it, never the reverse:

1. Core identity & access
2. Principal & ownership resolution
3. Multivendor provider detection
4. Provider-specific Vendor identity validation
5. Provider-specific integration/compatibility logic

Rules: detection ≠ validation; missing/partial provider APIs fail safely;
invalid/deleted Vendor identities fail closed with no `synergyAgent`
fallback; the core references no provider class, function, table or option
outside its adapter. Dokan is the only initially authorized adapter; WCFM,
WC Vendors, MultiVendorX, YITH, MarketKing and Webkul are future
possibilities only and are **not** supported. The Phase 8.2 adapter layer is
implemented (`ProviderAdapterInterface` / `DokanProviderAdapter`); the agreed
target contract and state matrix are recorded in
[docs/decisions/p82-scope-correction.md](../decisions/p82-scope-correction.md)
§4.

### Approved business-model decisions (BIZ-D001…BIZ-D027, recorded 2026-11-21 and 2026-11-22)

The 2026-11-21 consolidation records the owner-approved business model that
sits on top of the Principal/Provider architecture above. The 2026-11-22
correction decisions (BIZ-D020…BIZ-D027) complete the operational rules. These
decisions are **Accepted as business rules** and are **NOT implemented**; they
add no entity, schema, migration, endpoint or UI. The authoritative records are
in [docs/decisions/](../decisions), indexed by [DECISIONS.md](../decisions/DECISIONS.md).

| Area | Current approved rule | Decision | Domain specification |
|---|---|---|---|
| Representative–Principal | A Representative may serve **multiple Principals**; each relationship is independent and Principal-scoped. Does not change P8-D10 single-vendor cardinality or authorize multi-Principal UX. | BIZ-D001 | [representatives.md](../domain/representatives.md) |
| Marketer ownership | A Marketer has **exactly one active Representative** (MVP) and remains organisationally/contractually attached to that Representative, **not** directly to a Principal. | BIZ-D002, BIZ-D004 | [marketers.md](../domain/marketers.md) |
| Marketer hierarchy | Marketers are **direct children of Representatives**; nested Marketer parentage is **excluded from the MVP**. The hierarchy is not Principal-rooted. | BIZ-D003 | [marketers.md](../domain/marketers.md) |
| Principal-scope termination | Ending a Representative–Principal relationship stops Marketer activity **only within that Principal's scope**; it does not terminate the Marketer–Representative relationship or other Principal relationships. | BIZ-D005 | [representatives.md](../domain/representatives.md), [marketers.md](../domain/marketers.md) |
| Marketer transfer | Requires **Marketer + previous Representative + new Representative** approval; **no Administrator approval**; **no full-settlement prerequisite**; prior claims preserved; new Representative sees only a performance summary/level, not confidential financials. | BIZ-D006…BIZ-D009 | [marketers.md](../domain/marketers.md) |
| Performance/levels | Representative levels **Basic/Senior/Elite**; Marketer levels **Basic/Silver/Gold/Elite** (criteria OPEN). Representative demotion **Administrator-approved or automatic** per policy; Marketer demotion **automatic** with Administrator suspend/remediation; **no independent Marketer appeal against level calculation/automatic demotion** (suspension appeal is BIZ-D022); suspension does not terminate the agreement. | BIZ-D010…BIZ-D015 | [representatives.md](../domain/representatives.md), [marketers.md](../domain/marketers.md) |
| Catalogue | **WooCommerce owns product data**; Shared Product References are **separate identity/matching records**, not replacements; **no per-Offer Administrator approval**. | BIZ-D016…BIZ-D018 | [product-catalog.md](../domain/product-catalog.md) |
| Historical integrity | Transfers, termination, suspension, catalogue changes and delegation changes **must not rewrite** historical orders, attribution, commissions, settlements, ownership or financial claims. | BIZ-D019 | [attribution-and-commissions.md](../domain/attribution-and-commissions.md) |
| Mode transition | After multivendor activation the single-vendor Principal (**P0**) **remains active**; Vendor Principals are independent; no conversion or history transfer. Dokan disable/re-enable and Vendor deactivate/reactivate preserve records and require revalidation before access is restored. | BIZ-D020 | [portal-and-authorization.md](../domain/portal-and-authorization.md) |
| Marketer customer access | **Online:** own attributed orders/limited fields only; never contact/address/phone. **Offline:** contact data only for attributed/assigned customers. Customer ownership stays with the Principal; assignment ≠ attribution; revocation immediate and auditable. | BIZ-D021 | [customer-management.md](../domain/customer-management.md) |
| Marketer contracts & lifecycle | Contracts are Marketer–Representative (no Admin approval for formation); changes preserve versions; transfer has an explicit effective date, new-contract acceptance, level retention and independent evaluation; exit/termination are distinct; suspension is separate and appealable, with Admin only for serious unresolved disputes. | BIZ-D022 | [marketers.md](../domain/marketers.md) |
| Representative lifecycle | Probation (Admin-defined criteria; Admin-approved entry to Basic); promotion mandatory conditions with final Admin approval; warning/objection/remediation/requalification; global performance with confidential Principal-specific inputs; no silent commission change on level change. | BIZ-D023 | [representatives.md](../domain/representatives.md) |
| Marketer levels | Promotion criteria/mandatory conditions/final Admin approval; continuous criteria visibility; automatic demotion with Admin suspend/remediation; Representative suspension authority (no mandatory maximum, early lift); no silent commission change. | BIZ-D024 | [marketers.md](../domain/marketers.md) |
| Activity, goals & assessments | Activity outcomes recordable; Marketers edit until Representative review, then corrections preserve history. Multiple concurrent daily/weekly/monthly goals of approved types; Marketers see progress, cannot edit; changes preserve old/new/time/reason. Assessments are managerial, not automatic financial events. **Task workflow stays OPEN-08.** | BIZ-D025 | [bonuses-and-goals.md](../domain/bonuses-and-goals.md) |
| Bonuses | Representative/Principal/Administrator setter matrix; the setter pays/delivers; cash or non-cash; evidence, eligibility, status and audit recorded; fulfilled bonuses cannot be unilaterally cancelled/reduced. Admin oversight/payment-stop details remain OPEN-06. | BIZ-D026 | [bonuses-and-goals.md](../domain/bonuses-and-goals.md) |
| Catalogue governance | New References require Admin approval; rejected References block dependent Offer publication; resubmission preserves history; duplicate detection covers approved and pending; no automatic merge (Admin only); merge/archive preserve identity and financial history. Schema/severity/matching remain OPEN-17/18/24. | BIZ-D027 | [product-catalog.md](../domain/product-catalog.md) |

**Architectural consequence:** the Marketer supervision chain terminates at the
active Representative, not at the Principal. Principal-scoped resolution still
requires an explicit Principal reference (P8-D10), but a Marketer is reached
through the Representative (BIZ-D004). The target resolution chain is therefore
`actor → (Representative | Marketer→Representative) → Principal membership →
resource ownership → decision`, with no direct Marketer→Principal grant.

**Not authorized:** no Principal record, hierarchy change, level engine, goal/
bonus engine, catalogue entity, transfer workflow or portal change is
authorized by these decisions. Numeric criteria, formulas, thresholds,
inactivity rules, termination/settlement procedures, bonus oversight/payment-
stop and delivery, Principal persistence/delegation/mapping, `synergyAgent`
disposition, `C82-DEF-1` remediation, Marketer exit/termination procedure
(OPEN-21), Vendor revalidation mechanics (OPEN-22), activity-field vocabulary
(OPEN-23), Reference matching (OPEN-24) and the task workflow (OPEN-08) remain
**OPEN** ([open-decisions.md](../decisions/open-decisions.md)). The
mode-transition question is **no longer open**: it was resolved by BIZ-D020.

## Commercial layer (Phases 5–7)

Optional, fail-closed business modules registered through the Module
Manager, exposed over the `sma-commercial/v1` REST namespace:

- `Representatives` — enrollment/lifecycle/agreements, vendor seller-gate +
  party representative-role gate, one-commercial-category isolation.
  **Note (2026-11-19):** the legacy "vendor seller-gate" is a capability
  check (`synergyAgent`), and the vendor-of-record rule
  (`permittedSellerRoles()` / `vendorOwnsProduct()`) is affected by the
  recorded `C82-DEF-1` defect and by P8-D7 (Vendors are not portal users).
  It must not be used as Principal resolution; see
  [DECISIONS.md](../decisions/DECISIONS.md) and
  [docs/decisions/p82-scope-correction.md](../decisions/p82-scope-correction.md)
  §6.
- `Affiliates` — independent enrollment/lifecycle; explicit vendor
  authorization (never self-authorize); one active agreement per
  (vendor, party).
- `Marketers` — three-service module (enrollment/agreements/assignments);
  config-driven hierarchy (`sma_marketer_hierarchy`, depth 1..8) with
  cycle-free parent chains. **Business-model note (BIZ-D003):** the
  configurable depth is a **technical option**, not approval of nested
  Marketers; the approved MVP business model is **direct
  Representative→Marketer only**, with exactly one active Representative per
  Marketer (BIZ-D002) and the Marketer attached to the Representative, not
  directly to a Principal (BIZ-D004).
- `Attribution` (Phase 6) — attribution resolution (first-recorded-wins
  freeze, conflict collapse), commission calculation (`percent` on
  discounted line totals / `fixed` per aggregated row; NO invented
  rounding), additive marketer-chain walk, shared-pool Σ-shares==1
  reconciliation, payer funding matrix (vendor / representative for
  rep-sponsored / unresolved → `pending_funding`), WooCommerce order hooks
  (`completed`-status-only trigger, void/refund observation).
- `Settlement` (Phase 7.3/7.4) — allocation, approval, bounded idempotent
  payment dispatch (provider-abstracted), reconciliation; closed 12-status
  batch vocabulary with deterministic transition validation
  (`SettlementVocabulary`); append-only histories.

**Principal binding (recorded 2026-11-19, P8-D9):** existing commercial
records store the vendor as a **WordPress user id** (`sma_agree_vendor`,
`sma_attr_vendor`, `sma_attr_party`, commission `party`, and the record's
`post_author` — `src/Commercial/Shared/CommercialGateway.php:842-848`,
`:1074-1084`, `:1183`). Under P8-D9 that value is a **legacy
vendor-account reference**, not the Principal id. A standalone Principal
must not be derived from it, and the records must not be rewritten.
The financial journal is already reference-based (typed subledger +
`beneficiary_ref` string — `src/Core/Financial/Durable/FinancialJournalLine.php:52-55,66`),
so it can carry a Principal reference without changing ledger math.
Migration risks and open decisions: [docs/decisions/p8-d9-principal-entity-delegation.md](../decisions/p8-d9-principal-entity-delegation.md) §8, §10.

**Critical domain fact:** the attribution engine produces ONLY
`affiliate|marketer` beneficiary kinds today. Representative-beneficiary
obligation reachability (rep-funded registrations, rep-beneficiary
payouts, representative-debiting refunds) exists as DEFENSIVE surfaces and
is covered by dedicated suites.

## Financial engine & settlement (Phase 7)

- **P7.1 durable journal** — durable financial records/journal lines
  (canonical integer minor units; posted rollups Σcredit − Σdebit),
  durable idempotency (committed keys consumed forever), structured
  outcomes.
- **P7.2 refund accounting** — payer-aware refund reversals bounded by the
  remaining refundable share, exactly-once per allocation, cumulative
  refundable guard; absent-payer legacy default maps to vendor; mixed /
  both / unknown payers fail closed.
- **P7.3 settlement/allocation** — per-obligation allocation leases
  (`GET_LOCK(?, 0)` durable named locks, non-blocking), deterministic lock
  ordering, all-or-nothing shortfall policy (P7-D05.3), shared-pool
  freeze (`pool_pending`).
- **P7.4 approval/payment/reconciliation** — closed batch/payment
  lifecycles; `MAX_PAYMENT_ATTEMPTS = 3` (P74-D1) with inquiry-before-retry
  when a Provider Reference exists; pending/unknown never auto-retried;
  stable idempotency keys; `paid`/`cancelled` terminal (P74-D2); payment
  lease + beneficiary lease discipline; representative funding gate on
  rep-funded registrations (`rep_available_balance >= amount`, exact
  equality permitted, typed `ERR_INSUFFICIENT_REP_FUNDING`; P74-D3);
  committed-key crash-recovery probes BEFORE funding gates; payout posts
  Dr `beneficiary_payable` / Cr `platform_cash` for BOTH payers
  (payer mandatory, unsupported fail-closed; P74-D3(3)).
- **P74-D4 (2026-11-16)** — refund operations that debit the
  Representative subledger run under BOTH the per-obligation lease (first)
  and the shared representative lease (second), released in reverse order
  in separate `finally` blocks; busy/unavailable = typed fail-closed
  refusal before any posting; no new balance restriction
  (`src/Commercial/Attribution/RefundService.php`).

### Named-lock inventory (durable advisory locks)

| Lock | Used by | Discipline |
|---|---|---|
| per-obligation allocation lease | refunds/settlement per allocation | acquired FIRST in refund path |
| `sma_settle_ben_representative_<repId>` | rep-funded registration, rep DEBIT adjustment, rep-beneficiary payout, representative-debiting refunds (P74-D3(6), P74-D4) | SHARED; acquired LAST or standalone; never re-entrant; released reverse order |

## Admin & frontend surfaces

- `src/Management` — legacy management surface (product/withdraw/user
  APIs, representative AJAX gates hardened in Phase 1: REP-AUTH-1/2,
  REP-WD-1).
- `src/AdminApp` — admin REST surface (`sma-admin/v1`).
- `frontend-admin/` — React 18 admin app (MUI, Redux Toolkit, i18next
  fa/en, RTL, jalali dates), built by webpack (`npm run build`,
  production mode; RTL via rtlcss-webpack-plugin).
- Hardened admin-post/AJAX families (Phase 1.5) all enforce
  logged-in + capability + valid per-form nonce BEFORE any mutation, with
  ownership checks on caller-supplied ids.
- **Phase 8 status (2026-11-19):** a My Account endpoint
  (`vendor-portal`), a React portal host and a read-only `GET /me/products`
  route were delivered for Milestone 8.2 but **are NOT accepted**: the
  Vendor Portal direction conflicts with P8-D7. The corrected target is
  **Phase 8.2 — Unified My Account and Representative/Marketer Portal MVP**
  (proposal only, implementation **NOT AUTHORIZED**): identity-aware
  My Account sections for Representatives and Marketers, server-side
  Principal/ownership enforcement, provider-neutral multivendor boundary,
  and legacy Representative dashboard coexistence (P8-D5). Read-only own
  financial visibility remains milestone 8.3; the client portal remains 8.4;
  notification display remains 8.5. (8.3 was later executed on 2026-11-30,
  8.4 on 2026-12-01 and 8.5 on 2026-12-01; all three await owner
  acceptance; 8.6 hardening & final QA was executed on 2026-12-02 and is
  READY FOR OWNER ACCEPTANCE.) See
  [docs/decisions/p82-scope-correction.md](../decisions/p82-scope-correction.md).
- **Principal-entity dependency (2026-11-19, P8-D9):** business ownership is
  a standalone Principal entity, separate from the WordPress administrator
  account; administration is an explicit, revocable, Principal-scoped grant.
  This does **not** change the corrected-8.2 portal scope but it fixes the
  meaning of "Principal" used by every portal and commercial resolver. See
  [docs/decisions/p8-d9-principal-entity-delegation.md](../decisions/p8-d9-principal-entity-delegation.md).
- **Phase 8.2 Principal layer (2026-11-28, P-01…P-08): implemented.**
  `src/Core/Principal/` holds the durable Principal record, repository,
  schema installer, lifecycle service, explicit Administrator authorization
  service and legacy mapper. Five Core-owned tables back it
  (`sma_principals`, `sma_principal_admins`, `sma_principal_legacy_map`,
  `sma_principal_legacy_alias`, `sma_principal_audit`). The `sma-admin/v1`
  namespace adds the Principal admin routes, and `frontend-admin/` adds the
  authorized-only `PrincipalProvider` / `PrincipalSwitcher`, which sends
  `X-SMA-Principal` and is revalidated server-side on every protected
  operation. A **general delegation/organization system remains NOT
  authorized**. See
  [docs/decisions/p82-principal-decisions.md](../decisions/p82-principal-decisions.md)
  and
  [docs/decisions/p82-implementation-report.md](../decisions/p82-implementation-report.md).
- **Phase 8.3 read-only own financial visibility (2026-11-30, P8-D3):
  implemented, READY FOR OWNER ACCEPTANCE.** A sixth READABLE portal route,
  `GET /portal/financials`, lives in the existing `sma-commercial/v1`
  namespace behind the participant transport gate. `PortalFinancialService`
  projects only the caller's own records: own commissions and recorded
  statuses, the durable `beneficiary_payable` balance, confirmed-terminal
  paid amounts, and own settlement/payment history. Payable is read through
  the existing `SettlementService::beneficiaryBalanceMinor()` (the same
  rollup P7.3 uses) as exact signed minor units; paid sums only
  `confirmed_success`/`reconciled_closed` payment records. There is no
  second balance algorithm, no computed/estimated figure and no mutation
  path. Amounts are rendered as canonical decimal strings and grouped
  client-side without float conversion. The service fails closed with typed
  statuses — `cross_principal_financials` (the durable balance has no
  vendor dimension, so a cross-Principal span withholds all aggregated
  amounts but keeps own history), `durable_unavailable` (ledger/amount
  unreadable), and `unavailable` (`currency_unavailable`,
  `amount_unreadable`, `no_identity`). Role allow-lists are fixed by
  identity (Representative → `representative`/`affiliate`; Marketer →
  `marketer`); the beneficiary id always comes from the guarded identity,
  never from a request parameter. The mapping is recorded in
  [docs/decisions/p83-t3-ledger-mapping.md](../decisions/p83-t3-ledger-mapping.md)
  and the evidence in
  [docs/decisions/p83-implementation-report.md](../decisions/p83-implementation-report.md).
  **Environment note:** the live WAMP stack currently has no P7 durable
  journal schema installed, so its payable read fails closed with
  `durable_unavailable` (never a fabricated zero); provisioning the P7
  durable journal is an environment prerequisite, not a Phase 8.3 code
  change.
- **Phase 8.4 client own-orders surface (2026-12-01, P8-D2): implemented,
  READY FOR OWNER ACCEPTANCE.** Clients are served by an **independent**
  My Account endpoint (`synergy-client`) and its own single READABLE route,
  `GET /portal/client-orders`, in the existing `sma-commercial/v1`
  namespace. `ClientIdentityResolver` excludes Administrator, vendor/legacy
  seller, Representative and Marketer (any enrollment profile), so the
  accepted Representative/Marketer resolver and its six-route inventory stay
  untouched. `ClientOrderService` takes the buyer id from the session only,
  reads through the HPOS-safe `wc_get_orders` API, and re-checks every order
  through the accepted 8.1 `client_order` ownership contract; an unavailable
  order store, guest orders and foreign orders are excluded, never guessed.
  The payload is the three-field allow-list `order_id`, `order_status`,
  `attribution_status`; no commission/payment/vendor/contact data exists.
  `attribution_status` is the factual single distinct non-conflict
  lifecycle status or `null` (explicit "no attribution record"); §7-T4
  remains owner-unresolved and no label/precedence is invented. The existing
  "Become a Representative" CTA is embedded once and the legacy
  `woocommerce_after_my_account` duplicate is suppressed per request.
  Evidence:
  [docs/decisions/p84-implementation-report.md](../decisions/p84-implementation-report.md)
  and
  [docs/decisions/p84-t4-client-attribution-status.md](../decisions/p84-t4-client-attribution-status.md).
- **Phase 8.5 existing-notifications display (2026-12-01, P8-D6): implemented,
  READY FOR OWNER ACCEPTANCE.** The surface is display-only. One READABLE
  route, `GET /portal/notifications`, is registered by its own controller in
  the existing `sma-commercial/v1` namespace, so the accepted six-route
  inventory is untouched. `PortalNotificationService` reads the existing
  Phase 4.7 engine read-only and returns a typed `unavailable` projection
  (`read_only`, `status`, closed `reason`, `items: []`, `total`) because the
  engine ledger is content-free, recipient-less and in-process (durable
  persistence BLOCKED; no delivery handler registered). Authorization
  re-uses the accepted pipeline: transport auth → Representative/Marketer
  identity → server-side Principal; guest 401, non-audiences 403
  `no_identity`, unresolved Principal fails closed. No request-derived scope,
  no new engine registration, storage, delivery, queue, worker or mutation.
  The React section supports loading/denied/error+retry/unavailable/empty,
  en/fa and RTL/LTR, and refuses any unexpected non-empty payload. §7-T5
  remains owner-unresolved. Evidence:
  [docs/decisions/p85-implementation-report.md](../decisions/p85-implementation-report.md)
  and
  [docs/decisions/p85-t5-notification-source.md](../decisions/p85-t5-notification-source.md).
- **Phase 8.6 hardening & final QA (2026-12-02): verified, READY FOR OWNER
  ACCEPTANCE.** No business behaviour changed. The whole Phase 8 portal surface
  was re-verified on PHP 8.2.27 + 7.4.33 (38/38 unit runners, 2,158 assertions
  each; static 625/625 each), Cypress components 212/212, PHPUnit unit 18/18,
  and a live read-only probe (8 GET-only routes, guest 401, Administrator 403
  `no_identity`, HPOS enabled, Dokan inactive). Two in-scope defects were fixed:
  a Phase 2 test-harness parity defect (`ABSPATH` + Composer autoloader, now
  19/19) and a missing `access.offline` localization key (en/fa 181/181). The
  portal order reads use WooCommerce CRUD (`wc_get_orders`/`wc_get_order`), so
  they are HPOS-safe; no plugin-wide HPOS declaration exists (legacy code
  outside `src/Portal` was not audited — recorded as an observation). Evidence:
  [docs/decisions/p86-implementation-report.md](../decisions/p86-implementation-report.md).

## Test architecture summary

See [docs/testing/architecture.md](../testing/architecture.md) and
[docs/testing/test-matrix.md](../testing/test-matrix.md) for the full
layer inventory. Quick map:

- `tests/unit/` — framework-free PHP suites against the REAL production
  classes (38 runner scripts at the last battery, 2026-12-01; no
  WordPress/network/live-DB required).
- `tests/integration/` + `tests/integration-http/` — PHPUnit/black-box
  suites that SKIP cleanly until an isolated WP env exists (never
  fake-pass).
- `cypress/` — component + E2E specs (approved frontend standard;
  E2E env-gated via `SMA_E2E_BASE_URL`, self-skips and is reported
  NOT EXECUTED without it).
- `tests/security-phase1-static.php` — static security regression harness.

## Environment facts

- PHP CLIs: 8.2.27 (`php`) and 7.4.33
  (`D:\wamp64\bin\php\php7.4.33\php.exe`).
- Composer 2.8.6 with vendored PHPUnit 9.6.38 + WPCS.
- Node 24.11.0 / npm 11.17.0; Cypress 15.17.0 (component runs on the
  installed Electron; no browser-binary downloads authorized).
- Docker: not installed → no wp-env/containers.
- No isolated WordPress test environment exists; the live WAMP WordPress
  is off-limits to tests.
