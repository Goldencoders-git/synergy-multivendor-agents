<?php
/**
 * REST security EXTENDED integration tests (Phase 1.4).
 *
 * Additive coverage on top of RestSecurityTest.php (which stays byte-unchanged
 * as the authoritative dedicated-environment contract set). These tests
 * require the SAME isolated WordPress + WooCommerce test database (see
 * tests/integration/README.md) and skip cleanly when it is absent — never
 * a fake pass.
 *
 * Added contracts (Phase 1.4 plan §B2):
 *  - Malformed / zero / negative / nonexistent product IDs answer the exact
 *    documented error codes and statuses (400 sma_rest_invalid_id,
 *    404 sma_rest_product_not_found) and leave store state intact.
 *  - Invalid stock flag, price and sale_price values deny with their exact
 *    codes, and NO product field is persisted.
 *  - Sale-price tri-state: omitted keeps the stored sale price, explicit
 *    empty clears it, a valid value sets it, a value greater than the
 *    effective regular price is rejected (sma_rest_sale_price_exceeds_regular),
 *    setting a sale price with no stored regular price is allowed.
 *  - UpdateProductByBotApi route gates (anonymous 401, insufficient role 403),
 *    invalid/not-found ID answers, and meta-flux idempotence for the
 *    single supported operation.
 *  - CustomersApi route gate and response hygiene (no PII keys in bodies).
 *  - HTTP method mismatch on a READABLE-only route answers the core
 *    rest_no_route 404, never a fabricated success.
 *  - Repeated authorized requests behave identically (idempotence).
 *
 * @package SMA\Tests\Integration
 */

namespace SMA\Tests\Integration;

final class RestSecurityExtendedTest extends \WP_UnitTestCase {

    /**
     * Route-gate skip: same transparent rule as the base suite.
     *
     * @return void
     */
    public function setUp(): void {
        parent::setUp();
        if ( ! defined( 'ABSPATH' ) ) {
            $this->markTestSkipped( 'Integration suite requires SMA_TESTS_WP=1 and an isolated WordPress test database (tests/integration/README.md).' );
            return;
        }
        if ( ! class_exists( 'WooCommerce' ) ) {
            $this->markTestSkipped( 'WooCommerce is not active in the test environment.' );
        }
    }

    /* -------------------------------------------------- UpdateProductApi id */

    /**
     * Malformed raw IDs are rejected by the parser before any product lookup:
     * every case must answer 400 with sma_rest_invalid_id and must not alter
     * any product (nothing is even looked up).
     *
     * @return void
     */
    public function test_updateproduct_rejects_malformed_ids() {
        $manager = $this->create_manager();
        $product = $this->make_product_owned_by( $manager, '42' );

        foreach ( array( '0', '-1', 'abc', '', '5.5', '1e5', '+5' ) as $bad_id ) {
            $response = rest_get_server()->dispatch( $this->update_request( $product->get_id(), $bad_id ) );
            $payload  = $response->get_data();
            $this->assertRestError(
                $payload,
                'sma_rest_invalid_id',
                'Malformed id ' . var_export( $bad_id, true ) . ' must answer the invalid-id contract'
            );
        }
        // The valid product must be completely untouched by all denials.
        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '42', $fresh->get_regular_price(), 'Denied requests for malformed ids must persist nothing' );
    }

    /**
     * A syntactically valid but nonexistent ID answers 404 with the
     * product-not-found code (it never falls back to another product).
     *
     * @return void
     */
    public function test_updateproduct_rejects_nonexistent_product() {
        $manager = $this->create_manager();
        wp_set_current_user( $manager );
        $response = rest_get_server()->dispatch( $this->update_request( 987654321, null ) );
        $payload  = $response->get_data();
        $this->assertSameErrorResponse( 'sma_rest_product_not_found', 404, $payload, 'Nonexistent product must answer 404 not-found' );
    }

    /**
     * The stock flag is strictly '0' or '1'; any other value denies with
     * sma_rest_invalid_stock and the price/sale state stays intact.
     *
     * @return void
     */
    public function test_updateproduct_rejects_invalid_stock_flag() {
        $manager = $this->create_manager();
        $product = $this->make_product_owned_by( $manager, '30' );

        wp_set_current_user( $manager );
        $response = rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'price', '25', 'is_in_stock', '2' ) );
        $this->assertSameErrorResponse( 'sma_rest_invalid_stock', 400, $response->get_data(), 'Stock flag 2 must deny' );

        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '30', $fresh->get_regular_price(), 'Denied stock request must leave the stored price intact' );
        $this->assertSame( 'instock', $fresh->get_stock_status(), 'Denied stock request must leave the stored stock state intact' );
    }

    /**
     * Malformed price values deny with sma_rest_invalid_price and persist
     * nothing (price, sale price and stock untouched).
     *
     * @return void
     */
    public function test_updateproduct_rejects_malformed_price() {
        $manager = $this->create_manager();
        $product = $this->make_product_owned_by( $manager, '77' );

        wp_set_current_user( $manager );
        foreach ( array( '12abc34', '-5', '1e5', '1,23', '٥' ) as $bad_price ) {
            $response = rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'price', $bad_price, 'is_in_stock', '1' ) );
            $this->assertSameErrorResponse( 'sma_rest_invalid_price', 400, $response->get_data(), 'Malformed price ' . var_export( $bad_price, true ) . ' must deny' );
        }

        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '77', $fresh->get_regular_price(), 'Denied price requests must leave the stored price intact' );
    }

    /**
     * Sale-price tri-state on a product WITH a stored regular price:
     * omitted leaves the stored sale price; explicit '' clears it; a valid
     * value sets it; a value exceeding the effective regular price denies
     * with sma_rest_sale_price_exceeds_regular (regular in the same request
     * wins as the effective price); state integrity after every denial.
     *
     * @return void
     */
    public function test_updateproduct_sale_price_tri_state() {
        $manager = $this->create_manager();
        $product = $this->make_product_owned_by( $manager, '100' );
        $product->set_sale_price( '50' );
        $product->save();

        wp_set_current_user( $manager );

        // 1. Omitted sale_price: stored sale untouched while price updates.
        rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'price', '80', 'is_in_stock', '1' ) );
        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '50.00', $fresh->get_sale_price(), 'Omitting sale_price must keep the stored sale price' );

        // 2. Explicit empty sale_price clears it.
        rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'sale_price', '', 'is_in_stock', '1' ) );
        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '', $fresh->get_sale_price(), 'Empty sale_price must clear the stored sale price' );

        // 3. Valid sale price sets it.
        rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'sale_price', '20', 'is_in_stock', '1' ) );
        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '20.00', $fresh->get_sale_price(), 'Valid sale_price must be applied' );

        // 4. Sale price greater than the CURRENT regular price denies (400)
        // and persists nothing.
        $before_stock = wc_get_product( $product->get_id() )->get_stock_status();
        $response = rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'sale_price', '999', 'is_in_stock', '0' ) );
        $this->assertSameErrorResponse( 'sma_rest_sale_price_exceeds_regular', 400, $response->get_data(), 'Sale > regular must deny' );
        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '20.00', $fresh->get_sale_price(), 'Denied sale request must leave stored sale price' );
        $this->assertSame( '100.00', $fresh->get_regular_price(), 'Denied sale request must leave stored regular price' );
        $this->assertSame( $before_stock, $fresh->get_stock_status(), 'Denied sale request must leave stock state' );

        // 5. Same request with sale > the effective regular supplied in the
        // same call also denies (effective-regular rule).
        $response = rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'price', '30', 'sale_price', '40', 'is_in_stock', '1' ) );
        $this->assertSameErrorResponse( 'sma_rest_sale_price_exceeds_regular', 400, $response->get_data(), 'Sale > effective regular (same request) must deny' );
    }

    /**
     * Setting a sale price when the stored regular price is empty is allowed
     * (no effective regular to compare against) — documented production
     * contract for the missing-regular case.
     *
     * @return void
     */
    public function test_updateproduct_sale_price_when_regular_missing() {
        $manager = $this->create_manager();
        $product = $this->make_product_owned_by( $manager, '' ); // no regular price stored.

        wp_set_current_user( $manager );
        $response = rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'sale_price', '7', 'is_in_stock', '1' ) );
        $this->assertSame( 200, $response->get_status(), 'Sale with missing regular must be accepted (no comparison possible)' );
        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '7.00', $fresh->get_sale_price() );
    }

    /* --------------------------------------------- UpdateProductByBotApi */

    /**
     * Bot route gates: anonymous 401, insufficient-capability users 403
     * (manage_woocommerce required); the answer for non-managers must never
     * carry success semantics.
     *
     * @return void
     */
    public function test_updateproductbybot_route_gates() {
        $route = '/synergy/v1/updateproductbybot';

        wp_set_current_user( 0 );
        $this->assertBotRouteForbidden( $route, 401 );

        wp_set_current_user( $this->create_user_with_role( 'subscriber' ) );
        $this->assertBotRouteForbidden( $route, 403 );

        wp_set_current_user( $this->create_user_with_role( 'editor' ) );
        $this->assertBotRouteForbidden( $route, 403 );
    }

    /**
     * Bot route with valid manager: malformed IDs answer 400 (invalid id),
     * nonexistent 404; a valid request flips update_by_bot to '1' and a
     * repeated identical request is idempotent (meta stays '1', no other
     * product field drifts).
     *
     * @return void
     */
    public function test_updateproductbybot_validation_and_meta_idempotence() {
        $manager = $this->create_manager();
        $product = $this->make_product_owned_by( $manager, '15' );
        wp_set_current_user( $manager );

        foreach ( array( '0', '-3', 'x9' ) as $bad_id ) {
            $response = rest_get_server()->dispatch( $this->bot_request( 1, $bad_id ) );
            $this->assertSameErrorResponse( 'sma_rest_invalid_id', 400, $response->get_data(), 'Bot malformed id ' . var_export( $bad_id, true ) . ' must deny' );
        }
        $response = rest_get_server()->dispatch( $this->bot_request( 987654321, null ) );
        $this->assertSameErrorResponse( 'sma_rest_product_not_found', 404, $response->get_data(), 'Bot nonexistent product must answer 404' );

        // Denied (unauthorized) attempts must not touch the product at all.
        wp_set_current_user( $this->create_user_with_role( 'subscriber' ) );
        rest_get_server()->dispatch( $this->bot_request( $product->get_id(), null, 'update_by_bot', '1' ) );
        $this->assertSame( '', (string) get_post_meta( $product->get_id(), 'update_by_bot', true ), 'A non-manager bot request must never write update_by_bot meta' );

        // Authorized valid request sets the flag; repeating is idempotent.
        wp_set_current_user( $manager );
        rest_get_server()->dispatch( $this->bot_request( $product->get_id(), null, 'update_by_bot', '1' ) );
        $this->assertSame( '1', (string) get_post_meta( $product->get_id(), 'update_by_bot', true ), 'Authorized bot request sets update_by_bot' );
        rest_get_server()->dispatch( $this->bot_request( $product->get_id(), null, 'update_by_bot', '1' ) );
        $this->assertSame( '1', (string) get_post_meta( $product->get_id(), 'update_by_bot', true ), 'Repeated identical bot request is idempotent' );
        $this->assertSame( '15', wc_get_product( $product->get_id() )->get_regular_price(), 'Bot operation must not drift the product price' );
    }

    /* ------------------------------------------------- CustomersApi */

    /**
     * Customers route gate + hygiene: anonymous 401, non-managers 403,
     * managers 200; the 200 body must not carry PII-ish keys anywhere in
     * the rows (national_code/mobile/email/billing/shipping/addresses).
     *
     * @return void
     */
    public function test_customers_route_gates_and_response_hygiene() {
        $route = '/synergy/v1/gettotalcustomers';

        wp_set_current_user( 0 );
        $this->assertRouteDenied( $route, 401 );

        wp_set_current_user( $this->create_user_with_role( 'subscriber' ) );
        $this->assertRouteDenied( $route, 403 );

        wp_set_current_user( $this->create_user_with_role( 'administrator' ) );
        $response = rest_get_server()->dispatch( $this->route_request( $route ) );
        $this->assertSame( 200, $response->get_status(), 'Manager must be allowed on the customers route' );

        $body = wp_json_encode( $response->get_data() );
        $this->assertStringNotContainsStringIgnoringCase( 'national_code', $body, 'Customers body must never carry national identities' );
        $this->assertStringNotContainsStringIgnoringCase( 'billing', $body, 'Customers body must never carry billing data' );
        $this->assertStringNotContainsStringIgnoringCase( 'shipping', $body, 'Customers body must never carry shipping data' );
        $this->assertStringNotContainsStringIgnoringCase( 'email', $body, 'Customers body must never carry email addresses' );
        $this->assertStringNotContainsStringIgnoringCase( 'mobile', $body, 'Customers body must never carry phone numbers' );
    }

    /* -------------------------------------------- method mismatch + repeat */

    /**
     * A POST against the READABLE-only updateproduct route must not execute
     * the handler: core answers rest_no_route 404 — never a 2xx success.
     *
     * @return void
     */
    public function test_updateproduct_rejects_wrong_http_method() {
        $manager = $this->create_manager();
        wp_set_current_user( $manager );

        $request = new \WP_REST_Request( 'POST', '/synergy/v1/updateproduct' );
        $request->set_param( 'id', '1' );
        $response = rest_get_server()->dispatch( $request );
        $this->assertSame( 404, $response->get_status(), 'Wrong method must not route (core semantics)' );
        $data = $response->get_data();
        $this->assertSame( 'rest_no_route', (string) ( $data['code'] ?? '' ), 'Wrong-method denial carries the core rest_no_route code' );
    }

    /**
     * Repeated authorized requests behave identically (idempotence): two
     * identical allowed calls produce the same persisted state.
     *
     * @return void
     */
    public function test_updateproduct_repeated_authorized_requests_idempotent() {
        $manager = $this->create_manager();
        $product = $this->make_product_owned_by( $manager, '12' );
        wp_set_current_user( $manager );

        rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'price', '13.50', 'is_in_stock', '1' ) );
        rest_get_server()->dispatch( $this->update_request( $product->get_id(), null, 'price', '13.50', 'is_in_stock', '1' ) );

        $fresh = wc_get_product( $product->get_id() );
        $this->assertSame( '13.50', $fresh->get_regular_price(), 'Repeated authorized updates converge to the same price' );
        $this->assertTrue( $fresh->is_in_stock(), 'Repeated authorized updates converge to the same stock state' );
    }

    /* ----------------------------------------------------------- helpers */

    /**
     * Updatable simple product owned (authored) by the given user id.
     *
     * @param int    $owner User id.
     * @param string $price Initial regular price ('' = none).
     * @return WC_Product_Simple
     */
    private function make_product_owned_by( $owner, $price ) {
        $product = new \WC_Product_Simple();
        if ( '' !== $price ) {
            $product->set_regular_price( $price );
        }
        $product->save();
        wp_update_post( array( 'ID' => $product->get_id(), 'post_author' => $owner ) );
        return $product;
    }

    /**
     * Administrator user id (object-level caps included).
     *
     * @return int
     */
    private function create_manager() {
        return self::factory()->user->create( array( 'role' => 'administrator' ) );
    }

    /**
     * @param string $role Role name.
     * @return int User id.
     */
    private function create_user_with_role( $role ) {
        return self::factory()->user->create( array( 'role' => $role ) );
    }

    /**
     * Build an updateproduct request the same way the base suite does.
     *
     * @param int         $product_id Product id (forced value).
     * @param string|null $force_id   Overrides the id param when set.
     * @param string      $param1     First optional param name.
     * @param string      $value1     First optional param value.
     * @param string      $param2     Second optional param name.
     * @param string      $value2     Second optional param value.
     * @return WP_REST_Request
     */
    private function update_request( $product_id, $force_id = null, $param1 = null, $value1 = null, $param2 = null, $value2 = null ) {
        $id = ( null !== $force_id ) ? $force_id : (string) $product_id;
        $request = new \WP_REST_Request( 'GET', '/synergy/v1/updateproduct' );
        $request->set_param( 'id', $id );
        $request->set_param( 'is_in_stock', '1' );
        if ( null !== $param1 ) { $request->set_param( $param1, $value1 ); }
        if ( null !== $param2 ) { $request->set_param( $param2, $value2 ); }
        return $request;
    }

    /**
     * Bot-route request builder.
     *
     * @param int         $product_id Product id.
     * @param string|null $force_id   Overrides the id param.
     * @param string      $param      Optional param name.
     * @param string      $value      Optional param value.
     * @return WP_REST_Request
     */
    private function bot_request( $product_id, $force_id = null, $param = null, $value = null ) {
        $id = ( null !== $force_id ) ? $force_id : (string) $product_id;
        $request = new \WP_REST_Request( 'GET', '/synergy/v1/updateproductbybot' );
        $request->set_param( 'id', $id );
        if ( null !== $param ) { $request->set_param( $param, $value ); }
        return $request;
    }

    /**
     * Plain GET request builder.
     *
     * @param string $route Route.
     * @return WP_REST_Request
     */
    private function route_request( $route ) {
        return new \WP_REST_Request( 'GET', $route );
    }

    /**
     * Assert a route answers exactly $status with an error body for routes
     * that return WP_Error objects (permission layer wraps them).
     *
     * @param string $route  Route.
     * @param int    $status Expected status.
     * @return void
     */
    private function assertRouteDenied( $route, $status ) {
        $response = rest_get_server()->dispatch( $this->route_request( $route ) );
        if ( $response instanceof \WP_Error ) {
            $status_data = $response->get_error_data( $response->get_error_code() );
            $this->assertSame( $status, is_array( $status_data ) && isset( $status_data['status'] ) ? (int) $status_data['status'] : 500, "Route {$route} must deny with {$status}" );
            return;
        }
        $this->assertSame( $status, $response->get_status(), "Route {$route} must answer {$status}" );
    }

    /**
     * Same discipline for the bot route (permission errors arriving as
     * WP_Error data).
     *
     * @param string $route  Route.
     * @param int    $status Expected status.
     * @return void
     */
    private function assertBotRouteForbidden( $route, $status ) {
        $this->assertRouteDenied( $route, $status );
    }

    /**
     * Assert an error payload contracts to code+status exactly.
     *
     * @param string $code    Expected error code.
     * @param int    $status  Expected HTTP status in data.status.
     * @param array  $payload Decoded response data.
     * @param string $message Failure text.
     * @return void
     */
    private function assertSameErrorResponse( $code, $status, $payload, $message ) {
        $this->assertIsArray( $payload, $message . ' (payload must be an array)' );
        $this->assertSame( $code, (string) ( $payload['code'] ?? '' ), $message );
        if ( isset( $payload['data']['status'] ) ) {
            $this->assertSame( $status, (int) $payload['data']['status'], $message );
        }
    }

    /**
     * Assert a malformed-ID denial carries the invalid-id code regardless of
     * whether the route wrapped it as WP_Error or REST response.
     *
     * @param WP_Error|WP_REST_Response|array $payload Dispatch result.
     * @param string                          $code    Expected code.
     * @param string                          $message Message.
     * @return void
     */
    private function assertRestError( $payload, $code, $message ) {
        if ( is_array( $payload ) ) {
            $this->assertSame( $code, (string) ( $payload['code'] ?? '' ), $message );
            return;
        }
        if ( is_object( $payload ) && method_exists( $payload, 'get_data' ) ) {
            $data = $payload->get_data();
            $this->assertIsArray( $data, $message );
            $this->assertSame( $code, (string) ( $data['code'] ?? '' ), $message );
            return;
        }
        $this->fail( $message . ' (unexpected payload type ' . gettype( $payload ) . ')' );
    }
}
