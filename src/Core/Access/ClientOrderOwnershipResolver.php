<?php
/**
 * Client-order ownership resolver (Phase 8.1; P8-D2).
 *
 * Answers the OWNERSHIP question for WooCommerce orders on behalf of the
 * client portal: an order is owned by the identity iff the order's
 * buying-customer id equals the identity id.
 *
 * Binding decisions encoded here:
 *   - P8-D2: access is restricted to orders owned by the authenticated
 *     customer. NO anonymous evaluation reaches a resolver (AccessManager
 *     verified identity first). NO order-link-only access exists: a
 *     link/secret cannot substitute for the buyer identity.
 *   - The question is strictly OWNERSHIP, deliberately decoupled from
 *     capability: even `manage_woocommerce`/`manage_options` identities
 *     do not "own" someone else's order. Admin access is a separate
 *     capability question answered elsewhere (unchanged).
 *   - WooCommerce is the authoritative order store (`wc_get_order`, the
 *     HPOS-safe API). When the order store is not reachable the decision
 *     is UNAVAILABLE — never guessed, never permissive.
 *
 * @package SMA\Core\Access
 */

namespace SMA\Core\Access;

use SMA\Core\Identity\IdentityInterface;

final class ClientOrderOwnershipResolver implements OwnershipResolverInterface {

	/**
	 * The exact AccessManager resource type answered here.
	 */
	const RESOURCE_TYPE = 'client_order';

	/**
	 * @return string
	 */
	public function resourceType() {
		return self::RESOURCE_TYPE;
	}

	/**
	 * Order ownership = the order's customer id is the identity id.
	 *
	 * @param int                $resourceId Pre-validated order id.
	 * @param IdentityInterface $identity   Authenticated identity.
	 * @return AccessDecision
	 */
	public function resolveOwnership( $resourceId, IdentityInterface $identity ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			// Fail-closed: without the authoritative order API there is
			// NO alternative ownership shortcut (no post/author guessing).
			return AccessDecision::unavailable( 'order store unavailable' );
		}

		$order = wc_get_order( $resourceId );
		if ( ! $order || ! is_object( $order ) || ! method_exists( $order, 'get_customer_id' ) ) {
			// Quote-only generic reason: identical observable contract to
			// the withdraw-record path (404-class), no shape hints.
			return AccessDecision::unavailable( 'resource not found' );
		}

		$customerId = (int) $order->get_customer_id();
		if ( $customerId < 1 || $customerId !== (int) $identity->id() ) {
			// Guest orders (customer id 0) and other customers' orders
			// are indistinguishable here — both are simply not owned.
			return AccessDecision::denied( 'not the record owner' );
		}

		return AccessDecision::allowed();
	}
}
