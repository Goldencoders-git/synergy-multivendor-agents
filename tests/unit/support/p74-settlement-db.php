<?php
/**
 * P7.4 test support — settlement durable-db bridge over the Journal
 * contract simulator (composition over the NEVER-modified P7.3
 * bridge).
 *
 * The P7.3 bridge (p73-settlement-db.php, never modified) intercepts
 * the settlement registration-posting verification with a hardcoded
 * CREDIT direction (the P7.1-B registration rule). The P7.4 payout
 * posting proof asks the SAME query shape but with a DEBIT direction
 * (the payout debits beneficiary_payable), discriminated by the
 * leading payout_posting_check discriminator comment.
 *
 * This bridge COMPOSES a P73SettlementDb (it is final by design) and
 * intercepts ONLY the discriminated payout shape before delegating
 * every other statement verbatim to the parent — leases, balances and
 * the registration proof behave exactly as in P7.3 (the parent's
 * static shared lock registry stays the ONE "server").
 *
 * THE SIMULATOR IS NOT MYSQL (the standing P7.3/P7.4 limitation).
 *
 * @package SMA\Tests\Unit
 */

use SMA\Core\Financial\Durable\FinancialDbInterface;

final class P74SettlementDb implements FinancialDbInterface {

	/** @var P73SettlementDb The composed P7.3 bridge (delegation target). */
	private $parent;

	/**
	 * @param FinancialDbInterface $inner The engine-side simulator handle.
	 */
	public function __construct( $inner ) {
		$this->parent = new P73SettlementDb( $inner );
	}

	/**
	 * @param string                $sql
	 * @param array<int,scalar|int> $params
	 * @return array<int,array<string,mixed>>
	 */
	public function query( $sql, array $params = array() ) {
		if ( strpos( $sql, '/* payout_posting_check */' ) === 0 ) {
			return $this->payoutPostingVerification( $params );
		}

		return $this->parent->query( $sql, $params );
	}

	/**
	 * @param string                $sql
	 * @param array<int,scalar|int> $params
	 * @return int
	 */
	public function exec( $sql, array $params = array() ) {
		return $this->parent->exec( $sql, $params );
	}

	/** @return void */
	public function begin() {
		$this->parent->begin();
	}

	/** @return void */
	public function commit() {
		$this->parent->commit();
	}

	/** @return void */
	public function rollBack() {
		$this->parent->rollBack();
	}

	/** @return string */
	public function prefix() {
		return $this->parent->prefix();
	}

	/** @return bool */
	public function transactionInventoryProbe() {
		return $this->parent->transactionInventoryProbe();
	}

	/** @return int */
	public function openTransactionsCount() {
		return $this->parent->openTransactionsCount();
	}

	/**
	 * Connection-loss recovery: reconnects the composed parent's
	 * session (its locks die with the connection, per the contract).
	 *
	 * @return bool
	 */
	public function reconnect() {
		return $this->parent->reconnect();
	}

	/**
	 * The committed payout record (key settle_intent_<batch>) + posted
	 * entry + beneficiary_payable DEBIT line for ONE beneficiary.
	 *
	 * @param array $params key, currency, account, subledgerType, beneficiaryRef.
	 * @return array<int,array<string,mixed>>
	 */
	private function payoutPostingVerification( array $params ) {
		$key      = (string) $params[0];
		$currency = (string) $params[1];
		$account  = (string) $params[2];
		$subType  = (string) $params[3];
		$benRef   = (string) $params[4];

		$prop = new \ReflectionProperty( $this->innerDb(), 'records' );
		$prop->setAccessible( true );
		$records = $prop->getValue( $this->innerDb() );

		$out = [];
		foreach ( $records as $record ) {
			if ( (string) $record['idempotency_key'] !== $key || (string) $record['status'] !== 'committed' ) {
				continue;
			}
			$attemptUid = (string) $record['attempt_uid'];

			$prop = new \ReflectionProperty( $this->innerDb(), 'entries' );
			$prop->setAccessible( true );
			$entries = $prop->getValue( $this->innerDb() );

			foreach ( $entries as $entry ) {
				if ( (string) $entry['source_attempt_uid'] !== $attemptUid
					|| (string) $entry['status'] !== 'posted'
					|| (string) $entry['currency'] !== $currency ) {
					continue;
				}

				$prop = new \ReflectionProperty( $this->innerDb(), 'lines' );
				$prop->setAccessible( true );
				$all  = $prop->getValue( $this->innerDb() );
				$lines = isset( $all[ (string) $entry['entry_uid'] ] ) ? array_values( $all[ (string) $entry['entry_uid'] ] ) : [];

				foreach ( $lines as $line ) {
					if ( (string) $line['account_code'] === $account
						&& (string) $line['direction'] === 'debit'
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

	/**
	 * The inner simulator handle held by the composed parent (private
	 * in the parent; reflection is the established test-support
	 * observability pattern here).
	 *
	 * @return object
	 */
	private function innerDb() {
		$prop = new \ReflectionProperty( 'P73SettlementDb', 'inner' );
		$prop->setAccessible( true );

		return $prop->getValue( $this->parent );
	}
}
