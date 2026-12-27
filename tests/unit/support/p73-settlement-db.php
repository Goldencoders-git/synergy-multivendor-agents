<?php
/**
 * P7.3 test support — settlement durable-db bridge over the Journal
 * contract simulator.
 *
 * SettlementService speaks TWO kinds of SQL through the
 * FinancialDbInterface port:
 *
 *   1. site advisory leases (GET_LOCK / RELEASE_LOCK) — modeled by an
 *      OWN per-"server" registry, exactly the P7.2 lease-simulator
 *      contract: ONE instance == ONE independent connection (session
 *      token), session-scoped multi-lock per connection (MySQL 5.7.5+
 *      semantics — the batch AND beneficiary leases are held together),
 *      re-entrant per session, released on connection loss;
 *   2. two READ-ONLY settlement queries against the P7.1-B Journal
 *      storage (the durable payable rollup and the registration-posting
 *      verification). The verbatim P7.1-B simulator (p72-journal-
 *      simulator.php, NEVER modified) does not model arbitrary joins,
 *      so this double answers EXACTLY those two query shapes by
 *      observing the inner simulator's durable state through reflection
 *      (test-support observability only; production reads the real
 *      tables through the real adapter).
 *
 * EVERY other statement is forwarded verbatim to the inner JrnFakeDb —
 * the engine's T1/T2/T3 + Journal posting contracts run on the REAL
 * simulator unchanged. An unrecognized settlement-shape statement is
 * never guessed: it is forwarded (and the simulator's typed
 * unmodeled-query failure surfaces, fail-closed).
 *
 * THE SIMULATOR IS NOT MYSQL: it models the documented contract surface
 * so the settlement LOGIC can be exercised deterministically. Real
 * multi-process MySQL guarantees are NOT proven here and are never
 * presented as proven (the WordPress/MySQL tier is BLOCKED for P7.3).
 *
 * @package SMA\Tests\Unit
 */

use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialStorageException;

final class P73SettlementDb implements FinancialDbInterface {

	/** Shared "server" advisory-lock registry: lock name => session token. */
	public static $locks = [];

	/** @var int Monotonic session-token source (one token per connection). */
	private static $tokens = 0;

	/** @var int This connection's session token. */
	private $token;

	/** @var FinancialDbInterface The inner engine-side simulator handle. */
	private $inner;

	/** @var bool Failure injection: every query throws (lock system down). */
	public $failQueries = false;

	/** @var bool Failure injection: GET_LOCK returns 0 (contended). */
	public $refuseAcquire = false;

	/** @var bool Connection-loss state (queries throw; locks released). */
	private $closed = false;

	/**
	 * @param FinancialDbInterface $inner The engine-side simulator handle.
	 */
	public function __construct( $inner ) {
		self::$tokens++;
		$this->token = self::$tokens;
		$this->inner = $inner;
	}

	/**
	 * @return int Session token (connection identity, test observability).
	 */
	public function connectionToken() {
		return $this->token;
	}

	/**
	 * Model a connection LOSS: the session's held locks are released
	 * (MySQL: session locks die with the connection) and every later
	 * statement throws.
	 *
	 * @return void
	 */
	public function killConnection() {
		foreach ( self::$locks as $name => $owner ) {
			if ( $owner === $this->token ) {
				unset( self::$locks[ $name ] );
			}
		}
		$this->closed = true;
	}

	/**
	 * @param string                $sql
	 * @param array<int,scalar|int> $params
	 * @return array<int,array<string,mixed>>
	 */
	public function query( $sql, array $params = array() ) {
		if ( $this->closed || $this->failQueries ) {
			throw new FinancialStorageException( 'settlement connection lost', FinancialStorageException::OUTCOME_DEFINITE );
		}

		if ( strpos( $sql, 'GET_LOCK' ) !== false ) {
			if ( $this->refuseAcquire ) {
				return [ [ 'lock_result' => '0' ] ];
			}
			$name = (string) $params[0];
			if ( ! isset( self::$locks[ $name ] ) || self::$locks[ $name ] === $this->token ) {
				self::$locks[ $name ] = $this->token;

				return [ [ 'lock_result' => '1' ] ];
			}

			return [ [ 'lock_result' => '0' ] ];
		}

		if ( strpos( $sql, 'RELEASE_LOCK' ) !== false ) {
			$name = (string) $params[0];
			if ( isset( self::$locks[ $name ] ) && self::$locks[ $name ] === $this->token ) {
				unset( self::$locks[ $name ] );

				return [ [ 'lock_result' => '1' ] ];
			}

			return [ [ 'lock_result' => '0' ] ];
		}

		/* The durable payable rollup (read-only). */
		if ( strpos( $sql, 'SELECT COALESCE(SUM(' ) !== false
			&& strpos( $sql, 'sma_financial_journal_lines' ) !== false
			&& strpos( $sql, 'sma_financial_journal_entries' ) !== false ) {
			return $this->balanceRollup( $params );
		}

		/* The registration-posting verification (read-only). */
		if ( strpos( $sql, 'sma_financial_records' ) !== false
			&& strpos( $sql, 'sma_financial_journal_entries' ) !== false
			&& strpos( $sql, 'EXISTS' ) !== false ) {
			return $this->postingVerification( $params );
		}

		return $this->inner->query( $sql, $params );
	}

	/**
	 * @param string                $sql
	 * @param array<int,scalar|int> $params
	 * @return int
	 */
	public function exec( $sql, array $params = array() ) {
		if ( $this->closed || $this->failQueries ) {
			throw new FinancialStorageException( 'settlement connection lost', FinancialStorageException::OUTCOME_DEFINITE );
		}

		return $this->inner->exec( $sql, $params );
	}

	/** @return void */
	public function begin() {
		$this->inner->begin();
	}

	/** @return void */
	public function commit() {
		$this->inner->commit();
	}

	/** @return void */
	public function rollBack() {
		$this->inner->rollBack();
	}

	/**
	 * Model the reconciliation path's FRESH connection: the old session
	 * (and its locks) is gone; the handle becomes a new session.
	 *
	 * @return void
	 */
	public function reconnect() {
		$this->killConnection();
		$this->closed = false;
		self::$tokens++;
		$this->token = self::$tokens;
	}

	/**
	 * @return string
	 */
	public function prefix() {
		return $this->inner->prefix();
	}

	/**
	 * @return bool
	 */
	public function transactionInventoryProbe() {
		return $this->inner->transactionInventoryProbe();
	}

	/**
	 * @return int
	 */
	public function openTransactionsCount() {
		return $this->closed || $this->failQueries ? -1 : $this->inner->openTransactionsCount();
	}

	/* ------------------------------------------------------------------
	 * Read-only settlement query implementations (reflection into the
	 * inner simulator's durable state — test-support observability).
	 * --------------------------------------------------------------- */

	/**
	 * Σ(credit − debit) over POSTED entries of ONE (account, subledger,
	 * beneficiary, currency) — the durable payable balance, rendered as
	 * a signed DECIMAL(20,6)-shaped string.
	 *
	 * @param array $params currency, account, subledgerType, beneficiaryRef.
	 * @return array<int,array<string,mixed>>
	 */
	private function balanceRollup( array $params ) {
		$currency  = (string) $params[0];
		$account   = (string) $params[1];
		$subType   = (string) $params[2];
		$benRef    = (string) $params[3];

		$sum = 0; // micro units (10^-6).
		foreach ( $this->innerEntries() as $entry ) {
			if ( (string) $entry['status'] !== 'posted' || (string) $entry['currency'] !== $currency ) {
				continue;
			}
			$lines = $this->innerLines( (string) $entry['entry_uid'] );
			foreach ( $lines as $line ) {
				if ( (string) $line['account_code'] !== $account
					|| (string) $line['subledger_type'] !== $subType
					|| (string) $line['beneficiary_ref'] !== $benRef ) {
					continue;
				}
				$micro = $this->toMicro( (string) $line['amount'] );
				$sum  += ( (string) $line['direction'] === 'credit' ) ? $micro : -$micro;
			}
		}

		return [ [ 'balance' => $this->fromMicro( $sum ) ] ];
	}

	/**
	 * The committed registration record + posted entry + payable credit
	 * line proof for ONE obligation registration key.
	 *
	 * @param array $params key, currency, account, subledgerType, beneficiaryRef.
	 * @return array<int,array<string,mixed>>
	 */
	private function postingVerification( array $params ) {
		$key       = (string) $params[0];
		$currency  = (string) $params[1];
		$account   = (string) $params[2];
		$subType   = (string) $params[3];
		$benRef    = (string) $params[4];

		$out = [];
		foreach ( $this->innerRecords() as $record ) {
			if ( (string) $record['idempotency_key'] !== $key || (string) $record['status'] !== 'committed' ) {
				continue;
			}
			$attemptUid = (string) $record['attempt_uid'];
			foreach ( $this->innerEntries() as $entry ) {
				if ( (string) $entry['source_attempt_uid'] !== $attemptUid
					|| (string) $entry['status'] !== 'posted'
					|| (string) $entry['currency'] !== $currency ) {
					continue;
				}
				foreach ( $this->innerLines( (string) $entry['entry_uid'] ) as $line ) {
					if ( (string) $line['account_code'] === $account
						&& (string) $line['direction'] === 'credit'
						&& (string) $line['subledger_type'] === $subType
						&& (string) $line['beneficiary_ref'] === $benRef ) {
						$out[] = [ 'entry_uid' => (string) $entry['entry_uid'] ];
						break 2;
					}
				}
			}
		}

		return $out;
	}

	/* ---- reflection accessors (the inner arrays are private) ---- */

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function innerRecords() {
		$prop = new \ReflectionProperty( $this->inner, 'records' );
		$prop->setAccessible( true );

		return $prop->getValue( $this->inner );
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function innerEntries() {
		$prop = new \ReflectionProperty( $this->inner, 'entries' );
		$prop->setAccessible( true );

		return $prop->getValue( $this->inner );
	}

	/**
	 * @param string $entryUid
	 * @return array<int,array<string,mixed>>
	 */
	private function innerLines( $entryUid ) {
		$prop = new \ReflectionProperty( $this->inner, 'lines' );
		$prop->setAccessible( true );
		$all = $prop->getValue( $this->inner );

		return isset( $all[ $entryUid ] ) ? array_values( $all[ $entryUid ] ) : [];
	}

	/**
	 * @param string $decimal DECIMAL(20,6)-shaped amount string.
	 * @return int Micro units (10^-6), signed.
	 */
	private function toMicro( $decimal ) {
		if ( preg_match( '/^(-?)([0-9]+)(?:\.([0-9]{1,6}))?$/', trim( $decimal ), $m ) !== 1 ) {
			throw new FinancialStorageException( 'simulator: unparseable journal amount', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$fraction = isset( $m[3] ) ? str_pad( $m[3], 6, '0' ) : '000000';

		return (int) ( $m[1] === '-' ? -1 : 1 ) * (int) ( $m[2] . $fraction );
	}

	/**
	 * @param int $micro Signed micro units.
	 * @return string DECIMAL(20,6)-shaped string.
	 */
	private function fromMicro( $micro ) {
		$sign = $micro < 0 ? '-' : '';
		$abs  = (string) abs( $micro );
		$abs  = str_pad( $abs, 7, '0', STR_PAD_LEFT );

		return $sign . substr( $abs, 0, -6 ) . '.' . substr( $abs, -6 );
	}
}
