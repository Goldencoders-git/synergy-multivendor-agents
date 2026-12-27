<?php
/**
 * Durable Principal record (P8.2; P-01…P-08).
 *
 * A Principal is a BUSINESS ownership identity. It is stored in its own
 * Core-owned table and is never a WordPress user, a role, a capability or
 * the System Administrator account (P-01, P-04). The value object is a
 * read-only view over one row; lifecycle changes go through
 * PrincipalLifecycleService and PrincipalAccessService.
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

use SMA\Portal\PrincipalRef;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Principal {

	const TYPE_SINGLE_VENDOR   = 'single_vendor';
	const TYPE_PROVIDER_VENDOR = 'provider_vendor';

	const STATUS_ACTIVE   = 'active';
	const STATUS_INACTIVE = 'inactive';
	const STATUS_ARCHIVED = 'archived';

	const PROVIDER_STATE_NOT_APPLICABLE = 'not_applicable';
	const PROVIDER_STATE_VALID          = 'valid';
	const PROVIDER_STATE_INVALID        = 'invalid';
	const PROVIDER_STATE_UNAVAILABLE    = 'unavailable';

	/** @var array<string, mixed> */
	private $data;

	/**
	 * @param array<string, mixed> $data Normalized row/array.
	 */
	public function __construct( array $data ) {
		$this->data = $this->normalize( $data );
	}

	/**
	 * @param mixed $row Database row or array.
	 * @return self|null
	 */
	public static function fromRow( $row ) {
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		if ( ! is_array( $row ) || ! isset( $row['principal_key'], $row['principal_type'] ) ) {
			return null;
		}

		return new self( $row );
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	private function normalize( array $data ) {
		$type = isset( $data['principal_type'] ) ? (string) $data['principal_type'] : (string) ( $data['type'] ?? '' );
		if ( ! in_array( $type, [ self::TYPE_SINGLE_VENDOR, self::TYPE_PROVIDER_VENDOR ], true ) ) {
			throw new \InvalidArgumentException( 'Invalid Principal type.' );
		}

		$status = isset( $data['status'] ) ? (string) $data['status'] : self::STATUS_ACTIVE;
		if ( ! in_array( $status, [ self::STATUS_ACTIVE, self::STATUS_INACTIVE, self::STATUS_ARCHIVED ], true ) ) {
			throw new \InvalidArgumentException( 'Invalid Principal status.' );
		}

		$provider = isset( $data['provider'] ) && is_string( $data['provider'] ) && '' !== $data['provider']
			? $data['provider']
			: null;
		$providerVendorId = isset( $data['provider_vendor_id'] ) && null !== $data['provider_vendor_id'] && '' !== $data['provider_vendor_id']
			? (int) $data['provider_vendor_id']
			: 0;

		if ( self::TYPE_PROVIDER_VENDOR === $type && ( null === $provider || $providerVendorId < 1 ) ) {
			throw new \InvalidArgumentException( 'Provider Principal requires a provider and vendor id.' );
		}

		$providerState = isset( $data['provider_state'] ) ? (string) $data['provider_state'] : self::PROVIDER_STATE_NOT_APPLICABLE;
		if ( ! in_array(
			$providerState,
			[
				self::PROVIDER_STATE_NOT_APPLICABLE,
				self::PROVIDER_STATE_VALID,
				self::PROVIDER_STATE_INVALID,
				self::PROVIDER_STATE_UNAVAILABLE,
			],
			true
		) ) {
			$providerState = self::PROVIDER_STATE_NOT_APPLICABLE;
		}

		return [
			'id'                 => isset( $data['id'] ) ? (int) $data['id'] : 0,
			'principal_key'      => (string) $data['principal_key'],
			'principal_type'     => $type,
			'status'             => $status,
			'label'              => isset( $data['label'] ) ? (string) $data['label'] : '',
			'site_id'            => isset( $data['site_id'] ) ? (int) $data['site_id'] : 0,
			'provider'           => $provider,
			'provider_vendor_id' => $providerVendorId > 0 ? $providerVendorId : null,
			'provider_state'     => $providerState,
			'validated_at'       => isset( $data['validated_at'] ) && '' !== $data['validated_at'] ? (string) $data['validated_at'] : null,
			'created_by'         => isset( $data['created_by'] ) ? (int) $data['created_by'] : 0,
			'created_at'         => isset( $data['created_at'] ) ? (string) $data['created_at'] : '',
			'updated_at'         => isset( $data['updated_at'] ) ? (string) $data['updated_at'] : '',
		];
	}

	/** @return int */
	public function id() {
		return (int) $this->data['id'];
	}

	/** @return string */
	public function key() {
		return (string) $this->data['principal_key'];
	}

	/** @return string */
	public function type() {
		return (string) $this->data['principal_type'];
	}

	/** @return string */
	public function status() {
		return (string) $this->data['status'];
	}

	/** @return string */
	public function label() {
		return (string) $this->data['label'];
	}

	/** @return int */
	public function siteId() {
		return (int) $this->data['site_id'];
	}

	/** @return string|null */
	public function provider() {
		return $this->data['provider'];
	}

	/** @return int */
	public function providerVendorId() {
		return (int) ( $this->data['provider_vendor_id'] ?? 0 );
	}

	/** @return string */
	public function providerState() {
		return (string) $this->data['provider_state'];
	}

	/** @return string|null */
	public function validatedAt() {
		return $this->data['validated_at'];
	}

	/** @return bool */
	public function isActive() {
		return self::STATUS_ACTIVE === $this->status();
	}

	/** @return bool */
	public function isSingleVendor() {
		return self::TYPE_SINGLE_VENDOR === $this->type();
	}

	/** @return bool */
	public function isProviderVendor() {
		return self::TYPE_PROVIDER_VENDOR === $this->type();
	}

	/**
	 * A provider Principal is usable only while its last revalidation is
	 * valid. An invalid/unavailable vendor identity fails closed (P-03,
	 * OPEN-22).
	 *
	 * @return bool
	 */
	public function isValidForAccess() {
		if ( ! $this->isActive() ) {
			return false;
		}
		if ( $this->isProviderVendor() ) {
			return self::PROVIDER_STATE_VALID === $this->providerState();
		}

		return true;
	}

	/**
	 * @return PrincipalRef
	 */
	public function toRef() {
		$mode = $this->isSingleVendor() ? PrincipalRef::MODE_SINGLE : PrincipalRef::MODE_MULTIVENDOR;

		return new PrincipalRef(
			$this->key(),
			$mode,
			$this->label(),
			$this->provider(),
			$this->providerVendorId()
		);
	}

	/**
	 * Wire-safe representation. The provider vendor id is deliberately not
	 * serialized (the 8.2 wire contract stays unchanged).
	 *
	 * @return array<string, mixed>
	 */
	public function toArray() {
		return [
			'key'            => $this->key(),
			'mode'           => $this->isSingleVendor() ? PrincipalRef::MODE_SINGLE : PrincipalRef::MODE_MULTIVENDOR,
			'type'           => $this->type(),
			'status'         => $this->status(),
			'label'          => $this->label(),
			'provider'       => $this->provider(),
			'provider_state' => $this->providerState(),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toRawArray() {
		return $this->data;
	}
}
