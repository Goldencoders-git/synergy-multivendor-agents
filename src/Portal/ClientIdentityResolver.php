<?php
/**
 * Client identity resolution (Phase 8.4; P8-D2).
 *
 * WHO is a Client? P8-D2 defines a Client as an authenticated WooCommerce
 * customer and restricts the client surface to orders owned by that
 * customer. This resolver answers the identity half of that decision; the
 * ownership half is enforced independently by
 * ClientOrderService + Core\Access\ClientOrderOwnershipResolver.
 *
 * Audience separation is preserved exactly as accepted in 8.2/8.3:
 *   - System Administrator (manage_options) → null (P8-D9);
 *   - Vendor / legacy seller (synergyAgent or `seller` role) → null
 *     (P8-D7: vendors use the provider dashboard);
 *   - Representative / Marketer → null (their own accepted portal keeps
 *     them; the client surface is not a second actor portal);
 *   - ordinary authenticated customer → client.
 *
 * No capability is ever an ownership proof. The identity only decides
 * whether the client section is offered; every order is re-checked
 * against the authenticated buyer id server-side.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Shared\CommercialGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ClientIdentityResolver {

	const ROLE_CLIENT = 'client';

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
	 * Resolve the client identity for a user.
	 *
	 * @param int $userId
	 * @return array{role: string, userId: int}|null
	 */
	public function resolve( $userId ) {
		$userId = (int) $userId;
		if ( $userId < 1 || ! $this->gateway->userExists( $userId ) ) {
			return null;
		}

		// Administrators are never portal clients (P8-D9 separation).
		if ( $this->gateway->userCan( $userId, 'manage_options' ) ) {
			return null;
		}

		// A vendor is not a client-portal actor (P8-D7). The legacy
		// capability and the Dokan `seller` role are both audience
		// signals here; neither grants any order ownership.
		if ( $this->gateway->userCan( $userId, 'synergyAgent' ) ) {
			return null;
		}
		if ( in_array( 'seller', $this->gateway->userRoles( $userId ), true ) ) {
			return null;
		}

		// Representatives keep their own accepted portal (8.2/8.3).
		if ( $this->gateway->isRepresentative( $userId ) ) {
			return null;
		}

		// Any marketer or affiliate enrollment (active or not) is a
		// portal actor and is never reclassified as a client. Suspended or
		// broken profiles fail closed here rather than falling through to
		// the client section (product audit 2026-12-16: affiliates were
		// missing from this audience boundary).
		if ( null !== $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER ) ) {
			return null;
		}
		if ( null !== $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_AFFILIATE ) ) {
			return null;
		}

		return [
			'role'   => self::ROLE_CLIENT,
			'userId' => $userId,
		];
	}
}
