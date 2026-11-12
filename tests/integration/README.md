# Integration suite — bring-up guide (blocked today, exact steps inside)

**Status:** the integration suite (`RestSecurityTest.php`,
`RepresentativeAjaxTest.php`, and since Phase 1.4
`RestSecurityExtendedTest.php` + `RepresentativeAjaxExtendedTest.php`) is
scaffolded but **not executable on this machine yet**: no Docker, and the
only local WordPress is the live project installation, which the safety
rules exclude. Nothing in this phase touched the live WAMP database.

> Safety invariants for anyone setting this up:
> 1. The live project database (`projects.test` on the WAMP MySQL) must never
>    be used by any test. Create a separate database.
> 2. Ports/sites used by tests must not be shared with the project site.
> 3. Secrets (DB password, admin passwords) belong in environment variables,
>    never in this repo.

## What the suite covers once active

| Test | Contract |
|---|---|
| `RestSecurityTest::test_updateproduct_route_rejects_anonymous_and_insufficient_roles` | Phase 1 route gates: 401 anonymous, 403 insufficient role |
| `RestSecurityTest::test_updateproduct_denies_cross_vendor_edit_and_leaves_state_intact` | D1: cross-vendor edit → 403, price/stock unchanged |
| `RestSecurityTest::test_updateproduct_allows_owner_edit` | D1: vendor updates own product |
| `RestSecurityTest::test_updateproduct_variation_authorization_follows_parent` | D1: variation edited via parent authorization (own ok / other 403) |
| `RestSecurityTest::test_updateproduct_fails_closed_for_missing_parent` | D1: orphan variation → 403 fail-closed |
| `RestSecurityTest::test_getusers_requires_list_users_and_filters_privileged` | D8: `list_users` gate + privileged-account hiding |
| `RestSecurityTest::test_getcode_endpoint_is_disabled_for_everyone` | D7: `/get-code` → 503, no token material |
| `RestSecurityTest::test_verify_endpoint_is_disabled_for_everyone` | D7: `/verify` → 503 |
| `RepresentativeAjaxTest` (7 tests) | D5/D11: 401/403/400 JSON errors, nonce failure, self-service role preservation, cross-target denial, state integrity |
| `RestSecurityExtendedTest` (11 tests, Phase 1.4) | Malformed/zero/negative/nonexistent IDs → exact error codes+statuses (400 `sma_rest_invalid_id`, 404 `sma_rest_product_not_found`); invalid stock/price denial + state integrity; sale-price tri-state (omitted/empty-set/set/exceeds-regular) + sale-with-missing-regular; `updateproductbybot` route gates (401/403) + `update_by_bot` meta idempotence; `gettotalcustomers` gate + PII-free response body; wrong HTTP method → `rest_no_route` 404; repeated authorized update idempotence |
| `RepresentativeAjaxExtendedTest` (5 tests, Phase 1.4) | Malformed/non-scalar `data` → documented SELF fallback (success is the caller's own conversion, roles preserved incl. multi-role); whitespace-padded digit ids still hit the object-level gate; repeated self conversion exactly idempotent; every denial leaves roles AND the full usermeta set byte-identical; unknown digit target by admin → explicit 400-style failure, caller untouched |
| `CapabilityGrantTest` (3 tests, Phase 1.5) | SEC-018 remediation behavioral regression: a `manage_options`-only role must NOT satisfy `manage_woocommerce`; explicitly granted `manage_woocommerce` holders are untouched; no plugin callback remains registered on the global `user_has_cap` filter |

**Skip behavior of the Phase 1.4 classes:** identical gating to the existing
suite — `setUp()` marks the test skipped unless `ABSPATH` is defined
(`SMA_TESTS_WP=1` bring-up) and, additionally, unless WooCommerce is active
(`class_exists( 'WooCommerce' )`); the extended AJAX class needs WooCommerce
for the `customer` role. In a default (no-WP) run the whole integration
suite reports 34 skipped contracts (15 core + 16 extended + 3 capability),
guarded by `tests/verify-phpunit-modes.php` asserting the literal
`Skipped: 34`.

## Path A — wp-env (recommended, needs Docker Desktop)

```powershell
# 1. Install Docker Desktop, then from the plugin root:
npm -g install @wordpress/env
# 2. Write the configuration once (see "wp-env template" below) and start:
npx wp-env start
```

Create a `.wp-env.json` next to this README with:
- `core`: the official WordPress base image,
- `plugins`: a copy of WooCommerce + Dokan Lite + this plugin and its parent
  synergy plugin,
- `config`: `WP_DEBUG: true`, dedicated DB (wp-env ships its own MySQL, no
  contact with the WAMP instance).

```powershell
# 3. Run the integration suite against wp-env:
$env:SMA_TESTS_WP='1'
$env:SMA_INTEGRATION_BOOTSTRAP='<path-to-wp-env-tests-bootstrap.php>'  # produced by wp-env
docker compose -f .wp-env.override.yml run --rm tests-cli 'php /wordpress/tests/phpunit/phpunit --configuration /var/www/html/wp-content/plugins/synergy-multivendor-agents/phpunit.xml.dist --testsuite integration'
```

## Path B — manual isolated copy (no Docker)

1. **Database.** Create a NEW database on the WAMP MySQL deliberately named
   `sma_it_test` with a dedicated user. The live `projects.test` database
   must not be referenced anywhere.
2. **Document root.** Copy the WordPress core (from
   `D:\wamp64\www\wordpressProjects`, w/o `wp-content`) to
   `D:\wamp64\www\wordpressProjects-it-test\`, add an empty `wp-content`
   with the plugin tree (this plugin + its parent + WooCommerce + Dokan
   Lite) restored from original zips.
3. **Install WP** at a spare port (e.g. `http://localhost:8899`) pointing at
   `sma_it_test`; activate parent plugin, WooCommerce, Dokan Lite, then this
   plugin.
4. **PHPUnit test library.** Place the WordPress phpunit suite (the
   `tests/phpunit` directory from the WP core repository, PHPUnit 9.6) into
   the doc-root copy and write `tests/integration/bootstrap-wp.php`:

```php
<?php
// Loads a real WordPress before the tests (WP test-suite convention).
$_tests_env = array(
    'WP_TESTS_DIR'  => 'D:/wamp64/www/wordpressProjects-it-test/tests/phpunit',
    'WP_PHPUNIT__DIR' => 'D:/wamp64/www/wordpressProjects-it-test/tests/phpunit',
);
require $_tests_env['WP_TESTS_DIR'] . '/includes/functions.php';
tests_add_filter( 'muplugins_loaded', function () {
    require_once __DIR__ . '/../../synergy-multivendor-parent/load.php'; // parent first
    require_once __DIR__ . '/../../woocommerce/woocommerce.php';
    require_once __DIR__ . '/../../dokan-lite/dokan.php';
    require_once __DIR__ . '/../../synergy-multivendor-agents/synergy-multivendor-agents.php';
} );
require $_tests_env['WP_TESTS_DIR'] . '/includes/bootstrap.php';
```

5. **Run** (unit suite stays WP-free; the integration suite runs alone here):

```powershell
$env:SMA_TESTS_WP = '1'
$env:SMA_INTEGRATION_BOOTSTRAP = 'D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents\tests\integration\bootstrap-wp.php'
php vendor/bin/phpunit --testsuite integration --process-isolation
```

### Fail-closed mode contract (Phase 1.2.3)

`phpunit.xml.dist` sets `SMA_TESTS_WP` only when the variable is absent (no
`force` attribute), so an operator-set `'1'` reaches `tests/bootstrap.php` and
selects integration mode. Misconfiguration **fails closed** — it can never
degrade into a green all-skipped result:

| Situation | Behaviour |
|---|---|
| `SMA_TESTS_WP` unset | unit/default mode; integration suite skips 34/34 with the exact message, exit 0 |
| `SMA_TESTS_WP=1`, `SMA_INTEGRATION_BOOTSTRAP` unset or missing file | run aborts, **exit 2**, actionable message on stderr (`tests/bootstrap.php`) |
| `SMA_TESTS_WP=1`, bootstrap file loads but WordPress does not end up active (ABSPATH undefined) | run aborts, **exit 3**, actionable message on stderr |
| `SMA_TESTS_WP=1` + valid WP test-suite bootstrap | real integration run |

This contract is proven mechanically on the real configuration by
`tests/verify-phpunit-modes.php` (run on any PHP CLI, default and requested
behaviour identical).

(Cookie-authenticated REST/AJAX in a browser context needs a `wp_rest` nonce;
the suite dispatches internally — allowed by WP test conventions.)

> Version note: the suite accesses the AJAX capture as `$_last_response`,
> matching current core `tests/phpunit/includes/testcase-ajax.php`. When
> bringing up the suite, confirm the installed core suite's property/getter
> naming (very old suites differed) before assuming behavior.

## Path C — document the skip (current state)

`php vendor/bin/phpunit --testsuite integration` (with no env vars) reports
`Integration suite requires SMA_TESTS_WP=1 and an isolated WordPress test
database` and skips every test — deliberately *"skip with a message"*, never
a false pass.
