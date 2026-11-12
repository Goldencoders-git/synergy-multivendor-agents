# Stage A — Read-only preflight record (Phase 1.3.1)

Findings below are from source inspection (no requests sent beyond local-file reads; no site modification).

## 1. REST routes, permission callbacks, args, expected status/body contracts

### `UpdateProductApi` — GET `/wp-json/synergy/v1/updateproduct`
- Registration `src\Management\UpdateProductApi.php:50–84` (`WP_REST_Server::READABLE`; args: `id` required string, `price`/`sale_price` optional, `is_in_stock` required string).
- Permission callback `check_permission()` :92–110: anonymous → `WP_Error rest_unauthorized` **HTTP 401**; lacking `edit_products`/`manage_woocommerce` → `WP_Error rest_forbidden` **HTTP 403**.
- Handler `get_items()` :243+ …:
  - malformed id → **400** `sma_rest_invalid_id` (:250–252),
  - nonexistent product → **404** `sma_rest_product_not_found` (:254–257),
  - object-level `current_user_can('edit_post', $target)` where variations use the **parent** as auth target (:264–272) → broken-parent variation (>0 parent that no capability maps to) → **403** `rest_forbidden` "You are not allowed to modify this product.",
  - `is_in_stock` must be exactly `'0'`/`'1'` → otherwise **400** `sma_rest_invalid_stock` (:274–277),
  - invalid id/price/sale_price → 400 before any mutation (:249–289); nothing persisted on failure.
- Black-box contract implications (verified against WP core `D:\wamp64\www\wordpressProjects\wp-admin\admin-ajax.php` for AJAX only):
  - `R_route_rejects`: anon GET (id=1&is_in_stock=1) → **401**; app-password subscriber → **403** `rest_forbidden`.
  - `R_missing_parent`: admin app-password GET `id=<orphan-variation-id>` → **403** `rest_forbidden`; state unchanged.
  - Nonexistent id → **404** (distinct honest check, no fixture needed).

### `UsersApi` — GET `/wp-json/synergy/v1/gettotalusers`
- Registration `src\Management\UsersApi.php:58–74`; optional `page`.
- Permission :82–105: anonymous → **401** `rest_unauthorized`; without `list_users` → **403** `rest_forbidden`.
- Handler :114–121 + `build_response` :134–154: returns (`id`, first/last name, `user_login`, `display_name`, `roles`…) for ALL users **except**: accounts with `edit_users` are hidden when the caller lacks `edit_users` (:141–147, D8/SEC-001).
- Black-box contracts: anon **401**; subscriber **403**; list_users-only editor → **200** with the edit_users-holding fixture admin id absent and the caller's own id present.

### `SecurityApi` — `/wp-json/synergy/v1/invoice/get-code` (GET) and `/verify` (POST)
- Registration `src\Invoice\SecurityApi.php:58–91`, `permission_callback => '__return_true'` (deliberate; the dumb routes are disabled at the handler level).
- `get_items` :101–116: always **503** body code `sma_rest_invoice_login_disabled`, message "Invoice login is not available."; `verify` :118+ likewise `sma_rest_invoice_verify_disabled`. Neither fabricates tokens/OTP material (D7) — harness asserts the body contains no `token` substring.

## 2. AJAX: actions, nonce, auth, statuses, response formats

- Action registration `src\RepresentativeAjax.php:14–18`; the tested one: `wp_ajax_change_customer_to_representative_request` → `change_customer_to_representative_request()` :158–202.
- Handler contract (:158–202):
  1. `! is_user_logged_in()` → `wp_send_json_error(['message'=>'You must be logged in.'], **401**)` :161–163 — **but over HTTP this branch is unreachable**: WP core gate `wp-admin\admin-ajax.php:178–207` shows a logged-out request to an action without `wp_ajax_nopriv_` handler dies `wp_die('0', 400)` (:195–196). **Verified in the actual WP 7.1.3 core file on this install.** Black-box logged-out expectation: **HTTP 400, body exactly `0`**, nobody converted.
  2. nonce: `$_POST['nonce']`, action **`synergy_become_representative_request`** (`wp_verify_nonce` :166–168); missing/invalid/foreign → `wp_send_json_error(..., **403**)` message contains "Security check failed".
  3. target param `$_POST['data']` — strict digit-string only (:173–179); non-privileged cross-target → **403** "not allowed" (:186–188); unknown target → **400** "Invalid user." (:190–192).
  4. Conversion via `synergy_user_update_to_representative($user)` (:195; role mutation) then success `wp_send_json_success(['html'=>…])` **HTTP 200**, body `success: true`, `data.html` present (:201; D5 contract).
- Nonce **source** (browser-compatible minting): `templates\account\become-a-representative-section.php:12` — `$become_rep_nonce = wp_create_nonce('synergy_become_representative_request');` emitted at :49 as `nonce: '<esc_js>'` inside the `change_customer_to_representative()` JS snippet POSTing to `admin_url('admin-ajax.php')` (:42–50). The template renders for the current logged-in user whose representative status is not yet 1. The harness scrapes this page inside the authenticated cookie session and regex-extracts the nonce.
- Foreign-action nonce origin (honest limitation): session-bound minting of another action is not reachable for a customer over pure HTTP (template/admin pages mint admin/session-specific nonces). The harness therefore uses a **genuinely foreign nonce: the *other session's* nonce (admin session) replayed inside the customer session** — `wp_verify_nonce` fails because the nonce is bound to user+session token (:166–168 branch produces the same 403/"Security check failed" outcome). This is behavior-equivalent at the transport level and is documented as such.
- PHP/runtimes: `curl` + `openssl` extensions present on PHP 7.4.33 and 8.2.27 (verified via `php -m`).

## 3. Which contracts require WooCommerce / Dokan / roles

| Contract | Requires |
|---|---|
| R1/R2 updateproduct 401/403 | WordPress + WooCommerce active (`edit_products` capability is WC-registered) |
| R3/R4/R5 gettotalusers 401/403/hidden-filter | WordPress only (+ a list_users-only fixture user, + an edit_users fixture admin as the hidden target) |
| R6/R7 invoice 503×2 | WordPress only |
| R8 orphan variation fail-closed | WordPress + WooCommerce (variation fixture created by the harness, removed afterwards) |
| A1–A7 AJAX | WordPress (+ WooCommerce account section pages for the nonce template; `customer`, `editor`, `administrator` roles exist on site) |
| SKIP-EXPECTED S1 `updateproduct_denies_cross_vendor_edit`, S2 `allows_owner_edit`, S3 `variation_authorization_follows_parent` | **Dokan (inactive on projects.test)** — `RestSecurityTest.php:69,93,113` arrive via `skip_without_dokan()` and the Dokan `seller` role; not approved for activation |

## 4. Fixture helper viability (WP-CLI eval-file)

`wp eval-file <file> [--url=http://projects.test] <args>` runs inside a fully-booted WordPress (plugins load; WooCommerce classes available), so the helper can:
- create fixture users deterministically (`wp_insert_user`), guarded: only writes when the login matches the `sma_it_` harness prefix and no unrelated record is matched/touched; aborts loudly if a colliding non-prefixed login exists;
- add extra roles to fixtures with `\WP_User::add_role()` (role-preservation assertion);
- set known passwords for *harness-owned* fixtures only (cookie login);
- mint Application Passwords via `WP_Application_Passwords::create_new_application_password()` — the plaintext is written once to a file OUTSIDE the project (path from env var), never echoed;
- create the orphan-variation fixture (`\WC_Product_Variation` with an unreachable parent id + marker meta `sma_it_fixture = 1`);
- teardown: deletes exactly the fixtures it created (matched by the prefix + marker meta), refusing anything else;
- `statecheck` mode: emits JSON snapshots (user roles; variation parent/price/stock) used by the runner for before/after integrity comparisons — read-only.

## 5. Target validation (host pinning)

- The base URL is pinned to `http://projects.test`. The runner validates: `parse_url()` host must equal exactly `projects.test` (case-insensitive, no port besides schedule defaults 80/443 relative to the scheme), path empty/`/`-relative, no userinfo, and — crucially — **redirects are never followed** (`CURLOPT_FOLLOWLOCATION=0`); a 3xx Location header pointing to any other host makes the run abort instead. IP literals and any other hostname are rejected before the first request.
- Local confirmations: `C:\Windows\System32\drivers\etc\hosts` maps `127.0.0.1 projects.test`.

## 6. Secret handling

- All credentials are read from env var `SMA_IT_CREDENTIALS` (a file path outside the project dir) or directly from `SMA_IT_*` env vars. Values are never echoed, logged, or written into reports; the runner prints only variable *names present/absent*.
- The fixture helper refuses to emit to any path inside the project directory and prints only usernames (non-secret) plus masked confirmations.
- Reports record "credential-bearing files present: yes/no + hash-of-name only" — never values.

## 7. Runner-level integrity comparison design

- Before each state-changing HTTP request (AJAX success cases, owner-edit-like cases) the runner takes a `statecheck` snapshot; after the request it re-reads and requires *exact* equality (for deny paths) or the asserted flip (for the success paths), then compares.
- Deny-path case pools: user roles unchanged; variation parent/price/stock unchanged.

---

## 8. Addendum — runtime transport findings during Phase 1.3.1 validation (2026-10-27)

Discovered while validating the harness (non-mutating, read-only):

1. Ambient proxy interference: env `HTTP_PROXY/HTTPS_PROXY/ALL_PROXY = http://127.0.0.1:8081` with `NO_PROXY` limited to `localhost,127.0.0.1,::1` re-routes `http://projects.test` through a proxy that answers empty. Harness defense: `CURLOPT_PROXY=''` unconditionally (http.php). No other client used by the harness relies on env proxies.
2. IPv4-loopback WordPress hang: over `127.0.0.1`, static assets on the projects.test vhost answer fast, but WordPress front-controller requests (`/`, `/wp-json/`, wp-login.php) hang (curl 28 timeout, no Apache access-log completion); identical requests over `[::1]` answer HTTP 200 in ~2-3 s. Hosts file contains a commented-out `# ::1 projects.test` entry. Remediation options (user-side): enable that hosts line, or run harness with `SMA_IT_CONNECT_HOST=::1` (loopback-only URL-rewire; Host header/SNI stay `projects.test`).
3. Consequence: preflight without the override = FAIL (exit 1, curl 28). Preflight `SMA_IT_CONNECT_HOST=::1` = PASS (HTTP 200, `synergy/v1` present, 22 synergy routes advertised). Live run remains gated until the target answers cleanly.
