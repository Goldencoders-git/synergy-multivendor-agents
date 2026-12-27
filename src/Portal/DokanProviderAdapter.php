<?php
/**
 * Dokan provider adapter (Phase 8.2; P8-D8) — the ONLY Dokan-facing code.
 *
 * Everything Dokan-specific is isolated here behind function_exists()
 * guards and the ProviderAdapterInterface contract. A missing or partial
 * Dokan can never fatal: unavailable APIs simply return false/zero and
 * the portal fails closed (P8-D1/P8-D8).
 *
 * Detection is deliberately separated from validation:
 *   isAvailable()   — the provider appears to be present;
 *   isOperational() — the validation APIs are complete;
 *   vendorExists()  — a VALID, current vendor is proven.
 *
 * A Dokan `seller` role, `synergyAgent`, or the mere presence of the
 * plugin is never accepted as vendor validation.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DokanProviderAdapter implements ProviderAdapterInterface {

	const ID = 'dokan';

	/**
	 * @return string
	 */
	public function id() {
		return self::ID;
	}

	/**
	 * @return bool
	 */
	public function isAvailable() {
		return $this->dokanPresent();
	}

	/**
	 * @return bool
	 */
	public function isOperational() {
		return $this->dokanPresent() && $this->validationApiComplete();
	}

	/**
	 * @param int $userId
	 * @return int
	 */
	public function vendorIdForUser( $userId ) {
		$userId = (int) $userId;
		if ( $userId < 1 || ! $this->isOperational() ) {
			return 0;
		}

		$vendorId = (int) $this->lookupVendorId( $userId );
		if ( $vendorId < 1 || ! $this->vendorExists( $vendorId ) ) {
			return 0;
		}

		return $vendorId;
	}

	/**
	 * @param int $vendorId
	 * @return bool
	 */
	public function vendorExists( $vendorId ) {
		$vendorId = (int) $vendorId;
		if ( $vendorId < 1 || ! $this->isOperational() ) {
			return false;
		}

		// Fail closed on deleted users even when a stale store record is
		// somehow still readable.
		if ( function_exists( 'get_userdata' ) && ! is_object( get_userdata( $vendorId ) ) ) {
			return false;
		}

		$info = $this->storeInfo( $vendorId );

		return is_array( $info ) && ! empty( $info );
	}

	/**
	 * @param int $vendorId
	 * @return string
	 */
	public function vendorLabel( $vendorId ) {
		$info = $this->storeInfo( (int) $vendorId );
		if ( is_array( $info ) && isset( $info['store_name'] ) && is_string( $info['store_name'] ) ) {
			return $info['store_name'];
		}

		return '';
	}

	/**
	 * @return array<string, bool>
	 */
	public function capabilities() {
		return [
			'available'   => $this->isAvailable(),
			'operational' => $this->isOperational(),
			'vendor_lookup' => function_exists( 'dokan_get_vendor_by_user_id' ) || function_exists( 'dokan_get_vendor' ),
			'store_lookup'  => function_exists( 'dokan_get_store_info' ),
		];
	}

	/**
	 * Presence probe only — never a validation decision.
	 *
	 * @return bool
	 */
	protected function dokanPresent() {
		return defined( 'DOKAN_PLUGIN_VERSION' )
			|| class_exists( 'WeDevs\\Dokan\\Vendor\\Vendor' )
			|| function_exists( 'dokan_get_vendor_by_user_id' )
			|| function_exists( 'dokan_get_store_info' );
	}

	/**
	 * @return bool
	 */
	protected function validationApiComplete() {
		// Dokan <= 3.x exposed dokan_get_vendor_by_user_id(); Dokan 4.x
		// replaced it with dokan_get_vendor(), which resolves the same
		// Vendor object for a user id. Either lookup keeps the same two-API
		// rule: validation needs a store reader AND a usable vendor lookup.
		return function_exists( 'dokan_get_store_info' )
			&& ( function_exists( 'dokan_get_vendor_by_user_id' ) || function_exists( 'dokan_get_vendor' ) );
	}

	/**
	 * @param int $userId
	 * @return int
	 */
	protected function lookupVendorId( $userId ) {
		if ( function_exists( 'dokan_get_vendor_by_user_id' ) ) {
			$vendor = dokan_get_vendor_by_user_id( (int) $userId );
			if ( is_object( $vendor ) && method_exists( $vendor, 'get_id' ) ) {
				return (int) $vendor->get_id();
			}
			if ( is_numeric( $vendor ) ) {
				return (int) $vendor;
			}

			return 0;
		}

		// Dokan 4.x: dokan_get_vendor( $user_id ) returns a Vendor object.
		if ( function_exists( 'dokan_get_vendor' ) ) {
			$vendor = dokan_get_vendor( (int) $userId );
			if ( is_object( $vendor ) && method_exists( $vendor, 'get_id' ) ) {
				return (int) $vendor->get_id();
			}
			if ( is_numeric( $vendor ) ) {
				return (int) $vendor;
			}
		}

		return 0;
	}

	/**
	 * @param int $vendorId
	 * @return array<string, mixed>|null
	 */
	protected function storeInfo( $vendorId ) {
		if ( ! function_exists( 'dokan_get_store_info' ) ) {
			return null;
		}

		$info = dokan_get_store_info( (int) $vendorId );

		return is_array( $info ) ? $info : null;
	}
}
