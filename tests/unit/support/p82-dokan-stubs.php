<?php
/**
 * Dokan stand-ins for tests/unit/run-p82-dokan-adapter.php.
 *
 * GLOBAL namespace on purpose: the adapter resolves Dokan through plain
 * function_exists() calls, so the doubles must live in the global
 * namespace exactly like the real plugin's helpers.
 *
 * The scenario is selected by $GLOBALS['sma_p82_dokan_mode'] BEFORE this
 * file is required:
 *   none           — Dokan completely absent
 *   constant_only  — only DOKAN_PLUGIN_VERSION present
 *   store_only     — only dokan_get_store_info() present
 *   lookup_only    — only dokan_get_vendor_by_user_id() present
 *   operational    — both validation APIs present (full scenario)
 *
 * No behaviour beyond the two documented Dokan read helpers is modelled.
 *
 * @package SMA\Tests\Unit\Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 3 ) . '/' );
}

$sma_p82_dokan_mode = isset( $GLOBALS['sma_p82_dokan_mode'] ) ? (string) $GLOBALS['sma_p82_dokan_mode'] : 'none';

/* User id => vendor id returned by dokan_get_vendor_by_user_id(). A string
 * value exercises the "numeric return" path Dokan uses in some versions. */
$GLOBALS['sma_p82_dokan_vendors'] = [
	100 => 7,
	101 => 0,
	102 => 8, // WP user deliberately absent → deleted-vendor path.
	103 => '6', // Numeric string → cast path.
	104 => 9, // Store exists but is empty.
	105 => 5, // Store payload is not an array.
];

/* Vendor id => store payload returned by dokan_get_store_info(). */
$GLOBALS['sma_p82_dokan_stores'] = [
	7 => [ 'store_name' => 'Store Seven' ],
	6 => [ 'store_name' => 'Store Six' ],
	8 => [ 'store_name' => 'Deleted Store' ],
	9 => [],
	5 => false,
];

if ( 'constant_only' === $sma_p82_dokan_mode && ! defined( 'DOKAN_PLUGIN_VERSION' ) ) {
	define( 'DOKAN_PLUGIN_VERSION', '3.14.0' );
}

if ( in_array( $sma_p82_dokan_mode, [ 'lookup_only', 'operational' ], true )
	&& ! function_exists( 'dokan_get_vendor_by_user_id' ) ) {
	/**
	 * Minimal vendor object (the real helper returns an object with
	 * get_id() in current Dokan versions).
	 */
	class SmaP82DokanVendor {

		/** @var int */
		private $id;

		/**
		 * @param int $id
		 */
		public function __construct( $id ) {
			$this->id = (int) $id;
		}

		/** @return int */
		public function get_id() {
			return $this->id;
		}
	}

	/**
	 * @param int $userId
	 * @return SmaP82DokanVendor|string|int
	 */
	function dokan_get_vendor_by_user_id( $userId ) {
		$map = $GLOBALS['sma_p82_dokan_vendors'];
		if ( ! array_key_exists( (int) $userId, $map ) ) {
			return 0;
		}

		$value = $map[ (int) $userId ];
		if ( is_string( $value ) ) {
			return $value; // Numeric-string return path.
		}

		return new SmaP82DokanVendor( (int) $value );
	}
}

if ( in_array( $sma_p82_dokan_mode, [ 'store_only', 'operational' ], true )
	&& ! function_exists( 'dokan_get_store_info' ) ) {
	/**
	 * @param int $vendorId
	 * @return array<string, mixed>|false
	 */
	function dokan_get_store_info( $vendorId ) {
		$stores = $GLOBALS['sma_p82_dokan_stores'];

		return array_key_exists( (int) $vendorId, $stores ) ? $stores[ (int) $vendorId ] : false;
	}
}
