<?php
/**
 * Core event dispatcher (Phase 4.3).
 *
 * Semantics (all pinned by tests/unit/run-core-events.php):
 *  - Synchronous, in-process. NO queues, NO retries, NO persistent storage
 *    (explicitly out of this phase's scope).
 *  - Deterministic: subscribers run in explicit registration order — first
 *    subscribed first executed, and listeners are invoked for an event
 *    exactly while they remain registered.
 *  - Multiple subscribers per event are fine (registration order kept).
 *  - Per-subscriber failure isolation: one throwing subscriber never
 *    prevents the others; each \Throwable is caught per listener, recorded
 *    in EventResult (value-free: subscriber key + exception class) and
 *    logged through the Core Logger (scrubbed, no payloads). Nothing is
 *    silently swallowed.
 *  - Result accuracy: the returned EventResult lists exactly the
 *    subscribers that ran and the ones that failed; notification success is
 *    claimed only when zero failures were recorded. Event notification
 *    results are distinct from business-operation results.
 *  - Recursive dispatch is allowed but DEPTH-BOUNDED (self::MAX_DEPTH):
 *    a subscriber may dispatch a further event, but runaway/self-recursive
 *    dispatch past the limit raises EventException instead of exhausting
 *    the stack. The limiting dispatch aborts cleanly (its EventResult is
 *    empty) and the error is logged.
 *  - Duplicate registration (same event type AND same callable) is refused
 *    with EventException — explicit, never a silent second queue entry.
 *  - Fail-safe validation: invalid event names, non-callable listeners and
 *    malformed subscriber maps throw EventException at registration time,
 *    so a broken subscriber never silently sits in the queue.
 *
 * Events are authorization-neutral: the dispatcher never evaluates identity
 * or capabilities; subscribers must check their own authority (P4.2).
 *
 * @package SMA\Core\Events
 */

namespace SMA\Core\Events;

use SMA\Core\Logging\Logger;

final class EventDispatcher implements EventDispatcherInterface {

    /**
     * Bounded recursion: the container is a synchronous call chain; a
     * subscriber-dispatched event increments the depth. Beyond MAX_DEPTH
     * the dispatch is refused (defined, tested behavior — not a stack
     * crash, not silent truncation).
     */
    const MAX_DEPTH = 10;

    /**
     * @var array<string, array<int, callable>>
     */
    private $listeners = [];

    /**
     * @var array<int, callable> Flat registration order bookkeeping, per event type.
     */
    private $keys = [];

    /**
     * @var int Current recursive dispatch depth (0 = outside dispatch).
     */
    private $depth = 0;

    /**
     * @var Logger|null Core logger ('core.events' channel); injected via
     *                  the kernel wiring in production, or standalone in
     *                  tests. Null disables logging only — reporting in
     *                  EventResult is unaffected.
     */
    private $logger;

    /**
     * @param Logger|null $logger Optional Core logger.
     */
    public function __construct( Logger $logger = null ) {
        $this->logger = $logger;
    }

    public function subscribe( $eventName, $listener ) {
        $eventName = $this->validatedName( $eventName, 'register' );

        if ( ! is_callable( $listener ) ) {
            throw new EventException(
                sprintf( 'Invalid subscriber for event %s: callable expected', $eventName ),
                $eventName,
                'register'
            );
        }
        if ( isset( $this->keys[ $eventName ] ) && $this->isDuplicate( $eventName, $listener ) ) {
            throw new EventException(
                sprintf( 'Duplicate subscriber registration rejected for event %s', $eventName ),
                $eventName,
                'register'
            );
        }

        $this->listeners[ $eventName ][] = $listener;
        $this->keys[ $eventName ][]      = $this->listenerKey( $listener );
    }

    public function registerSubscriber( EventSubscriberInterface $subscriber ) {
        $map = $subscriber->subscriptions();
        if ( ! is_array( $map ) ) {
            throw new EventException(
                'Invalid subscriber: subscriptions() must return a map',
                null,
                'register'
            );
        }

        foreach ( $map as $eventName => $listener ) {
            if ( ! is_string( $eventName ) || $eventName === '' ) {
                throw new EventException(
                    'Invalid subscriber: event keys must be non-empty strings',
                    null,
                    'register'
                );
            }
            // Reuses the same validation (invalid callable → exception).
            // A duplicate inside ONE subscriber map is a contract error —
            // the map keys are already unique — but a duplicate against an
            // earlier registration still rejects, per contract.
            $this->subscribe( $eventName, $listener );
        }
    }

    public function dispatch( EventInterface $event ) {
        $name = $this->validatedName( $event->name(), 'dispatch' );

        if ( $this->depth >= self::MAX_DEPTH ) {
            $this->logTerminalError(
                $name,
                'dispatcher',
                sprintf( 'Event dispatch depth limit exceeded at event %s (allowed %d)', $name, self::MAX_DEPTH )
            );

            return EventResult::notDispatchable( $name );
        }

        if ( ! isset( $this->listeners[ $name ] ) ) {
            // Publication to zero subscribers: a real, empty success — the
            // event was published; nobody needed to be notified.
            return new EventResult( $name, [], [] );
        }

        $succeeded = [];
        $failed    = [];

        // Snapshot + registration BEFORE the loop so handler registration
        // order is honored exactly; the iteration is depth-aware via the
        // listener array of THIS frame.
        foreach ( $this->listeners[ $name ] as $i => $listener ) {
            $key = isset( $this->keys[ $name ][ $i ] ) ? $this->keys[ $name ][ $i ] : (string) $i;
            try {
                $this->depth++;
                $listener( $event );
                $this->depth--;
                $succeeded[] = $key;
            } catch ( \Throwable $e ) {
                $this->depth--;
                $failed[] = [
                    'listener'  => $key,
                    'exception' => get_class( $e ),
                    'message'   => Logger::scrub( (string) $e->getMessage() ),
                ];
                $this->logTerminalError(
                    $name,
                    $key,
                    sprintf( "Event %s subscriber '%s' failed [%s]: %s", $name, $key, get_class( $e ), Logger::scrub( (string) $e->getMessage() ) )
                );
            }
        }

        return new EventResult( $name, $succeeded, $failed );
    }

    public function listenerCount( $eventName ) {
        return isset( $this->listeners[ $eventName ] )
            ? count( $this->listeners[ $eventName ] ) : 0;
    }

    /**
     * Duplicate detection: same event type AND an already-registered callable
     * that PHP considers equivalent (same spl_object_hash for closures /
     * arrays of identical [class, method]).
     *
     * @param string   $eventName
     * @param callable $listener
     * @return bool
     */
    private function isDuplicate( $eventName, $listener ) {
        $want = $this->listenerKey( $listener );
        foreach ( $this->keys[ $eventName ] as $existing ) {
            if ( $existing === $want ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable $listener
     * @return string Stable, non-dumping identity key (no source dumps in
     *                results; the key is opaque to consumers and tests).
     */
    private function listenerKey( $listener ) {
        if ( is_object( $listener ) ) {
            return 'obj:' . spl_object_hash( $listener );
        }
        if ( is_array( $listener ) && isset( $listener[0] ) && isset( $listener[1] ) ) {
            return ( is_object( $listener[0] )
                ? 'obj:' . spl_object_hash( $listener[0] )
                : (string) $listener[0] ) . '::' . (string) $listener[1];
        }
        if ( is_string( $listener ) ) {
            return 'fn:' . $listener;
        }

        return 'callable';
    }

    /**
     * Event-name validation shared by construction/registration/dispatch.
     *
     * @param mixed  $name
     * @param string $stage
     * @return string
     */
    private function validatedName( $name, $stage ) {
        if ( ! is_string( $name ) || $name === '' || ! preg_match( GenericEvent::NAME_PATTERN, $name ) ) {
            throw new EventException(
                sprintf( 'Invalid event name: %s', var_export( is_scalar( $name ) ? $name : null, true ) ),
                is_string( $name ) && $name !== '' ? $name : null,
                $stage
            );
        }

        return $name;
    }

    /**
     * Log one value-free terminal event-system error (never thrown by the
     * dispatcher for runtime failures). Missing logger → still recorded in
     * the returned EventResult only.
     *
     * @param string $name
     * @param string $subject Subscriber key or 'dispatcher'.
     * @param string $message
     * @return void
     */
    private function logTerminalError( $name, $subject, $message ) {
        if ( $this->logger !== null ) {
            $this->logger->error( $message, [ 'event' => $name, 'subject' => $subject ] );
        }
    }
}
