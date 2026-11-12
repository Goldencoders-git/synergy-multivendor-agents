<?php
/**
 * Test bootstrap for PHPUnit runs.
 *
 * Two modes:
 *  - Default (unit): stubs are loaded only when WordPress is NOT already
 *    loaded (function_exists guards make this safe in both orders), and the
 *    WooCommerce separator simulation is loaded only when WooCommerce is not
 *    present — production code keeps working through the same global symbols
 *    either way.
 *  - Integration (SMA_TESTS_WP=1): a real WordPress test environment loads
 *    through SMA_INTEGRATION_BOOTSTRAP (path to the WP test-suite bootstrap,
 *    see tests/integration/README.md). The wp-stubs file must NOT run here,
 *    because a real WordPress defines add_action() itself; redefinition would
 *    be a fatal error.
 *
 * @package SMA\Tests
 */

$default_bootstrap = dirname( __DIR__ ) . '/tests/bootstrap-wp-stubs.php';

if ( getenv( 'SMA_TESTS_WP' ) === '1' ) {
    $integration_bootstrap = getenv( 'SMA_INTEGRATION_BOOTSTRAP' );
    if ( '' === $integration_bootstrap || ! file_exists( $integration_bootstrap ) ) {
        fwrite( STDERR, "SMA_TESTS_WP=1 requires SMA_INTEGRATION_BOOTSTRAP pointing to a WordPress test-suite bootstrap file. See tests/integration/README.md\n" );
        exit( 2 );
    }
    require_once $integration_bootstrap;

    /*
     * Fail-closed sentinel (Phase 1.2.3): a genuine WordPress test-suite
     * bootstrap always leaves WordPress fully loaded, and the WP core loader
     * chain always defines ABSPATH. If the pointed file ran without producing
     * an active WordPress (wrong file, truncated bootstrap), aborting loudly
     * here prevents the suite from silently skipping 15/15 as a green
     * "all clear" in a supposedly-real environment.
     */
    if ( ! defined( 'ABSPATH' ) ) {
        fwrite(
            STDERR,
            "SMA_INTEGRATION_BOOTSTRAP was loaded but WordPress is not active (ABSPATH undefined). Point SMA_INTEGRATION_BOOTSTRAP at a WordPress test-suite bootstrap file (tests/phpunit/includes/bootstrap.php). See tests/integration/README.md\n"
        );
        exit( 3 );
    }
} else {
    // Unit mode. The function_exists guards inside the stubs make double
    // loading impossible in every load order.
    require_once $default_bootstrap;
    require_once dirname( __DIR__ ) . '/tests/bootstrap-wc-separator-sim.php';
}

if ( file_exists( __DIR__ . '/../vendor/autoload.php' ) ) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

/*
 * Integration-test load guard. Must run after the composer autoloader
 * (the stub bases extend PHPUnit\Framework\TestCase), and works in BOTH
 * modes: in unit mode the WP test suite is always absent, and an
 * integration run without a real WP test suite keeps its documented
 * skip-with-message behaviour instead of a load-time fatal error.
 * When a real WP test suite has already defined the base classes, the
 * class_exists guards inside make this a no-op.
 */
require_once __DIR__ . '/integration/stub-wp-testcases.php';

// PHPUnit 9 does not error out when jit autoload is missing; test classes
// resolve through the PSR-4 "SMA\Tests\ -> tests/" rule (composer.json) or
// the direct requires above.
