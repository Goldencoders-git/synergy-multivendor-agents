# Phase 8.2 — Representative / Marketer Portal MVP — Final Correction, Verification and Closure Report

**Status:** CORRECTIONS IMPLEMENTED · PRINCIPAL BLOCKERS CLOSED (2026-11-28) · RUNTIME VERIFIED · **NOT OWNER-ACCEPTED**
**Closure date:** 2026-11-26 · **Principal closure pass:** 2026-11-28
**Scope authority:** Product Owner authorization for the Phase 8.2 Final Correction, Verification and Closure mission, plus the 2026-11-28 Phase 8.2 Principal blocker-closure mission (P-01…P-08); supersedes the earlier implementation report as the authoritative Phase 8.2 record.
**Repository:** `wp-content/plugins/synergy-multivendor-agents` (no Git command was executed)

---

## 1. Executive summary

This mission closed the outstanding Phase 8.2 correction work in one consolidated pass. It did **not** redesign
the portal and did **not** invent any business rule. It added the two approved BIZ-D021 enforcement seams that were
previously missing — a Marketer **access type** (Online/Offline) service and a **customer-assignment** service — wired
them into the existing Principal-scoped read-only portal, and re-verified the whole stack against a real WordPress
installation and the existing test suites.

The portal remains additive, read-only and Principal-scoped. The REST surface is now **five** read-only routes in the
existing `sma-commercial/v1` namespace: `context`, `agreements`, `supervision`, `orders` and the new Offline-Marketer
`customers` contact route. No write route was added. No Vendor portal was introduced.

The **2026-11-28 Principal closure pass** then implemented the approved P-01…P-08 decisions and closed the two
acceptance criteria that were previously blocked. A durable Core-owned Principal record now exists, exactly one
active P0 per site is enforced at storage and lifecycle level, Administrator–Principal authorization is explicit and
audited, an authorized-only context switcher revalidates every selection server-side, and legacy mapping is
deterministic, idempotent and non-destructive. AC-2 and AC-5 are now **PASS**; AC-34 remains **PASS** with the new
Principal-scoped negative fixtures.

| Result class | Count | Notes |
|---|---|---|
| AC satisfied (PASS) | 33 of 34 | all except AC-16 |
| AC blocked by unresolved owner decisions | 0 of 34 | AC-2/AC-5 closed by P-01…P-08 |
| AC not executed | 1 of 34 | AC-16 (live legacy-link HTTP resolution) |
| AC failed | 0 | — |
| New/updated portal PHP cases | 37 / 37 PASS | 29 existing + 8 BIZ-D021 cases |
| Principal PHP cases | 17 / 17 PASS | `tests/unit/run-p82-principal.php` |
| Real-Dokan adapter scenarios | 5 / 5 PASS | one child process per scenario |
| Static security assertions | 526 / 526 PASS, 0 failures | 510 → 526 (per-PHP-file credential tripwire under `src/`) |
| Real WordPress runtime checks (portal) | 39 / 39 PASS, 0 FAIL | single-vendor site, fixture cleanup 0/0 |
| Real WordPress runtime checks (Principal) | 29 / 29 PASS, 0 FAIL | transactional, rolled back; live DB left clean |
| Principal Cypress component tests | 3 / 3 PASS | authorized-only list, claim, forged-context rejection |
| Full Cypress component suite | 185 / 185 PASS | Electron, executed this pass |
| Cypress E2E | 0 executed | no authorized E2E environment → **NOT EXECUTED / BLOCKED** |
| Dokan-present runtime acceptance | 0 executed | Dokan not active on the live site; not activated → **NOT EXECUTED / BLOCKED** |

**Verdict:** **NOT READY FOR OWNER ACCEPTANCE** — no acceptance criterion is blocked by a Principal decision any
more, but Dokan-present live acceptance and Cypress E2E remain **NOT EXECUTED** because no authorized environment
exists, and AC-16's live legacy-link battery was not run. Everything that can be implemented without inventing
business decisions is implemented and verified. Details are in §5–§13 and §22.

**Owner acceptance is not claimed.**

---

## 2. Authoritative scope and method

- One consolidated closure mission; no sub-phase reports were emitted before this one.
- Settled owner decisions were treated as binding: `BIZ-D020` (Principal transition) and `BIZ-D021` (Online/Offline
  Marketer access, privacy and assignment).
- `BIZ-D021` explicitly “does not invent a UI or field schema”; `docs/domain/customer-management.md` §12 forbids
  inventing a customer entity, schema, migration, endpoint, UI, duplicate-matching key, reassignment approval rule or
  conflict-resolution rule. Those remain OPEN and are not fabricated here.
- No Git command of any kind was run. Change detection was performed by content hashing against a pre-change backup
  manifest.
- Every affected existing file was backed up outside the source tree **before** modification; the manifest was
  verified before edits and re-verified after (see §10).
- Existing approved environments only: the local WordPress 7.1.5 site, WP-CLI, PHP 8.2.27, Node/Cypress 15.17.0 and
  installed browsers. Nothing was installed and no infrastructure was changed.
- A skipped or blocked check is never reported as a pass.

### 2.1 Environment used

| Component | Value |
|---|---|
| WordPress | 7.1.5 (`wp_get_environment_type() = local`) |
| Site | `blog_id=1`, `home_url() = http://projects.test` (also reachable at `http://localhost/`) |
| WooCommerce | 10.4.3 (active) |
| Plugin under test | `synergy-multivendor-agents` (active) |
| Dokan on disk | `dokan-lite` and `dokan-develop` directories (both declare Plugin Name “Dokan”, version 4.2.4) |
| Dokan runtime state | **not active / not bootstrapped** — `DOKAN_PLUGIN_VERSION` absent, `dokan_get_seller_id_by_order()` absent |
| PHP | 8.2.27 |
| WP-CLI | `D:\wp-cli\wp.bat` |
| Cypress | 15.17.0 |
| Browsers | Chrome 158.0.8127.88, Edge 158, Firefox Developer Edition 162 |

---

## 3. What changed in this closure pass

### 3.1 Added — Marketer access type (`src/Portal/MarketerAccessMode.php`)

Server-side Marketer type with a privacy-safe default.

| Aspect | Behaviour |
|---|---|
| Storage | user meta `sma_marketer_access_mode` = `online` or `offline` |
| Default | absent, empty, unknown or malformed value → **Online** (no contact access) |
| Setter | only a **supervising Representative** of an **active** Marketer may set the type |
| Refusals | administrator (`manage_options`), non-Representative, non-supervising Representative, suspended/inactive Marketer, invalid mode |
| Audit | append-only `sma_marketer_access_mode_history` with `from`, `to`, `actor`, `at`, `reason`; repeating the current type is a no-op |
| Immediate effect | `allowsContact()` reads the current stored type on every call; no cache |

Public surface: `mode()`, `isOffline()`, `allowsContact()`, `setMode()`, `history()`. Error codes:
`invalid_mode`, `invalid_party`, `not_representative`, `not_active_marketer`, `not_supervisor`, `persist_failed`.

### 3.2 Added — Customer assignment (`src/Portal/CustomerAssignmentService.php`)

A trusted-internal, API-only enforcement seam for operational customer responsibility. No administration screen or
approval workflow was invented, because those remain OPEN in `customer-management.md` §12.

| Aspect | Behaviour |
|---|---|
| Storage | user meta `sma_customer_primary_marketer` on the **customer** user: `marketer`, `principal` (PrincipalRef key), `at`, `actor` |
| History | append-only `sma_customer_assignment_history` with action, Marketer, previous Marketer, Principal key, actor, timestamp, reason |
| Operations | `assign()` (initial or reassignment), `revoke()`, `takeBack()`, `current()`, `assignmentsForMarketer()`, `history()` |
| One current primary | assignment is a single current record; reassignment replaces it immediately |
| Reassignment | records a `revoked` entry for the previous Marketer and a `reassigned` entry for the new one; the previous Marketer loses access immediately |
| Authorization | only the supervising Representative of an active Marketer may assign; administrator, other Representatives and guests are refused |
| Cross-Principal | an existing assignment cannot be transferred into another Principal (`principal_mismatch`) |
| Customer guard | administrators, Representatives, `synergyAgent` holders and Marketers cannot be treated as customers |
| No commercial mutation | never edits orders, attribution, commissions or order status; proven by unit test |
| Revocation/take-back | both clear the current record immediately and append history |

Error codes: `invalid_party`, `not_representative`, `not_active_marketer`, `not_supervisor`, `not_customer`,
`principal_mismatch`, `persist_failed`.

### 3.3 Modified — `src/Portal/PortalDataService.php`

- Injects `MarketerAccessMode` and `CustomerAssignmentService` (optional constructor arguments, so existing call sites
  remain valid).
- `contactAccess( $identity )` derives contact permission server-side: **Marketer + Offline only**.
- New `customers( $identity, PrincipalRef $principal )` returns only the union of:
  - customers explicitly assigned to this Marketer **under this Principal**; and
  - customers whose order is attributed to this Marketer **under this Principal**.
- The two sources are evaluated independently; neither implies the other. Each row is tagged
  `source = assigned | attributed | assigned_and_attributed`.
- Contact projection is a strict allow-list: `customer_id`, `name`, `email`, `phone`,
  `address{line1,line2,city,state,postcode,country}`. No order, commission, balance, payout, settlement, terms or
  financial field exists in the payload.
- Helpers `orderCustomerId()`, `isCustomerAccount()`, `contactRow()`, `userMeta()`; customer accounts exclude
  administrators, Representatives, `synergyAgent` holders and Marketers.
- Marketer supervision payload now reports the **current** access mode and contact flag instead of a hard-coded
  `online` / `false`.

### 3.4 Modified — `src/Portal/PortalRestController.php`

- Added the fifth read-only route `GET /portal/customers`, registered in the existing namespace with
  `WP_REST_Server::READABLE` and `permission_callback => require_participant`.
- Callback denies any non-Marketer with **403 `not_a_marketer`** and any Marketer without server-side contact access
  with **403 `contact_not_permitted`** — including an **Online Marketer who has customers assigned**.
- The route accepts no customer/principal parameter; scope is derived from the authenticated identity.

### 3.5 Modified — tests

- `tests/unit/support/commercial-wp-stubs.php`: order stub now carries a customer id and `get_customer_id()`;
  `sma_commercial_seed_order()` accepts an optional customer id.
- `tests/unit/run-p82-portal.php`: added 8 BIZ-D021 cases and fixtures (customers 60–63, order customer ids 60/61);
  route-count pin updated to five. Result **37/37**.
- `tests/security-phase1-static.php`: route pin updated to five; read-only pins updated to permit the Offline contact
  surface while still forbidding order contact getters; new pins for the access-mode default/audit/administrator
  refusal and the assignment uniqueness/history/no-commercial-mutation rules. Result **510/510** (2026-11-26 pass;
  526 after the Principal pass — §10.1).

### 3.6 Deliberately unchanged in the 2026-11-26 pass

> **Note (2026-11-28):** the Principal closure pass below changed persistence, cardinality enforcement and P0
> resolution. The PrincipalRef **wire shape** and the commercial/financial semantics remain unchanged.

- Principal persistence, cardinality enforcement, P0 resolution and `PrincipalRef` wire shape *(superseded for
  persistence/cardinality/resolution by §3.7; wire shape still unchanged)*.
- Representative agreement `vendor` semantics and Marketer agreement `vendor` semantics.
- Any order, commission, attribution, checkout or financial service.
- The frontend (no UI change was required: the new route is API/data-layer only in this pass).
- The legacy Representative surface.

### 3.7 Added/modified — Principal closure pass (2026-11-28)

| Area | Change | Files |
|---|---|---|
| Durable identity | Principal value object, repository contract + WP repository, schema installer | `src/Core/Principal/Principal.php`, `PrincipalRepositoryInterface.php`, `WpPrincipalRepository.php`, `PrincipalSchemaInstaller.php` |
| Lifecycle/cardinality | controlled P0 bootstrap, idempotent Vendor ensure, revalidation, audit | `PrincipalLifecycleService.php` |
| Authorization | explicit association, `claim`, `grant`, `revoke`, context, operations | `PrincipalAccessService.php` |
| Legacy mapping | deterministic idempotent scan/report, ambiguity, no history rewrite | `LegacyPrincipalMapper.php` |
| Admin REST | 9 routes in `sma-admin/v1` registered inside the existing callback | `src/AdminApp/PrincipalAdminApi.php`, `src/AdminApp/AdminRestApi.php` |
| Portal wiring | persisted P0/Vendor resolution; backwards-compatible constructor | `src/Portal/PrincipalResolver.php`, `src/Portal/PortalRestController.php`, `src/Plugin.php` |
| Frontend | authorized-only provider + header switcher, `X-SMA-Principal`, i18n | `PrincipalContext.jsx`, `PrincipalSwitcher.jsx`, `client.js`, `smaAdminApi.js`, `AppShell.jsx`, `index.js`, `config-runtime.js`, `en.json`, `fa.json` |
| Tests | Principal PHP suite, in-memory repository/stub, Cypress component + env-gated E2E | `run-p82-principal.php`, `InMemoryPrincipalRepository.php`, `principal-option-stub.php`, `principal-switcher.cy.jsx`, `13-principal-switcher.spec.cy.js` |
| Docs | decision record + index/register/architecture/report updates | `p82-principal-decisions.md`, `DECISIONS.md`, `open-decisions.md`, `p8-d9…`, `p8-d10…`, `portal-and-authorization.md`, `ARCHITECTURE.md`, this report |

---

## 4. Security model (unchanged, re-verified)

```
REST request
  └─ permission_callback: require_participant()        → 401 guest
       └─ current user id (gateway)
            └─ PortalIdentityResolver::resolve(userId) → null → 403 no_identity
                 └─ PrincipalResolver::resolve(identity, userId)
                      ├─ ok  → PrincipalRef
                      └─ deny→ 403 <typed reason>
                           └─ PortalDataService::*(identity, principal)
                                └─ Principal-scoped, read-only payload
```

- Identity is never proven by `manage_options`, `synergyAgent`, provider presence or a Dokan `seller` role.
- Principal resolution is per request; there is no Principal singleton, session Principal or client-supplied
  principal/vendor/party parameter.
- Single-vendor Principal key is `single_vendor:site:<blog_id>` — site-scoped, not an administrator user id.
- Multivendor Principal is derived from the actor’s validated agreement/ vendor chain; zero candidates, multiple
  candidates and invalid vendors fail closed.
- Every portal read class remains free of write calls; the only contact reads are behind the Offline Marketer gate.
- **Admin Principal surface (2026-11-28):** every Principal route re-resolves the actor's explicit association
  server-side; `manage_options` is only the transport gate, and a client-supplied `X-SMA-Principal` value is
  revalidated rather than trusted. See §21.3–§21.4.

---

## 5. Section A — the eleven Offline Marketer rules

The mission asked for all eleven BIZ-D021 contact/assignment rules. Nine are enforced in the read-only MVP and
verified by executed tests; two require workflows/field rules that are explicitly OPEN and are therefore **BLOCKED**,
not silently claimed.

| # | Rule | Implementation / evidence | Status |
|---|---|---|---|
| A1 | Offline Marketer contact only for **attributed or explicitly assigned** customers | `PortalDataService::customers()` unions `assignmentsForMarketer()` and attributed orders; unit `testOfflineContactAccessIsAssignedOrAttributedOnly`; runtime check (assigned customer only, unrelated phone absent) | **PASS** |
| A2 | **Online** Marketer never gets contact, even if assigned | `contactAccess()` requires Offline; REST returns 403 `contact_not_permitted`; unit `testOnlineMarketerIsDeniedContactEvenWhenAssigned`; runtime check | **PASS** |
| A3 | Assignment and attribution are **separate** concepts | Independent union and independent `source` tag; assignment never creates attribution; attribution never creates an assignment record | **PASS** |
| A4 | **One current primary** responsible Marketer | Single `sma_customer_primary_marketer` record; `current()` returns one; reassignment replaces it; unit `testReassignmentRevokesPreviousContactImmediatelyAndAudits`; runtime check | **PASS** |
| A5 | Assign / reassign / revoke / take-back take effect **immediately** | No cache; each call re-reads the current record; unit and runtime checks show access appears/disappears within the same request cycle | **PASS** |
| A6 | Every assignment event records **actor + timestamp** (and reason) | Append-only history with `actor`, `at`, `reason`, action, Marketer, previous, Principal key; unit and runtime assertions | **PASS** |
| A7 | Reassignment **revokes the old** Marketer and grants the new one only approved operational access | `revoked` + `reassigned` entries; old Marketer’s contact list becomes empty immediately; new Marketer sees only the assigned/attributed customer; runtime checks | **PASS** |
| A8 | Assignment never implies **order edit / cancel / financial mutation** | Assignment service contains no order/attribution/commission write; unit `testAssignmentDoesNotMutateAttributionOrOrder` compares attribution, commission and order status before/after | **PASS** |
| A9 | Original creator / historical **attribution unchanged** | Reassignment does not rewrite attribution or commission; same unit test; runtime history shows attribution untouched | **PASS** |
| A10 | Customer contact/address correction proposals require **Representative approval + audit** | No correction-proposal workflow or field rules exist; `customer-management.md` §12 and `BIZ-D021` leave the exact field-level rules/approval UI OPEN. The portal is read-only, so an unapproved correction cannot be performed through it, but the proposal/approval mechanism itself is not implemented | **BLOCKED** |
| A11 | **Customer self-service** changes with history | Customer self-service remains Phase 8.4 scope; the portal has no customer-write path and no customer self-service route. `customer-management.md` keeps the workflow OPEN | **BLOCKED** (deferred by approved scope) |

A10/A11 are not acceptance failures of the read-only privacy boundary; they are honest gaps that cannot be closed
without inventing the workflows the owner has not approved. They are repeated in the blocker register (§13).

---

## 6. Section B — Principal behaviour: approved vs current status

The approved behaviour is not relabelled as undecided, and no Principal architecture was invented.

### 6.1 Approved and binding (BIZ-D020 / P8-D10)

| # | Approved behaviour | Current implementation |
|---|---|---|
| B1 | **P0** (single-vendor Principal) remains **active** after a multivendor provider becomes active | Single-vendor resolution remains available; the portal does not deactivate P0 when Dokan appears |
| B2 | Exactly **one active P0** on a single-vendor site | Persisted P0 `single_vendor:site:<blog_id>`; controlled bootstrap; `active_scope` + `uq_active_single_vendor` enforce one active P0 (P-02). **RESOLVED 2026-11-28.** |
| B3 | Each valid Vendor is an **independent Principal**; never converted to/from P0 | Multivendor key is `provider:dokan:<vendorId>`; no conversion code exists |
| B4 | Dokan disabled → site returns to **single-vendor** mode, P0 active, Vendor history preserved, Vendor-scoped access denied | Adapter `available/operational = false`; single-vendor Principal resolves; no fallback to `synergyAgent`; no deletion code |
| B5 | Dokan re-enabled → Vendor identity **revalidated before access**; no automatic re-binding | Adapter requires both Dokan helpers; validation checks the live user and non-empty store payload; stale/deleted vendors fail closed |
| B6 | Individual Vendor deactivated/removed → access denied, history preserved, no P0 conversion | Validation fails closed for deleted/empty store; no conversion or deletion path |
| B7 | P0 activity must not create **cross-Principal** access to Vendor data | All reads are filtered by the resolved Principal; two-vendor negative fixture passes |
| B8 | Principal model is **extensible** beyond Dokan | Provider access is isolated behind `ProviderAdapterInterface` / `DokanProviderAdapter`; no Dokan call outside the adapter |

### 6.2 Technical decisions — status after the 2026-11-28 Principal pass

| ID | Open technical/business decision | Status after 2026-11-28 |
|---|---|---|
| OPEN-09 | Principal creation and persistence model (storage shape, creation policy, lifecycle record) | **RESOLVED — P-01/P-02**: durable Core-owned table; controlled P0 creation; storage-level cardinality |
| OPEN-10 | Delegation data model and permission boundaries | **PARTIALLY RESOLVED — P-04/P-07/P-08**: explicit association, audited claim and revocation; general delegation/emergency access/onward re-delegation remain **OPEN** |
| OPEN-11 | Mapping legacy WP-user-bound agreements/attribution/commissions to Principals without rewriting history | **RESOLVED — P-06**: deterministic idempotent evidence mapping; ambiguous reported, never guessed; history not rewritten |
| OPEN-12 | Multi-Principal authorization details / per-Principal context selection | **RESOLVED for Phase 8.2 — P-05**: authorized-only Administrator switcher; server-side revalidation; no general multi-Principal UX |
| OPEN-22 | Vendor revalidation mechanics, evidence, audit record and failure handling | **RESOLVED for Phase 8.2 — P-03**: persisted state, deny unless valid, lifecycle audit, no automatic re-binding |
| PC-D1 | Enforcement mechanism for "exactly one active single-vendor Principal" | **RESOLVED — P-02**: lifecycle rejection + `active_scope` unique index |

**Important:** B1–B8 are approved behaviour, not open questions. The remaining blockers are the *general delegation*
mechanics (OPEN-10 remainder), plus the environment/workflow items tracked in §15. The persistence, mapping,
selection and Phase 8.2 revalidation mechanics are implemented and verified.

### 6.3 Agreement `vendor` mapping note

Repository evidence shows representative agreements use the provider vendor id, while Marketer agreements store the
Representative id (or the vendor id depending on sponsor type). A naive `vendor <= 0 ⇒ P0` rule would invent an
unmapped identity and risk widening access, so the legacy records were deliberately left unchanged. **P-06
(2026-11-28)** adds a separate deterministic mapping table that records `mapped`/`unmapped`/`ambiguous` evidence
without rewriting the legacy record; ambiguity is reported, never guessed. The current cross-check can still
false-deny in some representative-sponsored Marketer cases; that is fail-closed, not an access leak, and the mapper
surfaces it as `unmapped`/`ambiguous` rather than inventing a Principal.

---

## 7. Section C — commission-visibility conflict resolved by chronology

### 7.1 Chronology (earlier → later)

1. `docs/decisions/p82-final-proposal.md` (earlier proposal) assigns read-only financial visibility — including
   commissions/balances/settlement history — to **Phase 8.3**, and its portal responses exclude financial amounts.
2. The later Product Owner-authorized Phase 8.2 mission explicitly **permits a narrow Marketer order/commission
   visibility** for the Marketer’s own attributed orders.
3. `BIZ-D021` (Accepted) then states that an Online Marketer may see “only their own attributed orders and the
   approved limited order/commission fields” and records that the exact field list is an
   implementation/configuration detail which “do[es] not reopen the privacy boundary.”
4. This closure pass implements only the **narrowest** allow-list consistent with (2) and (3).

### 7.2 Resolution

The later, more specific authorization prevails over the earlier proposal’s general 8.3 deferral. The narrowest
interpretation is the implemented allow-list:

| Allowed to the Marketer (own attributed orders only) | Explicitly excluded |
|---|---|
| `order_id` | balances |
| `order_status` | payouts |
| `commission_id` | settlements |
| `commission_base` | ledgers |
| `commission_amount` | rates or contract `terms` |
| `commission_status` | other Marketers’ orders or customers |
| | customer contact/address/phone |

This is **not** commission management: no commission is created, edited, approved, paid or settled, and no financial
workflow was added. The conflict is therefore resolved without expanding Phase 8.2 into Phase 8.3.

Residual: AC-15’s absolute wording (“no financial amounts”) is read together with this explicit mission carve-out.
The exception is disclosed as residual risk R8 so the owner can confirm or revoke it.

---

## 8. Section D — Cypress E2E environment check

| Check | Result |
|---|---|
| Cypress installed and verifiable | **Yes** — 15.17.0 |
| Browsers available | Chrome 158, Edge 158, Firefox Developer Edition 162 |
| `SMA_E2E_BASE_URL` | absent |
| `SMA_E2E_USER` / `SMA_E2E_PASSWORD` | absent |
| `SMA_E2E_ADMIN_SLUG` / `SMA_E2E_ADMIN_PATH` | absent |
| E2E specs present | 9 admin-app specs (20 tests), each self-gated on `SMA_E2E_BASE_URL` |
| Portal E2E spec present | **No** |
| Authorized test accounts | none supplied |

**Status: NOT EXECUTED / BLOCKED.** No settings were configured because there is no authorized E2E target to point
them at. Authoring a portal E2E spec without an environment in which it can run truthfully would produce skipped
tests, not evidence. Exact prerequisite: an authorized WordPress instance URL (preferably the approved staging site)
plus Representative, Marketer and customer test credentials, or an explicit owner waiver of E2E acceptance for this
phase. Skipped tests are **not** reported as passed.

---

## 9. Section E — real WordPress runtime verification

A temporary `wp eval-file` fixture was executed against the real local WordPress installation. It created only its
own users/posts, exercised the real plugin classes and REST callbacks, and deleted every created record in a
`finally` block. No existing user, order, agreement or option was modified.

### 9.1 Environment result

```
WP=7.1.5 env=local
blog_id=1 home=http://projects.test
plugin_class=yes
dokan_active=no
dokan_functions=no
woocommerce=yes
adapter.available=0 operational=0
```

**Dokan-present runtime acceptance is therefore NOT EXECUTED / BLOCKED.** Activating Dokan would mutate the live site
and was not authorized. Dokan behaviour remains proven at code level by the real-adapter suite (5/5, one process per
scenario), which is not the same as a live Dokan acceptance run.

### 9.2 Runtime checks (39 / 39 PASS, 0 FAIL)

| Area | Checks | Result |
|---|---|---|
| Route inventory | five routes in `sma-commercial/v1`, each GET-only | PASS (6 checks) |
| Transport / unauthorized | guest 401 `unauthenticated`; administrator, shop_manager, editor, author → 403 `no_identity` | PASS (5 checks) |
| Representative identity / Principal | temporary Representative resolves; single-vendor Principal resolves; key is `single_vendor:site:1` | PASS (3 checks) |
| Representative context | 200; self-scoped agreement count 1; sections `dashboard,agreements,supervision,legacy`; no Orders | PASS (3 checks) |
| Marketer default | 200; role `marketer`; type Online; no contact access | PASS (2 checks) |
| Assignment by Representative | active Marketer assignment succeeds | PASS (1 check) |
| Online contact denial | 403 `contact_not_permitted` even while assigned | PASS (1 check) |
| Offline type | Representative sets Offline; effective immediately in context | PASS (2 checks) |
| Offline contact | 200; assigned customer present exactly once; allow-list fields correct; unrelated customer absent | PASS (4 checks) |
| Reassignment | succeeds; reports previous Marketer; old Marketer loses access immediately; new Marketer receives contact; exactly one current record | PASS (5 checks) |
| History | `assigned, revoked, reassigned` with actor + timestamp + reason | PASS (1 check) |
| Take-back | removes access immediately | PASS (1 check) |
| Unauthorized assigner | non-supervising Representative refused `not_supervisor` | PASS (1 check) |
| Cross-Principal | refused `principal_mismatch` | PASS (1 check) |
| Suspended Marketer | cannot receive Offline type `not_active_marketer` | PASS (1 check) |
| Post-take-back data service | returns no contact rows | PASS (1 check) |
| Legacy coexistence | legacy menu filter and portal endpoint hooks still registered | PASS (2 checks) |
| **Total** | | **39 / 39 PASS** |

### 9.3 Cleanup

```
posts_remaining=0
users_remaining=0
```

The fixture ids observed during the run (representative, three marketers, two customers, second representative) were
all deleted. The summary counters were corrected to read the global result array; the earlier `0/0` summary was a
script-scope defect, not an implementation failure.

---

## 10. Section F — test reruns

> **Scope note:** this table records the **2026-11-26** closure pass. The current totals after the 2026-11-28
> Principal pass are in §10.1; where they differ (static 526, full component 185), §10.1 is authoritative.

Only relevant suites were run. The stack is preserved: PHP unit/static + Cypress component + Cypress E2E. No
Playwright or Jest was introduced.

| Suite | Command | Result |
|---|---|---|
| Portal PHP | `php tests\unit\run-p82-portal.php` | **37 / 37 PASS** |
| Real-Dokan adapter | `php tests\unit\run-p82-dokan-adapter.php` | **5 / 5 PASS** |
| Static security | `php tests\security-phase1-static.php` | **510 / 510 PASS**, exit 0 |
| Core kernel | `php tests\unit\run-core-kernel.php` | **12 / 12 PASS** |
| Commercial security | `php tests\unit\run-commercial-security.php` | **16 / 16 PASS** |
| Commercial representatives | `php tests\unit\run-commercial-representatives.php` | **17 / 17 PASS** |
| P8.1 access | `php tests\unit\run-p81-access.php` | **22 / 22 PASS** |
| Portal component — screens | `npx cypress run --component --browser chrome --spec cypress/components/portal-screens.cy.jsx` | **16 / 16 PASS** |
| Portal component — i18n | `npx cypress run --component --browser chrome --spec cypress/components/portal-i18n.cy.jsx` | **4 / 4 PASS** |
| Full component suite | Electron rerun | **NOT EXECUTED this pass** — Cypress could not connect to the Electron browser (`Timed out waiting for the browser to connect`); prior **182 / 182** remains valid evidence for the unchanged frontend |
| E2E | — | **NOT EXECUTED / BLOCKED** (§8) |
| Dokan-present runtime | — | **NOT EXECUTED / BLOCKED** (§9.1) |

The targeted Chrome runs were repeated individually after a combined run hit a browser-level `* is not a valid URL`
fault; both individual specs passed. The combined failure was an environment/browser fault, not a test assertion
failure, and is not reported as a pass.

### 10.1 Principal closure pass — exact reruns (2026-11-28)

These are the executed commands and totals for the Principal work. Every suite was re-run in this pass; no
historical result is reused as a substitute for a fresh run.

| Suite | Command | Result |
|---|---|---|
| Principal PHP | `php tests\unit\run-p82-principal.php` | **17 / 17 PASS** |
| Portal PHP | `php tests\unit\run-p82-portal.php` | **37 / 37 PASS** |
| Real-Dokan adapter | `php tests\unit\run-p82-dokan-adapter.php` | **5 / 5 PASS** |
| Static security | `php tests\security-phase1-static.php` | **526 / 526 PASS**, exit 0 (hash unchanged `10e33f5b…`) |
| Core kernel | `php tests\unit\run-core-kernel.php` | **12 / 12 PASS** |
| Commercial security | `php tests\unit\run-commercial-security.php` | **16 / 16 PASS** |
| Commercial representatives | `php tests\unit\run-commercial-representatives.php` | **17 / 17 PASS** |
| P8.1 access | `php tests\unit\run-p81-access.php` | **22 / 22 PASS** |
| Principal component | `npx cypress run --component --browser electron --spec cypress/components/principal-switcher.cy.jsx` | **3 / 3 PASS** |
| Full component suite | `npm run test:cypress:component` | **185 / 185 PASS** |
| Cypress E2E (Principal) | `npx cypress run --e2e` | **NOT EXECUTED / BLOCKED** — self-skips without `SMA_E2E_BASE_URL` |
| Dokan-present runtime | — | **NOT EXECUTED / BLOCKED** (§9.1) |

The static count rose from 510 to 526 because the credential tripwire asserts once per PHP file under `src/`; the
harness file hash is unchanged (`10e33f5b90ade22cfc0bc5b9ff07801702bc0d34c750019ec76900a7a971f684`). The count is
therefore dynamic with the number of source files, not a weakening of the assertions.

---

## 11. Corrections made in this mission

### 11.1 BIZ-D021 corrections (this closure pass)

| # | Correction | Evidence |
|---|---|---|
| C1 | Added a server-side Marketer **type** with Online default and Representative-only audited setter | `MarketerAccessMode.php`; unit `testMarketerAccessModeAssignedBySupervisingRepresentative`; runtime checks |
| C2 | Added the Offline Marketer **contact route** as the fifth read-only route | `PortalRestController::customers()`; unit route pin; runtime route/GET checks |
| C3 | Added **assignment / reassignment / revocation / take-back** with immediate effect | `CustomerAssignmentService.php`; unit `testReassignment…`, `testTakeBack…`; runtime checks |
| C4 | Added **append-only audit history** for type and assignment changes (actor, timestamp, reason) | history assertions in unit + runtime |
| C5 | Enforced that assignment never **mutates orders, attribution or commissions** | unit `testAssignmentDoesNotMutateAttributionOrOrder` |
| C6 | Corrected the route contract from four to **five** read-only routes and updated every pin/report reference | portal suite + static harness route pins |
| C7 | Corrected the runtime verification script (fixture mode, cross-Principal sequencing, summary counter scope) and re-ran it | 39/39 PASS, cleanup 0/0 (§9) |

### 11.2 Rejected Vendor Portal defects remain corrected

| # | Rejected defect | Correction | Regression guard |
|---|---|---|---|
| D1 | `GET /me/products` exposed a vendor-only product surface | Route removed; product screen deleted | static absence pins + `testRejectedVendorProductsRouteIsGone` |
| D2 | `/me/agreements` had an administrator-wide branch | Guests 401, admin 403, self-scope only | `testMyAgreementsDeniesAdminAndGuests` + static pin |
| D3 | `vendor-portal` slug and “Vendor Portal” labelling | Neutral `synergy-portal` / “Synergy Portal”; no alias | static slug/label pins + file-absence pin |
| D4 | `synergyAgent` capability used as identity | Identity comes from the `representative` role / active `sma_marketer_profile` only | identity matrix + static pin |
| D5 | Administrators and Dokan sellers treated as audience | Explicit 403 `no_identity` | identity matrix + runtime checks |
| D6 | Vendor portal implied ownership/administration | No persistence, no writes, Principal is a reference only | read-only static pins |
| D7 | Provider assumed present / partial could fatal | Adapter isolation + `provider_partial` fail-closed | 5 real-adapter process scenarios |
| D8 | Portal classes named for the rejected concept | Neutral `AgentPortal*`, `PortalRestController`, … | file-absence + wiring pins |
| D9 | Unpinned portal surface | static harness (526 assertions after the Principal pass) pins endpoint, menu, identity, Dokan isolation, Principal fail-closed, read-only, five-route table, commercial-controller corrections and boot order | `tests/security-phase1-static.php` |
| D10 | Legacy Representative UI could be displaced | Menu item appended on both code paths; legacy pages remain registered and linked | menu-append + legacy-coexistence pins |

---

## 12. File inventory and hashes

Every path is relative to the plugin root.

### 12.1 Added in this closure pass (2)

| File | Bytes | SHA-256 |
|---|---:|---|
| `src/Portal/MarketerAccessMode.php` | 6,185 | `289ed46ca97537c1188f32c5e61ee9f3a546080d0e48ef423463ac6df860e260` |
| `src/Portal/CustomerAssignmentService.php` | 12,421 | `57264223c648a8e60d3c15ae23eb7b703ce4468620d5e5718f571bd040b002f7` |

These files did not exist before the mission, so they are not in the pre-change backup; their post-change hashes are
recorded here.

### 12.2 Modified in this closure pass (5 code/test files + this report)

| File | Post-change SHA-256 |
|---|---|
| `src/Portal/PortalDataService.php` | `853669c68f221eec7097124a50b0878420729868b2f821962889756fdd89e0dc` |
| `src/Portal/PortalRestController.php` | `8766de1ac87ee36c65a25521ecb2a1388d04fc6e160567d5e29269f0864ddcfb` |
| `tests/unit/run-p82-portal.php` | `a93833f66f173cca230e3a66ef5d7398550f43d5b56cadfd8a64ebebc208a475` |
| `tests/unit/support/commercial-wp-stubs.php` | `2cc09e55e6711b0a72592cd66484d3f2f3394460030abce8d82ca6d888106531` |
| `tests/security-phase1-static.php` | `10e33f5b90ade22cfc0bc5b9ff07801702bc0d34c750019ec76900a7a971f684` |
| `docs/decisions/p82-implementation-report.md` | this document (hash changes with each revision; not self-pinned) |

No `frontend-portal/`, `build/`, `cypress/` or legacy Representative file was changed in this closure pass. The
prior Phase 8.2 creation set and its hashes remain as recorded in the earlier report and its backup baseline.

### 12.3 Diff method

The change set above was produced by comparing current SHA-256 values against the pre-change manifest and by
explicitly inspecting the two new files. No Git status/diff/log was used. The earlier Phase 8.2 implementation diff
(17 created / 21 modified / 6 deleted at that time) remains the historical baseline; this closure pass is additive on
top of it.

### 12.4 Principal closure pass (2026-11-28) — created / modified / deleted

Detected by SHA-256 comparison against the pre-change backup manifest
`D:\wamp64\www\wordpressProjects\_backups\p82-principal-20261126-133913` (23 files). **No Git command was used.**

**Created (16):**

| File | Bytes | SHA-256 |
|---|---:|---|
| `src/Core/Principal/Principal.php` | 6,791 | `5d7a2abbadee5acbc90c005ad1bbfeb377ef0a1491c9e81a5f055f87f9cbe7b3` |
| `src/Core/Principal/PrincipalRepositoryInterface.php` | 4,290 | `a13848a6591c37ea78ce10255c247c315692ea9b5ec59e2d0ac2989455b50bf2` |
| `src/Core/Principal/WpPrincipalRepository.php` | 15,226 | `726ebc43221f3ceff38a3460e438b3497a0f9c1ec9f892dc8ea1f150d4c985aa` |
| `src/Core/Principal/PrincipalSchemaInstaller.php` | 8,104 | `32ed425ec286e1cb08c91ca5ba579ddf15eee2e2c29383cc47a0622814d39706` |
| `src/Core/Principal/PrincipalLifecycleService.php` | 9,968 | `97344970d41e7d827b1be8dfdd90217c4110efb4df690449fcee40cdea5ece1a` |
| `src/Core/Principal/PrincipalAccessService.php` | 9,230 | `490b6265ec39109b10e6359195b27d5642e72698f1398e5a1234de2b44a2d97f` |
| `src/Core/Principal/LegacyPrincipalMapper.php` | 8,517 | `9de9415a3ba5732e0ee08e0247a7cf3986bb74c7da5c79bf79c820d7a4976526` |
| `src/AdminApp/PrincipalAdminApi.php` | 17,795 | `d6eb75db7c4f3d3507273e731b5c89b6f29d559503ff907c5a521af897baf005` |
| `tests/unit/run-p82-principal.php` | 35,078 | `4dcfe20cbabd63ae0ac408c1ca617c63063eeec40d724aa125d624b32db1009c` |
| `tests/unit/support/InMemoryPrincipalRepository.php` | 12,321 | `bf6adf26f2d2bf7054982fc719b3a5ce3cf0f852c369c68503260182f0d55712` |
| `tests/unit/support/principal-option-stub.php` | 798 | `e0fb23a872547a5d605ed35e76468fea31e1802d5d2e0a88bd79f89bcf09a557` |
| `frontend-admin/src/app/PrincipalContext.jsx` | 7,882 | `64616d76372d8e09138e4bcb1f39b31170b96d9c67c2dedd548749322fd7927c` |
| `frontend-admin/src/components/PrincipalSwitcher.jsx` | 8,010 | `8ddb98d850e4624edd6cfb73f0ff15726ce9f22d43782622f7f7cd3060d66ae8` |
| `cypress/components/principal-switcher.cy.jsx` | 5,959 | `c03c9a0667d5a092ecf0b8fd30515ad32fb5157739a1cfd82fc1702e70de7299` |
| `cypress/e2e/13-principal-switcher.spec.cy.js` | 1,816 | `23847f6eb9e56a281c43638cb7278873cac050540f87b3f2f2e7b16583b56c42` |
| `docs/decisions/p82-principal-decisions.md` | 13,082 | `6eb61078c6fcd98e8c6608c34ac2abe097edb6ee98a1cd14c09c4e2dc2610437` |

**Modified (20):**

| File | Post-change SHA-256 |
|---|---|
| `src/Plugin.php` | `7cc8a046e05cab4d8bccb140a219fdb24b3a36964b4c90e49a3737969951f50e` |
| `src/Portal/PrincipalResolver.php` | `fcaeb4793f5940cb862174e2b972867bf737dbe877f2493de2c7d03efc94aef8` |
| `src/Portal/PortalRestController.php` | `0475a6ced7d06ce9c4544a4196e380cf61bd4f7ca4e1342e62e787b05c343790` |
| `src/AdminApp/AdminRestApi.php` | `497ee078b07cf009f243d8e4e0e99d54ae72d33fa5c9927955afc2d7a35eced5` |
| `frontend-admin/src/api/client.js` | `77e2b5d1b3bbd8c156323cc6185b27cb523a780ef1e9235d81d8fd4c112090e7` |
| `frontend-admin/src/api/rtk/smaAdminApi.js` | `8885fbe0ded57be958c728534c7c71c2f71318326f65f80fb619c35eec954e5b` |
| `frontend-admin/src/app/AppShell.jsx` | `22e52a5d76e7d3b4e88f5415cb1a5c00f3f4a1d9bfda9542d1e2ab45cf6e6d26` |
| `frontend-admin/src/index.js` | `18927f41f6ddd8c3ab0e7391e0f7bc2eb3506286ad55772f7a7e60ed85625694` |
| `frontend-admin/src/utils/config-runtime.js` | `0b465479abf0a8ee3b455534539beab420e6804897e59c3173a989f82618e0b5` |
| `frontend-admin/src/i18n/en.json` | `216ea753dcd2076376a7c3b8571270e515d556278832207e06215310b4bf5f4b` |
| `frontend-admin/src/i18n/fa.json` | `5e29641302fbf0b840477457af728b1168dcc20eb2be8c0f43561699ab30dfc6` |
| `tests/unit/run-p82-portal.php` | `d8c4546dc33b62997956a89fe0d8c13c3384bfa9e2623511ff73d3550b7ea6c0` |
| `tests/unit/run-p82-dokan-adapter.php` | `c3bdac96ca26c9d480e8683232d649a67592ba3260e44b871aadee6db4ed8b3d` |
| `DECISIONS.md` | `dd931f2c545cfe01538dcf2b5c4c4b314c3e43481ede31b12f8fcc52638e190e` |
| `docs/decisions/p8-d9-principal-entity-delegation.md` | `e6388e0737cf5e3f64ba3f468f454775dc8f649faf6d4fb59cab13b669bea63a` |
| `docs/decisions/p8-d10-principal-cardinality.md` | `344640eb9947be7ff564e5e48e6556bc913c2ee5237e3d96d514cd87e56b5dd1` |
| `docs/decisions/open-decisions.md` | `3a0d5f94273278a051812a2719d9baa9fabc2ba80120bb7da593137b941e004c` |
| `docs/decisions/p82-implementation-report.md` | this document (hash changes with each revision; not self-pinned) |
| `docs/domain/portal-and-authorization.md` | `08897215100522353be1c5f1856f850365f380a4d4817a7275d0badd60c3901e` |
| `ARCHITECTURE.md` | `f7f4de41c186bb15e53c55b2571b4b5b8e38a1ff9e37e5ea441aecafbfb4fb85` |

**Deleted (0 source/test/doc files).** The pre-change manifest comparison reported **no MISSING entries**. The only
deletions were regenerated build artifacts: webpack `clean: true` replaced the previous hashed admin bundle/CSS with
the current entry set (`build/admin-app/js/sma-admin.dc5c1514099e13a0f479.js`,
`build/admin-app/css/sma-admin.585ce4be87f48475b003.css`, `build/admin-app/css/sma-admin.rtl.css`, plus the existing
lazy chunks). These are derived artifacts, not source, and were backed up before the rebuild (see §13).

---

## 13. Backup and integrity evidence

| Item | Value |
|---|---|
| Location | `D:\wamp64\www\wordpressProjects\_backups\p82-closure-20261125-224308` (outside the source tree) |
| Contents | `copy\` (pre-change copies of every existing affected file) + `manifest.csv` |
| Manifest rows | 6 files (`rel,sha256,bytes`) |
| Pre-change verification | `BACKUP_VERIFY ok=6 bad=0` |
| Post-change verification (this report) | `BACKUP_VERIFY ok=6 bad=0` |
| Covered files | `PortalDataService.php`, `PortalRestController.php`, `run-p82-portal.php`, `commercial-wp-stubs.php`, `security-phase1-static.php`, this report |
| Not covered (by design) | the two new files (they did not exist pre-change) |
| Restorability | every modified file can be restored byte-for-byte from `copy\` |

The original Phase 8.2 backup (`p82-agent-portal-20261124-170145`) remains available for the earlier creation set.
No backup directory was modified or deleted.

### 13.1 Principal closure pass backups (2026-11-28)

Two external backups were taken **before** any Principal-pass modification and verified before editing:

| Item | Source backup | Build backup |
|---|---|---|
| Location | `D:\wamp64\www\wordpressProjects\_backups\p82-principal-20261126-133913` | `D:\wamp64\www\wordpressProjects\_backups\p82-principal-frontend-20261127-124730` |
| Contents | `copy\` + `manifest.csv` | `build\` + `manifest.csv` |
| Manifest rows | 23 (`rel,sha256,bytes`) | 44 (`rel,sha256,bytes`) |
| Verification | **23 / 23 OK, 0 BAD** | **44 / 44 OK, 0 BAD** |
| Covered | every existing affected PHP/test/frontend/doc file | the pre-rebuild `build/admin-app` artifacts |
| Restorability | byte-for-byte restore from `copy\` | byte-for-byte restore from `build\` |

The prior-manifest drift check also confirmed that the only working-tree changes against the source backup are the
20 intentionally modified files listed in §12.4; every other baseline file still matches. The new files in §12.4 did
not exist pre-change and therefore have post-change hashes only.

---

## 14. AC-1 … AC-34 acceptance matrix

Legend: **PASS** = verified by an executed test/static pin/runtime check at the level stated; **FAIL** = verified
contradiction; **BLOCKED** = cannot be satisfied without an unresolved owner decision; **NOT EXECUTED** = the check
exists in principle but the required environment/target was unavailable. Status cells use exactly these four values.

| AC | Requirement (abridged) | Evidence | Status |
|---|---|---|---|
| AC-1 | Dokan absent → portal works; Principal is the site-scoped single-vendor Principal, **not** the admin user id | unit `testSingleVendorPrincipalIsSiteScopedAndActive`, `testPrincipalRefSingleVendorIsSiteScoped`; real-WP runtime `single_vendor:site:1` from the persisted record; adapter `none` | **PASS** |
| AC-2 | Exactly one active single-vendor Principal; a second creation is rejected per PC-D1 | Durable `sma_principals` record; controlled `bootstrapSingleVendor()`; `active_scope` generated column + `uq_active_single_vendor`; unit `testBootstrapCreatesExactlyOneP0AndIsIdempotent`, `testSchemaCreatesFiveTablesAndOneActiveP0Invariant`; runtime exactly one active P0 | **PASS** |
| AC-3 | Changing/deleting the WP administrator leaves Principal, id and data unchanged | persisted site-scoped Principal record independent of any user id; static pin forbidding administrator/user-id derivation; `PrincipalRef` holds no user id | **PASS** |
| AC-4 | No provider function is called on any single-vendor path | static pin: no `dokan_*` outside the adapter; adapter checks `function_exists`/`defined` before any call; runtime `adapter.available=0` | **PASS** |
| AC-5 | Zero or multiple active Principals → deny + diagnostic, never an arbitrary pick | unit `testZeroP0FailsClosed`, `testMultipleP0FailsClosed`; resolver deny-and-diagnose; multivendor zero/multi (`ambiguous_principal`, `invalid_vendor`); runtime exactly one active P0 | **PASS** |
| AC-6 | Validated Vendor → Principal; its Representative sees only that Principal’s context | unit `testMultivendorPrincipalRequiresValidatedVendor`, `testMultivendorPipelineScopesToValidatedVendor`; real-adapter `operational` | **PASS** |
| AC-7 | Cross-Vendor access denied in both directions | two-vendor fixture: rep 20/vendor 10 and rep 21/vendor 11; foreign vendor-99 agreement, foreign marketer 35 and foreign orders excluded | **PASS** |
| AC-8 | No Synergy Vendor Portal; vendor management stays in the provider dashboard | five-route inventory, menu matrix, `assert_file_absent(VendorPortal*)`, `/me/products` removal pin | **PASS** |
| AC-9 | Dokan `seller` without a Representative/Marketer record gets no section or data | identity matrix, `testContextDeniedForEveryNonAudience`, real-adapter seller case | **PASS** |
| AC-10 | Dokan inactive → single-vendor behaviour, no fatal, no provider assumptions | adapter `none` scenario; real-WP runtime with Dokan inactive (39/39) | **PASS** |
| AC-11 | Dokan partial → unavailable, fail closed, portal boots, diagnostic recorded | adapter `constant_only` / `store_only` / `lookup_only`; `provider_partial` 403; `CoreLogger('core.portal')` diagnostic | **PASS** |
| AC-12 | Dokan active but no valid Vendor for the actor → no multivendor Principal; deny | real-adapter `no_principal` / `invalid_vendor`; controller 403 reasons | **PASS** |
| AC-13 | Representative receives Representative sections only | unit `testContextForRepresentativeAndMarketer`; runtime sections `dashboard,agreements,supervision,legacy`; no Orders | **PASS** |
| AC-14 | Data limited to own agreements, own supervision summary, Principal display | `testAgreementsPayloadIsNarrowAndPrincipalScoped`, `testSupervisionPayloads`, component allow-list assertions | **PASS** |
| AC-15 | No products, financial amounts, balances or settlement data exposed | Representative payload has no `terms`/amounts; component asserts amounts absent; no balance/payout/settlement field anywhere. Marketer commission fields are the narrow mission-authorized allow-list in §7 | **PASS** |
| AC-16 | Legacy links resolve to unchanged legacy pages | allow-listed legacy URLs, safe-scheme component assertions, and no legacy file change are verified; a live HTTP GET of each legacy URL as a Representative was **not** performed | **NOT EXECUTED** |
| AC-17 | Marketer receives Marketer sections only | unit `testContextForRepresentativeAndMarketer`; runtime `marketer` role | **PASS** |
| AC-18 | Marketer sees own enrollment/agreement status + supervising Representative; no other Marketer’s data | Marketer branch of `testAgreementsPayloadIsNarrowAndPrincipalScoped`, `testSupervisionPayloads`, component view | **PASS** |
| AC-19 | Supervision chain not terminating in a Representative of the same Principal is denied | `supervision_mismatch` / `no_supervisor` 403s in unit and transport tests | **PASS** |
| AC-20 | Any resource belonging to another Principal is denied server-side | cross-vendor exclusions + `belongsToPrincipal()` filter; runtime cross-Principal assignment refusal | **PASS** |
| AC-21 | No endpoint enumerates other Principals, Representatives or Marketers | exactly five routes, all self-scoped; no collection/admin route | **PASS** |
| AC-22 | Guests get standard My Account only; no anonymous data | `testTransportGateRefusesGuests` (401); runtime guest 401; `require_participant` on all five routes | **PASS** |
| AC-23 | Customers and plain users receive no portal section or data | identity matrix, `testContextDeniedForEveryNonAudience`, menu visibility test | **PASS** |
| AC-24 | Administrator (`manage_options`, even with `synergyAgent`) receives no portal data; `/me/agreements` admin branch 403 | identity matrix, `testMyAgreementsDeniesAdminAndGuests`, runtime admin 403 `no_identity` | **PASS** |
| AC-25 | Deleted Vendor denied; no fallback to `synergyAgent`; no orphaned Principal | real-adapter deleted-user/empty/non-array store cases; static pin forbidding role/capability as proof | **PASS** |
| AC-26 | Invalid Vendor identity → deny + safe UI state | resolver denials; component terminal-denied / permission / session / retry states | **PASS** |
| AC-27 | Missing provider APIs never fatal; vendor-scoped ops fail closed and diagnostic recorded | adapter `none` / `constant_only` / `store_only` / `lookup_only`; `provider_partial` 403; diagnostic | **PASS** |
| AC-28 | Every legacy Representative endpoint, template, handler and menu entry remains registered and unchanged | no legacy file change; `testLegacyRepresentativeInterfaceCoexistsWithoutDisplacement`; runtime legacy hooks registered; menu-append pin | **PASS** |
| AC-29 | No legacy page removed, redirected or replaced | no legacy deletion; no portal redirect/alias; menu append-only | **PASS** |
| AC-30 | Every portal route denies unauthorized actors at transport **and** callback layers | `require_participant` on all five + `guard()` re-runs identity→Principal in every callback; direct-callback denials | **PASS** |
| AC-31 | No portal route exposes an admin-wide collection | self-scoped service calls; admin 403; no collection route | **PASS** |
| AC-32 | Direct URL/route access with the UI bypassed is still denied | unit and runtime invoke callbacks directly as admin/seller/plain/guest → 401/403 | **PASS** |
| AC-33 | Existing unit/static/component suites remain green; production-faithful roles; no financial regression | 17 Principal, 526 static, 37 portal, 5 adapter, 12/16/17/22 regression, 185 full component, 39 portal runtime + 29 Principal runtime | **PASS** |
| AC-34 | A second-Principal negative fixture exists and is rejected by the MVP invariant without breaking Principal-scoped query shapes | two-vendor fixture + foreign agreement/marketer/order exclusion + `ambiguous_principal` denial + second-active-P0 rejection + forged/cross-Principal context denial + intact Principal-scoped query shapes | **PASS** |

**Matrix totals:** **33 PASS · 0 FAIL · 0 BLOCKED · 1 NOT EXECUTED (AC-16).**

Dokan-present runtime acceptance and Cypress E2E are **not ACs in this matrix**; they are environment blockers
recorded separately (§8, §9.1, §15) and are not counted as passes.

---

## 15. Blocker register

| ID | Blocker | Cause | Impact | Unblocks with |
|---|---|---|---|---|
| B1 | Principal persistence, creation and single-vendor cardinality | **RESOLVED 2026-11-28 by P-01/P-02** — durable Core-owned table, controlled P0 creation, `active_scope` unique index, zero/multiple fail-closed | AC-2 and AC-5 now **PASS** | Closed |
| B2 | Dokan-present live acceptance | Dokan is **inactive/not bootstrapped** on the live site (`dokan_active=no`, `adapter.available=0`); activating it would mutate the live site and was not authorized | Dokan-present runtime **NOT EXECUTED**; code-level adapter evidence (5/5) is not a live acceptance run | Authorized staging instance with Dokan active and valid test vendors, or an explicit waiver |
| B3 | Cypress E2E | No `SMA_E2E_BASE_URL`/credentials; no portal E2E spec | E2E **NOT EXECUTED / BLOCKED**; E2E specs self-skip and are never counted as passes | Authorized E2E URL + Representative/Marketer/customer credentials, or waiver |
| B4 | Correction-proposal workflow (rule A10) | Exact field-level correction rules and approval UI remain OPEN (`customer-management.md` §12; `BIZ-D021`) | Contact/address corrections cannot be proposed or approved through the portal | Owner-approved field rules + approval/audit workflow |
| B5 | Customer self-service (rule A11) | Phase 8.4 scope; no customer-write path exists | Customer self-service with history is not implemented | Phase 8.4 authorization and approved workflow |
| B6 | Multi-Principal runtime UX | **RESOLVED for Phase 8.2 by P-05** — authorized-only Administrator context switcher with server-side revalidation; Representative-facing aggregation remains out of scope | Administrators can select among explicitly authorized Principals; ambiguity still fails closed | Closed for Phase 8.2 |
| B7 | Legacy record → Principal mapping | **RESOLVED 2026-11-28 by P-06** — deterministic idempotent evidence mapping; ambiguous reported, never guessed; history never rewritten | No historical re-keying; mapping evidence is separate and additive | Closed |
| B8 | Delegation | **PARTIALLY RESOLVED by P-04/P-07/P-08** — explicit association, audited claim and revocation implemented; general delegation/emergency access/onward re-delegation remain OPEN | Phase 8.2 association/claim works; a general delegation model is still not built | Owner-approved general delegation model (OPEN-10 remainder) |
| B9 | Vendor revalidation mechanics | **RESOLVED for Phase 8.2 by P-03** — persisted `valid`/`invalid`/`unavailable` state, deny unless valid, lifecycle audit, no automatic re-binding | Vendor access fails closed on invalid identity | Closed for Phase 8.2 |
| B10 | Activity / goal / level displays | `BIZ-D012` numerical policies and level formulae OPEN | Displays deferred by scope | Approved numerical policy |
| B11 | Live legacy-link resolution (AC-16) | No live HTTP GET of each legacy URL was performed in this pass | AC-16 **NOT EXECUTED**; the link contract and unchanged pages are verified | A short runtime GET battery as a Representative (no owner decision, just execution) |

**No acceptance criterion remains blocked by a Principal decision.** B2/B3/B11 are execution-environment gaps;
B4/B5/B10 and the OPEN-10 remainder are genuine OPEN business/workflow decisions that the mission correctly refused
to invent.

---

## 16. Indispensable Product Owner decisions

Only decisions that cannot be derived from existing authority are listed. Nothing below is a request to re-decide
already approved behaviour.

| # | Decision needed | Why it is indispensable | Related blocker | Status |
|---|---|---|---|---|
| 1 | Approve the Principal **persistence/creation model** and single-vendor **cardinality enforcement** | Without it, "exactly one active P0; reject a second" cannot be implemented or tested | B1 / AC-2, AC-5 | **RESOLVED 2026-11-28 — P-01/P-02** |
| 2 | Approve the **legacy record → Principal mapping** without rewriting history | The code cannot safely re-key existing WP-user-bound commercial records on its own | B7 / OPEN-11 | **RESOLVED 2026-11-28 — P-06** |
| 3 | Approve the **per-Principal selection** contract and the **delegation boundary** | Prevents inventing a switcher or delegation policy | B6, B8 / OPEN-10, OPEN-12 | **Selection RESOLVED — P-05; general delegation still OPEN (OPEN-10 remainder)** |
| 4 | Approve **Vendor revalidation** evidence/audit mechanics | Current behaviour is fail-closed but the audit contract is unspecified | B9 / OPEN-22 | **RESOLVED for Phase 8.2 — P-03** |
| 5 | Approve the **correction-proposal** field rules and Representative approval/audit workflow | A10 cannot be implemented without it | B4 | **OPEN** |
| 6 | Confirm the **customer self-service** owner/phase (8.4) and its history contract | A11 is outside the read-only portal | B5 | **OPEN** |
| 7 | Authorize a **Dokan-active** acceptance environment (or waive live Dokan acceptance) | Live acceptance cannot be run on the current inactive Dokan site | B2 | **OPEN (environment)** |
| 8 | Provide **E2E credentials** or waive Cypress E2E acceptance | No authorized E2E target exists | B3 | **OPEN (environment)** |
| 9 | Confirm or revoke the narrow **Marketer commission visibility** carve-out (§7) | Resolves AC-15's absolute wording against the later mission authorization | R8 | **OPEN** |

---

## 17. Residual risks and observations

| # | Observation | Severity | Handling |
|---|---|---|---|
| R1 | Representative precedence over an active Marketer profile is an implementation choice, not an owner decision | Low | Documented; dual-role UX needs owner approval |
| R2 | Principal `key` embeds the provider vendor id (`provider:dokan:<id>`) — public Dokan data, stable identifier; no separate `provider_vendor_id` field | Low | Documented; can be re-hashed if fully opaque keys are required |
| R3 | Diagnostics are emitted for `provider_partial`/`invalid_vendor`, not every denial reason | Low | Deliberate noise control; access never depends on logging |
| R4 | `rtl.css` is byte-identical to LTR (logical properties) | None | Dedicated RTL artifact still enqueued; `dir="rtl"` correct |
| R5 | Full Cypress E2E remains unexecuted | Medium | Tracked as B3; component tests cover the real components |
| R6 | Marketer order list depends on existing attribution records (`party` = Marketer user id) | Medium | Explicit empty state; no attribution invented |
| R7 | `sma_assignment_type` remains product/network assignment and was deliberately **not** reused as customer responsibility | Medium | New dedicated assignment meta; no conflation |
| R8 | Marketer commission amounts are exposed (mission-authorized) while AC-15/proposal defer financials to 8.3 | Medium | Disclosed in §7; no balances/payouts/settlements; owner decision #9 |
| R9 | Representative-sponsored Marketer agreements can false-deny under the Principal cross-check because the agreement `vendor` field holds the Representative id in that case | Medium | Fail-closed, not an access leak; the P-06 mapper records `unmapped`/`ambiguous` rather than guessing, so the conservative denial remains visible in the legacy report |
| R10 | Dokan-present acceptance is code-level only on this environment | Medium | Tracked as B2; do not read as live acceptance |
| R11 | Legacy documentation (ARCHITECTURE / CHANGELOG / PROJECT_STATUS / ROADMAP) was intentionally not rewritten | Low | This report is the authoritative Phase 8.2 record |

---

## 18. Out-of-scope confirmation

No work was performed outside Phase 8.2. Not implemented: Phase 8.3+ financial visibility (beyond the narrow
mission-authorized allow-list), commission management, settlement/payout administration, Client portal, Vendor
portal, provider abstraction beyond Dokan, new notification infrastructure, **a general delegation/organization
system**, new business rules, numerical policies, formulas or task workflows. The **approved Phase 8.2 Principal
schema** (P-01…P-08) was implemented; no Phase 8.3+ ownership or financial schema was added. No legacy
Representative page, template, handler or menu entry was removed, redirected or replaced. No legacy
architecture/changelog/status/roadmap document was rewritten.

No new WordPress hook was introduced: the portal routes ride the **existing** `rest_api_init` closure and the
Principal admin routes are registered inside the **existing** `AdminRestApi::register_routes()` callback, so the
4× `rest_api_init` and 16-service kernel pins remain green. The fifth portal route and the Principal admin routes are
additional entries in the existing namespace/table, not new hooks.

---

## 19. No-Git confirmation

**No Git command of any kind was executed during this mission.** Status, diff, log, add, commit, stash, checkout,
branch, reset, remote and history operations were all avoided. Change detection was performed by SHA-256 hashing
against the pre-change backup manifest (§12–§13). All source modifications remain uncommitted by design.

---

## 20. How to reproduce

```powershell
$root = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents'
Set-Location $root

# PHP
php tests\unit\run-p82-principal.php                 # 17 / 17
php tests\unit\run-p82-portal.php                    # 37 / 37
php tests\unit\run-p82-dokan-adapter.php             # 5 / 5 (one process per scenario)
php tests\security-phase1-static.php                 # 526 assertions, exit 0

# Regression
php tests\unit\run-core-kernel.php                   # 12 / 12
php tests\unit\run-commercial-security.php           # 16 / 16
php tests\unit\run-commercial-representatives.php    # 17 / 17
php tests\unit\run-p81-access.php                    # 22 / 22

# Component (Electron)
npx cypress run --component --browser electron --spec cypress/components/principal-switcher.cy.jsx  # 3 / 3
npm run test:cypress:component                       # 185 / 185

# E2E (requires SMA_E2E_BASE_URL + credentials; absent -> NOT EXECUTED)
npx cypress run --e2e --browser chrome

# Real WordPress runtime (temporary fixture; cleans up after itself)
Set-Location 'D:\wamp64\www\wordpressProjects'
D:\wp-cli\wp.bat eval-file 'C:\Users\Synergy\AppData\Local\Temp\opencode\p82-runtime-check.php'
# expected: 39/39 PASS, posts_remaining=0, users_remaining=0
D:\wp-cli\wp.bat eval-file 'C:\Users\Synergy\AppData\Local\Temp\opencode\p82-principal-runtime-check.php'
# expected: 29/29 PASS, 0 failed, 0 skipped (writes rolled back)

# Backup re-verification
$b = 'D:\wamp64\www\wordpressProjects\_backups\p82-closure-20261125-224308'
Import-Csv "$b\manifest.csv" | ForEach-Object {
  $copy = Join-Path $b ("copy\" + $_.rel)
  if ((Get-FileHash $copy -Algorithm SHA256).Hash.ToLower() -ne $_.sha256) { "BAD $($_.rel)" }
}
# expected: no BAD lines
$p = 'D:\wamp64\www\wordpressProjects\_backups\p82-principal-20261126-133913'
Import-Csv "$p\manifest.csv" | ForEach-Object {
  $copy = Join-Path $p ("copy\" + $_.rel)
  if ((Get-FileHash $copy -Algorithm SHA256).Hash.ToLower() -ne $_.sha256) { "BAD $($_.rel)" }
}
# expected: no BAD lines (23/23)
$f = 'D:\wamp64\www\wordpressProjects\_backups\p82-principal-frontend-20261127-124730'
Import-Csv "$f\manifest.csv" | ForEach-Object {
  $copy = Join-Path $f $_.rel
  if ((Get-FileHash $copy -Algorithm SHA256).Hash.ToLower() -ne $_.sha256) { "BAD $($_.rel)" }
}
# expected: no BAD lines (44/44)
```

---

## 21. Principal closure pass (2026-11-28) — architecture and evidence

The owner-approved `P-01…P-08` decisions are recorded in
[docs/decisions/p82-principal-decisions.md](p82-principal-decisions.md). This section records the implementation
that closed AC-2/AC-5.

### 21.1 Decisions and implementation locations

| Decision | Statement (abridged) | Primary implementation |
|---|---|---|
| P-01 | Durable Core-owned Principal identity; wire keys preserved; provider vendor id never serialized | `src/Core/Principal/Principal.php`, `WpPrincipalRepository.php` |
| P-02 | Exactly one active P0 per site; controlled creation; zero/multiple fail closed | `PrincipalSchemaInstaller.php`, `PrincipalLifecycleService::bootstrapSingleVendor()`, `PrincipalResolver` |
| P-03 | Independent Vendor Principals behind an optional/isolated adapter; invalid/unavailable fails closed | `PrincipalLifecycleService::ensureProviderVendor()` / `revalidateProvider()`, `DokanProviderAdapter` |
| P-04 | Explicit, audited Administrator authorization; never automatic | `PrincipalAccessService`, `sma_principal_admins` |
| P-05 | Authorized-only context switcher; server-side revalidation on every protected operation | `PrincipalAdminApi`, `PrincipalContext.jsx`, `PrincipalSwitcher.jsx`, `client.js` |
| P-06 | Deterministic idempotent legacy mapping; never guess; never rewrite | `LegacyPrincipalMapper`, `sma_principal_legacy_map` / `sma_principal_legacy_alias` |
| P-07 | Delegation limited to Phase 8.2 needs; no general system | Absence of hierarchy/onward-grant code; `grant`/`revoke` single-pair only |
| P-08 | Explicit audited first-association `claim`; subsequent grants require an authorized actor | `PrincipalAccessService::claim()` / `grant()`, `sma_principal_audit` |

### 21.2 Architecture and schema/migration

Five Core-owned InnoDB tables are created idempotently with `CREATE TABLE IF NOT EXISTS` (no destructive
ALTER/DROP), and a schema marker is written only after a statement-clean install:

| Table | Purpose | Key invariant |
|---|---|---|
| `{prefix}sma_principals` | durable Principal identity/lifecycle | `UNIQUE(principal_key)`, `UNIQUE(provider, provider_vendor_id)`, `active_scope` + `UNIQUE uq_active_single_vendor` |
| `{prefix}sma_principal_admins` | explicit Administrator associations | `UNIQUE(principal_id, user_id)` |
| `{prefix}sma_principal_legacy_map` | per-record legacy mapping evidence | `UNIQUE(legacy_type, legacy_ref)` |
| `{prefix}sma_principal_legacy_alias` | explicit legacy vendor aliases | `UNIQUE(alias_type, alias_ref)` |
| `{prefix}sma_principal_audit` | append-only attributable audit trail | indexed by principal/action/time |

`active_scope` is a generated column that is non-null only for `principal_type='single_vendor' AND status='active'`;
the unique index therefore makes "exactly one active P0 per site" a storage-level invariant as well as a lifecycle
rule. The installer exposes `isInstalled()` / `installedMarker()` and `migrationComplete()` / `migrationMarker()`;
`Plugin` runs `repair_principal_schema()` on `init` priority 16 and on activation. A failed install leaves the marker
unset so Principal-scoped operations fail closed.

### 21.3 Administrator authorization

- `manage_options` is only the transport gate (`PrincipalAdminApi::require_admin()`); it never grants Principal
  access.
- Every protected callback resolves the actor's explicit association via `PrincipalAccessService::authorize()`.
- A WordPress Administrator starts with **zero** associations and **zero** listed Principals.
- `claim` bootstraps the first association for an active, unassociated Principal; it is Administrator-only, refused
  once associated, and audited.
- `grant`/`revoke` operate on one explicit Principal–Administrator pair; the actor must already be authorized.
- Multiple Administrators may share one Principal; one Administrator may hold several explicit grants.

### 21.4 Principal Context Switcher

- `PrincipalProvider` fetches `GET /principals`, which returns only the actor's authorized Principals plus any
  explicitly claimable unassociated P0.
- Selecting a Principal calls `POST /principals/context` and activates it **only** when the server returns the same
  key. A rejected selection is cleared and no header is sent.
- The active key rides every REST request as `X-SMA-Principal`; the server revalidates it on every protected
  operation, so a stale, revoked or forged value cannot grant access or leak another Principal's data.
- The switcher is mounted in the admin header; it renders nothing when the actor has neither an authorized nor a
  claimable Principal. The provider is optional (`useOptionalPrincipalContext`) so legacy shell-only tests remain
  safe.

### 21.5 Legacy mapping

- `LegacyPrincipalMapper::scan()` walks agreement/attribution/commission records and records a deterministic
  decision per legacy record (`mapped`, `unmapped`, `ambiguous`).
- Ambiguous or candidate-less records are recorded as `ambiguous`/`unmapped` with a reason; they are **never
  guessed**.
- Re-running the scan is idempotent; an existing `mapped` decision is returned unchanged.
- Historical records are **not** rewritten; the mapping is separate evidence. `GET /principals/legacy-mappings` and
  `POST /principals/legacy-scan` expose the report/pass.

### 21.6 Vendor revalidation

- `ensureProviderVendor()` creates a Vendor Principal idempotently only after the adapter validates the Vendor.
- `revalidateProvider()` persists the revalidation state (`valid`/`invalid`/`unavailable`) and audits it.
- `Principal::isValidForAccess()` denies a Vendor Principal unless it is active **and** `provider_state='valid'`.
- Invalid/deleted/partial/unavailable Dokan identities fail closed; there is no automatic re-binding and no
  `synergyAgent` fallback.

### 21.7 Backup, tests and residual scope

- Backups and integrity verification: §13.1 (source 23/23, build 44/44).
- Exact executed totals: §10.1 (Principal 17/17, portal 37/37, adapter 5/5, static 526/526, regression 12/16/17/22,
  component 185/185, Principal runtime 29/29).
- The live DB was left clean after the transactional runtime check: `sma_principals=1`,
  `sma_principal_admins=0`, `sma_principal_audit=1`, legacy map/alias 0.
- **Still open / not authorized:** general delegation/emergency access/onward re-delegation (OPEN-10 remainder),
  Dokan-present live acceptance (B2), Cypress E2E (B3), AC-16 live legacy-link battery (B11), and the BIZ-D021
  correction/self-service workflow items (B4/B5).

---

## 22. Verdict

**NOT READY FOR OWNER ACCEPTANCE.**

The Phase 8.2 portal and the Phase 8.2 Principal layer are implemented and re-verified at code, static, component
and real-WordPress runtime level. The BIZ-D021 privacy boundary is enforced server-side; the rejected Vendor Portal
remains removed; legacy coexistence is intact; and the regression stack is green (17 Principal + 37 portal + 5
adapter + 526 static + 12/16/17/22 regression + 185 component + 39 portal runtime + 29 Principal runtime).

The Principal decisions closed the two previously blocked acceptance criteria:

1. **AC-2 is now PASS** — exactly one active P0 is enforced by the lifecycle service and the `active_scope` unique
   index; a second active P0 is rejected.
2. **AC-5 is now PASS** — zero/multiple active P0 deny with a diagnostic; the resolver never picks arbitrarily.
3. **AC-34 remains PASS** with the added second-Principal/forged-context negative fixtures.

It is **not ready for acceptance** because:

1. **Dokan-present live acceptance and Cypress E2E are NOT EXECUTED** — no authorized environment exists (B2/B3).
2. **AC-16 live legacy-link resolution is NOT EXECUTED** (the link contract and unchanged pages are verified, but no
   live HTTP battery was run).
3. **BIZ-D021 rules A10 (correction proposals) and A11 (customer self-service) remain BLOCKED** on OPEN
   workflow/field decisions; they were not invented (B4/B5).
4. **General delegation/emergency access/onward re-delegation remain OPEN and NOT authorized** (OPEN-10 remainder);
   only the Phase 8.2 association/claim contract is implemented.

The owner should decide the remaining OPEN items in §16 before this can be accepted. **No acceptance is claimed by
this report.**

---

*End of Phase 8.2 closure report.*
