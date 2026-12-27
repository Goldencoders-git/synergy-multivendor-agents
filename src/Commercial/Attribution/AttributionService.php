<?php
/**
 * Attribution service (Phase 6) — the attribution DOMAIN.
 *
 * ATTRIBUTION RULES (all id-keyed; never product names/titles):
 *
 *  - A sale (order) associates with commercial participants through the
 *    Phase 5 agreement/assignment structures and the ADOPTED legacy
 *    vendor-catalogue rule (gateway::vendorOwnsProduct, P5 §2): an item
 *    whose product author fails the seller gate is never attributed.
 *  - Candidate discovery per (order, product):
 *      * affiliate: ACTIVE affiliate agreement whose vendor owns the
 *        product (approval = explicit vendor authorization) and whose
 *        eligible_products term covers the product (empty = whole
 *        catalogue, the established P5 term semantics);
 *      * marketer: ACTIVE assignment for the product whose authorizing
 *        agreement is ACTIVE; the network ROOT is the prospective
 *        participant; representative sponsorship is carried as the
 *        sponsor trace (the delegation POLICY stays the unresolved Phase
 *        5 owner decision — nothing new is invented here).
 *  - INTEGRITY (approved Phase 6 brief §3):
 *      * at most ONE primary attribution per (order, product) — the
 *        FIRST recorded attribution wins forever; re-scans never rewrite
 *        history;
 *      * SIMULTANEOUS distinct candidates for one item produce ONE
 *        conflict record (ids-only) and NO primary: commission
 *        precedence is an unresolved OWNER decision, never invented;
 *      * repeated events never create duplicates (in-process dedupe
 *        immediately before insert — durable uniqueness remains the
 *        BLOCKED owner decision, unchanged).
 *  - Lifecycle: attributed → voided (order failed/cancelled BEFORE any
 *    commission obligation exists) or → refund_observed (ordered only;
 *    no amount math is permitted by any approved rule yet).
 *
 * Attribution is separate from commission calculation (CommissionService)
 * and separate from financial execution (the Core FinancialEngine).
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;

final class AttributionService {

	const SERVICE_PREFIX = 'commercial.attribution';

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

	/* ------------------------------------------------------------------
	 * Core lifecycle
	 * ----------------------------------------------------------------- */

	/**
	 * Attribution scan for one order (the `woocommerce_new_order` /
	 * `woocommerce_update_order` system flow — a server-side operation,
	 * never a user-callable surface; authorization for user VIEWS is via
	 * listForParticipant/readAttribution).
	 *
	 * @param int $orderId
	 * @return CommercialResult
	 */
	public function recordForOrder( $orderId ) {
		$items = $this->gateway->readOrderItems( (int) $orderId );
		if ( $items === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ORDER, 'order_unreadable' );
		}

		$recorded = [];
		$outcomes = [];
		foreach ( $items as $item ) {
			$outcome = $this->outcomeForItem( (int) $orderId, $item );
			$outcomes[] = $outcome;
			// `recorded` lists records CREATED BY THIS SCAN (new 'recorded'
			// primaries and new conflict records). Frozen re-scan outcomes
			// ('existing' — first attribution wins forever) are reported in
			// `items` only, never as new recordings.
			if ( $outcome['result'] === 'recorded'
				&& isset( $outcome['attribution'] ) && (int) $outcome['attribution'] > 0 ) {
				$recorded[] = (int) $outcome['attribution'];
			}
			if ( $outcome['result'] === 'conflict'
				&& isset( $outcome['conflict'] ) && (int) $outcome['conflict'] > 0 ) {
				$recorded[] = (int) $outcome['conflict'];
			}
		}

		return CommercialResult::ok( [
			'order' => (int) $orderId,
			'items' => $outcomes,
			'recorded' => $recorded,
		] );
	}

	/**
	 * Order failed/cancelled: void the attribution lifecycle. VOIDING IS
	 * REFUSED (typed, not silent) once commission obligations exist for
	 * the order — registered obligations require an owner-approved
	 * adjustment/refund rule; none exists, so nothing is ever mutated
	 * silently.
	 *
	 * @param int $orderId
	 * @return CommercialResult
	 */
	public function voidForOrder( $orderId ) {
		$records = $this->gateway->listAttributionIds( [
			'order' => (int) $orderId,
		] );
		if ( $records === [] ) {
			return CommercialResult::ok( [ 'order' => (int) $orderId, 'voided' => [], 'blocked' => [] ] );
		}

		$obligations = $this->gateway->listCommissionIds( [ 'order' => (int) $orderId ] );
		if ( $obligations !== [] ) {
			return CommercialResult::fail(
				AttributionVocabulary::ERR_INVALID_STATUS,
				'void_blocked_by_commissions'
			);
		}

		$voided = [];
		foreach ( $records as $id ) {
			$record = $this->gateway->readAttribution( (int) $id );
			if ( $record === null ) {
				continue; // Deleted concurrently: never fatal.
			}
			if ( $record['kind'] !== AttributionVocabulary::KIND_AFFILIATE
				&& $record['kind'] !== AttributionVocabulary::KIND_MARKETER ) {
				continue; // Conflict records are fact statements, not claims.
			}
			if ( $record['status'] !== AttributionVocabulary::ATTR_STATUS_ATTRIBUTED ) {
				continue; // Already terminal — lifecycle stays append-only.
			}
			$this->applyStatus( $record, AttributionVocabulary::ATTR_STATUS_VOIDED );
			$voided[] = (int) $id;
			$this->publish( AttributionVocabulary::EVENT_ATTRIBUTION_VOIDED, [
				'order'      => (int) $orderId,
				'attribution' => (int) $id,
			] );
		}

		return CommercialResult::ok( [ 'order' => (int) $orderId, 'voided' => $voided, 'blocked' => [] ] );
	}

	/**
	 * Refund observed (full or partial): the lifecycle moves to
	 * refund_observed on attributed records AND computed obligations. NO
	 * amount is recalculated, negated or refunded — the financial effect
	 * of refunds is OWNER DECISION REQUIRED and stays recorded as such.
	 *
	 * @param int   $orderId
	 * @param int   $refundId WooCommerce refund id (traceability anchor).
	 * @return CommercialResult
	 */
	public function observeRefund( $orderId, $refundId ) {
		$attributions = [];
		foreach ( $this->gateway->listAttributionIds( [ 'order' => (int) $orderId ] ) as $id ) {
			$record = $this->gateway->readAttribution( (int) $id );
			if ( $record === null
				|| $record['status'] !== AttributionVocabulary::ATTR_STATUS_ATTRIBUTED ) {
				continue;
			}
			$this->applyStatus( $record, AttributionVocabulary::ATTR_STATUS_REFUND );
			$attributions[] = (int) $id;
			$this->publish( AttributionVocabulary::EVENT_ATTRIBUTION_REFUND, [
				'order'      => (int) $orderId,
				'attribution' => (int) $id,
				'refund'     => (int) $refundId,
			] );
		}

		$commissions = [];
		foreach ( $this->gateway->listCommissionIds( [ 'order' => (int) $orderId ] ) as $id ) {
			$obligation = $this->gateway->readCommission( (int) $id );
			if ( $obligation === null
				|| $obligation['status'] === AttributionVocabulary::COMM_STATUS_REGISTERED
				|| $obligation['status'] === AttributionVocabulary::COMM_STATUS_REFUND_OBSERVED ) {
				if ( $obligation !== null
					&& $obligation['status'] === AttributionVocabulary::COMM_STATUS_REGISTERED ) {
					// A REGISTERED obligation is only annotated, never
					// mutated into anything that could look like money
					// movement: the registered state stays, the refund
					// observation is recorded in history.
					$this->appendCommissionHistory(
						$obligation,
						AttributionVocabulary::COMM_STATUS_REGISTERED,
						0,
						(int) $refundId
					);
					$commissions[] = (int) $id;
					$this->publish( AttributionVocabulary::EVENT_COMMISSION_REFUND, [
						'order'      => (int) $orderId,
						'commission' => (int) $id,
						'refund'     => (int) $refundId,
					] );
				}
				continue;
			}
			$this->applyCommissionStatus( $obligation, AttributionVocabulary::COMM_STATUS_REFUND_OBSERVED );
			$commissions[] = (int) $id;
			$this->publish( AttributionVocabulary::EVENT_COMMISSION_REFUND, [
				'order'      => (int) $orderId,
				'commission' => (int) $id,
				'refund'     => (int) $refundId,
			] );
		}

		return CommercialResult::ok( [
			'order'       => (int) $orderId,
			'refund'      => (int) $refundId,
			'attributions' => $attributions,
			'commissions' => $commissions,
		] );
	}

	/**
	 * Order modification observation. Pre-completion → a safe, idempotent
	 * re-scan of attribution. Post-completion (or terminal orders) → an
	 * observation history entry ONLY: modified bases might change
	 * calculated amounts and that adjustment semantics are OWNER DECISION
	 * REQUIRED — nothing is silently recomputed.
	 *
	 * @param int $orderId
	 * @return CommercialResult
	 */
	public function observeUpdate( $orderId ) {
		$status = $this->gateway->readOrderStatus( (int) $orderId );
		if ( $status === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ORDER, 'order_unreadable' );
		}
		if ( $status === AttributionVocabulary::ORDER_STATUS_COMPLETED
			|| $status === AttributionVocabulary::ORDER_STATUS_CANCELLED
			|| $status === AttributionVocabulary::ORDER_STATUS_FAILED
			|| $status === AttributionVocabulary::ORDER_STATUS_REFUNDED ) {
			return CommercialResult::ok( [ 'order' => (int) $orderId, 'action' => 'observation_only' ] );
		}

		$result = $this->recordForOrder( (int) $orderId );

		return CommercialResult::ok( [
			'order'  => (int) $orderId,
			'action' => 'rescan',
			'items'  => $result->isSuccess() ? $result->value()['items'] : [],
		] );
	}

	/* ------------------------------------------------------------------
	 * Authorized reads
	 * ----------------------------------------------------------------- */

	/**
	 * Participant view: a participant sees ONLY its own records;
	 * administrators (manage_options) may read any — enforcement is
	 * SERVER-SIDE (P6 §10).
	 *
	 * @param int $actorId      Authenticated caller.
	 * @param int $participantId Requested subject.
	 * @return CommercialResult
	 */
	public function listForParticipant( $actorId, $participantId ) {
		$isAdmin = $this->gateway->userCan( (int) $actorId, 'manage_options' );
		if ( ! $isAdmin && (int) $actorId !== (int) $participantId ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'participant_scope' );
		}

		$ids  = $this->gateway->listAttributionIds( [
			'party' => (int) $participantId,
		] );
		$items = [];
		foreach ( $ids as $id ) {
			$record = $this->gateway->readAttribution( (int) $id );
			if ( $record !== null ) {
				$items[] = $record;
			}
		}

		return CommercialResult::ok( [ 'items' => $items, 'total' => count( $items ) ] );
	}

	/**
	 * Authorized single-record read (ownership or admin only; unknown ids
	 * never leak).
	 *
	 * @param int $actorId
	 * @param int $attributionId
	 * @return CommercialResult
	 */
	public function readAttribution( $actorId, $attributionId ) {
		$record = $this->gateway->readAttribution( (int) $attributionId );
		if ( $record === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ATTRIBUTION, 'attribution' );
		}

		$isAdmin = $this->gateway->userCan( (int) $actorId, 'manage_options' );
		if ( ! $isAdmin && (int) $actorId !== (int) $record['party'] ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'participant_scope' );
		}

		return CommercialResult::ok( $record );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * One order-item scan outcome (private — the only state mutation
	 * path). Never mutates an existing record beyond the lifecycle via
	 * explicit status flows.
	 *
	 * @param int                   $orderId
	 * @param array<string, mixed>  $item Gateway-normalized row.
	 * @return array<string, mixed> Ids-only outcome descriptor.
	 */
	private function outcomeForItem( $orderId, array $item ) {
		$product = (int) $item['product'];
		$vendor  = (int) $item['vendor'];

		// Adopted legacy vendor-attribution gate (P5 §2 verbatim).
		if ( $vendor < 1 || ! $this->gateway->vendorOwnsProduct( $vendor, $product ) ) {
			return [ 'product' => $product, 'result' => 'skipped_no_vendor' ];
		}

		// Historical integrity: any existing record for (order, product)
		// freezes the scan outcome forever.
		$existing = $this->gateway->listAttributionIds( [
			'order'   => $orderId,
			'product' => $product,
		] );
		if ( $existing !== [] ) {
			return [ 'product' => $product, 'result' => 'existing', 'attribution' => (int) $existing[0] ];
		}

		$candidates = $this->candidatesForItem( $product, $vendor );
		if ( $candidates === [] ) {
			return [ 'product' => $product, 'result' => 'no_candidate' ];
		}

		$fingerprint = AttributionVocabulary::fingerprint( array_keys( $candidates ) );

		if ( count( $candidates ) > 1 ) {
			$conflictId = $this->insertRecord( [
				'order'       => $orderId,
				'product'     => $product,
				'vendor'      => $vendor,
				'kind'        => AttributionVocabulary::KIND_CONFLICT,
				'party'       => 0,
				'agreement'   => 0,
				'assignment'  => 0,
				'sponsorRep'  => 0,
				'sponsorType' => '',
				'status'      => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
				'fingerprint' => $fingerprint,
				'to'          => 'conflict',
			] );
			if ( $conflictId > 0 ) {
				$this->publish( AttributionVocabulary::EVENT_ATTRIBUTION_CONFLICT, [
					'order'   => $orderId,
					'product' => $product,
					'conflict' => $conflictId,
				] );
			}

			return [ 'product' => $product, 'result' => 'conflict', 'conflict' => $conflictId ];
		}

		$mark = array_keys( $candidates )[0];
		$data = $candidates[ $mark ];
		$attributionId = $this->insertRecord( array_merge( [
			'order'       => $orderId,
			'product'     => $product,
			'vendor'      => $vendor,
			'status'      => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
			'fingerprint' => $fingerprint,
			'to'          => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
		], $data ) );
		if ( $attributionId > 0 ) {
			$this->publish( AttributionVocabulary::EVENT_ATTRIBUTION_RECORDED, [
				'order'      => $orderId,
				'product'    => $product,
				'attribution' => $attributionId,
			] );
		}

		return [
			'product'    => $product,
			'result'     => 'recorded',
			'attribution' => $attributionId,
		];
	}

	/**
	 * Candidate discovery for one (product, vendor). Keys are
	 * 'kind:participant' marks, values carry the persistence payload.
	 *
	 * @param int $productId
	 * @param int $vendorId
	 * @return array<string, array<string, mixed>>
	 */
	private function candidatesForItem( $productId, $vendorId ) {
		$candidates = [];

		// Affiliate candidates: explicit vendor authorization.
		$affiliateIds = $this->gateway->listAgreementIds( [
			'category' => AgreementVocabulary::CATEGORY_AFFILIATES,
			'vendor'   => $vendorId,
			'status'   => AgreementVocabulary::STATUS_ACTIVE,
		] );
		foreach ( $affiliateIds as $agreementId ) {
			$agreement = $this->gateway->readAgreement( (int) $agreementId );
			if ( $agreement === null ) {
				continue;
			}
			$eligible = isset( $agreement['terms']['eligible_products'] ) && is_array( $agreement['terms']['eligible_products'] )
				? $agreement['terms']['eligible_products'] : [];
			if ( ! AttributionVocabulary::coversProduct( $eligible, $productId ) ) {
				continue;
			}
			$party = (int) $agreement['party'];
			if ( $party < 1 ) {
				continue;
			}
			$candidates[ AttributionVocabulary::KIND_AFFILIATE . ':' . $party ] = [
				'kind'        => AttributionVocabulary::KIND_AFFILIATE,
				'party'       => $party,
				'agreement'   => (int) $agreementId,
				'assignment'  => 0,
				'sponsorRep'  => 0,
				'sponsorType' => '',
			];
		}

		// Marketer candidates: active assignment + active authorizing
		// agreement. The network ROOT is the primary participant.
		$assignmentIds = $this->gateway->listAssignmentIds( [
			'product' => $productId,
			'status'  => AgreementVocabulary::ASSIGNMENT_ACTIVE,
		] );
		foreach ( $assignmentIds as $assignmentId ) {
			$assignment = $this->gateway->readAssignment( (int) $assignmentId );
			if ( $assignment === null ) {
				continue;
			}
			$agreement = $this->gateway->readAgreement( (int) $assignment['agreement'] );
			if ( $agreement === null
				|| (string) $agreement['status'] !== AgreementVocabulary::STATUS_ACTIVE
				|| (string) $agreement['category'] !== AgreementVocabulary::CATEGORY_MARKETERS ) {
				continue;
			}
			$eligible = isset( $agreement['terms']['eligible_products'] ) && is_array( $agreement['terms']['eligible_products'] )
				? $agreement['terms']['eligible_products'] : [];
			if ( ! AttributionVocabulary::coversProduct( $eligible, $productId ) ) {
				continue;
			}
			$root = (int) $assignment['root'];
			if ( $root < 1 ) {
				continue;
			}
			$candidates[ AttributionVocabulary::KIND_MARKETER . ':' . $root ] = [
				'kind'        => AttributionVocabulary::KIND_MARKETER,
				'party'       => $root,
				'agreement'   => (int) $assignment['agreement'],
				'assignment'  => (int) $assignmentId,
				'sponsorRep'  => (string) $agreement['sponsorType'] === AgreementVocabulary::SPONSOR_REPRESENTATIVE
					? (int) $agreement['sponsor'] : 0,
				'sponsorType' => (string) $agreement['sponsorType'],
			];
		}

		return $candidates;
	}

	/**
	 * Lifecycle status append (attributed → voided|refund_observed).
	 *
	 * @param array<string, mixed> $record
	 * @param string               $status
	 * @return void
	 */
	private function applyStatus( array $record, $status ) {
		$seq = count( $record['history'] ) + 1;
		$history = AttributionVocabulary::historyEntry(
			$record['history'],
			$seq,
			$this->gateway->currentTime(),
			(string) $record['status'],
			(string) $status,
			0
		);
		$this->gateway->updateAttributionMeta( (int) $record['id'], [
			CommercialGateway::ATTR_META_STATUS  => (string) $status,
			CommercialGateway::ATTR_META_HISTORY => $history,
		] );
	}

	/**
	 * Insert one attribution/conflict record (in-process uniqueness right
	 * before the WP-native insert — no durable unique index exists or is
	 * authorized; see the gateway's documented limits).
	 *
	 * @param array<string, mixed> $data
	 * @return int Post id (>0), 0 on refusal.
	 */
	private function insertRecord( array $data ) {
		$seq = 1;
		$history = AttributionVocabulary::historyEntry(
			[],
			$seq,
			$this->gateway->currentTime(),
			'bare',
			(string) $data['to'],
			0
		);

		$id = $this->gateway->insertAttribution( [
			'order'       => $data['order'],
			'product'     => $data['product'],
			'vendor'      => $data['vendor'],
			'kind'        => $data['kind'],
			'party'       => isset( $data['party'] ) ? $data['party'] : 0,
			'agreement'   => isset( $data['agreement'] ) ? $data['agreement'] : 0,
			'assignment'  => isset( $data['assignment'] ) ? $data['assignment'] : 0,
			'sponsorRep'  => isset( $data['sponsorRep'] ) ? $data['sponsorRep'] : 0,
			'sponsorType' => isset( $data['sponsorType'] ) ? $data['sponsorType'] : '',
			'status'      => $data['status'],
			'fingerprint' => $data['fingerprint'],
			'history'     => $history,
		] );

		return $id !== null ? (int) $id : 0;
	}

	/**
	 * Commission obligation lifecycle (set by CommissionService; kept as
	 * the shared service surface so refund observation covers BOTH
	 * domains consistently).
	 *
	 * @param array<string, mixed> $obligation
	 * @param string               $status
	 * @return void
	 */
	public function applyCommissionStatus( array $obligation, $status ) {
		$seq = count( $obligation['history'] ) + 1;
		$history = AttributionVocabulary::historyEntry(
			$obligation['history'],
			$seq,
			$this->gateway->currentTime(),
			(string) $obligation['status'],
			(string) $status,
			0
		);
		$this->gateway->updateCommissionMeta( (int) $obligation['id'], [
			CommercialGateway::COMM_META_STATUS  => (string) $status,
			CommercialGateway::COMM_META_HISTORY => $history,
		] );
	}

	/**
	 * Append one status/history annotation to a commission obligation.
	 *
	 * WP10-2-D03 / R-26 fix: a duplicate refund event (same refund id
	 * delivered again) MUST NOT append another annotation. The first
	 * observation of a refund id is recorded (with the refund id as the
	 * traceability anchor); a replay of the SAME refund id returns false and
	 * writes nothing. Distinct refund ids still each get their own
	 * annotation. Historical entries without a refund key (older data) stay
	 * untouched.
	 *
	 * @param array<string, mixed> $obligation
	 * @param string               $status
	 * @param int                  $actorId
	 * @param int|null             $refundId Refund traceability anchor, or null.
	 * @return bool True when a new entry was appended.
	 */
	private function appendCommissionHistory( array $obligation, $status, $actorId, $refundId = null ) {
		$history = isset( $obligation['history'] ) && is_array( $obligation['history'] ) ? $obligation['history'] : [];
		if ( $refundId !== null ) {
			$refundId = (int) $refundId;
			foreach ( $history as $entry ) {
				if ( is_array( $entry )
					&& isset( $entry['refund'] )
					&& (int) $entry['refund'] === $refundId
					&& (string) ( $entry['from'] ?? '' ) === (string) $obligation['status']
					&& (string) ( $entry['to'] ?? '' ) === (string) $status ) {
					return false;
				}
			}
		}

		$seq = count( $history ) + 1;
		$history = AttributionVocabulary::historyEntry(
			$history,
			$seq,
			$this->gateway->currentTime(),
			(string) $obligation['status'],
			(string) $status,
			$actorId
		);
		if ( $refundId !== null ) {
			$history[ count( $history ) - 1 ]['refund'] = $refundId;
		}
		$this->gateway->updateCommissionMeta( (int) $obligation['id'], [
			CommercialGateway::COMM_META_HISTORY => $history,
		] );

		return true;
	}

	/**
	 * @param string $name
	 * @param array<string, mixed> $payload ids-only.
	 * @return void
	 */
	private function publish( $name, array $payload ) {
		if ( $this->events !== null ) {
			$this->events->dispatch( new GenericEvent( $name, $payload ) );
		}
	}
}
