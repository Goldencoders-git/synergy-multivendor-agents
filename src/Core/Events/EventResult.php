<?php
/**
 * Dispatch result value object (Phase 4.3).
 *
 * Reports EXACTLY what happened to one event dispatch, per subscriber:
 * which ran cleanly, which failed (with a value-free reason), which were
 * skipped because an earlier contract error aborted. Success of the event
 * NOTIFICATION is deliberately independent from any business operation
 * result the event was raised about — a notification failure never
 * masquerades as a business success or failure.
 *
 * @package SMA\Core\Events
 */

namespace SMA\Core\Events;

final class EventResult {

    /**
     * @var string
     */
    private $eventName;

    /**
     * @var string[]
     */
    private $succeeded;

    /**
     * @var array<int, array<string, mixed>>
     */
    private $failed;

    /**
     * @param string              $eventName
     * @param string[]            $succeeded Subscriber keys that ran cleanly (order preserved).
     * @param array<int, array<string, mixed>> $failed Failed entries:
     *                                     ['listener','exception'] — values only, no payloads.
     */
    public function __construct( $eventName, array $succeeded, array $failed ) {
        $this->eventName = (string) $eventName;
        $this->succeeded = array_values( $succeeded );
        $this->failed    = array_values( $failed );
    }

    public static function notDispatchable( $eventName ) {
        return new self( $eventName, [], [] );
    }

    /**
     * Event type this result belongs to.
     *
     * @return string
     */
    public function eventName() {
        return $this->eventName;
    }

    /**
     * Subscriber keys that executed cleanly.
     *
     * @return string[]
     */
    public function succeeded() {
        return $this->succeeded;
    }

    /**
     * Failed entries, value-free: subscriber key + exception class name.
     *
     * @return array<int, array{listener: string, exception: string}>
     */
    public function failed() {
        return $this->failed;
    }

    /**
     * @return int
     */
    public function succeededCount() {
        return count( $this->succeeded );
    }

    /**
     * @return int
     */
    public function failedCount() {
        return count( $this->failed );
    }

    /**
     * The NOTIFICATION succeeded (all subscribers ran cleanly). This is a
     * statement about notifying subscribers ONLY — not about the success
     * of any business operation the event was raised from.
     *
     * @return bool
     */
    public function notificationSuccessful() {
        return $this->failedCount() === 0;
    }

    /**
     * True when the notification failed somewhere (never false success:
     * a failure is always listed, a success is only claimed when zero
     * failures were recorded).
     *
     * @return bool
     */
    public function notificationFailed() {
        return $this->failedCount() > 0;
    }
}
