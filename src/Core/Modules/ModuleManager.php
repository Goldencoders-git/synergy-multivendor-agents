<?php
/**
 * Core Module Manager (Phase 4.5).
 *
 * The first real consumer of the P4.4 contracts: mandatory Core runtime for
 * OPTIONAL work modules. Responsibilities (all pinned by tests):
 *
 *  REGISTRATION / DETERMINISTIC DISCOVERY (A): explicit manifest-derived
 *  registration gated by ContractValidator conformance (discovered→valid→
 *  registered through ModuleLifecycle typed transitions); duplicate module
 *  ids refused; NO filesystem scanning, NO dynamic code loading — modules
 *  are handed to the manager by explicit wiring, and NOTHING executes
 *  merely because metadata was seen (event-subscription deliverables are
 *  validated but not bound yet — see Limitations in the report).
 *
 *  DEPENDENCIES (B): declared via ModuleDependency. The manager builds the
 *  deterministic graph (registration order); missing references fail
 *  activation with a typed code; circular chains are detected before any
 *  hook runs; topological activation order (Kahn, registration-order
 *  stable).
 *
 *  LIFECYCLE (C): every state movement goes through
 *  ModuleLifecycle::canTransition() — no state vocabulary is invented. The
 *  P4.4 map already carries every state this runtime needs:
 *  activation runs dependency-first; deactivation dependent-first (reverse
 *  registration order). A module becomes ACTIVE only after its optional
 *  ActivationHooksInterface::activate() returned cleanly, else it goes
 *  registered→FAILED with the failure attributable (exception class only);
 *  missing dependencies put the module registered→UNAVAILABLE (recoverable
 *  through the contract's own re-validation paths later, no bespoke
 *  recovery orchestration in this phase). Repeated operations are
 *  deterministic: activate(ACTIVE) and deactivate(non-ACTIVE) are clean
 *  no-ops.
 *
 *  SERVICE REGISTRY (D): the manager owns ONE ModuleServiceRegistry
 *  implementing P4.4's ServiceRegistryInterface; a module's services are
 *  claimed ONLY inside its own registration claim (prefix `<owner>.`,
 *  `core.` reserved); the Kernel/Container internals are never exposed.
 *  Service rejection is transactional: a refused claim is rolled back so
 *  registration never half-commits.
 *
 *  EXTENSION POINTS (E): ExtensionProviderInterface tables are claimed
 *  into a globally-unique registry (conflicts refused before any state
 *  movement); event-subscription deliverables are conformance-checked via
 *  ContractValidator but NOT bound to any dispatcher in this phase (no
 *  speculative consumers; documented limitation).
 *
 *  AVAILABILITY / ISOLATION (F,G,H): statuses and availability checks are
 *  structured and attributable (ModuleOperationResult / statusOf()); an
 *  unavailable or failing module never breaks the manager, the Kernel or
 *  other modules; API/frontend metadata availability is reported for
 *  ACTIVE modules only (metadata != authorization); migration
 *  declarations are retained and validated, never executed.
 *
 * @package SMA\Core\Modules
 */

namespace SMA\Core\Modules;

use SMA\Core\Contracts\ContractValidator;
use SMA\Core\Contracts\ModuleDependency;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleLifecycle;
use SMA\Core\Logging\Logger;

final class ModuleManager {

    const OP_REGISTER   = 'register';
    const OP_ACTIVATE   = 'activate';
    const OP_DEACTIVATE = 'deactivate';

    /**
     * @var array<string, array{module: ModuleInterface, manifest: object,
     *      state: string, hooks: ActivationHooksInterface|null, order: int}>
     *      module id => record (manifest cached once per module contract).
     */
    private $records = [];

    /**
     * @var int Monotonic registration sequence (deterministic ordering base).
     */
    private $registrationSequence = 0;

    /**
     * @var ModuleServiceRegistry
     */
    private $registry;

    /**
     * @var ModuleExtensionRegistry
     */
    private $extensions;

    /**
     * @var ContractValidator
     */
    private $validator;

    /**
     * @var Logger|null Core logger ('core.modules' channel).
     */
    private $logger;

    /**
     * The injected Core event dispatcher (P4.3 contract interface) — held
     * for a future module-subscription binding phase. NOT used in this
     * phase: EventDispatcher has no unsubscribe yet (documented limitation).
     *
     * @var object|null
     */
    private $eventDispatcher;

    /**
     * @param object|null            $eventDispatcher P4.3 dispatcher-compatible instance.
     * @param ContractValidator|null $validator       Defaults to a fresh ContractValidator.
     * @param Logger|null            $logger          Optional 'core.modules' logger.
     */
    public function __construct( $eventDispatcher = null, ContractValidator $validator = null, Logger $logger = null ) {
        $this->eventDispatcher = $eventDispatcher;
        $this->validator       = $validator !== null ? $validator : new ContractValidator();
        $this->logger          = $logger;
        $this->registry        = new ModuleServiceRegistry();
        $this->extensions      = new ModuleExtensionRegistry();
    }

    // ------------------------------------------------------------------ A --

    /**
     * Explicit, deterministic module registration (no discovery side
     * effects, exactly one record per module id, ever). Order inside this
     * method is deliberate:
     *   manifest → duplicate check → contract validation →
     *   extension-point conflict pre-check (before ANY state movement) →
     *   claim-bound service registration (transactional) →
     *   typed lifecycle transitions → record commit + extension claims.
     *
     * @param ModuleInterface               $module
     * @param ActivationHooksInterface|null $hooks Optional runtime hooks.
     * @return ModuleOperationResult
     */
    public function register( ModuleInterface $module, ActivationHooksInterface $hooks = null ) {
        try {
            $manifest = $module->manifest();
        } catch ( \Throwable $e ) {
            return ModuleOperationResult::failed(
                self::OP_REGISTER,
                null,
                ModuleOperationResult::ERR_INVALID_CONTRACT,
                [ [ 'id' => '', 'outcome' => 'failed', 'errorCode' => ModuleOperationResult::ERR_INVALID_CONTRACT ] ]
            );
        }

        $moduleId = $manifest->id()->value();

        // Duplicates: the id is already claimed — deterministic refusal,
        // no partial state.
        if ( isset( $this->records[ $moduleId ] ) ) {
            return ModuleOperationResult::failed(
                self::OP_REGISTER,
                $moduleId,
                ModuleOperationResult::ERR_DUPLICATE_MODULE,
                [ [ 'id' => $moduleId, 'outcome' => 'rejected', 'errorCode' => ModuleOperationResult::ERR_DUPLICATE_MODULE ] ]
            );
        }

        $validated = $this->validator->validateModule( $module );
        if ( ! $validated->isValid() ) {
            $this->log( 'warning', sprintf( "Module '%s' registration rejected (contract)", $moduleId ), $moduleId );

            return ModuleOperationResult::failed(
                self::OP_REGISTER,
                $moduleId,
                ModuleOperationResult::ERR_INVALID_CONTRACT,
                [ [ 'id' => $moduleId, 'outcome' => 'rejected', 'errorCode' => ModuleOperationResult::ERR_INVALID_CONTRACT ] ]
            );
        }

        $ownerShort = $manifest->id()->owner();

        // Extension-point deliverable: deterministic conflict pre-check
        // BEFORE any state movement (a conflict must not half-register).
        $extensionPoints = $module->providesExtensionPoints();
        if ( $extensionPoints !== null ) {
            foreach ( $extensionPoints->extensionPoints() as $name => $callable ) {
                if ( $this->extensions->has( $name ) ) {
                    $this->log( 'warning', sprintf( "Module '%s' registration rejected (extension conflict)", $moduleId ), $moduleId );

                    return ModuleOperationResult::failed(
                        self::OP_REGISTER,
                        $moduleId,
                        ModuleOperationResult::ERR_EXTENSION_CONFLICT,
                        [ [ 'id' => $moduleId, 'outcome' => 'rejected', 'errorCode' => ModuleOperationResult::ERR_EXTENSION_CONFLICT ] ]
                    );
                }
            }
        }

        // Services deliverable: claim-bound registration, transactional —
        // a refusal converts the WHOLE registration into a structured
        // failure (claim closed, provisionally-added ids rolled back; the
        // record, extension claims and lifecycle state stay untouched).
        if ( $module->providesServices() !== null ) {
            $this->registry->openClaim( $moduleId );
            try {
                $module->providesServices()->registerServices( $this->registry );
            } catch ( RegistryDenied $e ) {
                $this->registry->rollbackOwner( $moduleId );
                $this->registry->closeClaim();

                return ModuleOperationResult::failed(
                    self::OP_REGISTER,
                    $moduleId,
                    $e->errorCode(),
                    [ [ 'id' => $moduleId, 'outcome' => 'rejected', 'errorCode' => $e->errorCode() ] ]
                );
            } catch ( \Throwable $e ) {
                $this->registry->rollbackOwner( $ownerShort );
                $this->registry->closeClaim();

                return ModuleOperationResult::failed(
                    self::OP_REGISTER,
                    $moduleId,
                    ModuleOperationResult::ERR_SERVICES_REJECTED,
                    [ [ 'id' => $moduleId, 'outcome' => 'rejected', 'errorCode' => ModuleOperationResult::ERR_SERVICES_REJECTED, 'exception' => get_class( $e ) ] ]
                );
            }
            $this->registry->closeClaim();
        }

        // Typed lifecycle transitions discovered→valid→registered. This
        // branch is unreachable with the current contract map; it exists
        // so a future contract tightening fails loudly instead of silently
        // skipping the transition gate.
        if ( ! ModuleLifecycle::canTransition( ModuleLifecycle::STATE_DISCOVERED, ModuleLifecycle::STATE_VALID )
            || ! ModuleLifecycle::canTransition( ModuleLifecycle::STATE_VALID, ModuleLifecycle::STATE_REGISTERED ) ) {
            return ModuleOperationResult::failed(
                self::OP_REGISTER,
                $moduleId,
                ModuleOperationResult::ERR_INVALID_TRANSITION
            );
        }

        $this->records[ $moduleId ] = [
            'module'   => $module,
            'manifest' => $manifest,
            'state'    => ModuleLifecycle::STATE_REGISTERED,
            'hooks'    => $hooks,
            'order'    => $this->registrationSequence++,
        ];

        // Commit the pre-checked extension claims now.
        if ( $extensionPoints !== null ) {
            foreach ( $extensionPoints->extensionPoints() as $name => $callable ) {
                $this->extensions->claim( $name, $ownerShort, $moduleId, $callable );
            }
        }

        $this->log( 'info', sprintf( "Module '%s' registered", $moduleId ), $moduleId );

        return ModuleOperationResult::ok( self::OP_REGISTER, $moduleId );
    }

    // ---------------------------------------------------------------- B/C --

    /**
     * Controlled activation: dependency-first (topological, registration-
     * order stable), each module ACTIVE only after its hooks succeeded.
     * Idempotent for already-active targets.
     *
     * @param string $moduleId
     * @return ModuleOperationResult
     */
    public function activate( $moduleId ) {
        $moduleId = (string) $moduleId;
        if ( ! isset( $this->records[ $moduleId ] ) ) {
            return ModuleOperationResult::failed( self::OP_ACTIVATE, $moduleId, ModuleOperationResult::ERR_UNKNOWN_MODULE );
        }

        // 1. Dependency closure order (Kahn over the closure, stable by
        //    registration order). Typed refusal before ANY hook runs.
        $order = $this->activationOrder( $moduleId, $chainError );
        if ( $order === null ) {
            $outcome = 'blocked';
            $preState = $this->records[ $moduleId ]['state'];
            if ( $chainError === ModuleOperationResult::ERR_MISSING_DEPENDENCY
                && ModuleLifecycle::canTransition( $preState, ModuleLifecycle::STATE_UNAVAILABLE ) ) {
                // registered→unavailable: recoverable later, accurately
                // reported, no hook ran, nothing half-activated.
                $this->records[ $moduleId ]['state'] = ModuleLifecycle::STATE_UNAVAILABLE;
                $outcome                             = 'unavailable';
                $this->log( 'warning', sprintf( "Module '%s' unavailable (missing dependency)", $moduleId ), $moduleId );
            }

            return ModuleOperationResult::failed(
                self::OP_ACTIVATE,
                $moduleId,
                $chainError,
                [ [ 'id' => $moduleId, 'outcome' => $outcome, 'errorCode' => $chainError ] ]
            );
        }

        // 2. Walk dependency-first; skip already-active; require each
        //    step's dependencies ACTIVE before it; typed per-module outcome.
        $chain = [];
        foreach ( $order as $id ) {
            $state = $this->records[ $id ]['state'];

            if ( $state === ModuleLifecycle::STATE_ACTIVE ) {
                $chain[] = [ 'id' => $id, 'outcome' => 'already-active', 'errorCode' => '' ];
                continue;
            }

            if ( ! $this->dependenciesActive( $id ) ) {
                $transitioned = false;
                if ( ModuleLifecycle::canTransition( $state, ModuleLifecycle::STATE_UNAVAILABLE ) ) {
                    $this->records[ $id ]['state'] = ModuleLifecycle::STATE_UNAVAILABLE;
                    $transitioned                  = true;
                }
                $chain[] = [
                    'id'        => $id,
                    'outcome'   => $transitioned ? 'unavailable' : 'blocked',
                    'errorCode' => ModuleOperationResult::ERR_MISSING_DEPENDENCY,
                ];
                $this->log( 'warning', sprintf( "Module '%s' unavailable (missing dependency)", $id ), $id );
                continue;
            }

            // Hooks first, contract-typed state flip only after success
            // (a module never reports ACTIVE on a failed hook run).
            if ( ! ModuleLifecycle::canTransition( $state, ModuleLifecycle::STATE_ACTIVE ) ) {
                $chain[] = [ 'id' => $id, 'outcome' => 'blocked', 'errorCode' => ModuleOperationResult::ERR_INVALID_TRANSITION ];
                continue;
            }

            $hooks = $this->records[ $id ]['hooks'];
            if ( $hooks !== null ) {
                try {
                    $hooks->activate();
                } catch ( \Throwable $e ) {
                    if ( ModuleLifecycle::canTransition( $state, ModuleLifecycle::STATE_FAILED ) ) {
                        $this->records[ $id ]['state'] = ModuleLifecycle::STATE_FAILED;
                    }
                    $chain[] = [
                        'id'        => $id,
                        'outcome'   => 'failed',
                        'errorCode' => ModuleOperationResult::ERR_ACTIVATION_FAILED,
                        'exception' => get_class( $e ),
                    ];
                    $this->log( 'error', sprintf( "Module '%s' activation failed [%s]", $id, get_class( $e ) ), $id );
                    continue;
                }
            }

            $this->records[ $id ]['state'] = ModuleLifecycle::STATE_ACTIVE;
            $chain[]                       = [ 'id' => $id, 'outcome' => 'activated', 'errorCode' => '' ];
            $this->log( 'info', sprintf( "Module '%s' activated", $id ), $id );
        }

        $target = $this->chainEntryFor( $chain, $moduleId );
        $ok     = $target !== null && in_array( $target['outcome'], [ 'activated', 'already-active' ], true );

        return new ModuleOperationResult(
            self::OP_ACTIVATE,
            $moduleId,
            $ok,
            $ok ? '' : ( $target !== null && $target['errorCode'] !== '' ? $target['errorCode'] : ModuleOperationResult::ERR_ACTIVATION_FAILED ),
            $chain
        );
    }

    /**
     * Controlled deactivation: ACTIVE dependents FIRST (reverse
     * registration order), the target last. A module whose deactivate hook
     * throws stays ACTIVE and the operation reports failure — never a
     * false success. Deactivation never deletes historical or financial
     * data; it is a runtime pause only.
     *
     * @param string $moduleId
     * @return ModuleOperationResult
     */
    public function deactivate( $moduleId ) {
        $moduleId = (string) $moduleId;
        if ( ! isset( $this->records[ $moduleId ] ) ) {
            return ModuleOperationResult::failed( self::OP_DEACTIVATE, $moduleId, ModuleOperationResult::ERR_UNKNOWN_MODULE );
        }

        $dependents = $this->activeDependents( $moduleId );

        $chain = [];
        foreach ( $dependents as $depId ) {
            $state = $this->records[ $depId ]['state'];
            if ( ! ModuleLifecycle::canTransition( $state, ModuleLifecycle::STATE_INACTIVE ) ) {
                $chain[] = [ 'id' => $depId, 'outcome' => 'blocked', 'errorCode' => ModuleOperationResult::ERR_INVALID_TRANSITION ];
                continue;
            }

            $hooks = $this->records[ $depId ]['hooks'];
            if ( $hooks !== null ) {
                try {
                    $hooks->deactivate();
                } catch ( \Throwable $e ) {
                    $chain[] = [
                        'id'        => $depId,
                        'outcome'   => 'failed',
                        'errorCode' => ModuleOperationResult::ERR_DEACTIVATION_FAILED,
                        'exception' => get_class( $e ),
                    ];
                    $this->log( 'error', sprintf( "Module '%s' deactivation failed [%s]", $depId, get_class( $e ) ), $depId );
                    continue;
                }
            }

            $this->records[ $depId ]['state'] = ModuleLifecycle::STATE_INACTIVE;
            $chain[]                          = [ 'id' => $depId, 'outcome' => 'deactivated', 'errorCode' => '' ];
            $this->log( 'info', sprintf( "Module '%s' deactivated", $depId ), $depId );
        }

        // The target only deactivates when EVERY dependent deactivated
        // cleanly (no partially-torn-down dependency graph).
        $dependentFailure = false;
        foreach ( $chain as $entry ) {
            if ( in_array( $entry['outcome'], [ 'failed', 'blocked' ], true ) ) {
                $dependentFailure = true;
            }
        }

        $state = $this->records[ $moduleId ]['state'];
        if ( $state === ModuleLifecycle::STATE_ACTIVE ) {
            if ( $dependentFailure ) {
                return ModuleOperationResult::failed(
                    self::OP_DEACTIVATE,
                    $moduleId,
                    ModuleOperationResult::ERR_DEPENDENT_BLOCK,
                    $chain
                ); // stays ACTIVE — accurate state, no false success.
            }
            if ( ! ModuleLifecycle::canTransition( $state, ModuleLifecycle::STATE_INACTIVE ) ) {
                return ModuleOperationResult::failed(
                    self::OP_DEACTIVATE,
                    $moduleId,
                    ModuleOperationResult::ERR_INVALID_TRANSITION,
                    $chain
                );
            }

            $hooks = $this->records[ $moduleId ]['hooks'];
            if ( $hooks !== null ) {
                try {
                    $hooks->deactivate();
                } catch ( \Throwable $e ) {
                    $chain[] = [
                        'id'        => $moduleId,
                        'outcome'   => 'failed',
                        'errorCode' => ModuleOperationResult::ERR_DEACTIVATION_FAILED,
                        'exception' => get_class( $e ),
                    ];
                    $this->log( 'error', sprintf( "Module '%s' deactivation failed [%s]", $moduleId, get_class( $e ) ), $moduleId );

                    return ModuleOperationResult::failed(
                        self::OP_DEACTIVATE,
                        $moduleId,
                        ModuleOperationResult::ERR_DEACTIVATION_FAILED,
                        $chain
                    ); // stays ACTIVE.
                }
            }

            $this->records[ $moduleId ]['state'] = ModuleLifecycle::STATE_INACTIVE;
            $chain[]                             = [ 'id' => $moduleId, 'outcome' => 'deactivated', 'errorCode' => '' ];
            $this->log( 'info', sprintf( "Module '%s' deactivated", $moduleId ), $moduleId );
        } else {
            // Idempotent no-op for non-active targets (deterministic).
            $chain[] = [ 'id' => $moduleId, 'outcome' => 'not-active', 'errorCode' => '' ];
        }

        return ModuleOperationResult::ok( self::OP_DEACTIVATE, $moduleId, $chain );
    }

    // ------------------------------------------------------------ F/G/H --

    /**
     * Value-free status snapshot.
     *
     * @param string $moduleId
     * @return array|null null when unknown.
     */
    public function statusOf( $moduleId ) {
        if ( ! isset( $this->records[ $moduleId ] ) ) {
            return null;
        }
        $manifest = $this->records[ $moduleId ]['manifest'];

        return [
            'state'        => $this->records[ $moduleId ]['state'],
            'version'      => $manifest->version()->major() . '.' . $manifest->version()->minor() . '.' . $manifest->version()->patch(),
            'type'         => $manifest->moduleType(),
            'dependencies' => array_map( static function ( ModuleDependency $d ) {
                return [ 'id' => $d->moduleId()->value(), 'constraint' => $d->constraint()->expression() ];
            }, $manifest->dependencies() ),
        ];
    }

    /**
     * @param string $moduleId
     * @return bool
     */
    public function isActive( $moduleId ) {
        return isset( $this->records[ $moduleId ] )
            && $this->records[ $moduleId ]['state'] === ModuleLifecycle::STATE_ACTIVE;
    }

    /**
     * Registered module ids in registration (deterministic) order.
     *
     * @return string[]
     */
    public function ids() {
        $ids = [];
        foreach ( $this->records as $id => $unused ) {
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * API-surface availability (metadata only — NOT authorization). Only
     * ACTIVE modules with declared API metadata report available; disabled
     * modules always report unavailable.
     *
     * @param string $moduleId
     * @return array{available: bool, namespace: string, routes: array}
     */
    public function apiAvailability( $moduleId ) {
        $empty = [ 'available' => false, 'namespace' => '', 'routes' => [] ];

        if ( ! isset( $this->records[ $moduleId ] )
            || $this->records[ $moduleId ]['state'] !== ModuleLifecycle::STATE_ACTIVE ) {
            return $empty;
        }

        $api = $this->records[ $moduleId ]['manifest']->api();
        if ( $api === null ) {
            return $empty;
        }

        return [
            'available' => true,
            'namespace' => $api->namespace(),
            'routes'    => $api->routes(),
        ];
    }

    /**
     * Frontend-surface availability (metadata only — NOT authorization;
     * visibility enforcement belongs to Access consumers). Disabled
     * modules always report unavailable.
     *
     * @param string $moduleId
     * @return array{available: bool, mountPoint: string, assets: array}
     */
    public function frontendAvailability( $moduleId ) {
        $empty = [ 'available' => false, 'mountPoint' => '', 'assets' => [] ];

        if ( ! isset( $this->records[ $moduleId ] )
            || $this->records[ $moduleId ]['state'] !== ModuleLifecycle::STATE_ACTIVE ) {
            return $empty;
        }

        $frontend = $this->records[ $moduleId ]['manifest']->frontend();
        if ( $frontend === null ) {
            return $empty;
        }

        return [
            'available' => true,
            'mountPoint' => $frontend->mountPoint(),
            'assets'    => $frontend->assets(),
        ];
    }

    /**
     * Migration declaration retention (H): value-free metadata accessor;
     * ownership was already validated by ContractValidator. NO migration
     * is executed anywhere in the manager.
     *
     * @param string $moduleId
     * @return array|null
     */
    public function migrationDeclaration( $moduleId ) {
        if ( ! isset( $this->records[ $moduleId ] ) ) {
            return null;
        }

        $ownership = $this->records[ $moduleId ]['manifest']->migrations();
        if ( $ownership === null ) {
            // Manifest-level declaration absent: fall back to the module's
            // migration-ownership DELIVERABLE (validator-checked), whose
            // migrationOwnership() returns the actual MigrationOwnership.
            $deliverable = $this->records[ $moduleId ]['module']->migrationOwnership();
            if ( ! $deliverable instanceof \SMA\Core\Contracts\MigratableModuleInterface ) {
                return null;
            }
            $ownership = $deliverable->migrationOwnership();
            if ( $ownership === null ) {
                return null;
            }
        }

        return [
            'dataKey'       => $ownership->dataKey(),
            'owner'         => $ownership->owner()->value(),
            'schemaVersion' => $ownership->schemaVersion()->major() . '.' . $ownership->schemaVersion()->minor() . '.' . $ownership->schemaVersion()->patch(),
        ];
    }

    /**
     * Manager-owned registry surface (for Core consumers/tests). Modules
     * only ever see the claim-bound registry during registration.
     *
     * @return ModuleServiceRegistry
     */
    public function serviceRegistry() {
        return $this->registry;
    }

    /**
     * Extension-point registry surface (for Core consumers/tests).
     *
     * @return ModuleExtensionRegistry
     */
    public function extensionRegistry() {
        return $this->extensions;
    }

    // -------------------------------------------------------- internals --

    /**
     * Topological activation order over the dependency closure of $target,
     * stable by registration order (Kahn). Returns null with a typed error
     * code when the closure references unknown modules (including the
     * target itself) or contains a cycle.
     *
     * @param string      $target
     * @param string|null $errorCode   Out-param for the failure code.
     * @return string[]|null Activation order, dependencies first.
     */
    private function activationOrder( $target, &$errorCode = null ) {
        $errorCode = null;

        // 1. Dependency closure; detect references to never-registered ids.
        $closure = [];
        $missing = [];
        $stack   = [ $target ];
        while ( $stack !== [] ) {
            $id = array_pop( $stack );
            if ( isset( $closure[ $id ] ) ) {
                continue;
            }
            if ( ! isset( $this->records[ $id ] ) ) {
                $missing[ $id ] = true;
                continue;
            }
            $closure[ $id ] = true;
            foreach ( $this->records[ $id ]['manifest']->dependencies() as $dependency ) {
                $stack[] = $dependency->moduleId()->value();
            }
        }

        if ( $missing !== [] ) {
            $errorCode = ModuleOperationResult::ERR_MISSING_DEPENDENCY;

            return null;
        }

        // 2. Deterministic node order = registration order.
        $idsByOrder = [];
        foreach ( $closure as $id => $unused ) {
            $idsByOrder[] = $id;
        }
        usort( $idsByOrder, function ( $a, $b ) {
            return $this->records[ $a ]['order'] - $this->records[ $b ]['order'];
        } );

        // 3. Adjacency: module → its dependency ids (in manifest order).
        $adjacency = [];
        foreach ( $idsByOrder as $id ) {
            $deps = [];
            foreach ( $this->records[ $id ]['manifest']->dependencies() as $dependency ) {
                $deps[] = $dependency->moduleId()->value();
            }
            $adjacency[ $id ] = $deps;
        }

        // 4. Kahn: dependencies first; ties broken by registration order.
        $indegree = [];
        foreach ( $idsByOrder as $id ) {
            $indegree[ $id ] = 0;
        }
        $outgoing = [];
        foreach ( $idsByOrder as $id ) {
            foreach ( $adjacency[ $id ] as $dep ) {
                $outgoing[ $dep ][] = $id;
                $indegree[ $id ]++;
            }
        }

        $queue = [];
        foreach ( $idsByOrder as $id ) {
            if ( $indegree[ $id ] === 0 ) {
                $queue[] = $id;
            }
        }

        $emitted = [];
        while ( $queue !== [] ) {
            $id = array_shift( $queue );
            $emitted[] = $id;
            foreach ( isset( $outgoing[ $id ] ) ? $outgoing[ $id ] : [] as $dependent ) {
                if ( --$indegree[ $dependent ] === 0 ) {
                    $queue[] = $dependent;
                }
            }
        }

        if ( count( $emitted ) !== count( $idsByOrder ) ) {
            // Some node never reached indegree 0 → cycle; attribute it to
            // the FIRST un-emitted node in registration order.
            foreach ( $idsByOrder as $id ) {
                if ( ! in_array( $id, $emitted, true ) ) {
                    $errorCode = ModuleOperationResult::ERR_CIRCULAR_DEPENDENCY;

                    return null;
                }
            }
        }

        return $emitted;
    }

    /**
     * @param array  $chain
     * @param string $id
     * @return array|null
     */
    private function chainEntryFor( array $chain, $id ) {
        foreach ( $chain as $entry ) {
            if ( $entry['id'] === $id ) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Are ALL directly-declared dependencies ACTIVE?
     *
     * @param string $id
     * @return bool
     */
    private function dependenciesActive( $id ) {
        foreach ( $this->records[ $id ]['manifest']->dependencies() as $dependency ) {
            $depId = $dependency->moduleId()->value();
            if ( ! isset( $this->records[ $depId ] )
                || $this->records[ $depId ]['state'] !== ModuleLifecycle::STATE_ACTIVE ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Direct dependents of $id that are ACTIVE, in reverse registration
     * order — the deterministic deactivation rule.
     *
     * @param string $id
     * @return string[]
     */
    private function activeDependents( $id ) {
        $dependents = [];
        foreach ( $this->records as $otherId => $record ) {
            if ( $otherId === $id ) {
                continue;
            }
            foreach ( $record['manifest']->dependencies() as $dependency ) {
                if ( $dependency->moduleId()->value() === $id ) {
                    $dependents[] = $otherId;
                    break;
                }
            }
        }

        usort( $dependents, function ( $a, $b ) {
            return $this->records[ $b ]['order'] - $this->records[ $a ]['order'];
        } );

        $out = [];
        foreach ( $dependents as $dep ) {
            if ( $this->records[ $dep ]['state'] === ModuleLifecycle::STATE_ACTIVE ) {
                $out[] = $dep;
            }
        }

        return $out;
    }

    /**
     * @param string $level
     * @param string $message
     * @param string $moduleId
     * @return void
     */
    private function log( $level, $message, $moduleId ) {
        if ( $this->logger !== null ) {
            $this->logger->log( $level, $message, [ 'module' => $moduleId ] );
        }
    }
}
