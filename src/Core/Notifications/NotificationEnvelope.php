<?php
/**
 * Notification envelope value object (Phase 4.7).
 *
 * ONE immutable, self-contained notification handed to every registered
 * delivery handler: the trigger/template identity, the originating event
 * type, the owner's own rendered title/body, and the scrub-safe event
 * payload the publisher shared. Content is carried, never logged,
 * never echoed into results, and never mutated by the engine.
 *
 * The ENGINE builds envelopes strictly from validated strings its own
 * render-contract check passed first — no envelope can ever hold an
 * unexpected shape.
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationEnvelope {

    const TITLE_MAX = 255;
    const BODY_MAX  = 8192;

    /**
     * @var string
     */
    private $templateId;

    /**
     * @var string
     */
    private $triggerId;

    /**
     * @var string
     */
    private $owner;

    /**
     * @var string The originating event type.
     */
    private $eventName;

    /**
     * @var array<string, mixed> Scrub-safe publisher payload (as-is).
     */
    private $payload;

    /**
     * @var string
     */
    private $title;

    /**
     * @var string
     */
    private $body;

    /**
     * @param string               $triggerId
     * @param string               $templateId
     * @param string               $owner
     * @param string               $eventName
     * @param array<string, mixed> $payload
     * @param string               $title
     * @param string               $body
     */
    public function __construct( $triggerId, $templateId, $owner, $eventName, array $payload, $title, $body ) {
        if ( ! is_string( $title ) || $title === '' || strlen( $title ) > self::TITLE_MAX ) {
            throw new \InvalidArgumentException( 'notification title must be a non-empty string (max 255 chars)' );
        }
        if ( ! is_string( $body ) || $body === '' || strlen( $body ) > self::BODY_MAX ) {
            throw new \InvalidArgumentException( 'notification body must be a non-empty string (max 8192 chars)' );
        }
        if ( ! is_string( $eventName ) || ! is_string( $owner ) || ! is_string( $templateId ) || ! is_string( $triggerId ) ) {
            throw new \InvalidArgumentException( 'notification envelope requires string identity fields' );
        }

        $this->triggerId  = $triggerId;
        $this->templateId = $templateId;
        $this->owner      = $owner;
        $this->eventName  = $eventName;
        $this->payload    = $payload;
        $this->title      = $title;
        $this->body       = $body;
    }

    /**
     * @return string
     */
    public function triggerId() {
        return $this->triggerId;
    }

    /**
     * @return string
     */
    public function templateId() {
        return $this->templateId;
    }

    /**
     * @return string
     */
    public function owner() {
        return $this->owner;
    }

    /**
     * @return string
     */
    public function eventName() {
        return $this->eventName;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload() {
        return $this->payload;
    }

    /**
     * @return string
     */
    public function title() {
        return $this->title;
    }

    /**
     * @return string
     */
    public function body() {
        return $this->body;
    }
}
