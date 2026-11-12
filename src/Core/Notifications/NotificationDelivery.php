<?php
/**
 * Notification delivery handler value object (Phase 4.7).
 *
 * One registered delivery PROVIDER: an owner-owned callable that receives
 * an immutable NotificationEnvelope and performs the actual delivery
 * (in-memory, mail, webhook, queue…). The ENGINE decides NOTHING about
 * channels, recipients or providers: it only invokes handlers in a
 * deterministic order, isolates their failures, and counts them.
 *
 * Deliberately ABSTRACT on purpose: the P4.7 brief forbids adding external
 * notification services or introducing unapproved providers. Any concrete
 * provider (transports, scheduling, retry policy) is an LATER decision;
 * nothing here calls wp_mail, REST or any external system.
 *
 * Fail-safe: bad id or non-callable handler refuse at construction.
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationDelivery {

    const ID_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/';
    const CORE_PREFIX = 'core.';

    /**
     * @var string
     */
    private $id;

    /**
     * @var callable Handler( NotificationEnvelope $envelope ): void.
     */
    private $handler;

    /**
     * @var string|null
     */
    private $description;

    /**
     * @param string      $id          Multi-segment delivery id (unique globally).
     * @param callable    $handler     Owner-owned delivery callable.
     * @param string|null $description Optional value-free description.
     */
    public function __construct( $id, $handler, $description = null ) {
        if ( ! is_string( $id ) || $id === '' || strlen( $id ) > 96
            || preg_match( self::ID_PATTERN, $id ) !== 1 ) {
            throw new \InvalidArgumentException( 'notification delivery id must match the documented segment pattern' );
        }
        if ( ! is_callable( $handler ) ) {
            throw new \InvalidArgumentException( 'notification delivery handler must be callable' );
        }
        if ( $description !== null && ( ! is_string( $description ) || strlen( $description ) > 255 ) ) {
            throw new \InvalidArgumentException( 'notification delivery description must be a string (max 255 chars)' );
        }

        $this->id          = $id;
        $this->handler     = $handler;
        $this->description = $description;
    }

    /**
     * @return string
     */
    public function id() {
        return $this->id;
    }

    /**
     * @return callable
     */
    public function handler() {
        return $this->handler;
    }

    /**
     * @return string|null
     */
    public function description() {
        return $this->description;
    }

    /**
     * @return bool
     */
    public function isCoreNamespaced() {
        return strpos( $this->id, self::CORE_PREFIX ) === 0;
    }
}
