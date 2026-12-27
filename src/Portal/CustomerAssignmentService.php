<?php
/**
 * Customer responsibility assignment (Phase 8.2 closure; BIZ-D021).
 *
 * The approved business rules require exactly one current PRIMARY
 * responsible Marketer per customer, immediate revocation on
 * reassignment/take-back, append-only audit history, and a hard
 * separation between operational assignment and commercial attribution.
 * The approved records deliberately do not prescribe a customer entity or
 * schema, so the technical representation here is minimal and additive:
 *
 *   - customer user meta `sma_customer_primary_marketer` holds the single
 *     current assignment:
 *       [ marketer, principal (PrincipalRef key), at, actor ]
 *   - customer user meta `sma_customer_assignment_history` is the
 *     append-only audit trail (action, previous/new Marketer, Principal,
 *     actor, timestamp, reason).
 *
 * Assignment does NOT create, change or delete any order, attribution,
 * commission or agreement record. Attribution remains the historical
 * commercial entitlement and is never rewritten here.
 *
 * Authorization: only the supervising Representative of the target
 * Marketer may assign/reassign/revoke/take back, and only inside the
 * Principal that Representative resolved to. A System Administrator is
 * not a portal actor and is refused.
 *
 * Administration UI/workflow and correction-approval rules remain OPEN in
 * customer-management.md §12; this class is the enforcement seam only.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CustomerAssignmentService {

	const META_ASSIGNMENT = 'sma_customer_primary_marketer';
	const META_HISTORY    = 'sma_customer_assignment_history';

	const ACTION_ASSIGNED   = 'assigned';
	const ACTION_REASSIGNED = 'reassigned';
	const ACTION_REVOKED    = 'revoked';
	const ACTION_TAKEN_BACK = 'taken_back';

	const ERR_INVALID_PARTY       = 'invalid_party';
	const ERR_NOT_REPRESENTATIVE  = 'not_representative';
	const ERR_NOT_ACTIVE_MARKETER = 'not_active_marketer';
	const ERR_NOT_SUPERVISOR      = 'not_supervisor';
	const ERR_NOT_CUSTOMER        = 'not_customer';
	const ERR_PRINCIPAL_MISMATCH  = 'principal_mismatch';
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
	 * The single current primary assignment, or null.
	 *
	 * @param int $customerId
	 * @return array{marketer: int, principal: string, at: int, actor: int}|null
	 */
	public function current( $customerId ) {
		$customerId = (int) $customerId;
		if ( $customerId < 1 || ! function_exists( 'get_user_meta' ) ) {
			return null;
		}

		$value = get_user_meta( $customerId, self::META_ASSIGNMENT, true );
		if ( ! is_array( $value ) ) {
			return null;
		}

		$marketer = (int) ( $value['marketer'] ?? 0 );
		if ( $marketer < 1 ) {
			return null;
		}

		return [
			'marketer'  => $marketer,
			'principal' => (string) ( $value['principal'] ?? '' ),
			'at'        => (int) ( $value['at'] ?? 0 ),
			'actor'     => (int) ( $value['actor'] ?? 0 ),
		];
	}

	/**
	 * Assign or reassign the primary responsible Marketer. Reassignment
	 * replaces the previous assignment in one write, so access changes on
	 * the next request; the previous Marketer is recorded as revoked.
	 *
	 * @param int          $actorId    Supervising Representative.
	 * @param int          $customerId Customer (WP user id).
	 * @param int          $marketerId New primary Marketer.
	 * @param PrincipalRef $principal  Acting Representative's Principal.
	 * @param string       $reason     Optional audit note.
	 * @return array{ok: bool, reason: string, changed: bool, previous: int}
	 */
	public function assign( $actorId, $customerId, $marketerId, PrincipalRef $principal, $reason = '' ) {
		$actorId    = (int) $actorId;
		$customerId = (int) $customerId;
		$marketerId = (int) $marketerId;

		$authorized = $this->authorize( $actorId, $marketerId );
		if ( ! $authorized['ok'] ) {
			return $this->failure( $authorized['reason'] );
		}
		if ( ! $this->isCustomer( $customerId ) ) {
			return $this->failure( self::ERR_NOT_CUSTOMER );
		}

		$principalKey = $principal->key();
		$previous     = $this->current( $customerId );

		// Never transfer an existing responsibility across Principals.
		if ( null !== $previous && $previous['principal'] !== $principalKey ) {
			return $this->failure( self::ERR_PRINCIPAL_MISMATCH );
		}
		if ( null !== $previous && $previous['marketer'] === $marketerId ) {
			return [
				'ok'       => true,
				'reason'   => '',
				'changed'  => false,
				'previous' => $marketerId,
			];
		}

		$now     = time();
		$history = $this->history( $customerId );

		if ( null !== $previous ) {
			$history[] = [
				'action'    => self::ACTION_REVOKED,
				'marketer'  => (int) $previous['marketer'],
				'principal' => (string) $previous['principal'],
				'actor'     => $actorId,
				'at'        => $now,
				'reason'    => 'reassigned',
			];
		}

		$action = null === $previous ? self::ACTION_ASSIGNED : self::ACTION_REASSIGNED;
		$history[] = [
			'action'    => $action,
			'marketer'  => $marketerId,
			'previous'  => null === $previous ? 0 : (int) $previous['marketer'],
			'principal' => $principalKey,
			'actor'     => $actorId,
			'at'        => $now,
			'reason'    => (string) $reason,
		];

		if ( ! function_exists( 'update_user_meta' ) ) {
			return $this->failure( self::ERR_PERSIST_FAILED );
		}

		update_user_meta( $customerId, self::META_HISTORY, $history );
		$updated = update_user_meta( $customerId, self::META_ASSIGNMENT, [
			'marketer'  => $marketerId,
			'principal' => $principalKey,
			'at'        => $now,
			'actor'     => $actorId,
		] );
		if ( false === $updated ) {
			return $this->failure( self::ERR_PERSIST_FAILED );
		}

		return [
			'ok'       => true,
			'reason'   => '',
			'changed'  => true,
			'previous' => null === $previous ? 0 : (int) $previous['marketer'],
		];
	}

	/**
	 * Revoke the current assignment. Immediate: the next read sees none.
	 *
	 * @param int          $actorId
	 * @param int          $customerId
	 * @param PrincipalRef $principal
	 * @param string       $reason
	 * @return array{ok: bool, reason: string, changed: bool, previous: int}
	 */
	public function revoke( $actorId, $customerId, PrincipalRef $principal, $reason = '' ) {
		return $this->clear( $actorId, $customerId, $principal, self::ACTION_REVOKED, $reason );
	}

	/**
	 * Representative take-back (explicit operation, same immediate effect).
	 *
	 * @param int          $actorId
	 * @param int          $customerId
	 * @param PrincipalRef $principal
	 * @param string       $reason
	 * @return array{ok: bool, reason: string, changed: bool, previous: int}
	 */
	public function takeBack( $actorId, $customerId, PrincipalRef $principal, $reason = '' ) {
		return $this->clear( $actorId, $customerId, $principal, self::ACTION_TAKEN_BACK, $reason );
	}

	/**
	 * Customers currently assigned to a Marketer inside one Principal.
	 *
	 * @param int          $marketerId
	 * @param PrincipalRef $principal
	 * @return int[]
	 */
	public function assignmentsForMarketer( $marketerId, PrincipalRef $principal ) {
		$marketerId = (int) $marketerId;
		if ( $marketerId < 1 || ! function_exists( 'get_users' ) ) {
			return [];
		}

		$ids = get_users( [ 'meta_key' => self::META_ASSIGNMENT, 'fields' => 'ID' ] );
		if ( ! is_array( $ids ) ) {
			return [];
		}

		$out = [];
		foreach ( $ids as $customerId ) {
			if ( $customerId instanceof \WP_User ) {
				$customerId = (int) $customerId->ID;
			}
			$current = $this->current( (int) $customerId );
			if ( null === $current || $current['marketer'] !== $marketerId ) {
				continue;
			}
			if ( $current['principal'] !== $principal->key() ) {
				continue;
			}
			$out[] = (int) $customerId;
		}

		sort( $out );

		return array_values( array_unique( $out ) );
	}

	/**
	 * Append-only audit history.
	 *
	 * @param int $customerId
	 * @return array<int, array<string, mixed>>
	 */
	public function history( $customerId ) {
		$customerId = (int) $customerId;
		if ( $customerId < 1 || ! function_exists( 'get_user_meta' ) ) {
			return [];
		}

		$history = get_user_meta( $customerId, self::META_HISTORY, true );

		return is_array( $history ) ? array_values( $history ) : [];
	}

	/**
	 * @param int    $actorId
	 * @param int    $customerId
	 * @param PrincipalRef $principal
	 * @param string $action
	 * @param string $reason
	 * @return array{ok: bool, reason: string, changed: bool, previous: int}
	 */
	private function clear( $actorId, $customerId, PrincipalRef $principal, $action, $reason ) {
		$actorId    = (int) $actorId;
		$customerId = (int) $customerId;

		$current = $this->current( $customerId );
		if ( null === $current ) {
			return [
				'ok'       => true,
				'reason'   => '',
				'changed'  => false,
				'previous' => 0,
			];
		}
		if ( $current['principal'] !== $principal->key() ) {
			return $this->failure( self::ERR_PRINCIPAL_MISMATCH );
		}

		$authorized = $this->authorize( $actorId, (int) $current['marketer'] );
		if ( ! $authorized['ok'] ) {
			return $this->failure( $authorized['reason'] );
		}

		$now     = time();
		$history = $this->history( $customerId );
		$history[] = [
			'action'    => (string) $action,
			'marketer'  => (int) $current['marketer'],
			'principal' => (string) $current['principal'],
			'actor'     => $actorId,
			'at'        => $now,
			'reason'    => (string) $reason,
		];

		if ( ! function_exists( 'update_user_meta' ) ) {
			return $this->failure( self::ERR_PERSIST_FAILED );
		}

		update_user_meta( $customerId, self::META_HISTORY, $history );
		$updated = update_user_meta( $customerId, self::META_ASSIGNMENT, [] );
		if ( false === $updated ) {
			return $this->failure( self::ERR_PERSIST_FAILED );
		}

		return [
			'ok'       => true,
			'reason'   => '',
			'changed'  => true,
			'previous' => (int) $current['marketer'],
		];
	}

	/**
	 * @param int $actorId
	 * @param int $marketerId
	 * @return array{ok: bool, reason: string}
	 */
	private function authorize( $actorId, $marketerId ) {
		if ( $actorId < 1 || $marketerId < 1 || $actorId === $marketerId ) {
			return [ 'ok' => false, 'reason' => self::ERR_INVALID_PARTY ];
		}
		if ( ! $this->gateway->userExists( $actorId ) || ! $this->gateway->userExists( $marketerId ) ) {
			return [ 'ok' => false, 'reason' => self::ERR_INVALID_PARTY ];
		}
		if ( ! $this->gateway->isRepresentative( $actorId )
			|| $this->gateway->userCan( $actorId, 'manage_options' ) ) {
			return [ 'ok' => false, 'reason' => self::ERR_NOT_REPRESENTATIVE ];
		}

		$profile = $this->gateway->enrollmentProfile( $marketerId, CommercialGateway::META_MARKETER );
		if ( ! is_array( $profile )
			|| AgreementVocabulary::ENROLLMENT_ACTIVE !== (string) ( $profile['status'] ?? '' ) ) {
			return [ 'ok' => false, 'reason' => self::ERR_NOT_ACTIVE_MARKETER ];
		}
		if ( (int) ( $profile['parent'] ?? 0 ) !== $actorId ) {
			return [ 'ok' => false, 'reason' => self::ERR_NOT_SUPERVISOR ];
		}

		return [ 'ok' => true, 'reason' => '' ];
	}

	/**
	 * A customer is a real user who is NOT a portal actor (no
	 * Representative, active Marketer or administrator). This prevents
	 * assignment from turning a privileged account into a "customer".
	 *
	 * @param int $customerId
	 * @return bool
	 */
	private function isCustomer( $customerId ) {
		$customerId = (int) $customerId;
		if ( $customerId < 1 || ! $this->gateway->userExists( $customerId ) ) {
			return false;
		}
		if ( $this->gateway->userCan( $customerId, 'manage_options' ) ) {
			return false;
		}
		if ( $this->gateway->userCan( $customerId, 'synergyAgent' ) ) {
			return false;
		}
		if ( $this->gateway->isRepresentative( $customerId ) ) {
			return false;
		}
		if ( null !== $this->gateway->enrollmentProfile( $customerId, CommercialGateway::META_MARKETER ) ) {
			return false;
		}

		return true;
	}

	/**
	 * @param string $reason
	 * @return array{ok: bool, reason: string, changed: bool, previous: int}
	 */
	private function failure( $reason ) {
		return [
			'ok'       => false,
			'reason'   => (string) $reason,
			'changed'  => false,
			'previous' => 0,
		];
	}
}
