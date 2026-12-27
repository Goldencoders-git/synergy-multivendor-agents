# P8 — Vendor & Client Portals — Consolidated Scope

> **STATUS: PENDING OWNER FINAL APPROVAL — IMPLEMENTATION NOT AUTHORIZED**
>
> The six owner decisions Q1–Q6 below are **owner-approved decisions**
> (instruction of 2026-11-17; conversation-instruction evidence, recorded
> as owner statements). They are binding requirements for Phase 8.
> The consolidated scope document that applies them — including every
> "proposed implementation detail" in §4–§6 — remains a **proposal** until
> the owner gives final approval. Per [GOVERNANCE.md](../governance/GOVERNANCE.md)
> §1–2: no Phase 8 implementation may begin until that approval. The
> approved phase structure pins Phase 8 as "Vendor & Client Portals"
> ([ROADMAP.md](../ROADMAP.md); never renamed/merged/reordered).
>
> **2026-11-19 correction (P8-D7/P8-D8):** the owner clarified the business
> model (single-vendor: a standalone Principal owns the business and the
> System Administrator administers it — P8-D9; each Vendor is a Principal in
> multivendor mode and uses the provider dashboard; the Synergy My Account
> portal is **exclusively** for Representatives and Marketers;
> `synergyAgent` proves no identity) and
> approved a provider-adapter architecture with **Dokan as the only
> initially authorized, optional provider**. The 8.2 "Vendor Portal"
> objective in this document is therefore **SUPERSEDED**, and the delivered
> 8.2 implementation is **NOT ACCEPTED**. The corrected 8.2 scope is a
> **proposal only** in
> [p82-scope-correction.md](p82-scope-correction.md) —
> **CORRECTED 8.2 IMPLEMENTATION NOT AUTHORIZED**. Sections §2, §3.1, §4.2,
> §4.5, §5-8.2 and §7 carry correction annotations.
>
> **2026-11-20 amendments:** **P8-D9** makes the single-vendor Principal a
> standalone entity administered by — not identical to — the System
> Administrator; **P8-D10** fixes the MVP cardinality at exactly one active
> single-vendor Principal while keeping a future multi-Principal path open.
> The implementation-ready proposal is
> [p82-final-proposal.md](p82-final-proposal.md) (proposal only — **NOT
> AUTHORIZED**).

## 1. Requirement provenance (four-way distinction maintained throughout)

This document strictly separates:

1. **Approved owner decisions** — §2 (P8-D1..D6). Binding.
2. **Proposed implementation details** — how the approved decisions are
   proposed to be realized (milestones §5, API/frontend/security sections).
   Not approved until final approval.
3. **Existing capabilities discovered in the codebase** — §3, every claim
   file-cited from the 2026-11-17 read-only recon.
4. **Unverified assumptions and unresolved technical questions** — §7,
   never silently converted into facts or plans.

No capability is claimed to exist without evidence; no implementation
detail is invented beyond what is explicitly labeled "proposed".

## 2. Owner-approved decisions (binding)

| ID | Decision (owner instruction, 2026-11-17) |
|---|---|
| **P8-D1** | **Dokan is optional, not a mandatory plugin dependency.** All Dokan integrations must be guarded. Missing Dokan must not cause fatal errors or disrupt independent plugin functionality. |
| **P8-D2** | **A Client is an authenticated WooCommerce customer.** Access is restricted to orders owned by that customer. No anonymous access. No access based solely on possession of an order link. |
| **P8-D3** | **Vendor/Representative financial visibility is READ-ONLY:** own commissions and commission statuses; own payable and paid amounts; own settlement and payment history. No access to other users' or vendors' financial information. No financial mutations or operations through these portal views. |
| **P8-D4** | **WooCommerce My Account is the unified portal entry point** for Clients, Vendors, and Representatives. Portal sections are determined by identity, role, and capabilities. Use React where compatible with the existing architecture. Ordinary users must not need wp-admin. Do not create a separate user-facing administration panel. |
| **P8-D5** | **Legacy interface coexistence:** add new plugin-specific pages/endpoints/menu entries within WooCommerce My Account; preserve existing legacy pages, templates, and routes alongside the new portal. Do not remove or replace legacy interfaces until behavioral parity is demonstrated and separately approved by the owner. The P7.5 Settlement lifecycle administration UI remains **outside** Phase 8 and requires a separate owner decision. |
| **P8-D6** | **Notifications:** Phase 8 may **display existing notifications** relevant to the authenticated user, subject to authorization. New notification generation, management, configuration, and broader notification-system development are **deferred to Phase 9**. |

Standing constraints from Phases 1–7 remain binding: every approved
financial contract (P74-D1..D4, P7-D05.3, payer-aware accounting,
funding gate, leases, idempotency, terminal states) is unchanged by
Phase 8; test standards (npm + Webpack; Cypress component/E2E; no
Playwright/Jest as standards; no unapproved installs; BLOCKED/NOT EXECUTED
honesty) apply unchanged.

### 2.1 Owner-approved decisions added 2026-11-19/20 (binding)

| ID | Decision (owner instruction, 2026-11-19/20) |
|---|---|
| **P8-D7** | **Clarified business model & portal audience.** Single-vendor mode: the System Administrator is the sole Principal *(**refined 2026-11-19 by P8-D9**: the administrator is the initially authorized administrator **of** a standalone Principal, not the Principal itself)*; Representatives work under it and may have their own Marketers; the administrator uses `wp-admin` and gets no Synergy portal. Multivendor mode: each valid Vendor is an independent Principal with its own Representatives (who may have their own Marketers); Vendors use the provider's dashboard and do NOT use the Synergy My Account portal; the administrator remains global administrator in `wp-admin`. The Synergy My Account portal is exclusively for Representatives and Marketers. Identity is distinct from capabilities — `synergyAgent` is never proof of Vendor/Representative/Marketer identity; all access is server-side. Legacy Representative dashboard/routes/templates remain intact (P8-D5 reaffirmed). |
| **P8-D8** | **Provider-adapter architecture.** Core identity/access, Principal & ownership resolution, provider detection, provider-specific Vendor identity validation and provider integration logic are separate layers; the core depends on no provider internals. **Dokan is the ONLY initially authorized provider**, optional, and must fail safe when absent/inactive/partial. Detection is never proof of a valid Vendor; invalid/deleted Vendor identities fail closed. Future providers (WCFM, WC Vendors, MultiVendorX, YITH, MarketKing, Webkul) are NOT authorized. |
| **P8-D9** | **Standalone Principal entity and delegated administration.** The Principal (business-ownership identity) is a **separate entity from the WordPress System Administrator account**. Single-vendor: a standalone Principal represents the business owner; the System Administrator is initially authorized to administer it; administration may be delegated, but delegation does **not** transfer ownership, revocation does **not** affect ownership/agreements/commissions/financial history, and an administrator change does **not** change the Principal. Ownership, administration and delegation are three separate concepts; administration is Principal-scoped, operation-scoped, revocable and attributable, and the `administrator` role alone never implies unrestricted Principal access. Multivendor Vendor administration stays inside the provider dashboard; no Vendor portal is introduced. **Documentation/architecture direction only — nothing implemented.** |
| **P8-D10** | **Single-vendor Principal cardinality (MVP constraint).** In single-vendor mode exactly **one active Principal exists per site** for the MVP. The architecture must **not** be inherently limited to one Principal: a future path to multiple independent Principals stays open, Principal-scoped APIs take an explicit Principal reference, and no global singleton is hard-coded. No multi-Principal operational complexity in the MVP (no switcher, no aggregation, no multi-Principal administration UI). Does not change the P8-D9 ownership/administration separation; multivendor mode has one Principal per validated Vendor. **Documentation/architecture direction only — nothing implemented.** |

**Effect on P8-D3/P8-D4:** the Vendor portion of P8-D4 is superseded by
P8-D7; the Vendor-facing premise of P8-D3 requires owner clarification
before 8.3. The Representative/Marketer read-only requirement and all
financial prohibitions stand. Full annotation: [DECISIONS.md](./DECISIONS.md).

## 3. Existing capabilities (verified recon, 2026-11-17)

All claims below are file-cited from read-only inspection (spot-verified
in the planning mission). This is the foundation Phase 8 builds on — none
of it is new work.

### 3.1 Vendor/seller

| Capability | Evidence |
|---|---|
| Seller identity gate `synergy_is_user_seller()` = `user_can('synergyAgent')`; cap additive to `representative` + `administrator` roles only | `src/functions.php:276-282`; `src/Core/Identity/Roles.php:106-145,180-182`. **Correction (2026-11-19): this is a CAPABILITY, not a Vendor identity.** Production holders are Representatives and Administrators; Dokan `seller` does not carry it. It cannot discriminate any identity (P8-D7). |
| Vendor-of-record rule: product `post_author` == vendor AND author role in `representative_permitted_admin_roles` | `src/Commercial/Shared/CommercialGateway.php:496-536`. **Correction (2026-11-19): the option call is defective (`C82-DEF-1`) and evaluates empty in production; the rule is single-vendor/admin-catalog shaped and cannot recognize Dokan sellers. Do not use as Principal resolution.** |
| Vendor authority gate (ownership + `userCan('synergyAgent')`) in agreement services | `RepresentativeAgreementService.php:278-286`; affiliates/marketers equivalents. **Correction: capability-based legacy gate, superseded for identity purposes (P8-D7); Principal resolution must be adapter-backed.** |
| Participant-gated self-service REST `sma-commercial/v1`: enrollments, `/me/agreements`, `/me/attribution`, `/me/commissions`, `/marketers/hierarchy` | `CommercialRestController.php` (route table 143-579; `require_participant()` 622-628) — the unaccepted 8.2 portal consumes `/me/agreements` and (new in 8.2) `/me/products`; the other `/me/*` routes still have no UI |
| Legacy vendor product-update API with object-level cross-vendor denial | `src/Management/UpdateProductApi.php:57-127` |
| Representative my-account endpoints + withdraw/verify flows (Phase 1-hardened, P7.5-remediated) | `src/RepresentativeDashboard.php:18-133`; `src/RepresentativeWithdraw.php` |
| Dokan registration-form hooks — guarded since P8.1/CV-8.1 (`function_exists` per call; partial Dokan cannot fatal); Dokan declared nowhere as a dependency; **no adapter layer exists yet (P8-D8)** | `src/Plugin.php:121-124,1076-1245` |

### 3.2 Client/customer

| Capability | Evidence |
|---|---|
| Customer-facing surfaces today: become-a-representative CTA on my-account only | `templates/account/` |
| Order attribution data side (buyer `_customer_user`, vendor post-author) | `CommercialGateway.php:588+`; `src/Commercial/Attribution/OrderInstrumentation.php` |
| Customer portal (any screen/endpoint/route/notification) | **MISSING — nothing exists** |
| True purchaser metric helper | **MISSING** (the `get_customer_total_*` helpers in `src/functions.php:284-552` compute REPRESENTATIVE earnings; no buyer-side metric service exists) |

### 3.3 Frontend / infrastructure

| Asset | Evidence |
|---|---|
| React 18 admin app (MUI + RTK Query + i18next fa/en + RTL via rtlcss + jalali dates), mounts on `#sma-admin-root` in wp-admin only, cap `manage_options` | `frontend-admin/src/`; `src/AdminApp/AdminAppAssets.php:61-176` |
| REST host pattern for participant routes + response envelope | `CommercialRestController.php` |
| AccessManager: capability + nonce gates + resource ownership (only `withdraw_record` type exists) | `src/Core/Access/AccessManager.php:107-218` |
| NotificationEngine (claim-bound; only one Attribution registration today; no portal delivery) | `src/Core/Notifications/NotificationEngine.php:152-356`; `src/Plugin.php:502-507` |
| CommercialGateway persistence/identity helpers; module fail-closed gating (`sma_commercial_modules` default ALL OFF) | `CommercialGateway.php:430-1728,47`; `src/Plugin.php:389-396` |
| Reserved REST namespaces + response envelope conventions | `src/Core/Contracts/ApiMetadata.php:53`; `CommercialRestController.php:21-23` |

## 4. Consolidated Phase 8 scope (proposed application of P8-D1..D6)

### 4.1 WooCommerce My Account — unified portal entry (P8-D4)

- **Proposed:** new plugin-specific my-account endpoints + menu entries
  (per P8-D5); sections rendered/hidden by identity, role, and
  capabilities — client section for authenticated customers, Representative
  section for active representatives, Marketer section for Marketers.
  **Correction (2026-11-19): there is no Vendor section and no Administrator
  section in the Synergy portal (P8-D7).** The Principal a Representative or
  Marketer sees is the **standalone business Principal**, not the current
  WordPress administrator (P8-D9); Principal administration and delegation
  are **not** portal features. Guests see only the standard
  WooCommerce my-account (fail-closed; no anonymous portal access, per
  P8-D2).
- **Proposed:** React used where compatible with the existing
  architecture — a front-host pattern adapted from the proven admin-app
  host (`AdminAppAssets.php`), built with the established npm + Webpack
  pipeline, MUI + RTK Query + i18next (fa/en, RTL-first, jalali dates).
- **Ordinary users never need wp-admin; no separate user-facing
  administration panel is created** (P8-D4).

### 4.2 Vendor portal section — SUPERSEDED 2026-11-19 (P8-D7)

- **Superseded.** Vendors do not use the Synergy My Account portal; they
  use the multivendor provider's own dashboard (initially Dokan only,
  P8-D8). No Vendor section may be built in My Account.
- **Delivered but unaccepted:** the 8.2 implementation delivers a
  `vendor-portal` endpoint, a React Vendor Portal and `/me/products` gated
  by `synergyAgent`; that direction is **NOT ACCEPTED** and its identity
  assumptions are invalid (§3.1 corrections).
- No financial mutation, no settlement action, no payment trigger — all
  remain admin-only (P8-D3 + standing P7 boundary).

### 4.2.1 Corrected portal section — Representatives and Marketers (proposal)

- **Audience:** authenticated Representatives and Marketers only (both
  modes). Clients keep their separate approved audience (P8-D2/8.4);
  Administrators use `wp-admin`; Vendors use the provider dashboard.
- **Proposed views (read-only):** Representative — Principal/business
  context, own agreement status, own supervision summary (marketers), links
  to the legacy Representative pages; Marketer — own enrollment/agreement
  status, supervising Representative context, own read-only assignment
  status where the existing services expose it.
- **Enforcement:** every route resolves identity → Principal → resource
  ownership server-side; a shared capability is never the gate; the
  administrator-wide agreements branch is never reachable.
- **Reuse:** the 8.2 endpoint/asset/React/build infrastructure is retained
  in shape with an identity-neutral name; the vendor-shaped screens and
  `/me/products` are retired/re-scoped. Details and acceptance criteria:
  [p82-scope-correction.md](p82-scope-correction.md) §5, §7, §8.

### 4.3 Read-only financial visibility (P8-D3) — Representative/Marketer (annotated 2026-11-19)

> **Annotation (2026-11-19):** the VENDOR half of the audience is void —
> Vendors do not use the Synergy portal (P8-D7). The Representative/
> Marketer read-only requirement stands, but the 8.3 audience requires
> owner clarification before implementation. Nothing here is implemented by
> corrected 8.2.

- **Proposed read-only views, strictly own-data:** commissions and
  commission statuses; payable and paid amounts; settlement and payment
  history.
- **Proposed enforcement:** participant-gated routes with object-level
  ownership narrowing in services (extends the existing `/me/*` pattern);
  no other user's or vendor's financial data retrievable; no mutation
  routes exist for participants — the P7.5-audited boundary (financial
  writes = `manage_options` only) is preserved byte-identical.
- **Proposed data mapping (implementation detail, to be designed):**
  figures must be derived from the durable journal/settlement records of
  Phases 6–7 with vocabulary-faithful statuses (P75-U3 lesson: never
  invent labels). Exact ledger-read mapping is an open design question
  (§7-T3).

### 4.4 Client portal section (P8-D2)

- **Proposed:** authenticated WooCommerce customer sees a client section
  scoped to their OWN orders (buyer identity `_customer_user`),
  including attribution/commission status where available (§7-T4).
- **Hard exclusions:** no anonymous access; no access via possession of
  an order link alone; no commission/financial data for clients; no
  vendor-capability leakage.

### 4.5 Representative portal integration & Marketer coexistence

- Existing representative My Account endpoints (dashboard, documents,
  verify forms, withdraw list/new/archive) and their templates are
  preserved untouched (P8-D5 reaffirmed by P8-D7). Their current access
  model is the legacy `synergyAgent` capability gate
  (`src/RepresentativeDashboard.php:45,69`) — **left unchanged by this
  correction**; the corrected portal must not alter or replace it.
- Proposed: the portal adds a Representative section linking to and
  complementing the legacy pages (Principal context, agreement status,
  supervision summary), with behavioral parity tracked before any future
  (separately approved) migration.
- **Marketer:** no Marketer My Account page/template exists today
  (verified: no marketer UI in `templates/` or `RepresentativeDashboard`),
  so the Marketer section is new. It must be gated by Marketer identity +
  supervision relationship, never by a shared capability.
- The delivered 8.2 Vendor Portal UI does **not** satisfy Representative or
  Marketer requirements; only its technical host/asset/build layer is
  reusable (§5.5 of the correction record).

### 4.6 Existing notification display (P8-D6)

- **Proposed:** a portal notifications view that DISPLAYS existing
  notifications relevant to the authenticated user — authorization-gated,
  own-data only. No new notification generation, management,
  configuration, or delivery-channel development (deferred to Phase 9).
- Honest limitation: today only one Attribution template/triggers
  registration exists (`src/Plugin.php:502-507`); what a per-user
  "existing notification" list contains at Phase 8 start is minimal —
  see §7-T5.

### 4.7 Dokan optional-integration safeguards (P8-D1)

- **Proposed:** every Dokan call guarded (e.g. `function_exists`
  wrappers) so that missing Dokan produces no fatal error and does not
  disrupt independent plugin functionality; plugin behavior with Dokan
  absent becomes a tested, supported configuration.
- **Proposed scope note:** guarding is required; deeper Dokan portal
  integration is NOT in scope unless separately authorized (§7-T6).
- **Extended 2026-11-19 (P8-D8):** guarding is necessary but not
  sufficient. All provider-specific logic must sit behind a
  provider-neutral adapter boundary; the core must not call `dokan_*`
  outside that adapter. Detection ≠ Vendor validation, and the
  absent/inactive/partial/invalid-vendor states must all fail safely. No
  adapter implementation is authorized.

### 4.8 Legacy interface coexistence (P8-D5)

- All existing legacy pages/templates/routes preserved as-is; new portal
  entries are additive my-account endpoints/menu items. No legacy removal
  or replacement until behavioral parity is demonstrated and separately
  owner-approved. The P75-U2 settlement-lifecycle admin UI is OUT of
  Phase 8 (separate owner decision required, per P8-D5).

## 5. Proposed milestones

The milestone structure 8.1–8.6 proposed on 2026-11-17 is preserved
(evidence-based adjustment: 8.1 now includes the Dokan guards, which
P8-D1 upgraded from "owner decision" to "approved requirement"; 8.2 now
carries the My Account unified-entry requirement P8-D4; 8.5 narrowed to
display-only per P8-D6).

> **Correction (2026-11-19):** 8.2's "Vendor Portal" content is superseded
> by P8-D7/P8-D8 and replaced by the Representative/Marketer portal
> proposal in §8.2 below. The 8.1 foundation remains valid. 8.3's vendor
> audience is annotated in §4.3; 8.4–8.6 are unchanged in scope.

### 8.1 — Portal access & identity foundation

- **Objective:** the authorization/identity backbone every portal section
  uses, plus the Dokan safeguards.
- **In-scope (proposed):** new `AccessManager` resource-ownership types
  (e.g. product/vendor-order/financial-record) with fail-closed semantics;
  portal identity/capability map (client/vendor/representative/
  administrator/guest); fail-closed module registration through the
  Module Manager; Dokan guard wrappers for all current Dokan touchpoints
  (`src/Plugin.php:121-122,1076-1131`).
- **Explicit exclusions:** no new WP roles; no schema changes; no new
  business logic; no legacy changes.
- **Dependencies:** Phases 4–5 (closed); P8-D1.
- **Measurable acceptance criteria (proposed):**
  1. Ownership-suite proves: wrong identity on each new resource type →
     fail-closed denial; guests fail closed.
  2. Dokan-absent simulation: plugin boots and my-account renders with no
     fatal error; Dokan-present path unchanged.
  3. Existing suites (`run-commercial-security.php`, static harness)
     unchanged-green.
- **Required test evidence:** new unit/security suites on PHP 8.2.27 +
  7.4.33; static harness; full unit battery both runtimes.
- **Executed 2026-11-17 (recorded):** `client_order` + `vendor_product`
  resolvers registered fail-closed, `withdraw_record` contract unchanged,
  Dokan guards added. **Annotation (2026-11-19):** `vendor_product` remains a
  technical ownership check mirroring the legacy post-author rule; it is not
  Principal resolution and is adapter-dependent (P8-D7/P8-D8, `C82-DEF-1`).

### 8.2 — Unified My Account and Representative/Marketer Portal MVP (corrected 2026-11-19; proposal only)

> **Status:** the delivered 8.2 "Vendor Portal" is **NOT ACCEPTED**. This
> corrected scope is a **PROPOSAL — CORRECTED 8.2 IMPLEMENTATION NOT
> AUTHORIZED**. Full requirements, reuse/replacement decisions, provider
> contract and acceptance criteria: [p82-scope-correction.md](p82-scope-correction.md)
> §7–§9.

- **Objective:** an identity-aware, read-only portal inside WooCommerce My
  Account for **Representatives and Marketers only**, correct in
  single-vendor and multivendor modes, alongside the legacy Representative
  dashboard.
- **In-scope (proposed):** identity-neutral My Account endpoint + menu
  registration (additive); identity-aware navigation (Representative vs
  Marketer); Representative view (Principal context, own agreements, own
  supervision summary, links to legacy pages); Marketer view (own
  enrollment/agreement status, supervising context); server-side
  Principal/ownership enforcement; provider-neutral mode detection with
  safe degradation; reuse of the 8.2 React host/webpack/i18n/RTL/asset
  layer.
- **Explicit exclusions:** no Vendor portal; no System Administrator portal;
  no `wp-admin` requirement for ordinary users; no separate user-facing
  admin panel; no financial data/mutation (8.3); no client portal (8.4); no
  notification work (8.5); no legacy removal/replacement (P8-D5); no new
  REST namespace; no new WordPress roles or schema changes; no provider
  other than Dokan, and no adapter implementation in this proposal.
- **Replacements (proposed):** `vendor-portal` endpoint slug → identity-
  neutral name; vendor-shaped screens and naming → Representative/Marketer;
  `/me/products` **retired or re-scoped** (Representatives do not own
  products).
- **Dependencies:** 8.1; P8-D2 (client audience unchanged), P8-D5, **P8-D7,
  P8-D8, P8-D9, P8-D10**; owner answers to U1–U9 (§7 of the correction
  record) and PC-Q1…PC-Q6 (§9 of the P8-D10 record).
- **Measurable acceptance criteria (proposed):** see
  [p82-final-proposal.md](p82-final-proposal.md) §H (AC-1…AC-34),
  consolidating the correction record §8 (AC-1..AC-19) — identity-specific
  access, single/multivendor behavior, Representative and Marketer content,
  legacy coexistence, provider absence/failure, server-side authorization
  and cross-owner isolation.
- **Required test evidence:** production-faithful identity fixtures
  (Representative + `synergyAgent`, Administrator + `synergyAgent`, Dokan
  `seller` without it, customer without it); negative access suites at
  transport and callback layers; Cypress component specs; full battery on
  both runtimes. The delivered 8.2 fixtures are **not** acceptable evidence
  for identity correctness ([QA_EVIDENCE.md](../testing/QA_EVIDENCE.md)).

### 8.3 — Read-only financial visibility (vendor + representative)

- **Objective:** P8-D3 implemented safely.
- **In-scope (proposed):** read-only participant services + routes
  (ownership-narrowed) for own commissions/statuses, payable/paid,
  settlement/payment history; portal views with vocabulary-faithful
  statuses; exact ledger mapping designed and reviewed BEFORE
  implementation.
- **Explicit exclusions:** NO mutations or operations via portal views;
  no cross-user/cross-vendor data; no admin settlement UI (P8-D5); no
  financial contract changes; settlement figures exposed only as recorded
  by Phases 6–7 (no computed/invented balances).
- **Dependencies:** 8.2; P8-D3.
- **Measurable acceptance criteria (proposed):**
  1. Financial-isolation suite: cross-user/cross-role financial reads
     fail closed; only own records retrievable.
  2. Read-only proof: route inventory contains no participant
     financial-mutation route; `run-commercial-security.php` and the
     financial suites unchanged-green (no contract drift).
- **Required test evidence:** new isolation suite both runtimes; ALL
  financial suites (`run-commercial-*`, `run-core-financial-*`) green
  both runtimes; static harness.

### 8.4 — Client Portal (own orders)

- **Objective:** P8-D2 implemented safely.
- **In-scope (proposed):** client identity/ownership service
  (order buyer == authenticated customer); client my-account section with
  own-orders view (+ attribution status where available, §7-T4);
  become-a-representative CTA integration.
- **Explicit exclusions:** no anonymous access; no order-link-only
  access; no commission/financial data for clients; no vendor capability.
- **Dependencies:** 8.1; P8-D2.
- **Measurable acceptance criteria (proposed):**
  1. Ownership-enforcement suite: anonymous → fail closed; other
     customer's order → fail closed; order-link-only access → fail
     closed; own orders → visible.
  2. RTL/i18n parity for client screens.
- **Required test evidence:** ownership unit suite both runtimes;
  Cypress component specs; full battery.

### 8.5 — Existing notification display

- **Objective:** P8-D6 display-only surface.
- **In-scope (proposed):** portal notifications view displaying existing,
  user-relevant notifications; authorization-gated; consumes the
  NotificationEngine's EXISTING registrations only.
- **Explicit exclusions:** no new templates/triggers/deliveries; no
  management/configuration; all notification-system development deferred
  to Phase 9.
- **Dependencies:** 8.2/8.4; P8-D6; Phase 4.7 engine.
- **Measurable acceptance criteria (proposed):**
  1. Visibility/authorization suite: only own notifications render; users
     with none render an empty state (no fabricated items — P75-U3
     convention).
  2. No new NotificationEngine registrations (asserted by suite).
- **Required test evidence:** unit suite both runtimes; component specs.

### 8.6 — Hardening & QA

- **Objective:** security/isolation/regression closure + records.
- **In-scope (proposed):** consolidated security & data-isolation suite
  (cross-user, cross-role, guest, ownership); failure-handling tests;
  RTL/i18n audit; legacy-regression confirmation; documentation +
  acceptance record with exact file lists.
- **Explicit exclusions:** no infrastructure installs (missing
  prerequisites → BLOCKED / NOT EXECUTED reporting, never fake-passed).
- **Dependencies:** 8.1–8.5.
- **Measurable acceptance criteria (proposed):** full battery standard of
  the P7.5 mission reproduced (static harness + ALL unit runner scripts
  on BOTH runtimes; Cypress component battery; E2E gate-run self-skip
  contract; PHPUnit integration BLOCKED-reported unless env exists).
- **Required test evidence:** [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md)
  updated with runtime/type/result/limitations per row.

## 6. QA and acceptance requirements (consolidated)

Every criterion is measurable and mapped to evidence; owner acceptance is
a separate explicit decision ([GOVERNANCE.md](../governance/GOVERNANCE.md) §3.4).

| # | Criterion | Proposed verification |
|---|---|---|
| 1 | Cross-user and cross-role data isolation | Dedicated isolation suite (guest/customer/vendor/representative/admin attempts across sections) |
| 2 | Client order ownership enforcement | Suite: anonymous → fail; other customer's order → fail; order-link-only → fail; own → allowed |
| 3 | Vendor/Representative financial data isolation | Suite: no cross-user/cross-vendor financial reads |
| 4 | Read-only financial access; mutation prevention | Route-inventory assertion (no participant mutation routes) + financial-suite regression green |
| 5 | Dokan-present AND Dokan-absent behavior | Guard suite with Dokan absent; Dokan-present path unchanged; note: Dokan-present E2E may be NOT EXECUTED locally (Dokan inactive in test envs — §7-T6) |
| 6 | My Account endpoint & navigation behavior | Endpoint/menu suite per identity; guests unaffected |
| 7 | React compatibility & existing frontend standards | npm + Webpack build; Cypress component battery; no Playwright/Jest as standards |
| 8 | Persian/English localization and RTL | fa/en key parity; RTL mirror build; component-level RTL specs |
| 9 | Legacy interface regression | Existing representative/my-account suites + templates untouched (manifest-verified); behavioral parity tracking begins |
| 10 | Notification visibility and authorization | Own-notifications-only suite; no fabricated items; no new registrations |
| 11 | Security, failure handling, regression | Static security harness; failure-path tests; full battery both runtimes; E2E gate-run contract respected |

Test-standard compliance: missing prerequisites are reported BLOCKED /
NOT EXECUTED with the missing prerequisite named; no Chromium/browser/
dependency/infrastructure installs are performed by agents.

## 7. Unresolved technical questions (explicit — not invented)

| # | Question | Why it matters |
|---|---|---|
| T1 | Exact my-account endpoint slugs, menu ordering, and how the React host mounts inside my-account without disturbing Woo template output | Frontend design detail; must be resolved in the 8.2 design pass |
| T2 | Whether the existing legacy templates' behaviors need a parity matrix before portal link-out (P8-D5 requires parity tracking for any FUTURE migration) | Scope of parity tracking in 8.6 |
| T3 | Exact mapping of "payable/paid amounts" and "settlement/payment history" to durable journal/settlement records (which ledger reads, which statuses) | Must be designed and reviewed BEFORE 8.3 implementation; no invented balances |
| T4 | What attribution status is meaningful to display for CLIENTS on orders with no attribution (engine attributes only some orders) | Determines the client view's empty/default state |
| T5 | What "existing notifications" exist per-user today (engine has one Attribution registration; no delivery handlers) | 8.5's content may be minimal; display-only scope honored |
| T6 | Dokan-present behavior cannot be fully verified in this environment (Dokan inactive in test environments; no isolated WP env) | Dokan-present acceptance will be partially NOT EXECUTED/BLOCKED unless an env is authorized |
| T7 | Which persisted record is authoritative for "Representative belongs to Principal" in single-vendor mode (agreement vendor id = admin, dedicated profile meta, or both)? | Blocks the Principal resolver's source of truth and its fail-closed default (correction record U1) |
| T8 | May a Representative participate under multiple Principals/Vendors? | Determines whether the portal supports a Principal context switch or denies ambiguous contexts (U2) |
| T9 | Are nested Marketers (Marketer parent of Marketer) part of the approved model, given `sma_marketer_hierarchy` allows it? | Determines supervision resolution depth and Marketer visibility scope (U3) |
| T10 | Exact provider-adapter API surface, capability reporting and Dokan version floor | Required before any adapter implementation — which is NOT authorized by this document |

## 8. Explicit exclusions and deferred items

- No financial-contract changes (P74-D1..D4, P7-D05.3, standing P7
  contracts preserved byte-identical); no financial mutations for
  participants.
- No separate user-facing administration panel; no wp-admin requirement
  for ordinary users (P8-D4).
- No legacy removal/replacement (P8-D5); P75-U2 settlement admin UI
  outside Phase 8 (separate decision).
- No new notification generation/management/configuration (Phase 9,
  P8-D6).
- No new WordPress roles (capability-based access only — proposed).
- No database schema changes; any strictly-required change reported
  BEFORE implementation.
- No real payment-provider integration (TestPaymentAdapter remains the
  only adapter).
- No out-of-repo parent-suite remediations; legacy orphan
  (adanfarm-branded) templates unchanged.
- No Phase 9/10 work; deferred tiers (multi-process MySQL verification,
  isolated WP env, credential rotation) remain deferred.
- **No Vendor portal and no System Administrator portal** in My Account
  (P8-D7); no provider adapter implementation and no provider other than
  Dokan (P8-D8); no `synergyAgent`-based identity claims.
- **No `C82-DEF-1` correction** — recorded separately, requires its own
  scope authorization.

## 9. Deliverables and documentation updates (proposed)

Per approved-scope execution: ROADMAP/PROJECT_STATUS/CHANGELOG/QA_EVIDENCE
updated; an acceptance/execution record in `docs/decisions/`; DECISIONS.md
index updated; exact changed-file list; [ARCHITECTURE.md](../architecture/ARCHITECTURE.md)
planned-architecture note kept consistent with the approved decisions.
