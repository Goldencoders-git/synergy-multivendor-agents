<?php
/**
 * Portal REST controller (Phase 8.2).
 *
 * Registers the Synergy portal routes in the EXISTING `sma-commercial/v1`
 * namespace (no new namespace) and enforces the full server-side
 * pipeline on EVERY request:
 *
 *   transport (authenticated participant)
 *     → identity (Representative | Marketer | neither)
 *     → Principal reference (single-vendor seam | validated provider)
 *     → Principal-scoped, party-scoped reads
 *
 * A hidden menu item or React state is never an authorization control:
 * each callback re-runs the pipeline and fails closed. There is no
 * admin-wide branch and no mutation route.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use WP_Error;
use WP_REST_Server;
use SMA\Core\Access\AccessManager;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Core\Principal\PrincipalRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PortalRestController {

	const NAMESPACE_COMMERCIAL = 'sma-commercial/v1';

	const ERR_FORBIDDEN = 'sma_portal_forbidden';

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var PortalIdentityResolver
	 */
	private $identities;

	/**
	 * @var PrincipalResolver
	 */
	private $principals;

	/**
	 * @var PortalDataService
	 */
	private $data;

	/**
	 * @var PortalFinancialService
	 */
	private $financials;

	/**
	 * @var PortalWithdrawalsService
	 */
	private $withdrawals;

	/**
	 * @var PortalVerificationService
	 */
	private $verification;

	/**
	 * @param CommercialGateway|null            $gateway
	 * @param object|callable|null              $logger     Optional diagnostic seam.
	 * @param ProviderAdapterInterface|null     $adapter    Optional provider adapter
	 *        seam (defaults to the Dokan adapter). Injected only by tests /
	 *        embedders; production always uses the Dokan adapter.
	 * @param PrincipalRepositoryInterface|null $repository Persisted Principal store.
	 * @param PrincipalLifecycleService|null    $lifecycle  Controlled creation/revalidation.
	 * @param callable|null                     $durableProvider fn(): FinancialDbInterface|null.
	 *        Read-only durable financial boundary for the 8.3 balance rollup.
	 */
	public function __construct(
		$gateway = null,
		$logger = null,
		ProviderAdapterInterface $adapter = null,
		PrincipalRepositoryInterface $repository = null,
		PrincipalLifecycleService $lifecycle = null,
		$durableProvider = null
	) {
		$this->gateway    = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->identities = new PortalIdentityResolver( $this->gateway );
		$this->principals = new PrincipalResolver(
			$this->gateway,
			$adapter instanceof ProviderAdapterInterface ? $adapter : new DokanProviderAdapter(),
			$logger,
			$repository,
			$lifecycle
		);
		$this->data        = new PortalDataService( $this->gateway );
		$this->financials  = new PortalFinancialService( $this->gateway, $durableProvider );
		$this->withdrawals  = new PortalWithdrawalsService();
		$this->verification = new PortalVerificationService();
	}

	/**
	 * @return void
	 */
	public function register_routes() {
		foreach ( $this->routeTable() as $route ) {
			register_rest_route(
				self::NAMESPACE_COMMERCIAL,
				$route['path'],
				[
					'methods'             => $route['method'],
					'callback'            => $route['callback'],
					'permission_callback' => [ $this, 'require_participant' ],
				]
			);
		}
	}

	/**
	 * @return array<int, array{path: string, method: string, callback: callable}>
	 */
	private function routeTable() {
		return [
			[
				'path'     => '/portal/context',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'context' ],
			],
			[
				'path'     => '/portal/agreements',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'agreements' ],
			],
			[
				'path'     => '/portal/supervision',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'supervision' ],
			],
			[
				'path'     => '/portal/orders',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'orders' ],
			],
			[
				'path'     => '/portal/customers',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'customers' ],
			],
			[
				'path'     => '/portal/financials',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'financials' ],
			],
			[
				'path'     => '/portal/withdrawals',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'withdrawals' ],
			],
			[
				'path'     => '/portal/withdrawals',
				'method'   => WP_REST_Server::CREATABLE,
				'callback' => [ $this, 'submit_withdrawal' ],
			],
			[
				'path'     => '/portal/marketer/access-mode',
				'method'   => WP_REST_Server::CREATABLE,
				'callback' => [ $this, 'set_marketer_access_mode' ],
			],
			[
				'path'     => '/portal/verification',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'verification' ],
			],
			[
				'path'     => '/portal/verification',
				'method'   => WP_REST_Server::CREATABLE,
				'callback' => [ $this, 'submit_verification' ],
			],
			[
				'path'     => '/portal/verification/file',
				'method'   => WP_REST_Server::READABLE,
				'callback' => [ $this, 'verification_file' ],
			],
		];
	}

	/**
	 * Transport gate: any authenticated WordPress identity. Ownership is
	 * decided inside each callback.
	 *
	 * @return bool|WP_Error
	 */
	public function require_participant() {
		$access = new AccessManager();
		if ( $access->isAuthenticated() ) {
			return true;
		}

		return $this->error( 401, 'unauthenticated' );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function context( $request ) {
		unset( $request );

		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		$identity  = $guard['identity'];
		$principal = $guard['principal'];
		$role      = (string) $identity['role'];

		// Principal / Business Manager context. The dedicated panel routes
		// live in PrincipalPortalController; the shell only needs identity,
		// Principal and the allowed sections.
		if ( PortalIdentityResolver::ROLE_PRINCIPAL === $role ) {
			$service = new PrincipalPortalService( $this->gateway );

			return rest_ensure_response( [
				'role'         => $role,
				'principal'    => $principal->toArray(),
				'mode'         => $principal->mode(),
				'sections'     => [ 'dashboard', 'subordinates', 'agreements', 'customers', 'commissions', 'escalations', 'help' ],
				'counts'       => $service->counts( $principal ),
				'marketer'     => null,
				'legacy_links' => [],
			] );
		}

		$isMarketer = PortalIdentityResolver::ROLE_MARKETER === $role;
		$isAffiliate = PortalIdentityResolver::ROLE_AFFILIATE === $role;
		$supervision = $this->data->supervision( $identity, $principal );

		if ( $isMarketer ) {
			$sections = [ 'dashboard', 'agreements', 'supervision', 'orders', 'financials', 'notifications', 'help' ];
		} else {
					/* Representative gets the portal Withdrawals section (PO decision
		 * 2026-12-17: withdrawals exist only in the portal) and the
		 * verification document workflow. */
			$sections = [ 'dashboard', 'agreements', 'supervision', 'verification', 'withdrawals', 'financials', 'notifications', 'legacy', 'help' ];
			if ( $isAffiliate ) {
				/* Affiliates have no legacy pages and no withdrawals. */
				$sections = array_values( array_diff( $sections, [ 'legacy', 'withdrawals' ] ) );
			}
		}

		$payload = [
			'role'      => $role,
			'principal' => $principal->toArray(),
			'mode'      => $principal->mode(),
			'sections'  => $sections,
			'counts'    => $this->data->counts( $identity, $principal ),
			'marketer'  => $isMarketer
				? [
					'supervisor'     => $supervision['supervisor'],
					'access_mode'    => $supervision['access_mode'],
					'contact_access' => $supervision['contact_access'],
				]
				: null,
			'legacy_links' => $this->data->legacyLinks( $identity ),
		];

		return rest_ensure_response( $payload );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function agreements( $request ) {
		unset( $request );

		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		return rest_ensure_response(
			$this->envelope( $this->data->agreements( $guard['identity'], $guard['principal'] ) )
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function supervision( $request ) {
		unset( $request );

		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		return rest_ensure_response(
			$this->data->supervision( $guard['identity'], $guard['principal'] )
		);
	}

	/**
	 * Marketer self-service Online/Offline status (PO decision 2026-12-18).
	 * Only the authenticated active Marketer may change their own mode. A
	 * client-supplied target id is refused; other roles receive 403.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function set_marketer_access_mode( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		$identity = $guard['identity'];
		if ( PortalIdentityResolver::ROLE_MARKETER !== (string) $identity['role'] ) {
			return $this->error( 403, 'not_a_marketer' );
		}

		foreach ( [ 'user_id', 'marketer_id', 'marketer', 'id', 'owner' ] as $forbidden ) {
			if ( null !== $request->get_param( $forbidden ) ) {
				return $this->error( 400, 'sma_portal_marketer_scope' );
			}
		}

		$mode   = (string) $request->get_param( 'mode' );
		$reason = sanitize_text_field( (string) $request->get_param( 'reason' ) );
		$modes  = new MarketerAccessMode( $this->gateway );
		$result = $modes->setOwnMode( (int) $identity['userId'], $mode, mb_substr( $reason, 0, 200 ) );

		if ( empty( $result['ok'] ) ) {
			return $this->error( 400, 'sma_portal_access_mode_' . (string) $result['reason'] );
		}

		$effective = (string) $result['mode'];

		return rest_ensure_response( [
			'access_mode'    => $effective,
			'contact_access' => MarketerAccessMode::MODE_OFFLINE === $effective,
			'changed'        => ! empty( $result['changed'] ),
		] );
	}

	/**
	 * Online Marketer only. A Representative receives 403: order and
	 * commission visibility is a Marketer capability.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function orders( $request ) {
		unset( $request );

		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		if ( PortalIdentityResolver::ROLE_MARKETER !== (string) $guard['identity']['role'] ) {
			return $this->error( 403, 'not_a_marketer' );
		}

		return rest_ensure_response(
			$this->envelope( $this->data->orders( $guard['identity'], $guard['principal'] ) )
		);
	}

	/**
	 * Offline Marketer customer-contact surface. The route denies every
	 * Representative and every Online Marketer with 403 — including an
	 * Online Marketer who has customers assigned. Contact data is derived
	 * server-side from assignment/attribution, never from a request
	 * parameter (BIZ-D021).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function customers( $request ) {
		unset( $request );

		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		if ( PortalIdentityResolver::ROLE_MARKETER !== (string) $guard['identity']['role'] ) {
			return $this->error( 403, 'not_a_marketer' );
		}
		if ( ! $this->data->contactAccess( $guard['identity'] ) ) {
			return $this->error( 403, 'contact_not_permitted' );
		}

		return rest_ensure_response(
			$this->envelope( $this->data->customers( $guard['identity'], $guard['principal'] ) )
		);
	}

	/**
	 * Phase 8.3 — read-only own financial visibility (P8-D3).
	 *
	 * Available to both portal identities (Representative and Marketer).
	 * The beneficiary is always the authenticated user id; there is no
	 * request parameter and no admin-wide branch. Cross-user and
	 * cross-Principal reads fail closed inside the service.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function financials( $request ) {
		unset( $request );

		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		return rest_ensure_response(
			$this->financials->financials( $guard['identity'], $guard['principal'] )
		);
	}

	/**
	 * Own withdrawal requests + history for the authenticated Representative.
	 * Every other role receives 403.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function withdrawals( $request ) {
		unset( $request );

		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE !== (string) $guard['identity']['role'] ) {
			return $this->error( 403, 'not_a_representative' );
		}

		return rest_ensure_response(
			$this->withdrawals->listWithdrawals( $guard['identity'], $guard['principal'] )
		);
	}

	/**
	 * Submit a new withdrawal request. The owner is always the authenticated
	 * identity; any owner/status/amount-override field is refused (400).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function submit_withdrawal( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE !== (string) $guard['identity']['role'] ) {
			return $this->error( 403, 'not_a_representative' );
		}

		foreach ( [ 'id', 'user', 'user_id', 'owner', 'status', 'decided_by', 'decided_at', 'reason' ] as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				return new WP_Error(
					'sma_portal_withdraw_immutable',
					__( 'The owner and status of a withdrawal request are set by the server.', 'synergy-ma-trans' ),
					[ 'status' => 400 ]
				);
			}
		}

		$result = $this->withdrawals->submit(
			$guard['identity'],
			$guard['principal'],
			$request->get_param( 'amount' ),
			$request->get_param( 'description' )
		);
		if ( $result instanceof WP_Error ) {
			return $result;
		}

		return new \WP_REST_Response( $result, 201 );
	}

	/**
	 * Own verification documents (Representative only). No target id is
	 * accepted; the server resolves the caller from the session.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function verification( $request ) {
		unset( $request );

		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE !== (string) $guard['identity']['role'] ) {
			return $this->error( 403, 'not_a_representative' );
		}

		return rest_ensure_response( $this->verification->summary( (int) $guard['userId'] ) );
	}

	/**
	 * Submit own personal or address verification documents (Representative
	 * only). The owner is always the authenticated identity; a client-supplied
	 * target id is refused (400). Only the existing document kinds and status
	 * vocabulary are used.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function submit_verification( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE !== (string) $guard['identity']['role'] ) {
			return $this->error( 403, 'not_a_representative' );
		}

		foreach ( [ 'user_id', 'representative_id', 'id', 'owner', 'userId' ] as $forbidden ) {
			if ( null !== $request->get_param( $forbidden ) ) {
				return new WP_Error(
					'sma_portal_verification_scope',
					__( 'Verification documents are always owned by the authenticated representative.', 'synergy-ma-trans' ),
					[ 'status' => 400 ]
				);
			}
		}

		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : [];
		$kind   = (string) ( $params['kind'] ?? $request->get_param( 'kind' ) );
		$files  = $request->get_file_params();
		$file   = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : null;
		$input  = isset( $params['fields'] ) && is_array( $params['fields'] ) ? $params['fields'] : [];
		if ( empty( $input ) ) {
			foreach ( [ 'firstname', 'lastname', 'tel', 'mobile', 'nationalcode', 'email', 'bank', 'shaba', 'type', 'description', 'address', 'address2', 'state', 'postalcode' ] as $field ) {
				$value = $request->get_param( $field );
				if ( null !== $value ) {
					$input[ $field ] = $value;
				}
			}
		}

		$result = $this->verification->submit( (int) $guard['userId'], $kind, $input, $file );
		if ( empty( $result['ok'] ) ) {
			return new WP_Error(
				'sma_portal_verification_invalid',
				__( 'The verification documents were not accepted.', 'synergy-ma-trans' ),
				[
					'status' => 400,
					'reason' => 'sma_portal_verification_' . (string) $result['reason'],
				]
			);
		}

		return rest_ensure_response( $result['summary'] );
	}

	/**
	 * Download ONE own uploaded verification document (Representative only).
	 * The owner is always the authenticated identity; no target id exists.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error|void
	 */
	public function verification_file( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE !== (string) $guard['identity']['role'] ) {
			return $this->error( 403, 'not_a_representative' );
		}

		foreach ( [ 'user_id', 'representative_id', 'id', 'owner', 'userId' ] as $forbidden ) {
			if ( null !== $request->get_param( $forbidden ) ) {
				return new WP_Error(
					'sma_portal_verification_scope',
					__( 'Verification documents are always owned by the authenticated representative.', 'synergy-ma-trans' ),
					[ 'status' => 400 ]
				);
			}
		}

		$file = $this->verification->ownFile(
			(int) $guard['userId'],
			(string) $request->get_param( 'kind' ),
			(int) $request->get_param( 'index' )
		);
		if ( null === $file ) {
			return $this->error( 404, 'verification_file_not_found' );
		}

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: ' . $file['type'] );
		header( 'Content-Disposition: inline; filename="' . rawurlencode( $file['name'] ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . (string) filesize( $file['path'] ) );
		readfile( $file['path'] );
		exit;
	}

	/**
	 * The per-request pipeline. Every failure is a closed denial.
	 *
	 * @return array{identity: array<string, mixed>, principal: PrincipalRef, userId: int}|WP_Error
	 */
	private function guard() {
		$userId = (int) $this->gateway->currentUserId();
		if ( $userId < 1 ) {
			return $this->error( 401, 'unauthenticated' );
		}

		$identity = $this->identities->resolve( $userId );
		if ( null === $identity ) {
			return $this->error( 403, 'no_identity' );
		}

		$resolved = $this->principals->resolve( $identity, $userId );
		if ( empty( $resolved['ok'] ) || ! $resolved['principal'] instanceof PrincipalRef ) {
			return $this->error( 403, (string) ( $resolved['reason'] ?? 'no_principal' ) );
		}

		return [
			'identity'  => $identity,
			'principal' => $resolved['principal'],
			'userId'    => $userId,
		];
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 * @return array<string, mixed>
	 */
	private function envelope( array $items ) {
		return [
			'items'       => $items,
			'total'       => count( $items ),
			'page'        => 1,
			'per_page'    => count( $items ),
			'total_pages' => 1,
		];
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
