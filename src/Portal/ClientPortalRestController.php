<?php
/**
 * Client portal REST controller (Phase 8.4; P8-D2).
 *
 * Registers exactly ONE READABLE route in the EXISTING `sma-commercial/v1`
 * namespace (no new namespace):
 *
 *   GET /portal/client-orders
 *
 * The route is deliberately served by its OWN controller so the accepted
 * Phase 8.2/8.3 six-route pin on PortalRestController stays untouched.
 *
 * Pipeline on every request:
 *   transport (authenticated) → client audience (Client/neither)
 *     → own orders (buyer id == identity id, re-checked per order)
 *
 * There is no request parameter for the customer, no order-link/secret
 * access and no admin-wide branch. A non-client caller receives 403 and a
 * guest receives 401, both from the server; React state is never an
 * authorization control.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use WP_Error;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ClientPortalRestController {

	const NAMESPACE_COMMERCIAL = 'sma-commercial/v1';

	const ERR_FORBIDDEN = 'sma_client_portal_forbidden';

	/**
	 * @var ClientIdentityResolver
	 */
	private $identities;

	/**
	 * @var ClientOrderService
	 */
	private $orders;

	/**
	 * @param ClientIdentityResolver|null $identities
	 * @param ClientOrderService|null     $orders
	 */
	public function __construct( ClientIdentityResolver $identities = null, ClientOrderService $orders = null ) {
		$this->identities = $identities instanceof ClientIdentityResolver ? $identities : new ClientIdentityResolver();
		$this->orders     = $orders instanceof ClientOrderService ? $orders : new ClientOrderService();
	}

	/**
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/client-orders',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'client_orders' ],
				'permission_callback' => [ $this, 'require_customer' ],
			]
		);
	}

	/**
	 * Transport + audience gate. A guest is 401; every authenticated caller
	 * without a resolved client identity (Administrator, Vendor, legacy
	 * seller, Representative, Marketer) is 403.
	 *
	 * @return bool|WP_Error
	 */
	public function require_customer() {
		$userId = $this->current_user_id();
		if ( $userId < 1 ) {
			return $this->error( 401, 'unauthenticated' );
		}

		if ( ! $this->is_client( $userId ) ) {
			return $this->error( 403, 'no_client_identity' );
		}

		return true;
	}

	/**
	 * Own orders of the authenticated client.
	 *
	 * @param \WP_REST_Request $request Unused: no request-derived scope.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function client_orders( $request ) {
		unset( $request );

		$userId = $this->current_user_id();
		if ( $userId < 1 ) {
			return $this->error( 401, 'unauthenticated' );
		}

		$identity = $this->identities->resolve( $userId );
		if ( null === $identity ) {
			return $this->error( 403, 'no_client_identity' );
		}

		$rows = $this->orders->orders( $identity );

		return rest_ensure_response( [
			'items'       => $rows,
			'total'       => count( $rows ),
			'page'        => 1,
			'per_page'    => count( $rows ),
			'total_pages' => 1,
		] );
	}

	/**
	 * @param int $userId
	 * @return bool
	 */
	private function is_client( $userId ) {
		return null !== $this->identities->resolve( $userId );
	}

	/**
	 * @return int
	 */
	private function current_user_id() {
		return (int) get_current_user_id();
	}

	/**
	 * @param int    $status
	 * @param string $reason Closed diagnostic code (no record content).
	 * @return WP_Error
	 */
	private function error( $status, $reason ) {
		$message = 401 === (int) $status
			? 'You must be logged in.'
			: 'You are not allowed to access this data.';

		return new WP_Error(
			self::ERR_FORBIDDEN,
			$message,
			[
				'status' => (int) $status,
				'reason' => (string) $reason,
			]
		);
	}
}
