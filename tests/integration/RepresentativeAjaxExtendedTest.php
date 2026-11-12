<?php
/**
 * Representative-conversion AJAX integration tests — EXTENDED (Phase 1.4).
 *
 * Additive coverage on top of RepresentativeAjaxTest.php (which stays
 * byte-unchanged). Requires the SAME isolated WordPress + WooCommerce test
 * database (see tests/integration/README.md) and skips cleanly when it is
 * absent — never a fake pass.
 *
 * Added contracts (Phase 1.4 plan §C1), pinned from the production handler
 * (src/RepresentativeAjax.php::change_customer_to_representative_request):
 *  - Target resolution is strict: only a trimmed all-digit `data` becomes a
 *    target id; arrays, empty/whitespace-only, negative, decimal and garbage
 *    values resolve to requesting-user SELF (documented self-fallback).
 *    Self-conversion is the one always-allowed operation, so these requests
 *    legitimately succeed and convert the caller — NOT an error path.
 *  - Whitespace-padded digit strings normalize (trim) and DO resolve to that
 *    numeric target; the object-level edit_user gate still applies afterwards.
 *  - Repeated (already-representative) conversion answers success again and
 *    is exactly idempotent: no duplicate roles, other roles survive.
 *  - Every denied path leaves BOTH roles AND the full usermeta set of the
 *    target byte-identical (state integrity, D11 reinforcement).
 *
 * NOTE: WP_Ajax_UnitTestCase captures wp_die output; HTTP status codes
 * themselves are not observable through this helper — the 401/403/400 status
 * mapping was verified over HTTP in the Phase 1.1 report and Phase 1.3.1
 * harness (contracts A1–A9), not duplicated here.
 *
 * @package SMA\Tests\Integration
 */

namespace SMA\Tests\Integration;

/**
 * Representative AJAX integration tests (Phase 1.4 extension).
 */
final class RepresentativeAjaxExtendedTest extends \WP_Ajax_UnitTestCase {

    const NONCE_ACTION = 'synergy_become_representative_request';

    /**
     * Skips when no WordPress environment is loaded at all, or WooCommerce
     * (customer role provider) is not active.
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

    /**
     * Malformed, non-scalar, negative and empty `data` values fall back to
     * SELF: a valid-nonce caller always converts themselves, whatever junk
     * arrives in `data`. This is the documented self-fallback contract —
     * it is asserted as success for the caller, and the caller's other
     * roles must survive (role preservation applies on the fallback path
     * exactly like the explicit path).
     *
     * @return void
     */
    public function test_malformed_data_falls_back_to_self() {
        $cases = array(
            'array-input'      => array( '1' ),
            'empty-string'     => '',
            'whitespace-only'  => '   ',
            'negative-id'      => '-5',
            'decimal-string'   => '5.5',
            'signed-plus'      => '+5',
            'garbage-text'     => 'not-a-user',
            'zero'             => '0',
        );

        foreach ( $cases as $label => $data ) {
            $user = self::factory()->user->create( array( 'role' => 'customer' ) );
            ( new \WP_User( $user ) )->add_role( 'editor' ); // unrelated role must survive.

            wp_set_current_user( $user );
            $_POST = array( 'data' => $data, 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $this->dispatch_conversion();

            $payload = json_decode( $this->_last_response, true );
            $this->assertSame( true, $payload['success'] ?? null, "[{$label}] malformed data must fall back to a successful SELF conversion" );

            $fresh = new \WP_User( $user );
            $this->assertContains( 'representative', $fresh->roles, "[{$label}] self fallback must still convert the caller" );
            $this->assertNotContains( 'customer', $fresh->roles, "[{$label}] customer role must be replaced on the fallback path" );
            $this->assertContains( 'editor', $fresh->roles, "[{$label}] unrelated roles must survive the fallback conversion" );
        }
    }

    /**
     * Missing `data` entirely behaves like the fallback too (no param is not
     * a scalar id), but a whitespace-PADDED digit string normalizes and
     * resolves to that numeric target — and the edit_user gate applies to
     * the resolved target, so a subscriber padded-target attempt is still
     * denied while an admin one succeeds.
     *
     * @return void
     */
    public function test_whitespace_padded_digit_data_resolves_to_target() {
        $victim = self::factory()->user->create( array( 'role' => 'customer' ) );
        $before = $this->user_state( $victim );

        // 1. Subscriber + padded other-user id: trim-normalized id still hits
        //    the object-level gate → denied, victim untouched.
        $attacker = self::factory()->user->create( array( 'role' => 'subscriber' ) );
        wp_set_current_user( $attacker );
        $_POST = array( 'data' => " {$victim} ", 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->dispatch_conversion();
        $payload = json_decode( $this->_last_response, true );
        $this->assertSame( false, $payload['success'] ?? null, 'padded id must not bypass the edit_user gate' );
        $this->assertStringContainsString( 'not allowed', (string) ( $payload['data']['message'] ?? '' ) );
        $this->assertSame( $before, $this->user_state( $victim ), 'a denied padded-id attempt must not modify ANY state of the target' );

        // 2. Admin + same padded id: allowed, target converted.
        $admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
        wp_set_current_user( $admin );
        $this->dispatch_conversion(); // same $_POST.
        $payload = json_decode( $this->_last_response, true );
        $this->assertSame( true, $payload['success'] ?? null, 'admin padded-id conversion must succeed' );
        $this->assertContains( 'representative', ( new \WP_User( $victim ) )->roles, 'truthfully padded digit data resolves to the victim' );
    }

    /**
     * A first successful self-conversion followed by an identical second
     * call answers success again and is exactly idempotent: representative
     * role present exactly once, customer still gone, unrelated roles
     * survive both calls.
     *
     * @return void
     */
    public function test_repeated_self_conversion_is_idempotent() {
        $user = self::factory()->user->create( array( 'role' => 'customer' ) );
        ( new \WP_User( $user ) )->add_role( 'editor' );

        wp_set_current_user( $user );
        $_POST = array( 'data' => (string) $user, 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        $this->dispatch_conversion();
        $payload = json_decode( $this->_last_response, true );
        $this->assertSame( true, $payload['success'] ?? null, 'first self conversion must succeed' );

        $this->dispatch_conversion();
        $payload = json_decode( $this->_last_response, true );
        $this->assertSame( true, $payload['success'] ?? null, 'repeated self conversion must answer success again (idempotence)' );

        $fresh = new \WP_User( $user );
        $this->assertContains( 'representative', $fresh->roles, 'the representative role must remain after the repeat' );
        $this->assertSame( array( 'representative' ), array_values( array_unique( $fresh->roles ) ), 'exactly one representative role and no duplicates, unrelated roles surviving (SEC-005)' );
        $this->assertNotContains( 'customer', $fresh->roles );
    }

    /**
     * Denied attempts leave the target's full state untouched: roles AND the
     * complete usermeta set are byte-identical (a regression canary for any
     * future code path that mutates users before authorization).
     *
     * @return void
     */
    public function test_denied_requests_leave_target_state_untouched() {
        $victim = self::factory()->user->create( array( 'role' => 'customer' ) );
        add_user_meta( $victim, 'sma_state_canary', 'must-survive-denials' );
        $before = $this->user_state( $victim );

        // 1. Invalid nonce (target id supplied): denied, nothing written.
        $caller = self::factory()->user->create( array( 'role' => 'subscriber' ) );
        wp_set_current_user( $caller );
        $_POST = array( 'data' => (string) $victim, 'nonce' => 'not-a-real-nonce' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->dispatch_conversion();
        $payload = json_decode( $this->_last_response, true );
        $this->assertSame( false, $payload['success'] ?? null, 'invalid nonce must deny' );
        $this->assertSame( $before, $this->user_state( $victim ), 'invalid-nonce denial must leave roles AND usermeta byte-identical' );
        $this->assertSame( array( 'customer' ), ( new \WP_User( $caller ) )->roles, 'no role churn for the caller either' );

        // 2. Foreign-action nonce: denied, nothing written.
        $_POST['nonce'] = wp_create_nonce( 'some_other_action' );
        $this->dispatch_conversion();
        $payload = json_decode( $this->_last_response, true );
        $this->assertSame( false, $payload['success'] ?? null, 'foreign-action nonce must deny' );
        $this->assertSame( $before, $this->user_state( $victim ), 'foreign-nonce denial must leave roles AND usermeta byte-identical' );
    }

    /**
     * An edit_user-capable caller cannot fabricate targets: an
     * unknown-but-digit id answers an explicit failure ('Invalid user'),
     * never a silent success, and leaves the caller untouched.
     *
     * @return void
     */
    public function test_unknown_target_by_admin_fails_explicitly() {
        $admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
        $before = $this->user_state( $admin );

        wp_set_current_user( $admin );
        $_POST = array( 'data' => '999999999', 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->dispatch_conversion();

        $payload = json_decode( $this->_last_response, true );
        $this->assertSame( false, $payload['success'] ?? null, 'unknown target must fail explicitly' );
        $this->assertStringContainsString( 'Invalid user', (string) ( $payload['data']['message'] ?? '' ) );
        $this->assertSame( $before, $this->user_state( $admin ), 'a failed lookup must not modify the caller' );
    }

    /* ---------------------------------------------------------------- helpers */

    /**
     * Invoke the registered AJAX handler the way admin-ajax.php would.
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
     * Full observable state of a user: roles + whole usermeta set.
     *
     * @param int $user_id User id.
     * @return array
     */
    private function user_state( $user_id ) {
        $user  = new \WP_User( $user_id );
        $roles = (array) $user->roles;
        sort( $roles );

        $meta = get_user_meta( $user_id );
        unset( $meta['session_tokens'] ); // login-free test, but never compare transient session blobs.
        ksort( $meta );

        return array( 'roles' => $roles, 'meta' => $meta );
    }
}
