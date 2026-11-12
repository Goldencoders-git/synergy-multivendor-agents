<?php
/**
 * Framework-free runner for the B1 admin withdraw delete security suite
 * (Phase 1).
 *
 * Mirrors tests/unit/run-representative-withdraw-security.php: one CLI
 * runner, no database, no WordPress, no network; every test spawns a child
 * PHP process reusing the REP-WD-1 harness
 * (tests/unit/support/representative-withdraw-case.php) and asserts on the
 * handler's redirects and simulated-delete log.
 *
 * Usage:
 *   php tests/unit/run-withdraw-admin-delete-security.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_B1_EXIT_ENV );
}

$here = __DIR__;

if ( ! is_file( $here . '/support/representative-withdraw-case.php' ) ) {
	fwrite( STDERR, "missing tests/unit/support/representative-withdraw-case.php\n" );
	exit( SMA_B1_EXIT_ENV );
}

if ( ! is_file( $here . '/RepresentativeWithdrawAdminDeleteSecurityUnitTests.php' ) ) {
	fwrite( STDERR, "missing tests/unit/RepresentativeWithdrawAdminDeleteSecurityUnitTests.php\n" );
	exit( SMA_B1_EXIT_ENV );
}
require_once $here . '/RepresentativeWithdrawAdminDeleteSecurityUnitTests.php';

/* ---------------------------------------------------------------- Run ---- */

$tests   = new RepresentativeWithdrawAdminDeleteSecurityUnitTests();
$ref     = new \ReflectionClass( $tests );
$methods = [];
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === RepresentativeWithdrawAdminDeleteSecurityUnitTests::class ) {
		$methods[] = $method->getName();
	}
}

echo "SMA admin withdraw delete (B1) security tests (Phase 1)\n";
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
