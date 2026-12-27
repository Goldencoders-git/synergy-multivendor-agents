# Phase 8.2 — Final Proposal — Unified My Account and Representative/Marketer Portal MVP

> **STATUS: PROPOSAL ONLY — IMPLEMENTATION NOT AUTHORIZED — NOT STARTED**
>
> Prepared 2026-11-20 for owner review. This document consolidates the
> corrected Phase 8.2 scope into an implementation-ready proposal. It is
> **not** an approval, **not** an authorization and **not** a delivery
> report. No code, test, schema, migration or UI work has been performed, and
> no acceptance criterion in this document has been executed.
>
> The delivered 8.2 "Vendor Portal" remains **NOT ACCEPTED**. This proposal
> **replaces the proposal portion** of
> [p82-scope-correction.md](p82-scope-correction.md) §7–§9 as the
> implementation reference; the correction record remains the authoritative
> provenance/assessment record and is not deleted or rewritten.
>
> Binding inputs: P8-D1…P8-D10 (see [DECISIONS.md](./DECISIONS.md)),
> especially P8-D7 (business/portal model), P8-D8 (provider adapter),
> P8-D9 (standalone Principal, delegated administration) and P8-D10
> (single-vendor Principal cardinality).
>
> Governance: [GOVERNANCE.md](../governance/GOVERNANCE.md). Implementation may begin
> only after explicit owner authorization (corrected-8.2 decision D1) and
> after the blocking dependencies in §G are resolved.

## Provenance

| Class | Content | Authority |
|---|---|---|
| Owner-approved | The business model, provider boundary, Principal separation and single-vendor cardinality (P8-D7…P8-D10) | Owner instructions 2026-11-19/20 |
| Verified facts | Existing endpoints, services, roles and defects cited in §D and §G | Read-only source inspection (2026-11-19/20) |
| Proposal | §A–§I (scope, capabilities, authorization, API/UI, coexistence, provider, dependencies, acceptance criteria, exclusions) | Agent proposal only |
| Unresolved | §G unresolved items, §H unexecuted criteria, §I exclusions | Never silently converted into decisions |

## A. Scope and users

### A.1 Objective

Give authenticated **Representatives** and **Marketers** an identity-aware,
**read-only** portal inside WooCommerce My Account that works in
single-vendor and multivendor modes, alongside — never replacing — the
legacy Representative dashboard.

### A.2 Users

| User | Portal access | Interface |
|---|---|---|
| **Representative** | Yes — Representative sections | Synergy My Account portal |
| **Marketer** | Yes — Marketer sections | Synergy My Account portal |
| **Vendor** (validated multivendor seller) | **No** | Provider dashboard (Dokan) |
| **System Administrator** | **No** | WordPress `wp-admin` |
| **Client / customer** | No (standard WooCommerce My Account only; own orders belong to 8.4) | WooCommerce My Account |
| **Guest** | No | Standard login / My Account |

The Synergy portal is **exclusively** for Representatives and Marketers in
both operating modes. It must not become a Vendor Portal or a System
Administrator Portal.

### A.3 Operating modes

| Mode | Condition | Principal |
|---|---|---|
| **Single-vendor** | No supported multivendor provider active (Dokan absent, inactive or partial) | The **standalone single-vendor Principal** — exactly **one active Principal per site** in the MVP (P8-D10); administered initially by the System Administrator (P8-D9) |
| **Multivendor** | Dokan active and operational | Each **validated Vendor** is an independent Principal (P8-D7/P8-D8) |

Single-vendor mode must work with Dokan absent or inactive and must call no
provider function.

### A.4 Principal-aware identity requirements

1. Identity (Representative / Marketer) is resolved from plugin records, not
   from a capability.
2. The Principal is resolved per request from the standalone Principal
   record (single-vendor) or the provider adapter (multivendor).
3. Every resource decision is scoped to the resolved Principal reference.
4. Cardinality is an MVP policy (one active Principal in single-vendor), not
   a hard-coded singleton assumption (P8-D10).
5. Ambiguity or absence of identity/Principal/provider state fails closed.

## B. Portal capabilities (MVP)

The MVP exposes only data the existing services already provide read-only.
It introduces **no new business capability and no financial workflow**.

### B.1 Entry and navigation

| Capability | Detail |
|---|---|
| My Account entry | One identity-neutral endpoint inside WooCommerce My Account (proposed slug: `synergy-portal`; the delivered `vendor-portal` slug is retired — §D.4) |
| Identity-aware menu | One menu item rendered only for resolved Representatives/Marketers; no item for guests, customers, Vendors or administrators |
| Navigation | Representative sees Representative sections; Marketer sees Marketer sections; no cross-section links |
| Empty/unknown state | Renders an explicit "not available" state; never fabricated or inferred data |

### B.2 Representative capabilities (read-only)

| Capability | Source of truth | Notes |
|---|---|---|
| Principal identification | Resolved Principal display/business name | Business identity only — never the current WordPress administrator's account |
| Own agreement status per commercial category | Existing agreement services (representative module) | Status/terms as already exposed; **no amounts, balances or settlement figures** |
| Own supervision summary | Existing marketer hierarchy/records | Count and display names of the Representative's own Marketers only |
| Links to legacy Representative pages | Existing legacy dashboard routes (withdraw / documents / orders) | Links only; legacy pages remain unchanged and are not reimplemented |

### B.3 Marketer capabilities (read-only)

| Capability | Source of truth | Notes |
|---|---|---|
| Own enrollment/agreement status | Existing marketer/enrollment records | Status as already exposed |
| Supervising Representative | Existing hierarchy parent chain | Display only; must resolve to a Representative of the same Principal |
| Permitted hierarchy context | Existing hierarchy data | Depth/parent context as exposed; nested-marketer policy unresolved (§G) |
| Own assignment/attribution status | Existing attribution/marketer services, read-only | Only where already exposed; no financial figures |

### B.4 Explicitly not in the MVP capabilities

- Product catalog / `/me/products` (not a Representative/Marketer surface).
- Any financial amount, balance, payable, payout or settlement history (8.3).
- Any mutation: profile edit, agreement change, marketer management,
  withdrawal request, document upload.
- Notifications (8.5), client orders (8.4), administrator data.
- Enumeration of other Representatives, Marketers or Principals.
- Any Principal administration or delegation surface (P8-D9).

## C. Authorization and ownership

### C.1 Per-request pipeline (server-side)

```
transport gate (authenticated participant)
  → actor identity (Representative | Marketer | neither)
  → Principal resolution (single-vendor record | provider adapter)
  → relationship verification (actor belongs to Principal)
  → resource scoping (own records only)
  → decision (allow | deny)
```

Every step is server-side and re-evaluated per request. Menu visibility and
React rendering are presentation only.

### C.2 Identity validation

- **Representative**: an active representative profile/agreement record
  exists for the actor; the record is scoped to the resolved Principal.
- **Marketer**: an active marketer record exists; its supervision chain
  resolves to a Representative of the same Principal.
- `synergyAgent`, `manage_options`, Dokan `seller`, provider presence and
  role names are **never** identity proof.

### C.3 Principal-scoped access

- All reads are filtered by the resolved Principal reference.
- A Representative may read only their own agreements and supervision data.
- A Marketer may read only their own enrollment/supervision/attribution
  data.
- Cross-Principal resources are denied server-side, in both directions.

### C.4 Fail-closed rules

Deny (and render a safe state) when any of the following holds:

1. The actor is unauthenticated or not a Representative/Marketer.
2. The actor's identity record is missing, inactive or ambiguous.
3. No Principal can be resolved for the request.
4. More than one active single-vendor Principal is observed (P8-D10).
5. The provider is active but the Vendor identity is invalid/deleted.
6. The provider API is partial/unavailable where vendor validation is
   required.
7. The supervision chain does not terminate in a Representative of the same
   Principal.
8. The requested resource belongs to another Principal or another
   participant.

### C.5 Explicit prohibitions

- No authorization based solely on `synergyAgent`.
- No administrator-wide branch reachable from any `/me/*` portal route.
- No self-elevation, no implicit Principal creation, no "first
  administrator wins" inference.
- No capability grant as a substitute for a relationship check.

## D. API and UI

### D.1 Reusable existing components

| Component | Location | Reuse verdict | Condition |
|---|---|---|---|
| My Account endpoint registration (`add_rewrite_endpoint` on `EP_ROOT\|EP_PAGES`, single flush, query var) | `src/Portal/VendorPortal.php` | **Reusable** | New identity-neutral slug; authorization stays server-side |
| Scoped asset enqueue, RTL mirror, `filemtime` versioning, WooCommerce-absent fail-safe | `src/Portal/VendorPortalAssets.php` | **Reusable** | Re-scoped to the new endpoint |
| React host, second webpack compiler, i18n/RTL (fa/en), RTK Query client | `frontend-portal/`, `build/portal-app` | **Reusable** | Screens rebuilt for Rep/Marketer data; naming neutralized |
| `require_participant` transport gate | `src/Commercial/Shared/CommercialRestController.php` | **Reusable** | Keep as the transport layer only |
| Party-scoped branch of `GET /me/agreements` | `src/Commercial/Shared/CommercialRestController.php` | **Reusable with conditions** | Admin branch must be unreachable (§D.3) |
| `AccessManager` resolver registry (`client_order`, `vendor_product`) | `src/Core/Access/` | **Reusable** | Add Principal/Representative/Marketer resource types; keep fail-closed registration |
| Agreement / marketer services | `src/Commercial/Representatives/`, marketers module | **Reusable** | Vendor gates must move behind adapter-resolved Principals |
| 8.2 unit/Cypress/static harness scaffolding | `tests/unit/run-p82-portal.php`, Cypress portal specs | **Reusable** | Fixtures must model production roles (§G.6) |

No new data service is introduced unless an existing service cannot be
safely scoped to the actor's own records. Where an existing service cannot
be scoped, the capability is omitted from the MVP rather than duplicated or
reimplemented.

### D.2 Assessment of `GET /me/products`

**Verdict: not suitable for the MVP.**

- It is author-scoped (`post_author` = actor) and gated by
  `require_participant` + `synergyAgent`.
- Representatives do not own products; for a Representative the query
  returns nothing meaningful.
- Its only meaningful population is Vendors — who are not portal users.
- It exposes catalog fields only, but its identity assumption is invalid.

**Recommendation:** retire it from the portal surface. Re-scoping it for a
future vendor-only, adapter-backed surface requires separate authorization.

### D.3 Required party-scoped behaviour for `GET /me/agreements` (if retained)

1. The actor must be an authenticated Representative or Marketer resolved
   server-side; otherwise `403`.
2. The party is derived from the actor's own record — never from a
   request-supplied `vendor_id`, `party_id`, `user_id` or similar.
3. A Representative receives only agreements belonging to their own party
   record.
4. A Marketer receives only their own enrollment/agreement data through the
   existing marketers module; no Representative-level collection.
5. The administrator branch (`isAdmin()` → all agreements) must be
   **unreachable** from any portal route; direct requests return `403`.
6. No endpoint may return a collection that enumerates other participants,
   other Principals or all agreements.
7. Pagination/limits are bounded; responses exclude financial amounts.
8. Any future need for cross-party reads is a separate authorized scope.

### D.4 Endpoint and naming

| Item | Proposal |
|---|---|
| Portal endpoint | Identity-neutral slug (proposed `synergy-portal`); `vendor-portal` retired |
| PHP classes | Neutral names (e.g. `AgentPortal`, `AgentPortalAssets`) — illustrative |
| React app | Neutral app/entry name; existing host/build mechanics reused |
| REST namespace | **No new namespace** — reuse `sma-commercial/v1` |
| Menu integration | WooCommerce `woocommerce_account_menu_items` filter with an identity allow-list |
| React mount | Only on the portal endpoint view; no global mount |

The delivered 8.2 was never accepted, so no compatibility obligation exists
for the `vendor-portal` slug. Any redirect/alias must be explicitly
owner-approved.

### D.5 UI requirements

- RTL-first, fa/en parity, jalali dates where dates are shown (existing
  i18n conventions).
- Loading, empty, error and denied states are distinct and never leak data.
- No admin-wide or cross-participant counts.
- Links to legacy pages open the legacy surfaces unchanged.

## E. Legacy coexistence

1. The legacy Representative dashboard, its routes, templates, handlers and
   menu entries remain registered and behaviourally unchanged (P8-D5,
   reaffirmed by P8-D7/P8-D9/P8-D10).
2. The new portal is **additive**; no legacy page is removed, redirected or
   replaced in this milestone.
3. Legacy retirement requires demonstrated behavioural parity **and** a
   separate owner approval recorded in [DECISIONS.md](./DECISIONS.md).

### E.1 Behavioural parity criteria (for any future retirement decision)

| # | Criterion | Evidence required |
|---|---|---|
| P-1 | Same identity outcome for the same actor (Representative/Marketer/neither) | Side-by-side resolver tests |
| P-2 | Same agreement data visible to the same actor | Payload equivalence tests |
| P-3 | Same supervision/marketer visibility | Equivalence tests |
| P-4 | No legacy route/template/handler behaviour change | Manifest diff + legacy regression suite |
| P-5 | Menu ordering and composition preserved when both surfaces exist | Menu matrix test |
| P-6 | No new financial or administrative exposure introduced | Security assertions |

None of these criteria is met or executed today; they are future gates.

### E.2 Recorded legacy inconsistency (not fixed here)

`src/RepresentativeRestController.php` references undefined helpers
(`synergy_get_current_user_id()`, `synergya_admin_menu_capability()`,
`synergy()`). This is recorded in P8-D9 §6.7 and remains **deferred** to a
separate corrective scope. The portal may link to legacy pages, but it must
not depend on, reimplement or silently "fix" those handlers.

## F. Provider integration

### F.1 Dokan adapter boundary

The adapter is the **only** place where Dokan-specific code may exist. It
must expose, conceptually:

| Responsibility | Semantics |
|---|---|
| Provider identity | Stable adapter id (`dokan`) |
| Availability | Plugin present and loadable; no fatals when absent |
| Activation | Marketplace mode enabled |
| Mode detection | Available + active + operational |
| Vendor validation | The user is a **valid, current** Vendor — not merely a role holder |
| Principal mapping | Validated Vendor → Principal reference; `null` when invalid |
| Resource ownership | Provider-specific ownership checks where relevant |
| Capability report | Which operations are usable; missing APIs reported, not fatal |

### F.2 Rules

1. Detection is never validation; plugin presence proves nothing.
2. Missing/partial APIs fail closed and produce diagnostics through the
   existing Core logging channel.
3. Invalid or deleted Vendor identities are denied; **no fallback to
   `synergyAgent`**.
4. The core must not reference Dokan classes/functions/tables outside the
   adapter.
5. No provider other than Dokan is authorized (WCFM, WC Vendors,
   MultiVendorX, YITH, MarketKing, Webkul remain unauthorized).
6. No Synergy Vendor Portal is introduced; Vendor management stays in the
   provider dashboard.

### F.3 Single-vendor behaviour

With Dokan absent, inactive or partial, the plugin operates in single-vendor
mode with the standalone Principal. No provider function is called on any
single-vendor path.

## G. Dependencies and blockers

Each item is classified as **verified**, **unverified**, **blocker** or
**deferred**. Nothing here is fixed by this mission.

| # | Dependency | Evidence status | Classification | Impact on 8.2 |
|---|---|---|---|---|
| G.1 | `C82-DEF-1` — `synergy_get_option()` signature mismatch in `CommercialGateway::permittedSellerRoles()` (`src/Commercial/Shared/CommercialGateway.php:498` vs `src/functions.php:87`) | **VERIFIED** (file-cited; unit stub masks it at `tests/unit/support/commercial-wp-stubs.php:322-331`) | **BLOCKER** | The vendor-of-record signal evaluates empty/false in production. 8.2 must not build Principal resolution on it; fixing it needs separate authorization (D6) |
| G.2 | WP-user-centric identity/ownership model (`IdentityInterface::id()` = WP user id; `post_author` ownership) | **VERIFIED** (`src/Core/Identity/IdentityInterface.php:22-27`; `src/Core/Access/AccessManager.php:283`) | **BLOCKER** | Principal-aware resolution cannot be implemented without an explicit Principal reference and mapping |
| G.3 | No standalone Principal entity exists | **VERIFIED** (no option/meta/post type/table; P8-D9 §6) | **BLOCKER** | Blocks every Principal-aware resolver; requires DP-1 (storage/creation) and PC-D1 (cardinality enforcement) |
| G.4 | Principal ↔ existing commercial/financial records | **VERIFIED** for record shape (WP-user-id bindings; reference-based ledger with `beneficiary_ref`) / **UNVERIFIED** for migration semantics | **BLOCKER** | Historical rows cannot be re-read as Principals without an owner-approved mapping (DP-6); no historical money may be rewritten |
| G.5 | Marketer hierarchy compatibility | **VERIFIED** that `sma_marketer_hierarchy` permits a Marketer as parent (depth 1..8) | **BLOCKER** | Supervision may not terminate at a Representative of the Principal; nested-marketer policy (U3/D4) must be decided |
| G.6 | Current implementation's role assumptions | **VERIFIED**: `synergyAgent` held by `representative` + `administrator`, not by Dokan `seller` (`src/Core/Identity/Roles.php:130-137, 180-182`); 8.2 fixtures are non-production (`run-p82-portal.php:139-147, 163`) | **BLOCKER** | Existing gates and fixtures cannot be carried forward; new suites must use production-faithful roles |
| G.7 | Undefined legacy helper references in `src/RepresentativeRestController.php` | **VERIFIED** (full-source search; P8-D9 §6.7) | **DEFERRED** | Not on the portal path; must not be depended on or silently fixed; separate corrective scope |
| G.8 | Real provider-present verification environment (Dokan) | **UNVERIFIED** — Dokan inactive, 0 seller users, no isolated WP environment | **BLOCKER** (for provider-present acceptance) | Multivendor/partial-provider/invalid-Vendor criteria can only be proven by simulation until an authorized environment exists |
| G.9 | Single-vendor cardinality enforcement mechanism | **UNVERIFIED** — undecided (PC-Q1) | **BLOCKER** | The one-active-Principal invariant cannot be tested or implemented without a decided mechanism |
| G.10 | Fate of `synergyAgent` (identity signal vs capability) | **UNVERIFIED** — open (U4/D5) | **DEFERRED** | The portal must not depend on it either way; the decision can follow implementation |
| G.11 | Principal administration/delegation grants during the MVP | **UNVERIFIED** — open (U9/D10, P8-D9 DP-2…DP-5) | **DEFERRED** | MVP resolves only the initial administrator binding; no grant UI or delegation surface |
| G.12 | Multi-Principal participation (a Representative under several Principals) | **UNVERIFIED** — open (U2/D3) | **DEFERRED** | Proposal: deny ambiguous contexts and show no Principal switcher until decided |
| G.13 | Legacy parity baseline for eventual retirement | **UNVERIFIED** — no parity evidence exists (U5/D8) | **DEFERRED** | Legacy stays operational; retirement is out of scope |
| G.14 | `/me/agreements` administrator branch | **VERIFIED** in code (`isAdmin()` branch) | **BLOCKER** (design constraint) | Must be unreachable from portal routes; asserted by AC-24/AC-31 |

### G.1 Blocking set (minimum before implementation)

`G.1`, `G.2`, `G.3`, `G.4`, `G.5`, `G.6`, `G.9`, `G.14` plus the owner
authorization of corrected 8.2 (D1). Provider-present criteria (`G.8`)
remain BLOCKED and are reported as NOT EXECUTED, never simulated as passing.

## H. Acceptance criteria

Every criterion is testable and must be proven server-side (route/callback
payload assertions), not by UI visibility. **None has been executed.** All
are marked **NOT EXECUTED** in this proposal.

### H.1 Single-vendor mode

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-1 | With Dokan absent, the portal works and the Principal resolves to the standalone single-vendor Principal — not the administrator's user id | Boot + resolver suite with Dokan absent | NOT EXECUTED |
| AC-2 | Exactly one active single-vendor Principal exists; a second creation attempt is rejected per the approved mechanism (PC-D1) | Lifecycle suite | NOT EXECUTED |
| AC-3 | Changing/deleting the WordPress administrator leaves the Principal, its id and portal data unchanged | Admin-swap suite | NOT EXECUTED |
| AC-4 | No provider function is called on any single-vendor path | Static assertion + call spy | NOT EXECUTED |
| AC-5 | Zero or multiple active Principals in MVP → deny + diagnostic, no arbitrary selection | Inconsistent-state suite | NOT EXECUTED |

### H.2 Dokan-enabled multivendor mode

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-6 | A validated Vendor maps to a Principal; its Representative sees only that Principal's context | Adapter + resolver suite, two simulated Vendors | NOT EXECUTED |
| AC-7 | Cross-Vendor access is denied in both directions | Cross-owner suite | NOT EXECUTED |
| AC-8 | No Synergy Vendor Portal exists; Vendor management remains in the provider dashboard | Route inventory + menu matrix | NOT EXECUTED |
| AC-9 | A Dokan `seller` without a Representative/Marketer record receives no portal section or data | Negative identity suite | NOT EXECUTED |

### H.3 Dokan absent / inactive / partial

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-10 | Dokan inactive → single-vendor behaviour, no fatal, no provider assumptions | Boot suite | NOT EXECUTED |
| AC-11 | Dokan partial (missing APIs) → treated as unavailable, fail closed, portal boots, diagnostic recorded | Failure-matrix suite | NOT EXECUTED |
| AC-12 | Dokan active but no valid Vendor for the actor → no multivendor Principal; vendor-scoped access denied | Detection-vs-validation suite | NOT EXECUTED |

### H.4 Representative access

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-13 | A Representative receives Representative sections only | Route/navigation suite | NOT EXECUTED |
| AC-14 | Data is limited to own agreements, own supervision summary and the Principal display | Payload key allow-list assertion | NOT EXECUTED |
| AC-15 | No products, financial amounts, balances or settlement data are exposed | Payload negative assertion | NOT EXECUTED |
| AC-16 | Legacy links (withdraw/documents/orders) resolve to unchanged legacy pages | Link + regression suite | NOT EXECUTED |

### H.5 Marketer access

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-17 | A Marketer receives Marketer sections only | Route/navigation suite | NOT EXECUTED |
| AC-18 | Marketer sees own enrollment/agreement status and supervising Representative; no other Marketer's data | Isolation suite | NOT EXECUTED |
| AC-19 | A supervision chain not terminating in a Representative of the same Principal is denied | Hierarchy negative suite | NOT EXECUTED |

### H.6 Cross-Principal denial

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-20 | Any resource belonging to another Principal is denied server-side | Two-Principal suite both directions | NOT EXECUTED |
| AC-21 | No endpoint enumerates other Principals, Representatives or Marketers | Collection-inventory assertion | NOT EXECUTED |

### H.7 Unauthenticated and unauthorized access

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-22 | Guests get the standard My Account only; no portal data, no anonymous access | Guest suite | NOT EXECUTED |
| AC-23 | Customers and plain users receive no portal section or data | Negative suite | NOT EXECUTED |
| AC-24 | A System Administrator with `manage_options` + `synergyAgent` receives no portal data; the `/me/agreements` admin branch returns `403` | Cross-role suite | NOT EXECUTED |

### H.8 Invalid or deleted Vendor identity

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-25 | A deleted Vendor is denied; no fallback to `synergyAgent`, no orphaned Principal | Invalid-identity suite | NOT EXECUTED |
| AC-26 | An invalid Vendor identity yields deny + safe UI state | Negative suite | NOT EXECUTED |

### H.9 Partial provider API availability

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-27 | Missing provider APIs never fatal; vendor-scoped operations fail closed and a diagnostic is recorded | Partial-provider matrix | NOT EXECUTED |

### H.10 Legacy dashboard coexistence

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-28 | Every legacy Representative endpoint, template, handler and menu entry remains registered and unchanged | Manifest diff + legacy regression suite | NOT EXECUTED |
| AC-29 | No legacy page is removed, redirected or replaced; retirement requires separate owner approval | Governance checklist + route inventory | NOT EXECUTED |

### H.11 Regression and security

| ID | Criterion | Verification | Status |
|---|---|---|---|
| AC-30 | Every portal route denies unauthorized actors at transport **and** callback layers | Transport + direct-callback tests | NOT EXECUTED |
| AC-31 | No portal route exposes an admin-wide collection | Route inventory + payload assertion | NOT EXECUTED |
| AC-32 | Direct URL/route access with the UI bypassed is still denied | UI-bypass negative suite | NOT EXECUTED |
| AC-33 | Existing unit/static/component suites remain green; new suites use production-faithful roles; no financial regression | Full battery on both runtimes | NOT EXECUTED |
| AC-34 | A second-Principal negative fixture exists and is rejected by the MVP invariant without breaking Principal-scoped query shapes (future-path proof) | Cardinality + additivity suite | NOT EXECUTED |

## I. Explicit exclusions

The following are **outside Phase 8.2** and are not authorized by this
proposal:

1. **Vendor Portal** — no Vendor-facing Synergy portal; Vendors use the
   provider dashboard.
2. **System Administrator portal** — the administrator uses `wp-admin`.
3. **Financial visibility implementation** — assigned to 8.3 (read-only
   commissions/balances/settlement history), not implemented here.
4. **Client Portal / own orders** — assigned to 8.4.
5. **Notification display** — assigned to 8.5.
6. **Notification generation/management/configuration** — assigned to
   Phase 9 (P8-D6).
7. **Legacy dashboard retirement, removal or replacement** — requires
   demonstrated parity and separate owner approval.
8. **New provider adapters** beyond Dokan; any other multivendor provider.
9. **Financial mutation, settlement administration, payout triggers or any
   change to Phase 7 behaviour.**
10. **Principal administration/delegation UI or services** (P8-D9) — a
    separate, explicitly authorized scope.
11. **Multi-Principal operation** (switcher, aggregation, cross-Principal
    views) — the MVP has one active single-vendor Principal (P8-D10).
12. **Schema changes, migrations, new WordPress roles/capabilities, new REST
    namespaces.**
13. **Fixing `C82-DEF-1`** or the legacy undefined-helper references —
    separate corrective scopes.
14. **Real payment-provider work, infrastructure installs, dependency
    additions.**
15. **Any implementation** — this document is a proposal only.

## Implementation gates (definition of "ready to start")

1. Owner authorizes corrected 8.2 (D1) and answers D2–D10 relevant to the
   MVP.
2. P8-D9 DP-1 (Principal record) and P8-D10 PC-D1 (cardinality mechanism)
   are decided.
3. Blocking dependencies G.1–G.6, G.9, G.14 are resolved or explicitly
   scoped.
4. A verified full-tree backup with SHA-256 manifest exists before any
   source change.
5. Acceptance criteria above are converted into executable suites; none may
   be reported as passing without execution.

Until then: **PROPOSAL ONLY — IMPLEMENTATION NOT AUTHORIZED — NOT STARTED.**

## References

- [DECISIONS.md](./DECISIONS.md) — P8-D1..D10 index and annotations.
- [p82-scope-correction.md](p82-scope-correction.md) — correction record and delivered-8.2 assessment (authoritative provenance).
- [p8-d9-principal-entity-delegation.md](p8-d9-principal-entity-delegation.md) — standalone Principal, delegation, Q1–Q8 / DP-1–DP-8.
- [p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md) — single-vendor cardinality, PC-Q1–PC-Q6 / PC-D1–PC-D3.
- [p8-scope-proposal.md](p8-scope-proposal.md) — Phase 8 consolidated scope.
- [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) — ownership, administration, delegation, cardinality and provider boundary.
- [GOVERNANCE.md](../governance/GOVERNANCE.md) — authorization and evidence rules.
- [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md) — evidence boundaries.
