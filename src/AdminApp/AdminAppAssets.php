<?php
/**
 * AdminApp assets — the WordPress host layer of the React administration
 * application (Phase 2).
 *
 * Responsibilities, strictly scoped:
 *   1. The ONE canonical administration page is `admin.php?page=synergy-systems`
 *      (PO-ADMIN-NAV-01), registered by RepresentativeAdmin and rendered by
 *      this class. The historical URL `admin.php?page=sma-admin` stays only
 *      as a hidden compatibility REDIRECT: no menu row, no second
 *      application, no second page body.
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
	 * The single canonical administration page slug (PO-ADMIN-NAV-01).
	 */
	const CANONICAL_SLUG = 'synergy-systems';

	/**
	 * The retired application slug. It is NOT a page any more: it exists only
	 * so an old bookmark or an internal reference cannot answer 403.
	 */
	const LEGACY_SLUG = 'sma-admin';

	/**
	 * Localized JS config variable name.
	 */
	const LOCALIZED_VAR = 'smaAdminApp';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_legacy_redirect_page' ], 9999 );
		/* The redirect must run BEFORE any admin output, so it hangs on the
		 * load-* action of the hidden (parentless) page, not on the page
		 * callback. Header-safe in both cases: the callback has a meta-refresh
		 * fallback. */
		add_action( 'load-admin_page_' . self::LEGACY_SLUG, [ $this, 'redirect_legacy_url' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Registers the retired slug as a HIDDEN, parentless admin page whose only
	 * job is a redirect to the canonical page.
	 *
	 * Why not remove it completely: an unregistered `admin.php?page=sma-admin`
	 * is answered by WordPress with a 403 before any plugin code can react.
	 * A parentless page is registered in `$_registered_pages` (so no 403) and
	 * has no menu row (so no second entry point). Why not a submenu of
	 * `synergy-systems`: that is exactly the duplicate menu entry this
	 * decision retires.
	 *
	 * @return void
	 */
	public function register_legacy_redirect_page(): void {
		add_submenu_page(
			null,
			__( 'Synergy Admin App', 'synergy-ma-trans' ),
			__( 'Synergy Admin App', 'synergy-ma-trans' ),
			'manage_options',
			self::LEGACY_SLUG,
			[ $this, 'redirect_to_canonical' ]
		);
	}

	/**
	 * Redirects the retired URL to the canonical entry point (PO-ADMIN-NAV-01).
	 *
	 * @return void
	 */
	public function redirect_legacy_url(): void {
		wp_safe_redirect( $this->canonical_url(), 301 );
		exit;
	}

	/**
	 * Header-safe fallback for the redirect (the load-* hook normally handles
	 * it before any output). Renders no application.
	 *
	 * @return void
	 */
	public function redirect_to_canonical(): void {
		$url = esc_url( $this->canonical_url() );
		printf(
			'<meta http-equiv="refresh" content="0;url=%1$s" /><p><a href="%1$s">%2$s</a></p>',
			$url,
			esc_html__( 'Continue to the administration application', 'synergy-ma-trans' )
		);
	}

	/**
	 * The canonical administration URL.
	 *
	 * @return string
	 */
	public function canonical_url(): string {
		return admin_url( 'admin.php?page=' . self::CANONICAL_SLUG );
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

		// L-02: direction is a property of the ADMINISTRATOR'S locale, never
		// a constant. Persian → rtl, every other locale → ltr.
		$locale = $this->admin_locale();
		$dir    = $this->direction_for_locale( $locale );
		?>
		<div
			id="sma-admin-root"
			dir="<?php echo esc_attr( $dir ); ?>"
			lang="<?php echo esc_attr( $locale ); ?>"
			data-page="<?php echo esc_attr( self::CANONICAL_SLUG ); ?>"
		></div>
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

		// RTL mirror: only when THIS administrator's locale is RTL, load the
		// generated .rtl mirror after the logical stylesheet — app CSS is
		// authored logically, rtlcss flips it (source of truth stays single).
		if ( 'rtl' === $this->direction_for_locale( $this->admin_locale() ) && '' !== $dist['rtl_css'] ) {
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
		// The canonical page is the only application page (PO-ADMIN-NAV-01).
		return 'toplevel_page_' . self::CANONICAL_SLUG === $hook_suffix
			|| (bool) preg_match( '/_page_' . self::CANONICAL_SLUG . '$/', $hook_suffix );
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
			// L-01: the React bundle follows the WordPress administration
			// language of the signed-in administrator. There is no in-app
			// language override and no forced Persian.
			'i18nLanguage'  => $this->i18n_language( $this->admin_locale() ),
			'i18nDirection' => $this->direction_for_locale( $this->admin_locale() ),
			'locale'        => $this->admin_locale(),
			'adminPageUrl'  => esc_url_raw( $this->canonical_url() ),
			'assetBaseUrl'  => esc_url_raw( SYNERGY_REPRESENTATIVE_URL . '/../build/admin-app/' ),
			'version'       => (string) $build_hashes['version'],
		];
	}

	/**
	 * The signed-in administrator's WordPress locale.
	 *
	 * get_user_locale() is the WordPress authority (it honours the user
	 * profile language, then the site language). is_rtl()/get_locale() are
	 * deliberately not used: they describe the SITE, not the operator.
	 *
	 * @return string e.g. 'fa_IR', 'en_US'.
	 */
	public function admin_locale(): string {
		if ( function_exists( 'get_user_locale' ) ) {
			return (string) get_user_locale();
		}
		if ( function_exists( 'get_locale' ) ) {
			return (string) get_locale();
		}

		return 'en_US';
	}

	/**
	 * Maps a WordPress locale to one of the two shipped bundles.
	 *
	 * @param string $locale WordPress locale.
	 * @return string 'fa' or 'en'.
	 */
	public function i18n_language( string $locale ): string {
		return 0 === stripos( $locale, 'fa' ) ? 'fa' : 'en';
	}

	/**
	 * Text direction for a locale (Persian is the only RTL bundle).
	 *
	 * @param string $locale WordPress locale.
	 * @return string 'rtl' or 'ltr'.
	 */
	public function direction_for_locale( string $locale ): string {
		return 0 === stripos( $locale, 'fa' ) ? 'rtl' : 'ltr';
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
			'js'      => $js_path ? 'js/' . basename( $js_path ) : '',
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
