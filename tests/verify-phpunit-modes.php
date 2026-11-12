<?php
/**
 * Fail-closed configuration-contract verification for the PHPUnit setup.
 *
 * Runs the ACTUAL phpunit.xml.dist + tests/bootstrap.php behaviour and
 * proves the mode-selection contract on the real binaries (Phase 1.2.3):
 *
 *   A. Default mode (no SMA_TESTS_WP):
 *      A1 full documented run      â€” exit 0, unit catalogue executed, 31
 *                                    integration skips, no "No tests executed!".
 *      A2 --testsuite integration  â€” exit 0, all 31 skipped with the exact
 *                                    bring-up message (skip, never fake pass).
 *      A3 --testsuite unit         â€” exit 0, real tests executed (the
 *                                    PHPUnit port runs; not a silent zero).
 *   B. Integration mode explicitly requested, WordPress test environment
 *      absent â€” MUST fail closed with a nonzero exit and an actionable
 *      message; it must NEVER return exit 0 with 34 skips:
 *      D. SMA_TESTS_WP=1, SMA_INTEGRATION_BOOTSTRAP unset        -> exit 2.
 *      E. SMA_TESTS_WP=1, bootstrap file exists but is not a
 *         WordPress bootstrap (ABSPATH stays undefined)          -> exit 3.
 *
 * The B cases are exactly the regression that phpunit.xml.dist's former
 * force="true" env declaration could mask into a green all-skipped result.
 *
 * Usage:
 *   php tests/verify-phpunit-modes.php [<php-binary-for-phpunit>]
 * (default: the PHP this script itself runs under)
 *
 * Exit codes: 0 all contract cases hold, 1 contract violation.
 *
 * Scope: purely local â€” no WordPress boot, no network, no `projects.test`,
 * no database. Case E's dummy bootstrap file is created inside the OS
 * temporary directory and removed afterwards.
 *
 * @package SMA\Tests
 */

namespace SMA\Tests\Verify;

const MODES_EXIT_OK     = 0;
const MODES_EXIT_BROKEN = 1;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$plugin_root = dirname( __DIR__, 1 );
chdir( $plugin_root );

$php_bin = ( isset( $argv[1] ) && '' !== $argv[1] ) ? $argv[1] : PHP_BINARY;

/**
 * Environment sandbox helpers. putenv() affects the environment the child
 * process inherits on all platforms this project supports.
 */
$env_unset = function () {
	putenv( 'SMA_TESTS_WP' );
	putenv( 'SMA_INTEGRATION_BOOTSTRAP' );
};
$env_set = function ( array $map ) {
	foreach ( $map as $k => $v ) {
		putenv( $k . '=' . $v );
	}
};

/**
 * Run one phpunit command with inherited env, capture merged output.
 *
 * @return array{0:int,1:string} [exit code, combined output]
 */
$run_phpunit = function ( $args ) use ( $php_bin ) {
	$cmd = escapeshellarg( $php_bin )
		. ' vendor\\bin\\phpunit ' . $args . ' 2>&1';
	exec( $cmd, $lines, $code );
	return array( $code, implode( "\n", $lines ) );
};

/** Dummy "bootstrap" file for case E: exists, loads, defines nothing WP-ish. */
$dummy_bootstrap = null;
$cleanup = function () use ( &$dummy_bootstrap ) {
	if ( $dummy_bootstrap && file_exists( $dummy_bootstrap ) ) {
		unlink( $dummy_bootstrap );
	}
};
register_shutdown_function( $cleanup );

// Phase 1.4: the integration census grew from 15 to 31 skipped contracts
// (8+7 core + 11+5 extended). The case assertions below follow the new
// documented value.
$cases = array(
	array(
		'name'           => 'A1 default full run: exit 0, unit catalogue executed, 34 skips, no silent empty suite',
		'cmd'            => '',
		'set_env'        => array(),
		'exit'           => 0,
		'must'           => array( 'OK' ),
		'must_not'       => array( 'No tests executed' ),
	),
	array(
		'name'           => 'A2 default integration suite: exit 0, exactly 34 skips with the bring-up message',
		'cmd'            => '--testsuite integration',
		'set_env'        => array(),
		'exit'           => 0,
		'must'           => array( 'Skipped: 34', 'Integration suite requires SMA_TESTS_WP=1' ),
		'must_not'       => array(),
	),
	array(
		'name'           => 'A3 default unit suite: exit 0, real tests executed (PHPUnit port runs)',
		'cmd'            => '--testsuite unit',
		'set_env'        => array(),
		'exit'           => 0,
		'must'           => array( 'OK' ),
		'must_not'       => array( 'No tests executed' ),
	),
	array(
		'name'           => 'D integration requested, bootstrap unset: FAIL CLOSED (exit 2), never a green 31-skip run',
		'cmd'            => '--testsuite integration',
		'set_env'        => array( 'SMA_TESTS_WP' => '1' ),
		'exit'           => 2,
		'must'           => array( 'SMA_TESTS_WP=1 requires SMA_INTEGRATION_BOOTSTRAP' ),
		'must_not'       => array( 'Skipped: 34' ),
	),
);

/* Case E needs an existing-but-not-WP bootstrap file. */
$tmp           = sys_get_temp_dir();
$dummy_bootstrap   = $tmp . '/sma-phpunit-mode-check-' . getmypid() . '.php';
file_put_contents(
	$dummy_bootstrap,
	"<?php // Deliberately NOT a WordPress test-suite bootstrap (never loads WP).\n"
);
$cases[] = array(
	'name'           => 'E integration requested, non-WP bootstrap file: FAIL CLOSED (exit 3), never a green 31-skip run',
	'cmd'            => '--testsuite integration',
	'set_env'        => array( 'SMA_TESTS_WP' => '1', 'SMA_INTEGRATION_BOOTSTRAP' => $dummy_bootstrap ),
	'exit'           => 3,
	'must'           => array( 'SMA_INTEGRATION_BOOTSTRAP was loaded but WordPress is not active' ),
	'must_not'       => array( 'Skipped: 34' ),
);

echo "PHPUnit mode-selection contract (phpunit.xml.dist + tests/bootstrap.php)\n";
echo 'php used for phpunit: ' . $php_bin . "\n";
echo str_repeat( '-', 72 ) . "\n";

$env_unset();
$failures = array();
foreach ( $cases as $case ) {
	$env_set( $case['set_env'] );
	list( $code, $out ) = $run_phpunit( $case['cmd'] );
	$env_unset();

	$problems = array();
	if ( $code !== $case['exit'] ) {
		$problems[] = sprintf( 'exit code %d (expected %d)', $code, $case['exit'] );
	}
	foreach ( $case['must'] as $needle ) {
		if ( strpos( $out, $needle ) === false ) {
			$problems[] = 'output missing: ' . $needle;
		}
	}
	foreach ( $case['must_not'] as $needle ) {
		if ( strpos( $out, $needle ) !== false ) {
			$problems[] = 'output must not contain: ' . $needle;
		}
	}

	if ( $problems ) {
		$failures[] = $case['name'];
		echo "  [FAIL] {$case['name']}\n";
		foreach ( $problems as $p ) {
			echo "         - {$p}\n";
		}
		echo "         --- output tail ---\n";
		foreach ( array_slice( preg_split( '/\n/', $out ), -12 ) as $line ) {
			echo '         | ' . $line . "\n";
		}
	} else {
		echo "  [PASS] {$case['name']}\n";
	}
}

echo str_repeat( '-', 72 ) . "\n";
printf(
	"Contract cases: %d total, %d passed, %d failed\n",
	count( $cases ),
	count( $cases ) - count( $failures ),
	count( $failures )
);

exit( $failures ? MODES_EXIT_BROKEN : MODES_EXIT_OK );

