<?php
/**
 * API Class.
 *
 * Bot product flag REST endpoint (update_by_bot toggle).
 *
 * Reconstructed during the Phase 1 backend stabilization (the original file
 * was removed with its parent tree by an earlier cleanup pass). The behavior
 * below is the documented final contract of the hardening phases: a
 * manager-only route gate (401 anonymous / 403 insufficient roles), strict
 * ID parsing with an explicit null guard, 404 for nonexistent products, and
 * validation-before-mutation ordering for the single supported meta write.
 * Text domain restored to this plugin's own 'synergy-ma-trans'.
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
 * Class UpdateProductByBotApi.
 */
class UpdateProductByBotApi {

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
         * e.g. https://example.com/wp-json/synergy/v1/updateproductbybot?id=[ID]&update_by_bot=[update_by_bot]
         */
        register_rest_route(
            'synergy/v1',
            '/updateproductbybot',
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
                    'update_by_bot' => [
                        'required'          => false,
                        'type'              => 'string',
                        'description'       => esc_html__( 'Update by bot', 'synergy-ma-trans' ),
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
            '/updateproductbybot',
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
                    'update_by_bot' => [
                        'required'          => false,
                        'type'              => 'string',
                        'description'       => esc_html__( 'Update by bot', 'synergy-ma-trans' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ]
        );
    }

    /**
     * Route-level authorization.
     *
     * Gate order: anonymous callers are unauthenticated (401); only callers
     * holding the broad commerce-authority capability pass through; every
     * other role is refused with 403 (never fabricated success).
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

        return new WP_Error(
            'rest_forbidden',
            'You are not allowed to update products by bot.',
            [ 'status' => 403 ]
        );
    }

    /**
     * Get the items for trip choices.
     *
     * Atomic contract: the id is validated and the product must actually
     * exist BEFORE any state change is made; denied requests touch nothing.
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

        $raw_update_by_bot = $request->get_param( 'update_by_bot' );
        $update_by_bot     = '1' === trim( (string) $raw_update_by_bot ) ? 1 : 0;

        update_post_meta( $id, 'update_by_bot', $update_by_bot );

        $product->save();

        $response = $this->build_response( $product );

        return rest_ensure_response( $response );
    }

    /**
     * Strictly parse a raw REST id parameter into a product id or 0.
     *
     * Hardened copy of the UpdateProductApi parser with an explicit null
     * guard: structured types (null, booleans, floats, arrays, objects) are
     * rejected before any string cast can smuggle a value through. Strings
     * are trimmed and must consist of ASCII digits only; overflow digit
     * strings saturate by the integer cast to PHP_INT_MAX (defined, idempotent
     * behavior on PHP 7.4 and 8.2), which downstream answers 404
     * product-not-found.
     *
     * @param mixed $raw_id Raw parameter.
     * @return int 0 when invalid, the numeric id otherwise.
     */
    private function parse_product_id( $raw_id ): int {
        if ( null === $raw_id || is_bool( $raw_id ) || is_float( $raw_id ) || is_array( $raw_id ) || is_object( $raw_id ) ) {
            return 0;
        }

        $value = trim( (string) $raw_id );
        if ( '' === $value || ! ctype_digit( $value ) ) {
            return 0;
        }

        return (int) $value;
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
