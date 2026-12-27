<?php
/**
 * Deterministic live E2E fixtures (mission remediation 2026-12-06; PD-05
 * mapped-representative fixture added 2026-12-07).
 *
 *   php tests/live/verification-fixture.php seed
 *   php tests/live/verification-fixture.php delete
 *   php tests/live/verification-fixture.php status
 *
 * Seeds the dedicated accounts the live suites need when the database has
 * no pending representative, no representative credentials and no Dokan
 * vendor mapped to a Representative:
 *
 *   sma_e2e_verif_rep      role representative, all doc statuses `submitted`
 *                          (spec 05 drives the approve dialog on this row)
 *   sma_e2e_portal_rep     role representative, doc statuses `approved`, NOT
 *                          mapped to any vendor (fail-closed portal denial)
 *   sma_e2e_portal_vendor  Dokan vendor (`seller` role + the standard Dokan
 *                          seller user meta: dokan_enable_selling and
 *                          dokan_profile_settings[store_name])
 *   sma_e2e_mapped_rep     role representative, doc statuses `approved`, and
 *                          ONE active `representatives` agreement whose
 *                          vendor is sma_e2e_portal_vendor. The agreement is
 *                          the supported CommercialGateway persistence record
 *                          (the same insert the RepresentativeAgreementService
 *                          uses); the commercial module option is deliberately
 *                          NOT enabled by this fixture.
 *
 * The first portal request by the mapped representative causes the approved
 * lifecycle to create the idempotent `provider:dokan:<vendor id>` Principal
 * (real product behavior). `delete` removes only what this fixture created:
 * the agreement post, that vendor's Principal row (+ its audit/admin rows),
 * the fixture users and the fixture product/orders. No other row is touched.
 *
 * Safety: only accounts whose login starts with `sma_e2e_` are created or
 * removed. `delete` removes only the accounts/records above.
 */

/**
 * Plugin: <root>/wp-content/plugins/synergy-multivendor-agents/tests/live.
 * WordPress root is five levels up from this file's directory.
 */
$root = dirname( __DIR__, 5 );
if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}
require $root . '/wp-load.php';

$command = $argv[1] ?? 'status';

const SMA_FIXTURE_AGREEMENT_OPTION = '_sma_e2e_fixture_agreement';
const SMA_FIXTURE_MARKETER_AGREEMENT_OPTION = '_sma_e2e_fixture_marketer_agreement';
const SMA_FIXTURE_AFFILIATE_AGREEMENT_OPTION = '_sma_e2e_fixture_affiliate_agreement';
const SMA_FIXTURE_DOCS_AGREEMENT_OPTION = '_sma_e2e_fixture_docs_agreement';

/**
 * @param string $login
 * @return WP_User|null
 */
function sma_fixture_user( $login ) {
	$user = get_user_by( 'login', $login );
	return $user ?: null;
}

/**
 * @param string $login
 * @param string $email_name
 * @param string $display
 * @return WP_User
 */
function sma_fixture_ensure( $login, $email_name, $display, $role = 'representative' ) {
	$user = sma_fixture_user( $login );
	if ( $user ) {
		return $user;
	}

	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => 'Sma-E2E-Fixture-#2026!',
			'user_email'   => $email_name . '@example.test',
			'display_name' => $display,
			'first_name'   => 'SMA',
			'last_name'    => 'E2E Fixture',
			'role'         => $role,
		)
	);

	if ( is_wp_error( $id ) ) {
		fwrite( STDERR, 'fixture seed failed: ' . $id->get_error_message() . "\n" );
		exit( 1 );
	}

	return get_user_by( 'id', $id );
}

/**
 * Dokan vendor through the standard Dokan 4.x user model (role `seller` +
 * seller meta). No Dokan file or option is modified.
 *
 * @return WP_User
 */
function sma_fixture_vendor() {
	$vendor = sma_fixture_ensure(
		'sma_e2e_portal_vendor',
		'sma_e2e_portal_vendor',
		'SMA E2E Vendor',
		'seller'
	);

	update_user_meta( $vendor->ID, 'dokan_enable_selling', 'yes' );

	$profile = get_user_meta( $vendor->ID, 'dokan_profile_settings', true );
	if ( ! is_array( $profile ) ) {
		$profile = array();
	}
	if ( empty( $profile['store_name'] ) ) {
		$profile['store_name'] = 'SMA E2E Vendor Store';
		update_user_meta( $vendor->ID, 'dokan_profile_settings', $profile );
	}

	return $vendor;
}

/**
 * One ACTIVE representatives agreement linking the vendor to the mapped
 * representative. Idempotent: an existing fixture agreement in the expected
 * state is reused.
 *
 * @param int $vendorId
 * @param int $partyId
 * @return int
 */
function sma_fixture_agreement(
	$vendorId,
	$partyId,
	$category = null,
	$option = SMA_FIXTURE_AGREEMENT_OPTION
) {
	$vendorId = (int) $vendorId;
	$partyId  = (int) $partyId;
	$category = $category ? (string) $category : \SMA\Commercial\Shared\AgreementVocabulary::CATEGORY_REPRESENTATIVES;

	$stored = (int) get_option( $option, 0 );
	if ( $stored > 0 ) {
		$post = get_post( $stored );
		if ( $post && class_exists( 'SMA\\Commercial\\Shared\\CommercialGateway' )
			&& \SMA\Commercial\Shared\CommercialGateway::AGREEMENT_POST_TYPE === $post->post_type ) {
			$agreement_vendor = (int) get_post_meta( $stored, \SMA\Commercial\Shared\CommercialGateway::META_VENDOR, true );
			$agreement_party  = (int) get_post_meta( $stored, \SMA\Commercial\Shared\CommercialGateway::META_PARTY, true );
			$agreement_status = (string) get_post_meta( $stored, \SMA\Commercial\Shared\CommercialGateway::META_STATUS, true );
			if ( $vendorId === $agreement_vendor && $partyId === $agreement_party && 'active' === $agreement_status ) {
				return $stored;
			}
			wp_delete_post( $stored, true );
		}
		delete_option( $option );
	}

	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	$id      = $gateway->insertAgreement(
		array(
			'category'    => $category,
			'vendor'      => $vendorId,
			'party'       => $partyId,
			'sponsor'     => 0,
			'sponsorType' => '',
			'status'      => \SMA\Commercial\Shared\AgreementVocabulary::STATUS_ACTIVE,
			'terms'       => array(),
			'validFrom'   => null,
			'validTo'     => null,
			'history'     => \SMA\Commercial\Shared\AgreementVocabulary::historyEntry(
				array(),
				1,
				time(),
				'created',
				\SMA\Commercial\Shared\AgreementVocabulary::STATUS_ACTIVE,
				$vendorId
			),
		)
	);

	if ( null === $id ) {
		fwrite( STDERR, "fixture agreement seed failed\n" );
		exit( 1 );
	}

	update_option( $option, (int) $id, false );

	return (int) $id;
}

function sma_fixture_client( $login, $display ) {
	$user = sma_fixture_user( $login );
	if ( ! $user ) {
		$id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => 'Sma-E2E-Fixture-#2026!',
				'user_email'   => $login . '@example.test',
				'display_name' => $display,
				'first_name'   => 'SMA',
				'last_name'    => 'E2E Client',
				'role'         => 'customer',
			)
		);
		if ( is_wp_error( $id ) ) {
			fwrite( STDERR, 'client fixture failed: ' . $id->get_error_message() . "\n" );
			exit( 1 );
		}
		$user = get_user_by( 'id', $id );
	}

	$order_id = (int) get_user_meta( $user->ID, '_sma_e2e_fixture_order', true );
	if ( $order_id && wc_get_order( $order_id ) ) {
		return array( $user, $order_id );
	}

	$product_id = (int) get_option( '_sma_e2e_fixture_product', 0 );
	if ( ! $product_id || ! wc_get_product( $product_id ) ) {
		$product = new WC_Product_Simple();
		$product->set_name( 'SMA E2E Fixture Product' );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_regular_price( '10' );
		$product->set_price( '10' );
		$product_id = $product->save();
		update_option( '_sma_e2e_fixture_product', $product_id, false );
	}

	$order = wc_create_order( array( 'customer_id' => $user->ID ) );
	$order->add_product( wc_get_product( $product_id ), 1 );
	$order->set_address(
		array(
			'first_name' => 'SMA',
			'last_name'  => 'E2E Client',
			'email'      => $login . '@example.test',
		),
		'billing'
	);
	$order->calculate_totals();
	$order->update_status( 'completed', 'SMA E2E fixture order' );
	update_user_meta( $user->ID, '_sma_e2e_fixture_order', $order->get_id() );

	return array( $user, $order->get_id() );
}

/**
 * Removes ONLY the fixture-owned withdrawal test records and the fixture
 * commission product/order/category setting. Never touches any other
 * withdrawal record or historical financial data.
 *
 * @return void
 */
function sma_fixture_withdraw_cleanup() {
	$mapped = sma_fixture_user( 'sma_e2e_mapped_rep' );
	if ( $mapped ) {
		$posts = get_posts(
			array(
				'post_type'      => 'rep_withdraw_type',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'meta_query'     => array(
					array(
						'key'     => 'representative_withdraw_user',
						'value'   => (int) $mapped->ID,
						'compare' => '=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		foreach ( (array) $posts as $wd_post ) {
			$desc = (string) get_post_meta( $wd_post->ID, 'representative_withdraw_description', true );
			if ( strpos( $desc, 'SMA E2E withdraw' ) === 0 ) {
				wp_delete_post( $wd_post->ID, true );
			}
		}
		$wd_order_id = (int) get_user_meta( $mapped->ID, '_sma_e2e_withdraw_order', true );
		if ( $wd_order_id ) {
			$wd_order = wc_get_order( $wd_order_id );
			if ( $wd_order ) {
				$wd_order->delete( true );
			}
			delete_user_meta( $mapped->ID, '_sma_e2e_withdraw_order' );
		}
	}
	$wd_product_id = (int) get_option( '_sma_e2e_withdraw_product', 0 );
	if ( $wd_product_id ) {
		wp_delete_post( $wd_product_id, true );
		delete_option( '_sma_e2e_withdraw_product' );
	}
	$wd_term_id = (int) get_option( '_sma_e2e_withdraw_term', 0 );
	if ( $wd_term_id ) {
		$wd_settings = get_option( 'representative-product-settings', array() );
		if ( is_array( $wd_settings ) && isset( $wd_settings[ $wd_term_id ] ) ) {
			unset( $wd_settings[ $wd_term_id ] );
			update_option( 'representative-product-settings', $wd_settings );
		}
		wp_delete_term( $wd_term_id, 'product_cat' );
		delete_option( '_sma_e2e_withdraw_term' );
	}
}

/**
 * Gives mapped_rep a deterministic withdrawable balance (100) through the
 * existing commission calculation: one completed order of a fixture product
 * in a fixture category with a fixed 100 commission setting.
 *
 * @param WP_User $rep Fixture representative.
 * @return float Withdrawable amount after setup.
 */
function sma_fixture_withdraw_commission( $rep ) {
	$admin = get_user_by( 'login', 'sma_e2e_admin' );
	if ( ! $admin || ! $rep ) {
		return 0.0;
	}
	$term    = term_exists( 'sma-e2e-withdraw', 'product_cat' );
	if ( ! $term ) {
		$term = wp_insert_term( 'SMA E2E Withdraw', 'product_cat', array( 'slug' => 'sma-e2e-withdraw' ) );
	}
	if ( is_wp_error( $term ) || ! $term ) {
		return 0.0;
	}
	$term_id = is_array( $term ) ? (int) $term['term_id'] : (int) $term;
	update_option( '_sma_e2e_withdraw_term', $term_id, false );

	$settings = get_option( 'representative-product-settings', array() );
	if ( ! is_array( $settings ) ) {
		$settings = array();
	}
	$settings[ $term_id ] = array( 'group' => $term_id, 'type' => 'fixed', 'amount' => 100, 'min' => 0 );
	update_option( 'representative-product-settings', $settings );

	$product_id = wp_insert_post(
		array(
			'post_type'   => 'product',
			'post_status' => 'publish',
			'post_title'  => 'SMA E2E Withdraw Product',
			'post_author' => (int) $admin->ID,
		)
	);
	if ( is_wp_error( $product_id ) || ! $product_id ) {
		return 0.0;
	}
	wp_set_object_terms( $product_id, array( $term_id ), 'product_cat' );
	$product = wc_get_product( $product_id );
	if ( $product ) {
		$product->set_regular_price( '10' );
		$product->set_price( '10' );
		$product->set_catalog_visibility( 'hidden' );
		$product->save();
	}
	update_option( '_sma_e2e_withdraw_product', $product_id, false );

	$order = wc_create_order( array( 'customer_id' => (int) $rep->ID ) );
	$order->add_product( wc_get_product( $product_id ), 1 );
	$order->set_address(
		array(
			'first_name' => 'SMA',
			'last_name'  => 'E2E Withdraw',
			'email'      => 'sma_e2e_mapped_rep@example.test',
		),
		'billing'
	);
	$order->calculate_totals();
	$order->update_status( 'completed', 'SMA E2E withdraw balance fixture' );
	update_user_meta( $rep->ID, '_sma_e2e_withdraw_order', $order->get_id() );

	return function_exists( 'get_representative_withdrawable_remain' ) ? (float) get_representative_withdrawable_remain( $rep->ID ) : 0.0;
}

function sma_fixture_seed() {
	$verif = sma_fixture_ensure( 'sma_e2e_verif_rep', 'sma_e2e_verif_rep', 'SMA E2E Verification Rep' );
	foreach ( array( 'personal', 'address', 'id', 'company' ) as $kind ) {
		update_user_meta( $verif->ID, 'representative_' . $kind . '_verify_status', 'submitted' );
	}

	$portal = sma_fixture_ensure( 'sma_e2e_portal_rep', 'sma_e2e_portal_rep', 'SMA E2E Portal Rep' );
	foreach ( array( 'personal', 'address', 'id', 'company' ) as $kind ) {
		update_user_meta( $portal->ID, 'representative_' . $kind . '_verify_status', 'approved' );
	}

	$vendor  = sma_fixture_vendor();
	$mapped  = sma_fixture_ensure( 'sma_e2e_mapped_rep', 'sma_e2e_mapped_rep', 'SMA E2E Mapped Rep' );
	foreach ( array( 'personal', 'address', 'id', 'company' ) as $kind ) {
		update_user_meta( $mapped->ID, 'representative_' . $kind . '_verify_status', 'approved' );
	}
	$agreement_id = sma_fixture_agreement( $vendor->ID, $mapped->ID );
	/* Product audit 2026-12-16: mapped_rep is withdraw-enabled so the
	 * read-only legacy spec (31) can verify the full four-link legacy set
	 * and the withdraw request form. No submit is performed. */
	update_user_meta( $mapped->ID, 'synergy_enable_selling', 'yes' );
	/* Legacy withdraw retirement mission (2026-12-17): mapped_rep gets a
	 * fixture-owned withdrawable balance so the portal withdrawal workflow
	 * (submit, admin reject/approve, Representative sees status and reason)
	 * can be exercised in the browser. Test records use the description
	 * prefix 'SMA E2E withdraw' and are reset here / removed on delete. */
	sma_fixture_withdraw_cleanup();
	$wd_balance = sma_fixture_withdraw_commission( $mapped );
	echo 'mapped_rep_withdrawable=' . $wd_balance . "\n";

	/* Administrator UI edit fixture (product audit 2026-12-16): a plain
	 * representative row the admin edit dialog can change without touching
	 * any other fixture account. */
	$edit_rep = sma_fixture_ensure( 'sma_e2e_edit_rep', 'sma_e2e_edit_rep', 'SMA E2E Edit Rep' );
	foreach ( array( 'personal', 'address', 'id', 'company' ) as $kind ) {
		update_user_meta( $edit_rep->ID, 'representative_' . $kind . '_verify_status', 'approved' );
	}

	/* Portal verification-document fixture (Phase 9 acceptance readiness):
	 * a mapped Representative with NO submitted documents, so spec 37 can
	 * submit personal + address documents through the portal, review them as
	 * the administrator and observe the decision. State is reset with
	 * `reset-docs` at the start of that spec. */
	$docs_rep = sma_fixture_ensure( 'sma_e2e_docs_rep', 'sma_e2e_docs_rep', 'SMA E2E Docs Rep' );
	$docs_agreement_id = sma_fixture_agreement(
		$vendor->ID,
		$docs_rep->ID,
		null,
		SMA_FIXTURE_DOCS_AGREEMENT_OPTION
	);
	echo 'docs_rep_id=' . $docs_rep->ID . ' agreement=' . $docs_agreement_id . "\n";

	/* Marketer portal fixture (AUD-11): an ACTIVE marketer profile supervised
	 * by the mapped representative, plus one active marketers agreement with
	 * the same vendor. No WP role is granted to the marketer account. */
	$marketer = sma_fixture_ensure( 'sma_e2e_marketer', 'sma_e2e_marketer', 'SMA E2E Marketer', 'subscriber' );
	update_user_meta(
		$marketer->ID,
		\SMA\Commercial\Shared\CommercialGateway::META_MARKETER,
		array(
			'status' => \SMA\Commercial\Shared\AgreementVocabulary::ENROLLMENT_ACTIVE,
			'parent' => (int) $mapped->ID,
		)
	);
	$marketer_agreement_id = sma_fixture_agreement(
		$vendor->ID,
		$marketer->ID,
		\SMA\Commercial\Shared\AgreementVocabulary::CATEGORY_MARKETERS,
		SMA_FIXTURE_MARKETER_AGREEMENT_OPTION
	);

	/* Affiliate portal fixture (User Guide addendum / AUD-11): an ACTIVE
	 * affiliate enrollment with one active affiliates agreement with the same
	 * vendor. No WP role is granted to the affiliate account. */
	$affiliate = sma_fixture_ensure( 'sma_e2e_affiliate', 'sma_e2e_affiliate', 'SMA E2E Affiliate', 'subscriber' );
	update_user_meta(
		$affiliate->ID,
		\SMA\Commercial\Shared\CommercialGateway::META_AFFILIATE,
		array(
			'category'    => \SMA\Commercial\Shared\AgreementVocabulary::CATEGORY_AFFILIATES,
			'status'      => \SMA\Commercial\Shared\AgreementVocabulary::ENROLLMENT_ACTIVE,
			'enrolled_at' => time(),
			'updated_at'  => time(),
			'history'     => array(),
		)
	);
	$affiliate_agreement_id = sma_fixture_agreement(
		$vendor->ID,
		$affiliate->ID,
		\SMA\Commercial\Shared\AgreementVocabulary::CATEGORY_AFFILIATES,
		SMA_FIXTURE_AFFILIATE_AGREEMENT_OPTION
	);

	list( $client_a, $order_a ) = sma_fixture_client( 'sma_e2e_client_a', 'SMA E2E Client A' );
	list( $client_b, $order_b ) = sma_fixture_client( 'sma_e2e_client_b', 'SMA E2E Client B' );

	/* Business Manager fixture (gap-closure mission): a non-administrator
	 * subscriber explicitly bound to the vendor Principal. The binding is the
	 * durable option store, resolved per request. */
	$manager = sma_fixture_ensure( 'sma_e2e_manager', 'sma_e2e_manager', 'SMA E2E Business Manager', 'subscriber' );
	$fixture_admin = get_user_by( 'login', 'sma_e2e_admin' );
	$fixture_admin_id = $fixture_admin ? (int) $fixture_admin->ID : 0;
	$manager_key = 'provider:dokan:' . (int) $vendor->ID;
	$bound = ( new \SMA\Core\Principal\PrincipalManagerService() )->assign( $manager_key, (int) $manager->ID, $fixture_admin_id, 'e2e fixture' );
	if ( empty( $bound['ok'] ) ) {
		echo 'manager_bind_error=' . $bound['reason'] . "\n";
	}

	echo 'edit_rep_id=' . $edit_rep->ID . "\n";
	echo 'verif_rep_id=' . $verif->ID . "\n";
	echo 'portal_rep_id=' . $portal->ID . "\n";
	echo 'vendor_id=' . $vendor->ID . "\n";
	echo 'mapped_rep_id=' . $mapped->ID . ' agreement=' . $agreement_id . "\n";
	echo 'marketer_id=' . $marketer->ID . ' agreement=' . $marketer_agreement_id . "\n";
	echo 'affiliate_id=' . $affiliate->ID . ' agreement=' . $affiliate_agreement_id . "\n";
	echo 'client_a_id=' . $client_a->ID . ' order=' . $order_a . "\n";
	echo 'client_b_id=' . $client_b->ID . ' order=' . $order_b . "\n";
	echo 'manager_id=' . $manager->ID . ' principal=' . $manager_key . "\n";
}

/**
 * Removes the Principal row a real portal request created for the fixture
 * vendor (the lifecycle has no delete API), plus its audit/admin rows.
 *
 * @param int $vendorId
 * @return void
 */
function sma_fixture_delete_principal( $vendorId ) {
	global $wpdb;

	$vendorId = (int) $vendorId;
	if ( $vendorId < 1 ) {
		return;
	}

	$principals = $wpdb->prefix . 'sma_principals';
	$principal_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT id FROM {$principals} WHERE provider = %s AND provider_vendor_id = %d",
			'dokan',
			$vendorId
		)
	);

	foreach ( (array) $principal_ids as $principal_id ) {
		$principal_id = (int) $principal_id;
		if ( $principal_id < 1 ) {
			continue;
		}
		$wpdb->delete( $wpdb->prefix . 'sma_principal_audit', array( 'principal_id' => $principal_id ) );
		$wpdb->delete( $wpdb->prefix . 'sma_principal_admins', array( 'principal_id' => $principal_id ) );
		$wpdb->delete( $principals, array( 'id' => $principal_id ) );
	}
}

function sma_fixture_delete() {
	require_once ABSPATH . 'wp-admin/includes/user.php';

	$vendor = sma_fixture_user( 'sma_e2e_portal_vendor' );

	foreach ( array( SMA_FIXTURE_AGREEMENT_OPTION, SMA_FIXTURE_MARKETER_AGREEMENT_OPTION, SMA_FIXTURE_AFFILIATE_AGREEMENT_OPTION, SMA_FIXTURE_DOCS_AGREEMENT_OPTION ) as $agreement_option ) {
		$agreement_id = (int) get_option( $agreement_option, 0 );
		if ( $agreement_id > 0 ) {
			if ( get_post( $agreement_id ) ) {
				wp_delete_post( $agreement_id, true );
			}
			delete_option( $agreement_option );
		}
	}

	if ( $vendor ) {
		$manager = sma_fixture_user( 'sma_e2e_manager' );
		if ( $manager ) {
			( new \SMA\Core\Principal\PrincipalManagerService() )->revoke( 'provider:dokan:' . (int) $vendor->ID, (int) $manager->ID, 0, 'e2e cleanup' );
			$rows = get_option( \SMA\Core\Principal\PrincipalEscalationService::OPTION, array() );
			if ( is_array( $rows ) ) {
				$kept = array();
				foreach ( $rows as $row ) {
					if ( isset( $row['user_id'] ) && (int) $row['user_id'] === (int) $manager->ID ) {
						continue;
					}
					$kept[] = $row;
				}
				update_option( \SMA\Core\Principal\PrincipalEscalationService::OPTION, $kept, false );
			}
		}
		sma_fixture_delete_principal( $vendor->ID );
	}

	sma_fixture_withdraw_cleanup();

	$deleted = array();
	$logins = array( 'sma_e2e_verif_rep', 'sma_e2e_portal_rep', 'sma_e2e_mapped_rep', 'sma_e2e_portal_vendor', 'sma_e2e_marketer', 'sma_e2e_affiliate', 'sma_e2e_client_a', 'sma_e2e_client_b', 'sma_e2e_manager', 'sma_e2e_edit_rep', 'sma_e2e_docs_rep' );
	/* Users created through the administrator UI during E2E runs use the
	 * reserved `sma_e2e_ui_` login prefix and are removed here too. */
	$ui_users = get_users( array( 'search' => 'sma_e2e_ui_*', 'search_columns' => array( 'user_login' ), 'fields' => 'all' ) );
	foreach ( (array) $ui_users as $ui_user ) {
		if ( $ui_user instanceof WP_User && strpos( $ui_user->user_login, 'sma_e2e_ui_' ) === 0 ) {
			$logins[] = $ui_user->user_login;
		}
	}
	foreach ( $logins as $login ) {
		$user = sma_fixture_user( $login );
		if ( ! $user ) {
			continue;
		}
		$order_id = (int) get_user_meta( $user->ID, '_sma_e2e_fixture_order', true );
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		if ( wp_delete_user( $user->ID ) ) {
			$deleted[] = $login . '#' . $user->ID;
		}
	}

	$product_id = (int) get_option( '_sma_e2e_fixture_product', 0 );
	if ( $product_id && wc_get_product( $product_id ) ) {
		wp_delete_post( $product_id, true );
		delete_option( '_sma_e2e_fixture_product' );
	}
	echo 'deleted=' . implode( ',', $deleted ) . "\n";
}

/**
 * Resets ONLY the portal verification-document fixture: removes its stored
 * info records, uploaded files and verify statuses. No other account is
 * touched.
 *
 * @return void
 */
function sma_fixture_reset_docs() {
	$user = sma_fixture_user( 'sma_e2e_docs_rep' );
	if ( ! $user ) {
		echo "docs_rep=absent\n";
		return;
	}
	foreach ( array( 'representative_personal_info', 'representative_address_info' ) as $key ) {
		$info = get_user_meta( $user->ID, $key, true );
		if ( is_array( $info ) && isset( $info['files'] ) && is_array( $info['files'] ) ) {
			foreach ( $info['files'] as $doc ) {
				if ( is_array( $doc ) && ! empty( $doc['file'] ) && is_string( $doc['file'] ) && is_file( $doc['file'] ) ) {
					@unlink( $doc['file'] );
				}
			}
		}
		delete_user_meta( $user->ID, $key );
	}
	delete_user_meta( $user->ID, 'representative_personal_verify_status' );
	delete_user_meta( $user->ID, 'representative_address_verify_status' );
	update_user_meta( $user->ID, 'synergy_enable_selling', 'yes' );
	echo 'docs_reset=1' . "\n";
}

switch ( $command ) {
	case 'seed':
		sma_fixture_seed();
		break;
	case 'reset-docs':
		sma_fixture_reset_docs();
		break;
	case 'delete':
		sma_fixture_delete();
		break;
	default:
		foreach ( array( 'sma_e2e_verif_rep', 'sma_e2e_portal_rep', 'sma_e2e_mapped_rep', 'sma_e2e_portal_vendor', 'sma_e2e_marketer', 'sma_e2e_affiliate', 'sma_e2e_client_a', 'sma_e2e_client_b', 'sma_e2e_manager' ) as $login ) {
			$user = sma_fixture_user( $login );
			if ( ! $user ) {
				echo $login . '=absent' . "\n";
				continue;
			}
			echo $login . '=' . $user->ID
				. ' role=' . implode( ',', $user->roles )
				. ' personal=' . get_user_meta( $user->ID, 'representative_personal_verify_status', true )
				. "\n";
		}
		echo 'agreement=' . (int) get_option( SMA_FIXTURE_AGREEMENT_OPTION, 0 ) . "\n";
}
