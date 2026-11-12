<?php
/**
 * Network assignment service (Phase 5).
 *
 * Promotion assignments of marketplace products to commercial networks.
 * THE APPROVED RULES, enforced server-side:
 *
 *  - a marketplace product is identified by its Marketplace Product ID
 *    (WP product post id) — NEVER by title or display name;
 *  - within ONE network, a given product id cannot have overlapping
 *    ACTIVE vendor promotion assignments: create refuses when any active
 *    assignment carries the same (network root, product);
 *  - REASSIGNMENT is permitted only after the previous assignment ENDED
 *    and its outstanding orders/commissions state was RESOLVED — an
 *    ended-with-pending assignment blocks the same (root, product) again
 *    until a vendor/administrator marks it resolved;
 *  - the assignment must reference an agreement of THIS category, and the
 *    agreement must be ACTIVE; assignment creation requires the
 *    agreement's authority to be the acting vendor (or admin);
 *  - the product must exist and (for vendor-sponsored agreements) be
 *    owned by the assigning vendor under the legacy catalogue rule.
 *
 * Concurrency note (documented): WP offers no transactional across the
 * insert; the (root, product)-active re-check is done immediately before
 * the insert in-process — same restraint as across the legacy plugin
 * persistence model; the DB-level unique index decision stays BLOCKED
 * pending owner authorization.
 *
 * Events: commercial.assignment.created / ended / resolved (ids-only).
 *
 * @package SMA\Commercial\Marketers
 */

namespace SMA\Commercial\Marketers;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\AssignmentRecord;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;

final class NetworkAssignmentService {

	const EVENT_CREATED  = 'commercial.assignment.created';
	const EVENT_ENDED    = 'commercial.assignment.ended';
	const EVENT_RESOLVED = 'commercial.assignment.resolved';

	/**
	 * @var EventDispatcherInterface
	 */
	private $events;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var MarketerAgreementService
	 */
	private $agreements;

	/**
	 * @param EventDispatcherInterface  $events
	 * @param CommercialGateway         $gateway
	 * @param MarketerAgreementService  $agreements
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway, MarketerAgreementService $agreements ) {
		$this->events     = $events;
		$this->gateway    = $gateway;
		$this->agreements = $agreements;
	}

	/**
	 * Create an ACTIVE assignment inside a network.
	 *
	 * @param int    $actorId     Assigning authority (or admin).
	 * @param int    $agreementId Active agreement of this category.
	 * @param int    $productId   Marketplace product ID (post id).
	 * @param int    $networkRoot Network root member (defaults to the
	 *                            agreement's party).
	 * @return CommercialResult value = AssignmentRecord wire shape.
	 */
	public function createAssignment( $actorId, $agreementId, $productId, $networkRoot = 0 ) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}

		$agreementId = (int) $agreementId;
		$productId   = (int) $productId;
		if ( $agreementId < 1 || $productId < 1 ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_ARCH, 'ids' );
		}

		$record = $this->gateway->readAgreement( $agreementId );
		if ( $record === null || (string) $record['category'] !== AgreementVocabulary::CATEGORY_MARKETERS ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_RECORD, 'agreement' );
		}
		if ( (string) $record['status'] !== AgreementVocabulary::STATUS_ACTIVE ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'agreement_not_active' );
		}

		$authorityId = (int) $record['vendor'];
		if ( $actorId !== $authorityId && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}

		$networkRoot = (int) $networkRoot > 0 ? (int) $networkRoot : (int) $record['party'];
		if ( $networkRoot < 1 ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_ARCH, 'network_root' );
		}

		if ( ! $this->gateway->productExists( $productId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_VENDOR, 'product' );
		}
		if ( (string) $record['sponsorType'] !== AgreementVocabulary::SPONSOR_REPRESENTATIVE
			&& ! $this->gateway->vendorOwnsProduct( $authorityId, $productId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'product' );
		}

		// Product id in the agreement's eligible products (when a list is
		// set: explicit restriction; empty list = unrestricted foundation).
		$terms = isset( $record['terms'] ) && is_array( $record['terms'] ) ? $record['terms'] : [];
		$eligible = isset( $terms['eligible_products'] ) && is_array( $terms['eligible_products'] )
			? array_map( 'intval', $terms['eligible_products'] )
			: [];
		if ( $eligible !== [] && ! in_array( $productId, $eligible, true ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'product_eligibility' );
		}

		// Overlap rule: one ACTIVE assignment per (network root, product).
		$activeIds = $this->gateway->listAssignmentIds( [
			'root'     => $networkRoot,
			'product'  => $productId,
			'status'   => AgreementVocabulary::ASSIGNMENT_ACTIVE,
		] );
		if ( $activeIds !== [] ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_PRODUCT_CONFLICT, 'active_overlap' );
		}

		// Reassignment rule: ended assignments for the same (root, product)
		// must have RESOLVED outstanding state before anything new starts.
		$endedIds = $this->gateway->listAssignmentIds( [
			'root'     => $networkRoot,
			'product'  => $productId,
			'status'   => AgreementVocabulary::ASSIGNMENT_ENDED,
			'outstanding' => AgreementVocabulary::OUTSTANDING_PENDING,
		] );
		if ( $endedIds !== [] ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_OUTSTANDING, 'reassignment_blocked' );
		}

		$now = $this->gateway->currentTime();
		$id = $this->gateway->insertAssignment( [
			'root'        => $networkRoot,
			'vendor'      => $authorityId,
			'product'     => $productId,
			'agreement'   => $agreementId,
			'status'      => AgreementVocabulary::ASSIGNMENT_ACTIVE,
			'outstanding' => AgreementVocabulary::OUTSTANDING_RESOLVED,
			'endedAt'     => null,
		] );
		if ( $id === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_ASSIGNMENT, 'persist' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_CREATED, [
			'assignment_id' => $id,
			'root_id'       => $networkRoot,
			'vendor_id'     => $authorityId,
			'product_id'    => $productId,
			'agreement_id'  => $agreementId,
		] ) );

		$assignment = $this->gateway->readAssignment( $id );
		if ( $assignment === null ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_ASSIGNMENT, 'reread' );
		}

		return CommercialResult::ok( $this->publicAssignment( new AssignmentRecord(
			$assignment['id'],
			$assignment['root'],
			$assignment['vendor'],
			$assignment['product'],
			$assignment['agreement'],
			$assignment['status'],
			$assignment['outstanding'],
			$assignment['endedAt'],
			$now
		) ) );
	}

	/**
	 * End an active assignment; its outstanding state becomes PENDING and
	 * blocks reassignment for the same (root, product) until resolved.
	 *
	 * @param int $actorId       Assigning authority, the network root, or admin.
	 * @param int $assignmentId
	 * @return CommercialResult
	 */
	public function endAssignment( $actorId, $assignmentId ) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}

		$loaded = $this->gateAssignmentAccess( $actorId, (int) $assignmentId );
		if ( ! $loaded['ok'] ) {
			return CommercialResult::fail( $loaded['code'], $loaded['detail'] );
		}
		$assignment = $loaded['record'];
		if ( (string) $assignment['status'] !== AgreementVocabulary::ASSIGNMENT_ACTIVE ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'assignment_not_active' );
		}

		$now = $this->gateway->currentTime();
		$updated = $this->gateway->updateAssignmentMeta( (int) $loaded['id'], [
			CommercialGateway::META_STATUS_ASMT => AgreementVocabulary::ASSIGNMENT_ENDED,
			CommercialGateway::META_OUTSTANDING => AgreementVocabulary::OUTSTANDING_PENDING,
			CommercialGateway::META_ENDED_AT    => $now,
		] );
		if ( ! $updated ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_ASSIGNMENT, 'update' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_ENDED, [
			'assignment_id' => (int) $loaded['id'],
			'root_id'       => (int) $assignment['root'],
			'vendor_id'     => (int) $assignment['vendor'],
			'product_id'    => (int) $assignment['product'],
			'actor'         => $actorId,
			'outstanding'   => AgreementVocabulary::OUTSTANDING_PENDING,
		] ) );

		return CommercialResult::ok( [
			'id'          => (int) $loaded['id'],
			'status'      => AgreementVocabulary::ASSIGNMENT_ENDED,
			'outstanding' => AgreementVocabulary::OUTSTANDING_PENDING,
			'ended_at'    => $now,
		] );
	}

	/**
	 * Mark the outstanding state of an ENDED assignment as resolved —
	 * gated to the assigning authority or an administrator ONLY (never
	 * the network side; financial settlement is out of scope here by
	 * approved boundary).
	 *
	 * @param int $actorId
	 * @param int $assignmentId
	 * @return CommercialResult
	 */
	public function resolveOutstanding( $actorId, $assignmentId ) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}

		$loaded = $this->gateAssignmentAccess( $actorId, (int) $assignmentId );
		if ( ! $loaded['ok'] ) {
			return CommercialResult::fail( $loaded['code'], $loaded['detail'] );
		}
		$assignment = $loaded['record'];
		if ( $actorId !== (int) $assignment['vendor'] && ! $this->isAdmin( $actorId ) ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
		}
		if ( (string) $assignment['status'] !== AgreementVocabulary::ASSIGNMENT_ENDED ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_STATUS, 'assignment_not_ended' );
		}
		if ( (string) $assignment['outstanding'] !== AgreementVocabulary::OUTSTANDING_PENDING ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_OUTSTANDING, 'already_resolved' );
		}

		$updated = $this->gateway->updateAssignmentMeta( (int) $loaded['id'], [
			CommercialGateway::META_OUTSTANDING => AgreementVocabulary::OUTSTANDING_RESOLVED,
		] );
		if ( ! $updated ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_UNKNOWN_ASSIGNMENT, 'update' );
		}

		$this->events->dispatch( new GenericEvent( self::EVENT_RESOLVED, [
			'assignment_id' => (int) $loaded['id'],
			'root_id'       => (int) $assignment['root'],
			'vendor_id'     => (int) $assignment['vendor'],
			'product_id'    => (int) $assignment['product'],
			'actor'         => $actorId,
		] ) );

		return CommercialResult::ok( [
			'id'          => (int) $loaded['id'],
			'status'      => AgreementVocabulary::ASSIGNMENT_ENDED,
			'outstanding' => AgreementVocabulary::OUTSTANDING_RESOLVED,
		] );
	}

	/**
	 * List assignments of a network (visible to the root itself, any
	 * assigning authority of its assignments, its DIRECT parent, or admin).
	 *
	 * @param int   $actorId
	 * @param int   $networkRoot
	 * @return CommercialResult
	 */
	public function listAssignments( $actorId, $networkRoot ) {
		$actorId = (int) $actorId;
		if ( ! $this->isEnabled() ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_MODULE_DISABLED, AgreementVocabulary::CATEGORY_MARKETERS );
		}

		$networkRoot = (int) $networkRoot;
		if ( $networkRoot < 1 ) {
			return CommercialResult::fail( AgreementVocabulary::ERR_INVALID_ARCH, 'network_root' );
		}

		$ids = $this->gateway->listAssignmentIds( [ 'root' => $networkRoot ] );
		$items = [];
		foreach ( $ids as $id ) {
			$payload = $this->gateway->readAssignment( $id );
			if ( $payload === null ) {
				continue;
			}
			$items[] = $this->publicAssignment( new AssignmentRecord(
				$payload['id'],
				$payload['root'],
				$payload['vendor'],
				$payload['product'],
				$payload['agreement'],
				$payload['status'],
				$payload['outstanding'],
				$payload['endedAt'],
				isset( $payload['createdAt'] ) ? (int) $payload['createdAt'] : 0
			) );
		}

		if ( $actorId !== $networkRoot && ! $this->isAdmin( $actorId ) ) {
			$isDirectParent = $this->parentChainAllows( $actorId, $networkRoot );
			$assignedVendor = false;
			foreach ( $items as $item ) {
				if ( (int) $item['vendor_id'] === $actorId ) {
					$assignedVendor = true;
					break;
				}
			}
			if ( ! $isDirectParent && ! $assignedVendor ) {
				return CommercialResult::fail( AgreementVocabulary::ERR_NOT_AUTHORIZED, 'actor' );
			}
		}

		return CommercialResult::ok( $items );
	}

	/* ------------------------------------------------------------------ *
	 * Internals                                                           *
	 * ------------------------------------------------------------------ */

	/**
	 * Hierarchy authorization basis: listAssignments allows a DIRECT
	 * ancestor of the network root to view the list (never the rest).
	 *
	 * @param int $actorId
	 * @param int $networkRoot
	 * @return bool
	 */
	private function parentChainAllows( $actorId, $networkRoot ) {
		$profile = $this->gateway->enrollmentProfile( $networkRoot, CommercialGateway::META_MARKETER );
		if ( $profile === null ) {
			return false;
		}

		return (int) ( isset( $profile['parent'] ) ? $profile['parent'] : 0 ) === $actorId;
	}

	/**
	 * Load + authorize an assignment for mutation/access (vendor/admin/root).
	 *
	 * @param int $actorId
	 * @param int $assignmentId
	 * @return array{ok: bool, code: ?string, detail: ?string, id: ?int, record: ?array}
	 */
	private function gateAssignmentAccess( $actorId, $assignmentId ) {
		$payload = $this->gateway->readAssignment( $assignmentId );
		if ( $payload === null ) {
			return [ 'ok' => false, 'code' => AgreementVocabulary::ERR_UNKNOWN_ASSIGNMENT, 'detail' => null, 'id' => null, 'record' => null ];
		}

		// Access basis: the assigning vendor/admin OR the network root (a
		// validated member of the network — not any arbitrary user id).
		$allowedActors = [ (int) $payload['vendor'], (int) $payload['root'] ];
		if ( ! in_array( $actorId, $allowedActors, true ) && ! $this->isAdmin( $actorId ) ) {
			return [ 'ok' => false, 'code' => AgreementVocabulary::ERR_NOT_AUTHORIZED, 'detail' => 'actor', 'id' => null, 'record' => null ];
		}

		return [ 'ok' => true, 'code' => null, 'detail' => null, 'id' => $assignmentId, 'record' => $payload ];
	}

	/**
	 * @param AssignmentRecord $record
	 * @return array<string, mixed>
	 */
	private function publicAssignment( AssignmentRecord $record ) {
		return $record->toArray();
	}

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

		return isset( $state['marketers'] ) && $state['marketers'] === true;
	}
}
