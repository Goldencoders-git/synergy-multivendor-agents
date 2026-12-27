<?php
/**
 * Phase 8.1 suite simulation surface (tests/unit/run-p81-access.php
 * support file) — global namespace, function_exists-guarded, CLI harness
 * only (same contract as identity-case-stubs.php / kernel-boot-stubs.php).
 *
 * Provides:
 *  - generic WP formatting stubs the guarded Dokan callbacks need on their
 *    Dokan-PRESENT path (real definitions would win in a WP env),
 *  - a fake WooCommerce order store behind the HPOS-safe wc_get_order()
 *    contract, enabled ON DEMAND (sma81_enable_order_store()) so the
 *    resolver's function_exists() branch is exercised in BOTH states,
 *  - fake Dokan functions, enabled ON DEMAND (sma81_enable_dokan()).
 *
 * Must be required AFTER support/identity-case-stubs.php and BEFORE
 * support/kernel-boot-stubs.php in a runner.
 *
 * @package SMA\Tests
 */

if ( ! function_exists( 'esc_attr' ) ) {
    function esc_attr( $text ) {
        return (string) $text;
    }
}

if ( ! function_exists( 'esc_url' ) ) {
    function esc_url( $url ) {
        return (string) $url;
    }
}

if ( ! function_exists( 'checked' ) ) {
    function checked( $checked, $current = true, $display = true ) {
        return ( (string) $checked === (string) $current ) ? ' checked=\'checked\'' : '';
    }
}

/* ==========================================================================
 * Fake WooCommerce order store (the resolver's authoritative contract is
 * wc_get_order() + WC_Order::get_customer_id() — the HPOS-safe API).
 * ======================================================================== */

if ( ! class_exists( 'P81FakeOrder', false ) ) {
    /**
     * Minimal WC_Order stand-in: only the customer-id ownership surface.
     */
    class P81FakeOrder {
        private $customerId;

        public function __construct( $customerId ) {
            $this->customerId = (int) $customerId;
        }

        public function get_customer_id() {
            return $this->customerId;
        }
    }
}

if ( ! function_exists( 'sma81_enable_order_store' ) ) {
    /**
     * Enables the simulated order store. Called LATER in the run (after
     * the "store unavailable" cases) so the function_exists() contract
     * inside the resolver is exercised in BOTH states.
     */
    function sma81_enable_order_store() {
        if ( ! function_exists( 'wc_get_order' ) ) {
            function wc_get_order( $order ) {
                $id = (int) $order;
                if ( $id < 1 || ! isset( $GLOBALS['sma81_orders'][ $id ] ) ) {
                    return false;
                }

                return new P81FakeOrder( $GLOBALS['sma81_orders'][ $id ] );
            }
        }
        if ( ! isset( $GLOBALS['sma81_orders'] ) ) {
            $GLOBALS['sma81_orders'] = [];
        }
    }
}

if ( ! function_exists( 'sma81_enable_dokan' ) ) {
    /**
     * Enables the simulated Dokan functions (the guarded callbacks'
     * present path), AFTER the Dokan-ABSENT cases ran.
     */
    function sma81_enable_dokan() {
        if ( ! function_exists( 'dokan_get_seller_registration_form_data' ) ) {
            function dokan_get_seller_registration_form_data() {
                return isset( $GLOBALS['sma81_dokan_form'] ) && is_array( $GLOBALS['sma81_dokan_form'] )
                    ? $GLOBALS['sma81_dokan_form'] : [];
            }
        }
        if ( ! function_exists( 'dokan_get_option' ) ) {
            function dokan_get_option( $key, $group, $default = '' ) {
                return isset( $GLOBALS['sma81_dokan_options'][ $key ] )
                    ? $GLOBALS['sma81_dokan_options'][ $key ] : $default;
            }
        }
        if ( ! function_exists( 'dokan_get_terms_condition_url' ) ) {
            function dokan_get_terms_condition_url() {
                return isset( $GLOBALS['sma81_dokan_terms_url'] ) ? $GLOBALS['sma81_dokan_terms_url'] : '';
            }
        }
    }
}

if ( ! function_exists( 'sma81_enable_dokan_partial' ) ) {
    /**
     * CV-8.1 Objective B: enables ONLY the guard function
     * (dokan_get_seller_registration_form_data) — simulating a
     * PARTIALLY-available Dokan. The other two Dokan functions the
     * form-field callback invokes stay undefined so the per-call
     * guards can be exercised against a real missing function. Must be
     * called BEFORE sma81_enable_dokan() (guards: first wins).
     */
    function sma81_enable_dokan_partial() {
        if ( ! function_exists( 'dokan_get_seller_registration_form_data' ) ) {
            function dokan_get_seller_registration_form_data() {
                return isset( $GLOBALS['sma81_dokan_form'] ) && is_array( $GLOBALS['sma81_dokan_form'] )
                    ? $GLOBALS['sma81_dokan_form'] : [];
            }
        }
    }
}
