<?php
/**
 * Financial operation result value object (Phase 4.6).
 *
 * Structured, attributable outcome of ONE engine execution attempt:
 * which operation, which owner, the terminal status, a stable value-free
 * error code, the handler's own data contract (on committed outcomes
 * only), the attempt number, the idempotency anchor, and the SEPARATE
 * event-notification summary.
 *
 * THE NOTIFICATION IS NOT THE OPERATION: `committed` is decided solely by
 * the operation reaching its valid, recorded terminal state. Event
 * dispatch failures NEVER downgrade a committed outcome (P4.6 §E) — they
 * are reported inside `notification()` only.
 *
 * Status vocabulary (closed, extended P7.1-A):
 *   committed · duplicate_refused · denied · invalid · failed ·
 *   reserved · outcome_unknown
 *
 * Error-code vocabulary (closed, extended P7.1-A):
 *   ok · duplicate_operation · invalid_operation · invalid_request ·
 *   unauthenticated · forbidden · execution_failed ·
 *   registry_claim_required · registry_claim_busy ·
 *   registry_invalid_operation ·
 *   registry_prefix_violation · registry_protected_prefix ·
 *   registry_duplicate_operation ·
 *   storage_failure · reserved_unresolved · ambiguous_outcome
 *
 * No exception payloads, no secrets, no context values — exception
 * CLASS names only, and never inside logs.
 *
 * @package SMA\Core\Financial
 */

namespace SMA\Core\Financial;

final class FinancialOperationResult {

    const STATUS_COMMITTED   = 'committed';
    const STATUS_DUPLICATED  = 'duplicate_refused';
    const STATUS_DENIED      = 'denied';
    const STATUS_INVALID     = 'invalid';
    const STATUS_FAILED      = 'failed';

    /* P7.1-A additions (durable storage vocabulary). */
    const STATUS_RESERVED        = 'reserved';
    const STATUS_OUTCOME_UNKNOWN = 'outcome_unknown';

    const OP_OK            = 'ok';
    const ERR_DUPLICATE    = 'duplicate_operation';
    const ERR_INVALID_OP   = 'invalid_operation';
    const ERR_INVALID_REQ  = 'invalid_request';
    const ERR_UNAUTH       = 'unauthenticated';
    const ERR_FORBIDDEN    = 'forbidden';
    const ERR_EXECUTION    = 'execution_failed';

    /* P7.1-A additions. */
    const ERR_STORAGE      = 'storage_failure';
    const ERR_RESERVED     = 'reserved_unresolved';
    const ERR_AMBIGUOUS    = 'ambiguous_outcome';

    const ERR_REG_CLAIM_REQUIRED     = 'registry_claim_required';
    const ERR_REG_CLAIM_BUSY         = 'registry_claim_busy';
    const ERR_REG_INVALID_OP         = 'registry_invalid_operation';
    const ERR_REG_PREFIX_VIOLATION   = 'registry_prefix_violation';
    const ERR_REG_PROTECTED_PREFIX   = 'registry_protected_prefix';
    const ERR_REG_DUPLICATE          = 'registry_duplicate_operation';

    const NOTIFICATION_ATTEMPTED = 'attempted';
    const NOTIFICATION_LISTENERS = 'listeners';
    const NOTIFICATION_OK        = 'listeners_ok';
    const NOTIFICATION_FAILED    = 'listeners_failed';

    /**
     * @var string
     */
    private $operationId;

    /**
     * @var string The owner recorded in the registry ('core' or a full module id).
     */
    private $owner;

    /**
     * @var string One of the STATUS_* values.
     */
    private $status;

    /**
     * @var string One of the ERR_* codes ('' when ok).
     */
    private $errorCode;

    /**
     * @var array<string, scalar|null> Handler data contract (committed only).
     */
    private $data;

    /**
     * @var string|null
     */
    private $idempotencyKey;

    /**
     * @var int|null Ledger sequence of the ORIGINAL committed attempt
     *                (duplicate_refused results reference it; null otherwise).
     */
    private $originalSequence;

    /**
     * @var int 1-based attempt number of THIS result within the idempotency
     *           key (or the operation when no key was supplied).
     */
    private $attempt;

    /**
     * @var array<string, scalar|null>|null
     */
    private $notification;

    /**
     * @var string|null Exception class for failed executions (value-free).
     */
    private $exceptionClass;

    /**
     * @var string|null Stable 32-hex attempt identity (P7.1-A). Set when
     *                  the result was produced by the durable lifecycle —
     *                  the correlation identity for the attempt row and
     *                  the terminal record (DTO exposure for providers).
     */
    private $attemptUid;

    /**
     * @param string $operationId
     * @param string $owner
     * @param string $status          STATUS_* constant.
     * @param string $errorCode       ERR_* code ('' with STATUS_COMMITTED).
     * @param array<string, scalar|null> $data
     * @param string|null $idempotencyKey
     * @param int $attempt
     * @param array<string, scalar|null>|null $notification
     * @param int|null  $originalSequence
     * @param string|null $exceptionClass
     * @param string|null $attemptUid  32-hex attempt identity (P7.1-A).
     */
    public function __construct(
        $operationId,
        $owner,
        $status,
        $errorCode,
        array $data = [],
        $idempotencyKey = null,
        $attempt = 1,
        array $notification = null,
        $originalSequence = null,
        $exceptionClass = null,
        $attemptUid = null
    ) {
        if ( $status === self::STATUS_COMMITTED && $errorCode !== '' ) {
            throw new \InvalidArgumentException( 'a committed financial operation result cannot carry an error code' );
        }
        if ( $status !== self::STATUS_COMMITTED && (string) $errorCode === '' ) {
            throw new \InvalidArgumentException( 'a non-committed financial operation result must carry an error code' );
        }

        $this->operationId     = (string) $operationId;
        $this->owner           = (string) $owner;
        $this->status          = (string) $status;
        $this->errorCode       = (string) $errorCode;
        $this->data            = $data;
        $this->idempotencyKey  = $idempotencyKey;
        $this->attempt         = (int) $attempt;
        $this->notification    = $notification;
        $this->originalSequence = $originalSequence !== null ? (int) $originalSequence : null;
        $this->exceptionClass  = $exceptionClass;
        $this->attemptUid      = is_string( $attemptUid ) && preg_match( '/^[a-f0-9]{32}$/', $attemptUid ) === 1
            ? $attemptUid
            : null;
    }

    /**
     * @return string
     */
    public function operationId() {
        return $this->operationId;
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
    public function status() {
        return $this->status;
    }

    /**
     * @return bool
     */
    public function committed() {
        return $this->status === self::STATUS_COMMITTED;
    }

    /**
     * @return string
     */
    public function errorCode() {
        return $this->errorCode;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function data() {
        return $this->data;
    }

    /**
     * @return string|null
     */
    public function idempotencyKey() {
        return $this->idempotencyKey;
    }

    /**
     * @return int|null
     */
    public function originalSequence() {
        return $this->originalSequence;
    }

    /**
     * @return int
     */
    public function attempt() {
        return $this->attempt;
    }

    /**
     * Notification summary, or null when no event was published for this
     * outcome. Keys (when present): attempted, listeners, listeners_ok,
     * listeners_failed (counts — never identities, never payloads).
     *
     * @return array<string, scalar|null>|null
     */
    public function notification() {
        return $this->notification;
    }

    /**
     * @return string|null
     */
    public function exceptionClass() {
        return $this->exceptionClass;
    }

    /**
     * Stable 32-hex attempt identity (P7.1-A), or null when this result
     * was produced without durable correlation (in-process mode /
     * pre-claim gate refusals under the in-process ledger).
     *
     * @return string|null
     */
    public function attemptUid() {
        return $this->attemptUid;
    }
}
