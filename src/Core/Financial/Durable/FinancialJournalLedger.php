<?php
/**
 * P7.1-B Financial Journal — durable double-entry Journal storage engine.
 *
 * The persistence half of the approved Stage 1 v3 contract. It owns the
 * three Journal tables created by FinancialSchemaInstaller schema v2
 * (entries / lines / defects) plus the Journal's OWN sequence scope
 * ('financial_journal_entries' — the P7.1-A financial-record sequence is
 * NEVER consumed here).
 *
 * Posting rules (owner-approved):
 *   - Posting happens ONLY for an already-finalized durable operation
 *     (T3 committed) and ALWAYS in its own transaction, separate from
 *     the T1..T3 lifecycle.
 *   - Exactly ONE Journal Entry per source attempt: uq_source_attempt
 *     is the structural exactly-once barrier (multiple NULLs are
 *     permitted for reversal entries). A concurrent duplicate surfaces
 *     as FinancialClaimConflictException and is resolved by REPLAY:
 *     the existing entry is verified content-equal and reported, never
 *     re-inserted.
 *   - An ambiguous COMMIT is NEVER guessed and NEVER blindly retried:
 *     fresh-connection observation(s) of the unique key decide — entry
 *     present (status posted + content-equal) ⇒ posted; absent after a
 *     settled twin observation ⇒ proven not-persisted (definite
 *     failure; the caller may retry on a LATER pass, guarded by the
 *     unique constraint).
 *   - Reversal is a separate immutable entry: canonical lock order
 *     (sequence counter → original entry FOR UPDATE), guarded on the
 *     original still being `posted`, mirror lines with swapped
 *     directions (account, amount, currency and subledger identity
 *     preserved), and the uq_reversal_of barrier for exactly-once
 *     semantics (concurrent losers replay the winner). Chains are
 *     permitted — a reversal entry is itself a posted entry.
 *   - Defect tracking (approved D16): one persistent row per source
 *     attempt, open/cleared status RETAINED FOREVER (a defect is never
 *     silently deleted), retry_count, last_attempt_at and safe detail.
 *     A successful posting clears the open defect ATOMICALLY inside the
 *     posting transaction.
 *
 * Storage exceptions follow the P7.1-A typed contract:
 * FinancialStorageException (definite) for statement failures,
 * FinancialClaimConflictException for UNIQUE/PK violations and
 * FinancialStorageException (ambiguous) when a COMMIT response is lost.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialJournalLedger {

	/** The Journal's OWN sequence scope (never the financial_records scope). */
	const SCOPE_JOURNAL_ENTRIES = 'financial_journal_entries';

	/** The only entry status in this stage. */
	const ENTRY_STATUS_POSTED = 'posted';

	/* Defect codes (approved vocabulary). */
	const DEFECT_JOURNAL       = 'journal_defect';
	const DEFECT_MANUAL_REVIEW = 'journal_manual_review';

	/* Defect statuses (retained forever; rows are never deleted). */
	const DEFECT_STATUS_OPEN    = 'open';
	const DEFECT_STATUS_CLEARED = 'cleared';

	/** Maximum safe-detail length stored in the defects table. */
	const MAX_DETAIL_CHARS = 1000;

	/** @var FinancialDbInterface */
	private $db;

	/** @var callable ( ): int timestamp source. */
	private $clock;

	/** @var array<string,string> Table names by role. */
	private $tables = array();

	/** @var int Seconds between the two fresh ambiguity observations. */
	private $settleSeconds;

	/**
	 * @param FinancialDbInterface $db            Storage port.
	 * @param callable|null        $clock         ( ) : int timestamp source.
	 * @param int|null             $settleSeconds Ambiguity-observation settle override (tests).
	 */
	public function __construct( $db, $clock = null, $settleSeconds = null ) {
		if ( ! $db instanceof FinancialDbInterface ) {
			throw new \InvalidArgumentException( 'financial journal ledger requires a FinancialDbInterface storage port' );
		}
		$this->db                  = $db;
		$this->clock               = is_callable( $clock ) ? $clock : static function () {
			return time();
		};
		$prefix                    = (string) $this->db->prefix();
		$this->tables['entries']   = $prefix . 'sma_financial_journal_entries';
		$this->tables['lines']     = $prefix . 'sma_financial_journal_lines';
		$this->tables['defects']   = $prefix . 'sma_financial_journal_defects';
		$this->tables['sequence']  = $prefix . 'sma_financial_sequence';
		$this->settleSeconds       = $settleSeconds === null ? 2 : max( 0, (int) $settleSeconds );
	}

	/* ==================================================================
	 * Journal storage verification (fail-closed wiring gate; SEPARATE
	 * from the P7.1-A ledger gate).
	 * ================================================================== */

	/**
	 * Verify the three Journal tables exist and the Journal sequence
	 * scope counter row is present. Fail-closed on ANY missing or
	 * incompatible condition (FinancialStorageException, definite).
	 *
	 * @return void
	 */
	public function verifyJournalStorage() {
		$prefix   = (string) $this->db->prefix();
		$expected = array(
			$prefix . 'sma_financial_journal_entries',
			$prefix . 'sma_financial_journal_lines',
			$prefix . 'sma_financial_journal_defects',
		);
		$found    = array();
		$rows     = $this->db->query(
			'SELECT table_name FROM information_schema.tables'
			. ' WHERE table_schema = DATABASE() AND table_type = \'BASE TABLE\''
			. " AND table_name IN ( '{$expected[0]}', '{$expected[1]}', '{$expected[2]}' )"
		);
		foreach ( $rows as $row ) {
			$name = '';
			if ( isset( $row['table_name'] ) ) {
				$name = (string) $row['table_name'];
			} elseif ( isset( $row['TABLE_NAME'] ) ) {
				$name = (string) $row['TABLE_NAME'];
			}
			if ( in_array( $name, $expected, true ) && ! in_array( $name, $found, true ) ) {
				$found[] = $name;
			}
		}
		if ( count( $found ) !== 3 ) {
			throw new FinancialStorageException( 'financial journal storage verification failed: journal tables missing', FinancialStorageException::OUTCOME_DEFINITE );
		}

		$counter = $this->db->query(
			'SELECT scope_key FROM ' . $this->tables['sequence']
			. " WHERE scope_key = '" . self::SCOPE_JOURNAL_ENTRIES . "' LIMIT 1"
		);
		if ( count( $counter ) !== 1 ) {
			throw new FinancialStorageException( 'financial journal storage verification failed: journal allocator counter row missing', FinancialStorageException::OUTCOME_DEFINITE );
		}
	}

	/* ==================================================================
	 * Posting (only AFTER successful T3; separate transaction).
	 * ================================================================== */

	/**
	 * Post one fully-validated Journal Entry for a committed source
	 * attempt. ONE transaction: sequence allocation (Journal scope) →
	 * entry insert → line inserts → atomic open-defect clear → COMMIT.
	 *
	 * Replay-safety: a unique conflict on uq_source_attempt means the
	 * entry was already posted (by this pass earlier, by a concurrent
	 * worker, or by a previous recovery pass). The existing entry is
	 * verified content-equal (currency, memo, every line) and reported
	 * as `replayed` — never re-inserted, never deleted.
	 *
	 * Ambiguity: a lost COMMIT response is resolved by fresh-connection
	 * observation of the unique key (never guessed, never blindly
	 * re-inserted). Present ⇒ reconciled success; absent after a
	 * settled twin observation ⇒ proven not-persisted (definite).
	 *
	 * @param string                 $sourceAttemptUid 32-hex committed attempt identity.
	 * @param FinancialJournalEntry  $entry            Fully validated entry (VO contract).
	 * @return array{outcome:'posted'|'replayed', sequence:int, entry_uid:string}
	 * @throws FinancialStorageException definite when not persisted; ambiguous when unresolvable NOW.
	 */
	public function postCommitted( $sourceAttemptUid, FinancialJournalEntry $entry ) {
		self::assertAttemptUid( $sourceAttemptUid );
		if ( $entry->sourceAttemptUid() !== $sourceAttemptUid ) {
			throw new \InvalidArgumentException( 'journal posting requires the entry VO to carry the same source attempt identity' );
		}
		$now      = (int) call_user_func( $this->clock );
		$sequence = null;

		$this->db->begin();
		try {
			$sequence = $this->allocateSequenceUnderLock();
			$this->insertEntryAndLines( $entry->entryUid(), $sourceAttemptUid, $sequence, $entry, null, $now );
			$this->clearOpenDefectUnderLock( $sourceAttemptUid, $now );
			$this->db->commit();
		} catch ( FinancialClaimConflictException $conflict ) {
			// uq_source_attempt / uq_entry_uid / uq_sequence collision:
			// the statement never applied; roll back the allocation and
			// REPLAY the existing winner.
			$this->attemptRollback();

			return $this->replayCommitted( $sourceAttemptUid, $entry );
		} catch ( FinancialStorageException $storage ) {
			if ( $storage->outcome() === FinancialStorageException::OUTCOME_AMBIGUOUS ) {
				// Unapplied ambiguous commit: the snapshot is restored;
				// resolve on a FRESH observation, never by guessing.
				$this->attemptRollback();

				return $this->reconcileAmbiguousPosting( $sourceAttemptUid, $entry );
			}
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}

		return array(
			'outcome'   => 'posted',
			'sequence'  => (int) $sequence,
			'entry_uid' => $entry->entryUid(),
		);
	}

	/**
	 * Replay verdict: verify the EXISTING entry for this source attempt
	 * is posted and content-equal to the candidate, then clear any open
	 * defect (the entry provably exists). Content differences are a
	 * structural anomaly (definite) — never silently accepted.
	 *
	 * @return array{outcome:'replayed', sequence:int, entry_uid:string}
	 */
	private function replayCommitted( $sourceAttemptUid, FinancialJournalEntry $entry ) {
		$row = $this->entryRowForSourceAttempt( $sourceAttemptUid );
		if ( $row === null || (string) $row['status'] !== self::ENTRY_STATUS_POSTED ) {
			throw new FinancialStorageException( 'financial journal posting conflict without a posted entry (structural anomaly)', FinancialStorageException::OUTCOME_DEFINITE );
		}
		if ( ! $this->entryRowMatches( $row, $entry ) ) {
			throw new FinancialStorageException( 'financial journal posting conflict: existing entry content differs from the candidate (structural anomaly)', FinancialStorageException::OUTCOME_DEFINITE );
		}

		$this->clearOpenDefect( $sourceAttemptUid, (int) call_user_func( $this->clock ) );

		return array(
			'outcome'   => 'replayed',
			'sequence'  => (int) $row['sequence'],
			'entry_uid' => (string) $row['entry_uid'],
		);
	}

	/**
	 * Resolve an unobserved COMMIT outcome for one Journal posting.
	 *
	 * Protocol (direct connection; pool/proxy topologies are NOT
	 * guaranteed — the same honest limitation as the P7.1-A reconcile):
	 *   1. FRESH connection (never trust the failed session's view).
	 *   2. Observation of the unique key.
	 *   3. Settle interval.
	 *   4. Twin observation.
	 *   5. Entry found (posted + content-equal) ⇒ success verdict.
	 *   6. Absent after both observations ⇒ the server never processed
	 *      the COMMIT ⇒ proven not-persisted → DEFINITE failure. The
	 *      caller never retries within the same pass.
	 *
	 * @return array{outcome:'replayed', sequence:int, entry_uid:string}
	 */
	private function reconcileAmbiguousPosting( $sourceAttemptUid, FinancialJournalEntry $entry ) {
		$this->reconnectQuietly();

		$row = $this->entryRowForSourceAttemptOrThrow( $sourceAttemptUid );
		if ( $row !== null ) {
			return $this->verifyObservedWinner( $row, $entry );
		}

		if ( $this->settleSeconds > 0 ) {
			sleep( $this->settleSeconds );
		}

		$row = $this->entryRowForSourceAttemptOrThrow( $sourceAttemptUid );
		if ( $row !== null ) {
			return $this->verifyObservedWinner( $row, $entry );
		}

		throw new FinancialStorageException( 'financial journal commit not persisted (proven absent by fresh observations); no same-pass retry', FinancialStorageException::OUTCOME_DEFINITE );
	}

	/**
	 * A fresh observation found a row: it must be posted and content-
	 * equal, else the outcome is a structural anomaly (never guessed).
	 *
	 * @return array{outcome:'replayed', sequence:int, entry_uid:string}
	 */
	private function verifyObservedWinner( array $row, FinancialJournalEntry $entry ) {
		if ( (string) $row['status'] !== self::ENTRY_STATUS_POSTED ) {
			throw new FinancialStorageException( 'financial journal reconcile anomaly: observed entry is not posted', FinancialStorageException::OUTCOME_DEFINITE );
		}
		if ( ! $this->entryRowMatches( $row, $entry ) ) {
			throw new FinancialStorageException( 'financial journal reconcile anomaly: observed entry content differs from the candidate', FinancialStorageException::OUTCOME_DEFINITE );
		}

		$attemptUid = $entry->sourceAttemptUid();
		if ( is_string( $attemptUid ) ) {
			$this->clearOpenDefect( $attemptUid, (int) call_user_func( $this->clock ) );
		}

		return array(
			'outcome'   => 'replayed',
			'sequence'  => (int) $row['sequence'],
			'entry_uid' => (string) $row['entry_uid'],
		);
	}

	/* ==================================================================
	 * Reversal (separate immutable entry; exactly-once; chains allowed).
	 * ================================================================== */

	/**
	 * Reverse one posted entry: lock it (canonical order: sequence
	 * counter → entry row), verify it is still `posted`, insert a NEW
	 * immutable reversal entry with mirror lines and SWAPPED
	 * directions (account, amount, currency and subledger identity
	 * preserved). Exactly-once through uq_reversal_of; concurrent
	 * losers replay the winner. Chains are permitted.
	 *
	 * @param string      $originalEntryUid 32-hex identity of the entry to reverse.
	 * @param string|null $memo             Optional memo for the reversal entry (≤190 chars).
	 * @param string|null $reversalUid      Optional fixed reversal identity (tests); generated otherwise.
	 * @return array{outcome:'posted'|'replayed', sequence:int, entry_uid:string}
	 */
	public function reverse( $originalEntryUid, $memo = null, $reversalUid = null ) {
		if ( ! is_string( $originalEntryUid ) || preg_match( '/^[a-f0-9]{32}$/', $originalEntryUid ) !== 1 ) {
			throw new \InvalidArgumentException( 'journal reversal requires a 32-char lowercase hex original entry uid' );
		}
		if ( $reversalUid !== null
			&& ( ! is_string( $reversalUid ) || preg_match( '/^[a-f0-9]{32}$/', $reversalUid ) !== 1 ) ) {
			throw new \InvalidArgumentException( 'journal reversal uid must be a 32-char lowercase hex identity or null' );
		}
		if ( $reversalUid === null ) {
			$reversalUid = bin2hex( random_bytes( 16 ) );
		}
		$now      = (int) call_user_func( $this->clock );
		$sequence = null;

		$this->db->begin();
		try {
			// Canonical lock order: counter row FIRST, then the entry row.
			$sequence = $this->allocateSequenceUnderLock();
			$original = $this->entryRowForUpdate( $originalEntryUid );
			if ( $original === null ) {
				throw new FinancialStorageException( 'financial journal reversal anomaly: original entry missing', FinancialStorageException::OUTCOME_DEFINITE );
			}
			if ( (string) $original['status'] !== self::ENTRY_STATUS_POSTED ) {
				throw new FinancialStorageException( 'financial journal reversal anomaly: only posted entries are reversible', FinancialStorageException::OUTCOME_DEFINITE );
			}

			$reversalEntry = $this->buildMirrorEntry( $original, $reversalUid, $memo );
			$this->insertEntryAndLines( $reversalUid, null, $sequence, $reversalEntry, $originalEntryUid, $now );
			$this->db->commit();
		} catch ( FinancialClaimConflictException $conflict ) {
			// uq_reversal_of: another worker reversed this entry first.
			$this->attemptRollback();

			return $this->replayReversal( $originalEntryUid );
		} catch ( FinancialStorageException $storage ) {
			if ( $storage->outcome() === FinancialStorageException::OUTCOME_AMBIGUOUS ) {
				$this->attemptRollback();

				return $this->reconcileAmbiguousReversal( $originalEntryUid );
			}
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}

		return array(
			'outcome'   => 'posted',
			'sequence'  => (int) $sequence,
			'entry_uid' => $reversalUid,
		);
	}

	/**
	 * Build the immutable mirror VO from the locked original row: same
	 * accounts, amounts (read back at currency exponent), currency and
	 * subledger identity — directions swapped. The VO constructor
	 * re-validates the full balance contract.
	 *
	 * @return FinancialJournalEntry
	 */
	private function buildMirrorEntry( array $original, $reversalUid, $memo ) {
		$currency = (string) $original['currency'];
		$exponent = FinancialCurrencies::exponent( $currency );
		if ( $exponent === null ) {
			throw new FinancialStorageException( 'financial journal reversal anomaly: stored currency is not an active code-owned currency', FinancialStorageException::OUTCOME_DEFINITE );
		}

		$storedLines = $this->linesForEntry( (string) $original['entry_uid'] );
		$swapped     = array();
		foreach ( $storedLines as $stored ) {
			$amount = self::canonicalAmountFromStorage( (string) $stored['amount'], $exponent );
			if ( $amount === null ) {
				throw new FinancialStorageException( 'financial journal reversal anomaly: stored amount is unreadable', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$swapped[] = new FinancialJournalLine(
				(string) $stored['account_code'],
				(string) $stored['direction'] === FinancialJournalLine::DIRECTION_DEBIT
					? FinancialJournalLine::DIRECTION_CREDIT
					: FinancialJournalLine::DIRECTION_DEBIT,
				$amount,
				$stored['subledger_type'] !== null ? (string) $stored['subledger_type'] : null,
				$stored['beneficiary_ref'] !== null ? (string) $stored['beneficiary_ref'] : null
			);
		}

		return new FinancialJournalEntry( $reversalUid, null, $currency, $memo, $swapped );
	}

	/**
	 * Reversal replay: exactly-once verification of the winner.
	 *
	 * @return array{outcome:'replayed', sequence:int, entry_uid:string}
	 */
	private function replayReversal( $originalEntryUid ) {
		$row = $this->entryRowForReversalOf( $originalEntryUid );
		if ( $row === null || (string) $row['status'] !== self::ENTRY_STATUS_POSTED ) {
			throw new FinancialStorageException( 'financial journal reversal conflict without a posted reversal (structural anomaly)', FinancialStorageException::OUTCOME_DEFINITE );
		}

		return array(
			'outcome'   => 'replayed',
			'sequence'  => (int) $row['sequence'],
			'entry_uid' => (string) $row['entry_uid'],
		);
	}

	/**
	 * Resolve an unobserved reversal COMMIT by fresh observation of the
	 * reversal unique key (same protocol as posting).
	 *
	 * @return array{outcome:'replayed', sequence:int, entry_uid:string}
	 */
	private function reconcileAmbiguousReversal( $originalEntryUid ) {
		$this->reconnectQuietly();

		$row = $this->entryRowForReversalOfOrThrow( $originalEntryUid );
		if ( $row !== null ) {
			return $this->verifyObservedReversal( $originalEntryUid, $row );
		}

		if ( $this->settleSeconds > 0 ) {
			sleep( $this->settleSeconds );
		}

		$row = $this->entryRowForReversalOfOrThrow( $originalEntryUid );
		if ( $row !== null ) {
			return $this->verifyObservedReversal( $originalEntryUid, $row );
		}

		throw new FinancialStorageException( 'financial journal reversal commit not persisted (proven absent by fresh observations); no same-pass retry', FinancialStorageException::OUTCOME_DEFINITE );
	}

	/**
	 * A fresh observation found the reversal row: posted + a valid
	 * mirror of the original (deterministically re-derived).
	 *
	 * @return array{outcome:'replayed', sequence:int, entry_uid:string}
	 */
	private function verifyObservedReversal( $originalEntryUid, array $row ) {
		if ( (string) $row['status'] !== self::ENTRY_STATUS_POSTED ) {
			throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: observed entry is not posted', FinancialStorageException::OUTCOME_DEFINITE );
		}
		if ( $row['reversal_of_uid'] === null || (string) $row['reversal_of_uid'] !== (string) $originalEntryUid ) {
			throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: observed entry does not reference the original', FinancialStorageException::OUTCOME_DEFINITE );
		}

		$original = $this->entryRowForUid( $originalEntryUid );
		if ( $original === null ) {
			throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: original entry vanished', FinancialStorageException::OUTCOME_DEFINITE );
		}
		if ( (string) $original['currency'] !== (string) $row['currency'] ) {
			throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: currency mismatch', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$exponent = FinancialCurrencies::exponent( (string) $original['currency'] );
		if ( $exponent === null ) {
			throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: stored currency is not an active code-owned currency', FinancialStorageException::OUTCOME_DEFINITE );
		}

		$storedOriginal = $this->linesForEntry( $originalEntryUid );
		$storedMirror   = $this->linesForEntry( (string) $row['entry_uid'] );
		if ( count( $storedOriginal ) !== count( $storedMirror ) ) {
			throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: mirror line count mismatch', FinancialStorageException::OUTCOME_DEFINITE );
		}
		foreach ( $storedOriginal as $index => $line ) {
			$mirror = $storedMirror[ $index ];
			if ( (string) $line['account_code'] !== (string) $mirror['account_code'] ) {
				throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: mirror account mismatch', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$expectedDirection = (string) $line['direction'] === FinancialJournalLine::DIRECTION_DEBIT
				? FinancialJournalLine::DIRECTION_CREDIT
				: FinancialJournalLine::DIRECTION_DEBIT;
			if ( $expectedDirection !== (string) $mirror['direction'] ) {
				throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: mirror direction mismatch', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$expectedAmount = self::canonicalAmountFromStorage( (string) $line['amount'], $exponent );
			$mirrorAmount   = self::canonicalAmountFromStorage( (string) $mirror['amount'], $exponent );
			if ( $expectedAmount === null || $mirrorAmount === null || $expectedAmount !== $mirrorAmount ) {
				throw new FinancialStorageException( 'financial journal reversal reconcile anomaly: mirror amount mismatch', FinancialStorageException::OUTCOME_DEFINITE );
			}
		}

		return array(
			'outcome'   => 'replayed',
			'sequence'  => (int) $row['sequence'],
			'entry_uid' => (string) $row['entry_uid'],
		);
	}

	/* ==================================================================
	 * Mapper-output authority (shared by the engine and recovery).
	 * ================================================================== */

	/**
	 * Validate COMPLETE mapper output and build the immutable entry VO.
	 * Pure and side-effect-free: it never touches the database, never
	 * executes handlers and never talks to WordPress. Every rule is
	 * re-checked here IN ADDITION to the VO constructors — deliberate
	 * defense-in-depth for the mapper boundary (owner-supplied pure
	 * code whose output is validated before anything is persisted).
	 *
	 * Mapper output contract:
	 *   array{
	 *     currency: string (active allowed code-owned ISO-4217),
	 *     memo: string|null (≤190 chars),
	 *     lines: array 2..64 of array{
	 *       account: string (Chart of Accounts code),
	 *       direction: 'debit'|'credit',
	 *       amount: string (positive canonical decimal),
	 *       subledger_type?: string|null (approved type),
	 *       beneficiary_ref?: string|null (ASCII contract bytes)
	 *     }
	 *   }
	 *
	 * @param string $attemptUid        32-hex source attempt identity.
	 * @param mixed  $spec              Mapper output (array; currency/memo/lines).
	 * @param array  $allowedCurrencies The accepted currency codes for this site.
	 * @return FinancialJournalEntry
	 */
	public static function journalEntryFromMapperOutput( $attemptUid, $spec, array $allowedCurrencies ) {
		if ( ! is_string( $attemptUid ) || preg_match( '/^[a-f0-9]{32}$/', $attemptUid ) !== 1 ) {
			throw new \UnexpectedValueException( 'journal mapper context must carry a 32-hex source attempt uid' );
		}
		if ( ! is_array( $spec ) ) {
			throw new \UnexpectedValueException( 'journal mapper output must be an array or null' );
		}
		$currency = isset( $spec['currency'] ) && is_string( $spec['currency'] )
			? FinancialCurrencies::canonicalCurrencyCode( $spec['currency'] )
			: null;
		if ( $currency === null
			|| ! FinancialCurrencies::isActive( $currency )
			|| ! in_array( $currency, $allowedCurrencies, true ) ) {
			throw new \UnexpectedValueException( 'journal mapper currency must be an active allowed code-owned currency' );
		}

		$memo = null;
		if ( isset( $spec['memo'] ) && $spec['memo'] !== null ) {
			if ( ! is_string( $spec['memo'] ) || $spec['memo'] === '' ) {
				throw new \UnexpectedValueException( 'journal mapper memo must be a non-empty string or null' );
			}
			$memo = $spec['memo'];
		}

		if ( ! isset( $spec['lines'] ) || ! is_array( $spec['lines'] )
			|| count( $spec['lines'] ) < FinancialJournalEntry::MIN_LINES
			|| count( $spec['lines'] ) > FinancialJournalEntry::MAX_LINES ) {
			throw new \UnexpectedValueException( 'journal mapper lines must be an array of 2..64 line maps' );
		}

		$lines = array();
		foreach ( array_values( $spec['lines'] ) as $lineSpec ) {
			if ( ! is_array( $lineSpec )
				|| ! isset( $lineSpec['account'], $lineSpec['direction'], $lineSpec['amount'] )
				|| ! is_string( $lineSpec['account'] )
				|| ! is_string( $lineSpec['direction'] )
				|| ! is_string( $lineSpec['amount'] ) ) {
				throw new \UnexpectedValueException( 'journal mapper line must carry account, direction and amount strings' );
			}
			$type = isset( $lineSpec['subledger_type'] ) && $lineSpec['subledger_type'] !== null
				? (string) $lineSpec['subledger_type']
				: null;
			$ref  = isset( $lineSpec['beneficiary_ref'] ) && $lineSpec['beneficiary_ref'] !== null
				? (string) $lineSpec['beneficiary_ref']
				: null;
			$lines[] = new FinancialJournalLine( $lineSpec['account'], $lineSpec['direction'], $lineSpec['amount'], $type, $ref );
		}

		return new FinancialJournalEntry( bin2hex( random_bytes( 16 ) ), $attemptUid, $currency, $memo, $lines );
	}

	/* ==================================================================
	 * Defect persistence (approved D16 — observable, retryable,
	 * never silently deleted).
	 * ================================================================== */

	/**
	 * Record (or refresh) the persistent defect row for one source
	 * attempt. Idempotent upsert: a NEW attempt inserts an open defect;
	 * an EXISTING row is refreshed (latest code, safe detail,
	 * last_attempt_at, retry_count++) and REOPENED (status open,
	 * cleared_at NULL) — a failure after a cleared defect means the
	 * defect recurred. The row is NEVER deleted.
	 *
	 * @param string      $sourceAttemptUid 32-hex attempt identity.
	 * @param string      $defectCode       Approved defect code.
	 * @param string|null $detail           SAFE detail (ids/classes only; truncated).
	 * @param int|null    $now              Timestamp override (tests).
	 * @return void
	 */
	public function recordDefect( $sourceAttemptUid, $defectCode, $detail = null, $now = null ) {
		self::assertAttemptUid( $sourceAttemptUid );
		if ( ! is_string( $defectCode ) || $defectCode === '' || strlen( $defectCode ) > 64 ) {
			throw new \InvalidArgumentException( 'journal defect code must be a non-empty string of at most 64 chars' );
		}
		$now    = $now !== null ? (int) $now : (int) call_user_func( $this->clock );
		$safe   = self::sanitizeDetail( $detail );
		$table  = $this->tables['defects'];

		try {
			$this->db->exec(
				'INSERT INTO ' . $table
				. ' ( source_attempt_uid, defect_code, status, retry_count, first_seen_at, last_attempt_at, detail )'
				. ' VALUES ( ?, ?, ?, 0, ?, ?, ? )',
				array( $sourceAttemptUid, $defectCode, self::DEFECT_STATUS_OPEN, $now, $now, $safe )
			);

			return;
		} catch ( FinancialClaimConflictException $conflict ) {
			// Row exists: refresh + reopen (explicit, deterministic).
		}

		$affected = $this->db->exec(
			'UPDATE ' . $table
			. " SET defect_code = ?, status = '" . self::DEFECT_STATUS_OPEN . "', retry_count = retry_count + 1,"
			. ' last_attempt_at = ?, detail = ?, cleared_at = NULL'
			. ' WHERE source_attempt_uid = ?',
			array( $defectCode, $now, $safe, $sourceAttemptUid )
		);
		if ( $affected !== 1 ) {
			throw new FinancialStorageException( 'financial journal defect anomaly: existing defect row disappeared', FinancialStorageException::OUTCOME_DEFINITE );
		}
	}

	/**
	 * Clear an OPEN defect for one attempt (the entry provably exists).
	 * Cleared rows are RETAINED (never deleted) with their cleared_at.
	 *
	 * @param string   $sourceAttemptUid
	 * @param int|null $now Timestamp override (tests).
	 * @return int Affected rows (0 = there was no open defect).
	 */
	public function clearOpenDefect( $sourceAttemptUid, $now = null ) {
		self::assertAttemptUid( $sourceAttemptUid );
		$now = $now !== null ? (int) $now : (int) call_user_func( $this->clock );

		return (int) $this->db->exec(
			'UPDATE ' . $this->tables['defects']
			. " SET status = '" . self::DEFECT_STATUS_CLEARED . "', cleared_at = ?"
			. " WHERE source_attempt_uid = ? AND status = '" . self::DEFECT_STATUS_OPEN . "'",
			array( $now, $sourceAttemptUid )
		);
	}

	/**
	 * Same statement as clearOpenDefect() but INSIDE the caller's open
	 * transaction — used by postCommitted so the posting and its defect
	 * clearing are one atomic commit.
	 *
	 * @return int Affected rows.
	 */
	private function clearOpenDefectUnderLock( $sourceAttemptUid, $now ) {
		return (int) $this->db->exec(
			'UPDATE ' . $this->tables['defects']
			. " SET status = '" . self::DEFECT_STATUS_CLEARED . "', cleared_at = ?"
			. " WHERE source_attempt_uid = ? AND status = '" . self::DEFECT_STATUS_OPEN . "'",
			array( $now, $sourceAttemptUid )
		);
	}

	/**
	 * @param string $sourceAttemptUid
	 * @return array<string,mixed>|null The defect row (open or cleared), null when none.
	 */
	public function defectFor( $sourceAttemptUid ) {
		self::assertAttemptUid( $sourceAttemptUid );
		$rows = $this->db->query(
			'SELECT source_attempt_uid, defect_code, status, retry_count, first_seen_at, last_attempt_at, detail, cleared_at'
			. ' FROM ' . $this->tables['defects']
			. ' WHERE source_attempt_uid = ? LIMIT 1',
			array( $sourceAttemptUid )
		);

		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * Open defects in first-seen order (operations/observability surface).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function openDefects() {
		return $this->db->query(
			'SELECT source_attempt_uid, defect_code, status, retry_count, first_seen_at, last_attempt_at, detail, cleared_at'
			. ' FROM ' . $this->tables['defects']
			. " WHERE status = '" . self::DEFECT_STATUS_OPEN . "' ORDER BY first_seen_at ASC"
		);
	}

	/* ==================================================================
	 * Read-only observability surfaces.
	 * ================================================================== */

	/** @return int Journal entries posted so far. */
	public function entryCount() {
		$rows = $this->db->query( 'SELECT COUNT(*) AS row_count FROM ' . $this->tables['entries'] );

		return $rows !== array() ? (int) $rows[0]['row_count'] : 0;
	}

	/** @return int Highest allocated Journal sequence (0 = none). */
	public function lastJournalSequence() {
		$rows = $this->db->query( 'SELECT last_sequence FROM ' . $this->tables['sequence'] . " WHERE scope_key = '" . self::SCOPE_JOURNAL_ENTRIES . "' LIMIT 1" );

		return $rows !== array() && is_numeric( $rows[0]['last_sequence'] ) ? (int) $rows[0]['last_sequence'] : 0;
	}

	/**
	 * @param string $entryUid
	 * @return array<string,mixed>|null
	 */
	public function entryRowForUid( $entryUid ) {
		if ( ! is_string( $entryUid ) || preg_match( '/^[a-f0-9]{32}$/', $entryUid ) !== 1 ) {
			throw new \InvalidArgumentException( 'journal entry uid must be 32 lowercase hex chars' );
		}
		$rows = $this->db->query(
			'SELECT entry_uid, source_attempt_uid, sequence, currency, memo, reversal_of_uid, status, posted_at'
			. ' FROM ' . $this->tables['entries']
			. ' WHERE entry_uid = ? LIMIT 1',
			array( $entryUid )
		);

		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * @param string $sourceAttemptUid
	 * @return array<string,mixed>|null
	 */
	public function entryRowForSourceAttempt( $sourceAttemptUid ) {
		self::assertAttemptUid( $sourceAttemptUid );
		$rows = $this->db->query(
			'SELECT entry_uid, source_attempt_uid, sequence, currency, memo, reversal_of_uid, status, posted_at'
			. ' FROM ' . $this->tables['entries']
			. ' WHERE source_attempt_uid = ? LIMIT 1',
			array( $sourceAttemptUid )
		);

		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * @param string $reversalOfUid
	 * @return array<string,mixed>|null
	 */
	public function entryRowForReversalOf( $reversalOfUid ) {
		if ( ! is_string( $reversalOfUid ) || preg_match( '/^[a-f0-9]{32}$/', $reversalOfUid ) !== 1 ) {
			throw new \InvalidArgumentException( 'journal reversal origin must be 32 lowercase hex chars' );
		}
		$rows = $this->db->query(
			'SELECT entry_uid, source_attempt_uid, sequence, currency, memo, reversal_of_uid, status, posted_at'
			. ' FROM ' . $this->tables['entries']
			. ' WHERE reversal_of_uid = ? LIMIT 1',
			array( $reversalOfUid )
		);

		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * Immutable lines of one entry, in line_no order.
	 *
	 * @param string $entryUid
	 * @return array<int,array<string,mixed>>
	 */
	public function linesForEntry( $entryUid ) {
		if ( ! is_string( $entryUid ) || preg_match( '/^[a-f0-9]{32}$/', $entryUid ) !== 1 ) {
			throw new \InvalidArgumentException( 'journal entry uid must be 32 lowercase hex chars' );
		}

		return $this->db->query(
			'SELECT entry_uid, line_no, account_code, direction, amount, subledger_type, beneficiary_ref'
			. ' FROM ' . $this->tables['lines']
			. ' WHERE entry_uid = ? ORDER BY line_no ASC',
			array( $entryUid )
		);
	}

	/* ==================================================================
	 * Internal primitives.
	 * ================================================================== */

	/**
	 * Insert one entry row + its immutable lines. Line shapes mirror the
	 * durable ledger's explicit-NULL binding style (the adapter preserves
	 * NULL parameters; explicit NULLs keep the multi-NULL unique
	 * semantics of uq_source_attempt / uq_reversal_of intact).
	 *
	 * @return void
	 */
	private function insertEntryAndLines( $entryUid, $sourceAttemptUid, $sequence, FinancialJournalEntry $entry, $reversalOfUid, $now ) {
		$table = $this->tables['entries'];
		if ( $sourceAttemptUid !== null ) {
			$this->db->exec(
				'INSERT INTO ' . $table
				. ' ( entry_uid, source_attempt_uid, sequence, currency, memo, reversal_of_uid, status, posted_at )'
				. ' VALUES ( ?, ?, ?, ?, ?, ?, ?, ? )',
				array( $entryUid, $sourceAttemptUid, (int) $sequence, $entry->currency(), $entry->memo(), $reversalOfUid, self::ENTRY_STATUS_POSTED, $now )
			);
		} else {
			$this->db->exec(
				'INSERT INTO ' . $table
				. ' ( entry_uid, source_attempt_uid, sequence, currency, memo, reversal_of_uid, status, posted_at )'
				. ' VALUES ( ?, NULL, ?, ?, ?, ?, ?, ? )',
				array( $entryUid, (int) $sequence, $entry->currency(), $entry->memo(), $reversalOfUid, self::ENTRY_STATUS_POSTED, $now )
			);
		}

		$linesTable = $this->tables['lines'];
		foreach ( $entry->lines() as $index => $line ) {
			$lineNo = (int) $index;
			$type   = $line->subledgerType();
			$ref    = $line->beneficiaryRef();
			if ( $type !== null && $ref !== null ) {
				$this->db->exec(
					'INSERT INTO ' . $linesTable
					. ' ( entry_uid, line_no, account_code, direction, amount, subledger_type, beneficiary_ref )'
					. ' VALUES ( ?, ?, ?, ?, ?, ?, ? )',
					array( $entryUid, $lineNo, $line->accountCode(), $line->direction(), $line->amount(), $type, $ref )
				);
			} elseif ( $type !== null ) {
				$this->db->exec(
					'INSERT INTO ' . $linesTable
					. ' ( entry_uid, line_no, account_code, direction, amount, subledger_type, beneficiary_ref )'
					. ' VALUES ( ?, ?, ?, ?, ?, ?, NULL )',
					array( $entryUid, $lineNo, $line->accountCode(), $line->direction(), $line->amount(), $type )
				);
			} else {
				$this->db->exec(
					'INSERT INTO ' . $linesTable
					. ' ( entry_uid, line_no, account_code, direction, amount, subledger_type, beneficiary_ref )'
					. ' VALUES ( ?, ?, ?, ?, ?, NULL, NULL )',
					array( $entryUid, $lineNo, $line->accountCode(), $line->direction(), $line->amount() )
				);
			}
		}
	}

	/**
	 * Lock and read the JOURNAL counter row, increment it, and read back
	 * the allocated value. MUST run inside an open transaction (the lock
	 * is held to the caller's COMMIT). First allocation = 1; rollback
	 * consumes nothing (single-tx atomicity). NEVER touches the
	 * financial_records scope.
	 *
	 * @return int
	 */
	private function allocateSequenceUnderLock() {
		$counter = $this->db->query(
			'SELECT last_sequence FROM ' . $this->tables['sequence']
			. " WHERE scope_key = '" . self::SCOPE_JOURNAL_ENTRIES . "' FOR UPDATE"
		);
		if ( count( $counter ) !== 1 ) {
			throw new FinancialStorageException( 'financial journal allocation anomaly: counter row missing', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$affected = $this->db->exec(
			'UPDATE ' . $this->tables['sequence']
			. " SET last_sequence = last_sequence + 1 WHERE scope_key = '" . self::SCOPE_JOURNAL_ENTRIES . "'"
		);
		if ( $affected !== 1 ) {
			throw new FinancialStorageException( 'financial journal allocation anomaly: counter increment affected no row', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$allocated = $this->db->query(
			'SELECT last_sequence FROM ' . $this->tables['sequence']
			. " WHERE scope_key = '" . self::SCOPE_JOURNAL_ENTRIES . "'"
		);
		if ( count( $allocated ) !== 1 || ! is_numeric( $allocated[0]['last_sequence'] ) ) {
			throw new FinancialStorageException( 'financial journal allocation anomaly: counter value unreadable', FinancialStorageException::OUTCOME_DEFINITE );
		}

		return (int) $allocated[0]['last_sequence'];
	}

	/**
	 * @return array<string,mixed>|null Locked entry row (or null when not found).
	 */
	private function entryRowForUpdate( $entryUid ) {
		$rows = $this->db->query(
			'SELECT entry_uid, source_attempt_uid, sequence, currency, memo, reversal_of_uid, status, posted_at'
			. ' FROM ' . $this->tables['entries']
			. ' WHERE entry_uid = ? LIMIT 1 FOR UPDATE',
			array( $entryUid )
		);

		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * Fresh-observation read that PROPAGATES observation failures
	 * (connection loss stays ambiguous — never swallowed, never guessed).
	 *
	 * @return array<string,mixed>|null
	 */
	private function entryRowForSourceAttemptOrThrow( $sourceAttemptUid ) {
		return $this->entryRowForSourceAttempt( $sourceAttemptUid );
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function entryRowForReversalOfOrThrow( $reversalOfUid ) {
		return $this->entryRowForReversalOf( $reversalOfUid );
	}

	/** @return void */
	private function reconnectQuietly() {
		try {
			$this->db->reconnect();
		} catch ( \Throwable $ignored ) {
			// The adapter reports reconnect problems on the next query.
		}
	}

	/**
	 * Content equality between the stored entry row (+ its stored lines)
	 * and the candidate VO: currency, memo and EVERY line (account,
	 * direction, exact amount at storage scale, subledger type and
	 * byte-exact beneficiary reference). The random entry uid is
	 * deliberately NOT compared.
	 *
	 * @return bool
	 */
	private function entryRowMatches( array $row, FinancialJournalEntry $entry ) {
		if ( (string) $row['currency'] !== $entry->currency() ) {
			return false;
		}
		$rowMemo = $row['memo'] !== null ? (string) $row['memo'] : null;
		if ( $rowMemo !== $entry->memo() ) {
			return false;
		}

		$storedLines = $this->linesForEntry( (string) $row['entry_uid'] );
		$candidate   = $entry->lines();
		if ( count( $storedLines ) !== count( $candidate ) ) {
			return false;
		}
		foreach ( $candidate as $index => $line ) {
			$stored = $storedLines[ $index ];
			if ( (string) $stored['account_code'] !== $line->accountCode() ) {
				return false;
			}
			if ( (string) $stored['direction'] !== $line->direction() ) {
				return false;
			}
			if ( ! self::storageAmountEquals( (string) $stored['amount'], $line->amount() ) ) {
				return false;
			}
			$storedType = $stored['subledger_type'] !== null ? (string) $stored['subledger_type'] : null;
			if ( $storedType !== $line->subledgerType() ) {
				return false;
			}
			$storedRef = $stored['beneficiary_ref'] !== null ? (string) $stored['beneficiary_ref'] : null;
			if ( $storedRef !== $line->beneficiaryRef() ) {
				return false;
			}
		}

		return true;
	}

	/** @return void */
	private function attemptRollback() {
		try {
			$this->db->rollBack();
		} catch ( \Throwable $ignored ) {
			// Rollback best-effort; ambiguous-commit reconciliation governs.
		}
	}

	/**
	 * Canonical decimal string at the currency exponent from a stored
	 * DECIMAL(20,6) rendering ('10.000000', IRR exponent 2 → '10.00';
	 * exponent 0 → integer string). Null when unreadable.
	 *
	 * @param string $storedAmount
	 * @param int    $exponent
	 * @return string|null
	 */
	private static function canonicalAmountFromStorage( $storedAmount, $exponent ) {
		if ( ! is_int( $exponent ) || $exponent < 0 || $exponent > 6 ) {
			return null;
		}
		if ( ! is_string( $storedAmount ) || preg_match( '/^[0-9]+(\.[0-9]{1,6})?$/', $storedAmount ) !== 1 ) {
			return null;
		}
		$parts    = explode( '.', $storedAmount );
		$integer  = $parts[0];
		$fraction = isset( $parts[1] ) ? str_pad( $parts[1], 6, '0' ) : '000000';

		// Currency minor units from the 10^-6 storage scale: drop the
		// digits BEYOND the exponent. The dropped tail MUST be zero —
		// stored values are validated at the currency scale before
		// insert, so a non-zero tail is unreadable corruption.
		$tail = substr( $fraction, $exponent );
		if ( $tail !== '' && preg_match( '/^0*$/', $tail ) !== 1 ) {
			return null;
		}
		$minor = ltrim( $integer . substr( $fraction, 0, $exponent ), '0' );

		return FinancialCurrencies::minorUnitsToCanonical( '' === $minor ? '0' : $minor, $exponent );
	}

	/**
	 * Integer minor units at the 10^-6 storage scale from either a
	 * canonical candidate amount or a stored DECIMAL(20,6) string —
	 * pure string arithmetic (no floats, no bcmath).
	 *
	 * @param string $amount
	 * @return string|null Digit-only string ('0' when zero); null when unreadable.
	 */
	private static function storageMinorUnits( $amount ) {
		if ( ! is_string( $amount ) || preg_match( '/^[0-9]+(\.[0-9]{1,6})?$/', $amount ) !== 1 ) {
			return null;
		}
		$parts    = explode( '.', $amount );
		$integer  = $parts[0];
		$fraction = isset( $parts[1] ) ? str_pad( $parts[1], 6, '0' ) : '000000';
		$minor    = ltrim( $integer . $fraction, '0' );

		return '' === $minor ? '0' : $minor;
	}

	/**
	 * Exact equality of a candidate canonical amount and a stored
	 * DECIMAL(20,6) rendering, compared at the storage scale.
	 *
	 * @param string $storedAmount
	 * @param string $candidateAmount
	 * @return bool
	 */
	private static function storageAmountEquals( $storedAmount, $candidateAmount ) {
		$storedMinor = self::storageMinorUnits( $storedAmount );
		$candMinor   = self::storageMinorUnits( $candidateAmount );

		return $storedMinor !== null && $candMinor !== null && $storedMinor === $candMinor;
	}

	/**
	 * Safe detail: ids/classes/codes only, single line, capped. Never a
	 * payload, never an exception message.
	 *
	 * @param string|null $detail
	 * @return string|null
	 */
	private static function sanitizeDetail( $detail ) {
		if ( $detail === null || ! is_string( $detail ) || $detail === '' ) {
			return null;
		}
		$detail = str_replace( array( "\r", "\n", "\t" ), ' ', $detail );
		$detail = trim( preg_replace( '/\s{2,}/', ' ', $detail ) );

		return strlen( $detail ) > self::MAX_DETAIL_CHARS ? substr( $detail, 0, self::MAX_DETAIL_CHARS ) : $detail;
	}

	/** @param string $uid */
	private static function assertAttemptUid( $uid ) {
		if ( ! is_string( $uid ) || preg_match( '/^[a-f0-9]{32}$/', $uid ) !== 1 ) {
			throw new \InvalidArgumentException( 'attempt uid must be 32 lowercase hex chars' );
		}
	}
}
