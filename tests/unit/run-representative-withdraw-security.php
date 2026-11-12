<?php
/**
 * Framework-free runner for the REP-WD-1 representative withdraw security
 * suite (Phase 1.5, step 7).
 *
 * Mirrors the project's existing CLI test convention (tests/unit/run.php,
 * tests/unit/run-representative-verify-form-security.php): a single PHP
 * file, no database, no WordPress, no network. Discovers every public
 * method starting with "test" in
 * SMA\Tests\Unit\RepresentativeWithdrawSecurityUnitTests and executes it.
 * Each test method spawns a child PHP process
 * (tests/unit/support/representative-withdraw-case.php) because the
 * production handlers terminate via exit(); the child output and the
 * simulated-write log are asserted by the test class.
 *
 * Usage:
 *   php tests/unit/run-representative-withdraw-security.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

const SMA_WD_EXIT_OK      = 0;
const SMA_WD_EXIT_FAILURE = 1;
const SMA_WD_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_WD_EXIT_ENV );
}

$here = __DIR__;

if ( ! file_exists( dirname( $here ) . '/bootstrap-wp-stubs.php' ) ) {
	fwrite( STDERR, "missing tests/bootstrap-wp-stubs.php\n" );
	exit( SMA_WD_EXIT_ENV );
}

if ( ! class_exists( RepresentativeWithdrawSecurityUnitTests::class ) ) {
	require_once $here . '/RepresentativeWithdrawSecurityUnitTests.php';
}

/* ---------------------------------------------------------------- Run ---- */

$tests   = new RepresentativeWithdrawSecurityUnitTests();
$ref     = new \ReflectionClass( $tests );
$methods = [];
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === RepresentativeWithdrawSecurityUnitTests::class ) {
		$methods[] = $method->getName();
	}
}

echo "SMA representative withdraw security tests (REP-WD-1, child-process cases)\n";
echo str_repeat( '-', 60 ) . "\n";

$passed = [];
$failed = [];

foreach ( $methods as $name ) {
	try {
		$tests->{$name}();
		$passed[] = $name;
		echo "  [PASS] {$name}\n";
	} catch ( \Throwable $e ) {
		$failed[] = [ $name, $e ];
		echo "  [FAIL] {$name}: {$e->getMessage()}\n";
	}
}

echo str_repeat( '-', 60 ) . "\n";
printf( "Passed: %d, Failed: %d, Total: %d\n", count( $passed ), count( $failed ), count( $methods ) );

if ( count( $failed ) > 0 ) {
	foreach ( $failed as $item ) {
		printf( "\nFAIL %s\n", $item[0] );
		echo $item[1]->getMessage() . "\n";
	}
	exit( SMA_WD_EXIT_FAILURE );
}

exit( SMA_WD_EXIT_OK );
