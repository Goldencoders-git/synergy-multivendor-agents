# P8.2 — Architecture & Scope Correction — Unified My Account and Representative/Marketer Portal MVP

> **STATUS: OWNER-APPROVED BUSINESS MODEL + AGENT PROPOSAL — CORRECTED 8.2
> IMPLEMENTATION NOT AUTHORIZED**
>
> Recorded 2026-11-19 during the documentation/read-only correction mission.
> This record does two separate things and keeps them apart:
>
> 1. It records the **owner-approved business model and provider-adapter
>    architecture** (P8-D7 and P8-D8, owner instruction of 2026-11-19) and
>    the assessment of the delivered 8.2 implementation. These parts are
>    binding statements. It is **amended** by **P8-D9** (also 2026-11-19):
>    the Principal is a standalone business entity, separate from the
>    WordPress System Administrator account — see
>    [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md).
> 2. It proposes a **corrected Phase 8.2 scope** with acceptance criteria.
>    That proposal is **NOT approved** and authorizes nothing. Per
>    [GOVERNANCE.md](../governance/GOVERNANCE.md) §1–2 a milestone implementation
>    requires an explicit owner authorization.
>
> **2026-11-20:** the proposal portion (§7–§9) is consolidated, without
> changing its meaning, in
> [p82-final-proposal.md](p82-final-proposal.md), which is the
> implementation-ready reference for owner review. This record remains
> authoritative for provenance and for the assessment of the delivered 8.2.
> **P8-D10** (single-vendor Principal cardinality) is also recorded there and
> in [p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md).
>
> Milestone numbering and the pinned Phase 8 name ("Vendor & Client
> Portals", [ROADMAP.md](../ROADMAP.md)) are unchanged. Only the 8.2
> title/purpose is corrected, because the approved model removes the Vendor
> Portal objective.
>
> Related records: [DECISIONS.md](./DECISIONS.md) (index),
> [p8-scope-proposal.md](p8-scope-proposal.md) (Phase 8 consolidated scope),
> [ARCHITECTURE.md](../architecture/ARCHITECTURE.md),
> [PROJECT_STATUS.md](../PROJECT_STATUS.md),
> [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md).

## 1. Requirement provenance

| Class | Content in this document | Authority |
|---|---|---|
| Owner-approved decisions | §1 (P8-D7, P8-D8); previously approved P8-D1..D6 as annotated in [DECISIONS.md](./DECISIONS.md); **P8-D9** (standalone Principal entity, 2026-11-19) | Owner instruction 2026-11-19 (recorded as an owner statement) |
| Verified codebase facts | §3, §5, §6 — every claim file-cited from read-only inspection | Read-only source inspection, 2026-11-19 |
| Agent proposals | §4 (contract shape), §7 (corrected scope), §8 (acceptance criteria), §9 (reuse/replacement), §10 (downstream impact) | Proposal only |
| Unresolved | §7.5, §11 | Open questions; never silently converted into decisions |

## 2. Owner-approved business model (P8-D7, amended by P8-D9)

### 2.1 Single-vendor mode (no supported multivendor system active)

- A **standalone Principal** represents the business owner/seller
  (**P8-D9**, owner-approved 2026-11-19).
- The **System Administrator is initially authorized to administer** that
  Principal — it is **not** the Principal itself.
- Administrative responsibility may be delegated; delegation does not
  transfer ownership, and revoking it does not affect the Principal's
  ownership, agreements, commissions or financial history.
- **Representatives** work under this Principal.
- Representatives may have **their own Marketers**.
- The System Administrator performs administrative work in **WordPress
  `wp-admin`** and does **not** get a Synergy portal in WooCommerce My
  Account.

```
Principal (standalone business identity)
└── authorized administrators (initially the System Administrator)
    └── Representatives
        └── their Marketers
```

### 2.2 Multivendor mode (a supported multivendor system is active and enabled)

- **Each Vendor is an independent seller and business Principal.**
- Each Vendor may have its own Representatives and Marketers.
- A Representative belongs to a specific Principal/Vendor.
- A Representative may also have their own Marketers.
- Each Vendor manages its business through the **multivendor plugin's own
  dashboard** — not through the Synergy My Account portal.
- The System Administrator remains the **global platform administrator**
  and continues to use `wp-admin`.

```
Platform Owner / System Administrator (global, wp-admin)
├── Vendor A / Principal
│   └── Representatives
│       └── their Marketers
└── Vendor B / Principal
    └── Representatives
        └── their Marketers
```

### 2.3 Synergy My Account portal audience

The Synergy portal inside WooCommerce My Account is **exclusively** for:

- **Representatives**
- **Marketers**

This holds in **both** operating modes. Content and actions are selected
from the authenticated user's **identity, role, capabilities and ownership
relationships** — not from a single shared capability. The portal must not
become a Vendor Portal or a System Administrator Portal.

### 2.4 Explicit non-audiences

| Identity | Interface | Rule |
|---|---|---|
| System Administrator (platform owner) | WordPress `wp-admin` | Must not be routed to a Synergy My Account portal as an administrative surface; admin-wide data must not be reachable through portal routes. |
| Vendor (multivendor seller) | provider's own dashboard (e.g. Dokan seller dashboard) | Must not use the Synergy My Account portal as its vendor-management interface. |
| Client / customer | WooCommerce My Account (own orders, 8.4 scope) | Unchanged from P8-D2; not part of the Synergy Rep/Marketer portal. |

## 3. Identity versus capabilities

### 3.1 Verified capability facts (read-only, 2026-11-19)

| Fact | Evidence |
|---|---|
| `synergyAgent` is granted to exactly two role targets: the plugin's `representative` role and `administrator`. | `src/Core/Identity/Roles.php:180-182` (`role_targets()`), `:132-137` (`add_cap`) |
| `synergy_is_user_seller()` is only `user_can( $user_id, 'synergyAgent' )`. | `src/functions.php:276-282` |
| The legacy Representative dashboard gates its menu and sections with `current_user_can( 'synergyAgent' )`. | `src/RepresentativeDashboard.php:45,69` |
| Commercial agreement services treat "vendor" as `user_can( 'synergyAgent' )`. | `src/Commercial/Representatives/RepresentativeAgreementService.php:284-287` (and the affiliates/marketers equivalents) |
| The delivered 8.2 portal gate is `current_user_can( 'synergyAgent' )` in both menu and content callback. | `src/Portal/VendorPortal.php:89` and its content gate |
| `/me/products` callback gate is `userCan( $actorId, 'synergyAgent' )`. | `src/Commercial/Shared/CommercialRestController.php:340-352` |
| Live role data (read-only DB inspection): `representative` has 21 caps including `synergyAgent`; `administrator` has 240 including `synergyAgent`; Dokan's `seller` role has 66 caps and **does not** have `synergyAgent`; `customer` has none. Dokan was inactive with **0** seller-role users; 0 agreement records existed. | Live WAMP role/option inspection (values only, no writes) |

**Consequence:** in production `synergyAgent` is held by **Representatives
and Administrators**. It is never evidence of a Vendor. The delivered
`vendor-portal` therefore resolves to "Representative or Administrator",
which is precisely the two identities the approved model says must **not**
receive a Vendor portal.

### 3.2 Why a generic capability cannot be the identity boundary

`synergyAgent` is a **capability** (a permission bundle), not an identity:

1. It is shared by at least two business identities with different rights.
2. It can be granted to other roles by site configuration; the plugin's
   grant is additive and never removes caps (`Roles.php:130-137`).
3. It survives identity changes: deleting or deactivating a Vendor does not
   remove the cap from that user.
4. It is not provider-aware: it carries no Principal, no vendor-of-record,
   no supervision link.

Therefore every access decision in the corrected portal must be derived
from an explicit **identity + ownership** resolution, with capabilities used
only as an additional requirement where they genuinely apply.

### 3.3 Identity vocabulary (WHO) separated from capabilities (WHAT)

| Identity | Resolved from (proposed) | Capabilities are NOT the discriminator |
|---|---|---|
| System Administrator / platform owner | WordPress administration capability (`manage_options`) + `wp-admin` context | Not a portal identity |
| Principal | mode + provider adapter (multivendor) or the **standalone single-vendor Principal record** (P8-D9) | `synergyAgent`, the current WordPress administrator |
| Vendor | provider adapter's vendor-identity validation (not "plugin present") | Dokan `seller` role/`synergyAgent` are neither necessary nor sufficient |
| Representative | the plugin's representative profile/agreement records + the Principal that owns them | `synergyAgent` is shared with administrators |
| Marketer | the plugin's marketer profile + hierarchy parent chain | no dedicated WP role is guaranteed |

### 3.4 Ownership questions and the required answers

| Question | Required resolution (proposed responsibility) | Single-vendor | Multivendor |
|---|---|---|---|
| Who is the Principal of a Representative? | Representative→Principal resolver over the existing agreement/enrollment records (`sma_agree_vendor` / party records) | The standalone single-vendor Principal (administered by the System Administrator) | The Vendor recorded on the representative's active agreement(s) |
| Which Representative supervises a Marketer? | Marketer hierarchy resolver over the existing `sma_marketer_hierarchy` parent chain | Verified chain ending at a Representative of the Principal | Same, scoped to the Vendor Principal |
| Which Principal ultimately owns the business relationship? | Principal resolver, single source of truth per request | The standalone single-vendor Principal record | Validated Vendor → Principal |
| How is cross-Representative / cross-Marketer access refused? | Server-side actor/principal/resource check; never menu hiding | Any resource whose Principal ≠ actor's Principal → deny | Same, plus Vendor isolation |
| What if the relationship is ambiguous or missing? | Fail closed (deny), never "allow by capability" | deny | deny |

**Note on an unresolved hierarchy detail:** the approved model depicts
Marketers directly under Representatives, while the existing marketer
hierarchy option (`sma_marketer_hierarchy`, depth 1..8) also permits a
**Marketer** as a parent. The corrected 8.2 must not silently decide
whether nested marketers are in scope; see §7.5-U3.

### 3.5 Enforcement rule

All access decisions are made **server-side**. A hidden menu item, a
non-rendered React screen, or an absent link is a convenience, never an
authorization boundary. Any portal route must independently verify
identity, Principal membership and resource ownership on every request.

## 4. Provider-adapter architecture (P8-D8)

### 4.1 Separation of concerns (owner-approved)

```
Core identity & access            (SMA\Core\Identity, SMA\Core\Access)
        │
Principal & ownership resolution  (mode + actor → principal → resource)
        │
Multivendor provider detection    (is a supported provider active?)
        │
Provider-specific vendor identity (adapter: is this a valid Vendor?)
        │
Provider integration/compat       (adapter-only Dokan calls, etc.)
```

The Synergy core must not reference a specific provider's classes,
functions, tables or assumptions outside the adapter boundary.

### 4.2 Proposed provider-neutral contract (proposal, not implemented)

An adapter is a small object registered behind a registry. Illustrative
shape only — names are proposals:

| Responsibility | Proposed method (illustrative) | Semantics |
|---|---|---|
| Provider identity | `id(): string` | Stable adapter id (e.g. `dokan`). |
| Availability | `isAvailable(): bool` | Plugin present **and** loadable; no fatals when absent. |
| Activation | `isActive(): bool` | Store/marketplace mode enabled. |
| Mode detection | `isMultivendorMode(): bool` | Both available+active+operational. |
| Vendor validation | `isValidVendor( int $userId ): bool` | The user is a **valid, current** vendor of this provider (not merely a role holder). |
| Principal mapping | `principalFor( int $userId ): ?int` | Maps a vendor user to the Synergy Principal identity; `null` when invalid. |
| Resource ownership | `ownsResource( int $vendorId, string $type, int $resourceId ): bool` | Provider-specific ownership verification for products/orders where relevant. |
| Safe degradation | `capabilities(): array` | Which of the above are actually usable; missing APIs reported, not fatal. |

Contract rules:

1. **Detection ≠ validation.** "A plugin is active" never implies "a valid
   Vendor exists". Vendor identity must be validated per user.
2. **No fatal paths.** Missing function/class/table → typed "unavailable"
   result, not an exception escaping into boot or rendering.
3. **Fail closed.** Unknown provider state, partial APIs, or invalid/deleted
   Vendor identities deny rather than allow.
4. **Core independence.** Adapters may depend on the core; the core never
   depends on an adapter's internals.

### 4.3 Required state behavior

| State | Required behavior |
|---|---|
| No multivendor provider | Single-vendor mode: the single-vendor Principal (**P0**) is active; plugin works normally. |
| Provider active and operational | Multivendor mode: each valid Vendor is an independent Principal; provider dashboard owns vendor management. **P0 remains active and may continue business** (BIZ-D020); P0 history is not transferred. |
| Provider installed but inactive | Single-vendor mode; P0 active; no provider assumptions; no fatal. |
| Provider partially available (required APIs missing) | Treated as unavailable for vendor identity; fail closed; portal still boots; diagnostic recorded via the existing Core logging channel. |
| Invalid / deleted Vendor identity | Deny vendor-scoped access; never fall back to `synergyAgent`; no orphaned Principal; Vendor Principal and history preserved. |
| **Dokan disabled after multivendor operation** | Return to single-vendor mode; P0 remains active; Vendor Principals, Offers and history are preserved; Vendor-scoped access denied while unavailable; no deletion or conversion; no `synergyAgent` fallback (BIZ-D020). |
| **Dokan re-enabled** | Revalidate each Vendor's provider identity **before** restoring access; invalid/unverifiable identity is denied; no automatic re-binding (BIZ-D020). Exact mechanics: OPEN-22. |
| **Individual Vendor deactivated or removed** | Deny Vendor-scoped access; preserve the Vendor Principal, Offers, orders, commissions, settlements and ownership history; do not delete or convert into P0; reactivation requires revalidation (BIZ-D020). |

### 4.4 Current provider touchpoints (verified)

All current Dokan interaction is in `src/Plugin.php` (registration-form
hooks and guarded registration callbacks, e.g. `:121-124`, `:1170-1245`).
`src/Portal/*.php` invoke no `dokan_*` function. There is **no adapter
layer today**; guarding exists (P8-D1/CV-8.1) but the boundary does not.

### 4.5 Future providers (explicitly NOT authorized)

WCFM Marketplace, WC Vendors, MultiVendorX, YITH WooCommerce Multi Vendor,
MarketKing, Webkul WooCommerce Multi Vendor are **future possibilities
only**. No support claim may be made for them, and none may be implemented
without a new owner authorization.

## 5. Assessment of the delivered 8.2 implementation

### 5.1 What was delivered (verified inventory)

- `src/Portal/VendorPortal.php` — `vendor-portal` My Account endpoint,
  `synergyAgent`-gated menu item and content callback, React mount node.
- `src/Portal/VendorPortalAssets.php` — scoped asset enqueue, RTL mirror,
  `filemtime` cache buster, WooCommerce-absent fail-safe.
- `frontend-portal/` — React host + three read-only screens (overview,
  agreements, products) + i18n/RTL; built into `build/portal-app`.
- `GET /me/products` in `CommercialRestController` — read-only,
  `require_participant` + `synergyAgent`, author-scoped catalog fields.
- `tests/unit/run-p82-portal.php` (22 cases), static-harness assertions,
  two Cypress portal specs.
- Existing `/me/agreements` reused by the agreements screen.

### 5.2 Conceptually invalid assumptions

| # | Assumption in the delivered implementation | Why it is invalid under P8-D7 |
|---|---|---|
| 1 | A Vendor uses WooCommerce My Account ("Vendor Portal"). | Vendors use the provider's dashboard; the Synergy portal is Rep/Marketer only. |
| 2 | `synergyAgent` identifies a Vendor. | It is held by Representatives and Administrators; Dokan `seller` lacks it. |
| 3 | Vendor-of-record = product `post_author` + role in `representative_permitted_admin_roles`. | This is a single-vendor/admin-catalog rule; Dokan sellers are not in that role list, and the option call is defective (§6), so the rule evaluates empty/false. |
| 4 | Representatives have vendor-shaped product ownership. | Representatives do not own products; `/me/products` author-scoping returns nothing for them. |
| 5 | An administrator holding `synergyAgent` is a portal participant. | The System Administrator is not a portal identity and must not reach admin-wide data through portal routes. |
| 6 | A portal menu item gated by one capability is the access boundary. | Authorization must be server-side and identity/ownership-based. |

### 5.3 Reusable technical infrastructure (after redesign)

| Component | Reuse verdict | Condition |
|---|---|---|
| My Account endpoint registration pattern (`add_rewrite_endpoint` on `EP_ROOT\|EP_PAGES`, single flush per marker, query var) | **Reusable** | Rename endpoint to an identity-neutral slug; gate stays server-side. |
| Scoped asset enqueue + RTL mirror + `filemtime` versioning + WC-absent fail-safe | **Reusable** | Re-scope to the new endpoint/audience. |
| React host pattern (`frontend-portal`), webpack second compiler, i18n/RTL, RTK Query against `sma-commercial/v1` | **Reusable** | Screens and navigation must be rebuilt around Rep/Marketer data. |
| `require_participant` transport gate and the existing `/me/agreements` party-scoped branch | **Reusable** | Must exclude the administrator branch from portal exposure. |
| `AccessManager` resolver registry (`client_order`, `vendor_product`) | **Reusable** | Add Principal/Representative/Marketer resource types; keep fail-closed registration. |
| Commercial agreement/marketer services (party/actor scoping) | **Reusable** | Vendor gates must move behind adapter-resolved Principals. |
| 8.2 unit/Cypress harness scaffolding and static-harness patterns | **Reusable** | Fixtures must model production roles (§12). |

### 5.4 Components requiring redesign

| Component | Required change |
|---|---|
| Portal identity/menu model | Replace the single `synergyAgent` gate with an identity-aware navigation builder (Representative section, Marketer section), server-rendered allow-list per request. |
| Overview screen | Rep/Marketer business overview (Principal, supervision, agreements), not a vendor dashboard. |
| Agreements screen | Representative party-scoped agreements; Marketer agreements through the marketers module; never the admin-wide branch. |
| Products screen | **Not a Representative/Marketer surface** — retire from the portal (see §5.5). |
| `/me/products` route | Retire or re-scope; do not reuse as-is. |
| Portal naming (`vendor-portal`, `VendorPortal`, `smaPortalApp`) | Rename to identity-neutral terms; see §5.5. |

### 5.5 Recommendation for the endpoint and naming (not implemented)

- **Replace** the `vendor-portal` endpoint with an identity-neutral endpoint
  (proposal: `synergy-portal`) and keep the rewrite/asset/React host
  infrastructure.
- **Retire** the `vendor-portal` slug. The 8.2 delivery was never accepted,
  so no compatibility obligation exists; a redirect/short-lived alias may be
  considered during implementation but must be owner-approved.
- **Retire or re-scope** `GET /me/products`: a Representative does not own
  products, and the route's only meaningful population is Vendors — who are
  not portal users. If a future authorized scope needs vendor catalog data it
  must come through the adapter and a vendor-only surface.
- **Keep and reuse** `GET /me/agreements` for party-scoped reads, with an
  explicit rule that the administrator branch (`isAdmin()` → all
  agreements) is never reachable through a portal route.
- **Rename** `VendorPortal`/`VendorPortalAssets`/`smaPortalApp` and the
  `build/portal-app` entry to neutral names when the corrected scope is
  implemented.

## 6. Recorded defect: `synergy_get_option()` signature mismatch (do not fix here)

**ID:** `C82-DEF-1` — recorded as a separate corrective item requiring its
own scope authorization. It is **not** fixed by this documentation mission.

| Item | Evidence |
|---|---|
| Production signature | `synergy_get_option( $key, $group, $default = false )` — `src/functions.php:87` |
| Correct usage elsewhere | `src/functions.php:386` passes `('representative_permitted_admin_roles', 'synergy_representative_setting', [])` |
| Defective call | `src/Commercial/Shared/CommercialGateway.php:498` — `synergy_get_option( 'representative_permitted_admin_roles', [] )` |
| Effect in real WordPress | The array `[]` is passed as `$group`; `synergy_get_option()` then calls `get_option( array(), [] )`. On the installed WordPress, `get_option()` skips `trim()` for non-scalar names and short-circuits `empty( array() )` → `false`; `is_array(false)` fails, so the function returns its `$default` (`false`) and `permittedSellerRoles()` returns `[]`. On older WordPress versions without the non-scalar guard, the array option name can instead raise a `trim()` warning (PHP 7.4) or `TypeError` (PHP 8) — i.e. the defect is latent-fatal on some supported configurations, never correct. |
| Downstream effect | `vendorOwnsProduct()` returns `false` for every product (`:518-527`), and the vendor-of-record qualification silently disappears. |
| Why tests did not catch it | The WP-free stub `tests/unit/support/commercial-wp-stubs.php:322-331` implements a 2-argument `synergy_get_option()`, masking the mismatch. |
| Blast radius | Any surface relying on `vendorOwnsProduct()` / `permittedSellerRoles()`: representative agreement catalogue gating, attribution ownership checks, and the vendor-of-record part of the 8.2 assessment. |

**Relation to the corrected identity model:** it does **not** create the
identity problem (which exists independently), but it removes the only
legacy vendor-of-record signal. A corrected 8.2 must not build Principal
resolution on this function until `C82-DEF-1` is authorized and fixed, and
until the single-vendor semantics of that option are confirmed.

## 7. Corrected Phase 8.2 scope proposal

**Proposed title:** *Phase 8.2 — Unified My Account and
Representative/Marketer Portal MVP*.

**Objective (proposed):** give authenticated **Representatives** and
**Marketers** an identity-aware, read-only portal inside WooCommerce My
Account, operating correctly in single-vendor and multivendor modes,
alongside (never replacing) the legacy Representative dashboard.

### 7.1 MVP requirements (proposed)

1. **Entry point.** WooCommerce My Account remains the entry point. One
   identity-neutral portal endpoint hosts the Rep/Marketer experience. No
   separate user-facing administration panel and no `wp-admin` requirement
   for ordinary users.
2. **Identity-aware navigation.** The portal renders exactly the sections
   the authenticated identity is entitled to: Representative sections for
   Representatives, Marketer sections for Marketers. Guest/customer/
   administrator/Vendor users receive no Rep/Marketer portal section.
3. **Representative dashboard (read-only).** Principal (business owner)
   identification, own agreement status per commercial category, own
   supervision summary (how many marketers, which), and links to the
   existing legacy Representative pages (withdraw/documents/orders) without
   modifying them.
4. **Marketer dashboard (read-only).** Own enrollment/agreement status,
   supervising Representative, permitted hierarchy/parent context, and own
   assignment/attribution status where the existing services already
   expose it read-only.
5. **Principal visibility rules.** A Representative may see the Principal
   they belong to (the business identity, **not** the current WordPress
   administrator — P8-D9); a Marketer may see their supervising
   Representative and, where the model allows, the Principal. No participant
   may enumerate other Principals, Representatives or Marketers.
6. **Single-vendor behavior.** Principal = the standalone single-vendor
   Principal record, initially administered by the System Administrator
   (P8-D9). **Exactly one active Principal exists per site in the MVP
   (P8-D10)**, while resolution stays reference-based for the future
   multi-Principal path. No provider calls. Portal works with no multivendor
   plugin installed.
7. **Multivendor behavior.** Principal = a validated Vendor mapped through
   the active adapter to a Principal reference. A Representative belongs to
   exactly one Principal per agreement context; cross-Vendor access is denied
   server-side.
8. **Server-side authorization.** Every route re-verifies identity,
   Principal membership and resource ownership. Menu/UI gating is
   presentation only.
9. **Provider absence/failure.** No provider, inactive provider, partial
   provider and invalid Vendor identity all fail safely (no fatal, no
   accidental access).
10. **Legacy coexistence.** The legacy Representative dashboard, its
    routes, templates and handlers remain registered and unchanged. The new
    portal is additive.
11. **No financial data.** Read-only financial visibility remains **8.3**
    and is **not** part of this MVP (see §10).
12. **Reuse/replacement.** Reuse the 8.2 host/asset/build infrastructure;
    replace the vendor-shaped endpoint, navigation, screens, `/me/products`
    exposure and naming.

### 7.2 Future enhancements (not in corrected 8.2)

- Nested-marketer hierarchies beyond the confirmed model (see U3).
- Representative-initiated marketer management actions (mutation) — separate
  authorization, not part of a read-only MVP.
- Vendor-side read-only summaries inside the **provider** dashboard
  (out of Synergy portal scope).
- **Principal administration and delegation management** (P8-D9) — a
  separate, explicitly authorized scope; never part of the read-only
  Representative/Marketer MVP.
- Notification display (8.5) and client portal (8.4).

### 7.3 Out of scope (explicit)

- Any financial mutation, settlement action, payout trigger, contract term
  change.
- Financial visibility figures, balances, settlement history (8.3).
- Client/own-orders portal (8.4).
- Notification generation/management (Phase 9).
- Vendor or System Administrator portal UI.
- **Principal administration and delegation UI** — corrected 8.2 is
  read-only and must not grow into a Principal-management or
  delegation-management surface (P8-D9; separate future authorization).
- Removal/replacement of legacy Representative interfaces.
- New WordPress roles, schema changes, new REST namespace.
- Any provider other than Dokan; any Dokan code outside the adapter.
- Real payment-provider work, infrastructure installs.

### 7.4 External integration dependencies

- A supported multivendor provider (initially Dokan only) — **optional**.
- An isolated WordPress/WooCommerce/Dokan environment to verify
  provider-present behavior — **currently absent** (integration/E2E tiers
  remain BLOCKED / NOT EXECUTED).
- Owner confirmation of the Principal record for single-vendor mode (see
  §11-D1).

### 7.5 Unresolved technical questions

| # | Question | Why it blocks design |
|---|---|---|
| U1 | Which persisted record is authoritative for "Representative belongs to Principal X" in single-vendor mode (agreement vendor id = admin id, a dedicated profile meta, or both)? | Determines the resolver's source of truth and the fail-closed default. |
| U2 | For a Representative with agreements under multiple Vendors, is multi-Principal participation allowed? | Determines whether the portal shows a Principal switcher or denies ambiguous contexts. |
| U3 | Are nested Marketers (Marketer parent of Marketer) in the approved model, given the hierarchy option allows it? | Determines the Marketer visibility scope and supervision resolver depth. |
| U4 | Is `synergyAgent` to be retained as a capability for Representatives, or replaced/supplemented by explicit identity resolution? | Changing the capability model is a separate decision; the corrected portal must not depend on it either way. |
| U5 | Should the legacy Representative dashboard and the new portal share one data service, or stay independent until parity is proven? | Affects parity tracking and regression risk. |
| U6 | Does single-vendor mode ever need to display "Vendor" language, or only "business owner/Principal"? | Terminology consistency in UI and docs. |
| U7 | `C82-DEF-1` fix authorization and the intended semantics of `representative_permitted_admin_roles`. | Blocks any reuse of vendor-of-record logic. |
| U8 | What is the Principal record (storage shape, creation policy) and how do existing vendor-user-id records map to it? | P8-D9 fixes the separation principle but not the record; blocks any Principal-aware resolver. See [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md) Q8 / DP-1, DP-6. |
| U9 | Does the single-vendor Principal have any administrator other than the initial System Administrator during the MVP? | Determines whether the read-only portal must resolve grants at all, or only the initial binding. Delegation itself is out of 8.2. |

## 8. Acceptance criteria (proposed)

Each criterion is measurable and must be proven by server-side tests, not
UI assertions alone.

### 8.1 Identity-specific access

| ID | Criterion | Verification |
|---|---|---|
| AC-1 | A Representative receives Representative sections; a Marketer receives Marketer sections; neither receives the other's. | Route/navigation suite per identity with real role fixtures. |
| AC-2 | A user holding `synergyAgent` but not a Representative/Marketer identity receives **no** portal section and no portal data. | Negative suite (administrator, Dokan `seller`, plain `synergyAgent` holder). |
| AC-3 | A System Administrator with `manage_options` + `synergyAgent` cannot retrieve admin-wide agreement data through any portal route. | Cross-role suite asserting 403/deny on the admin branch. |
| AC-4 | Guests and customers get the standard My Account only. | Guest/customer navigation and route suite. |

### 8.2 Single-vendor mode

| ID | Criterion | Verification |
|---|---|---|
| AC-5 | With no multivendor provider installed/active, the Principal resolves to the **standalone single-vendor Principal record** (initially administered by the System Administrator — **not** the administrator's user id) and the Representative/Marketer portal works. | Boot + portal suite with Dokan absent, asserting the Principal id is independent of the admin user id. |
| AC-6 | No provider function is called on any single-vendor path. | Static assertion + runtime call-spy. |

### 8.3 Multivendor mode

| ID | Criterion | Verification |
|---|---|---|
| AC-7 | With an active provider, a validated Vendor maps to a **Principal** through the adapter; its Representatives see only their own Principal context. | Adapter + resolver suite with two simulated Vendors. |
| AC-8 | Cross-Vendor access (Representative A → Vendor B resources) is denied server-side. | Cross-owner suite both directions. |
| AC-9 | A deleted/invalid Vendor identity yields deny + safe UI, never fallback to `synergyAgent`. | Invalid-identity suite. |

### 8.4 Portal content

| ID | Criterion | Verification |
|---|---|---|
| AC-10 | Representative portal shows Principal, own agreements, own supervision summary; no products/financial figures. | Component + route payload assertion (key allow-list). |
| AC-11 | Marketer portal shows own enrollment/agreement status and supervising context; no other marketer's data. | Component + isolation suite. |
| AC-12 | My Account navigation is identity-aware and stable with legacy menu filters composed. | Menu matrix suite + Cypress. |

### 8.5 Legacy coexistence

| ID | Criterion | Verification |
|---|---|---|
| AC-13 | Every legacy Representative endpoint, template, handler and menu entry remains registered and behaviorally unchanged. | Manifest diff (no legacy path changed) + legacy suite regression. |
| AC-14 | Removal/replacement of any legacy surface is impossible without a separate owner approval recorded in DECISIONS.md. | Governance gate (§GOVERNANCE) + review checklist. |

### 8.6 Provider absence/failure

| ID | Criterion | Verification |
|---|---|---|
| AC-15 | No provider / inactive provider / partial provider / missing APIs → no fatal, no access. | Failure-matrix suite; diagnostic logged via the existing Core channel. |
| AC-16 | Adapter detection never substitutes for Vendor identity validation. | Suite asserting "plugin active + no valid vendor" = denied. |

### 8.7 Server-side authorization & isolation

| ID | Criterion | Verification |
|---|---|---|
| AC-17 | Every portal route denies unauthorized actors at the transport **and** callback layer. | Transport + direct-callback tests (existing 8.2 pattern). |
| AC-18 | No portal route exposes a participant-enumeration or admin-wide collection. | Route inventory + payload assertion. |
| AC-19 | Hiding a menu item is never the only control (proved by direct URL/route access attempts). | Negative access suite with UI bypassed. |

## 9. Reuse / replacement summary (implementation guidance, not authorization)

| Delivered 8.2 artifact | Recommendation |
|---|---|
| `vendor-portal` endpoint slug and `VendorPortal` naming | **Replace** with an identity-neutral endpoint/class name. |
| Endpoint registration mechanics, flush marker, query var | **Reuse** unchanged in shape. |
| `VendorPortalAssets` (scoped enqueue, RTL, versioning, WC-absent guard) | **Reuse**, re-scoped to the new endpoint. |
| React host, webpack second compiler, i18n/RTL, RTK Query client | **Reuse**; screens rebuilt. |
| Overview/agreements screens | **Redesign** for Rep/Marketer content. |
| Products screen | **Retire** from the portal. |
| `GET /me/products` | **Retire or re-scope** (vendor-only, adapter-backed, separate authorization). |
| `GET /me/agreements` | **Reuse** party-scoped branch only; exclude admin branch. |
| 8.2 test harness/scaffolding | **Reuse** structure; rebuild fixtures (§12). |
| 8.2 identity assertions (`synergyAgent` = seller/vendor) | **Invalid** — must not be carried forward as proof. |

## 10. Downstream milestone impact

| Milestone | Impact | Owner action needed? |
|---|---|---|
| 8.1 — Access/Identity Foundation + Dokan guards | Foundation remains valid (fail-closed resolver registry, Dokan guards). The `vendor_product` resolver's vendor-of-record qualification is affected by `C82-DEF-1` and by P8-D7 (Vendors are not portal users); **P8-D9** additionally requires any future Principal mapping to be a separate resolution step. | No re-scope; annotate the vendor_product resolver as adapter- and Principal-dependent. |
| 8.2 — Unified My Account and Portal MVP | **Corrected** (this document); the consolidated implementation-ready proposal is [p82-final-proposal.md](p82-final-proposal.md). Delivered implementation not accepted. **P8-D9** adds one dependency: the Principal it displays is a standalone record, never the current administrator account — but Principal administration/delegation is **not** part of 8.2. **P8-D10** fixes the single-vendor MVP cardinality at one active Principal without hard-coding a singleton. | **Yes** — authorize corrected 8.2; and resolve the Principal record (D9 / PC-D1) before any Principal-aware resolver is built. |
| 8.3 — Read-Only Financial Visibility | The "vendor" half of its premise is void: Vendors do not use the Synergy portal. Representative/Marketer read-only visibility remains coherent. The approved requirement is not moved or implemented here. | **Yes** — clarify audience (Rep/Marketer only vs provider-dashboard vendor view) before 8.3. |
| 8.4 — Client Portal / Own Orders | Unaffected by P8-D7; P8-D2 stands. Entry remains My Account (clients are a separate, approved audience). | No, unless portal entry naming changes. |
| 8.5 — Existing Notification Display | Audience changes to Representatives/Marketers in the Synergy portal. | Clarify at 8.5 design time; no scope change now. |
| 8.6 — Hardening & QA | Must add provider-adapter state matrix, identity separation, and cross-Principal isolation to the consolidated suite. | No re-scope; acceptance criteria extend naturally. |

No later milestone is started, redefined or implemented by this document.

## 11. Decisions still required from the owner

| ID | Decision needed |
|---|---|
| D1 | Authorize (or reject) the corrected 8.2 implementation, including the endpoint/naming replacement and `/me/products` retirement (final proposal: [p82-final-proposal.md](p82-final-proposal.md)). |
| D2 | Confirm the authoritative single-vendor Principal record (U1). |
| D3 | Confirm whether a Representative may belong to multiple Principals and how the portal behaves (U2). |
| D4 | Confirm whether nested Marketers are part of the approved model (U3). |
| D5 | Decide the fate of `synergyAgent` as a capability vs identity signal (U4). |
| D6 | Authorize the `C82-DEF-1` correction as a separate scoped change, including intended option semantics. |
| D7 | Confirm the 8.3 audience (Representative/Marketer only, or additional provider-dashboard visibility). |
| D8 | Confirm whether the legacy Representative dashboard should ever be migrated (parity + approval), or remain permanently coexisting (U5). |
| D9 | Approve the standalone Principal record — storage shape, creation policy, and legacy vendor-id mapping (U8; see [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md) DP-1 / DP-6). |
| D10 | Confirm whether any administrator other than the initial System Administrator exists during the 8.2 MVP (U9); full delegation policy is DP-2..DP-5 in the P8-D9 record. |

## 12. Evidence implications (identity fixtures)

The 8.2 suite used a **non-production** fixture: `run-p82-portal.php:139-147`
seeds a plain Administrator **without** `synergyAgent`, a `seller` user
**with** `synergyAgent`, and a `representative` role with **no capabilities
at all**; `:163` seeds `representative_permitted_admin_roles` as a top-level
flat option `['seller']`. Production grants `synergyAgent` to
`representative` + `administrator`, gives the representative role 21
capabilities, does **not** give Dokan `seller` the capability, and stores
the permitted-roles value inside the `synergy_representative_setting` option
group. The stub `commercial-wp-stubs.php:322-331` implements a 2-argument
`synergy_get_option()` returning the raw option value.

Therefore:

- The 8.2 suite's green results remain valid **as tests of the code paths
  they exercise**, but they are **not** proof that production identity and
  authorization are correct.
- Any future suite must use production-faithful roles: `representative`
  with `synergyAgent`, `administrator` with `synergyAgent`, Dokan `seller`
  without it, `customer` with none.
- **P8-D9 addition (2026-11-19):** any future Principal-aware suite must also
  prove that the resolved Principal is **not** the administrator's user id
  (e.g. by changing the administrator account and re-resolving the same
  Principal), and that a Principal-scoped grant — not `manage_options` —
  authorizes Principal-level operations. No such suite exists yet.

## 13. References

- [DECISIONS.md](./DECISIONS.md) — P8-D1..D10 index and annotations.
- [p82-final-proposal.md](p82-final-proposal.md) — consolidated Phase 8.2 proposal (proposal only).
- [p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md) — single-vendor Principal cardinality (P8-D10).
- [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md) — standalone Principal entity, ownership/administration/delegation, security properties, migration risks.
- [p8-scope-proposal.md](p8-scope-proposal.md) — Phase 8 consolidated scope.
- [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) — Principal hierarchy and provider boundary.
- [PROJECT_STATUS.md](../PROJECT_STATUS.md) — current status and blockers.
- [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md) — preserved test evidence and its validity boundaries.
- [GOVERNANCE.md](../governance/GOVERNANCE.md) — authorization gates.
- [docs/testing/test-matrix.md](../testing/test-matrix.md) — suite inventory and required tests.
