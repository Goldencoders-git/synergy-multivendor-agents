<?php
/**
 * Framework-free unit test runner for the Synergy Multivendor Agents plugin.
 *
 * Mirrors the project's existing CLI test convention
 * (tests/security-phase1-static.php): a single PHP file, no database, no
 * WordPress, no network. Discovers every public method starting with "test"
 * in SMA\Tests\Unit\ValidationUnitTests and executes it, so adding a new
 * test method requires no runner changes.
 *
 * Usage:
 *   php tests/unit/run.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * This runner and phpunit.xml.dist are parallel tracks: PHPUnit 9.6 is
 * declared in composer require-dev and will take over this suite once the
 * dependency can be vendored (offline constraint today, see
 * docs/testing/architecture.md §1.2).
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

const SMA_UNIT_EXIT_OK      = 0;
const SMA_UNIT_EXIT_FAILURE = 1;
const SMA_UNIT_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_UNIT_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* WP stubs: let production classes load and instantiate outside WordPress. */
require_once __DIR__ . '/../bootstrap-wp-stubs.php';

/*
 * WooCommerce separator simulation — the ONLY simulated environment hook.
 *
 * Production normalize_price() reads the site's price separators from
 * wc_get_price_decimal_separator() / wc_get_price_thousand_separator() when
 * they exist. There is no WooCommerce here, so a global-namespace bootstrap
 * provides these two exactly named functions with values controlled by
 * $GLOBALS['sma_test_wc_dec_sep'] and $GLOBALS['sma_test_wc_thousand_sep'].
 * This makes the production locale branches testable without duplicating any
 * production logic. Values default to '.' / ',' (identical to production's
 * fallback); locale tests switch them per-case. Real WooCommerce defines
 * these functions in any environment that includes it, and the definitions
 * are guarded with function_exists().
 */
require_once __DIR__ . '/../bootstrap-wc-separator-sim.php';

/*
 * Class loading: prefer Composer's autoloader (PSR-4: SMA\ -> src/ and
 * SMA\Tests\ -> tests/), fall back to direct file requires.
 */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
    require_once $plugin_root . '/vendor/autoload.php';
    if ( ! class_exists( ValidationUnitTests::class ) ) {
        require_once __DIR__ . '/ValidationUnitTests.php';
    }
} else {
    require_once $plugin_root . '/src/Management/UpdateProductApi.php';
    require_once $plugin_root . '/src/Management/UpdateProductByBotApi.php';
    require_once __DIR__ . '/ValidationUnitTests.php';
}

/* ---------------------------------------------------------------- Run ---- */

$tests    = new ValidationUnitTests();
$ref      = new \ReflectionClass( $tests );
$methods  = array();
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    if ( strpos( $method->getName(), 'test' ) === 0 && $method->getDeclaringClass()->getName() === ValidationUnitTests::class ) {
        $methods[] = $method->getName();
    }
}

echo "SMA unit tests (production implementations, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$passed = array();
$failed = array();

foreach ( $methods as $name ) {
    try {
        $tests->{$name}();
        $passed[] = $name;
        echo "  [PASS] {$name}\n";
    } catch ( \Throwable $e ) {
        $failed[] = array( $name, $e );
        echo "  [FAIL] {$name}: {$e->getMessage()}\n";
    }
}

echo str_repeat( '-', 60 ) . "\n";
printf( "Passed: %d, Failed: %d, Total: %d\n", count( $passed ), count( $failed ), count( $methods ) );

if ( count( $failed ) > 0 ) {
    foreach ( $failed as $item ) {
        printf( "\nFAIL %s\n", $item[0] );
        echo $item[1]->getTraceAsString() . "\n";
    }
    exit( SMA_UNIT_EXIT_FAILURE );
}

exit( SMA_UNIT_EXIT_OK );
