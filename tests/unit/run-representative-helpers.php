<?php
/**
 * Framework-free runner for the global helper behavior suite (Phase 1).
 *
 * Mirrors the project's existing CLI test convention (tests/unit/run.php,
 * tests/unit/run-representative-withdraw-security.php): a single PHP file,
 * no database, no WordPress, no network. Exercises the REAL production
 * helper implementations in src/functions.php through the minimal global
 * simulation in tests/unit/support/helpers-case-stubs.php.
 *
 * Scope: the six helpers repaired in Phase 1:
 *  - synergy_get_option
 *  - synergy_is_user_representative
 *  - synergy_is_user_representative_active
 *  - synergy_user_roles
 *  - synergy_get_representative_base_url
 *  - getTarikh
 *
 * Usage:
 *   php tests/unit/run-representative-helpers.php
 *
 * Known output noise (visible, not a failure): calling the legacy SMA\Tarikh
 * calendar on PHP 8.2 emits "Creation of dynamic property" deprecation
 * notices for its own internal properties. Those are recorded as a known
 * limitation, not chased with production edits in this phase.
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_HELPERS_EXIT_ENV );
}

$here = __DIR__;

if ( ! file_exists( $here . '/support/helpers-case-stubs.php' ) ) {
	fwrite( STDERR, "missing tests/unit/support/helpers-case-stubs.php\n" );
	exit( SMA_HELPERS_EXIT_ENV );
}

require_once $here . '/support/helpers-case-stubs.php';
require_once dirname( $here, 2 ) . '/src/functions.php';

if ( ! class_exists( HelpersUnitTests::class ) ) {
	require_once $here . '/HelpersUnitTests.php';
}

/* ---------------------------------------------------------------- Run ---- */

$tests   = new HelpersUnitTests();
$ref     = new \ReflectionClass( $tests );
$methods = [];
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === HelpersUnitTests::class ) {
		$methods[] = $method->getName();
	}
}

echo "SMA global helper behavior tests (Phase 1)\n";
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
