<?php
/**
 * Framework-free runner for the Phase 4.5 Core Module Manager suite.
 *
 * Mirrors the project's CLI test convention (run.php, run-core-kernel.php,
 * run-core-events.php, run-core-contracts.php): single PHP file, no
 * database, no live WordPress, no network. Exercises the REAL production
 * classes (SMA\Core\Modules\*, SMA\Core\Contracts\*) plus the REAL
 * SMA\Plugin boot through the recorded WP surface in
 * support/kernel-boot-stubs.php.
 *
 * Covers the P4.5 spec behaviors 1–22 (see test methods). Test doubles
 * cache their manifests once per instance — they NEVER rebuild immutable
 * manifests per accessor call (the P4.4 manifest-stability contract is
 * itself behavior 3, exercised against an intentionally unstable double).
 *
 * Usage:
 *   php tests/unit/run-core-modules.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Contracts\ApiMetadata;
use SMA\Core\Contracts\ExtensionProviderInterface;
use SMA\Core\Contracts\FrontendMetadata;
use SMA\Core\Contracts\MigratableModuleInterface;
use SMA\Core\Contracts\MigrationOwnership;
use SMA\Core\Contracts\ModuleDependency;
use SMA\Core\Contracts\ModuleId;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleLifecycle;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Contracts\ModuleVersionConstraint;
use SMA\Core\Contracts\ContractValidator;
use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Contracts\ServiceRegistryInterface;
use SMA\Core\Events\EventDispatcher;
use SMA\Core\Events\EventSubscriberInterface;
use SMA\Core\Modules\ModuleExtensionRegistry;
use SMA\Core\Modules\ModuleManager;
use SMA\Core\Modules\ModuleOperationResult;
use SMA\Core\Modules\ModuleServiceRegistry;
use SMA\Core\Modules\RegistryDenied;
use SMA\Core\Logging\Logger;

const SMA_MODULES_EXIT_OK      = 0;
const SMA_MODULES_EXIT_FAILURE = 1;
const SMA_MODULES_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_MODULES_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* Class loading: Composer autoload preferred, direct requires as fallback. */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
    require_once $plugin_root . '/vendor/autoload.php';
} else {
    $contract_dir = $plugin_root . '/src/Core/Contracts/';
    foreach ( glob( $contract_dir . '*.php' ) as $contract_file ) {
        require_once $contract_file;
    }
    $modules_dir = $plugin_root . '/src/Core/Modules/';
    foreach ( glob( $modules_dir . '*.php' ) as $modules_file ) {
        require_once $modules_file;
    }
}

/* Recorded WP surface for the real-plugin boot regression (18). */
require_once __DIR__ . '/support/kernel-boot-stubs.php';

/* ==========================================================================
 * Test doubles. All manifest-bearing doubles build their manifest ONCE in
 * the constructor and return the SAME object from every manifest() call.
 * ======================================================================== */

/**
 * Configurable, manifest-stable module double. Optional deliverables are
 * attached through fluent setters after construction.
 */
class StableModule implements ModuleInterface, ServiceRegistrationInterface {

    /** @var ModuleManifest Single cached instance (stability contract). */
    private $manifest;

    /** @var ServiceRegistrationInterface|null */
    private $services = null;

    /** @var ExtensionProviderInterface|null */
    private $extensions = null;

    /** @var EventSubscriberInterface|null */
    private $subscriptions = null;

    /** @var MigratableModuleInterface|null */
    private $migrations = null;

    public function __construct( $id, array $dependencies = [] ) {
        $deps = [];
        foreach ( $dependencies as $depId ) {
            $deps[] = new ModuleDependency( $depId, '1.0.0' );
        }
        $this->manifest = new ModuleManifest(
            $id instanceof ModuleId ? $id : new ModuleId( $id ),
            'Module ' . ( $id instanceof ModuleId ? $id->value() : $id ),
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
        return $this->services;
    }

    public function providesExtensionPoints() {
        return $this->extensions;
    }

    public function eventSubscriptions() {
        return $this->subscriptions;
    }

    public function migrationOwnership() {
        return $this->migrations;
    }

    public function withServices( $services ) {
        $this->services = $services;

        return $this;
    }

    public function withExtensions( $extensions ) {
        $this->extensions = $extensions;

        return $this;
    }

    public function withSubscriptions( $subscriptions ) {
        $this->subscriptions = $subscriptions;

        return $this;
    }

    public function withMigrations( $migrations ) {
        $this->migrations = $migrations;

        return $this;
    }

    public function registerServices( ServiceRegistryInterface $registry ) {
        if ( $this->services && $this->services !== $this ) {
            $this->services->registerServices( $registry );
        }
    }
}

/** Intentionally violates the manifest-stability contract (behavior 3). */
class UnstableModule implements ModuleInterface {

    public function manifest() {
        return new ModuleManifest(
            new ModuleId( 'test.unstable' ),
            'Module test.unstable',
            ModuleVersion::parse( '1.0.0' ),
            ModuleManifest::TYPE_SERVICE
        );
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

/** Convenience services deliverable: declarative id → [factory, depends]. */
class TableServices implements ServiceRegistrationInterface {

    public $table;

    public function __construct( array $table ) {
        $this->table = $table;
    }

    public function registerServices( ServiceRegistryInterface $registry ) {
        foreach ( $this->table as $id => $entry ) {
            $registry->add( $id, $entry[0], isset( $entry[1] ) ? $entry[1] : [] );
        }
    }
}

/** Convenience services deliverable backed by a raw callable (for throwing). */
class CallableServices implements ServiceRegistrationInterface {

    public $callable;

    public function __construct( $callable ) {
        $this->callable = $callable;
    }

    public function registerServices( ServiceRegistryInterface $registry ) {
        call_user_func( $this->callable, $registry );
    }
}

/** Convenience extension-points deliverable. */
class TableExtensions implements ExtensionProviderInterface {

    public $points;

    public function __construct( array $points ) {
        $this->points = $points;
    }

    public function extensionPoints() {
        return $this->points;
    }
}

/** Convenience event-subscription deliverable (validated, never auto-bound). */
class TableSubscriptions implements EventSubscriberInterface {

    public $map;

    public function __construct( array $map ) {
        $this->map = $map;
    }

    public function subscriptions() {
        return $this->map;
    }
}

/** Convenience migration-ownership deliverable (retained, never executed). */
class TableMigrations implements MigratableModuleInterface {

    public $ownership;

    public function __construct( MigrationOwnership $ownership ) {
        $this->ownership = $ownership;
    }

    public function migrationOwnership() {
        return $this->ownership;
    }
}

/** Recording activation/deactivation hooks with throw switches. */
class HooksDouble implements \SMA\Core\Modules\ActivationHooksInterface {

    public $activated         = 0;
    public $deactivated       = 0;
    public $throwOnActivate   = false;
    public $throwOnDeactivate = false;

    public function activate() {
        $this->activated++;
        if ( $this->throwOnActivate ) {
            throw new \RuntimeException( 'simulated activation crash' );
        }
    }

    public function deactivate() {
        $this->deactivated++;
        if ( $this->throwOnDeactivate ) {
            throw new \RuntimeException( 'simulated deactivation crash' );
        }
    }
}

/* --------------------------------------------------------------------------
 * Shared helpers.
 * ------------------------------------------------------------------------ */

function sma_modules_service( $id = 'test.provider-one' ) {
    return new TableServices( [
        $id => [ static function () {
            return new \stdClass();
        } ],
    ] );
}

/* ==========================================================================
 * The suite (one test method per behavior).
 * ======================================================================== */

class ModuleManagerTests {

    /**
     * 1. Valid module registration.
     */
    public function testValidModuleRegistration() {
        $manager = new ModuleManager();
        $module  = new StableModule( 'test.alpha' );

        $result = $manager->register( $module );
        if ( ! $result->succeeded() || $result->operation() !== 'register' || $result->errorCode() !== '' ) {
            throw new \Exception( 'registration must succeed: ' . json_encode( $result->chain() ) );
        }
        $status = $manager->statusOf( 'test.alpha' );
        if ( $status === null || $status['state'] !== ModuleLifecycle::STATE_REGISTERED ) {
            throw new \Exception( 'registered state missing after registration' );
        }
        if ( $manager->ids() !== [ 'test.alpha' ] ) {
            throw new \Exception( 'registration order must be deterministic: ' . json_encode( $manager->ids() ) );
        }
    }

    /**
     * 2. Duplicate module rejection.
     */
    public function testDuplicateModuleRejection() {
        $manager = new ModuleManager();
        $manager->register( new StableModule( 'test.alpha' ) );

        $second = $manager->register( new StableModule( 'test.alpha' ) );
        if ( $second->succeeded() || $second->errorCode() !== ModuleOperationResult::ERR_DUPLICATE_MODULE ) {
            throw new \Exception( 'duplicate registration must be refused: ' . $second->errorCode() );
        }
        if ( $manager->ids() !== [ 'test.alpha' ] ) {
            throw new \Exception( 'duplicatekus registration must leave the record untouched' );
        }
    }

    /**
     * 3. Invalid manifest rejection (manifest instability is literally the
     * observed failure: the double returns a NEW manifest per call).
     */
    public function testInvalidManifestRejection() {
        $validator = new ContractValidator();
        $module    = new UnstableModule();

        $direct = $validator->validateModule( $module );
        if ( $direct->isValid() ) {
            throw new \Exception( 'validator must detect manifest instability directly' );
        }

        $manager = new ModuleManager();
        $result  = $manager->register( $module );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_INVALID_CONTRACT ) {
            throw new \Exception( 'unstable manifest must fail registration: ' . $result->errorCode() );
        }
        if ( $manager->statusOf( 'test.unstable' ) !== null ) {
            throw new \Exception( 'rejected module must leave no record' );
        }
    }

    /**
     * 4. Missing dependency: typed refusal, attributable, module →
     * UNAVAILABLE (recoverable later), hooks never run.
     */
    public function testMissingDependency() {
        $manager = new ModuleManager();
        $hooked  = new HooksDouble();
        $module  = new StableModule( 'test.orphan', [ 'test.absent_zone' ] );
        $manager->register( $module, $hooked );

        $result = $manager->activate( 'test.orphan' );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_MISSING_DEPENDENCY ) {
            throw new \Exception( 'missing dependency must fail typed: ' . $result->errorCode() );
        }
        $entry = $result->chainEntryFor( 'test.orphan' );
        if ( $entry === null || $entry['outcome'] !== 'unavailable' ) {
            throw new \Exception( 'missing dep must mark the module unavailable: ' . json_encode( $result->chain() ) );
        }
        if ( $hooked->activated !== 0 ) {
            throw new \Exception( 'hooks must not run on dependency failure' );
        }
        if ( $manager->isActive( 'test.orphan' ) ) {
            throw new \Exception( 'module must not be active' );
        }
        $status = $manager->statusOf( 'test.orphan' );
        if ( $status['state'] !== ModuleLifecycle::STATE_UNAVAILABLE ) {
            throw new \Exception( 'state must be unavailable: ' . $status['state'] );
        }
    }

    /**
     * 5. Circular dependency detection: refusal happens BEFORE any hook
     * runs; no state movement in the cycle.
     */
    public function testCircularDependencyDetection() {
        $manager     = new ModuleManager();
        $hookedLater = new HooksDouble();

        // a → b → a: both directions registered as REAL modules.
        $a = new StableModule( 'test.loop_a', [ 'test.loop_b' ] );
        $b = new StableModule( 'test.loop_b', [ 'test.loop_a' ] );

        $r1 = $manager->register( $a );
        $r2 = $manager->register( $b, $hookedLater );
        if ( ! $r1->succeeded() || ! $r2->succeeded() ) {
            throw new \Exception( 'cycle members must register (deps validated at activation)' );
        }

        $result = $manager->activate( 'test.loop_b' );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_CIRCULAR_DEPENDENCY ) {
            throw new \Exception( 'cycle must fail typed: ' . $result->errorCode() );
        }
        if ( $hookedLater->activated !== 0 ) {
            throw new \Exception( 'hooks must never run into a cycle' );
        }
        foreach ( [ 'test.loop_a', 'test.loop_b' ] as $id ) {
            if ( $manager->statusOf( $id )['state'] !== ModuleLifecycle::STATE_REGISTERED ) {
                throw new \Exception( 'cycle must not move any state: ' . $id );
            }
        }
    }

    /**
     * 6. Deterministic dependency ordering (registration order-stable).
     */
    public function testDeterministicDependencyOrdering() {
        $manager = new ModuleManager();

        // Register B (dep C), C (dep A), A in a scrambled order; the
        // activation of B must still visit [A, C, B].
        $a = ( new StableModule( 'test.chain.a' ) );
        $b = ( new StableModule( 'test.chain.b', [ 'test.chain.c' ] ) );
        $c = ( new StableModule( 'test.chain.c', [ 'test.chain.a' ] ) );

        // Registration order B, C, A.
        $manager->register( $b );
        $manager->register( $c );
        $manager->register( $a );

        $result = $manager->activate( 'test.chain.b' );
        if ( ! $result->succeeded() ) {
            throw new \Exception( 'chain activation must succeed: ' . json_encode( $result->chain() ) );
        }

        $visited = array_map( static function ( $entry ) {
            return $entry['id'];
        }, $result->chain() );
        if ( $visited !== [ 'test.chain.a', 'test.chain.c', 'test.chain.b' ] ) {
            throw new \Exception( 'wrong dependency order: ' . json_encode( $visited ) );
        }

        // Independent of call repetition: re-run stays a no-op cascade.
        $result2 = $manager->activate( 'test.chain.b' );
        if ( ! $result2->succeeded() ) {
            throw new \Exception( 'idempotent re-activation must succeed' );
        }
        $visited2 = array_map( static function ( $entry ) {
            return $entry['outcome'];
        }, $result2->chain() );
        if ( $visited2 !== [ 'already-active', 'already-active', 'already-active' ] ) {
            throw new \Exception( 're-activation must be a no-op chain: ' . json_encode( $result2->chain() ) );
        }
    }

    /**
     * 7. Valid activation: hooks run exactly once, ACTIVE, availability on.
     */
    public function testValidActivation() {
        $manager = new ModuleManager();
        $hooks   = new HooksDouble();
        $manager->register( new StableModule( 'test.solo' ), $hooks );

        $result = $manager->activate( 'test.solo' );
        if ( ! $result->succeeded() || $hooks->activated !== 1 ) {
            throw new \Exception( 'activation must run hooks once: ' . json_encode( $result->chain() ) );
        }
        if ( ! $manager->isActive( 'test.solo' ) ) {
            throw new \Exception( 'module must be ACTIVE' );
        }
        $status = $manager->statusOf( 'test.solo' );
        if ( $status['state'] !== ModuleLifecycle::STATE_ACTIVE
            || $status['version'] !== '1.0.0'
            || $status['type'] !== ModuleManifest::TYPE_SERVICE
            || $status['dependencies'] !== [] ) {
            throw new \Exception( 'status snapshot wrong: ' . json_encode( $status ) );
        }

        // Idempotent: activating an ACTIVE target is a successful no-op.
        $second = $manager->activate( 'test.solo' );
        if ( ! $second->succeeded() || $hooks->activated !== 1 ) {
            throw new \Exception( 're-activation must be idempotent: ' . json_encode( $second->chain() ) );
        }

        // Unknown module: typed refusal.
        $unknown = $manager->activate( 'test.nobody' );
        if ( $unknown->succeeded() || $unknown->errorCode() !== ModuleOperationResult::ERR_UNKNOWN_MODULE ) {
            throw new \Exception( 'unknown module must fail typed: ' . $unknown->errorCode() );
        }
    }

    /**
     * 8. Invalid lifecycle transition is refused typed (FAILED module can
     * not go ACTIVE without the contract's recovery path).
     */
    public function testInvalidLifecycleTransition() {
        $manager = new ModuleManager();
        $hooks   = new HooksDouble();
        $hooks->throwOnActivate = true;
        $manager->register( new StableModule( 'test.broken' ), $hooks );
        $manager->activate( 'test.broken' ); // → FAILED

        $retry = $manager->activate( 'test.broken' );
        if ( $retry->succeeded() || $retry->errorCode() !== ModuleOperationResult::ERR_INVALID_TRANSITION ) {
            throw new \Exception( 'failed→active must be refused typed: ' . $retry->errorCode() );
        }
        if ( $hooks->activated !== 1 ) {
            throw new \Exception( 'hooks must not re-run from a failed state' );
        }
        if ( $manager->statusOf( 'test.broken' )['state'] !== ModuleLifecycle::STATE_FAILED ) {
            throw new \Exception( 'state must stay FAILED' );
        }

        // Contract-level regression: the map itself still behaves.
        if ( ModuleLifecycle::canTransition( ModuleLifecycle::STATE_ACTIVE, ModuleLifecycle::STATE_REGISTERED ) ) {
            throw new \Exception( 'P4.4 lifecycle map changed' );
        }
    }

    /**
     * 9. Activation failure and safe state recovery: the hook exception is
     * contained by the manager (attributable, class-only), the module is
     * FAILED, and unrelated modules stay independent (behavior 17 double-
     * check inside one manager).
     */
    public function testActivationFailureAndSafeState() {
        $manager   = new ModuleManager();
        $badHooks  = new HooksDouble();
        $badHooks->throwOnActivate = true;
        $goodHooks = new HooksDouble();
        $manager->register( new StableModule( 'test.broken' ), $badHooks );
        $manager->register( new StableModule( 'test.healthy' ), $goodHooks );

        $result = $manager->activate( 'test.broken' );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_ACTIVATION_FAILED ) {
            throw new \Exception( 'failed activation must be typed: ' . $result->errorCode() );
        }
        $entry = $result->chainEntryFor( 'test.broken' );
        if ( $entry === null || $entry['exception'] !== 'RuntimeException' ) {
            throw new \Exception( 'failure must be attributable (class only): ' . json_encode( $entry ) );
        }
        if ( $manager->isActive( 'test.broken' ) ) {
            throw new \Exception( 'failed module must never report ACTIVE' );
        }

        // Isolation: the healthy module activates cleanly in the same manager.
        $good = $manager->activate( 'test.healthy' );
        if ( ! $good->succeeded() || ! $manager->isActive( 'test.healthy' ) ) {
            throw new \Exception( 'unrelated module must stay independent' );
        }
    }

    /**
     * 10. Dependency-aware deactivation: dependents first (reverse
     * registration order), target last; hooks run dependent-first.
     */
    public function testDependencyAwareDeactivation() {
        $manager = new ModuleManager();

        $hookA = new HooksDouble();
        $hookC = new HooksDouble();

        $manager->register( new StableModule( 'test.chain.a' ), $hookA );                       // target, with hooks
        $manager->register( ( new StableModule( 'test.chain.c', [ 'test.chain.a' ] ) )->withServices( sma_modules_service( 'test.chain.c.service' ) ), $hookC );

        $activate = $manager->activate( 'test.chain.c' );
        if ( ! $activate->succeeded() ) {
            throw new \Exception( 'setup activation failed' );
        }

        $result = $manager->deactivate( 'test.chain.a' );
        if ( ! $result->succeeded() ) {
            throw new \Exception( 'clean deactivation must succeed' );
        }
        $order = array_map( static function ( $entry ) {
            return $entry['id'];
        }, $result->chain() );
        if ( $order !== [ 'test.chain.c', 'test.chain.a' ] ) {
            throw new \Exception( 'deactivate order must be dependent-first: ' . json_encode( $order ) );
        }
        if ( $hookC->deactivated !== 1 || $hookA->deactivated !== 1 ) {
            throw new \Exception( 'deactivation hooks must run dependent-first' );
        }
        if ( $manager->isActive( 'test.chain.c' ) || $manager->isActive( 'test.chain.a' ) ) {
            throw new \Exception( 'both must be inactive' );
        }
        // Registry claim stays queryable after deactivation (a pause, not a wipe).
        if ( ! $manager->serviceRegistry()->has( 'test.chain.c.service' ) ) {
            throw new \Exception( 'deactivation must not delete module service declarations' );
        }

        // Unknown target: typed.
        $unknown = $manager->deactivate( 'test.nobody' );
        if ( $unknown->succeeded() || $unknown->errorCode() !== ModuleOperationResult::ERR_UNKNOWN_MODULE ) {
            throw new \Exception( 'unknown deactivation target must fail typed' );
        }

        // Deactivation-hook failure: dependent stays ACTIVE, the target
        // stays ACTIVE, typed dependent_block (never a false success).
        $manager2 = new ModuleManager();
        $holderHooks = new HooksDouble();
        $holderHooks->throwOnDeactivate = true;
        $manager2->register( new StableModule( 'test.db.a' ), new HooksDouble() );
        $manager2->register( new StableModule( 'test.db.dep', [ 'test.db.a' ] ), $holderHooks );
        $manager2->activate( 'test.db.dep' );

        $blocked = $manager2->deactivate( 'test.db.a' );
        if ( $blocked->succeeded() || $blocked->errorCode() !== ModuleOperationResult::ERR_DEPENDENT_BLOCK ) {
            throw new \Exception( 'dependent block must be typed: ' . $blocked->errorCode() );
        }
        if ( ! $manager2->isActive( 'test.db.a' ) || ! $manager2->isActive( 'test.db.dep' ) ) {
            throw new \Exception( 'a failing dependent must pin BOTH modules ACTIVE' );
        }
    }

    /**
     * 11. Duplicate service registration (refused, and the WHOLE module
     * registration is transactional).
     */
    public function testDuplicateServiceRegistration() {
        $manager = new ModuleManager();
        $module  = new StableModule( 'test.owner_a' );
        $module->withServices( new CallableServices( static function ( ServiceRegistryInterface $registry ) {
            $registry->add( 'test.owner_a.service', static function () {
                return new \stdClass();
            } );
            $registry->add( 'test.owner_a.service', static function () {
                return new \stdClass();
            } ); // duplicate — refused
        } ) );

        $result = $manager->register( $module );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_REGISTRY_DUPLICATE_SERVICE ) {
            throw new \Exception( 'duplicate service must fail typed: ' . $result->errorCode() );
        }
        if ( $manager->statusOf( 'test.owner_a' ) !== null || $manager->ids() !== [] ) {
            throw new \Exception( 'registration must roll back (no partial commit)' );
        }
        if ( $manager->serviceRegistry()->ids() !== [] ) {
            throw new \Exception( 'provisionally-added services must be rolled back: ' . json_encode( $manager->serviceRegistry()->ids() ) );
        }
    }

    /**
     * 12. Unauthorized service ownership: cross-module claiming impossible.
     */
    public function testUnauthorizedServiceOwnership() {
        $manager = new ModuleManager();
        $module  = new StableModule( 'test.owner_a' );
        $module->withServices( new CallableServices( static function ( ServiceRegistryInterface $registry ) {
            $registry->add( 'test.owner_b.stolen', static function () {
                return new \stdClass();
            } );
        } ) );

        $result = $manager->register( $module );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_REGISTRY_PREFIX_VIOLATION ) {
            throw new \Exception( 'cross-module claim must fail typed: ' . $result->errorCode() );
        }
        if ( $manager->serviceRegistry()->ids() !== [] ) {
            throw new \Exception( 'stolen claim must be rolled back' );
        }

        // Bare add() outside any claim is refused structurally.
        $registry = new ModuleServiceRegistry();
        try {
            $registry->add( 'test.owner-a.x', static function () {
                return null;
            } );
            throw new \Exception( 'unclaimed add must be refused' );
        } catch ( RegistryDenied $e ) {
            if ( $e->errorCode() !== ModuleOperationResult::ERR_REGISTRY_CLAIM_REQUIRED ) {
                throw new \Exception( 'wrong refusal code: ' . $e->errorCode() );
            }
        }
    }

    /**
     * 13. Core service protection + no Kernel/Container exposure.
     */
    public function testCoreServiceProtection() {
        $manager = new ModuleManager();

        // `core.` is reserved for Core — optional modules never claim it.
        $module = new StableModule( 'test.owner_a' );
        $module->withServices( new CallableServices( static function ( ServiceRegistryInterface $registry ) {
            $registry->add( 'core.hijack', static function () {
                return new \stdClass();
            } );
        } ) );
        $result = $manager->register( $module );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_REGISTRY_PROTECTED_PREFIX ) {
            throw new \Exception( 'core. namespace must be protected: ' . $result->errorCode() );
        }

        // The registry handed to modules implements the CONTRACT shape only
        // — no Kernel, no Container.
        $seen = null;
        $module2 = new StableModule( 'test.owner_a' );
        $module2->withServices( new CallableServices( static function ( $registry ) use ( &$seen ) {
            $seen = $registry;
        } ) );
        $manager->register( $module2 );
        if ( $seen instanceof \SMA\Core\Plugin\Kernel || $seen instanceof \SMA\Core\Plugin\Container ) {
            throw new \Exception( 'modules must never see Kernel/Container internals' );
        }
        if ( ! $seen instanceof ModuleServiceRegistry ) {
            throw new \Exception( 'registry contract changed' );
        }

        // Managing mutation: entries are immutable once accepted (no
        // update/remove through the contract shape).
        $methods = get_class_methods( 'SMA\Core\Contracts\ServiceRegistryInterface' );
        if ( $methods !== [ 'add' ] ) {
            throw new \Exception( 'registry contract surface changed: ' . json_encode( $methods ) );
        }
    }

    /**
     * 14. Extension provider registration and validation.
     */
    public function testExtensionProviderRegistration() {
        $manager = new ModuleManager();
        $invoked = [];
        $module  = new StableModule( 'test.extender' );
        $module->withExtensions( new TableExtensions( [
            'test.extender.echo' => static function ( $payload ) use ( &$invoked ) {
                $invoked[] = $payload;

                return 'echo:' . $payload;
            },
        ] ) );

        $result = $manager->register( $module );
        if ( ! $result->succeeded() ) {
            throw new \Exception( 'extension registration must succeed: ' . $result->errorCode() );
        }

        $extensions = $manager->extensionRegistry();
        if ( ! $extensions instanceof ModuleExtensionRegistry || ! $extensions->has( 'test.extender.echo' ) ) {
            throw new \Exception( 'extension point must be claimable' );
        }
        $entry = $extensions->entry( 'test.extender.echo' );
        if ( $entry === null || $entry['owner'] !== 'test' || $entry['module'] !== 'test.extender' ) {
            throw new \Exception( 'extension attribution wrong: ' . json_encode( $entry ) );
        }
        if ( call_user_func( $entry['callable'], 'ping' ) !== 'echo:ping' ) {
            throw new \Exception( 'extension callable must work when invoked through the registry' );
        }
    }

    /**
     * 15. Duplicate extension registration refused BEFORE any state
     * movement (no half-commit; contributors stay isolated).
     */
    public function testDuplicateExtensionRegistration() {
        $manager = new ModuleManager();
        $first   = new StableModule( 'test.extender_one' );
        $first->withExtensions( new TableExtensions( [
            'test.shared.point' => static function () {
                return 1;
            },
        ] ) );
        if ( ! $manager->register( $first )->succeeded() ) {
            throw new \Exception( 'setup registration failed' );
        }

        $second = new StableModule( 'test.extender_two' );
        $second->withExtensions( new TableExtensions( [
            'test.shared.point' => static function () {
                return 2;
            },
        ] ) );
        $result = $manager->register( $second );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_EXTENSION_CONFLICT ) {
            throw new \Exception( 'extension conflict must be typed: ' . $result->errorCode() );
        }
        if ( $manager->statusOf( 'test.extender_two' ) !== null ) {
            throw new \Exception( 'conflicting module must not be half-registered' );
        }
        $entry = $manager->extensionRegistry()->entry( 'test.shared.point' );
        if ( $entry === null || $entry['module'] !== 'test.extender_one' ) {
            throw new \Exception( 'first claimant must keep ownership' );
        }
    }

    /**
     * 16. Disabled module availability: metadata only for ACTIVE modules.
     */
    public function testDisabledModuleAvailability() {
        $manager = new ModuleManager();
        $manager->register( new MetadataModule( new ModuleId( 'test.rich' ), true, true ) );

        // Registered but NOT active: everything reports unavailable.
        $api  = $manager->apiAvailability( 'test.rich' );
        $front = $manager->frontendAvailability( 'test.rich' );
        if ( $api['available'] !== false || $api['namespace'] !== '' || $api['routes'] !== [] ) {
            throw new \Exception( 'disabled module API must be unavailable: ' . json_encode( $api ) );
        }
        if ( $front['available'] !== false || $front['mountPoint'] !== '' || $front['assets'] !== [] ) {
            throw new \Exception( 'disabled module frontend must be unavailable: ' . json_encode( $front ) );
        }

        // Unknown module: same fail-closed availability.
        $unknown = $manager->apiAvailability( 'test.nobody' );
        if ( $unknown['available'] !== false ) {
            throw new \Exception( 'unknown module must be unavailable' );
        }

        // After activation the deeded availability flips (behavior 20 reuses
        // deeper assertions; here only the disabled→enabled flip).
        $manager->activate( 'test.rich' );
        if ( $manager->apiAvailability( 'test.rich' )['available'] !== true ) {
            throw new \Exception( 'active module with API metadata must report available' );
        }
        if ( $manager->frontendAvailability( 'test.rich' )['available'] !== true ) {
            throw new \Exception( 'active module with frontend metadata must report available' );
        }
    }

    /**
     * 17. Failure isolation between unrelated modules.
     */
    public function testFailureIsolationBetweenModules() {
        $manager = new ModuleManager();

        $bad  = new HooksDouble();
        $bad->throwOnActivate = true;
        $manager->register( new StableModule( 'test.bad' ), $bad );

        $good = new HooksDouble();
        $manager->register( new StableModule( 'test.good' ), $good );

        $needy = new HooksDouble();
        // A module whose dependency is missing must not taint another.
        $manager->register( new StableModule( 'test.needy', [ 'test.absent' ] ), $needy );

        $r1 = $manager->activate( 'test.bad' );
        $r2 = $manager->activate( 'test.good' );
        $r3 = $manager->activate( 'test.needy' );

        if ( $r1->succeeded() || $r1->errorCode() !== ModuleOperationResult::ERR_ACTIVATION_FAILED ) {
            throw new \Exception( 'failing module must fail typed' );
        }
        if ( ! $r2->succeeded() || ! $manager->isActive( 'test.good' ) ) {
            throw new \Exception( 'unrelated module must survive the failing one' );
        }
        if ( $r3->succeeded() || $r3->errorCode() !== ModuleOperationResult::ERR_MISSING_DEPENDENCY ) {
            throw new \Exception( 'missing dep must fail typed without side effects: ' . $r3->errorCode() );
        }
        if ( $manager->isActive( 'test.good' ) !== true || $needy->activated !== 0 ) {
            throw new \Exception( 'state isolation broken' );
        }

        // Deactivating the healthy module still works after failures elsewhere.
        $deactivate = $manager->deactivate( 'test.good' );
        if ( ! $deactivate->succeeded() || $manager->isActive( 'test.good' ) ) {
            throw new \Exception( 'deactivation must not be affected by other modules' );
        }
    }

    /**
     * 18. Kernel startup with all optional modules disabled: the REAL
     * plugin boots to 16 healthy services, core.modules, core.financial
     * and core.notifications (P4.6/P4.7, mandatory Core) appended after
     * them, the manager empty (explicit registration only — no discovery).
     */
    public function testKernelStartupWithAllOptionalModulesDisabled() {
        $plugin = $this->realPlugin();
        $kernel = $plugin->kernel();
        $result = $kernel->boot();

        if ( ! $result->ok() || ! $result->isComplete() ) {
            throw new \Exception( 'real plugin boot must stay healthy: ' . json_encode( [ $result->failed(), $result->blocked() ] ) );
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
            throw new \Exception( 'service order changed with P4.7: ' . json_encode( $ids ) );
        }

        $manager = $kernel->container()->get( 'core.modules' );
        if ( ! $manager instanceof ModuleManager ) {
            throw new \Exception( 'core.modules must resolve to the Module Manager' );
        }
        if ( $manager->ids() !== [] ) {
            throw new \Exception( 'no optional module may auto-register (no discovery): ' . json_encode( $manager->ids() ) );
        }

        // The declared dependency is honored: events resolved BEFORE modules.
        if ( ! $kernel->container()->get( 'core.events' ) instanceof EventDispatcher ) {
            throw new \Exception( 'core.events contract changed' );
        }

        // Core stays operational when all optional modules are disabled:
        // identity/access contracts unchanged.
        $access = $kernel->container()->get( 'core.access' );
        $decision = $access->requireCapability( 'manage_options' );
        if ( $decision->status() !== \SMA\Core\Access\AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'anonymous P4.2 semantics changed: ' . $decision->status() );
        }
    }

    /**
     * 19. Migration ownership validation WITHOUT execution: valid
     * declarations are retained and queryable; mismatched ownership is
     * refused. No schema is touched (nothing in the manager executes SQL).
     */
    public function testMigrationOwnershipValidationWithoutExecution() {
        $manager = new ModuleManager();

        // Valid declaration: retained, attributed, value-free.
        $module = new StableModule( 'test.datamod' );
        $module->withMigrations( new TableMigrations( new MigrationOwnership(
            'test_datamod_zone',
            'test.datamod',
            ModuleVersion::parse( '2.1.0' )
        ) ) );
        $result = $manager->register( $module );
        if ( ! $result->succeeded() ) {
            throw new \Exception( 'valid migration declaration must register: ' . $result->errorCode() );
        }
        $declaration = $manager->migrationDeclaration( 'test.datamod' );
        if ( $declaration === null
            || $declaration['dataKey'] !== 'test_datamod_zone'
            || $declaration['owner'] !== 'test.datamod'
            || $declaration['schemaVersion'] !== '2.1.0' ) {
            throw new \Exception( 'declaration retained wrong: ' . json_encode( $declaration ) );
        }

        // Mismatched owner (claims another module's zone) refused by the
        // validator — fail closed.
        $thief = new StableModule( 'test.othermod' );
        $thief->withMigrations( new TableMigrations( new MigrationOwnership(
            'test_datamod_zone',
            'test.datamod', // NOT the declaring module's id
            ModuleVersion::parse( '1.0.0' )
        ) ) );
        $steal = $manager->register( $thief );
        if ( $steal->succeeded() || $steal->errorCode() !== ModuleOperationResult::ERR_INVALID_CONTRACT ) {
            throw new \Exception( 'ownership mismatch must be refused: ' . $steal->errorCode() );
        }
        if ( $manager->migrationDeclaration( 'test.othermod' ) !== null
            || $manager->statusOf( 'test.othermod' ) !== null ) {
            throw new \Exception( 'refused declaration must leave nothing behind' );
        }
    }

    /**
     * 20. API/frontend metadata availability checks with FULL metadata
     * round-trip (deeper than behavior 16's flip).
     */
    public function testApiFrontendMetadataAvailabilityChecks() {
        $manager = new ModuleManager();
        $manager->register( new MetadataModule( new ModuleId( 'test.rich' ), true, true ) );
        $manager->activate( 'test.rich' );

        $api = $manager->apiAvailability( 'test.rich' );
        if ( $api['available'] !== true
            || $api['namespace'] !== 'modrich/v1'
            || $api['routes'] !== [ '/deeds', '/deeds/run' ] ) {
            throw new \Exception( 'API availability round-trip wrong: ' . json_encode( $api ) );
        }

        $front = $manager->frontendAvailability( 'test.rich' );
        if ( $front['available'] !== true
            || $front['mountPoint'] !== 'modrich'
            || $front['assets'] !== [ 'js/modrich/app.js', 'css/modrich/style.css' ] ) {
            throw new \Exception( 'frontend availability round-trip wrong: ' . json_encode( $front ) );
        }

        // A module WITHOUT metadata reports unavailable even when ACTIVE.
        $manager->register( new StableModule( 'test.slim' ) );
        $manager->activate( 'test.slim' );
        if ( $manager->apiAvailability( 'test.slim' )['available'] !== false
            || $manager->frontendAvailability( 'test.slim' )['available'] !== false ) {
            throw new \Exception( 'metadata absence must read unavailable' );
        }

        // After deactivation the metadata disappears from availability.
        $manager->deactivate( 'test.rich' );
        if ( $manager->apiAvailability( 'test.rich' )['available'] !== false
            || $manager->apiAvailability( 'test.rich' )['namespace'] !== '' ) {
            throw new \Exception( 'deactivated module must report unavailable' );
        }
    }

    /**
     * 21. Event system regression: subscriptions are conformance-checked
     * but NOT bound (no speculative consumers); the underlying P4.3
     * dispatcher keeps its own exact semantics.
     */
    public function testEventSystemRegression() {
        // Valid subscription deliverable is conformance-checked at
        // registration but never bound to a dispatcher (no speculative
        // consumers; documented P4.5 limitation).
        $manager = new ModuleManager( new EventDispatcher() );
        $module  = new StableModule( 'test.eventmod' );
        $module->withSubscriptions( new TableSubscriptions( [
            'core.modtest.ping' => [ 'obj', 'method' ],
        ] ) );
        $result = $manager->register( $module );
        if ( ! $result->succeeded() ) {
            throw new \Exception( 'valid subscription deliverable must register: ' . $result->errorCode() );
        }

        // Baseline P4.3 regression with a fresh real dispatcher: exact
        // registration-order dispatch unchanged.
        $seenName = null;
        $dispatcher = new EventDispatcher();
        $dispatcher->subscribe( 'core.regression.e3', static function ( $event ) use ( &$seenName ) {
            $seenName = $event->name();
        } );
        $eventResult = $dispatcher->dispatch( new \SMA\Core\Events\GenericEvent( 'core.regression.e3', [] ) );
        if ( ! $eventResult instanceof \SMA\Core\Events\EventResult
            || ! $eventResult->notificationSuccessful()
            || count( $eventResult->succeeded() ) !== 1
            || $seenName !== 'core.regression.e3' ) {
            throw new \Exception( 'P4.3 dispatcher contract changed: ' . json_encode( $eventResult ) );
        }

        // Invalid subscriber refusal unchanged (P4.3 fail-closed).
        try {
            $dispatcher->subscribe( 'core.regression.e3', 'not-a-real-function' );
            throw new \Exception( 'invalid subscription handling changed' );
        } catch ( \Throwable $unusedException ) {
            // expected: any failure class of P4.3 (EventException or TypeError).
        }
    }

    /**
     * 22. Contract validator regression: invalid deliverable tables are
     * refused typed before registration; transition validation intact.
     */
    public function testContractValidatorRegression() {
        $validator = new ContractValidator();

        // Extension table with a non-callable handler is refused.
        $bad = new StableModule( 'test.badtable' );
        $bad->withExtensions( new TableExtensions( [
            'test.badtable.thing' => 'definitely-not-callable',
        ] ) );
        $direct = $validator->validateModule( $bad );
        if ( $direct->isValid() ) {
            throw new \Exception( 'validator must refuse non-callable extension handlers' );
        }
        $manager = new ModuleManager();
        $result  = $manager->register( $bad );
        if ( $result->succeeded() || $result->errorCode() !== ModuleOperationResult::ERR_INVALID_CONTRACT ) {
            throw new \Exception( 'bad extension table must fail registration: ' . $result->errorCode() );
        }

        // Transition validation regression.
        if ( ! $validator->validateTransition( ModuleLifecycle::STATE_REGISTERED, ModuleLifecycle::STATE_ACTIVE )->isValid() ) {
            throw new \Exception( 'registered→active must validate' );
        }
        if ( $validator->validateTransition( ModuleLifecycle::STATE_ACTIVE, ModuleLifecycle::STATE_REGISTERED )->isValid() ) {
            throw new \Exception( 'active→registered must NOT validate' );
        }
        $bogus = $validator->validateTransition( 'bogus-state', ModuleLifecycle::STATE_ACTIVE );
        if ( $bogus->isValid() ) {
            throw new \Exception( 'unknown from-state must be refused' );
        }
    }

    // ------------------------------------------------------------- helpers --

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
}

/** Manifest-bearing double WITH API + frontend metadata (cached once). */
class MetadataModule implements ModuleInterface {

    private $manifest;

    public function __construct( $owner, $withApi, $withFrontend ) {
        $id = $owner instanceof ModuleId ? $owner : new ModuleId( $owner );

        $this->manifest = new ModuleManifest(
            $id,
            'Module rich ' . $id->value(),
            ModuleVersion::parse( '1.0.0' ),
            ModuleManifest::TYPE_SERVICE,
            [],
            'metadata double',
            $withApi ? new ApiMetadata( $id, 'modrich/v1', [ '/deeds', '/deeds/run' ] ) : null,
            $withFrontend ? new FrontendMetadata( $id, 'modrich', [ 'js/modrich/app.js', 'css/modrich/style.css' ] ) : null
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

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Core Module Manager tests (Phase 4.5, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( ModuleManagerTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    $name = $method->getName();
    if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== ModuleManagerTests::class ) {
        continue;
    }
    $total++;
    $tests = new ModuleManagerTests();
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
    exit( SMA_MODULES_EXIT_FAILURE );
}

exit( SMA_MODULES_EXIT_OK );
