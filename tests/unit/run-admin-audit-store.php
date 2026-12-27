<?php
/**
 * Focused unit test: the durable administration audit store.
 *
 * No WordPress, no database, no network. A small fake `$wpdb` records the
 * statements the production class issues, so the schema contract, the
 * append-only write path, secret redaction and failure handling are pinned
 * without touching a real installation.
 *
 * Usage: php tests/unit/run-admin-audit-store.php
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

const SMA_AUDIT_STORE_EXIT_OK      = 0;
const SMA_AUDIT_STORE_EXIT_FAILURE = 1;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$plugin_root = dirname( __DIR__, 2 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}

require_once __DIR__ . '/../bootstrap-wp-stubs.php';

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}
require_once $plugin_root . '/src/Core/Audit/AdminAudit.php';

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

/**
 * Minimal `$wpdb` double: records SQL and inserts, answers reads.
 */
class FakeWpdb {
	public $prefix = 'wp_';
	public $queries = [];
	public $inserts = [];
	public $insert_return = 1;
	public $rows = [];
	public $count = 0;
	public $col = [];

	public function query( $sql ) {
		$this->queries[] = $sql;
		return 0;
	}

	public function insert( $table, $data, $format ) {
		$this->inserts[] = [ $table, $data, $format ];
		return $this->insert_return;
	}

	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$index = 0;
		return preg_replace_callback(
			'/%[ds]/',
			static function () use ( &$index, $args ) {
				$value = $args[ $index ] ?? '';
				$index++;
				return is_int( $value ) || is_float( $value ) ? (string) $value : "'" . $value . "'";
			},
			$sql
		);
	}

	public function get_var( $sql ) {
		return $this->count;
	}

	public function get_results( $sql, $mode ) {
		return $this->rows;
	}

	public function get_col( $sql ) {
		return $this->col;
	}
}

use SMA\Core\Audit\AdminAudit;

$GLOBALS['wpdb'] = new FakeWpdb();

check( 'wp_sma_admin_audit' === AdminAudit::table(), 'the table name is prefixed and namespaced to administration' );

check( AdminAudit::install(), 'install() reports success on a healthy connection' );
$create = (string) ( $GLOBALS['wpdb']->queries[0] ?? '' );
check( false !== strpos( $create, 'CREATE TABLE IF NOT EXISTS wp_sma_admin_audit' ), 'install() is idempotent (CREATE TABLE IF NOT EXISTS)' );
check( false !== strpos( $create, 'PRIMARY KEY (id)' ), 'the schema declares a primary key' );
check( false !== strpos( $create, 'KEY idx_created (created_at)' ), 'the schema supports time-ordered pagination' );
check( false !== strpos( $create, 'KEY idx_event (event)' ), 'the schema supports filtering by event' );

/* ---------------------------------------------------------------- record -- */

$GLOBALS['wpdb']->inserts = [];
check(
	AdminAudit::record(
		'settlement.approved',
		'settlement_batch',
		55,
		[
			'status' => 'approved',
			'shaba'  => 'IR000000000000000000000000',
			'email'  => 'someone@example.com',
			'note_present' => true,
		],
		12,
		34
	),
	'record() returns true when the insert succeeds'
);
$insert = $GLOBALS['wpdb']->inserts[0] ?? [ '', [], [] ];
check( 'wp_sma_admin_audit' === $insert[0], 'record() writes to the audit table' );
check( 'settlement.approved' === $insert[1]['event'], 'the event key is stored verbatim' );
check( 12 === $insert[1]['principal_id'], 'the Principal association is stored' );
check( 34 === $insert[1]['actor_id'], 'the actor is stored explicitly' );
check( '' !== (string) $insert[1]['created_at'], 'the timestamp is set by the writer' );
$detail = json_decode( (string) $insert[1]['detail'], true );
check( is_array( $detail ) && 'approved' === ( $detail['status'] ?? '' ), 'the non-sensitive detail survives' );
check( ! isset( $detail['shaba'] ) && ! isset( $detail['email'] ), 'bank identifiers and email addresses are redacted' );

$GLOBALS['wpdb']->inserts = [];
AdminAudit::record( 'Modules.Updated!!', 'module_state', 'commercial' );
$event = $GLOBALS['wpdb']->inserts[0][1]['event'] ?? '';
check( 'modules.updated' === $event, 'event keys are normalised to the documented shape' );

check( false === AdminAudit::record( '', 'x', '1' ), 'an empty event key is refused' );

$GLOBALS['wpdb']->insert_return = 0;
check( false === AdminAudit::record( 'settlement.rejected', 'settlement_batch', 7 ), 'a failed insert is reported as false' );
$GLOBALS['wpdb']->insert_return = 1;

check( false === method_exists( AdminAudit::class, 'update' ), 'there is no update API (append-only)' );
check( false === method_exists( AdminAudit::class, 'delete' ), 'there is no delete API (append-only)' );

/* ----------------------------------------------------------------- query -- */

$GLOBALS['wpdb']->count = 3;
$GLOBALS['wpdb']->col   = [ 'modules.updated', 'settlement.approved' ];
$GLOBALS['wpdb']->rows  = [
	[
		'id'           => '9',
		'event'        => 'settlement.approved',
		'entity_type'  => 'settlement_batch',
		'entity_id'    => '55',
		'principal_id' => null,
		'actor_id'     => '34',
		'detail'       => '{"status":"approved"}',
		'created_at'   => '2026-12-13 10:00:00',
	],
];

$page = AdminAudit::query( [ 'page' => 2, 'per_page' => 5 ] );
check( 3 === $page['total'], 'query() reports the authoritative total' );
check( 1 === count( $page['items'] ), 'query() returns the decoded page rows' );
check( 0 === $page['items'][0]['principal_id'], 'a missing Principal reads as 0, never as a fake association' );
check( 'approved' === ( $page['items'][0]['detail']['status'] ?? '' ), 'stored detail is decoded for readers' );
check( [ 'modules.updated', 'settlement.approved' ] === $page['actions'], 'query() returns the available action list' );
check( 'available' === $page['store'], 'a healthy store is reported as available' );

/* ------------------------------------------------------------- failure -- */

$GLOBALS['wpdb'] = null;
$broken = AdminAudit::query();
check( 'missing' === $broken['store'], 'an unavailable store is reported as missing, not as an empty history' );
check( false === AdminAudit::record( 'settlement.approved', 'settlement_batch', 1 ), 'a missing store makes record() fail closed' );

echo "------------------------------------------------------------\n";
echo 'Passed: ' . ( $checks - $failures ) . ', Failed: ' . $failures . ', Total: ' . $checks . "\n";
exit( $failures > 0 ? SMA_AUDIT_STORE_EXIT_FAILURE : SMA_AUDIT_STORE_EXIT_OK );
