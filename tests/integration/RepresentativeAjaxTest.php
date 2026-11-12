<?php
/**
 * Representative-conversion AJAX integration tests (Phase 1.1, D5 + D11).
 *
 * Requires a real WordPress + WooCommerce environment with a DEDICATED test
 * database (see tests/integration/README.md). Skips when WordPress is absent.
 *
 * Contract asserted (representative conversion):
 *  - Unauthenticated calls → JSON error (implementation answers 401 over
 *    HTTP; see Phase 1.1 report for the header plumbing evidence).
 *  - Missing / invalid / foreign-action nonce → JSON error, and a failed
 *    call must never change any user's roles.
 *  - Self-service conversion changes only the caller: the plain 'customer'
 *    role becomes 'representative'; unrelated roles survive (SEC-005).
 *  - A logged-in user without edit_users targeting another id is denied,
 *    target untouched (D11; handler checks current_user_can('edit_user', $id)).
 *  - An edit_users holder converting others succeeds; unknown target yields
 *    an error, never silent success.
 *
 * NOTE: WP_Ajax_UnitTestCase captures wp_die output; HTTP status codes
 * themselves are not observable through this helper — status verification
 * for all four deny paths belongs to the staging plan documented in the
 * Phase 1.1/1.2 reports.
 *
 * @package SMA\Tests\Integration
 */

namespace SMA\Tests\Integration;

/**
 * Representative AJAX integration tests.
 */
final class RepresentativeAjaxTest extends \WP_Ajax_UnitTestCase {

    /**
     * Skips when no WordPress environment is loaded at all.
     *
     * @return void
     */
    public function setUp(): void {
        parent::setUp();
        if ( ! defined( 'ABSPATH' ) ) {
            $this->markTestSkipped( 'Integration suite requires SMA_TESTS_WP=1 and an isolated WordPress test database (tests/integration/README.md).' );
        }
    }

    /**
     * Missing nonce is denied and mutates nothing.
     *
     * @return void
     */
    public function test_missing_nonce_denies_and_converts_nobody() {
        $user = self::factory()->user->create( array( 'role' => 'customer' ) );
        wp_set_current_user( $user );
        $_POST = array( 'data' => (string) $user ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->dispatch_conversion();
        $this->assertFailure( 'Security check' );
        $this->assertNotRepresentative( $user, 'a nonce-less request must never convert anybody' );
    }

    /**
     * Invalid nonce is denied.
     *
     * @return void
     */
    public function test_invalid_nonce_denies() {
        $user = self::factory()->user->create( array( 'role' => 'customer' ) );
        wp_set_current_user( $user );
        $_POST = array( // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'data'  => (string) $user,
            'nonce' => 'not-a-real-nonce',
        );
        $this->dispatch_conversion();
        $this->assertFailure( 'Security check' );
        $this->assertNotRepresentative( $user );
    }

    /**
     * A nonce minted for a different action is not accepted.
     *
     * @return void
     */
    public function test_foreign_action_nonce_denies() {
        $user = self::factory()->user->create( array( 'role' => 'customer' ) );
        wp_set_current_user( $user );
        $_POST = array( // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'data'  => (string) $user,
            'nonce' => wp_create_nonce( 'some_other_action' ),
        );
        $this->dispatch_conversion();
        $this->assertFailure( 'Security check' );
        $this->assertNotRepresentative( $user );
    }

    /**
     * logged-out callers are denied before any nonce handling.
     *
     * @return void
     */
    public function test_logged_out_is_denied() {
        wp_set_current_user( 0 );
        $_POST = array( // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'data'  => '1',
            'nonce' => wp_create_nonce( 'synergy_become_representative_request' ),
        );
        $this->dispatch_conversion();
        $this->assertFailure( 'logged in' );
    }

    /**
     * Self-service: valid nonce + own id converts with role preservation
     * (customer → representative, everything else survives).
     *
     * @return void
     */
    public function test_valid_self_conversion_preserves_other_roles() {
        $user = self::factory()->user->create( array( 'role' => 'customer' ) );
        ( new \WP_User( $user ) )->add_role( 'editor' ); // unrelated role.

        wp_set_current_user( $user );
        $_POST = array( // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'data'  => (string) $user,
            'nonce' => wp_create_nonce( 'synergy_become_representative_request' ),
        );
        $this->dispatch_conversion();
        $this->assertSuccess();
        $fresh = new \WP_User( $user );
        $this->assertContains( 'representative', $fresh->roles );
        $this->assertContains( 'editor', $fresh->roles, 'unrelated roles must survive conversion (SEC-005)' );
        $this->assertNotContains( 'customer', $fresh->roles );
    }

    /**
     * Non-privileged user targeting another account is denied and the target
     * is left exactly as it was (D11).
     *
     * @return void
     */
    public function test_non_privileged_cannot_convert_others() {
        $attacker = self::factory()->user->create( array( 'role' => 'subscriber' ) );
        $victim   = self::factory()->user->create( array( 'role' => 'customer' ) );

        wp_set_current_user( $attacker );
        $_POST = array( // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'data'  => (string) $victim,
            'nonce' => wp_create_nonce( 'synergy_become_representative_request' ),
        );
        $this->dispatch_conversion();
        $this->assertFailure( 'not allowed' );
        $this->assertNotRepresentative( $victim, 'unauthorized cross-account conversion must never take place' );
        $fresh = new \WP_User( $victim );
        $this->assertContains( 'customer', $fresh->roles, 'the target must be exactly as it was' );
    }

    /**
     * edit_users holder may convert others; unknown target errors instead of
     * succeeding silently.
     *
     * @return void
     */
    public function test_edit_users_holder_conversion_paths() {
        $admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
        $victim = self::factory()->user->create( array( 'role' => 'customer' ) );

        wp_set_current_user( $admin );
        $_POST = array( // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            'data'  => (string) $victim,
            'nonce' => wp_create_nonce( 'synergy_become_representative_request' ),
        );
        $this->dispatch_conversion();
        $this->assertSuccess();
        $this->assertContains( 'representative', ( new \WP_User( $victim ) )->roles );

        // Unknown target: admin passes the edit_user map, handler must
        // answer with an error, not a fabricated success.
        $_POST['data'] = '999999999';
        $this->dispatch_conversion();
        $this->assertFailure( 'Invalid user' );
    }

    /* ---------------------------------------------------------------- helpers */

    /**
     * Invoke the registered AJAX handler the way admin-ajax.php would.
     * Every wp_send_json_* path dies; the response body is captured by the
     * WP test case.
     *
     * @return void
     */
    private function dispatch_conversion() {
        try {
            $this->_handleAjax( 'change_customer_to_representative_request' );
            $this->fail( 'Expected wp_die to end the handler (every branch calls wp_send_json_*).' );
        } catch ( \WPAjaxDieContinueException $e ) {
            // Expected: handler terminated through wp_die.
        }
    }

    /**
     * Assert the captured payload is a success JSON carrying the html part.
     *
     * @return void
     */
    private function assertSuccess() {
        $payload = json_decode( $this->_last_response, true );
        $this->assertIsArray( $payload );
        $this->assertSame( true, $payload['success'], 'client contract: success===true' );
        $this->assertArrayHasKey( 'html', $payload['data'], 'client contract: html payload present' );
    }

    /**
     * Assert the captured payload is an error JSON mentioning $needle.
     *
     * @param string $needle Message fragment expected in the error.
     * @return void
     */
    private function assertFailure( $needle ) {
        $payload = json_decode( $this->_last_response, true );
        $this->assertIsArray( $payload );
        $this->assertSame( false, $payload['success'] );
        $this->assertStringContainsString( $needle, (string) $payload['data']['message'] );
    }

    /**
     * @param int    $user_id User id.
     * @param string $message Optional failure text.
     * @return void
     */
    private function assertNotRepresentative( $user_id, $message = '' ) {
        $this->assertNotContains( 'representative', ( new \WP_User( $user_id ) )->roles, $message );
    }
}
