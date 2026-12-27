<?php
/**
 * Client own-order projection (Phase 8.4; P8-D2).
 *
 * The ONLY source of the client order list is the authenticated buyer:
 *   - the customer id is the resolved identity id, never a request value;
 *   - WooCommerce is the authoritative order store (`wc_get_orders`, the
 *     HPOS-safe API);
 *   - every returned order is re-checked through the accepted Phase 8.1
 *     `client_order` ownership contract (buyer id == identity id), so a
 *     store-side filter bug cannot widen the result;
 *   - guest orders (customer id 0), other customers' orders and an
 *     unavailable order store are excluded, never guessed.
 *
 * Payload allow-list per order: order_id, order_status, attribution_status.
 * There is deliberately NO commission, amount, payment, settlement, vendor,
 * party, billing/shipping or contact field. Attribution status is the
 * FACTUAL state of the order's non-conflict attribution records: exactly one
 * distinct lifecycle status is reported; no record or conflicting records
 * produce `null` (the client UI renders an explicit "no attribution record"
 * state). No business label is invented (§7-T4).
 *
 * Read-only by construction: no write path exists in this class.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Access\AccessManager;
use SMA\Core\Access\ClientOrderOwnershipResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ClientOrderService {

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var AccessManager
	 */
	private $access;

	/**
	 * @param CommercialGateway|null $gateway
	 * @param AccessManager|null     $access Optional pre-wired manager.
	 */
	public function __construct( $gateway = null, AccessManager $access = null ) {
		$this->gateway = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();

		if ( $access instanceof AccessManager ) {
			$this->access = $access;
		} else {
			$this->access = new AccessManager();
		}

		// Idempotent on a fresh manager; a duplicate registration is
		// refused by AccessManager and the already-installed contract
		// (the accepted Phase 8.1 resolver) stays in force.
		$this->access->registerResourceOwnershipResolver(
			AccessManager::RES_CLIENT_ORDER,
			new ClientOrderOwnershipResolver()
		);
	}

	/**
	 * Own orders for the resolved client identity.
	 *
	 * @param array<string, mixed> $identity
	 * @return array<int, array<string, mixed>>
	 */
	public function orders( $identity ) {
		$userId = (int) ( $identity['userId'] ?? 0 );
		$role   = (string) ( $identity['role'] ?? '' );

		if ( $userId < 1 || ClientIdentityResolver::ROLE_CLIENT !== $role ) {
			return [];
		}

		// Defense in depth: a service call can never project another
		// user's orders, even if an identity array were forged.
		if ( $userId !== (int) $this->gateway->currentUserId() ) {
			return [];
		}

		if ( ! function_exists( 'wc_get_orders' ) ) {
			// Fail-closed: without the authoritative order API there is
			// no enumerable order source and no shortcut is invented.
			return [];
		}

		$orders = wc_get_orders( [
			'customer' => $userId,
			'limit'    => -1,
			'orderby'  => 'date',
			'order'    => 'DESC',
		] );
		if ( ! is_array( $orders ) ) {
			return [];
		}

		$rows = [];
		foreach ( $orders as $order ) {
			if ( ! is_object( $order )
				|| ! method_exists( $order, 'get_id' )
				|| ! method_exists( $order, 'get_customer_id' ) ) {
				continue;
			}

			$orderId = (int) $order->get_id();
			if ( $orderId < 1 ) {
				continue;
			}

			// The order must belong to the authenticated buyer. This is
			// the same rule as the Phase 8.1 ownership contract, applied
			// before the contract is consulted (defense in depth).
			if ( (int) $order->get_customer_id() !== $userId ) {
				continue;
			}

			$decision = $this->access->requireResourceOwnership(
				AccessManager::RES_CLIENT_ORDER,
				$orderId
			);
			if ( ! $decision->isAllowed() ) {
				continue;
			}

			$rows[] = [
				'order_id'           => $orderId,
				'order_status'       => method_exists( $order, 'get_status' ) ? (string) $order->get_status() : null,
				'attribution_status' => $this->attributionStatus( $orderId ),
			];
		}

		usort( $rows, static function ( $a, $b ) {
			return (int) $b['order_id'] <=> (int) $a['order_id'];
		} );

		return $rows;
	}

	/**
	 * Factual attribution lifecycle state for one order.
	 *
	 * Conflict records are fact statements, not claims (P6 vocabulary), and
	 * are excluded. Exactly one distinct lifecycle status is reportable;
	 * no record or more than one distinct status is `null` (the honest
	 * "not available" state — no precedence rule is invented).
	 *
	 * @param int $orderId
	 * @return string|null
	 */
	private function attributionStatus( $orderId ) {
		$orderId  = (int) $orderId;
		$statuses = [];

		foreach ( $this->gateway->listAttributionIds( [ 'order' => $orderId ] ) as $attributionId ) {
			$record = $this->gateway->readAttribution( (int) $attributionId );
			if ( ! is_array( $record ) ) {
				continue;
			}
			if ( (int) ( $record['order'] ?? 0 ) !== $orderId ) {
				continue;
			}
			if ( AttributionVocabulary::KIND_CONFLICT === (string) ( $record['kind'] ?? '' ) ) {
				continue;
			}

			$status = (string) ( $record['status'] ?? '' );
			if ( AttributionVocabulary::inVocabulary( $status, AttributionVocabulary::ATTR_STATUSES ) ) {
				$statuses[ $status ] = true;
			}
		}

		if ( 1 !== count( $statuses ) ) {
			return null;
		}

		return (string) array_key_first( $statuses );
	}
}
