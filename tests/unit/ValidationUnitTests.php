<?php
/**
 * Unit tests: strict ID parsing and price validation (production code).
 *
 * These tests exercise the REAL production implementations in
 * SMA\Management\UpdateProductApi::parse_product_id() / ::normalize_price()
 * and SMA\Management\UpdateProductByBotApi::parse_product_id() — no test-only
 * copy of the logic exists anywhere. Private methods are invoked via
 * ReflectionMethod; instances are constructed through the real constructor
 * after SMA\Tests\bootstrap-wp-stubs loaded (tests/unit/run.php).
 *
 * Scope boundary (documented in docs/testing/architecture.md):
 *  - The sale-price omitted/empty/valid tri-state and the sale <= regular
 *    consistency rule live inside UpdateProductApi::get_items() and need a
 *    live WooCommerce product object; they are covered by the integration
 *    suite (tests/integration/RestSecurityTest.php), not here.
 *  - By deliberate design, normalize_price() uses WooCommerce's configured
 *    separators only when wc_get_price_{decimal,thousand}_separator() exist.
 *    The runner injects configurable simulation functions so the site-locale
 *    branches of the PRODUCTION implementation are exercised without a
 *    WordPress install (see run.php, "WooCommerce separator simulation").
 *
 * Catalogue (aligned with the Phase 1.1 API contract):
 *  - IDs: valid positive ints; leading zeros; whitespace trimming; negative,
 *    zero, decimal/float, malformed, scientific notation, +sign, arrays,
 *    objects, booleans, null; 64-bit overflow clamping (downstream the
 *    handler answers 404 because wc_get_product() finds nothing).
 *  - Prices: plain, decimal (site-locale aware), grouped thousands; zero;
 *    reject negatives, signs, scientific notation, letters, mixed garbage,
 *    trailing separators, broken grouping (non-3-digit groups), spaces,
 *    Unicode digits, arrays/objects/booleans/null; both empty and identical
 *    separator configurations fall back to '.' / ',' safely; since the
 *    Phase 1.5 R.EXT-1 remediation, overflow strings (309+ total digits,
 *    both routes) saturating to non-finite floats are rejected while the
 *    finite 308-digit boundary stays accepted (1.0E+308).
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Management\UpdateProductApi;
use SMA\Management\UpdateProductByBotApi;

/**
 * Validation unit tests.
 */
final class ValidationUnitTests {

    /**
     * Production instance under test (lazy).
     *
     * @var UpdateProductApi
     */
    private static $api;

    /**
     * Production instance under test (bot variant, lazy).
     *
     * @var UpdateProductByBotApi
     */
    private static $bot;

    /**
     * Change the simulated site separators. Switches which production branch
     * of normalize_price() is exercised; production code is never touched.
     *
     * @param string $dec      Decimal separator as a WooCommerce site would be configured.
     * @param string $thousand Thousands separator likewise.
     * @return void
     */
    private static function seps( $dec, $thousand ) {
        $GLOBALS['sma_test_wc_dec_sep']      = $dec;
        $GLOBALS['sma_test_wc_thousand_sep'] = $thousand;
    }

    /**
     * Instance of the production API class (constructor runs for real).
     *
     * @return UpdateProductApi
     */
    private static function api() {
        if ( null === self::$api ) {
            self::$api = new UpdateProductApi();
        }
        return self::$api;
    }

    /**
     * Instance of the production bot API class.
     *
     * @return UpdateProductByBotApi
     */
    private static function bot() {
        if ( null === self::$bot ) {
            self::$bot = new UpdateProductByBotApi();
        }
        return self::$bot;
    }

    /**
     * Invoke a private method on a production instance via reflection.
     *
     * @param object $target Production instance.
     * @param string $method Private method name.
     * @param mixed  ...$args Raw arguments exactly as the REST layer would pass them.
     * @return mixed
     */
    private static function call( $target, $method, ...$args ) {
        $ref = new \ReflectionMethod( $target, $method );
        $ref->setAccessible( true );
        return $ref->invoke( $target, ...$args );
    }

    /**
     * Strict equality assertion (===).
     *
     * @param mixed  $expected Expected value.
     * @param mixed  $actual   Actual value.
     * @param string $message  Failure context.
     * @return void
     */
    private static function same( $expected, $actual, $message ) {
        if ( $expected !== $actual ) {
            throw new \RuntimeException(
                sprintf(
                    "%s\n  expected : %s\n  actual   : %s",
                    $message,
                    var_export( $expected, true ),
                    var_export( $actual, true )
                )
            );
        }
    }

    /* ---------------------------------------------------------------------
     * ID parsing — SMA\Management\UpdateProductApi::parse_product_id()
     * ------------------------------------------------------------------- */

    /**
     * Valid positive integer ids are kept verbatim.
     */
    public function testProductIdKeepsValidPositiveIntegers() {
        foreach ( array(
            array( 5, 5 ),
            array( '5', 5 ),
            array( 12, 12 ),
            array( PHP_INT_MAX, PHP_INT_MAX ),
        ) as $case ) {
            self::same(
                $case[1],
                self::call( self::api(), 'parse_product_id', $case[0] ),
                'UpdateProductApi::parse_product_id must accept ' . var_export( $case[0], true )
            );
        }
    }

    /**
     * Leading zeros and surrounding whitespace normalise to the numeric id:
     * idempotent, cannot reach a different product than the digits say.
     */
    public function testProductIdNormalisesLeadingZerosAndWhitespace() {
        self::same( 5, self::call( self::api(), 'parse_product_id', '005' ), 'leading zeros' );
        self::same( 5, self::call( self::api(), 'parse_product_id', '  5  ' ), 'whitespace' );
        self::same( 70, self::call( self::api(), 'parse_product_id', "\t70\n" ), 'tabs/newlines' );
        self::same( 5, self::call( self::api(), 'parse_product_id', "\n5\n" ), 'surrounding newlines' );
    }

    /**
     * Negative, zero and decimal inputs are rejected with 0 (invalid input),
     * never coerced into a positive id.
     */
    public function testProductIdRejectsNegativeZeroDecimal() {
        foreach ( array( -5, '-5', 0, '0', '5.5', 5.5, '+5', '-0' ) as $raw ) {
            self::same( 0, self::call( self::api(), 'parse_product_id', $raw ),
                'UpdateProductApi::parse_product_id must reject ' . var_export( $raw, true ) );
        }
    }

    /**
     * Malformed strings and scientific notation never become ids.
     */
    public function testProductIdRejectsMalformedAndScientific() {
        foreach ( array( '', '   ', '1e5', '1E5', 'abc', '5abc', "5\n5", '٥', '0x10', '5,5' ) as $raw ) {
            self::same( 0, self::call( self::api(), 'parse_product_id', $raw ),
                'UpdateProductApi::parse_product_id must reject ' . var_export( $raw, true ) );
        }
    }

    /**
     * Structured types are rejected before any string cast can smuggle a
     * value through (e.g. array(5) must not become 5, true must not become 1).
     */
    public function testProductIdRejectsStructuredTypes() {
        $obj      = new \stdClass();
        $obj->id  = 5;
        $resource = tmpfile();
        foreach ( array( array( 5 ), array( '5' => 'x' ), $obj, true, false ) as $raw ) {
            self::same( 0, self::call( self::api(), 'parse_product_id', $raw ),
                'UpdateProductApi::parse_product_id must reject structured input ' . gettype( $raw ) );
        }
        fclose( $resource );
    }

    /**
     * 64-bit overflow clamping: any oversized digit string saturates to
     * PHP_INT_MAX (defined behavior on 7.4 and 8.2). No product can carry that
     * id, so the REST handler reliably answers 404 — asserted at API level in
     * tests/integration. Here we pin the parser's actual production result.
     */
    public function testProductIdOverflowClampsToMaxInt() {
        self::same(
            PHP_INT_MAX,
            self::call( self::api(), 'parse_product_id', '999999999999999999999999999' ),
            'overflow digit string must clamp, not wrap'
        );
        self::same(
            PHP_INT_MAX,
            self::call( self::api(), 'parse_product_id', '9223372036854775808' ),
            'PHP_INT_MAX + 1 must clamp to PHP_INT_MAX'
        );
    }

    /* ---------------------------------------------------------------------
     * ID parsing — SMA\Management\UpdateProductByBotApi::parse_product_id()
     * (own hardened copy with an explicit is_null() guard)
     * ------------------------------------------------------------------- */

    /**
     * The bot endpoint's parser mirrors the same semantics (incl. null).
     */
    public function testBotProductIdMatchesUpdateProductApiSemantics() {
        $cases = array(
            array( 5, 5 ),
            array( '5', 5 ),
            array( '005', 5 ),
            array( 0, 0 ),
            array( '-5', 0 ),
            array( '5.5', 0 ),
            array( true, 0 ),
            array( null, 0 ),
            array( array( 5 ), 0 ),
            array( '1e5', 0 ),
            array( '999999999999999999999999999', PHP_INT_MAX ),
        );
        foreach ( $cases as $case ) {
            self::same(
                $case[1],
                self::call( self::bot(), 'parse_product_id', $case[0] ),
                'UpdateProductByBotApi::parse_product_id must map ' . var_export( $case[0], true ) . ' to ' . var_export( $case[1], true )
            );
        }
    }

    /* ---------------------------------------------------------------------
     * Price validation — SMA\Management\UpdateProductApi::normalize_price()
     * ------------------------------------------------------------------- */

    /**
     * Default site locale (decimal '.', thousands ',') accepted forms.
     */
    public function testNormalizePriceAcceptsValidDefaultLocale() {
        self::seps( '.', ',' );
        $api = self::api();
        foreach ( array(
            array( '1000', 1000.0 ),
            array( '1000.5', 1000.5 ),
            array( '12.34', 12.34 ),
            array( '0', 0.0 ),
            array( '  5  ', 5.0 ),
            array( '1,234.56', 1234.56 ),
            array( '1,234', 1234.0 ),
            array( '1,234,567', 1234567.0 ),
            array( '12,345.67', 12345.67 ),
            array( 1000, 1000.0 ),
            array( 5.75, 5.75 ),
        ) as $case ) {
            self::same( $case[1], self::call( $api, 'normalize_price', $case[0] ),
                'normalize_price must accept ' . var_export( $case[0], true ) . ' under default locale' );
        }
    }

    /**
     * Default locale rejected forms: nothing malformed can silently become a
     * different price.
     */
    public function testNormalizePriceRejectsInvalidDefaultLocale() {
        self::seps( '.', ',' );
        $api = self::api();
        foreach ( array(
            '',
            '   ',
            '-5',
            '+5',
            '1e5',
            '1E5',
            '12abc34',
            '12.',
            '.5',
            '12,34',        // non-3-digit group
            '1,23',
            '1,234,5678',   // broken tail group
            ' 1 234',       // space separator not configured
            '0x10',
            '٥',
            true,
            false,
            null,
            array( 12 ),
            (object) array( 'p' => 12 ),
        ) as $raw ) {
            self::same( false, self::call( $api, 'normalize_price', $raw ),
                'normalize_price must reject ' . var_export( $raw, true ) . ' under default locale' );
        }
        // The scientific-notation float form arriving as a float must still
        // be strictly numeric, never reinterpreted.
        self::same( false, self::call( $api, 'normalize_price', '50.0E+10' ),
            'normalize_price must reject scientific notation strings' );
        // A raw resource (not a string/int/float/bool/null/array/object) is
        // caught by the string-cast charset check — never coerced.
        $res = tmpfile();
        self::same( false, self::call( $api, 'normalize_price', $res ),
            'normalize_price must reject resource input' );
        fclose( $res );
    }

    /**
     * Zero price is a valid explicit price (store semantics decide what a
     * free/temp product means — out of scope here, but no 400).
     */
    public function testNormalizePriceKeepConsistencyBoundaryZero() {
        self::seps( '.', ',' );
        $api = self::api();
        self::same( 0.0, self::call( $api, 'normalize_price', '0' ), "zero price is valid" );
        self::same( 0.0, self::call( $api, 'normalize_price', '0.00' ), "zero decimal price is valid" );
    }

    /**
     * Comma-decimal site configuration (decimal ',', thousands '.') —
     * exercises the production locale branch (not a fallback).
     */
    public function testNormalizePriceHonorsCommaDecimalSiteLocale() {
        self::seps( ',', '.' );
        $api = self::api();
        foreach ( array(
            array( '1,5', 1.5 ),            // plain decimal in site format
            array( '1234,56', 1234.56 ),    // decimal, no grouping
            array( '1.234,56', 1234.56 ),   // grouped site format
            array( '1.234', 1234.0 ),       // grouped, integral
            array( '1234', 1234.0 ),        // plain integer
        ) as $case ) {
            self::same( $case[1], self::call( $api, 'normalize_price', $case[0] ),
                'normalize_price must accept site-comma-decimal form ' . var_export( $case[0], true ) );
        }
        // Dot as thousands separator: a dot-decimal form is ambiguous under
        // this locale and must be rejected, never silently reinterpreted.
        self::same( false, self::call( $api, 'normalize_price', '12.3' ),
            'dot-decimal must be rejected under site-comma-decimal locale' );
        // Under the comma-decimal locale a comma IS the decimal separator: a
        // comma-grouped form must therefore be read as a site-format decimal.
        self::same( 1.234, self::call( $api, 'normalize_price', '1,234' ),
            'comma form must read as site decimal under comma-decimal locale' );
    }

    /**
     * Broken or degenerate site configuration falls back to '.' / ',' —
     * production safety branch.
     */
    public function testNormalizePriceFallsBackWhenSeparatorsBroken() {
        $api = self::api();
        foreach ( array( array( '', '' ), array( ',', ',' ), array( '.', '.' ) ) as $conf ) {
            self::seps( $conf[0], $conf[1] );
            self::same( 1234.56, self::call( $api, 'normalize_price', '1,234.56' ),
                'fallback separators must handle grouped prices when config is broken' );
            self::same( false, self::call( $api, 'normalize_price', '12,34' ),
                'fallback separators must still reject broken grouping' );
        }
        self::seps( '.', ',' );
    }

    /* ---------------------------------------------------------------------
     * Phase 1.4 expansion — boundary, extreme and non-finite inputs.
     * Expected values were pinned from the REAL production implementation
     * (probe: both PHP 7.4.33 and 8.2.27 produced identical results); no
     * test-copy of production logic exists.
     * ------------------------------------------------------------------- */

    /**
     * Leading-zero and zero-only digit strings: a padded positive id
     * normalizes to its numeric value, a zero-only string is invalid, and
     * parsing is idempotent across repeated calls (robustness E).
     */
    public function testProductIdPaddedZeroChainsAndIdempotence() {
        $api = self::api();
        // Padded positive ids normalize to the numeric value regardless of
        // padding length (probe-pinned: '0000000000000000005' → 5).
        self::same( 5, self::call( $api, 'parse_product_id', '0000000000000000005' ), 'long leading-zero padding' );
        self::same( 5, self::call( $api, 'parse_product_id', str_repeat( '0', 9 ) . '5' ), 'nine leading zeros' );
        // A zero-only string is NOT an id (downstream: invalid-id reject).
        self::same( 0, self::call( $api, 'parse_product_id', str_repeat( '0', 100 ) ), 'hundred zeros must stay invalid' );
        // Idempotence: repeated parsing of an accepted and of a rejected
        // input returns the identical result every time.
        foreach ( array( '  0007  ', '0007', 'x7' ) as $raw ) {
            $first  = self::call( $api, 'parse_product_id', $raw );
            $second = self::call( $api, 'parse_product_id', $raw );
            self::same( $first, $second, 'repeat parse must be idempotent for ' . var_export( $raw, true ) );
        }
    }

    /**
     * Control characters and unicode digits around digits: PHP's trim() also
     * strips NUL bytes and vertical tabs, so '5\0' and '\v5' normalize to the
     * digit (probe-pinned benign behavior), while control characters
     * INSIDE non-trimmable positions and Unicode digits (fullwidth five) are
     * rejected. Byte-safety property: no non-ASCII digit can reach a user id.
     */
    public function testProductIdControlCharsAndUnicodeDigits() {
        $api = self::api();
        self::same( 5, self::call( $api, 'parse_product_id', "5\0" ), 'NUL after the digit is trim-stripped (digits remain; pinned benign)' );
        self::same( 5, self::call( $api, 'parse_product_id', "\x0B5" ), 'vertical tab before the digit is trim-stripped' );
        self::same( 0, self::call( $api, 'parse_product_id', "5\u{FF15}" ), 'fullwidth digits are not ASCII digits' );
        self::same( 0, self::call( $api, 'parse_product_id', '5_' ), 'trailing underscore rejected' );
        self::same( 0, self::call( $api, 'parse_product_id', '_5' ), 'leading underscore rejected' );
        // Sign variants must never map to the positive value.
        self::same( 0, self::call( $api, 'parse_product_id', '+0' ), 'plus-signed zero rejected' );
        self::same( 0, self::call( $api, 'parse_product_id', '-00' ), 'minus-signed zero rejected' );
    }

    /**
     * Non-finite float inputs (INF / -INF / NAN) must be rejected by the
     * price normalizer: the string-cast charset check cannot pass them.
     * (Probe-pinned on both runtimes. The float INPUT route and — since the
     * Phase 1.5 R.EXT-1 remediation — the extreme-magnitude STRING route
     * (testNormalizePriceRejectsNonFiniteOverflowStrings) are both guarded.)
     */
    public function testNormalizePriceRejectsNonFiniteFloats() {
        $api = self::api();
        self::seps( '.', ',' );
        self::same( false, self::call( $api, 'normalize_price', INF ), 'INF float must be rejected' );
        self::same( false, self::call( $api, 'normalize_price', -INF ), '-INF float must be rejected' );
        self::same( false, self::call( $api, 'normalize_price', NAN ), 'NAN float must be rejected' );
    }

    /**
     * Extreme magnitude pinning — the SAFE boundary of the overflow window
     * (probe-pinned, identical on 7.4.33 and 8.2.27):
     *  - grouped 16-digit value parses exactly;
     *  - a 308-digit ungrouped number parses to the finite float 1.0E+308;
     *  - a signed-max PHP int input stays a finite float.
     * The overflow side of this boundary (309+ digit strings saturated to
     * INF — Phase 1.4 finding R.EXT-1) is now guarded in production and
     * regression-tested by testNormalizePriceRejectsNonFiniteOverflowStrings.
     */
    public function testNormalizePriceExtremeButFiniteMagnitudes() {
        $api = self::api();
        self::seps( '.', ',' );
        self::same( 1000000000000000.0, self::call( $api, 'normalize_price', '1,000,000,000,000,000' ), 'grouped 1e15 must parse exactly' );
        self::same( 1.0E+308, self::call( $api, 'normalize_price', str_repeat( '9', 308 ) ), '308-digit ungrouped parses to finite 1.0E+308' );
        $as_float = self::call( $api, 'normalize_price', PHP_INT_MAX );
        self::assert_finite( $as_float, 'PHP_INT_MAX int input produces a finite float' );
        // Leading zeros in a decimal string are a valid plain price.
        self::same( 5.0, self::call( $api, 'normalize_price', '0000005' ), 'leading zeros normalize to the numeric price' );
    }

    /**
     * R.EXT-1 regression (Phase 1.5, written BEFORE the production fix; the
     * pre-fix run FAILED on the overflow assertions — see the Phase 1.5
     * Step 2 report).
     *
     * Extreme-magnitude digit STRING inputs must not saturate to a
     * non-finite float inside normalize_price(): a 309+ digit string
     * overflows the double range on the `(float)` cast (ungrouped route,
     * strict-grouped route alike — verified by probe on 7.4.33 and
     * 8.2.27). The normalizer must reject such input (return false → the
     * handler answers 400 sma_rest_invalid_price), exactly as it already
     * does for non-finite float INPUTS. The 308-digit finite boundary
     * pinned by testNormalizePriceExtremeButFiniteMagnitudes must remain
     * accepted through BOTH routes.
     */
    public function testNormalizePriceRejectsNonFiniteOverflowStrings() {
        $api = self::api();
        self::seps( '.', ',' );
        // Ungrouped route: 309 and 400 digits saturate to the non-finite INF
        // in the currently unguarded cast (probe-pinned pre-fix).
        self::same( false, self::call( $api, 'normalize_price', str_repeat( '9', 309 ) ),
            '309-digit ungrouped string must be rejected, not saturate to INF (R.EXT-1)' );
        self::same( false, self::call( $api, 'normalize_price', str_repeat( '9', 400 ) ),
            'far-overflow ungrouped string must be rejected (R.EXT-1)' );
        // Grouped route: strict 3-digit groups summing to 309 digits overflow too.
        self::same( false, self::call( $api, 'normalize_price', implode( ',', str_split( str_repeat( '9', 309 ), 3 ) ) ),
            'grouped 309-digit string must be rejected as well (R.EXT-1)' );
        // Finite boundary stays accepted on BOTH routes.
        self::same( 1.0E+308, self::call( $api, 'normalize_price', '99' . str_repeat( ',999', 102 ) ),
            'grouped strict-form 308-digit boundary stays finite and accepted' );
    }

    /**
     * Tiny and fractional boundary prices parse to exactly their float value
     * (probe-pinned); malformed fractional tails stay rejected.
     */
    public function testNormalizePriceFractionalBoundaries() {
        $api = self::api();
        self::seps( '.', ',' );
        self::same( 0.0000001, self::call( $api, 'normalize_price', '0.0000001' ), '1e-7 decimal parses exactly' );
        self::same( false, self::call( $api, 'normalize_price', '5.' ), 'trailing decimal separator without digits is invalid' );
        self::same( false, self::call( $api, 'normalize_price', '−5' ), 'unicode minus is not an ASCII sign (rejected)' );
        self::same( false, self::call( $api, 'normalize_price', '#2' ), 'pound-sign garbage rejected' );
        self::same( false, self::call( $api, 'normalize_price', '-0' ), 'negative zero string rejected as a sign-bearer' );
    }

    /**
     * Tiny self-contained assertion used by the magnitude pins: the value
     * must be a float and neither INF, -INF nor NAN.
     */
    private static function assert_finite( $value, $message ) {
        if ( ! is_float( $value ) || is_infinite( $value ) || is_nan( $value ) ) {
            throw new \RuntimeException( $message . ' — got ' . var_export( $value, true ) );
        }
    }
}
