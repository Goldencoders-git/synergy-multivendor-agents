<?php
/**
 * Framework-free runner for the B3 meta-box / save-hook security suite
 * (Phase 1).
 *
 * Mirrors tests/unit/run-representative-helpers.php: one CLI runner, no
 * database, no WordPress, no network, exercising the REAL production code
 * through tests/unit/support/metabox-case-stubs.php.
 *
 * Usage:
 *   php tests/unit/run-representative-metabox-security.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_MB_EXIT_ENV );
}

$here = __DIR__;

if ( ! class_exists( RepresentativeMetaBoxSecurityUnitTests::class ) ) {
	require_once $here . '/RepresentativeMetaBoxSecurityUnitTests.php';
}

/* ---------------------------------------------------------------- Run ---- */

$tests   = new RepresentativeMetaBoxSecurityUnitTests();
$ref     = new \ReflectionClass( $tests );
$methods = [];
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === RepresentativeMetaBoxSecurityUnitTests::class ) {
		$methods[] = $method->getName();
	}
}

echo "SMA meta-box / save-hook (B3) security tests (Phase 1)\n";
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
