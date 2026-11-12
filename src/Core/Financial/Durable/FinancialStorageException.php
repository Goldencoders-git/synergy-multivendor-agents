<?php
/**
 * Typed storage failure for the P7.1-A durable financial ledger.
 *
 * Carries the OUTCOME classification the engine needs to behave safely:
 *
 *  definite  — the statement never completed (or the transaction was
 *              rolled back server-side); durable state is unchanged.
 *  ambiguous — the COMMIT was sent and its response was not observed
 *              (connection loss mid-commit, process death at the
 *              boundary). The caller must reconcile; it may NEVER
 *              assume success or failure.
 *
 * The engine translates definite failures into structured results and
 * ambiguous outcomes into the reconciliation protocol. No outcome class
 * is silently retried beyond the SQL-only retry policy.
 *
 * NOT final: FinancialClaimConflictException (the typed 1062-family
 * claim conflict) specializes this exception so reclaim/claim races
 * stay distinguishable from generic definite storage failures.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

class FinancialStorageException extends \RuntimeException {

	const OUTCOME_DEFINITE  = 'definite';
	const OUTCOME_AMBIGUOUS = 'ambiguous';

	/** @var string One of the OUTCOME_* constants. */
	private $outcome;

	/**
	 * @param string          $message  Operator-safe description (never
	 *                                  carries record payloads — scrub
	 *                                  policy of 'core.financial').
	 * @param string          $outcome  OUTCOME_DEFINITE | OUTCOME_AMBIGUOUS.
	 * @param int             $code
	 * @param \Throwable|null $previous
	 */
	public function __construct( $message, $outcome, $code = 0, $previous = null ) {
		if ( $outcome !== self::OUTCOME_DEFINITE && $outcome !== self::OUTCOME_AMBIGUOUS ) {
			throw new \LogicException( 'storage failure outcome must be definite or ambiguous' );
		}
		parent::__construct( (string) $message, (int) $code, $previous );
		$this->outcome = (string) $outcome;
	}

	/**
	 * @return string OUTCOME_DEFINITE | OUTCOME_AMBIGUOUS.
	 */
	public function outcome() {
		return $this->outcome;
	}
}
