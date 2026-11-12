<?php
/**
 * Framework-free runner for the Phase 4.3 Core Event System suite.
 *
 * Mirrors the project's CLI test convention (run.php, run-core-kernel.php,
 * run-core-identity.php): single PHP file, no database, no live WordPress,
 * no network. Exercises the REAL production classes
 * (SMA\Core\Events\*) plus the REAL SMA\Plugin boot through the recorded
 * WP surface in support/kernel-boot-stubs.php.
 *
 * Covers the P4.3 spec behaviors 1–15 (see test methods).
 *
 * Usage:
 *   php tests/unit/run-core-events.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Events\EventDispatcher;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventException;
use SMA\Core\Events\EventInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Events\EventSubscriberInterface;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Logging\Logger;

const SMA_EVENTS_EXIT_OK      = 0;
const SMA_EVENTS_EXIT_FAILURE = 1;
const SMA_EVENTS_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_EVENTS_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* Class loading: Composer autoload preferred, direct requires as fallback. */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
    require_once $plugin_root . '/vendor/autoload.php';
} else {
    require_once $plugin_root . '/src/Core/Events/EventException.php';
    require_once $plugin_root . '/src/Core/Events/EventInterface.php';
    require_once $plugin_root . '/src/Core/Events/GenericEvent.php';
    require_once $plugin_root . '/src/Core/Events/EventResult.php';
    require_once $plugin_root . '/src/Core/Events/EventSubscriberInterface.php';
    require_once $plugin_root . '/src/Core/Events/EventDispatcherInterface.php';
    require_once $plugin_root . '/src/Core/Events/EventDispatcher.php';
}

/* Recorded WP surface for the real-plugin boot regression (15). */
require_once __DIR__ . '/support/kernel-boot-stubs.php';

/* ==========================================================================
 * Test doubles: recording subscriber + a declarative subscriber object + a
 * throwing subscriber (no WP fallback anywhere — events are WP-free).
 * ======================================================================== */

class RecordingSubscriber implements EventSubscriberInterface {

    public $events      = [];
    public $throw       = false;
    public $innerCalls  = 0;

    public function subscriptions() {
        return [
            'core.test.record' => [ $this, 'onRecord' ],
        ];
    }

    public function onRecord( EventInterface $event ) {
        $this->events[] = [ $event->name(), $event->payload() ];
        if ( $this->throw ) {
            throw new \RuntimeException( 'simulated subscriber crash' );
        }
    }
}

class EventSystemTests {

    private function dispatcher( Logger &$logger = null ) {
        $logger = new Logger( 'core.events' );

        return new EventDispatcher( $logger );
    }

    // ---- 1. Normal event publication -------------------------------------

    public function testNormalPublicationWithoutSubscribersSucceeds() {
        $dispatcher = $this->dispatcher();

        $result = $dispatcher->dispatch( new GenericEvent( 'core.test.published', [ 'k' => 'v' ] ) );

        if ( ! $result instanceof EventResult ) {
            throw new \Exception( 'dispatch must return EventResult' );
        }
        if ( $result->eventName() !== 'core.test.published' || ! $result->notificationSuccessful() ) {
            throw new \Exception( 'zero-subscriber publication must be an empty notification success: ' . json_encode( $result->failed() ) );
        }
        if ( $result->succeededCount() !== 0 || $result->failedCount() !== 0 ) {
            throw new \Exception( 'zero-subscriber result must not invent subscriber entries' );
        }
    }

    // ---- 2. Correct subscriber invocation ----------------------------------

    public function testSubscriberReceivesTheExactEvent() {
        $subscriber = new RecordingSubscriber();
        $dispatcher = $this->dispatcher();
        $dispatcher->registerSubscriber( $subscriber );

        if ( $dispatcher->listenerCount( 'core.test.record' ) !== 1 ) {
            throw new \Exception( 'registerSubscriber must register exactly one listener' );
        }

        $event = new GenericEvent( 'core.test.record', [ 'order_id' => 5 ] );
        $result = $dispatcher->dispatch( $event );

        if ( count( $subscriber->events ) !== 1 ) {
            throw new \Exception( 'subscriber must be invoked exactly once' );
        }
        if ( $subscriber->events[0][0] !== 'core.test.record' ) {
            throw new \Exception( 'subscriber must receive the event type it subscribed to' );
        }
        if ( $subscriber->events[0][1] !== [ 'order_id' => 5 ] ) {
            throw new \Exception( 'payload must reach the subscriber unaltered: ' . json_encode( $subscriber->events[0][1] ) );
        }
        if ( ! $result->notificationSuccessful() || $result->succeededCount() !== 1 || $result->failedCount() !== 0 ) {
            throw new \Exception( 'clean single-subscriber dispatch result wrong: ' . json_encode( [ $result->succeeded(), $result->failed() ] ) );
        }
    }

    // ---- 3. Multiple subscribers ---------------------------------------------

    public function testMultipleSubscribersAllRun() {
        $dispatcher = $this->dispatcher();
        $calls      = [];

        $dispatcher->subscribe( 'core.test.multi', function () use ( &$calls ) {
            $calls[] = 'a';
        } );
        $dispatcher->subscribe( 'core.test.multi', function () use ( &$calls ) {
            $calls[] = 'b';
        } );
        $dispatcher->subscribe( 'core.test.other', function () use ( &$calls ) {
            $calls[] = 'wrong-event-listener';
        } );

        $result = $dispatcher->dispatch( new GenericEvent( 'core.test.multi' ) );

        if ( $calls !== [ 'a', 'b' ] ) {
            throw new \Exception( 'both same-event subscribers must run, and no other-event listener: ' . json_encode( $calls ) );
        }
        if ( $result->succeededCount() !== 2 ) {
            throw new \Exception( 'two subscribers must both be reported as succeeded' );
        }
    }

    // ---- 4. Deterministic execution order --------------------------------------

    public function testExecutionOrderIsRegistrationOrder() {
        $dispatcher = $this->dispatcher();
        $calls      = [];

        foreach ( [ 'first', 'second', 'third' ] as $name ) {
            $dispatcher->subscribe( 'core.test.ordered', function () use ( $name, &$calls ) {
                $calls[] = $name;
            } );
        }

        $dispatcher->dispatch( new GenericEvent( 'core.test.ordered' ) );
        $dispatcher->dispatch( new GenericEvent( 'core.test.ordered' ) );

        if ( $calls !== [ 'first', 'second', 'third', 'first', 'second', 'third' ] ) {
            throw new \Exception( 'subscriber order must be stable across dispatches: ' . json_encode( $calls ) );
        }
    }

    // ---- 5. Duplicate registration ------------------------------------------------

    public function testDuplicateRegistrationIsExplicitlyRefused() {
        $dispatcher = $this->dispatcher();
        $listener   = function () {
        };

        $dispatcher->subscribe( 'core.test.dup', $listener );

        try {
            $dispatcher->subscribe( 'core.test.dup', $listener );
            throw new \Exception( 'duplicate registration must throw EventException' );
        } catch ( EventException $e ) {
            if ( ! $e instanceof EventException ) {
                throw new \Exception( 'wrong exception class' );
            }
            if ( $e->eventName() !== 'core.test.dup' || $e->stage() !== 'register' ) {
                throw new \Exception( 'exception must identify the event and registration stage' );
            }
        }

        if ( $dispatcher->listenerCount( 'core.test.dup' ) !== 1 ) {
            throw new \Exception( 'a rejected duplicate must not enter the queue' );
        }

        // The same callable on a DIFFERENT event type is not a duplicate.
        $dispatcher->subscribe( 'core.test.dup2', $listener );
        if ( $dispatcher->listenerCount( 'core.test.dup2' ) !== 1 ) {
            throw new \Exception( 'same listener on another event type must register fine' );
        }
    }

    // ---- 6. Invalid subscriber -------------------------------------------------------

    public function testInvalidSubscriberFailsSafely() {
        $dispatcher = $this->dispatcher();

        foreach ( [ 'not-callable', 4711, null, [] ] as $bad ) {
            try {
                $dispatcher->subscribe( 'core.test.bad', $bad );
                throw new \Exception( 'non-callable must throw EventException' );
            } catch ( EventException $e ) {
                if ( $dispatcher->listenerCount( 'core.test.bad' ) !== 0 ) {
                    throw new \Exception( 'a rejected listener must never enter the queue' );
                }
            }
        }

        // Malformed declares-subscriptions maps must also refuse cleanly.
        try {
            $badSubscriber = new class() implements EventSubscriberInterface {
                public function subscriptions() {
                    return [ 'core.test.bad' => 'still-not-a-callable' ];
                }
            };
            $dispatcher->registerSubscriber( $badSubscriber );
            throw new \Exception( 'subscriber with invalid callable must throw EventException' );
        } catch ( EventException $e ) {
            if ( $dispatcher->listenerCount( 'core.test.bad' ) !== 0 ) {
                throw new \Exception( 'no listener may be registered from a refused subscriber' );
            }
        }

        $badKeys = new class() implements EventSubscriberInterface {
            public function subscriptions() {
                return [ '' => [ $this, 'any' ] ];
            }
        };
        try {
            $dispatcher->registerSubscriber( $badKeys );
            throw new \Exception( 'subscriber with an empty event key must throw EventException' );
        } catch ( EventException $e ) {
            // clean refusal
        }
    }

    // ---- 7. Invalid event ------------------------------------------------------------

    public function testInvalidEventFailsSafely() {
        foreach ( [ '', 4711, 'bad name with spaces', '../escape', 'ünicoded' ] as $badName ) {
            try {
                new GenericEvent( $badName );
                throw new \Exception( 'invalid event name must throw EventException at construction' );
            } catch ( EventException $e ) {
                if ( $e->stage() !== 'construct' ) {
                    throw new \Exception( 'construction failures must record the construct stage' );
                }
            }
        }

        // A valid-named event with a bogus name() override is also refused.
        $evil = new class() implements EventInterface {
            public function name() {
                return '';
            }
            public function payload() {
                return [];
            }
        };
        $dispatcher = $this->dispatcher();
        try {
            $dispatcher->dispatch( $evil );
            throw new \Exception( 'dispatching an event with an empty name must throw EventException' );
        } catch ( EventException $e ) {
            if ( $e->stage() !== 'dispatch' ) {
                throw new \Exception( 'dispatch failures must record the dispatch stage' );
            }
        }
    }

    // ---- 8. Subscriber exception isolation ------------------------------------------

    public function testThrowingSubscriberDoesNotBlockOthers() {
        $logger     = null;
        $dispatcher = $this->dispatcher( $logger );
        $calls      = [];

        $dispatcher->subscribe( 'core.test.crash', function () {
            throw new \RuntimeException( 'boom' );
        } );
        $dispatcher->subscribe( 'core.test.crash', function () use ( &$calls ) {
            $calls[] = 'survivor';
        } );

        $result = $dispatcher->dispatch( new GenericEvent( 'core.test.crash' ) );

        if ( $calls !== [ 'survivor' ] ) {
            throw new \Exception( 'a failing subscriber must NOT prevent later subscribers' );
        }
        if ( $result->failedCount() !== 1 || $result->succeededCount() !== 1 ) {
            throw new \Exception( 'failure isolation must be reflected per subscriber: ' . json_encode( [ $result->succeeded(), $result->failed() ] ) );
        }
        if ( $result->notificationSuccessful() ) {
            throw new \Exception( 'a dispatch with a failing subscriber must not report success' );
        }
        if ( $result->failed()[0]['exception'] !== 'RuntimeException' ) {
            throw new \Exception( 'failed entry must carry the exception CLASS, value-free: ' . json_encode( $result->failed()[0] ) );
        }
    }

    // ---- 9. Multiple subscriber failures ---------------------------------------------

    public function testMultipleSubscriberFailuresAllReported() {
        $logger     = null;
        $dispatcher = $this->dispatcher( $logger );

        foreach ( [ \RuntimeException::class, \LogicException::class ] as $cls ) {
            $dispatcher->subscribe( 'core.test.multi-crash', function () use ( $cls ) {
                throw new $cls( 'simulated failure' );
            } );
        }
        $dispatcher->subscribe( 'core.test.multi-crash', function () {
            // A clean one in the middle of failing neighbors.
        } );

        $result = $dispatcher->dispatch( new GenericEvent( 'core.test.multi-crash' ) );

        if ( $result->failedCount() !== 2 || $result->succeededCount() !== 1 ) {
            throw new \Exception( 'every failure must be individually reported: ' . json_encode( [ $result->succeeded(), $result->failed() ] ) );
        }
        if ( $result->failed()[0]['exception'] !== 'RuntimeException' || $result->failed()[1]['exception'] !== 'LogicException' ) {
            throw new \Exception( 'exception classes must be preserved per failing subscriber' );
        }
    }

    // ---- 10. Dispatch result accuracy ----------------------------------------------------

    public function testResultAccuracyIsBijectiveWithActualRuns() {
        $dispatcher = $this->dispatcher();
        $ran        = [];

        $dispatcher->subscribe( 'core.test.logical', function ( EventInterface $e ) use ( &$ran ) {
            $ran[] = 'clean';
        } );
        $dispatcher->subscribe( 'core.test.logical', function () use ( &$ran ) {
            $ran[] = 'thrower'; // record the execution attempt before throwing
            throw new \RuntimeException( 'no false success' );
        } );

        $result = $dispatcher->dispatch( new GenericEvent( 'core.test.logical' ) );

        // The throwing listener DID execute (a failed notification is not a
        // not-run listener); the clean one is listed as succeeded and the
        // failure is listed exactly once.
        if ( count( $ran ) !== 2 ) {
            throw new \Exception( 'both subscribers must have actually executed: ' . count( $ran ) );
        }
        if ( $result->succeededCount() !== 1 || $result->failedCount() !== 1 ) {
            throw new \Exception( 'result lists must match what actually ran: ' . json_encode( [ $result->succeeded(), $result->failed() ] ) );
        }
        if ( $result->notificationSuccessful() || ! $result->notificationFailed() ) {
            throw new \Exception( 'one failed subscriber must flip notificationFailed() only' );
        }
        if ( $result->failed()[0]['exception'] !== 'RuntimeException' ) {
            throw new \Exception( 'failed entry must carry a value-free exception class' );
        }
    }

    // ---- 11. Recursive dispatch behavior ----------------------------------------------------

    public function testRecursiveDispatchIsBoundedAndDefined() {
        $dispatcher = $this->dispatcher();

        // Legitimate recursion: a subscriber of A dispatches B (depth 2, fine).
        $sawB = false;
        $dispatcher->subscribe( 'core.test.levelA', function () use ( $dispatcher, &$sawB ) {
            $result = $dispatcher->dispatch( new GenericEvent( 'core.test.levelB' ) );
            if ( ! $result->notificationSuccessful() ) {
                throw new \Exception( 'inner dispatch must succeed under the depth bound' );
            }
            $sawB = true;
        } );
        $dispatcher->subscribe( 'core.test.levelB', function () use ( &$sawB ) {
            $sawB = true;
        } );

        $dispatcher->dispatch( new GenericEvent( 'core.test.levelA' ) );
        if ( ! $sawB ) {
            throw new \Exception( 'bounded recursive dispatch must work within MAX_DEPTH' );
        }

        // Runaway self-recursion: A dispatches A forever — the depth limit
        // must abort the DEEP call with a defined, empty EventResult and
        // leave the dispatcher usable afterwards. Never a stack crash.
        $dispatcher->subscribe( 'core.test.recurse', function () use ( $dispatcher ) {
            $dispatcher->dispatch( new GenericEvent( 'core.test.recurse' ) );
        } );

        $result = $dispatcher->dispatch( new GenericEvent( 'core.test.recurse' ) );
        if ( $result->failedCount() !== 0 ) {
            throw new \Exception( 'depth-abort is an empty dispatch result, not a failed subscriber: ' . json_encode( $result->failed() ) );
        }

        // Dispatcher remains fully usable after the abort.
        $after = $dispatcher->dispatch( new GenericEvent( 'core.test.levelB' ) );
        if ( ! $after->notificationSuccessful() ) {
            throw new \Exception( 'dispatcher must stay healthy after a depth abort' );
        }
    }

    // ---- 12. Kernel service registration -----------------------------------------------------

    public function testKernelRegistrationAndEventServiceContract() {
        $kernel = new \SMA\Core\Plugin\Kernel();
        $kernel->register( 'core.events', function () {
            return new EventDispatcher( new Logger( 'core.events' ) );
        } );

        $result = $kernel->boot();

        if ( ! $result->ok() || $result->booted() !== [ 'core.events' ] ) {
            throw new \Exception( 'the event system must boot healthy on its own: ' . json_encode( [ $result->failed(), $result->blocked() ] ) );
        }

        $service = $kernel->container()->get( 'core.events' );
        if ( ! $service instanceof EventDispatcherInterface ) {
            throw new \Exception( 'core.events must expose the dispatcher contract' );
        }
        if ( $kernel->container()->get( 'core.events' ) !== $service ) {
            throw new \Exception( 'singleton semantics must hold for the event service' );
        }

        // And the REAL plugin wiring (13 services incl. events) is pinned by
        // run-core-kernel.php's boot regression — cross-check the essential
        // piece here: the real plugin exposes a working dispatcher.
        $plugin = $this->realPlugin();
        $events = $plugin->kernel()->container()->get( 'core.events' );
        if ( ! $events instanceof EventDispatcherInterface ) {
            throw new \Exception( 'real plugin core.events must expose the dispatcher contract' );
        }
        $res = $events->dispatch( new GenericEvent( 'core.test.real-plugin', [] ) );
        if ( ! $res instanceof EventResult || ! $res->notificationSuccessful() ) {
            throw new \Exception( 'real-plugin dispatcher must publish cleanly' );
        }
    }

    // ---- 13. Kernel failure isolation (event unrelated to failing services) ---------------------

    public function testEventServiceUnaffectedByOtherServiceFailures() {
        $kernel = new \SMA\Core\Plugin\Kernel();

        $kernel->register( 'broken.thing', function () {
            throw new \RuntimeException( 'unrelated crash' );
        } );
        $kernel->register( 'core.events', function () {
            return new EventDispatcher( new Logger( 'core.events' ) );
        } );

        $result = $kernel->boot();

        if ( $result->failed() !== [ 'broken.thing' ] ) {
            throw new \Exception( 'unrelated failure must be isolated: ' . json_encode( $result->failed() ) );
        }
        if ( ! in_array( 'core.events', $result->booted(), true ) ) {
            throw new \Exception( 'the event system must boot despite an independent failure' );
        }

        $events = $kernel->container()->get( 'core.events' );
        $res    = $events->dispatch( new GenericEvent( 'core.test.after-others-failed' ) );
        if ( ! $res->notificationSuccessful() ) {
            throw new \Exception( 'event publication must stay functional: ' . json_encode( $res->failed() ) );
        }

        // And a FAILING event-system factory must never block others.
        $kernel2 = new \SMA\Core\Plugin\Kernel();
        $kernel2->register( 'core.identity', function () {
            return new \SMA\Core\Identity\CurrentUser();
        } );
        $kernel2->register( 'core.access', function () {
            return new \SMA\Core\Access\AccessManager();
        }, [ 'core.identity' ] );
        $kernel2->register( 'core.events', function () {
            throw new \RuntimeException( 'event system factory crash' );
        } );

        $result2 = $kernel2->boot();

        if ( $result2->failed() !== [ 'core.events' ] ) {
            throw new \Exception( 'failing event factory must be isolated: ' . json_encode( $result2->failed() ) );
        }
        if ( $result2->blocked() !== [] ) {
            throw new \Exception( 'nothing may depend on the event system in real wiring: ' . json_encode( $result2->blocked() ) );
        }
        if ( $kernel2->container()->get( 'core.access' ) instanceof \SMA\Core\Access\AccessManager ) {
            if ( $result2->booted() !== [ 'core.identity', 'core.access' ] ) {
                throw new \Exception( 'identity/access must boot around the failed event factory' );
            }
        }
    }

    // ---- 14. Logger integration ------------------------------------------------------------

    public function testSubscriberFailuresAreLoggedValueFree() {
        $logger     = null;
        $dispatcher = $this->dispatcher( $logger );

        $dispatcher->subscribe( 'core.test.logged-failure', function ( EventInterface $event ) {
            // Payload deliberately contains a "secret-looking" value to prove
            // it never reaches the log.
            throw new \RuntimeException( 'crash with payload ref ' . $event->payload()['secret_hex'] );
        } );

        $secret = str_repeat( 'a', 40 ); // 32+ hex-like → must be scrubbed
        $result = $dispatcher->dispatch( new GenericEvent(
            'core.test.logged-failure',
            [ 'secret_hex' => $secret ]
        ) );

        if ( $result->failedCount() !== 1 ) {
            throw new \Exception( 'the failing subscriber must be reported first' );
        }

        $errors = [];
        foreach ( $logger->records() as $record ) {
            if ( $record['level'] === Logger::ERROR ) {
                $errors[] = $record;
            }
        }
        if ( count( $errors ) !== 1 ) {
            throw new \Exception( 'exactly one value-free error record expected: ' . count( $errors ) );
        }
        $record = $errors[0];
        if ( $record['channel'] !== 'core.events' ) {
            throw new \Exception( 'event logs must use the core.events channel' );
        }
        if ( strpos( $record['message'], 'core.test.logged-failure' ) === false
            || strpos( $record['message'], 'RuntimeException' ) === false ) {
            throw new \Exception( 'error log must name event + exception class: ' . $record['message'] );
        }
        if ( strpos( $record['message'], $secret ) !== false || strpos( $record['message'], $secret . ' ' ) !== false ) {
            throw new \Exception( 'payload values must never leak into event logs' );
        }
        if ( strpos( $record['message'], '[redacted]' ) === false ) {
            throw new \Exception( 'hex-like payload remnants must be scrubbed in the log' );
        }
        if ( $record['context']['event'] !== 'core.test.logged-failure' ) {
            throw new \Exception( 'structured context must identify the event' );
        }
    }

    // ---- 15. Existing bootstrap and Identity regression ---------------------------------

    public function testRealBootstrapAndIdentityContractsUnchanged() {
        // Real plugin boot: 16 services (9 legacy + identity/access/events
        // + module manager + P4.6 financial engine + P4.7 notification
        // engine) — verified deeper by run-core-kernel.php each battery.
        $plugin  = $this->realPlugin();
        $kernel  = $plugin->kernel();
        $result  = $kernel->boot();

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

        // Identity contracts (P4.2) still hold: the checker resolves
        // fail-closed without any event involvement.
        $access = $kernel->container()->get( 'core.access' );
        if ( ! $access instanceof \SMA\Core\Access\AccessManager ) {
            throw new \Exception( 'core.access contract changed' );
        }
        $decision = $access->requireCapability( 'manage_options' );
        if ( $decision->status() !== \SMA\Core\Access\AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'anonymous P4.2 semantics changed: ' . $decision->status() );
        }

        // Event payload never overrides identity/authorization context:
        // dispatching events cannot elevate the checker.
        $events = $kernel->container()->get( 'core.events' );
        $events->dispatch( new GenericEvent( 'core.test.fake-elevation', [ 'manage_options' => true ] ) );
        $decision2 = $access->requireCapability( 'manage_options' );
        if ( $decision2->status() !== \SMA\Core\Access\AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'events must NOT influence authorization: ' . $decision2->status() );
        }
    }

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

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Core event system tests (Phase 4.3, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( EventSystemTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    $name = $method->getName();
    if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== EventSystemTests::class ) {
        continue;
    }
    $total++;
    $tests = new EventSystemTests();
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
    exit( SMA_EVENTS_EXIT_FAILURE );
}

exit( SMA_EVENTS_EXIT_OK );
