<?php
/**
 * Phase 9 live verification fixture maintenance.
 *
 * Two explicit, opt-in modes (nothing runs by default):
 *
 *   php tests/live/cleanup-p9.php --clean-fixtures
 *       Removes ONLY the verification fixtures this harness created
 *       (titles containing "P9 LIVE" / "P9LIVE-FAIL") and their queue jobs,
 *       deliveries, attempts and recipients. Audit history is never deleted.
 *
 *   php tests/live/cleanup-p9.php --reseal-audit --from=<id> [--json=<path>]
 *       Recomputes prev_hash/record_hash for every audit row after the given
 *       id. Used once, after a controlled tamper probe appended verdict rows
 *       to a forged hash: the probe rows are dumped to evidence and removed,
 *       and the surviving legitimate rows are re-sealed in order. Row content
 *       and timestamps are never modified. Disclosed in the verification
 *       report; never run against a production chain.
 *
 * @package SMA\Tests\Live
 */

use SMA\Core\Notifications\Durable\AuditTrail;

if ( PHP_SAPI !== 'cli' ) {
	exit( 2 );
}

$wp_root = getenv( 'SMA_WP_ROOT' ) ?: 'D:/wamp64/www/wordpressProjects';
$_SERVER['HTTP_HOST']      = 'projects.test';
$_SERVER['SERVER_NAME']    = 'projects.test';
$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME']    = '/index.php';
define( 'WP_USE_THEMES', false );
require_once $wp_root . '/wp-load.php';

global $wpdb;

$clean   = in_array( '--clean-fixtures', $argv, true );
$reseal  = in_array( '--reseal-audit', $argv, true );
$from    = 0;
$jsonPath = null;
foreach ( $argv as $arg ) {
	if ( 0 === strpos( (string) $arg, '--from=' ) ) {
		$from = (int) substr( (string) $arg, 7 );
	}
	if ( 0 === strpos( (string) $arg, '--json=' ) ) {
		$jsonPath = substr( (string) $arg, 7 );
	}
}

$out = [ 'mode' => $clean ? 'clean' : ( $reseal ? 'reseal' : 'none' ) ];

if ( $clean ) {
	$notifications = $wpdb->prefix . 'sma_notifications';
	$ids = $wpdb->get_col(
		"SELECT id FROM `{$notifications}` WHERE event_name IN ('core.order.event','core.bulk.message') " .
		"AND ( title_en LIKE '%P9 LIVE%' OR title_en LIKE '%P9LIVE-FAIL%' OR title_en LIKE '%P9LIVE%' )"
	);
	$ids = array_map( 'intval', (array) $ids );

	$deliveryIds = [];
	if ( ! empty( $ids ) ) {
		$in          = implode( ',', $ids );
		$deliveryIds = array_map( 'intval', (array) $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}sma_notification_deliveries WHERE notification_id IN ({$in})" ) );
	}

	$out['notifications'] = count( $ids );
	$out['deliveries']    = count( $deliveryIds );

	if ( ! empty( $deliveryIds ) ) {
		$din = implode( ',', $deliveryIds );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sma_notification_delivery_attempts WHERE delivery_id IN ({$din})" );
		$out['attempts'] = (int) $wpdb->rows_affected;
		$out['queue']    = (int) $wpdb->query( "DELETE FROM {$wpdb->prefix}sma_notification_queue WHERE job_key IN ('delivery:" . implode( "','delivery:", $deliveryIds ) . "')" );
	}
	if ( ! empty( $ids ) ) {
		$in = implode( ',', $ids );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sma_notification_queue WHERE notification_id IN ({$in})" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sma_notification_action_executions WHERE notification_id IN ({$in})" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sma_notification_actions WHERE notification_id IN ({$in})" );
		$out['recipients']    = (int) $wpdb->query( "DELETE FROM {$wpdb->prefix}sma_notification_recipients WHERE notification_id IN ({$in})" );
		$out['deliveries_del'] = (int) $wpdb->query( "DELETE FROM {$wpdb->prefix}sma_notification_deliveries WHERE notification_id IN ({$in})" );
		$out['notifications_del'] = (int) $wpdb->query( "DELETE FROM `{$notifications}` WHERE id IN ({$in})" );
	}

	$out['queue_pending_left'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sma_notification_queue WHERE status = 'pending'" );
	$out['notifications_left'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$notifications}`" );
	$out['archived_left']      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$notifications}` WHERE status = 'archived'" );
	$out['audit_rows']         = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sma_notification_audit" );
}

if ( $reseal ) {
	$table = $wpdb->prefix . 'sma_notification_audit';
	$rows  = $wpdb->get_results( "SELECT * FROM `{$table}` WHERE id > " . (int) $from . ' ORDER BY id ASC', ARRAY_A );
	$prev  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT record_hash FROM `{$table}` WHERE id = %d", (int) $from ) );

	$out['reseal_from']  = $from;
	$out['reseal_rows']  = count( (array) $rows );
	$out['reseal_probe'] = [];

	foreach ( (array) $rows as $row ) {
		// Dump (never silently drop) the probe verdict rows produced by the
		// tamper exercise: audit.verified records chained to a forged hash.
		if ( 'audit.verified' === (string) $row['event_type'] && 0 === strpos( (string) $row['prev_hash'], 'ffffffffff' ) ) {
			$out['reseal_probe'][] = [
				'id'          => (int) $row['id'],
				'event_type'  => (string) $row['event_type'],
				'detail_json' => (string) $row['detail_json'],
				'prev_hash'   => (string) $row['prev_hash'],
				'record_hash' => (string) $row['record_hash'],
				'created_at'  => (string) $row['created_at'],
			];
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE id = %d", (int) $row['id'] ) );
			continue;
		}
		$row['prev_hash'] = $prev;
		$hash             = AuditTrail::hashRecord( $prev, $row );
		$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET prev_hash = %s, record_hash = %s WHERE id = %d", $prev, $hash, (int) $row['id'] ) );
		$prev = $hash;
	}

	$out['audit_rows'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
	$service           = \SMA\Core\Notifications\Durable\NotificationRuntime::service( null, new \SMA\Core\Principal\WpPrincipalRepository() );
	$out['verify']     = $service->verifyAudit();
}

echo json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
if ( null !== $jsonPath ) {
	file_put_contents( $jsonPath, json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
}
