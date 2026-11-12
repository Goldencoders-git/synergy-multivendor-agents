<?php
/**
 * Framework-free runner for the REP-AUTH-1 representative-AJAX security
 * suite (Phase 1.5, step 4).
 *
 * Mirrors the project's existing CLI test convention (tests/unit/run.php):
 * a single PHP file, no database, no WordPress, no network. Discovers every
 * public method starting with "test" in
 * SMA\Tests\Unit\RepresentativeAjaxSecurityUnitTests and executes it. Each
 * test method itself spawns a child PHP process
 * (tests/unit/support/representative-ajax-case.php) because the production
 * AJAX handlers terminate via die(); the child output and meta-write log
 * are asserted by the test class. Child orchestration is the existing
 * project convention (tests/verify-phpunit-modes.php).
 *
 * Usage:
 *   php tests/unit/run-representative-ajax-security.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

const SMA_REP_EXIT_OK      = 0;
const SMA_REP_EXIT_FAILURE = 1;
const SMA_REP_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_REP_EXIT_ENV );
}

$here = __DIR__;

/* Guarded WP stubs must exist BEFORE the production class loads (child-only
 * concern; the parent only executes the assertion class). */
if ( ! file_exists( dirname( $here ) . '/bootstrap-wp-stubs.php' ) ) {
	fwrite( STDERR, "missing tests/bootstrap-wp-stubs.php\n" );
	exit( SMA_REP_EXIT_ENV );
}

if ( ! class_exists( RepresentativeAjaxSecurityUnitTests::class ) ) {
	require_once $here . '/RepresentativeAjaxSecurityUnitTests.php';
}

/* ---------------------------------------------------------------- Run ---- */

$tests   = new RepresentativeAjaxSecurityUnitTests();
$ref     = new \ReflectionClass( $tests );
$methods = [];
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === RepresentativeAjaxSecurityUnitTests::class ) {
		$methods[] = $method->getName();
	}
}

echo "SMA representative-AJAX security tests (REP-AUTH-1, child-process cases)\n";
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
	exit( SMA_REP_EXIT_FAILURE );
}

exit( SMA_REP_EXIT_OK );
