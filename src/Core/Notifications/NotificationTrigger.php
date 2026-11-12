<?php
/**
 * Notification trigger value object (Phase 4.7).
 *
 * The event-to-notification binding: WHICH core event (exact, validated,
 * deterministic name match — no globs, no regex inventiveness) maps to
 * WHICH registered template. The trigger id itself is unique across all
 * modules, so replay/no-replay semantics are idiomatic to the id-based
 * dedupe the registries already enforce.
 *
 * The referenced template MUST already exist under the SAME claimant at
 * registration time (validated by the registry's claim-local references)
 * — a trigger can never dangle.
 *
 * Fail-safe: invalid ids or an event-name violating the P4.3
 * GenericEvent::NAME_PATTERN raise \InvalidArgumentException.
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationTrigger {

    const ID_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/';

    /**
     * @var string
     */
    private $id;

    /**
     * @var string
     */
    private $eventName;

    /**
     * @var string
     */
    private $templateId;

    /**
     * @param string $id         Multi-segment trigger id (unique globally).
     * @param string $eventName  Exact P4.3 event type the trigger matches.
     * @param string $templateId The (already-claimed) template to render.
     */
    public function __construct( $id, $eventName, $templateId ) {
        if ( ! is_string( $id ) || $id === '' || strlen( $id ) > 96
            || preg_match( self::ID_PATTERN, $id ) !== 1 ) {
            throw new \InvalidArgumentException( 'notification trigger id must match the documented segment pattern' );
        }
        if ( ! is_string( $eventName ) || $eventName === '' || strlen( $eventName ) > 96
            || preg_match( '/^[A-Za-z0-9][A-Za-z0-9_.\-]*$/', $eventName ) !== 1 ) {
            throw new \InvalidArgumentException( 'notification trigger event name must match the P4.3 event name pattern' );
        }
        if ( ! is_string( $templateId ) || $templateId === '' || strlen( $templateId ) > 96
            || preg_match( self::ID_PATTERN, $templateId ) !== 1 ) {
            throw new \InvalidArgumentException( 'notification trigger template reference must match the documented id pattern' );
        }

        $this->id         = $id;
        $this->eventName  = $eventName;
        $this->templateId = $templateId;
    }

    /**
     * @return string
     */
    public function id() {
        return $this->id;
    }

    /**
     * @return string
     */
    public function eventName() {
        return $this->eventName;
    }

    /**
     * @return string
     */
    public function templateId() {
        return $this->templateId;
    }
}
