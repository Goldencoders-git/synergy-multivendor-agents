<?php
/**
 * Commission regression tests (Phase 1) — consume the REAL production
 * implementation get_customer_order_commission() in src/functions.php.
 *
 * The fixture mirrors the production settings shapes exactly as written by
 * the surviving code: Plugin::activate() writes 'representative-product-settings'
 * as [ term_id => [ 'group', 'type', 'amount', 'min' ] ] and
 * RepresentativeAdmin writes 'synergy_representative_setting' as a
 * field-keyed array.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

/**
 * Commission regression tests.
 */
final class CommissionRegressionTests {

	/**
	 * Reset all simulated stores to a known baseline.
	 *
	 * @return void
	 */
	private function reset( $permitted_roles, $global_type = null, $global_value = null ) {
		$GLOBALS['sma_test_options']             = [];
		$GLOBALS['sma_test_commission_orders']     = [];
		$GLOBALS['sma_test_commission_terms']      = [];
		$GLOBALS['sma_test_commission_authors']    = [];
		$GLOBALS['sma_test_commission_users']      = [];
		$GLOBALS['sma_test_commission_products']   = [];
		$GLOBALS['sma_test_commission_products'] = [
			// Vendors: 10 = representative (permitted), 11 = shop_manager
			// (permitted), 12 = editor (NOT permitted).
		];
		$GLOBALS['sma_test_commission_users'] = [
			10 => (object) [ 'roles' => [ 'representative' ] ],
			11 => (object) [ 'roles' => [ 'shop_manager' ] ],
			12 => (object) [ 'roles' => [ 'editor' ] ],
		];

		$GLOBALS['sma_test_options']['synergy_representative_setting'] = [
			'representative_permitted_admin_roles' => $permitted_roles,
			'representative_commission_type'       => $global_type ?? 'percent',
			'representative_commission'            => $global_value ?? '10',
		];
		$GLOBALS['sma_test_options']['representative-product-settings'] = [];
	}

	/**
	 * Register a product fixture.
	 *
	 * @param int   $product_id Product id.
	 * @param mixed $author     Author id (or false for missing author).
	 * @param array $cat_ids    Category term ids.
	 * @return void
	 */
	private function product( $product_id, $author, $cat_ids = [] ) {
		$GLOBALS['sma_test_commission_authors'][ $product_id ]  = $author;
		$GLOBALS['sma_test_commission_terms'][ $product_id ]     = $cat_ids;
		$GLOBALS['sma_test_commission_products'][ $product_id ] = [
			'id'      => $product_id,
			'price'   => 0,
			'sale'    => '',
			'regular' => '',
		];
	}

	/**
	 * Register an order with the given item specs.
	 *
	 * @param int   $order_id Order id.
	 * @param array $items    List of [product_id, quantity, total].
	 * @return void
	 */
	private function order( $order_id, array $items ) {
		$GLOBALS['sma_test_commission_orders'][ $order_id ] = array_map(
			function ( $item ) {
				return [
					'product_id' => $item[0],
					'quantity'   => $item[1],
					'total'      => $item[2],
				];
			},
			$items
		);
	}

	/**
	 * Store per-category commission settings exactly as activate() writes.
	 *
	 * @param array $mapping term_id => [type, amount, min].
	 * @return void
	 */
	private function cat_settings( array $mapping ) {
		$settings = [];
		foreach ( $mapping as $term_id => $def ) {
			$settings[ $term_id ] = [
				'group'    => $term_id,
				'type'     => $def[0],
				'amount'   => $def[1],
				'min'      => $def[2],
			];
		}
		$GLOBALS['sma_test_options']['representative-product-settings'] = $settings;
	}

	/**
	 * Strict value assertion.
	 *
	 * @param mixed  $expected Expected.
	 * @param mixed  $actual   Actual.
	 * @param string $message  Message.
	 * @return void
	 */
	private function same( $expected, $actual, $message ) {
		if ( $expected !== $actual ) {
			throw new \RuntimeException(
				sprintf( "%s\n  expected: %s\n  actual  : %s", $message, var_export( $expected, true ), var_export( $actual, true ) )
			);
		}
	}

	/**
	 * Run a production call with notices/warnings promoted to exceptions.
	 *
	 * @param callable $fn Production call.
	 * @return mixed
	 */
	private function quiet( $fn ) {
		set_error_handler(
			function ( $severity, $errstr, $file, $line ) {
				throw new \ErrorException( $errstr, 0, $severity, $file, $line );
			},
			E_ALL
		);
		try {
			return $fn();
		} finally {
			restore_error_handler();
		}
	}

	/* ---------------------------------------------------------------- Cases */

	/**
	 * Multiple commission items in one order are each attributed and summed.
	 */
	public function testMultipleItemsEachRowAttributedAndSummed() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 100, 10, [ 7 ] );
		$this->product( 101, 10, [] ); // uncategorized → global settings.
		$this->cat_settings( [ 7 => [ 'percent', 10, 0 ] ] );
		$this->order( 1, [
			[ 100, 2, 100.0 ], // cat7 percent10  → 10.0
			[ 101, 1, 200.0 ], // global percent10 → 20.0
		] );
		$this->same( 30.0, $this->quiet( function () { return get_customer_order_commission( 1 ); } ), 'both rows attributed and summed' );
	}

	/**
	 * Different per-category settings apply to their own items only.
	 */
	public function testDifferentSettingsPerItem() {
		$this->reset( [ [ 'id' => 'shop_manager' ] ] );
		$this->product( 200, 11, [ 7 ] );
		$this->product( 201, 11, [ 8 ] );
		$this->cat_settings( [
			7 => [ 'percent', 10, 0 ],
			8 => [ 'fixed', 25, 0 ],
		] );
		$this->order( 2, [
			[ 200, 1, 100.0 ],  // percent10 of 100  → 10.0
			[ 201, 3, 999.99 ], // fixed 25          → 25.0
		] );
		$this->same( 35.0, $this->quiet( function () { return get_customer_order_commission( 2 ); } ), 'independent per-category settings' );
	}

	/**
	 * A category without a stored setting falls back to the global settings.
	 */
	public function testMissingSettingFallsBackToGlobal() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 100, 10, [ 9 ] ); // stored settings empty for term 9.
		$this->cat_settings( [] );
		$this->order( 3, [ [ 100, 1, 150.0 ] ] );
		$this->same( 15.0, $this->quiet( function () { return get_customer_order_commission( 3 ); } ), 'missing category setting → global percent10 of 150' );
	}

	/**
	 * Wholly missing/null settings option: every row answers the global
	 * settings, and an unconfigured store answers 0 without fatals.
	 */
	public function testNullSettingsOptionFallsBackToGlobal() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		unset( $GLOBALS['sma_test_options']['representative-product-settings'] );
		$this->product( 100, 10, [] );
		$this->order( 4, [ [ 100, 1, 200.0 ] ] );
		$this->same( 20.0, $this->quiet( function () { return get_customer_order_commission( 4 ); } ), 'unset settings option → global settings still apply' );
	}

	/**
	 * Zero amounts are legitimate values (not swallowed): a zero commission
	 * must stay zero, and the withdrawal readers must not chase booleans.
	 */
	public function testZeroAmountYieldsZeroCommission() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 100, 10, [ 7 ] );
		$this->cat_settings( [ 7 => [ 'percent', '0', 2 ] ] );
		$this->order( 5, [ [ 100, 5, 400.0 ] ] ); // qty 5 > min 2 applies but amount 0.
		$this->same( 0.0, $this->quiet( function () { return get_customer_order_commission( 5 ); } ), 'explicit zero amount keeps the row at zero' );
	}

	/**
	 * Bug A regression: the threshold comes from the 'min' key, not from
	 * 'amount'. Pre-fix the minimum equaled the amount, making any amount
	 * larger than the quantity deny every row.
	 */
	public function testMinThresholdGatedByMinKey() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 100, 10, [ 7 ] );
		$this->cat_settings( [ 7 => [ 'percent', 50, 5 ] ] );

		// Quantity at the threshold: NOT applied (strict >). A fully denied
		// order answers the int 0 accumulator.
		$this->order( 6, [ [ 100, 5, 300.0 ] ] );
		$this->same( 0, $this->quiet( function () { return get_customer_order_commission( 6 ); } ), 'qty == min must not apply (strict greater-than)' );

		// Quantity above the threshold: applied at the amount, unaffected.
		$this->order( 7, [ [ 100, 6, 300.0 ] ] );
		$this->same( 150.0, $this->quiet( function () { return get_customer_order_commission( 7 ); } ), 'qty > min applies the full amount' );
	}

	/**
	 * Bug C regression: settings must never carry across items.
	 *
	 * An uncategorized item AFTER a categorized item must read the GLOBAL
	 * settings (not the previous row's category settings), and an
	 * uncategorized FIRST item must run without reading an undefined
	 * variable.
	 */
	public function testStaleSettingNeverCarriedAcrossItems() {
		$this->reset( [ [ 'id' => 'representative' ] ], 'fixed', '5' );
		$this->product( 100, 10, [ 7 ] );
		$this->product( 101, 10, [] ); // uncategorized.
		$this->cat_settings( [ 7 => [ 'fixed', 999, 0 ] ] );

		// Categorized first, uncategorized second: item2 must use GLOBAL
		// fixed 5 (pre-fix: inherited cat7 fixed 999 → 1004). String fixed
		// amounts sum through int arithmetic.
		$this->order( 8, [
			[ 100, 1, 10.0 ],  // cat7 fixed 999 → 999
			[ 101, 1, 2.0 ],   // global fixed 5 → 5
		] );
		$this->same( 1004, $this->quiet( function () { return get_customer_order_commission( 8 ); } ), 'uncategorized item uses GLOBAL settings, never inherits the previous row' );

		// Uncategorized FIRST: no undefined-variable read, global settings.
		$this->order( 9, [
			[ 101, 1, 3.0 ],   // global fixed 5 → 5 (pre-fix: notice on $setting)
		] );
		$this->same( 5, $this->quiet( function () { return get_customer_order_commission( 9 ); } ), 'uncategorized first item is defined and uses global settings' );
	}

	/**
	 * Null-author products fail closed (no fatal) while other rows still
	 * earn.
	 */
	public function testMissingAuthorFailsClosedPerRow() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 300, false, [ 7 ] ); // author irrelevant/missing.
		$this->product( 301, 10, [ 7 ] );
		$this->cat_settings( [ 7 => [ 'fixed', 10, 0 ] ] );
		$this->order( 10, [
			[ 300, 2, 100.0 ], // unknown author → 0 (pre-fix: fatal).
			[ 301, 1, 10.0 ],  // valid author → 10.
		] );
		// Denied rows contribute the accumulator's int 0; the valid fixed row
		// adds its int amount → int 10 (production type pinned).
		$this->same( 10, $this->quiet( function () { return get_customer_order_commission( 10 ); } ), 'missing author row earns nothing; valid rows unmolested' );
	}

	/**
	 * Author does not hold a permitted role → row earns nothing.
	 */
	public function testNonPermittedRoleEarnsNothing() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 400, 12, [ 7 ] ); // editor author, not permitted.
		$this->cat_settings( [ 7 => [ 'percent', 50, 0 ] ] );
		$this->order( 11, [ [ 400, 3, 500.0 ] ] );
		$this->same( 0, $this->quiet( function () { return get_customer_order_commission( 11 ); } ), 'unauthorized author earns nothing' );
	}

	/**
	 * Ownership attribution via post_author: several permitted vendors in
	 * one order are each attributed.
	 */
	public function testOwnershipAttributionAcrossVendors() {
		$this->reset( [ [ 'id' => 'representative' ], [ 'id' => 'shop_manager' ] ] );
		$this->product( 500, 10, [] );
		$this->product( 501, 11, [] );
		$this->order( 12, [
			[ 500, 1, 100.0 ], // rep percent10 → 10.
			[ 501, 1, 100.0 ], // shop_manager percent10 → 10.
		] );
		$this->same( 20.0, $this->quiet( function () { return get_customer_order_commission( 12 ); } ), 'each permitted vendor row attributed' );
	}

	/**
	 * Financial precision: no hidden rounding; exact float arithmetic.
	 */
	public function testPrecisionRemainsExactFloatArithmetic() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 600, 10, [ 7 ] );
		$this->cat_settings( [ 7 => [ 'percent', '12.5', 0 ] ] );
		$this->order( 13, [ [ 600, 1, 777.77 ] ] );
		// 777.77 * 0.125 — exact float, not rounded to cents.
		$this->same( 777.77 * ( 12.5 / 100 ), $this->quiet( function () { return get_customer_order_commission( 13 ); } ), 'percent math stays exact float arithmetic' );
	}

	/**
	 * Existing valid behavior pinned: percent and fixed math unchanged.
	 */
	public function testValidPercentAndFixedMathUnchanged() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 700, 10, [] );
		$this->product( 701, 10, [] );

		$GLOBALS['sma_test_options']['synergy_representative_setting']['representative_commission_type'] = 'percent';
		$GLOBALS['sma_test_options']['synergy_representative_setting']['representative_commission'] = '10.35';
		$this->order( 14, [ [ 700, 1, 100.0 ] ] );
		$this->same( 10.35, $this->quiet( function () { return get_customer_order_commission( 14 ); } ), 'existing percent math unchanged' );

		$GLOBALS['sma_test_options']['synergy_representative_setting']['representative_commission_type'] = 'fixed';
		$GLOBALS['sma_test_options']['synergy_representative_setting']['representative_commission'] = '7';
		$this->order( 15, [ [ 701, 9, 1000.0 ] ] );
		$this->same( 7, $this->quiet( function () { return get_customer_order_commission( 15 ); } ), 'existing fixed math unchanged' );
	}

	/**
	 * Unknown/deleted order answers 0 without fatal (Phase 1 crash guard).
	 */
	public function testUnknownOrderAnswersZero() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->same( 0, $this->quiet( function () { return get_customer_order_commission( 424242 ); } ), 'unknown order id answers 0' );
	}

	/**
	 * Deleted product rows are skipped without fatal (Phase 1 crash guard).
	 */
	public function testDeletedProductRowSkipped() {
		$this->reset( [ [ 'id' => 'representative' ] ] );
		$this->product( 700, 10, [ 7 ] );
		$this->cat_settings( [ 7 => [ 'fixed', 10, 0 ] ] );
		$this->order( 16, [
			[ false, 1, 999.0 ], // resolve fails → row skipped.
			[ 700, 2, 10.0 ],    // valid row → 10.
		] );
		$this->same( 10, $this->quiet( function () { return get_customer_order_commission( 16 ); } ), 'deleted-product row skipped, remaining row intact' );
	}

	/**
	 * Unconfigured store: no permitted roles, no settings → 0 (fail-closed
	 * by default, never a crash).
	 */
	public function testUnconfiguredStoreFailsClosedToZero() {
		$this->reset( [] );
		unset( $GLOBALS['sma_test_options']['representative-product-settings'] );
		$this->product( 700, 10, [] );
		$this->order( 17, [ [ 700, 1, 500.0 ] ] );
		$this->same( 0, $this->quiet( function () { return get_customer_order_commission( 17 ); } ), 'unconfigured store earns nothing and never crashes' );
	}

	/**
	 * Malformed permitted-role entries are skipped without warnings.
	 */
	public function testMalformedPermittedRoleEntriesSkipped() {
		$this->reset( [ [ 'bogus' => true ], [ 'id' => 'representative' ], 'not-an-array' ] );
		$this->product( 700, 10, [] );
		$this->order( 18, [ [ 700, 1, 100.0 ] ] );
		$this->same( 10.0, $this->quiet( function () { return get_customer_order_commission( 18 ); } ), 'malformed role rows ignored; valid ones still applied' );
	}
}
