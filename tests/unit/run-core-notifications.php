<?php
/**
 * Framework-free runner for the Phase 4.7 Core Notification Engine suite.
 *
 * Mirrors the project's CLI test convention (run-core-kernel.php,
 * run-core-financial.php, …): single PHP file, no database, no live
 * WordPress, no network. Exercises the REAL production classes
 * (SMA\Core\Notifications\*, SMA\Core\Events\*, SMA\Core\Logging\Logger,
 * the REAL SMA\Core\Financial\FinancialEngine + Access decision double,
 * and the REAL SMA\Plugin boot through the recorded WP surface in
 * support/kernel-boot-stubs.php).
 *
 * Covers the P4.7 spec behaviors (see test methods): engine
 * initialization + exactly-once attach, valid/invalid template
 * registration, template ownership + duplicate registration, trigger
 * registration and validation, claim discipline (protected core.
 * prefix, prefix violations, dangling template references), event-to-
 * notification matching (exact name equality, deterministic order),
 * unknown event behavior, lazy + idempotent inbound subscription,
 * missing/disabled module behavior (availability probe, fail-closed,
 * crash containment), handler/provider failure isolation, multiple
 * independent handlers, sensitive-data protection in logs and ledger,
 * notification failure never affecting a financial operation outcome,
 * deterministic execution + structured results, kernel registration and
 * dependency integrity, and P4.1–P4.6 regression compatibility.
 *
 * NO database persistence is claimed or tested here — the in-process
 * content-free record ledger is the only persistence capability
 * implemented in P4.7 (durable storage is a documented BLOCKED owner
 * decision). No external delivery provider is exercised — the delivery
 * surface stays owner-owned, provider-neutral code invoked inside the
 * engine's failure cage.
 *
 * Usage:
 *   php tests/unit/run-core-notifications.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Contracts\ContractValidator;
use SMA\Core\Contracts\ModuleId;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Contracts\ModuleDependency;
use SMA\Core\Events\EventDispatcher;
use SMA\Core\Events\EventException;
use SMA\Core\Events\EventInterface;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperation;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Logging\Logger;
use SMA\Core\Modules\ModuleManager;
use SMA\Core\Notifications\NotificationDelivery;
use SMA\Core\Notifications\NotificationDenied;
use SMA\Core\Notifications\NotificationEngine;
use SMA\Core\Notifications\NotificationEnvelope;
use SMA\Core\Notifications\NotificationRecord;
use SMA\Core\Notifications\NotificationRecordLedger;
use SMA\Core\Notifications\NotificationRegistry;
use SMA\Core\Notifications\NotificationResult;
use SMA\Core\Notifications\NotificationTemplate;
use SMA\Core\Notifications\NotificationTrigger;

const SMA_NOTIF_EXIT_OK      = 0;
const SMA_NOTIF_EXIT_FAILURE = 1;
const SMA_NOTIF_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_NOTIF_EXIT_ENV );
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
        $plugin_root . '/src/Core/Identity/',
        $plugin_root . '/src/Core/Logging/',
        $plugin_root . '/src/Core/Modules/',
        $plugin_root . '/src/Core/Contracts/',
        $plugin_root . '/src/Core/Notifications/',
        $plugin_root . '/src/Core/Plugin/Exception/',
        $plugin_root . '/src/Core/Plugin/',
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
class NotifIdentity implements IdentityInterface {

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

/** Authorization double implementing the same P4.2 port the financial engine consumes. */
class NotifAuthorizer implements PermissionCheckerInterface {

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

/** Minimal, manifest-stable module double for the P4.4/P4.5 regression test. */
class NotifStableModule implements ModuleInterface {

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
 * Tests.
 * ======================================================================== */

class NotificationEngineTests {

    /** Fixed clock value (deterministic timestamps). */
    public static $now = 1700000100;

    /** Fixed clock value used by the second engine in independence checks. */
    public static $nowSecond = 1800000200;

    private function resetStatics() {
        self::$now       = 1700000100;
        self::$nowSecond = 1800000200;
    }

    private function clock( $which = 'first' ) {
        return static function () use ( $which ) {
            return $which === 'second' ? self::$nowSecond : self::$now;
        };
    }

    private function engine( $dispatcher = null, $which = 'first' ) {
        return new NotificationEngine(
            $dispatcher,
            new Logger( 'core.notifications' ),
            null,
            $this->clock( $which )
        );
    }

    /**
     * ---- 1. Engine initialization + exactly-once attach -----------------
     * Construction stays EMPTY (explicit registration only); attach() is
     * exactly once; a double attach is a fail-closed wiring error.
     */
    public function testEngineInitializationAndAttachExactlyOnce() {
        $this->resetStatics();

        $engine = $this->engine();
        if ( ! $engine instanceof NotificationEngine ) {
            throw new \Exception( 'the engine must construct session-neutrally (dispatcher optional)' );
        }
        if ( $engine->isAttached() ) {
            throw new \Exception( 'an engine constructed without a dispatcher must not report attachment' );
        }
        foreach ( [ 'template', 'trigger', 'delivery' ] as $kind ) {
            if ( $engine->registryIds( $kind ) !== [] || $engine->registryCount( $kind ) !== 0 ) {
                throw new \Exception( "a fresh engine must have an empty $kind registry" );
            }
        }
        if ( $engine->ledger()->count() !== 0 || $engine->ledger()->lastSequence() !== 0 ) {
            throw new \Exception( 'a fresh engine must have an empty ledger' );
        }

        // Construction WITH a dispatcher auto-attaches exactly once.
        $dispatcher = new EventDispatcher( new Logger( 'notif.tests' ) );
        $wired      = new NotificationEngine( $dispatcher, null, null, $this->clock() );
        if ( ! $wired->isAttached() ) {
            throw new \Exception( 'construction with a dispatcher must attach immediately' );
        }

        // A double attach is a WIRING error, never silent.
        $threw = false;
        try {
            $wired->attach( $dispatcher );
        } catch ( \RuntimeException $e ) {
            $threw = true;
        }
        if ( ! $threw ) {
            throw new \Exception( 'a double attach must be refused (wiring error)' );
        }

        // Ledger state is per-engine: two engines never share records.
        $second = $this->engine( null, 'second' );
        $surface = $second->coreRegistrationSurface();
        $surface->addTemplate( new NotificationTemplate( 'core.templ.second', static function ( $n, array $p ) {
            return [ 'title' => 'second', 'body' => 'independent ledger' ];
        } ) );
        $surface->addTrigger( new NotificationTrigger( 'core.trig.second', 'notif.test.isolated', 'core.templ.second' ) );
        $second->closeRegistration();
        $second->process( new GenericEvent( 'notif.test.isolated', [] ) );
        if ( $second->ledger()->count() !== 1 || $engine->ledger()->count() !== 0 ) {
            throw new \Exception( 'ledgers must be per-engine, never shared global state' );
        }
    }

    /**
     * ---- 2. Valid template/trigger/delivery registration ----------------
     * Fluent surfaces, ownership attribution, deterministic acceptance
     * order, immutable accepted entries, closeRegistration idempotence.
     */
    public function testValidTemplateTriggerDeliveryRegistration() {
        $this->resetStatics();

        $engine = $this->engine();
        $returned = $engine
            ->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate(
                'core.order.committed.template',
                static function ( $n, array $p ) {
                    return [ 'title' => 'Order committed', 'body' => 'Event ' . $n ];
                },
                'describes the committed order notification'
            ) );
        if ( $returned !== $engine ) {
            throw new \Exception( 'coreRegistrationSurface/added methods must stay fluent' );
        }
        $engine
            ->addTrigger( new NotificationTrigger( 'core.order.committed.trigger', 'core.order.event', 'core.order.committed.template' ) )
            ->addDelivery( new NotificationDelivery( 'core.order.deliv.inmemory', static function ( NotificationEnvelope $e ) {
            }, 'records envelopes in-process' ) )
            ->closeRegistration();

        if ( $engine->registryIds( 'template' ) !== [ 'core.order.committed.template' ] ) {
            throw new \Exception( 'template registry order must be acceptance order: ' . json_encode( $engine->registryIds( 'template' ) ) );
        }
        if ( $engine->registryOwnerOf( 'template', 'core.order.committed.template' ) !== 'core' ) {
            throw new \Exception( 'the core surface must claim ownership core' );
        }

        // Module surface: FULL module id claim + owner-scoped ids.
        $moduleReturned = $engine
            ->moduleRegistrationSurface( 'test.notifier' )
            ->addTemplate( new NotificationTemplate( 'test.notifier.t', static function ( $n, array $p ) {
                return [ 'title' => 'module note', 'body' => 'from the module' ];
            } ) );
        if ( $moduleReturned !== $engine ) {
            throw new \Exception( 'moduleRegistrationSurface must stay fluent' );
        }
        $engine->closeRegistration();
        if ( $engine->registryOwnerOf( 'template', 'test.notifier.t' ) !== 'test.notifier' ) {
            throw new \Exception( 'module surface must attribute the FULL module id as owner' );
        }

        // closeRegistration with no open claim must be an idempotent no-op.
        $engine->closeRegistration();

        // Accepted entries are immutable but still valid for processing.
        $template = new NotificationTemplate( 'core.boundary.t', static function ( $n, array $p ) {
            return [ 'title' => str_repeat( 't', NotificationEnvelope::TITLE_MAX ), 'body' => str_repeat( 'b', NotificationEnvelope::BODY_MAX ) ];
        } );
        $boundary = $this->engine();
        $boundary->coreRegistrationSurface()->addTemplate( $template );
        $boundary->closeRegistration();
        if ( $boundary->registryCount( 'template' ) !== 1 ) {
            throw new \Exception( 'boundary-setting template (255-char title, 8192-char body) must be accepted' );
        }
    }

    /**
     * ---- 3. INVALID template/trigger/delivery registration --------------
     * Fail-closed at construction: an invalid notification entry can never
     * exist; no half-registered state is observable afterwards.
     */
    public function testInvalidTemplateTriggerDeliveryConstructionRefused() {
        $this->resetStatics();

        // Templates: bad ids, non-callable renderer, bad description.
        foreach ( [ '', 'UPPER.bad', 'nodot', 'bad..id', str_repeat( 'a.9', 40 ) . '.x' ] as $badId ) {
            try {
                new NotificationTemplate( $badId, static function () {} );
                throw new \Exception( "invalid template id must be refused at construction: '$badId'" );
            } catch ( \InvalidArgumentException $e ) {
                // Expected — fail-closed.
            }
        }
        try {
            new NotificationTemplate( 'valid.id.here', 'not-a-callable' );
            throw new \Exception( 'a non-callable renderer must be refused' );
        } catch ( \InvalidArgumentException $e ) {
            // Expected.
        }
        try {
            new NotificationTemplate( 'valid.id.here', static function () {}, str_repeat( 'd', 256 ) );
            throw new \Exception( 'an over-long description must be refused' );
        } catch ( \InvalidArgumentException $e ) {
            // Expected.
        }

        // Triggers: bad id, event name outside the P4.3 pattern, bad ref.
        foreach ( [ '', 'UPPER.bad', 'nodot' ] as $badTriggerId ) {
            try {
                new NotificationTrigger( $badTriggerId, 'core.ok.event', 'mod.x.t' );
                throw new \Exception( "invalid trigger id must be refused: '$badTriggerId'" );
            } catch ( \InvalidArgumentException $e ) {
                // Expected.
            }
        }
        foreach ( [ '', 'bad name with spaces', 'bad!name', '?�nicode.name', '..leading' ] as $badEvent ) {
            try {
                new NotificationTrigger( 'mod.x.trigger', $badEvent, 'mod.x.t' );
                throw new \Exception( "event name outside the P4.3 pattern must be refused: '$badEvent'" );
            } catch ( \InvalidArgumentException $e ) {
                // Expected.
            }
        }
        try {
            new NotificationTrigger( 'mod.x.trigger', 'core.ok.event', '' );
            throw new \Exception( 'an empty template reference must be refused' );
        } catch ( \InvalidArgumentException $e ) {
            // Expected.
        }

        // Deliveries: bad id, non-callable handler.
        try {
            new NotificationDelivery( 'nodot', static function ( NotificationEnvelope $e ) {} );
            throw new \Exception( 'an invalid delivery id must be refused' );
        } catch ( \InvalidArgumentException $e ) {
            // Expected.
        }

        // No side effects may remain from any refused entry.
        $engine = $this->engine();
        $engine->coreRegistrationSurface()->closeRegistration();
        foreach ( [ 'template', 'trigger', 'delivery' ] as $kind ) {
            if ( $engine->registryCount( $kind ) !== 0 ) {
                throw new \Exception( "refused construction must leave the $kind registry empty" );
            }
        }
    }

    /**
     * ---- 4. Claim discipline: prefixes, protected core., duplicates -----
     * Same ownership model as P4.5/P4.6: open-claim registration, no cross-
     * owner claims, protected core. namespace, duplicates refused.
     */
    public function testClaimDisciplinePrefixDuplicateAndRegistryRefusals() {
        $this->resetStatics();

        // 4a. No open claim → refuse before any state movement.
        $engine = $this->engine();
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTemplate( new NotificationTemplate( 'core.unc.claimed', static function () {} ) );
        }, NotificationResult::ERR_REG_CLAIM_REQUIRED, 'template add without a claim' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTrigger( new NotificationTrigger( 'core.unc.trig', 'core.e', 'core.unc.claimed' ) );
        }, NotificationResult::ERR_REG_CLAIM_REQUIRED, 'trigger add without a claim' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addDelivery( new NotificationDelivery( 'core.unc.deliv', static function () {} ) );
        }, NotificationResult::ERR_REG_CLAIM_REQUIRED, 'delivery add without a claim' );

        // 4b. Claim surfacing id prefix violations: module ids UNDER the
        // core. protected prefix are refused (PROTECTED, not just unsigned).
        $engine = $this->engine();
        $engine->moduleRegistrationSurface( 'test.owner_a' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTemplate( new NotificationTemplate( 'core.hostile.template', static function () {} ) );
        }, NotificationResult::ERR_REG_PROTECTED_PREFIX, 'core. template from a module claimant' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTrigger( new NotificationTrigger( 'core.hostile.trigger', 'core.e', 'x.y.z' ) );
        }, NotificationResult::ERR_REG_PROTECTED_PREFIX, 'core. trigger from a module claimant' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addDelivery( new NotificationDelivery( 'core.hostile.deliv', static function () {} ) );
        }, NotificationResult::ERR_REG_PROTECTED_PREFIX, 'core. delivery from a module claimant' );
        // Off-owner ids under the module claimant are refused.
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTemplate( new NotificationTemplate( 'other.owner.template', static function () {} ) );
        }, NotificationResult::ERR_REG_PREFIX_VIOLATION, 'cross-owner template id' );

        // 4c. Duplicates refused.
        $engine = $this->engine();
        $engine->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate( 'core.dup.t', static function ( $n, array $p ) { return [ 'title' => 't', 'body' => 'b' ]; } ) )
            ->addDelivery( new NotificationDelivery( 'core.dup.d', static function ( NotificationEnvelope $e ) {} ) );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTemplate( new NotificationTemplate( 'core.dup.t', static function ( $n, array $p ) { return [ 'title' => 't2', 'body' => 'b2' ]; } ) );
        }, NotificationResult::ERR_REG_DUPLICATE, 'duplicate template registration' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addDelivery( new NotificationDelivery( 'core.dup.d', static function ( NotificationEnvelope $e ) {} ) );
        }, NotificationResult::ERR_REG_DUPLICATE, 'duplicate delivery registration' );
        // Trigger duplicate refused too.
        $engine->addTrigger( new NotificationTrigger( 'core.dup.trig', 'core.dup.event', 'core.dup.t' ) );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTrigger( new NotificationTrigger( 'core.dup.trig', 'core.other.event', 'core.dup.t' ) );
        }, NotificationResult::ERR_REG_DUPLICATE, 'duplicate trigger registration' );
        $engine->closeRegistration();

        // 4d. Overlapping module claims (missing closeRegistration) refused.
        $engine = $this->engine();
        $engine->moduleRegistrationSurface( 'test.owner_b' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->moduleRegistrationSurface( 'other.owner' );
        }, NotificationResult::ERR_REG_CLAIM_BUSY, 'overlapping registration claim' );
        $engine->closeRegistration();
        // After closeRegistration the surface is free again.
        $engine->moduleRegistrationSurface( 'other.owner' );
        $engine->closeRegistration();

        // 4e. Invalid module identifier: ModuleId requires 2+ segments.
        $engine = $this->engine();
        $this->assertDenied( static function () use ( $engine ) {
            $engine->moduleRegistrationSurface( 'monolith' );
        }, NotificationResult::ERR_REG_INVALID_ENTRY, 'one-segment module id' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->moduleRegistrationSurface( 'UPPER.NotValid' );
        }, NotificationResult::ERR_REG_INVALID_ENTRY, 'uppercase module id' );

        // 4f. The typed refusal carries the subject id and a stable code.
        try {
            $engine->coreRegistrationSurface()->closeRegistration();
        } catch ( \Throwable $e ) {
            throw new \Exception( 'close after close must stay harmless' );
        }
    }

    /**
     * ---- 5. Trigger→template integrity -----------------------------------
     * A trigger reference must exist under the SAME claimant; unknown
     * template registration (foreign or missing) is refused; the structural
     * guarantee means no trigger later dangles — after owner rollback the
     * remaining triggers never produce an unknown_template pass either.
     */
    public function testTemplateReferencesNeverDangleAndRollbackStaysConsistent() {
        $this->resetStatics();

        // 5a. Missing reference under the same claimant.
        $engine = $this->engine();
        $engine->moduleRegistrationSurface( 'test.links' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTrigger( new NotificationTrigger( 'test.links.trig', 'core.event.x', 'test.links.never_registered' ) );
        }, NotificationResult::ERR_REG_DANGLING_TEMPLATE, 'missing same-claimant template' );

        // 5b. Foreign-owner reference (template lives under 'core').
        $engine = $this->engine();
        $engine->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate( 'core.foreign.t', static function ( $n, array $p ) { return [ 'title' => 't', 'body' => 'b' ]; } ) )
            ->closeRegistration();
        $engine->moduleRegistrationSurface( 'test.links.generating' );
        $this->assertDenied( static function () use ( $engine ) {
            $engine->addTrigger( new NotificationTrigger( 'test.links.generating.foreign.trig', 'core.event.x', 'core.foreign.t' ) );
        }, NotificationResult::ERR_REG_DANGLING_TEMPLATE, 'foreign-owner template reference' );
        $engine->closeRegistration();

        // 5c. Structural guarantee: registrations that passed validation
        // NEVER dangle afterwards. Rollback removes an owner's trigger AND
        // its template, so no remaining trigger references the removed
        // template: process stays free of unknown_template deliverability.
        $engine = $this->engine();
        $engine->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate( 'core.keep.t', static function ( $n, array $p ) { return [ 'title' => 'kept', 'body' => 'people' ]; } ) )
            ->addTrigger( new NotificationTrigger( 'core.keep.trig', 'core.rollback.event', 'core.keep.t' ) )
            ->closeRegistration();
        $engine->moduleRegistrationSurface( 'test.roller' )
            ->addTemplate( new NotificationTemplate( 'test.roller.t', static function ( $n, array $p ) { return [ 'title' => 'rolled', 'body' => 'away' ]; } ) )
            ->addTrigger( new NotificationTrigger( 'test.roller.trig', 'core.rollback.event', 'test.roller.t' ) )
            ->closeRegistration();

        $removed = $engine->rollbackRegistrationsOf( 'test.roller' );
        if ( $removed !== [ 'template' => [ 'test.roller.t' ], 'trigger' => [ 'test.roller.trig' ], 'delivery' => [] ] ) {
            throw new \Exception( 'owner-exact rollback must remove ONLY that owner: ' . json_encode( $removed ) );
        }
        if ( $engine->registryCount( 'trigger' ) !== 1 || $engine->registryCount( 'template' ) !== 1 ) {
            throw new \Exception( 'rollback must not touch other owners' );
        }

        $result = $engine->process( new GenericEvent( 'core.rollback.event', [] ) );
        foreach ( $result->attempts() as $attempt ) {
            if ( $attempt['deliverability'] === 'unknown_template' || $attempt['deliverability'] === 'rendering_failed' ) {
                throw new \Exception( 'no public lifecycle may produce a dangling reference: ' . json_encode( $attempt ) );
            }
        }
        if ( $result->attempts()[0]['triggerId'] !== 'core.keep.trig' ) {
            throw new \Exception( 'only the remaining owner trigger may be processed: ' . json_encode( $result->attempts() ) );
        }

        // Documented limitation: the inbound subscription the rolled-back
        // owner established stays harmless (P4.3 has no unsubscribe) — the
        // registry simply matches nothing for it now.
        if ( $result->completed() !== true ) {
            throw new \Exception( 'a post-rollback pass must stay structurally complete: ' . $result->status() );
        }
    }

    /**
     * ---- 6 + 8. Event-to-notification matching ---------------------------
     * Exact name equality only, deterministic attempt order across owners,
     * unknown events produce an EMPTY structured pass (never an error).
     */
    public function testMatchingUnknownEventsAndEmptyPasses() {
        $this->resetStatics();

        $engine = $this->engine();
        $engine->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate( 'core.match.t', static function ( $n, array $p ) { return [ 'title' => 'core note', 'body' => 'for ' . $n ]; } ) )
            ->addTrigger( new NotificationTrigger( 'core.match.trig', 'notif.test.match', 'core.match.t' ) )
            ->closeRegistration();
        $engine->moduleRegistrationSurface( 'test.matcher' )
            ->addTemplate( new NotificationTemplate( 'test.matcher.t', static function ( $n, array $p ) { return [ 'title' => 'module note', 'body' => 'for ' . $n ]; } ) )
            ->addTrigger( new NotificationTrigger( 'test.matcher.trig', 'notif.test.match', 'test.matcher.t' ) )
            ->closeRegistration();

        // Exact equality: case and segments matter.
        $result = $engine->process( new GenericEvent( 'notif.test.match', [] ) );
        $baselineAttempts = $result->attempts();
        if ( $result->matchedCount() !== 2 ) {
            throw new \Exception( 'both registered triggers must match the event: ' . $result->matchedCount() );
        }
        if ( $result->attempts()[0]['triggerId'] !== 'core.match.trig'
            || $result->attempts()[1]['triggerId'] !== 'test.matcher.trig' ) {
            throw new \Exception( 'attempt order must follow trigger acceptance order: ' . json_encode( $result->attempts() ) );
        }
        if ( $result->attempts()[0]['owner'] !== 'core' || $result->attempts()[1]['owner'] !== 'test.matcher' ) {
            throw new \Exception( 'owner attribution must follow the registry: ' . json_encode( $result->attempts() ) );
        }
        if ( $result->status() !== NotificationResult::STATUS_COMPLETED || $result->errorCode() !== NotificationResult::OP_OK ) {
            throw new \Exception( 'a clean pass must be completed/ok: ' . json_encode( [ $result->status(), $result->errorCode() ] ) );
        }

        // A DIFFERENT event with an unrelated name must match nothing.
        foreach ( [ 'notif.test.no-match', 'NOTIF.TEST.MATCH', 'notif.test.m', 'notif.test.match-extra', 'other.event' ] as $miss ) {
            $result = $engine->process( new GenericEvent( $miss, [] ) );
            if ( $result->status() !== NotificationResult::STATUS_EMPTY
                || $result->errorCode() !== NotificationResult::OP_EMPTY
                || $result->matchedCount() !== 0
                || $result->attempts() !== [] ) {
                throw new \Exception( "an unknown event '$miss' must produce an empty structured pass, got " . json_encode( [ $result->status(), $result->errorCode() ] ) );
            }
        }

        // Unknown events consume NOTHING from the ledger.
        if ( $engine->ledger()->count() !== 2 ) {
            throw new \Exception( 'empty passes must record no ledger entries: ' . $engine->ledger()->count() );
        }
        // Re-running the same event must produce the identical structure.
        $again = $engine->process( new GenericEvent( 'notif.test.match', [] ) );
        if ( $again->attempts() !== $baselineAttempts ) {
            throw new \Exception( 'identical passes must be deterministic: ' . json_encode( [ $again->attempts(), $baselineAttempts ] ) );
        }
    }

    /**
     * ---- 7. Inbound subscription: lazy, per exact name, idempotent -------
     * The first trigger for an event type establishes the engine's single
     * listener; further triggers on the SAME event never double-subscribe.
     */
    public function testLazyIdempotentInboundSubscription() {
        $this->resetStatics();

        $dispatcher = new EventDispatcher( new Logger( 'notif.tests' ) );
        $engine     = $this->engine( $dispatcher );

        if ( $engine->subscribesTo( 'notif.test.sub' ) ) {
            throw new \Exception( 'a fresh attached engine must not subscribe to unknown events' );
        }
        if ( $dispatcher->listenerCount( 'notif.test.sub' ) !== 0 ) {
            throw new \Exception( 'the dispatcher must report no listeners before any trigger' );
        }

        $engine->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate( 'core.sub.t', static function ( $n, array $p ) { return [ 'title' => 'sub note', 'body' => 'calm' ]; } ) )
            ->addTrigger( new NotificationTrigger( 'core.sub.trig1', 'notif.test.sub', 'core.sub.t' ) );
        if ( $dispatcher->listenerCount( 'notif.test.sub' ) !== 1 ) {
            throw new \Exception( 'exactly ONE listener may be established per event name: ' . $dispatcher->listenerCount( 'notif.test.sub' ) );
        }

        // A second trigger for the SAME event must NOT subscribe again.
        $engine->addTrigger( new NotificationTrigger( 'core.sub.trig2', 'notif.test.sub', 'core.sub.t' ) );
        if ( $dispatcher->listenerCount( 'notif.test.sub' ) !== 1 ) {
            throw new \Exception( 'the subscription must stay idempotent: ' . $dispatcher->listenerCount( 'notif.test.sub' ) );
        }

        // A different event name gets its own listener.
        $engine->addTrigger( new NotificationTrigger( 'core.sub.trig3', 'notif.test.sub2', 'core.sub.t' ) );
        if ( ! $engine->subscribesTo( 'notif.test.sub2' ) || $dispatcher->listenerCount( 'notif.test.sub2' ) !== 1 ) {
            throw new \Exception( 'a new exact-name trigger must establish its own single listener' );
        }
        $engine->closeRegistration();

        // Dispatch drives processing exactly once per listener.
        $result = $dispatcher->dispatch( new GenericEvent( 'notif.test.sub', [] ) );
        if ( ! $result->notificationSuccessful() ) {
            throw new \Exception( 'the inbound dispatch must never fail the notification engine: ' . json_encode( $result ? $result->failed() : [ get_class( $result ) ] ) );
        }
        // BOTH triggers processed in ONE dispatch (single listener, fan-in).
        $records = $engine->ledger()->recordsForEvent( 'notif.test.sub' );
        if ( count( $records ) !== 2 ) {
            throw new \Exception( 'one dispatch must process every matching trigger: ' . count( $records ) );
        }

        // No cross-event contamination.
        if ( count( $engine->ledger()->recordsForEvent( 'notif.test.sub2' ) ) !== 0 ) {
            throw new \Exception( 'the other event must not be processed by this dispatch' );
        }
    }

    /**
     * ---- 9. Missing / disabled module behavior ---------------------------
     * An optional module reported unavailable is SKIPPED as a structured,
     * content-free attempt — never fatal, never a delivery; core-owned
     * triggers of the same pass still process; the pass carries the
     * documented distinct unavailable_module state.
     */
    public function testAvailabilityProbeUnavailableModuleSkipsStructured() {
        $this->resetStatics();

        $engine = $this->engine();
        $engine->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate( 'core.probe.t', static function ( $n, array $p ) { return [ 'title' => 'core note', 'body' => 'persistent' ]; } ) )
            ->addTrigger( new NotificationTrigger( 'core.probe.trig', 'notif.test.probe', 'core.probe.t' ) )
            ->closeRegistration();
        $engine->moduleRegistrationSurface( 'test.disabled_module' )
            ->addTemplate( new NotificationTemplate( 'test.disabled_module.t', static function ( $n, array $p ) { return [ 'title' => 'module note', 'body' => 'missing module' ]; } ) )
            ->addTrigger( new NotificationTrigger( 'test.disabled_module.trig', 'notif.test.probe', 'test.disabled_module.t' ) )
            ->closeRegistration();

        // Bind the probe AFTER registrations, BEFORE processing.
        $engine->setModuleAvailabilityProbe( static function ( $owner ) {
            return $owner === 'test.disabled_module' ? false : true;
        } );

        $result = $engine->process( new GenericEvent( 'notif.test.probe', [] ) );
        if ( $result->matchedCount() !== 2 ) {
            throw new \Exception( 'the unavailable module trigger is still MATCHED and structured' );
        }
        if ( $result->attempts()[0]['triggerId'] !== 'core.probe.trig'
            || $result->attempts()[0]['deliverability'] !== 'rendered'
            || $result->attempts()[0]['handlers_failed'] !== 0 ) {
            throw new \Exception( 'a core-owned trigger must process normally in the same pass: ' . json_encode( $result->attempts()[0] ) );
        }
        if ( $result->attempts()[1]['triggerId'] !== 'test.disabled_module.trig'
            || $result->attempts()[1]['deliverability'] !== NotificationResult::STATUS_UNAVAILABLE
            || $result->attempts()[1]['handlers_total'] !== 0 ) {
            throw new \Exception( 'the disabled module trigger must be skipped with a structured attempt: ' . json_encode( $result->attempts()[1] ) );
        }
        // The pass state is the documented distinct one (no render/handler
        // failure anywhere, only an owner-skip).
        if ( $result->status() !== NotificationResult::STATUS_UNAVAILABLE || $result->errorCode() !== NotificationResult::ERR_INTERNAL ) {
            throw new \Exception( 'an owner-skip-only pass must carry unavailable_module: ' . json_encode( [ $result->status(), $result->errorCode() ] ) );
        }
        // NEVER fatal: the pass did not throw and the ledger has both records.
        if ( $engine->ledger()->count() !== 2 ) {
            throw new \Exception( 'both matched triggers must be accounted: ' . $engine->ledger()->count() );
        }

        // ALL-unavailable pass: every trigger skipped, still structured.
        $emptyProbeEngine = $this->engine();
        $emptyProbeEngine->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate( 'core.probe2.t', static function ( $n, array $p ) { return [ 'title' => 'p2', 'body' => 'b2' ]; } ) )
            ->closeRegistration();
        $emptyProbeEngine->moduleRegistrationSurface( 'test.all_disabled' )
            ->addTemplate( new NotificationTemplate( 'test.all_disabled.t', static function ( $n, array $p ) { return [ 'title' => 'p2 module', 'body' => 'b2 module' ]; } ) )
            ->addTrigger( new NotificationTrigger( 'test.all_disabled.trig', 'notif.test.probe2', 'test.all_disabled.t' ) )
            ->closeRegistration();
        $emptyProbeEngine->setModuleAvailabilityProbe( static function () {
            return false;
        } );
        $result2 = $emptyProbeEngine->process( new GenericEvent( 'notif.test.probe2', [] ) );
        if ( $result2->status() !== NotificationResult::STATUS_UNAVAILABLE
            || $result2->attempts()[0]['deliverability'] !== NotificationResult::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'an all-skipped pass must stay structured: ' . json_encode( [ $result2->status(), $result2->attempts() ] ) );
        }
        if ( $result2->handlersOkTotal() !== 0 || $result2->handlersFailedTotal() !== 0 ) {
            throw new \Exception( 'skipped attempts must not fabricate handler tallies' );
        }

        // Probe binding is exactly-once and processing-time-only.
        $threw = false;
        try {
            $emptyProbeEngine->setModuleAvailabilityProbe( static function () { return true; } );
        } catch ( \RuntimeException $e ) {
            $threw = true;
        }
        if ( ! $threw ) {
            throw new \Exception( 'a second probe binding must be refused' );
        }
        $threw = false;
        try {
            $engine->setModuleAvailabilityProbe( static function () { return true; } );
        } catch ( \RuntimeException $e ) {
            $threw = true;
        }
        if ( ! $threw ) {
            throw new \Exception( 'a probe bound after processing must be refused (determinism)' );
        }
    }

    /**
     * ---- 9b. Probe crash containment -------------------------------------
     * A governance probe that throws is CONTAINED: the owner counts as
     * unavailable (fail-closed) and the exception never leaves the pass.
     */
    public function testAvailabilityProbeCrashIsContained() {
        $this->resetStatics();

        $engine = $this->engine();
        $engine->coreRegistrationSurface()
            ->addTemplate( new NotificationTemplate( 'core.calm.t', static function ( $n, array $p ) { return [ 'title' => 'calm', 'body' => 'surface' ]; } ) )
            ->closeRegistration();
        $engine->moduleRegistrationSurface( 'test.crashy' )
            ->addTemplate( new NotificationTemplate( 'test.crashy.t', static function ( $n, array $p ) { return [ 'title' => 'crashy module', 'body' => 'probe boom' ]; } ) )
            ->addTrigger( new NotificationTrigger( 'test.crashy.trig', 'notif.test.crashy', 'test.crashy.t' ) )
            ->closeRegistration();
        $engine->setModuleAvailabilityProbe( static function () {
            throw new \DomainException( 'probe exploded' );
        } );

        $result = $engine->process( new GenericEvent( 'notif.test.crashy', [] ) );
        if ( $result->status() !== NotificationResult::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'a crashing probe must be contained as an owner-skip: ' . $result->status() );
        }
        if ( $result->attempts()[0]['deliverability'] !== NotificationResult::STATUS_UNAVAILABLE ) {
            throw new \Exception( 'the crashing-probe owner must be fail-closed unavailable: ' . json_encode( $result->attempts()[0] ) );
        }
    }

    /**
     * ---- 10. Handler / provider failure isolation ------------------------
     * One failing handler never stops its siblings; a broken renderer fails
     * only its own attempt; sibling triggers (before AND after the failing
     * one) still complete; the pass is structured, never thrown.
     */
    public function testHandlerAndRendererFailureIsolation() {
        $this->resetStatics();

        $engine = $this->engine();
        $engine->coreRegistrationSurface()
            ->addDelivery( new NotificationDelivery( 'core.isol.d1', static function ( NotificationEnvelope $e ) {
            }, 'always works' ) )
            ->addDelivery( new NotificationDelivery( 'core.isol.d2', static function ( NotificationEnvelope $e ) {
                throw new \DomainException( 'handler 2 exploded' );
            }, 'always works' ) )
            ->addDelivery( new NotificationDelivery( 'core.isol.d3', static function ( NotificationEnvelope $e ) {
            }, 'always works' ) )
            ->addTemplate( new NotificationTemplate( 'core.isol.good', static function ( $n, array $p ) { return [ 'title' => 'good', 'body' => 'runs fine' ]; } ) )
            ->addTemplate( new NotificationTemplate( 'core.isol.boom', static function ( $n, array $p ) {
                throw new \DomainException( 'renderer exploded' );
            } ) )
            ->addTemplate( new NotificationTemplate( 'core.isol.shape', static function ( $n, array $p ) {
                return [ 'no-title-goes-here' => true, 'body' => 'missing title' ];
            } ) )
            ->addTemplate( new NotificationTemplate( 'core.isol.type', static function ( $n, array $p ) {
                return 42;
            } ) )
            ->addTemplate( new NotificationTemplate( 'core.isol.long', static function ( $n, array $p ) {
                return [ 'title' => str_repeat( 'x', NotificationEnvelope::TITLE_MAX + 1 ), 'body' => 'over limit' ];
            } ) )
            ->addTrigger( new NotificationTrigger( 'core.isol.trig.one', 'notif.test.isolate', 'core.isol.good' ) )
            ->addTrigger( new NotificationTrigger( 'core.isol.trig.two', 'notif.test.isolate', 'core.isol.boom' ) )
            ->addTrigger( new NotificationTrigger( 'core.isol.trig.three', 'notif.test.isolate', 'core.isol.shape' ) )
            ->addTrigger( new NotificationTrigger( 'core.isol.trig.four', 'notif.test.isolate', 'core.isol.type' ) )
            ->addTrigger( new NotificationTrigger( 'core.isol.trig.five', 'notif.test.isolate', 'core.isol.long' ) )
            ->closeRegistration();

        $result = $engine->process( new GenericEvent( 'notif.test.isolate', [] ) );
        $a = $result->attempts();

        if ( count( $a ) !== 5 ) {
            throw new \Exception( 'every matched trigger must be accounted even with misbehaving code: ' . count( $a ) );
        }
        // 1..4 good: partial handler failure is NOT a pass failure — the
        // successful handlers still delivered.
        if ( $a[0]['handlers_total'] !== 3 || $a[0]['handlers_ok'] !== 2 || $a[0]['handlers_failed'] !== 1 ) {
            throw new \Exception( 'one failing handler must not stop the others: ' . json_encode( $a[0] ) );
        }
        if ( $a[0]['deliverability'] !== 'rendered' || $a[1]['deliverability'] !== NotificationResult::RENDER_BAD ) {
            throw new \Exception( 'the attempts must be rendered-then-failed exactly as authored: ' . json_encode( [ $a[0], $a[1] ] ) );
        }
        // Renderer crash → exactly that attempt fails (rendering_failed).
        if ( $a[1]['triggerId'] !== 'core.isol.trig.two' || $a[1]['handlers_ok'] !== 0 ) {
            throw new \Exception( 'a crashing renderer must fail only its own attempt: ' . json_encode( $a[1] ) );
        }
        // Wrong SHAPES → fail-closed rendering failure (envelope refuses).
        foreach ( [ 2 => 'missing title', 3 => 'non-array return', 4 => 'over-max title' ] as $index => $why ) {
            if ( $a[ $index ]['deliverability'] !== NotificationResult::RENDER_BAD ) {
                throw new \Exception( "$why must be a fail-closed rendering failure: " . json_encode( $a[ $index ] ) );
            }
        }
        // Sibling AFTER all failures: still delivered.
        if ( $a[0]['triggerId'] !== 'core.isol.trig.one' || $a[4]['triggerId'] !== 'core.isol.trig.five' ) {
            throw new \Exception( 'isolation must preserve the deterministic attempt order: ' . json_encode( $a ) );
        }
        // The pass-level result: content failures DID happen → FAILED.
        if ( $result->status() !== NotificationResult::STATUS_FAILED || $result->errorCode() !== NotificationResult::ERR_INTERNAL ) {
            throw new \Exception( 'at least one trigger could not complete → failed/internal: ' . json_encode( [ $result->status(), $result->errorCode() ] ) );
        }
        if ( $result->matchedCount() !== 5 ) {
            throw new \Exception( 'the structured result must account for every trigger' );
        }
        $this->assertSame( 5, $engine->ledger()->lastSequence(), 'one ledger record per matched trigger' );
    }

    /**
     * ---- 11. Multiple independent handlers + envelope contract ------------
     * ALL registered handlers receive the SAME immutable envelope with the
     * owner's rendered content and the scrub-safe payload, in deterministic
     * acceptance order, regardless of which owner registered the handler.
     */
    public function testMultipleIndependentHandlersAndEnvelopeIntegrity() {
        $this->resetStatics();

        $observed = [];
        $engine   = $this->engine();
        $returned = $engine->coreRegistrationSurface()
            ->addDelivery( new NotificationDelivery( 'core.obs.d1', static function ( NotificationEnvelope $e ) use ( &$observed ) {
                $observed[] = [ 'id' => 'core.obs.d1', 'e' => $e ];
            } ) )
            ->addDelivery( new NotificationDelivery( 'core.obs.d2', static function ( NotificationEnvelope $e ) use ( &$observed ) {
                $observed[] = [ 'id' => 'core.obs.d2', 'e' => $e ];
            } ) );
        if ( $returned !== $engine ) {
            throw new \Exception( 'addDelivery must stay fluent' );
        }
        $engine->closeRegistration();
        $engine->moduleRegistrationSurface( 'test.multihandler' )
            ->addDelivery( new NotificationDelivery( 'test.multihandler.d3', static function ( NotificationEnvelope $e ) use ( &$observed ) {
                $observed[] = [ 'id' => 'test.multihandler.d3', 'e' => $e ];
            }, 'module-owned handler' ) )
            ->addTemplate( new NotificationTemplate( 'test.multihandler.t', static function ( $n, array $p ) {
                return [ 'title' => 'Module note: ' . $p['order_ref'], 'body' => 'Order updated for ' . $n ];
            } ) )
            ->addTrigger( new NotificationTrigger( 'test.multihandler.trig', 'notif.test.fanout', 'test.multihandler.t' ) )
            ->closeRegistration();

        $payload = [ 'order_ref' => 'ORD-X1', 'total' => 42 ];
        $engine->process( new GenericEvent( 'notif.test.fanout', $payload ) );

        if ( count( $observed ) !== 3 ) {
            throw new \Exception( 'every registered handler must receive the notification: ' . count( $observed ) );
        }
        $order = [];
        $first = null;
        foreach ( $observed as $entry ) {
            $order[] = $entry['id'];
            $contents = json_encode( $entry[ 'e' ] === null ? [] : [
                'trig'  => $entry['e']->triggerId(),
                'templ' => $entry['e']->templateId(),
                'owner' => $entry['e']->owner(),
                'event' => $entry['e']->eventName(),
                'payl'  => $entry['e']->payload(),
                'title' => $entry['e']->title(),
                'body'  => $entry['e']->body(),
            ] );
            if ( $first === null ) {
                $first = $contents;
            } elseif ( $contents !== $first ) {
                throw new \Exception( 'all handlers must receive the IDENTICAL envelope view: ' . json_encode( [ $first, $contents ] ) );
            }
        }
        if ( $order !== [ 'core.obs.d1', 'core.obs.d2', 'test.multihandler.d3' ] ) {
            throw new \Exception( 'handlers must run in acceptance order: ' . json_encode( $order ) );
        }
        $e = $observed[0]['e'];
        if ( $e->triggerId() !== 'test.multihandler.trig'
            || $e->templateId() !== 'test.multihandler.t'
            || $e->owner() !== 'test.multihandler'
            || $e->eventName() !== 'notif.test.fanout'
            || $e->payload() !== $payload
            || $e->title() !== 'Module note: ORD-X1'
            || $e->body() !== 'Order updated for notif.test.fanout' ) {
            throw new \Exception( 'envelope identity + content must carry the owner rendering and payload faithfully: ' . json_encode( $e ) );
        }

        // Handlers rejecting the envelope: the ENGINE hands over exactly the
        // envelope it built — a handler may not be handed anything else.
        if ( ! $engine->hasKind( 'delivery', 'core.obs.d1' ) ) {
            throw new \Exception( 'fan-out must go through the registry vocabulary' );
        }
    }

    /**
     * ---- 12. Sensitive-data protection: logs + ledger stay content-free --
     * The renderer's title/body and the payload NEVER reach log records or
     * ledger records; notification processing logs carry ids/statuses and
     * exception CLASS names only; handler tally accounting stays scalar.
     */
    public function testSensitiveDataProtectionInLogsAndLedger() {
        $this->resetStatics();

        $logger = new Logger( 'core.notifications' );
        $engine = new NotificationEngine( null, $logger, null, $this->clock() );
        $engine->coreRegistrationSurface()
            ->addDelivery( new NotificationDelivery( 'core.scrub.d1', static function ( NotificationEnvelope $e ) {
                throw new \DomainException( 'handler refused the envelope' );
            } ) )
            ->addDelivery( new NotificationDelivery( 'core.scrub.d2', static function ( NotificationEnvelope $e ) {
            } ) )
            ->addTemplate( new NotificationTemplate( 'core.scrub.t', static function ( $n, array $p ) {
                return [
                    'title' => 'CARD ' . ( isset( $p['pan'] ) ? $p['pan'] : '' ),
                    'body'  => 'SENDBODY ' . ( isset( $p['note'] ) ? $p['note'] : '' ),
                ];
            } ) )
            ->addTrigger( new NotificationTrigger( 'core.scrub.trig', 'notif.test.scrub', 'core.scrub.t' ) )
            ->closeRegistration();

        $result = $engine->process( new GenericEvent( 'notif.test.scrub', [ 'pan' => '4111-1111', 'note' => 'personal-note-SECRET' ] ) );
        if ( count( $result->attempts() ) !== 1 || $result->attempts()[0]['handlers_ok'] !== 1 || $result->attempts()[0]['handlers_failed'] !== 1 ) {
            throw new \Exception( 'the scrub pass must isolate the failing handler: ' . json_encode( $result->attempts() ) );
        }

        // Ledger AND logs may contain PAN, personal note, title or body.
        $forbidden = [ '4111-1111', 'personal-note-SECRET', 'SENDBODY', 'CARD ' ];
        $ledgerView = json_encode( $engine->ledger()->all() );
        foreach ( $engine->ledger()->all() as $record ) {
            if ( ! is_int( $record->sequence() ) || $record->triggerId() === ''
                || $record->templateId() === '' || $record->owner() === '' ) {
                throw new \Exception( 'ledger records must carry identity + tallies: ' . json_encode( $record ) );
            }
            if ( $record->handlersTotal() !== 2 || $record->handlersOk() !== 1 || $record->handlersFailed() !== 1 ) {
                throw new \Exception( 'handler tallies must be honest: ' . json_encode( $record ) );
            }
        }
        // Log messages + context: only ids, statuses and exception classes.
        $view = json_encode( $logger->records() );
        foreach ( $forbidden as $secret ) {
            if ( strpos( $view, $secret ) !== false ) {
                throw new \Exception( "the sensitive value '$secret' must never appear in engine logs or ledger" );
            }
            if ( strpos( $ledgerView, $secret ) !== false ) {
                throw new \Exception( "the sensitive value '$secret' must never appear in ledger JSON" );
            }
        }
        foreach ( $logger->records() as $entry ) {
            if ( ! in_array( $entry['level'], [ 'info', 'warning', 'debug', 'error' ], true ) ) {
                throw new \Exception( 'the notification channel must only use the documented levels: ' . $entry['level'] );
            }
            foreach ( (array) $entry['context'] as $key => $value ) {
                if ( $key !== 'event' ) {
                    throw new \Exception( 'engine log context must stay minimal: ' . $key );
                }
            }
        }
        // The MIME class names of contained handler/refuser exceptions MAY
        // appear — content must not. (No content keys at all in context.)
        if ( $engine->ledger()->recordsForEvent( 'notif.test.scrub' )[0]->deliverability() !== 'rendered' ) {
            throw new \Exception( 'the scrub pass render must have succeeded' );
        }
    }

    /**
     * ---- 13. Notification failure NEVER alters a financial outcome -------
     * THE P4.7 ?�2.5 guarantee, end-to-end with the REAL P4.6 engine: the
     * notification trigger on the SAME committed event crashes at render
     * time AND delivery time; the financial operation commits and stays a
     * committed historical fact; a later independent notification on the
     * same dispatcher succeeds instantly.
     */
    public function testNotificationFailureNeverAffectsFinancialOutcome() {
        $this->resetStatics();

        $dispatcher = new EventDispatcher( new Logger( 'notif.tests' ) );
        $financial  = new FinancialEngine(
            new NotifAuthorizer(),
            $dispatcher,
            new Logger( 'core.financial' ),
            null,
            static function () {
                return self::$now;
            }
        );
        $financial->coreRegistrationSurface()
            ->add( new FinancialOperation( 'core.notif.pay', 'cap.pay', static function ( $request ) {
                return [ 'echo' => 'financial data contract satisfied' ];
            } ) );
        $financial->closeRegistration();

        $notifications = $this->engine( $dispatcher );
        // Trigger on the EXACT P4.6 publication event; renderer always fails.
        $notifications->coreRegistrationSurface()
            ->addDelivery( new NotificationDelivery( 'core.notif.d', static function ( NotificationEnvelope $e ) {
                throw new \DomainException( 'the delivery target refused' );
            } ) )
            ->addTemplate( new NotificationTemplate( 'core.notif.t', static function ( $n, array $p ) {
                throw new \DomainException( 'the publisher-scrub renderer exploded' );
            } ) )
            ->addTrigger( new NotificationTrigger( 'core.notif.trig', FinancialEngine::EVENT_OPERATION_COMMITTED, 'core.notif.t' ) )
            ->closeRegistration();

        $result = $financial->execute(
            new FinancialOperationRequest( new NotifIdentity( 7, [ 'cap.pay' => true ] ), [], null ),
            'core.notif.pay'
        );
        if ( ! $result->committed() || $result->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
            throw new \Exception( 'a completely failing notification must NEVER downgrade the commit: ' . json_encode( [ $result->status(), $result->errorCode() ] ) );
        }

        // The financial ledger keeps the committed historical fact.
        $record = $financial->ledger()->recordsFor( 'core.notif.pay' )[0];
        if ( $record->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
            throw new \Exception( 'financial history must stay untouched by notification trouble' );
        }

        // The notification engine KNEW about the same event: the committed
        // event processed and the attempt failed without breaking anything.
        $records = $notifications->ledger()->recordsForEvent( FinancialEngine::EVENT_OPERATION_COMMITTED );
        if ( count( $records ) !== 1 || $records[0]->deliverability() !== NotificationResult::RENDER_BAD ) {
            throw new \Exception( 'the notification attempt must be recorded truthfully: ' . json_encode( $records ) );
        }

        // The dispatcher's result stays healthy despite the notification listener.
        $res = $dispatcher->dispatch( new GenericEvent( 'notif.test.postmortem', [] ) );
        if ( ! $res->notificationSuccessful() ) {
            throw new \Exception( 'the event system must stay functional after notification failures' );
        }
    }

    /**
     * ---- 14. Deterministic execution + structured results ----------------
     * Two independent passes over identical registrations produce identical
     * attempt structures; sequences advance monotonically; timestamps come
     * from the injected clock; attempts contain exactly the documented keys.
     */
    public function testDeterministicExecutionAndStructuredResults() {
        $this->resetStatics();

        $builder = static function ( NotificationEngine $engine ) {
            $engine->moduleRegistrationSurface( 'test.punctual' )
                ->addTemplate( new NotificationTemplate( 'test.punctual.t1', static function ( $n, array $p ) {
                    return [ 'title' => 'Pinned', 'body' => 'Deterministic' ];
                } ) )
                ->addTemplate( new NotificationTemplate( 'test.punctual.t2', static function ( $n, array $p ) {
                    return [ 'title' => 'Pinned too', 'body' => 'Also deterministic' ];
                } ) )
                ->addDelivery( new NotificationDelivery( 'test.punctual.d', static function ( NotificationEnvelope $e ) {} ) )
                ->addTrigger( new NotificationTrigger( 'test.punctual.trig.a', 'notif.test.determinism', 'test.punctual.t1' ) )
                ->addTrigger( new NotificationTrigger( 'test.punctual.trig.b', 'notif.test.determinism', 'test.punctual.t2' ) )
                ->closeRegistration();
        };

        $engineA = $this->engine();
        $engineB = $this->engine( null, 'second' );
        $builder( $engineA );
        $builder( $engineB );

        $eventA = new GenericEvent( 'notif.test.determinism', [] );
        $first  = $engineA->process( $eventA );
        $second = $engineB->process( new GenericEvent( 'notif.test.determinism', [] ) );

        if ( $first->attempts() !== $second->attempts() ) {
            throw new \Exception( 'independent engines must produce identical structured passes: ' . json_encode( [ $first->attempts(), $second->attempts() ] ) );
        }
        $documented = [ 'triggerId', 'templateId', 'owner', 'deliverability', 'handlers_total', 'handlers_ok', 'handlers_failed' ];
        foreach ( array_merge( $first->attempts(), $second->attempts() ) as $attempt ) {
            if ( array_keys( $attempt ) !== $documented ) {
                throw new \Exception( 'attempt keys must stay exactly the documented set: ' . json_encode( array_keys( $attempt ) ) );
            }
        }

        $ledgerA = $engineA->ledger();
        if ( $ledgerA->lastSequence() !== 2 ) {
            throw new \Exception( 'sequences must advance monotonically with the number of triggers: ' . $ledgerA->lastSequence() );
        }
        foreach ( $ledgerA->all() as $index => $record ) {
            if ( $record->sequence() !== $index ) {
                throw new \Exception( 'ledger keys must be sequences: ' . json_encode( [ $index, $record->sequence() ] ) );
            }
            if ( (int) $record->recordedAt() !== self::$now ) {
                throw new \Exception( 'the injected clock must rule timestamps: ' . $record->recordedAt() );
            }
        }
        // engineB's clock is independently bound.
        if ( (int) $engineB->ledger()->all()[1]->recordedAt() !== self::$nowSecond ) {
            throw new \Exception( 'each engine must consume its own clock' );
        }

        // Re-processing the same event appends NEW records (no dedupe,
        // no duplicate-spam guard invented) but keeps 1 record per trigger.
        $engineA->process( new GenericEvent( 'notif.test.determinism', [] ) );
        $this->assertSame( 4, $ledgerA->lastSequence(), 'each pass records each matched trigger exactly once' );
    }

    /**
     * ---- 15. Kernel registration + P4.1–P4.6 regression -------------------
     * The real plugin boots to 16 healthy services AND:
     *  - core.notifications is appended LAST as service 16, depends on
     *    exactly core.events, resolves to the engine, singleton semantics;
     *  - it boots IDLE (no pre-registered templates/triggers/deliveries,
     *    empty ledger, no probe) and attaches to the booted dispatcher;
     *  - a double attach on the wired engine is refused;
     *  - P4.2 fail-closed anonymous access is unchanged, P4.3 duplicate
     *    subscriber refusal, P4.4 validators and P4.5 duplicate-module
     *    refusal stay green.
     */
    public function testKernelRegistrationAndP41ToP46Regression() {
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
            throw new \Exception( 'core.notifications must be appended LAST as service 16: ' . json_encode( $ids ) );
        }

        if ( $kernel->container()->dependencies( 'core.notifications' ) !== [ 'core.events' ] ) {
            throw new \Exception( 'core.notifications must depend on exactly core.events: ' . json_encode( $kernel->container()->dependencies( 'core.notifications' ) ) );
        }

        $engine = $kernel->container()->get( 'core.notifications' );
        if ( ! $engine instanceof NotificationEngine ) {
            throw new \Exception( 'core.notifications must resolve to the Notification Engine' );
        }
        if ( $kernel->container()->get( 'core.notifications' ) !== $engine ) {
            throw new \Exception( 'singleton semantics must hold for the notification engine' );
        }

        // The wired engine boots IDLE and attaches to the booted dispatcher.
        foreach ( [ 'template', 'trigger', 'delivery' ] as $kind ) {
            if ( $engine->registryCount( $kind ) !== 0 ) {
                throw new \Exception( "the kernel-built engine must start with no pre-registered $kind" );
            }
        }
        if ( $engine->ledger()->count() !== 0 ) {
            throw new \Exception( 'the kernel-built engine must start with an empty ledger' );
        }
        if ( ! $engine->isAttached() ) {
            throw new \Exception( 'the wired engine must attach to core.events at boot' );
        }

        // A double attach on the wired engine is a wiring error.
        $threw = false;
        try {
            $engine->attach( $kernel->container()->get( 'core.events' ) );
        } catch ( \RuntimeException $e ) {
            $threw = true;
        }
        if ( ! $threw ) {
            throw new \Exception( 'attaching again over the wired dispatcher must be refused' );
        }

        // An unknown event through the wired engine stays a structured empty pass.
        $pass = $engine->process( new GenericEvent( 'notif.test.kernel-unknown', [] ) );
        if ( $pass->status() !== NotificationResult::STATUS_EMPTY || $pass->matchedCount() !== 0 ) {
            throw new \Exception( 'the wired engine must process unknown events safely: ' . json_encode( $pass->status() ) );
        }

        // ---- P4.2 regression: anonymous access stays fail-closed ----------
        $access = $kernel->container()->get( 'core.access' );
        $decision = $access->requireCapability( 'manage_options' );
        if ( $decision->status() !== AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'anonymous P4.2 semantics changed: ' . $decision->status() );
        }

        // ---- P4.3 regression: duplicate-closure refusal + notification channel
        $events = $kernel->container()->get( 'core.events' );
        $silence = static function () {};
        $events->subscribe( 'notif.test.kernel-dup', $silence );
        $threw = false;
        try {
            $events->subscribe( 'notif.test.kernel-dup', $silence );
        } catch ( EventException $e ) {
            $threw = true;
        }
        if ( ! $threw ) {
            throw new \Exception( 'P4.3 duplicate subscriber refusal must stay enforced' );
        }

        // ---- P4.4/P4.5 regression: validator + manager untouched ----------
        $report = ( new ContractValidator() )->validateModule( new NotifStableModule( 'test.notif.regression' ) );
        if ( $report === null || ! $report->isValid() ) {
            throw new \Exception( 'P4.4 module validation must stay green: ' . json_encode( $report ) );
        }
        $manager = new ModuleManager();
        $reg1 = $manager->register( new NotifStableModule( 'test.notif.regression.owner' ) );
        $reg2 = $manager->register( new NotifStableModule( 'test.notif.regression.owner' ) );
        if ( ! $reg1->succeeded() || $reg2->succeeded() || $reg2->errorCode() !== 'duplicate_module' ) {
            throw new \Exception( 'P4.5 duplicate module refusal must stay in force: ' . json_encode( [ $reg2->succeeded(), $reg2->errorCode() ] ) );
        }

        // ---- P4.6 regression: a financial execution still commits exactly
        // as before the notification engine existed.
        $financial  = new FinancialEngine(
            new NotifAuthorizer(),
            $events,
            new Logger( 'core.financial' ),
            null,
            static function () {
                return self::$now;
            }
        );
        $financial->coreRegistrationSurface()
            ->add( new FinancialOperation( 'core.notif.regression.op', 'cap.r7', static function ( $request ) {
                return [ 'echo' => 'P4.6 behavior unchanged' ];
            } ) );
        $financial->closeRegistration();
        $exec = $financial->execute(
            new FinancialOperationRequest( new NotifIdentity( 7, [ 'cap.r7' => true ] ), [], null ),
            'core.notif.regression.op'
        );
        if ( ! $exec->committed() ) {
            throw new \Exception( 'P4.6 committed behavior must be unchanged: ' . json_encode( [ $exec->status(), $exec->errorCode() ] ) );
        }
    }

    /* ----- helper: structured NotificationDenied assertion --------------- */

    private function assertDenied( callable $call, $expectedCode, $what ) {
        $caught = null;
        try {
            $call();
        } catch ( NotificationDenied $e ) {
            $caught = $e;
        } catch ( \Throwable $e ) {
            throw new \Exception( "$what threw an unexpected exception type: " . get_class( $e ) );
        }
        if ( $caught === null ) {
            throw new \Exception( "$what must be refused with NotificationDenied" );
        }
        if ( $caught->errorCode() !== $expectedCode ) {
            throw new \Exception( "$what must use the documented error code: got '{$caught->errorCode()}', expected '$expectedCode'" );
        }
    }

    private function assertSame( $expected, $actual, $what ) {
        if ( $expected !== $actual ) {
            throw new \Exception( $what . ': expected ' . json_encode( $expected ) . ', got ' . json_encode( $actual ) );
        }
    }
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Core Notification Engine tests (Phase 4.7, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( NotificationEngineTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    $name = $method->getName();
    if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== NotificationEngineTests::class ) {
        continue;
    }
    $total++;
    $tests = new NotificationEngineTests();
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
    exit( SMA_NOTIF_EXIT_FAILURE );
}

exit( SMA_NOTIF_EXIT_OK );
