<?php
/**
 * P7.1-B Financial Journal — immutable Journal Entry value object.
 *
 * ONE balanced double-entry Journal Entry: a stable entry identity,
 * the source attempt it was posted from (reversal entries carry
 * none), one currency for the WHOLE entry, an optional memo, and the
 * immutable Journal Lines.
 *
 * Validation is independent and SIDE-EFFECT-FREE (no database access,
 * no posting, no HTTP, no handler execution, no WordPress API):
 *
 *   - entryUid       32 lowercase hex chars (the durable entry
 *                    identity; exactly-once persistence is enforced
 *                    by the DATABASE unique constraint, this VO is
 *                    the in-memory integrity gate).
 *   - sourceAttemptUid  32 lowercase hex chars, or NULL for reversal
 *                    entries (a reversal has no source attempt; its
 *                    exactly-once barrier is the reversal constraint).
 *   - currency       one active code-owned ISO-4217 currency for the
 *                    WHOLE entry (no mixed-currency entries; the code
 *                    table is code-owned, so validation never depends
 *                    on the site setting — historical entries remain
 *                    valid when a currency is later removed from
 *                    settings).
 *   - memo           null, or a non-empty string of at most 190
 *                    CHARACTERS.
 *   - lines          2..64 FinancialJournalLine instances; every line
 *                    amount must satisfy the FULL currency rules
 *                    (canonical grammar, scale <= currency exponent,
 *                    at least one minor unit); at least one debit AND
 *                    one credit line; debit total EXACTLY equal to
 *                    credit total — string arithmetic on integer
 *                    minor units only (NO floats, NO rounding, NO
 *                    truncation).
 *
 * Instances are immutable: validated in the constructor, no setters.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialJournalEntry {

	const MIN_LINES = 2;

	/** Approved maximum lines per entry (owner decision I4). */
	const MAX_LINES = 64;

	/** Approved maximum memo length in characters (owner decision I4). */
	const MAX_MEMO_CHARS = 190;

	/** @var string 32 lowercase hex chars. */
	private $entryUid;

	/** @var string|null 32 lowercase hex chars, or null for reversal entries. */
	private $sourceAttemptUid;

	/** @var string Active code-owned ISO-4217 currency code. */
	private $currency;

	/** @var string|null */
	private $memo;

	/** @var FinancialJournalLine[] */
	private $lines;

	/**
	 * @param string                     $entryUid         32-hex entry identity.
	 * @param string|null                $sourceAttemptUid 32-hex source attempt uid, or null for reversal entries.
	 * @param string                     $currency         Active code-owned ISO-4217 code.
	 * @param string|null                $memo             At most 190 characters, or null.
	 * @param FinancialJournalLine[]     $lines            2..64 immutable lines.
	 */
	public function __construct( $entryUid, $sourceAttemptUid, $currency, $memo, array $lines ) {
		if ( ! is_string( $entryUid ) || preg_match( '/^[a-f0-9]{32}$/', $entryUid ) !== 1 ) {
			throw new \InvalidArgumentException( 'journal entry uid must be a 32-char lowercase hex identity' );
		}
		if ( $sourceAttemptUid !== null
			&& ( ! is_string( $sourceAttemptUid ) || preg_match( '/^[a-f0-9]{32}$/', $sourceAttemptUid ) !== 1 ) ) {
			throw new \InvalidArgumentException( 'journal entry source attempt uid must be a 32-char lowercase hex identity or null (reversal entries carry no source attempt)' );
		}
		if ( ! FinancialCurrencies::isActive( $currency ) ) {
			throw new \InvalidArgumentException( 'journal entry currency must be an active code-owned ISO-4217 currency' );
		}
		if ( $memo !== null
			&& ( ! is_string( $memo ) || $memo === '' || self::charCount( $memo ) > self::MAX_MEMO_CHARS ) ) {
			throw new \InvalidArgumentException( 'journal entry memo must be a non-empty string of at most 190 characters or null' );
		}
		if ( count( $lines ) < self::MIN_LINES || count( $lines ) > self::MAX_LINES ) {
			throw new \InvalidArgumentException( 'journal entry requires between 2 and 64 lines' );
		}

		$normLines  = array_values( $lines );
		$debitMinor = '0';
		$creditMinor = '0';
		$hasDebit   = false;
		$hasCredit  = false;
		foreach ( $normLines as $line ) {
			if ( ! $line instanceof FinancialJournalLine ) {
				throw new \InvalidArgumentException( 'journal entry lines must be FinancialJournalLine instances' );
			}
			if ( ! FinancialCurrencies::validateAmount( $currency, $line->amount() ) ) {
				throw new \InvalidArgumentException( 'journal entry line amount violates the canonical grammar, the currency exponent or the minimum minor unit' );
			}
			$minor = FinancialCurrencies::amountMinorUnits( $currency, $line->amount() );
			if ( FinancialJournalLine::DIRECTION_DEBIT === $line->direction() ) {
				$hasDebit   = true;
				$debitMinor = FinancialCurrencies::addIntegerStrings( $debitMinor, $minor );
			} else {
				$hasCredit   = true;
				$creditMinor = FinancialCurrencies::addIntegerStrings( $creditMinor, $minor );
			}
		}
		if ( ! $hasDebit || ! $hasCredit ) {
			throw new \InvalidArgumentException( 'journal entry must contain at least one debit line and at least one credit line' );
		}
		if ( $debitMinor !== $creditMinor ) {
			throw new \InvalidArgumentException( 'journal entry debit/credit totals are not exactly equal' );
		}

		$this->entryUid         = $entryUid;
		$this->sourceAttemptUid = $sourceAttemptUid;
		$this->currency         = FinancialCurrencies::canonicalCurrencyCode( $currency );
		$this->memo             = $memo;
		$this->lines            = $normLines;
	}

	/**
	 * Character count with a conservative byte fallback when the
	 * mbstring extension is unavailable (bytes >= characters for
	 * UTF-8, so the 190-character cap is never exceeded by fallback).
	 *
	 * @param string $text
	 * @return int
	 */
	private static function charCount( $text ) {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * @return string 32 lowercase hex chars.
	 */
	public function entryUid() {
		return $this->entryUid;
	}

	/**
	 * @return string|null Null for reversal entries.
	 */
	public function sourceAttemptUid() {
		return $this->sourceAttemptUid;
	}

	/**
	 * @return string
	 */
	public function currency() {
		return $this->currency;
	}

	/**
	 * @return string|null
	 */
	public function memo() {
		return $this->memo;
	}

	/**
	 * Immutable lines (indices normalized 0-based).
	 *
	 * @return FinancialJournalLine[]
	 */
	public function lines() {
		return $this->lines;
	}

	/**
	 * @return int
	 */
	public function lineCount() {
		return count( $this->lines );
	}

	/**
	 * Exact canonical decimal total of the debit lines at the
	 * currency's exponent scale.
	 *
	 * @return string
	 */
	public function debitTotal() {
		return $this->totalForSide( FinancialJournalLine::DIRECTION_DEBIT );
	}

	/**
	 * Exact canonical decimal total of the credit lines at the
	 * currency's exponent scale.
	 *
	 * @return string
	 */
	public function creditTotal() {
		return $this->totalForSide( FinancialJournalLine::DIRECTION_CREDIT );
	}

	/**
	 * @param string $side
	 * @return string Canonical decimal string.
	 */
	private function totalForSide( $side ) {
		$total = '0';
		foreach ( $this->lines as $line ) {
			if ( $side !== $line->direction() ) {
				continue;
			}
			$minor = FinancialCurrencies::amountMinorUnits( $this->currency, $line->amount() );
			$total = FinancialCurrencies::addIntegerStrings( $total, $minor );
		}

		return FinancialCurrencies::minorUnitsToCanonical( $total, FinancialCurrencies::exponent( $this->currency ) );
	}
}
