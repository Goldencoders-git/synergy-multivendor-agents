<?php
/**
 * Financial ledger contract (P7.1-A).
 *
 * The read/write surface the FinancialEngine depends on, shared by the
 * in-process FinancialRecordLedger (Phase 4.6 behavior, unchanged) and
 * the P7.1-A durable implementation. Every implementation preserves the
 * EXACT same call shapes and return semantics, so callers never need to
 * know which storage mode is active.
 *
 * This is NOT a new public API surface for the accounting domain: it is
 * the internal storage port of the record ledger ONLY. It contains no
 * amounts, no accounts, no debit/credit lines and no Journal semantics —
 * durable FinancialEngine execution history is not the double-entry
 * accounting ledger (Journal Entries / Journal Lines are P7.1-B).
 *
 * @package SMA\Core\Financial
 */

namespace SMA\Core\Financial;

interface FinancialLedgerInterface {

	/**
	 * Append one terminal record. The caller must supply the next
	 * monotonic sequence; implementations may fail closed when the
	 * sequence is not the expected successor.
	 *
	 * @param FinancialRecord $record
	 * @return FinancialRecord The stored record.
	 */
	public function append( FinancialRecord $record );

	/**
	 * @return FinancialRecord[] In ascending sequence order.
	 */
	public function all();

	/**
	 * @param string $operationId
	 * @return FinancialRecord[] Ascending by sequence.
	 */
	public function recordsFor( $operationId );

	/**
	 * @param string $idempotencyKey
	 * @return FinancialRecord[] Ascending by sequence.
	 */
	public function recordsForKey( $idempotencyKey );

	/**
	 * @param string $operationId
	 * @return int
	 */
	public function countFor( $operationId );

	/**
	 * @return int
	 */
	public function count();

	/**
	 * @return int Highest sequence so far (0 = empty).
	 */
	public function lastSequence();

	/**
	 * @param int $sequence
	 * @return FinancialRecord|null
	 */
	public function at( $sequence );
}
