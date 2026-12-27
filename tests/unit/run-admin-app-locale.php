<?php
/**
 * Focused unit test: the administration application's language/direction
 * source and the ecosystem read model's access gate.
 *
 * No WordPress, no database, no network: only the pure mapping methods and
 * the transport gate are exercised. The gate test uses the same
 * AccessManager identity contract the production routes rely on.
 *
 * Usage: php tests/unit/run-admin-app-locale.php
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

const SMA_LOCALE_EXIT_OK      = 0;
const SMA_LOCALE_EXIT_FAILURE = 1;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$plugin_root = dirname( __DIR__, 2 );

require_once __DIR__ . '/../bootstrap-wp-stubs.php';
require_once __DIR__ . '/support/wp-rest-mini-stubs.php';

/* Production classes use the Composer PSR-4 autoloader. */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

$failures = 0;
$checks   = 0;

/**
 * @param bool   $condition
 * @param string $label
 * @return void
 */
function check( $condition, $label ) {
	global $failures, $checks;
	$checks++;
	if ( $condition ) {
		echo "[PASS] {$label}\n";
		return;
	}
	$failures++;
	echo "[FAIL] {$label}\n";
}

/* ---------------------------------------------------------------------
 * AdminAppAssets locale mapping (pure, no constructor side effects).
 * ------------------------------------------------------------------ */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}
require_once $plugin_root . '/src/AdminApp/AdminAppAssets.php';

$reflection = new \ReflectionClass( \SMA\AdminApp\AdminAppAssets::class );
$assets     = $reflection->newInstanceWithoutConstructor();

check( '' !== $assets->admin_locale(), 'admin_locale() reads a WordPress locale' );
/* The CLI harness defines no locale function, so the documented fallback
 * applies — and it is English, never a forced Persian. */
check( 'en_US' === $assets->admin_locale(), 'admin_locale() falls back to en_US without WordPress' );

check( 'fa' === $assets->i18n_language( 'fa_IR' ), 'fa_IR maps to the Persian bundle' );
check( 'fa' === $assets->i18n_language( 'fa_AF' ), 'a Persian variant maps to the Persian bundle' );
check( 'en' === $assets->i18n_language( 'en_US' ), 'en_US maps to the English bundle' );
check( 'en' === $assets->i18n_language( 'de_DE' ), 'an untranslated locale falls back to English, never Persian' );
check( 'en' === $assets->i18n_language( '' ), 'an empty locale falls back to English' );

check( 'rtl' === $assets->direction_for_locale( 'fa_IR' ), 'Persian is RTL' );
check( 'ltr' === $assets->direction_for_locale( 'en_US' ), 'English is LTR' );
check( 'ltr' === $assets->direction_for_locale( 'de_DE' ), 'an untranslated locale is LTR' );

/* The runtime config must never hard-code Persian again (blueprint L-01). */
$source = file_get_contents( $plugin_root . '/src/AdminApp/AdminAppAssets.php' );
check( false === strpos( $source, "'i18nLanguage'  => 'fa'" ), 'runtime_config no longer forces Persian' );
check( false !== strpos( $source, "'i18nDirection'" ), 'runtime_config publishes the direction' );

/* The mount node must not hard-code dir="rtl" (blueprint L-02). */
check( false === strpos( $source, 'dir="rtl"' ), 'render_app_page no longer hard-codes RTL' );

/* ---------------------------------------------------------------------
 * Ecosystem read model: the transport gate is the shared admin decision.
 * ------------------------------------------------------------------ */

require_once $plugin_root . '/src/AdminApp/AdminRestApi.php';
require_once $plugin_root . '/src/AdminApp/EcosystemAdminApi.php';

$ecosystem = new \SMA\AdminApp\EcosystemAdminApi();
check( is_callable( [ $ecosystem, 'require_admin' ] ), 'the ecosystem API exposes the admin gate' );

$gate = $ecosystem->require_admin();
check( $gate instanceof \WP_Error, 'an unauthenticated call is refused with WP_Error' );
check( 401 === $gate->get_error_data()['status'], 'the unauthenticated refusal is 401 (never 200)' );

/* Every ecosystem route is registered with the admin gate. The read model
 * routes stay read-only; PO-ADMIN-02 adds exactly ONE write route
 * (representative defaults). */
$routes = file_get_contents( $plugin_root . '/src/AdminApp/EcosystemAdminApi.php' );
check( 8 === substr_count( $routes, 'register_rest_route(' ), 'eight ecosystem routes are registered' );
check( 2 === substr_count( $routes, 'CREATABLE' ), 'exactly two ecosystem routes accept a write (representative defaults, payment gateway settings)' );
check( false !== strpos( $routes, "'/ecosystem/settings/representative-defaults'" ), 'the representative-defaults write route is registered' );
check( false !== strpos( $routes, "'/ecosystem/settings/payment-gateway'" ), 'the payment gateway settings write route is registered' );
check( 8 === substr_count( $routes, "'permission_callback' => [ \$this, 'require_admin' ]" ), 'every ecosystem route carries the admin gate' );

/* Gap-closure mission: the administrator user/customer/agreement API sits
 * behind its own admin gate and never accepts or returns credentials. */
require_once $plugin_root . '/src/AdminApp/AdminUserApi.php';
$users_api = new \SMA\AdminApp\AdminUserApi();
$users_gate = $users_api->require_admin();
check( $users_gate instanceof \WP_Error && 401 === $users_gate->get_error_data()['status'], 'the administrator user API refuses an unauthenticated call with 401' );
$users_source = file_get_contents( $plugin_root . '/src/AdminApp/AdminUserApi.php' );
check( 8 === substr_count( $users_source, 'register_rest_route(' ), 'eight administrator user/customer/agreement route groups are registered (the enrollment-status route registers for two kinds)' );
check( false === stripos( $users_source, 'user_pass]' ) && false === strpos( $users_source, "'user_pass' => \$request" ), 'no route accepts a password from the request' );
check( false === stripos( $users_source, 'user_activation_key' ) && false === stripos( $users_source, 'user_pass"' ), 'no route returns a password hash' );
$admin_source = file_get_contents( $plugin_root . '/src/AdminApp/AdminRestApi.php' );
check( false !== strpos( $admin_source, '( new AdminUserApi( null, $this->enrollmentServiceResolver ) )->register_routes();' ), 'the administrator user API is registered inside the existing admin route closure with the enrollment service resolver' );

/* ---------------------------------------------------------------------
 * Verification queue server filter (blueprint D-03).
 * ------------------------------------------------------------------ */

$admin_api = file_get_contents( $plugin_root . '/src/AdminApp/AdminRestApi.php' );
check( false !== strpos( $admin_api, "'verification' =>" ), 'the representative collection accepts a verification filter' );
check( false !== strpos( $admin_api, "'representative_personal_verify_status'" ), 'the pending filter uses the real meta keys' );
check( false !== strpos( $admin_api, "'relation' => 'OR'" ), 'the pending filter matches the menu-badge definition' );

/* --------------------------------------------------------------------- */

echo "------------------------------------------------------------\n";
echo 'Passed: ' . ( $checks - $failures ) . ', Failed: ' . $failures . ', Total: ' . $checks . "\n";
exit( $failures > 0 ? SMA_LOCALE_EXIT_FAILURE : SMA_LOCALE_EXIT_OK );
