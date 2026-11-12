<?php
/**
 * P7.1-B Financial Journal — code-owned currency and exact-amount
 * authority (approved U3 + owner I-decisions).
 *
 * Responsibilities (STRICTLY bounded):
 *
 *   - The DEFAULT currency is `IRR` with ISO-4217 exponent 2 (owner
 *     decision; no IRR↔IRT/Toman reinterpretation exists anywhere —
 *     this class implements NO conversion of any kind).
 *   - A FIXED, code-owned table of ACTIVE ISO-4217 currency codes and
 *     their minor-unit exponents. The table is closed: absence from
 *     the table = cannot be enabled (fail-closed).
 *   - The ACCEPTED currencies are the intersection of the code-owned
 *     table and the site setting `sma_financial_journal_currencies`
 *     (existing financial settings style; NO UI in this stage). When
 *     the setting is absent or yields no valid code, the DEFAULT
 *     currency is the floor.
 *   - Canonical decimal-STRING amount validation only:
 *       grammar   ^(0|[1-9][0-9]{0,13})(\.[0-9]{1,6})?$   (owner-mandated)
 *       scale     must not exceed the currency exponent
 *       minimum   at least one minor unit of the currency
 *       maximum   14 integer digits (grammar-enforced)
 *     NO floats, NO rounding, NO truncation, NO implicit conversion —
 *     amounts are exact decimal strings end to end and are validated
 *     at POSTING time only, so historical entries remain valid even if
 *     a currency is later removed from the site setting.
 *
 * The optional $setting parameter on the allowed-currency helpers keeps
 * the core logic PURE for unit tests; the WordPress read is an isolated
 * convenience (get_option — local site configuration, never a network
 * fetch).
 *
 * Pure/side-effect-free except the two clearly-marked site-setting
 * convenience reads. No database access.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialCurrencies {

	/** Default currency (owner decision). */
	const DEFAULT_CURRENCY = 'IRR';

	/** Site setting name (financial settings group; recovery/lease internals stay internal — no UI). */
	const OPTION_ALLOWED_CURRENCIES = 'sma_financial_journal_currencies';

	/** Approved canonical amount grammar (owner-mandated, verbatim). */
	const AMOUNT_GRAMMAR = '/^(0|[1-9][0-9]{0,13})(\.[0-9]{1,6})?$/';

	/** Maximum integer digits (grammar-enforced). */
	const AMOUNT_MAX_INTEGER_DIGITS = 14;

	/** Storage scale of journal amount columns: DECIMAL(20,6). */
	const AMOUNT_STORAGE_SCALE = 6;

	/**
	 * Fixed, code-owned ACTIVE ISO-4217 table: code => minor-unit exponent.
	 * Accurate as of the P7.1-B approval; code-owned means future code
	 * changes are owner decisions. Historically retired codes are absent.
	 *
	 * @var array<string,int>
	 */
	private static $activeTable = array(
		'AED' => 2, 'AFN' => 2, 'ALL' => 2, 'AMD' => 2, 'AOA' => 2, 'ARS' => 2,
		'AUD' => 2, 'AWG' => 2, 'AZN' => 2, 'BAM' => 2, 'BBD' => 2, 'BDT' => 2,
		'BGN' => 2, 'BHD' => 3, 'BIF' => 0, 'BMD' => 2, 'BND' => 2, 'BOB' => 2,
		'BRL' => 2, 'BSD' => 2, 'BTN' => 2, 'BWP' => 2, 'BYN' => 2, 'BZD' => 2,
		'CAD' => 2, 'CDF' => 2, 'CHF' => 2, 'CLP' => 0, 'CNY' => 2, 'COP' => 2,
		'CRC' => 2, 'CUP' => 2, 'CVE' => 2, 'CZK' => 2, 'DJF' => 0, 'DKK' => 2,
		'DOP' => 2, 'DZD' => 2, 'EGP' => 2, 'ERN' => 2, 'ETB' => 2, 'EUR' => 2,
		'FJD' => 2, 'FKP' => 2, 'GEL' => 2, 'GHS' => 2, 'GIP' => 2, 'GMD' => 2,
		'GNF' => 0, 'GTQ' => 2, 'GYD' => 2, 'HKD' => 2, 'HNL' => 2, 'HTG' => 2,
		'HUF' => 2, 'IDR' => 2, 'ILS' => 2, 'INR' => 2, 'IQD' => 3, 'IRR' => 2,
		'ISK' => 0, 'JMD' => 2, 'JOD' => 3, 'JPY' => 0, 'KES' => 2, 'KGS' => 2,
		'KHR' => 2, 'KMF' => 0, 'KPW' => 2, 'KRW' => 0, 'KWD' => 3, 'KYD' => 2,
		'KZT' => 2, 'LAK' => 2, 'LBP' => 2, 'LKR' => 2, 'LRD' => 2, 'LSL' => 2,
		'LYD' => 3, 'MAD' => 2, 'MDL' => 2, 'MGA' => 2, 'MKD' => 2, 'MMK' => 2,
		'MNT' => 2, 'MOP' => 2, 'MRU' => 2, 'MUR' => 2, 'MVR' => 2, 'MWK' => 2,
		'MXN' => 2, 'MYR' => 2, 'MZN' => 2, 'NAD' => 2, 'NGN' => 2, 'NIO' => 2,
		'NOK' => 2, 'NPR' => 2, 'NZD' => 2, 'OMR' => 3, 'PAB' => 2, 'PEN' => 2,
		'PGK' => 2, 'PHP' => 2, 'PKR' => 2, 'PLN' => 2, 'PYG' => 0, 'QAR' => 2,
		'RON' => 2, 'RSD' => 2, 'RUB' => 2, 'RWF' => 0, 'SAR' => 2, 'SBD' => 2,
		'SCR' => 2, 'SDG' => 2, 'SEK' => 2, 'SGD' => 2, 'SHP' => 2, 'SLE' => 2,
		'SOS' => 2, 'SRD' => 2, 'SSP' => 2, 'STN' => 2, 'SYP' => 2, 'SZL' => 2,
		'THB' => 2, 'TJS' => 2, 'TMT' => 2, 'TND' => 3, 'TOP' => 2, 'TRY' => 2,
		'TTD' => 2, 'TWD' => 2, 'TZS' => 2, 'UAH' => 2, 'UGX' => 0, 'USD' => 2, 'UYI' => 0,
		'UYU' => 2, 'UZS' => 2, 'VES' => 2, 'VND' => 0, 'VUV' => 0, 'WST' => 2,
		'XAF' => 0, 'XCD' => 2, 'XOF' => 0, 'XPF' => 0, 'YER' => 2, 'ZAR' => 2,
		'ZMW' => 2, 'ZWL' => 2,
	);

	/** Closed static authority: no instances. */
	private function __construct() {}

	/* ==================================================================
	 * Code-owned active currency table
	 * ================================================================== */

	/**
	 * Normalized canonical currency code: trimmed, uppercased, exactly
	 * three A-Z letters — or null when not well-formed.
	 *
	 * @param mixed $code
	 * @return string|null
	 */
	public static function canonicalCurrencyCode( $code ) {
		if ( ! is_string( $code ) ) {
			return null;
		}
		$code = strtoupper( trim( $code ) );

		return preg_match( '/^[A-Z]{3}$/', $code ) === 1 ? $code : null;
	}

	/**
	 * Whether the code is in the fixed code-owned ACTIVE table.
	 *
	 * @param mixed $code
	 * @return bool
	 */
	public static function isActive( $code ) {
		$code = self::canonicalCurrencyCode( $code );

		return $code !== null && isset( self::$activeTable[ $code ] );
	}

	/**
	 * ISO-4217 minor-unit exponent for an active code, else null.
	 *
	 * @param mixed $code
	 * @return int|null
	 */
	public static function exponent( $code ) {
		$code = self::canonicalCurrencyCode( $code );

		return ( $code !== null && isset( self::$activeTable[ $code ] ) ) ? self::$activeTable[ $code ] : null;
	}

	/**
	 * All active code-owned currency codes (sorted).
	 *
	 * @return string[]
	 */
	public static function activeCodes() {
		$codes = array_keys( self::$activeTable );
		sort( $codes );

		return $codes;
	}

	/**
	 * The exact decimal string of ONE minor unit of the currency
	 * ('1' for exponent 0, '0.01' for exponent 2, ...), else null.
	 *
	 * @param string $code
	 * @return string|null
	 */
	public static function oneMinorUnit( $code ) {
		$exponent = self::exponent( $code );
		if ( $exponent === null ) {
			return null;
		}
		if ( 0 === $exponent ) {
			return '1';
		}

		return '0.' . str_repeat( '0', $exponent - 1 ) . '1';
	}

	/* ==================================================================
	 * Site-configured allowed currencies (intersection, no fetching)
	 * ================================================================== */

	/**
	 * Read the site setting (WordPress options API) and normalize it
	 * WITHOUT intersecting with the code-owned table — for diagnostics.
	 *
	 * @return string[]
	 */
	public static function readSiteSetting() {
		$raw = function_exists( 'get_option' ) ? get_option( self::OPTION_ALLOWED_CURRENCIES, null ) : null;

		return self::normalizeSettingList( $raw );
	}

	/**
	 * Normalize a raw setting value: accepts an array of codes or a
	 * comma/semicolon/whitespace-separated string. Case-insensitive;
	 * duplicates removed; non-well-formed items dropped.
	 *
	 * @param mixed $raw
	 * @return string[]
	 */
	public static function normalizeSettingList( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[,\s;]+/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $item ) {
			if ( is_int( $item ) ) {
				$item = (string) $item;
			}
			if ( ! is_string( $item ) ) {
				continue;
			}
			$code = self::canonicalCurrencyCode( $item );
			if ( $code !== null && ! in_array( $code, $out, true ) ) {
				$out[] = $code;
			}
		}

		return $out;
	}

	/**
	 * ACCEPTED currencies = (normalized site setting) ∩ (code-owned
	 * active table). When $setting is null the site option is read.
	 * An absent/unparseable setting or one yielding no valid code
	 * falls back to the DEFAULT currency (the floor).
	 *
	 * @param mixed $setting Raw setting value; null reads the site option.
	 * @return string[] Sorted list of accepted currency codes.
	 */
	public static function allowedCurrencies( $setting = null ) {
		$list = ( null === $setting ) ? self::readSiteSetting() : self::normalizeSettingList( $setting );
		if ( count( $list ) === 0 ) {
			return array( self::DEFAULT_CURRENCY );
		}
		$out = array();
		foreach ( $list as $code ) {
			if ( self::isActive( $code ) ) {
				$out[] = $code;
			}
		}
		sort( $out );

		return $out;
	}

	/**
	 * @param string      $code    Currency code (normalized internally).
	 * @param mixed|null  $setting Raw setting value; null reads the site option.
	 * @return bool
	 */
	public static function isAllowed( $code, $setting = null ) {
		$code = self::canonicalCurrencyCode( $code );

		return $code !== null && in_array( $code, self::allowedCurrencies( $setting ), true );
	}

	/* ==================================================================
	 * Exact decimal-string amount validation (NO floats anywhere)
	 * ================================================================== */

	/**
	 * Currency-independent canonical check: strict string, the exact
	 * approved grammar, and strictly positive (at 10^-6 granularity —
	 * the storage scale). Currency-specific scale/minimum rules are
	 * applied by validateAmount().
	 *
	 * @param mixed $amount
	 * @return bool
	 */
	public static function amountIsCanonicalPositive( $amount ) {
		if ( ! is_string( $amount ) || preg_match( self::AMOUNT_GRAMMAR, $amount ) !== 1 ) {
			return false;
		}

		return self::minorUnitsOf( $amount, self::AMOUNT_STORAGE_SCALE ) !== '0';
	}

	/**
	 * FULL posting-time validation of one amount for one currency:
	 * strict string + approved grammar + scale not exceeding the
	 * currency exponent + at least one minor unit + grammar maximum
	 * of 14 integer digits. NO conversion of any kind is performed.
	 *
	 * @param string $currency Currency code (normalized internally).
	 * @param mixed  $amount   Candidate amount (MUST be a string).
	 * @return bool
	 */
	public static function validateAmount( $currency, $amount ) {
		$code = self::canonicalCurrencyCode( $currency );
		if ( $code === null || ! isset( self::$activeTable[ $code ] ) ) {
			return false;
		}
		if ( ! is_string( $amount ) || preg_match( self::AMOUNT_GRAMMAR, $amount ) !== 1 ) {
			return false;
		}
		$exponent = self::$activeTable[ $code ];
		$parts    = explode( '.', $amount );
		$fraction = isset( $parts[1] ) ? $parts[1] : '';
		if ( strlen( $fraction ) > $exponent ) {
			return false; // scale exceeds the currency's ISO exponent
		}

		return self::minorUnitsOf( $amount, $exponent ) !== '0'; // minimum one minor unit
	}

	/**
	 * Integer minor-units of a VALID amount for a currency (exact
	 * decimal string of digits), or null when the amount is invalid.
	 *
	 * @param string $currency
	 * @param string $amount
	 * @return string|null
	 */
	public static function amountMinorUnits( $currency, $amount ) {
		if ( ! self::validateAmount( $currency, $amount ) ) {
			return null;
		}
		$code = self::canonicalCurrencyCode( $currency );

		return self::minorUnitsOf( $amount, self::$activeTable[ $code ] );
	}

	/**
	 * Render integer minor units back to a canonical decimal string at
	 * the given exponent ('5',2 → '0.05'; '150000',2 → '1500.00').
	 *
	 * @param string   $minorUnits Digit-only string.
	 * @param int|null $exponent
	 * @return string|null
	 */
	public static function minorUnitsToCanonical( $minorUnits, $exponent ) {
		if ( ! is_string( $minorUnits ) || preg_match( '/^[0-9]+$/', $minorUnits ) !== 1
			|| ! is_int( $exponent ) || $exponent < 0 ) {
			return null;
		}
		$minor = ltrim( $minorUnits, '0' );
		if ( '' === $minor ) {
			$minor = '0';
		}
		if ( 0 === $exponent ) {
			return $minor;
		}
		$padded = str_pad( $minor, $exponent + 1, '0', STR_PAD_LEFT );
		$split  = strlen( $padded ) - $exponent;
		$int    = ltrim( substr( $padded, 0, $split ), '0' );

		return ( '' === $int ? '0' : $int ) . '.' . substr( $padded, $split );
	}

	/**
	 * Exact addition of two non-negative integer strings — pure string
	 * arithmetic (no floats, no bcmath dependency).
	 *
	 * @param string $a Digit-only string.
	 * @param string $b Digit-only string.
	 * @return string Digit-only sum (no leading zeros; '0' when zero).
	 */
	public static function addIntegerStrings( $a, $b ) {
		$a = ( is_string( $a ) && preg_match( '/^[0-9]+$/', $a ) === 1 ) ? ltrim( $a, '0' ) : '0';
		$b = ( is_string( $b ) && preg_match( '/^[0-9]+$/', $b ) === 1 ) ? ltrim( $b, '0' ) : '0';
		if ( '' === $a ) {
			$a = '0';
		}
		if ( '' === $b ) {
			$b = '0';
		}
		$i     = strlen( $a ) - 1;
		$j     = strlen( $b ) - 1;
		$carry = 0;
		$out   = '';
		while ( $i >= 0 || $j >= 0 || $carry > 0 ) {
			$x     = $i >= 0 ? ord( $a[ $i ] ) - 48 : 0;
			$y     = $j >= 0 ? ord( $b[ $j ] ) - 48 : 0;
			$sum   = $x + $y + $carry;
			$carry = $sum >= 10 ? 1 : 0;
			$out  .= chr( 48 + ( $sum % 10 ) );
			$i--;
			$j--;
		}
		$out = '' === $out ? '0' : strrev( $out );
		$out = ltrim( $out, '0' );

		return '' === $out ? '0' : $out;
	}

	/**
	 * Integer minor-units of a canonical amount at a given scale —
	 * right-pads the fraction, left-trims the result.
	 *
	 * @param string $amount Canonical amount (grammar must already hold).
	 * @param int    $scale  Target scale (<= 6).
	 * @return string Digit-only string ('0' when the amount is zero).
	 */
	private static function minorUnitsOf( $amount, $scale ) {
		$parts    = explode( '.', $amount );
		$integer  = $parts[0];
		$fraction = isset( $parts[1] ) ? $parts[1] : '';
		$fraction = str_pad( $fraction, $scale, '0' );
		$minor    = ltrim( $integer . $fraction, '0' );

		return '' === $minor ? '0' : $minor;
	}
}
