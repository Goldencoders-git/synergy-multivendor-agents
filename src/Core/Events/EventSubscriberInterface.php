<?php
/**
 * Explicit event subscriber contract (Phase 4.3).
 *
 * A subscriber declares exactly which event types it observes and which
 * callable handles each of them. Registration goes through the dispatcher's
 * explicit registerSubscriber() — no globals, no auto-wiring, no
 * WordPress-hook back door. Handling an event confers NO privilege: the
 * callable receives the event payload only, and must perform its own
 * authorization checks (via Core Identity & Access) before any protected
 * action.
 *
 * @package SMA\Core\Events
 */

namespace SMA\Core\Events;

interface EventSubscriberInterface {

    /**
     * @return array<string, callable> Map of event type → handler.
     *                                 Event types must be non-empty
     *                                 strings; handlers must be callable.
     */
    public function subscriptions();
}
