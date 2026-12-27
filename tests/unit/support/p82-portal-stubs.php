<?php
/**
 * WordPress stubs for the Phase 8.2 vendor portal suite.
 *
 * Additive to tests/unit/support/commercial-wp-stubs.php (loaded FIRST —
 * function_exists() guards mean the commercial stubs win where both
 * define a function). Everything here is a recorder or a switch: no
 * behaviour is simulated beyond what the portal classes consume, and the
 * on-disk build artifacts are read for real (build/portal-app).
 *
 * @package SMA\Tests\Unit
 */

/* Plugins are only loaded inside WordPress; the CLI suite must define the
 * constant the production classes guard on (same convention as the other
 * unit runners). */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 3 ) . '/' );
}

/* WooCommerce rewrite endpoint flags (real WP values). */
if ( ! defined( 'EP_ROOT' ) ) {
	define( 'EP_ROOT', 64 );
}
if ( ! defined( 'EP_PAGES' ) ) {
	define( 'EP_PAGES', 4096 );
}
if ( ! defined( 'EP_ALL' ) ) {
	define( 'EP_ALL', 8191 );
}

/**
 * Resets the portal-specific recorded surface.
 *
 * @return void
 */
function sma_p82_reset() {
	$GLOBALS['sma_p82'] = [
		'rewrite_endpoints' => [],
		'flush_calls'       => 0,
		'styles'            => [],
		'scripts'           => [],
		'enqueued_styles'   => [],
		'enqueued_scripts'  => [],
		'localized'         => [],
		'query_vars'        => [],
		'is_account_page'   => true,
		'is_rtl'            => false,
		'wc_present'        => true,
		'locale'            => 'fa_IR',
		'blog_id'           => 1,
	];
}

sma_p82_reset();

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * @param string $capability
	 * @return bool
	 */
	function current_user_can( $capability ) {
		return user_can( get_current_user_id(), $capability );
	}
}

if ( ! function_exists( 'add_rewrite_endpoint' ) ) {
	/**
	 * @param string $name
	 * @param int    $places
	 * @param bool   $queryVar
	 * @return void
	 */
	function add_rewrite_endpoint( $name, $places, $queryVar = true ) {
		$GLOBALS['sma_p82']['rewrite_endpoints'][] = [
			'name'  => (string) $name,
			'places' => (int) $places,
			'query' => (bool) $queryVar,
		];
	}
}

if ( ! function_exists( 'flush_rewrite_rules' ) ) {
	/**
	 * @param bool $hard
	 * @return void
	 */
	function flush_rewrite_rules( $hard = true ) {
		$GLOBALS['sma_p82']['flush_calls']++;
	}
}

if ( ! function_exists( 'get_query_var' ) ) {
	/**
	 * @param string $key
	 * @param mixed  $default
	 * @return mixed
	 */
	function get_query_var( $key, $default = '' ) {
		return array_key_exists( $key, $GLOBALS['sma_p82']['query_vars'] )
			? $GLOBALS['sma_p82']['query_vars'][ $key ]
			: $default;
	}
}

if ( ! function_exists( 'is_account_page' ) ) {
	/**
	 * @return bool
	 */
	function is_account_page() {
		return (bool) $GLOBALS['sma_p82']['is_account_page'];
	}
}

if ( ! function_exists( 'is_rtl' ) ) {
	/**
	 * @return bool
	 */
	function is_rtl() {
		return (bool) $GLOBALS['sma_p82']['is_rtl'];
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * @param string $text
	 * @param string $domain
	 * @return string
	 */
	function __( $text, $domain = 'default' ) {
		unset( $domain );

		return (string) $text;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * @param string $text
	 * @return string
	 */
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * @param string $text
	 * @return string
	 */
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * @param string $url
	 * @return string
	 */
	function esc_url_raw( $url ) {
		return (string) $url;
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * @param string $url
	 * @return string
	 */
	function esc_url( $url ) {
		return esc_url_raw( $url );
	}
}

if ( ! function_exists( 'rest_url' ) ) {
	/**
	 * @param string $path
	 * @return string
	 */
	function rest_url( $path = '' ) {
		return 'http://wp.test/wp-json/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	/**
	 * @param string $action
	 * @return string
	 */
	function wp_create_nonce( $action = '' ) {
		return 'p82-nonce-' . (string) $action;
	}
}

if ( ! function_exists( 'get_locale' ) ) {
	/**
	 * @return string
	 */
	function get_locale() {
		return (string) $GLOBALS['sma_p82']['locale'];
	}
}

if ( ! function_exists( 'get_permalink' ) ) {
	/**
	 * @param int $id
	 * @return string
	 */
	function get_permalink( $id ) {
		return 'http://wp.test/?p=' . (int) $id;
	}
}

if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
	/**
	 * WooCommerce-present simulation: returns a symbol only when the WC
	 * switch is on (the portal must fail safe when it is off).
	 *
	 * @return string
	 */
	function get_woocommerce_currency_symbol() {
		return $GLOBALS['sma_p82']['wc_present'] ? '&#x062A;&#x0648;&#x0645;&#x0627;&#x0646;' : '';
	}
}

if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	/**
	 * @param string $page
	 * @return string|bool
	 */
	function wc_get_page_permalink( $page ) {
		unset( $page );

		return $GLOBALS['sma_p82']['wc_present'] ? 'http://wp.test/my-account/' : false;
	}
}

if ( ! function_exists( 'wp_register_style' ) ) {
	/**
	 * @param string $handle
	 * @param string $src
	 * @param array  $deps
	 * @param string $ver
	 * @param string $media
	 * @return bool
	 */
	function wp_register_style( $handle, $src = '', $deps = [], $ver = false, $media = 'all' ) {
		$GLOBALS['sma_p82']['styles'][ $handle ] = [
			'src'   => (string) $src,
			'deps'  => is_array( $deps ) ? $deps : [],
			'ver'   => (string) $ver,
			'media' => (string) $media,
		];

		return true;
	}
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
	/**
	 * @param string $handle
	 * @param string $src
	 * @param array  $deps
	 * @param string $ver
	 * @param string $media
	 * @return void
	 */
	function wp_enqueue_style( $handle, $src = '', $deps = [], $ver = false, $media = 'all' ) {
		if ( $src !== '' ) {
			wp_register_style( $handle, $src, $deps, $ver, $media );
		}
		$GLOBALS['sma_p82']['enqueued_styles'][] = (string) $handle;
	}
}

if ( ! function_exists( 'wp_register_script' ) ) {
	/**
	 * @param string $handle
	 * @param string $src
	 * @param array  $deps
	 * @param string $ver
	 * @param bool   $inFooter
	 * @return bool
	 */
	function wp_register_script( $handle, $src = '', $deps = [], $ver = false, $inFooter = false ) {
		$GLOBALS['sma_p82']['scripts'][ $handle ] = [
			'src'      => (string) $src,
			'deps'     => is_array( $deps ) ? $deps : [],
			'ver'      => (string) $ver,
			'inFooter' => (bool) $inFooter,
		];

		return true;
	}
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	/**
	 * @param string $handle
	 * @param string $src
	 * @param array  $deps
	 * @param string $ver
	 * @param bool   $inFooter
	 * @return void
	 */
	function wp_enqueue_script( $handle, $src = '', $deps = [], $ver = false, $inFooter = false ) {
		if ( $src !== '' ) {
			wp_register_script( $handle, $src, $deps, $ver, $inFooter );
		}
		$GLOBALS['sma_p82']['enqueued_scripts'][] = (string) $handle;
	}
}

if ( ! function_exists( 'wp_localize_script' ) ) {
	/**
	 * @param string $handle
	 * @param string $objectName
	 * @param array  $data
	 * @return bool
	 */
	function wp_localize_script( $handle, $objectName, $data ) {
		$GLOBALS['sma_p82']['localized'][ $objectName ] = $data;

		return true;
	}
}

if ( ! function_exists( 'synergy_is_representative_enabled' ) ) {
	/**
	 * Legacy representative switch (used only by the coexistence test).
	 *
	 * @param int|null $id
	 * @return bool
	 */
	function synergy_is_representative_enabled( $id = null ) {
		unset( $id );

		return true;
	}
}

if ( ! function_exists( 'get_current_blog_id' ) ) {
	/**
	 * Site/blog id used by the single-vendor Principal reference.
	 *
	 * @return int
	 */
	function get_current_blog_id() {
		return (int) ( $GLOBALS['sma_p82']['blog_id'] ?? 1 );
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	/**
	 * Site name fallback for the single-vendor Principal label.
	 *
	 * @param string $show
	 * @return string
	 */
	function get_bloginfo( $show = '' ) {
		unset( $show );

		return (string) ( $GLOBALS['sma_com_options']['blogname'] ?? '' );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * Diagnostic serialization used by the assertions (same contract as
	 * the WordPress helper).
	 *
	 * @param mixed $data
	 * @param int   $options
	 * @param int   $depth
	 * @return string|false
	 */
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}
