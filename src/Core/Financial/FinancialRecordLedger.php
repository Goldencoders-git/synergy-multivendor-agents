<?php
/**
 * Financial record ledger (Phase 4.6, capability D).
 *
 * Append-only, in-process list of FinancialRecord entries. Written ONLY
 * by the FinancialEngine through the explicitly marked @internal append
 * surface; readers get immutable FinancialRecord objects. There is no
 * update, no overwrite and no removal API anywhere — each new attempt
 * ALWAYS creates a new, independent entry, so history can never be
 * silently rewritten (P4.6 §D/§F).
 *
 * Documented HONEST limitation (not hidden, not silently downgraded):
 * this ledger is in-memory and per-request. CROSS-REQUEST durable
 * persistence BLOCKED pending explicit owner decisions that this phase
 * must not make on its own — where records live (options vs new custom
 * tables is itself an unresolved storage-contract decision in the
 * project's history), what the schema/privacies are, and what migration
 * zone the records belong to. Durable semantics (transactionality,
 * uniqueness of the idempotency anchor across processes) can only be
 * implemented once a storage decision exists; anything built now would
 * be a speculative policy choice — explicitly forbidden by the P4.6
 * brief (§4, §5-D).
 *
 * @package SMA\Core\Financial
 */

namespace SMA\Core\Financial;

final class FinancialRecordLedger {

    /**
     * @var array<int, FinancialRecord> Sequence => record (append order).
     */
    private $records = [];

    /**
     * @var int Highest sequence written so far.
     */
    private $lastSequence = 0;

    /**
     * ENGINE-only append. Returns the stored record (never a mutable
     * reference — it is already an immutable object).
     *
     * @internal Sole writer: the FinancialEngine commit path.
     * @param FinancialRecord $record
     * @return FinancialRecord
     */
    public function append( FinancialRecord $record ) {
        $expected = $this->lastSequence + 1;
        if ( $record->sequence() !== $expected ) {
            throw new \InvalidArgumentException( 'financial record append must use the next monotonic sequence' );
        }
        $this->records[ $record->sequence() ] = $record;
        $this->lastSequence = $record->sequence();

        return $record;
    }

    /**
     * @return FinancialRecord[] In ascending sequence order.
     */
    public function all() {
        return $this->records;
    }

    /**
     * @param string $operationId
     * @return FinancialRecord[] Records for exactly this operation, ascending.
     */
    public function recordsFor( $operationId ) {
        $out = [];
        foreach ( $this->records as $record ) {
            if ( $record->operationId() === (string) $operationId ) {
                $out[] = $record;
            }
        }

        return $out;
    }

    /**
     * @param string $idempotencyKey
     * @return FinancialRecord[] Records sharing one key, ascending.
     */
    public function recordsForKey( $idempotencyKey ) {
        $out = [];
        foreach ( $this->records as $record ) {
            if ( $record->idempotencyKey() !== null && $record->idempotencyKey() === (string) $idempotencyKey ) {
                $out[] = $record;
            }
        }

        return $out;
    }

    /**
     * @param string $operationId
     * @return int
     */
    public function countFor( $operationId ) {
        return count( $this->recordsFor( $operationId ) );
    }

    /**
     * @return int
     */
    public function count() {
        return count( $this->records );
    }

    /**
     * @return int Highest sequence so far (0 = empty).
     */
    public function lastSequence() {
        return $this->lastSequence;
    }

    /**
     * @param int $sequence
     * @return FinancialRecord|null
     */
    public function at( $sequence ) {
        return isset( $this->records[ $sequence ] ) ? $this->records[ $sequence ] : null;
    }
}
