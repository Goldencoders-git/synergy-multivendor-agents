<?php
/**
 * Site Administrator Help Center route (`sma-admin/v1`).
 *
 * One READABLE route, `GET /help`, gated by the same `manage_options`
 * decision as every other administration route. It returns the complete
 * administrator guide in the current administration locale. No request
 * parameter selects the guide or the audience.
 *
 * @package SMA\Help
 */

namespace SMA\Help;

use WP_Error;
use WP_REST_Server;
use SMA\Core\Access\AccessManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HelpRestController {

	const NAMESPACE_V1 = 'sma-admin/v1';

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/help',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'guide' ],
				'permission_callback' => [ $this, 'require_admin' ],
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
	 * Shared admin gate (fail-closed).
	 *
	 * @return bool|WP_Error
	 */
	public function require_admin() {
		$decision = ( new AccessManager() )->requireCapability( AccessManager::CAP_MANAGE_OPTIONS );
		if ( $decision->isAllowed() ) {
			return true;
		}
		if ( 'missing-identity' === $decision->denyClass() ) {
			return new WP_Error( 'sma_admin_rest_forbidden', 'You must be logged in.', [ 'status' => 401 ] );
		}

		return new WP_Error( 'sma_admin_rest_forbidden', 'You are not allowed to manage this data.', [ 'status' => 403 ] );
	}

	/**
	 * @param \WP_REST_Request $request Request (optional locale only).
	 * @return \WP_REST_Response
	 */
	public function guide( $request ) {
		$lang = $request instanceof \WP_REST_Request || is_object( $request ) ? $request->get_param( 'lang' ) : '';
		$lang = is_string( $lang ) && in_array( $lang, [ 'en', 'fa' ], true ) ? $lang : null;

		return rest_ensure_response( HelpCenter::admin_payload( $lang ) );
	}
}
