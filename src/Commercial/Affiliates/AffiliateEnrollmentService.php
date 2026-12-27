<?php
/**
 * Affiliate enrollment service (Phase 5).
 *
 * INDEPENDENT affiliate identity and lifecycle, stored as user meta
 * under CommercialGateway::META_AFFILIATE:
 *
 *   { category, status, enrolled_at, updated_at, history[] }
 *
 * Rules enforced server-side:
 *  - self-enrollment only for the acting user (admin may enroll explicitly);
 *  - ONE commercial category per user: a legacy representative or an
 *    enrolled marketer CANNOT also hold an affiliate identity;
 *  - enroll â†’ active immediately (an affiliate identity needs no vendor
 *    to exist); explicit vendor authorization happens per-agreement;
 *  - the terminated state is terminal â€” the profile is PRESERVED (module
 *    disablement and termination must never erase history);
 *  - statuses are the closed ENROLLMENT_* vocabulary with an explicit
 *    transition map (activeâ†”suspended, active/suspendedâ†’terminated).
 *
 * Event: commercial.affiliate.enrolled (ids-only payload).
 *
 * @package SMA\Commercial\Affiliates
 */

namespace SMA\Commercial\Affiliates;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;

final class AffiliateEnrollmentService {

	const EVENT_ENROLLED = 'commercial.affiliate.enrolled';

	/**
	 * Closed enrollment transition map (from => allowed targets).
	 */
	const TRANSITIONS = [
		AgreementVocabulary::ENROLLMENT_ACTIVE    => [
			AgreementVocabulary::ENROLLMENT_SUSPENDED,
			AgreementVocabulary::ENROLLMENT_TERMINATED,
		],
		AgreementVocabulary::ENROLLMENT_SUSPENDED => [
			AgreementVocabulary::ENROLLMENT_ACTIVE,
			AgreementVocabulary::ENROLLMENT_TERMINATED,
		],
	];

	/**
	 * @var EventDispatcherInterface
	 */
	private $events;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @param EventDispatcherInterface $events
	 * @param CommercialGateway        $gateway
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway ) {
		$this->events  = $events;
		$this->gateway = $gateway;
	}

	/**
	 * @return string
	 */
	public function category() {
		return AgreementVocabulary::CATEGORY_AFFILIATES;
	}

	/**
	 * Enroll the acting user as an affiliate (self-enrollment, or admin).
	 *
	 * @param int    $actorId
	 * @param int    $userId Target user (defaults to the actor).
	 * @param string $status Initial status â€” admin may enroll suspended.
	 * @return CommercialResult
	 */
	public function enroll( $actorId, $userId = 0, $status = AgreementVocabulary::ENROLLMENT_ACTIVE ) {
		$actorId = (int) $actorId;
		$userId  = (int) $userId > 0 ? (int) $userId : $actorId;
		$status  = is_string( $status ) ? $status : AgreementVocabulary::ENROLLMENT_ACTIVE;

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_AFFILIATES );
		}
		if ( $userId !== $actorId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}
		if ( $status !== AgreementVocabulary::ENROLLMENT_ACTIVE
			&& $status !== AgreementVocabulary::ENROLLMENT_SUSPENDED ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'initial_status' );
		}
		if ( ! $this->gateway->userExists( $userId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'user' );
		}

		// Isolation: one commercial category per user â€” a representative
		// (legacy role) or an enrolled marketer cannot also be an affiliate.
		if ( $this->gateway->isRepresentative( $userId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_CROSS_CATEGORY, 'representative_role' );
		}
		if ( $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER ) !== null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_CROSS_CATEGORY, 'marketer_profile' );
		}

		// Duplicate enrollment: ANY prior affiliate profile (even terminated)
		// refuses re-enrollment â€” identity history is preserved, never reset.
		if ( $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_AFFILIATE ) !== null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_DUPLICATE_ENROLLMENT, 'affiliate_profile' );
		}

		$now      = $this->gateway->currentTime();
		$profile  = [
			'category'   => AgreementVocabulary::CATEGORY_AFFILIATES,
			'status'     => $status,
			'enrolled_at' => $now,
			'updated_at' => $now,
			'history'    => AgreementVocabulary::historyEntry( [], 1, $now, 'created', $status, $actorId ),
		];
		$persisted = $this->gateway->saveEnrollmentProfile( $userId, CommercialGateway::META_AFFILIATE, $profile );
		if ( ! $persisted ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'persist' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_ENROLLED, [
			'user_id' => $userId,
			'actor'   => $actorId,
			'status'  => $status,
		] ) );

		return CommercialResult::ok( [ 'user_id' => $userId, 'status' => $status, 'category' => AgreementVocabulary::CATEGORY_AFFILIATES ] );
	}

	/**
	 * Read the actor's own enrollment profile (admin may read any user's).
	 *
	 * @param int $actorId
	 * @param int $userId
	 * @return CommercialResult value = scrubbed profile (ids/state/history only).
	 */
	public function viewEnrollment( $actorId, $userId = 0 ) {
		$actorId = (int) $actorId;
		$userId  = (int) $userId > 0 ? (int) $userId : $actorId;

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_AFFILIATES );
		}
		if ( $userId !== $actorId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_AFFILIATE );
		if ( $profile === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'affiliate' );
		}

		return CommercialResult::ok( [
			'user_id'    => $userId,
			'category'   => AgreementVocabulary::CATEGORY_AFFILIATES,
			'status'     => (string) $profile['status'],
			'enrolled_at' => (int) $profile['enrolled_at'],
			'updated_at' => (int) $profile['updated_at'],
			'history'    => isset( $profile['history'] ) && is_array( $profile['history'] ) ? $profile['history'] : [],
		] );
	}

	/**
	 * Closed-vocabulary enrollment status transition.
	 *
	 * @param int    $actorId
	 * @param int    $userId
	 * @param string $toStatus
	 * @return CommercialResult
	 */
	public function changeEnrollmentStatus( $actorId, $userId, $toStatus ) {
		$actorId  = (int) $actorId;
		$userId   = (int) $userId;
		$toStatus = is_string( $toStatus ) ? $toStatus : '';

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_AFFILIATES );
		}
		if ( $toStatus === '' ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'target' );
		}
		if ( $userId !== $actorId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_AFFILIATE );
		if ( $profile === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'affiliate' );
		}

		$from = (string) $profile['status'];
		if ( $from === $toStatus || ! AgreementVocabulary::inVocabulary( $toStatus, AgreementVocabulary::ENROLLMENT_STATUSES ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, $from . '->' . $toStatus );
		}
		if ( ! isset( self::TRANSITIONS[ $from ] ) || ! in_array( $toStatus, self::TRANSITIONS[ $from ], true ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, $from . '->' . $toStatus );
		}

		$now        = $this->gateway->currentTime();
		$history    = AgreementVocabulary::historyEntry(
			isset( $profile['history'] ) && is_array( $profile['history'] ) ? $profile['history'] : [],
			isset( $profile['history'] ) && is_array( $profile['history'] ) ? count( $profile['history'] ) + 1 : 1,
			$now,
			$from,
			$toStatus,
			$actorId
		);
		$profile['status']     = $toStatus;
		$profile['updated_at'] = $now;
		$profile['history']    = $history;
		if ( ! $this->gateway->saveEnrollmentProfile( $userId, CommercialGateway::META_AFFILIATE, $profile ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'persist' );
		}

		$this->events->dispatch( new GenericEvent( 'commercial.affiliate.enrollment.status_changed', [
			'user_id' => $userId,
			'from'    => $from,
			'to'      => $toStatus,
			'actor'   => $actorId,
		] ) );

		return CommercialResult::ok( [ 'user_id' => $userId, 'from' => $from, 'to' => $toStatus, 'at' => $now ] );
	}

	/**
	 * Administrator enrollment status change (OD-M2).
	 *
	 * Service path for the administrator status route: administrator
	 * authority, module state, closed vocabulary and profile existence are
	 * enforced here; status persistence, the append-only history entry
	 * (from/to/actor/timestamp) and the status event are written exactly
	 * like the participant transition path. The administrator may move an
	 * existing enrollment between any of the four approved statuses. Other
	 * profile fields stay untouched.
	 *
	 * Setting the same status is an idempotent no-op (no new history entry).
	 *
	 * @param int    $actorId  Acting administrator.
	 * @param int    $userId   Target enrolled affiliate.
	 * @param string $toStatus One of ENROLLMENT_STATUSES.
	 * @return CommercialResult
	 */
	public function adminChangeEnrollmentStatus( $actorId, $userId, $toStatus ) {
		$actorId  = (int) $actorId;
		$userId   = (int) $userId;
		$toStatus = is_string( $toStatus ) ? $toStatus : '';

		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_AFFILIATES );
		}
		if ( ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}
		if ( ! AgreementVocabulary::inVocabulary( $toStatus, AgreementVocabulary::ENROLLMENT_STATUSES ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'target' );
		}

		$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_AFFILIATE );
		if ( $profile === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'affiliate' );
		}

		$from = (string) ( $profile['status'] ?? '' );
		if ( $from === $toStatus ) {
			return CommercialResult::ok( [
				'user_id' => $userId,
				'from'    => $from,
				'to'      => $toStatus,
				'changed' => false,
				'at'      => (int) ( $profile['updated_at'] ?? 0 ),
			] );
		}

		$now     = $this->gateway->currentTime();
		$history = isset( $profile['history'] ) && is_array( $profile['history'] ) ? $profile['history'] : [];
		$profile['status']     = $toStatus;
		$profile['updated_at'] = $now;
		$profile['history']    = AgreementVocabulary::historyEntry( $history, count( $history ) + 1, $now, $from, $toStatus, $actorId );
		if ( ! $this->gateway->saveEnrollmentProfile( $userId, CommercialGateway::META_AFFILIATE, $profile ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_ENROLLED, 'persist' );
		}

		$this->events->dispatch( new GenericEvent( 'commercial.affiliate.enrollment.status_changed', [
			'user_id' => $userId,
			'from'    => $from,
			'to'      => $toStatus,
			'actor'   => $actorId,
		] ) );

		return CommercialResult::ok( [
			'user_id' => $userId,
			'from'    => $from,
			'to'      => $toStatus,
			'changed' => true,
			'at'      => $now,
		] );
	}

	/**
	 * Is this user an enrolled affiliate in ACTIVE standing? (Used by the
	 * agreement service for explicit vendor-facing participation gates.)
	 *
	 * @param int $userId
	 * @return bool
	 */
	public function isActiveAffiliate( $userId ) {
		$profile = $this->gateway->enrollmentProfile( (int) $userId, CommercialGateway::META_AFFILIATE );

		return is_array( $profile )
			&& isset( $profile['status'] )
			&& $profile['status'] === AgreementVocabulary::ENROLLMENT_ACTIVE;
	}

	/* ------------------------------------------------------------------ */

	/**
	 * @param int $actorId
	 * @return bool
	 */
	private function isAdmin( $actorId ) {
		return $this->gateway->userCan( (int) $actorId, 'manage_options' );
	}

	/**
	 * @return bool
	 */
	private function isEnabled() {
		$state = $this->gateway->moduleState();

		return isset( $state['affiliates'] ) && $state['affiliates'] === true;
	}
}
