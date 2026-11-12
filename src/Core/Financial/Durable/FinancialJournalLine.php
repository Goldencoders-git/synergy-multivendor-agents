<?php
/**
 * P7.1-B Financial Journal — immutable Journal Line value object.
 *
 * ONE line of a double-entry Journal Entry: an approved Chart of
 * Accounts code, a debit/credit direction, an exact positive canonical
 * decimal amount, and the optional beneficiary subledger identity.
 *
 * Validation is independent and SIDE-EFFECT-FREE (no database access,
 * no posting, no HTTP, no handler execution, no WordPress API):
 *
 *   - accountCode MUST exist in the closed Chart of Accounts.
 *   - direction   MUST be 'debit' or 'credit'.
 *   - amount      MUST be a positive canonical decimal STRING (exact
 *                 approved grammar, 10^-6 granularity minimum here);
 *                 the currency-specific scale/minimum rules are
 *                 enforced by FinancialJournalEntry, which owns the
 *                 currency context.
 *   - subledgerType  null or one of the four approved types:
 *                 representative | affiliate | marketer | vendor.
 *   - beneficiaryRef null or a raw string of 1-64 ASCII bytes matching
 *                 the approved pattern ^[0-9A-Za-z._:-]{1,64}$ (owner
 *                 corrective contract). BYTE-EXACT semantics: the value
 *                 is stored and compared as raw bytes (VARBINARY
 *                 strategy) — never trimmed, case-folded, re-encoded,
 *                 transliterated or normalized. A host-platform
 *                 identifier outside this contract is REJECTED; no
 *                 identifier-mapping mechanism exists here and none may
 *                 be invented.
 *
 * Subledger rules:
 *   - Only `beneficiary_payable` may carry a subledger identity.
 *   - A beneficiary reference REQUIRES a subledger type.
 *   - A `vendor` reference MUST originate from the host
 *     WooCommerce/multi-vendor platform identity (e.g. the vendor id
 *     already flowing through existing integrations). This class
 *     implements NO vendor management and duplicates no host-platform
 *     accounting — it only preserves the identity bytes.
 *
 * Instances are immutable: validated in the constructor, no setters.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialJournalLine {

	const DIRECTION_DEBIT  = 'debit';
	const DIRECTION_CREDIT = 'credit';

	const SUBLEDGER_REPRESENTATIVE = 'representative';
	const SUBLEDGER_AFFILIATE      = 'affiliate';
	const SUBLEDGER_MARKETER       = 'marketer';
	const SUBLEDGER_VENDOR         = 'vendor';

	/** Approved maximum beneficiary reference size in BYTES. */
	const MAX_BENEFICIARY_BYTES = 64;

	/**
	 * Approved beneficiary reference grammar (owner corrective contract,
	 * ASCII only): 1-64 bytes of [0-9A-Za-z._:-]. No trimming,
	 * normalization, transliteration or silent conversion is ever
	 * applied — identity comparison stays byte-exact.
	 */
	const BENEFICIARY_REF_PATTERN = '/^[0-9A-Za-z._:-]{1,64}$/';

	/** @var string Approved Chart of Accounts code. */
	private $accountCode;

	/** @var string 'debit'|'credit'. */
	private $direction;

	/** @var string Exact positive canonical decimal string. */
	private $amount;

	/** @var string|null Approved subledger type, or null. */
	private $subledgerType;

	/** @var string|null Raw beneficiary identity bytes, or null. */
	private $beneficiaryRef;

	/**
	 * @param string      $accountCode    Approved Chart of Accounts code.
	 * @param string      $direction      'debit'|'credit'.
	 * @param string      $amount         Positive canonical decimal string.
	 * @param string|null $subledgerType  Approved subledger type or null.
	 * @param string|null $beneficiaryRef Raw identity bytes (<= 64) or null.
	 */
	public function __construct( $accountCode, $direction, $amount, $subledgerType = null, $beneficiaryRef = null ) {
		if ( ! FinancialChartOfAccounts::exists( $accountCode ) ) {
			throw new \InvalidArgumentException( 'journal line requires an approved Chart of Accounts code' );
		}
		if ( ! is_string( $direction ) || ! FinancialChartOfAccounts::isSide( $direction ) ) {
			throw new \InvalidArgumentException( 'journal line direction must be debit or credit' );
		}
		if ( ! FinancialCurrencies::amountIsCanonicalPositive( $amount ) ) {
			throw new \InvalidArgumentException( 'journal line amount must be a positive canonical decimal string' );
		}
		if ( $subledgerType !== null && ( ! is_string( $subledgerType ) || ! in_array( $subledgerType, self::subledgerTypes(), true ) ) ) {
			throw new \InvalidArgumentException( 'journal line subledger type must be one of the four approved types or null' );
		}
		if ( $beneficiaryRef !== null ) {
			if ( ! is_string( $beneficiaryRef )
				|| preg_match( self::BENEFICIARY_REF_PATTERN, $beneficiaryRef ) !== 1 ) {
				throw new \InvalidArgumentException( 'journal line beneficiary reference must be 1-64 ASCII bytes matching [0-9A-Za-z._:-] or null' );
			}
		}
		if ( $subledgerType !== null && ! FinancialChartOfAccounts::allowsBeneficiarySubledger( $accountCode ) ) {
			throw new \InvalidArgumentException( 'only beneficiary_payable may carry a beneficiary subledger identity' );
		}
		if ( $beneficiaryRef !== null && $subledgerType === null ) {
			throw new \InvalidArgumentException( 'journal line beneficiary reference requires a subledger type' );
		}

		$this->accountCode    = $accountCode;
		$this->direction      = $direction;
		$this->amount         = $amount;
		$this->subledgerType  = $subledgerType;
		$this->beneficiaryRef = $beneficiaryRef;
	}

	/**
	 * The four approved subledger types (stable order).
	 *
	 * @return string[]
	 */
	public static function subledgerTypes() {
		return array(
			self::SUBLEDGER_REPRESENTATIVE,
			self::SUBLEDGER_AFFILIATE,
			self::SUBLEDGER_MARKETER,
			self::SUBLEDGER_VENDOR,
		);
	}

	/**
	 * @return string
	 */
	public function accountCode() {
		return $this->accountCode;
	}

	/**
	 * @return string
	 */
	public function direction() {
		return $this->direction;
	}

	/**
	 * @return string Exact canonical decimal string (never a float).
	 */
	public function amount() {
		return $this->amount;
	}

	/**
	 * @return string|null
	 */
	public function subledgerType() {
		return $this->subledgerType;
	}

	/**
	 * Raw bytes — BYTE-EXACT identity, never normalized.
	 *
	 * @return string|null
	 */
	public function beneficiaryRef() {
		return $this->beneficiaryRef;
	}
}
