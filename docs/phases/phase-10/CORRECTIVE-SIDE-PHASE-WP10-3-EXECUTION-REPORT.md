# Corrective Side Phase — WP10-3 Findings Remediation — Execution Report

> **Mission:** Corrective side phase after WP10-3 (WP10-3-D01, WP10-3-C01,
> WP10-3-E01), under the Product Owner authorization recorded in the phase
> instruction.
> **Date:** work executed 2026-12-23 ~21:53 UTC to 2026-12-24 14:53 UTC.
> Report date: 2026-12-24.
> **Completion classification:** **COMPLETE**.
> **RC assessment (separate):** **READY WITH EXPLICIT LIMITATIONS** for
> WP10-4 review. This is not a Phase 10 go/no-go decision.
> **Stop condition:** WP10-4 is NOT started. Phase 10 is NOT declared
> accepted. Wait for Product Owner review and authorization.

---

## 1. Executive summary

The corrective side phase fixed both product-write REST endpoints and
replaced the weak product-write browser coverage. It also recorded the current
runtime baseline and the available timeline evidence for the runtime drift.

**D01 — fixed.** `GET /synergy/v1/updateproduct` and
`GET /synergy/v1/updateproductbybot` now return HTTP 200 with
`{"success":true}` after saving the product. Both classes now import the
global `stdClass` with `use stdClass;`. The saved product state matches the
response. During reproduction, one directly related fatal was found in both
endpoints: `get_items()` declared `: WP_REST_Response` but returned
`WP_Error` for invalid input, so invalid requests fataled instead of returning
400/404. The return type on both `get_items()` methods was removed (the
docblock already declares `WP_REST_Response|WP_Error`; PHP 7.4 has no union
types). Authorization, validation, capability checks and business semantics
are unchanged.

**Measured pre-fix behavior — correction to WP10-3 wording.** WP10-3 reported
HTTP 500. The pre-fix reproduction in this phase measured **HTTP 200 with a
PHP fatal-error HTML body** (debug output) on both endpoints, while the write
persisted. The root cause and the harm family are unchanged; the response was
not the JSON success contract. The WP10-3 report and evidence files are
preserved unchanged; this report records the measured behavior.

**C01 — corrected.** Spec 02 now has six product-write tests (positive edit,
forced edit error, positive bot flag in both directions, forced bot error,
guest 401 / subscriber 403 refusal, invalid input 400/404) and asserts method,
URL and query parameters, HTTP status, JSON body, persisted state and
unchanged state on refusal/error. Three existing manager tests are unchanged.
The new deterministic fixture is `tests/live/product-write-fixture.php`; its
cleanup removes only fixture-owned records. Spec 02 passed **9/9** (6:39).
Dependent Spec 03 (**4/4**) and Spec 08 (**1/1**) passed (0:43).

**E01 — investigated and recorded.** Current runtime: WordPress 7.2
(DB revision 64486), PHP CLI and web 8.2.27 (PHP 7.4.33 also available),
WooCommerce 10.4.5, Dokan Lite 5.3.11, MySQL 9.1.0, HPOS enabled/created,
sync off, Node v26.13.1, npm 12.2.2, Cypress 15.17.0, PHPUnit 9.6.38.
Filesystem timestamps show WordPress core files (ctime 2026-12-22 17:13 UTC)
and Dokan Lite files (mtime/ctime 17:33 UTC) were in place before the WP10-2
full run started (22:37:23 UTC); no WP core or Dokan Lite file is newer than
that start (maxdepth 3). This supports reuse of the WP10-2 evidence for the
current versions, but it is timestamp evidence, not proof, because WP10-2 did
not log its runtime versions. Read-only Dokan probe and compatibility unit
runners pass on the current runtime (Dokan adapter 5/5; admin REST 20/20).
The Dokan Lite header declares WooCommerce requirement 8.5.0 and tested up to
11.0.1. Our plugin header declares WordPress 5.2+ and PHP 7.4+, with no
`Requires Plugins:` header and no HPOS compatibility declaration (R-16 stays
open).

**Gates executed.** PHP lint on affected files passed under PHP 8.2.27 and
7.4.33. Validation unit runner passed 18/18 on both runtimes. Targeted unit
runners passed 20/20 and 5/5 on both runtimes. Static security harness passed
745 assertions on both runtimes. Post-fix curl verification confirmed both
endpoints, persistence, invalid 400/404, guest 401 and subscriber 403 with no
state change.

**Limits.** A full 45-spec run was not repeated (scope and shared-site safety;
see §10). PHPUnit integration (34 skipped) and Dokan-absent spec 16 (4
pending) remain BLOCKED. Spec 15 was not rerun (fixture administrator has no
Dokan metadata); the read-only Dokan probe and adapter unit tests cover the
current Dokan 5.3.11 compatibility. Carried-forward WP10-2-D01, D02, D03 and
A01 and other open items are unchanged.

---

## 2. Product Owner authorization and scope boundaries

### 2.1 Authorized and performed

- D01 fix for WP10-3-D01 in both product-write endpoint classes, including a
  directly related fatal discovered in the same endpoints' validation path.
- C01 test correction in Spec 02 plus a deterministic fixture
  `tests/live/product-write-fixture.php`.
- E01 runtime baseline, timeline evidence, compatibility declaration
  inspection, read-only Dokan probe and targeted compatibility checks.
- Evidence-first process: baseline evidence re-verification, pre-fix
  reproduction, minimal fix, post-fix verification, focused regression.
- Evidence directory `docs/reports/evidence/wp10-3-corrective-2026-12-23/`.
- Minimal updates to risk register, scope assessment, role-based E2E coverage
  matrix, feature-to-test traceability and comprehensive audit report.

### 2.2 Not authorized and not done

- WP10-4 was NOT started. No Phase 10 acceptance or go/no-go decision.
- No unrelated product fix or refactoring.
- No database schema change, migration, table-engine change or broad data
  change.
- No WordPress, WooCommerce, Dokan, PHP, MySQL, HPOS, payment, server or
  environment configuration change.
- No dependency install, provisioning, new database, clone or Docker
  environment.
- No Dokan disable, deactivation or modification.
- No real payment-provider call, credential or transfer.
- No modification to user-managed PowerShell helper files.
- No commit, branch, tag, reset, push or other repository-state change. Phase 9
  and WP10-2 accepted records and WP10-3 evidence were not modified.

### 2.3 Process deviation recorded

One read-only `git diff --stat` command was used once to list changed files.
It does not modify the repository. No other Git command was run. This is
recorded here for transparency because the authorization excluded Git
operations.

### 2.4 Temporary data and cleanup

- Fixture product `SMA E2E Product Write Fixture` (SKU
  `sma-e2e-product-write-fixture`, marker `_sma_e2e_product_write_fixture=1`)
  was created, modified and deleted through the fixture.
- Fixture subscriber `sma_e2e_product_viewer` was created and deleted through
  the fixture reset.
- Temporary fixture administrator `sma_e2e_csp_admin` was created through
  `probe-admin-seed` for the focused Cypress runs and deleted through
  `probe-admin-reset`.
- Final cleanup verification (`cleanup-and-health.log`): product by SKU `0`,
  fixture option `null`, viewer `absent`, probe admin `absent`, marker
  products `[]`, home 200, REST 200, `maintenance=no`.

---

## 3. Initial source/build identity

At the start of this corrective phase, before any edit:

| Item | Verified state | Evidence |
| --- | --- | --- |
| WP10-3 evidence integrity | `SHA256SUMS` 17/17 OK | re-verified again at cleanup: 17/17 OK (`wp10-3-evidence-reverify.log`) |
| Candidate source manifest | 402/402 OK | WP10-3 manifest check at phase start |
| Candidate build artifact hashes | 12/12 OK | WP10-3 artifact check at phase start |
| Site health | home=200, REST=200, maintenance=no | pre-fix baseline probe |
| Plugin version | header 1.0.1 | `synergy-multivendor-agents.php` |
| Frontend build artifacts | unchanged; no frontend source change | no rebuild performed |

After the corrective edits, the WP10-3 candidate manifest still matches 400
of 402 files. Two files differ, both D01 files:

- `src/Management/UpdateProductApi.php` (was
  `75c3c39d9183d0fca1d55abffda4bc0ed86d0b7b901d1899920247fc29fb0aa4`, now
  `1bc74a00da13d5d55d4825f8c908b677889022be13745d3ee5a91bc56a857d7e`)
- `src/Management/UpdateProductByBotApi.php` (was
  `91c23a55ed8110ba1542fd23041123a654213ab67ad5b1469a370cf465f0eae2`, now
  `37abb0ab2e5365f4f7530510d2c046784eb9fe12983dd2245ed94707b62faef8`)

`cypress/e2e/02-manager-flows.spec.cy.js` and the new fixture were not part
of the WP10-3 candidate manifest. Corrective file hashes are recorded in
`corrective-changed-files.sha256`.

---

## 4. Evidence review and reproduction

### 4.1 Evidence reviewed

- `docs/phases/phase-10/WP10-3-EXECUTION-REPORT.md` — WP10-3 findings,
  reflection evidence, debug log extraction reference.
- `docs/reports/evidence/release-candidate-2026-12-23/` — `SHA256SUMS`,
  `EVIDENCE-MANIFEST.md`, `candidate-source-manifest.sha256`,
  `candidate-artifact-hashes.txt`, `wp-debug-log-fatal-extract.txt`.
- Risk register, scope assessment, role-based E2E coverage matrix,
  feature-to-test traceability, comprehensive audit report §23.
- `src/Management/UpdateProductApi.php`,
  `src/Management/UpdateProductByBotApi.php`, `src/Plugin.php`,
  `frontend-admin/src/features/ProductsPage.jsx`,
  `frontend-admin/src/api/rtk/smaAdminApi.js`,
  `frontend-admin/src/api/client.js`,
  `cypress/e2e/02-manager-flows.spec.cy.js`,
  `cypress/e2e/08-products-search-param.spec.cy.js`.
- Current risk register updates from WP10-3: R-27 (D01), R-28 (C01), R-29
  (E01).

### 4.2 Pre-fix reproduction

Evidence: `prefix-reproduction.log`.

- Reflection reproduction for both classes under PHP 8.2.27 and 7.4.33:
  declared return type `SMA\Management\stdClass`; `build_response()` returned
  global `stdClass`; TypeError in both classes on both runtimes.
- End-to-end curl with a temporary administrator session and fixture product
  (ID 1569):
  - `GET /wp-json/synergy/v1/updateproduct?id=1569&price=170000&sale_price=160000&is_in_stock=1`
    → HTTP 200, PHP fatal-error HTML body, file `UpdateProductApi.php:465`
    (`build_response`) called from line 285. Product state after request:
    regular_price `170000`, sale_price `160000`, price `160000`.
  - `GET /wp-json/synergy/v1/updateproductbybot?id=1569&update_by_bot=1`
    → HTTP 200, PHP fatal-error HTML body, file
    `UpdateProductByBotApi.php:192` (`build_response`) called from line 149.
    Product state after request: `update_by_bot` `1`.
- WordPress debug log recorded both fatals at 21:53:26 and 21:53:31 UTC on
  23-Dec-2026 (`wp-debug-log-corrective-extract.txt`).
- **Status correction:** the measured HTTP status is 200 with a fatal HTML
  body, not 500 as stated in the WP10-3 report. The write persisted and the
  response was not JSON `{"success":true}`. WP10-3 report/evidence remain
  unchanged as historical records.

### 4.3 Second directly related fatal found during reproduction

Evidence: `postfix-attempt1-gets-return-type-error.log` and debug log entries
at 21:55:28–21:55:42 UTC on 23-Dec-2026.

- After the `build_response()` fix, valid requests worked, but invalid
  requests still produced a fatal HTML response (HTTP 200):
  `SMA\Management\UpdateProductApi::get_items(): Return value must be of type
  WP_REST_Response, WP_Error returned` (lines 150/210/194/257/159 depending on
  the validation branch), and the same for `UpdateProductByBotApi::get_items()`
  (lines 130/139).
- Cause: `public function get_items( WP_REST_Request $request ): WP_REST_Response`
  while the method returns `new WP_Error(...)` for validation and not-found
  cases. The docblock already declares `@return WP_REST_Response|WP_Error`.
- This is directly related to the same endpoints' response contract and
  blocked the required "invalid input fails safely" verification. It was
  fixed in the same corrective scope.

---

## 5. D01 root cause and exact remediation

### 5.1 Execution path traced

1. **Kernel and route registration.**
   - `src/Plugin.php` requires both endpoint files (lines 103–104) and
     registers `management.updateproduct` / `management.updateproductbybot`
     (lines 287–291). Each constructor adds `rest_api_init` →
     `register_routes()`.
   - `UpdateProductApi::register_routes()` registers `synergy/v1`
     `/updateproduct` with `WP_REST_Server::READABLE` (GET), callback
     `get_items`, `permission_callback` `check_permission`, args `id`
     (required string, `sanitize_text_field`), `price` (optional),
     `sale_price` (optional), `is_in_stock` (required).
   - `UpdateProductByBotApi::register_routes()` registers `synergy/v1`
     `/updateproductbybot` with GET, callback `get_items`,
     `permission_callback` `check_permission`, args `id` (required) and
     `update_by_bot` (optional).
   - Live route inventory confirms both routes are GET and have a callable
     `permission_callback` (`e01-runtime-baseline.txt`).
2. **Permission callback and authorization.**
   - `UpdateProductApi::check_permission()`: anonymous → 401
     `rest_forbidden`; `manage_woocommerce` → true; `edit_products` without
     `manage_woocommerce` → true; otherwise 403 `rest_forbidden`.
     `get_items()` then checks object-level `current_user_can( 'edit_post',
     $auth_target )`; a variation targets the parent product post and fails
     closed with 403 if the parent does not resolve.
   - `UpdateProductByBotApi::check_permission()`: anonymous → 401
     `rest_forbidden`; `manage_woocommerce` → true; otherwise 403
     `rest_forbidden` ("You are not allowed to update products by bot.").
3. **Validation and sanitization.**
   - Route args are sanitized with `sanitize_text_field`.
   - `UpdateProductApi::get_items()`: `parse_product_id()` (strict digits,
     structure rejection, overflow clamp) rejects invalid id with 400
     `sma_rest_invalid_id`; missing product 404 `sma_rest_product_not_found`;
     object authorization 403; `is_in_stock` must be `'0'` or `'1'` (400
     `sma_rest_invalid_stock`); `normalize_price()` rejects invalid price
     (400 `sma_rest_invalid_price`); invalid sale price 400
     `sma_rest_invalid_sale_price`; sale price greater than effective regular
     price 400 `sma_rest_sale_price_exceeds_regular`.
   - `UpdateProductByBotApi::get_items()`: `parse_product_id()` rejects
     invalid id 400 `sma_rest_invalid_id`; missing product 404
     `sma_rest_product_not_found`; `update_by_bot` becomes `1` only when the
     trimmed value is `'1'`, otherwise `0` (unchanged semantics).
4. **Mutation and persistence.**
   - `UpdateProductApi`: after all validation, sets stock status, regular
     price/price, sale price (set/clear/keep semantics), then one
     `$product->save()`.
   - `UpdateProductByBotApi`: `update_post_meta( $id, 'update_by_bot', … )`,
     then `$product->save()`.
5. **Response construction and serialization.**
   - Both call `build_response( $product )`, which returns
     `(object) [ 'success' => true ]`, then `rest_ensure_response( $response )`.
   - **Defect:** `private function build_response( object $product ): stdClass`
     is inside namespace `SMA\Management`; unqualified `stdClass` resolved to
     `SMA\Management\stdClass`, but the returned object is global `stdClass`.
     PHP threw TypeError after `save()` had already committed. This occurred
     on PHP 7.4 and 8.2.
   - **Second defect:** `get_items(): WP_REST_Response` rejected the returned
     `WP_Error` on invalid requests with a TypeError.

### 5.2 Exact remediation

| File | Change |
| --- | --- |
| `src/Management/UpdateProductApi.php` | Added `use stdClass;` after `use WP_Error;`. Changed `public function get_items( WP_REST_Request $request ): WP_REST_Response` to `public function get_items( WP_REST_Request $request )`. |
| `src/Management/UpdateProductByBotApi.php` | Same two changes. |

No capability check, validation rule, error code, status code, permission
callback, business logic or route method was changed. The return type of
`get_items()` is documented in its docblock as `WP_REST_Response|WP_Error`;
removing the PHP return type is the minimal PHP 7.4-compatible way to let
WordPress REST convert a `WP_Error` into its proper JSON error response.

### 5.3 Nearby methods and call sites inspected

- Only `build_response()` in the two endpoint classes used the unqualified
  `stdClass` return type. `use stdClass;` was already the repository convention
  elsewhere.
- Both classes' `check_permission()` has no return type declaration and
  already returns `WP_Error|true`.
- Both `get_items()` methods were the only methods in these two endpoint
  classes with the `WP_REST_Response` return-type conflict. No unrelated
  class was changed.
- Architectural observation (not redesigned): both endpoints mutate on `GET`
  (pre-existing record D-08). This was documented, not changed.

---

## 6. C01 test changes and assertion coverage

### 6.1 Spec 02 changes

File: `cypress/e2e/02-manager-flows.spec.cy.js`.

- The three existing manager tests (representatives list, withdrawals status
  dialog, commission settings save) are unchanged in behavior and assertions.
- The two old product tests asserted only that a request URL was issued. They
  were replaced by a product describe block with six tests and helper
  functions (`searchFixture`, `assertBaselineUnchanged`).
- Only fixture-owned records are created and cleaned up: `beforeEach` runs
  `php tests/live/product-write-fixture.php seed`; `afterEach` runs
  `php tests/live/product-write-fixture.php reset`.

### 6.2 New assertions

| Test | Assertions |
| --- | --- |
| 1. Edit success | UI dialog edits price `175000`, sale price `125000`, toggles stock out of stock. Request is `GET` with path `/wp-json/synergy/v1/updateproduct` and params `id` (fixture id), `price=175000`, `sale_price=125000`, `is_in_stock=0`. HTTP status 200; body deep-equals `{success:true}`. Success snackbar visible; grid shows `ناموجود`. Fixture inspect confirms persisted regular `175000`, sale `125000`, stock `outofstock`, bot flag unchanged `0`. |
| 2. Edit forced 500 | Intercept returns HTTP 500 with message `SMA E2E forced server failure`. Error message visible; success snackbar does not exist; grid still shows `موجود`. Fixture inspect confirms baseline unchanged (regular `150000`, no sale, `instock`, bot `0`). |
| 3. Bot flag success (both directions) | First toggle: `GET` path `/wp-json/synergy/v1/updateproductbybot`, params `id`, `update_by_bot=1`; HTTP 200; body `{success:true}`; success snackbar; switch checked; fixture `update_by_bot=1` and unrelated price/sale/stock unchanged. Second toggle: `update_by_bot=0`; HTTP 200; body `{success:true}`; switch unchecked; fixture `update_by_bot=0`. |
| 4. Bot flag forced 500 | Intercept returns HTTP 500 with message `SMA E2E forced bot failure`. Error visible; no success snackbar; switch stays unchecked; fixture baseline unchanged. |
| 5. Unauthorized requests | Guest (cookies cleared): both endpoints return 401 `rest_forbidden`; baseline unchanged. Fixture subscriber `sma_e2e_product_viewer` logged in: both endpoints return 403 `rest_forbidden`; baseline unchanged. |
| 6. Invalid requests | Admin nonce: `updateproduct` id `abc` → 400 `sma_rest_invalid_id`; price `abc` → 400 `sma_rest_invalid_price`; stock `maybe` → 400 `sma_rest_invalid_stock`; price `100`, sale `200` → 400 `sma_rest_sale_price_exceeds_regular`; unknown id `999999999` → 404 `sma_rest_product_not_found`; `updateproductbybot` id `abc` → 400 `sma_rest_invalid_id`; unknown id → 404 `sma_rest_product_not_found`. Baseline unchanged after all requests. |

Error tests use intercepted 500 responses to check the UI behavior ("no false
success on server error") without writing invalid data. They do not replace
real endpoint verification: tests 1, 3 and 5 use the real endpoints, and test
6 uses the real endpoints with invalid input. No existing assertion was
weakened.

### 6.3 Fixture safety

`tests/live/product-write-fixture.php`:

- `seed` creates or normalizes only the product with marker
  `_sma_e2e_product_write_fixture` = 1 and SKU
  `sma-e2e-product-write-fixture`; refuses if the SKU belongs to a non-fixture
  product; stores its id in option `_sma_e2e_product_write_fixture_id`;
  creates/normalizes subscriber `sma_e2e_product_viewer`.
- `inspect <id>` returns read-only product state.
- `reset` deletes only marker-owned fixture products, the fixture option and
  the fixture viewer user.
- `probe-admin-seed` / `probe-admin-reset` are separate commands for the
  temporary Cypress administrator; this administrator survives per-test reset
  and was removed explicitly after all Cypress runs.
- Cleanup verified in `cleanup-and-health.log`.

---

## 7. E01 runtime drift investigation

### 7.1 Current runtime baseline (captured 2026-12-23T22:18:06Z; tooling captured 2026-12-24T14:56:01Z)

Evidence: `e01-runtime-baseline.txt`, `e01-tooling-versions.txt`,
`e01-dokan-probe.txt`, `e01-timeline-compatibility.txt`.

| Item | Current state | WP10-1 inventory |
| --- | --- | --- |
| WordPress | `7.2`; `$wp_db_version` option `db_version` = `64486` | `7.1.5`; DB revision `61833` |
| PHP CLI | `8.2.27` | (available) |
| PHP web | `8.2.27` (`Server: Apache/2.4.62 (Win64) PHP/8.2.27 mod_fcgid/2.3.10-dev`, `X-Powered-By: PHP/8.2.27`) | (available) |
| PHP other | `7.4.33` CLI | (available) |
| WooCommerce | `10.4.5` (active) | `10.4.5` |
| Dokan Lite | `5.3.11` (active; constant and `dokan()->version` both `5.3.11`) | `4.2.4` |
| MySQL | `9.1.0` (`$wpdb->db_version()` / `SELECT VERSION()`) | (recorded) |
| HPOS | custom order tables enabled = `yes`, created = `yes`, data sync = `no` | unchanged |
| Node / npm | `v26.13.1` / `12.2.2` | — |
| Cypress | `15.17.0` (Electron 138 headless) | — |
| PHPUnit | `9.6.38` | — |
| Plugin | `synergy-multivendor-agents` header `1.0.1`, active | unchanged |
| Dokan seller users | `1` | — |
| Active plugins | 8: `dokan-lite`, `fakerpress`, `synergy-multivendor-agents`, `synergy-order-rules`, `synergy-role-manager`, `synergy-test`, `woocommerce`, `wp-rule-test-page` | Dokan and WooCommerce active |

Dokan function probes: `dokan_get_vendor` present, `dokan_get_vendor_by_user_id`
absent, `dokan_is_seller_enabled` present, `dokan_get_store_info` present.
`tests/live/probe-dokan.php` reports adapter `dokan`: available true,
operational true, capabilities `vendor_lookup` true, `store_lookup` true,
surface `dokan`.

### 7.2 Timeline evidence: before or after WP10-2 full run

Evidence: `e01-timeline-compatibility.txt`.

| Event | Timestamp (UTC) | Basis |
| --- | --- | --- |
| WP10-1 environment inventory file | 2026-12-22 15:49:06 | file mtime |
| WordPress core files (`wp-includes/version.php`, `wp-settings.php`, `wp-admin/about.php`) | ctime 2026-12-22 17:13 UTC | file ctime |
| Dokan Lite files (`dokan.php`, `includes/functions.php`, directory) | mtime/ctime 2026-12-22 17:33 UTC | file mtime/ctime |
| `wp-content/upgrade-temp-backup` directory | 2026-12-22 22:19:55 UTC (local 2026-12-23 01:49:55 +0330); 0 files | directory mtime |
| WP10-2 full run start | 2026-12-22 22:37:23 UTC | preflight line in `e2e-full-wp10-2.log` |
| WP10-2 full run end | 2026-12-22 23:46:33 UTC | final line in `e2e-full-wp10-2.log` |
| WP core / Dokan Lite files newer than WP10-2 start (maxdepth 3) | count `0` | `find` |

**Finding.** Available filesystem timestamps put the WordPress 7.2 core copy
(17:13 UTC) and Dokan Lite 5.3.11 (17:33 UTC) before the WP10-2 run start
(22:37:23 UTC), and no WP core or Dokan Lite file is newer than that start
(maxdepth 3). The empty `upgrade-temp-backup` directory has a later mtime
(22:19:55 UTC), still before the run start; it contains no files and does not
show a version change. This **supports** the conclusion that the WP10-2 full
run executed on the current WP 7.2 / Dokan 5.3.11 versions and that its
evidence remains applicable to the current runtime.

**Uncertainty preserved.** WP10-2 did not log runtime versions. Filesystem
timestamps are strong supporting evidence but are not a logged version record.
The exact historical WordPress update time cannot be proven from
`version.php` mtime (package date 2026-12-08) or from the empty backup
directory. No historical versions are guessed. The WP10-2 source/build
identity remains proven by the 402-file manifest and artifact hashes.

### 7.3 Compatibility declarations and integration points inspected

- Our plugin header: `Version: 1.0.1`, `Requires at least: 5.2`,
  `Requires PHP: 7.4`; no `Requires Plugins:` header, no WC tested-up-to
  header, no WordPress tested-up-to header.
- WooCommerce 10.4.5 header: `Requires at least: 6.8`, `Requires PHP: 7.4`.
- Dokan Lite 5.3.11 header: `Requires Plugins: woocommerce`,
  `WC requires at least: 8.5.0`, `WC tested up to: 11.0.1`.
- Our plugin has no `FeaturesUtil::declare_compatibility` usage and no HPOS
  declaration; only code comments mention HPOS-safe CRUD. This is carried
  item R-16, unchanged.
- Dokan Lite contains HPOS-aware code (`OrderUtil::is_hpos_enabled()` and
  related HPOS branches); no Dokan HPOS incompatibility was observed in
  read-only inspection.
- Our Dokan integration point `src/Portal/DokanProviderAdapter.php` uses
  function-existence guards for both `dokan_get_vendor_by_user_id` (older) and
  `dokan_get_vendor` (Dokan 4.x/5.x), and `dokan_get_store_info`.
- Product-write endpoints do not call Dokan. They use WooCommerce CRUD
  (`wc_get_product`, `WC_Product::save`) and work on the HPOS-enabled site.

### 7.4 Compatibility checks actually executed

| Check | Result | Evidence |
| --- | --- | --- |
| Reflection of both endpoint classes on PHP 8.2.27 and 7.4.33 | Post-fix: declared type `stdClass`; return OK on both | `postfix-verification.log` |
| Live curl of both endpoints on WP 7.2 / WC 10.4.5 / Dokan 5.3.11 / HPOS enabled / PHP 8.2.27 | 200 JSON on valid, typed 400/404 on invalid, 401/403 on unauthorized | `postfix-verification.log` |
| Focused Cypress Spec 02 (and Specs 03, 08) on current runtime | 9/9 and 5/5 pass | `cypress-02-corrected.log`, `cypress-03-08-dependent.log` |
| PHP lint affected files on PHP 8.2.27 and 7.4.33 | No syntax errors | `php-lint-affected.log` |
| Validation unit runner 18 cases on both runtimes | 18/18 pass both | `php-unit-runners-*.log` |
| `run-admin-app-rest.php` on both runtimes | 20/20 pass both | `php-unit-targeted-*.log` |
| `run-p82-dokan-adapter.php` on both runtimes | 5/5 pass both | `php-unit-targeted-*.log` |
| Static harness on both runtimes | 745/745 pass both | `static-harness-*.log` |
| Read-only `probe-dokan.php` on current runtime | Adapter available/operational; vendor/store lookup capabilities true | `e01-dokan-probe.txt` |

### 7.5 Inspected or inferred, not executed

- WP10-2 full 45-spec browser suite was not re-run; its runtime applicability
  rests on the timeline evidence and unchanged candidate source.
- Spec 15 (Dokan present browser flow) was not re-run because the temporary
  fixture administrator has no Dokan vendor metadata; WP10-2 spec 15 evidence
  is reused under the timeline finding.
- HPOS declaration absence is code inspection only; HPOS behavior was exercised
  by the real product-write curl and focused browser tests, not by a new full
  checkout/refund run.
- A Dokan-origin admin notice was observed in the failed attempt screenshot:
  "The Follow Store module has been automatically deactivated due to
  incompatibility with the current versions of Dokan Lite and Dokan Pro.
  Please update Dokan Pro to the latest version and then reactivate the Follow
  Store module." Only `dokan-lite` 5.3.11 is installed (no Dokan Pro plugin in
  the plugin list). This is recorded as a Dokan-side observation (O-03); no
  Dokan configuration was changed, and it does not affect the product-write
  endpoints.

### 7.6 Compatibility risks and evidence applicability

- WordPress 7.2 and Dokan 5.3.11 are newer than the WP10-1 inventory but meet
  the declared minimum requirements of our plugin (WP 5.2+, PHP 7.4+).
- Dokan 5.3.11 no longer exports `dokan_get_vendor_by_user_id`; the adapter
  guards this absence and passes the 5-case adapter runner. No Dokan-dependent
  failure was observed in the executed checks.
- Dokan Lite 5.3.11 requires WooCommerce at least 8.5.0 and is tested up to
  11.0.1; WooCommerce 10.4.5 is within that range.
- Follow Store module notice is a Dokan-side incompatibility notice; only
  Dokan Lite is installed. Recorded for owner awareness; no change made.
- Evidence applicability: WP10-2 full run evidence likely applies to the
  current runtime based on timestamps and untouched candidate source, with
  the explicit limitation that WP10-2 did not log runtime versions. Product
  write evidence is now superseded by this phase's spec 02 pass on the
  recorded current runtime. WP10-1 inventory and WP10-2/WP10-3 records are
  preserved unchanged.
- No re-verification of Dokan-absent fallback (spec 16, 4 pending, BLOCKED)
  was possible; Dokan remains active and unchanged.

---

## 8. Files changed, with reasons

| File | Change | Reason |
| --- | --- | --- |
| `src/Management/UpdateProductApi.php` | Added `use stdClass;`; removed `: WP_REST_Response` return type on `get_items()` | D01 root cause and directly related invalid-input TypeError |
| `src/Management/UpdateProductByBotApi.php` | Same two changes | D01 root cause and directly related invalid-input TypeError |
| `cypress/e2e/02-manager-flows.spec.cy.js` | Replaced two weak product tests with six product-write tests and fixture helpers; updated header comment; manager tests unchanged | C01 response/persistence/negative coverage |
| `tests/live/product-write-fixture.php` | New fixture script (`seed`, `inspect`, `reset`, `probe-admin-seed`, `probe-admin-reset`) | C01 deterministic data and safe cleanup |
| `docs/phases/phase-10/CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md` | New report | Required deliverable |
| `docs/reports/evidence/wp10-3-corrective-2026-12-23/` | New evidence files, manifest, checksums | Required evidence |
| `docs/phases/phase-10/RISK_AND_TECHNICAL_DEBT_REGISTER.md` | R-27/R-28/R-29 updated with corrective status and new observations | Keep register current |
| `docs/phases/phase-10/SCOPE_ASSESSMENT.md` | Corrective status added; WP10-3-D01 row updated | Keep scope record current |
| `docs/reports/role-based-e2e-coverage-matrix.md` | ADM-03/ADM-08/ADM-11/ADM-38 and totals/run record updated | Reflect corrected coverage and defect remediation |
| `docs/reports/feature-to-test-evidence-traceability.md` | ADM-03/ADM-08/ADM-24 updated | Reflect corrected tests and fixed defect |
| `docs/reports/comprehensive-product-audit-and-e2e-coverage-report.md` | §24 added for this corrective phase | Keep audit record current |

No build artifact, frontend source, dependency manifest, configuration file,
database schema or accepted historical report (Phase 9, WP10-2, WP10-3) was
changed.

---

## 9. Tests executed and exact results

Evidence folder: `docs/reports/evidence/wp10-3-corrective-2026-12-23/`.

| Check | Command / procedure | Exact result | Evidence file |
| --- | --- | --- | --- |
| Baseline evidence integrity | `sha256sum -c SHA256SUMS` in WP10-3 evidence folder | 17/17 OK (re-verified at cleanup) | `wp10-3-evidence-reverify.log` |
| PHP lint affected files | `php -l` and PHP 7.4.33 `php -l` on both endpoint files + fixture | No syntax errors on both runtimes | `php-lint-affected.log` |
| JS syntax check | `node --check cypress/e2e/02-manager-flows.spec.cy.js` | OK | `php-lint-affected.log` |
| Validation unit runner | `php tests/unit/run.php` on 8.2.27 and 7.4.33 | 18 passed, 0 failed on both | `php-unit-runners-8.2.27.log`, `php-unit-runners-7.4.33.log` |
| Admin REST security runner | `php tests/unit/run-admin-app-rest.php` on both runtimes | 20 passed, 0 failed on both | `php-unit-targeted-8.2.27.log`, `php-unit-targeted-7.4.33.log` |
| Dokan adapter runner | `php tests/unit/run-p82-dokan-adapter.php` on both runtimes | 5 passed, 0 failed on both | `php-unit-targeted-8.2.27.log`, `php-unit-targeted-7.4.33.log` |
| Static security harness | `php tests/security-phase1-static.php` on both runtimes | 745 assertions passed on both | `static-harness-8.2.27.log`, `static-harness-7.4.33.log` |
| Pre-fix reflection + curl reproduction | Reflection on both runtimes; admin session POST login; GET both endpoints on fixture product | TypeError both classes; HTTP 200 fatal HTML body; writes persisted | `prefix-reproduction.log` |
| Post-fix curl verification | Valid updateproduct (price/sale/stock), bot on, bot off; invalid cases; guest; subscriber; inspect after each | Both endpoints 200 JSON `{"success":true}` with persisted state; invalid 400/404 typed codes; guest 401; subscriber 403; state unchanged on refusal | `postfix-verification.log` |
| Intermediate invalid-input failure | First post-fix run before `get_items()` return-type fix | TypeError `get_items(): WP_REST_Response, WP_Error returned`; HTTP 200 fatal HTML; debug log 8 entries 21:55:28–21:55:42 UTC | `postfix-attempt1-gets-return-type-error.log`, `wp-debug-log-corrective-extract.txt` |
| Spec 02 product-write + manager E2E | Cypress run with temporary fixture admin; proxy bypass; `--spec cypress/e2e/02-manager-flows.spec.cy.js` | 9 tests, 9 passed, 0 failed, 0 pending, 0 skipped, exit 0, duration 6:39 | `cypress-02-corrected.log` |
| Dependent admin/RTL + search E2E | Cypress run with `--spec 03,08` | Spec 03 4/4, Spec 08 1/1; 5 passed, exit 0, duration 0:43 | `cypress-03-08-dependent.log` |
| Spec 02 attempts kept for transparency | Attempt 1 failed before tests (environment proxy); attempt 2 timed out due wrong intercept alias and test timing (not a product failure) | Both superseded by passing attempt; failure screenshot kept | `cypress-02-corrected-attempt1.log`, `cypress-02-corrected-attempt2-timeout.log`, `cypress-02-attempt2-failure.png` |
| Dokan read-only probe | `php tests/live/probe-dokan.php` | Adapter `dokan`: available true, operational true, vendor_lookup true, store_lookup true | `e01-dokan-probe.txt` |
| Runtime baseline | Read-only WP-CLI eval script | WP 7.2 / DB 64486; WC 10.4.5; Dokan 5.3.11; MySQL 9.1.0; HPOS enabled/created/sync no; routes GET + callable permission callbacks | `e01-runtime-baseline.txt` |
| Tooling/web baseline | HTTP headers, PHP/Node/npm/Cypress/PHPUnit/MySQL checks | Apache/PHP 8.2.27; PHP 7.4.33; Node 26.13.1; npm 12.2.2; Cypress 15.17.0; PHPUnit 9.6.38; MySQL 9.1.0 | `e01-tooling-versions.txt` |
| Cleanup and health | Fixture resets, read-only WP-CLI cleanup check, HTTP health | All fixture records/users absent; home 200; REST 200; maintenance no | `cleanup-and-health.log` |
| WP10-3 evidence integrity | `sha256sum -c` on preserved WP10-3 evidence | 17/17 OK | `wp10-3-evidence-reverify.log` |

Exact post-fix curl results (`postfix-verification.log`, fixture product 1571):

- `updateproduct?id=1571&price=180000&sale_price=140000&is_in_stock=0` →
  `{"success":true}`, HTTP 200, `application/json; charset=UTF-8`; inspect:
  regular `180000`, sale `140000`, stock `outofstock`, bot `0`.
- `updateproductbybot?id=1571&update_by_bot=1` → `{"success":true}`, HTTP 200;
  inspect: bot `1`.
- `updateproductbybot?id=1571&update_by_bot=0` → `{"success":true}`, HTTP 200;
  inspect: bot `0`.
- Invalid: id `abc` 400 `sma_rest_invalid_id`; price `abc` 400
  `sma_rest_invalid_price`; stock `maybe` 400 `sma_rest_invalid_stock`; price
  100/sale 200 400 `sma_rest_sale_price_exceeds_regular`; unknown id 404
  `sma_rest_product_not_found`; bot id `abc` 400 `sma_rest_invalid_id`; bot
  unknown id 404 `sma_rest_product_not_found`; inspect unchanged.
- Guest: both endpoints 401 `{"code":"rest_forbidden","data":{"status":401}}`.
- Subscriber viewer: updateproduct 403 `rest_forbidden` ("You are not allowed
  to update products."), bot 403 `rest_forbidden` ("You are not allowed to
  update products by bot."); inspect unchanged.

Not executed in this phase:

- Full 45-spec Cypress run (rationale in §10).
- PHPUnit integration suite (34 skipped, BLOCKED), PHPUnit unit mode (not
  rerun; validation unit runners executed instead).
- Dokan-absent Spec 16 (4 pending, BLOCKED).
- Spec 15 (Dokan present browser flow; fixture administrator limitation).
- Production build / ESLint (no frontend source or build change; only Cypress
  spec JS changed and passed `node --check`).

---

## 10. Regression scope and limitations

**Regression scope chosen:**

- Focused product-write browser tests in Spec 02 (six new tests) and the three
  existing manager tests in the same spec.
- Dependent specs: Spec 03 (navigation, RTL, error surfaces) and Spec 08
  (products search control) because the product page uses the products read
  endpoint and the admin app shell.
- PHP lint on affected files under both supported runtimes.
- Validation unit runner and targeted admin REST / Dokan adapter runners under
  both runtimes.
- Static security harness under both runtimes.
- Real HTTP verification of both endpoints and all refusal/invalid branches.

**Why a full 45-spec run was not repeated:** the change is limited to two PHP
endpoint classes and one fixture-backed spec. The candidate was otherwise
unchanged; the shared site is the same environment used by WP10-2; focused
Cypress runs took about 7 minutes total versus about 1 hour for a full run and
would write many unrelated fixtures on the shared site. Dependent Specs 03 and
08 passed, and PHP/static gates passed. The WP10-2 full-run evidence remains
the broader regression baseline under the E01 timeline finding.

**Limitations:**

- WP10-2 runtime versions were not logged; timeline applicability rests on
  filesystem timestamps and unchanged candidate source (§7).
- PHPUnit integration suite (34 skipped) and Dokan-absent Spec 16 (4 pending)
  remain BLOCKED by missing isolated environments.
- Spec 15 was not rerun; Dokan compatibility was checked read-only via the
  Dokan probe and adapter unit runner.
- Dokan-origin admin notice about the Follow Store module was observed; no
  Dokan configuration was changed.
- No real payment provider; no money movement.
- Shared development site only; no clone/database/infrastructure was created.
- Static harness warning O-01 is pre-existing and unchanged.

---

## 11. Security, authorization and data-integrity verification

- **Authentication and capability checks unchanged.**
  - Guest requests to both endpoints return 401 `rest_forbidden` and do not
    modify state.
  - Authenticated subscriber `sma_e2e_product_viewer` gets 403
    `rest_forbidden` on both endpoints and does not modify state.
  - `UpdateProductApi` still requires logged-in plus `manage_woocommerce` or
    `edit_products` at route level and object-level `edit_post`; the variation
    parent check is unchanged.
  - `UpdateProductByBotApi` still requires logged-in plus `manage_woocommerce`;
    unchanged.
  - No capability requirement, permission callback, validation rule or error
    code was removed or weakened.
- **Validation and error responses.** Invalid id, price, stock, sale>regular
  and unknown product return the existing typed 400/404 JSON errors; no save
  occurs before validation succeeds. Errors no longer produce a fatal HTML
  body.
- **No misleading success on error.** Forced 500 responses in Spec 02 show an
  error message, no success snackbar, and unchanged persisted state. Real
  invalid requests do not return success or change state.
- **Data integrity.** UpdateProductApi still validates all inputs before a
  single save; UpdateProductByBotApi validates id and product existence before
  writing metadata and saving. Persisted values matched the responses.
- **No security/financial impact introduced.** No authentication, capability,
  nonce, route method or financial code changed. No Journal entry, settlement
  batch or payment operation is involved. The earlier fatal responses exposed
  debug HTML; this is environment-level debug display behavior (recorded
  observation O-04), not changed because configuration changes are not
  authorized.
- **Cleanup integrity.** Only fixture-owned product, option, viewer user and
  temporary probe admin were created; all were removed and verified absent.
  No pre-existing product, user, order or setting was modified.

---

## 12. Before/after behavior

| Scenario | Before | After |
| --- | --- | --- |
| Valid admin product edit (`updateproduct`) | Write persisted, then `build_response()` TypeError (declared `SMA\Management\stdClass`); pre-fix measured HTTP 200 with fatal HTML body; no JSON success contract | HTTP 200 `application/json`, body `{"success":true}`; regular/sale/stock persisted; UI shows success and refreshed stock label |
| Valid admin bot toggle (`updateproductbybot`) | Write persisted, then TypeError; measured HTTP 200 fatal HTML body; no JSON success contract | HTTP 200 `application/json`, body `{"success":true}`; bot flag persisted `1` and `0`; UI shows success |
| Invalid input (either endpoint) | TypeError in `get_items(): WP_REST_Response, WP_Error returned`; fatal HTML body; no typed 400/404 response | Typed JSON 400/404 (`sma_rest_invalid_id`, `sma_rest_invalid_price`, `sma_rest_invalid_stock`, `sma_rest_sale_price_exceeds_regular`, `sma_rest_product_not_found`); no state change |
| Guest request | 401 typed JSON (permission callback already worked) | 401 typed JSON; no state change |
| Authenticated subscriber | 403 typed JSON (permission callback already worked) | 403 typed JSON; no state change |
| Forced server error in UI | Old test did not assert UI behavior or persisted state | Error visible, no success message, state unchanged |
| Debug log fatals | Pre-fix reproduction 2 fatals at 21:53 UTC; intermediate `get_items` fatals 21:55 UTC | No new product-write fatals after the fix; post-fix and Cypress runs produced none. Separate observation O-05: one unrelated WooCommerce admin-ajax timeout fatal at 24-Dec-2026 11:36:25 UTC (outside corrective tests; see §13) |

---

## 13. Remaining findings and risks

- **WP10-3-D01 (R-27):** fixed in this corrective phase. Both endpoint classes
  return 200 `{"success":true}` with correct persistence. Also fixed the
  directly related `get_items()` `WP_Error` return-type fatal.
- **WP10-3-C01 (R-28):** corrected for response status, body, persistence,
  error handling, unauthorized and invalid cases in Spec 02. Residual
  improvement (optional, not authorized/required): PHP unit coverage of
  `build_response()`/`get_items()` success paths; not added to avoid scope
  expansion.
- **WP10-3-E01 (R-29):** current baseline recorded; timeline evidence supports
  WP10-2 applicability to current WP 7.2 / Dokan 5.3.11; historical versions
  remain not logged in WP10-2 evidence, so uncertainty is explicit. Recommend
  pinning runtime versions in any WP10-4 run.
- **Observation O-03 (new, Low, Dokan-side):** Dokan admin notice says Follow
  Store module was automatically deactivated due to incompatibility with the
  current Dokan Lite / Dokan Pro versions; only Dokan Lite 5.3.11 is
  installed. No configuration change made; not a regression in our product
  endpoints; owner should be aware for Dokan-dependent scope.
- **Observation O-04 (new, Low, environment):** pre-fix fatal errors displayed
  as HTML with HTTP 200 (Xdebug/PHP display output) instead of a typed REST
  error. This is environment debug configuration; not changed in this phase.
- **Observation O-05 (new, Low, environment, unrelated):** final debug-log
  capture contains one PHP fatal at 24-Dec-2026 11:36:25 UTC:
  `Maximum execution time of 300 seconds exceeded` in
  `wp-content/plugins/woocommerce/includes/class-wc-brands-brand-settings-manager.php:69`,
  with stack through `wp-admin/admin-ajax.php` during WooCommerce Brands
  package init. It is outside the corrective test window and outside this
  plugin's code; no corrective endpoint or test was running at that time.
  Site health after it is home=200, REST=200. Recorded, not investigated or
  changed in this phase.
- **Architectural observation D-08:** both endpoints still use GET for
  state-changing writes. Documented only; no API redesign in this phase.
- **Carried-forward findings unchanged:** WP10-2-D01 (Medium, fail-closed
  settlement UI reject/cancel), WP10-2-D02, WP10-2-D03, WP10-2-A01; R-12
  C82-DEF-1; R-13 legacy undefined helpers; R-16 HPOS declaration absent;
  R-19 open business decisions; Dokan-absent spec 16 BLOCKED (4 pending);
  PHPUnit integration BLOCKED (34 skipped); real payment provider out of
  scope; pre-existing O-01 static harness warning; O-02 version metadata
  mismatch (plugin header 1.0.1 vs package.json 1.0.0).
- **No critical security, authorization, data-integrity or financial-safety
  issue was discovered in this phase.**

---

## 14. Evidence inventory and checksum verification

Folder: `docs/reports/evidence/wp10-3-corrective-2026-12-23/`.
Manifest: `EVIDENCE-MANIFEST.md`. Checksums: `SHA256SUMS` (covers all evidence
files except `SHA256SUMS` itself). Verify from the plugin root:

```bash
(cd docs/reports/evidence/wp10-3-corrective-2026-12-23 && sha256sum -c SHA256SUMS)
```

| File | Role | Result |
| --- | --- | --- |
| `prefix-reproduction.log` | Pre-fix reflection + live curl reproduction | TypeError both runtimes; HTTP 200 fatal HTML; writes persisted |
| `postfix-verification.log` | Post-fix reflection + curl + invalid/unauthorized checks | Both endpoints 200 JSON; persisted; invalid 400/404; guest 401; subscriber 403; state unchanged |
| `postfix-attempt1-gets-return-type-error.log` | Intermediate failure proving direct `get_items()` type defect | TypeError `WP_REST_Response, WP_Error returned` |
| `php-lint-affected.log` | PHP lint both runtimes + JS syntax check | Pass |
| `php-unit-runners-8.2.27.log`, `php-unit-runners-7.4.33.log` | Validation unit runner | 18/18 each |
| `php-unit-targeted-8.2.27.log`, `php-unit-targeted-7.4.33.log` | Admin REST (20) + Dokan adapter (5) | All pass each runtime |
| `static-harness-8.2.27.log`, `static-harness-7.4.33.log` | Static security harness | 745 assertions pass each |
| `cypress-02-corrected.log` | Final Spec 02 run | 9/9 pass, exit 0, 6:39 |
| `cypress-03-08-dependent.log` | Spec 03 + 08 run | Spec 03 4/4, Spec 08 1/1, 5/5, exit 0, 0:43 |
| `cypress-02-corrected-attempt1.log` | Attempt 1 (environment proxy issue before tests) | Superseded |
| `cypress-02-corrected-attempt2-timeout.log` | Attempt 2 (intercept wait timeout due test locator issue) | Superseded |
| `cypress-02-attempt2-failure.png` | Attempt 2 failure screenshot (also shows Dokan notice) | Historical attempt evidence |
| `e01-runtime-baseline.txt` | Current runtime/HPOS/routes/functions baseline | Recorded |
| `e01-tooling-versions.txt` | Web/Apache/PHP/Node/npm/Cypress/PHPUnit/MySQL versions | Recorded |
| `e01-dokan-probe.txt` | Read-only Dokan adapter probe | Available/operational |
| `e01-timeline-compatibility.txt` | File timestamps, WP10-2 run markers, headers, HPOS/Dokan declarations | Timeline recorded; uncertainty explicit |
| `wp-debug-log-corrective-extract.txt` | Read-only debug log extract for corrective fatals (final capture after all runs) | 2 build_response fatals + 8 get_items fatals pre-fix; no product-endpoint fatal after fix; one unrelated WooCommerce admin-ajax timeout fatal at 24-Dec-2026 11:36:25 UTC (O-05) |
| `wp10-3-evidence-reverify.log` | SHA-256 verification of preserved WP10-3 evidence | 17/17 OK |
| `cleanup-and-health.log` | Fixture cleanup, WP-CLI cleanup check, site health | All absent; home 200; REST 200; maintenance no |
| `corrective-changed-files.sha256` | SHA-256 of changed/new files | Recorded |
| `EVIDENCE-MANIFEST.md` | Evidence manifest | Present |
| `SHA256SUMS` | SHA-256 checksums of evidence files | Verified (see manifest final note) |

---

## 15. Corrective phase completion classification

**Completion classification: COMPLETE.**

- D01: both endpoints no longer produce the reported TypeError; both return
  correct HTTP 200 JSON with persisted state; authorization and validation are
  intact; the directly related invalid-input TypeError was fixed and verified.
- C01: Spec 02 asserts method, URL/params, HTTP status, response body,
  persisted state, error no-false-success, unauthorized refusal, invalid
  refusal without persistence and unchanged state. Positive and negative cases
  are covered; no existing assertion was weakened.
- E01: current runtime baseline recorded; timeline evidence and historical
  uncertainty explicit; compatibility declarations inspected; read-only Dokan
  probe and targeted compatibility checks executed; blockers documented.
- Evidence folder, manifest and checksum manifest delivered; registers and
  reports updated minimally.

**Separate RC assessment: READY WITH EXPLICIT LIMITATIONS for WP10-4 review.**

The fixed High defect and test-coverage gap are closed with evidence on the
current runtime. Limitations are explicit: WP10-2 historical runtime versions
not logged (timeline evidence only); carried-forward Medium fail-closed defect
WP10-2-D01 and PO decisions D02/D03/A01 remain open; Dokan-absent spec 16 (4
pending) and PHPUnit integration (34 skipped) remain BLOCKED; real payment
provider remains out of scope; no full 45-spec rerun was performed; Dokan
Follow Store notice and HPOS declaration absence remain recorded items.

This report does not make the final Phase 10 go/no-go decision.

---

## 16. Recommendation for subsequent Product Owner review

1. Review this report and the evidence manifest/checksums.
2. Confirm acceptance of the corrective D01 fix (including the directly
   related `get_items()` return-type fix) and the corrected Spec 02 coverage.
3. Decide whether WP10-4 should be authorized and whether it should pin and
   record runtime versions in its run procedure.
4. Decide on carried-forward items before or during WP10-4: WP10-2-D01
   corrective side phase, WP10-2-D02/D03/A01 decisions, and whether Dokan
   Follow Store notice (O-03) needs owner action.
5. Keep Dokan-absent spec 16 and PHPUnit integration BLOCKED unless separate
   isolated environments are authorized.
6. Do not start WP10-4, do not declare Phase 10 accepted, and do not treat
   this corrective completion as RC approval without explicit Product Owner
   authorization.

**STOP: WP10-4 not started. Await Product Owner review.**
