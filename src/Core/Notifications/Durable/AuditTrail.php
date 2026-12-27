<?php
/**
 * Append-only notification audit trail with an application-level hash chain
 * (ER-11a / ER-11b).
 *
 * The trail is stored in its own table and is deliberately separate from
 * notification retention. There is no update/delete API: only append and
 * verify. This provides tamper EVIDENCE, not absolute immutability; a
 * privileged database administrator can still alter both storage and the
 * verifier, which is documented as residual risk and never claimed away.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AuditTrail {

	/**
	 * Canonical record hash. Stable field order, sorted detail keys.
	 *
	 * @param string               $prevHash
	 * @param array<string, mixed> $row
	 * @return string
	 */
	public static function hashRecord( $prevHash, array $row ) {
		$detail = $row['detail_json'] ?? ( $row['detail'] ?? [] );
		if ( is_string( $detail ) ) {
			$decoded = json_decode( $detail, true );
			$detail  = is_array( $decoded ) ? $decoded : [];
		}
		if ( ! is_array( $detail ) ) {
			$detail = [];
		}
		self::ksortRecursive( $detail );

		$canonical = [
			'prev_hash'       => (string) $prevHash,
			'principal_id'    => isset( $row['principal_id'] ) && null !== $row['principal_id'] ? (int) $row['principal_id'] : null,
			'notification_id' => isset( $row['notification_id'] ) && null !== $row['notification_id'] ? (int) $row['notification_id'] : null,
			'actor_id'        => (int) ( $row['actor_id'] ?? 0 ),
			'event_type'      => (string) ( $row['event_type'] ?? '' ),
			'detail'          => $detail,
			'created_at'      => (string) ( $row['created_at'] ?? '' ),
		];

		return hash( 'sha256', json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * @param array<string, mixed> $value
	 * @return void
	 */
	private static function ksortRecursive( array &$value ) {
		ksort( $value );
		foreach ( $value as &$item ) {
			if ( is_array( $item ) ) {
				self::ksortRecursive( $item );
			}
		}
		unset( $item );
	}

	/**
	 * Append one attributable audit event.
	 *
	 * @param NotificationStoreInterface $store
	 * @param string                     $eventType
	 * @param array<string, mixed>       $detail
	 * @param int|null                   $principalId
	 * @param int|null                   $notificationId
	 * @param int                        $actorId
	 * @return int
	 */
	public function append(
		NotificationStoreInterface $store,
		$eventType,
		array $detail = [],
		$principalId = null,
		$notificationId = null,
		$actorId = 0
	) {
		return $store->appendAudit(
			[
				'principal_id'    => null !== $principalId ? (int) $principalId : null,
				'notification_id' => null !== $notificationId ? (int) $notificationId : null,
				'actor_id'        => (int) $actorId,
				'event_type'      => (string) $eventType,
				'detail_json'     => wp_json_encode_safe( $detail ),
				'created_at'      => gmdate( 'Y-m-d H:i:s' ),
			]
		);
	}

	/**
	 * Verify the full hash chain.
	 *
	 * @param NotificationStoreInterface $store
	 * @param int                        $limit
	 * @return array{ok: bool, checked: int, broken_at: int|null, reason: string}
	 */
	public function verify( NotificationStoreInterface $store, $limit = 100000 ) {
		$rows  = $store->auditChain( (int) $limit );
		$prev  = '';
		$count = 0;
		foreach ( $rows as $row ) {
			$count++;
			$expected = self::hashRecord( $prev, $row );
			if ( ! hash_equals( (string) $row['record_hash'], $expected ) ) {
				return [
					'ok'        => false,
					'checked'   => $count,
					'broken_at' => (int) $row['id'],
					'reason'    => 'hash_mismatch',
				];
			}
			if ( (string) $row['prev_hash'] !== $prev ) {
				return [
					'ok'        => false,
					'checked'   => $count,
					'broken_at' => (int) $row['id'],
					'reason'    => 'chain_break',
				];
			}
			$prev = (string) $row['record_hash'];
		}

		return [ 'ok' => true, 'checked' => $count, 'broken_at' => null, 'reason' => '' ];
	}
}

/**
 * JSON encode helper that never throws (PHP < 8 JSON_THROW_ON_ERROR safe).
 *
 * @param mixed $value
 * @return string
 */
function wp_json_encode_safe( $value ) {
	$encoded = json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	return false === $encoded ? '{}' : $encoded;
}
