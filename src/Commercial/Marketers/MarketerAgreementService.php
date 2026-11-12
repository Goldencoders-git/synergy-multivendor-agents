<?php
/**
 * Marketer agreement service (Phase 5).
 *
 * Vendor-specific OR representative-sponsored agreements:
 *  - sponsor_type = 'vendor': the authorizing user is a vendor (legacy
 *    seller gate); products in eligible_products must exist AND belong to
 *    that vendor (legacy catalogue rule);
 *  - sponsor_type = 'representative': the authorizing user holds the
 *    legacy representative role — the representative-owned subordinate
 *    network foundation. Product gating uses EXISTENCE ONLY here: which
 *    products a representative may delegate stays an UNRESOLVED owner
 *    policy and is deliberately NOT invented (documented in the report).
 *
 * Shared rules: the party must be an ACTIVE enrolled marketer; one active
 * agreement per (authority, party); closed status vocabulary + history;
 * approval vocabulary payer terms carry NO execution.
 *
 * Events: commercial.marketer.agreement.created / status_changed.
 *
 * @package SMA\Commercial\Marketers
 */

namespace SMA\Commercial\Marketers;

use SMA\Commercial\Shared\AgreementTerms;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Commercial\Shared\AgreementRecord;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;

final class MarketerAgreementService {

	const CATEGORY = AgreementVocabulary::CATEGORY_MARKETERS;

	const EVENT_CREATED        = 'commercial.marketer.agreement.created';
	const EVENT_STATUS_CHANGED = 'commercial.marketer.agreement.status_changed';

	/**
	 * Authority id bound during terms validation (vendor or representative).
	 *
	 * @var int|null
	 */
	private $gatingAuthority = null;

	/**
	 * @var bool True while the gate should enforce EXISTENCE-only.
	 */
	private $gatingExistenceOnly = false;

	/**
	 * @var EventDispatcherInterface
	 */
	private $events;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var MarketerEnrollmentService
	 */
	private $enrollment;

	/**
	 * @param EventDispatcherInterface    $events
	 * @param CommercialGateway           $gateway
	 * @param MarketerEnrollmentService   $enrollment
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway, MarketerEnrollmentService $enrollment ) {
		$this->events     = $events;
		$this->gateway    = $gateway;
		$this->enrollment = $enrollment;
	}

	/**
	 * @return string
	 */
	public function category() {
		return self::CATEGORY;
	}

	/**
	 * Create a marketer agreement.
	 *
	 * @param int                     $actorId   Authority of record or admin.
	 * @param int                     $authority Vendor OR representative.
	 * @param int                     $marketerId Party.
	 * @param string                  $sponsorType AgreementVocabulary::SPONSOR_*.
	 * @param array<string, mixed>    $terms      Raw terms.
	 * @param array<string, int|null> $window     Validity window.
	 * @param string                  $status     draft | active.
	 * @return CommercialResult
	 */
	public function createAgreement(
		$actorId,
		$authority,
		$marketerId,
		$sponsorType = AgreementVocabulary::SPONSOR_VENDOR,
		array $terms = [],
		array $window = [ 'from' => null, 'to' => null ],
		$status = AgreementVocabulary::STATUS_DRAFT
	) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, self::CATEGORY );
		}

		$authority  = (int) $authority;
		$marketerId = (int) $marketerId;
		if ( $authority < 1 || $marketerId < 1 ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'ids' );
		}
		if ( ! is_string( $sponsorType )
			|| ! AgreementVocabulary::inVocabulary( $sponsorType, AgreementVocabulary::MARKETER_SPONSORS ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_SPONSOR, 'sponsor_type' );
		}
		if ( $actorId !== $authority && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}
		if ( ! $this->authorityExists( $authority, $sponsorType ) ) {
			return CommercialResult::fail(
				$sponsorType === AgreementVocabulary::SPONSOR_VENDOR
					? AgreementVocabulary::ERR_INVALID_VENDOR
					: AgreementVocabulary::ERR_INVALID_SPONSOR,
				'authority'
			);
		}
		if ( $marketerId === $authority ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'authority_as_party' );
		}
		if ( ! $this->gateway->userExists( $marketerId )
			|| ! $this->enrollment->isActiveMarketer( $marketerId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'not_active_marketer' );
		}

		$status = is_string( $status ) ? $status : AgreementVocabulary::STATUS_DRAFT;
		if ( ! in_array( $status, [ AgreementVocabulary::STATUS_DRAFT, AgreementVocabulary::STATUS_ACTIVE ], true ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'initial_status' );
		}

		$from = isset( $window['from'] ) && is_int( $window['from'] ) ? $window['from'] : null;
		$to   = isset( $window['to'] ) && is_int( $window['to'] ) ? $window['to'] : null;
		if ( ! AgreementVocabulary::validWindow( $from, $to ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_VALIDITY, 'window' );
		}

		$this->gatingAuthority     = $authority;
		$this->gatingExistenceOnly = $sponsorType === AgreementVocabulary::SPONSOR_REPRESENTATIVE;
		$validated = AgreementTerms::validate( $terms, [ $this, 'productGate' ], false );
		$this->gatingAuthority     = null;
		$this->gatingExistenceOnly = false;
		if ( ! $validated['ok'] ) {
			return CommercialResult::fail( (string) $validated['code'], $validated['detail'] );
		}

		if ( $status === AgreementVocabulary::STATUS_ACTIVE
			&& $this->hasActiveAgreement( $authority, $marketerId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_OVERLAPPING_ACTIVE, 'authority_party' );
		}

		$now     = $this->gateway->currentTime();
		$history = AgreementVocabulary::historyEntry( [], 1, $now, 'created', $status, $actorId );

		$id = $this->gateway->insertAgreement( [
			'category'    => self::CATEGORY,
			'vendor'      => $authority, // rep-sponsored: representative id.
			'party'       => $marketerId,
			'sponsor'     => $authority,
			'sponsorType' => $sponsorType,
			'status'      => $status,
			'terms'       => $validated['terms'],
			'validFrom'   => $from,
			'validTo'     => $to,
			'history'     => $history,
		] );
		if ( $id === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_RECORD, 'persist' );
		}

		$record = $this->gateway->readAgreement( $id );
		$object = $this->recordFrom( $record );
		if ( $object === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_RECORD, 'reread' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_CREATED, [
			'agreement_id' => $object->id(),
			'sponsor_type' => $object->sponsorType(),
			'vendor_id'    => $object->vendorId(),
			'party_id'     => $object->partyId(),
			'status'       => $object->status(),
		] ) );

		return CommercialResult::ok( $object->toArray() );
	}

	/**
	 * Read one agreement (authority of record, its marketer, or admin).
	 *
	 * @param int $actorId
	 * @param int $agreementId
	 * @return CommercialResult
	 */
	public function readAgreement( $actorId, $agreementId ) {
		$access = $this->gateRecordAccess( $actorId, $agreementId );
		if ( ! $access['ok'] ) {
			return CommercialResult::fail( $access['code'], $access['detail'] );
		}

		return CommercialResult::ok( $access['record']->toArray() );
	}

	/**
	 * List agreements visible to the actor.
	 *
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function listAgreements( $actorId ) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, self::CATEGORY );
		}

		if ( $this->isAdmin( $actorId ) ) {
			$ids = $this->gateway->listAgreementIds( [ 'category' => self::CATEGORY ] );
		} elseif ( $this->gateway->userCan( $actorId, 'synergyAgent' )
			|| $this->gateway->isRepresentative( $actorId ) ) {
			$ids = $this->gateway->listAgreementIds( [ 'category' => self::CATEGORY, 'vendor' => $actorId ] );
		} else {
			$ids = $this->gateway->listAgreementIds( [ 'category' => self::CATEGORY, 'party' => $actorId ] );
		}

		$items = [];
		foreach ( $ids as $id ) {
			$record = $this->gateway->readAgreement( $id );
			if ( $record === null || (string) ( $record['category'] ?? '' ) !== self::CATEGORY ) {
				continue;
			}
			$object = $this->recordFrom( $record );
			if ( $object !== null
				&& ( $this->isAdmin( $actorId )
					|| (int) $object->vendorId() === $actorId
					|| (int) $object->partyId() === $actorId ) ) {
				$items[] = $object->toArray();
			}
		}

		return CommercialResult::ok( $items );
	}

	/**
	 * Closed-vocabulary status transition (authority or admin only).
	 *
	 * @param int    $actorId
	 * @param int    $agreementId
	 * @param string $toStatus
	 * @return CommercialResult
	 */
	public function changeStatus( $actorId, $agreementId, $toStatus ) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, self::CATEGORY );
		}

		$toStatus = is_string( $toStatus ) ? $toStatus : '';
		if ( $toStatus === '' ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'target' );
		}

		$access = $this->gateRecordAccess( $actorId, $agreementId );
		if ( ! $access['ok'] ) {
			return CommercialResult::fail( $access['code'], $access['detail'] );
		}
		if ( ! $this->isAdmin( $actorId ) && $access['record']->vendorId() !== $actorId ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		return $this->transition( $actorId, $access['record'], $toStatus );
	}

	/* ------------------------------------------------------------------ *
	 * Internals                                                           *
	 * ------------------------------------------------------------------ */

	/**
	 * Product gate: existence everywhere; vendor-ownership only for
	 * vendor-sponsored agreements (existence-only for representative
	 * sponsorship — unresolved owner policy, documented).
	 *
	 * @param int $productId
	 * @return true|string
	 */
	public function productGate( $productId ) {
		$authority = is_int( $this->gatingAuthority ) ? $this->gatingAuthority : 0;
		if ( $authority < 1 || ! $this->gateway->productExists( $productId ) ) {
			return AgreementVocabulary::ERR_INVALID_VENDOR;
		}

		if ( $this->gatingExistenceOnly ) {
			return true;
		}

		return $this->gateway->vendorOwnsProduct( $authority, $productId )
			? true
			: AgreementVocabulary::ERR_NOT_AUTHORIZED;
	}

	/**
	 * @param int    $authorityId
	 * @param string $sponsorType
	 * @return bool
	 */
	private function authorityExists( $authorityId, $sponsorType ) {
		if ( ! $this->gateway->userExists( $authorityId ) ) {
			return false;
		}

		return $sponsorType === AgreementVocabulary::SPONSOR_VENDOR
			? $this->gateway->userCan( $authorityId, 'synergyAgent' )
			: $this->gateway->isRepresentative( $authorityId );
	}

	/**
	 * @param int $actorId
	 * @return bool
	 */
	private function isAdmin( $actorId ) {
		return $this->gateway->userCan( (int) $actorId, 'manage_options' );
	}

	/**
	 * @param int $authorityId
	 * @param int $partyId
	 * @return bool
	 */
	private function hasActiveAgreement( $authorityId, $partyId ) {
		$ids = $this->gateway->listAgreementIds( [
			'category' => self::CATEGORY,
			'vendor'   => $authorityId,
			'party'    => $partyId,
			'status'   => AgreementVocabulary::STATUS_ACTIVE,
		] );

		return $ids !== [];
	}

	/**
	 * @return bool
	 */
	private function isEnabled() {
		$state = $this->gateway->moduleState();

		return isset( $state['marketers'] ) && $state['marketers'] === true;
	}

	/**
	 * @param int $actorId
	 * @param int $agreementId
	 * @return array{ok: bool, code: ?string, detail: ?string, record: ?AgreementRecord}
	 */
	private function gateRecordAccess( $actorId, $agreementId ) {
		$actorId = (int) $actorId;
		$record  = $this->gateway->readAgreement( (int) $agreementId );
		if ( $record === null || (string) $record['category'] !== self::CATEGORY ) {
			return [ 'ok' => false, 'code' => AgreementVocabulary::ERR_UNKNOWN_RECORD, 'detail' => null, 'record' => null ];
		}

		$object = $this->recordFrom( $record );
		if ( $object === null ) {
			return [ 'ok' => false, 'code' => AgreementVocabulary::ERR_UNKNOWN_RECORD, 'detail' => 'shape', 'record' => null ];
		}

		if ( $actorId !== $object->vendorId() && $actorId !== $object->partyId() && ! $this->isAdmin( $actorId ) ) {
			return [ 'ok' => false, 'code' => AgreementVocabulary::ERR_NOT_AUTHORIZED, 'detail' => 'actor', 'record' => null ];
		}

		return [ 'ok' => true, 'code' => null, 'detail' => null, 'record' => $object ];
	}

	/**
	 * @param int             $actorId
	 * @param AgreementRecord $record
	 * @param string          $toStatus
	 * @return CommercialResult
	 */
	private function transition( $actorId, AgreementRecord $record, $toStatus ) {
		$from = $record->status();
		if ( $from === $toStatus || ! AgreementVocabulary::canTransition( $from, $toStatus ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, $from . '->' . $toStatus );
		}

		$now = $this->gateway->currentTime();
		$history = AgreementVocabulary::historyEntry(
			$record->history(),
			count( $record->history() ) + 1,
			$now,
			$from,
			$toStatus,
			$actorId
		);

		$updated = $this->gateway->updateAgreementMeta( $record->id(), [
			CommercialGateway::META_STATUS  => $toStatus,
			CommercialGateway::META_HISTORY => $history,
		] );
		if ( ! $updated ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_RECORD, 'update' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_STATUS_CHANGED, [
			'agreement_id' => $record->id(),
			'from'         => $from,
			'to'           => $toStatus,
			'actor'        => (int) $actorId,
		] ) );

		return CommercialResult::ok( [
			'id'   => $record->id(),
			'from' => $from,
			'to'   => $toStatus,
			'at'   => $now,
		] );
	}

	/**
	 * @param array<string, mixed>|null $record
	 * @return AgreementRecord|null
	 */
	private function recordFrom( $record ) {
		if ( ! is_array( $record ) ) {
			return null;
		}
		if ( ! isset( $record['id'], $record['category'], $record['vendor'], $record['party'], $record['status'] ) ) {
			return null;
		}

		return new AgreementRecord(
			$record['id'],
			$record['category'],
			$record['vendor'],
			$record['party'],
			isset( $record['sponsor'] ) ? $record['sponsor'] : 0,
			isset( $record['sponsorType'] ) ? (string) $record['sponsorType'] : '',
			$record['status'],
			isset( $record['terms'] ) && is_array( $record['terms'] ) ? $record['terms'] : [],
			isset( $record['validFrom'] ) ? $record['validFrom'] : null,
			isset( $record['validTo'] ) ? $record['validTo'] : null,
			isset( $record['createdAt'] ) ? $record['createdAt'] : 0,
			isset( $record['history'] ) && is_array( $record['history'] ) ? $record['history'] : []
		);
	}
}
