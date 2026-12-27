<?php
/**
 * Deterministic retention resolution (ER-08a; P9-PO-28).
 *
 * Exactly one policy is resolved and snapshotted. Resolution order:
 *   1. explicit administrator override (if configured);
 *   2. importance x impact matrix;
 *   3. fail closed when no policy exists (never invent one).
 *
 * The resolved band reflects the higher retention rank of Importance and
 * Impact, as documented in ARCHITECTURE §8.3. Changing configuration affects
 * future notifications only because every notification stores this snapshot.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RetentionResolver {

	const BAND_ORDINARY  = 'ordinary';
	const BAND_MEDIUM    = 'medium';
	const BAND_IMPORTANT = 'important';
	const BAND_CRITICAL  = 'critical';
	const BAND_PERMANENT = 'permanent';

	/** @var NotificationStoreInterface */
	private $store;

	/**
	 * @param NotificationStoreInterface $store
	 */
	public function __construct( NotificationStoreInterface $store ) {
		$this->store = $store;
	}

	/**
	 * @param string      $importanceKey
	 * @param string      $impactKey
	 * @param string|null $overridePolicyKey
	 * @param string|null $now UTC datetime (tests inject).
	 * @return array<string, mixed>|null Snapshot or null when unresolvable.
	 */
	public function resolve( $importanceKey, $impactKey, $overridePolicyKey = null, $now = null ) {
		$importanceKey = (string) $importanceKey;
		$impactKey     = (string) $impactKey;

		$policyKey = is_string( $overridePolicyKey ) && '' !== $overridePolicyKey
			? $overridePolicyKey
			: $this->matrixPolicy( $importanceKey, $impactKey );

		if ( '' === (string) $policyKey ) {
			return null;
		}

		$policy = $this->store->retentionPolicy( $policyKey );
		if ( ! is_array( $policy ) || empty( $policy['active'] ) ) {
			return null;
		}

		$permanent = ! empty( $policy['permanent'] );
		$duration  = isset( $policy['duration_days'] ) && null !== $policy['duration_days']
			? (int) $policy['duration_days']
			: null;
		$action = (string) ( $policy['expiry_action'] ?? ( $permanent ? 'permanent' : 'delete' ) );

		if ( ! $permanent && ( null === $duration || $duration < 1 ) ) {
			return null;
		}
		if ( $permanent ) {
			$action = 'permanent';
		}
		if ( ! in_array( $action, [ 'delete', 'archive', 'permanent' ], true ) ) {
			return null;
		}

		$created = null !== $now ? (string) $now : gmdate( 'Y-m-d H:i:s' );
		$expires = null;
		if ( ! $permanent ) {
			$timestamp = strtotime( $created . ' UTC' );
			$expires   = false === $timestamp
				? null
				: gmdate( 'Y-m-d H:i:s', $timestamp + ( $duration * 86400 ) );
			if ( null === $expires ) {
				return null;
			}
		}

		return [
			'policy_key'          => (string) $policyKey,
			'retention_band'      => $this->bandForPolicy( (string) $policyKey, $permanent ),
			'retention_days'      => $permanent ? null : $duration,
			'retention_permanent' => $permanent ? 1 : 0,
			'retention_action'    => $action,
			'expires_at'          => $expires,
			'created_at'          => $created,
		];
	}

	/**
	 * @param string $importanceKey
	 * @param string $impactKey
	 * @return string
	 */
	private function matrixPolicy( $importanceKey, $impactKey ) {
		foreach ( $this->store->retentionMatrix() as $cell ) {
			if ( (string) $cell['importance_key'] === $importanceKey
				&& (string) $cell['impact_key'] === $impactKey ) {
				return (string) $cell['policy_key'];
			}
		}

		return '';
	}

	/**
	 * @param string $policyKey
	 * @param bool   $permanent
	 * @return string
	 */
	private function bandForPolicy( $policyKey, $permanent ) {
		if ( $permanent || 'permanent' === $policyKey ) {
			return self::BAND_PERMANENT;
		}

		$map = [
			'p30_delete'    => self::BAND_ORDINARY,
			'p90_delete'    => self::BAND_MEDIUM,
			'p180_archive'  => self::BAND_IMPORTANT,
			'p365_archive'  => self::BAND_CRITICAL,
		];

		return $map[ $policyKey ] ?? self::BAND_ORDINARY;
	}
}
