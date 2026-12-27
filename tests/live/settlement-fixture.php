<?php
/**
 * Deterministic live settlement fixture (Phase 9 acceptance readiness).
 *
 *   php tests/live/settlement-fixture.php seed
 *   php tests/live/settlement-fixture.php new
 *   php tests/live/settlement-fixture.php set-outcome <success|failure|transport_error|pending|clear>
 *   php tests/live/settlement-fixture.php set-callback-secret
 *   php tests/live/settlement-fixture.php status
 *   php tests/live/settlement-fixture.php reset
 *
 * Creates ONLY fixture-owned records under dedicated sma_e2e_settle_* users:
 * one vendor, one enrolled affiliate, one active affiliate agreement, one
 * product, one completed order, one computed commission obligation registered
 * through the real REST registration path (durable Journal posting).
 *
 * `seed` is idempotent: it reuses an existing fixture obligation while it is
 * still eligible (`registered`), and creates a fresh order otherwise.
 * `new` always creates a fresh order + obligation.
 * `set-outcome` sets the test-only payment adapter outcome option read by
 * Plugin wiring (inert unless set); `clear` restores default success.
 * `reset` deletes only fixture-owned batches/payments, obligations,
 * attributions, orders, product, agreement and users.
 */

$root = dirname( __DIR__, 5 );
if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}
require $root . '/wp-load.php';

$command = $argv[1] ?? 'status';

function settle_admin_id() {
	$admin = get_user_by( 'login', 'sma_e2e_admin' );
	if ( ! $admin ) {
		fwrite( STDERR, "sma_e2e_admin not found\n" );
		exit( 1 );
	}
	return (int) $admin->ID;
}

function settle_ensure_user( $login, $display, $role ) {
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		return $user;
	}
	$id = wp_insert_user( array(
		'user_login'   => $login,
		'user_pass'    => 'Sma-E2E-Fixture-#2026!',
		'user_email'   => $login . '@example.test',
		'display_name' => $display,
		'first_name'   => 'SMA',
		'last_name'    => 'E2E Settlement',
		'role'         => $role,
	) );
	if ( is_wp_error( $id ) ) {
		fwrite( STDERR, 'user seed failed: ' . $id->get_error_message() . "\n" );
		exit( 1 );
	}
	return get_user_by( 'id', $id );
}

function settle_enable_seller_role() {
	$option = get_option( 'synergy_representative_setting', array() );
	if ( ! is_array( $option ) ) {
		$option = array();
	}
	$entries = isset( $option['representative_permitted_admin_roles'] ) && is_array( $option['representative_permitted_admin_roles'] )
		? $option['representative_permitted_admin_roles'] : array();
	$has = false;
	foreach ( $entries as $entry ) {
		if ( ( is_array( $entry ) && isset( $entry['id'] ) && 'seller' === $entry['id'] ) || 'seller' === $entry ) {
			$has = true;
		}
	}
	if ( $has ) {
		return;
	}
	if ( false === get_option( '_sma_e2e_settlement_original_roles', false ) ) {
		update_option( '_sma_e2e_settlement_original_roles', $entries, false );
	}
	$entries[] = array( 'id' => 'seller', 'value' => 'Seller', 'must_use' => false, 'desc' => 'SMA E2E fixture temporary role' );
	$option['representative_permitted_admin_roles'] = $entries;
	update_option( 'synergy_representative_setting', $option, false );
}

function settle_restore_seller_role() {
	$original = get_option( '_sma_e2e_settlement_original_roles', false );
	if ( false === $original ) {
		return;
	}
	$option = get_option( 'synergy_representative_setting', array() );
	if ( ! is_array( $option ) ) {
		$option = array();
	}
	$option['representative_permitted_admin_roles'] = $original;
	update_option( 'synergy_representative_setting', $option, false );
	delete_option( '_sma_e2e_settlement_original_roles' );
}

function settle_setup() {
	settle_enable_seller_role();
	$admin_id = settle_admin_id();
	$vendor   = settle_ensure_user( 'sma_e2e_settle_vendor', 'SMA E2E Settlement Vendor', 'seller' );
	if ( ! user_can( $vendor->ID, 'synergyAgent' ) ) {
		$vendor->add_cap( 'synergyAgent' );
	}
	update_user_meta( $vendor->ID, 'dokan_enable_selling', 'yes' );
	$profile = get_user_meta( $vendor->ID, 'dokan_profile_settings', true );
	if ( ! is_array( $profile ) ) {
		$profile = array();
	}
	if ( empty( $profile['store_name'] ) ) {
		$profile['store_name'] = 'SMA E2E Settlement Store';
		update_user_meta( $vendor->ID, 'dokan_profile_settings', $profile );
	}
	$affiliate = settle_ensure_user( 'sma_e2e_settle_affiliate', 'SMA E2E Settlement Affiliate', 'subscriber' );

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

	$agreement_id = (int) get_option( '_sma_e2e_settlement_agreement', 0 );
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
		update_option( '_sma_e2e_settlement_agreement', $agreement_id, false );
	}

	$product_id = (int) get_option( '_sma_e2e_settlement_product', 0 );
	$product    = $product_id ? wc_get_product( $product_id ) : null;
	if ( ! $product ) {
		$product = new WC_Product_Simple();
		$product->set_name( 'SMA E2E Settlement Product' );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_regular_price( '100' );
		$product->set_price( '100' );
		$product_id = $product->save();
		update_option( '_sma_e2e_settlement_product', $product_id, false );
	}
	if ( (int) get_post_field( 'post_author', $product_id ) !== (int) $vendor->ID ) {
		wp_update_post( array( 'ID' => $product_id, 'post_author' => (int) $vendor->ID ) );
	}

	return array(
		'admin'      => $admin_id,
		'vendor'     => (int) $vendor->ID,
		'affiliate'  => (int) $affiliate->ID,
		'agreement'  => $agreement_id,
		'product'    => (int) $product_id,
	);
}

function settle_create_obligation( $ctx ) {
	$order = wc_create_order( array( 'customer_id' => $ctx['affiliate'] ) );
	$order->add_product( wc_get_product( $ctx['product'] ), 1 );
	$order->set_address( array(
		'first_name' => 'SMA',
		'last_name'  => 'E2E Settlement',
		'email'      => 'sma_e2e_settle_affiliate@example.test',
	), 'billing' );
	$order->calculate_totals();
	$order->update_status( 'completed', 'SMA E2E settlement fixture order' );
	$order_id = (int) $order->get_id();

	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	$ids     = $gateway->listCommissionIds( array( 'order' => $order_id ) );
	if ( empty( $ids ) ) {
		// Hooks may not have computed (e.g. request context): run the same
		// production services directly against the real gateway.
		$dispatcher = new \SMA\Core\Events\EventDispatcher();
		$attribution = new \SMA\Commercial\Attribution\AttributionService( $dispatcher, $gateway );
		$attribution->recordForOrder( $order_id );
		$commissions = new \SMA\Commercial\Attribution\CommissionService(
			$dispatcher,
			$gateway,
			new \SMA\Commercial\Attribution\CommissionCalculator()
		);
		$computed = $commissions->computeForOrder( $order_id );
		$ids      = $gateway->listCommissionIds( array( 'order' => $order_id ) );
	}
	if ( empty( $ids ) ) {
		fwrite( STDERR, "no commission obligation computed for order {$order_id}\n" );
		exit( 1 );
	}
	$obligation_id = (int) $ids[0];

	$orders = get_option( '_sma_e2e_settlement_orders', array() );
	if ( ! is_array( $orders ) ) {
		$orders = array();
	}
	$orders[] = $order_id;
	update_option( '_sma_e2e_settlement_orders', $orders, false );

	// Register through the real admin REST route (production wiring and
	// durable financial engine).
	wp_set_current_user( $ctx['admin'] );
	rest_get_server();
	$request = new WP_REST_Request( 'POST', '/sma-commercial/v1/commissions/register' );
	$request->set_param( 'obligation', $obligation_id );
	$response = rest_do_request( $request );
	$status   = $response->get_status();
	$data     = $response->get_data();
	if ( 200 !== $status ) {
		$existing = $gateway->readCommission( $obligation_id );
		if ( ! $existing || $existing['status'] !== \SMA\Commercial\Attribution\AttributionVocabulary::COMM_STATUS_REGISTERED ) {
			fwrite( STDERR, "register failed status={$status} data=" . json_encode( $data ) . "\n" );
			exit( 1 );
		}
	}
	$ob = $gateway->readCommission( $obligation_id );
	if ( ! $ob || $ob['status'] !== \SMA\Commercial\Attribution\AttributionVocabulary::COMM_STATUS_REGISTERED ) {
		fwrite( STDERR, 'obligation not registered: ' . json_encode( $ob ) . "\n" );
		exit( 1 );
	}

	update_option( '_sma_e2e_settlement_last_order', $order_id, false );
	update_option( '_sma_e2e_settlement_last_obligation', $obligation_id, false );

	return array( 'order' => $order_id, 'obligation' => $obligation_id, 'amount' => $ob['amount'], 'party' => $ob['party'] );
}

function settle_reset() {
	global $wpdb;
	$ctx = settle_setup();
	$orders = get_option( '_sma_e2e_settlement_orders', array() );
	$obligations = array();
	foreach ( (array) $orders as $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( $order ) {
			$order->delete( true );
		}
	}
	// Fixture-owned commercial records are hidden posts owned by the fixture
	// agreement / parties; remove batches, allocations, payments, obligations,
	// attributions, assignments and the agreement for the fixture agreement.
	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	$agreement = $ctx['agreement'] ? $gateway->readAgreement( $ctx['agreement'] ) : null;
	if ( $agreement ) {
		foreach ( array( 'batch', 'payment' ) as $kind ) {
			$filters = 'batch' === $kind ? array( 'beneficiary_type' => 'affiliate', 'beneficiary' => $ctx['affiliate'] ) : array( 'beneficiary_type' => 'affiliate', 'beneficiary' => $ctx['affiliate'] );
			$ids = 'batch' === $kind ? $gateway->listBatchIds( $filters ) : $gateway->listPaymentIds( array( 'beneficiary' => $ctx['affiliate'] ) );
			foreach ( $ids as $post_id ) {
				wp_delete_post( (int) $post_id, true );
			}
		}
		// Remove attributions/commissions for fixture orders.
		foreach ( (array) $orders as $order_id ) {
			foreach ( $gateway->listCommissionIds( array( 'order' => (int) $order_id ) ) as $id ) {
				wp_delete_post( (int) $id, true );
			}
			foreach ( $gateway->listAttributionIds( array( 'order' => (int) $order_id ) ) as $id ) {
				wp_delete_post( (int) $id, true );
			}
		}
		wp_delete_post( (int) $ctx['agreement'], true );
	}
	delete_option( '_sma_e2e_settlement_agreement' );
	delete_option( '_sma_e2e_settlement_orders' );
	delete_option( '_sma_e2e_settlement_last_order' );
	delete_option( '_sma_e2e_settlement_last_obligation' );
	delete_option( 'sma_commercial_payment_test_script' );
	if ( ! empty( $ctx['product'] ) ) {
		wp_delete_post( (int) $ctx['product'], true );
	}
	delete_option( '_sma_e2e_settlement_product' );
	settle_restore_seller_role();
	foreach ( array( 'sma_e2e_settle_affiliate', 'sma_e2e_settle_vendor' ) as $login ) {
		$u = get_user_by( 'login', $login );
		if ( $u ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( (int) $u->ID );
		}
	}
	echo "settlement_fixture_reset=1\n";
}

if ( 'reset' === $command ) {
	settle_reset();
	exit( 0 );
}

if ( 'set-outcome' === $command ) {
	$outcome = $argv[2] ?? 'clear';
	$map     = array(
		'success'  => \SMA\Commercial\Settlement\PaymentAdapterInterface::OUTCOME_SUCCESS,
		'failure'  => \SMA\Commercial\Settlement\PaymentAdapterInterface::OUTCOME_FAILURE,
		'pending'  => \SMA\Commercial\Settlement\PaymentAdapterInterface::OUTCOME_PENDING,
		'timeout'  => \SMA\Commercial\Settlement\PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR,
		'transport_error' => \SMA\Commercial\Settlement\PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR,
	);
	if ( 'clear' === $outcome || '' === $outcome ) {
		delete_option( 'sma_commercial_payment_test_script' );
	} else {
		update_option( 'sma_commercial_payment_test_script', isset( $map[ $outcome ] ) ? $map[ $outcome ] : $outcome, false );
	}
	echo 'payment_test_script=' . (string) get_option( 'sma_commercial_payment_test_script', '' ) . "\n";
	exit( 0 );
}

if ( 'set-callback-secret' === $command ) {
	$secret = 'sma-e2e-test-callback-secret';
	update_option( 'sma_commercial_payment_callback_secret', $secret, false );
	echo "callback_secret_set=1\n";
	exit( 0 );
}

$ctx = settle_setup();

if ( 'verify' === $command ) {
	global $wpdb;
	$batch_id = (int) ( $argv[2] ?? 0 );
	$gateway  = new \SMA\Commercial\Shared\CommercialGateway();
	$detail   = ( new \SMA\Commercial\Settlement\SettlementService( null, $gateway ) )->batchDetail( $batch_id );
	$payment  = $gateway->readPaymentByKey( \SMA\Commercial\Settlement\SettlementVocabulary::PAYMENT_KEY_PREFIX . $batch_id );
	$out      = array(
		'batch'       => $detail ? $detail['batch'] : null,
		'allocations' => $detail ? $detail['allocations'] : array(),
		'payment'     => $payment ? array(
			'state'          => $payment['state'],
			'attempts'       => $payment['attempts'],
			'providerRef'    => $payment['providerRef'],
			'financialSeq'   => $payment['financialSeq'],
			'history'        => $payment['history'],
			'reconciliation' => $payment['reconciliation'],
			'callbacks'      => $payment['callbacks'],
		) : null,
		'journal'     => (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->prefix}sma_financial_journal_entries WHERE memo LIKE %s",
			'%settlement_payout batch ' . $batch_id . ' %'
		) ),
	);
	echo json_encode( $out ) . "\n";
	exit( 0 );
}

if ( 'verify-key' === $command ) {
	$key     = (string) ( $argv[2] ?? '' );
	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	$ids     = $key !== '' ? $gateway->listBatchIds( array( 'idempotencyKey' => $key ) ) : array();
	echo json_encode( array( 'key' => $key, 'count' => count( $ids ), 'ids' => array_map( 'intval', $ids ) ) ) . "\n";
	exit( 0 );
}

if ( 'callback-payload' === $command ) {
	$payment_key = (string) ( $argv[2] ?? '' );
	$event       = (string) ( $argv[3] ?? ( 'e2e-cb-' . time() ) );
	$outcome     = (string) ( $argv[4] ?? \SMA\Commercial\Settlement\PaymentAdapterInterface::OUTCOME_SUCCESS );
	$secret      = (string) get_option( 'sma_commercial_payment_callback_secret', '' );
	$adapter     = new \SMA\Commercial\Settlement\TestPaymentAdapter( $secret );
	echo json_encode( array(
		'event'       => $event,
		'payment_key' => $payment_key,
		'outcome'     => $outcome,
		'signature'   => $adapter->signature( $event, $payment_key, $outcome ),
	) ) . "\n";
	exit( 0 );
}

if ( 'status' === $command ) {
	global $wpdb;
	echo 'vendor=' . $ctx['vendor'] . ' affiliate=' . $ctx['affiliate'] . ' agreement=' . $ctx['agreement'] . ' product=' . $ctx['product'] . "\n";
	echo 'last_order=' . (int) get_option( '_sma_e2e_settlement_last_order', 0 )
		. ' last_obligation=' . (int) get_option( '_sma_e2e_settlement_last_obligation', 0 ) . "\n";
	echo 'schema=' . get_option( 'sma_financial_schema_version', '' ) . "\n";
	exit( 0 );
}

if ( 'seed' === $command || 'new' === $command ) {
	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	if ( 'seed' === $command ) {
		$last = (int) get_option( '_sma_e2e_settlement_last_obligation', 0 );
		$ob   = $last ? $gateway->readCommission( $last ) : null;
		if ( $ob && $ob['status'] === \SMA\Commercial\Attribution\AttributionVocabulary::COMM_STATUS_REGISTERED ) {
			$eval = ( new \SMA\Commercial\Settlement\SettlementService( null, $gateway, static function () {
				return new \SMA\Core\Financial\Durable\FinancialWpDbAdapter();
			} ) )->evaluateObligation( $last );
			if ( ! empty( $eval['eligible'] ) ) {
				echo 'order=' . (int) get_option( '_sma_e2e_settlement_last_order', 0 )
					. ' obligation=' . $last . ' amount=' . $ob['amount'] . ' party=' . $ob['party'] . "\n";
				exit( 0 );
			}
		}
	}
	$created = settle_create_obligation( $ctx );
	echo 'order=' . $created['order'] . ' obligation=' . $created['obligation']
		. ' amount=' . $created['amount'] . ' party=' . $created['party'] . "\n";
	exit( 0 );
}

fwrite( STDERR, "unknown command: {$command}\n" );
exit( 1 );
