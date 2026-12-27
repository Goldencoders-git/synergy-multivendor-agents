<?php
/**
 * Deterministic live lifecycle fixture (WP10-2, R-07).
 *
 *   php tests/live/lifecycle-fixture.php seed
 *   php tests/live/lifecycle-fixture.php inspect <user-id>
 *   php tests/live/lifecycle-fixture.php reset
 *
 * Creates ONLY fixture-owned, isolated accounts for the Marketer / Affiliate
 * pending + terminated enrollment coverage:
 *   sma_e2e_life_mkt   subscriber, enrolled Marketer (active), parent =
 *                      the existing sma_e2e_mapped_rep representative
 *   sma_e2e_life_aff   subscriber, enrolled Affiliate (active)
 *
 * Enrollment uses the real product services (MarketerEnrollmentService /
 * AffiliateEnrollmentService) as the administrator. No pre-existing account
 * is modified. `reset` deletes ONLY those two fixture accounts.
 */

$root = dirname( __DIR__, 5 );
if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}
require $root . '/wp-load.php';

$command = $argv[1] ?? 'status';

function life_admin_id() {
	$admin = get_user_by( 'login', 'sma_e2e_admin' );
	if ( ! $admin ) {
		fwrite( STDERR, "sma_e2e_admin not found\n" );
		exit( 1 );
	}
	return (int) $admin->ID;
}

function life_ensure_user( $login, $display, $role ) {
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
		'last_name'    => 'E2E Lifecycle',
		'role'         => $role,
	) );
	if ( is_wp_error( $id ) ) {
		fwrite( STDERR, 'user seed failed: ' . $id->get_error_message() . "\n" );
		exit( 1 );
	}
	return get_user_by( 'id', $id );
}

function life_seed() {
	$admin_id   = life_admin_id();
	$gateway    = new \SMA\Commercial\Shared\CommercialGateway();
	$dispatcher = new \SMA\Core\Events\EventDispatcher();

	$marketer = life_ensure_user( 'sma_e2e_life_mkt', 'SMA E2E Lifecycle Marketer', 'subscriber' );
	$mkt_service = new \SMA\Commercial\Marketers\MarketerEnrollmentService( $dispatcher, $gateway );
	if ( $gateway->enrollmentProfile( $marketer->ID, \SMA\Commercial\Shared\CommercialGateway::META_MARKETER ) === null ) {
		$res = $mkt_service->enroll( $admin_id, (int) $marketer->ID, \SMA\Commercial\Shared\AgreementVocabulary::ENROLLMENT_ACTIVE );
		if ( ! $res->isSuccess() ) {
			fwrite( STDERR, 'marketer enroll failed: ' . $res->code() . ' ' . $res->detail() . "\n" );
			exit( 1 );
		}
	}
	$rep = get_user_by( 'login', 'sma_e2e_mapped_rep' );
	$profile = $gateway->enrollmentProfile( $marketer->ID, \SMA\Commercial\Shared\CommercialGateway::META_MARKETER );
	if ( $rep && is_array( $profile ) && (int) ( $profile['parent'] ?? 0 ) !== (int) $rep->ID ) {
		$res = $mkt_service->setParent( $admin_id, (int) $marketer->ID, (int) $rep->ID );
		if ( ! $res->isSuccess() ) {
			fwrite( STDERR, 'marketer parent failed: ' . $res->code() . ' ' . $res->detail() . "\n" );
			exit( 1 );
		}
	}

	$affiliate = life_ensure_user( 'sma_e2e_life_aff', 'SMA E2E Lifecycle Affiliate', 'subscriber' );
	$aff_service = new \SMA\Commercial\Affiliates\AffiliateEnrollmentService( $dispatcher, $gateway );
	if ( $gateway->enrollmentProfile( $affiliate->ID, \SMA\Commercial\Shared\CommercialGateway::META_AFFILIATE ) === null ) {
		$res = $aff_service->enroll( $admin_id, (int) $affiliate->ID, \SMA\Commercial\Shared\AgreementVocabulary::ENROLLMENT_ACTIVE );
		if ( ! $res->isSuccess() ) {
			fwrite( STDERR, 'affiliate enroll failed: ' . $res->code() . ' ' . $res->detail() . "\n" );
			exit( 1 );
		}
	}

	// Affiliate portal identity needs a resolved Principal; the existing
	// fixture vendor (sma_e2e_portal_vendor, created by verification-fixture)
	// owns the Dokan principal. Create ONE fixture-owned active affiliates
	// agreement so the Affiliate resolves through the real product path.
	// The vendor account itself is never modified.
	$vendor = get_user_by( 'login', 'sma_e2e_portal_vendor' );
	if ( $vendor ) {
		$stored = (int) get_option( '_sma_e2e_life_aff_agreement', 0 );
		$valid  = false;
		if ( $stored > 0 ) {
			$post = get_post( $stored );
			if ( $post && \SMA\Commercial\Shared\CommercialGateway::AGREEMENT_POST_TYPE === $post->post_type
				&& 'active' === (string) get_post_meta( $stored, \SMA\Commercial\Shared\CommercialGateway::META_STATUS, true ) ) {
				$valid = true;
			}
		}
		if ( ! $valid ) {
			$aid = $gateway->insertAgreement( array(
				'category'    => \SMA\Commercial\Shared\AgreementVocabulary::CATEGORY_AFFILIATES,
				'vendor'      => (int) $vendor->ID,
				'party'       => (int) $affiliate->ID,
				'sponsor'     => 0,
				'sponsorType' => '',
				'status'      => \SMA\Commercial\Shared\AgreementVocabulary::STATUS_ACTIVE,
				'terms'       => array(),
				'validFrom'   => null,
				'validTo'     => null,
				'history'     => \SMA\Commercial\Shared\AgreementVocabulary::historyEntry(
					array(), 1, time(), 'created', \SMA\Commercial\Shared\AgreementVocabulary::STATUS_ACTIVE, (int) $admin_id
				),
			) );
			if ( null === $aid ) {
				fwrite( STDERR, "affiliate agreement seed failed\n" );
				exit( 1 );
			}
			update_option( '_sma_e2e_life_aff_agreement', (int) $aid, false );
		}
	}

	return array(
		'admin'     => $admin_id,
		'marketer'  => array( 'id' => (int) $marketer->ID, 'login' => $marketer->user_login ),
		'affiliate' => array( 'id' => (int) $affiliate->ID, 'login' => $affiliate->user_login ),
	);
}

if ( 'reset' === $command ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( array( 'sma_e2e_life_mkt', 'sma_e2e_life_aff' ) as $login ) {
		$u = get_user_by( 'login', $login );
		if ( $u ) {
			wp_delete_user( (int) $u->ID );
		}
	}
	$agreement = (int) get_option( '_sma_e2e_life_aff_agreement', 0 );
	if ( $agreement > 0 ) {
		if ( get_post( $agreement ) ) {
			wp_delete_post( $agreement, true );
		}
		delete_option( '_sma_e2e_life_aff_agreement' );
	}
	echo "lifecycle_fixture_reset=1\n";
	exit( 0 );
}

$ctx = life_seed();

if ( 'seed' === $command ) {
	echo json_encode( $ctx ) . "\n";
	exit( 0 );
}

if ( 'inspect' === $command ) {
	$user_id = (int) ( $argv[2] ?? 0 );
	$user    = $user_id ? get_user_by( 'id', $user_id ) : null;
	if ( ! $user ) {
		fwrite( STDERR, "unknown user {$user_id}\n" );
		exit( 1 );
	}
	$gateway = new \SMA\Commercial\Shared\CommercialGateway();
	echo json_encode( array(
		'user_id'   => (int) $user->ID,
		'login'     => $user->user_login,
		'marketer'  => $gateway->enrollmentProfile( (int) $user->ID, \SMA\Commercial\Shared\CommercialGateway::META_MARKETER ),
		'affiliate' => $gateway->enrollmentProfile( (int) $user->ID, \SMA\Commercial\Shared\CommercialGateway::META_AFFILIATE ),
	) ) . "\n";
	exit( 0 );
}

fwrite( STDERR, "unknown command: {$command}\n" );
exit( 1 );
