<?php
/**
 * Synergy client portal host (Phase 8.4; P8-D2).
 *
 * One ADDITIVE WooCommerce My Account endpoint (`synergy-client`) for an
 * authenticated customer, plus one appended menu item, mounted into the
 * client surface of the SAME React portal bundle (build/portal-app).
 *
 * The section hosts two things only:
 *   1. the client's OWN orders (the React app reads
 *      GET /portal/client-orders — the server re-verifies ownership),
 *   2. the existing "Become a Representative" call to action, rendered by
 *      the EXISTING template. The legacy `woocommerce_after_my_account`
 *      render is suppressed while the client section has already printed
 *      it (visibility deduplication only; no hook is removed or reordered).
 *
 * Audience is resolved from plugin records, never from a capability:
 * Administrator, Vendor/legacy seller, Representative and any Marketer
 * enrollment keep their own surfaces. Guests and every other caller get
 * the menu array back unchanged and render nothing.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Shared\CommercialGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ClientPortal {

	/**
	 * Additive My Account endpoint slug (URL: /my-account/synergy-client).
	 */
	const ENDPOINT = 'synergy-client';

	/**
	 * Rewrites-version marker (flush-once discipline).
	 */
	const REWRITE_MARKER  = 'sma_client_portal_rewrite_version';
	const REWRITE_VERSION = '1';

	/**
	 * Localized JS config variable name (mirrors window.smaPortalApp).
	 */
	const LOCALIZED_VAR = 'smaClientApp';

	/**
	 * React mount node id.
	 */
	const MOUNT_ID = 'sma-client-root';

	/**
	 * Whether the client section already printed the representative CTA.
	 *
	 * @var bool
	 */
	private static $ctaRendered = false;

	/**
	 * @var ClientPortalAssets
	 */
	private $assets;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var ClientIdentityResolver
	 */
	private $identities;

	/**
	 * @param CommercialGateway|null $gateway
	 */
	public function __construct( $gateway = null ) {
		$this->gateway    = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->identities = new ClientIdentityResolver( $this->gateway );
		$this->assets     = new ClientPortalAssets( $this->gateway );

		add_action( 'init', [ $this, 'register_endpoint' ], 21 );
		add_filter( 'query_vars', [ $this, 'add_query_var' ], 0 );
		add_filter( 'woocommerce_account_menu_items', [ $this, 'place_menu_item' ] );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', [ $this, 'render_portal' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'assets' ], 12 );
	}

	/**
	 * Whether the current caller has a resolved client identity.
	 * Presentation only (never an authorization control).
	 *
	 * @return bool
	 */
	public function isClientViewer() {
		return null !== $this->identities->resolve( $this->gateway->currentUserId() );
	}

	/**
	 * Whether the representative CTA was already printed by the client
	 * section on this request (deduplication flag).
	 *
	 * @return bool
	 */
	public static function ctaRendered() {
		return self::$ctaRendered;
	}

	/**
	 * Test/embedder seam: forgets the per-request CTA flag.
	 *
	 * @return void
	 */
	public static function resetCtaRendered() {
		self::$ctaRendered = false;
	}

	/**
	 * Registers the rewrite endpoint + schedules the ONE-TIME flush.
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
	 * My Account menu: APPENDS one item for resolved clients only. Every
	 * other caller receives the array unchanged.
	 *
	 * @param array<string, string> $items Existing menu items.
	 * @return array<string, string>
	 */
	public function place_menu_item( $items ) {
		if ( ! is_array( $items ) || ! $this->isClientViewer() ) {
			return $items;
		}

		$items[ self::ENDPOINT ] = __( 'My Orders', 'synergy-ma-trans' );

		return $items;
	}

	/**
	 * Endpoint content: the React mount node and the representative CTA.
	 * Renders nothing for a caller without a resolved client identity.
	 *
	 * @return void
	 */
	public function render_portal() {
		if ( ! $this->isClientViewer() ) {
			return;
		}
		?>
		<div id="<?php echo esc_attr( self::MOUNT_ID ); ?>" data-endpoint="<?php echo esc_attr( self::ENDPOINT ); ?>"></div>
		<?php
		$this->render_representative_cta();
	}

	/**
	 * Prints the EXISTING representative CTA template once and marks the
	 * deduplication flag so the legacy after-account hook stays silent.
	 *
	 * @return void
	 */
	private function render_representative_cta() {
		if ( self::$ctaRendered ) {
			return;
		}

		self::$ctaRendered = true;

		if ( function_exists( 'synergy_representative_get_template' ) ) {
			synergy_representative_get_template( '/account/become-a-representative-section', '' );
		}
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
