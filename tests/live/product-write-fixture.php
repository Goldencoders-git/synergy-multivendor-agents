<?php
/**
 * Deterministic live product-write fixture (corrective side phase after WP10-3;
 * WP10-3-C01).
 *
 *   php tests/live/product-write-fixture.php seed
 *   php tests/live/product-write-fixture.php inspect <product-id>
 *   php tests/live/product-write-fixture.php reset
 *   php tests/live/product-write-fixture.php probe-admin-seed
 *   php tests/live/product-write-fixture.php probe-admin-reset
 *
 * Creates ONLY fixture-owned records under dedicated fixture identifiers:
 *
 *   - one simple WooCommerce product (name "SMA E2E Product Write Fixture",
 *     SKU sma-e2e-product-write-fixture, marker meta
 *     `_sma_e2e_product_write_fixture` = 1); its id is stored in option
 *     `_sma_e2e_product_write_fixture_id`;
 *   - one subscriber `sma_e2e_product_viewer` for the unauthorized-role
 *     refusal checks;
 *   - optionally one temporary administrator `sma_e2e_csp_admin`
 *     (probe-admin-seed / probe-admin-reset) used only as the Cypress login
 *     when the primary fixture administrator credentials are not available
 *     in the shell environment. These two commands are separate so the
 *     administrator survives the per-test `reset` during a Cypress run and is
 *     removed explicitly after the run.
 *
 * `seed` is idempotent and normalizes the fixture product to the documented
 * baseline (regular 150000, no sale price, in stock, bot flag 0).
 * `reset` deletes only the marker-owned fixture product(s), the fixture
 * option and the fixture viewer user. No pre-existing product, user, order or
 * setting is modified.
 */

$root = dirname( __DIR__, 5 );
if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}
require $root . '/wp-load.php';

$command = $argv[1] ?? 'status';

const SMA_PW_FIXTURE_OPTION   = '_sma_e2e_product_write_fixture_id';
const SMA_PW_FIXTURE_MARKER   = '_sma_e2e_product_write_fixture';
const SMA_PW_FIXTURE_SKU      = 'sma-e2e-product-write-fixture';
const SMA_PW_FIXTURE_NAME     = 'SMA E2E Product Write Fixture';
const SMA_PW_FIXTURE_PASSWORD = 'Sma-E2E-Fixture-#2026!';
const SMA_PW_VIEWER_LOGIN     = 'sma_e2e_product_viewer';
const SMA_PW_PROBE_ADMIN      = 'sma_e2e_csp_admin';

/**
 * @return array<string, string>
 */
function pw_fixture_baseline() {
	return array(
		'name'          => SMA_PW_FIXTURE_NAME,
		'sku'           => SMA_PW_FIXTURE_SKU,
		'regular_price' => '150000',
		'sale_price'    => '',
		'price'         => '150000',
		'stock_status'  => 'instock',
		'update_by_bot' => '0',
	);
}

/**
 * @param string $login
 * @param string $display
 * @param string $role
 * @return WP_User
 */
function pw_fixture_ensure_user( $login, $display, $role ) {
	$existing = get_user_by( 'login', $login );
	if ( $existing ) {
		$user = new WP_User( (int) $existing->ID );
		if ( ! in_array( $role, $user->roles, true ) ) {
			$user->set_role( $role );
		}
		return get_user_by( 'id', (int) $existing->ID );
	}

	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => SMA_PW_FIXTURE_PASSWORD,
			'user_email'   => $login . '@example.test',
			'display_name' => $display,
			'first_name'   => 'SMA',
			'last_name'    => 'E2E Fixture',
			'role'         => $role,
		)
	);
	if ( is_wp_error( $id ) ) {
		fwrite( STDERR, 'user seed failed: ' . $id->get_error_message() . "\n" );
		exit( 1 );
	}
	return get_user_by( 'id', (int) $id );
}

/**
 * @return WC_Product|null
 */
function pw_fixture_existing_product() {
	$option_id = (int) get_option( SMA_PW_FIXTURE_OPTION, 0 );
	if ( $option_id > 0 ) {
		$product = wc_get_product( $option_id );
		if ( $product && '1' === (string) get_post_meta( $option_id, SMA_PW_FIXTURE_MARKER, true ) ) {
			return $product;
		}
	}

	$sku_id = (int) wc_get_product_id_by_sku( SMA_PW_FIXTURE_SKU );
	if ( $sku_id > 0 ) {
		if ( '1' === (string) get_post_meta( $sku_id, SMA_PW_FIXTURE_MARKER, true ) ) {
			return wc_get_product( $sku_id );
		}
		fwrite( STDERR, "SKU conflict with a non-fixture product; refusing to modify\n" );
		exit( 1 );
	}

	return null;
}

/**
 * @param WC_Product $product
 * @return array<string, mixed>
 */
function pw_fixture_inspect( $product ) {
	$id = (int) $product->get_id();
	return array(
		'id'            => $id,
		'name'          => (string) $product->get_name(),
		'sku'           => (string) $product->get_sku(),
		'status'        => (string) $product->get_status(),
		'regular_price' => (string) $product->get_regular_price(),
		'sale_price'    => (string) $product->get_sale_price(),
		'price'         => (string) $product->get_price(),
		'stock_status'  => (string) $product->get_stock_status(),
		'in_stock'      => (bool) $product->is_in_stock(),
		'update_by_bot' => (string) get_post_meta( $id, 'update_by_bot', true ),
		'marker'        => (string) get_post_meta( $id, SMA_PW_FIXTURE_MARKER, true ),
	);
}

/**
 * @return array<string, mixed>
 */
function pw_fixture_seed() {
	$product = pw_fixture_existing_product();
	if ( ! $product ) {
		$product = new WC_Product_Simple();
		$product->set_name( SMA_PW_FIXTURE_NAME );
		$product->set_slug( 'sma-e2e-product-write-fixture' );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'visible' );
		$product->set_sku( SMA_PW_FIXTURE_SKU );
	}

	$product->set_regular_price( '150000' );
	$product->set_sale_price( '' );
	$product->set_price( '150000' );
	$product->set_stock_status( 'instock' );
	$product->set_manage_stock( false );
	$product->update_meta_data( SMA_PW_FIXTURE_MARKER, '1' );
	$product->save();

	$id = (int) $product->get_id();
	update_option( SMA_PW_FIXTURE_OPTION, $id, false );
	update_post_meta( $id, 'update_by_bot', '0' );

	$viewer = pw_fixture_ensure_user( SMA_PW_VIEWER_LOGIN, 'SMA E2E Product Viewer', 'subscriber' );

	return array(
		'product_id' => $id,
		'baseline'   => pw_fixture_baseline(),
		'viewer'     => array(
			'id'    => (int) $viewer->ID,
			'login' => (string) $viewer->user_login,
		),
	);
}

function pw_fixture_reset() {
	$ids = get_posts(
		array(
			'post_type'   => 'product',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_key'    => SMA_PW_FIXTURE_MARKER,
			'meta_value'  => '1',
		)
	);
	$option_id = (int) get_option( SMA_PW_FIXTURE_OPTION, 0 );
	if ( $option_id > 0 ) {
		$ids[] = $option_id;
	}

	foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $pid ) {
		if ( $pid < 1 || '1' !== (string) get_post_meta( $pid, SMA_PW_FIXTURE_MARKER, true ) ) {
			continue;
		}
		$product = wc_get_product( $pid );
		if ( $product ) {
			$product->delete( true );
		} else {
			wp_delete_post( $pid, true );
		}
	}
	delete_option( SMA_PW_FIXTURE_OPTION );

	require_once ABSPATH . 'wp-admin/includes/user.php';
	$viewer = get_user_by( 'login', SMA_PW_VIEWER_LOGIN );
	if ( $viewer ) {
		wp_delete_user( (int) $viewer->ID );
	}

	echo "product_write_fixture_reset=1\n";
}

if ( 'reset' === $command ) {
	pw_fixture_reset();
	exit( 0 );
}

if ( 'probe-admin-seed' === $command ) {
	$admin = pw_fixture_ensure_user( SMA_PW_PROBE_ADMIN, 'SMA E2E Product Write Admin', 'administrator' );
	echo json_encode(
		array(
			'id'    => (int) $admin->ID,
			'login' => (string) $admin->user_login,
		)
	) . "\n";
	exit( 0 );
}

if ( 'probe-admin-reset' === $command ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$admin = get_user_by( 'login', SMA_PW_PROBE_ADMIN );
	if ( $admin ) {
		wp_delete_user( (int) $admin->ID );
	}
	echo "probe_admin_reset=1\n";
	exit( 0 );
}

if ( 'seed' === $command ) {
	echo json_encode( pw_fixture_seed() ) . "\n";
	exit( 0 );
}

if ( 'inspect' === $command ) {
	$pid     = (int) ( $argv[2] ?? 0 );
	$product = $pid > 0 ? wc_get_product( $pid ) : null;
	if ( ! $product ) {
		fwrite( STDERR, "unknown product {$pid}\n" );
		exit( 1 );
	}
	echo json_encode( pw_fixture_inspect( $product ) ) . "\n";
	exit( 0 );
}

fwrite( STDERR, "unknown command: {$command}\n" );
exit( 1 );
