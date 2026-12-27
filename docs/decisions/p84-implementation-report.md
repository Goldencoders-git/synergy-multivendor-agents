# Phase 8.4 — Client own-orders surface — Implementation, Verification and Acceptance-Candidate Report

**Status:** IMPLEMENTED — VERIFIED ON BOTH PHP RUNTIMES — **READY FOR OWNER ACCEPTANCE** (no owner acceptance is claimed)
**Date:** 2026-12-01
**Authority:** P8-D2 + the Product Owner authorization to execute Phase 8.4.
**Baselines:** Phase 8.2 and Phase 8.3 are unchanged. No accepted 8.2/8.3
behaviour, test or route was reopened, renamed or repeated.
**Repository:** `wp-content/plugins/synergy-multivendor-agents` (no Git
command was executed; all changes are uncommitted by design).
**Scope:** [p8-scope-proposal.md](p8-scope-proposal.md) §8.4 and §7-T4.
**T4 record:** [p84-t4-client-attribution-status.md](p84-t4-client-attribution-status.md).

---

## 1. Executive summary

Phase 8.4 implements P8-D2 for clients: an authenticated customer can see
**their own orders** in My Account, with the approved factual attribution
status where one exists, plus the existing "Become a Representative" CTA.

The client surface is **independent** of the accepted Representative/Marketer
portal. Plain customers still resolve to `null` in `PortalIdentityResolver`,
and `PortalRestController` still exposes exactly six READABLE routes. The
client route is registered by its own controller, so accepted 8.2/8.3 pins
and tests remain byte-compatible.

Ownership is enforced twice on every read: the buyer id comes from the
authenticated session (never a request value), and each returned order is
re-checked through the accepted Phase 8.1 `client_order` ownership contract.
Anonymous access, another customer's orders, an order-link-only attempt and
an unavailable order store all fail closed.

The payload is the three-field allow-list `order_id`, `order_status`,
`attribution_status`. There is no commission, amount, payment, settlement,
vendor, party, contact, billing or shipping field on the client surface.

**§7-T4 is still an owner-unresolved decision.** The implementation reports
only the factual single distinct non-conflict attribution lifecycle status,
or `null` with an explicit "no attribution record" UI state. No business
label, precedence rule or conflict presentation was invented.

## 2. Approved scope traceability

| Scope item (§8.4) | Status | Implementation | Evidence |
|---|---|---|---|
| Client identity/ownership service (order buyer == authenticated customer) | **DONE** | `ClientIdentityResolver`, `ClientOrderService` | 8.4 suite identity/ownership cases; static pins; live guest/admin probe |
| Client My Account section with own-orders view | **DONE** | `ClientPortal` (`synergy-client`), client bundle app | 8.4 suite host case; Cypress 8/8 |
| Attribution status where available (§7-T4) | **DONE (factual only; T4 unresolved)** | `ClientOrderService::attributionStatus()` + explicit UI state | 8.4 attribution case; T4 record |
| Become-a-representative CTA integration | **DONE** | existing template embedded in the client section; legacy duplicate suppressed | 8.4 CTA cases; static ordering pin |
| No anonymous access | **DONE** | 401 from `require_customer` and the callback | suite + live probe |
| No order-link-only access | **DONE** | no token/secret/order parameter exists; buyer id is session-only | callback source pin + request-scope test |
| No commission/financial data for clients | **DONE** | three-field allow-list; no financial getters/writers | allow-list test; static forbidden-call pins |
| No vendor capability | **DONE** | vendor/`synergyAgent`/`seller` identities excluded; no provider function referenced | identity matrix; provider-free host |

### Acceptance criteria

| AC | Status | Evidence |
|---|---|---|
| **AC1 — ownership enforcement**: anonymous, other-customer and order-link-only access fail closed; own orders visible | **PASS** | 8.4 suite: guest 401, admin/rep/seller/marketer 403, foreign order excluded, spoofed identity array returns `[]`, adversarial request params ignored, own rows returned; live guest 401 + admin 403; Cypress own-order rows |
| **AC2 — RTL/i18n parity for client screens** | **PASS** | en/fa keys for all client strings and attribution statuses; shared i18n bootstrap + language toggle; Cypress asserts `dir=rtl/lang=fa` by default, switching to `ltr/en`, and the RTL CSS mirror enqueue is unit-pinned |

## 3. Implemented functionality

### 3.1 Identity and audience separation

`ClientIdentityResolver` returns a client identity only for an authenticated,
existing user who is **not**:

- an Administrator (`manage_options`),
- a vendor/legacy seller (`synergyAgent` capability or `seller` role),
- a Representative (`synergy_is_user_representative`),
- a Marketer (any `sma_marketer_profile`, active or not).

No capability is treated as ownership proof, and the accepted
`PortalIdentityResolver` was not modified.

### 3.2 Own-order projection

`ClientOrderService`:

- takes the customer id from the resolved identity, and refuses any identity
  whose `userId` is not the current session user (defense in depth);
- reads through `wc_get_orders` (HPOS-safe API) with `customer => $userId`;
- skips guest orders (`customer_id = 0`), foreign orders, malformed objects
  and unreadable references;
- re-checks every retained order through
  `AccessManager::requireResourceOwnership( RES_CLIENT_ORDER, $orderId )`
  using the accepted `ClientOrderOwnershipResolver`;
- returns rows sorted by descending order id;
- fails closed (empty list) when the order API/store is unavailable;
- is read-only by construction (no write call exists).

### 3.3 Attribution status (factual, §7-T4 unresolved)

Conflict-kind records are excluded (fact statements, not claims). Only the
closed lifecycle vocabulary (`attributed`, `voided`, `refund_observed`) is
reportable. Exactly one distinct status is emitted; zero records or more than
one distinct status produce `null`. The UI renders `null` as the explicit
sentence "No attribution record".

### 3.4 My Account host and CTA

- Endpoint: `synergy-client` (`/my-account/synergy-client`), appended menu
  label "My Orders", visible only to resolved clients.
- Mount node: `#sma-client-root`.
- The existing `templates/account/become-a-representative-section.php` is
  rendered once inside the client section. `RepresentativeDashboard`'s legacy
  `woocommerce_after_my_account` render early-returns while
  `ClientPortal::ctaRendered()` is true (per-request deduplication only; no
  hook was removed or reordered).
- `ClientPortalAssets` reuses `build/portal-app`, injects `window.smaClientApp`,
  enqueues only on the client view and adds the `.rtl.css` mirror on RTL sites.

### 3.5 REST surface

- `GET /portal/client-orders` in the existing `sma-commercial/v1` namespace.
- READABLE only; one route; `require_customer` permission callback.
- No request parameter influences scope; a request carrying another customer
  id or order id is ignored.
- Errors: 401 `unauthenticated`, 403 `no_client_identity` (both fail closed).

### 3.6 Frontend

- The existing `frontend-portal` bundle now dispatches to `PortalApp` for
  `#sma-portal-root` and to `ClientPortalApp` for `#sma-client-root`.
- `client/config.js`, `client/api.js`, `client/ClientPortalApp.jsx` are
  read-only; the client never authorizes locally and never computes a
  financial value.
- en/fa keys were added for the client title, columns, empty state, privacy
  note, explicit no-attribution state and the three lifecycle statuses.

## 4. Created, modified and deleted files

### Created

| Path | Purpose |
|---|---|
| `src/Portal/ClientIdentityResolver.php` | Client audience resolution with explicit exclusions |
| `src/Portal/ClientOrderService.php` | Own-order projection + factual attribution status |
| `src/Portal/ClientPortalRestController.php` | Single READABLE client route + customer gate |
| `src/Portal/ClientPortalAssets.php` | Scoped client assets, `smaClientApp`, RTL mirror |
| `src/Portal/ClientPortal.php` | `synergy-client` endpoint, menu, mount, CTA render/dedup |
| `frontend-portal/src/client/config.js` | Client runtime config (`smaClientApp`) |
| `frontend-portal/src/client/api.js` | Read-only client transport (`/portal/client-orders`) |
| `frontend-portal/src/client/ClientPortalApp.jsx` | Client own-orders UI |
| `tests/unit/run-p84-client.php` | WP-free 8.4 suite (12 cases) |
| `tests/unit/support/p84-client-stubs.php` | Order/identity/template stubs for the suite |
| `cypress/components/client-portal.cy.jsx` | Client component spec (8 cases) |
| `cypress/support/mountClient.jsx` | Client component mount helper |
| `docs/decisions/p84-t4-client-attribution-status.md` | T4 factual treatment record |
| `docs/decisions/p84-implementation-report.md` | This report |

### Modified

| Path | Change |
|---|---|
| `src/Plugin.php` | Boots `ClientPortal` after `AgentPortal`; registers `ClientPortalRestController` inside the existing `rest_api_init` closure |
| `src/RepresentativeDashboard.php` | Early-return when `ClientPortal::ctaRendered()` (duplicate CTA suppression) |
| `frontend-portal/src/index.js` | Dispatches to `PortalApp` / `ClientPortalApp` by mount node |
| `frontend-portal/src/i18n/en.json` | Added `client.*` + `attributionStatus.*` keys |
| `frontend-portal/src/i18n/fa.json` | Same keys with Persian parity |
| `tests/security-phase1-static.php` | 41 Phase 8.4 static assertions (539 → 580) |
| `DECISIONS.md` | Phase 8.4 record P84-1…P84-5 |
| `docs/decisions/open-decisions.md` | Phase 8.4 section; T4 explicitly unresolved |
| `ARCHITECTURE.md` | 8.4 architecture record; runner count |
| `ROADMAP.md` | 8.4 execution record/status |
| `PROJECT_STATUS.md` | 8.4 current status; stale gate lines updated |
| `CHANGELOG.md` | 8.4 change record |
| `QA_EVIDENCE.md` | 8.4 battery evidence |
| `build/portal-app/**` | Regenerated production bundle (new JS hash; CSS mirror unchanged) |

### Deleted

None. No legacy endpoint, template, hook or file was removed.

## 5. Backup and integrity verification

- **Backup directory:** `D:\wamp64\www\wordpressProjects\_backups\p84-client-20261201-120015`
- **Coverage:** every pre-existing file this mission intended to edit,
  including the generated `build/portal-app/**` artifacts.
- **Manifest:** `SHA256-MANIFEST.csv` (path + SHA-256 per file).
- **Files covered:** 35.
- **Verification before any edit:** every manifest row was hashed in the live
  source tree **and** in the backup copy; both hashes matched the recorded
  value for every row. Result: **`FILES=35 BAD=0`**.
- No edit was made before that verification completed. After edits, source
  files naturally differ from the manifest (that is the purpose of the
  backup); the verified record proves the pre-change state is recoverable.

## 6. Exact test results

All PHP suites below were executed on **PHP 8.2.27** and **PHP 7.4.33**.

| Suite | Command | PHP 8.2.27 | PHP 7.4.33 |
|---|---|---|---|
| Phase 8.4 client isolation | `php tests/unit/run-p84-client.php` | **12/12 PASS** | **12/12 PASS** |
| Static security harness | `php tests/security-phase1-static.php` | **580/580 PASS** | **580/580 PASS** |
| Phase 8.1 access | `php tests/unit/run-p81-access.php` | **22/22 PASS** | **22/22 PASS** |
| Phase 8.2 portal | `php tests/unit/run-p82-portal.php` | **37/37 PASS** | **37/37 PASS** |
| Phase 8.2 Principal | `php tests/unit/run-p82-principal.php` | **17/17 PASS** | **17/17 PASS** |
| Phase 8.2 Dokan adapter | `php tests/unit/run-p82-dokan-adapter.php` | **5/5 PASS** | **5/5 PASS** |
| Phase 8.3 financial | `php tests/unit/run-p83-financials.php` | **15/15 PASS** | **15/15 PASS** |
| Commercial security | `php tests/unit/run-commercial-security.php` | **16/16 PASS** | **16/16 PASS** |
| Commercial Woo lifecycle | `php tests/unit/run-commercial-woo-lifecycle.php` | **8/8 PASS** | **8/8 PASS** |

Frontend and live verification:

| Check | Command | Result |
|---|---|---|
| Production build | `npm run build` | **PASS** — `sma-portal` emitted `js/sma-portal.c9ef92195a58baf45dc7.js`, `css/sma-portal.4c8b9564911e4e329719.css`, `css/sma-portal.rtl.css`; admin build cached/unchanged |
| Portal ESLint | `npx eslint frontend-portal` | **PASS, exit 0** |
| Client component spec | `npx cypress run --component --spec cypress/components/client-portal.cy.jsx` | **8/8 PASS** |
| Full component battery | `npm run test:cypress:component` | **199/199 PASS across 31 specs** (191 prior + 8 new client cases) |
| Live read-only probe | `wp eval-file` on WP 7.1.5 / WooCommerce 10.4.3 / PHP 8.2.27 | All five classes load; client route registered; six accepted routes unchanged; guest **401** `unauthenticated`; administrator **403** `no_client_identity` |

> `portal-screens.cy.jsx` remains **22/22**, confirming the accepted
> Representative/Marketer portal UI is unchanged by the additive client
> surface.

## 7. Security and Principal-isolation evidence

1. **Anonymous** — `require_customer` returns 401 before any data read; live
   probe confirms 401.
2. **Administrator separation** — `manage_options` resolves to no client
   identity; the gate and callback both return 403 (`no_client_identity`);
   live probe confirms 403. Administrator capability is never ownership.
3. **Vendor / legacy seller** — `synergyAgent` capability or `seller` role is
   excluded; no provider function is referenced by the client surface.
4. **Representative / Marketer** — both retain their own accepted portal;
   plain customers still resolve to `null` in `PortalIdentityResolver`, so the
   accepted six-route inventory and its tests are unchanged.
5. **Other customers** — the store query is buyer-scoped and every row is
   re-checked through the 8.1 `client_order` contract; a seeded foreign order
   is excluded in the suite.
6. **Order-link-only** — the route accepts no order id, token or secret; the
   callback ignores request parameters, and an adversarial request naming
   another customer/order returns only the session user's row.
7. **Spoofed identity** — a forged identity array whose `userId` differs from
   the session user yields `[]`.
8. **Unavailable store** — a null/unreadable order store yields `[]`; no
   guessed or fabricated orders.
9. **Payload allow-list** — every row has exactly `order_id`,
   `order_status`, `attribution_status`; no commission/amount/payment/vendor/
   party/contact/billing/shipping key exists. The service source contains no
   billing/shipping getter and no commission/payment writer.
10. **Principal model** — the client surface has no Principal selector and no
    cross-Principal dimension: an order is scoped by its buyer. The accepted
    Principal layer, grants and delegation are untouched; no new Principal
    record, grant or delegation was created.
11. **CTA integration** — only presentation deduplication; no hook removal,
    no authorization change, no new endpoint for the CTA.

## 8. Regression results

- Accepted 8.1, 8.2 and 8.3 suites are green on both runtimes (table above).
- The six READABLE Representative/Marketer routes and
  `require_participant` remain pinned and unchanged.
- The portal component spec is 22/22; the full component battery is
  199/199 across 31 specs.
- No legacy endpoint, template, hook or Representative flow was modified
  except the documented CTA deduplication early return.
- The known pre-existing `run-admin-app-rest.php` 18/19 failure (missing
  `SMA\AdminApp\PrincipalAdminApi` require) was **not** re-run in this mission;
  no file in that failure path is part of the 8.4 change set. It remains a
  pre-existing harness defect recorded from 8.3, not an 8.4 regression.
- The full commercial/financial battery was not re-executed in this mission
  (no commercial/financial module was modified); the commercial security and
  Woo lifecycle suites were re-run green on both runtimes as a spot check.

## 9. Remaining blockers and deferred obligations

**Blockers for the approved 8.4 scope:** none.

Deferred / environment-dependent (none of these is an 8.4 code defect):

- **§7-T4 remains owner-unresolved.** The factual delivery is complete; the
  customer-facing attribution policy still requires an owner decision
  ([record](p84-t4-client-attribution-status.md)). This is recorded, not
  invented.
- **Cypress E2E** for the client surface: **NOT EXECUTED** — no authorized
  `SMA_E2E_BASE_URL`; E2E specs self-skip and are never counted as passing.
- **Live positive client read:** the live probe could not exercise a positive
  read because the live database exposed no `customer`-role account, and this
  mission deliberately created no account/data. The positive path is covered
  by the WP-free suite and the Cypress component spec.
- **Dokan-present acceptance:** Dokan is inactive on the live site; no
  activation was performed (unchanged from 8.2/8.3).
- **P7 durable journal schema** on the live stack: unchanged; 8.3 financial
  reads still fail closed as recorded.
- **8.2 AC-16** live legacy-link HTTP battery: unchanged/NOT EXECUTED.
- **8.2 A10/A11** and general delegation/emergency access: unchanged
  deferred/unauthorized.

## 10. Verdict

**READY FOR OWNER ACCEPTANCE.**

Phase 8.4 was implemented within its approved scope, verified on both PHP
runtimes, covered by unit, static-security and Cypress component evidence,
and exercised by a live read-only probe. No accepted 8.2/8.3 behaviour was
reopened. §7-T4 is explicitly preserved as an owner decision and was not
invented. This report does not claim Product Owner acceptance.
