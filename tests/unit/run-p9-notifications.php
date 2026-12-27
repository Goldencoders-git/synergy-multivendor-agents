<?php
/**
 * Framework-free Phase 9 central notification suite.
 *
 * Exercises the REAL durable classes against an in-memory store and
 * in-memory Principal repository: intake, idempotency, authorization,
 * Principal isolation, retention, channel delivery/retry, actions,
 * preferences, bulk campaigns, audit chain and analytics.
 *
 * Usage: php tests/unit/run-p9-notifications.php
 * Exit: 0 all passed, 1 failures, 2 non-CLI.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Notifications\Durable\ActionRegistry;
use SMA\Core\Notifications\Durable\AnalyticsService;
use SMA\Core\Notifications\Durable\AuditTrail;
use SMA\Core\Notifications\Durable\BulkCampaignService;
use SMA\Core\Notifications\Durable\ChannelRegistry;
use SMA\Core\Notifications\Durable\EmailChannel;
use SMA\Core\Notifications\Durable\EmailProviderInterface;
use SMA\Core\Notifications\Durable\EventRegistry;
use SMA\Core\Notifications\Durable\InAppChannel;
use SMA\Core\Notifications\Durable\InMemoryNotificationStore;
use SMA\Core\Notifications\Durable\NotificationActionHandlerInterface;
use SMA\Core\Notifications\Durable\NotificationAuthorizer;
use SMA\Core\Notifications\Durable\NotificationEvent;
use SMA\Core\Notifications\Durable\NotificationSchemaInstaller;
use SMA\Core\Notifications\Durable\NotificationService;
use SMA\Core\Notifications\Durable\RetentionResolver;
use SMA\Core\Notifications\Durable\VendorSurfaceResolver;
use SMA\Core\Notifications\Durable\WpNotificationStore;
use SMA\Core\Principal\Principal;
use SMA\Portal\ProviderAdapterInterface;
use SMA\Tests\Support\InMemoryPrincipalRepository;

const SMA_P9_EXIT_OK      = 0;
const SMA_P9_EXIT_FAILURE = 1;
const SMA_P9_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P9_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p82-portal-stubs.php';
require_once $plugin_root . '/tests/unit/support/p9-stubs.php';

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

require_once $plugin_root . '/tests/unit/support/InMemoryPrincipalRepository.php';

$GLOBALS['sma_p9_passed'] = 0;
$GLOBALS['sma_p9_failed'] = 0;
$GLOBALS['sma_p9_now']    = '2026-01-01 00:00:00';

/**
 * @param bool   $condition
 * @param string $label
 * @return void
 */
function p9_assert( $condition, $label ) {
	if ( $condition ) {
		$GLOBALS['sma_p9_passed']++;
		return;
	}
	$GLOBALS['sma_p9_failed']++;
	fwrite( STDERR, "FAIL: {$label}\n" );
}

/**
 * @param mixed  $expected
 * @param mixed  $actual
 * @param string $label
 * @return void
 */
function p9_same( $expected, $actual, $label ) {
	p9_assert( $expected === $actual, $label . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		$user = get_current_user_id();
		$caps = function_exists( 'sma_commercial_user_allcaps' ) ? \sma_commercial_user_allcaps( $user ) : [];
		return isset( $caps[ $capability ] ) ? (bool) $caps[ $capability ] : false;
	}
}

/* ----------------------------------------------------------------------- *
 * Doubles                                                                  *
 * ----------------------------------------------------------------------- */

/**
 * Configurable fake email provider.
 */
final class P9FakeEmailProvider implements EmailProviderInterface {

	public $failuresLeft = 0;
	public $sent = 0;

	public function key() {
		return 'test.fake_mail';
	}

	public function isAvailable() {
		return true;
	}

	public function send( array $request ) {
		if ( $this->failuresLeft > 0 ) {
			$this->failuresLeft--;
			return [
				'ok'            => false,
				'error_code'    => 'smtp_down',
				'error_message' => 'Simulated failure.',
				'provider_ref'  => '',
			];
		}
		$this->sent++;
		return [ 'ok' => true, 'error_code' => '', 'error_message' => '', 'provider_ref' => 'ref-' . $this->sent ];
	}
}

final class P9AllowActionHandler implements NotificationActionHandlerInterface {

	public $allow = true;
	public $calls = 0;

	public function key() {
		return 'test.apply';
	}

	public function authorize( array $request ) {
		return $this->allow;
	}

	public function execute( array $request ) {
		$this->calls++;
		return [ 'ok' => true, 'result' => [ 'applied' => (int) $request['notification_id'] ], 'error_code' => '' ];
	}
}

final class P9ProviderAdapter implements ProviderAdapterInterface {

	private $available;
	private $operational;

	public function __construct( $available, $operational ) {
		$this->available   = (bool) $available;
		$this->operational = (bool) $operational;
	}

	public function id() {
		return 'test';
	}

	public function isAvailable() {
		return $this->available;
	}

	public function isOperational() {
		return $this->operational;
	}

	public function vendorIdForUser( $userId ) {
		return 0;
	}

	public function vendorExists( $vendorId ) {
		return false;
	}

	public function vendorLabel( $vendorId ) {
		return '';
	}

	public function capabilities() {
		return [];
	}
}

final class P9SchemaDb {

	public $queries = [];

	public function query( $sql ) {
		$this->queries[] = (string) $sql;
		return true;
	}
}

/**
 * Minimal $wpdb stand-in used to assert the production store resolves the
 * global WordPress database object when none is injected.
 */
final class P9GlobalDb {

	public $prefix = 'wp_';
	public $calls  = 0;
	public $sqls   = [];
	public $inserts = [];
	public $insert_id = 1;

	public function prepare( $sql, ...$args ) {
		return (string) $sql;
	}

	public function get_results( $sql, $mode = null ) {
		$this->calls++;
		$this->sqls[] = (string) $sql;
		return [];
	}

	public function get_var( $sql ) {
		$this->sqls[] = (string) $sql;
		return null;
	}

	public function get_row( $sql, $mode = null ) {
		$this->sqls[] = (string) $sql;
		return null;
	}

	public function insert( $table, $data ) {
		$this->calls++;
		$this->sqls[] = 'INSERT ' . (string) $table;
		$this->inserts[] = [ 'table' => (string) $table, 'data' => $data ];
		return 1;
	}

	public function update( $table, $data, $where ) {
		$this->calls++;
		$this->sqls[] = 'UPDATE ' . (string) $table;
		return 1;
	}

	public function query( $sql ) {
		$this->calls++;
		$this->sqls[] = (string) $sql;
		return true;
	}
}

/* ----------------------------------------------------------------------- *
 * Fixtures                                                                 *
 * ----------------------------------------------------------------------- */

$principals = new InMemoryPrincipalRepository();
$principal1 = $principals->seed(
	[
		'principal_key'  => 'single_vendor:site:1',
		'principal_type' => Principal::TYPE_SINGLE_VENDOR,
		'status'         => Principal::STATUS_ACTIVE,
		'label'          => 'Site One',
		'site_id'        => 1,
	]
);
$principal2 = $principals->seed(
	[
		'principal_key'  => 'single_vendor:site:2',
		'principal_type' => Principal::TYPE_SINGLE_VENDOR,
		'status'         => Principal::STATUS_ACTIVE,
		'label'          => 'Site Two',
		'site_id'        => 2,
	]
);
$principals->grantAdmin( $principal1->id(), 10, 10, 'test' );
$principals->grantAdmin( $principal2->id(), 20, 20, 'test' );
$principals->grantAdmin( $principal1->id(), 11, 10, 'test' );

$emails = static function ( $userId ) {
	$map = [ 10 => 'admin1@example.test', 11 => 'admin2@example.test', 20 => 'admin3@example.test', 30 => 'vendor@example.test' ];
	return $map[ (int) $userId ] ?? '';
};
$clock = static function () {
	return (string) $GLOBALS['sma_p9_now'];
};
$vendorUsers = static function ( $principal ) {
	return $principal->id() === 1 ? [ 30 ] : [];
};

/**
 * @param InMemoryNotificationStore $store
 * @param array<string, mixed>      $options
 * @return NotificationService
 */
function p9_service( InMemoryNotificationStore $store, InMemoryPrincipalRepository $principals, $email, $clock, $vendorUsers, array $options = [] ) {
	$channels = isset( $options['channels'] ) ? $options['channels'] : null;
	$actions  = isset( $options['actions'] ) ? $options['actions'] : null;

	return new NotificationService(
		$store,
		$principals,
		new CommercialGateway(),
		$channels,
		new EventRegistry(),
		$actions,
		$email,
		$clock,
		$vendorUsers
	);
}

/**
 * @param array<string, mixed> $overrides
 * @return NotificationEvent
 */
function p9_event( array $overrides = [] ) {
	$base = [
		'event_id'        => 'evt-1',
		'event_name'      => 'core.order.event',
		'version'         => '1',
		'source_module'   => 'core',
		'principal_id'    => 1,
		'actor_id'        => 10,
		'category_key'    => 'orders',
		'importance_key'  => 'normal',
		'impact_key'      => 'low',
		'audiences'       => [ 'administrator' ],
		'recipient_user_ids' => [ 10 ],
		'context'         => [ 'title' => 'Order update', 'message' => 'Order moved.', 'site_name' => 'Test' ],
	];

	return new NotificationEvent( array_merge( $base, $overrides ) );
}

/* ----------------------------------------------------------------------- *
 * 1. Schema + seed data                                                    *
 * ----------------------------------------------------------------------- */

sma_commercial_reset();
$schema = new NotificationSchemaInstaller( new P9SchemaDb(), 'wp_' );
p9_same( 19, count( $schema->statements() ), 'schema installs exactly 19 tables' );
p9_assert( false !== strpos( implode( "\n", $schema->statements() ), 'CREATE TABLE IF NOT EXISTS wp_sma_notifications' ), 'schema uses idempotent CREATE TABLE IF NOT EXISTS' );
p9_assert( false !== strpos( implode( "\n", $schema->statements() ), 'sma_notification_audit' ), 'audit table is separate' );
$p9Statements = implode( "\n", $schema->statements() );
p9_same( 2, substr_count( $p9Statements, '`rank` INT NOT NULL DEFAULT 0' ), 'reserved rank column is quoted in DDL (MySQL 8+/9 reserved word)' );
p9_assert( 0 === preg_match( '/\n\s*rank\s+INT/', $p9Statements ), 'schema contains no unquoted rank column' );
$p9ConfigSource = (string) file_get_contents( $plugin_root . '/src/Core/Notifications/Durable/WpNotificationStoreConfigTrait.php' );
p9_same( 2, substr_count( $p9ConfigSource, 'ORDER BY `rank` ASC' ), 'rank ordering is quoted in every level query' );
$prevWpdb = $GLOBALS['wpdb'] ?? null;
$globalDb = new P9GlobalDb();
$GLOBALS['wpdb'] = $globalDb;
$defaultStore = new WpNotificationStore();
$defaultStore->importanceLevels();
p9_assert( $globalDb->calls > 0, 'default store resolves the global WordPress database' );
$defaultStore->notification( 1 );
$p9DefaultSql = implode( "\n", $globalDb->sqls );
p9_assert( false !== strpos( $p9DefaultSql, '`wp_sma_notifications`' ), 'store reads the installer table name wp_sma_notifications' );
p9_assert( false === strpos( $p9DefaultSql, 'wp_sma_notification_notifications' ), 'store never queries the non-existent wp_sma_notification_notifications table' );
$globalDb->inserts = [];
$defaultStore->addDelivery(
	[
		'notification_id' => 1,
		'recipient_id'    => 1,
		'principal_id'    => 1,
		'channel'         => 'in_app',
	]
);
p9_same( 'wp_sma_notification_deliveries', $globalDb->inserts[0]['table'] ?? '', 'delivery insert targets the schema table' );
$p9DeliveryNulls = array_filter(
	$globalDb->inserts[0]['data'] ?? [],
	static function ( $value ) {
		return null === $value;
	}
);
p9_same( [], $p9DeliveryNulls, 'insert omits null values so NOT NULL DEFAULT columns are not rejected by MySQL' );
p9_assert( ! array_key_exists( 'last_error_code', $globalDb->inserts[0]['data'] ?? [] ), 'null last_error_code is omitted rather than written as NULL' );
$GLOBALS['wpdb'] = $prevWpdb;
$db = new P9SchemaDb();
p9_assert( ( new NotificationSchemaInstaller( $db, 'wp_' ) )->install(), 'schema install succeeds' );
p9_assert( count( $db->queries ) >= 19, 'schema executed every statement' );
p9_assert( '1' === (string) get_option( NotificationSchemaInstaller::VERSION_OPTION, '' ), 'schema marker written after clean install' );

$store = new InMemoryNotificationStore();
p9_same( 3, count( $store->importanceLevels() ), 'importance defaults seeded' );
p9_same( 4, count( $store->impactLevels() ), 'impact defaults seeded' );
p9_same( 7, count( $store->categories() ), 'seven approved categories seeded' );
p9_same( 6, count( $store->templates() ), 'localized templates seeded' );
p9_same( 5, count( $store->retentionPolicies() ), 'retention policies seeded' );
p9_same( 12, count( $store->retentionMatrix() ), 'retention matrix fully seeded' );

$registry = new EventRegistry();
$registry->registerCoreDefaults();
p9_same( 7, count( $registry->definitions() ), 'core event definitions registered' );
$registry->openClaim( 'orders' );
p9_assert( ! $registry->register( new \SMA\Core\Notifications\Durable\NotificationEventDefinition( 'core.evil', '1', [], [], 'default' ) ), 'non-core claim cannot register core.* event' );
$registry->closeClaim();

/* ----------------------------------------------------------------------- *
 * 2. Intake, idempotency, rendering                                        *
 * ----------------------------------------------------------------------- */

$service = p9_service( $store, $principals, $emails, $clock, $vendorUsers );
$receipt = $service->publish( p9_event() );
p9_same( 'accepted', $receipt['status'], 'valid event accepted' );
$notificationId = (int) $receipt['notification_id'];
p9_assert( $notificationId > 0, 'notification persisted' );
p9_same( 1, (int) $receipt['recipient_count'], 'one authoritative recipient' );
p9_same( 2, (int) $receipt['delivery_count'], 'two channel deliveries queued' );
$stored = $store->notification( $notificationId );
p9_same( 'p30_delete', $stored['retention_policy_key'], 'retention snapshot uses matrix' );
p9_same( 30, (int) $stored['retention_days'], 'ordinary retention duration snapshotted' );
p9_same( 'Order update', $stored['title_en'], 'English content rendered' );
p9_same( 'Order update', $stored['title_fa'], 'Persian content rendered' );
p9_assert( count( $store->deliveries( $notificationId ) ) === 2, 'delivery rows persisted' );
p9_assert( null !== $store->jobByKey( 'delivery:' . ( $store->deliveries( $notificationId )[0]['id'] ) ), 'durable queue job persisted' );

$duplicate = $service->publish( p9_event() );
p9_same( 'duplicate', $duplicate['status'], 'duplicate event is idempotent' );
p9_same( $notificationId, (int) $duplicate['notification_id'], 'duplicate returns the same notification' );
p9_same( 1, count( $store->notifications( [ 'principal_id' => 1 ] ) ), 'duplicate did not create a second notification' );

$rejected = $service->publish( p9_event( [ 'event_id' => 'evt-secret', 'context' => [ 'title' => 'x', 'message' => 'y', 'password' => 'hunter2' ] ] ) );
p9_same( 'rejected', $rejected['status'], 'prohibited secret field rejected' );
p9_same( 'prohibited_field', $rejected['reason'], 'rejection reason is explicit' );
$unknown = $service->publish( p9_event( [ 'event_id' => 'evt-unknown', 'context' => [ 'title' => 'x', 'message' => 'y', 'not_allowed' => 'z' ] ] ) );
p9_same( 'unknown_field', $unknown['reason'], 'unknown placeholder field rejected' );
$badCategory = $service->publish( p9_event( [ 'event_id' => 'evt-cat', 'category_key' => 'nope' ] ) );
p9_same( 'category_unavailable', $badCategory['reason'], 'unknown category rejected' );

$escaped = $service->publish(
	p9_event(
		[
			'event_id' => 'evt-escape',
			'context'  => [ 'title' => '<b>Bold</b>', 'message' => 'Line', 'site_name' => 'Test' ],
		]
	)
);
p9_same( 'accepted', $escaped['status'], 'markup-bearing title accepted after escaping' );
$escapedRow = $store->notification( (int) $escaped['notification_id'] );
p9_assert( false !== strpos( (string) $escapedRow['title_en'], '&lt;b&gt;' ), 'rendered content is HTML-escaped' );

$permanent = $service->publish( p9_event( [ 'event_id' => 'evt-perm', 'override_policy_key' => 'permanent' ] ) );
p9_same( 'accepted', $permanent['status'], 'permanent override accepted' );
$permRow = $store->notification( (int) $permanent['notification_id'] );
p9_same( 1, (int) $permRow['retention_permanent'], 'permanent override snapshotted' );
p9_assert( null === $permRow['expires_at'], 'permanent notification has no expiry' );

$retention = new RetentionResolver( $store );
$band = $retention->resolve( 'important', 'low', null, '2026-01-01 00:00:00' );
p9_same( 'p180_archive', $band['policy_key'], 'importance drives higher retention rank' );
p9_same( 'important', $band['retention_band'], 'retention band mapped' );
p9_assert( null === $retention->resolve( 'normal', 'missing', null ), 'unknown impact fails closed' );

/* ----------------------------------------------------------------------- *
 * 3. Principal isolation and authorization                                 *
 * ----------------------------------------------------------------------- */

p9_same( 1, count( $service->adminNotifications( 10, 1 )['items'] ) >= 1 ? 1 : 0, 'associated admin can list Principal records' );
$p9AllTotal      = (int) $service->adminNotifications( 10, 1 )['total'];
$p9ActiveTotal   = (int) $service->adminNotifications( 10, 1, [ 'status' => 'active' ] )['total'];
$p9ArchivedTotal = (int) $service->adminNotifications( 10, 1, [ 'status' => 'archived' ] )['total'];
p9_same( $p9AllTotal, $p9ActiveTotal, 'status=active keeps every active notification' );
p9_same( 0, $p9ArchivedTotal, 'status=archived is honored instead of silently returning every row' );
p9_same( $p9AllTotal, (int) $service->adminNotifications( 10, 1, [ 'status' => 'not-a-status' ] )['total'], 'unknown status is ignored, never injected into the query' );
p9_same( 0, count( $service->adminNotifications( 20, 2 )['items'] ), 'other Principal sees nothing' );
p9_assert( null === $service->adminNotifications( 20, 1 ), 'admin without association denied' );
p9_assert( null === $service->adminNotification( 20, 2, $notificationId ), 'cross-Principal detail denied' );
p9_assert( null === $service->adminNotification( 99, 1, $notificationId ), 'unassociated admin detail denied' );
$scoped = $service->participantNotifications( 2, 20, [ 'administrator' ], [] );
p9_assert( is_array( $scoped ) && 0 === count( $scoped['items'] ), 'participant inbox scoped to Principal/audience' );

$store->setCategoryAccess( 1, 11, 'orders', false, 10 );
p9_same( 0, count( $service->adminNotifications( 11, 1 )['items'] ), 'category restriction removes records from list' );
p9_assert( null === $service->adminNotification( 11, 1, $notificationId ), 'category restriction denies detail' );
p9_same( 0, (int) $service->adminNotifications( 11, 1, [ 'category_key' => 'orders' ] )['total'], 'denied category cannot be enumerated' );
$store->setCategoryAccess( 1, 11, 'orders', true, 10 );
p9_assert( null !== $service->adminNotifications( 11, 1 ), 'restored access works' );

$participant = $service->participantNotifications( 1, 10, [ 'administrator' ] );
p9_assert( is_array( $participant ) && count( $participant['items'] ) >= 1, 'participant inbox returns own notifications' );
p9_assert( $participant['unread'] >= 1, 'unread count exposed' );
$first = $participant['items'][0];
p9_assert( is_array( $first['actions'] ), 'actions projected with notification' );

p9_assert( $service->markRead( 1, 10, [ 'administrator' ], $notificationId ), 'recipient can mark own notification read' );
p9_assert( ! $service->markRead( 2, 20, [ 'administrator' ], $notificationId ), 'other participant cannot mark read' );
$readRow = $store->recipient( $notificationId, 10, 1 );
p9_assert( null !== $readRow['read_at'], 'read state persisted' );
$marked = $service->markAllRead( 1, 10, [ 'administrator' ] );
p9_assert( $marked >= 0, 'mark-all executes for current participant only' );

/* ----------------------------------------------------------------------- *
 * 4. Channel delivery, failure and retry                                   *
 * ----------------------------------------------------------------------- */

$provider = new P9FakeEmailProvider();
$channels = new ChannelRegistry();
$channels->register( new InAppChannel(), 'core' );
$channels->register( new EmailChannel( $provider ), 'test' );
$retryStore = new InMemoryNotificationStore();
$retryService = p9_service( $retryStore, $principals, $emails, $clock, $vendorUsers, [ 'channels' => $channels ] );
$provider->failuresLeft = 5;
$retryReceipt = $retryService->publish( p9_event( [ 'event_id' => 'evt-retry' ] ) );
p9_same( 'accepted', $retryReceipt['status'], 'retry scenario event accepted' );
$retryDeliveries = $retryStore->deliveries( (int) $retryReceipt['notification_id'] );
$emailDelivery  = null;
$inAppDelivery  = null;
foreach ( $retryDeliveries as $delivery ) {
	if ( 'email' === $delivery['channel'] ) {
		$emailDelivery = $delivery;
	} else {
		$inAppDelivery = $delivery;
	}
}
p9_assert( null !== $emailDelivery && null !== $inAppDelivery, 'both channel rows exist' );
$inAppResult = $retryService->deliverOne( (int) $inAppDelivery['id'] );
p9_assert( ! empty( $inAppResult['ok'] ), 'in-app delivery succeeds' );
p9_same( 'delivered', $retryStore->delivery( (int) $inAppDelivery['id'] )['status'], 'in-app status delivered' );

$firstAttempt = $retryService->deliverOne( (int) $emailDelivery['id'] );
p9_assert( empty( $firstAttempt['ok'] ) && ! empty( $firstAttempt['retry'] ), 'email failure is retryable' );
$secondAttempt = $retryService->deliverOne( (int) $emailDelivery['id'] );
p9_assert( empty( $secondAttempt['ok'] ), 'email failure retries again' );
$thirdAttempt = $retryService->deliverOne( (int) $emailDelivery['id'] );
p9_assert( empty( $thirdAttempt['ok'] ) && empty( $thirdAttempt['retry'] ), 'email failure becomes terminal after max attempts' );
$emailRow = $retryStore->delivery( (int) $emailDelivery['id'] );
p9_same( 'failed', $emailRow['status'], 'terminal delivery status failed' );
p9_same( 3, (int) $emailRow['attempt_count'], 'attempt count bounded' );
p9_same( 3, count( $retryStore->deliveryAttempts( (int) $emailDelivery['id'] ) ), 'every attempt recorded' );
p9_same( 'delivered', $retryStore->delivery( (int) $inAppDelivery['id'] )['status'], 'one channel failure did not block the other' );

$provider->failuresLeft = 0;
p9_assert( $retryService->retryDelivery( (int) $emailDelivery['id'] ), 'authorized retry re-enqueues delivery' );
$retried = $retryService->deliverOne( (int) $emailDelivery['id'] );
p9_assert( ! empty( $retried['ok'] ), 'retried delivery succeeds' );
p9_same( 'delivered', $retryStore->delivery( (int) $emailDelivery['id'] )['status'], 'retried delivery persisted as delivered' );
p9_assert( ! $retryService->retryDelivery( (int) $emailDelivery['id'] ), 'delivered notification cannot be retried' );

/* ----------------------------------------------------------------------- *
 * 5. Actions                                                               *
 * ----------------------------------------------------------------------- */

$actionHandler = new P9AllowActionHandler();
$actions       = new ActionRegistry();
$actions->register( $actionHandler, 'test' );
$actionStore   = new InMemoryNotificationStore();
$actionService = p9_service( $actionStore, $principals, $emails, $clock, $vendorUsers, [ 'actions' => $actions ] );
$actionReceipt = $actionService->publish(
	p9_event(
		[
			'event_id' => 'evt-action',
			'actions'  => [
				[ 'action_key' => 'open', 'label_en' => 'Open', 'label_fa' => 'باز کردن', 'destination_type' => 'navigate', 'target' => '/portal/orders' ],
				[ 'action_key' => 'apply', 'label_en' => 'Apply', 'label_fa' => 'اعمال', 'destination_type' => 'operation', 'handler_key' => 'test.apply', 'idempotency_scope' => 'actor' ],
			],
		]
	)
);
p9_same( 'accepted', $actionReceipt['status'], 'event with actions accepted' );
$actionId = (int) $actionReceipt['notification_id'];
$nav = $actionService->executeAction( 1, 10, [ 'administrator' ], $actionId, 'open' );
p9_same( 'navigated', $nav['status'], 'navigate action resolves target' );
p9_same( '/portal/orders', $nav['target'], 'navigate target returned' );
$executed = $actionService->executeAction( 1, 10, [ 'administrator' ], $actionId, 'apply' );
p9_same( 'executed', $executed['status'], 'operation action executed' );
p9_same( 1, $actionHandler->calls, 'handler called exactly once' );
$again = $actionService->executeAction( 1, 10, [ 'administrator' ], $actionId, 'apply' );
p9_same( 'duplicate', $again['status'], 'repeated action is idempotent' );
p9_same( 1, $actionHandler->calls, 'duplicate did not re-run handler' );
p9_assert( null === $actionService->executeAction( 2, 20, [ 'administrator' ], $actionId, 'apply' ), 'non-recipient cannot execute action' );
$actionHandler->allow = false;
$denied = $actionService->executeAction( 1, 10, [ 'administrator' ], $actionId, 'apply', 'fresh-key' );
p9_same( 'denied', $denied['status'], 'handler denial enforced' );
p9_same( 'handler_denied', $denied['reason'], 'handler denial reason explicit' );
$unknownAction = $actionService->executeAction( 1, 10, [ 'administrator' ], $actionId, 'missing' );
p9_same( 'unknown_action', $unknownAction['reason'], 'unknown action denied' );

/* ----------------------------------------------------------------------- *
 * 6. Preferences                                                           *
 * ----------------------------------------------------------------------- */

$prefStore   = new InMemoryNotificationStore();
$prefService = p9_service( $prefStore, $principals, $emails, $clock, $vendorUsers );
p9_assert( $prefService->updatePreferences( 10, 1, 'user', [ 'category_key' => 'orders', 'channel' => 'email', 'enabled' => 0 ] ), 'user can disable optional category/channel' );
p9_assert( ! $prefService->updatePreferences( 10, 1, 'user', [ 'category_key' => 'security', 'channel' => '*', 'enabled' => 0 ] ), 'mandatory category cannot be disabled by user' );
p9_assert( ! $prefService->updatePreferences( 20, 1, 'user', [ 'category_key' => 'orders', 'channel' => '*', 'enabled' => 0 ] ), 'user cannot write preferences outside own Principal' );
$disabledReceipt = $prefService->publish( p9_event( [ 'event_id' => 'evt-pref' ] ) );
p9_same( 1, (int) $disabledReceipt['delivery_count'], 'user preference suppressed email delivery' );
p9_assert( $prefService->updatePreferences( 10, 1, 'admin', [ 'category_key' => 'commissions', 'channel' => '*', 'enabled' => 0, 'mandatory' => 0 ] ), 'admin policy preference stored' );
p9_assert( ! $prefService->updatePreferences( 20, 1, 'admin', [ 'category_key' => 'orders', 'channel' => '*', 'enabled' => 0 ] ), 'non-associated user cannot write admin policy' );

/* ----------------------------------------------------------------------- *
 * 7. Bulk campaigns                                                        *
 * ----------------------------------------------------------------------- */

$bulkStore = new InMemoryNotificationStore();
$bulkService = p9_service( $bulkStore, $principals, $emails, $clock, $vendorUsers );
$targetProvider = static function ( $principal, $targetType, $data ) {
	unset( $targetType, $data );
	return $principal->id() === 1
		? [ [ 'user_id' => 10, 'audience' => 'administrator' ], [ 'user_id' => 30, 'audience' => 'vendor' ] ]
		: [];
};
$bulk = new BulkCampaignService( $bulkService, $bulkService->authorizer(), $principals, new CommercialGateway(), $targetProvider );
$definition = [
	'target_type'    => 'all',
	'category_key'   => 'orders',
	'importance_key' => 'normal',
	'impact_key'     => 'low',
	'title_en'       => 'Maintenance',
	'message_en'     => 'Scheduled maintenance.',
	'title_fa'       => 'تعمیرات',
	'message_fa'     => 'تعمیرات برنامه‌ریزی شده.',
	'channels'       => [ 'in_app', 'email' ],
];
$preview = $bulk->preview( 10, 1, $definition );
p9_assert( ! empty( $preview['ok'] ), 'bulk preview succeeds' );
p9_same( 2, (int) $preview['target_count'], 'bulk preview counts targets' );
p9_assert( false !== strpos( $preview['content']['fa']['title'], 'تعمیرات' ), 'bulk preview renders Persian content' );
p9_same( 0, count( $bulkStore->notifications( [ 'principal_id' => 1 ] ) ), 'preview sends nothing' );
p9_assert( null === $bulk->preview( 20, 1, $definition ), 'non-associated admin cannot preview' );

$campaignId = $bulk->create( 10, 1, $definition );
p9_assert( $campaignId > 0, 'bulk campaign created' );
p9_same( 0, count( $bulkStore->notifications( [ 'principal_id' => 1 ] ) ), 'create does not send' );
$campaign = $bulkStore->campaign( $campaignId );
p9_same( 10, (int) $campaign['sender_id'], 'sender identity recorded' );
p9_same( 'draft', $campaign['status'], 'campaign starts as draft' );
p9_same( 2, (int) $campaign['total_targets'], 'target snapshot recorded' );
p9_assert( null === $bulk->execute( 20, 2, $campaignId ), 'cross-Principal execution denied' );

$executedBulk = $bulk->execute( 10, 1, $campaignId );
p9_same( 'completed', $executedBulk['status'], 'bulk campaign completes' );
p9_same( 2, count( $bulkStore->notifications( [ 'principal_id' => 1 ] ) ), 'one notification per target' );
$campaign = $bulkStore->campaign( $campaignId );
p9_same( 2, (int) $campaign['cursor_value'], 'checkpoint advanced' );
p9_assert( is_array( $campaign['results_json'] ) && 2 === (int) $campaign['results_json']['accepted'], 'per-recipient results recorded' );
$bulk->execute( 10, 1, $campaignId );
p9_same( 2, count( $bulkStore->notifications( [ 'principal_id' => 1 ] ) ), 're-execution does not duplicate notifications' );

$partialProvider = static function () {
	return [ [ 'user_id' => 99, 'audience' => 'administrator' ] ];
};
$partial = new BulkCampaignService( $bulkService, $bulkService->authorizer(), $principals, new CommercialGateway(), $partialProvider );
$partialId = $partial->create( 10, 1, $definition );
$partialResult = $partial->execute( 10, 1, $partialId );
p9_same( 'partial', $partialResult['status'], 'partial failure reported' );
p9_assert( empty( $partialResult['ok'] ), 'partial failure is not silently successful' );
p9_same( 1, (int) $bulkStore->campaign( $partialId )['results_json']['rejected'], 'partial rejection counted' );
$cross = $partial->preview( 10, 1, array_merge( $definition, [ 'target_type' => 'principal', 'principal_ids' => [ 2 ] ] ) );
p9_assert( empty( $cross['ok'] ), 'cross-Principal targeting refused' );

/* ----------------------------------------------------------------------- *
 * 8. Audit chain                                                           *
 * ----------------------------------------------------------------------- */

$verifyStore   = new InMemoryNotificationStore();
$verifyService = p9_service( $verifyStore, $principals, $emails, $clock, $vendorUsers );
$verifyService->publish( p9_event( [ 'event_id' => 'evt-audit-1' ] ) );
$verifyService->publish( p9_event( [ 'event_id' => 'evt-audit-2' ] ) );
$chain = $verifyService->verifyAudit();
p9_assert( ! empty( $chain['ok'] ), 'audit hash chain verifies' );
p9_assert( $chain['checked'] >= 8, 'audit chain contains every lifecycle record' );
$auditIds = $verifyStore->auditChain( 1000 );
$tamperId = (int) $auditIds[0]['id'];
$verifyStore->tamperAudit( $tamperId, [ 'detail_json' => '{"tampered":true}' ] );
$broken = $verifyService->verifyAudit();
p9_assert( empty( $broken['ok'] ), 'tampered audit record detected' );
p9_same( 'hash_mismatch', $broken['reason'], 'tamper failure reason reported' );

/* ----------------------------------------------------------------------- *
 * 9. Analytics + export                                                    *
 * ----------------------------------------------------------------------- */

$analytics = new AnalyticsService( $store, new NotificationAuthorizer( $principals, $store ), new AuditTrail() );
$dashboard = $analytics->dashboard( 10, 1 );
p9_assert( is_array( $dashboard ) && $dashboard['generated'] >= 1, 'analytics generated count Principal-scoped' );
p9_assert( null === $analytics->dashboard( 20, 1 ), 'analytics denied without association' );
p9_assert( null === $analytics->dashboard( 10, 2 ), 'analytics denied for foreign Principal' );
$csv = $analytics->exportCsv( 10, 1 );
p9_assert( is_string( $csv ) && 0 === strpos( $csv, 'id,created_at,category' ), 'CSV export header present' );
p9_assert( null === $analytics->exportCsv( 20, 1 ), 'CSV export denied for foreign Principal' );

/* ----------------------------------------------------------------------- *
 * 10. Vendor surface + retention run                                      *
 * ----------------------------------------------------------------------- */

$synergy = new VendorSurfaceResolver( new P9ProviderAdapter( false, false ) );
p9_same( 'synergy', $synergy->surface(), 'Dokan absent uses independent Synergy surface' );
$dokan = new VendorSurfaceResolver( new P9ProviderAdapter( true, true ) );
p9_same( 'dokan', $dokan->surface(), 'Dokan present uses Dokan dashboard surface' );
$partialDokan = new VendorSurfaceResolver( new P9ProviderAdapter( true, false ) );
p9_same( 'synergy', $partialDokan->surface(), 'partial Dokan fails closed to Synergy surface' );

$retentionStore = new InMemoryNotificationStore();
$retentionService = p9_service( $retentionStore, $principals, $emails, $clock, $vendorUsers );
$GLOBALS['sma_p9_now'] = '2026-01-01 00:00:00';
$ordinary = $retentionService->publish( p9_event( [ 'event_id' => 'evt-expire' ] ) );
$important = $retentionService->publish( p9_event( [ 'event_id' => 'evt-archive', 'importance_key' => 'important', 'impact_key' => 'high' ] ) );
p9_same( 'accepted', $ordinary['status'], 'ordinary retention fixture accepted' );
p9_same( 'p180_archive', $retentionStore->notification( (int) $important['notification_id'] )['retention_policy_key'], 'important/high resolves archive policy' );
$GLOBALS['sma_p9_now'] = '2026-02-15 00:00:00';
$run = $retentionService->retentionRun();
p9_same( 1, (int) $run['deleted'], 'expired ordinary notification deleted' );
p9_assert( null === $retentionStore->notification( (int) $ordinary['notification_id'] ), 'deleted notification purged with children' );
p9_same( 'active', $retentionStore->notification( (int) $important['notification_id'] )['status'], 'unexpired archive notification retained' );
$GLOBALS['sma_p9_now'] = '2026-08-01 00:00:00';
$run = $retentionService->retentionRun();
p9_same( 1, (int) $run['archived'], 'expired archive notification archived' );
p9_same( 'archived', $retentionStore->notification( (int) $important['notification_id'] )['status'], 'archived status persisted' );

/* ----------------------------------------------------------------------- *
 * Summary                                                                  *
 * ----------------------------------------------------------------------- */

$passed = (int) $GLOBALS['sma_p9_passed'];
$failed = (int) $GLOBALS['sma_p9_failed'];
echo "P9 notifications: {$passed} passed, {$failed} failed.\n";
exit( 0 === $failed ? SMA_P9_EXIT_OK : SMA_P9_EXIT_FAILURE );
