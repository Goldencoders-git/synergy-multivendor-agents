<?php
/**
 * Deterministic live WooCommerce checkout fixture (Phase 9 acceptance
 * readiness).
 *
 *   php tests/live/woo-checkout-fixture.php enable
 *   php tests/live/woo-checkout-fixture.php status <order-id>
 *   php tests/live/woo-checkout-fixture.php reset
 *
 * `enable` creates ONLY fixture-owned records under dedicated
 * sma_e2e_checkout_* users: one vendor, one enrolled affiliate, one active
 * affiliate agreement (fixed 25 vendor-paid commission), one virtual product
 * priced 100 and one customer account, and turns on the inert-by-default
 * test-only local Woo gateway option (no real provider/network).
 * `reset` removes those fixture records and restores the permitted-role
 * setting snapshot taken before the fixture enabled the seller role.
 */

$root = dirname( __DIR__, 5 );
if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}
require $root . '/wp-load.php';

$command = $argv[1] ?? 'status';

function checkout_admin_id() {
	$admin = get_user_by( 'login', 'sma_e2e_admin' );
	if ( ! $admin ) {
		fwrite( STDERR, "sma_e2e_admin not found\n" );
		exit( 1 );
	}
	return (int) $admin->ID;
}

function checkout_ensure_user( $login, $display, $role ) {
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		return $user;
	}
	$id = wp_insert_user( array(
		'user_login'   => $login,
		'user_pass'    => 'Sma-E2E-Fake-123!',
		'user_email'   => $login . '@example.test',
		'display_name' => $display,
		'first_name'   => 'SMA',
		'last_name'    => 'E2E Checkout',
		'role'         => $role,
	) );
	if ( is_wp_error( $id ) ) {
		fwrite( STDERR, 'user seed failed: ' . $id->get_error_message() . "\n" );
		exit( 1 );
	}
	return get_user_by( 'id', $id );
}

function checkout_enable_seller_role() {
	$option  = get_option( 'synergy_representative_setting', array() );
	if ( ! is_array( $option ) ) {
		$option = array();
	}
	$entries = isset( $option['representative_permitted_admin_roles'] ) && is_array( $option['representative_permitted_admin_roles'] )
		? $option['representative_permitted_admin_roles'] : array();
	foreach ( $entries as $entry ) {
		if ( ( is_array( $entry ) && isset( $entry['id'] ) && 'seller' === $entry['id'] ) || 'seller' === $entry ) {
			return;
		}
	}
	if ( false === get_option( '_sma_e2e_checkout_original_roles', false ) ) {
		update_option( '_sma_e2e_checkout_original_roles', $entries, false );
	}
	$entries[] = array( 'id' => 'seller', 'value' => 'Seller', 'must_use' => false, 'desc' => 'SMA E2E checkout fixture temporary role' );
	$option['representative_permitted_admin_roles'] = $entries;
	update_option( 'synergy_representative_setting', $option, false );
}

function checkout_restore_seller_role() {
	$original = get_option( '_sma_e2e_checkout_original_roles', false );
	if ( false === $original ) {
		return;
	}
	$option = get_option( 'synergy_representative_setting', array() );
	if ( ! is_array( $option ) ) {
		$option = array();
	}
	$option['representative_permitted_admin_roles'] = $original;
	update_option( 'synergy_representative_setting', $option, false );
	delete_option( '_sma_e2e_checkout_original_roles' );
}

function checkout_setup() {
	checkout_enable_seller_role();
	$admin_id = checkout_admin_id();
	$vendor   = checkout_ensure_user( 'sma_e2e_checkout_vendor', 'SMA E2E Checkout Vendor', 'seller' );
	if ( ! user_can( $vendor->ID, 'synergyAgent' ) ) {
		$vendor->add_cap( 'synergyAgent' );
	}
	update_user_meta( $vendor->ID, 'dokan_enable_selling', 'yes' );
	$profile = get_user_meta( $vendor->ID, 'dokan_profile_settings', true );
	if ( ! is_array( $profile ) ) {
		$profile = array();
	}
	if ( empty( $profile['store_name'] ) ) {
		$profile['store_name'] = 'SMA E2E Checkout Store';
		update_user_meta( $vendor->ID, 'dokan_profile_settings', $profile );
	}
	$affiliate = checkout_ensure_user( 'sma_e2e_checkout_affiliate', 'SMA E2E Checkout Affiliate', 'subscriber' );
	$customer  = checkout_ensure_user( 'sma_e2e_checkout_customer', 'SMA E2E Checkout Customer', 'customer' );

	$gateway    = new \SMA\Commercial\Shared\CommercialGateway();
	$dispatcher = new \SMA\Core\Events\EventDispatcher();
	$enrollment = new \SMA\Commercial\Affiliates\AffiliateEnrollmentService( $dispatcher, $gateway );
	if ( $gateway->enrollmentProfile( $affiliate->ID, \SMA\Commercial\Shared\CommercialGateway::META_AFFILIATE ) === null ) {
		$res = $enrollment->enroll( $admin_id, $affiliate->ID );
		if ( ! $res->isSuccess() ) {
			fwrite( STDERR, 'affiliate enroll failed: ' . $res->code() . ' ' . $res->detail() . "\n" );
			exit( 1 );
		}
	}

	$agreement_id = (int) get_option( '_sma_e2e_checkout_agreement', 0 );
	$agreement    = $agreement_id ? $gateway->readAgreement( $agreement_id ) : null;
	if ( ! $agreement || $agreement['vendor'] !== (int) $vendor->ID || $agreement['party'] !== (int) $affiliate->ID
		|| $agreement['status'] !== \SMA\Commercial\Shared\AgreementVocabulary::STATUS_ACTIVE ) {
		$agreements = new \SMA\Commercial\Affiliates\AffiliateAgreementService( $dispatcher, $gateway, $enrollment );
		$res        = $agreements->createAgreement(
			$admin_id,
			(int) $vendor->ID,
			(int) $affiliate->ID,
			array(
				'payer'             => 'vendor',
				'commission_mode'   => 'additive',
				'commission_type'   => 'fixed',
				'commission_amount' => 25,
			),
			array(),
			\SMA\Commercial\Shared\AgreementVocabulary::STATUS_ACTIVE
		);
		if ( ! $res->isSuccess() ) {
			fwrite( STDERR, 'agreement seed failed: ' . $res->code() . ' ' . $res->detail() . "\n" );
			exit( 1 );
		}
		$value        = $res->value();
		$agreement_id = (int) ( $value['agreement'] ?? $value['id'] ?? 0 );
		update_option( '_sma_e2e_checkout_agreement', $agreement_id, false );
	}

	$product_id = (int) get_option( '_sma_e2e_checkout_product', 0 );
	$product    = $product_id ? wc_get_product( $product_id ) : null;
	if ( ! $product ) {
		$product = new WC_Product_Simple();
		$product->set_name( 'SMA E2E Checkout Product' );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_virtual( true );
		$product->set_regular_price( '100' );
		$product->set_price( '100' );
		$product_id = $product->save();
		update_option( '_sma_e2e_checkout_product', $product_id, false );
	}
	if ( (int) get_post_field( 'post_author', $product_id ) !== (int) $vendor->ID ) {
		wp_update_post( array( 'ID' => $product_id, 'post_author' => (int) $vendor->ID ) );
	}
	if ( ! $product->is_virtual() ) {
		$product->set_virtual( true );
		$product->save();
	}

	return array(
		'admin'     => $admin_id,
		'vendor'    => (int) $vendor->ID,
		'affiliate' => (int) $affiliate->ID,
		'customer'  => (int) $customer->ID,
		'agreement' => $agreement_id,
		'product'   => (int) $product_id,
	);
}

function checkout_reset() {
	$product_id = (int) get_option( '_sma_e2e_checkout_product', 0 );
	$orders     = get_option( '_sma_e2e_checkout_orders', array() );
	$gateway    = new \SMA\Commercial\Shared\CommercialGateway();
	foreach ( (array) $orders as $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( $order ) {
			$order->delete( true );
		}
		foreach ( $gateway->listCommissionIds( array( 'order' => (int) $order_id ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		foreach ( $gateway->listAttributionIds( array( 'order' => (int) $order_id ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}
	$agreement_id = (int) get_option( '_sma_e2e_checkout_agreement', 0 );
	if ( $agreement_id ) {
		wp_delete_post( $agreement_id, true );
	}
	if ( $product_id ) {
		wp_delete_post( $product_id, true );
	}
	delete_option( '_sma_e2e_checkout_orders' );
	delete_option( '_sma_e2e_checkout_agreement' );
	delete_option( '_sma_e2e_checkout_product' );
	delete_option( 'sma_e2e_mock_gateway_enabled' );
	checkout_restore_seller_role();
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( array( 'sma_e2e_checkout_customer', 'sma_e2e_checkout_affiliate', 'sma_e2e_checkout_vendor' ) as $login ) {
		$u = get_user_by( 'login', $login );
		if ( $u ) {
			wp_delete_user( (int) $u->ID );
		}
	}
	echo "checkout_fixture_reset=1\n";
}

if ( 'reset' === $command ) {
	checkout_reset();
	exit( 0 );
}

$ctx = checkout_setup();

if ( 'enable' === $command ) {
	update_option( 'sma_e2e_mock_gateway_enabled', '1', false );
	echo json_encode( $ctx + array( 'gateway' => 'sma_test_gateway', 'checkout_url' => wc_get_checkout_url() ) ) . "\n";
	exit( 0 );
}

function checkout_record_order( $order_id ) {
	$orders = get_option( '_sma_e2e_checkout_orders', array() );
	if ( ! is_array( $orders ) ) {
		$orders = array();
	}
	if ( ! in_array( (int) $order_id, array_map( 'intval', $orders ), true ) ) {
		$orders[] = (int) $order_id;
		update_option( '_sma_e2e_checkout_orders', $orders, false );
	}
}

function checkout_ensure_attribution( $order_id ) {
	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	$ids     = $gateway->listAttributionIds( array( 'order' => (int) $order_id ) );
	if ( empty( $ids ) ) {
		$dispatcher = new \SMA\Core\Events\EventDispatcher();
		$attribution = new \SMA\Commercial\Attribution\AttributionService( $dispatcher, $gateway );
		$attribution->recordForOrder( (int) $order_id );
		$ids = $gateway->listAttributionIds( array( 'order' => (int) $order_id ) );
	}
	return array_map( 'intval', $ids );
}

function checkout_ensure_commissions( $order_id ) {
	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	$ids     = $gateway->listCommissionIds( array( 'order' => (int) $order_id ) );
	if ( empty( $ids ) ) {
		$dispatcher = new \SMA\Core\Events\EventDispatcher();
		$commissions = new \SMA\Commercial\Attribution\CommissionService(
			$dispatcher,
			$gateway,
			new \SMA\Commercial\Attribution\CommissionCalculator()
		);
		$commissions->computeForOrder( (int) $order_id );
		$ids = $gateway->listCommissionIds( array( 'order' => (int) $order_id ) );
	}
	return array_map( 'intval', $ids );
}

function checkout_inspect( $order_id, $ctx ) {
	global $wpdb;
	$order   = $order_id ? wc_get_order( $order_id ) : null;
	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	$attrs   = array();
	$comms   = array();
	$journal = array();
	if ( $order ) {
		foreach ( $gateway->listAttributionIds( array( 'order' => (int) $order_id ) ) as $aid ) {
			$attrs[] = $gateway->readAttribution( (int) $aid );
		}
		foreach ( $gateway->listCommissionIds( array( 'order' => (int) $order_id ) ) as $cid ) {
			$record            = $gateway->readCommission( (int) $cid );
			$record['refundAlloc'] = $gateway->readCommissionRefundAlloc( (int) $cid );
			$comms[]           = $record;
			$journal[ (int) $cid ] = array(
				'registered' => (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}sma_financial_journal_entries WHERE memo LIKE %s",
					'commission_registered obligation ' . (int) $cid . ' order ' . (int) $order_id . '%'
				) ),
				'refund'     => (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->prefix}sma_financial_journal_entries WHERE memo LIKE %s",
					'refund_processed refund % obligation ' . (int) $cid . '%'
				) ),
			);
		}
	}
	$refunds = array();
	if ( $order ) {
		foreach ( $order->get_refunds() as $refund ) {
			$refunds[] = array(
				'id'     => (int) $refund->get_id(),
				'amount' => (string) $refund->get_amount(),
				'reason' => (string) $refund->get_reason(),
			);
		}
	}

	return array(
		'order'        => $order ? array(
			'id'             => (int) $order->get_id(),
			'status'         => (string) $order->get_status(),
			'payment_method' => (string) $order->get_payment_method(),
			'customer_id'    => (int) $order->get_user_id(),
			'total'          => (string) $order->get_total(),
		) : null,
		'refunds'      => $refunds,
		'attributions' => $attrs,
		'commissions'  => $comms,
		'journal'      => $journal,
	);
}

if ( 'inspect' === $command ) {
	$order_id = (int) ( $argv[2] ?? 0 );
	echo json_encode( checkout_inspect( $order_id, $ctx ) ) . "\n";
	exit( 0 );
}

if ( 'new-completed' === $command || 'new-pending' === $command ) {
	$order = wc_create_order( array( 'customer_id' => $ctx['customer'] ) );
	$order->add_product( wc_get_product( $ctx['product'] ), 1 );
	$order->set_address( array(
		'first_name' => 'SMA',
		'last_name'  => 'E2E Checkout',
		'email'      => 'sma_e2e_checkout_customer@example.test',
	), 'billing' );
	$order->calculate_totals();
	$order_id = (int) $order->get_id();
	if ( 'new-completed' === $command ) {
		$order->update_status( 'completed', 'SMA E2E fixture completed order' );
	}
	checkout_record_order( $order_id );
	$attribution_ids = checkout_ensure_attribution( $order_id );
	$commission_ids  = 'new-completed' === $command ? checkout_ensure_commissions( $order_id ) : array();
	echo json_encode( array(
		'order'        => $order_id,
		'attributions' => $attribution_ids,
		'commissions'  => $commission_ids,
	) ) . "\n";
	exit( 0 );
}

if ( 'cancel' === $command ) {
	$order_id = (int) ( $argv[2] ?? 0 );
	$order    = $order_id ? wc_get_order( $order_id ) : null;
	if ( ! $order ) {
		fwrite( STDERR, "unknown order {$order_id}\n" );
		exit( 1 );
	}
	wp_set_current_user( checkout_admin_id() );
	$order->update_status( 'cancelled', 'SMA E2E fixture cancel' );
	$fresh = wc_get_order( $order_id );
	echo json_encode( array( 'order' => $order_id, 'status' => (string) $fresh->get_status() ) ) . "\n";
	exit( 0 );
}

if ( 'update-order' === $command ) {
	$order_id = (int) ( $argv[2] ?? 0 );
	$order    = $order_id ? wc_get_order( $order_id ) : null;
	if ( ! $order ) {
		fwrite( STDERR, "unknown order {$order_id}\n" );
		exit( 1 );
	}
	wp_set_current_user( checkout_admin_id() );
	$order->set_customer_note( 'SMA E2E duplicate-processing probe ' . gmdate( 'c' ) );
	$order->save();
	echo json_encode( array( 'order' => $order_id, 'saved' => true ) ) . "\n";
	exit( 0 );
}

if ( 'redeliver-completed' === $command ) {
	$order_id = (int) ( $argv[2] ?? 0 );
	$order    = $order_id ? wc_get_order( $order_id ) : null;
	if ( ! $order ) {
		fwrite( STDERR, "unknown order {$order_id}\n" );
		exit( 1 );
	}
	wp_set_current_user( checkout_admin_id() );
	// Duplicate WooCommerce status event delivery for the same order: the
	// plugin's real hook path (OrderInstrumentation) runs again; no mock.
	// WooCommerce core fires this hook with 4 arguments (the order object is
	// the fourth); other core listeners require it.
	do_action( 'woocommerce_order_status_changed', $order_id, 'completed', 'completed', $order );
	echo json_encode( array( 'order' => $order_id, 'redelivered' => 'completed' ) ) . "\n";
	exit( 0 );
}

if ( 'refund' === $command ) {
	$order_id = (int) ( $argv[2] ?? 0 );
	$amount   = isset( $argv[3] ) ? (float) $argv[3] : 0.0;
	$order    = $order_id ? wc_get_order( $order_id ) : null;
	if ( ! $order || $amount <= 0 ) {
		fwrite( STDERR, "usage: refund <order-id> <amount>\n" );
		exit( 1 );
	}
	wp_set_current_user( checkout_admin_id() );
	$lines = array();
	foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
		if ( (int) $item->get_product_id() === (int) $ctx['product'] ) {
			$lines[ $item_id ] = array( 'qty' => 1, 'refund_total' => $amount );
		}
	}
	$refund = wc_create_refund( array(
		'order_id'       => $order_id,
		'amount'         => $amount,
		'reason'         => 'SMA E2E fixture refund',
		'line_items'     => $lines,
		'refund_payment' => false,
		'restock_items'  => false,
	) );
	if ( is_wp_error( $refund ) ) {
		fwrite( STDERR, 'refund failed: ' . $refund->get_error_message() . "\n" );
		exit( 1 );
	}
	$fresh = wc_get_order( $order_id );
	echo json_encode( array(
		'order'        => $order_id,
		'refund'       => (int) $refund->get_id(),
		'amount'       => (string) $refund->get_amount(),
		'order_status' => (string) $fresh->get_status(),
	) ) . "\n";
	exit( 0 );
}

if ( 'redeliver-refund' === $command ) {
	$order_id  = (int) ( $argv[2] ?? 0 );
	$refund_id = (int) ( $argv[3] ?? 0 );
	wp_set_current_user( checkout_admin_id() );
	// Duplicate WooCommerce refund event delivery for the same refund: the
	// plugin's real refund hook path runs again; no mock.
	do_action( 'woocommerce_order_refunded', $order_id, $refund_id );
	echo json_encode( array( 'order' => $order_id, 'refund' => $refund_id, 'redelivered' => true ) ) . "\n";
	exit( 0 );
}

if ( 'status' === $command ) {
	$order_id = (int) ( $argv[2] ?? 0 );
	$order    = $order_id ? wc_get_order( $order_id ) : null;
	if ( $order ) {
		checkout_record_order( $order_id );
	}
	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	$attrs   = $order ? $gateway->listAttributionIds( array( 'order' => $order_id ) ) : array();
	$comms   = $order ? $gateway->listCommissionIds( array( 'order' => $order_id ) ) : array();
	$commOut = array();
	foreach ( $comms as $cid ) {
		$commOut[] = $gateway->readCommission( (int) $cid );
	}
	$attrOut = array();
	foreach ( $attrs as $aid ) {
		$attrOut[] = $gateway->readAttribution( (int) $aid );
	}
	echo json_encode( array(
		'order' => $order ? array(
			'id'             => (int) $order->get_id(),
			'status'         => (string) $order->get_status(),
			'payment_method' => (string) $order->get_payment_method(),
			'customer_id'    => (int) $order->get_user_id(),
			'total'          => (string) $order->get_total(),
		) : null,
		'attributions' => $attrOut,
		'commissions'  => $commOut,
	) ) . "\n";
	exit( 0 );
}

fwrite( STDERR, "unknown command: {$command}\n" );
exit( 1 );
