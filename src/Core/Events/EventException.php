<?php
/**
 * Event-system exception (Phase 4.3).
 *
 * Thrown for CONTRACT violations only — never used to swallow subscriber
 * runtime failures (those are isolated and reported in EventResult).
 * Raised, value-free, for: invalid event names/objects, invalid subscriber
 * registrations (wrong callable type, duplicates), and runaway recursive
 * dispatch depth. Message is scrubbed by the Core Logger at logging time.
 *
 * @package SMA\Core\Events
 */

namespace SMA\Core\Events;

final class EventException extends \RuntimeException {

    /**
     * @var string|null
     */
    private $eventName;

    /**
     * @var string
     */
    private $stage;

    /**
     * @param string      $message   Value-free description.
     * @param string|null $eventName Event type involved, if known.
     * @param string      $stage     'construct' | 'register' | 'dispatch'.
     */
    public function __construct( $message, $eventName = null, $stage = 'dispatch' ) {
        parent::__construct( (string) $message );
        $this->eventName = $eventName !== null ? (string) $eventName : null;
        $this->stage     = (string) $stage;
    }

    /**
     * @return string|null
     */
    public function eventName() {
        return $this->eventName;
    }

    /**
     * @return string
     */
    public function stage() {
        return $this->stage;
    }
}
