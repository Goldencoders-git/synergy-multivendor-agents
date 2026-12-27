<?php
/**
 * Representative onboarding test helper (Phase 9 acceptance readiness).
 *
 *   php tests/live/onboarding-fixture.php reset
 *       Deletes ONLY the `sma_e2e_invited_rep` test account (plus any
 *       agreement records created for it by the onboarding browser spec).
 *
 *   php tests/live/onboarding-fixture.php link <login>
 *       Prints the standard WordPress password-set URL for an invited
 *       account. This reads the WordPress activation key the same way the
 *       standard invitation email link does; it does NOT set or reveal a
 *       password. Used by the browser spec to open the real WordPress
 *       password-set page.
 *
 * No password is ever generated, assigned or printed here.
 */

$root = dirname( __DIR__, 5 );
if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}
require $root . '/wp-load.php';

$command = $argv[1] ?? 'status';

const SMA_ONBOARD_LOGIN = 'sma_e2e_invited_rep';

if ( 'reset' === $command ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$user = get_user_by( 'login', SMA_ONBOARD_LOGIN );
	if ( $user ) {
		$agreements = get_posts(
			array(
				'post_type'      => 'sma_agreement_type',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => 'sma_agree_party',
				'meta_value'     => (int) $user->ID,
			)
		);
		foreach ( $agreements as $agreement_id ) {
			wp_delete_post( (int) $agreement_id, true );
		}
		wp_delete_user( (int) $user->ID );
		echo "invited_rep=deleted\n";
	} else {
		echo "invited_rep=absent\n";
	}
	exit( 0 );
}

if ( 'link' === $command ) {
	$login = isset( $argv[2] ) ? (string) $argv[2] : SMA_ONBOARD_LOGIN;
	$user  = get_user_by( 'login', $login );
	if ( ! $user ) {
		fwrite( STDERR, "user not found\n" );
		exit( 1 );
	}
	$key = get_password_reset_key( $user );
	if ( is_wp_error( $key ) ) {
		fwrite( STDERR, 'reset key error: ' . $key->get_error_code() . "\n" );
		exit( 1 );
	}
	echo network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user->user_login ), 'login' ) . "\n";
	exit( 0 );
}

$user = get_user_by( 'login', SMA_ONBOARD_LOGIN );
echo 'invited_rep=' . ( $user ? $user->ID : 'absent' ) . "\n";
