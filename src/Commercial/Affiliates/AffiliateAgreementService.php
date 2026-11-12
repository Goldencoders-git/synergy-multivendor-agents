<?php
/**
 * Affiliate agreement service (Phase 5).
 *
 * Vendor↔affiliate participation agreements. THE COMMERCIAL RULES:
 *  - explicit vendor authorization: the vendor of record itself (or a
 *    dashboard administrator) must create/manage the agreement — an
 *    affiliate can NEVER self-authorize participation with any vendor;
 *  - the affiliate party must hold an ACTIVE affiliate enrollment;
 *  - one active agreement per (vendor, affiliate party); SEPARATE vendors
 *    are fully legitimate — multi-vendor participation is the model;
 *  - agreement terms: AgreementTerms WITHOUT the representative-exclusive
 *    wholesale/min-order/subordinate terms; eligible_products are gated
 *    through the vendor catalogue (legacy ownership rule);
 *  - closed status vocabulary + append-only history.
 *
 * Events: commercial.affiliate.agreement.created / status_changed
 * (ids-only payloads).
 *
 * @package SMA\Commercial\Affiliates
 */

namespace SMA\Commercial\Affiliates;

use SMA\Commercial\Shared\AgreementTerms;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Commercial\Shared\AgreementRecord;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;

final class AffiliateAgreementService {

	const CATEGORY = AgreementVocabulary::CATEGORY_AFFILIATES;

	const EVENT_CREATED        = 'commercial.affiliate.agreement.created';
	const EVENT_STATUS_CHANGED = 'commercial.affiliate.agreement.status_changed';

	/**
	 * Vendor id bound during terms validation.
	 *
	 * @var int|null
	 */
	private $gatingVendor = null;

	/**
	 * @var EventDispatcherInterface
	 */
	private $events;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var AffiliateEnrollmentService
	 */
	private $enrollment;

	/**
	 * @param EventDispatcherInterface    $events
	 * @param CommercialGateway           $gateway
	 * @param AffiliateEnrollmentService  $enrollment
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway, AffiliateEnrollmentService $enrollment ) {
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
	 * Create a participation agreement (vendor authorization is the call).
	 *
	 * @param int                     $actorId     Acting user (vendor or admin).
	 * @param int                     $vendorId    Vendor of record.
	 * @param int                     $affiliateId Affiliate party.
	 * @param array<string, mixed>    $terms       Raw terms input.
	 * @param array<string, int|null> $window      [from, to] validity.
	 * @param string                  $status      draft (default) | active.
	 * @return CommercialResult
	 */
	public function createAgreement(
		$actorId,
		$vendorId,
		$affiliateId,
		array $terms,
		array $window = [ 'from' => null, 'to' => null ],
		$status = AgreementVocabulary::STATUS_DRAFT
	) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, self::CATEGORY );
		}

		$vendorId    = (int) $vendorId;
		$affiliateId = (int) $affiliateId;
		if ( $vendorId < 1 || $affiliateId < 1 ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'ids' );
		}
		if ( $actorId !== $vendorId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}
		if ( ! $this->isVendor( $vendorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_VENDOR, 'vendor' );
		}
		if ( $affiliateId === $vendorId ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'vendor_as_party' );
		}
		if ( ! $this->gateway->userExists( $affiliateId )
			|| ! $this->enrollment->isActiveAffiliate( $affiliateId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'not_active_affiliate' );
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

		$this->gatingVendor = $vendorId;
		$validated = AgreementTerms::validate( $terms, [ $this, 'productGate' ], false );
		$this->gatingVendor = null;
		if ( ! $validated['ok'] ) {
			return CommercialResult::fail( (string) $validated['code'], $validated['detail'] );
		}

		if ( $status === AgreementVocabulary::STATUS_ACTIVE
			&& $this->hasActiveAgreement( $vendorId, $affiliateId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_OVERLAPPING_ACTIVE, 'vendor_party' );
		}

		$now     = $this->gateway->currentTime();
		$history = AgreementVocabulary::historyEntry( [], 1, $now, 'created', $status, $actorId );

		$id = $this->gateway->insertAgreement( [
			'category'    => self::CATEGORY,
			'vendor'      => $vendorId,
			'party'       => $affiliateId,
			'sponsor'     => 0,
			'sponsorType' => '',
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
			'vendor_id'    => $object->vendorId(),
			'party_id'     => $object->partyId(),
			'status'       => $object->status(),
		] ) );

		return CommercialResult::ok( $object->toArray() );
	}

	/**
	 * Read one agreement (vendor of record, its affiliate, or admin).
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
		} elseif ( $this->isVendor( $actorId ) ) {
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
	 * Closed-vocabulary status transition (vendor of record or admin only).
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
	 * Product gate: legacy vendor-catalogue ownership rule (verbatim).
	 *
	 * @param int $productId
	 * @return true|string
	 */
	public function productGate( $productId ) {
		$vendorId = is_int( $this->gatingVendor ) ? $this->gatingVendor : 0;
		if ( $vendorId < 1 || ! $this->gateway->productExists( $productId ) ) {
			return AgreementVocabulary::ERR_INVALID_VENDOR;
		}

		return $this->gateway->vendorOwnsProduct( $vendorId, $productId )
			? true
			: AgreementVocabulary::ERR_NOT_AUTHORIZED;
	}

	/**
	 * @param int $actorId
	 * @return bool
	 */
	private function isAdmin( $actorId ) {
		return $this->gateway->userCan( (int) $actorId, 'manage_options' );
	}

	/**
	 * Legacy seller-gate capability check (never role equality).
	 *
	 * @param int $vendorId
	 * @return bool
	 */
	private function isVendor( $vendorId ) {
		return $this->gateway->userExists( $vendorId )
			&& $this->gateway->userCan( $vendorId, 'synergyAgent' );
	}

	/**
	 * @param int $vendorId
	 * @param int $partyId
	 * @return bool
	 */
	private function hasActiveAgreement( $vendorId, $partyId ) {
		$ids = $this->gateway->listAgreementIds( [
			'category' => self::CATEGORY,
			'vendor'   => $vendorId,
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

		return isset( $state['affiliates'] ) && $state['affiliates'] === true;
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
