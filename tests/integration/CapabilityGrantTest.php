<?php
/**
 * SEC-018 remediation — capability-support integration tests (Phase 1.5).
 *
 * Requires a real WordPress + WooCommerce test database (see
 * tests/integration/README.md) and skips cleanly when it is absent —
 * never a fake pass. Written BEFORE the production change in the strict
 * test-first cycle of Phase 1.5; the executable red/green evidence for
 * this remediation lives in the static harness
 * (tests/security-phase1-static.php, SEC-018 assertions), which cannot
 * run WordPress capability resolution itself.
 *
 * Regression contract asserted here once a dedicated environment exists:
 *  1. A user whose role holds ONLY manage_options must NOT satisfy
 *     current_user_can( 'manage_woocommerce' ) — the Phase 1.1 global
 *     user_has_cap grant (src/functions.php set_user_cap, removed in
 *     Phase 1.5) must stay gone.
 *  2. A user with an explicitly granted manage_woocommerce (role cap,
 *     e.g. as WooCommerce assigns it) RETAINS it — removing the implicit
 *     grant did not strip legitimate holders.
 *  3. No callback registered on the global user_has_cap filter belongs
 *     to this plugin ('set_user_cap' or any SMA-provided callback).
 *
 * @package SMA\Tests\Integration
 */

namespace SMA\Tests\Integration;

/**
 * SEC-018 capability behavior tests.
 */
final class CapabilityGrantTest extends \WP_UnitTestCase {

    /** @var string Temporary probe role name (deleted in tearDown). */
    private $probe_role = 'sma_cap_probe';

    /**
     * Gates + probe-role cleanup.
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
     * @return void
     */
    public function tearDown(): void {
        if ( null !== $this->probe_role && get_role( $this->probe_role ) ) {
            remove_role( $this->probe_role );
        }
        parent::tearDown();
    }

    /**
     * manage_options ALONE must never imply manage_woocommerce (SEC-018).
     * Behavioral red for the pre-fix grant; green after the fix.
     *
     * @return void
     */
    public function test_manage_options_alone_does_not_grant_manage_woocommerce() {
        add_role(
            $this->probe_role,
            'SMA Capability Probe (options only)',
            array(
                'read'           => true,
                'manage_options' => true,
            )
        );
        $user = self::factory()->user->create( array( 'role' => $this->probe_role ) );
        wp_set_current_user( $user );

        $this->assertTrue( user_can( $user, 'manage_options' ), 'probe fixture sanity: the role really holds manage_options' );
        $this->assertFalse(
            user_can( $user, 'manage_woocommerce' ),
            'SEC-018: manage_options must not imply manage_woocommerce (the removed global user_has_cap grant must stay gone)'
        );
    }

    /**
     * Legitimately granted manage_woocommerce (real role cap, like a shop
     * manager) survives — the remediation must be a removal of an implicit
     * grant, not a stripping of explicit ones.
     *
     * @return void
     */
    public function test_explicit_manage_woocommerce_holder_is_untouched() {
        add_role(
            $this->probe_role,
            'SMA Capability Probe (explicit Woo cap)',
            array(
                'read'               => true,
                'manage_options'     => true,
                'manage_woocommerce' => true,
            )
        );
        $user = self::factory()->user->create( array( 'role' => $this->probe_role ) );
        wp_set_current_user( $user );

        $this->assertTrue( user_can( $user, 'manage_woocommerce' ), 'an explicit manage_woocommerce holder keeps the capability' );
        $this->assertTrue( user_can( $user, 'manage_options' ), 'sanity: probe also holds manage_options' );
    }

    /**
     * No callback of this plugin stays registered on the global
     * user_has_cap filter (the removed 'set_user_cap' and any future
     * SMA-provided user_has_cap callback).
     *
     * @return void
     */
    public function test_plugin_registers_no_user_has_cap_callback() {
        $callbacks = array();
        if ( isset( $GLOBALS['wp_filter']['user_has_cap'] ) ) {
            foreach ( $GLOBALS['wp_filter']['user_has_cap']->callbacks as $priority_group ) {
                foreach ( $priority_group as $id => $hook ) {
                    $callbacks[] = $id;
                }
            }
        }
        foreach ( $callbacks as $id ) {
            $this->assertDoesNotMatchRegularExpression(
                '/set_user_cap|SMA\\\\|synergy/i',
                (string) $id,
                "unexpected plugin-registered user_has_cap callback: {$id}"
            );
        }
        $this->assertIsArray( $callbacks, 'user_has_cap filter readable for the audit' );
    }
}
