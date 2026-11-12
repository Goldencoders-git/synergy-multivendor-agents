# 07 — React Architecture Readiness

**Target architecture (as stated in the brief):** PHP = business logic/integration layer; WordPress/WooCommerce = core data/platform; React = admin frontend; PHP REST endpoints = data/operations; server-side authorization/validation always; modular marketplace integrations; RTL + Persian = first-class.

## 1. Existing API infrastructure that can be reused

| Candidate | Evidence | Reusable? |
|---|---|---|
| WP REST server (core) | always available; plugin currently registers **zero** routes (grep: `register_rest_route` present only in never-loaded `RepresentativeRestController.php` L38/L56) | yes — an empty slate, foundation is fine |
| `admin-ajax.php` handlers (5) | RepresentativeAjax constructor L14-18 | partially — three are admin-management actions already nonce+cap-gated and reusable as-is; `get_synergy_dashboard_data` is ungated static mock (must be replaced before any frontend work); the conversion handler is self-service |
| List/prepare logic in PHP | RepresentativeList, RepresentativeWithdrawList, RepresentativeVerifyList contain the query/prepare logic (WP_User_Query/WP_Query/WP_List_Table-specific) | **prototype only** — WP_List_Table plumbing is screen-coupled; the queries have defects (hardcoded `wp_capabilities`, wrong-column search in WithdrawList L184, wrong meta key L185, non-whitelisted ORDER BY) and should be ported to services, not reused as controllers |
| Composer/Psr autoloading + vendor | composer.json (SMA\ → src, SMA\Tests\ → tests), vendor intact | yes |
| Localization loader | `localization_setup` (Plugin L253-268) loads `synergy-ma-trans` | yes — pattern is healthy |
| Jalali formatting (PHP side) | `Tarikh` class (never included; reachable only via autoload) | partially — TS equivalents already in package.json (`date-fns-jalali`, `react-multi-date-picker`) so frontend should do its own Jalali formatting; do not pipe dates through admin-ajax for formatting |
| Image/media endpoints | none in remaining backend | no — needs building |

## 2. Missing API capabilities (gap list for the REST layer)

- **Nothing exists yet**: no routes, no REST controllers in loaded code, no schema, no permission-callback patterns in loaded code (the only REST classes ever written here were deleted with `src\Market`).
- Required endpoints per capability (mapped from report 03):
  - Representatives: list/filter/paginate + activate/deactivate; verify documents approve/reject; convert customer→representative.
  - Withdrawals: list, detail, approve/reject/update-amount, delete; balances (`remain`/`withdrawable`).
  - Commissions: per-rep/order records + settings CRUD for `representative-product-settings`.
  - Orders attribution: attribution records + assignment operations (after capability 6 is designed).
  - Settings: read/write representative settings (`synergy_representative_setting`), module status.
  - Dashboard stats: real (replaces the mock `synergy_dashboard`).
- Cross-cutting requirements absent everywhere: pagination/filter/sort/bulk parameters; error contract (`WP_Error` → `rest_*` mapping); fetch timeouts, retry, offline states; nonce acquisition strategy; cache invalidation plan; request logging.
- **Marketplace abstraction:** deleted with `SMA\Market`; must be re-modeled behind interfaces (Dokan is the only currently referenced integration — hooks in Plugin L100-101; WCFM/WC Vendors have zero remaining code).

## 3. Services vs controllers (separation the PHP code needs before the React work)

Current pain points show business logic embedded in presentation/UI plumbing:
- `functions.php` mixes template helpers, commission math (L163-223), withdraw helpers, state service (`synergy_get_ir_states`, L440+), timezone/date helpers.
- Capabilities/queries are in WP_List_Table classes; mutation flows in admin_post handlers; per-request role/cap seeding in the constructor (`user_roles()`, L47).
- **Recommendation:** per-domain service classes (RepresentativesService, WithdrawService, CommissionsService, SettingsService) over WP: REST controllers thin, calling services; permissions via `permission_callback`s; inputs sanitized at boundary; reuse template layer only for legacy/account pages.

## 4. Authentication & nonce strategy for the React frontend

- Recommended: **cookie auth + `wp_rest` nonce envelope** (wp_localize_script into the admin page that mounts the app); per-request `X-WP-Nonce`; server-side `current_user_can`/ownership inside every handler (matching REP-AUTH rules).
- For `admin-ajax` legacy flows (the 3 deleted-frontend-dependent admin actions), the established nonce `synergy_rep_admin_nonce_action` exists server-side (minted from `wp_localize_script` in RepresentativeAdmin L146-159, currently broken due to deleted JS) — a React client can mint that same nonce via REST settings or a small bootstrap endpoint.
- No OPEN REST/firewall anomalies found; CORS unaffected as the app is same-origin inside wp-admin.

## 5. Contract inconsistencies & data-ownership issues to settle BEFORE endpoint design

1. **Verification status vocabulary** — write path uses `approved/rejected/submitted` (REP-AUTH-1-constrained), some legacy readers test `'verified'` (RepresentativeAjax L156-165 `check_represenrarive_verification`) with different meta keys (`representative_id_verify_status` vs the write keys). Unify BEFORE mapping endpoints, or the frontend will encode a lie.
2. **Withdraw status encoding** — list tables filter meta `withdraw_status` (RepresentativeWithdrawList L185) while actual writes use `representative_withdraw_status` integers 1/2/… (get_withdraw_status_list, functions.php L318-333). Pick one canonical key+statuses; expose as enum in REST.
3. **Commission setting keys** — settings seeded in `Plugin::activate()` L204-222 use `group/type/amount/min`; commission reader `get_customer_order_commission` (functions.php L163-223) reads `['amount']` where `'min'` is intended (L202), swaps regular/sale prices (L186-187) and hits undefined `$setting` for null-category (L?); REST layer must bind to the fixed schema.
4. **Roles/capabilities detection** — hardcoded `wp_capabilities` under a fixed prefix; REST filtering by role must use `WP_User_Query` with role params, not raw meta LIKE `wp_capabilities`.
5. **Money typing** — amounts stored as text/floats in postmeta; define a canonical number type (string-decimal vs int-minor-units) before serializing.

## 6. Module boundaries proposed for the React app (documentation only; no code written)

| Module | Owns |
|---|---|
| `shell` | mounting root, admin screen slugs, RTL `direction` provider, theme |
| `auth` | nonce bootstrap, session/401 handling |
| `api` | WP REST client, per-endpoint sagas/RTK queries, retry/timeout policy, error contract |
| `representatives` | lists, detail, verify docs approve/reject, status |
| `withdrawals` | requests list, approve/reject, balances |
| `commissions` | settings + records |
| `orders` | attribution & review screens |
| `marketplaces` | adaptive connectors (initially Dokan only), read-only signal surfaces |
| `i18n` | fa_IR catalogs, plural rules, Jalali+farsi formatting utilities |
| `testing` | Jest/Vitest + RTL + axios-mock-adapter as provided in package.json |

Testing expectations to define now: per-endpoint PHP integration tests (`tests\integration` exists — currently skipped; bring-up documented in tests\integration\README.md) mirrored by JS-side contract tests with axios-mock-adapter; RTL-first visual regression (RTL layout) because the app is a first-class RTL/Persian product.

## 7. Verdict

- The backend currently offers **no REST surface** and **no service layer**; the React app cannot start meaningfully before Phases A/B (bootstrap repair → REST/service architecture) are done.
- The frontend supply side is **ready in principle**: the required library family (React 18, MUI 7, i18next, Jalali dates) is already present, consistent, installed, and locked.
- Server-side authorization/validation discipline has a demonstrated internal precedent (REP-AUTH/REP-WD gates) that can be generalized into a REST permission-callback pattern — the codebase has shown it knows how; it needs to do it for every new route.
