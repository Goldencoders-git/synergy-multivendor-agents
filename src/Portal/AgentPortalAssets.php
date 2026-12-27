<?php
/**
 * Portal assets — My Account host layer of the React portal application
 * (Phase 8.2; P8-D4).
 *
 *   - enqueues ONLY on the `synergy-portal` My Account view for a
 *     resolved Representative/Marketer (never site-wide, never on the
 *     legacy Representative endpoints),
 *   - artifacts live in build/portal-app (webpack entry `sma-portal`);
 *     filemtime() is the cache buster,
 *   - localizes window.smaPortalApp: REST base (the EXISTING
 *     sma-commercial/v1 namespace — no new REST namespace), fresh
 *     wp_rest nonce, My Account URL, currency symbol, UI language,
 *   - enqueues the .rtl.css mirror on RTL sites,
 *   - fail-safe: missing artifacts or missing WooCommerce functions
 *     degrade to "nothing enqueued", never a fatal.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Shared\CommercialGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AgentPortalAssets {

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
	}

	/**
	 * Scoped enqueue.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! $this->isPortalView() ) {
			return;
		}

		if ( ! defined( 'SYNERGY_REPRESENTATIVE_PATH' ) || ! defined( 'SYNERGY_REPRESENTATIVE_URL' ) ) {
			return;
		}

		$base_dir = SYNERGY_REPRESENTATIVE_PATH . '/../build/portal-app';
		$base_url = SYNERGY_REPRESENTATIVE_URL . '/../build/portal-app';

		$dist = $this->build_manifest( $base_dir );
		if ( '' === $dist['js'] || '' === $dist['css'] ) {
			return; // Fail-closed: no artifacts, no enqueue.
		}

		wp_register_style(
			'sma-portal-app',
			esc_url_raw( $base_url . '/' . $dist['css'] ),
			[],
			$dist['version']
		);
		wp_enqueue_style( 'sma-portal-app' );

		if ( is_rtl() && '' !== $dist['rtl_css'] ) {
			wp_enqueue_style(
				'sma-portal-app-rtl',
				esc_url_raw( $base_url . '/' . $dist['rtl_css'] ),
				[ 'sma-portal-app' ],
				$dist['version']
			);
		}

		wp_register_script(
			'sma-portal-app',
			esc_url_raw( $base_url . '/' . $dist['js'] ),
			[],
			$dist['version'],
			true
		);
		wp_localize_script( 'sma-portal-app', AgentPortal::LOCALIZED_VAR, $this->runtime_config() );
		wp_enqueue_script( 'sma-portal-app' );
	}

	/**
	 * Whether the current request is the portal view of My Account for a
	 * resolved portal identity. Visibility scoping only — the REST layer
	 * enforces its own authorization.
	 *
	 * @return bool
	 */
	public function isPortalView() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return false;
		}
		// add_rewrite_endpoint() sets the query var to '' on the canonical
		// endpoint URL (/my-account/synergy-portal/). An empty value is
		// "the endpoint IS the current view", not "no endpoint": only a
		// missing query variable (the default `false`) means not this view.
		if ( false === get_query_var( AgentPortal::ENDPOINT, false ) ) {
			return false;
		}

		return null !== $this->identities->resolve( $this->gateway->currentUserId() );
	}

	/**
	 * Server-injected runtime configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function runtime_config() {
		return [
			'restRoot'       => esc_url_raw( rest_url( 'sma-commercial/v1' ) ),
			'wpRestNonce'    => (string) wp_create_nonce( 'wp_rest' ),
			'currencySymbol' => html_entity_decode(
				(string) ( function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '' ),
				ENT_QUOTES,
				'UTF-8'
			),
			'myAccountUrl'   => $this->my_account_url(),
			'assetBaseUrl'   => esc_url_raw(
				( defined( 'SYNERGY_REPRESENTATIVE_URL' ) ? SYNERGY_REPRESENTATIVE_URL : '' ) . '/../build/portal-app/'
			),
			'i18nLanguage'   => $this->ui_language(),
			'endpoint'       => AgentPortal::ENDPOINT,
		];
	}

	/**
	 * @return string
	 */
	private function my_account_url() {
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			return esc_url_raw( (string) wc_get_page_permalink( 'myaccount' ) );
		}

		return '';
	}

	/**
	 * @return string
	 */
	private function ui_language() {
		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';

		return ( 0 === strpos( $locale, 'fa' ) ) ? 'fa' : 'en';
	}

	/**
	 * Discovers the built artifacts (single deterministic bundle).
	 *
	 * @param string $base_dir Absolute dir of build/portal-app.
	 * @return array{js: string, css: string, rtl_css: string, version: string}
	 */
	public function build_manifest( $base_dir ) {
		$base_dir = (string) $base_dir;

		$js_globs = glob( $base_dir . '/js/sma-portal*.js' );
		$css_list = glob( $base_dir . '/css/sma-portal*.css' );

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
		$rtl_path = '';
		if ( $css_list && is_array( $css_list ) ) {
			foreach ( $css_list as $candidate ) {
				$base = basename( $candidate );
				if ( false !== strpos( $base, '.map' ) ) {
					continue;
				}
				if ( false !== strpos( $base, '.rtl.' ) ) {
					if ( '' === $rtl_path ) {
						$rtl_path = $candidate;
					}
					continue;
				}
				if ( '' === $css_path ) {
					$css_path = $candidate;
				}
			}
		}

		return [
			'js'      => $js_path ? 'js/' . basename( $js_path ) : '',
			'css'     => $css_path ? 'css/' . basename( $css_path ) : '',
			'rtl_css' => $rtl_path ? 'css/' . basename( $rtl_path ) : '',
			'version' => (string) ( $js_path && is_file( $js_path ) ? filemtime( $js_path ) : 0 ),
		];
	}
}
