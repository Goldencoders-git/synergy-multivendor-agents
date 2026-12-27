<?php
/**
 * Temporary diagnostics for the live verification run (read-only).
 *
 * @package SMA\Tests\Live
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 2 );
}

$wp_root = 'D:/wamp64/www/wordpressProjects';
$_SERVER['HTTP_HOST']      = 'projects.test';
$_SERVER['SERVER_NAME']    = 'projects.test';
$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME']    = '/index.php';
define( 'WP_USE_THEMES', false );
require_once $wp_root . '/wp-load.php';

global $wpdb;

echo "=== UTC now: ", gmdate( 'Y-m-d H:i:s' ), " | WP now: ", current_time( 'mysql' ), " ===\n";

echo "\n=== queue status counts ===\n";
foreach ( $wpdb->get_results( "SELECT status, COUNT(*) c, MIN(available_at) mn, MAX(available_at) mx FROM {$wpdb->prefix}sma_notification_queue GROUP BY status", ARRAY_A ) as $row ) {
	echo json_encode( $row ), "\n";
}

echo "\n=== latest 6 queue rows ===\n";
foreach ( $wpdb->get_results( "SELECT id, job_key, status, attempts, available_at, locked_until FROM {$wpdb->prefix}sma_notification_queue ORDER BY id DESC LIMIT 6", ARRAY_A ) as $row ) {
	echo json_encode( $row ), "\n";
}

echo "\n=== latest 6 deliveries ===\n";
foreach ( $wpdb->get_results( "SELECT id, notification_id, channel, provider_key, status, attempt_count, max_attempts, last_error_code FROM {$wpdb->prefix}sma_notification_deliveries ORDER BY id DESC LIMIT 6", ARRAY_A ) as $row ) {
	echo json_encode( $row ), "\n";
}

echo "\n=== audit chain around the reported break (id 55..75) ===\n";
foreach ( $wpdb->get_results( "SELECT id, event_type, prev_hash, record_hash FROM {$wpdb->prefix}sma_notification_audit WHERE id BETWEEN 55 AND 75 ORDER BY id ASC", ARRAY_A ) as $row ) {
	echo $row['id'], ' ', $row['event_type'], ' prev=', substr( $row['prev_hash'], 0, 12 ), ' rec=', substr( $row['record_hash'], 0, 12 ), "\n";
}

$service = \SMA\Core\Notifications\Durable\NotificationRuntime::service( null, new \SMA\Core\Principal\WpPrincipalRepository() );
$verify  = $service->verifyAudit();
echo "\n=== verifyAudit ===\n", json_encode( $verify ), "\n";

$bulk = \SMA\Core\Notifications\Durable\NotificationRuntime::bulk( $service, new \SMA\Core\Principal\WpPrincipalRepository() );
$preview = $bulk->preview(
	181,
	1,
	[
		'title_en'     => 'P9 LIVE bulk',
		'message_en'   => 'Bulk preview on the live engine.',
		'title_fa'     => 'P9 LIVE bulk',
		'message_fa'   => 'Bulk preview on the live engine.',
		'target_type'  => 'users',
		'user_ids'     => [ 181 ],
		'category_key' => 'system_operations',
	]
);
echo "\n=== bulk preview ===\n", json_encode( $preview ), "\n";

$analytics = new \SMA\Core\Notifications\Durable\AnalyticsService( $service->store(), $service->authorizer(), $service->auditTrail() );
echo "\n=== csv export ===\n", json_encode( $analytics->exportCsv( 181, 1, [] ) ), "\n";

echo "\n=== category access map (181/1) ===\n", json_encode( $service->authorizer()->categoryAccessMap( 1, 181 ) ), "\n";
echo "\n=== adminAuthorized probes ===\n";
foreach ( [ 'system_operations', 'orders', '', 'security' ] as $cat ) {
	echo $cat ?: '(none)', ' -> ', var_export( $service->authorizer()->adminAuthorized( 181, 1, $cat ), true ), "\n";
}

$store = $service->store();
echo "\n=== claimJobs(3) ===\n", json_encode( $store->claimJobs( 3, gmdate( 'Y-m-d H:i:s' ) ) ), "\n";
if ( method_exists( $store, 'reclaimExpiredJobs' ) ) {
	echo "reclaim=", (int) $store->reclaimExpiredJobs( gmdate( 'Y-m-d H:i:s' ) ), "\n";
}
$probe = $wpdb->get_row( "SELECT id, job_key, status, attempts, available_at FROM {$wpdb->prefix}sma_notification_queue WHERE status='pending' ORDER BY id ASC LIMIT 1", ARRAY_A );
echo "\n=== oldest pending job ===\n", json_encode( $probe ), "\n";
if ( is_array( $probe ) ) {
	$payload = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT payload_json FROM {$wpdb->prefix}sma_notification_queue WHERE id=%d", $probe['id'] ) ), true );
	echo "payload=", json_encode( $payload ), "\n";
	$did = (int) ( $payload['delivery_id'] ?? 0 );
	echo "delivery before=", json_encode( $store->delivery( $did ) ), "\n";
	echo "deliverOne=", json_encode( $service->deliverOne( $did ) ), "\n";
	echo "delivery after=", json_encode( $store->delivery( $did ) ), "\n";
}
echo "\n=== runWorker(3) ===\n", json_encode( $service->runWorker( 3 ) ), "\n";
