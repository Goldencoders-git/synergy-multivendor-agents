<?php
/**
 * Synergy My Account portal host (Phase 8.2; P8-D4/D5/D7).
 *
 * One identity-neutral WooCommerce My Account endpoint
 * (`synergy-portal`) plus one appended menu item, mounted into the React
 * portal bundle (build/portal-app). It is ADDITIVE: the legacy
 * Representative endpoints/pages are never touched, moved, redirected or
 * replaced (P8-D5).
 *
 * Audience is resolved from plugin records, never from a capability:
 *   Representative (WP role `representative`) and active Marketer only.
 * Guests, Clients, Vendors and Administrators get the menu array back
 * unchanged. Visibility is presentation only — PortalRestController
 * enforces the same boundary server-side on every request.
 *
 * No provider function is referenced here: provider isolation lives in
 * DokanProviderAdapter (P8-D8).
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Shared\CommercialGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AgentPortal {

	/**
	 * Additive My Account endpoint slug (URL: /my-account/synergy-portal).
	 */
	const ENDPOINT = 'synergy-portal';

	/**
	 * Rewrites-version marker (flush-once discipline).
	 */
	const REWRITE_MARKER  = 'sma_agent_portal_rewrite_version';
	const REWRITE_VERSION = '2';

	/**
	 * Localized JS config variable name (mirrors window.smaAdminApp).
	 */
	const LOCALIZED_VAR = 'smaPortalApp';

	/**
	 * React mount node id.
	 */
	const MOUNT_ID = 'sma-portal-root';

	/**
	 * @var AgentPortalAssets
	 */
	private $assets;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var PortalIdentityResolver
	 */
	private $identities;

	/**
	 * @param CommercialGateway|null $gateway
	 */
	public function __construct( $gateway = null ) {
		$this->gateway    = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->identities = new PortalIdentityResolver( $this->gateway );
		$this->assets     = new AgentPortalAssets( $this->gateway );

		add_action( 'init', [ $this, 'register_endpoint' ], 20 );
		add_filter( 'query_vars', [ $this, 'add_query_var' ], 0 );
		add_filter( 'woocommerce_account_menu_items', [ $this, 'place_menu_item' ] );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', [ $this, 'render_portal' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'assets' ], 11 );
		add_action( 'template_redirect', [ $this, 'redirect_retired_legacy_withdraw' ], 1 );
	}

	/**
	 * Retired legacy Representative withdraw URLs (PO decision 2026-12-17).
	 *
	 * The three legacy withdraw pages are removed. Any old bookmark or
	 * external link to /my-account/representative-withdraw-list|archive|new
	 * is sent to the new portal Withdrawals section with a 302, so it can
	 * never render a generic My Account screen or an obsolete withdraw
	 * interface. The redirect is not an authorization decision: the portal
	 * and the withdrawals REST routes enforce access server-side.
	 *
	 * @return void
	 */
	public function redirect_retired_legacy_withdraw() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		if ( '' === $uri ) {
			return;
		}
		$path = wp_parse_url( $uri, PHP_URL_PATH );
		if ( ! is_string( $path ) || ! preg_match( '#/my-account/representative-withdraw-(list|archive|new)(/|$)#', $path ) ) {
			return;
		}
		if ( ! function_exists( 'wc_get_page_permalink' ) ) {
			return;
		}
		$myAccount = (string) wc_get_page_permalink( 'myaccount' );
		if ( '' === $myAccount ) {
			return;
		}
		$target = add_query_arg( 'section', 'withdrawals', trailingslashit( $myAccount ) . self::ENDPOINT . '/' );
		wp_safe_redirect( $target, 302 );
		exit;
	}

	/**
	 * Whether the current caller has a resolved portal identity.
	 * Presentation only (never an authorization control).
	 *
	 * @return bool
	 */
	public function isPortalViewer() {
		return null !== $this->identities->resolve( $this->gateway->currentUserId() );
	}

	/**
	 * Registers the rewrite endpoint + schedules the ONE-TIME flush.
	 *
	 * Endpoint registration is URL parsing, not authorization. Every
	 * authorization decision stays in the menu filter, the content
	 * callback and the REST layer.
	 *
	 * @return void
	 */
	public function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );

		if ( get_option( self::REWRITE_MARKER ) !== self::REWRITE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE_MARKER, self::REWRITE_VERSION, false );
		}
	}

	/**
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public function add_query_var( $vars ) {
		$vars[] = self::ENDPOINT;

		return $vars;
	}

	/**
	 * My Account menu: APPENDS one neutral item for resolved
	 * Representatives/Marketers only. Every other caller receives the
	 * array unchanged.
	 *
	 * @param array<string, string> $items Existing menu items.
	 * @return array<string, string>
	 */
	public function place_menu_item( $items ) {
		if ( ! is_array( $items ) || ! $this->isPortalViewer() ) {
			return $items;
		}

		$items[ self::ENDPOINT ] = __( 'Synergy Portal', 'synergy-ma-trans' );

		return $items;
	}

	/**
	 * Endpoint content: the React mount node. Renders nothing for a
	 * caller without a resolved identity (fail-closed content), while the
	 * REST layer enforces the same boundary independently.
	 *
	 * @return void
	 */
	public function render_portal() {
		if ( ! $this->isPortalViewer() ) {
			return;
		}
		?>
		<div id="<?php echo esc_attr( self::MOUNT_ID ); ?>" data-endpoint="<?php echo esc_attr( self::ENDPOINT ); ?>"></div>
		<?php
	}

	/**
	 * Scoped asset enqueue (delegated to the asset layer).
	 *
	 * @return void
	 */
	public function assets() {
		$this->assets->enqueue();
	}
}
