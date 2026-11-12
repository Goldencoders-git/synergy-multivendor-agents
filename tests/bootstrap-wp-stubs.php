<?php
/**
 * Minimal WordPress function surface for loading plugin classes outside WP.
 *
 * Used by the framework-free unit runner (tests/unit/run.php). Every stub is
 * guarded with function_exists() so a real WordPress always wins. Stubs only
 * cover what is needed to LOAD the production classes and construct them;
 * they deliberately DO NOT simulate database behavior, permissions, or REST
 * semantics — those belong to the integration suite (tests/integration/).
 *
 * IMPORTANT: these functions are intentionally declared in the GLOBAL
 * namespace (unqualified calls inside SMA\Management must resolve), and
 * do not include this file when running against a live WordPress (the
 * integration bootstrap handles that itself).
 *
 * @package SMA\Tests
 */

// Namespace block intentionally absent: global namespace is required so that
// unqualified add_action()/__() calls inside SMA\Management resolve here.

if ( ! function_exists( 'add_action' ) ) {
    /**
     * No-op stub — the plugin uses add_action only for route registration.
     *
     * @param mixed ...$args Ignored.
     * @return true
     */
    function add_action( ...$args ) {
        return true;
    }
}

if ( ! function_exists( 'add_filter' ) ) {
    /**
     * No-op stub.
     *
     * @param mixed ...$args Ignored.
     * @return true
     */
    function add_filter( ...$args ) {
        return true;
    }
}

if ( ! function_exists( '__' ) ) {
    /**
     * Returns the translation domain key verbatim.
     *
     * @param string $text   Text.
     * @param string $domain Text domain.
     * @return string
     */
    function __( $text, $domain = 'default' ) {
        return $text;
    }
}

if ( ! function_exists( 'esc_html__' ) ) {
    /**
     * Returns the translation domain key verbatim.
     *
     * @param string $text   Text.
     * @param string $domain Text domain.
     * @return string
     */
    function esc_html__( $text, $domain = 'default' ) {
        return $text;
    }
}

if ( ! function_exists( 'esc_html_e' ) ) {
    /**
     * Echoes the translation domain key verbatim.
     *
     * @param string $text   Text.
     * @param string $domain Text domain.
     * @return void
     */
    function esc_html_e( $text, $domain = 'default' ) {
        echo $text; // phpcs:ignore WordPress.Security.EscapeOutput
    }
}
