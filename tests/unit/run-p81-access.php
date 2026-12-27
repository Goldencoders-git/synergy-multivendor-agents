<?php
/**
 * Framework-free runner for the Phase 8.1 Access & Identity foundation suite.
 *
 * Mirrors the project's CLI test convention (tests/unit/run.php,
 * tests/unit/run-core-identity.php): single PHP file, no database, no live
 * WordPress, no network. Exercises the REAL Phase 8.1 production classes:
 *   - SMA\Core\Access\AccessManager resolver-registry extension
 *     (registration discipline; built-in withdraw_record contract
 *     byte-identical; unknown types still denied),
 *   - SMA\Core\Access\ClientOrderOwnershipResolver (P8-D2),
 *   - SMA\Core\Access\VendorProductOwnershipResolver,
 *   - the REAL SMA\Plugin boot: portal resolver wiring + the P8-D1
 *     Dokan-optional guards (Dokan-absent must not fatal; the
 *     Dokan-present path must still render),
 *   - CV-8.1 Objective A: wiring-failure observability (exception logged
 *     through the existing Core logger, logging itself caged, success
 *     silent, boot never aborted),
 *   - CV-8.1 Objective B: Dokan partial-availability + unexpected-data
 *     safety (every invoked Dokan function individually guarded).
 *
 * Uses support/identity-case-stubs.php (+ kernel-boot-stubs for class
 * loading), the same recorded WP surface as the P4.2 identity suite.
 *
 * IMPORTANT: support/identity-case-stubs.php must load BEFORE
 * support/kernel-boot-stubs.php (function_exists guards: first wins).
 *
 * Usage:
 *   php tests/unit/run-p81-access.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\AccessManager;
use SMA\Core\Access\ClientOrderOwnershipResolver;
use SMA\Core\Access\VendorProductOwnershipResolver;
use SMA\Core\Identity\CurrentUser;
use SMA\Core\Identity\IdentityInterface;
use WP_Error;

const SMA_P81_EXIT_OK      = 0;
const SMA_P81_EXIT_FAILURE = 1;
const SMA_P81_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_P81_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* Class loading: Composer autoload preferred, direct requires as fallback. */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
    require_once $plugin_root . '/vendor/autoload.php';
} else {
    require_once $plugin_root . '/src/Core/Identity/IdentityInterface.php';
    require_once $plugin_root . '/src/Core/Identity/AuthenticationResult.php';
    require_once $plugin_root . '/src/Core/Identity/CurrentUser.php';
    require_once $plugin_root . '/src/Core/Access/AccessDecision.php';
    require_once $plugin_root . '/src/Core/Access/OwnershipResolverInterface.php';
    require_once $plugin_root . '/src/Core/Access/ClientOrderOwnershipResolver.php';
    require_once $plugin_root . '/src/Core/Access/VendorProductOwnershipResolver.php';
    require_once $plugin_root . '/src/Core/Access/CapabilityCheckerInterface.php';
    require_once $plugin_root . '/src/Core/Access/PermissionCheckerInterface.php';
    require_once $plugin_root . '/src/Core/Access/ResourceAccessInterface.php';
    require_once $plugin_root . '/src/Core/Access/AccessManager.php';
}

/* Identity simulation surface FIRST, then the P8.1 surface, then the WP
 * class-loading surface (function_exists guards: first wins). */
require_once __DIR__ . '/support/identity-case-stubs.php';
require_once __DIR__ . '/support/p81-case-stubs.php';
require_once __DIR__ . '/support/kernel-boot-stubs.php';

/* ==========================================================================
 * Fake identity (same contract as the P4.2 suite): an identity that does
 * NOT come from WordPress resolution.
 * ======================================================================== */

class P81FakeIdentity implements IdentityInterface {

    private $id;
    private $caps;

    public function __construct( $id, array $caps = [] ) {
        $this->id   = (int) $id;
        $this->caps = $caps;
    }

    public function id() {
        return $this->id;
    }

    public function isLoggedIn() {
        return $this->id > 0;
    }

    public function user() {
        return null;
    }

    public function can( $capability ) {
        return ! empty( $this->caps[ $capability ] );
    }
}

class P81AccessTests {

    /** @var \SMA\Plugin|null Cached REAL plugin (constructor defines
     *                        constants — never re-constructed). */
    private static $plugin = null;

    private function realPlugin() {
        if ( self::$plugin === null ) {
            $GLOBALS['sma_boot_options'] = [];
            $GLOBALS['sma_boot_hooks']   = [];
            $GLOBALS['sma_boot_role_map']    = [
                'administrator' => [
                    'name'         => 'Administrator',
                    'capabilities' => [ 'manage_options' => true ],
                ],
            ];
            $GLOBALS['sma_boot_role_events'] = [];

            self::$plugin = new \SMA\Plugin();
        }

        return self::$plugin;
    }

    private function manager( $caps = [], $userId = 1 ) {
        sma_id_reset_world();
        if ( $userId > 0 ) {
            sma_id_set_user( $userId, $caps );
        }

        return new AccessManager( new CurrentUser() );
    }

    private function wiredManager( $caps = [], $userId = 1 ) {
        $manager = $this->manager( $caps, $userId );
        $manager->registerResourceOwnershipResolver(
            AccessManager::RES_CLIENT_ORDER,
            new ClientOrderOwnershipResolver()
        );
        $manager->registerResourceOwnershipResolver(
            AccessManager::RES_VENDOR_PRODUCT,
            new VendorProductOwnershipResolver()
        );

        return $manager;
    }

    // ---- 1. Resolver registration discipline (fail-closed) ------------------

    public function testResolverRegistrationContract() {
        $manager = new AccessManager();

        if ( ! $manager->registerResourceOwnershipResolver( AccessManager::RES_CLIENT_ORDER, new ClientOrderOwnershipResolver() ) ) {
            throw new \Exception( 'a valid contract-backed resolver must register' );
        }
        if ( $manager->registerResourceOwnershipResolver( AccessManager::RES_CLIENT_ORDER, new ClientOrderOwnershipResolver() ) ) {
            throw new \Exception( 'duplicate registration must be REFUSED (ownership contracts are never silently replaced)' );
        }
        if ( $manager->registerResourceOwnershipResolver( AccessManager::RES_WITHDRAW_RECORD, new ClientOrderOwnershipResolver() ) ) {
            throw new \Exception( 'the built-in Phase 1 withdraw_record contract must NEVER be overridable' );
        }
        if ( $manager->registerResourceOwnershipResolver( '', new ClientOrderOwnershipResolver() ) ) {
            throw new \Exception( 'blank resource type must be refused' );
        }
        foreach ( [ false, 123, [], null ] as $shape ) {
            if ( $manager->registerResourceOwnershipResolver( $shape, new ClientOrderOwnershipResolver() ) ) {
                throw new \Exception( 'non-string resource type must be refused: ' . json_encode( $shape ) );
            }
        }
        $mismatch = new VendorProductOwnershipResolver();
        if ( $manager->registerResourceOwnershipResolver( AccessManager::RES_CLIENT_ORDER, $mismatch ) ) {
            throw new \Exception( 'a resolver whose resourceType() disagrees with the registered key must be refused' );
        }
    }

    // ---- 2. Unregistered types stay denied (P4.2 contract preserved) --------

    public function testUnregisteredTypeStillDenied() {
        $manager = $this->manager( [ 'manage_options' => true ] );

        $decision = $manager->requireResourceOwnership( 'future_gizmo_record', 1 );
        if ( $decision->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'an unknown resource type must stay DENIED (never invented), got ' . $decision->status() );
        }

        // Even AFTER other types were registered on this instance.
        $wired = $this->wiredManager( [ 'manage_options' => true ] );
        $other = $wired->requireResourceOwnership( 'future_gizmo_record', 1 );
        if ( $other->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'registering some types must not open unregistered ones, got ' . $other->status() );
        }

        // A FRESH manager (e.g. a boot that never wired the resolvers)
        // denies the portal types too — the foundation is fail-closed by
        // default, never ambient.
        $fresh = $this->manager( [ 'manage_options' => true ] );
        $freshDecision = $fresh->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 5 );
        if ( $freshDecision->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'a manager without registered resolvers must deny client_order, got ' . $freshDecision->status() );
        }
    }

    // ---- 3. Order store UNAVAILABLE before WooCommerce is reachable ---------
    // (runs BEFORE sma81_enable_order_store() — the file defines no
    // wc_get_order until then.)

    public function testClientOrderStoreUnavailableFailsClosed() {
        if ( function_exists( 'wc_get_order' ) ) {
            throw new \Exception( 'test pre-condition broken: wc_get_order must not exist yet' );
        }
        $manager = $this->wiredManager( [ 'read' => true ] );

        $decision = $manager->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 91 );
        if ( $decision->status() !== AccessDecision::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'without the authoritative order API the decision must be UNAVAILABLE (no shortcut), got ' . $decision->status() );
        }
        if ( $decision->isAllowed() ) {
            throw new \Exception( 'UNAVAILABLE must never be permissive' );
        }
    }

    // ---- 4-7. client_order ownership (P8-D2) ---------------------------------

    public function testClientOrderOwnershipAllowedForOwnBuyer() {
        sma81_enable_order_store();
        $GLOBALS['sma81_orders'] = [ 91 => 12 ];
        $manager                 = $this->wiredManager( [ 'read' => true ], 12 );

        $decision = $manager->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 91 );
        if ( ! $decision->isAllowed() ) {
            throw new \Exception( 'the buying customer owns the order, got ' . $decision->status() . ' / ' . $decision->reason() );
        }
    }

    public function testClientOrderOwnershipDeniedForOtherCustomer() {
        $GLOBALS['sma81_orders'] = [ 91 => 33 ];

        // Plain other customer...
        $manager = $this->wiredManager( [ 'read' => true ], 12 );
        $decision = $manager->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 91 );
        if ( $decision->status() !== AccessDecision::STATUS_DENIED || strpos( $decision->reason(), 'not the record owner' ) === false ) {
            throw new \Exception( 'another customer must NOT own the order, got ' . $decision->status() . ' / ' . $decision->reason() );
        }

        // ...and even a full administrator: OWNERSHIP is decoupled from
        // capability (P8-D2 — the admin path is a separate capability
        // question, never an ownership grant).
        $admin = $this->wiredManager( [ 'manage_options' => true, 'manage_woocommerce' => true ], 20 );
        $adminDecision = $admin->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 91 );
        if ( $adminDecision->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'capability must not substitute for buyer identity, got ' . $adminDecision->status() );
        }
    }

    public function testClientOrderOwnershipDeniedForGuestOrder() {
        $GLOBALS['sma81_orders'] = [ 92 => 0 ]; // guest checkout
        $manager = $this->wiredManager( [ 'read' => true ], 12 );

        $decision = $manager->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 92 );
        if ( $decision->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'a guest order (customer id 0) must be denied to everyone, got ' . $decision->status() );
        }
    }

    public function testClientOrderOwnershipMissingOrderUnavailable() {
        $GLOBALS['sma81_orders'] = [ 91 => 12 ];
        $manager = $this->wiredManager( [ 'read' => true ], 12 );

        $decision = $manager->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 404 );
        if ( $decision->status() !== AccessDecision::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'a missing order must be UNAVAILABLE (404-class), got ' . $decision->status() );
        }
    }

    // ---- 8-10. vendor_product ownership --------------------------------------

    public function testVendorProductOwnershipAllowedForAuthor() {
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 77 ] = [ 'post_type' => 'product', 'post_author' => 12 ];

        $manager = new AccessManager( new CurrentUser() );
        $manager->registerResourceOwnershipResolver(
            AccessManager::RES_VENDOR_PRODUCT,
            new VendorProductOwnershipResolver()
        );

        $decision = $manager->requireResourceOwnership( AccessManager::RES_VENDOR_PRODUCT, 77 );
        if ( ! $decision->isAllowed() ) {
            throw new \Exception( 'the product author owns the product, got ' . $decision->status() . ' / ' . $decision->reason() );
        }
    }

    public function testVendorProductOwnershipDeniedForOtherAuthor() {
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 77 ] = [ 'post_type' => 'product', 'post_author' => 44 ];

        $manager = new AccessManager( new CurrentUser() );
        $manager->registerResourceOwnershipResolver(
            AccessManager::RES_VENDOR_PRODUCT,
            new VendorProductOwnershipResolver()
        );

        $decision = $manager->requireResourceOwnership( AccessManager::RES_VENDOR_PRODUCT, 77 );
        if ( $decision->status() !== AccessDecision::STATUS_DENIED || strpos( $decision->reason(), 'not the record owner' ) === false ) {
            throw new \Exception( 'another author must NOT own the product, got ' . $decision->status() . ' / ' . $decision->reason() );
        }

        // Even a full administrator.
        sma_id_reset_world();
        sma_id_set_user( 20, [ 'manage_options' => true ] );
        $GLOBALS['sma_id_posts'][ 77 ] = [ 'post_type' => 'product', 'post_author' => 44 ];
        $admin = new AccessManager( new CurrentUser() );
        $admin->registerResourceOwnershipResolver(
            AccessManager::RES_VENDOR_PRODUCT,
            new VendorProductOwnershipResolver()
        );
        $adminDecision = $admin->requireResourceOwnership( AccessManager::RES_VENDOR_PRODUCT, 77 );
        if ( $adminDecision->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'capability must not substitute for authorship, got ' . $adminDecision->status() );
        }
    }

    public function testVendorProductOwnershipMissingOrNonProductUnavailable() {
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 78 ] = [ 'post_type' => 'rep_withdraw_type', 'post_author' => 12 ];

        $manager = new AccessManager( new CurrentUser() );
        $manager->registerResourceOwnershipResolver(
            AccessManager::RES_VENDOR_PRODUCT,
            new VendorProductOwnershipResolver()
        );

        $missing = $manager->requireResourceOwnership( AccessManager::RES_VENDOR_PRODUCT, 999 );
        if ( $missing->status() !== AccessDecision::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'a missing product must be UNAVAILABLE, got ' . $missing->status() );
        }

        $wrongType = $manager->requireResourceOwnership( AccessManager::RES_VENDOR_PRODUCT, 78 );
        if ( $wrongType->status() !== AccessDecision::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'a non-product post must be UNAVAILABLE (never guessed), got ' . $wrongType->status() );
        }
    }

    // ---- 11. Anonymous is UNAUTHENTICATED for every portal type --------------

    public function testAnonymousGetsUnauthenticatedNotDenied() {
        sma81_enable_order_store();
        $GLOBALS['sma81_orders'] = [ 91 => 12 ];
        sma_id_reset_world(); // anonymous (id 0)
        sma_id_set_user( 0 );
        sma_id_reset_world(); // fully anonymous world
        $GLOBALS['sma_id_posts'][ 77 ] = [ 'post_type' => 'product', 'post_author' => 12 ];

        $manager = $this->wiredManager( [], 0 );

        foreach ( [
            AccessManager::RES_CLIENT_ORDER  => 91,
            AccessManager::RES_VENDOR_PRODUCT => 77,
            AccessManager::RES_WITHDRAW_RECORD => 50,
        ] as $type => $id ) {
            $decision = $manager->requireResourceOwnership( $type, $id );
            if ( $decision->status() !== AccessDecision::STATUS_UNAUTHENTICATED ) {
                throw new \Exception( "anonymous $type must be UNAUTHENTICATED (no anonymous fallback), got " . $decision->status() );
            }
            if ( $decision->denyClass() !== 'missing-identity' ) {
                throw new \Exception( "anonymous $type must classify missing-identity, got " . $decision->denyClass() );
            }
        }
    }

    // ---- 12. Invalid ids are UNAVAILABLE at the manager level ----------------

    public function testInvalidResourceReferenceUnavailable() {
        $manager = $this->wiredManager( [ 'read' => true ], 12 );

        foreach ( [ 0, -5, 'abc' ] as $badId ) {
            $decision = $manager->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, $badId );
            if ( $decision->status() !== AccessDecision::STATUS_UNAVAILABLE ) {
                throw new \Exception( "invalid reference ($badId) must be UNAVAILABLE, got " . $decision->status() );
            }
        }
    }

    // ---- 13. Cross-user/cross-role matrix: denied BY DEFAULT (P8-D2) ---------

    public function testCrossUserCrossRoleMatrixDeniedByDefault() {
        sma81_enable_order_store();
        $GLOBALS['sma81_orders'] = [ 91 => 33 ]; // order of customer 33

        // Managers FIRST (their world reset clears seeded posts), then seed.
        $client = $this->wiredManager( [ 'read' => true ], 12 );
        $vendor = $this->wiredManager( [ 'read' => true ], 33 );

        // --- Actor: customer 12 (CurrentUser resolves the LIVE world) ---
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 77 ] = [ 'post_type' => 'product', 'post_author' => 33 ];

        if ( $client->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 91 )->isAllowed() ) {
            throw new \Exception( 'customer 12 must not access customer 33 order' );
        }
        if ( $client->requireResourceOwnership( AccessManager::RES_VENDOR_PRODUCT, 77 )->isAllowed() ) {
            throw new \Exception( 'customer 12 must not access vendor 33 product' );
        }

        // --- Actor: vendor 33 ---
        sma_id_reset_world();
        sma_id_set_user( 33, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 77 ] = [ 'post_type' => 'product', 'post_author' => 33 ];

        if ( ! $vendor->requireResourceOwnership( AccessManager::RES_VENDOR_PRODUCT, 77 )->isAllowed() ) {
            throw new \Exception( 'vendor 33 owns their own product' );
        }

        // Withdraw record of user 44: vendor 33 must NOT own it either
        // (the Phase 1 contract is identity-scoped, not capability-scoped).
        sma_id_reset_world();
        sma_id_set_user( 33, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 50 ] = [ 'post_type' => 'rep_withdraw_type', 'post_author' => 44 ];
        $GLOBALS['sma_id_postmeta'][ 50 ] = [ 'representative_withdraw_status' => '1' ];
        $vendorDecision = $vendor->requireResourceOwnership( AccessManager::RES_WITHDRAW_RECORD, 50 );
        if ( $vendorDecision->isAllowed() ) {
            throw new \Exception( 'vendor 33 must NOT own the withdraw record of 44' );
        }
        if ( $vendorDecision->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'cross-role withdraw access must be DENIED, got ' . $vendorDecision->status() );
        }
    }

    // ---- 14. Built-in withdraw_record contract unchanged after refactor ------

    public function testWithdrawRecordContractUnchanged() {
        $manager = $this->wiredManager( [ 'read' => true ], 12 );

        sma_id_reset_world();
        sma_id_set_user( 12, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 50 ] = [ 'post_type' => 'rep_withdraw_type', 'post_author' => 12 ];
        $GLOBALS['sma_id_postmeta'][ 50 ] = [ 'representative_withdraw_status' => '1' ];

        if ( ! $manager->requireResourceOwnership( AccessManager::RES_WITHDRAW_RECORD, 50 )->isAllowed() ) {
            throw new \Exception( 'own pending withdraw record must stay ALLOWED' );
        }

        // Non-pending own record → denied (exact legacy reason).
        $GLOBALS['sma_id_postmeta'][ 50 ] = [ 'representative_withdraw_status' => '2' ];
        $denied = $manager->requireResourceOwnership( AccessManager::RES_WITHDRAW_RECORD, 50 );
        if ( $denied->status() !== AccessDecision::STATUS_DENIED
            || $denied->reason() !== 'record not actionable for this operator' ) {
            throw new \Exception( 'non-pending contract changed: ' . $denied->reason() );
        }

        // Someone else's pending record → denied (exact legacy reason).
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'manage_options' => true ] );
        $GLOBALS['sma_id_posts'][ 51 ] = [ 'post_type' => 'rep_withdraw_type', 'post_author' => 44 ];
        $GLOBALS['sma_id_postmeta'][ 51 ] = [ 'representative_withdraw_status' => '1' ];
        $foreign = $manager->requireResourceOwnership( AccessManager::RES_WITHDRAW_RECORD, 51 );
        if ( $foreign->status() !== AccessDecision::STATUS_DENIED
            || $foreign->reason() !== 'not the record owner' ) {
            throw new \Exception( 'foreign-record contract changed: ' . $foreign->reason() );
        }
    }

    // ---- 15. REAL plugin boot wires the portal resolvers ---------------------

    public function testRealPluginBootWiresPortalResolvers() {
        $plugin   = $this->realPlugin();
        $ref      = new \ReflectionClass( $plugin );
        $prop     = $ref->getProperty( 'kernel' );
        $prop->setAccessible( true );
        $kernel   = $prop->getValue( $plugin );
        $access   = $kernel->container()->get( 'core.access' );

        if ( ! $access instanceof AccessManager ) {
            throw new \Exception( 'core.access contract changed' );
        }

        // The REAL booted manager serves the portal types (P8-D2/D4 wiring).
        sma81_enable_order_store();
        $GLOBALS['sma81_orders'] = [ 91 => 12 ];
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 77 ] = [ 'post_type' => 'product', 'post_author' => 12 ];

        $ownOrder = $access->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 91 );
        if ( ! $ownOrder->isAllowed() ) {
            throw new \Exception( 'real boot must wire client_order ownership, got ' . $ownOrder->status() . ' / ' . $ownOrder->reason() );
        }
        $ownProduct = $access->requireResourceOwnership( AccessManager::RES_VENDOR_PRODUCT, 77 );
        if ( ! $ownProduct->isAllowed() ) {
            throw new \Exception( 'real boot must wire vendor_product ownership, got ' . $ownProduct->status() . ' / ' . $ownProduct->reason() );
        }

        // And the P4.2 anonymous contract is intact through the real boot.
        sma_id_reset_world();
        $anon = $access->requireResourceOwnership( AccessManager::RES_CLIENT_ORDER, 91 );
        if ( $anon->status() !== AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'real-boot anonymous contract changed, got ' . $anon->status() );
        }
    }

    // ---- 15b. CV-8.1 Objective A: wiring failure observability --------------
    // The wiring runs inside SMA\Plugin::instances(); these tests drive the
    // extracted private wiring method via reflection with fake kernels and
    // a fake logger seam, so the failure paths are exercised against the
    // REAL production code.

    /** Fake kernel whose container retrieval THROWS (registration exception). */
    private function p81ThrowingKernel() {
        return new class {
            public function container() {
                return new class {
                    public function get( $id ) {
                        throw new \RuntimeException( 'simulated wiring failure' );
                    }
                };
            }
        };
    }

    /** Fake kernel exposing a REAL AccessManager (success path). */
    private function p81RealAccessKernel() {
        return new class {
            private $container;
            public function __construct() {
                $this->container = new class {
                    private $access;
                    public function __construct() {
                        $this->access = new AccessManager();
                    }
                    public function get( $id ) {
                        return $this->access;
                    }
                };
            }
            public function container() {
                return $this->container;
            }
        };
    }

    /** Fake logger seam: captures warning() calls, optionally throws. */
    private function p81FakeLogger( array &$records, $throw = false ) {
        return new class( $records, $throw ) {
            private $records;
            private $throw;
            public function __construct( &$records, $throw ) {
                $this->records = &$records;
                $this->throw   = $throw;
            }
            public function warning( $message, array $context = [] ) {
                if ( $this->throw ) {
                    throw new \RuntimeException( 'simulated logging failure' );
                }
                $this->records[] = [ 'message' => $message, 'context' => $context ];
            }
        };
    }

    /** Invokes the REAL private wiring method on the REAL plugin instance. */
    private function p81InvokeWiring( $kernel, $logger = null ) {
        $method = new \ReflectionMethod( 'SMA\\Plugin', 'wire_portal_ownership_resolvers' );
        $method->setAccessible( true );

        return $method->invoke( $this->realPlugin(), $kernel, $logger );
    }

    public function testResolverWiringSuccessIsSilent() {
        $records = [];
        $logger  = $this->p81FakeLogger( $records );
        $kernel  = $this->p81RealAccessKernel();

        $this->p81InvokeWiring( $kernel, $logger );

        // Both portal resolvers ARE registered (duplicate refusal proves it)...
        $access = $kernel->container()->get( 'core.access' );
        if ( $access->registerResourceOwnershipResolver( AccessManager::RES_CLIENT_ORDER, new ClientOrderOwnershipResolver() ) !== false ) {
            throw new \Exception( 'client_order resolver must be registered by the success path' );
        }
        if ( $access->registerResourceOwnershipResolver( AccessManager::RES_VENDOR_PRODUCT, new VendorProductOwnershipResolver() ) !== false ) {
            throw new \Exception( 'vendor_product resolver must be registered by the success path' );
        }
        // ...and a successful registration logs NOTHING (no noise).
        if ( count( $records ) !== 0 ) {
            throw new \Exception( 'successful registration must not log; got ' . json_encode( $records ) );
        }
    }

    public function testResolverWiringExceptionIsLoggedNotFatal() {
        $records = [];
        $logger  = $this->p81FakeLogger( $records );

        // Must not throw: boot safety first.
        $this->p81InvokeWiring( $this->p81ThrowingKernel(), $logger );

        if ( count( $records ) !== 1 ) {
            throw new \Exception( 'the wiring exception must be recorded exactly once, got ' . count( $records ) );
        }
        $entry = $records[0];
        if ( strpos( $entry['message'], 'resolver wiring failed' ) === false
            || strpos( $entry['message'], 'stay denied' ) === false ) {
            throw new \Exception( 'log message must describe the wiring failure fail-closed: ' . $entry['message'] );
        }
        if ( ( $entry['context']['exception'] ?? '' ) !== 'RuntimeException' ) {
            throw new \Exception( 'log context must carry the exception CLASS only, got ' . json_encode( $entry['context'] ) );
        }
        // Scrub-safety tripwire: no 32+ hex run anywhere in the message.
        if ( preg_match( '/[0-9a-fA-F]{32,}/', $entry['message'] ) ) {
            throw new \Exception( 'log message must be scrub-safe' );
        }
        // And the failure must not have widened access anywhere: a throwing
        // container means NO resolver got registered — unregistered types
        // stay denied (verified on a fresh manager below in the suite).
    }

    public function testResolverWiringLoggingFailureDoesNotBreakBoot() {
        $records = [];
        $throwingLogger = $this->p81FakeLogger( $records, true );

        // A logging failure itself must be swallowed — never propagated.
        $this->p81InvokeWiring( $this->p81ThrowingKernel(), $throwingLogger );

        if ( count( $records ) !== 0 ) {
            throw new \Exception( 'a throwing logger must not record anything' );
        }
    }

    // ---- 16-17. P8-D1: Dokan-absent must be safe; present path renders -------

    public function testDokanAbsentCallbacksAreSafe() {
        if ( function_exists( 'dokan_get_seller_registration_form_data' ) ) {
            throw new \Exception( 'test pre-condition broken: dokan functions must not exist yet' );
        }
        $plugin = $this->realPlugin();

        // Dokan ABSENT: both callbacks must return without a fatal and
        // render NOTHING (fail-closed, no disrupted functionality).
        ob_start();
        $checkbox = $plugin->add_representative_checkbox();
        $out1     = ob_get_clean();
        if ( '' !== $out1 || '' !== (string) $checkbox ) {
            throw new \Exception( 'Dokan-absent checkbox callback must render nothing (P8-D1), got output: ' . $out1 );
        }

        ob_start();
        $field = $plugin->synergy_represetative_form_field();
        $out2  = ob_get_clean();
        if ( '' !== $out2 || '' !== (string) $field ) {
            throw new \Exception( 'Dokan-absent form-field callback must render nothing (P8-D1), got output: ' . $out2 );
        }
    }

    // ---- 16b. CV-8.1 Objective B: Dokan PARTIAL availability -----------------
    // The P8-D1 guard function exists, but another Dokan function the
    // form-field callback invokes is missing — must not fatal, must not
    // disrupt the independent rendering path.

    public function testDokanPartialAvailabilityIsSafe() {
        sma81_enable_dokan_partial(); // ONLY dokan_get_seller_registration_form_data
        if ( function_exists( 'dokan_get_option' ) || function_exists( 'dokan_get_terms_condition_url' ) ) {
            throw new \Exception( 'test pre-condition broken: the partial world must lack the other Dokan APIs' );
        }
        $GLOBALS['sma81_dokan_form'] = [ 'role' => 'representative', 'phone' => '09120000000' ];

        $plugin = $this->realPlugin();

        // The form-field callback passes the P8-D1 guard (its function
        // exists) but hits the two OTHER Dokan APIs: with the per-call
        // guards this renders the independent fields and simply skips the
        // terms block — never a fatal.
        ob_start();
        $field = $plugin->synergy_represetative_form_field();
        $out   = ob_get_clean();
        if ( false === strpos( $out, 'Phone Number' ) ) {
            throw new \Exception( 'the phone field (independent of the missing APIs) must still render, got: ' . $out );
        }
        if ( false !== strpos( $out, 'tc_agree' ) ) {
            throw new \Exception( 'the terms block must be skipped when the terms APIs are unavailable (no fatal, no broken markup), got: ' . $out );
        }

        // The checkbox callback invokes ONLY the guarded function: fully
        // functional in the same partial world.
        ob_start();
        $checkbox = $plugin->add_representative_checkbox();
        $outC     = ob_get_clean();
        if ( false === strpos( $outC, 'representative' ) ) {
            throw new \Exception( 'the checkbox callback must render normally in the partial world, got: ' . $outC );
        }
    }

    public function testDokanUnexpectedDataIsSafe() {
        sma81_enable_dokan(); // full API available
        $plugin = $this->realPlugin();

        // (a) The registration form data returns unexpected/incomplete
        // shapes: no fatal, role falls back to the legacy default.
        foreach ( [ null, false, '', 'unexpected-string', 123, [ 'phone' => '09120000000' ] ] as $shape ) {
            $GLOBALS['sma81_dokan_form'] = $shape;
            ob_start();
            $field = $plugin->synergy_represetative_form_field();
            $out   = ob_get_clean();
            if ( false === strpos( $out, 'Phone Number' ) ) {
                throw new \Exception( 'form-field must render without a fatal for form data shape: ' . json_encode( $shape ) );
            }
            ob_start();
            $plugin->add_representative_checkbox();
            $outC = ob_get_clean();
            if ( false === strpos( $outC, 'representative' ) ) {
                throw new \Exception( 'checkbox must render without a fatal for form data shape: ' . json_encode( $shape ) );
            }
        }

        // (b) Terms option enabled but the URL empty/incomplete: the terms
        // block stays skipped exactly as the Dokan-present code decides.
        $GLOBALS['sma81_dokan_form']      = [ 'role' => 'customer', 'phone' => '09120000000' ];
        $GLOBALS['sma81_dokan_options']   = [ 'enable_tc_on_reg' => 'on' ];
        foreach ( [ '', null, false, 0 ] as $urlShape ) {
            $GLOBALS['sma81_dokan_terms_url'] = $urlShape;
            ob_start();
            $plugin->synergy_represetative_form_field();
            $out = ob_get_clean();
            if ( false !== strpos( $out, 'tc_agree' ) ) {
                throw new \Exception( 'terms block must stay skipped for an empty/incomplete URL shape: ' . json_encode( $urlShape ) );
            }
        }
    }

    public function testDokanPresentPathStillRenders() {
        sma81_enable_dokan();
        $GLOBALS['sma81_dokan_form']   = [ 'role' => 'customer', 'phone' => '09120000000' ];
        $GLOBALS['sma81_dokan_options'] = [ 'enable_tc_on_reg' => 'on' ];
        $GLOBALS['sma81_dokan_terms_url'] = 'https://example.com/terms';

        $plugin = $this->realPlugin();

        ob_start();
        $checkbox = $plugin->add_representative_checkbox();
        $out1     = ob_get_clean();
        if ( false === strpos( $out1, 'representative' ) ) {
            throw new \Exception( 'Dokan-present checkbox path must still render the representative radio (guard must not break Dokan), got: ' . $out1 );
        }

        ob_start();
        $field = $plugin->synergy_represetative_form_field();
        $out2  = ob_get_clean();
        if ( false === strpos( $out2, 'Phone Number' ) || false === strpos( $out2, 'Terms' ) ) {
            throw new \Exception( 'Dokan-present form-field path must still render (guard must not break Dokan), got: ' . $out2 );
        }
    }
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Phase 8.1 access & identity foundation tests (WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( P81AccessTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    $name = $method->getName();
    if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== P81AccessTests::class ) {
        continue;
    }
    $total++;
    $tests = new P81AccessTests();
    try {
        $tests->{$name}();
        $allPassed[] = $name;
        echo "  [PASS] {$name}\n";
    } catch ( \Throwable $e ) {
        $allFailed[] = [ $name, $e ];
        echo "  [FAIL] {$name}: {$e->getMessage()}\n";
    }
}

echo str_repeat( '-', 60 ) . "\n";
printf( "Passed: %d, Failed: %d, Total: %d\n", count( $allPassed ), count( $allFailed ), $total );

if ( count( $allFailed ) > 0 ) {
    foreach ( $allFailed as $item ) {
        printf( "\nFAIL %s\n", $item[0] );
        echo $item[1]->getTraceAsString() . "\n";
    }
    exit( SMA_P81_EXIT_FAILURE );
}

exit( SMA_P81_EXIT_OK );
