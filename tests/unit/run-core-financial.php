<?php
/**
 * Framework-free runner for the Phase 4.6 Core Financial Engine suite.
 *
 * Mirrors the project's CLI test convention (run-core-kernel.php,
 * run-core-modules.php, …): single PHP file, no database, no live
 * WordPress, no network. Exercises the REAL production classes
 * (SMA\Core\Financial\*, SMA\Core\Events\*, SMA\Core\Access\*, the REAL
 * SMA\Core\Modules\ModuleManager and SMA\Core\Contracts\ContractValidator)
 * plus the REAL SMA\Plugin boot through the recorded WP surface in
 * support/kernel-boot-stubs.php.
 *
 * Covers the P4.6 spec behaviors (see test methods): engine
 * initialization, operation registration, duplicate/invalid operation
 * rejection, ownership + claim discipline, unauthorized execution,
 * idempotency, failure isolation, structured results, historical record
 * protection, event publishing + event failure isolation, kernel
 * integration, and Module Manager / contract / event regression.
 *
 * NO database persistence, transaction atomicity or payment behavior is
 * claimed or tested here — the in-process record ledger and in-process
 * idempotency anchors are the only persistence capability implemented in
 * P4.6 (durable storage is a documented BLOCKED owner decision).
 *
 * Usage:
 *   php tests/unit/run-core-financial.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Contracts\ContractValidator;
use SMA\Core\Contracts\ModuleDependency;
use SMA\Core\Contracts\ModuleId;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleLifecycle;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Events\EventDispatcher;
use SMA\Core\Events\EventException;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Financial\FinancialDenied;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperation;
use SMA\Core\Financial\FinancialOperationRegistry;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Logging\Logger;
use SMA\Core\Modules\ModuleManager;

const SMA_FIN_EXIT_OK      = 0;
const SMA_FIN_EXIT_FAILURE = 1;
const SMA_FIN_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_FIN_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* Class loading: Composer autoload preferred, direct requires as fallback. */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
    require_once $plugin_root . '/vendor/autoload.php';
} else {
    foreach ( [
        $plugin_root . '/src/Core/Access/',
        $plugin_root . '/src/Core/Events/',
        $plugin_root . '/src/Core/Financial/',
        $plugin_root . '/src/Core/Financial/Durable/',
        $plugin_root . '/src/Core/Notifications/',
        $plugin_root . '/src/Core/Identity/',
        $plugin_root . '/src/Core/Logging/',
        $plugin_root . '/src/Core/Modules/',
        $plugin_root . '/src/Core/Contracts/',
        $plugin_root . '/src/Core/Plugin/Exception/',
    ] as $dir ) {
        foreach ( glob( $dir . '*.php' ) as $file ) {
            require_once $file;
        }
    }
}

/* Recorded WP surface for the real-plugin boot regression. */
require_once __DIR__ . '/support/kernel-boot-stubs.php';

/* ==========================================================================
 * Test doubles.
 * ======================================================================== */

/** Identity double with a programmable capability map. */
class FinIdentity implements IdentityInterface {

    public $userId;
    public $caps = [];

    public function __construct( $userId = 0, array $caps = [] ) {
        $this->userId = (int) $userId;
        $this->caps   = $caps;
    }

    public function id() {
        return $this->userId;
    }

    public function isLoggedIn() {
        return $this->userId !== 0;
    }

    public function user() {
        return null;
    }

    public function can( $capability ) {
        return (bool) ( isset( $this->caps[ $capability ] ) && $this->caps[ $capability ] );
    }
}

/** Authorization double: decision reflects the given identity's caps, always fail-closed. */
class FinAuthorizer implements PermissionCheckerInterface {

    public function requireCapability( $capability, IdentityInterface $identity = null ) {
        if ( $identity === null || ! $identity->isLoggedIn() ) {
            return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
        }
        if ( ! is_string( $capability ) || $capability === '' || ! $identity->can( $capability ) ) {
            return new AccessDecision( AccessDecision::STATUS_DENIED, 'capability' );
        }

        return new AccessDecision( AccessDecision::STATUS_ALLOWED, 'capability' );
    }

    /**
     * Transport-channel gate: NOT what the engine consumes. The double
     * provides a fail-closed stub to fulfill the P4.2 contract shape.
     */
    public function requireNonceGate( $nonce, $action, $capability, IdentityInterface $identity = null ) {
        if ( $identity === null || ! $identity->isLoggedIn() ) {
            return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
        }

        return new AccessDecision( AccessDecision::STATUS_DENIED, 'nonce' );
    }
}

/** Minimal, manifest-stable module double for the P4.5/P4.4 regression tests. */
class FinStableModule implements ModuleInterface {

    private $manifest;

    public function __construct( $id, array $dependencies = [] ) {
        $deps = [];
        foreach ( $dependencies as $depId ) {
            $deps[] = new ModuleDependency( $depId, '1.0.0' );
        }
        $this->manifest = new ModuleManifest(
            $id instanceof ModuleId ? $id : new ModuleId( $id ),
            'Module ' . $id,
            ModuleVersion::parse( '1.0.0' ),
            ModuleManifest::TYPE_SERVICE,
            $deps,
            'test double'
        );
    }

    public function manifest() {
        return $this->manifest;
    }

    public function providesServices() {
        return null;
    }

    public function providesExtensionPoints() {
        return null;
    }

    public function eventSubscriptions() {
        return null;
    }

    public function migrationOwnership() {
        return null;
    }
}

/* ==========================================================================
 * The suite.
 * ======================================================================== */

class FinancialEngineTests {

    /** Captured event names/payloads for publication assertions. */
    public static $eventLog = [];

    /** Handler invocation counters, handler name => count. */
    public static $handlerCalls = [];

    /** Fixed clock value (deterministic timestamps). */
    public static $now = 1700000000;

    private function resetStatics() {
        self::$eventLog     = [];
        self::$handlerCalls = [];
        self::$now          = 1700000000;
    }

    private function identity( $userId = 7, array $caps = [] ) {
        return new FinIdentity( $userId, $caps );
    }

    private function authorizer() {
        return new FinAuthorizer();
    }

    /** Real P4.3 dispatcher with the suite's event capture subscribers. */
    private function dispatcher() {
        $dispatcher = new EventDispatcher( new Logger( 'fin.tests' ) );
        foreach ( [
            FinancialEngine::EVENT_OPERATION_COMMITTED,
            FinancialEngine::EVENT_OPERATION_FAILED,
            FinancialEngine::EVENT_OPERATION_REFUSED,
        ] as $name ) {
            $dispatcher->subscribe( $name, function ( $event ) {
                self::$eventLog[] = [ 'name' => $event->name(), 'payload' => $event->payload() ];
            } );
        }

        return $dispatcher;
    }

    private function engine( $dispatcher = null ) {
        return new FinancialEngine(
            $this->authorizer(),
            $dispatcher === null ? $this->dispatcher() : $dispatcher,
            new Logger( 'core.financial' ),
            null,
            static function () {
                return self::$now;
            }
        );
    }

    private function request( $userId, array $caps, array $context = [], $key = null ) {
        return new FinancialOperationRequest( $this->identity( $userId, $caps ), $context, $key );
    }

    private function bump( $name ) {
        self::$handlerCalls[ $name ] = ( isset( self::$handlerCalls[ $name ] ) ? self::$handlerCalls[ $name ] : 0 ) + 1;

        return self::$handlerCalls[ $name ];
    }

    // ---- 1. Engine initialization ------------------------------------------------------

    public function testEngineInitialization() {
        $this->resetStatics();

        $engine = $this->engine();

        if ( ! $engine instanceof FinancialEngine ) {
            throw new \Exception( 'engine must construct with the P4.2/P4.3 ports' );
        }
        if ( $engine->operationIds() !== [] || $engine->hasOperation( 'core.anything' ) ) {
            throw new \Exception( 'a fresh engine must have an empty registry (explicit registration only)' );
        }
        if ( $engine->ledger()->count() !== 0 || $engine->ledger()->lastSequence() !== 0 ) {
            throw new \Exception( 'a fresh engine must have an empty ledger' );
        }
        if ( $engine->isCommitted( 'any-key' ) ) {
            throw new \Exception( 'a fresh engine must have no committed anchors' );
        }

        // The authorization port is mandatory by type (construction with
        // everything optional must still work for session-neutral wiring).
        $quiet = new FinancialEngine( $this->authorizer() );
        if ( $quiet->operationIds() !== [] ) {
            throw new \Exception( 'session-neutral construction must stay empty' );
        }
        if ( $quiet->ledger()->count() !== 0 ) {
            throw new \Exception( 'session-neutral construction must have an empty ledger' );
        }
    }

    // ---- 2+3. Operation registration / duplicate rejection ------------------------------

    public function testCoreAndModuleRegistrationWithDuplicateRejection() {
        $this->resetStatics();

        $engine = $this->engine();

        // Core surface: ids under 'core.'.
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.audit_checkpoint', 'manage_options', function () {
            return [];
        } ) );
        $engine->closeRegistration();

        // Module surface: claim under the FULL module id (P4.5 model).
        $surface2 = $engine->moduleRegistrationSurface( 'test.owner_a' );
        $surface2->add( new FinancialOperation( 'test.owner_a.export_ledger', 'manage_options', function () {
            return [];
        } ) );
        $engine->closeRegistration();

        if ( $engine->operationIds() !== [ 'core.audit_checkpoint', 'test.owner_a.export_ledger' ] ) {
            throw new \Exception( 'deterministic acceptance order required: ' . json_encode( $engine->operationIds() ) );
        }
        if ( $engine->operationOwner( 'core.audit_checkpoint' ) !== 'core' ) {
            throw new \Exception( 'core-owned operation must record the core owner' );
        }
        if ( $engine->operationOwner( 'test.owner_a.export_ledger' ) !== 'test.owner_a' ) {
            throw new \Exception( 'module operation must record the full module id as owner' );
        }

        // Duplicate registration is refused for the core channel.
        $dup = false;
        try {
            $s = $engine->coreRegistrationSurface();
            $s->add( new FinancialOperation( 'core.audit_checkpoint', 'manage_options', function () {
                return [];
            } ) );
        } catch ( FinancialDenied $denied ) {
            $dup = $denied->errorCode() === FinancialOperationResult::ERR_REG_DUPLICATE;
        } finally {
            $engine->closeRegistration();
        }
        if ( ! $dup ) {
            throw new \Exception( 'duplicate core operation must be refused with ERR_REG_DUPLICATE' );
        }

        // Duplicate registration is refused for the module channel too.
        $dup2 = false;
        try {
            $s2 = $engine->moduleRegistrationSurface( 'test.owner_a' );
            $s2->add( new FinancialOperation( 'test.owner_a.export_ledger', 'manage_options', function () {
                return [];
            } ) );
        } catch ( FinancialDenied $denied ) {
            $dup2 = $denied->errorCode() === FinancialOperationResult::ERR_REG_DUPLICATE;
        } finally {
            $engine->closeRegistration();
        }
        if ( ! $dup2 ) {
            throw new \Exception( 'duplicate module operation must be refused with ERR_REG_DUPLICATE' );
        }
    }

    // ---- 4. Invalid operation rejection ------------------------------------------------

    public function testInvalidOperationRejection() {
        $this->resetStatics();

        $throws = function ( $fn ) {
            try {
                $fn();

                return false;
            } catch ( \InvalidArgumentException $e ) {
                return true;
            }
        };

        // Shape errors refuse at construction: an invalid operation can
        // never exist as an object.
        if ( ! $throws( function () {
            new FinancialOperation( 'bad id!bad', 'manage_options', function () {
                return [];
            } );
        } ) ) {
            throw new \Exception( 'invalid operation id must refuse at construction' );
        }
        if ( ! $throws( function () {
            new FinancialOperation( 'core.ok', '', function () {
                return [];
            } );
        } ) ) {
            throw new \Exception( 'empty capability must refuse at construction' );
        }
        if ( ! $throws( function () {
            new FinancialOperation( 'core.ok', 'manage_options', 'not-callable' );
        } ) ) {
            throw new \Exception( 'non-callable executor must refuse at construction' );
        }
        if ( ! $throws( function () {
            new FinancialOperation( 'core.ok', 'manage_options', function () {
                return [];
            }, 'also-not-callable' );
        } ) ) {
            throw new \Exception( 'non-callable pre-validator must refuse at construction' );
        }

        // Id-length hygiene.
        $rejected = false;
        try {
            new FinancialOperation( 'core.' . str_repeat( 'a', 100 ), 'manage_options', function () {
                return [];
            } );
        } catch ( \InvalidArgumentException $e ) {
            $rejected = true;
        }
        if ( ! $rejected ) {
            throw new \Exception( 'oversized operation id must refuse' );
        }

        // Registry-level ownership: wrong prefix for the claimant.
        $engine = $this->engine();
        $wrong  = false;
        try {
            $surface = $engine->moduleRegistrationSurface( 'test.owner_a' );
            $surface->add( new FinancialOperation( 'test.other_b.export_ledger', 'manage_options', function () {
                return [];
            } ) );
        } catch ( FinancialDenied $denied ) {
            $wrong = $denied->errorCode() === FinancialOperationResult::ERR_REG_PREFIX_VIOLATION;
        } finally {
            $engine->closeRegistration();
        }
        if ( ! $wrong ) {
            throw new \Exception( 'cross-owner id must be refused with ERR_REG_PREFIX_VIOLATION' );
        }
    }

    // ---- 5. Ownership validation + claim discipline ------------------------------------

    public function testOwnershipValidationAndClaimDiscipline() {
        $this->resetStatics();

        $engine = $this->engine();

        // Module claimants can NEVER own the core namespace.
        $protected = false;
        try {
            $surface = $engine->moduleRegistrationSurface( 'test.owner_a' );
            $surface->add( new FinancialOperation( 'core.forbidden_takeover', 'manage_options', function () {
                return [];
            } ) );
        } catch ( FinancialDenied $denied ) {
            $protected = $denied->errorCode() === FinancialOperationResult::ERR_REG_PROTECTED_PREFIX;
        } finally {
            $engine->closeRegistration();
        }
        if ( ! $protected ) {
            throw new \Exception( 'a module claimant must never own a core.* id' );
        }

        // A registry add without an open claim is refused.
        $registry = new FinancialOperationRegistry();
        $missing  = false;
        try {
            $registry->add( new FinancialOperation( 'core.layered_ok', 'manage_options', function () {
                return [];
            } ) );
        } catch ( FinancialDenied $denied ) {
            $missing = $denied->errorCode() === FinancialOperationResult::ERR_REG_CLAIM_REQUIRED;
        }
        if ( ! $missing ) {
            throw new \Exception( 'registration without a claim must be refused' );
        }

        // Mid-flight claim takeover is refused.
        $busy = false;
        try {
            $engine->coreRegistrationSurface();
            $engine->moduleRegistrationSurface( 'test.owner_a' );
        } catch ( FinancialDenied $denied ) {
            $busy = $denied->errorCode() === FinancialOperationResult::ERR_REG_CLAIM_BUSY;
        } finally {
            $engine->closeRegistration();
        }
        if ( ! $busy ) {
            throw new \Exception( 'overriding an open claim must be refused with ERR_REG_CLAIM_BUSY' );
        }

        // An invalid module identifier fails the claim itself.
        $badId = false;
        try {
            $engine->moduleRegistrationSurface( 'not a module id' );
        } catch ( FinancialDenied $denied ) {
            $badId = $denied->errorCode() === FinancialOperationResult::ERR_REG_INVALID_OP;
        } finally {
            $engine->closeRegistration();
        }
        if ( ! $badId ) {
            throw new \Exception( 'an invalid full module id must refuse the claim with ERR_REG_INVALID_OP' );
        }
    }

    // ---- 6. Engine-contained rollback --------------------------------------------------

    public function testRollbackRecoversExactlyOneOwner() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->moduleRegistrationSurface( 'test.owner_a' );
        $surface->add( new FinancialOperation( 'test.owner_a.op1', 'manage_options', function () {
            return [];
        } ) );
        $engine->closeRegistration();

        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.pinned', 'manage_options', function () {
            return [];
        } ) );
        $engine->closeRegistration();

        $removed = $engine->rollbackRegistrationsOf( 'test.owner_a' );
        if ( $removed !== [ 'test.owner_a.op1' ] || $engine->operationIds() !== [ 'core.pinned' ] ) {
            throw new \Exception( 'rollback must remove exactly the named owner: ' . json_encode( [ $removed, $engine->operationIds() ] ) );
        }
        if ( count( $engine->rollbackRegistrationsOf( 'core' ) ) !== 1 ) {
            throw new \Exception( 'rollback must be owner-exact for core as well' );
        }
        if ( $engine->operationIds() !== [] ) {
            throw new \Exception( 'rollback must remove exactly the named owner' );
        }
    }

    // ---- 7. Unauthorized execution -----------------------------------------------------

    public function testUnauthorizedExecutionIsDenialNotException() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.secured', 'manage_options', function () {
            throw new \Exception( 'the secured executor must never run' );
        } ) );
        $engine->closeRegistration();

        // Anonymous → unauthenticated.
        $result = $engine->execute( $this->request( 0, [] ), 'core.secured' );
        if ( $result->status() !== FinancialOperationResult::STATUS_DENIED
            || $result->errorCode() !== FinancialOperationResult::ERR_UNAUTH ) {
            throw new \Exception( 'anonymous execution must be denied(unauthenticated): ' . json_encode( [ $result->status(), $result->errorCode() ] ) );
        }

        // Authenticated but missing capability → denied.
        $result2 = $engine->execute( $this->request( 5, [ 'other_cap' => true ] ), 'core.secured' );
        if ( $result2->status() !== FinancialOperationResult::STATUS_DENIED
            || $result2->errorCode() !== FinancialOperationResult::ERR_FORBIDDEN ) {
            throw new \Exception( 'capability-less execution must be denied(forbidden): ' . json_encode( [ $result2->status(), $result2->errorCode() ] ) );
        }

        // Both refusals are historical facts, never silent ones.
        $records = $engine->ledger()->recordsFor( 'core.secured' );
        if ( count( $records ) !== 2
            || $records[0]->status() !== FinancialOperationResult::STATUS_DENIED
            || $records[1]->attempt() !== 2 ) {
            throw new \Exception( 'both denials must be appended as historical records' );
        }

        // Exactly one refused event per refusal.
        $refusedEvents = array_values( array_filter( self::$eventLog, function ( $entry ) {
            return $entry['name'] === FinancialEngine::EVENT_OPERATION_REFUSED;
        } ) );
        if ( count( $refusedEvents ) !== 2 ) {
            throw new \Exception( 'each refusal must publish exactly one refused event: ' . count( $refusedEvents ) );
        }
    }

    // ---- 8. Authorized committed execution ---------------------------------------------

    public function testAuthorizedExecutionCommitsStructuredly() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.marker_op', 'synergy_cap', function ( $request ) {
            return [ 'marker' => 'ok', 'echo' => $request->contextValue( 'name' ) ];
        } ) );
        $engine->closeRegistration();

        $result = $engine->execute( $this->request( 7, [ 'synergy_cap' => true ], [ 'name' => 'x' ] ), 'core.marker_op' );

        if ( ! $result->committed() || $result->errorCode() !== '' ) {
            throw new \Exception( 'authorized execution must commit: ' . json_encode( [ $result->status(), $result->errorCode() ] ) );
        }
        if ( $result->owner() !== 'core' || $result->attempt() !== 1 ) {
            throw new \Exception( 'commit must attribute owner and attempt 1' );
        }
        if ( $result->data() !== [ 'marker' => 'ok', 'echo' => 'x' ] ) {
            throw new \Exception( 'handler data must pass through unmodified: ' . json_encode( $result->data() ) );
        }
        $record = $engine->ledger()->recordsFor( 'core.marker_op' )[0];
        if ( $record->status() !== FinancialOperationResult::STATUS_COMMITTED || $record->idempotencyKey() !== null ) {
            throw new \Exception( 'commit record must carry the terminal state' );
        }
        if ( $record->recordedAt() !== self::$now ) {
            throw new \Exception( 'record timestamp must come from the injected clock' );
        }
    }

    // ---- 9. Duplicate-operation protection ---------------------------------------------

    public function testDuplicateOperationProtection() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.idem', 'cap_x', function () {
            $n = $this->bump( 'idem' );

            return [ 'n' => $n ];
        } ) );
        $engine->closeRegistration();

        /* The executor closures bind $this (the suite instance); bump()
         * maintains the shared static counters deterministically. */
        $first = $engine->execute( $this->request( 7, [ 'cap_x' => true ], [], 'dup-key' ), 'core.idem' );
        if ( ! $first->committed() ) {
            throw new \Exception( 'setup: first keyed execution must commit: ' . json_encode( [ $first->status(), $first->errorCode() ] ) );
        }

        // Identical key → deterministic duplicate refusal, handler NOT re-run.
        $second = $engine->execute( $this->request( 7, [ 'cap_x' => true ], [], 'dup-key' ), 'core.idem' );
        if ( $second->status() !== FinancialOperationResult::STATUS_DUPLICATED
            || $second->errorCode() !== FinancialOperationResult::ERR_DUPLICATE ) {
            throw new \Exception( 'repeat of a committed key must refuse as duplicate: ' . json_encode( [ $second->status(), $second->errorCode() ] ) );
        }
        if ( self::$handlerCalls['idem'] !== 1 ) {
            throw new \Exception( 'duplicate must NEVER re-run the handler' );
        }
        $commitSeq = $engine->ledger()->recordsFor( 'core.idem' )[0]->sequence();
        if ( $second->originalSequence() !== $commitSeq ) {
            throw new \Exception( 'duplicate result must reference the original commit record sequence: ' . json_encode( [ $second->originalSequence(), $commitSeq ] ) );
        }

        // A different key is a fresh, executable operation invocation.
        $third = $engine->execute( $this->request( 7, [ 'cap_x' => true ], [], 'fresh-key' ), 'core.idem' );
        if ( ! $third->committed() || self::$handlerCalls['idem'] !== 2 ) {
            throw new \Exception( 'a distinct key must execute again: ' . json_encode( [ $third->status() ] ) );
        }

        // The duplicate refusal is itself a historical record.
        $statuses = array_map( function ( $record ) {
            return $record->status();
        }, $engine->ledger()->recordsFor( 'core.idem' ) );
        if ( ! in_array( FinancialOperationResult::STATUS_DUPLICATED, $statuses, true ) ) {
            throw new \Exception( 'duplicate refusal must be recorded in the ledger' );
        }
    }

    // ---- 10. Failed attempt semantics and retryability ----------------------------------

    public function testFailedAttemptSemanticsPreserveAttemptHistory() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.recoverable', 'cap_r', function () {
            $n = $this->bump( 'recoverable' );
            if ( $n === 1 ) {
                throw new \RuntimeException( 'transient failure' );
            }

            return [ 'stage' => 2 ];
        } ) );
        $engine->closeRegistration();

        $failed = $engine->execute( $this->request( 7, [ 'cap_r' => true ] ), 'core.recoverable' );
        if ( $failed->status() !== FinancialOperationResult::STATUS_FAILED
            || $failed->errorCode() !== FinancialOperationResult::ERR_EXECUTION
            || $failed->exceptionClass() !== 'RuntimeException' ) {
            throw new \Exception( 'throwing handler must produce a structured failed result: ' . json_encode( [ $failed->status(), $failed->errorCode(), $failed->exceptionClass() ] ) );
        }
        if ( $failed->committed() ) {
            throw new \Exception( 'failed attempts must never claim success' );
        }

        // Retry with the SAME key executes again (failures do not consume
        // the key — deterministic documented choice), attempt numbering.
        $retry = $engine->execute( $this->request( 7, [ 'cap_r' => true ] ), 'core.recoverable' );
        if ( ! $retry->committed() || self::$handlerCalls['recoverable'] !== 2 || $retry->attempt() !== 2 ) {
            throw new \Exception( 'failure must be retryable with monotonic attempts: ' . json_encode( [ $retry->status(), $retry->attempt() ] ) );
        }

        // History preserved for BOTH attempts, in append order.
        $records = $engine->ledger()->recordsFor( 'core.recoverable' );
        if ( count( $records ) !== 2
            || $records[0]->status() !== FinancialOperationResult::STATUS_FAILED
            || $records[1]->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
            throw new \Exception( 'both attempts must be recorded independently' );
        }

        // The failed outcome published the failed event exactly once.
        $failedEvents = array_values( array_filter( self::$eventLog, function ( $entry ) {
            return $entry['name'] === FinancialEngine::EVENT_OPERATION_FAILED;
        } ) );
        if ( count( $failedEvents ) !== 1
            || $failedEvents[0]['payload']['status'] !== FinancialOperationResult::STATUS_FAILED ) {
            throw new \Exception( 'failed execution must publish exactly one failed event' );
        }
    }

    // ---- 11. Failure isolation ----------------------------------------------------------

    public function testFailureIsolationBetweenOperationsAndEngine() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.boom', 'cap_b', function () {
            throw new \Exception( 'kaboom' );
        } ) );
        $surface->add( new FinancialOperation( 'core.calm', 'cap_c', function () {
            return [ 'stable' => true ];
        } ) );
        $surface->add( new FinancialOperation( 'core.lies', 'cap_l', function () {
            return 'not-an-array'; // handler data-contract breach
        } ) );
        $engine->closeRegistration();

        $caps = [ 'cap_b' => true, 'cap_c' => true, 'cap_l' => true ];
        $rBoom = $engine->execute( $this->request( 7, $caps ), 'core.boom' );
        $rCalm = $engine->execute( $this->request( 7, $caps ), 'core.calm' );
        $rLies = $engine->execute( $this->request( 7, $caps ), 'core.lies' );

        if ( $rBoom->status() !== FinancialOperationResult::STATUS_FAILED ) {
            throw new \Exception( 'a throwing operation must fail alone' );
        }
        if ( ! $rCalm->committed() || $rCalm->data() !== [ 'stable' => true ] ) {
            throw new \Exception( 'an unrelated operation must commit after another operation failed' );
        }
        if ( $rLies->status() !== FinancialOperationResult::STATUS_FAILED
            || $rLies->errorCode() !== FinancialOperationResult::ERR_EXECUTION ) {
            throw new \Exception( 'a handler data-contract breach must terminal-fail, never silently partial' );
        }

        // Unknown operation → structured invalid, deterministically, and
        // recorded under the engine's UNKNOWN_OWNER marker.
        $unknown = $engine->execute( $this->request( 7, $caps ), 'core.nope' );
        if ( $unknown->status() !== FinancialOperationResult::STATUS_INVALID
            || $unknown->errorCode() !== FinancialOperationResult::ERR_INVALID_OP ) {
            throw new \Exception( 'unknown operation must be a structured invalid result' );
        }
        $unknownRecord = $engine->ledger()->recordsFor( 'core.nope' )[0];
        if ( $unknownRecord === null || $unknownRecord->owner() !== FinancialEngine::UNKNOWN_OWNER ) {
            throw new \Exception( 'unknown-op refusals must record the UNKNOWN_OWNER marker' );
        }
        $again = $engine->execute( $this->request( 7, $caps ), 'core.nope' );
        if ( $again->status() !== FinancialOperationResult::STATUS_INVALID ) {
            throw new \Exception( 'unknown-op answer must be deterministic' );
        }
    }

    // ---- 12. Pre-validation -------------------------------------------------------------

    public function testOwnerPreValidationIsEnforcedFailClosed() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation(
            'core.prevalid',
            'cap_p',
            function () {
                $this->bump( 'prevalid' );

                return [];
            },
            function ( $request ) {
                return $request->contextValue( 'amount' ) === null ? 'missing_input' : null;
            }
        ) );
        $surface->add( new FinancialOperation(
            'core.prevalidthrow',
            'cap_q',
            function () {
                return [];
            },
            function () {
                throw new \LogicException( 'validator crash' );
            }
        ) );
        $engine->closeRegistration();

        $caps = [ 'cap_p' => true, 'cap_q' => true ];

        $refused = $engine->execute( $this->request( 7, $caps ), 'core.prevalid' );
        if ( $refused->status() !== FinancialOperationResult::STATUS_INVALID
            || $refused->errorCode() !== FinancialOperationResult::ERR_INVALID_REQ
            || $refused->data()['operationErrorCode'] !== 'missing_input' ) {
            throw new \Exception( 'owner refusal must surface as invalid with the owner code: ' . json_encode( $refused->data() ) );
        }
        if ( isset( self::$handlerCalls['prevalid'] ) && self::$handlerCalls['prevalid'] !== 0 ) {
            throw new \Exception( 'a refused request must never reach the executor' );
        }

        $valid = $engine->execute( $this->request( 7, $caps, [ 'amount' => 1 ] ), 'core.prevalid' );
        if ( ! $valid->committed() ) {
            throw new \Exception( 'a request that passes pre-validation must commit' );
        }

        $crash = $engine->execute( $this->request( 7, $caps ), 'core.prevalidthrow' );
        if ( $crash->status() !== FinancialOperationResult::STATUS_INVALID
            || $crash->exceptionClass() !== 'LogicException' ) {
            throw new \Exception( 'a crashing pre-validator must be a contained invalid outcome: ' . json_encode( [ $crash->status(), $crash->exceptionClass() ] ) );
        }
    }

    // ---- 13. Structured results & data contract -----------------------------------------

    public function testResultDataContractIsStrict() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.overflow', 'cap_o', function () {
            $big = [];
            for ( $i = 0; $i < 33; $i++ ) {
                $big[ 'k' . $i ] = $i;
            }

            return $big;
        } ) );
        $surface->add( new FinancialOperation( 'core.immutable', 'cap_i', function () {
            return [ 'value' => 42 ];
        } ) );
        $engine->closeRegistration();

        // Oversized data → terminal failed (contract breach), never commit.
        $overflow = $engine->execute( $this->request( 7, [ 'cap_o' => true ] ), 'core.overflow' );
        if ( $overflow->status() !== FinancialOperationResult::STATUS_FAILED
            || $overflow->errorCode() !== FinancialOperationResult::ERR_EXECUTION ) {
            throw new \Exception( 'oversized handler data must terminal-fail: ' . json_encode( [ $overflow->status(), $overflow->errorCode() ] ) );
        }

        // Value-based results: scalar|null only.
        $immutable = $engine->execute( $this->request( 7, [ 'cap_i' => true ] ), 'core.immutable' );
        if ( ! $immutable->committed() || $immutable->data() !== [ 'value' => 42 ] ) {
            throw new \Exception( 'scalar data contracts must commit cleanly' );
        }

        // Request context strictness: object values refuse at construction.
        try {
            $this->request( 7, [], [ 'bad' => new \stdClass() ] );
            throw new \Exception( 'object context values must refuse' );
        } catch ( \InvalidArgumentException $expected ) {
            // expected.
        }
        try {
            $this->request( 7, [], [ 'x' => 1 ], 'key with space' );
            throw new \Exception( 'invalid idempotency key charset must refuse' );
        } catch ( \InvalidArgumentException $expected ) {
            // expected.
        }
        try {
            new FinancialOperationRequest( $this->identity( 7 ), array_fill_keys( array_map( function ( $i ) {
                return 'k' . $i;
            }, range( 1, 41 ) ), 1 ) );
            throw new \Exception( 'oversized context must refuse' );
        } catch ( \InvalidArgumentException $expected ) {
            // expected.
        }
    }

    // ---- 14. Historical record protection ------------------------------------------------

    public function testHistoricalRecordsAreAppendOnlyAndReadable() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.historian', 'cap_h', function () {
            return [ 'n' => $this->bump( 'hist' ) ];
        } ) );
        $engine->closeRegistration();

        // Attempt 1: denied (no cap). Attempt 2: denied again. Attempt 3:
        // committed (cap granted, keyed). Attempt 4 (same key): duplicate.
        $engine->execute( $this->request( 7, [ 'nope' => true ] ), 'core.historian' );
        $engine->execute( $this->request( 7, [ 'nope' => true ] ), 'core.historian' );
        $committed = $engine->execute( $this->request( 7, [ 'cap_h' => true ], [], 'user-key' ), 'core.historian' );
        $engine->execute( $this->request( 7, [ 'cap_h' => true ], [], 'user-key' ), 'core.historian' );

        $records = $engine->ledger()->recordsFor( 'core.historian' );
        if ( count( $records ) !== 4 ) {
            throw new \Exception( 'every attempt must be an individual record: ' . count( $records ) );
        }
        $expected = [
            FinancialOperationResult::STATUS_DENIED,
            FinancialOperationResult::STATUS_DENIED,
            FinancialOperationResult::STATUS_COMMITTED,
            FinancialOperationResult::STATUS_DUPLICATED,
        ];
        foreach ( $records as $i => $record ) {
            if ( $record->status() !== $expected[ $i ] ) {
                throw new \Exception( "record $i must be {$expected[$i]}, got {$record->status()}" );
            }
            // Attempts 1–2 share the no-key bucket (#core.historian); the
            // keyed attempts 3–4 share the 'user-key' bucket.
            $expectedAttempt = $i < 2 ? $i + 1 : $i - 1;
            if ( $record->attempt() !== $expectedAttempt ) {
                throw new \Exception( "attempt numbering must be monotonic per bucket, record $i got {$record->attempt()}" );
            }
        }
        if ( $engine->ledger()->lastSequence() !== $engine->ledger()->count()
            || $engine->ledger()->at( 0 ) !== null ) {
            throw new \Exception( 'sequences must be 1-based monotonic and gapless' );
        }
        // The committed anchor survived: repeating the key is still refused.
        if ( ! $engine->isCommitted( 'user-key' )
            || $committed->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
            throw new \Exception( 'committed anchor must survive later attempts' );
        }
        // Records keyed together are reachable together (historicity).
        if ( count( $engine->ledger()->recordsForKey( 'user-key' ) ) !== 2 ) {
            throw new \Exception( 'key-linked history must be retrievable per key' );
        }
    }

    // ---- 15. Event publishing matches terminal states ------------------------------------

    public function testEventPublishingMatchesTerminalStates() {
        $this->resetStatics();

        $engine = $this->engine();
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.evented', 'cap_e', function () {
            return [ 'done' => true ];
        } ) );
        $engine->closeRegistration();

        $commit = $engine->execute( $this->request( 7, [ 'cap_e' => true ] ), 'core.evented' );
        $deny   = $engine->execute( $this->request( 0, [] ), 'core.evented' );

        if ( ! $commit->committed() ) {
            throw new \Exception( 'setup: commit expected' );
        }

        $commitEvents = array_values( array_filter( self::$eventLog, function ( $entry ) {
            return $entry['name'] === FinancialEngine::EVENT_OPERATION_COMMITTED;
        } ) );
        if ( count( $commitEvents ) !== 1
            || $commitEvents[0]['payload']['operationId'] !== 'core.evented'
            || $commitEvents[0]['payload']['status'] !== FinancialOperationResult::STATUS_COMMITTED ) {
            throw new \Exception( 'the commit must publish exactly one committed event with a scrub-safe payload' );
        }

        $refusedEvents = array_values( array_filter( self::$eventLog, function ( $entry ) {
            return $entry['name'] === FinancialEngine::EVENT_OPERATION_REFUSED;
        } ) );
        if ( count( $refusedEvents ) !== 1 ) {
            throw new \Exception( 'the denial must publish exactly one refused event' );
        }

        // Notification summary is attached, separate, and truthful.
        $notif = $commit->notification();
        if ( ! is_array( $notif )
            || $notif[ FinancialOperationResult::NOTIFICATION_OK ] !== 1
            || $notif[ FinancialOperationResult::NOTIFICATION_FAILED ] !== 0 ) {
            throw new \Exception( 'notification summary must reflect listener outcomes only: ' . json_encode( $notif ) );
        }

        // No event channel bound: no notification field at all, everything
        // else identical (session-neutral wiring is explicit).
        $quiet = new FinancialEngine( $this->authorizer(), null, null );
        $quietSurface = $quiet->coreRegistrationSurface();
        $quietSurface->add( new FinancialOperation( 'core.quiet', 'cap_q', function () {
            return [];
        } ) );
        $quiet->closeRegistration();
        $silent = $quiet->execute( $this->request( 7, [ 'cap_q' => true ] ), 'core.quiet' );
        if ( ! $silent->committed() || $silent->notification() !== null ) {
            throw new \Exception( 'session-neutral wiring must produce a notification-free committed result' );
        }
    }

    // ---- 16. Event failure isolation ------------------------------------------------------

    public function testEventFailureNeverDowngradesTheCommit() {
        $this->resetStatics();

        // Throwing subscriber under a REAL P4.3 dispatcher (the channel
        // itself is healthy → summary reports listener failure honestly).
        $dispatcher = new EventDispatcher( new Logger( 'fin.tests' ) );
        $dispatcher->subscribe( FinancialEngine::EVENT_OPERATION_COMMITTED, function () {
            throw new \RuntimeException( 'bad listener' );
        } );
        $dispatcher->subscribe( FinancialEngine::EVENT_OPERATION_FAILED, function () {
            // silent.
        } );
        $dispatcher->subscribe( FinancialEngine::EVENT_OPERATION_REFUSED, function () {
            // silent.
        } );

        $engine = $this->engine( $dispatcher );
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.notifyfail', 'cap_f', function () {
            return [ 'keep' => true ];
        } ) );
        $engine->closeRegistration();

        $result = $engine->execute( $this->request( 7, [ 'cap_f' => true ] ), 'core.notifyfail' );

        if ( ! $result->committed() ) {
            throw new \Exception( 'a throwing listener must NOT downgrade a committed operation' );
        }
        $notif = $result->notification();
        if ( $notif === null
            || $notif[ FinancialOperationResult::NOTIFICATION_ATTEMPTED ] !== true
            || $notif[ FinancialOperationResult::NOTIFICATION_FAILED ] !== 1
            || $notif[ FinancialOperationResult::NOTIFICATION_OK ] !== 0 ) {
            throw new \Exception( 'the notification summary must carry the listener failure truthfully: ' . json_encode( $notif ) );
        }

        // The commit is STILL a historical fact in the ledger.
        $record = $engine->ledger()->recordsFor( 'core.notifyfail' )[0];
        if ( $record->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
            throw new \Exception( 'the committed record must be unaffected by the listener failure' );
        }
    }

    // ---- 17. Kernel integration (real plugin boot) ----------------------------------------

    public function testKernelIntegrationRealPluginBoot() {
        $this->resetStatics();

        $GLOBALS['sma_boot_options'] = [];
        $GLOBALS['sma_boot_hooks']   = [];
        $GLOBALS['sma_boot_role_map']    = [
            'administrator' => [
                'name'         => 'Administrator',
                'capabilities' => [ 'manage_options' => true ],
            ],
        ];
        $GLOBALS['sma_boot_role_events'] = [];

        $plugin = new \SMA\Plugin();
        $kernel = $plugin->kernel();
        $result = $kernel->boot();

        if ( ! $result->ok() || ! $result->isComplete() ) {
            throw new \Exception( 'real plugin boot must stay healthy after P4.6: ' . json_encode( [ $result->failed(), $result->blocked() ] ) );
        }

        $ids = $kernel->container()->ids();
        if ( $ids !== [
            'representative.admin', 'representative.dashboard', 'representative.products',
            'representative.ajax', 'representative.withdraw',
            'management.updateproduct', 'management.updateproductbybot',
            'adminapp.rest_api', 'adminapp.assets',
            'core.identity', 'core.access', 'core.events',
            'core.modules',
            'core.financial',
            'core.notifications',
        ] ) {
            throw new \Exception( 'core.notifications must be appended LAST as service 16: ' . json_encode( $ids ) );
        }

        $engine = $kernel->container()->get( 'core.financial' );
        if ( ! $engine instanceof FinancialEngine ) {
            throw new \Exception( 'core.financial must resolve to the Financial Engine' );
        }
        if ( $kernel->container()->get( 'core.financial' ) !== $engine ) {
            throw new \Exception( 'singleton semantics must hold for the engine' );
        }
        if ( $kernel->container()->dependencies( 'core.financial' ) !== [ 'core.access', 'core.events' ] ) {
            throw new \Exception( 'engine dependencies must be exactly the P4.2 + P4.3 ports' );
        }

        // The wired engine is EMPTY and operational (no auto-registered
        // operations; no discovery).
        if ( $engine->operationIds() !== [] || $engine->ledger()->count() !== 0 ) {
            throw new \Exception( 'the kernel-built engine must start empty' );
        }

        // Anonymous kernel context: execution there is fail-closed denied.
        $surface = $engine->coreRegistrationSurface();
        $surface->add( new FinancialOperation( 'core.kernelprobe', 'manage_options', function () {
            return [];
        } ) );
        $engine->closeRegistration();
        $probe = $engine->execute(
            new FinancialOperationRequest( new FinIdentity( 0 ), [], null ),
            'core.kernelprobe'
        );
        if ( $probe->status() !== FinancialOperationResult::STATUS_DENIED
            || $probe->errorCode() !== FinancialOperationResult::ERR_UNAUTH ) {
            throw new \Exception( 'the wired engine must fail-closed on an anonymous identity: ' . json_encode( [ $probe->status(), $probe->errorCode() ] ) );
        }
    }

    // ---- 18. Module Manager regression (real P4.5 class) -----------------------------------

    public function testModuleManagerRegressionUnchanged() {
        $this->resetStatics();

        $manager = new ModuleManager( $this->dispatcher(), null, new Logger( 'core.modules' ) );

        $module    = new FinStableModule( 'test.owner_a' );
        $registration = $manager->register( $module );
        if ( ! $registration->succeeded() ) {
            throw new \Exception( 'P4.5 registration must stay green: ' . json_encode( $registration ) );
        }

        $dup = $manager->register( new FinStableModule( 'test.owner_a' ) );
        if ( $dup->succeeded() || $dup->errorCode() !== 'duplicate_module' ) {
            throw new \Exception( 'P4.5 duplicate registration must still be refused' );
        }

        $activation = $manager->activate( 'test.owner_a' );
        if ( ! $activation->succeeded() ) {
            throw new \Exception( 'P4.5 activation must stay green: ' . json_encode( $activation ) );
        }
        $status = $manager->statusOf( 'test.owner_a' );
        if ( $status === null || $status['state'] !== ModuleLifecycle::STATE_ACTIVE ) {
            throw new \Exception( 'P4.5 status semantics must stay: ' . json_encode( $status ) );
        }

        // No cross-registration exists between engine and manager.
        if ( $manager->ids() !== [ 'test.owner_a' ] ) {
            throw new \Exception( 'no service may leak into the manager: ' . json_encode( $manager->ids() ) );
        }
    }

    // ---- 19. Contract + event system regression --------------------------------------------

    public function testContractAndEventSystemRegression() {
        $this->resetStatics();

        // Contract validator still green on a stable module manifest.
        $validator = new ContractValidator();
        $report    = $validator->validateModule( new FinStableModule( 'test.owner_a' ) );
        if ( $report === null || ! $report->isValid() || $report->errors() !== [] ) {
            throw new \Exception( 'P4.4 contract validation must stay green: ' . json_encode( $report ) );
        }

        // Event dispatcher still deterministic and duplicate-protective.
        $dispatcher = new EventDispatcher( new Logger( 'fin.tests' ) );
        $seen       = 0;
        $dispatcher->subscribe( 'core.test.financial-venue', function () use ( &$seen ) {
            $seen++;
        } );
        $res = $dispatcher->dispatch( new GenericEvent( 'core.test.financial-venue', [] ) );
        if ( ! $res->notificationSuccessful() || $seen !== 1 ) {
            throw new \Exception( 'P4.3 notification semantics must stay green' );
        }
        $sameListener = function () {
            // silent.
        };
        $dispatcher->subscribe( 'core.test.duplicated-closure', $sameListener );
        $dupThrow = false;
        try {
            $dispatcher->subscribe( 'core.test.duplicated-closure', $sameListener );
        } catch ( EventException $e ) {
            $dupThrow = true;
        }
        if ( ! $dupThrow ) {
            throw new \Exception( 'duplicate subscriber refusal must stay enforced' );
        }
    }
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Core Financial Engine tests (Phase 4.6, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( FinancialEngineTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    $name = $method->getName();
    if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== FinancialEngineTests::class ) {
        continue;
    }
    $total++;
    $tests = new FinancialEngineTests();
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
    exit( SMA_FIN_EXIT_FAILURE );
}

exit( SMA_FIN_EXIT_OK );
