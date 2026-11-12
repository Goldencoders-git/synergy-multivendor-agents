<?php
/**
 * Core event contract (Phase 4.3).
 *
 * The ONE shape future Core services and optional modules may publish or
 * observe. Events are typed (a named, immutable value object with an
 * explicit payload), never arbitrary unvalidated arrays, and never carry
 * credentials, nonces, personal data or payment details.
 *
 * Events are NOT an authorization mechanism: receiving an event never
 * confers identity or privileges, and an event payload must never override
 * trusted identity/authorization context (see P4.2 Identity & Access).
 *
 * @package SMA\Core\Events
 */

namespace SMA\Core\Events;

interface EventInterface {

    /**
     * Stable event type identifier (dot-namespaced, e.g. 'core.test.fired').
     *
     * @return string Non-empty, namespaced; invalid/empty names fail at
     *                construction time.
     */
    public function name();

    /**
     * The typed payload the publisher chose to share (already scrub-safe:
     * no secrets, no personal data, no authorization context).
     *
     * @return array<string, mixed>
     */
    public function payload();
}
