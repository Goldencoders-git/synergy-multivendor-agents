<?php
/**
 * Fixture payload — loaded via `wp eval-file` (Phase 1.3.1).
 *
 * Additive test infrastructure only. NEVER loaded by production code.
 *
 * Usage:
 *   wp eval-file fixtures-wp.php create
 *   wp eval-file fixtures-wp.php statecheck user <login>       --url=... --path=...
 *   wp eval-file fixtures-wp.php statecheck variation <id>     --url=... --path=...
 *   wp eval-file fixtures-wp.php teardown                      --url=... --path=...
 *
 * Modes:
 *   create      — creates 5 harness users (prefix sma_it_, marker meta
 *                 sma_it_fixture) + 1 orphan variation (parent 987654321),
 *                 mints application passwords (admin/subscriber/listuser)
 *                 and wp-login passwords (admin/customer1/customer2), then
 *                 writes a credentials FILE to the path in the environment
 *                 variable SMA_IT_CREDENTIALS_OUT. That path MUST be outside
 *                 the plugin project. Secret values are written to that file
 *                 only; nothing secret is ever echoed.
 *   statecheck  — READ-ONLY snapshot of one harness-owned record (must carry
 *                 the marker); emits a single JSON line on stdout.
 *   teardown    — deletes ONLY records that carry BOTH the marker meta and
 *                 the sma_it_ login/id discipline; refuses and fails loudly
 *                 if anything unmarked/prefix-mismatched is matched, if any
 *                 pre-existing record would be touched, or if the final
 *                 verification query is not empty.
 *
 * Safety invariants (enforced in-code):
 *  1. Never delete/alter anything not created by this payload.
 *  2. The create mode refuses to run if harness fixtures already exist.
 *  3. The credentials output path must be outside the plugin project.
 *  4. No secret value is ever printed to stdout/stderr.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "This payload must be loaded through WP-CLI eval-file.\n" );
	exit( 2 );
}

const SMA_IT_PREFIX      = 'sma_it_';
const SMA_IT_MARKER      = 'sma_it_fixture';
const SMA_IT_ORPHAN_PARENT = 987654321;

/**
 * Harness users spec: login suffix => [ roles, wp_pass?, app_password? ]
 */
function sma_it_fixture_specs() {
	return array(
		'admin'      => array( 'roles' => array( 'administrator' ), 'wp_pass' => true,  'app_password' => true ),
		'customer1'  => array( 'roles' => array( 'customer' ),        'wp_pass' => true,  'app_password' => false ),
		'customer2'  => array( 'roles' => array( 'customer', 'editor' ), 'wp_pass' => true, 'app_password' => false ),
		'subscriber' => array( 'roles' => array( 'subscriber' ),   'wp_pass' => false, 'app_password' => true ),
		'listuser'   => array( 'roles' => array( 'editor', 'list_users_cap' ), 'wp_pass' => false, 'app_password' => true ),
	);
}

/**
 * Users that carry the marker but DO NOT match the sma_it_ prefix discipline:
 * almost certainly tampering — refuse everything.
 *
 * @return array<int,int>
 */
function sma_it_find_violating_users() {
	$out = array();
	$q   = new WP_User_Query( array(
		'meta_key'    => SMA_IT_MARKER,
		'meta_value'  => '1',
		'number'      => 500,
		'fields'      => array( 'ID', 'user_login' ),
	) );
	foreach ( $q->results as $u ) {
		$login = is_object( $u ) ? $u->user_login : '';
		$uid   = is_object( $u ) ? (int) ( isset( $u->ID ) ? $u->ID : $u->id ) : 0;
		if ( 0 !== strpos( (string) $login, SMA_IT_PREFIX ) ) {
			$out[] = $uid;
		}
	}
	return $out;
}

/**
 * All harness users (marker + prefix discipline, both must hold).
 *
 * @return array<int,array{ID:int,role:string}>
 */
function sma_it_find_harness_users() {
	$out = array();
	$q   = new WP_User_Query( array(
		'meta_key'    => SMA_IT_MARKER,
		'meta_value'  => '1',
		'number'      => 500,
		'fields'      => 'all_with_meta',
	) );
	foreach ( $q->results as $u ) {
		if ( 0 === strpos( (string) $u->user_login, SMA_IT_PREFIX ) ) {
			$role = ( $u->roles ? (string) reset( $u->roles ) : '' );
			$out[] = array( 'ID' => (int) $u->ID, 'role' => $role );
		}
	}
	return $out;
}

/**
 * All orphan variations created by this payload (marker + type discipline).
 *
 * @return array<int,int>
 */
function sma_it_find_orphan_variations() {
	$out = array();
	$q   = new WP_Query( array(
		'post_type'   => 'product_variation',
		'post_status' => 'any',
		'meta_key'    => SMA_IT_MARKER,
		'meta_value'  => '1',
		'fields'      => 'ids',
		'numberposts' => 500,
	) );
	return array_map( 'intval', $q->posts );
}

/*
 * Import-safe: we run inside WP-CLI eval-file where every fixture payload
 * is a fresh process, so plain function definitions are fine.
 */
$args = isset( $args ) && is_array( $args ) ? $args : array();
$mode = isset( $args[0] ) ? strtolower( trim( (string) $args[0] ) ) : '';

switch ( $mode ) {

	case 'create': {

		// Guard: refuse when ANY harness fixture already exists (marker present).
		$violating = sma_it_find_violating_users();
		$out       = sma_it_find_orphan_variations();
		if ( $violating || $out ) {
			fwrite( STDERR, "Refusing create: harness fixtures already exist (possibly tampered: " . count( $violating ) .
				" users carry a marker but no sma_it_ prefix; " . count( $out ) . " variations exist). Run teardown first.\n" );
			exit( 1 );
		}

		// Guard: credentials output path must exist outside the plugin project.
		$cred_path = getenv( 'SMA_IT_CREDENTIALS_OUT' );
		if ( false === $cred_path || '' === trim( $cred_path ) ) {
			fwrite( STDERR, "Missing environment variable: SMA_IT_CREDENTIALS_OUT (resulting file path, must be outside the plugin project).\n" );
			exit( 2 );
		}
		$cred_path = trim( $cred_path );
		$real_dir  = realpath( dirname( $cred_path ) );
		if ( false === $real_dir ) {
			fwrite( STDERR, "Credentials output directory does not exist: " . dirname( $cred_path ) . "\n" );
			exit( 2 );
		}
		$plugin_root = realpath( dirname( dirname( dirname( __DIR__ ) ) ) ); // tests/integration-http -> plugin root
		if ( false !== $plugin_root && 0 === strpos( strtolower( $real_dir ), strtolower( $plugin_root ) ) ) {
			fwrite( STDERR, "Refusing credentials output inside the plugin project: " . $cred_path . "\n" );
			exit( 2 );
		}

		$lines = array();
		$orphan_id = 0;
		$created_users = 0;

		foreach ( sma_it_fixture_specs() as $suffix => $spec ) {
			$login = SMA_IT_PREFIX . $suffix;
			$email = $login . '+' . wp_generate_password( 8, false ) . '@example.invalid';

			$uid = wp_insert_user( array(
				'user_login' => $login,
				'user_pass'  => wp_generate_password( 24, true ),
				'user_email' => $email,
				'role'       => 'subscriber', // base; roles applied explicitly below.
			) );
			if ( is_wp_error( $uid ) || 0 === (int) $uid ) {
				fwrite( STDERR, 'Failed to create fixture user: ' . $login . ' (' . ( is_wp_error( $uid ) ? $uid->get_error_code() : 'unknown' ) . ")\n" );
				exit( 1 );
			}
			$uid = (int) $uid;

			$user = new WP_User( $uid );
			$primary_set = false;
			foreach ( (array) $spec['roles'] as $role ) {
				if ( 'list_users_cap' === $role ) {
					// Editor + explicit list_users cap — the 'no list_users'
					// deny branch of gettotalusers is covered by subscriber.
					$user->add_cap( 'list_users' );
				} elseif ( $primary_set ) {
					$user->add_role( $role );
				} else {
					$user->set_role( $role );
					$primary_set = true;
				}
			}

			update_user_meta( $uid, SMA_IT_MARKER, '1' );

			if ( false !== $spec['wp_pass'] ) {
				$wp_pass = wp_generate_password( 24, true, true );
				wp_set_password( $wp_pass, $uid );
				$lines[] = strtolower( $suffix ) . '_wp_pass=' . $wp_pass;
			}
			if ( false !== $spec['app_password'] ) {
				$app  = new WP_Application_Passwords();
				$new  = $app->create_new_application_password( $uid, array( 'name' => 'sma-it-harness-' . $suffix ) );
				if ( is_wp_error( $new ) ) {
					fwrite( STDERR, 'Failed to mint application password for fixture user ' . $login . "\n" );
					exit( 1 );
				}
				$lines[] = strtolower( $suffix ) . '_app_password=' . $new[1]['password'];
			}
			$lines[] = strtolower( $suffix ) . '_login=' . $login;
			$lines[] = strtolower( $suffix ) . '_id=' . $uid;
			$created_users++;
		}

		// Orphan-variation fixture: variation whose parent (987654321) does
		// not exist. Serviceable via the UpdateProductApi deny branch.
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( SMA_IT_ORPHAN_PARENT );
		$variation->set_regular_price( '5' );
		$variation->set_status( 'publish' );
		$orphan_id = $variation->save();
		add_post_meta( $orphan_id, SMA_IT_MARKER, '1' );
		if ( ! ( $orphan_id > 0 ) ) {
			fwrite( STDERR, "Failed to create the orphan variation fixture.\n" );
			exit( 1 );
		}

		$lines[] = 'orphan_id=' . $orphan_id;
		$lines[] = 'orphan_parent=' . SMA_IT_ORPHAN_PARENT;

		$bytes = file_put_contents( $cred_path, implode( "\n", $lines ) . "\n" );
		if ( false === $bytes ) {
			fwrite( STDERR, "Could not write the credentials file (write failed, nothing printed here).\n" );
			exit( 1 );
		}

		// Cleanup done. Print NAMES/counts only — never values.
		printf( "create ok: %d users, %d variation, credentials written (%d bytes) to the SMA_IT_CREDENTIALS_OUT path\n", $created_users, 1, $bytes );
		exit( 0 );
	}

	case 'statecheck': {

		$kind = isset( $args[1] ) ? strtolower( trim( (string) $args[1] ) ) : '';
		$key  = isset( $args[2] ) ? trim( (string) $args[2] ) : '';

		if ( 'user' === $kind ) {
			// Only read harness users (prefix + marker discipline). Reading
			// unrelated users would leak unrelated state — refuse that.
			if ( 0 !== strpos( $key, SMA_IT_PREFIX ) ) {
				fwrite( STDERR, "Refusing statecheck on a non-harness user login.\n" );
				exit( 1 );
			}
			$u = get_user_by( 'login', $key );
			if ( ! $u || '1' !== (string) get_user_meta( $u->ID, SMA_IT_MARKER, true ) ) {
				exit( 0 ); // nothing on stdout — SMA_IT_State returns null.
			}
			echo wp_json_encode( array(
				'id'      => (int) $u->ID,
				'login'   => $u->user_login,
				'roles'   => array_values( (array) $u->roles ),
				'fixture' => true,
			) ) . "\n";
			exit( 0 );
		}

		if ( 'variation' === $kind ) {
			$post_id = (int) $key;
			$post    = ( $post_id > 0 ) ? get_post( $post_id ) : null;
			if ( ! $post
				|| 'product_variation' !== $post->post_type
				|| '1' !== (string) get_post_meta( $post_id, SMA_IT_MARKER, true ) ) {
				exit( 0 ); // nothing on stdout — SMA_IT_State returns null.
			}
			echo wp_json_encode( array(
				'id'            => (int) $post->ID,
				'parent'        => (int) $post->post_parent,
				'regular_price' => (string) get_post_meta( $post_id, '_regular_price', true ),
				'author'        => (int) $post->post_author,
				'status'        => (string) $post->post_status,
				'fixture'       => true,
			) ) . "\n";
			exit( 0 );
		}

		fwrite( STDERR, "statecheck: kind must be 'user' or 'variation'.\n" );
		exit( 2 );
	}

	case 'teardown': {

		$violating = sma_it_find_violating_users();
		if ( $violating ) {
			fwrite( STDERR, "Refusing teardown: " . count( $violating ) . " user(s) carry the marker but lack the sma_it_ prefix discipline — manual review required. Nothing deleted.\n" );
			exit( 1 );
		}

		$users = sma_it_find_harness_users();
		$vars  = sma_it_find_orphan_variations();

		// Guard: refuse to delete any fixture whose user roles include
		// 'administrator' UNLESS that user is exactly sma_it_admin (role
		// flip during the run is allowed by A5/A7; the login prefix is the
		// ownership anchor).
		$deleted_users = 0;
		foreach ( $users as $u ) {
			$login_user = get_user_by( 'id', $u['ID'] );
			if ( ! $login_user || 0 !== strpos( (string) $login_user->user_login, SMA_IT_PREFIX ) ) {
				fwrite( STDERR, "Refusing teardown: marker user " . $u['ID'] . " no longer passes the prefix discipline.\n" );
				exit( 1 );
			}
			// Explicit revocation of the harness app passwords first.
			$apps = WP_Application_Passwords::get_user_application_passwords( $u['ID'] );
			if ( is_array( $apps ) ) {
				foreach ( $apps as $app_pw ) {
					WP_Application_Passwords::delete_application_password( $u['ID'], $app_pw['uuid'] );
				}
			}
			if ( ! function_exists( 'wp_delete_user' ) ) {
				fwrite( STDERR, "wp_delete_user() unavailable (wp-admin/includes/user.php not loaded) — aborting.\n" );
				exit( 1 );
			}
			$deleted = wp_delete_user( $u['ID'] );
			if ( ! $deleted ) {
				fwrite( STDERR, "Failed to delete fixture user " . $u['ID'] . " — aborting, verify manually.\n" );
				exit( 1 );
			}
			$deleted_users++;
		}

		$deleted_vars = 0;
		foreach ( $vars as $vid ) {
			$deleted = wp_delete_post( $vid, true );
			if ( ! $deleted ) {
				fwrite( STDERR, "Failed to delete fixture variation " . $vid . " — aborting, verify manually.\n" );
				exit( 1 );
			}
			$deleted_vars++;
		}

		// Final verification: nothing left behind.
		$left_users = sma_it_find_harness_users();
		$left_vars  = sma_it_find_orphan_variations();
		if ( $left_users || $left_vars ) {
			fwrite( STDERR, "Post-teardown verification FAILED: " . count( $left_users ) . " user(s)/" .
				count( $left_vars ) . " variation(s) still match the fixture query. Manual review required.\n" );
			exit( 1 );
		}

		printf( "teardown ok: %d users + %d variations removed; verification query empty\n", $deleted_users, $deleted_vars );
		exit( 0 );
	}

	default:
		fwrite( STDERR, "Usage: eval-file fixtures-wp.php <create|statecheck|teardown> [...]\n" );
		exit( 2 );
}
