<?php
/**
 * Representative agreement service (Phase 5).
 *
 * Vendor↔representative commercial agreements: creation, reading, listing
 * and CLOSED-vocabulary status transitions with append-only history.
 *
 * Enforced commercial rules (representation only — NO commission math,
 * NO settlement, NO attribution):
 *  - the vendor manages ONLY its own agreements (actor must be the vendor
 *    of record, or a dashboard administrator; representatives never gain
 *    any administrative privilege);
 *  - the party must be a legacy representative (P4.1 role) and must NOT
 *    hold an enrolled affiliate/marketer identity (one commercial category
 *    per user);
 *  - wholesale_prices / min_order_quantities are representative-exclusive
 *    terms; every referenced marketplace product must exist AND belong to
 *    this vendor under the LEGACY attribution rule (vendorOwnsProduct —
 *    adopted verbatim; the catalogue-availability policy itself stays an
 *    UNRESOLVED owner decision);
 *  - at most ONE active agreement per (vendor, party).
 *
 * Events (P4.3 approved dispatcher, scrub-safe ids-only payloads):
 *  - commercial.representative.agreement.created
 *  - commercial.representative.agreement.status_changed
 *
 * @package SMA\Commercial\Representatives
 */

namespace SMA\Commercial\Representatives;

use SMA\Commercial\Shared\AgreementTerms;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\AssignmentRecord;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Commercial\Shared\AgreementRecord;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;

final class RepresentativeAgreementService {

	const CATEGORY = AgreementVocabulary::CATEGORY_REPRESENTATIVES;

	const EVENT_CREATED        = 'commercial.representative.agreement.created';
	const EVENT_STATUS_CHANGED = 'commercial.representative.agreement.status_changed';

	/**
	 * Vendor id bound during terms validation (product-gate context).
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
		return self::CATEGORY;
	}

	/**
	 * Create a representative agreement.
	 *
	 * @param int                   $actorId  Acting user (vendor or admin).
	 * @param int                   $vendorId Owner/manager of the agreement.
	 * @param int                   $repId    Representative party.
	 * @param array<string, mixed>  $terms    Raw terms input (validated).
	 * @param array<string, int|null> $window Validity window [from, to] (optional).
	 * @param string                $status   Initial status: draft (default) | active.
	 * @return CommercialResult
	 */
	public function createAgreement(
		$actorId,
		$vendorId,
		$repId,
		array $terms,
		array $window = [ 'from' => null, 'to' => null ],
		$status = AgreementVocabulary::STATUS_DRAFT
	) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, self::CATEGORY );
		}

		$vendorId = (int) $vendorId;
		$repId    = (int) $repId;
		if ( $vendorId < 1 || $repId < 1 ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'ids' );
		}

		// Authorization: only the vendor of record manages its agreements
		// (or a dashboard administrator). Never an implicit commercial rank.
		if ( $actorId !== $vendorId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}
		if ( ! $this->isVendor( $vendorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_VENDOR, 'vendor' );
		}
		if ( $repId === $vendorId ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'vendor_as_party' );
		}

		// The party must be a representative — and ONLY a representative.
		if ( ! $this->gateway->userExists( $repId ) || ! $this->gateway->isRepresentative( $repId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_PARTY, 'not_representative' );
		}
		if ( $this->hasCrossCategoryEnrollment( $repId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_CROSS_CATEGORY, 'party' );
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
		$validated = AgreementTerms::validate( $terms, [ $this, 'productGate' ], true );
		$this->gatingVendor = null;
		if ( ! $validated['ok'] ) {
			return CommercialResult::fail( (string) $validated['code'], $validated['detail'] );
		}

		// One ACTIVE agreement per (vendor, party) — duplicate refusal.
		if ( $status === AgreementVocabulary::STATUS_ACTIVE
			&& $this->hasActiveAgreement( $vendorId, $repId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_OVERLAPPING_ACTIVE, 'vendor_party' );
		}

		return $this->persist( $vendorId, $repId, 0, '', $status, $validated['terms'], $from, $to, $actorId );
	}

	/**
	 * Read one agreement (vendor of record, its party, or admin only).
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
	 * List agreements visible to the actor in this category.
	 *
	 * @param int $actorId
	 * @return CommercialResult value = array of wire-shaped records (ids only
	 *                          content, ordered ascending).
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
			$agreement = $this->recordFrom( $record );
			if ( $agreement !== null
				&& ( $this->isAdmin( $actorId )
					|| (int) $agreement->vendorId() === $actorId
					|| (int) $agreement->partyId() === $actorId ) ) {
				$items[] = $agreement->toArray();
			}
		}

		return CommercialResult::ok( $items );
	}

	/**
	 * Transition an agreement's status through the CLOSED vocabulary.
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

		// Status management: the vendor of record or a dashboard
		// administrator only — the commercial party never mutates state.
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
	 * Product-ownership gate: legacy attribution rule, verbatim. Returns
	 * true when the product exists AND this vendor owns it; otherwise a
	 * typed ERR_* code (existence vs ownership distinguished internally,
	 * never echoed to the caller).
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
	 * Legacy seller gate: `synergyAgent` (granted to seller-side roles per
	 * the P4.1 model). This is a capability check — never role equality.
	 *
	 * @param int $vendorId
	 * @return bool
	 */
	private function isVendor( $vendorId ) {
		return $this->gateway->userExists( $vendorId )
			&& $this->gateway->userCan( $vendorId, 'synergyAgent' );
	}

	/**
	 * One commercial category per user: affiliate/marketer enrollment
	 * profiles refuse representative agreements.
	 *
	 * @param int $userId
	 * @return bool
	 */
	private function hasCrossCategoryEnrollment( $userId ) {
		return $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_AFFILIATE ) !== null
			|| $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER ) !== null;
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

		return isset( $state['representatives'] ) && $state['representatives'] === true;
	}

	/**
	 * Persist a new agreement record and publish its creation event.
	 *
	 * @param int                   $vendorId
	 * @param int                   $partyId
	 * @param int                   $sponsorId
	 * @param string                $sponsorType
	 * @param string                $status
	 * @param array<string, mixed>  $terms
	 * @param int|null              $from
	 * @param int|null              $to
	 * @param int                   $actorId
	 * @return CommercialResult
	 */
	private function persist( $vendorId, $partyId, $sponsorId, $sponsorType, $status, array $terms, $from, $to, $actorId ) {
		$now     = $this->gateway->currentTime();
		$history = AgreementVocabulary::historyEntry( [], 1, $now, 'created', $status, $actorId );

		$id = $this->gateway->insertAgreement( [
			'category'    => self::CATEGORY,
			'vendor'      => $vendorId,
			'party'       => $partyId,
			'sponsor'     => $sponsorId,
			'sponsorType' => $sponsorType,
			'status'      => $status,
			'terms'       => $terms,
			'validFrom'   => $from,
			'validTo'     => $to,
			'history'     => $history,
		] );
		if ( $id === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_RECORD, 'persist' );
		}

		$record = $this->gateway->readAgreement( $id );
		$obj    = $this->recordFrom( $record );
		if ( $obj === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_RECORD, 'reread' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_CREATED, [
			'agreement_id' => $obj->id(),
			'vendor_id'    => $obj->vendorId(),
			'party_id'     => $obj->partyId(),
			'status'       => $obj->status(),
		] ) );

		return CommercialResult::ok( $obj->toArray() );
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

		$obj = $this->recordFrom( $record );
		if ( $obj === null ) {
			return [ 'ok' => false, 'code' => AgreementVocabulary::ERR_UNKNOWN_RECORD, 'detail' => 'shape', 'record' => null ];
		}

		if ( $actorId !== $obj->vendorId() && $actorId !== $obj->partyId() && ! $this->isAdmin( $actorId ) ) {
			return [ 'ok' => false, 'code' => AgreementVocabulary::ERR_NOT_AUTHORIZED, 'detail' => 'actor', 'record' => null ];
		}

		return [ 'ok' => true, 'code' => null, 'detail' => null, 'record' => $obj ];
	}

	/**
	 * Closed-vocabulary status transition with append-only history.
	 *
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
			'id'     => $record->id(),
			'from'   => $from,
			'to'     => $toStatus,
			'at'     => $now,
		] );
	}

	/**
	 * @param array<string, mixed>|null $record Gateway record (or null).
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
