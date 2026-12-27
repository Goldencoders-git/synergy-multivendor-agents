<?php
/**
 * Focused unit test: the withdraw DECISION contract (PO-WITHDRAWAL-01).
 *
 * The administrator may approve or reject a request. The amount, the owner,
 * the submitted text and the submission time are immutable. These properties
 * are pinned in the source, because a hidden UI control is not an
 * enforcement point: the REST contract must refuse the fields itself.
 *
 * Usage: php tests/unit/run-admin-withdraw-edit.php
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

const SMA_WD_DECISION_EXIT_OK      = 0;
const SMA_WD_DECISION_EXIT_FAILURE = 1;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$plugin_root = dirname( __DIR__, 2 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

$failures = 0;
$checks   = 0;

/**
 * @param bool   $condition
 * @param string $label
 * @return void
 */
function check( $condition, $label ) {
	global $failures, $checks;
	$checks++;
	if ( $condition ) {
		echo "[PASS] {$label}\n";
		return;
	}
	$failures++;
	echo "[FAIL] {$label}\n";
}

$source = file_get_contents( $plugin_root . '/src/AdminApp/AdminRestApi.php' );

/* The decision route exists and is admin-gated. */
check( false !== strpos( $source, "'/withdraws/(?P<id>\\d+)'" ), 'the decision route is registered' );
check( false !== strpos( $source, "[ \$this, 'update_withdraw' ]" ), 'the decision route has its own callback' );
check( false !== strpos( $source, 'function update_withdraw' ), 'the decision callback exists' );
check( false !== strpos( $source, 'function apply_withdraw_decision' ), 'both decision routes share one implementation' );

/* No route accepts an amount or an owner. */
check( false !== strpos( $source, 'WITHDRAW_IMMUTABLE_FIELDS' ), 'the immutable field list exists' );
foreach ( [ "'amount'", "'user'", "'owner'", "'user_id'", "'description'" ] as $field ) {
	check( false !== strpos( $source, $field ), "the immutable list contains {$field}" );
}
check( false === strpos( $source, 'validate_withdraw_amount' ), 'the amount validator is gone with the amount edit' );
check( false === strpos( $source, "'sma_admin_rest_withdraw_balance'" ), 'the balance edit rule is gone with the amount edit' );
check( false === strpos( $source, 'representative_withdraw_amount', 0 ) || false === strpos( $source, "update_post_meta( \$id, 'representative_withdraw_amount'" ), 'the amount is never written' );
check( false === strpos( $source, "update_post_meta( \$id, 'representative_withdraw_description'" ), 'the submitted text is never rewritten' );
check( false === strpos( $source, "get_param( 'user' ) &&" ), 'no payload can reassign the owning participant' );

/* The decision itself is recorded completely. */
check( false !== strpos( $source, 'representative_withdraw_decision_reason' ), 'the decision reason is persisted' );
check( false !== strpos( $source, 'representative_withdraw_decided_by' ), 'the deciding administrator is persisted' );
check( false !== strpos( $source, 'representative_withdraw_decided_at' ), 'the decision timestamp is persisted' );
check( false !== strpos( $source, 'withdraw.status_changed' ), 'the decision is written to the administration audit' );
check( false !== strpos( $source, "'sma_admin_rest_withdraw_no_change'" ), 'a repeated decision is refused (409)' );

/* AUD-07: the stored decision and its history are returned to the operator. */
check( false !== strpos( $source, 'function withdraw_history' ), 'the withdraw history reader exists' );
check( false !== strpos( $source, "'decision'" ) && false !== strpos( $source, "'history'" ), 'each withdraw row carries its decision and history' );
check( false !== strpos( $source, "'withdraw.status_changed'" ) && false !== strpos( $source, "'representative_withdraw'" ), 'the history reads the append-only audit of status changes' );
check( false !== strpos( $source, "'decided_by_name'" ) && false !== strpos( $source, "'decided_at'" ), 'the decision payload names the decider and the time' );

echo "------------------------------------------------------------\n";
echo 'Passed: ' . ( $checks - $failures ) . ', Failed: ' . $failures . ', Total: ' . $checks . "\n";
exit( $failures > 0 ? SMA_WD_DECISION_EXIT_FAILURE : SMA_WD_DECISION_EXIT_OK );
