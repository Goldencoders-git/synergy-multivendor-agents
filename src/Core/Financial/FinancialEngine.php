<?php
/**
 * Core Financial Engine (Phase 4.6).
 *
 * Mandatory Core infrastructure — REUSABLE executive layer for future
 * commercial phases. Deliberately policy-free: the engine executes
 * operations REGISTERED BY THEIR OWNERS with owners' own handlers; it
 * contains no commission rules, no balances, no currencies, no
 * settlement/withdrawal logic, no double-entry semantics and no amount
 * arithmetic of any kind. The P4.6 brief (§4) requires exactly this
 * separation; every unresolved accounting/policy decision stays with its
 * future decision-maker instead of being silently invented here.
 *
 * What the engine hard-guarantees (all pinned by
 * tests/unit/run-core-financial.php):
 *
 *  A. THE REGISTRY  — one FinancialOperationRegistry, claim-bound
 *     ownership exactly like the P4.5 module service model: `core.`-prefix
 *     ids reserved to Core, `<claimant>.'-prefix ids, duplicates refused,
 *     no replacement/removal of accepted operations, engine-contained
 *     rollback recovery for refused registrations.
 *
 *  B. THE EXECUTION BOUNDARY — deterministic, fail-closed funnel:
 *       1. unknown operation → structured `invalid` (never a naked throw);
 *       2. identity → anonymous means `unauthenticated` (fail-closed);
 *       3. capability → P4.2 AccessManager on the REQUEST's identity;
 *          anything not explicitly allowed is `denied`;
 *       4. duplicate protection (below) BEFORE any execution attempt;
 *       5. operational pre-validation (owner's own fail-closed hook);
 *       6. execution in a Throwable cage — one throwing handler can
 *          never break the engine or other operations;
 *       7. structured result for EVERY terminal outcome.
 *     Transport concerns (HTTP nonce/CSRF) belong to the calling REST or
 *     admin channel (AccessManager::requireNonceGate) BEFORE the engine
 *     is invoked — the split Phase 1 standardized.
 *
 *  C. DUPLICATE-OPERATION PROTECTION — in-process idempotency: an
 *     idempotency key that has a COMMITTED outcome is consumed forever
 *     (until process end); repeating it returns a `duplicate_refused`
 *     result referencing the original record WITHOUT re-running the
 *     handler. A key is consumed by COMMITTED outcomes only: FAILED or
 *     refused attempts do not burn the key (deterministic retryable), and
 *     every attempt of any kind is independently recorded.
 *
 *  D. RECORDS — append-only in-process ledger (FinancialRecordLedger):
 *     every terminal attempt appends one immutable, attributable record.
 *     No overwrite, no delete, history readable per operation, per key
 *     and per sequence. NOT DURABLE in this phase: cross-request storage
 *     is BLOCKED pending the explicit owner storage/schema decision —
 *     documented, not silently approximated.
 *
 *  E. EVENT INTEGRATION — after a terminal outcome is recorded, exactly
 *     one event is published through the P4.3 DispatcherInterface
 *     (committed after a commit; failed after a failed execution;
 *     refused after any refused attempt). The event NOTIFICATION result
 *     is CARRIED SEPARATELY in FinancialOperationResult::notification()
 *     and NEVER downgrades the operation's own status (a throwing
 *     listener cannot falsely turn a commit into a failure). No novelty
 *     beyond what P4.3 guarantees; module event-subscription BINDING
 *     remains the declared P4.5 limitation and is not claimed here.
 *
 *  F. FAILURE ISOLATION — operation-level problems produce structured
 *     results, never exceptions; construction errors (bad wiring, invalid
 *     identifiers) throw fail-closed AT THE BOUNDARY THAT CAUSED THEM.
 *     Logs carry ids, statuses and exception CLASS names only — never
 *     payloads, context values, handler data, or exception messages.
 *
 * @package SMA\Core\Financial
 */

namespace SMA\Core\Financial;

use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Logging\Logger;
use SMA\Core\Financial\Durable\FinancialClaimConflictException;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialDurableLedger;
use SMA\Core\Financial\Durable\FinancialJournalEntry;
use SMA\Core\Financial\Durable\FinancialJournalLedger;
use SMA\Core\Financial\Durable\FinancialJournalLine;
use SMA\Core\Financial\Durable\FinancialStorageException;

final class FinancialEngine {

    const EVENT_OPERATION_COMMITTED = 'core.financial.operation.committed';
    const EVENT_OPERATION_FAILED    = 'core.financial.operation.failed';
    const EVENT_OPERATION_REFUSED   = 'core.financial.operation.refused';

    /**
     * Recorded owner marker for refusals of UNKNOWN operation ids (the
     * id never belonged to any owner — historical records must still be
     * non-blank and attributable).
     */
    const UNKNOWN_OWNER = 'unknown';

    /**
     * SQL-only retry budget per durable lifecycle stage within one
     * request (P7.1-A; mirrors FinancialDurableLedger::SQL_RETRY_BUDGET):
     * ambiguous commits are retried ONLY through safe, guarded SQL
     * transitions — a handler is NEVER re-invoked by any retry.
     */
    const SQL_RETRY_BUDGET = 3;

    /**
     * @var FinancialOperationRegistry
     */
    private $registry;

    /**
     * @var FinancialLedgerInterface Read/append surface for execution
     *                               records: the Phase 4.6 in-process
     *                               ledger, or the P7.1-A durable ledger
     *                               when durable mode is wired (then it
     *                               also owns the T1/T2/T2b/T3 lifecycle).
     */
    private $ledger;

    /**
     * @var FinancialDurableLedger|null Durable P7.1-A lifecycle+storage
     *      adapter. Null = Phase 4.6 in-process behavior (unchanged).
     *      Once wired it is NEVER replaced at runtime silently (invariant
     *      #15: no silent fallback from durable to in-process storage).
     */
    private $durable;

    /**
     * @var FinancialJournalLedger|null P7.1-B durable Journal storage
     *      engine. Null = Journal disabled (D18): operations run the
     *      unchanged P7.1-A lifecycle and post no Journal entries. When
     *      wired, posting happens ONLY after successful T3, in its own
     *      transaction, and a Journal failure NEVER downgrades the
     *      finalized ledger outcome (observable defects instead).
     */
    private $journal;

    /**
     * @var PermissionCheckerInterface
     */
    private $access;

    /**
     * @var EventDispatcherInterface|null Held for publication only; never
     *                                    exposed and never ownership-checked.
     *                                    Null only under explicit "no event
     *                                    channel" wiring (tests).
     */
    private $events;

    /**
     * @var Logger|null Own 'core.financial' channel (scrubbed by policy).
     */
    private $logger;

    /**
     * @var callable ( ): int timestamp source (injectable for
     *               deterministic tests; defaults to time()).
     */
    private $clock;

    /**
     * @var array<string, array{sequence: int, attempt: int}> Committed
     *      idempotency anchors, key => original commit reference.
     */
    private $committedByKey = [];

    /**
     * @var array<string, int> Attempt counters: "<key>" or "#<operationId>".
     */
    private $attempts = [];

    /**
     * @param PermissionCheckerInterface      $access   P4.2 authorization port.
     * @param EventDispatcherInterface|null   $events   P4.3 publication port; null is
     *                                       only acceptable under explicit
     *                                       session-neutral wiring (kernel
     *                                       always passes a real dispatcher).
     * @param Logger|null                  $logger   'core.financial' channel.
     * @param FinancialOperationRegistry|null $registry Injected registry (tests); a clean internal one by default.
     * @param callable|null                $clock    ( ): int timestamp source.
     * @param FinancialDurableLedger|null  $durable  P7.1-A durable lifecycle
     *                                       adapter. Non-null switches the
     *                                       engine to durable mode (claims,
     *                                       attempts, terminal records and
     *                                       sequences live in the approved
     *                                       tables). Null preserves the
     *                                       Phase 4.6 in-process behavior
     *                                       byte-for-byte.
     * @param FinancialJournalLedger|null $journal  P7.1-B Journal storage
     *                                       engine (additive, appended
     *                                       LAST). Only meaningful when
     *                                       $durable is non-null; null
     *                                       keeps Journal posting disabled
     *                                       (D18) with zero behavior change.
     */
    public function __construct(
        PermissionCheckerInterface $access,
        EventDispatcherInterface $events = null,
        Logger $logger = null,
        FinancialOperationRegistry $registry = null,
        $clock = null,
        FinancialDurableLedger $durable = null,
        FinancialJournalLedger $journal = null
    ) {
        $this->access   = $access;
        $this->events   = $events;
        $this->logger   = $logger;
        $this->registry = $registry !== null ? $registry : new FinancialOperationRegistry();
        $this->durable  = $durable;
        $this->ledger   = $durable !== null ? $durable : new FinancialRecordLedger();
        $this->journal  = ( $durable !== null && $journal instanceof FinancialJournalLedger ) ? $journal : null;
        $this->clock    = is_callable( $clock ) ? $clock : static function () {
            return time();
        };
    }

    /* ------------------------------------------------------------------
     * Registration surfaces (capability A) — claim-bound, engine-issued.
     * Caller contract: use the surface, then closeRegistration() in the
     * same logical block; exactly one claim may be open at any time.
     * ----------------------------------------------------------------- */

    /**
     * Core's own registration surface (ids under 'core.').
     *
     * @return FinancialOperationRegistry
     * @throws FinancialDenied
     */
    public function coreRegistrationSurface() {
        $this->registry->openClaim( 'core' );

        return $this->registry;
    }

    /**
     * A module's registration surface, issued under the module's FULL
     * module id. Identifier validation reuses the P4.4 ModuleId rules —
     * these are the very ids the Module Manager already guarantees to
     * exist, so no second id super-system is invented.
     *
     * @param string $fullModuleId
     * @return FinancialOperationRegistry
     * @throws FinancialDenied Invalid module identifier.
     */
    public function moduleRegistrationSurface( $fullModuleId ) {
        try {
            new \SMA\Core\Contracts\ModuleId( (string) $fullModuleId );
        } catch ( \InvalidArgumentException $e ) {
            throw new FinancialDenied( FinancialOperationResult::ERR_REG_INVALID_OP, null );
        }
        $this->registry->openClaim( (string) $fullModuleId );

        return $this->registry;
    }

    /**
     * @return void
     */
    public function closeRegistration() {
        $this->registry->closeClaim();
    }

    /**
     * ENGINE-contained registration recovery (mirrors the P4.5
     * manager-only rollback): removes every accepted operation of exactly
     * one owner. Never exposed via a registration surface.
     *
     * @param string $fullOwnerId
     * @return string[] Removed ids (acceptance order).
     */
    public function rollbackRegistrationsOf( $fullOwnerId ) {
        return $this->registry->rollbackOwner( $fullOwnerId );
    }

    /* ------------------------------------------------------------------
     * Read-only registry introspection (no registry internals leak).
     * ----------------------------------------------------------------- */

    /**
     * @param string $id
     * @return bool
     */
    public function hasOperation( $id ) {
        return $this->registry->has( $id );
    }

    /**
     * @param string $id
     * @return string|null
     */
    public function operationOwner( $id ) {
        return $this->registry->ownerOf( $id );
    }

    /**
     * @return string[]
     */
    public function operationIds() {
        return $this->registry->ids();
    }

    /**
     * @param string $idempotencyKey
     * @return bool Whether the key holds a committed outcome. In-process:
     *              the local anchor map. Durable: the registry state
     *              (consumed_committed is THE durable truth; registry
     *              rows are never deleted).
     */
    public function isCommitted( $idempotencyKey ) {
        if ( ! is_string( $idempotencyKey ) ) {
            return false;
        }
        if ( $this->durable !== null ) {
            $state = $this->durable->keyStateFor( $idempotencyKey );

            return $state !== null && $state['state'] === FinancialDurableLedger::R_CONSUMED_COMMITTED;
        }

        return isset( $this->committedByKey[ $idempotencyKey ] );
    }

    /**
     * @return FinancialLedgerInterface The engine's execution-record
     *                                  surface: in-process FinancialRecordLedger
     *                                  or the P7.1-A durable ledger.
     */
    public function ledger() {
        return $this->ledger;
    }

    /**
     * P7.1-B recovery surface: the registered operation's Journal
     * MAPPER only (pure; never the handler). Null when the operation is
     * unknown or carries no mapper. Used by FinancialJournalRecovery —
     * recovery never receives this engine, the registry, or any handler.
     *
     * @param string $operationId
     * @return callable|null
     */
    public function journalMapperFor( $operationId ) {
        $operation = $this->registry->operationFor( (string) $operationId );

        return $operation !== null ? $operation->journalMapper() : null;
    }

    /* ------------------------------------------------------------------
     * Execution boundary (capability B + C + E + F).
     * ----------------------------------------------------------------- */

    /**
     * Execute one registered operation. See the class doc for the exact
     * funnel ordering and all failure semantics. Never throws for
     * operation-level problems — every outcome is a structured result.
     *
     * @param FinancialOperationRequest $request
     * @param string                    $operationId
     * @return FinancialOperationResult
     */
    public function execute( FinancialOperationRequest $request, $operationId ) {
        $operationId = (string) $operationId;
        $operation   = $this->registry->operationFor( $operationId );

        // Attempt identity (P7.1-A): generated at attempt start from
        // CSPRNG, stable for THIS attempt's whole lifecycle — persisted
        // with the durable attempt row, the terminal record and exposed
        // to handlers/providers as the correlation id. 128 bits of
        // randomness; uniqueness is structural (uq_attempt_uid).
        $attemptUid = bin2hex( random_bytes( 16 ) );

        // 1. Unknown operation: structured invalid. NOT a throw. The answer
        //    is identical for every caller (no existence oracle). The
        //    refusal is recorded under the explicit UNKNOWN_OWNER marker —
        //    never an empty/blank owner.
        if ( $operation === null ) {
            return $this->refuse( $operationId, self::UNKNOWN_OWNER, null, FinancialOperationResult::ERR_INVALID_OP, FinancialOperationResult::STATUS_INVALID, 1, [], null, null, $attemptUid );
        }

        $owner      = (string) $this->registry->ownerOf( $operationId );
        $key        = $request->idempotencyKey();
        $attemptKey = $key !== null ? (string) $key : '#' . $operationId;
        $attempt    = ( isset( $this->attempts[ $attemptKey ] ) ? $this->attempts[ $attemptKey ] : 0 ) + 1;
        $this->attempts[ $attemptKey ] = $attempt;

        // Durable mode (P7.1-A): identical funnel ordering, durable state.
        if ( $this->durable !== null ) {
            return $this->executeDurable( $request, $operationId, $operation, $owner, $key, $attempt, $attemptUid );
        }

        // 2. Identity: fail-closed — anonymous is unauthenticated.
        $identity = $request->identity();
        if ( ! $identity->isLoggedIn() ) {
            return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_UNAUTH, FinancialOperationResult::STATUS_DENIED, $attempt, [], null, null, $attemptUid );
        }

        // 3. Capability through the P4.2 manager — explicit ALLOW only.
        $decision = $this->access->requireCapability( $operation->capability(), $identity );
        if ( ! $decision instanceof AccessDecision || ! $decision->isAllowed() ) {
            return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_FORBIDDEN, FinancialOperationResult::STATUS_DENIED, $attempt, [], null, null, $attemptUid );
        }

        // 4. Duplicate protection: a key that already committed is consumed
        //    forever in-process. No re-execution; the answer references the
        //    original commit record.
        if ( $key !== null && isset( $this->committedByKey[ (string) $key ] ) ) {
            $anchor = $this->committedByKey[ (string) $key ];

            return $this->refuse(
                $operationId,
                $owner,
                $request,
                FinancialOperationResult::ERR_DUPLICATE,
                FinancialOperationResult::STATUS_DUPLICATED,
                $attempt,
                [],
                $anchor['sequence'],
                null,
                $attemptUid
            );
        }

        // 5. Owner's own fail-closed pre-validation (business-shape checks
        //    stay INSIDE the owning module — Core invents none).
        if ( $operation->preValidator() !== null ) {
            try {
                $verdict = call_user_func( $operation->preValidator(), $request );
            } catch ( \Throwable $e ) {
                return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_INVALID_REQ, FinancialOperationResult::STATUS_INVALID, $attempt, [], null, get_class( $e ), $attemptUid );
            }
            if ( is_string( $verdict ) && $verdict !== '' ) {
                // The owner's own refusal code is surfaced as value-free
                // transaction data; the ENGINE's closed code stays stable.
                return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_INVALID_REQ, FinancialOperationResult::STATUS_INVALID, $attempt, [ 'operationErrorCode' => $verdict ], null, null, $attemptUid );
            }
            if ( $verdict !== null ) {
                return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_INVALID_REQ, FinancialOperationResult::STATUS_INVALID, $attempt, [], null, null, $attemptUid );
            }
        }

        // 6. Execution in a Throwable cage. A handler that throws OR
        //    breaks its data contract produces a terminal FAILED attempt:
        //    never a silent partial, never a fake success.
        //    P7.1-A: handlers ALWAYS receive the stable attempt identity
        //    as the second correlation argument (1-arg callables are
        //    unaffected — PHP ignores extra user-callable arguments).
        try {
            $data = call_user_func( $operation->executor(), $request, $attemptUid );
            if ( ! is_array( $data ) || ! self::validDataMap( $data ) ) {
                throw new \UnexpectedValueException( 'financial handler data contract breach' );
            }
        } catch ( \Throwable $e ) {
            return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_EXECUTION, FinancialOperationResult::STATUS_FAILED, $attempt, [], null, get_class( $e ), $attemptUid );
        }

        // 7. Commit = historical record FIRST, then the idempotency anchor,
        //    then notification. History cannot lie about a commit.
        $committed = new FinancialOperationResult(
            $operationId,
            $owner,
            FinancialOperationResult::STATUS_COMMITTED,
            '',
            $data,
            $key,
            $attempt,
            null,
            null,
            null,
            $attemptUid
        );
        $record = $this->record( $committed );
        if ( $key !== null ) {
            $this->committedByKey[ (string) $key ] = [
                'sequence' => $record->sequence(),
                'attempt'  => $attempt,
            ];
        }
        $this->log( 'info', sprintf( "Financial operation '%s' committed", $operationId ), $operationId );

        return $this->finalizeWithNotification( $committed );
    }

    /* ==================================================================
     * P7.1-A durable execution path.
     *
     * Funnel ordering STRICTLY mirrors the in-process boundary:
     *   1. unknown op            (shared, above)
     *   2. identity fail-closed
     *   3. capability fail-closed
     *   4. duplicate/reserved consult — durable REGISTRY state; a
     *      consumed_committed key returns a duplicate_refused with the
     *      ORIGINAL sequence; a reserved key returns a controlled
     *      no-execution response; a free key proceeds to the atomic
     *      claim/reclaim. The handler is NEVER invoked on any of these.
     *   5. owner pre-validation fail-closed refusals — BEFORE T1, so a
     *      hopeless request never reserves a durable key.
     *   6. T1 atomic claim + durable intent → T2 execution lease →
     *      caged handler (2-arg, attemptUid correlation) → T2b outcome
     *      capture → T3 atomic terminalization.
     *   7. structured result for EVERY terminal outcome; ambiguous
     *      outcomes NEVER guessed (reconcile → committed / rollback
     *      re-runnable SQL-only step / parked outcome_unknown).
     * ================================================================== */

    /**
     * Durable execution funnel (see class P7.1-A block above). Never
     * throws for operation-level problems: every outcome is structured.
     *
     * @param FinancialOperationRequest $request
     * @param string           $operationId
     * @param FinancialOperation $operation
     * @param string           $owner
     * @param string|null      $key
     * @param int              $attempt
     * @param string           $attemptUid 32-hex attempt identity.
     * @return FinancialOperationResult
     */
    private function executeDurable( $request, $operationId, $operation, $owner, $key, $attempt, $attemptUid ) {
        // 2. Identity: fail-closed — anonymous is unauthenticated.
        $identity = $request->identity();
        if ( ! $identity->isLoggedIn() ) {
            return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_UNAUTH, FinancialOperationResult::STATUS_DENIED, $attempt, [], null, null, $attemptUid );
        }

        // 3. Capability through the P4.2 manager — explicit ALLOW only.
        $decision = $this->access->requireCapability( $operation->capability(), $identity );
        if ( ! $decision instanceof AccessDecision || ! $decision->isAllowed() ) {
            return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_FORBIDDEN, FinancialOperationResult::STATUS_DENIED, $attempt, [], null, null, $attemptUid );
        }

        // 4. Durable duplicate/reserved consult (pre-claim; the durable
        //    registry is THE truth; rows are never deleted; the handler
        //    is NEVER invoked on any resolved state).
        if ( $key !== null ) {
            $state = $this->durable->keyStateFor( $key );
            if ( $state !== null && $state['state'] === FinancialDurableLedger::R_CONSUMED_COMMITTED ) {
                return $this->refuse(
                    $operationId,
                    $owner,
                    $request,
                    FinancialOperationResult::ERR_DUPLICATE,
                    FinancialOperationResult::STATUS_DUPLICATED,
                    $attempt,
                    [],
                    $state['sequence'] !== null ? (int) $state['sequence'] : null,
                    null,
                    $attemptUid
                );
            }
            if ( $state !== null && $state['state'] !== FinancialDurableLedger::R_FREE ) {
                // reserved | consumed_effect: no committed outcome yet.
                // Controlled no-execution response; the (possibly external)
                // holder of the reservation is never disturbed. A `free`
                // key FALLS THROUGH to T1's atomic conditional reclaim.
                return $this->refuse(
                    $operationId,
                    $owner,
                    $request,
                    FinancialOperationResult::ERR_RESERVED,
                    FinancialOperationResult::STATUS_RESERVED,
                    $attempt,
                    [ 'registryState' => (string) $state['state'] ],
                    null,
                    null,
                    $attemptUid
                );
            }
            // Absent or `free` → T1 handles claim/atomic-reclaim.
        }

        // 5. Owner's own fail-closed pre-validation — BEFORE T1 so a
        //    hopeless request never reserves a durable key.
        if ( $operation->preValidator() !== null ) {
            try {
                $verdict = call_user_func( $operation->preValidator(), $request );
            } catch ( \Throwable $e ) {
                return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_INVALID_REQ, FinancialOperationResult::STATUS_INVALID, $attempt, [], null, get_class( $e ), $attemptUid );
            }
            if ( is_string( $verdict ) && $verdict !== '' ) {
                return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_INVALID_REQ, FinancialOperationResult::STATUS_INVALID, $attempt, [ 'operationErrorCode' => $verdict ], null, null, $attemptUid );
            }
            if ( $verdict !== null ) {
                return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_INVALID_REQ, FinancialOperationResult::STATUS_INVALID, $attempt, [], null, null, $attemptUid );
            }
        }

        // 6. T1 → T2 → handler → T2b → T3 (never an exception out).
        try {
            return $this->runDurableLifecycle( $request, $operationId, $operation, $owner, $key, $attempt, $attemptUid );
        } catch ( \Throwable $any ) {
            // Absolute containment: the durable pipeline must produce
            // structured outcomes; a naked throw here would break OTHER
            // operations' execution boundary. Surface as a controlled
            // outcome-unknown result (never fabricated terminal data).
            $this->log( 'error', sprintf( "Financial durable pipeline anomaly for '%s' [%s]", $operationId, get_class( $any ) ), $operationId );
            return $this->durableUnknownOutcome( $operationId, $owner, $request, $attempt, $attemptUid, FinancialOperationResult::ERR_STORAGE );
        }
    }

    /**
     * T1..T3 lifecycle against the durable adapter.
     *
     * @return FinancialOperationResult
     */
    private function runDurableLifecycle( $request, $operationId, $operation, $owner, $key, $attempt, $attemptUid ) {
        /* ---- T1: atomic claim + durable intent (handler gate) ---- */
        $sqlTries = 0;
        while ( true ) {
            try {
                $claim = $this->durable->claimAndCreateAttempt( $attemptUid, $operationId, $owner, $key, $attempt, $request->context() );
                break;
            } catch ( FinancialStorageException $e ) {
                if ( $e->outcome() === FinancialStorageException::OUTCOME_DEFINITE ) {
                    // Whole T1 rolled back server-side — no claim, no
                    // attempt row, key NOT reserved. Structured failure.
                    return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_STORAGE, FinancialOperationResult::STATUS_FAILED, $attempt, [], null, null, $attemptUid );
                }
                // Ambiguous COMMIT: fresh-connection probe. Claim and
                // intent are ONE transaction — the attempt row existing
                // proves the intent committed; absence proves the full
                // rollback (direct-connection criterion).
                $row = $this->probedAttemptRow( $attemptUid );
                if ( $row !== null ) {
                    $claim = array( 'outcome' => 'claimed' ); // committed
                    break;
                }
                if ( ++$sqlTries >= self::SQL_RETRY_BUDGET ) {
                    return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_STORAGE, FinancialOperationResult::STATUS_FAILED, $attempt, [], null, null, $attemptUid );
                }
                // Rollback side won: re-run the SQL-only claim. The claim
                // loop itself re-reads registry states and responds
                // in a controlled way to lost races.
            }
        }

        if ( $claim['outcome'] === 'duplicate_committed' ) {
            return $this->refuse(
                $operationId,
                $owner,
                $request,
                FinancialOperationResult::ERR_DUPLICATE,
                FinancialOperationResult::STATUS_DUPLICATED,
                $attempt,
                [],
                isset( $claim['sequence'] ) && $claim['sequence'] !== null ? (int) $claim['sequence'] : null,
                null,
                $attemptUid
            );
        }
        if ( $claim['outcome'] !== 'claimed' ) {
            return $this->refuse(
                $operationId,
                $owner,
                $request,
                FinancialOperationResult::ERR_RESERVED,
                FinancialOperationResult::STATUS_RESERVED,
                $attempt,
                [ 'registryState' => isset( $claim['registryState'] ) ? (string) $claim['registryState'] : 'unknown' ],
                null,
                null,
                $attemptUid
            );
        }

        /* ---- T2: execution lease (committed BEFORE the handler call) ---- */
        $executing = false;
        for ( $try = 0; $try < self::SQL_RETRY_BUDGET; $try++ ) {
            try {
                $this->durable->beginExecution( $attemptUid, (int) call_user_func( $this->clock ) );
                $executing = true;
                break;
            } catch ( FinancialStorageException $e ) {
                $row     = $this->probedAttemptRow( $attemptUid );
                $rowState = $row !== null ? (string) $row['state'] : null;
                if ( $rowState === FinancialDurableLedger::A_EXECUTING ) {
                    $executing = true; // the commit landed after all
                    break;
                }
                if ( $rowState === FinancialDurableLedger::A_PREPARED
                    && $e->outcome() === FinancialStorageException::OUTCOME_AMBIGUOUS ) {
                    continue; // rollback side won → SQL-only retry
                }
                // Definite failure or unexpected state: handler provably
                // never invoked. Leave the row for recovery (invariant #5:
                // unresolved reservation is NOT released here); structured
                // failure, and never a fabricated terminal record.
                return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_STORAGE, FinancialOperationResult::STATUS_FAILED, $attempt, [], null, null, $attemptUid );
            }
        }
        if ( ! $executing ) {
            // Budget exhausted on ambiguity: the row may or may not have
            // landed 'executing' — treat as uncertain-no-execution-yet and
            // do NOT retry the handler. Recovery closes it when stale.
            return $this->refuse( $operationId, $owner, $request, FinancialOperationResult::ERR_STORAGE, FinancialOperationResult::STATUS_FAILED, $attempt, [], null, null, $attemptUid );
        }

        /* ---- Handler (CAGED; 2-arg correlation; never re-invoked) ---- */
        $data         = null;
        $failureClass = null;
        try {
            $data = call_user_func( $operation->executor(), $request, $attemptUid );
            if ( ! is_array( $data ) || ! self::validDataMap( $data ) ) {
                throw new \UnexpectedValueException( 'financial handler data contract breach' );
            }
        } catch ( \Throwable $e ) {
            $data         = null;
            $failureClass = get_class( $e );
        }

        /* ---- T2b outcome capture (only on success; pre-T3 so a lost T3
         *      response is SQL-reconstructible) ---- */
        if ( $data !== null ) {
            $captured = false;
            for ( $try = 0; $try < self::SQL_RETRY_BUDGET; $try++ ) {
                try {
                    $this->durable->captureOutcome( $attemptUid, $data, (int) call_user_func( $this->clock ) );
                    $captured = true;
                    break;
                } catch ( FinancialStorageException $e ) {
                    $row = $this->probedAttemptRow( $attemptUid );
                    $rowOutcome = $row !== null && isset( $row['outcome_json'] ) ? $row['outcome_json'] : null;
                    if ( $rowOutcome !== null ) {
                        $captured = true; // landed after all
                        break;
                    }
                    $state = $row !== null ? (string) $row['state'] : null;
                    if ( $state === FinancialDurableLedger::A_EXECUTING
                        && $e->outcome() === FinancialStorageException::OUTCOME_AMBIGUOUS ) {
                        continue; // rollback side won → SQL-only retry
                    }
                    break; // definite failure or unexpected state
                }
            }
            if ( ! $captured ) {
                // Cannot establish durable terminalization truth. The
                // handler RAN — treat its effect as possible (external/
                // unknown class semantics, fail-safe). Park for controlled
                // resolution; never fabricate a terminal record; the
                // registry reservation is NOT released.
                return $this->parkDurableAttempt( $attemptUid, $operationId, $owner, $request, $attempt, FinancialOperationResult::ERR_STORAGE );
            }
        }

        /* ---- T3: terminalization (terminal record + registry final +
         *      attempt final — one atomic commit; approved triple bound
         *      to the handler outcome) ---- */
        $status       = $data !== null ? 'committed' : 'failed';
        $attemptState = $data !== null ? FinancialDurableLedger::A_COMMITTED : FinancialDurableLedger::A_FAILED_DEFINITIVE;
        $registryState = null;
        if ( $key !== null ) {
            $registryState = $data !== null
                ? FinancialDurableLedger::R_CONSUMED_COMMITTED
                : FinancialDurableLedger::R_FREE;
        }
        $spec = array(
            'status'         => $status,
            'errorCode'      => $data !== null ? '' : FinancialOperationResult::ERR_EXECUTION,
            'operationId'    => $operationId,
            'owner'          => $owner,
            'idempotencyKey' => $key,
            'attempt'        => $attempt,
            'registryState'  => $registryState,
            'attemptState'   => $attemptState,
        );

        $finalized = null;
        for ( $try = 0; $try < self::SQL_RETRY_BUDGET; $try++ ) {
            try {
                $finalized = $this->durable->finalizeAttempt( $attemptUid, $spec, (int) call_user_func( $this->clock ) );
                break;
            } catch ( FinancialStorageException $e ) {
                if ( $e->outcome() === FinancialStorageException::OUTCOME_AMBIGUOUS ) {
                    // Lost COMMIT response: reconcile (never guess).
                    $verdict = array( 'outcome' => 'unresolved', 'record' => null );
                    try {
                        $verdict = $this->durable->reconcileAmbiguousCommit( $attemptUid );
                    } catch ( FinancialStorageException $reconcileFailure ) {
                        $this->log( 'error', sprintf( "Financial reconcile anomaly for '%s' [%s]", $operationId, get_class( $reconcileFailure ) ), $operationId );
                    }
                    if ( $verdict['outcome'] === 'committed' && $verdict['record'] instanceof FinancialRecord ) {
                        return $this->settleDurableReconcile(
                            $operationId, $owner, $request, $attempt, $attemptUid, $verdict['record'], $data, $failureClass
                        );
                    }
                    if ( $verdict['outcome'] === 'rollback_proven' ) {
                        continue; // the whole T3 rolled back → SQL-only retry
                    }
                    // unresolved: park — the handler RAN; no terminal
                    // truth; reservation retained.
                    return $this->parkDurableAttempt( $attemptUid, $operationId, $owner, $request, $attempt, FinancialOperationResult::ERR_AMBIGUOUS );
                }
                // Definite T3 failure: full-transaction rollback, state
                // unchanged (attempt still executing). SQL-only retry.
            }
        }
        if ( $finalized instanceof FinancialRecord ) {
            // finalizeAttempt committed the terminal triple: respond from
            // the record's durable truth — never park a finalized attempt.
            return $this->settleDurableReconcile(
                $operationId, $owner, $request, $attempt, $attemptUid, $finalized, $data, $failureClass
            );
        }
        // Budget exhausted (definite): cannot durably establish truth.
        return $this->parkDurableAttempt( $attemptUid, $operationId, $owner, $request, $attempt, FinancialOperationResult::ERR_STORAGE );
    }

    /**
     * Fresh-connection attempt-row probe for ambiguity resolution. The
     * possibly-failed session's view is never trusted.
     *
     * @param string $attemptUid
     * @return array<string,mixed>|null
     */
    private function probedAttemptRow( $attemptUid ) {
        try {
            $this->durable->reconnect();
        } catch ( \Throwable $ignored ) {
            // The adapter reports reconnect problems on the next query.
        }
        return $this->durable->attemptRowFor( $attemptUid );
    }

    /**
     * Build the structured response AFTER the durable commit (record
     * already exists — never a second record for the same attempt).
     *
     * @return FinancialOperationResult
     */
    private function settleDurableReconcile(
        $operationId,
        $owner,
        $request,
        $attempt,
        $attemptUid,
        FinancialRecord $record,
        $data,
        $failureClass
    ) {
        $key = $request !== null ? $request->idempotencyKey() : null;

        if ( $record->status() === 'committed' && $data !== null ) {
            $committed = new FinancialOperationResult(
                $operationId, $owner, FinancialOperationResult::STATUS_COMMITTED, '',
                $data, $key, $attempt, null, $record->sequence(), null, $attemptUid
            );
            if ( $key !== null ) {
                $this->committedByKey[ (string) $key ] = array(
                    'sequence' => $record->sequence(),
                    'attempt'  => $attempt,
                );
            }
            $this->log( 'info', sprintf( "Financial operation '%s' committed (reconciled)", $operationId ), $operationId );

            // P7.1-B: Journal posting AFTER successful T3 (the terminal
            // record already exists), in the Journal's OWN transaction.
            // Never downgrades this finalized outcome; failures become
            // observable defects.
            $this->postJournalEntryForCommitted( $operationId, $owner, $record, $data, $request );

            return $this->finalizeWithNotification( $committed );
        }

        if ( $record->status() === 'failed' ) {
            $failed = new FinancialOperationResult(
                $operationId, $owner, FinancialOperationResult::STATUS_FAILED,
                FinancialOperationResult::ERR_EXECUTION, [], $key, $attempt, null, null, $failureClass, $attemptUid
            );
            $this->log( 'error', sprintf( "Financial operation '%s' failed (reconciled)", $operationId ), $operationId );
            return $this->finalizeWithNotification( $failed );
        }

        // Contradiction (e.g. committed record without in-process data):
        // never fabricate — park for controlled resolution.
        $this->log( 'error', sprintf( "Financial reconcile contradiction for '%s'", $operationId ), $operationId );
        return $this->durableUnknownOutcome( $operationId, $owner, $request, $attempt, $attemptUid, FinancialOperationResult::ERR_AMBIGUOUS );
    }

    /**
     * P7.1-B Journal posting for one committed attempt (FULLY contained).
     *
     * Runs only in durable mode with a wired Journal engine (D18) and
     * only for operations that registered a Journal mapper. The mapper
     * is PURE: called with a deterministic context map and the durable
     * handler data; its output is VALIDATED COMPLETELY (shape, currency
     * against the allowed set, full FinancialJournalLine/Entry
     * contracts) before anything is persisted. Posting itself is the
     * Journal engine's own transaction (separate from T1..T3), replay-
     * safe and never blindly retried.
     *
     * A Journal failure NEVER downgrades the finalized ledger outcome:
     * it is logged (class names only) and recorded as a persistent,
     * observable defect. This method never throws.
     *
     * @return void
     */
    private function postJournalEntryForCommitted( $operationId, $owner, FinancialRecord $record, array $data, $request ) {
        if ( $this->durable === null || $this->journal === null ) {
            return; // D18: Journal disabled — zero behavior change.
        }
        $mapper = $this->journalMapperFor( $operationId );
        if ( $mapper === null ) {
            return; // No mapper registered → no Journal entry (preserved behavior).
        }

        $attemptUid = $record->attemptUid();
        $allowed    = FinancialCurrencies::allowedCurrencies();
        $contextMap = array(
            'operation_id'       => $operationId,
            'owner'              => $owner,
            'attempt_uid'        => $attemptUid,
            'sequence'           => $record->sequence(),
            'idempotency_key'    => $request !== null ? $request->idempotencyKey() : null,
            'default_currency'   => FinancialCurrencies::DEFAULT_CURRENCY,
            'allowed_currencies' => $allowed,
        );

        try {
            $spec = call_user_func( $mapper, $contextMap, $data );
            if ( $spec === null ) {
                return; // Deterministic "no Journal entry" contract.
            }
            $entry = FinancialJournalLedger::journalEntryFromMapperOutput( $attemptUid, $spec, $allowed );
            $this->journal->postCommitted( $attemptUid, $entry );
            $this->log( 'info', sprintf( "Financial journal entry posted for '%s'", $operationId ), $operationId );
        } catch ( \Throwable $journalFailure ) {
            // Observable, persistent, never outcome-changing.
            $this->log( 'error', sprintf( "Financial journal posting failed for '%s' [%s]", $operationId, get_class( $journalFailure ) ), $operationId );
            try {
                $this->journal->recordDefect(
                    $attemptUid,
                    FinancialJournalLedger::DEFECT_JOURNAL,
                    'engine posting failure: ' . get_class( $journalFailure )
                );
            } catch ( \Throwable $defectFailure ) {
                $this->log( 'error', sprintf( "Financial journal defect recording failed for '%s' [%s]", $operationId, get_class( $defectFailure ) ), $operationId );
            }
        }
    }

    /**
     * Park ONE attempt for controlled resolution: the attempt moves to
     * `recovery_required` (SQL-side), its registry reservation stays
     * reserved (invariant #5), no terminal record is fabricated and the
     * handler is never re-invoked. The caller receives a structured
     * outcome-unknown result.
     *
     * @return FinancialOperationResult
     */
    private function parkDurableAttempt( $attemptUid, $operationId, $owner, $request, $attempt, $errorCode ) {
        try {
            $this->durable->markAttemptUnresolved( $attemptUid, 'parked_for_controlled_resolution', null, FinancialDurableLedger::A_RECOVERY_REQUIRED );
        } catch ( \Throwable $e ) {
            $this->log( 'error', sprintf( "Financial parking anomaly for '%s' [%s]", $operationId, get_class( $e ) ), $operationId );
        }
        return $this->durableUnknownOutcome( $operationId, $owner, $request, $attempt, $attemptUid, $errorCode );
    }

    /**
     * Structured outcome-unknown response (no terminal data, no record).
     *
     * @return FinancialOperationResult
     */
    private function durableUnknownOutcome( $operationId, $owner, $request, $attempt, $attemptUid, $errorCode ) {
        $key    = $request !== null ? $request->idempotencyKey() : null;
        $result = new FinancialOperationResult(
            $operationId, $owner, FinancialOperationResult::STATUS_OUTCOME_UNKNOWN,
            $errorCode, [], $key, $attempt, null, null, null, $attemptUid
        );
        $this->log( 'error', sprintf( "Financial operation '%s' outcome unknown (%s)", $operationId, $errorCode ), $operationId );
        return $this->finalizeWithNotification( $result );
    }

    /* ------------------------------------------------------------------ */

    /**
     * Handler data contract: a flat map of at most 32 string-keyed
     * entries whose values are scalar or null (same strictness as the
     * request context — presentation layers escape values themselves).
     *
     * @param array<string, mixed> $data
     * @return bool
     */
    private static function validDataMap( array $data ) {
        if ( count( $data ) > 32 ) {
            return false;
        }
        foreach ( $data as $key => $value ) {
            if ( ! is_string( $key ) || $key === '' || strlen( $key ) > 64
                || ( ! is_scalar( $value ) && $value !== null ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Persist one terminal outcome as a historical record (append-only).
     *
     * @param FinancialOperationResult $result
     * @return FinancialRecord
     */
    private function record( FinancialOperationResult $result ) {
        // P7.1-A: every record carries the stable attempt identity. Results
        // produced before a uid existed (should not happen post-integration)
        // get a fresh identity — the record MUST never be uid-less.
        $attemptUid = $result->attemptUid() !== null ? $result->attemptUid() : bin2hex( random_bytes( 16 ) );

        $record = new FinancialRecord(
            $this->ledger->lastSequence() + 1,
            $result->operationId(),
            $result->owner(),
            $result->idempotencyKey(),
            $result->status(),
            $result->errorCode(),
            $result->attempt(),
            (int) call_user_func( $this->clock ),
            $attemptUid
        );

        return $this->ledger->append( $record );
    }

    /**
     * Build, record and notify one non-committed outcome. The ONE place
     * every refusal is finalized (committed outcomes never come here).
     *
     * @param string                          $operationId
     * @param string                          $owner
     * @param FinancialOperationRequest|null  $request  Null for unknown-id refusals.
     * @param string                          $errorCode
     * @param string                          $status
     * @param int                             $attempt
     * @param array<string, scalar|null>      $data     Scrub-safe refusal details.
     * @param int|null                        $originalSequence
     * @param string|null                     $exceptionClass Throwable CLASS only.
     * @param string|null                     $attemptUid 32-hex attempt identity.
     * @return FinancialOperationResult
     */
    private function refuse(
        $operationId,
        $owner,
        $request,
        $errorCode,
        $status,
        $attempt,
        array $data = [],
        $originalSequence = null,
        $exceptionClass = null,
        $attemptUid = null
    ) {
        $key = $request !== null ? $request->idempotencyKey() : null;
        $result = new FinancialOperationResult(
            $operationId,
            $owner,
            $status,
            $errorCode,
            $data,
            $key,
            $attempt,
            null,         // summary attached by finalizeWithNotification()
            $originalSequence,
            $exceptionClass,
            $attemptUid
        );

        // Durable mode: refusals are durable, sequence-allocated,
        // uid-correlated records. Refusal-record failures never mask the
        // caller's structured outcome — they are logged, and the
        // structured result below is still returned (fail-closed, never
        // a silent in-process ledger fallback).
        $recorded = true;
        if ( $this->durable !== null && $attemptUid !== null ) {
            try {
                $this->durable->recordRefusalOutcome(
                    $attemptUid,
                    $operationId,
                    $owner,
                    $key,
                    $status,
                    $errorCode ?: ( $status === FinancialOperationResult::STATUS_COMMITTED ? '' : 'refused' ),
                    $attempt,
                    (int) call_user_func( $this->clock )
                );
            } catch ( \Throwable $e ) {
                $recorded = false;
                $this->log( 'error', sprintf( "Financial refusal recording failed for '%s' [%s]", $operationId, get_class( $e ) ), $operationId );
            }
        } else {
            $this->record( $result );
        }
        if ( $recorded ) {
            $level = $status === FinancialOperationResult::STATUS_FAILED ? 'error' : 'warning';
            $this->log( $level, sprintf( "Financial operation '%s' %s (%s)", $operationId, $status, $errorCode ), $operationId );
        }

        return $this->finalizeWithNotification( $result );
    }

    /**
     * Attach the SEPARATE event-notification summary. Never alters the
     * operation status; dispatcher-channel problems are contained here.
     *
     * @param FinancialOperationResult $result
     * @return FinancialOperationResult
     */
    private function finalizeWithNotification( FinancialOperationResult $result ) {
        if ( $this->events === null ) {
            return $result; // No event channel bound in this context.
        }

        $eventName = self::EVENT_OPERATION_REFUSED;
        if ( $result->committed() ) {
            $eventName = self::EVENT_OPERATION_COMMITTED;
        } elseif ( $result->status() === FinancialOperationResult::STATUS_FAILED ) {
            $eventName = self::EVENT_OPERATION_FAILED;
        }

        $event = new GenericEvent( $eventName, [
            'operationId' => $result->operationId(),
            'owner'       => $result->owner(),
            'status'      => $result->status(),
            'attempt'     => $result->attempt(),
        ] );

        $summary = [
            FinancialOperationResult::NOTIFICATION_ATTEMPTED => true,
            FinancialOperationResult::NOTIFICATION_LISTENERS => 0,
            FinancialOperationResult::NOTIFICATION_OK        => 0,
            FinancialOperationResult::NOTIFICATION_FAILED    => 0,
        ];
        try {
            $eventResult = $this->events->dispatch( $event );
            if ( $eventResult !== null ) {
                $summary[ FinancialOperationResult::NOTIFICATION_LISTENERS ] = $eventResult->succeededCount() + $eventResult->failedCount();
                $summary[ FinancialOperationResult::NOTIFICATION_OK ]        = $eventResult->succeededCount();
                $summary[ FinancialOperationResult::NOTIFICATION_FAILED ]    = $eventResult->failedCount();
            }
        } catch ( \Throwable $e ) {
            // A dispatcher CHANNEL failure is a notification failure —
            // never an operation failure.
            $summary[ 'dispatcher_exception' ] = get_class( $e );
            $this->log( 'warning', sprintf( 'Financial event notification channel failed [%s]', get_class( $e ) ), $result->operationId() );
        }

        return new FinancialOperationResult(
            $result->operationId(),
            $result->owner(),
            $result->status(),
            $result->errorCode(),
            $result->data(),
            $result->idempotencyKey(),
            $result->attempt(),
            $summary,
            $result->originalSequence(),
            $result->exceptionClass(),
            $result->attemptUid()
        );
    }

    /**
     * Scrubbed by policy: messages carry ids/status/code only; the log
     * context carries the operation id; NEVER request payloads, handler
     * data or exception messages.
     *
     * @param string $level
     * @param string $message
     * @param string $operationId
     * @return void
     */
    private function log( $level, $message, $operationId ) {
        if ( $this->logger !== null ) {
            $this->logger->log( $level, $message, [ 'operation' => (string) $operationId ] );
        }
    }
}
