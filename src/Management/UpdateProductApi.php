<?php
/**
 * API Class.
 *
 * Product price/stock REST endpoint for vendors and managers.
 *
 * Reconstructed during the Phase 1 backend stabilization (the original file
 * was removed with its parent tree by an earlier cleanup pass). The behavior
 * below is the documented final contract of the hardening phases: strict ID
 * parsing, strict price normalization (R.EXT-1), explicit route permission
 * callback, object-level authorization with fail-closed variations, atomic
 * validation-before-mutation ordering, and parameter-presence semantics
 * (D1-D5). Text domain restored to this plugin's own 'synergy-ma-trans'.
 *
 * @package SMA
 */

namespace SMA\Management;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use stdClass;

/**
 * Class UpdateProductApi.
 */
class UpdateProductApi {

    /**
     * Constructor.
     */
    public function __construct() {
        $this->init();
    }

    /**
     * Initialize.
     */
    private function init() {
        /**
         * Register Rest Api Endpoints Routes.
         */
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }


    /**
     * Register the routes for the objects of the controller.
     */
    public function register_routes(): void {

        /**
         * Register search api.
         * e.g. https://example.com/wp-json/synergy/v1/updateproduct?id=[ID]&price=23&sale_price=23&is_in_stock=1
         */
        register_rest_route(
            'synergy/v1',
            '/updateproduct',
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [ $this, 'get_items' ],
                'permission_callback' => [ $this, 'check_permission' ],
                'args'                => [
                    'id' => [
                        'required'          => true,
                        'type'              => 'string',
                        'description'       => esc_html__( 'ID', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'price' => [
                        'required'          => false,
                        'type'              => 'string',
                        'description'       => esc_html__( 'Price', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'sale_price' => [
                        'required'          => false,
                        'type'              => 'string',
                        'description'       => esc_html__( 'Sale price', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'is_in_stock' => [
                        'required'          => true,
                        'type'              => 'string',
                        'description'       => esc_html__( 'Is in stock', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ]
        );

        // D-08: canonical state-changing POST route (JSON body). The legacy
        // GET route above is kept for existing consumers; both use the same
        // callback, permission gate, argument validation and handler.
        register_rest_route(
            'synergy/v1',
            '/updateproduct',
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [ $this, 'get_items' ],
                'permission_callback' => [ $this, 'check_permission' ],
                'args'                => [
                    'id' => [
                        'required'          => true,
                        'type'              => 'string',
                        'description'       => esc_html__( 'ID', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'price' => [
                        'required'          => false,
                        'type'              => 'string',
                        'description'       => esc_html__( 'Price', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'sale_price' => [
                        'required'          => false,
                        'type'              => 'string',
                        'description'       => esc_html__( 'Sale price', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'is_in_stock' => [
                        'required'          => true,
                        'type'              => 'string',
                        'description'       => esc_html__( 'Is in stock', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ]
        );
    }

    /**
     * Route-level authorization.
     *
     * Gate order: anonymous callers are unauthenticated (401); site managers
     * with broad commerce authority pass outright; vendor-level callers must
     * hold the catalog-edit capability without the broad commerce authority
     * (the vendor path) and may only proceed to the object-level checks in
     * the handler. Everyone else is refused with 403.
     *
     * @return WP_Error|true
     */
    public function check_permission() {
        if ( ! is_user_logged_in() ) {
            return new WP_Error(
                'rest_forbidden',
                'You are not allowed to do that.',
                [ 'status' => 401 ]
            );
        }

        if ( current_user_can( 'manage_woocommerce' ) ) {
            return true;
        }

        if ( current_user_can( 'edit_products' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            return true;
        }

        return new WP_Error(
            'rest_forbidden',
            'You are not allowed to update products.',
            [ 'status' => 403 ]
        );
    }

    /**
     * Get the items for trip choices.
     *
     * Atomic update contract: every input is validated BEFORE the product is
     * touched; any deny leaves the store state completely intact, and a
     * successful request never leaves a partially-updated product (a single
     * save persists all mutations).
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function get_items( WP_REST_Request $request ) {
        $raw_id = $request->get_param( 'id' );

        $id = $this->parse_product_id( $raw_id );
        if ( $id < 1 ) {
            return new WP_Error(
                'sma_rest_invalid_id',
                'Invalid product ID.',
                [ 'status' => 400 ]
            );
        }

        $product = wc_get_product( $id );
        if ( ! $product ) {
            return new WP_Error(
                'sma_rest_product_not_found',
                'Product not found.',
                [ 'status' => 404 ]
            );
        }

        // D1: object-level authorization. Variation targets the parent
        // product's post, so a vendor authorizing own variations of own
        // parents is validated through the parent; a variation whose parent
        // no longer resolves fails closed.
        $auth_target = $id;
        if ( $product->is_type( 'variation' ) ) {
            $parent_id = $product->get_parent_id();
            if ( $parent_id < 1 || ! get_post( $parent_id ) ) {
                return new WP_Error(
                    'rest_forbidden',
                    'You are not allowed to edit this product.',
                    [ 'status' => 403 ]
                );
            }
            $auth_target = $parent_id;
        }

        if ( $auth_target < 1 || ! current_user_can( 'edit_post', $auth_target ) ) {
            return new WP_Error(
                'rest_forbidden',
                'You are not allowed to edit this product.',
                [ 'status' => 403 ]
            );
        }

        // Strict stock flag: only '0' / '1' are meaningful states here.
        $raw_stock = $request->get_param( 'is_in_stock' );
        if ( '1' !== (string) $raw_stock && '0' !== (string) $raw_stock ) {
            return new WP_Error(
                'sma_rest_invalid_stock',
                'Invalid stock flag.',
                [ 'status' => 400 ]
            );
        }
        $in_stock = '1' === (string) $raw_stock;

        // D4: parameter-presence semantics — a missing price/sale_price param
        // leaves the stored value untouched; the stock flag alone still
        // drives its documented mutation.
        $has_price = $request->has_param( 'price' );
        $price     = null;
        if ( $has_price ) {
            $price = $this->normalize_price( $request->get_param( 'price' ) );
            if ( false === $price ) {
                return new WP_Error(
                    'sma_rest_invalid_price',
                    'Invalid price value.',
                    [ 'status' => 400 ]
                );
            }
        }

        $has_sale = $request->has_param( 'sale_price' );
        $sale     = null;
        if ( $has_sale ) {
            $raw_sale = trim( (string) $request->get_param( 'sale_price' ) );
            if ( '' === $raw_sale ) {
                // Explicit empty parameter clears the stored sale price.
                $sale_mode = 'clear';
            } else {
                $sale      = $this->normalize_price( $raw_sale );
                $sale_mode = 'set';
                if ( false === $sale ) {
                    return new WP_Error(
                        'sma_rest_invalid_sale_price',
                        'Invalid sale price value.',
                        [ 'status' => 400 ]
                    );
                }
            }
        } else {
            $sale_mode = 'keep';
        }

        // Sale > regular consistency: the regular price supplied in the SAME
        // request wins as the effective price; otherwise the stored one is
        // the comparison target. A missing stored regular price means no
        // comparison is possible and the sale price is accepted as-is.
        if ( 'set' === $sale_mode ) {
            if ( $has_price && null !== $price ) {
                $effective_regular = $price;
            } else {
                $stored_regular = (string) $product->get_regular_price();
                if ( '' === trim( $stored_regular ) ) {
                    $effective_regular = null;
                } else {
                    $stored_parsed = (float) $stored_regular;
                    $effective_regular = is_finite( $stored_parsed ) ? $stored_parsed : null;
                }
            }
            if ( null !== $effective_regular && $sale > $effective_regular ) {
                return new WP_Error(
                    'sma_rest_sale_price_exceeds_regular',
                    'Sale price exceeds the regular price.',
                    [ 'status' => 400 ]
                );
            }
        }

        // All validation passed — mutate once, save once (atomic).
        $product->set_stock_status( $in_stock ? 'instock' : 'outofstock' );

        if ( $has_price ) {
            $stored_price = $this->canonical_price_string(
                (string) $request->get_param( 'price' ),
                $price
            );
            $product->set_regular_price( $stored_price );
            $product->set_price( $stored_price );
        }

        if ( 'set' === $sale_mode ) {
            $stored_sale = $this->canonical_price_string(
                (string) $request->get_param( 'sale_price' ),
                $sale
            );
            $product->set_sale_price( $stored_sale );
        } elseif ( 'clear' === $sale_mode ) {
            $product->set_sale_price( '' );
        }

        $product->save();

        $response = $this->build_response( $product );

        return rest_ensure_response( $response );
    }

    /**
     * Strictly parse a raw REST id parameter into a product id or 0.
     *
     * Structured types (arrays, objects, booleans, floats) are rejected
     * before any string cast can smuggle a value through (e.g. true must not
     * become 1, array(5) must not become 5). Strings are trimmed and must
     * consist of ASCII digits only; overflow digit strings saturate by the
     * integer cast to PHP_INT_MAX (defined, idempotent behavior on PHP 7.4
     * and 8.2), which downstream answers 404 product-not-found.
     *
     * @param mixed $raw_id Raw parameter.
     * @return int 0 when invalid, the numeric id otherwise.
     */
    private function parse_product_id( $raw_id ): int {
        if ( is_array( $raw_id ) || is_object( $raw_id ) || is_bool( $raw_id ) || is_float( $raw_id ) ) {
            return 0;
        }

        $value = trim( (string) $raw_id );
        if ( '' === $value || ! ctype_digit( $value ) ) {
            return 0;
        }

        return (int) $value;
    }

    /**
     * Strictly normalize a price string into a float, or false when invalid.
     *
     * Only ASCII digits plus the site's configured decimal and thousand
     * separators are accepted. Structural rules (R.EXT-1 hardened):
     *  - ungrouped: digits with an optional single decimal tail;
     *  - grouped thousands: a lead group of 1-3 digits, then strict 3-digit
     *    groups, optionally followed by a decimal tail;
     *  - signs, exponents, letters, control characters, Unicode digits,
     *    broken grouping, trailing or leading separators are rejected.
     * The final float cast is guarded: an extreme magnitude that would
     * saturate to a non-finite float is rejected instead of leaking INF
     * downstream (R.EXT-1).
     *
     * @param mixed $raw_price Raw parameter (string/int/float accepted).
     * @return float|false
     */
    private function normalize_price( $raw_price ) {
        if ( ! is_string( $raw_price ) && ! is_int( $raw_price ) && ! is_float( $raw_price ) ) {
            return false;
        }

        // R.EXT-1: non-finite float INPUTS (INF/-INF/NAN) must never reach
        // the string cast or a numeric route.
        if ( is_float( $raw_price ) && ( is_infinite( $raw_price ) || is_nan( $raw_price ) ) ) {
            return false;
        }

        $value = trim( (string) $raw_price );
        if ( '' === $value ) {
            return false;
        }

        // Resolve the separators from the live site configuration. The
        // canonical pair ('.', ',') is the hard fallback whenever the
        // configuration is absent, empty, or degenerate (equal separators).
        $dec_sep      = '.';
        $thousand_sep = ',';
        if ( function_exists( 'wc_get_price_decimal_separator' ) && function_exists( 'wc_get_price_thousand_separator' ) ) {
            $site_dec      = (string) wc_get_price_decimal_separator();
            $site_thousand = (string) wc_get_price_thousand_separator();
            if ( '' !== $site_dec && '' !== $site_thousand && $site_dec !== $site_thousand ) {
                $dec_sep      = $site_dec;
                $thousand_sep = $site_thousand;
            }
        }

        // Charset gate: anchored ASCII-digit-plus-separators class. The
        // canonical fallback class establishes contract-level charset; the
        // site-localized class is built dynamically from the configured
        // separators (preg_quote keeps callers safe against regex breakage).
        $charset_pattern = '/\A[0-9\.,]+\z/';
        if ( '.' !== $dec_sep || ',' !== $thousand_sep ) {
            $charset_pattern = '/\A[0-9' . preg_quote( $dec_sep, '/' ) . preg_quote( $thousand_sep, '/' ) . ']+\z/';
        }
        if ( ! preg_match( $charset_pattern, $value ) ) {
            return false;
        }

        $q_dec      = preg_quote( $dec_sep, '/' );
        $q_thousand = preg_quote( $thousand_sep, '/' );

        if ( false !== strpos( $value, $thousand_sep ) ) {
            // Thousands-grouped route: lead group \d{1,3}, then strict
            // 3-digit groups, optional single decimal tail. Grouping is
            // validated structurally BEFORE any separator is removed.
            $grouped_pattern = '/\A(?:\d{1,3}(?:' . $q_thousand . '\d{3})+)(?:' . $q_dec . '\d+)?\z/';
            if ( ! preg_match( $grouped_pattern, $value ) ) {
                return false;
            }
        } else {
            // Ungrouped route: digits with an optional single decimal tail.
            $plain_pattern = '/\A\d+(?:' . $q_dec . '\d+)?\z/';
            if ( ! preg_match( $plain_pattern, $value ) ) {
                return false;
            }
        }

        // Canonicalize: strip the thousands separator, then normalize the
        // decimal separator to '.' for the numeric parse.
        $digits = str_replace( $thousand_sep, '', $value );
        if ( '.' !== $dec_sep ) {
            $digits = str_replace( $dec_sep, '.', $digits );
        }

        // R.EXT-1: the float cast saturates to a non-finite value for
        // extreme magnitudes (309+ digit) - reject instead of leaking INF.
        $parsed = (float) $digits;
        if ( ! is_finite( $parsed ) ) {
            return false;
        }

        return $parsed;
    }

    /**
     * Canonical string form of a validated price for storage.
     *
     * A plain (ungrouped, canonical-decimal) value is stored verbatim so a
     * caller-supplied '13.50' does not silently drift to '13.5'. Grouped
     * forms are canonicalized by stripping the thousands separator (and
     * normalizing a non-canonical decimal separator); the validated float
     * keeps the result consistent with what was actually accepted.
     *
     * @param string     $raw        Original (sanitized) parameter value.
     * @param float      $validated  Validated numeric value.
     * @return string
     */
    private function canonical_price_string( $raw, $validated ) {
        $value = trim( $raw );

        $dec_sep      = '.';
        $thousand_sep = ',';
        if ( function_exists( 'wc_get_price_decimal_separator' ) && function_exists( 'wc_get_price_thousand_separator' ) ) {
            $site_dec      = (string) wc_get_price_decimal_separator();
            $site_thousand = (string) wc_get_price_thousand_separator();
            if ( '' !== $site_dec && '' !== $site_thousand && $site_dec !== $site_thousand ) {
                $dec_sep      = $site_dec;
                $thousand_sep = $site_thousand;
            }
        }

        if ( $thousand_sep !== '' && false !== strpos( $value, $thousand_sep ) ) {
            $value = str_replace( $thousand_sep, '', $value );
            if ( $dec_sep !== '.' ) {
                $value = str_replace( $dec_sep, '.', $value );
            }
            return $value;
        }

        if ( is_numeric( $value ) ) {
            return $value;
        }

        // Defensive fallback: the validated numeric value as the string form.
        return (string) $validated;
    }

    /**
     * Build the response data for choices list.
     *
     * @param object $product Product.
     *
     * @return stdClass
     */
    private function build_response( object $product ): stdClass {

        // Return the formatted result.
        return (object) [
            'success' => true,
        ];
    }
}
