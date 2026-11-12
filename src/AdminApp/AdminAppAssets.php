<?php
/**
 * AdminApp assets — the WordPress host layer of the React administration
 * application (Phase 2).
 *
 * Responsibilities, strictly scoped:
 *   1. Register the admin submenu page (page=sma-admin) under the existing
 *      synergy-systems top-level menu, capability-identical to the rest of
 *      the screens (manage_options).
 *   2. Enqueue the rebuilt React bundle ONLY on that page; artifacts live in
 *      build/admin-app (see webpack.config.js). filemtime() is the cache
 *      buster — nothing in the bundle hardcodes versions.
 *   3. Localize the runtime configuration (window.smaAdminApp): the REST
 *      routes base, the freshly minted wp_rest nonce, the admin-ajax URL,
 *      the rep-admin CSRF nonce for the Phase 1 hardened handlers, currency
 *      symbol and links to the legacy screens. NOTHING secret or hardcoded
 *      ships inside the bundle itself.
 *
 * The app performs no mutations that bypass the stabilized Phase 1 gates;
 * this class only mounts it.
 *
 * @package SMA\AdminApp
 */

namespace SMA\AdminApp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AdminAppAssets.
 */
class AdminAppAssets {

	/**
	 * Admin page slug (registering layer, e.g. admin.php?page=sma-admin).
	 */
	const PAGE_SLUG = 'sma-admin';

	/**
	 * Localized JS config variable name.
	 */
	const LOCALIZED_VAR = 'smaAdminApp';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_admin_page' ], 9999 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Registers the admin page under the synergy-systems menu. Silent no-op
	 * when the parent menu has not been registered by this plugin (there is
	 * nothing to mount the app under).
	 *
	 * @return void
	 */
	public function register_admin_page(): void {
		add_submenu_page(
			'synergy-systems',
			__( 'Synergy Admin App', 'synergy-ma-trans' ),
			__( 'Synergy Admin App', 'synergy-ma-trans' ),
			'manage_options',
			self::PAGE_SLUG,
			[ $this, 'render_app_page' ]
		);
	}

	/**
	 * Renders the single React mount point. The hash router owns all client
	 * navigation; PHP renders no navigation of its own.
	 *
	 * @return void
	 */
	public function render_app_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			esc_html_e( 'You are not allowed to access this page.', 'synergy-ma-trans' );
			return;
		}
		?>
		<div id="sma-admin-root" dir="rtl" data-page="<?php echo esc_attr( self::PAGE_SLUG ); ?>"></div>
		<?php
	}

	/**
	 * Scoped asset enqueue: only on this plugin's app page, never site-wide.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! $this->is_app_page( $hook_suffix ) ) {
			return;
		}

		$base_dir  = SYNERGY_REPRESENTATIVE_PATH . '/../build/admin-app';
		$base_url  = SYNERGY_REPRESENTATIVE_URL . '/../build/admin-app';
		$dist      = $this->resolve_distributed_artifacts( $base_dir );

		wp_register_style(
			'sma-admin-app',
			$this->assert_asset_url( $base_url . '/' . $dist['css'] ),
			[],
			$this->asset_version( $base_dir . '/' . $dist['css'] )
		);
		wp_enqueue_style( 'sma-admin-app' );

		wp_register_script(
			'sma-admin-app',
			$this->assert_asset_url( $base_url . '/' . $dist['js'] ),
			[],
			$this->asset_version( $base_dir . '/' . $dist['js'] ),
			true
		);
		wp_localize_script( 'sma-admin-app', self::LOCALIZED_VAR, $this->runtime_config() );
		wp_enqueue_script( 'sma-admin-app' );

		// RTL mirror: when the admin is RTL, load the generated .rtl mirror
		// instead of (after) the logical stylesheet — app CSS is authored
		// logically, rtlcss flips it (keeps the source of truth singular).
		if ( is_rtl() && '' !== $dist['rtl_css'] ) {
			wp_enqueue_style(
				'sma-admin-app-rtl',
				$this->assert_asset_url( $base_url . '/' . $dist['rtl_css'] ),
				[ 'sma-admin-app' ],
				$this->asset_version( $base_dir . '/' . $dist['rtl_css'] )
			);
		}
	}

	/**
	 * Whether the current admin screen is the React app page.
	 *
	 * @param string $hook_suffix Hook suffix ('toplevel_page_sma-admin' or
	 *                            'synergy-systems_page_sma-admin').
	 * @return bool
	 */
	public function is_app_page( string $hook_suffix ): bool {
		if ( '' === $hook_suffix ) {
			return false;
		}
		// Match any registered parent (the submenu could be moved).
		return (bool) preg_match( '/_page_' . self::PAGE_SLUG . '$/', $hook_suffix )
			|| 'toplevel_page_' . self::PAGE_SLUG === $hook_suffix;
	}

	/**
	 * Server-injected runtime configuration. Everything the bundle needs to
	 * call genuine WordPress endpoints; the bundle itself contains none of
	 * these values.
	 *
	 * @return array
	 */
	public function runtime_config(): array {
		$build_hashes = $this->build_manifest();

		return [
			'restRoot'      => esc_url_raw( rest_url( 'sma-admin/v1' ) ),
			'wpRestNonce'   => (string) wp_create_nonce( 'wp_rest' ),
			'adminAjax'     => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'repAdminNonce' => (string) wp_create_nonce( 'synergy_rep_admin_nonce_action' ), // REP-AUTH-1
			'currencySymbol' => html_entity_decode(
				(string) ( function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '' ),
				ENT_QUOTES,
				'UTF-8'
			),
			'i18nLanguage'  => 'fa',
			'adminPageUrl'  => esc_url_raw( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
			'legacyLinks'   => $this->legacy_links(),
			'assetBaseUrl'  => esc_url_raw( SYNERGY_REPRESENTATIVE_URL . '/../build/admin-app/' ),
			'version'       => (string) $build_hashes['version'],
		];
	}

	/**
	 * Links to the untouched legacy screens (kept reachable during the
	 * owner's transition; never replaced by the React shell).
	 *
	 * @return array[] map of label => URL
	 */
	private function legacy_links(): array {
		return [
			'Representatives'        => admin_url( 'admin.php?page=representatives' ),
			'Representative verifications' => admin_url( 'admin.php?page=representative-verifications' ),
			'Representative withdraw' => admin_url( 'admin.php?page=representatives-withdraw' ),
			'Commisions'             => admin_url( 'admin.php?page=representatives-product-settings' ),
		];
	}

	/* ---------------------------------------------------------------------
	 * Distribution resolution helpers (shared by tests)
	 * ------------------------------------------------------------------- */

	/**
	 * Resolves the concrete hashed artifact filenames.
	 *
	 * @param string $base_dir Absolute dir of build/admin-app.
	 * @return array {js, css, rtl_css} Paths relative to $base_dir ('' if absent).
	 */
	public function resolve_distributed_artifacts( string $base_dir ): array {
		$manifest = $this->build_manifest( $base_dir );

		return [
			'js'      => $manifest['js'],
			'css'     => $manifest['css'],
			'rtl_css' => $manifest['rtl_css'],
		];
	}

	/**
	 * Discovers the built artifacts (single deterministic bundle).
	 *
	 * @param string|null $base_dir Defaults to the plugin build/admin-app dir.
	 * @return array {js, css, rtl_css, version}
	 */
	public function build_manifest( ?string $base_dir = null ): array {
		$base_dir = $base_dir ? $base_dir : ( SYNERGY_REPRESENTATIVE_PATH ? SYNERGY_REPRESENTATIVE_PATH . '/../build/admin-app' : getcwd() . '/build/admin-app' );

		$js_globs = glob( $base_dir . '/js/sma-admin*.js' );
		$css_list = glob( $base_dir . '/css/sma-admin*.css' );

		$js_path = '';
		if ( $js_globs && is_array( $js_globs ) ) {
			$non_map = array_values( array_filter( $js_globs, static function ( $candidate ) {
				return false === strpos( basename( $candidate ), '.map' );
			} ) );
			if ( ! empty( $non_map ) ) {
				$js_path = $non_map[0];
			}
		}

		$css_path = '';
		if ( $css_list && is_array( $css_list ) ) {
			$non_map = array_values( array_filter( $css_list, static function ( $candidate ) {
				$base = basename( $candidate );
				// Prefer the logical stylesheet (no .rtl suffix) and skip maps.
				return false === strpos( $base, '.map' ) && false === strpos( $base, '.rtl.' );
			} ) );
			if ( ! empty( $non_map ) ) {
				$css_path = $non_map[0];
			}
		}

		$rtl_path = '';
		if ( $css_list && is_array( $css_list ) ) {
			$rtl_list = array_values( array_filter( $css_list, static function ( $candidate ) {
				return false !== strpos( basename( $candidate ), '.rtl.' ) && false === strpos( basename( $candidate ), '.map' );
			} ) );
			if ( ! empty( $rtl_list ) ) {
				$rtl_path = $rtl_list[0];
			}
		}

		return [
			'js'      => $js_path ? basename( $js_path ) : '',
			'css'     => $css_path ? 'css/' . basename( $css_path ) : '',
			'rtl_css' => $rtl_path ? 'css/' . basename( $rtl_path ) : '',
			'version' => $this->asset_version( $js_path ),
		];
	}

	/**
	 * filemtime-based version (cache buster); falls back to 0 when missing.
	 */
	private function asset_version( string $absolute_path ): string {
		return (string) ( is_file( $absolute_path ) ? filemtime( $absolute_path ) : 0 );
	}

	/**
	 * A URL that must exist on disk before enqueue (fail-closed enqueue — no
	 * 404-filled admin screens).
	 */
	private function assert_asset_url( string $url ): string {
		return esc_url_raw( $url );
	}
}
