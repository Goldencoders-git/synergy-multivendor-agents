<?php
/**
 * P7.2 test support — contract-faithful in-memory SQL simulator.
 *
 * VERBATIM extract of the P7.1-B journal suite's `JrnFakeDb`
 * (tests/unit/run-core-financial-journal.php lines 178-1395, class body
 * self-reference-free — re-derivation evidence: grep 'JrnFakeDb' shows
 * the declaration only inside this slice). The P7.1 runner file itself
 * is NEVER modified. Kept under the SAME class name so the copied
 * engine wiring snippets stay character-identical; the two runners
 * never execute in the same process.
 *
 * Includes the WordPress options-API surface the schema installer and
 * recovery pass consume (same function names/semantics as the journal
 * suite).
 *
 * THE SIMULATOR IS NOT MYSQL (same caveat as the P7.1-B suite).
 */

/* Imports the verbatim slice relied on inside the P7.1-B runner file. */
use SMA\Core\Financial\Durable\FinancialClaimConflictException;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialStorageException;

/* WordPress options API surface (schema marker, recovery cursor/lease bookkeeping). */
$GLOBALS['jrn_wp_options'] = [];
if ( ! function_exists( 'SMA\Tests\Unit\jrn_get_option' ) ) {
	function jrn_get_option( $name, $default = false ) {
		return isset( $GLOBALS['jrn_wp_options'][ $name ] ) ? $GLOBALS['jrn_wp_options'][ $name ] : $default;
	}
	function jrn_update_option( $name, $value ) {
		$GLOBALS['jrn_wp_options'][ $name ] = $value;
		return true;
	}
	function jrn_add_option( $name, $value ) {
		if ( isset( $GLOBALS['jrn_wp_options'][ $name ] ) ) {
			return false;
		}
		$GLOBALS['jrn_wp_options'][ $name ] = $value;
		return true;
	}
	function jrn_reset_options() {
		$GLOBALS['jrn_wp_options'] = [];
	}
}
class JrnFakeDb implements FinancialDbInterface {

    const PREFIX = 'wp_';

    /* ---- durable tables (P7.1-A) ---- */

    /** @var array<string,array<string,mixed>> idempotency_key => row */
    private $idempotency = [];

    /** @var array<string,array<string,mixed>> attempt_uid => row */
    private $attempts = [];

    /** @var array<int,array<string,mixed>> sequence => row */
    private $records = [];

    /* ---- Journal tables (P7.1-B) ---- */

    /** @var array<string,array<string,mixed>> entry_uid => row */
    private $entries = [];

    /** @var array<string,array<int,array<string,mixed>>> entry_uid => line_no => row */
    private $lines = [];

    /** @var array<string,array<string,mixed>> source_attempt_uid => defect row (never deleted) */
    private $defects = [];

    /** @var int defects-table AUTO_INCREMENT simulation */
    private $defectAutoId = 0;

    /* ---- per-scope sequence allocation ---- */

    /** @var array<string,int> scope_key => last_sequence (both scopes) */
    private $seqScopes = [];

    /* ---- structure ---- */

    /** @var array<string,bool> table presence (information_schema view) */
    private $tables = [];

    /* ---- failure-injection plans (consumed once, in order) ---- */

    /** @var array<int,array<string,string>> stage/match/mode plans */
    private $plans = [];

    /* ---- cross-process overlays ---- */

    /** @var array<string,array<string,mixed>> external journal entries: entry_uid => row */
    private $externalEntries = [];

    /** @var array<string, array> entry lines of EXTERNAL (other-process) rows */
    private $externalLines = [];

    /** @var int highest Journal sequence consumed by an EXTERNAL worker */
    private $externalJournalSeqMax = 0;

    /** @var string|null entry uid of the armed (in-flight) interleave candidate */
    private $interleaveArmedUid = null;

    /* ---- advisory lease (session-scoped; a reconnect releases it) ---- */

    /** @var string|null lock name held by THIS simulated session */
    private $sessionLock = null;

    /** @var array<string,bool> locks held by OTHER processes */
    private $externalLocks = [];

    /* ---- transaction state ---- */

    /** @var array|null begin() snapshot */
    private $snapshotState = null;

    /** @var int transaction depth */
    private $txDepth = 0;

    /** @var array<int,string> statements executed inside the open transaction */
    private $txStatements = [];

    public function __construct() {
    }

    public function prefix() {
        return self::PREFIX;
    }

    /* ---- configuration ---- */

    /**
     * Plans:
     *   stage 'exec',      mode 'definite'          — matched statement never applies.
     *   stage 'commit',    mode 'ambiguous'         — COMMIT response lost, NOT applied.
     *   stage 'commit',    mode 'ambiguous_applied' — COMMIT processed, response lost.
     *   stage 'query',     mode 'ambiguous'         — connection loss during a read.
     *   stage 'query',     mode 'definite'          — read-side definite failure.
     *   stage 'interleave', mode 'external_winner'  — a concurrent worker's Journal
     *       entry insert wins the unique race: it consumes the next Journal
     *       sequence, becomes an EXTERNAL row (survives our rollback) and our
     *       statement raises a typed unique conflict.
     *
     * @param string $stage
     * @param string $match Substring match ('' = any).
     * @param string $mode
     * @return void
     */
    public function plan( $stage, $match, $mode ) {
        $this->plans[] = [ 'stage' => $stage, 'match' => $match, 'mode' => $mode ];
    }

    public function clearPlans() {
        $this->plans = [];
        $this->interleaveArmedUid = null;
    }

    public function dropTable( $name ) {
        unset( $this->tables[ strtolower( (string) $name ) ] );
    }

    public function dropSequenceScope( $scope ) {
        unset( $this->seqScopes[ (string) $scope ] );
    }

    /** Simulate ANOTHER process holding the site advisory lease. */
    public function holdExternalLock( $name ) {
        $this->externalLocks[ (string) $name ] = true;
    }

    public function releaseExternalLock( $name ) {
        unset( $this->externalLocks[ (string) $name ] );
    }

    /* ---- inspection ---- */

    /** @return int Durable financial_records counter for the given scope. */
    public function seqOf( $scope ) {
        return isset( $this->seqScopes[ (string) $scope ] ) ? (int) $this->seqScopes[ (string) $scope ] : -1;
    }

    public function idempotencyRow( $key ) {
        return isset( $this->idempotency[ (string) $key ] ) ? $this->idempotency[ (string) $key ] : null;
    }

    public function attemptRow( $uid ) {
        return isset( $this->attempts[ (string) $uid ] ) ? $this->attempts[ (string) $uid ] : null;
    }

    public function attemptCount() {
        return count( $this->attempts );
    }

    public function recordRow( $sequence ) {
        return isset( $this->records[ (int) $sequence ] ) ? $this->records[ (int) $sequence ] : null;
    }

    public function recordCount() {
        return count( $this->records );
    }

    public function entryRow( $entryUid ) {
        return isset( $this->entries[ (string) $entryUid ] ) ? $this->entries[ (string) $entryUid ] : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function entryLines( $entryUid ) {
        $uid = (string) $entryUid;
        if ( ! isset( $this->lines[ $uid ] ) ) {
            return [];
        }
        $out = $this->lines[ $uid ];
        ksort( $out );

        return array_values( $out );
    }

    public function entryCount() {
        return count( $this->entries );
    }

    /** @return bool information_schema presence of one table. */
    public function hasTable( $name ) {
        return isset( $this->tables[ strtolower( (string) $name ) ] );
    }

    public function defectRow( $sourceAttemptUid ) {
        return isset( $this->defects[ (string) $sourceAttemptUid ] ) ? $this->defects[ (string) $sourceAttemptUid ] : null;
    }

    public function defectCount() {
        return count( $this->defects );
    }

    public function openDefectCount() {
        $n = 0;
        foreach ( $this->defects as $row ) {
            if ( $row['status'] === 'open' ) {
                $n++;
            }
        }

        return $n;
    }

    public function externalEntryCount() {
        return count( $this->externalEntries );
    }

    public function sessionLock() {
        return $this->sessionLock;
    }

    /* ---- FinancialDbInterface: query ---- */

    public function query( $sql, array $params = array() ) {
        $sql    = (string) $sql;
        $params = array_values( $params );

        if ( $this->txDepth > 0 ) {
            $this->txStatements[] = $sql;
        }

        /* Query-level failure plans (connection loss / read failure). */
        if ( $this->consumeQueryPlan( $sql ) ) {
            $mode = $this->lastQueryPlanMode;

            throw new FinancialStorageException(
                'simulator injected query failure',
                $mode === 'ambiguous' ? FinancialStorageException::OUTCOME_AMBIGUOUS : FinancialStorageException::OUTCOME_DEFINITE
            );
        }

        if ( strpos( $sql, 'information_schema.tables' ) !== false ) {
            $rows = [];
            foreach ( array_keys( $this->tables ) as $name ) {
                $rows[] = [ 'table_name' => $name ];
                $rows[] = [ 'TABLE_NAME' => $name ];
            }
            return $rows;
        }

        /* Advisory lease: session-scoped GET_LOCK / RELEASE_LOCK. */
        if ( strpos( $sql, 'GET_LOCK' ) !== false ) {
            $name = isset( $params[0] ) ? (string) $params[0] : '';
            if ( isset( $this->externalLocks[ $name ] ) ) {
                return [ [ 'lock_result' => 0 ] ]; // another worker holds it
            }
            if ( $this->sessionLock === $name ) {
                return [ [ 'lock_result' => 1 ] ]; // re-acquire by holder
            }
            $this->sessionLock = $name;

            return [ [ 'lock_result' => 1 ] ];
        }
        if ( strpos( $sql, 'RELEASE_LOCK' ) !== false ) {
            $name = isset( $params[0] ) ? (string) $params[0] : '';
            if ( $this->sessionLock === $name ) {
                $this->sessionLock = null;

                return [ [ 'lock_result' => 1 ] ];
            }

            return [ [ 'lock_result' => 0 ] ];
        }

        /* ---- Journal entries ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_entries' ) !== false ) {
            if ( ! isset( $params[0] ) ) {
                throw new FinancialStorageException( 'simulator: journal entries select without key', FinancialStorageException::OUTCOME_DEFINITE );
            }
            $key = (string) $params[0];
            foreach ( $this->entries as $row ) {
                if ( strpos( $sql, 'reversal_of_uid = ?' ) !== false ) {
                    $match = $row['reversal_of_uid'] !== null && (string) $row['reversal_of_uid'] === $key;
                } elseif ( strpos( $sql, 'source_attempt_uid = ?' ) !== false ) {
                    $match = $row['source_attempt_uid'] !== null && (string) $row['source_attempt_uid'] === $key;
                } else {
                    $match = (string) $row['entry_uid'] === $key;
                }
                if ( $match ) {
                    return [ $row ];
                }
            }
            return [];
        }

        /* ---- Journal lines ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_lines' ) !== false ) {
            if ( ! isset( $params[0] ) ) {
                throw new FinancialStorageException( 'simulator: journal lines select without entry uid', FinancialStorageException::OUTCOME_DEFINITE );
            }
            $uid = (string) $params[0];
            if ( ! isset( $this->lines[ $uid ] ) ) {
                return [];
            }
            $out = $this->lines[ $uid ];
            ksort( $out );

            return array_values( $out );
        }

        /* ---- Journal defects ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_defects' ) !== false ) {
            if ( strpos( $sql, "status = 'open'" ) !== false ) {
                $out = [];
                foreach ( $this->defects as $row ) {
                    if ( $row['status'] === 'open' ) {
                        $out[] = $row;
                    }
                }
                usort( $out, [ $this, 'sortByFirstSeen' ] );

                return $out;
            }
            if ( ! isset( $params[0] ) ) {
                throw new FinancialStorageException( 'simulator: journal defects select without uid', FinancialStorageException::OUTCOME_DEFINITE );
            }
            $uid = (string) $params[0];

            return isset( $this->defects[ $uid ] ) ? [ $this->defects[ $uid ] ] : [];
        }

        /* ---- Sequence allocator (per scope) ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
            $scope = self::scopeOf( $sql );
            if ( $scope === null ) {
                throw new FinancialStorageException( 'simulator: sequence select without scope', FinancialStorageException::OUTCOME_DEFINITE );
            }
            if ( ! isset( $this->seqScopes[ $scope ] ) ) {
                return [];
            }

            return [ [ 'last_sequence' => (string) $this->seqScopes[ $scope ] ] ];
        }

        /* ---- Durable attempts ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_attempts' ) !== false ) {
            if ( strpos( $sql, 'created_at < ?' ) !== false ) {
                $staleBefore = (int) $params[0];
                $leaseDue    = (int) $params[1];
                $out = [];
                foreach ( $this->attempts as $row ) {
                    if ( $row['state'] === 'prepared' && (int) $row['created_at'] < $staleBefore ) {
                        $out[] = $row;
                    } elseif ( in_array( $row['state'], [ 'executing', 'outcome_unknown', 'recovery_required' ], true )
                        && (int) $row['lease_until'] !== 0
                        && (int) $row['lease_until'] <= $leaseDue ) {
                        $out[] = $row;
                    }
                }
                usort( $out, [ $this, 'sortByAttemptOrdinal' ] );
                return $out;
            }
            if ( ! isset( $params[0] ) ) {
                $out = array_values( $this->attempts );
                usort( $out, [ $this, 'sortByAttemptOrdinal' ] );
                return $out;
            }
            if ( strpos( $sql, 'WHERE state = ?' ) !== false ) {
                $state = (string) $params[0];
                $out   = [];
                foreach ( $this->attempts as $row ) {
                    if ( $row['state'] === $state ) {
                        $out[] = $row;
                    }
                }
                usort( $out, [ $this, 'sortByAttemptOrdinal' ] );
                return $out;
            }
            $uid = (string) $params[0];
            if ( isset( $this->attempts[ $uid ] ) ) {
                return [ $this->attempts[ $uid ] ];
            }
            return [];
        }

        /* ---- Durable records ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_records' ) !== false ) {
            if ( strpos( $sql, 'COUNT(*)' ) !== false ) {
                if ( strpos( $sql, 'operation_id = ?' ) !== false ) {
                    $count = 0;
                    foreach ( $this->records as $row ) {
                        if ( $row['operation_id'] === (string) $params[0] ) {
                            $count++;
                        }
                    }
                    return [ [ 'row_count' => $count ] ];
                }
                return [ [ 'row_count' => count( $this->records ) ] ];
            }
            if ( strpos( $sql, 'MAX(sequence)' ) !== false ) {
                $max = 0;
                foreach ( array_keys( $this->records ) as $sequence ) {
                    $max = max( $max, (int) $sequence );
                }
                return [ [ 'last_sequence' => $max > 0 ? $max : null ] ];
            }
            if ( strpos( $sql, 'sequence > ?' ) !== false ) {
                // Recovery candidate scan: ascending, batch-limited,
                // terminal committed/resolved records only.
                $cursor = (int) $params[0];
                $limit  = 0;
                if ( preg_match( '/LIMIT\s+(\d+)\s*$/', $sql, $m ) === 1 ) {
                    $limit = (int) $m[1];
                }
                $out = [];
                foreach ( $this->records as $row ) {
                    if ( (int) $row['sequence'] > $cursor
                        && in_array( $row['status'], [ 'committed', 'resolved' ], true ) ) {
                        $out[] = $row;
                    }
                }
                usort( $out, [ $this, 'sortByRecordSequence' ] );
                if ( $limit > 0 ) {
                    $out = array_slice( $out, 0, $limit );
                }
                return $out;
            }
            $rows = [];
            foreach ( $this->records as $row ) {
                $match = true;
                if ( strpos( $sql, 'attempt_uid = ?' ) !== false ) {
                    $match = $row['attempt_uid'] === (string) $params[0];
                } elseif ( strpos( $sql, 'operation_id = ?' ) !== false ) {
                    $match = $row['operation_id'] === (string) $params[0];
                } elseif ( strpos( $sql, 'idempotency_key = ?' ) !== false ) {
                    $match = ( (string) $row['idempotency_key'] === (string) $params[0] );
                } elseif ( strpos( $sql, 'sequence = ?' ) !== false ) {
                    $match = (int) $row['sequence'] === (int) $params[0];
                }
                if ( $match ) {
                    $rows[] = $row;
                }
            }
            usort( $rows, [ $this, 'sortByRecordSequence' ] );
            if ( strpos( $sql, 'LIMIT 1' ) !== false ) {
                $rows = array_slice( $rows, 0, 1 );
            }
            return $rows;
        }

        /* ---- Durable idempotency ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_idempotency' ) !== false ) {
            if ( ! isset( $params[0] ) ) {
                throw new FinancialStorageException( 'simulator: idempotency select without key', FinancialStorageException::OUTCOME_DEFINITE );
            }
            $key = (string) $params[0];
            if ( isset( $this->idempotency[ $key ] ) ) {
                return [ $this->idempotency[ $key ] ];
            }
            return [];
        }

        throw new FinancialStorageException( 'simulator: unmodeled query [' . $this->signature( $sql ) . ']', FinancialStorageException::OUTCOME_DEFINITE );
    }

    /* ---- FinancialDbInterface: exec ---- */

    public function exec( $sql, array $params = array() ) {
        $sql    = (string) $sql;
        $params = array_values( $params );

        if ( $this->txDepth > 0 ) {
            $this->txStatements[] = $sql;
        }

        /* Definite injection: the statement is never applied. */
        if ( $this->consumeInjectedExecFailure( $sql ) ) {
            throw new FinancialStorageException( 'simulator injected definite statement failure', FinancialStorageException::OUTCOME_DEFINITE );
        }

        if ( strpos( $sql, 'CREATE TABLE IF NOT EXISTS' ) !== false ) {
            if ( preg_match( '/CREATE TABLE IF NOT EXISTS (\S+)/', $sql, $m ) === 1 ) {
                $this->tables[ strtolower( $m[1] ) ] = true;
            }
            return 0;
        }

        if ( strpos( $sql, 'INSERT' ) === 0 ) {
            $ignore = strpos( $sql, 'INSERT IGNORE' ) !== false;

            if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
                // Installer / seed shape: INSERT [IGNORE] with a scope
                // literal or a parameterized scope.
                $scope = self::scopeOf( $sql, $params );
                if ( $scope === null ) {
                    throw new FinancialStorageException( 'simulator: sequence insert without scope', FinancialStorageException::OUTCOME_DEFINITE );
                }
                if ( isset( $this->seqScopes[ $scope ] ) ) {
                    return 0; // already seeded
                }
                $this->seqScopes[ $scope ] = 0;

                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_idempotency' ) !== false ) {
                if ( $ignore ) {
                    return 0; // predictor seeding: no duplicate modeling
                }
                $key = (string) $params[0];
                if ( isset( $this->idempotency[ $key ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate idempotency claim', null, 1062 );
                }
                $this->idempotency[ $key ] = [
                    'state'       => 'reserved',
                    'attempt_uid' => (string) $params[1],
                    'sequence'    => null,
                ];
                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_attempts' ) !== false ) {
                // Distinguish by PARAM COUNT: keyed = 9, keyless = 8.
                if ( count( $params ) === 8 ) {
                    $row = [
                        'attempt_uid'     => (string) $params[0],
                        'operation_id'    => (string) $params[1],
                        'owner'           => (string) $params[2],
                        'idempotency_key' => null,
                        'attempt'         => (int) $params[3],
                        'state'           => 'prepared',
                        'context_json'    => (string) $params[4],
                        'outcome_json'    => null,
                        'history_json'    => (string) $params[5],
                        'created_at'      => (int) $params[6],
                        'updated_at'      => (int) $params[7],
                        'lease_until'     => 0,
                    ];
                } else {
                    $key = (string) $params[3];
                    $row = [
                        'attempt_uid'     => (string) $params[0],
                        'operation_id'    => (string) $params[1],
                        'owner'           => (string) $params[2],
                        'idempotency_key' => $key !== '' ? $key : null,
                        'attempt'         => (int) $params[4],
                        'state'           => 'prepared',
                        'context_json'    => (string) $params[5],
                        'outcome_json'    => null,
                        'history_json'    => (string) $params[6],
                        'created_at'      => (int) $params[7],
                        'updated_at'      => (int) $params[8],
                        'lease_until'     => 0,
                    ];
                }
                if ( isset( $this->attempts[ $row['attempt_uid'] ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate attempt uid', null, 1062 );
                }
                $this->attempts[ $row['attempt_uid'] ] = $row;
                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_records' ) !== false ) {
                $row = $this->recordFromInsertParams( $params );
                if ( isset( $this->records[ $row['sequence'] ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate record sequence', null, 1062 );
                }
                foreach ( $this->records as $existing ) {
                    if ( $existing['attempt_uid'] === $row['attempt_uid'] ) {
                        throw new FinancialClaimConflictException( 'duplicate terminal record for one attempt_uid (uq_attempt_uid)', null, 1062 );
                    }
                    if ( $row['status'] === 'committed' && $row['idempotency_key'] !== null
                        && $existing['status'] === 'committed'
                        && (string) $existing['idempotency_key'] === (string) $row['idempotency_key'] ) {
                        throw new FinancialClaimConflictException( 'committed key already consumed by a committed record (uq_committed_key)', null, 1062 );
                    }
                }
                $this->records[ $row['sequence'] ] = $row;
                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_entries' ) !== false ) {
                // Cross-process interleave: ARM the concurrent winner —
                // it wins the unique race on this entry insert; the
                // contract-tier conflict surfaces at this transaction's
                // COMMIT (the fake needs the candidate's full row+lines
                // to mirror the winner faithfully).
                if ( ! $ignore && $this->consumeInterleave() ) {
                    $this->interleaveArmedUid = (string) $params[0];
                }
                $row = $this->entryFromInsertParams( $params, $ignore );
                if ( isset( $this->entries[ $row['entry_uid'] ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal entry uid (PK)', null, 1062 );
                }
                if ( $row['sequence'] !== null && $this->sequenceTaken( (int) $row['sequence'], $row['entry_uid'] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal sequence (uq_sequence)', null, 1062 );
                }
                if ( $row['source_attempt_uid'] !== null && $this->sourceAttemptTaken( $row['source_attempt_uid'], $row['entry_uid'] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal entry for one source attempt (uq_source_attempt)', null, 1062 );
                }
                if ( $row['reversal_of_uid'] !== null && $this->reversalOfTaken( $row['reversal_of_uid'], $row['entry_uid'] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal reversal (uq_reversal_of)', null, 1062 );
                }
                $this->entries[ $row['entry_uid'] ] = $row;

                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_lines' ) !== false ) {
                $n = count( $params );
                // 7 = (uid, no, account, direction, amount, type, ref)
                // 6 = (uid, no, account, direction, amount, type)
                // 5 = (uid, no, account, direction, amount)
                $uid = (string) $params[0];
                if ( ! isset( $this->lines[ $uid ] ) ) {
                    $this->lines[ $uid ] = [];
                }
                $lineNo = (int) $params[1];
                if ( isset( $this->lines[ $uid ][ $lineNo ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal line (PK entry_uid+line_no)', null, 1062 );
                }
                $this->lines[ $uid ][ $lineNo ] = [
                    'entry_uid'       => $uid,
                    'line_no'         => $lineNo,
                    'account_code'    => (string) $params[2],
                    'direction'       => (string) $params[3],
                    'amount'          => $this->decimal6( (string) $params[4] ),
                    'subledger_type'  => $n >= 6 ? (string) $params[5] : null,
                    'beneficiary_ref' => $n >= 7 ? (string) $params[6] : null,
                ];

                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_defects' ) !== false ) {
                // ( source_attempt_uid, defect_code, status, 0, first, last, detail )
                $uid = (string) $params[0];
                if ( isset( $this->defects[ $uid ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate defect row for one source attempt (uq_source_attempt)', null, 1062 );
                }
                $this->defectAutoId++;
                $this->defects[ $uid ] = [
                    'id'                => $this->defectAutoId,
                    'source_attempt_uid' => $uid,
                    'defect_code'       => (string) $params[1],
                    'status'            => (string) $params[2],
                    'retry_count'       => 0,
                    'first_seen_at'     => (int) $params[3],
                    'last_attempt_at'   => (int) $params[4],
                    'detail'            => $params[5] !== null ? (string) $params[5] : null,
                    'cleared_at'        => null,
                ];

                return 1;
            }

            throw new FinancialStorageException( 'simulator: unmodeled insert', FinancialStorageException::OUTCOME_DEFINITE );
        }

        if ( strpos( $sql, 'UPDATE' ) === 0 ) {
            if ( strpos( $sql, self::PREFIX . 'sma_financial_idempotency' ) !== false ) {
                return $this->execIdempotencyUpdate( $sql, $params );
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_attempts' ) !== false ) {
                return $this->execAttemptsUpdate( $sql, $params );
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
                $scope = self::scopeOf( $sql );
                if ( $scope === null ) {
                    throw new FinancialStorageException( 'simulator: sequence update without scope', FinancialStorageException::OUTCOME_DEFINITE );
                }
                if ( ! isset( $this->seqScopes[ $scope ] ) ) {
                    return 0; // counter row missing: guarded increment fails
                }
                $this->seqScopes[ $scope ] = $this->seqScopes[ $scope ] + 1;

                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_defects' ) !== false ) {
                return $this->execDefectsUpdate( $sql, $params );
            }

            throw new FinancialStorageException( 'simulator: unmodeled update', FinancialStorageException::OUTCOME_DEFINITE );
        }

        throw new FinancialStorageException( 'simulator: unmodeled statement [' . $this->signature( $sql ) . ']', FinancialStorageException::OUTCOME_DEFINITE );
    }

    /* ---- transactions ---- */

    public function begin() {
        if ( $this->txDepth === 0 ) {
            $this->snapshotState = [
                'idempotency' => $this->idempotency,
                'attempts'    => $this->attempts,
                'records'     => $this->records,
                'seqScopes'   => $this->seqScopes,
                'entries'     => $this->entries,
                'lines'       => $this->lines,
                'defects'     => $this->defects,
                'tables'      => $this->tables,
            ];
            $this->txStatements = [];
        }
        $this->txDepth++;
    }

    public function commit() {
        if ( $this->txDepth === 0 ) {
            return; // autocommit semantics: direct writes are already final
        }
        $this->txDepth--;
        if ( $this->txDepth > 0 ) {
            return;
        }

        /* Interleave: the armed concurrent winner WINS the unique race;
         * our transaction's writes are discarded and the winner's row
         * (mirrored candidate, external uid) SURVIVES the rollback with
         * its consumed sequence. */
        if ( $this->interleaveArmedUid !== null ) {
            $uid = $this->interleaveArmedUid;
            $this->interleaveArmedUid = null;
            $this->externalizeArmedCandidate( $uid );
            $this->restoreSnapshot();
            throw new FinancialClaimConflictException( 'simulated concurrent journal entry conflict', null, 1062 );
        }

        $fired = $this->consumeCommitFailurePlan();

        if ( ! $fired ) {
            $this->snapshotState = null; // writes are final
            $this->txStatements  = [];
        }
    }

    public function rollBack() {
        if ( $this->txDepth === 0 ) {
            return;
        }
        $this->txDepth = 0;
        $this->txStatements = [];
        $this->interleaveArmedUid = null;
        $this->restoreSnapshot();
    }

    /**
     * A rolled-back transaction never consumed a sequence or a claim:
     * restore the pre-transaction snapshot, then re-apply EXTERNAL rows
     * (other processes' committed state is unaffected by our rollback).
     * An external Journal winner ALSO consumed a Journal sequence → the
     * overlay raises the Journal scope counter floor so the next local
     * allocation cannot collide on uq_sequence.
     */
    private function restoreSnapshot() {
        if ( $this->snapshotState === null ) {
            return;
        }
        $this->idempotency = $this->snapshotState['idempotency'];
        $this->attempts    = $this->snapshotState['attempts'];
        $this->records     = $this->snapshotState['records'];
        $this->seqScopes   = $this->snapshotState['seqScopes'];
        $this->entries     = $this->snapshotState['entries'];
        $this->lines       = $this->snapshotState['lines'];
        $this->defects     = $this->snapshotState['defects'];
        $this->tables      = $this->snapshotState['tables'];
        $this->snapshotState = null;

        foreach ( $this->externalEntries as $uid => $row ) {
            $this->entries[ $uid ] = $row;
        }
        foreach ( $this->externalLines as $uid => $lineRows ) {
            $this->lines[ $uid ] = $lineRows;
        }
        if ( isset( $this->seqScopes[ 'financial_journal_entries' ] )
            && $this->externalJournalSeqMax > $this->seqScopes[ 'financial_journal_entries' ] ) {
            $this->seqScopes[ 'financial_journal_entries' ] = $this->externalJournalSeqMax;
        }
    }

    public function reconnect() {
        // Fresh connection: the session's advisory lease DIES with the
        // old connection (MySQL GET_LOCK semantics).
        $this->sessionLock = null;
    }

    public function transactionInventoryProbe() {
        return true;
    }

    public function openTransactionsCount() {
        return 0;
    }

    /* ---- exec helpers: durable guarded updates (ported shapes) ---- */

    private function execIdempotencyUpdate( $sql, array $params ) {
        if ( strpos( $sql, "SET state = 'reserved', attempt_uid = ?" ) !== false ) {
            // Atomic conditional reclaim: (uid, now, key) WHERE key AND state='free'.
            $uid = (string) $params[0];
            $key = (string) $params[2];
            if ( isset( $this->idempotency[ $key ] )
                && $this->idempotency[ $key ]['state'] === 'free'
                && $this->idempotency[ $key ]['attempt_uid'] !== $uid ) {
                $this->idempotency[ $key ] = [
                    'state'       => 'reserved',
                    'attempt_uid' => $uid,
                    'sequence'    => null,
                ];
                return 1;
            }
            return 0;
        }
        if ( strpos( $sql, "SET state = 'free', sequence = NULL" ) !== false ) {
            // Abandoned-prepared release: (now, key, uid) ownership + reserved.
            $key = (string) $params[1];
            $uid = (string) $params[2];
            if ( isset( $this->idempotency[ $key ] )
                && $this->idempotency[ $key ]['attempt_uid'] === $uid
                && $this->idempotency[ $key ]['state'] === 'reserved' ) {
                $this->idempotency[ $key ]['state']    = 'free';
                $this->idempotency[ $key ]['sequence'] = null;
                return 1;
            }
            return 0;
        }
        if ( strpos( $sql, 'SET state = ?, sequence = ?,' ) !== false ) {
            // T3 registry final: (state, sequence, now, key, uid) guarded reserved.
            $state = (string) $params[0];
            $seq   = (int) $params[1];
            $key   = (string) $params[3];
            $uid   = (string) $params[4];
            if ( isset( $this->idempotency[ $key ] )
                && $this->idempotency[ $key ]['attempt_uid'] === $uid
                && $this->idempotency[ $key ]['state'] === 'reserved' ) {
                $this->idempotency[ $key ]['state']    = $state;
                $this->idempotency[ $key ]['sequence'] = $seq;
                return 1;
            }
            return 0;
        }
        if ( strpos( $sql, 'SET state = ?, updated_at = ?' ) !== false ) {
            // Reconciliation settle: (state, now, key, uid).
            $key = (string) $params[2];
            $uid = (string) $params[3];
            if ( isset( $this->idempotency[ $key ] )
                && $this->idempotency[ $key ]['attempt_uid'] === $uid ) {
                $this->idempotency[ $key ]['state'] = (string) $params[0];
                return 1;
            }
            return 0;
        }
        throw new FinancialStorageException( 'simulator: unmodeled idempotency update', FinancialStorageException::OUTCOME_DEFINITE );
    }

    private function execAttemptsUpdate( $sql, array $params ) {
        $uid = (string) $params[ count( $params ) - 1 ];

        if ( strpos( $sql, "SET state = 'executing'" ) !== false ) {
            // (lease_until, updated_at, history_json, uid) guarded on prepared.
            if ( isset( $this->attempts[ $uid ] ) && $this->attempts[ $uid ]['state'] === 'prepared' ) {
                $this->attempts[ $uid ]['state']        = 'executing';
                $this->attempts[ $uid ]['lease_until']  = (int) $params[0];
                $this->attempts[ $uid ]['updated_at']   = (int) $params[1];
                $this->attempts[ $uid ]['history_json'] = (string) $params[2];
                return 1;
            }
            return 0;
        }

        if ( strpos( $sql, 'SET outcome_json = ?' ) !== false ) {
            // (outcome_json, updated_at, uid) guarded on executing.
            if ( isset( $this->attempts[ $uid ] ) && $this->attempts[ $uid ]['state'] === 'executing' ) {
                $this->attempts[ $uid ]['outcome_json'] = (string) $params[0];
                $this->attempts[ $uid ]['updated_at']   = (int) $params[1];
                return 1;
            }
            return 0;
        }

        if ( strpos( $sql, "AND state = 'prepared'" ) !== false ) {
            // closeAbandonedPreparedAttempt attempt-final: (state, now, history, uid).
            $state = (string) $params[0];
            if ( isset( $this->attempts[ $uid ] ) && $this->attempts[ $uid ]['state'] === 'prepared' ) {
                $this->attempts[ $uid ]['state']        = $state;
                $this->attempts[ $uid ]['updated_at']   = (int) $params[1];
                $this->attempts[ $uid ]['history_json'] = (string) $params[2];
                return 1;
            }
            return 0;
        }

        if ( strpos( $sql, 'SET state = ?, updated_at = ?, history_json = ?' ) !== false ) {
            // T3 attempt final + unresolved marking: (state, now, history, uid).
            $state = (string) $params[0];
            if ( isset( $this->attempts[ $uid ] ) && $this->attempts[ $uid ]['state'] === 'executing' ) {
                $this->attempts[ $uid ]['state']        = $state;
                $this->attempts[ $uid ]['updated_at']   = (int) $params[1];
                $this->attempts[ $uid ]['history_json'] = (string) $params[2];
                return 1;
            }
            return 0;
        }

        if ( strpos( $sql, 'SET state = ?, updated_at = ?' ) !== false
            && strpos( $sql, 'history_json' ) === false ) {
            // Reconciliation settle: (state, now, uid); ownership checked upstream.
            if ( isset( $this->attempts[ $uid ] ) ) {
                $this->attempts[ $uid ]['state']      = (string) $params[0];
                $this->attempts[ $uid ]['updated_at'] = (int) $params[1];
                return 1;
            }
            return 0;
        }

        throw new FinancialStorageException( 'simulator: unmodeled attempts update', FinancialStorageException::OUTCOME_DEFINITE );
    }

    private function execDefectsUpdate( $sql, array $params ) {
        if ( strpos( $sql, "SET defect_code = ?" ) !== false ) {
            // Refresh + reopen: (code, now, detail, uid); row must exist.
            $uid = (string) $params[3];
            if ( ! isset( $this->defects[ $uid ] ) ) {
                return 0;
            }
            $this->defects[ $uid ]['defect_code']     = (string) $params[0];
            $this->defects[ $uid ]['status']          = 'open';
            $this->defects[ $uid ]['retry_count']     = (int) $this->defects[ $uid ]['retry_count'] + 1;
            $this->defects[ $uid ]['last_attempt_at'] = (int) $params[1];
            $this->defects[ $uid ]['detail']          = $params[2] !== null ? (string) $params[2] : null;
            $this->defects[ $uid ]['cleared_at']      = null;

            return 1;
        }

        if ( strpos( $sql, "SET status = 'cleared'" ) !== false ) {
            // Atomic open-defect clear: (now, uid) WHERE status='open'.
            $uid = (string) $params[1];
            if ( isset( $this->defects[ $uid ] ) && $this->defects[ $uid ]['status'] === 'open' ) {
                $this->defects[ $uid ]['status']     = 'cleared';
                $this->defects[ $uid ]['cleared_at'] = (int) $params[0];

                return 1;
            }
            return 0;
        }

        throw new FinancialStorageException( 'simulator: unmodeled defects update', FinancialStorageException::OUTCOME_DEFINITE );
    }

    /* ---- insert parsers ---- */

    private function recordFromInsertParams( array $params ) {
        if ( count( $params ) === 9 ) {
            // Keyed: (seq, op, owner, key, status, error, attempt, uid, recorded).
            return [
                'sequence'        => (int) $params[0],
                'operation_id'    => (string) $params[1],
                'owner'           => (string) $params[2],
                'idempotency_key' => (string) $params[3],
                'status'          => (string) $params[4],
                'error_code'      => (string) $params[5],
                'attempt'         => (int) $params[6],
                'attempt_uid'     => (string) $params[7],
                'recorded_at'     => (int) $params[8],
            ];
        }
        // Keyless: (seq, op, owner, status, error, attempt, uid, recorded).
        return [
            'sequence'        => (int) $params[0],
            'operation_id'    => (string) $params[1],
            'owner'           => (string) $params[2],
            'idempotency_key' => null,
            'status'          => (string) $params[3],
            'error_code'      => (string) $params[4],
            'attempt'         => (int) $params[5],
            'attempt_uid'     => (string) $params[6],
            'recorded_at'     => (int) $params[7],
        ];
    }

    /**
     * Journal entry insert. With-source shape (8 params):
     * (uid, source, seq, currency, memo, reversal, status, posted).
     * Reversal shape (7 params): (uid, seq, currency, memo, reversal,
     * status, posted) — source_attempt_uid is the literal NULL.
     */
    private function entryFromInsertParams( array $params, $ignore ) {
        if ( count( $params ) === 8 ) {
            return [
                'entry_uid'         => (string) $params[0],
                'source_attempt_uid' => (string) $params[1],
                'sequence'          => (int) $params[2],
                'currency'          => (string) $params[3],
                'memo'              => $params[4] !== null ? (string) $params[4] : null,
                'reversal_of_uid'   => $params[5] !== null ? (string) $params[5] : null,
                'status'            => (string) $params[6],
                'posted_at'         => (int) $params[7],
            ];
        }

        return [
            'entry_uid'         => (string) $params[0],
            'source_attempt_uid' => null,
            'sequence'          => (int) $params[1],
            'currency'          => (string) $params[2],
            'memo'              => $params[3] !== null ? (string) $params[3] : null,
            'reversal_of_uid'   => $params[4] !== null ? (string) $params[4] : null,
            'status'            => (string) $params[5],
            'posted_at'         => (int) $params[6],
        ];
    }

    /* ---- uniqueness cross-checks (local + external winners) ---- */

    private function sequenceTaken( $sequence, $excludeUid ) {
        $sequence = (int) $sequence;
        foreach ( $this->entries as $uid => $row ) {
            if ( $uid !== $excludeUid && (int) $row['sequence'] === $sequence ) {
                return true;
            }
        }
        foreach ( $this->externalEntries as $uid => $row ) {
            if ( $uid !== $excludeUid && (int) $row['sequence'] === $sequence ) {
                return true;
            }
        }

        return false;
    }

    private function sourceAttemptTaken( $sourceAttemptUid, $excludeUid ) {
        foreach ( $this->entries as $uid => $row ) {
            if ( $uid !== $excludeUid && $row['source_attempt_uid'] === $sourceAttemptUid ) {
                return true;
            }
        }

        return false;
    }

    private function reversalOfTaken( $reversalOfUid, $excludeUid ) {
        foreach ( $this->entries as $uid => $row ) {
            if ( $uid !== $excludeUid
                && $row['reversal_of_uid'] !== null
                && (string) $row['reversal_of_uid'] === $reversalOfUid ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The interleaved concurrent worker WINS the unique race: it keeps
     * the contested sequence and its entry row — a mirror of the
     * in-flight candidate (same source/reversal identity, currency,
     * memo, status, timestamp AND lines) under its own external uid —
     * becomes EXTERNAL state that survives our rollback. The Journal
     * scope counter is raised to the consumed sequence so the next
     * local allocation cannot collide on uq_sequence.
     */
    private function externalizeArmedCandidate( $candidateUid ) {
        $candidateUid = (string) $candidateUid;
        if ( ! isset( $this->entries[ $candidateUid ] ) ) {
            return; // nothing to mirror (defensive)
        }
        $scope     = 'financial_journal_entries';
        $counter   = isset( $this->seqScopes[ $scope ] ) ? (int) $this->seqScopes[ $scope ] : 0;
        $winnerSeq = (int) $this->entries[ $candidateUid ]['sequence'];
        if ( $winnerSeq > $counter ) {
            $this->seqScopes[ $scope ] = $winnerSeq;
        }
        if ( $winnerSeq > $this->externalJournalSeqMax ) {
            $this->externalJournalSeqMax = $winnerSeq;
        }

        $winner              = $this->entries[ $candidateUid ];
        $winner['entry_uid'] = str_repeat( 'e', 32 );
        $this->entries[ $winner['entry_uid'] ]         = $winner;
        $this->externalEntries[ $winner['entry_uid'] ] = $winner;

        if ( isset( $this->lines[ $candidateUid ] ) ) {
            $mirrored = [];
            foreach ( $this->lines[ $candidateUid ] as $lineNo => $line ) {
                $mirrored[ $lineNo ]              = $line;
                $mirrored[ $lineNo ]['entry_uid'] = $winner['entry_uid'];
            }
            $this->lines[ $winner['entry_uid'] ]         = $mirrored;
            $this->externalLines[ $winner['entry_uid'] ] = $mirrored;
        }
    }

    /* ---- DECIMAL(20,6) storage rendering ---- */

    /** '1.5' → '1.500000'; '10' → '10.000000' (string arithmetic only). */
    private function decimal6( $amount ) {
        $parts    = explode( '.', (string) $amount );
        $integer  = $parts[0];
        $fraction = isset( $parts[1] ) ? $parts[1] : '';
        $fraction = substr( str_pad( $fraction, 6, '0' ), 0, 6 );

        return $integer . '.' . $fraction;
    }

    /* ---- plan consumption ---- */

    /** @var string mode of the last consumed query plan */
    private $lastQueryPlanMode = 'definite';

    private function consumeQueryPlan( $sql ) {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'query'
                || ( $plan['mode'] !== 'ambiguous' && $plan['mode'] !== 'definite' ) ) {
                continue;
            }
            if ( $plan['match'] !== '' && strpos( $sql, $plan['match'] ) === false ) {
                continue;
            }
            unset( $this->plans[ $index ] );
            $this->lastQueryPlanMode = $plan['mode'];

            return true;
        }
        return false;
    }

    private function consumeInjectedExecFailure( $sql ) {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'exec' || $plan['mode'] !== 'definite' ) {
                continue;
            }
            if ( $plan['match'] !== '' && strpos( $sql, $plan['match'] ) === false ) {
                continue;
            }
            unset( $this->plans[ $index ] );
            return true;
        }
        return false;
    }

    private function consumeInterleave() {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'interleave' || $plan['mode'] !== 'external_winner' ) {
                continue;
            }
            unset( $this->plans[ $index ] );
            return true;
        }
        return false;
    }

    /**
     * Consume a remaining commit-boundary plan whose match hits any
     * statement executed inside the closing transaction.
     *
     * @return bool True when a plan fired (and the exception was thrown).
     */
    private function consumeCommitFailurePlan() {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'commit'
                || ( $plan['mode'] !== 'ambiguous' && $plan['mode'] !== 'ambiguous_applied' ) ) {
                continue;
            }
            if ( $plan['match'] !== '' ) {
                $hit = false;
                foreach ( $this->txStatements as $statement ) {
                    if ( strpos( $statement, $plan['match'] ) !== false ) {
                        $hit = true;
                        break;
                    }
                }
                if ( ! $hit ) {
                    continue;
                }
            }
            unset( $this->plans[ $index ] );
            if ( $plan['mode'] === 'ambiguous_applied' ) {
                $this->snapshotState = null; // commit WAS processed — writes stay
                throw new FinancialStorageException( 'simulated lost commit response (applied)', FinancialStorageException::OUTCOME_AMBIGUOUS );
            }
            $this->restoreSnapshot(); // unapplied — rollback semantics (externals re-applied)
            throw new FinancialStorageException( 'simulated lost commit response (unapplied)', FinancialStorageException::OUTCOME_AMBIGUOUS );
        }
        return false;
    }

    /* ---- shared helpers ---- */

    /** Parse the sequence scope from a statement: `scope_key = 'x'`
     * (SELECT/UPDATE), the installer's `VALUES ( 'x', ...` literal, or
     * a parameterized `( scope_key ) VALUES ( ? )` seed. */
    private function scopeOf( $sql, array $params = array() ) {
        $sql = (string) $sql;
        if ( preg_match( "/scope_key\s*=\s*'([a-z_]+)'/", $sql, $m ) === 1 ) {
            return (string) $m[1];
        }
        if ( preg_match( "/VALUES\s*\(\s*'([a-z_]+)'/", $sql, $m ) === 1 ) {
            return (string) $m[1];
        }
        if ( isset( $params[0] ) && is_string( $params[0] ) && preg_match( '/^[a-z_]+$/', $params[0] ) === 1 ) {
            return (string) $params[0];
        }

        return null;
    }

    private function signature( $sql ) {
        return substr( preg_replace( '/\s+/', ' ', trim( $sql ) ), 0, 80 );
    }

    private function sortByFirstSeen( $a, $b ) {
        return (int) $a['first_seen_at'] - (int) $b['first_seen_at'];
    }

    private function sortByAttemptOrdinal( $a, $b ) {
        return (int) $a['attempt'] - (int) $b['attempt'];
    }

    private function sortByRecordSequence( $a, $b ) {
        return (int) $a['sequence'] - (int) $b['sequence'];
    }
}

/* ==========================================================================
 * Handler double: records every invocation with its correlated uid.
 * ======================================================================== */

