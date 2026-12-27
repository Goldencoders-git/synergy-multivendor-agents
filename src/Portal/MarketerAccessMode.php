<?php
/**
 * Marketer access mode (Phase 8.2 closure; BIZ-D021).
 *
 * The Representative assigns the Marketer type (Online | Offline) and may
 * change it later; a change affects future access only (marketers.md §4).
 * The approved business rules do not prescribe a storage shape, so this
 * class keeps the technical detail deliberately small and additive:
 *
 *   - user meta `sma_marketer_access_mode` holds `online` | `offline`;
 *   - an absent/invalid value resolves to Online. That default is the
 *     privacy-safe one: it never grants contact access by accident.
 *   - every accepted change appends an audit entry (previous mode, new
 *     mode, actor, timestamp, reason) to
 *     `sma_marketer_access_mode_history`.
 *
 * Authorization: only the Marketer's supervising Representative may set
 * the mode. A System Administrator is not a portal actor (P8-D7) and is
 * therefore refused here as well; administrator-wide writes stay in
 * wp-admin and never become a portal capability.
 *
 * No order, attribution, agreement or financial record is touched.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MarketerAccessMode {

	const META_MODE    = 'sma_marketer_access_mode';
	const META_HISTORY = 'sma_marketer_access_mode_history';

	const MODE_ONLINE  = 'online';
	const MODE_OFFLINE = 'offline';

	const ERR_INVALID_MODE        = 'invalid_mode';
	const ERR_INVALID_PARTY       = 'invalid_party';
	const ERR_NOT_REPRESENTATIVE  = 'not_representative';
	const ERR_NOT_ACTIVE_MARKETER = 'not_active_marketer';
	const ERR_NOT_SUPERVISOR      = 'not_supervisor';
	const ERR_PERSIST_FAILED      = 'persist_failed';

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @param CommercialGateway|null $gateway
	 */
	public function __construct( $gateway = null ) {
		$this->gateway = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
	}

	/**
	 * Current mode. Anything that is not an explicit `offline` is Online:
	 * the fail-safe default is the privacy-restrictive one.
	 *
	 * @param int $marketerId
	 * @return string
	 */
	public function mode( $marketerId ) {
		$marketerId = (int) $marketerId;
		if ( $marketerId < 1 || ! function_exists( 'get_user_meta' ) ) {
			return self::MODE_ONLINE;
		}

		$value = (string) get_user_meta( $marketerId, self::META_MODE, true );

		return self::MODE_OFFLINE === $value ? self::MODE_OFFLINE : self::MODE_ONLINE;
	}

	/**
	 * @param int $marketerId
	 * @return bool
	 */
	public function isOffline( $marketerId ) {
		return self::MODE_OFFLINE === $this->mode( $marketerId );
	}

	/**
	 * Contact access is exactly the Offline mode (BIZ-D021). It is a
	 * server-side derivation, never a request parameter.
	 *
	 * @param int $marketerId
	 * @return bool
	 */
	public function allowsContact( $marketerId ) {
		return $this->isOffline( $marketerId );
	}

	/**
	 * Assign or change the type. Only the supervising Representative.
	 *
	 * @param int    $actorId    Authenticated acting user.
	 * @param int    $marketerId Target Marketer.
	 * @param string $mode       online|offline.
	 * @param string $reason     Optional audit note.
	 * @return array{ok: bool, reason: string, changed: bool, mode: string}
	 */
	public function setMode( $actorId, $marketerId, $mode, $reason = '' ) {
		$actorId    = (int) $actorId;
		$marketerId = (int) $marketerId;
		$mode       = is_string( $mode ) ? strtolower( trim( $mode ) ) : '';

		if ( ! in_array( $mode, [ self::MODE_ONLINE, self::MODE_OFFLINE ], true ) ) {
			return $this->failure( self::ERR_INVALID_MODE );
		}
		if ( $actorId < 1 || $marketerId < 1 || $actorId === $marketerId ) {
			return $this->failure( self::ERR_INVALID_PARTY );
		}
		if ( ! $this->gateway->userExists( $marketerId ) || ! $this->gateway->userExists( $actorId ) ) {
			return $this->failure( self::ERR_INVALID_PARTY );
		}
		if ( ! $this->gateway->isRepresentative( $actorId )
			|| $this->gateway->userCan( $actorId, 'manage_options' ) ) {
			return $this->failure( self::ERR_NOT_REPRESENTATIVE );
		}

		$profile = $this->gateway->enrollmentProfile( $marketerId, CommercialGateway::META_MARKETER );
		if ( ! is_array( $profile )
			|| AgreementVocabulary::ENROLLMENT_ACTIVE !== (string) ( $profile['status'] ?? '' ) ) {
			return $this->failure( self::ERR_NOT_ACTIVE_MARKETER );
		}
		if ( (int) ( $profile['parent'] ?? 0 ) !== $actorId ) {
			return $this->failure( self::ERR_NOT_SUPERVISOR );
		}

		$previous = $this->mode( $marketerId );
		if ( $previous === $mode ) {
			return [
				'ok'      => true,
				'reason'  => '',
				'changed' => false,
				'mode'    => $previous,
			];
		}

		$now = time();
		$history = $this->history( $marketerId );
		$history[] = [
			'action' => 'access_mode_changed',
			'from'   => $previous,
			'to'     => $mode,
			'actor'  => $actorId,
			'at'     => $now,
			'reason' => (string) $reason,
		];

		if ( ! function_exists( 'update_user_meta' ) ) {
			return $this->failure( self::ERR_PERSIST_FAILED );
		}

		update_user_meta( $marketerId, self::META_HISTORY, $history );
		$updated = update_user_meta( $marketerId, self::META_MODE, $mode );
		if ( false === $updated ) {
			return $this->failure( self::ERR_PERSIST_FAILED );
		}

		return [
			'ok'      => true,
			'reason'  => '',
			'changed' => true,
			'mode'    => $mode,
		];
	}

	/**
	 * Self-service mode change (PO decision 2026-12-18): a Marketer may
	 * change their OWN Online/Offline status. The actor id is the
	 * authenticated identity; no client-supplied target is accepted.
	 *
	 * @param int    $actorId Authenticated Marketer user id.
	 * @param string $mode    online|offline.
	 * @param string $reason  Optional audit note.
	 * @return array{ok: bool, reason: string, changed: bool, mode: string}
	 */
	public function setOwnMode( $actorId, $mode, $reason = '' ) {
		$actorId = (int) $actorId;
		$mode    = is_string( $mode ) ? strtolower( trim( $mode ) ) : '';

		if ( ! in_array( $mode, [ self::MODE_ONLINE, self::MODE_OFFLINE ], true ) ) {
			return $this->failure( self::ERR_INVALID_MODE );
		}
		if ( $actorId < 1 || ! $this->gateway->userExists( $actorId ) ) {
			return $this->failure( self::ERR_INVALID_PARTY );
		}
		if ( $this->gateway->userCan( $actorId, 'manage_options' ) ) {
			return $this->failure( self::ERR_NOT_ACTIVE_MARKETER );
		}

		$profile = $this->gateway->enrollmentProfile( $actorId, CommercialGateway::META_MARKETER );
		if ( ! is_array( $profile )
			|| AgreementVocabulary::ENROLLMENT_ACTIVE !== (string) ( $profile['status'] ?? '' ) ) {
			return $this->failure( self::ERR_NOT_ACTIVE_MARKETER );
		}
		if ( (int) ( $profile['parent'] ?? 0 ) < 1 ) {
			return $this->failure( self::ERR_NOT_SUPERVISOR );
		}

		return $this->persistMode( $actorId, $mode, $actorId, $reason, 'self' );
	}

	/**
	 * Write the mode + append-only audit entry. Shared by the supervisor
	 * and self-service paths.
	 *
	 * @param int    $marketerId Target Marketer.
	 * @param string $mode       Validated mode.
	 * @param int    $actorId    Acting user.
	 * @param string $reason     Optional note.
	 * @param string $source     supervisor|self.
	 * @return array{ok: bool, reason: string, changed: bool, mode: string}
	 */
	private function persistMode( $marketerId, $mode, $actorId, $reason, $source ) {
		$previous = $this->mode( $marketerId );
		if ( $previous === $mode ) {
			return [
				'ok'      => true,
				'reason'  => '',
				'changed' => false,
				'mode'    => $previous,
			];
		}

		$history = $this->history( $marketerId );
		$history[] = [
			'action' => 'access_mode_changed',
			'from'   => $previous,
			'to'     => $mode,
			'actor'  => (int) $actorId,
			'source' => (string) $source,
			'at'     => time(),
			'reason' => (string) $reason,
		];

		if ( ! function_exists( 'update_user_meta' ) ) {
			return $this->failure( self::ERR_PERSIST_FAILED );
		}

		update_user_meta( $marketerId, self::META_HISTORY, $history );
		$updated = update_user_meta( $marketerId, self::META_MODE, $mode );
		if ( false === $updated ) {
			return $this->failure( self::ERR_PERSIST_FAILED );
		}

		return [
			'ok'      => true,
			'reason'  => '',
			'changed' => true,
			'mode'    => $mode,
		];
	}

	/**
	 * Append-only audit history (who, when, why). Returns a copy.
	 *
	 * @param int $marketerId
	 * @return array<int, array<string, mixed>>
	 */
	public function history( $marketerId ) {
		$marketerId = (int) $marketerId;
		if ( $marketerId < 1 || ! function_exists( 'get_user_meta' ) ) {
			return [];
		}

		$history = get_user_meta( $marketerId, self::META_HISTORY, true );

		return is_array( $history ) ? array_values( $history ) : [];
	}

	/**
	 * @param string $reason
	 * @return array{ok: bool, reason: string, changed: bool, mode: string}
	 */
	private function failure( $reason ) {
		return [
			'ok'      => false,
			'reason'  => (string) $reason,
			'changed' => false,
			'mode'    => self::MODE_ONLINE,
		];
	}
}
