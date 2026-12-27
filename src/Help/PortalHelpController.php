<?php
/**
 * Portal Help Center routes (`sma-commercial/v1`).
 *
 * Two READABLE routes, registered by their own controller so the accepted
 * six-route pin on `PortalRestController` stays untouched:
 *
 *   GET /portal/help        resolved portal identities only
 *                           (Representative | Marketer | Affiliate)
 *   GET /portal/client-help resolved client (customer) identities only
 *
 * Every request re-runs the identity + Principal pipeline. The guide is
 * chosen from the resolved role, never from a request parameter; the only
 * request input is an optional locale (`en` | `fa`) validated against the
 * closed list. Level/capability flags are derived server-side:
 *
 *   Representative : `supervises_marketers` (active direct marketers)
 *   Marketer       : `contact_access` / `offline` (assigned access mode)
 *   Affiliate      : `active_affiliate` (active enrollment)
 *
 * @package SMA\Help
 */

namespace SMA\Help;

use WP_Error;
use WP_REST_Server;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Portal\ClientIdentityResolver;
use SMA\Portal\MarketerAccessMode;
use SMA\Portal\PortalIdentityResolver;
use SMA\Portal\PrincipalRef;
use SMA\Portal\PrincipalResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PortalHelpController {

	const NAMESPACE_COMMERCIAL = 'sma-commercial/v1';
	const ERR_FORBIDDEN        = 'sma_portal_forbidden';
	const ERR_CLIENT_FORBIDDEN = 'sma_client_portal_forbidden';

	/** @var CommercialGateway */
	private $gateway;

	/** @var PortalIdentityResolver */
	private $identities;

	/** @var PrincipalResolver */
	private $principals;

	/** @var ClientIdentityResolver */
	private $clients;

	/** @var MarketerAccessMode */
	private $access_modes;

	/**
	 * @param CommercialGateway|null $gateway Gateway.
	 */
	public function __construct( $gateway = null ) {
		$this->gateway      = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->identities   = new PortalIdentityResolver( $this->gateway );
		$this->principals   = new PrincipalResolver( $this->gateway );
		$this->clients      = new ClientIdentityResolver( $this->gateway );
		$this->access_modes = new MarketerAccessMode( $this->gateway );
	}

	/**
	 * Register the two routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/help',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'portal_help' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [
					'lang' => [
						'type'    => 'string',
						'default' => '',
						'enum'    => [ '', 'en', 'fa' ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/client-help',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'client_help' ],
				'permission_callback' => [ $this, 'require_client' ],
				'args'                => [
					'lang' => [
						'type'    => 'string',
						'default' => '',
						'enum'    => [ '', 'en', 'fa' ],
					],
				],
			]
		);
	}

	/**
	 * Transport gate for the portal guide routes.
	 *
	 * @return bool|WP_Error
	 */
	public function require_participant() {
		if ( (int) $this->gateway->currentUserId() < 1 ) {
			return $this->error( self::ERR_FORBIDDEN, 401, 'unauthenticated' );
		}

		return true;
	}

	/**
	 * Transport gate for the client guide route.
	 *
	 * @return bool|WP_Error
	 */
	public function require_client() {
		$user_id = (int) $this->gateway->currentUserId();
		if ( $user_id < 1 ) {
			return $this->error( self::ERR_CLIENT_FORBIDDEN, 401, 'unauthenticated' );
		}
		if ( null === $this->clients->resolve( $user_id ) ) {
			return $this->error( self::ERR_CLIENT_FORBIDDEN, 403, 'no_client_identity' );
		}

		return true;
	}

	/**
	 * Role- and level-aware guide for the resolved portal identity.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function portal_help( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		$identity = $guard['identity'];
		$role     = (string) $identity['role'];
		$user_id  = (int) $identity['userId'];
		$flags    = $this->flags( $role, $user_id, $guard['principal'] );
		$locale   = $this->requested_locale( $request );

		$payload = HelpCenter::portal_payload( $role, $flags, $locale );
		if ( null === $payload ) {
			return $this->error( self::ERR_FORBIDDEN, 403, 'no_identity' );
		}

		return rest_ensure_response( $payload );
	}

	/**
	 * Customer guide for the resolved client identity.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function client_help( $request ) {
		$user_id = (int) $this->gateway->currentUserId();
		if ( $user_id < 1 ) {
			return $this->error( self::ERR_CLIENT_FORBIDDEN, 401, 'unauthenticated' );
		}
		if ( null === $this->clients->resolve( $user_id ) ) {
			return $this->error( self::ERR_CLIENT_FORBIDDEN, 403, 'no_client_identity' );
		}

		return rest_ensure_response( HelpCenter::client_payload( $this->requested_locale( $request ) ) );
	}

	/**
	 * Per-request identity + Principal pipeline (same as the portal data
	 * routes). A failure is a closed denial.
	 *
	 * @return array{identity: array<string, mixed>, principal: PrincipalRef}|WP_Error
	 */
	private function guard() {
		$user_id = (int) $this->gateway->currentUserId();
		if ( $user_id < 1 ) {
			return $this->error( self::ERR_FORBIDDEN, 401, 'unauthenticated' );
		}

		$identity = $this->identities->resolve( $user_id );
		if ( null === $identity ) {
			return $this->error( self::ERR_FORBIDDEN, 403, 'no_identity' );
		}

		$resolved = $this->principals->resolve( $identity, $user_id );
		if ( empty( $resolved['ok'] ) || ! ( $resolved['principal'] ?? null ) instanceof PrincipalRef ) {
			return $this->error( self::ERR_FORBIDDEN, 403, (string) ( $resolved['reason'] ?? 'no_principal' ) );
		}

		return [
			'identity'  => $identity,
			'principal' => $resolved['principal'],
		];
	}

	/**
	 * Server-derived role/level/capability flags. These decide which
	 * optional help topics the user receives.
	 *
	 * @param string       $role      Resolved role.
	 * @param int          $user_id   User id.
	 * @param PrincipalRef $principal Resolved Principal.
	 * @return array<string, bool>
	 */
	private function flags( $role, $user_id, PrincipalRef $principal ) {
		if ( PortalIdentityResolver::ROLE_MARKETER === $role ) {
			$offline = $this->access_modes->allowsContact( (int) $user_id );

			return [
				'offline'        => $offline,
				'contact_access' => $offline,
			];
		}

		if ( PortalIdentityResolver::ROLE_AFFILIATE === $role ) {
			return [ 'active_affiliate' => true ];
		}

		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE === $role ) {
			return [
				'supervises_marketers' => $this->supervises_marketers( (int) $user_id, $principal ),
			];
		}

		if ( PortalIdentityResolver::ROLE_PRINCIPAL === $role ) {
			return [ 'principal_manager' => true ];
		}

		return [];
	}

	/**
	 * Whether the representative has at least one active direct Marketer in
	 * the resolved Principal scope. Mirrors PortalDataService::supervision.
	 *
	 * @param int          $user_id   Representative id.
	 * @param PrincipalRef $principal Resolved Principal.
	 * @return bool
	 */
	private function supervises_marketers( $user_id, PrincipalRef $principal ) {
		$profiles = $this->gateway->listMarketerProfiles();
		foreach ( is_array( $profiles ) ? $profiles : [] as $marketer_id => $profile ) {
			if ( ! is_array( $profile ) ) {
				continue;
			}
			if ( (int) ( $profile['parent'] ?? 0 ) !== (int) $user_id ) {
				continue;
			}
			if ( 'active' !== (string) ( $profile['status'] ?? '' ) ) {
				continue;
			}
			$marketer_id = (int) $marketer_id;
			if ( $marketer_id < 1 ) {
				continue;
			}
			if ( $principal->isSingleVendor() ) {
				return true;
			}
			foreach ( $this->gateway->listAgreementIds( [
				'category' => 'marketers',
				'party'    => $marketer_id,
				'status'   => 'active',
			] ) as $agreement_id ) {
				$record = $this->gateway->readAgreement( (int) $agreement_id );
				if ( is_array( $record )
					&& (int) ( $record['party'] ?? 0 ) === $marketer_id
					&& (int) ( $record['vendor'] ?? 0 ) === (int) $principal->providerVendorId() ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return string|null Locale override, or null for the site locale.
	 */
	private function requested_locale( $request ) {
		$lang = $request instanceof \WP_REST_Request || is_object( $request ) ? $request->get_param( 'lang' ) : '';
		$lang = is_string( $lang ) ? strtolower( $lang ) : '';

		return in_array( $lang, HelpCenter::LOCALES, true ) ? $lang : null;
	}

	/**
	 * @param string $code    Error code.
	 * @param int    $status  Status.
	 * @param string $reason  Closed reason.
	 * @return WP_Error
	 */
	private function error( $code, $status, $reason ) {
		$message = 401 === (int) $status
			? 'You must be logged in.'
			: 'You are not allowed to access this data.';

		return new WP_Error(
			(string) $code,
			$message,
			[
				'status' => (int) $status,
				'reason' => (string) $reason,
			]
		);
	}
}
