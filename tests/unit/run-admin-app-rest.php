<?php
/**
 * Framework-free runner for the Phase 2 sma-admin/v1 REST controller suite
 * (AdminRestApiSecurityUnitTests).
 *
 * Pattern-inherited from the Phase 1 runners (run-*.php): one CLI runner,
 * no database, no WordPress, no network; the support harness
 * (tests/unit/support/admin-app-rest-case.php) provides guarded WP stubs
 * and the REAL production class is exercised directly.
 *
 * Usage:
 *   php tests/unit/run-admin-app-rest.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$here = __DIR__;

if ( ! is_file( $here . '/support/admin-app-rest-case.php' ) ) {
	fwrite( STDERR, "missing tests/unit/support/admin-app-rest-case.php\n" );
	exit( 2 );
}

if ( ! is_file( $here . '/AdminRestApiSecurityUnitTests.php' ) ) {
	fwrite( STDERR, "missing tests/unit/AdminRestApiSecurityUnitTests.php\n" );
	exit( 2 );
}

require_once $here . '/support/admin-app-rest-case.php';
require_once $here . '/AdminRestApiSecurityUnitTests.php';

/* ---------------------------------------------------------------- Run ---- */

$tests   = new AdminRestApiSecurityUnitTests();
$ref     = new \ReflectionClass( $tests );
$methods = [];
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === AdminRestApiSecurityUnitTests::class ) {
		$methods[] = $method->getName();
	}
}

echo "SMA sma-admin/v1 REST controller security tests (Phase 2)\n";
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
