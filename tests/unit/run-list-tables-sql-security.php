<?php
/**
 * Framework-free runner for the B4 list-table SQL whitelist security suite
 * (Phase 1).
 *
 * Mirrors tests/unit/run-representative-helpers.php: one CLI runner, no
 * database, no WordPress, no network. The REAL production list-table query
 * builders (RepresentativeList, RepresentativeVerifyList,
 * RepresentativeWithdrawList) and RepresentativeAdmin's waiting-representative
 * query are loaded through the minimal global simulation in
 * tests/unit/support/listsql-case-stubs.php; raw SQL and WP_User_Query args
 * are captured in place of real queries.
 *
 * Usage:
 *   php tests/unit/run-list-tables-sql-security.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_B4_EXIT_ENV );
}

$here = __DIR__;

foreach ( [
	'/support/listsql-case-stubs.php',
	'/../bootstrap-wp-stubs.php',
] as $dep ) {
	if ( ! is_file( $here . $dep ) ) {
		fwrite( STDERR, "missing tests" . str_replace( '/', DIRECTORY_SEPARATOR, $dep ) . "\n" );
		exit( SMA_B4_EXIT_ENV );
	}
}

$pluginRoot = dirname( $here, 2 );

/* Global-namespace simulations first, then the REAL production sources. */
require_once $here . '/support/listsql-case-stubs.php';
require_once $here . '/../bootstrap-wp-stubs.php';

/* The production ORDER BY/order whitelist helpers (B4). */
if ( ! function_exists( 'synergy_safe_list_orderby' ) ) {
	require_once $pluginRoot . '/src/functions.php';
}

foreach ( [
	'/src/RepresentativeList.php',
	'/src/RepresentativeVerifyList.php',
	'/src/RepresentativeWithdrawList.php',
	'/src/RepresentativeAdmin.php',
] as $src ) {
	if ( ! is_file( $pluginRoot . $src ) ) {
		fwrite( STDERR, "missing plugin file src" . str_replace( '/', DIRECTORY_SEPARATOR, $src ) . "\n" );
		exit( SMA_B4_EXIT_ENV );
	}
	require_once $pluginRoot . $src;
}

require_once $here . '/RepresentativeListSqlWhitelistSecurityUnitTests.php';

/* ---------------------------------------------------------------- Run ---- */

$tests   = new RepresentativeListSqlWhitelistSecurityUnitTests();
$ref     = new \ReflectionClass( $tests );
$methods = [];
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === RepresentativeListSqlWhitelistSecurityUnitTests::class ) {
		$methods[] = $method->getName();
	}
}

echo "SMA list-table SQL whitelist (B4) security tests (Phase 1)\n";
echo str_repeat( '-', 60 ) . "\n";

$passed = 0;
$failed = 0;
foreach ( $methods as $method ) {
	try {
		$tests->{$method}();
		echo "  [PASS] {$method}\n";
		$passed++;
	} catch ( \Throwable $e ) {
		echo "  [FAIL] {$method}\n";
		echo '         ' . preg_replace( "/\n\s*/", "\n         ", $e->getMessage() ) . "\n";
		$failed++;
	}
}

echo str_repeat( '-', 60 ) . "\n";
printf( "Passed: %d, Failed: %d, Total: %d\n", $passed, $failed, $passed + $failed );
exit( $failed === 0 ? 0 : 1 );
