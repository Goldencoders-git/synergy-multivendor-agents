<?php
/**
 * Immutable default event value object (Phase 4.3).
 *
 * Concrete, typed EventInterface implementation for every real Core use
 * case found so far: a stable dot-namespaced name plus an explicit,
 * scrub-safe payload. Business modules may declare tighter typed events
 * later; nothing in Core speculatively invents any (no representative/
 * affiliate/marketer/commission/payment events in this phase).
 *
 * Construction-time validation: an empty or non-string name is refused
 * (fail-safe) instead of producing an unsendable object.
 *
 * @package SMA\Core\Events
 */

namespace SMA\Core\Events;

final class GenericEvent implements EventInterface {

    /**
     * Hard name-shape rule: word characters only, no leading separators —
     * keeps every event name collision- and robust.
     */
    const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_.\-]*$/';

    /**
     * @var string
     */
    private $name;

    /**
     * @var array<string, mixed>
     */
    private $payload;

    /**
     * @param string               $name    Dot-namespaced event type.
     * @param array<string, mixed> $payload Explicit payload (scrub-safe).
     */
    public function __construct( $name, array $payload = [] ) {
        if ( ! is_string( $name ) || $name === '' || ! preg_match( self::NAME_PATTERN, $name ) ) {
            throw new EventException(
                sprintf( 'Invalid event name: %s', var_export( $name, true ) ),
                $name,
                'construct'
            );
        }

        $this->name    = $name;
        $this->payload = $payload;
    }

    public function name() {
        return $this->name;
    }

    public function payload() {
        return $this->payload;
    }
}
