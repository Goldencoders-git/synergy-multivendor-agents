<?php
/**
 * Explicit event dispatcher contract (Phase 4.3).
 *
 * Publication and subscription contracts for the Core (registering plain
 * named listeners and declarative subscriber objects). Dispatch is
 * synchronous, deterministic (registration order) and fail-isolated per
 * subscriber (see EventDispatcher for the exact semantics).
 *
 * @package SMA\Core\Events
 */

namespace SMA\Core\Events;

interface EventDispatcherInterface {

    /**
     * @return EventResult
     */
    public function dispatch( EventInterface $event );

    /**
     * @param string                                        $eventName
     * @param callable                                      $listener  Handler: receives the event.
     * @return void
     * @throws EventException Invalid name, invalid callable, or duplicate.
     */
    public function subscribe( $eventName, $listener );

    /**
     * Explicit declarative subscriber registration.
     *
     * @param EventSubscriberInterface $subscriber
     * @throws EventException Invalid subscriptions map.
     */
    public function registerSubscriber( EventSubscriberInterface $subscriber );

    /**
     * Number of listeners explicitly registered for one event type.
     *
     * @param string $eventName
     * @return int
     */
    public function listenerCount( $eventName );
}
