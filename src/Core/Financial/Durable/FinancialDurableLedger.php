<?php
/**
 * P7.1-A Durable FinancialRecordLedger — storage adapter.
 *
 * Durable implementation of the FinancialLedgerInterface read surface
 * PLUS the P7.1-A attempt-lifecycle contracts (T1 / T2 / T2b / T3,
 * atomic claim-and-reclaim, ambiguity reconciliation, safe
 * stale-attempt recovery). All durable state lives in the four approved
 * tables created by FinancialSchemaInstaller:
 *
 *   {prefix}sma_financial_idempotency  — one row per key EVER claimed;
 *          reserved → consumed_committed | consumed_effect | free.
 *          Never deleted for reclaim purposes (state transitions only).
 *   {prefix}sma_financial_attempts     — one row per execution attempt;
 *          prepared → executing → committed | failed_definitive |
 *          resolved | (unresolved: outcome_unknown, recovery_required).
 *          Append-only audit history embedded (history_json).
 *   {prefix}sma_financial_records      — immutable terminal execution
 *          history; exactly ONE terminal record per attempt
 *          (uq_attempt_uid); committed keys consumed ONLY here
 *          (uq_committed_key — defense in depth; the registry claim is
 *          the enforcement barrier).
 *   {prefix}sma_financial_sequence     — atomic counter allocator:
 *          last_sequence starts at 0; the first allocated sequence is 1;
 *          a rolled-back transaction consumes nothing.
 *
 * MANDATORY INVARIANTS (owner authorization §2):
 *   - Handler execution NEVER precedes the durable intent (T1 COMMIT).
 *   - Canonical lock order in every multi-row transaction:
 *       registry row → attempts row → counter row → records insert.
 *   - T3 writes the terminal record, the registry final state and the
 *     attempt final state ATOMICALLY. Approved finals (bound to record
 *     status):
 *       consumed_committed ↔ 'committed';
 *       consumed_effect    ↔ 'resolved' (external effect POSITIVELY established);
 *       free               ↔ 'failed'   (absence of effect sufficiently
 *                            established + eligible retry policy).
 *     An indeterminate external outcome NEVER reaches T3: the attempt
 *     stays unresolved and its registry key stays reserved.
 *   - Ambiguous commits are NEVER guessed: reconcile on a fresh
 *     connection by attempt_uid; unresolved keeps attempt + reservation.
 *   - External handlers are NEVER automatically re-executed; recovery is
 *     SQL-only and only when the outcome is durably known (outcome_json
 *     captured) or provably never started (prepared-abandoned).
 *   - Registry updates verify BOTH attempt_uid ownership AND the
 *     expected previous state (zero-row updates = fail-closed anomaly).
 *
 * This class is the durable ENGINE EXECUTION RECORD store. It is NOT the
 * double-entry accounting ledger (Journal Entries / Journal Lines are
 * P7.1-B and deliberately absent). There is NO silent fallback to any
 * in-process ledger; runtime wiring selects exactly one mode.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

use SMA\Core\Financial\FinancialLedgerInterface;
use SMA\Core\Financial\FinancialRecord;

final class FinancialDurableLedger implements FinancialLedgerInterface {

	const SCOPE_FINANCIAL_RECORDS = 'financial_records';

	/* Attempt lifecycle states (approved vocabulary). */
	const A_PREPARED          = 'prepared';
	const A_EXECUTING         = 'executing';
	const A_COMMITTED         = 'committed';
	const A_FAILED_DEFINITIVE = 'failed_definitive';
	const A_OUTCOME_UNKNOWN   = 'outcome_unknown';
	const A_RECOVERY_REQUIRED = 'recovery_required';
	const A_RESOLVED          = 'resolved';

	/* Registry states (approved vocabulary). */
	const R_RESERVED           = 'reserved';
	const R_CONSUMED_COMMITTED = 'consumed_committed';
	const R_CONSUMED_EFFECT    = 'consumed_effect';
	const R_FREE               = 'free';

	/** Seconds an 'executing' lease lives before discovery may act. */
	const LEASE_SECONDS = 300;
	/** Seconds after which an unchanged 'prepared' row is abandoned (handler provably never invoked — T2 runs strictly before the handler). */
	const PREPARED_STALE_SECONDS = 300;
	/** SQL-only finalization retry budget per attempt lifecycle. */
	const SQL_RETRY_BUDGET = 3;

	/** @var FinancialDbInterface */
	private $db;

	/** @var callable (): int */
	private $clock;

	/** @var array<string,string> Table names by role. */
	private $tables = array();

	/** @var int|null Reconciliation settle override (seconds; tests only). */
	private $settleSeconds;

	/** @var int|null Prepared-staleness override (seconds; tests only). */
	private $preparedStale;

	/**
	 * @param FinancialDbInterface $db            Storage port.
	 * @param callable|null        $clock         ( ) : int timestamp source.
	 * @param int|null             $settleSeconds Reconciliation settle override.
	 * @param int|null             $preparedStale Prepared-staleness override.
	 */
	public function __construct( $db, $clock = null, $settleSeconds = null, $preparedStale = null ) {
		if ( ! $db instanceof FinancialDbInterface ) {
			throw new \InvalidArgumentException( 'financial durable ledger requires a FinancialDbInterface storage port' );
		}
		$this->db                    = $db;
		$this->clock                 = is_callable( $clock ) ? $clock : static function () {
			return time();
		};
		$prefix                      = (string) $this->db->prefix();
		$this->tables['idempotency'] = $prefix . 'sma_financial_idempotency';
		$this->tables['attempts']    = $prefix . 'sma_financial_attempts';
		$this->tables['records']     = $prefix . 'sma_financial_records';
		$this->tables['sequence']    = $prefix . 'sma_financial_sequence';
		$this->settleSeconds         = $settleSeconds === null ? 2 : max( 0, (int) $settleSeconds );
		$this->preparedStale         = $preparedStale === null ? self::PREPARED_STALE_SECONDS : max( 1, (int) $preparedStale );
	}

	/* ==================================================================
	 * Storage verification (fail-closed wiring gate).
	 * ================================================================== */

	/**
	 * Verify the approved table family exists and the allocator counter
	 * row is present and sane. Fail-closed on ANY missing/incompatible
	 * condition (FinancialStorageException, definite).
	 *
	 * @return void
	 */
	public function verifyStorage() {
		$prefix = (string) $this->db->prefix();
		$expected = array(
			$prefix . 'sma_financial_idempotency',
			$prefix . 'sma_financial_attempts',
			$prefix . 'sma_financial_records',
			$prefix . 'sma_financial_sequence',
		);
		$found    = array();
		$rows     = $this->db->query(
			'SELECT table_name FROM information_schema.tables'
			. ' WHERE table_schema = DATABASE() AND table_type = \'BASE TABLE\''
			. " AND table_name IN ( '{$expected[0]}', '{$expected[1]}', '{$expected[2]}', '{$expected[3]}' )"
		);
		foreach ( $rows as $row ) {
			$name = '';
			if ( isset( $row['table_name'] ) ) {
				$name = (string) $row['table_name'];
			} elseif ( isset( $row['TABLE_NAME'] ) ) {
				$name = (string) $row['TABLE_NAME'];
			}
			$found[] = strtolower( $name );
		}
		foreach ( $expected as $table ) {
			if ( ! in_array( $table, $found, true ) ) {
				throw new FinancialStorageException( "durable financial storage incomplete: table '{$table}' is missing under prefix '{$this->db->prefix()}'", FinancialStorageException::OUTCOME_DEFINITE );
			}
		}

		$counter = $this->db->query(
			"SELECT last_sequence FROM {$this->tables['sequence']}"
			. " WHERE scope_key = '" . self::SCOPE_FINANCIAL_RECORDS . "'"
		);
		if ( count( $counter ) !== 1 || ! is_numeric( $counter[0]['last_sequence'] ) || (int) $counter[0]['last_sequence'] < 0 ) {
			throw new FinancialStorageException( 'durable financial storage corrupted: allocator counter row missing or not a non-negative integer', FinancialStorageException::OUTCOME_DEFINITE );
		}
	}

	/* ==================================================================
	 * T1 — atomic claim + durable intent. NOTHING may execute a handler
	 * before this transaction COMMITs.
	 * ================================================================== */

	/**
	 * Claim the idempotency key (fresh claim of an absent key, or the
	 * atomic conditional reclaim of a `free` key) and insert the attempt
	 * intent IN THE SAME TRANSACTION. The engine may run the handler
	 * only after this returns outcome 'claimed'.
	 *
	 * No registry row is ever deleted. Keyless attempts create only the
	 * attempt row (identity protection = uq_attempt_uid).
	 *
	 * @param string $attemptUid     32-hex attempt identity.
	 * @param string $operationId    Registered operation id.
	 * @param string $owner          Registration claimant.
	 * @param string|null $idempotencyKey  Byte-key or null (keyless).
	 * @param int $attemptOrdinal          Advisory in-process ordinal.
	 * @param array<string,scalar|null> $contextMap  Scrub-safe request context.
	 * @param int|null $createdAt                    created_at override (tests).
	 * @return array{outcome:string, sequence?:int|null, registryState?:string}
	 *     'claimed' | 'duplicate_committed' | 'reserved_unresolved'
	 */
	public function claimAndCreateAttempt( $attemptUid, $operationId, $owner, $idempotencyKey, $attemptOrdinal, array $contextMap, $createdAt = null ) {
		$now = $createdAt !== null ? (int) $createdAt : (int) call_user_func( $this->clock );
		self::assertAttemptUid( $attemptUid );

		if ( $idempotencyKey === null ) {
			// Keyless: identity protection is uq_attempt_uid only.
			$this->db->begin();
			try {
				$this->insertAttemptRow( $attemptUid, $operationId, $owner, null, $attemptOrdinal, $contextMap, $now );
				$this->db->commit();
			} catch ( FinancialClaimConflictException $conflict ) {
				// uq_attempt_uid collision means a defect (fresh uid every
				// attempt) — fail closed, never reuse.
				$this->attemptRollback();
				throw new FinancialStorageException( 'financial attempt uid uniqueness violated', FinancialStorageException::OUTCOME_DEFINITE, 0, $conflict );
			} catch ( FinancialStorageException $storage ) {
				$this->attemptRollback();
				throw $storage;
			}
			return array( 'outcome' => 'claimed' );
		}

		$round = 0;
		while ( true ) {
			$round++;
			if ( $round > 3 ) {
				// Three re-reads on one claim means fault injection or
				// pathological contention: fail closed, never step through.
				throw new FinancialStorageException( 'financial idempotency claim interrupted repeatedly', FinancialStorageException::OUTCOME_DEFINITE );
			}

			$existing = $this->keyStateFor( $idempotencyKey );

			if ( $existing !== null && $existing['state'] === self::R_FREE ) {
				try {
					$this->db->begin();
					$affected = $this->db->exec(
						"UPDATE {$this->tables['idempotency']}"
						. " SET state = '" . self::R_RESERVED . "', attempt_uid = ?, sequence = NULL, updated_at = ?"
						. " WHERE idempotency_key = ? AND state = '" . self::R_FREE . "'",
						array( $attemptUid, $now, $idempotencyKey )
					);
					if ( $affected !== 1 ) {
						throw new FinancialClaimConflictException( 'financial idempotency reclaim lost the race', null );
					}
					$this->insertAttemptRow( $attemptUid, $operationId, $owner, $idempotencyKey, $attemptOrdinal, $contextMap, $now );
					$this->db->commit();
					return array( 'outcome' => 'claimed' );
				} catch ( FinancialClaimConflictException $conflict ) {
					$this->attemptRollback();
					continue; // re-read, then respond on the winner's state
				} catch ( FinancialStorageException $storage ) {
					$this->attemptRollback();
					throw $storage;
				}
			}

			if ( $existing !== null ) {
				return $this->respondToRegistryState( $existing );
			}

			// Absent key → fresh claim; a concurrent winner collides on the PK.
			try {
				$this->db->begin();
				$this->insertRegistryRow( $idempotencyKey, $attemptUid, $now );
				$this->insertAttemptRow( $attemptUid, $operationId, $owner, $idempotencyKey, $attemptOrdinal, $contextMap, $now );
				$this->db->commit();
				return array( 'outcome' => 'claimed' );
			} catch ( FinancialClaimConflictException $conflict ) {
				$this->attemptRollback();
				continue; // re-read, then respond on the winner's state
			} catch ( FinancialStorageException $storage ) {
				$this->attemptRollback();
				throw $storage;
			}
		}
	}

	/**
	 * Map an observed registry row to the engine's controlled
	 * no-execution response. Both possible outcomes REJECT execution —
	 * the handler is never invoked on a registry conflict.
	 *
	 * @param array<string,mixed>|null $state
	 * @return array{outcome:string, sequence?:int|null, registryState?:string}
	 */
	private function respondToRegistryState( $state ) {
		if ( $state === null ) {
			// The conflicting writer rolled back: durable state is claimable
			// again; report ready-to-claim.
			return array( 'outcome' => 'claimed' );
		}
		if ( $state['state'] === self::R_CONSUMED_COMMITTED ) {
			return array(
				'outcome'       => 'duplicate_committed',
				'sequence'      => $state['sequence'] !== null ? (int) $state['sequence'] : null,
				'registryState' => (string) $state['state'],
			);
		}
		return array(
			'outcome'       => 'reserved_unresolved',
			'sequence'      => null,
			'registryState' => (string) $state['state'],
		);
	}

	/**
	 * Durable reservation/consumption lookup for one key.
	 *
	 * @param string $idempotencyKey
	 * @return array<string,mixed>|null state / attempt_uid / sequence, or null.
	 */
	public function keyStateFor( $idempotencyKey ) {
		if ( $idempotencyKey === null ) {
			return null;
		}
		$rows = $this->db->query(
			"SELECT state, attempt_uid, sequence FROM {$this->tables['idempotency']}"
			. ' WHERE idempotency_key = ? LIMIT 1',
			array( $idempotencyKey )
		);
		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/** @return void */
	private function insertRegistryRow( $idempotencyKey, $attemptUid, $now ) {
		$this->db->exec(
			"INSERT INTO {$this->tables['idempotency']}"
			. " ( idempotency_key, state, attempt_uid, sequence, claimed_at, updated_at )"
			. " VALUES ( ?, '" . self::R_RESERVED . "', ?, NULL, ?, ? )",
			array( $idempotencyKey, $attemptUid, $now, $now )
		);
	}

	/**
	 * Insert the attempt-intent row. MUST run inside the claim/execution
	 * transaction (T1 atomicity: claim + intent commit together).
	 *
	 * @return void
	 */
	private function insertAttemptRow( $attemptUid, $operationId, $owner, $idempotencyKey, $attemptOrdinal, array $contextMap, $now ) {
		$contextJson = self::encodeJson( $contextMap );
		$historyJson = self::encodeJson( array( $this->historyEntry( '', self::A_PREPARED, 'durable_intent_committed' ) ) );

		if ( $idempotencyKey !== null ) {
			$this->db->exec(
				"INSERT INTO {$this->tables['attempts']}"
				. " ( attempt_uid, operation_id, owner, idempotency_key, attempt, state, context_json, outcome_json, history_json, created_at, updated_at, lease_until )"
				. " VALUES ( ?, ?, ?, ?, ?, '" . self::A_PREPARED . "', ?, NULL, ?, ?, ?, 0 )",
				array( $attemptUid, $operationId, $owner, $idempotencyKey, (int) $attemptOrdinal, $contextJson, $historyJson, $now, $now )
			);
			return;
		}

		$this->db->exec(
			"INSERT INTO {$this->tables['attempts']}"
			. " ( attempt_uid, operation_id, owner, idempotency_key, attempt, state, context_json, outcome_json, history_json, created_at, updated_at, lease_until )"
			. " VALUES ( ?, ?, ?, NULL, ?, '" . self::A_PREPARED . "', ?, NULL, ?, ?, ?, 0 )",
			array( $attemptUid, $operationId, $owner, (int) $attemptOrdinal, $contextJson, $historyJson, $now, $now )
		);
	}

	/* ==================================================================
	 * T2 — execution lease. The handler invocation may start only after
	 * this COMMIT lands.
	 * ================================================================== */

	/**
	 * Move the durable intent from `prepared` to `executing` and set the
	 * liveness lease.
	 *
	 * @param string $attemptUid
	 * @param int|null $now
	 * @return void
	 */
	public function beginExecution( $attemptUid, $now = null ) {
		$now = $now !== null ? (int) $now : (int) call_user_func( $this->clock );
		$this->db->begin();
		try {
			$row = $this->attemptRowForUpdate( $attemptUid );
			if ( $row === null || $row['state'] !== self::A_PREPARED ) {
				throw new FinancialStorageException( 'financial attempt lifecycle anomaly: prepared→executing precondition failed', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$history = self::decodeJsonList( $row['history_json'] );
			$history[] = $this->historyEntry( self::A_PREPARED, self::A_EXECUTING, 'execution_started' );
			$affected = $this->db->exec(
				"UPDATE {$this->tables['attempts']}"
				. " SET state = '" . self::A_EXECUTING . "', lease_until = ?, updated_at = ?, history_json = ?"
				. " WHERE attempt_uid = ? AND state = '" . self::A_PREPARED . "'",
				array( $now + self::LEASE_SECONDS, $now, self::encodeJson( $history ), $attemptUid )
			);
			if ( $affected !== 1 ) {
				throw new FinancialStorageException( 'financial attempt lifecycle anomaly: prepared→executing transition affected no durable row', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$this->db->commit();
		} catch ( FinancialStorageException $storage ) {
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}
	}

	/* ==================================================================
	 * T2b — outcome capture (after the handler returned, BEFORE T3).
	 * This is what makes SQL-only finalization reconstructible later.
	 * ================================================================== */

	/**
	 * Durably capture the handler's returned data map while the attempt
	 * is `executing`.
	 *
	 * @param string $attemptUid
	 * @param array<string,scalar|null> $dataMap
	 * @param int|null $now
	 * @return void
	 */
	public function captureOutcome( $attemptUid, array $dataMap, $now = null ) {
		$now = $now !== null ? (int) $now : (int) call_user_func( $this->clock );
		$this->db->begin();
		try {
			$row = $this->attemptRowForUpdate( $attemptUid );
			if ( $row === null || $row['state'] !== self::A_EXECUTING ) {
				throw new FinancialStorageException( 'financial attempt lifecycle anomaly: outcome capture requires executing state', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$affected = $this->db->exec(
				"UPDATE {$this->tables['attempts']}"
				. ' SET outcome_json = ?, updated_at = ?'
				. " WHERE attempt_uid = ? AND state = '" . self::A_EXECUTING . "'",
				array( self::encodeJson( $dataMap ), $now, $attemptUid )
			);
			if ( $affected !== 1 ) {
				throw new FinancialStorageException( 'financial attempt lifecycle anomaly: outcome capture affected no durable row', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$this->db->commit();
		} catch ( FinancialStorageException $storage ) {
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}
	}

	/* ==================================================================
	 * T3 — terminalization. Terminal record + registry final state +
	 * attempt final state commit ATOMICALLY. Approved triples:
	 *   committed   → consumed_committed (requires captured outcome)
	 *   failed      → free              (definitive failure)
	 *   resolved    → consumed_effect   (positively established effect)
	 * ================================================================== */

	/**
	 * Validate the approved final triple (final-corrections vocabulary).
	 *
	 *   keyed attempts: registry final state is MANDATORY and unique:
	 *     'committed' → consumed_committed
	 *     'failed'    → free
	 *     'resolved'  → consumed_effect
	 *   keyless attempts: registryState must be null (no registry row).
	 *
	 * @param string      $status
	 * @param string|null $registryState
	 * @param string      $attemptState
	 * @param bool        $keyed True when the attempt owns an idempotency key.
	 * @return bool
	 */
	private static function isApprovedTriple( $status, $registryState, $attemptState, $keyed ) {
		if ( $keyed ) {
			if ( $registryState === null ) {
				return false;
			}
		} elseif ( $registryState !== null ) {
			return false;
		}
		if ( $attemptState !== self::A_COMMITTED && $attemptState !== self::A_FAILED_DEFINITIVE && $attemptState !== self::A_RESOLVED ) {
			return false;
		}
		if ( $status === 'committed' ) {
			// Positive establishment: T2b outcome capture is verified by
			// finalizeAttempt separately (outcome_json presence).
			return $attemptState === self::A_COMMITTED
				&& ( ! $keyed || $registryState === self::R_CONSUMED_COMMITTED );
		}
		if ( $status === 'failed' ) {
			// Sufficiently established absence of effect + eligible retry.
			return $attemptState === self::A_FAILED_DEFINITIVE
				&& ( ! $keyed || $registryState === self::R_FREE );
		}
		if ( $status === 'resolved' ) {
			// Positively established external effect ONLY.
			return $attemptState === self::A_RESOLVED
				&& ( ! $keyed || $registryState === self::R_CONSUMED_EFFECT );
		}
		return false;
	}

	/**
	 * Terminalize one attempt: allocate the sequence under the counter
	 * row lock, insert the immutable terminal record, and set the
	 * registry + attempt final states in the SAME transaction.
	 *
	 * Canonical lock order: registry row → attempts row → counter row →
	 * record insert. A zero-row registry or attempt update rolls the
	 * whole transaction back (fail-closed anomaly).
	 *
	 * @param string $attemptUid
	 * @param array{status:string,errorCode:string,operationId:string,owner:string,idempotencyKey:string|null,attempt:int,registryState:string|null,attemptState:string} $spec
	 * @param int|null $recordedAt
	 * @return FinancialRecord
	 */
	public function finalizeAttempt( $attemptUid, array $spec, $recordedAt = null ) {
		$status       = (string) $spec['status'];
		$attemptState = (string) $spec['attemptState'];
		$registryState = array_key_exists( 'registryState', $spec ) ? $spec['registryState'] : null;
		$recordedAt   = $recordedAt !== null ? (int) $recordedAt : (int) call_user_func( $this->clock );

		$keyed = $spec['idempotencyKey'] !== null;
		if ( ! self::isApprovedTriple( $status, $registryState, $attemptState, $keyed ) ) {
			throw new FinancialStorageException( 'financial terminalization rejected: unapproved final triple', FinancialStorageException::OUTCOME_DEFINITE );
		}
		self::assertAttemptUid( $attemptUid );

		$this->db->begin();
		try {
			// 2. Lock the registry row (keyed attempts only — canonical order).
			$registryRow = null;
			if ( $spec['idempotencyKey'] !== null ) {
				$registryRow = $this->registryRowForUpdate( $spec['idempotencyKey'] );
				if ( $registryRow === null || $registryRow['attempt_uid'] !== $attemptUid || $registryRow['state'] !== self::R_RESERVED ) {
					throw new FinancialStorageException( 'financial terminalization anomaly: registry claim is not owned by this attempt', FinancialStorageException::OUTCOME_DEFINITE );
				}
			}

			// 3. Lock the attempt row.
			$attemptRow = $this->attemptRowForUpdate( $attemptUid );
			if ( $attemptRow === null || $attemptRow['state'] !== self::A_EXECUTING ) {
				throw new FinancialStorageException( 'financial terminalization anomaly: attempt is not in executing state', FinancialStorageException::OUTCOME_DEFINITE );
			}
			if ( $status === 'committed' && $attemptRow['outcome_json'] === null ) {
				throw new FinancialStorageException( 'financial terminalization anomaly: committed outcome requires a captured outcome', FinancialStorageException::OUTCOME_DEFINITE );
			}

			// 4+5. Lock the counter row and allocate the sequence.
			$allocated = $this->allocateSequenceUnderLock();

			// 6. Insert the immutable terminal record.
			$this->insertTransactionRecord(
				(int) $allocated,
				$spec['operationId'],
				$spec['owner'],
				$spec['idempotencyKey'],
				$status,
				(string) $spec['errorCode'],
				(int) $spec['attempt'],
				$attemptUid,
				$recordedAt
			);

			// 7. Registry final state (guarded by ownership AND the
			// reserved pre-state — defense-in-depth alongside the locked
			// pre-check above; a zero-row update fails the transaction).
			if ( $spec['idempotencyKey'] !== null ) {
				$affected = $this->db->exec(
					"UPDATE {$this->tables['idempotency']}"
					. ' SET state = ?, sequence = ?, updated_at = ?'
					. " WHERE idempotency_key = ? AND attempt_uid = ? AND state = '" . self::R_RESERVED . "'",
					array( $registryState, $allocated, $recordedAt, $spec['idempotencyKey'], $attemptUid )
				);
				if ( $affected !== 1 ) {
					throw new FinancialStorageException( 'financial terminalization anomaly: registry final-state update affected no owned row', FinancialStorageException::OUTCOME_DEFINITE );
				}
			}

			// 8. Attempt final state (append-only history entry in the same tx).
			$history = self::decodeJsonList( $attemptRow['history_json'] );
			$history[] = $this->historyEntry( self::A_EXECUTING, $attemptState, $status );
			$affected = $this->db->exec(
				"UPDATE {$this->tables['attempts']}"
				. ' SET state = ?, updated_at = ?, history_json = ?'
				. " WHERE attempt_uid = ? AND state = '" . self::A_EXECUTING . "'",
				array( $attemptState, $recordedAt, self::encodeJson( $history ), $attemptUid )
			);
			if ( $affected !== 1 ) {
				throw new FinancialStorageException( 'financial terminalization anomaly: attempt final-state update affected no executing row', FinancialStorageException::OUTCOME_DEFINITE );
			}

			// 9. Commit.
			$this->db->commit();

			return new FinancialRecord(
				(int) $allocated,
				$spec['operationId'],
				$spec['owner'],
				$spec['idempotencyKey'],
				$status,
				(string) $spec['errorCode'],
				(int) $spec['attempt'],
				$recordedAt,
				$attemptUid
			);
		} catch ( FinancialStorageException $storage ) {
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}
	}

	/* ==================================================================
	 * Direct refusal records (gate refusals + replay refusals).
	 * No registry involvement, no attempt row — the attempt never
	 * started; identity is preserved via the record's attempt_uid.
	 * ================================================================== */

	/**
	 * Record one refusal-gate/replay outcome: allocate the sequence in a
	 * locked counter transaction and insert the record.
	 *
	 * @param string $attemptUid 32-hex.
	 * @param string $operationId
	 * @param string $owner
	 * @param string|null $idempotencyKey
	 * @param string $status
	 * @param string $errorCode
	 * @param int $attempt
	 * @param int|null $recordedAt
	 * @return FinancialRecord
	 */
	public function recordRefusalOutcome( $attemptUid, $operationId, $owner, $idempotencyKey, $status, $errorCode, $attempt, $recordedAt = null ) {
		$recordedAt = $recordedAt !== null ? (int) $recordedAt : (int) call_user_func( $this->clock );
		self::assertAttemptUid( $attemptUid );

		$this->db->begin();
		try {
			$allocated = $this->allocateSequenceUnderLock();
			$this->insertTransactionRecord( $allocated, $operationId, $owner, $idempotencyKey, $status, $errorCode, (int) $attempt, $attemptUid, $recordedAt );
			$this->db->commit();
			return new FinancialRecord( $allocated, $operationId, $owner, $idempotencyKey, $status, $errorCode, (int) $attempt, $recordedAt, $attemptUid );
		} catch ( FinancialStorageException $storage ) {
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}
	}

	/* ==================================================================
	 * Unresolved marking (external uncertainty; engine-side call).
	 * ================================================================== */

	/**
	 * Park an attempt in an explicit unresolved state. The registry
	 * reservation is NEVER touched here (invariant #5). Approved targets:
	 *   outcome_unknown     — external uncertainty (cannot prove either way)
	 *   recovery_required   — engine-surfaced condition needing controlled
	 *                         auditable resolution
	 * Never auto-invoked after a successful handler — uncertainty only.
	 *
	 * @param string   $attemptUid
	 * @param string   $note Value-free code (scrub-safe).
	 * @param int|null $now
	 * @param string   $target A_OUTCOME_UNKNOWN (default) | A_RECOVERY_REQUIRED.
	 * @return void
	 */
	public function markAttemptUnresolved( $attemptUid, $note, $now = null, $target = self::A_OUTCOME_UNKNOWN ) {
		if ( $target !== self::A_OUTCOME_UNKNOWN && $target !== self::A_RECOVERY_REQUIRED ) {
			throw new FinancialStorageException( 'financial attempt lifecycle anomaly: invalid unresolved target state', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$now = $now !== null ? (int) $now : (int) call_user_func( $this->clock );
		$this->db->begin();
		try {
			$row = $this->attemptRowForUpdate( $attemptUid );
			if ( $row === null || $row['state'] !== self::A_EXECUTING ) {
				throw new FinancialStorageException( 'financial attempt lifecycle anomaly: unresolved marking requires executing state', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$history = self::decodeJsonList( $row['history_json'] );
			$history[] = $this->historyEntry( self::A_EXECUTING, (string) $target, (string) $note );
			$affected = $this->db->exec(
				"UPDATE {$this->tables['attempts']}"
				. ' SET state = ?, updated_at = ?, history_json = ?'
				. " WHERE attempt_uid = ? AND state = '" . self::A_EXECUTING . "'",
				array( (string) $target, $now, self::encodeJson( $history ), $attemptUid )
			);
			if ( $affected !== 1 ) {
				throw new FinancialStorageException( 'financial attempt lifecycle anomaly: unresolved marking affected no durable row', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$this->db->commit();
		} catch ( FinancialStorageException $storage ) {
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}
	}

	/* ==================================================================
	 * Ambiguous-commit reconciliation (fresh connection, uid-correlated).
	 * ================================================================== */

	/**
	 * Resolve an unobserved COMMIT outcome for one attempt.
	 *
	 * Protocol (direct connection; pool/proxy topologies are NOT
	 * guaranteed — see the completion report):
	 *   1. FRESH connection (never trust the failed session's view).
	 *   2. Observation 1: terminal record lookup by attempt_uid.
	 *   3. Settle interval.
	 *   4. Serializing locks in canonical order (registry → attempts),
	 *      observation 2 under lock; a competing reconciler blocks and
	 *      then re-reads (never a second record/sequence).
	 *   5. Record found → settle attempt/registry finals from it
	 *      (idempotent: the commit IS the truth).
	 *   6. Record absent after both observations ⇒ the server never
	 *      processed the COMMIT of the dead session ⇒ proven rollback
	 *      (directly connected sessions) — the caller may SQL-retry T3.
	 *      Honest limitation: with a pool/proxy/replica from behind which
	 *      the original write may still be in flight, this criteria is
	 *      NOT reliable → 'unresolved' is returned instead (never guessed).
	 *
	 * @param string $attemptUid
	 * @param int|null $now
	 * @return array{outcome:'committed'|'rollback_proven'|'unresolved', record:FinancialRecord|null}
	 */
	public function reconcileAmbiguousCommit( $attemptUid, $now = null ) {
		$now = $now !== null ? (int) $now : (int) call_user_func( $this->clock );
		self::assertAttemptUid( $attemptUid );

		// 1. Fresh connection (best-effort; the real adapter reconnects).
		$this->db->reconnect();

		// Where the attempt row is unresolved we need its key for the
		// registry lock; a plain (unlocked) read is enough to LEARN the key.
		$attemptRow = $this->attemptRowFor( $attemptUid );
		$attemptKey = $attemptRow !== null ? ( $attemptRow['idempotency_key'] !== null ? (string) $attemptRow['idempotency_key'] : null ) : null;

		// 2. Observation 1 (no locks; committed data).
		$recordRow = $this->recordRowForUid( $attemptUid );
		if ( $recordRow !== null ) {
			return $this->settleFromExistingRecord( $attemptKey, $attemptRow, $recordRow, $now );
		}

		if ( $this->settleSeconds > 0 ) {
			sleep( $this->settleSeconds );
		}

		// 4. Serializing locks (canonical order) + observation 2 under lock.
		$this->db->begin();
		try {
			$registryRow = null;
			if ( $attemptKey !== null ) {
				$registryRow = $this->registryRowForUpdate( $attemptKey );
			}
			$attemptRow = $this->attemptRowForUpdate( $attemptUid );
			$recordRow  = $this->recordRowForUid( $attemptUid );

			if ( $recordRow !== null ) {
				$this->db->commit(); // release locks before final settlement
				return $this->settleFromExistingRecord( $attemptKey, $attemptRow, $recordRow, $now );
			}

			if ( $attemptRow === null || ( $attemptRow['state'] !== self::A_EXECUTING && $attemptRow['state'] !== self::A_OUTCOME_UNKNOWN ) ) {
				// Attempt gone/at an unexpected node: never guess.
				$this->attemptRollback();
				throw new FinancialStorageException( 'financial reconciliation anomaly: unexpected attempt state', FinancialStorageException::OUTCOME_DEFINITE );
			}

			if ( $registryRow === null && $attemptKey !== null ) {
				// Reservation vanished without a terminal record: anomaly.
				$this->attemptRollback();
				throw new FinancialStorageException( 'financial reconciliation anomaly: reservation missing without terminal record', FinancialStorageException::OUTCOME_DEFINITE );
			}
			if ( $registryRow !== null && $registryRow['attempt_uid'] !== $attemptUid ) {
				// Another attempt owns the key: never touch its claim.
				$this->attemptRollback();
				throw new FinancialStorageException( 'financial reconciliation anomaly: reservation not owned by this attempt', FinancialStorageException::OUTCOME_DEFINITE );
			}

			// 6. Twin observation says ABSENT ⇒ server never processed the
			// dead session's COMMIT ⇒ proven rollback (direct connection).
			$this->db->commit();
			return array( 'outcome' => 'rollback_proven', 'record' => null );

		} catch ( FinancialStorageException $storage ) {
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}
	}

	/**
	 * Settle attempt + registry finals from an EXISTING terminal record
	 * (idempotent: the record is already the truth; no second insert).
	 *
	 * @return array{outcome:'committed', record:FinancialRecord}
	 */
	private function settleFromExistingRecord( $attemptKey, array $attemptRow, array $recordRow, $now ) {
		$record = $this->recordToVo( $recordRow );
		$desiredAttemptState = $recordRow['status'] === 'committed'
			? self::A_COMMITTED
			: ( $recordRow['status'] === 'failed' ? self::A_FAILED_DEFINITIVE : self::A_RESOLVED );

		$this->db->begin();
		try {
			if ( $attemptRow['state'] !== $desiredAttemptState ) {
				// Only unresolved (executing/outcome_unknown) states move; a
				// terminal state must already match the record (invariant).
				if ( $attemptRow['state'] !== self::A_EXECUTING && $attemptRow['state'] !== self::A_OUTCOME_UNKNOWN ) {
					throw new FinancialStorageException( 'financial reconciliation anomaly: attempt state disagrees with terminal record', FinancialStorageException::OUTCOME_DEFINITE );
				}
				$affected = $this->db->exec(
					"UPDATE {$this->tables['attempts']} SET state = ?, updated_at = ?"
					. ' WHERE attempt_uid = ?',
					array( $desiredAttemptState, $now, $recordRow['attempt_uid'] )
				);
				// rows==0 only if a concurrent reconciler won — harmless.
			}

			if ( $attemptKey !== null ) {
				$desiredRegistry = $recordRow['status'] === 'committed'
					? self::R_CONSUMED_COMMITTED
					: ( $recordRow['status'] === 'failed' ? self::R_FREE : self::R_CONSUMED_EFFECT );
				// Ownership-guarded: only the row still pointing at THIS
				// attempt may be settled by it.
				$affected = $this->db->exec(
					"UPDATE {$this->tables['idempotency']} SET state = ?, updated_at = ?"
					. ' WHERE idempotency_key = ? AND attempt_uid = ?',
					array( $desiredRegistry, $now, $attemptKey, $recordRow['attempt_uid'] )
				);
			}
			$this->db->commit();
		} catch ( FinancialStorageException $storage ) {
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}

		return array( 'outcome' => 'committed', 'record' => $record );
	}

	/* ==================================================================
	 * Safe stale-attempt recovery (boot-time; SQL-only; never re-runs a
	 * handler):
	 *   prepared + stale          ⇒ handler provably never invoked
	 *                               (T2 strictly precedes the handler) →
	 *                               approved triple: record 'failed'
	 *                               ('recovered_no_effect'),
	 *                               attempt 'failed_definitive',
	 *                               registry 'free' — absence of effect
	 *                               established, key reclaimable.
	 *   executing + outcome_json  ⇒ handler succeeded and outcome is
	 *                               durably captured → finalize committed.
	 *   executing (lease expired) ⇒ cannot prove the effect →
	 *                               outcome_unknown, reservation kept,
	 *                               surfaced for controlled resolution.
	 *   outcome_unknown/
	 *   recovery_required         ⇒ explicit resolution only (listed).
	 * ================================================================== */

	/**
	 * Discover and safely resolve stale/unfinished attempts.
	 *
	 * @param int|null $now
	 * @return array<int,array<string,mixed>> Managed actions for operations logging.
	 */
	public function recoverStaleAttempts( $now = null ) {
		$now = $now !== null ? (int) $now : (int) call_user_func( $this->clock );

		$candidates = $this->db->query(
			'SELECT attempt_uid, state, created_at, lease_until, outcome_json, idempotency_key'
			. " FROM {$this->tables['attempts']}"
			. " WHERE ( state = '" . self::A_PREPARED . "' AND created_at < ? )"
			. " OR ( state IN ( '" . self::A_EXECUTING . "', '" . self::A_OUTCOME_UNKNOWN . "', '" . self::A_RECOVERY_REQUIRED . "' )"
			. ' AND lease_until <> 0 AND lease_until <= ? )'
			. ' ORDER BY id',
			array( $now - $this->preparedStale, $now )
		);

		$managed = array();
		foreach ( $candidates as $row ) {
			$uid = (string) $row['attempt_uid'];
			$state = (string) $row['state'];

			if ( $state === self::A_OUTCOME_UNKNOWN || $state === self::A_RECOVERY_REQUIRED ) {
				// Never auto-resolved; listed for controlled recovery.
				$managed[] = array( 'attempt_uid' => $uid, 'action' => 'listed_unresolvable', 'state' => $state );
				continue;
			}

			if ( $state === self::A_PREPARED ) {
				$this->closeAbandonedPreparedAttempt( $uid, $row['idempotency_key'] !== null ? (string) $row['idempotency_key'] : null, $now );
				$managed[] = array( 'attempt_uid' => $uid, 'action' => 'closed_no_effect', 'state' => self::A_FAILED_DEFINITIVE );
				continue;
			}

			if ( $state === self::A_EXECUTING && $row['outcome_json'] !== null ) {
				$spec = self::specFromAttemptRow( $row );
				$attemptKey = $row['idempotency_key'] !== null ? (string) $row['idempotency_key'] : null;
				$attempted = false;
				try {
					$this->finalizeAttempt( $uid, $spec, $now );
					$attempted = true;
				} catch ( FinancialClaimConflictException $duplication ) {
					// A concurrent finalizer already landed the record; settle
					// from the existing truth instead.
					$existing = $this->recordRowForUid( $uid );
					if ( $existing !== null ) {
						$attemptRow = $this->attemptRowFor( $uid );
						if ( $attemptRow !== null ) {
							$this->settleFromExistingRecord( $attemptKey, $attemptRow, $existing, $now );
							$attempted = true;
						}
					}
				}
				if ( $attempted ) {
					$managed[] = array( 'attempt_uid' => $uid, 'action' => 'finalized_committed', 'state' => self::A_COMMITTED );
				} else {
					$managed[] = array( 'attempt_uid' => $uid, 'action' => 'listed_unresolvable', 'state' => self::A_RECOVERY_REQUIRED );
				}
				continue;
			}

			// executing + no outcome + expired lease: cannot prove the effect.
			$this->markAttemptUnresolved( $uid, 'stale_executable_uncertain', $now );
			$managed[] = array( 'attempt_uid' => $uid, 'action' => 'marked_outcome_unknown', 'state' => self::A_OUTCOME_UNKNOWN );
		}

		return $managed;
	}

	/**
	 * Close a `prepared` attempt whose handler provably never started
	 * (T2 runs strictly before the handler, so `prepared` ⇒ no external
	 * call was possible). One atomic transaction, canonical lock order:
	 *
	 *   1. lock registry row (ownership: reserved + this uid)
	 *   2. lock attempt row (precondition: still `prepared` AND stale)
	 *   3. allocate sequence under the counter lock
	 *   4. insert terminal record 'failed' ('recovered_no_effect')
	 *   5. registry → free (atomic, ownership-guarded)
	 *   6. attempt → failed_definitive (guarded prepared → final)
	 *   7. COMMIT
	 *
	 * Approved triple: failed ↔ failed_definitive ↔ free.
	 *
	 * @param string $attemptUid
	 * @param string|null $idempotencyKey
	 * @param int|null $now
	 * @return void
	 */
	public function closeAbandonedPreparedAttempt( $attemptUid, $idempotencyKey, $now = null ) {
		$now = $now !== null ? (int) $now : (int) call_user_func( $this->clock );
		self::assertAttemptUid( $attemptUid );

		$this->db->begin();
		try {
			// 1. Registry row (keyed attempts only — canonical order).
			if ( $idempotencyKey !== null ) {
				$registryRow = $this->registryRowForUpdate( $idempotencyKey );
				if ( $registryRow === null || $registryRow['attempt_uid'] !== $attemptUid || $registryRow['state'] !== self::R_RESERVED ) {
					throw new FinancialStorageException( 'financial recovery anomaly: abandoned-prepared registry claim is not owned', FinancialStorageException::OUTCOME_DEFINITE );
				}
			}

			// 2. Attempt row: must still be `prepared` and provably stale.
			$attemptRow = $this->attemptRowForUpdate( $attemptUid );
			if ( $attemptRow === null || $attemptRow['state'] !== self::A_PREPARED ) {
				throw new FinancialStorageException( 'financial recovery anomaly: prepared attempt no longer in prepared state', FinancialStorageException::OUTCOME_DEFINITE );
			}
			$createdAt = (int) $attemptRow['created_at'];
			if ( $createdAt > $now - $this->preparedStale ) {
				// Lost a race with the original claimant (it reached T2);
				// leave the row untouched — never close a live attempt.
				throw new FinancialStorageException( 'financial recovery anomaly: prepared attempt is no longer stale', FinancialStorageException::OUTCOME_DEFINITE );
			}

			// 3+4. Allocate + terminal record (absence of effect established).
			$allocated = $this->allocateSequenceUnderLock();
			$this->insertTransactionRecord(
				(int) $allocated,
				(string) $attemptRow['operation_id'],
				(string) $attemptRow['owner'],
				$idempotencyKey,
				'failed',
				'recovered_no_effect',
				(int) $attemptRow['attempt'],
				$attemptUid,
				$now
			);

			// 5. Registry → free (guarded by ownership AND reserved state).
			if ( $idempotencyKey !== null ) {
				$affected = $this->db->exec(
					"UPDATE {$this->tables['idempotency']}"
					. " SET state = '" . self::R_FREE . "', sequence = NULL, updated_at = ?"
					. " WHERE idempotency_key = ? AND attempt_uid = ? AND state = '" . self::R_RESERVED . "'",
					array( $now, $idempotencyKey, $attemptUid )
				);
				if ( $affected !== 1 ) {
					throw new FinancialStorageException( 'financial recovery anomaly: registry release affected no owned reserved row', FinancialStorageException::OUTCOME_DEFINITE );
				}
			}

			// 6. Attempt → failed_definitive (guarded prepared → final).
			$history = self::decodeJsonList( $attemptRow['history_json'] );
			$history[] = $this->historyEntry( self::A_PREPARED, self::A_FAILED_DEFINITIVE, 'recovered_no_effect' );
			$affected = $this->db->exec(
				"UPDATE {$this->tables['attempts']}"
				. ' SET state = ?, updated_at = ?, history_json = ?'
				. " WHERE attempt_uid = ? AND state = '" . self::A_PREPARED . "'",
				array( self::A_FAILED_DEFINITIVE, $now, self::encodeJson( $history ), $attemptUid )
			);
			if ( $affected !== 1 ) {
				throw new FinancialStorageException( 'financial recovery anomaly: abandoned-prepared close affected no prepared row', FinancialStorageException::OUTCOME_DEFINITE );
			}

			$this->db->commit();
		} catch ( FinancialStorageException $storage ) {
			$this->attemptRollback();
			throw $storage;
		} catch ( \Throwable $failure ) {
			$this->attemptRollback();
			throw $failure;
		}
	}

	/* ==================================================================
	 * FinancialLedgerInterface (read surface).
	 * ================================================================== */

	/** {@inheritDoc} Durable mode: single-append route hits the T-contracts; direct append is refused. */
	public function append( FinancialRecord $record ) {
		throw new FinancialStorageException( 'durable financial ledger does not accept direct appends: records are written through the lifecycle contracts', FinancialStorageException::OUTCOME_DEFINITE );
	}

	/**
	 * SELECT sequence, operation_id, owner, idempotency_key, status,
	 * error_code, attempt, attempt_uid, recorded_at — ascending by
	 * sequence.
	 *
	 * @return FinancialRecord[]
	 */
	public function all() {
		$rows = $this->db->query(
			'SELECT sequence, operation_id, owner, idempotency_key, status, error_code, attempt, attempt_uid, recorded_at'
			. " FROM {$this->tables['records']} ORDER BY sequence"
		);
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = $this->recordToVo( $row );
		}
		return $out;
	}

	/**
	 * @param string $operationId
	 * @return FinancialRecord[]
	 */
	public function recordsFor( $operationId ) {
		$rows = $this->db->query(
			'SELECT sequence, operation_id, owner, idempotency_key, status, error_code, attempt, attempt_uid, recorded_at'
			. " FROM {$this->tables['records']} WHERE operation_id = ? ORDER BY sequence",
			array( (string) $operationId )
		);
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = $this->recordToVo( $row );
		}
		return $out;
	}

	/**
	 * @param string $idempotencyKey
	 * @return FinancialRecord[]
	 */
	public function recordsForKey( $idempotencyKey ) {
		if ( $idempotencyKey === null ) {
			return array();
		}
		$rows = $this->db->query(
			'SELECT sequence, operation_id, owner, idempotency_key, status, error_code, attempt, attempt_uid, recorded_at'
			. " FROM {$this->tables['records']} WHERE idempotency_key = ? ORDER BY sequence",
			array( (string) $idempotencyKey )
		);
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = $this->recordToVo( $row );
		}
		return $out;
	}

	/** @return int */
	public function count() {
		$rows = $this->db->query( "SELECT COUNT(*) AS row_count FROM {$this->tables['records']}" );
		return $rows !== array() ? (int) $rows[0]['row_count'] : 0;
	}

	/**
	 * @param string $operationId
	 * @return int
	 */
	public function countFor( $operationId ) {
		$rows = $this->db->query(
			"SELECT COUNT(*) AS row_count FROM {$this->tables['records']} WHERE operation_id = ?",
			array( (string) $operationId )
		);
		return $rows !== array() ? (int) $rows[0]['row_count'] : 0;
	}

	/** @return int Highest allocated sequence (0 = empty). */
	public function lastSequence() {
		$rows = $this->db->query( "SELECT MAX(sequence) AS last_sequence FROM {$this->tables['records']}" );
		$rows = $rows !== array() ? $rows : array();
		if ( $rows === array() || $rows[0]['last_sequence'] === null ) {
			return 0;
		}
		return (int) $rows[0]['last_sequence'];
	}

	/**
	 * @param int $sequence
	 * @return FinancialRecord|null
	 */
	public function at( $sequence ) {
		$rows = $this->db->query(
			'SELECT sequence, operation_id, owner, idempotency_key, status, error_code, attempt, attempt_uid, recorded_at'
			. " FROM {$this->tables['records']} WHERE sequence = ? LIMIT 1",
			array( (int) $sequence )
		);
		return count( $rows ) === 1 ? $this->recordToVo( $rows[0] ) : null;
	}

	/* ==================================================================
	 * Internal primitives (each row-locked read/write).
	 * ================================================================== */

	/**
	 * Lock and read the counter row, increment it, and read back the
	 * allocated value. MUST run inside an open transaction (the lock is
	 * held to the caller's COMMIT). First allocation = 1; rollback
	 * consumes nothing (single-tx atomicity).
	 *
	 * @return int
	 */
	private function allocateSequenceUnderLock() {
		$counter = $this->db->query(
			'SELECT last_sequence FROM ' . $this->tables['sequence']
			. " WHERE scope_key = '" . self::SCOPE_FINANCIAL_RECORDS . "' FOR UPDATE"
		);
		if ( count( $counter ) !== 1 ) {
			throw new FinancialStorageException( 'financial allocation anomaly: counter row missing', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$affected = $this->db->exec(
			'UPDATE ' . $this->tables['sequence']
			. " SET last_sequence = last_sequence + 1 WHERE scope_key = '" . self::SCOPE_FINANCIAL_RECORDS . "'"
		);
		if ( $affected !== 1 ) {
			throw new FinancialStorageException( 'financial allocation anomaly: counter increment affected no row', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$allocated = $this->db->query(
			'SELECT last_sequence FROM ' . $this->tables['sequence']
			. " WHERE scope_key = '" . self::SCOPE_FINANCIAL_RECORDS . "'"
		);
		if ( count( $allocated ) !== 1 || ! is_numeric( $allocated[0]['last_sequence'] ) ) {
			throw new FinancialStorageException( 'financial allocation anomaly: counter value unreadable', FinancialStorageException::OUTCOME_DEFINITE );
		}
		return (int) $allocated[0]['last_sequence'];
	}

	/**
	 * Insert one terminal record. conflictons (uq_sequence /
	 * uq_attempt_uid / uq_committed_key) surface as definite conflicts —
	 * that is the structural duplicate-terminalization barrier.
	 *
	 * @return void
	 */
	private function insertTransactionRecord( $sequence, $operationId, $owner, $idempotencyKey, $status, $errorCode, $attempt, $attemptUid, $recordedAt ) {
		if ( $idempotencyKey !== null ) {
			$this->db->exec(
				'INSERT INTO ' . $this->tables['records']
				. ' ( sequence, operation_id, owner, idempotency_key, status, error_code, attempt, attempt_uid, recorded_at )'
				. ' VALUES ( ?, ?, ?, ?, ?, ?, ?, ?, ? )',
				array( $sequence, $operationId, $owner, $idempotencyKey, $status, $errorCode, (int) $attempt, $attemptUid, $recordedAt )
			);
			return;
		}
		$this->db->exec(
			'INSERT INTO ' . $this->tables['records']
			. ' ( sequence, operation_id, owner, idempotency_key, status, error_code, attempt, attempt_uid, recorded_at )'
			. ' VALUES ( ?, ?, ?, NULL, ?, ?, ?, ?, ? )',
			array( $sequence, $operationId, $owner, $status, $errorCode, (int) $attempt, $attemptUid, $recordedAt )
		);
	}

	/**
	 * @return array<string,mixed>|null Locked registry row (or null when not found).
	 */
	private function registryRowForUpdate( $idempotencyKey ) {
		$rows = $this->db->query(
			'SELECT state, attempt_uid, sequence FROM ' . $this->tables['idempotency']
			. ' WHERE idempotency_key = ? LIMIT 1 FOR UPDATE',
			array( $idempotencyKey )
		);
		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * @return array<string,mixed>|null Locked attempt row (or null when not found).
	 */
	private function attemptRowForUpdate( $attemptUid ) {
		$rows = $this->db->query(
			'SELECT attempt_uid, operation_id, owner, idempotency_key, attempt, state, context_json, outcome_json, history_json, created_at, updated_at, lease_until'
			. ' FROM ' . $this->tables['attempts']
			. ' WHERE attempt_uid = ? LIMIT 1 FOR UPDATE',
			array( $attemptUid )
		);
		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * @return array<string,mixed>|null Unlocked terminal-record row by uid.
	 */
	public function recordRowForUid( $attemptUid ) {
		$rows = $this->db->query(
			'SELECT sequence, operation_id, owner, idempotency_key, status, error_code, attempt, attempt_uid, recorded_at'
			. ' FROM ' . $this->tables['records']
			. ' WHERE attempt_uid = ? LIMIT 1',
			array( $attemptUid )
		);
		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * @return array<string,mixed>|null Attempt row (unlocked read for listing).
	 */
	public function attemptRowFor( $attemptUid ) {
		$rows = $this->db->query(
			'SELECT attempt_uid, operation_id, owner, idempotency_key, attempt, state, context_json, outcome_json, history_json, created_at, updated_at, lease_until'
			. ' FROM ' . $this->tables['attempts']
			. ' WHERE attempt_uid = ? LIMIT 1',
			array( $attemptUid )
		);
		return count( $rows ) === 1 ? $rows[0] : null;
	}

	/**
	 * Attempt listing for recovery/operations surfaces.
	 *
	 * @param string|null $stateFilter
	 * @return array<int,array<string,mixed>>
	 */
	public function attemptsForState( $stateFilter = null ) {
		if ( $stateFilter === null ) {
			return $this->db->query( 'SELECT attempt_uid, operation_id, owner, idempotency_key, attempt, state, context_json, outcome_json, history_json, created_at, updated_at, lease_until FROM ' . $this->tables['attempts'] . ' ORDER BY id' );
		}
		return $this->db->query(
			'SELECT attempt_uid, operation_id, owner, idempotency_key, attempt, state, context_json, outcome_json, history_json, created_at, updated_at, lease_until'
			. ' FROM ' . $this->tables['attempts']
			. ' WHERE state = ? ORDER BY id',
			array( (string) $stateFilter )
		);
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
	 * Row → immutable VO.
	 *
	 * @param array<string,mixed> $row
	 * @return FinancialRecord
	 */
	private function recordToVo( array $row ) {
		return new FinancialRecord(
			(int) $row['sequence'],
			(string) $row['operation_id'],
			(string) $row['owner'],
			$row['idempotency_key'] !== null ? (string) $row['idempotency_key'] : null,
			(string) $row['status'],
			(string) $row['error_code'],
			(int) $row['attempt'],
			(int) $row['recorded_at'],
			(string) $row['attempt_uid']
		);
	}

	/**
	 * Attempt row → terminalization spec (recovery reuse).
	 *
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function specFromAttemptRow( array $row ) {
		return array(
			'status'         => 'committed',
			'errorCode'      => '',
			'operationId'    => (string) $row['operation_id'],
			'owner'          => (string) $row['owner'],
			'idempotencyKey' => $row['idempotency_key'] !== null ? (string) $row['idempotency_key'] : null,
			'attempt'        => (int) $row['attempt'],
			'registryState'  => $row['idempotency_key'] !== null ? self::R_CONSUMED_COMMITTED : null,
			'attemptState'   => self::A_COMMITTED,
		);
	}

	/** @return array<string,mixed> */
	private function historyEntry( $from, $to, $note ) {
		return array(
			'at'   => (int) call_user_func( $this->clock ),
			'from' => (string) $from,
			'to'   => (string) $to,
			'note' => (string) $note,
		);
	}

	/** @param string $attemptUid */
	private static function assertAttemptUid( $attemptUid ) {
		if ( ! is_string( $attemptUid ) || preg_match( '/^[a-f0-9]{32}$/', $attemptUid ) !== 1 ) {
			throw new \InvalidArgumentException( 'attempt uid must be 32 lowercase hex chars' );
		}
	}

	/**
	 * JSON encode (fail-closed on malformed input).
	 *
	 * @param mixed $value
	 * @return string
	 */
	private static function encodeJson( $value ) {
		$encoded = json_encode( $value );
		if ( $encoded === false || $encoded === null ) {
			throw new FinancialStorageException( 'financial durable storage rejected non-encodable record data', FinancialStorageException::OUTCOME_DEFINITE );
		}
		return $encoded;
	}

	/**
	 * JSON list decode (fail-closed on corrupt audit history).
	 *
	 * @param string|null $raw
	 * @return array<int,array<string,mixed>>
	 */
	private static function decodeJsonList( $raw ) {
		if ( $raw === null || $raw === '' ) {
			return array();
		}
		$decoded = json_decode( (string) $raw, true );
		if ( ! is_array( $decoded ) ) {
			throw new FinancialStorageException( 'financial attempt audit history is corrupted (not a JSON list)', FinancialStorageException::OUTCOME_DEFINITE );
		}
		return $decoded;
	}
}
