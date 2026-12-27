<?php
/**
 * Focused unit test: the administration audit projection and the verification
 * "not submitted" filter.
 *
 * No WordPress, no database, no network. The audit projection talks to
 * `$wpdb` only, so the failure path (no store) is exercised, and the route
 * contract is pinned statically: read-only registration, admin gate, and no
 * mutation statement anywhere in the controller.
 *
 * Usage: php tests/unit/run-admin-app-audit.php
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

const SMA_AUDIT_EXIT_OK      = 0;
const SMA_AUDIT_EXIT_FAILURE = 1;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$plugin_root = dirname( __DIR__, 2 );

/* Plugin classes guard their files with `if ( ! defined( 'ABSPATH' ) ) exit;`,
 * so the harness must define it before loading any production class. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}

require_once __DIR__ . '/../bootstrap-wp-stubs.php';
require_once __DIR__ . '/support/wp-rest-mini-stubs.php';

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

require_once $plugin_root . '/src/AdminApp/AdminRestApi.php';
require_once $plugin_root . '/src/AdminApp/EcosystemAdminApi.php';

$source = file_get_contents( $plugin_root . '/src/AdminApp/EcosystemAdminApi.php' );

check( 8 === substr_count( $source, 'register_rest_route(' ), 'eight ecosystem routes are registered (six read + defaults write + payment gateway write)' );
check( 8 === substr_count( $source, "'permission_callback' => [ \$this, 'require_admin' ]" ), 'every ecosystem route carries the admin gate' );
check( 2 === substr_count( $source, 'CREATABLE' ), 'exactly two ecosystem routes accept a write' );
check( 1 === substr_count( $source, "'/ecosystem/settings/representative-defaults'" ) && false !== strpos( $source, "'methods'             => WP_REST_Server::CREATABLE,\n\t\t\t\t'callback'            => [ \$this, 'save_representative_defaults' ]" ), 'the representative-defaults layer write route is registered (PO-ADMIN-02)' );
check( 1 === substr_count( $source, "'/ecosystem/settings/payment-gateway'" ) && false !== strpos( $source, "'methods'             => WP_REST_Server::CREATABLE,\n\t\t\t\t'callback'            => [ \$this, 'save_payment_gateway' ]" ), 'the payment gateway settings write route is registered (Final Release Readiness)' );
check( false !== strpos( $source, "'/ecosystem/audit'" ), 'the audit route is registered' );

/* The projection must never mutate, delete or fabricate audit records. */
$upper = strtoupper( $source );
check( false === strpos( $upper, 'INSERT INTO' ), 'the audit projection inserts nothing' );
check( false === strpos( $upper, 'UPDATE ' ), 'the audit projection updates nothing' );
check( false === strpos( $upper, 'DELETE FROM' ), 'the audit projection deletes nothing' );
check( false !== strpos( $source, "'read-only audit projection'" ) || false !== strpos( $source, 'Read-only audit projection' ), 'the controller documents the read-only contract' );
check( false !== strpos( $source, "'coverage'" ), 'the response states which event families are covered' );
check( false !== strpos( $source, "'store'" ), 'the response distinguishes a missing store from an empty result' );

$ecosystem = new \SMA\AdminApp\EcosystemAdminApi();
check( is_callable( [ $ecosystem, 'audit' ] ), 'the audit callback exists' );

$gate = $ecosystem->require_admin();
check( $gate instanceof \WP_Error, 'the audit route refuses an unauthenticated caller' );
check( 401 === $gate->get_error_data()['status'], 'the unauthenticated refusal is 401 (never 200)' );

/* No $wpdb in this harness: the callback must fail closed, not fatal. */
$request_stub = new class() {
	public function get_param( $name ) {
		$values = [ 'page' => 1, 'per_page' => 25, 'action' => '', 'principal' => 0, 'actor' => 0 ];
		return $values[ $name ] ?? null;
	}
};
$result = $ecosystem->audit( $request_stub );
check( $result instanceof \WP_Error, 'a missing audit store returns WP_Error instead of data' );
check( 500 === $result->get_error_data()['status'], 'the missing-store refusal is 500' );

/* ---------------------------------------------------------------------
 * Verification "not submitted" filter (classic-screen parity).
 * ------------------------------------------------------------------ */

$admin_api = file_get_contents( $plugin_root . '/src/AdminApp/AdminRestApi.php' );
check( false !== strpos( $admin_api, "'unsubmitted'" ), 'the verification filter accepts the not-submitted view' );
check( 2 === substr_count( $admin_api, "'compare' => 'NOT EXISTS'" ), 'the not-submitted view requires both document types to be absent' );
check( false !== strpos( $admin_api, "'relation' => 'AND'" ), 'both document types must be absent at the same time' );
check( false !== strpos( $admin_api, "'search_columns'" ), 'the representative collection supports server-side search' );

echo "------------------------------------------------------------\n";
echo 'Passed: ' . ( $checks - $failures ) . ', Failed: ' . $failures . ', Total: ' . $checks . "\n";
exit( $failures > 0 ? SMA_AUDIT_EXIT_FAILURE : SMA_AUDIT_EXIT_OK );
