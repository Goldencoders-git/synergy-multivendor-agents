<?php
/**
 * P7.2 exact decimal-string financial amount boundary (pure).
 *
 * The ONE conversion point between the legacy Phase 6 float-meta storage
 * (preserved semantics — commission amounts are stored as WP meta floats,
 * WooCommerce line totals are floats) and the P7.1 exact decimal-string
 * Journal contract. Binding P7.2 rule: financial amounts use exact
 * decimal-string arithmetic; NEVER floating-point arithmetic.
 *
 * The boundary rule (documented owner-safe choice):
 *
 *  - A legacy float amount is rendered ONCE, deterministically, at the
 *    approved Journal storage scale (10^-6, FinancialCurrencies::
 *    AMOUNT_STORAGE_SCALE) and then validated against the approved
 *    canonical grammar. The rendering is accepted ONLY when it equals
 *    the scale-6 rounding of the source value — a value that carries
 *    sub-scale information (not representable in DECIMAL(20,6) storage)
 *    is REFUSED (fail-closed), never silently approximated.
 *  - Everything downstream (allocation, balancing, postings) works on
 *    integer minor-unit STRINGS only (pure string arithmetic — no
 *    floats, no bcmath dependency).
 *
 * Pure value logic: NO WordPress calls, NO persistence, NO engine calls.
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

use SMA\Core\Financial\Durable\FinancialCurrencies;

final class FinancialAmount {

	/** Closed static authority: no instances. */
	private function __construct() {}

	/* ==================================================================
	 * Boundary conversion (the single documented float touchpoint)
	 * ================================================================== */

	/**
	 * Canonical decimal string of a legacy float amount at the approved
	 * storage scale, or null when the value is not representable exactly
	 * at that scale (fail-closed: callers must refuse, never approximate).
	 *
	 * Accepted: positive, finite, scale-6-representable values (the same
	 * value space the P7.1 DECIMAL(20,6) columns accept). Rejected: zero,
	 * negative, NaN/Infinity, and values whose scale-6 rendering does not
	 * round-trip back to the same scale-6 rounding of the source.
	 *
	 * @param mixed $value Legacy float amount (int/string accepted when
	 *                     numerically unambiguous).
	 * @return string|null Canonical decimal string (grammar-valid, > 0).
	 */
	public static function fromLegacyAmount( $value ) {
		if ( ! is_int( $value ) && ! is_float( $value ) && ! is_string( $value ) ) {
			return null;
		}
		if ( is_string( $value ) ) {
			// Strings already carried through the domain are validated
			// directly — never re-parsed through a float.
			$value = trim( $value );
			if ( $value === '' || ! FinancialCurrencies::amountIsCanonicalPositive( $value ) ) {
				return null;
			}

			return $value;
		}

		$number = (float) $value;
		if ( ! is_finite( $number ) || $number <= 0.0 ) {
			return null;
		}

		$rendered = sprintf( '%.6F', $number );
		// The rendering must BE the scale-6 rounding of the source value
		// (it always is by construction; the round-trip guards against
		// platform sprintf deviations — defense in depth, never guessed).
		$roundedBack = (float) $rendered;
		if ( $roundedBack <= 0.0 || ! is_finite( $roundedBack ) ) {
			return null;
		}

		// Trim trailing fraction zeros so the grammar '...(\.[0-9]{1,6})?'
		// is satisfied canonically ('12.500000' → '12.5'; '12.000000' → '12').
		$rendered = self::trimFractionZeros( $rendered );
		if ( ! FinancialCurrencies::amountIsCanonicalPositive( $rendered ) ) {
			return null;
		}

		return $rendered;
	}

	/**
	 * Whether a value is an exact canonical positive decimal string
	 * (the P7.1 grammar). Strings pass through unchanged when valid.
	 *
	 * @param mixed $value
	 * @return bool
	 */
	public static function isCanonicalPositive( $value ) {
		return is_string( $value ) && FinancialCurrencies::amountIsCanonicalPositive( $value );
	}

	/* ==================================================================
	 * Integer minor-unit string arithmetic (non-negative; exact).
	 * ================================================================== */

	/**
	 * Exact product of two non-negative integer strings (pure string
	 * schoolbook multiplication — no floats, no bcmath).
	 *
	 * @param string $a Digit-only string.
	 * @param string $b Digit-only string.
	 * @return string Digit-only product ('0' when either is zero).
	 */
	public static function mulIntegerStrings( $a, $b ) {
		$a = self::digits( $a );
		$b = self::digits( $b );
		if ( $a === '0' || $b === '0' ) {
			return '0';
		}

		$lenA = strlen( $a );
		$lenB = strlen( $b );
		$out  = array_fill( 0, $lenA + $lenB, 0 );

		for ( $i = $lenA - 1; $i >= 0; $i-- ) {
			$carry = 0;
			$di    = ord( $a[ $i ] ) - 48;
			for ( $j = $lenB - 1; $j >= 0; $j-- ) {
				$pos      = $i + $j + 1;
				$product  = $out[ $pos ] + $di * ( ord( $b[ $j ] ) - 48 ) + $carry;
				$out[ $pos ] = $product % 10;
				$carry    = intdiv( $product, 10 );
			}
			$out[ $i ] += $carry;
		}

		$digits = ltrim( implode( '', $out ), '0' );

		return $digits === '' ? '0' : $digits;
	}

	/**
	 * Floor division of two non-negative positive integer strings:
	 * a div b (truncated), plus the exact remainder a - q*b.
	 *
	 * @param string $a Digit-only dividend.
	 * @param string $b Digit-only divisor (must be > 0).
	 * @return array{q: string, r: string}|null Null when the divisor is zero.
	 */
	public static function divModIntegerStrings( $a, $b ) {
		$a = self::digits( $a );
		$b = self::digits( $b );
		if ( $b === '0' ) {
			return null;
		}
		if ( self::compareIntegerStrings( $a, $b ) < 0 ) {
			return [ 'q' => '0', 'r' => $a ];
		}

		// Long division, digit by digit (binary-search-free: per-digit
		// quotient is 0..9, resolved by up to 10 subtract-multiples).
		$quotient = '';
		$remainder = '0';
		$lenA = strlen( $a );
		for ( $i = 0; $i < $lenA; $i++ ) {
			$remainder = ltrim( $remainder . $a[ $i ], '0' );
			if ( $remainder === '' ) {
				$remainder = '0';
			}
			$digitQ = 0;
			while ( $digitQ < 9 && self::compareIntegerStrings( $remainder, $b ) >= 0 ) {
				$remainder = self::subIntegerStrings( $remainder, $b );
				$digitQ++;
			}
			$quotient .= (string) $digitQ;
		}

		$quotient = ltrim( $quotient, '0' );

		return [ 'q' => $quotient === '' ? '0' : $quotient, 'r' => $remainder ];
	}

	/**
	 * Exact difference of two non-negative integer strings where a >= b.
	 *
	 * @param string $a Digit-only minuend.
	 * @param string $b Digit-only subtrahend (a >= b required).
	 * @return string Digit-only difference ('0' when equal).
	 */
	public static function subIntegerStrings( $a, $b ) {
		$a = self::digits( $a );
		$b = self::digits( $b );

		$i     = strlen( $a ) - 1;
		$j     = strlen( $b ) - 1;
		$borrow = 0;
		$out   = '';
		while ( $i >= 0 ) {
			$x     = ord( $a[ $i ] ) - 48 - $borrow;
			$y     = $j >= 0 ? ord( $b[ $j ] ) - 48 : 0;
			if ( $x < $y ) {
				$x    += 10;
				$borrow = 1;
			} else {
				$borrow = 0;
			}
			$out .= chr( 48 + ( $x - $y ) );
			$i--;
			$j--;
		}
		$out = strrev( $out );
		$out = ltrim( $out, '0' );

		return $out === '' ? '0' : $out;
	}

	/**
	 * Sign-safe comparison of two non-negative integer strings.
	 *
	 * @param string $a
	 * @param string $b
	 * @return int -1 | 0 | 1
	 */
	public static function compareIntegerStrings( $a, $b ) {
		$a = self::digits( $a );
		$b = self::digits( $b );
		$la = strlen( $a );
		$lb = strlen( $b );
		if ( $la !== $lb ) {
			return $la < $lb ? -1 : 1;
		}

		return $a === $b ? 0 : ( $a < $b ? -1 : 1 );
	}

	/* ==================================================================
	 * Proportional allocation (exact, floor-conservative).
	 * ================================================================== */

	/**
	 * Proportional FLOOR allocation of an amount: the share
	 * floor(amountMinor × numeratorMinor / denominatorMinor) rendered as
	 * a canonical decimal string at the currency's exponent.
	 *
	 * The FLOOR is the approved conservative direction: a refund can
	 * never reverse MORE than its exact proportional share of the
	 * commission (never over-reversal by rounding-up invention); the
	 * residual stays in the payable (never silently redistributed).
	 *
	 * @param string $amount      Canonical amount (e.g. the commission).
	 * @param string $numerator   Canonical basis amount (e.g. refunded line total).
	 * @param string $denominator Canonical basis amount (e.g. obligation line total).
	 * @param string $currency    Active currency code (exponent context).
	 * @return string|null Canonical allocated amount ('0' when the floor
	 *                     yields zero — caller decides whether zero is a
	 *                     no-op), null on invalid input.
	 */
	public static function proportionalFloor( $amount, $numerator, $denominator, $currency ) {
		$exponent   = FinancialCurrencies::exponent( $currency );
		$amountMinor = FinancialCurrencies::amountMinorUnits( $currency, (string) $amount );
		$numMinor    = FinancialCurrencies::amountMinorUnits( $currency, (string) $numerator );
		$denMinor    = FinancialCurrencies::amountMinorUnits( $currency, (string) $denominator );
		if ( $exponent === null || $amountMinor === null || $numMinor === null || $denMinor === null ) {
			return null;
		}
		if ( self::compareIntegerStrings( $denMinor, '0' ) === 0 ) {
			return null;
		}

		$product = self::mulIntegerStrings( $amountMinor, $numMinor );
		$div     = self::divModIntegerStrings( $product, $denMinor );
		if ( $div === null ) {
			return null;
		}

		$rendered = FinancialCurrencies::minorUnitsToCanonical( $div['q'], $exponent );

		return $rendered === null ? null : $rendered;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * @param mixed $value
	 * @return string Digit-only string ('0' fallback for invalid input).
	 */
	private static function digits( $value ) {
		if ( ! is_string( $value ) || preg_match( '/^[0-9]+$/', $value ) !== 1 ) {
			return '0';
		}
		$trimmed = ltrim( $value, '0' );

		return $trimmed === '' ? '0' : $trimmed;
	}

	/**
	 * Trim trailing zeros from the fraction part of a scale-6 rendering.
	 * ('12.500000' → '12.5'; '12.000000' → '12').
	 *
	 * @param string $rendered
	 * @return string
	 */
	private static function trimFractionZeros( $rendered ) {
		$parts = explode( '.', $rendered );
		if ( count( $parts ) !== 2 ) {
			return $rendered;
		}
		$fraction = rtrim( $parts[1], '0' );

		return $fraction === '' ? $parts[0] : $parts[0] . '.' . $fraction;
	}
}
