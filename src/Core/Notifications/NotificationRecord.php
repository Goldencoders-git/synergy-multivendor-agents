<?php
/**
 * Notification operational record value object (Phase 4.7).
 *
 * ONE immutable, CONTENT-FREE operational record of one notification
 * attempt: sequence, event type, trigger id, template id, owner,
 * deliverability and handler tallies. Never the title, never the body,
 * never any payload, recipient, credential or personal data (P4.7 §2.7).
 *
 * Append-only by construction (no setters exist); the ledger is the only
 * writer. Records satisfy the "operational records" requirement WITHIN
 * the phase's honest limits: in-process only — durable persistence stays
 * BLOCKED pending explicit architectural authorization (P4.7 §2.8).
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationRecord {

    /**
     * @var int Ledger-wide monotonic sequence (1-based).
     */
    private $sequence;

    /**
     * @var string The processed/incoming event type ('' for engine-driven
     *              registration or maintenance records).
     */
    private $eventName;

    /**
     * @var string|null
     */
    private $triggerId;

    /**
     * @var string|null
     */
    private $templateId;

    /**
     * @var string|null Owning owner ('core' or full module id).
     */
    private $owner;

    /**
     * @var string One of NotificationResult::RENDER_* (deliverability).
     */
    private $deliverability;

    /**
     * @var int
     */
    private $handlersTotal;

    /**
     * @var int
     */
    private $handlersOk;

    /**
     * @var int
     */
    private $handlersFailed;

    /**
     * @var int Unix timestamp captured from the engine's clock.
     */
    private $recordedAt;

    /**
     * @param int         $sequence
     * @param string      $eventName
     * @param string|null $triggerId
     * @param string|null $templateId
     * @param string|null $owner
     * @param string      $deliverability
     * @param int         $handlersTotal
     * @param int         $handlersOk
     * @param int         $handlersFailed
     * @param int         $recordedAt
     */
    public function __construct(
        $sequence,
        $eventName,
        $triggerId,
        $templateId,
        $owner,
        $deliverability,
        $handlersTotal,
        $handlersOk,
        $handlersFailed,
        $recordedAt
    ) {
        if ( ! is_int( $sequence ) || $sequence < 1 || ! is_int( $recordedAt ) || $recordedAt < 0 ) {
            throw new \InvalidArgumentException( 'notification record sequence/timestamp must be valid integers' );
        }
        if ( ! is_int( $handlersTotal ) || $handlersTotal < 0
            || ! is_int( $handlersOk ) || $handlersOk < 0
            || ! is_int( $handlersFailed ) || $handlersFailed < 0
            || $handlersOk + $handlersFailed > $handlersTotal ) {
            throw new \InvalidArgumentException( 'notification record handler tallies must be coherent' );
        }
        if ( ! is_string( $deliverability ) || $deliverability === '' ) {
            throw new \InvalidArgumentException( 'notification record deliverability must be a non-empty token' );
        }

        $this->sequence        = $sequence;
        $this->eventName       = (string) $eventName;
        $this->triggerId       = $triggerId;
        $this->templateId      = $templateId;
        $this->owner           = $owner;
        $this->deliverability  = $deliverability;
        $this->handlersTotal   = $handlersTotal;
        $this->handlersOk      = $handlersOk;
        $this->handlersFailed  = $handlersFailed;
        $this->recordedAt      = $recordedAt;
    }

    /**
     * @return int
     */
    public function sequence() {
        return $this->sequence;
    }

    /**
     * @return string
     */
    public function eventName() {
        return $this->eventName;
    }

    /**
     * @return string|null
     */
    public function triggerId() {
        return $this->triggerId;
    }

    /**
     * @return string|null
     */
    public function templateId() {
        return $this->templateId;
    }

    /**
     * @return string|null
     */
    public function owner() {
        return $this->owner;
    }

    /**
     * @return string
     */
    public function deliverability() {
        return $this->deliverability;
    }

    /**
     * @return int
     */
    public function handlersTotal() {
        return $this->handlersTotal;
    }

    /**
     * @return int
     */
    public function handlersOk() {
        return $this->handlersOk;
    }

    /**
     * @return int
     */
    public function handlersFailed() {
        return $this->handlersFailed;
    }

    /**
     * @return int
     */
    public function recordedAt() {
        return $this->recordedAt;
    }
}
