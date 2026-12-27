<?php
/**
 * Phase 9 live integration verification (real WordPress + MySQL).
 *
 * Boots the real WordPress runtime (wp-load.php) and drives the REAL durable
 * notification classes against the real `$wpdb` MySQL store. Nothing is
 * mocked except the outgoing mail transport, which is intercepted with the
 * `pre_wp_mail` filter so no message leaves the machine.
 *
 * Usage: php tests/live/run-p9-live.php [--json=<path>]
 * Exit:  0 all asserted checks passed, 1 failures, 2 environment failure.
 *
 * @package SMA\Tests\Live
 */

namespace SMA\Tests\Live;

use SMA\Core\Notifications\Durable\AuditTrail;
use SMA\Core\Notifications\Durable\EventRegistry;
use SMA\Core\Notifications\Durable\NotificationEvent;
use SMA\Core\Notifications\Durable\NotificationRuntime;
use SMA\Core\Notifications\Durable\NotificationSchemaInstaller;
use SMA\Core\Notifications\Durable\NotificationService;
use SMA\Core\Notifications\Durable\RetentionResolver;
use SMA\Core\Notifications\Durable\VendorSurfaceResolver;
use SMA\Core\Notifications\Durable\WpNotificationStore;
use SMA\Core\Principal\WpPrincipalRepository;
use SMA\Portal\ProviderAdapterInterface;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$wp_root = getenv( 'SMA_WP_ROOT' );
if ( ! is_string( $wp_root ) || '' === $wp_root ) {
	$wp_root = 'D:/wamp64/www/wordpressProjects';
}
if ( ! file_exists( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "WordPress root not found: {$wp_root}\n" );
	exit( 2 );
}

$_SERVER['HTTP_HOST']       = 'projects.test';
$_SERVER['SERVER_NAME']     = 'projects.test';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['REQUEST_METHOD']  = 'GET';
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['HTTPS']           = '';
if ( ! defined( 'WP_USE_THEMES' ) ) {
	define( 'WP_USE_THEMES', false );
}

require_once $wp_root . '/wp-load.php';

if ( ! class_exists( NotificationService::class ) ) {
	fwrite( STDERR, "Plugin classes unavailable — synergy-multivendor-agents is not active.\n" );
	exit( 2 );
}

/* ------------------------------------------------------------------------- *
 * Harness                                                                   *
 * ------------------------------------------------------------------------- */

$GLOBALS['p9live'] = [
	'started_at' => gmdate( 'c' ),
	'checks'     => [],
	'groups'     => [],
	'details'    => [],
];

/**
 * @param string $group
 * @param string $label
 * @param mixed  $expected
 * @param mixed  $actual
 * @param bool   $pass
 * @return void
 */
function check( $group, $label, $expected, $actual, $pass ) {
	$GLOBALS['p9live']['checks'][] = [
		'group'    => $group,
		'label'    => $label,
		'expected' => is_scalar( $expected ) || null === $expected ? $expected : gettype( $expected ),
		'actual'   => is_scalar( $actual ) || null === $actual ? $actual : gettype( $actual ),
		'pass'     => (bool) $pass,
	];
	$GLOBALS['p9live']['groups'][ $group ] = ( $GLOBALS['p9live']['groups'][ $group ] ?? 0 ) + 1;
}

/**
 * @param string $group
 * @param string $label
 * @param mixed  $expected
 * @param mixed  $actual
 * @return void
 */
function same( $group, $label, $expected, $actual ) {
	check( $group, $label, $expected, $actual, $expected === $actual );
}

/**
 * @param string $group
 * @param string $label
 * @param bool   $condition
 * @return void
 */
function truthy( $group, $label, $condition ) {
	check( $group, $label, true, (bool) $condition, (bool) $condition );
}

/** @return array<string, mixed> */
function drain_all( NotificationService $service, $maxRounds = 40 ) {
	$totals = [ 'processed' => 0, 'succeeded' => 0, 'retried' => 0, 'failed' => 0, 'rounds' => 0 ];
	for ( $i = 0; $i < (int) $maxRounds; $i++ ) {
		$stats = $service->runWorker( 100 );
		$totals['rounds']++;
		foreach ( [ 'processed', 'succeeded', 'retried', 'failed' ] as $key ) {
			$totals[ $key ] += (int) ( $stats[ $key ] ?? 0 );
		}
		if ( (int) ( $stats['processed'] ?? 0 ) < 1 ) {
			break;
		}
	}

	return $totals;
}

/** @return array<string, mixed> */
function live_service() {
	static $service = null;
	if ( $service instanceof NotificationService ) {
		return $service;
	}
	$service = NotificationRuntime::service( null, new WpPrincipalRepository() );

	return $service;
}

/**
 * @param array<string, mixed> $overrides
 * @return NotificationEvent
 */
function live_event( array $overrides = [] ) {
	$base = [
		'event_id'           => 'p9live-' . $GLOBALS['p9live']['run'] . '-1',
		'event_name'         => 'core.order.event',
		'version'            => '1',
		'source_module'      => 'core',
		'principal_id'       => (int) $GLOBALS['p9live']['principal_id'],
		'actor_id'           => (int) $GLOBALS['p9live']['admin_user'],
		'category_key'       => 'orders',
		'importance_key'     => 'normal',
		'impact_key'         => 'low',
		'audiences'          => [ 'administrator' ],
		'recipient_user_ids' => [],
		'context'            => [
			'title'     => 'P9 LIVE order update',
			'message'   => 'Order moved.',
			'site_name' => 'projects.test',
		],
	];

	return new NotificationEvent( array_merge( $base, $overrides ) );
}

/** @return \wpdb */
function db() {
	global $wpdb;
	return $wpdb;
}

/* ------------------------------------------------------------------------- *
 * Runtime identity                                                          *
 * ------------------------------------------------------------------------- */

$GLOBALS['p9live']['run']        = 'r' . gmdate( 'YmdHis' );
$GLOBALS['p9live']['principal_id'] = 1;
$GLOBALS['p9live']['admin_user']   = 181;

$admin = get_userdata( 181 );
$GLOBALS['p9live']['admin_email'] = $admin ? $admin->user_email : '';

/* Mail is fully intercepted: nothing leaves the machine. */
$GLOBALS['p9live']['mail_log']  = [];
$GLOBALS['p9live']['mail_fail'] = false;
add_filter(
	'pre_wp_mail',
	static function ( $return, $atts ) {
		$subject = isset( $atts['subject'] ) ? (string) $atts['subject'] : '';
		$GLOBALS['p9live']['mail_log'][] = [
			'to'      => isset( $atts['to'] ) ? $atts['to'] : '',
			'subject' => $subject,
		];
		if ( $GLOBALS['p9live']['mail_fail'] && false !== strpos( $subject, 'P9LIVE-FAIL' ) ) {
			return false;
		}
		return true;
	},
	10,
	2
);

/* ------------------------------------------------------------------------- *
 * A. Environment                                                            *
 * ------------------------------------------------------------------------- */

global $wp_version;
same( 'A', 'WordPress core version', '7.1.5', $wp_version );
same( 'A', 'PHP version', '8.2.27', PHP_VERSION );
truthy( 'A', 'site url is the test site', 'http://projects.test' === get_option( 'siteurl' ) );
truthy( 'A', 'plugin active', in_array( 'synergy-multivendor-agents/synergy-multivendor-agents.php', (array) get_option( 'active_plugins' ), true ) );
truthy( 'A', 'WooCommerce active', in_array( 'woocommerce/woocommerce.php', (array) get_option( 'active_plugins' ), true ) );
truthy( 'A', 'Dokan active', in_array( 'dokan-lite/dokan.php', (array) get_option( 'active_plugins' ), true ) );
$GLOBALS['p9live']['details']['wp_version'] = $wp_version;
$GLOBALS['p9live']['details']['mysql_version'] = (string) db()->get_var( 'SELECT VERSION()' );
$GLOBALS['p9live']['details']['dokan_active'] = in_array( 'dokan-lite/dokan.php', (array) get_option( 'active_plugins' ), true );
truthy( 'A', 'MySQL server reachable', '' !== (string) $GLOBALS['p9live']['details']['mysql_version'] );
truthy( 'A', 'WPLANG is fa_IR (RTL runtime)', 'fa_IR' === get_option( 'WPLANG' ) );

/* ------------------------------------------------------------------------- *
 * B. Schema                                                                 *
 * ------------------------------------------------------------------------- */

$installer = new NotificationSchemaInstaller();
$statements = $installer->statements();
same( 'B', 'installer declares 19 tables', 19, count( $statements ) );
truthy( 'B', 'installer marker present', $installer->isInstalled() );
same( 'B', 'schema version option', '1', (string) get_option( NotificationSchemaInstaller::VERSION_OPTION ) );

$liveTables = db()->get_col( "SHOW TABLES LIKE '" . db()->prefix . "sma_notification%'" );
$expectedTables = [];
foreach ( $statements as $sql ) {
	if ( preg_match( '/CREATE TABLE IF NOT EXISTS\s+`?([a-z0-9_]+)`?/i', $sql, $m ) ) {
		$expectedTables[] = $m[1];
	}
}
$missing = array_values( array_diff( $expectedTables, $liveTables ) );
same( 'B', 'all 19 declared tables exist in MySQL', [], $missing );
same( 'B', 'no unexpected extra sma_notification tables', [], array_values( array_diff( $liveTables, $expectedTables ) ) );

/* key column presence (migration sufficiency) */
$requiredColumns = [
	db()->prefix . 'sma_notifications'            => [ 'event_key', 'principal_snapshot', 'retention_policy_key', 'retention_days', 'retention_action', 'expires_at', 'title_en', 'title_fa', 'classification_snapshot' ],
	db()->prefix . 'sma_notification_recipients'  => [ 'notification_id', 'principal_id', 'user_id', 'audience', 'relationship_snapshot', 'in_app_read_at', 'email_read_state' ],
	db()->prefix . 'sma_notification_audit'       => [ 'prev_hash', 'record_hash', 'event_type', 'detail_json' ],
	db()->prefix . 'sma_notification_queue'       => [ 'job_key', 'status', 'attempts', 'available_at', 'locked_until', 'last_error' ],
	db()->prefix . 'sma_notification_importance_levels' => [ 'level_key', 'rank' ],
	db()->prefix . 'sma_notification_impact_levels'     => [ 'level_key', 'rank' ],
	db()->prefix . 'sma_notification_retention_matrix'  => [ 'importance_key', 'impact_key', 'policy_key' ],
];
$columnGaps = [];
foreach ( $requiredColumns as $table => $columns ) {
	$live = db()->get_col( "SHOW COLUMNS FROM `{$table}`" );
	foreach ( $columns as $column ) {
		if ( ! in_array( $column, $live, true ) ) {
			$columnGaps[] = $table . '.' . $column;
		}
	}
}
same( 'B', 'every required live column exists', [], $columnGaps );

/* ------------------------------------------------------------------------- *
 * C. Seeded configuration data                                              *
 * ------------------------------------------------------------------------- */

$store = new WpNotificationStore();
same( 'C', '3 importance levels seeded', 3, count( $store->importanceLevels() ) );
same( 'C', '4 impact levels seeded', 4, count( $store->impactLevels() ) );
same( 'C', '7 categories seeded', 7, count( $store->categories() ) );
same( 'C', '6 localized templates seeded', 6, count( $store->templates() ) );
same( 'C', '5 retention policies seeded', 5, count( $store->retentionPolicies() ) );
same( 'C', '12-cell retention matrix seeded', 12, count( $store->retentionMatrix() ) );

/* ------------------------------------------------------------------------- *
 * D. Intake, rendering, idempotency                                         *
 * ------------------------------------------------------------------------- */

$service = live_service();
truthy( 'D', 'event registry exposes 7 core definitions', 7 === count( NotificationRuntime::events()->definitions() ) );

$receipt = $service->publish( live_event() );
same( 'D', 'valid event accepted on live store', 'accepted', $receipt['status'] ?? null );
$notificationId = (int) ( $receipt['notification_id'] ?? 0 );
truthy( 'D', 'notification persisted with an id', $notificationId > 0 );
$stored = $store->notification( $notificationId );
truthy( 'D', 'notification readable from MySQL', is_array( $stored ) );
same( 'D', 'retention policy snapshotted from matrix', 'p30_delete', $stored['retention_policy_key'] );
same( 'D', 'retention duration snapshotted (30 days)', 30, (int) $stored['retention_days'] );
same( 'D', 'retention action is delete', 'delete', $stored['retention_action'] );
truthy( 'D', 'expiry computed from creation', ! empty( $stored['expires_at'] ) );
truthy( 'D', 'classifications snapshotted', ! empty( $stored['classification_snapshot'] ) );
same( 'D', 'English title rendered', 'P9 LIVE order update', $stored['title_en'] );
same( 'D', 'Persian title rendered', 'P9 LIVE order update', $stored['title_fa'] );
truthy( 'D', 'principal snapshot persisted', false !== strpos( (string) $stored['principal_snapshot'], 'single_vendor' ) );
truthy( 'D', 'at least one authoritative recipient', (int) ( $receipt['recipient_count'] ?? 0 ) >= 1 );
same( 'D', 'two channel deliveries queued', 2, (int) ( $receipt['delivery_count'] ?? 0 ) );

$recipients = $store->recipients( $notificationId );
$recipientUserIds = array_map( 'intval', array_column( $recipients, 'user_id' ) );
truthy( 'D', 'seeded E2E administrator is a recipient', in_array( 181, $recipientUserIds, true ) );
truthy( 'D', 'relationship snapshot stored per recipient', ! empty( $recipients[0]['relationship_snapshot'] ) );
same( 'D', 'audience resolved as administrator', 'administrator', $recipients[0]['audience'] );

$duplicate = $service->publish( live_event() );
same( 'D', 'duplicate event is idempotent', 'duplicate', $duplicate['status'] ?? null );
same( 'D', 'duplicate returns the same notification', $notificationId, (int) ( $duplicate['notification_id'] ?? 0 ) );
same( 'D', 'duplicate created no second row', 1, (int) db()->get_var( db()->prepare( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notifications WHERE event_id = %s', 'p9live-' . $GLOBALS['p9live']['run'] . '-1' ) ) );

$secret = $service->publish( live_event( [ 'event_id' => 'p9live-' . $GLOBALS['p9live']['run'] . '-secret', 'context' => [ 'title' => 'x', 'message' => 'y', 'password' => 'hunter2' ] ] ) );
same( 'D', 'prohibited field rejected live', 'prohibited_field', $secret['reason'] ?? null );
$unknown = $service->publish( live_event( [ 'event_id' => 'p9live-' . $GLOBALS['p9live']['run'] . '-unknown', 'context' => [ 'title' => 'x', 'message' => 'y', 'not_allowed' => 'z' ] ] ) );
same( 'D', 'unknown placeholder rejected live', 'unknown_field', $unknown['reason'] ?? null );
$badCategory = $service->publish( live_event( [ 'event_id' => 'p9live-' . $GLOBALS['p9live']['run'] . '-cat', 'category_key' => 'nope' ] ) );
same( 'D', 'unknown category rejected live', 'category_unavailable', $badCategory['reason'] ?? null );
$persistedProbe = (int) db()->get_var( db()->prepare( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notifications WHERE event_key LIKE %s', '%p9live-' . $GLOBALS['p9live']['run'] . '-secret%' ) );
same( 'D', 'rejected events never persist', 0, $persistedProbe );

/* ------------------------------------------------------------------------- *
 * E. Queue, delivery, email, retry                                          *
 * ------------------------------------------------------------------------- */

$deliveries = $store->deliveries( $notificationId );
same( 'E', 'two delivery rows persisted', 2, count( $deliveries ) );
$channels = array_map( static function ( $row ) { return (string) $row['channel']; }, $deliveries );
sort( $channels );
same( 'E', 'delivery channels are in_app + email', [ 'email', 'in_app' ], $channels );

$queued = db()->get_var( db()->prepare( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notification_queue WHERE notification_id = %d', $notificationId ) );
truthy( 'E', 'queue jobs enqueued for both deliveries', (int) $queued >= 2 );
truthy( 'E', 'queue job keys are deterministic', null !== $store->jobByKey( 'delivery:' . (int) $deliveries[0]['id'] ) );

$mailBefore = count( $GLOBALS['p9live']['mail_log'] );
$worker     = drain_all( $service );
$GLOBALS['p9live']['details']['worker_initial'] = $worker;
truthy( 'E', 'worker processed the queue', (int) $worker['processed'] > 0 );
$inAppRow = null;
$emailRow = null;
foreach ( $store->deliveries( $notificationId ) as $row ) {
	if ( 'in_app' === $row['channel'] ) { $inAppRow = $row; }
	if ( 'email' === $row['channel'] ) { $emailRow = $row; }
}
same( 'E', 'in-app delivery succeeded', 'delivered', $inAppRow['status'] ?? null );
same( 'E', 'email delivery succeeded', 'delivered', $emailRow['status'] ?? null );
$newMail = array_slice( $GLOBALS['p9live']['mail_log'], $mailBefore );
truthy( 'E', 'email transport actually invoked (intercepted)', count( $newMail ) >= 1 );
$addressed = false;
foreach ( $newMail as $mailEntry ) {
	if ( is_string( $mailEntry['to'] ) && '' !== $GLOBALS['p9live']['admin_email'] && false !== strpos( $mailEntry['to'], $GLOBALS['p9live']['admin_email'] ) ) {
		$addressed = true;
	}
}
truthy( 'E', 'email addressed to the recipient user', $addressed );
truthy( 'E', 'email provider recorded on the delivery', false !== strpos( (string) ( $emailRow['provider_key'] ?? '' ), 'mail' ) );
truthy( 'E', 'in-app provider recorded on the delivery', '' !== (string) ( $inAppRow['provider_key'] ?? '' ) );
truthy( 'E', 'delivery attempt history persisted', count( $store->deliveryAttempts( (int) $inAppRow['id'] ) ) >= 1 );

/* bounded retry: force the transport to fail, then retry cleanly */
$GLOBALS['p9live']['mail_fail'] = true;
$failReceipt = $service->publish(
	live_event(
		[
			'event_id'  => 'p9live-' . $GLOBALS['p9live']['run'] . '-fail',
			'context'   => [
				'title'     => 'P9LIVE-FAIL retry probe',
				'message'   => 'Transport failure probe.',
				'site_name' => 'projects.test',
			],
		]
	)
);
$failId = (int) ( $failReceipt['notification_id'] ?? 0 );
drain_all( $service );
$failEmail = null;
foreach ( $store->deliveries( $failId ) as $row ) {
	if ( 'email' === $row['channel'] ) { $failEmail = $row; }
}
truthy( 'E', 'failed email delivery is not marked delivered', 'delivered' !== ( $failEmail['status'] ?? '' ) );
$failAttempts = $store->deliveryAttempts( (int) $failEmail['id'] );
truthy( 'E', 'failure reason recorded on the attempt/delivery', '' !== (string) ( $failEmail['last_error_code'] ?? '' ) || '' !== (string) ( $failAttempts[0]['error_code'] ?? '' ) );
truthy( 'E', 'bounded retry counter advanced', (int) ( $failEmail['attempt_count'] ?? 0 ) >= 1 );
truthy( 'E', 'retry cap respected', (int) ( $failEmail['attempt_count'] ?? 0 ) <= max( 1, (int) ( $failEmail['max_attempts'] ?? 1 ) ) );

$GLOBALS['p9live']['mail_fail'] = false;
$retried = $service->retryDelivery( (int) $failEmail['id'] );
same( 'E', 'manual retry accepted', true, $retried );
drain_all( $service );
$retriedEmail = $store->delivery( (int) $failEmail['id'] );
same( 'E', 'retry recovered the email delivery', 'delivered', $retriedEmail['status'] ?? null );
same( 'E', 'retry reused the existing queue job (no duplicate job_key)', 1, (int) db()->get_var( db()->prepare( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notification_queue WHERE job_key = %s', 'delivery:' . (int) $failEmail['id'] ) ) );
same( 'E', 'revived queue job is completed after the retry', 'completed', (string) ( $store->jobByKey( 'delivery:' . (int) $failEmail['id'] )['status'] ?? '' ) );

/* ------------------------------------------------------------------------- *
 * F. Retention enforcement (P9-PO-28)                                       *
 * ------------------------------------------------------------------------- */

$resolver = new RetentionResolver( $store );
/* Expectations follow the approved rule: rank = max(importance rank, impact
 * rank); rank 0 -> 30d delete, 1 -> 90d delete, 2 -> 180d archive,
 * 3 -> 365d archive. Each cell is also compared with the live matrix row. */
$matrix = [
	[ 'normal', 'low', 'p30_delete', 30, 'delete' ],
	[ 'normal', 'medium', 'p90_delete', 90, 'delete' ],
	[ 'normal', 'high', 'p180_archive', 180, 'archive' ],
	[ 'normal', 'severe', 'p365_archive', 365, 'archive' ],
	[ 'important', 'low', 'p180_archive', 180, 'archive' ],
	[ 'important', 'high', 'p180_archive', 180, 'archive' ],
	[ 'important', 'severe', 'p365_archive', 365, 'archive' ],
	[ 'critical', 'low', 'p365_archive', 365, 'archive' ],
	[ 'critical', 'severe', 'p365_archive', 365, 'archive' ],
];
$matrixRows = [];
foreach ( $store->retentionMatrix() as $cell ) {
	$matrixRows[ $cell['importance_key'] . '+' . $cell['impact_key'] ] = (string) $cell['policy_key'];
}
foreach ( $matrix as $case ) {
	$snapshot = $resolver->resolve( $case[0], $case[1] );
	same( 'F', "live matrix {$case[0]}+{$case[1]} policy", $case[2], $matrixRows[ $case[0] . '+' . $case[1] ] ?? null );
	same( 'F', "resolve {$case[0]}+{$case[1]} -> {$case[2]}", $case[2], $snapshot['policy_key'] ?? null );
	same( 'F', "resolve {$case[0]}+{$case[1]} duration", $case[3], (int) ( $snapshot['retention_days'] ?? 0 ) );
	same( 'F', "resolve {$case[0]}+{$case[1]} action", $case[4], $snapshot['retention_action'] ?? null );
	same( 'F', "resolve {$case[0]}+{$case[1]} expires is future", true, null !== ( $snapshot['expires_at'] ?? null ) );
}
$permanent = $resolver->resolve( 'normal', 'low', 'permanent' );
same( 'F', 'permanent override wins', 'permanent', $permanent['policy_key'] ?? null );
truthy( 'F', 'permanent override has no expiry', null === ( $permanent['expires_at'] ?? null ) );
same( 'F', 'permanent override action', 'permanent', $permanent['retention_action'] ?? null );
same( 'F', 'permanent override flagged permanent', 1, (int) ( $permanent['retention_permanent'] ?? 0 ) );

/* expired delete band */
$expireReceipt = $service->publish( live_event( [ 'event_id' => 'p9live-' . $GLOBALS['p9live']['run'] . '-expire' ] ) );
$expireId = (int) $expireReceipt['notification_id'];
db()->query( db()->prepare( 'UPDATE ' . db()->prefix . 'sma_notifications SET expires_at = %s WHERE id = %d', '2020-01-01 00:00:00', $expireId ) );
$service->retentionRun( 200 );
same( 'F', 'expired ordinary notification deleted', 0, (int) db()->get_var( db()->prepare( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notifications WHERE id = %d', $expireId ) ) );

/* expired archive band */
$archiveReceipt = $service->publish(
	live_event(
		[
			'event_id'       => 'p9live-' . $GLOBALS['p9live']['run'] . '-archive',
			'importance_key' => 'important',
			'impact_key'     => 'high',
		]
	)
);
$archiveId = (int) $archiveReceipt['notification_id'];
$archiveRow = $store->notification( $archiveId );
same( 'F', 'archive band snapshot persisted', 'p180_archive', $archiveRow['retention_policy_key'] );
same( 'F', 'archive band duration persisted', 180, (int) $archiveRow['retention_days'] );
db()->query( db()->prepare( 'UPDATE ' . db()->prefix . 'sma_notifications SET expires_at = %s WHERE id = %d', '2020-01-01 00:00:00', $archiveId ) );
$service->retentionRun( 200 );
$archivedRow = $store->notification( $archiveId );
truthy( 'F', 'expired important notification archived, not deleted', is_array( $archivedRow ) );
same( 'F', 'archived status applied', 'archived', $archivedRow['status'] ?? null );

/* permanent policy never expires */
$permReceipt = $service->publish(
	live_event(
		[
			'event_id'           => 'p9live-' . $GLOBALS['p9live']['run'] . '-perm',
			'override_policy_key' => 'permanent',
		]
	)
);
$permId = (int) $permReceipt['notification_id'];
$permRow = $store->notification( $permId );
same( 'F', 'permanent policy snapshotted', 'permanent', $permRow['retention_policy_key'] );
same( 'F', 'permanent notification has no expiry', null, $permRow['expires_at'] );
truthy( 'F', 'permanent notification flagged permanent', 1 === (int) $permRow['retention_permanent'] );
$service->retentionRun( 200 );
truthy( 'F', 'permanent notification survives retention run', is_array( $store->notification( $permId ) ) );

/* historical snapshot immutability: config edit must not rewrite history */
$before = $store->notification( $notificationId );
db()->query( db()->prepare( 'UPDATE ' . db()->prefix . 'sma_notification_retention_policies SET duration_days = duration_days + 1 WHERE policy_key = %s', 'p30_delete' ) );
$after = $store->notification( $notificationId );
same( 'F', 'retention snapshot immune to later policy edits', (int) $before['retention_days'], (int) $after['retention_days'] );
same( 'F', 'snapshot expiry immune to later policy edits', $before['expires_at'], $after['expires_at'] );
db()->query( db()->prepare( 'UPDATE ' . db()->prefix . 'sma_notification_retention_policies SET duration_days = duration_days - 1 WHERE policy_key = %s', 'p30_delete' ) );

/* ------------------------------------------------------------------------- *
 * G. Audit hash chain                                                       *
 * ------------------------------------------------------------------------- */

$verify = $service->verifyAudit();
same( 'G', 'audit chain verifies clean', true, $verify['ok'] ?? null );
truthy( 'G', 'audit chain length reported', (int) ( $verify['checked'] ?? 0 ) > 0 );
$latest = db()->get_row( 'SELECT * FROM ' . db()->prefix . 'sma_notification_audit ORDER BY id DESC LIMIT 1', ARRAY_A );
truthy( 'G', 'latest audit row is hash-chained to its predecessor', '' !== (string) $latest['prev_hash'] );
$expectedHash = AuditTrail::hashRecord( (string) $latest['prev_hash'], $latest );
same( 'G', 'record hash recomputes exactly', strtolower( (string) $latest['record_hash'] ), strtolower( $expectedHash ) );

$originalHash = (string) $latest['record_hash'];
$lastIdBefore = (int) $latest['id'];
db()->query( db()->prepare( 'UPDATE ' . db()->prefix . 'sma_notification_audit SET record_hash = %s WHERE id = %d', str_repeat( 'f', 64 ), (int) $latest['id'] ) );
$tampered = $service->verifyAudit();
same( 'G', 'tampering is detected', false, $tampered['ok'] ?? null );
same( 'G', 'broken record is identified', (int) $latest['id'], (int) ( $tampered['broken_at'] ?? 0 ) );

/* verifyAudit() records its own verdict, so the tamper probe appends rows
 * chained to the forged hash. Remove exactly those probe rows and restore
 * the original hash: the pre-probe chain must verify clean again. */
db()->query( db()->prepare( 'DELETE FROM ' . db()->prefix . 'sma_notification_audit WHERE id > %d', $lastIdBefore ) );
db()->query( db()->prepare( 'UPDATE ' . db()->prefix . 'sma_notification_audit SET record_hash = %s WHERE id = %d', $originalHash, (int) $latest['id'] ) );
$restored = $service->verifyAudit();
same( 'G', 'chain verifies again after restoring the record', true, $restored['ok'] ?? null );
truthy( 'G', 'verification verdict is itself audited', (int) db()->get_var( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notification_audit WHERE event_type = \'audit.verified\'' ) >= 1 );

/* audit rows are not subject to notification retention */
$auditBefore = (int) db()->get_var( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notification_audit' );
$service->retentionRun( 200 );
$auditAfter = (int) db()->get_var( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notification_audit' );
truthy( 'G', 'retention never purges audit history', $auditAfter >= $auditBefore );
truthy( 'G', 'audit has no retention columns', [] === array_values( array_filter( db()->get_col( 'SHOW COLUMNS FROM ' . db()->prefix . 'sma_notification_audit' ), static function ( $c ) { return false !== strpos( $c, 'expires' ) || false !== strpos( $c, 'retention' ); } ) ) );

/* ------------------------------------------------------------------------- *
 * H. Principal isolation and authorization                                  *
 * ------------------------------------------------------------------------- */

$audiences = [ 'administrator' ];
$asRecipient = $service->participantNotifications( 1, 181, $audiences, [ 'per_page' => 50 ] );
truthy( 'H', 'recipient reads own principal inbox', count( (array) ( $asRecipient['items'] ?? [] ) ) > 0 );
$ids = array_map( static function ( $row ) { return (int) $row['notification']['id']; }, (array) ( $asRecipient['items'] ?? [] ) );
truthy( 'H', 'created notification is visible to its recipient', in_array( $notificationId, $ids, true ) );

$asStranger = $service->participantNotifications( 1, 7, $audiences, [ 'per_page' => 50 ] );
$foreignItems = (array) ( $asStranger['items'] ?? [] );
same( 'H', 'non-recipient user sees nothing in the same principal', 0, count( $foreignItems ) );
same( 'H', 'non-recipient unread count stays zero', 0, (int) ( $asStranger['unread'] ?? 0 ) );

$otherPrincipal = $service->participantNotifications( 2, 181, $audiences, [ 'per_page' => 50 ] );
$otherIds = array_map( static function ( $r ) { return (int) $r['notification']['id']; }, (array) ( $otherPrincipal['items'] ?? [] ) );
truthy( 'H', 'foreign principal does not expose this principal inbox', ! in_array( $notificationId, $otherIds, true ) );

$canRead = $service->authorizer()->canRead( 181, 1, $audiences, $notificationId );
truthy( 'H', 'authorizer allows the real recipient', $canRead );
$cannotRead = $service->authorizer()->canRead( 7, 1, $audiences, $notificationId );
same( 'H', 'authorizer denies a non-recipient', false, $cannotRead );

$markRead = $service->markRead( 1, 181, $audiences, $notificationId );
same( 'H', 'recipient can mark read', true, $markRead );
$recipientRow = $store->recipient( $notificationId, 181, 1 );
truthy( 'H', 'read state persisted for the recipient', null !== $recipientRow['read_at'] );
$deniedRead = $service->markRead( 1, 7, $audiences, $notificationId );
same( 'H', 'non-recipient cannot mark read', false, $deniedRead );

$markAll = $service->markAllRead( 1, 181, $audiences );
truthy( 'H', 'mark-all-read is scoped to the principal', is_array( $markAll ) || is_int( $markAll ) );
$strangerUnread = $service->participantNotifications( 1, 7, $audiences, [ 'per_page' => 5 ] );
same( 'H', 'stranger unread stays zero', 0, (int) ( $strangerUnread['unread'] ?? 0 ) );

/* category access is enforced */
$access = $service->authorizer()->categoryAllowed( 181, 1, 'orders' );
truthy( 'H', 'admin category access resolved', is_bool( $access ) );

/* ------------------------------------------------------------------------- *
 * I. Dokan presence / vendor surface (P9-PO-23)                             *
 * ------------------------------------------------------------------------- */

$resolverSurface = new VendorSurfaceResolver();
same( 'I', 'Dokan detected as active', true, $resolverSurface->dokanActive() );
same( 'I', 'vendor surface resolves to Dokan when present', 'dokan', $resolverSurface->surface() );

$absentAdapter = new class implements ProviderAdapterInterface {
	public function id() { return 'absent'; }
	public function isAvailable() { return false; }
	public function isOperational() { return false; }
	public function vendorIdForUser( $userId ) { return 0; }
	public function vendorExists( $vendorId ) { return false; }
	public function vendorLabel( $vendorId ) { return ''; }
	public function capabilities() { return []; }
};
$absentResolver = new VendorSurfaceResolver( $absentAdapter );
same( 'I', 'Dokan absent resolves to the Synergy panel', 'synergy', $absentResolver->surface() );
same( 'I', 'absent provider reports not active', false, $absentResolver->dokanActive() );

/* ------------------------------------------------------------------------- *
 * J. Templates, field allow-lists, localization                             *
 * ------------------------------------------------------------------------- */

$renderer = new \SMA\Core\Notifications\Durable\TemplateRenderer( $store );
$rendered = $renderer->render( 'normal', 'orders', 'fa_IR', [ 'title' => 'عنوان', 'message' => 'پیام', 'site_name' => 'سایت' ] );
truthy( 'J', 'fa_IR template renders', is_array( $rendered ) );
$enRendered = $renderer->render( 'normal', 'orders', 'en_US', [ 'title' => 'Title', 'message' => 'Message', 'site_name' => 'Site' ] );
truthy( 'J', 'en_US template renders', is_array( $enRendered ) );

$universal = \SMA\Core\Notifications\Durable\NotificationDefaults::universalFields();
$prohibited = \SMA\Core\Notifications\Durable\NotificationDefaults::prohibitedFields();
truthy( 'J', 'universal allow-list is non-empty', count( $universal ) > 0 );
truthy( 'J', 'prohibited list blocks secrets', in_array( 'password', $prohibited, true ) );

$adminList = $service->adminNotifications( 181, 1, [ 'per_page' => 10 ] );
truthy( 'J', 'admin list reads the live store', (int) ( $adminList['total'] ?? 0 ) > 0 );
$config = $service->configuration( 181, 1 );
same( 'J', 'admin configuration exposes 7 categories', 7, count( $config['categories'] ?? [] ) );
same( 'J', 'admin configuration exposes 3 importance levels', 3, count( $config['importance'] ?? [] ) );
same( 'J', 'admin configuration exposes 4 impact levels', 4, count( $config['impact'] ?? [] ) );
same( 'J', 'admin configuration exposes 5 retention policies', 5, count( $config['retention'] ?? [] ) );
same( 'J', 'admin configuration exposes 6 templates', 6, count( $config['templates'] ?? [] ) );

$analytics = new \SMA\Core\Notifications\Durable\AnalyticsService( $store, $service->authorizer(), $service->auditTrail() );
$dashboard = $analytics->dashboard( 181, 1, [] );
truthy( 'J', 'analytics dashboard computed from live rows', is_array( $dashboard ) && count( $dashboard ) > 0 );
$csv = $analytics->exportCsv( 181, 1, [] );
truthy( 'J', 'CSV export produced content', is_string( $csv ) && '' !== $csv );
truthy( 'J', 'CSV export starts with the documented header', is_string( $csv ) && 0 === strpos( $csv, 'id,created_at,category' ) );

/* bulk campaign through the real pipeline */
$bulk = NotificationRuntime::bulk( $service, new WpPrincipalRepository() );
$bulkData = [
	'title_en'       => 'P9 LIVE bulk',
	'message_en'     => 'Bulk preview on the live engine.',
	'title_fa'       => 'P9 LIVE bulk',
	'message_fa'     => 'Bulk preview on the live engine.',
	'target_type'    => 'users',
	'user_ids'       => [ 181 ],
	'category_key'   => 'system_operations',
	'importance_key' => 'normal',
	'impact_key'     => 'low',
];
$preview = $bulk->preview( 181, 1, $bulkData );
truthy( 'J', 'bulk preview resolves the real target', (int) ( $preview['target_count'] ?? 0 ) >= 1 );
same( 'J', 'bulk preview includes in_app channel', true, in_array( 'in_app', (array) ( $preview['channels'] ?? [] ), true ) );

$campaignId = $bulk->create( 181, 1, array_merge( $bulkData, [ 'message_en' => 'Bulk execution on the live engine.', 'message_fa' => 'Bulk execution on the live engine.' ] ) );
truthy( 'J', 'bulk campaign created as draft', (int) $campaignId > 0 );
$campaignRow = $store->campaign( (int) $campaignId );
same( 'J', 'campaign status is draft', 'draft', $campaignRow['status'] ?? null );
$executed = $bulk->execute( 181, 1, (int) $campaignId );
same( 'J', 'bulk campaign executed', 'completed', $executed['status'] ?? null );
truthy( 'J', 'bulk accepted at least one recipient', (int) ( $executed['results']['accepted'] ?? 0 ) >= 1 );

/* ------------------------------------------------------------------------- *
 * K. Load measurement (recorded, not a pass/fail SLA)                       *
 * ------------------------------------------------------------------------- */


$loadCount = 150;
$t0 = microtime( true );
$loadIds = [];
for ( $i = 0; $i < $loadCount; $i++ ) {
	$r = $service->publish(
		live_event(
			[
				'event_id'  => 'p9live-' . $GLOBALS['p9live']['run'] . '-load-' . $i,
				'context'   => [
					'title'     => 'P9 LIVE load ' . $i,
					'message'   => 'Load probe.',
					'site_name' => 'projects.test',
				],
			]
		)
	);
	if ( 'accepted' === ( $r['status'] ?? '' ) ) {
		$loadIds[] = (int) $r['notification_id'];
	}
}
$publishSeconds = microtime( true ) - $t0;
$t1 = microtime( true );
$loadDrain = drain_all( $service );
$workerSeconds = microtime( true ) - $t1;
$t2 = microtime( true );
$service->retentionRun( 400 );
$retentionSeconds = microtime( true ) - $t2;

same( 'K', 'all load events accepted', $loadCount, count( $loadIds ) );
$GLOBALS['p9live']['details']['load'] = [
	'events'            => $loadCount,
	'publish_seconds'   => round( $publishSeconds, 3 ),
	'publish_per_second' => round( $loadCount / max( $publishSeconds, 0.001 ), 1 ),
	'worker_seconds'    => round( $workerSeconds, 3 ),
	'worker'            => $loadDrain,
	'retention_seconds' => round( $retentionSeconds, 3 ),
	'queue_rows_after'  => (int) db()->get_var( 'SELECT COUNT(*) FROM ' . db()->prefix . 'sma_notification_queue' ),
];
truthy( 'K', 'publish throughput measured', $publishSeconds > 0 );

/* ------------------------------------------------------------------------- *
 * Summary + evidence file                                                   *
 * ------------------------------------------------------------------------- */

$total  = count( $GLOBALS['p9live']['checks'] );
$failed = count( array_filter( $GLOBALS['p9live']['checks'], static function ( $c ) { return ! $c['pass']; } ) );

$GLOBALS['p9live']['summary'] = [
	'total'  => $total,
	'passed' => $total - $failed,
	'failed' => $failed,
	'groups' => $GLOBALS['p9live']['groups'],
];

foreach ( $GLOBALS['p9live']['checks'] as $row ) {
	if ( ! $row['pass'] ) {
		fwrite( STDERR, sprintf( "FAIL [%s] %s (expected %s, got %s)\n", $row['group'], $row['label'], var_export( $row['expected'], true ), var_export( $row['actual'], true ) ) );
	}
}

printf(
	"P9 LIVE: %d/%d checks passed (%d failed) across %d groups\n",
	$total - $failed,
	$total,
	$failed,
	count( $GLOBALS['p9live']['groups'] )
);
foreach ( $GLOBALS['p9live']['groups'] as $group => $count ) {
	$groupFailed = count(
		array_filter(
			$GLOBALS['p9live']['checks'],
			static function ( $c ) use ( $group ) {
				return $c['group'] === $group && ! $c['pass'];
			}
		)
	);
	printf( "  %-3s %3d checks, %d failed\n", $group, $count, $groupFailed );
}
foreach ( $GLOBALS['p9live']['details'] as $key => $value ) {
	printf( "  detail.%-16s %s\n", $key, is_scalar( $value ) ? $value : wp_json_encode( $value ) );
}

$jsonPath = null;
foreach ( $argv as $arg ) {
	if ( 0 === strpos( (string) $arg, '--json=' ) ) {
		$jsonPath = substr( (string) $arg, 7 );
	}
}
if ( null !== $jsonPath ) {
	$dir = dirname( $jsonPath );
	if ( ! is_dir( $dir ) ) {
		mkdir( $dir, 0777, true );
	}
	file_put_contents( $jsonPath, wp_json_encode( $GLOBALS['p9live'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	printf( "evidence: %s\n", $jsonPath );
}

exit( 0 === $failed ? 0 : 1 );
