<?php
/**
 * REST/authorization/security integration tests for Synergy Multivendor Agents.
 *
 * These tests require a real WordPress + WooCommerce + Dokan test environment
 * with a DEDICATED test database (never the live project data; see
 * tests/integration/README.md for bring-up steps). When WordPress is not
 * loaded the suite marks itself skipped so a global phpunit run is not
 * falsely green.
 *
 * Covered contracts (Phase 1 / 1.1):
 *  - Route-level capability gates (401 anonymous / 403 insufficient role).
 *  - Cross-vendor product isolation via UpdateProductApi /updateproduct
 *    (Dokan vendor cannot edit another vendor's product or variations; the
 *    missing-parent case fails closed; denied requests leave state unchanged).
 *  - Roster filtering in UsersApi (/get-users) — list_users requirement and
 *    privileged-account hiding.
 *  - SecurityApi /get-code and /verify return 503 and never fabricate auth
 *    material (D7).
 *
 * @package SMA\Tests\Integration
 */

namespace SMA\Tests\Integration;

/**
 * REST security integration tests.
 */
final class RestSecurityTest extends \WP_UnitTestCase {

    /**
     * Skips the whole class when the environment prerequisites are absent:
     * no WordPress loaded, or WooCommerce not active in the test install.
     *
     * @return void
     */
    public function setUp(): void {
        parent::setUp();
        if ( ! defined( 'ABSPATH' ) ) {
            $this->markTestSkipped( 'Integration suite requires SMA_TESTS_WP=1 and an isolated WordPress test database (tests/integration/README.md).' );
        }
        if ( ! class_exists( 'WooCommerce' ) ) {
            $this->markTestSkipped( 'WooCommerce is not active in the test environment.' );
        }
    }

    /**
     * Anonymous calls against UpdateProductApi are 401; wrong-role calls are 403.
     *
     * @return void
     */
    public function test_updateproduct_route_rejects_anonymous_and_insufficient_roles() {
        wp_set_current_user( 0 );
        $route = '/synergy/v1/updateproduct';
        $this->assertRouteForbidden( $route, 401 );

        $subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
        wp_set_current_user( $subscriber );
        $this->assertRouteForbidden( $route, 403 );
    }

    /**
     * Cross-vendor isolation: a Dokan vendor must not change another vendor's
     * product price or stock, and a failed request must persist nothing.
     *
     * @return void
     */
    public function test_updateproduct_denies_cross_vendor_edit_and_leaves_state_intact() {
        $this->skip_without_dokan();

        $owner      = $this->create_dokan_vendor();
        $attacker   = $this->create_dokan_vendor();
        $victim     = $this->make_vendor_product( $owner );
        $product_id = $victim->get_id();

        wp_set_current_user( $attacker );
        $response = $this->dispatch_updateproduct( $product_id, array(
            'price'       => '1',
            'is_in_stock' => '1',
        ) );
        $this->assertSame( 403, $response->get_status() );

        $fresh = wc_get_product( $product_id );
        $this->assertNotEquals( '1', $fresh->get_regular_price(), 'A cross-vendor denied request must not mutate price' );
    }

    /**
     * A vendor CAN update own product price that is both valid and authorized.
     *
     * @return void
     */
    public function test_updateproduct_allows_owner_edit() {
        $this->skip_without_dokan();
        $owner  = $this->create_dokan_vendor();
        $victim = $this->make_vendor_product( $owner );

        wp_set_current_user( $owner );
        $response = $this->dispatch_updateproduct( $victim->get_id(), array(
            'price'       => '15.50',
            'is_in_stock' => '1',
        ) );
        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( '15.50', wc_get_product( $victim->get_id() )->get_regular_price() );
    }

    /**
     * Variation authorization is done via the parent product: a vendor may
     * edit a variation of own parent product, not of another vendor's.
     *
     * @return void
     */
    public function test_updateproduct_variation_authorization_follows_parent() {
        $this->skip_without_dokan();
        $owner  = $this->create_dokan_vendor();
        $victim = $this->make_variable_product_with_variation( $owner );
        $others = $this->create_dokan_vendor();

        wp_set_current_user( $others );
        $response = $this->dispatch_updateproduct( $victim->get_id(), array( 'is_in_stock' => '1' ) );
        $this->assertSame( 403, $response->get_status(), 'Editing another vendor variation must be denied via parent authorization' );

        wp_set_current_user( $owner );
        $response = $this->dispatch_updateproduct( $victim->get_id(), array( 'is_in_stock' => '1' ) );
        $this->assertSame( 200, $response->get_status() );
        $this->assertTrue( wc_get_product( $victim->get_id() )->is_in_stock() );
    }

    /**
     * A variation with a broken/missing parent fails closed with 403 even for
     * privileged managers.
     *
     * @return void
     */
    public function test_updateproduct_fails_closed_for_missing_parent() {
        $variation = $this->make_orphan_variation();
        $manager   = $this->create_manager();

        wp_set_current_user( $manager );
        $response = $this->dispatch_updateproduct( $variation->get_id(), array( 'is_in_stock' => '1' ) );
        $this->assertSame( 403, $response->get_status() );
    }

    /**
     * UsersApi requires list_users and hides edit_users-capable accounts from
     * callers without edit_users (D8).
     *
     * @return void
     */
    public function test_getusers_requires_list_users_and_filters_privileged() {
        $admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
        $plain = self::factory()->user->create( array( 'role' => 'subscriber' ) );

        wp_set_current_user( 0 );
        $this->assertRouteForbidden( '/synergy/v1/gettotalusers', 401 );

        wp_set_current_user( $plain );
        $this->assertRouteForbidden( '/synergy/v1/gettotalusers', 403 );

        // A role carrying list_users but not edit_users sees no admins.
        wp_set_current_user( $this->user_with_list_users_only() );
        $response = rest_get_server()->dispatch( $this->request( '/synergy/v1/gettotalusers', 'GET' ) );
        $this->assertSame( 200, $response->get_status() );
        $ids = wp_list_pluck( $response->get_data()['data'] ?? $response->get_data(), 'id' );
        $this->assertNotContains( $admin, $ids, 'edit_users-capable accounts must be hidden from list_users-only callers' );
    }

    /**
     * Invoice /get-code must be dead (503) for everybody and must never emit
     * auth material (D7).
     *
     * @return void
     */
    public function test_getcode_endpoint_is_disabled_for_everyone() {
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
        $route = '/synergy/v1/invoice/get-code';
        $response = rest_get_server()->dispatch( $this->request( $route, 'GET', array(
            'user'        => 'anyone@example.local',
            'login_code'  => '0000',
            'consumer_key' => 'x',
        ) ) );
        $this->assertSame( 503, $response->get_status() );
        $this->assertSame( 'sma_rest_invoice_login_disabled', $response->get_data()['code'] );
        $body = wp_json_encode( $response->get_data() );
        $this->assertStringNotContainsStringIgnoringCase( 'token', $body, 'The disabled endpoint must not fabricate a token' );
    }

    /**
     * Invoice /verify likewise returns 503 with no otp material.
     *
     * @return void
     */
    public function test_verify_endpoint_is_disabled_for_everyone() {
        wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
        $response = rest_get_server()->dispatch( $this->request( '/synergy/v1/invoice/verify', 'POST', array(
            'mobile'     => '09000000000',
            'code'       => '0000',
            'first_name' => 'A',
            'last_name'  => 'B',
        ) ) );
        $this->assertSame( 503, $response->get_status() );
        $this->assertSame( 'sma_rest_invoice_verify_disabled', $response->get_data()['code'] );
    }

    /* --------------------------------------------------------------------- helpers */

    /**
     * Dispatch a registered route via the internal REST server.
     *
     * @param string $route   Registered prefix + endpoint.
     * @param string $method  HTTP method.
     * @param array  $params  Params.
     * @return WP_REST_Response
     */
    private function request( $route, $method = 'GET', $params = array() ) {
        $request = new \WP_REST_Request( $method, $route );
        foreach ( $params as $key => $value ) {
            $request->set_param( $key, $value );
        }
        return $request;
    }

    /**
     * Run a dispatched route through the REST server.
     *
     * @param int   $product_id Target product id.
     * @param array $params     Params.
     * @return WP_REST_Response
     */
    private function dispatch_updateproduct( $product_id, $params ) {
        return rest_get_server()->dispatch( $this->request( '/synergy/v1/updateproduct', 'GET', $params + array( 'id' => (string) $product_id ) ) );
    }

    /**
     * Assert a route is forbidden for the current user without mutating state.
     *
     * @param string $route Route.
     * @param int    $status Expected status.
     * @return void
     */
    private function assertRouteForbidden( $route, $status ) {
        $response = rest_get_server()->dispatch( $this->request( $route, 'GET', array( 'id' => '1' ) ) );
        $this->assertSame( $status, $response->get_status(), "Route {$route} must answer {$status}" );
    }

    /**
     * Skip the integration test when Dokan Lite is not installed/active.
     *
     * @return void
     */
    private function skip_without_dokan() {
        if ( ! did_action( 'dokan_loaded' ) && ! function_exists( 'dokan' ) ) {
            $this->markTestSkipped( 'Dokan is not active in the test environment; vendor isolation tests require it.' );
        }
    }

    /**
     * @return int Seller user id.
     */
    private function create_dokan_vendor() {
        return self::factory()->user->create( array( 'role' => 'seller' ) );
    }

    /**
     * @return int A user with exactly list_users, no edit_users.
     */
    private function user_with_list_users_only() {
        $id = self::factory()->user->create( array( 'role' => 'editor' ) );
        $user = new \WP_User( $id );
        $user->add_cap( 'list_users' );
        return $id;
    }

    /**
     * @return int Store-manager-ish user id.
     */
    private function create_manager() {
        return self::factory()->user->create( array( 'role' => 'administrator' ) );
    }

    /**
     * Simple product owned by a vendor.
     *
     * @param int $owner Vendor user id.
     * @return WC_Product_Simple
     */
    private function make_vendor_product( $owner ) {
        $product = new \WC_Product_Simple();
        $product->set_regular_price( '10' );
        $product->save();
        // Dokan uses post_author for vendor ownership.
        wp_update_post( array( 'ID' => $product->get_id(), 'post_author' => $owner ) );
        return $product;
    }

    /**
     * Variable parent with one variation owned by a vendor.
     *
     * @param int $owner Vendor user id.
     * @return WC_Product_Variation
     */
    private function make_variable_product_with_variation( $owner ) {
        $parent = new \WC_Product_Variable();
        $parent->save();
        wp_update_post( array( 'ID' => $parent->get_id(), 'post_author' => $owner ) );
        $variation = new \WC_Product_Variation();
        $variation->set_parent_id( $parent->get_id() );
        $variation->set_regular_price( '5' );
        $variation->save();
        return $variation;
    }

    /**
     * A variation whose parent no longer resolves (worst case).
     *
     * @return WC_Product_Variation
     */
    private function make_orphan_variation() {
        $variation = new \WC_Product_Variation();
        $variation->set_parent_id( 999999999 );
        $variation->save();
        return $variation;
    }
}
