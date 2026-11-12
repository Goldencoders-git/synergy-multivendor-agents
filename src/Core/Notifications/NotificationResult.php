<?php
/**
 * Notification result value object (Phase 4.7).
 *
 * Structured, value-free outcome of ONE engine processing pass for one
 * inbound event: which event, how many triggers matched, the per-trigger
 * attempt table (rendered/delivery counts), and the overall terminal
 * state. NEVER a business result — notification processing is always
 * side-effect accounting, not success/failure of the operation the event
 * came from (P4.7 §2.5: notification failures never alter business or
 * financial outcomes).
 *
 * Status vocabulary (closed, for the WHOLE pass):
 *   completed           · empty (no trigger matched) ·
 *   unavailable_module  (all matched triggers belonged to a module the
 *                        availability probe reported unavailable) ·
 *   failed              (at least one matched trigger could not complete)
 *
 * Error-code vocabulary (closed):
 *   ok · empty · rendering_failed · internal ·
 *   registry_claim_required · registry_claim_busy ·
 *   registry_invalid_entry · registry_prefix_violation ·
 *   registry_protected_prefix · registry_duplicate ·
 *   registry_dangling_template ·
 *   unknown_template · unknown_event (recorded, informational)
 *
 * No event payloads, no rendered content, no recipient data — exception
 * CLASS names only, and never inside logs.
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationResult {

    const STATUS_COMPLETED   = 'completed';
    const STATUS_EMPTY       = 'empty';
    const STATUS_UNAVAILABLE = 'unavailable_module';
    const STATUS_FAILED      = 'failed';

    const OP_OK          = 'ok';
    const OP_EMPTY       = 'empty';
    const ERR_RENDER     = 'rendering_failed';
    const ERR_INTERNAL   = 'internal';

    const ERR_REG_CLAIM_REQUIRED      = 'registry_claim_required';
    const ERR_REG_CLAIM_BUSY          = 'registry_claim_busy';
    const ERR_REG_INVALID_ENTRY       = 'registry_invalid_entry';
    const ERR_REG_PREFIX_VIOLATION    = 'registry_prefix_violation';
    const ERR_REG_PROTECTED_PREFIX    = 'registry_protected_prefix';
    const ERR_REG_DUPLICATE           = 'registry_duplicate';
    const ERR_REG_DANGLING_TEMPLATE   = 'registry_dangling_template';

    const ERR_UNKNOWN_TEMPLATE        = 'unknown_template';
    const ERR_UNKNOWN_EVENT           = 'unknown_event';

    const RENDER_OK  = 'rendered';
    const RENDER_BAD = 'rendering_failed';

    /**
     * @var string The inbound event type processed (or '' for a direct
     *              run with no event context).
     */
    private $eventName;

    /**
     * @var string One of the STATUS_* values.
     */
    private $status;

    /**
     * @var string One of the ERR_* codes ('ok' when completed/empty).
     */
    private $errorCode;

    /**
     * @var array<int, array<string, scalar|null>> Per matched trigger, in
     *      trigger acceptance order:
     *      triggerId, templateId, owner, deliverability
     *      (rendered|rendering_failed|unavailable_module|unknown_template),
     *      handlers_total, handlers_ok, handlers_failed.
     *      Content, payloads and identities are NEVER included.
     */
    private $attempts;

    /**
     * @param string $eventName
     * @param string $status
     * @param string $errorCode
     * @param array<int, array<string, scalar|null>> $attempts
     */
    public function __construct( $eventName, $status, $errorCode, array $attempts = [] ) {
        $this->eventName  = (string) $eventName;
        $this->status     = (string) $status;
        $this->errorCode  = (string) $errorCode;
        $this->attempts   = $attempts;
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
    public function status() {
        return $this->status;
    }

    /**
     * A pass is COMPLETE when the engine processed every matched trigger
     * to a terminal, structurally-recorded state. It is NOT a business
     * outcome and MUST NOT be treated as one.
     *
     * @return bool
     */
    public function completed() {
        return $this->status === self::STATUS_COMPLETED;
    }

    /**
     * @return string
     */
    public function errorCode() {
        return $this->errorCode;
    }

    /**
     * @return array<int, array<string, scalar|null>>
     */
    public function attempts() {
        return $this->attempts;
    }

    /**
     * @return int
     */
    public function matchedCount() {
        return count( $this->attempts );
    }

    /**
     * @return int
     */
    public function handlersOkTotal() {
        $n = 0;
        foreach ( $this->attempts as $attempt ) {
            $n += (int) $attempt['handlers_ok'];
        }

        return $n;
    }

    /**
     * @return int
     */
    public function handlersFailedTotal() {
        $n = 0;
        foreach ( $this->attempts as $attempt ) {
            $n += (int) $attempt['handlers_failed'];
        }

        return $n;
    }
}
