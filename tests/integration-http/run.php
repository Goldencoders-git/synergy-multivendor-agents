<?php
/**
 * CLI runner for the integration-http harness (Phase 1.3.1).
 *
 * Additive test infrastructure only. Run ONLY from the command line.
 *
 * Modes:
 *   run.php                  Live run against http://projects.test. Requires
 *                            the fixture credential file (see README.md).
 *                            State-changing contracts (A5, A7) act ONLY on
 *                            sma_it_-prefixed harness fixtures.
 *   run.php --preflight      Non-mutating read-only probe of /wp-json/ and
 *                            the synergy/v1 namespace. No credentials used.
 *   run.php --selftest       Full contract engine against the canned mock
 *                            client. No network, no WP, no fixtures.
 *   run.php --selftest-fault Fault-injection self-test: one canned response
 *                            is corrupted and the engine MUST flag FAIL.
 *                            Proves the harness can still catch problems.
 *   run.php --dry-run        Lists the contracts without sending anything.
 *
 * Exit codes: 0 = all pass (or expected skip / detected fault), 1 = failure,
 * 2 = environment/config problem.
 *
 * Secrets (logins/app passwords/wp passwords) are read from the environment
 * or from SMA_IT_CREDENTIALS and are NEVER printed — only counts and names.
 *
 * @package SMA_IT (tests/integration-http, global namespace — harness only)
 */

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "This runner must be invoked from the CLI only.\n" );
	exit( 2 );
}

error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

/*
 * The mock client serializes bodies with wp_json_encode(). Under plain PHP
 * (no WordPress bootstrap) that function does not exist, so provide a thin
 * local substitute. On a WP-CLI context this is a no-op — the real
 * wp_json_encode is already defined and wins.
 */
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $flags = 0 ) {
		$encoded = json_encode( $data, $flags | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return ( false === $encoded ) ? 'null' : $encoded;
	}
}

require __DIR__ . '/http.php';
require __DIR__ . '/client.php';
require __DIR__ . '/contracts.php';

const SMA_IT_PLUGIN_ROOT = __DIR__ . '\\..\\..\\';
const SMA_IT_ORPHAN_PARENT_ID = 987654321;

/**
 * Canned mock-world fixtures (selftest only). IDs are imaginary; the mock
 * client and engine descriptors must stay consistent.
 *
 * @return array
 */
function sma_it_mock_fx() {
	return array(
		'admin'         => array( 'login' => 'sma_it_admin', 'id' => 501 ),
		'customer1'     => array( 'login' => 'sma_it_customer1', 'id' => 502 ),
		'customer2'     => array( 'login' => 'sma_it_customer2', 'id' => 503 ),
		'listuser'      => array( 'login' => 'sma_it_listuser', 'id' => 504 ),
		'subscriber'    => array( 'login' => 'sma_it_subscriber', 'id' => 505 ),
		'orphan_id'     => 506,
		'orphan_parent' => SMA_IT_ORPHAN_PARENT_ID,
	);
}

/**
 * Parse a credentials file (KEY=VALUE lines, '#' comments) into an array.
 *
 * @param string $path File path.
 * @return array<string,string>
 */
function sma_it_parse_credentials_file( $path ) {
	$raw = file_get_contents( $path );
	if ( false === $raw ) {
		throw new RuntimeException( "Cannot read credentials file '{$path}'." );
	}
	$map = array();
	foreach ( preg_split( '/\R/', $raw ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || 0 === strpos( $line, '#' ) ) {
			continue;
		}
		$eq = strpos( $line, '=' );
		if ( false === $eq ) {
			throw new RuntimeException( 'Malformed line in credentials file (expected KEY=VALUE). Stopping — do not guess.' );
		}
		$key          = trim( substr( $line, 0, $eq ) );
		$value        = trim( substr( $line, $eq + 1 ) );
		if ( '' === $key || ( isset( $map[ $key ] ) && $map[ $key ] !== $value ) ) {
			throw new RuntimeException( "Confidential-key conflict or empty key in credentials file: '{$key}'. Stopping." );
		}
		$map[ $key ] = $value;
	}
	return $map;
}

/**
 * Refuse credentials files that live inside the plugin project.
 *
 * @param string $path Path to check.
 * @return void (throws on violation)
 */
function sma_it_guard_credential_path( $path ) {
	$real_file  = realpath( dirname( $path ) );
	$real_root  = realpath( __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' );
	if ( false === $real_file ) {
		throw new RuntimeException( "Credentials path '{$path}' does not point at an existing directory." );
	}
	$real_file = strtolower( $real_file );
	if ( false !== $real_root ) {
		$real_root = strtolower( $real_root );
		if ( 0 === strpos( $real_file, $real_root ) ) {
			throw new RuntimeException(
				"Refusing credentials path '{$path}': it is inside the plugin project. " .
				'Store credentials OUTSIDE the project tree.'
			);
		}
	}
}

/**
 * Assemble the live fixture descriptors from the key/value map.
 * Required keys are validated; used values are never printed.
 *
 * @return array Fixture descriptor array for SMA_IT_Engine.
 */
function sma_it_live_fixtures() {
	$map = array();

	// Prefer a credentials file; else direct SMA_IT_<KEY> env vars.
	$cred_path = getenv( 'SMA_IT_CREDENTIALS' );
	$source_env = false;
	if ( false !== $cred_path && '' !== trim( $cred_path ) ) {
		$cred_path = trim( $cred_path );
		sma_it_guard_credential_path( $cred_path );
		$map = sma_it_parse_credentials_file( $cred_path );
	} else {
		$env_keys = array(
			'admin_login', 'admin_id', 'admin_wp_pass', 'admin_app_password',
			'customer1_login', 'customer1_id', 'customer1_wp_pass',
			'customer2_login', 'customer2_id', 'customer2_wp_pass',
			'subscriber_login', 'subscriber_id', 'subscriber_app_password',
			'listuser_login', 'listuser_id', 'listuser_app_password',
			'orphan_id',
		);
		foreach ( $env_keys as $k ) {
			$env_name = 'SMA_IT_' . strtoupper( $k );
			$v        = getenv( $env_name );
			if ( false === $v || '' === trim( $v ) ) {
				fwrite( STDERR, "Missing environment variable: {$env_name}\n" );
				exit( 2 );
			}
			$map[ $k ] = trim( $v );
		}
		$source_env = true;
	}

	// Anything loaded from the env must be complete enough to build the FX set.
	$required = array(
		'admin_login', 'admin_id', 'admin_wp_pass', 'admin_app_password',
		'customer1_login', 'customer1_id', 'customer1_wp_pass',
		'customer2_login', 'customer2_id', 'customer2_wp_pass',
		'subscriber_login', 'subscriber_id', 'subscriber_app_password',
		'listuser_login', 'listuser_id', 'listuser_app_password',
		'orphan_id',
	);
	$missing = array();
	foreach ( $required as $k ) {
		if ( ! isset( $map[ $k ] ) || '' === trim( (string) $map[ $k ] ) ) {
			$missing[] = $k;
		}
	}
	if ( $missing ) {
		fwrite( STDERR, "Incomplete credentials (" . count( $missing ) . " missing keys, names hidden): " .
			implode( ', ', array( 'see README.md for the required key set' ) ) . "\n" );
		exit( 2 );
	}

	return array(
		'admin'         => array(
			'login'        => $map['admin_login'],
			'id'           => (int) $map['admin_id'],
			'wp_pass'      => $map['admin_wp_pass'],
			'app_password' => $map['admin_app_password'],
		),
		'customer1'     => array(
			'login'   => $map['customer1_login'],
			'id'      => (int) $map['customer1_id'],
			'wp_pass' => $map['customer1_wp_pass'],
		),
		'customer2'     => array(
			'login'   => $map['customer2_login'],
			'id'      => (int) $map['customer2_id'],
			'wp_pass' => $map['customer2_wp_pass'],
		),
		'listuser'      => array(
			'login'        => $map['listuser_login'],
			'id'           => (int) $map['listuser_id'],
			'app_password' => $map['listuser_app_password'],
		),
		'subscriber'    => array(
			'login'        => $map['subscriber_login'],
			'id'           => (int) $map['subscriber_id'],
			'app_password' => $map['subscriber_app_password'],
		),
		'orphan_id'     => (int) $map['orphan_id'],
		'orphan_parent' => SMA_IT_ORPHAN_PARENT_ID,
	);
}

/**
 * Print one result row (PASS/FAIL/SKIP-EXPECTED) with detail lines on FAIL.
 *
 * @param array $r Result array.
 * @return void
 */
function sma_it_print_result( array $r ) {
	printf( "[%s] %s\n", $r['status'], $r['name'] );
	if ( 'FAIL' === $r['status'] ) {
		foreach ( preg_split( '/\n/', (string) $r['detail'] ) as $line ) {
			echo '     ' . $line . "\n";
		}
	}
}

/**
 * Happily print the skip-expected Dokan entries.
 *
 * @return void
 */
function sma_it_print_dokan_skips() {
	$fx      = sma_it_mock_fx();
	$engine  = new SMA_IT_Engine( new SMA_IT_MockClient( $fx ), $fx );
	foreach ( $engine->dokan_skips() as $s ) {
		printf( "[%s] %s\n", $s['status'], $s['name'] );
		echo '     ' . $s['detail'] . "\n";
	}
}

/**
 * Print a totals summary.
 *
 * @param array $results Result arrays.
 * @return int Exit code (0 all pass, 1 any FAIL).
 */
function sma_it_print_totals_and_exit_code( array $results ) {
	$pass = 0;
	$fail = 0;
	$skip = 0;
	foreach ( $results as $r ) {
		if ( 'PASS' === $r['status'] ) { $pass++; }
		elseif ( 'FAIL' === $r['status'] ) { $fail++; }
		else { $skip++; }
	}
	printf( "TOTALS: pass=%d fail=%d skip_expected=%d of %d\n", $pass, $fail, $skip, count( $results ) );
	return ( 0 === $fail ) ? 0 : 1;
}

/* ------------------------------------------------------------------- main */

$args    = array_slice( $argv, 1 );
$mode = 'live';
foreach ( $args as $a ) {
	$a = strtolower( (string) $a );
	if ( in_array( $a, array( '--preflight', '--selftest', '--selftest-fault', '--dry-run' ), true ) ) {
		$mode = ltrim( $a, '-' );
	} else {
		fwrite( STDERR, "Unknown argument: {$a}\n" );
		fwrite( STDERR, "Usage:\n" );
		fwrite( STDERR, "  php run.php                # live run (needs SMA_IT_CREDENTIALS outdoor setup, see README)\n" );
		fwrite( STDERR, "  php run.php --preflight    # read-only /wp-json/ probe\n" );
		fwrite( STDERR, "  php run.php --selftest     # canned engine validation (no network)\n" );
		fwrite( STDERR, "  php run.php --selftest-fault\n" );
		fwrite( STDERR, "  php run.php --dry-run      # list contracts, no requests\n" );
		exit( 2 );
	}
}

$base_url = getenv( 'SMA_IT_BASE_URL' );
$base_url = ( false === $base_url || '' === trim( $base_url ) ) ? 'http://projects.test' : trim( $base_url );

switch ( $mode ) {

	case 'dry-run': {
		$fx     = sma_it_mock_fx();
		$engine = new SMA_IT_Engine( new SMA_IT_MockClient( $fx ), $fx ); // NOT executed.

		echo "PLANNED LIVE CONTRACTS (15) — none of these send HTTP traffic in this mode:\n";
		foreach ( $engine->describe() as $spec ) {
			printf( "  [PLANNED] %-3s %s\n", $spec[0], $spec[1] );
		}
		echo "\nALWAYS SKIP-EXPECTED (3) — Dokan inactive on projects.test:\n";
		sma_it_print_dokan_skips();
		exit( 0 );
	}

	case 'selftest': {
		$fx     = sma_it_mock_fx();
		$client = new SMA_IT_MockClient( $fx );
		$engine = new SMA_IT_Engine( $client, $fx );

		echo "SELFTEST — mock client, no HTTP, no WP, no fixtures\n";
		printf( "base_url (nothing contacted): (none)\n" );
		echo "\n";
		foreach ( $engine->dokan_skips() as $s ) {
			sma_it_print_result( $s );
		}
		$results = $engine->run();
		foreach ( $results as $r ) {
			sma_it_print_result( $r );
		}

		// The selftest demands: all 15 PASS and 3 SKIP-EXPECTED.
		$unexpected = array();
		foreach ( $results as $r ) {
			if ( 'SKIP-EXPECTED' === $r['status'] ) {
				$unexpected[] = $r['id'];
			}
		}
		if ( $unexpected ) {
			fwrite( STDERR, "SELFTEST broken: live contracts must not be SKIP-EXPECTED (got: " . implode( ',', $unexpected ) . ")\n" );
			exit( 1 );
		}
		echo "\nmock request log entries: " . count( $client->log ) . "\n";
		exit( sma_it_print_totals_and_exit_code( array_merge( $engine->dokan_skips(), $results ) ) );
	}

	case 'selftest-fault': {
		$fx       = sma_it_mock_fx();
		$client   = new SMA_IT_MockClient( $fx );
		// Corrupt exactly the first canned response matching this request
		// signature prefix (anonymous GET on the updateproduct route = R1).
		$faultSig = 'REST GET /wp-json/synergy/v1/updateproduct user=anon';
		$client->fault = $faultSig;
		$engine = new SMA_IT_Engine( $client, $fx );

		echo "SELFTEST-FAULT — canned anon updateproduct response is corrupted on purpose\n";
		echo "Expected outcome: R1 FAIL, the other 14 PASS, and a non-zero harness verdict.\n\n";

		$results = $engine->run();

		$fail_ids   = array();
		$pass_count = 0;
		foreach ( $results as $r ) {
			if ( 'FAIL' === $r['status'] ) {
				$fail_ids[] = $r['id'];
			} elseif ( 'PASS' === $r['status'] ) {
				$pass_count++;
			}
		}

		$ok = ( 1 === count( $fail_ids )
			&& 'R1' === $fail_ids[0]
			&& 14 === $pass_count );
		foreach ( $results as $r ) {
			sma_it_print_result( $r );
		}

		if ( $ok ) {
			echo "\nFault correctly detected by the engine (R1 flagged, 14 others unaffected).\n";
			exit( 0 );
		}
		fwrite( STDERR, "\nFAULT NOT caught correctly (fail ids: " . implode( ',', $fail_ids ) . "; passes: {$pass_count}) — harness detection is broken.\n" );
		exit( 1 );
	}

	case 'preflight': {
		echo "PREFLIGHT — read-only GET " . $base_url . "/wp-json/ (no credentials, no mutations)\n";
		try {
			$http = new SMA_IT_Http( $base_url );
			$http->base_url();
		} catch ( RuntimeException $e ) {
			fwrite( STDERR, "Configuration rejected: " . $e->getMessage() . "\n" );
			exit( 2 );
		}

		try {
			$resp = $http->request( 'GET', '/wp-json/', array( 'timeout' => 40 ) );
		} catch ( RuntimeException $e ) {
			fwrite( STDERR, "  FAIL: transport failure (site did not answer cleanly): " . $e->getMessage() . "\n" );
			fwrite( STDERR, "  Safety note: never re-run with a different host; see README 'known environment issue'.\n" );
			exit( 1 );
		}

		$ok    = true;

		$expect = 200 === $resp->get_status();
		echo ( $expect ? "  ok: " : "  FAIL: " ) . 'status ' . $resp->get_status() . "\n";
		if ( ! $expect ) { $ok = false; }

		$json    = $resp->json();
		$expect2 = is_array( $json ) && isset( $json['namespaces'] ) && is_array( $json['namespaces'] ) && in_array( 'synergy/v1', $json['namespaces'], true );
		if ( ! $expect2 && is_array( $json ) && isset( $json['namespaces'] ) && is_array( $json['namespaces'] ) && in_array( 'synergy/v1', $json['namespaces'], true ) === false ) {
			$namespace_names = array();
			foreach ( $json['namespaces'] as $ns ) {
				$namespace_names[] = (string) $ns;
			}
			echo '  FAIL: synergy/v1 namespace missing; namespaces listed: ' . implode( ', ', $namespace_names ) . "\n";
		} else {
			echo ( $expect2 ? "  ok: " : "  FAIL: " ) . "synergy/v1 namespace present\n";
		}
		if ( ! $expect2 ) { $ok = false; }

		$routes = is_array( $json ) ? ( $json['routes'] ?? array() ) : array();
		$synergy_routes = array();
		foreach ( (array) $routes as $route_uri => $route_def ) {
			if ( false !== strpos( (string) $route_uri, 'synergy/v1' ) ) {
				$synergy_routes[] = (string) $route_uri;
			}
		}
		$expect3 = count( $synergy_routes ) > 0;
		echo ( $expect3 ? "  ok: " : "  FAIL: " ) . count( $synergy_routes ) . " synergy/v1 route(s) advertised\n";
		foreach ( array_slice( $synergy_routes, 0, 8 ) as $sr ) {
			echo '       - ' . $sr . "\n";
		}
		if ( ! $expect3 ) { $ok = false; }

		exit( $ok ? 0 : 1 );
	}

	case 'live': {
		echo "LIVE — contract verification against " . $base_url . "\n";
		echo "Safety: target host is pinned to projects.test; state-changing contracts act ONLY on sma_it_-prefixed harness fixtures.\n";

		// Base URL pinning (may terminate with an empty config).
		try {
			$http = new SMA_IT_Http( $base_url );
		} catch ( RuntimeException $e ) {
			fwrite( STDERR, "Configuration rejected: " . $e->getMessage() . "\n" );
			exit( 2 );
		}

		// WP-CLI state tool (read-only snapshots through the fixtures payload).
		$wp_cli    = getenv( 'SMA_IT_WP_CLI' );
		$wp_cli    = ( false === $wp_cli || '' === trim( $wp_cli ) ) ? 'wp' : trim( $wp_cli );
		$wp_root   = getenv( 'SMA_IT_WP_ROOT' );
		if ( false === $wp_root || '' === trim( $wp_root ) ) {
			// Default: the WordPress root that contains this wp-content tree
			// (__DIR__ = tests/integration-http → 5 levels up).
			$wp_root = trim( dirname( dirname( dirname( dirname( dirname( __DIR__ ) ) ) ) ) );
		} else {
			$wp_root = trim( $wp_root );
		}
		$site_url  = $base_url;

		// Credentials (also validates nothing inside the project tree).
		$fx = sma_it_live_fixtures();
		printf(
			"Configuration (secrets never printed): fixtures=5 users + 1 variation, base_url=%s, wp-cli resolved\n",
			$base_url
		);

		$state = new SMA_IT_State( $wp_cli, $wp_root, realpath( __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' ), $site_url );
		$client = new SMA_IT_Client( $http, $fx, $state );
		$engine = new SMA_IT_Engine( $client, $fx );

		echo "\nRUNNING 18 contracts (15 live + 3 skip-expected for inactive Dokan)...\n\n";

		foreach ( $engine->dokan_skips() as $s ) {
			sma_it_print_result( $s );
		}

		// Execute contract by contract so a mid-run transport failure (site
		// unreachable etc.) becomes a FAIL for that contract rather than an
		// abrupt fatal — every other contract still reports.
		$results = array();
		foreach ( $engine->describe() as $spec ) {
			$method = $spec[2];
			try {
				$results[] = $engine->$method();
			} catch ( RuntimeException $e ) {
				$results[] = array(
					'id'     => $spec[0],
					'name'   => $spec[1],
					'status' => 'FAIL',
					'detail' => "  contract could not execute — " . $e->getMessage(),
				);
				fwrite( STDERR, "[transport-error] {$spec[0]}: " . $e->getMessage() . "\n" );
			}
		}
		foreach ( $results as $r ) {
			sma_it_print_result( $r );
		}

		exit( sma_it_print_totals_and_exit_code( array_merge( $engine->dokan_skips(), $results ) ) );
	}
}
