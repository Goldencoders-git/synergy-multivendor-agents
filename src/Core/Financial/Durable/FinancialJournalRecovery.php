<?php
/**
 * P7.1-B Financial Journal — boot-time (init-15) recovery pass.
 *
 * SQL-ONLY recovery for Journal entries that failed to post for already-
 * finalized durable operations. It runs at the approved init-15
 * lifecycle point, AFTER schema repair and Journal storage verification,
 * and it NEVER re-executes an operation Handler — the durable attempt's
 * outcome_json (captured at T2b, BEFORE the handler was finalized) is
 * the only data source; the pure operation mapper and the Journal
 * posting contract are the only things a recovery pass may retry.
 *
 * Approved lease semantics (D17):
 *   - Site-specific MySQL advisory lock via GET_LOCK(?, 0) / RELEASE_LOCK
 *     (non-blocking; the name carries the site table prefix, so one
 *     active worker per site; multisite sites use different names).
 *   - The lock is bound to the connection: a lost connection releases it
 *     AND aborts the pass (fail-safe — never work without the lease).
 *   - Minimum 60 seconds between passes (per-site option).
 *   - Maximum 50 candidates per pass, ascending source sequence.
 *
 * Approved cursor semantics (Stage 1 v3):
 *   - A durable, monotonic per-site cursor option; it advances ONLY
 *     after a candidate reached a FINAL outcome:
 *       posted / replayed  → advance (entry provably exists);
 *       skipped            → advance (no mapper, or deterministic
 *                            "no entry" contract);
 *       permanent defect   → advance ONLY AFTER the defect row is
 *                            durably stored (deterministic mapper
 *                            failure, unknown operation, unavailable
 *                            durable data — 'journal_manual_review' /
 *                            'journal_defect');
 *       storage failure or ambiguous/lost outcome
 *                          → DO NOT advance; record the defect when
 *                            possible and HALT the pass. The next pass
 *                            re-processes the same candidate (guarded
 *                            by the uq_source_attempt barrier; never a
 *                            blind retry).
 *   - Defect rows are NEVER deleted: open/cleared retained forever,
 *     retry_count increments on every re-attempt, cleared atomically
 *     inside the posting transaction on success.
 *
 * Manual retry (pure surface, no UI in this stage): retryAttempt()
 * re-runs exactly the mapper + posting path for ONE attempt from the
 * durable T1/T2b data — never the handler, never the ledger lifecycle.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialJournalRecovery {

	/** Advisory-lock name suffix (the site table prefix is prepended). */
	const LOCK_NAME = 'sma_financial_journal_recovery';

	/** Minimum seconds between two recovery passes (per site). */
	const MIN_INTERVAL_SECONDS = 60;

	/** Maximum candidates per pass (ascending sequence). */
	const BATCH_LIMIT = 50;

	/** Monotonic per-site cursor: highest fully-processed record sequence. */
	const OPTION_CURSOR = 'sma_financial_journal_recovery_cursor';

	/** Per-site last pass-start timestamp (interval gate). */
	const OPTION_LAST_RUN = 'sma_financial_journal_recovery_last_run';

	/** @var FinancialDbInterface */
	private $db;

	/** @var FinancialJournalLedger */
	private $journal;

	/**
	 * @var callable|null fn(string $operationId): array{known:bool, mapper:callable|null}
	 *      Resolves the registered operation's PURE mapper. Recovery
	 *      never receives the engine, the registry or any handler.
	 */
	private $mapperProvider;

	/** @var callable (string $option, mixed $default = false): mixed */
	private $getOption;

	/** @var callable (string $option, mixed $value): bool */
	private $updateOption;

	/** @var callable ( ): int */
	private $clock;

	/**
	 * @param FinancialDbInterface $db             Storage port.
	 * @param FinancialJournalLedger $journal      Journal storage engine.
	 * @param callable|null        $mapperProvider fn(string): array{known:bool,mapper:callable|null}.
	 * @param callable|null        $getOption      WP get_option adapter.
	 * @param callable|null        $updateOption   WP update_option adapter.
	 * @param callable|null        $clock          ( ) : int timestamp source.
	 */
	public function __construct( $db, FinancialJournalLedger $journal, $mapperProvider = null, $getOption = null, $updateOption = null, $clock = null ) {
		if ( ! $db instanceof FinancialDbInterface ) {
			throw new \InvalidArgumentException( 'financial journal recovery requires a FinancialDbInterface storage port' );
		}
		if ( $mapperProvider !== null && ! is_callable( $mapperProvider ) ) {
			throw new \InvalidArgumentException( 'financial journal recovery mapper provider must be callable or null' );
		}
		$this->db             = $db;
		$this->journal        = $journal;
		$this->mapperProvider = $mapperProvider;
		$prefix               = (string) $db->prefix();
		$this->getOption      = is_callable( $getOption ) ? $getOption : static function ( $name, $default = false ) {
			return function_exists( 'get_option' ) ? get_option( $name, $default ) : $default;
		};
		$this->updateOption   = is_callable( $updateOption ) ? $updateOption : static function ( $name, $value ) {
			return function_exists( 'update_option' ) ? update_option( $name, $value ) : false;
		};
		$this->clock          = is_callable( $clock ) ? $clock : static function () {
			return time();
		};
	}

	/* ==================================================================
	 * Pass execution.
	 * ================================================================== */

	/**
	 * Run ONE recovery pass (init-15). Never throws: every outcome is
	 * reported in the scrub-safe summary.
	 *
	 * @param int|null $now Timestamp override (tests).
	 * @return array<string,mixed> Summary: ran, reason, scanned, posted,
	 *         replayed, skipped, defects, halted, last_sequence, cursor.
	 */
	public function runRecoveryPass( $now = null ) {
		$now  = $now !== null ? (int) $now : (int) call_user_func( $this->clock );
		$summary = array(
			'ran'           => false,
			'reason'        => null,
			'scanned'       => 0,
			'posted'        => 0,
			'replayed'      => 0,
			'skipped'       => 0,
			'defects'       => 0,
			'halted'        => false,
			'last_sequence' => null,
			'cursor'        => null,
		);

		/* 1. Verify Journal storage BEFORE recovery (fail-closed). */
		try {
			$this->journal->verifyJournalStorage();
		} catch ( \Throwable $storageFailure ) {
			$summary['reason'] = 'journal_storage_unverified';

			return $summary;
		}

		/* 2. Minimum-interval gate (per site). */
		$lastRun = (int) call_user_func( $this->getOption, self::OPTION_LAST_RUN, 0 );
		if ( $lastRun > 0 && ( $now - $lastRun ) < self::MIN_INTERVAL_SECONDS ) {
			$summary['reason'] = 'interval_not_elapsed';

			return $summary;
		}

		/* 3. Site-specific advisory lease (non-blocking, one worker/site). */
		$lockName = (string) $this->db->prefix() . self::LOCK_NAME;
		if ( ! $this->acquireLease( $lockName ) ) {
			$summary['reason'] = 'lease_held_by_another_worker';

			return $summary;
		}

		try {
			/* Fresh interval re-check under the lease (a concurrent
			 * winner may have started between our first read and the
			 * lock acquisition). */
			$lastRun = (int) call_user_func( $this->getOption, self::OPTION_LAST_RUN, 0 );
			if ( $lastRun > 0 && ( $now - $lastRun ) < self::MIN_INTERVAL_SECONDS ) {
				$summary['reason'] = 'interval_not_elapsed';

				return $summary;
			}

			$summary['ran']    = true;
			$summary['reason'] = 'pass_complete';
			$summary['cursor'] = $this->cursor();

			$candidates = $this->candidateRows( $summary['cursor'] );
			foreach ( $candidates as $candidate ) {
				$summary['scanned']++;
				$outcome = $this->processCandidate( $candidate, $summary );
				$summary['last_sequence'] = (int) $candidate['sequence'];

				if ( $outcome === 'halt' ) {
					$summary['halted'] = true;
					$summary['reason'] = 'halted_storage_failure';

					break; // Storage failure halts the pass (cursor stays).
				}
			}

			$summary['cursor'] = $this->cursor();

			return $summary;
		} finally {
			$this->releaseLease( $lockName );
			call_user_func( $this->updateOption, self::OPTION_LAST_RUN, $now );
		}
	}

	/**
	 * Process ONE candidate and advance the cursor ONLY on final
	 * outcomes. Returns 'advance' or 'halt'.
	 *
	 * @param array<string,mixed>     $candidate Record row (sequence, attempt_uid, operation_id, status, attempt, owner).
	 * @param array<string,mixed>     $summary   Mutated counters.
	 * @return string
	 */
	private function processCandidate( array $candidate, array &$summary ) {
		$sequence    = (int) $candidate['sequence'];
		$attemptUid  = (string) $candidate['attempt_uid'];
		$operationId = (string) $candidate['operation_id'];

		/* ---- Durable attempt data (T1/T2b truth; never the handler) ---- */
		try {
			$attempt = $this->attemptRowFor( $attemptUid );
		} catch ( FinancialStorageException $readFailure ) {
			if ( $readFailure->outcome() === FinancialStorageException::OUTCOME_AMBIGUOUS ) {
				// Connection loss during the read: abort the pass
				// SAFELY (no defect writes on a dying connection, no
				// blind retry, cursor stays).
				return 'halt';
			}
			$this->recordDefectQuietly( $attemptUid, FinancialJournalLedger::DEFECT_JOURNAL, 'attempt read failure: ' . get_class( $readFailure ), $summary );
			if ( $summary['halted'] ) {
				return 'halt';
			}

			return 'advance'; // Deterministic read failure, defect stored.
		} catch ( \Throwable $readFailure ) {
			$this->recordDefectQuietly( $attemptUid, FinancialJournalLedger::DEFECT_JOURNAL, 'attempt read failure: ' . get_class( $readFailure ), $summary );
			if ( $summary['halted'] ) {
				return 'halt';
			}

			return 'advance';
		}

		/* ---- Resolve the PURE mapper through the provider only ---- */
		$known  = false;
		$mapper = null;
		if ( $this->mapperProvider !== null ) {
			try {
				$provided = call_user_func( $this->mapperProvider, $operationId );
				if ( is_array( $provided ) ) {
					$known  = isset( $provided['known'] ) && $provided['known'] === true;
					$mapper = isset( $provided['mapper'] ) && is_callable( $provided['mapper'] ) ? $provided['mapper'] : null;
				}
			} catch ( \Throwable $providerFailure ) {
				$known  = false;
				$mapper = null;
			}
		}

		if ( ! $known ) {
			// Unknown operation: no mapper will exist without registration
			// → permanent manual-review defect, recorded BEFORE the
			// cursor advances (retryable through retryAttempt()).
			$this->recordDefectQuietly( $attemptUid, FinancialJournalLedger::DEFECT_MANUAL_REVIEW, 'unknown operation id: ' . $operationId, $summary );
			if ( $summary['halted'] ) {
				return 'halt';
			}
			$this->advanceCursor( $sequence );

			return 'advance';
		}
		if ( $mapper === null ) {
			// Operation without a mapper: Journal never applies to it.
			// Skip silently (no defect, no entry).
			$summary['skipped']++;
			$this->advanceCursor( $sequence );

			return 'advance';
		}

		/* ---- Durable validated handler data (T2b capture) ---- */
		$dataMap = $this->decodeOutcomeData( $attempt !== null && $attempt['outcome_json'] !== null ? (string) $attempt['outcome_json'] : null );
		if ( $dataMap === null ) {
			// A committed record without durable validated data cannot be
			// posted safely → manual review (recorded before advancing).
			$this->recordDefectQuietly( $attemptUid, FinancialJournalLedger::DEFECT_MANUAL_REVIEW, 'durable outcome data unavailable', $summary );
			if ( $summary['halted'] ) {
				return 'halt';
			}
			$this->advanceCursor( $sequence );

			return 'advance';
		}

		/* ---- Pure mapper (retryable; NEVER the handler) ---- */
		$contextMap = array(
			'operation_id'       => $operationId,
			'owner'              => (string) $candidate['owner'],
			'attempt_uid'        => $attemptUid,
			'attempt'            => (int) $candidate['attempt'],
			'sequence'           => $sequence,
			'idempotency_key'    => $attempt !== null && $attempt['idempotency_key'] !== null ? (string) $attempt['idempotency_key'] : null,
			'default_currency'   => FinancialCurrencies::DEFAULT_CURRENCY,
			'allowed_currencies' => FinancialCurrencies::allowedCurrencies(),
		);

		try {
			$spec = call_user_func( $mapper, $contextMap, $dataMap );
		} catch ( \Throwable $mapperFailure ) {
			// Deterministic mapper failure → permanent defect recorded
			// BEFORE the cursor advances (re-running a deterministic
			// mapper reproduces the same defect; retryable via surface).
			$this->recordDefectQuietly( $attemptUid, FinancialJournalLedger::DEFECT_JOURNAL, 'mapper failure: ' . get_class( $mapperFailure ), $summary );
			if ( $summary['halted'] ) {
				return 'halt';
			}
			$this->advanceCursor( $sequence );

			return 'advance';
		}
		if ( $spec === null ) {
			$summary['skipped']++;
			$this->advanceCursor( $sequence );

			return 'advance';
		}

		try {
			$entry = FinancialJournalLedger::journalEntryFromMapperOutput( $attemptUid, $spec, $contextMap['allowed_currencies'] );
		} catch ( \Throwable $validationFailure ) {
			// Deterministic invalid output → permanent defect (recorded
			// BEFORE the cursor advances; never weakened to pass).
			$this->recordDefectQuietly( $attemptUid, FinancialJournalLedger::DEFECT_JOURNAL, 'mapper output invalid: ' . get_class( $validationFailure ), $summary );
			if ( $summary['halted'] ) {
				return 'halt';
			}
			$this->advanceCursor( $sequence );

			return 'advance';
		}

		/* ---- Journal posting (own transaction; exactly-once) ---- */
		try {
			$verdict = $this->journal->postCommitted( $attemptUid, $entry );
			if ( $verdict['outcome'] === 'posted' ) {
				$summary['posted']++;
			} else {
				$summary['replayed']++;
			}
			$this->advanceCursor( $sequence );

			return 'advance';
		} catch ( \Throwable $postingFailure ) {
			// Storage failure / ambiguous outcome / anomaly: record the
			// defect when the connection allows it and HALT the pass.
			// The cursor does NOT advance — the next pass re-processes
			// this candidate through the guarded unique barrier.
			$this->recordDefectQuietly( $attemptUid, FinancialJournalLedger::DEFECT_JOURNAL, 'posting failure: ' . get_class( $postingFailure ), $summary );

			return 'halt';
		}
	}

	/**
	 * Manual retry surface: re-run mapper + posting for ONE attempt from
	 * its durable T1/T2b data. NEVER executes the handler, NEVER touches
	 * the ledger lifecycle and NEVER moves the cursor.
	 *
	 * @param string $sourceAttemptUid 32-hex attempt identity.
	 * @param int|null $now            Timestamp override (tests).
	 * @return array<string,mixed> Scrub-safe outcome summary.
	 */
	public function retryAttempt( $sourceAttemptUid, $now = null ) {
		$now    = $now !== null ? (int) $now : (int) call_user_func( $this->clock );
		$result = array(
			'attempt_uid' => (string) $sourceAttemptUid,
			'outcome'     => 'not_retryable',
			'detail'      => null,
		);

		try {
			self::assertAttemptUid( $sourceAttemptUid );
		} catch ( \InvalidArgumentException $identityFailure ) {
			$result['detail'] = 'invalid attempt identity';

			return $result;
		}

		try {
			$this->journal->verifyJournalStorage();
		} catch ( \Throwable $storageFailure ) {
			$result['detail'] = 'journal_storage_unverified';

			return $result;
		}

		/* The terminal record must exist and be finalized committed. */
		try {
			$record = $this->recordRowForAttempt( $sourceAttemptUid );
			$attempt = $this->attemptRowFor( $sourceAttemptUid );
		} catch ( \Throwable $readFailure ) {
			$result['detail'] = 'durable read failure: ' . get_class( $readFailure );

			return $result;
		}
		if ( $record === null || ( (string) $record['status'] !== 'committed' && (string) $record['status'] !== 'resolved' ) ) {
			$result['detail'] = 'no committed terminal record for this attempt';

			return $result;
		}

		$dataMap = $this->decodeOutcomeData( $attempt !== null && $attempt['outcome_json'] !== null ? (string) $attempt['outcome_json'] : null );
		if ( $dataMap === null ) {
			$this->recordDefectQuietly( $sourceAttemptUid, FinancialJournalLedger::DEFECT_MANUAL_REVIEW, 'durable outcome data unavailable (manual retry)', $result );

			$result['outcome'] = 'manual_review';

			return $result;
		}

		$operationId = (string) $record['operation_id'];
		$known  = false;
		$mapper = null;
		if ( $this->mapperProvider !== null ) {
			try {
				$provided = call_user_func( $this->mapperProvider, $operationId );
				if ( is_array( $provided ) ) {
					$known  = isset( $provided['known'] ) && $provided['known'] === true;
					$mapper = isset( $provided['mapper'] ) && is_callable( $provided['mapper'] ) ? $provided['mapper'] : null;
				}
			} catch ( \Throwable $providerFailure ) {
				$known  = false;
				$mapper = null;
			}
		}
		if ( ! $known || $mapper === null ) {
			$result['outcome'] = $known ? 'not_applicable' : 'unknown_operation';

			return $result;
		}

		$contextMap = array(
			'operation_id'       => $operationId,
			'owner'              => (string) $record['owner'],
			'attempt_uid'        => (string) $sourceAttemptUid,
			'attempt'            => (int) $record['attempt'],
			'sequence'           => (int) $record['sequence'],
			'idempotency_key'    => $attempt !== null && $attempt['idempotency_key'] !== null ? (string) $attempt['idempotency_key'] : null,
			'default_currency'   => FinancialCurrencies::DEFAULT_CURRENCY,
			'allowed_currencies' => FinancialCurrencies::allowedCurrencies(),
		);

		try {
			$spec = call_user_func( $mapper, $contextMap, $dataMap );
			if ( $spec === null ) {
				$result['outcome'] = 'no_entry_by_contract';

				return $result;
			}
			$entry   = FinancialJournalLedger::journalEntryFromMapperOutput( $sourceAttemptUid, $spec, $contextMap['allowed_currencies'] );
			$verdict = $this->journal->postCommitted( $sourceAttemptUid, $entry );
			$result['outcome'] = $verdict['outcome'];

			return $result;
		} catch ( \Throwable $retryFailure ) {
			$this->recordDefectQuietly( $sourceAttemptUid, FinancialJournalLedger::DEFECT_JOURNAL, 'manual retry failure: ' . get_class( $retryFailure ), $result );
			$result['outcome'] = 'failed';
			$result['detail']  = get_class( $retryFailure );

			return $result;
		}
	}

	/* ==================================================================
	 * Internals.
	 * ================================================================== */

	/**
	 * Candidates: the durable terminal-record PK range scan (ascending
	 * sequence, batch-limited). READ-ONLY — the durable tables are never
	 * altered by Journal recovery.
	 *
	 * @param int $cursor
	 * @return array<int,array<string,mixed>>
	 */
	private function candidateRows( $cursor ) {
		$prefix = (string) $this->db->prefix();

		return $this->db->query(
			'SELECT sequence, operation_id, owner, attempt, attempt_uid, status'
			. ' FROM ' . $prefix . 'sma_financial_records'
			. " WHERE sequence > ? AND status IN ( 'committed', 'resolved' )"
			. ' ORDER BY sequence ASC LIMIT ' . (int) self::BATCH_LIMIT,
			array( (int) $cursor )
		);
	}

	/**
	 * @param string $attemptUid
	 * @return array<string,mixed>|null
	 */
	private function attemptRowFor( $attemptUid ) {
		$prefix = (string) $this->db->prefix();
		$rows   = $this->db->query(
			'SELECT attempt_uid, operation_id, owner, idempotency_key, attempt, state, context_json, outcome_json'
			. ' FROM ' . $prefix . 'sma_financial_attempts'
			. ' WHERE attempt_uid = ? LIMIT 1',
			array( (string) $attemptUid )
		);

		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * @param string $attemptUid
	 * @return array<string,mixed>|null
	 */
	private function recordRowForAttempt( $attemptUid ) {
		$prefix = (string) $this->db->prefix();
		$rows   = $this->db->query(
			'SELECT sequence, operation_id, owner, attempt, attempt_uid, status'
			. ' FROM ' . $prefix . 'sma_financial_records'
			. ' WHERE attempt_uid = ? LIMIT 1',
			array( (string) $attemptUid )
		);

		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * Decode the durable T2b outcome capture into the handler data map.
	 * The same contract the engine enforced at capture time; anything
	 * else is NOT durable validated data (null).
	 *
	 * @param string|null $raw
	 * @return array<string,scalar|null>|null
	 */
	private function decodeOutcomeData( $raw ) {
		if ( $raw === null || $raw === '' ) {
			return null;
		}
		$decoded = json_decode( (string) $raw, true );
		if ( ! is_array( $decoded ) || count( $decoded ) > 32 ) {
			return null;
		}
		foreach ( $decoded as $key => $value ) {
			if ( ! is_string( $key ) || $key === '' || strlen( $key ) > 64
				|| ( ! is_scalar( $value ) && $value !== null ) ) {
				return null;
			}
		}

		return $decoded;
	}

	/**
	 * Current cursor (0 = nothing processed yet).
	 *
	 * @return int
	 */
	private function cursor() {
		$value = call_user_func( $this->getOption, self::OPTION_CURSOR, 0 );

		return is_numeric( $value ) ? (int) $value : 0;
	}

	/**
	 * Monotonic cursor advance: only forward, never backward.
	 *
	 * @param int $sequence
	 * @return void
	 */
	private function advanceCursor( $sequence ) {
		$sequence = (int) $sequence;
		if ( $sequence <= $this->cursor() ) {
			return;
		}
		call_user_func( $this->updateOption, self::OPTION_CURSOR, $sequence );
	}

	/**
	 * Record a defect WITHOUT letting the failure escape: a defect write
	 * on a dying connection must NOT crash the pass and must NOT be
	 * presented as success — a failed defect write sets `halted`.
	 *
	 * @return void
	 */
	private function recordDefectQuietly( $attemptUid, $defectCode, $detail, array &$summary ) {
		try {
			$this->journal->recordDefect( $attemptUid, $defectCode, $detail );
			$summary['defects'] = isset( $summary['defects'] ) ? $summary['defects'] + 1 : 1;
		} catch ( \Throwable $defectFailure ) {
			// The defect could NOT be durably stored: the cursor must
			// NOT advance past this attempt (halt; the next pass retries
			// both the candidate and the defect recording).
			$summary['halted'] = true;
		}
	}

	/**
	 * Acquire the site lease: GET_LOCK(?, 0) — non-blocking. False when
	 * another worker holds it or the lock system is unavailable
	 * (fail-closed: never work without the lease).
	 *
	 * @param string $lockName
	 * @return bool
	 */
	private function acquireLease( $lockName ) {
		try {
			$rows = $this->db->query( 'SELECT GET_LOCK( ?, 0 ) AS lock_result', array( $lockName ) );
		} catch ( \Throwable $lockFailure ) {
			return false;
		}
		if ( count( $rows ) !== 1 ) {
			return false;
		}
		$value = $rows[0]['lock_result'];

		return is_numeric( $value ) && (int) $value === 1;
	}

	/**
	 * Release the lease (best-effort). A lost connection already
	 * released it server-side (the lock dies with the connection).
	 *
	 * @param string $lockName
	 * @return void
	 */
	private function releaseLease( $lockName ) {
		try {
			$this->db->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', array( $lockName ) );
		} catch ( \Throwable $ignored ) {
			// Connection gone: the lease died with it.
		}
	}

	/** @param string $uid */
	private static function assertAttemptUid( $uid ) {
		if ( ! is_string( $uid ) || preg_match( '/^[a-f0-9]{32}$/', $uid ) !== 1 ) {
			throw new \InvalidArgumentException( 'attempt uid must be 32 lowercase hex chars' );
		}
	}
}
