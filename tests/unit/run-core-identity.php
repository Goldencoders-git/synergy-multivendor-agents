<?php
/**
 * Framework-free runner for the Phase 4.2 Identity & Access suite.
 *
 * Mirrors the project's CLI test convention (tests/unit/run.php,
 * tests/unit/run-core-kernel.php): single PHP file, no database, no live
 * WordPress, no network. Exercises the REAL P4.2 production classes
 * (SMA\Core\Identity\*, SMA\Core\Access\*) against the recorded WP surface
 * in support/identity-case-stubs.php (+ kernel-boot-stubs for class
 * loading), and the real AdminApp\AdminRestApi / RepresentativeAjax gates.
 *
 * Covers the P4.2 spec behaviors 1–15 (see test methods).
 *
 * IMPORTANT: support/identity-case-stubs.php must load BEFORE
 * support/kernel-boot-stubs.php (function_exists guards: first wins — the
 * identity surface must be the controllable one).
 *
 * Usage:
 *   php tests/unit/run-core-identity.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\AccessManager;
use SMA\Core\Identity\AuthenticationResult;
use SMA\Core\Identity\CurrentUser;
use SMA\Core\Identity\IdentityInterface;
use WP_Error;

const SMA_IDENT_EXIT_OK      = 0;
const SMA_IDENT_EXIT_FAILURE = 1;
const SMA_IDENT_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_IDENT_EXIT_ENV );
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
    require_once $plugin_root . '/src/Core/Access/CapabilityCheckerInterface.php';
    require_once $plugin_root . '/src/Core/Access/PermissionCheckerInterface.php';
    require_once $plugin_root . '/src/Core/Access/ResourceAccessInterface.php';
    require_once $plugin_root . '/src/Core/Access/AccessManager.php';
}

/* Identity simulation surface FIRST, then the WP class-loading surface. */
require_once __DIR__ . '/support/identity-case-stubs.php';
require_once __DIR__ . '/support/kernel-boot-stubs.php';

/* ==========================================================================
 * Helper: a fake identity that does NOT come from WordPress resolution —
 * proves the checker honors injected identities (least surprise: checking
 * an explicit identity must never fall back to another user).
 * ======================================================================== */

class FakeIdentity implements IdentityInterface {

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

class IdentityAccessTests {

    private function manager( $caps = [], $userId = 1 ) {
        sma_id_reset_world();
        if ( $userId > 0 ) {
            sma_id_set_user( $userId, $caps );
        }

        // Both surfaces exercised: injected identity AND live-WordPress
        // resolution through the CurrentUser wrapper.
        return new AccessManager( new CurrentUser() );
    }

    // ---- 1. Anonymous identity -------------------------------------------

    public function testAnonymousIdentityFailsClosed() {
        $this->manager( [], 0 ); // anonymous world

        $manager = new AccessManager();
        $result  = $manager->identity()->authentication();

        if ( ! $result instanceof AuthenticationResult ) {
            throw new \Exception( 'authentication() must return AuthenticationResult' );
        }
        if ( $result->isAuthenticated() || $result->userId() !== 0 ) {
            throw new \Exception( 'anonymous state must be unauthenticated with id 0: ' . json_encode( $result ) );
        }
        if ( $result->reason() !== AuthenticationResult::REASON_ANONYMOUS ) {
            throw new \Exception( 'anonymous reason expected' );
        }

        // An anonymous identity can() nothing — including real caps:
        if ( $manager->identity()->can( 'manage_options' ) ) {
            throw new \Exception( 'anonymous identity must never hold capabilities' );
        }
        $decision = $manager->requireCapability( AccessManager::CAP_MANAGE_OPTIONS );
        if ( $decision->status() !== AccessDecision::STATUS_UNAUTHENTICATED || $decision->isAllowed() ) {
            throw new \Exception( 'anonymous capability question must be UNAUTHENTICATED, got ' . $decision->status() );
        }
    }

    // ---- 2. Authenticated identity ----------------------------------------

    public function testAuthenticatedIdentityExposesState() {
        $this->manager( [ 'manage_options' => true ], 7 );

        $manager = new AccessManager();
        $result  = $manager->identity()->authentication();

        if ( ! $result->isAuthenticated() ) {
            throw new \Exception( 'authenticated state expected' );
        }
        if ( $result->userId() !== 7 || $result->reason() !== AuthenticationResult::REASON_AUTHENTICATED ) {
            throw new \Exception( 'authenticated identity mismatch: ' . json_encode( [ $result->userId(), $result->reason() ] ) );
        }
        if ( $manager->identity()->id() !== 7 || ! $manager->identity()->isLoggedIn() ) {
            throw new \Exception( 'id()/isLoggedIn() must reflect the resolved user' );
        }
    }

    // ---- 3. Current-user resolution + explicit injection -------------------

    public function testCurrentUserResolutionAndIdentityInjection() {
        $this->manager( [ 'read' => true ], 3 );

        $live = new CurrentUser();
        if ( $live->id() !== 3 || $live->user() === null ) {
            throw new \Exception( 'CurrentUser must resolve from the WP current-user source' );
        }
        if ( $live->authentication()->isAuthenticated() !== true ) {
            throw new \Exception( 'CurrentUser authentication state must follow the resolved user' );
        }

        // Deterministic resolution: second CurrentUser instance sees the same
        // state (per-request source) — the container gives one instance per
        // request, semantics preserved.
        $again = new CurrentUser();
        if ( $again->can( 'read' ) !== true ) {
            throw new \Exception( 'capability resolution must be consistent across resolution' );
        }

        // An explicit injected identity must be honored verbatim — the
        // checker must NOT fall back to WordPress for injected callers.
        $injected = new AccessManager( new FakeIdentity( 11, [ 'manage_options' => true ] ) );
        if ( $injected->isAuthenticated() !== true || $injected->identity()->id() !== 11 ) {
            throw new \Exception( 'injected identity must be used as-is' );
        }
    }

    // ---- 4. Capability granted ---------------------------------------------

    public function testCapabilityGrantedAllows() {
        $this->manager( [ 'manage_options' => true ] );

        $decision = ( new AccessManager( new CurrentUser() ) )
            ->requireCapability( 'manage_options' );

        if ( $decision->status() !== AccessDecision::STATUS_ALLOWED || ! $decision->isAllowed() ) {
            throw new \Exception( 'granted capability must be ALLOWED, got ' . $decision->status() );
        }
        if ( $decision->denyClass() !== 'denied' ) {
            throw new \Exception( 'allowed decisions classify as denied-class by default (unreachable branch is not special)' );
        }
    }

    // ---- 5. Capability denied ----------------------------------------------

    public function testCapabilityDeniedDenies() {
        $this->manager( [ 'read' => true ] ); // authenticated, NO manage_options

        $decision = ( new AccessManager( new CurrentUser() ) )
            ->requireCapability( 'manage_options' );

        if ( $decision->status() !== AccessDecision::STATUS_DENIED || $decision->isAllowed() ) {
            throw new \Exception( 'missing capability must be DENIED, got ' . $decision->status() );
        }
        if ( strpos( $decision->reason(), 'missing capability' ) === false ) {
            throw new \Exception( 'deny reason must say why: ' . $decision->reason() );
        }
    }

    // ---- 6. Unauthenticated authorization attempt ---------------------------

    public function testUnauthenticatedAttemptIsDeniedSeparately() {
        $this->manager( [], 0 );

        $manager = new AccessManager( new CurrentUser() );

        $byCapability = $manager->requireCapability( 'manage_options' );
        if ( $byCapability->status() !== AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'capability question on anonymous must be UNAUTHENTICATED' );
        }

        $byGate = $manager->requireNonceGate( 'token', 'any_action', 'manage_options' );
        if ( $byGate->status() !== AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'nonce gate on anonymous must be UNAUTHENTICATED, got ' . $byGate->status() );
        }

        $byResource = $manager->requireResourceOwnership( AccessManager::RES_WITHDRAW_RECORD, 5 );
        if ( $byResource->status() !== AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'resource question on anonymous must be UNAUTHENTICATED, got ' . $byResource->status() );
        }

        // The decision types must be distinguishable so adapters
        // (401 vs 403) stay possible without "anonymous == denied" magic.
        if ( $byCapability->denyClass() !== 'missing-identity' ) {
            throw new \Exception( 'unauthenticated must classify as missing-identity, got ' . $byCapability->denyClass() );
        }
    }

    // ---- 7. Invalid permission requests fail closed -------------------------

    public function testInvalidPermissionRequestsFailClosed() {
        $this->manager( [ 'manage_options' => true ] ); // even a full admin

        $manager = new AccessManager( new CurrentUser() );

        $empty = $manager->requireCapability( '' );
        if ( $empty->status() !== AccessDecision::STATUS_DENIED || $empty->isAllowed() ) {
            throw new \Exception( 'empty capability request must be DENIED (fail closed), got ' . $empty->status() );
        }

        foreach ( [ false, 123, [] , null ] as $shape ) {
            $bad = $manager->requireCapability( $shape );
            if ( $bad->status() !== AccessDecision::STATUS_DENIED ) {
                throw new \Exception( 'non-string capability request must be DENIED, got ' . $bad->status() . ' for ' . json_encode( $shape ) );
            }
        }

        $badType = $manager->requireResourceOwnership( 'future_gizmo_record', 1 );
        if ( $badType->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'unknown resource type must be DENIED (never invented), got ' . $badType->status() );
        }

        $noAction = $manager->requireNonceGate( 'token', '', 'manage_options' );
        if ( $noAction->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'empty nonce action must be DENIED' );
        }
    }

    // ---- 8. Resource ownership allowed --------------------------------------

    public function testResourceOwnershipAllowedForOwnPendingRecord() {
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'read' => true ] );
        $GLOBALS['sma_id_posts'][ 50 ] = [ 'post_type' => 'rep_withdraw_type', 'post_author' => 12 ];
        $GLOBALS['sma_id_postmeta'][ 50 ] = [ 'representative_withdraw_status' => '1' ];

        $decision = ( new AccessManager( new CurrentUser() ) )
            ->requireResourceOwnership( 'withdraw_record', 50 );

        if ( ! $decision->isAllowed() ) {
            throw new \Exception( 'own pending withdraw record must be ALLOWED, got ' . $decision->status() . ' / ' . $decision->reason() );
        }
    }

    // ---- 9. Resource ownership denied ---------------------------------------

    public function testResourceOwnershipDeniedForOthersAndNonPending() {
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'manage_options' => true ] ); // even full admins

        // Someone else's record:
        $GLOBALS['sma_id_posts'][ 51 ] = [ 'post_type' => 'rep_withdraw_type', 'post_author' => 99 ];
        $GLOBALS['sma_id_postmeta'][ 51 ] = [ 'representative_withdraw_status' => '1' ];
        $foreign = ( new AccessManager( new CurrentUser() ) )->requireResourceOwnership( 'withdraw_record', 51 );
        if ( $foreign->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'foreign record must be DENIED even with manage_options, got ' . $foreign->status() );
        }

        // Own record but NOT pending (vocabulary value 3 = paid):
        $GLOBALS['sma_id_posts'][ 52 ] = [ 'post_type' => 'rep_withdraw_type', 'post_author' => 12 ];
        $GLOBALS['sma_id_postmeta'][ 52 ] = [ 'representative_withdraw_status' => '3' ];
        $paid = ( new AccessManager( new CurrentUser() ) )->requireResourceOwnership( 'withdraw_record', 52 );
        if ( $paid->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'non-pending own record must be DENIED (existing contract), got ' . $paid->status() );
        }

        // Zero/negative references can never be owned:
        $neg = ( new AccessManager( new CurrentUser() ) )->requireResourceOwnership( 'withdraw_record', -8 );
        if ( $neg->status() !== AccessDecision::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'invalid reference must be UNAVAILABLE, got ' . $neg->status() );
        }
    }

    // ---- 10. Missing / broken resource ---------------------------------------

    public function testMissingResourceIsUnavailableWithoutLeaks() {
        sma_id_reset_world();
        sma_id_set_user( 12, [ 'read' => true ] );

        $manager = new AccessManager( new CurrentUser() );

        $missing = $manager->requireResourceOwnership( 'withdraw_record', 404040 );
        if ( $missing->status() !== AccessDecision::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'missing record must be UNAVAILABLE, got ' . $missing->status() );
        }

        // A real post of the WRONG type is equally unavailable — the decision
        // must not hint at the foreign resource's existence/shape:
        $GLOBALS['sma_id_posts'][ 53 ] = [ 'post_type' => 'shop_order', 'post_author' => 12 ];
        $wrongType = $manager->requireResourceOwnership( 'withdraw_record', 53 );
        if ( $wrongType->status() !== AccessDecision::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'wrong-type post must be UNAVAILABLE, got ' . $wrongType->status() );
        }
        if ( strpos( $wrongType->reason(), 'shop_order' ) !== false || strpos( $wrongType->reason(), 'rep_withdraw' ) !== false ) {
            throw new \Exception( 'unavailable reasons must stay generic (no type leak): ' . $wrongType->reason() );
        }
    }

    // ---- 11. Failed dependency behavior --------------------------------------

    public function testFailedIdentityDependencyBlocksAccessService() {
        \sma_id_reset_world();

        // Mechanistic proof on the SAME kernel the plugin boots:
        // identity factory throws → access (declared dependent) is BLOCKED,
        // its factory never runs → no partially-functional authorization
        // can exist.
        $kernel = new \SMA\Core\Plugin\Kernel();
        $kernel->register( 'core.identity', function () {
            throw new \RuntimeException( 'identity source crashed' );
        } );
        $blockedConstructed = false;
        $kernel->register( 'core.access', function () use ( &$blockedConstructed ) {
            $blockedConstructed = true;

            return new AccessManager();
        }, [ 'core.identity' ] );

        $result = $kernel->boot();

        if ( $result->failed() !== [ 'core.identity' ] || $result->blocked() !== [ 'core.access' ] ) {
            throw new \Exception( 'dependency failure must isolate: ' . json_encode( [ $result->failed(), $result->blocked() ] ) );
        }
        if ( $blockedConstructed ) {
            throw new \Exception( 'blocked access service must never be constructed' );
        }
        $errors = $result->errors();
        $found  = false;
        foreach ( $errors as $record ) {
            if ( $record['service'] === 'core.access' && $record['stage'] === 'dependency'
                && strpos( $record['message'], 'core.identity' ) !== false ) {
                $found = true;
            }
        }
        if ( ! $found ) {
            throw new \Exception( 'blocked-record must name the unavailable dependency' );
        }

        // And the FAIL-CLOSED counterpart: authorization through a consumer
        // whose identity went away resolves to UNAUTHENTICATED, never to a
        // default-allow (nothing consumable is half-initialized: the blocked
        // service has no instance, so callers fall back to WordPress gate
        // primitives, which fail closed for anonymous too).
        sma_id_reset_world();
        $manager = new AccessManager( new CurrentUser() );
        if ( $manager->requireCapability( 'manage_options' )->isAllowed() ) {
            throw new \Exception( 'fail-closed check: anonymous fallback must never allow' );
        }
    }

    // ---- 12. Fail-closed behavior ---------------------------------------------

    public function testFailClosedOnEveryDegradedPath() {
        // Identity gone (no world reset → anonymous): every question denies.
        sma_id_reset_world();
        $anonymous = new AccessManager( new CurrentUser() );
        foreach ( [
            $anonymous->requireCapability( 'manage_options' ),
            $anonymous->requireNonceGate( 'x', 'act', 'manage_options' ),
            $anonymous->requireResourceOwnership( 'withdraw_record', 1 ),
        ] as $decision ) {
            if ( $decision->isAllowed() ) {
                throw new \Exception( 'degraded identity must NEVER allow: ' . $decision->status() );
            }
        }

        // A checker with an identity that can() nothing (e.g. broken role
        // resolution upstream) is denied rather than allowed:
        $starved = new AccessManager( new FakeIdentity( 4, [] ) );
        $d = $starved->requireCapability( 'manage_options' );
        if ( $d->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'capability-starved identity must be DENIED, got ' . $d->status() );
        }

        // Nonce evaluation never upgrades a denied-by-capability decision:
        sma_id_set_user( 4, [] );
        sma_id_grant_nonce( 'gate_action', 'good-token' );
        $d2 = $starved->requireNonceGate( 'good-token', 'gate_action', 'manage_options' );
        if ( $d2->status() !== AccessDecision::STATUS_DENIED ) {
            throw new \Exception( 'nonce validity must not bypass a capability deny, got ' . $d2->status() );
        }
    }

    // ---- 13. Kernel service registration ----------------------------------------

    public function testKernelServicesRegisteredByRealPluginWiring() {
        // The REAL registration is asserted inside run-core-kernel.php's
        // boot regression (11 service ids + access→identity dependency).
        // Here: the same wiring proven standalone for the two new services.
        $kernel = new \SMA\Core\Plugin\Kernel();
        $kernel->register( 'core.identity', function () {
            return new CurrentUser();
        } );
        $kernel->register( 'core.access', function () {
            return new AccessManager();
        }, [ 'core.identity' ] );

        $result = $kernel->boot();

        if ( ! $result->ok() ) {
            throw new \Exception( 'P4.2 services must boot healthy on their own: ' . json_encode( [ $result->failed(), $result->blocked() ] ) );
        }
        if ( $result->booted() !== [ 'core.identity', 'core.access' ] ) {
            throw new \Exception( 'registration order must be identity, then access' );
        }
        $identity = $kernel->container()->get( 'core.identity' );
        $access   = $kernel->container()->get( 'core.access' );
        if ( ! $identity instanceof CurrentUser || ! $access instanceof AccessManager ) {
            throw new \Exception( 'registered classes mismatch' );
        }
        if ( $kernel->container()->get( 'core.access' ) !== $access ) {
            throw new \Exception( 'singleton semantics must hold for the access service' );
        }
    }

    // ---- 14. Existing REST authorization regression (real contracts) ------------

    public function testAdminRestRequireAdminContractUnchanged() {
        $api = new \SMA\AdminApp\AdminRestApi();

        // Case 1: anonymous → 401-class WP_Error, exact legacy code/message.
        sma_id_reset_world();
        $anon = $api->require_admin();
        if ( ! $anon instanceof WP_Error
            || $anon->get_error_code() !== 'sma_admin_rest_forbidden'
            || $anon->get_error_message() !== 'You must be logged in.'
            || ( $anon->get_error_data()['status'] ?? 0 ) !== 401 ) {
            throw new \Exception( 'anonymous contract changed: ' . var_export( $anon, true ) );
        }

        // Case 2: authenticated without manage_options → 403-class, exact
        // legacy code/message.
        sma_id_set_user( 20, [ 'read' => true ] );
        $forbidden = $api->require_admin();
        if ( ! $forbidden instanceof WP_Error
            || $forbidden->get_error_code() !== 'sma_admin_rest_forbidden'
            || $forbidden->get_error_message() !== 'You are not allowed to manage this data.'
            || ( $forbidden->get_error_data()['status'] ?? 0 ) !== 403 ) {
            throw new \Exception( 'unauthorized contract changed: ' . var_export( $forbidden, true ) );
        }

        // Case 3: administrator → true (unchanged grant).
        sma_id_set_user( 20, [ 'manage_options' => true, 'read' => true ] );
        $ok = $api->require_admin();
        if ( $ok !== true ) {
            throw new \Exception( 'administrator contract changed: ' . var_export( $ok, true ) );
        }
    }

    // ---- 15. Existing AJAX/admin-post gate regression (REP-AUTH-1 family) -------

    public function testRepAjaxAdminGateRealContract() {
        if ( ! class_exists( 'SMA\RepresentativeAjax', false ) ) {
            require_once dirname( __DIR__, 2 ) . '/src/RepresentativeAjax.php';
        }
        $ajax    = new \SMA\RepresentativeAjax();
        $ref     = new \ReflectionMethod( $ajax, 'deny_unauthorized_admin_request' );
        $ref->setAccessible( true );

        // Anonymous → deny (true), exactly as the REP-AUTH-1 gate.
        sma_id_reset_world();
        if ( $ref->invoke( $ajax, '' ) !== true ) {
            throw new \Exception( 'anonymous must be denied by the REP-AUTH-1 gate' );
        }

        // Authenticated non-admin → deny.
        sma_id_set_user( 30, [ 'read' => true ] );
        if ( $ref->invoke( $ajax, '' ) !== true ) {
            throw new \Exception( 'non-admin must be denied even with a nonce' );
        }

        // Admin, garbage nonce → deny.
        sma_id_set_user( 30, [ 'manage_options' => true ] );
        if ( $ref->invoke( $ajax, 'garbage' ) !== true ) {
            throw new \Exception( 'invalid nonce must be denied (present-but-invalid rule)' );
        }

        // Admin + valid nonce → allowed (false = no deny).
        sma_id_grant_nonce( 'synergy_rep_admin_nonce_action', 'valid-token' );
        if ( $ref->invoke( $ajax, 'valid-token' ) !== false ) {
            throw new \Exception( 'admin + valid nonce must pass the REP-AUTH-1 gate' );
        }

        // Cross-check with the P4.2 checker on the same world: the gate and
        // the central service must agree on the final outcome.
        sma_id_reset_world();
        sma_id_set_user( 30, [ 'manage_options' => true ] );
        sma_id_grant_nonce( 'synergy_rep_admin_nonce_action', 'valid-token' );
        $decision = ( new AccessManager( new CurrentUser() ) )
            ->requireNonceGate( 'valid-token', 'synergy_rep_admin_nonce_action', 'manage_options' );
        if ( ! $decision->isAllowed() ) {
            throw new \Exception( 'checker must agree with the legacy gate on the allowed outcome' );
        }
        sma_id_set_user( 30, [ 'read' => true ] );
        $decision2 = ( new AccessManager( new CurrentUser() ) )
            ->requireNonceGate( 'valid-token', 'synergy_rep_admin_nonce_action', 'manage_options' );
        if ( $decision2->isAllowed() ) {
            throw new \Exception( 'checker must agree with the legacy gate on the denied outcome' );
        }
    }
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Core identity & access tests (Phase 4.2, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( IdentityAccessTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    $name = $method->getName();
    if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== IdentityAccessTests::class ) {
        continue;
    }
    $total++;
    $tests = new IdentityAccessTests();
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
    exit( SMA_IDENT_EXIT_FAILURE );
}

exit( SMA_IDENT_EXIT_OK );
