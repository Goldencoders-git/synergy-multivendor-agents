<?php
/**
 * Principal reference (Phase 8.2; P8-D9/P8-D10 seam).
 *
 * A Principal is a BUSINESS ownership identity — never a WordPress user,
 * role or capability, and never the System Administrator account
 * (P8-D9/P8-D10). The owner has not yet approved a Principal storage
 * shape or lifecycle mechanism (P8-D9 DP-1, P8-D10 PC-D1), so this class
 * carries an explicit, opaque *reference* only. It deliberately performs
 * no persistence and creates nothing: it is the allocator-independent
 * seam every portal read is scoped through, so a future persisted
 * Principal is an additive change rather than a redesign of the portal
 * query shapes (P8-D10 §2.3).
 *
 * Reference formats:
 *   single-vendor  single_vendor:site:<blog id>
 *   multivendor    provider:<provider id>:<provider vendor id>
 *
 * The provider vendor id is an internal scoping detail and is NOT part of
 * the wire contract (toArray()).
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalRef {

	const MODE_SINGLE      = 'single';
	const MODE_MULTIVENDOR = 'multivendor';

	const PREFIX_SINGLE      = 'single_vendor:site:';
	const PREFIX_MULTIVENDOR = 'provider:';

	/**
	 * @var string
	 */
	private $key;

	/**
	 * @var string
	 */
	private $mode;

	/**
	 * @var string|null
	 */
	private $provider;

	/**
	 * @var int
	 */
	private $providerVendorId;

	/**
	 * @var string
	 */
	private $label;

	/**
	 * @param string      $key              Opaque reference.
	 * @param string      $mode             MODE_SINGLE | MODE_MULTIVENDOR.
	 * @param string      $label            Business display label (may be empty).
	 * @param string|null $provider         Provider id for multivendor refs.
	 * @param int         $providerVendorId Provider vendor id for scoping.
	 */
	public function __construct( $key, $mode, $label = '', $provider = null, $providerVendorId = 0 ) {
		$key  = is_string( $key ) ? trim( $key ) : '';
		$mode = is_string( $mode ) ? $mode : '';

		if ( '' === $key || ! in_array( $mode, [ self::MODE_SINGLE, self::MODE_MULTIVENDOR ], true ) ) {
			throw new \InvalidArgumentException( 'Invalid Principal reference.' );
		}

		$this->key              = $key;
		$this->mode             = $mode;
		$this->label            = is_string( $label ) ? $label : '';
		$this->provider         = is_string( $provider ) && '' !== $provider ? $provider : null;
		$this->providerVendorId = (int) $providerVendorId;
	}

	/**
	 * Single-vendor Principal reference for one site (P8-D10 MVP).
	 *
	 * @param int    $siteId Site/blog id.
	 * @param string $label  Business display label.
	 * @return self
	 */
	public static function singleVendorSite( $siteId, $label = '' ) {
		$siteId = (int) $siteId > 0 ? (int) $siteId : 1;

		return new self( self::PREFIX_SINGLE . $siteId, self::MODE_SINGLE, $label );
	}

	/**
	 * Multivendor Principal reference derived from a VALIDATED vendor.
	 *
	 * @param string $provider Provider id (only `dokan` is authorized).
	 * @param int    $vendorId Provider vendor id.
	 * @param string $label    Business display label.
	 * @return self
	 */
	public static function multivendor( $provider, $vendorId, $label = '' ) {
		$provider = is_string( $provider ) ? $provider : '';
		$vendorId = (int) $vendorId;
		if ( '' === $provider || $vendorId < 1 ) {
			throw new \InvalidArgumentException( 'Invalid multivendor Principal reference.' );
		}

		return new self(
			self::PREFIX_MULTIVENDOR . $provider . ':' . $vendorId,
			self::MODE_MULTIVENDOR,
			$label,
			$provider,
			$vendorId
		);
	}

	/** @return string */
	public function key() {
		return $this->key;
	}

	/** @return string */
	public function mode() {
		return $this->mode;
	}

	/** @return bool */
	public function isSingleVendor() {
		return self::MODE_SINGLE === $this->mode;
	}

	/** @return string|null */
	public function provider() {
		return $this->provider;
	}

	/**
	 * Internal scoping value. Never serialized to the wire contract.
	 *
	 * @return int
	 */
	public function providerVendorId() {
		return $this->providerVendorId;
	}

	/** @return string */
	public function label() {
		return $this->label;
	}

	/**
	 * Wire contract: business identity only, no provider vendor id.
	 *
	 * @return array{key: string, mode: string, provider: string|null, label: string}
	 */
	public function toArray() {
		return [
			'key'      => $this->key,
			'mode'     => $this->mode,
			'provider' => $this->provider,
			'label'    => $this->label,
		];
	}
}
