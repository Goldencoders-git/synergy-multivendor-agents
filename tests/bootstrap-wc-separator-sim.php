<?php
/**
 * WooCommerce price-separator simulation for unit tests.
 *
 * Global namespace on purpose: production code in SMA\Management resolves
 * unqualified wc_get_price_*_separator() calls through the global function
 * table, exactly like SMA\Tests\bootstrap-wp-stubs.php does for add_action().
 *
 * Only for the framework-free unit runner; never include this when a real
 * WooCommerce is loaded (these guards would no-op, but the simulation is
 * only meaningful without one).
 *
 * The initial simulated configuration equals the production fallback
 * ('.' / ',') so the default-locale tests do not depend on this file's
 * presence; locale-specific tests switch it via the globals.
 *
 * @package SMA\Tests
 */

if ( ! function_exists( 'wc_get_price_decimal_separator' ) ) {
    /**
     * Simulated site decimal separator (test-controlled).
     *
     * @return string
     */
    function wc_get_price_decimal_separator() {
        return isset( $GLOBALS['sma_test_wc_dec_sep'] ) ? (string) $GLOBALS['sma_test_wc_dec_sep'] : '.';
    }
}

if ( ! function_exists( 'wc_get_price_thousand_separator' ) ) {
    /**
     * Simulated site thousands separator (test-controlled).
     *
     * @return string
     */
    function wc_get_price_thousand_separator() {
        return isset( $GLOBALS['sma_test_wc_thousand_sep'] ) ? (string) $GLOBALS['sma_test_wc_thousand_sep'] : ',';
    }
}
