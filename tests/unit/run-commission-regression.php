<?php
/**
 * Framework-free runner for the commission regression suite (Phase 1).
 *
 * Mirrors the project's existing CLI test convention (tests/unit/run.php,
 * tests/unit/run-representative-helpers.php): a single PHP file, no
 * database, no WordPress, no network. Exercises the REAL production
 * implementation get_customer_order_commission() in src/functions.php
 * through the minimal global simulation in
 * tests/unit/support/commission-case-stubs.php.
 *
 * Coverage (Phase 1 §5 mandate):
 *  - multiple commission items
 *  - different settings per item
 *  - missing and null settings
 *  - zero values
 *  - minimum thresholds (Bug A)
 *  - invalid or missing author
 *  - representative ownership
 *  - financial rounding/precision
 *  - existing valid commission behavior
 *  - Bug C stale-setting elimination
 *
 * Usage:
 *   php tests/unit/run-commission-regression.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_COMMISSION_EXIT_ENV );
}

$here = __DIR__;

if ( ! file_exists( $here . '/support/commission-case-stubs.php' ) ) {
	fwrite( STDERR, "missing tests/unit/support/commission-case-stubs.php\n" );
	exit( SMA_COMMISSION_EXIT_ENV );
}

require_once $here . '/support/commission-case-stubs.php';
require_once dirname( $here, 2 ) . '/src/functions.php';

if ( ! class_exists( CommissionRegressionTests::class ) ) {
	require_once $here . '/CommissionRegressionTests.php';
}

/* ---------------------------------------------------------------- Run ---- */

$tests   = new CommissionRegressionTests();
$ref     = new \ReflectionClass( $tests );
$methods = [];
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === CommissionRegressionTests::class ) {
		$methods[] = $method->getName();
	}
}

echo "SMA commission regression tests (Phase 1)\n";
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
