<?php
/**
 * Principal / Business Manager panel routes (`sma-commercial/v1`).
 *
 * Separate controller registered inside the existing rest_api_init
 * closure, so the accepted route pins on `PortalRestController` and the
 * Help controller stay untouched.
 *
 * Every route re-runs the full server pipeline per request:
 *   authenticated → identity (`principal` only) → resolved Principal.
 * A request parameter never selects the Principal; the manager binding
 * is the only source of identity, and a failed resolution is a closed
 * denial.
 *
 * Routes:
 *   GET  /portal/principal/overview
 *   GET  /portal/principal/subordinates
 *   GET  /portal/principal/agreements
 *   GET  /portal/principal/customers
 *   GET  /portal/principal/commissions
 *   GET  /portal/principal/escalations
 *   POST /portal/principal/escalations
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use WP_Error;
use WP_REST_Server;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\PrincipalEscalationService;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\WpPrincipalRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalPortalController {

	const NAMESPACE_COMMERCIAL = 'sma-commercial/v1';
	const ERR_FORBIDDEN        = 'sma_portal_forbidden';

	/** @var CommercialGateway */
	private $gateway;

	/** @var PortalIdentityResolver */
	private $identities;

	/** @var PrincipalResolver */
	private $principals;

	/** @var PrincipalPortalService */
	private $service;

	/** @var PrincipalEscalationService */
	private $escalations;

	/**
	 * @param CommercialGateway|null            $gateway    Gateway.
	 * @param PrincipalRepositoryInterface|null $repository Persisted Principal store.
	 * @param ProviderAdapterInterface|null     $adapter    Optional provider adapter seam (tests).
	 */
	public function __construct(
		$gateway = null,
		PrincipalRepositoryInterface $repository = null,
		ProviderAdapterInterface $adapter = null
	) {
		$this->gateway     = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$repository        = $repository instanceof PrincipalRepositoryInterface ? $repository : new WpPrincipalRepository();
		$this->identities  = new PortalIdentityResolver( $this->gateway );
		$this->principals  = new PrincipalResolver(
			$this->gateway,
			$adapter,
			null,
			$repository,
			new PrincipalLifecycleService( $repository, $adapter )
		);
		$this->service     = new PrincipalPortalService( $this->gateway );
		$this->escalations = new PrincipalEscalationService();
	}

	/**
	 * Register the seven routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$readable = [
			'/portal/principal/overview'    => 'overview',
			'/portal/principal/subordinates' => 'subordinates',
			'/portal/principal/agreements'  => 'agreements',
			'/portal/principal/customers'   => 'customers',
			'/portal/principal/commissions' => 'commissions',
			'/portal/principal/escalations' => 'escalations',
		];
		foreach ( $readable as $path => $callback ) {
			register_rest_route(
				self::NAMESPACE_COMMERCIAL,
				$path,
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, $callback ],
					'permission_callback' => [ $this, 'require_participant' ],
				]
			);
		}

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/principal/escalations',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'submit_escalation' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [
					'subject' => [
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					],
					'message' => [
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
					],
				],
			]
		);
	}

	/**
	 * Transport gate: any authenticated user (identity decided per callback).
	 *
	 * @return bool|WP_Error
	 */
	public function require_participant() {
		if ( (int) $this->gateway->currentUserId() < 1 ) {
			return $this->error( 401, 'unauthenticated' );
		}

		return true;
	}

	/**
	 * @return \WP_REST_Response|WP_Error
	 */
	public function overview() {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$principal = $guard['principal'];

		return rest_ensure_response( [
			'principal' => $principal->toArray(),
			'counts'    => $this->service->counts( $principal ),
		] );
	}

	/**
	 * @return \WP_REST_Response|WP_Error
	 */
	public function subordinates() {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		return rest_ensure_response( $this->envelope( $this->service->subordinates( $guard['principal'] ) ) );
	}

	/**
	 * @return \WP_REST_Response|WP_Error
	 */
	public function agreements() {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		return rest_ensure_response( $this->envelope( $this->service->agreements( $guard['principal'] ) ) );
	}

	/**
	 * @return \WP_REST_Response|WP_Error
	 */
	public function customers() {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		return rest_ensure_response( $this->envelope( $this->service->customers( $guard['principal'] ) ) );
	}

	/**
	 * @return \WP_REST_Response|WP_Error
	 */
	public function commissions() {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$data = $this->service->commissions( $guard['principal'] );

		return rest_ensure_response( [
			'items'       => $data['items'],
			'total'       => count( $data['items'] ),
			'totals'      => $data['totals'],
			'page'        => 1,
			'per_page'    => count( $data['items'] ),
			'total_pages' => 1,
		] );
	}

	/**
	 * @return \WP_REST_Response|WP_Error
	 */
	public function escalations() {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		return rest_ensure_response(
			$this->envelope( $this->escalations->forPrincipal( $guard['principal']->key() ) )
		);
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function submit_escalation( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		$result = $this->escalations->submit(
			$guard['principal']->key(),
			(int) $guard['userId'],
			(string) $request->get_param( 'subject' ),
			(string) $request->get_param( 'message' )
		);
		if ( empty( $result['ok'] ) ) {
			return new WP_Error(
				'sma_portal_escalation_invalid',
				'Invalid escalation request.',
				[ 'status' => 400, 'reason' => (string) $result['reason'] ]
			);
		}

		return rest_ensure_response( [ 'created' => true, 'id' => (int) $result['id'] ] );
	}

	/**
	 * Server pipeline. A failure is a closed denial.
	 *
	 * @return array{identity: array<string, mixed>, principal: PrincipalRef, userId: int}|WP_Error
	 */
	private function guard() {
		$userId = (int) $this->gateway->currentUserId();
		if ( $userId < 1 ) {
			return $this->error( 401, 'unauthenticated' );
		}

		$identity = $this->identities->resolve( $userId );
		if ( null === $identity || 'principal' !== (string) ( $identity['role'] ?? '' ) ) {
			return $this->error( 403, 'not_a_principal_manager' );
		}

		$resolved = $this->principals->resolve( $identity, $userId );
		if ( empty( $resolved['ok'] ) || ! ( $resolved['principal'] ?? null ) instanceof PrincipalRef ) {
			return $this->error( 403, (string) ( $resolved['reason'] ?? 'no_principal' ) );
		}

		return [
			'identity'  => $identity,
			'principal' => $resolved['principal'],
			'userId'    => $userId,
		];
	}

	/**
	 * @param array<int, array<string, mixed>> $items Rows.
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
	 * @param int    $status Status.
	 * @param string $reason Reason.
	 * @return WP_Error
	 */
	private function error( $status, $reason ) {
		$message = 401 === (int) $status
			? 'You must be logged in.'
			: 'You are not allowed to access this data.';

		return new WP_Error(
			self::ERR_FORBIDDEN,
			$message,
			[ 'status' => (int) $status, 'reason' => (string) $reason ]
		);
	}
}
