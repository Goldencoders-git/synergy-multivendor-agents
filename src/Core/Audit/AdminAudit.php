<?php
/**
 * Durable administration audit trail (append-only).
 *
 * The Principal audit table records Principal access/lifecycle events. The
 * Global Administrator app also performs settlement, financial-adjustment,
 * module-configuration and withdraw-record administration, which had no
 * durable audit read model. This class adds ONE append-only table for those
 * administrative actions:
 *
 *   - `record()` is the only write path. There is no update or delete API.
 *   - The table is created lazily with `CREATE TABLE IF NOT EXISTS`, guarded
 *     by a version option (the project's existing schema convention).
 *   - A missing or broken table NEVER breaks the business operation: the
 *     audit write fails closed and returns false.
 *   - Details are a small JSON object. Callers must not place secrets,
 *     credentials, keys, document URLs or unnecessary personal data in it.
 *   - No historical record is synthesised: the table starts empty and only
 *     records operations that actually happened after installation.
 *
 * @package SMA\Core\Audit
 */

namespace SMA\Core\Audit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AdminAudit.
 */
final class AdminAudit {

	/**
	 * Table name without the WordPress prefix.
	 */
	const TABLE = 'sma_admin_audit';

	/**
	 * Schema version option.
	 */
	const VERSION_OPTION = 'sma_admin_audit_schema_version';

	/**
	 * Current schema version.
	 */
	const VERSION = '1';

	/**
	 * Maximum length of the event key.
	 */
	const EVENT_MAX = 64;

	/**
	 * Table name with the WordPress prefix.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return is_object( $wpdb ) && isset( $wpdb->prefix ) ? $wpdb->prefix . self::TABLE : 'wp_' . self::TABLE;
	}

	/**
	 * Idempotent table install. Returns false without advancing the marker
	 * when the database is unavailable or the statement fails.
	 *
	 * @return bool
	 */
	public static function install() {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) ) {
			return false;
		}

		$table = self::table();
		$sql   = "CREATE TABLE IF NOT EXISTS {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			event VARCHAR(64) NOT NULL,
			entity_type VARCHAR(32) NOT NULL DEFAULT '',
			entity_id VARCHAR(64) NOT NULL DEFAULT '',
			principal_id BIGINT UNSIGNED NULL DEFAULT NULL,
			actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			detail TEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY idx_event (event),
			KEY idx_entity (entity_type, entity_id),
			KEY idx_principal (principal_id),
			KEY idx_created (created_at)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

		$result = $wpdb->query( $sql );
		if ( false === $result ) {
			return false;
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::VERSION_OPTION, self::VERSION, false );
		}

		return true;
	}

	/**
	 * Ensure the table exists for this schema version.
	 *
	 * @return bool
	 */
	public static function ensure() {
		if ( function_exists( 'get_option' ) && self::VERSION === (string) get_option( self::VERSION_OPTION, '' ) ) {
			return true;
		}

		return self::install();
	}

	/**
	 * Append one audit record.
	 *
	 * @param string       $event        Dotted event key, e.g. 'settlement.approved'.
	 * @param string       $entity_type  Short entity family, e.g. 'settlement_batch'.
	 * @param string|int   $entity_id    Entity identifier.
	 * @param array        $detail       Small context object (no secrets).
	 * @param int          $principal_id Associated Principal, 0 when not applicable.
	 * @param int|null     $actor_id     Actor, defaults to the current user.
	 * @return bool True when the record was written.
	 */
	public static function record( $event, $entity_type, $entity_id, array $detail = [], $principal_id = 0, $actor_id = null ) {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'insert' ) ) {
			return false;
		}

		$event = self::normalize_event( $event );
		if ( '' === $event ) {
			return false;
		}
		if ( ! self::ensure() ) {
			return false;
		}

		if ( null === $actor_id ) {
			$actor_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		}

		$detail = self::safe_detail( $detail );
		$now    = gmdate( 'Y-m-d H:i:s' );
		$table  = self::table();

		$inserted = $wpdb->insert(
			$table,
			[
				'event'        => $event,
				'entity_type'  => substr( (string) $entity_type, 0, 32 ),
				'entity_id'    => substr( (string) $entity_id, 0, 64 ),
				'principal_id' => $principal_id > 0 ? (int) $principal_id : null,
				'actor_id'     => (int) $actor_id,
				'detail'       => $detail,
				'created_at'   => $now,
			],
			[ '%s', '%s', '%s', '%d', '%d', '%s', '%s' ]
		);

		return false !== $inserted && $inserted > 0;
	}

	/**
	 * Read one page of audit records.
	 *
	 * @param array $args page, per_page, event, entity_type, entity_id, principal, actor.
	 * @return array{items: array, total: int, actions: array, store: string}
	 */
	public static function query( array $args = [] ) {
		global $wpdb;

		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = min( 200, max( 1, (int) ( $args['per_page'] ?? 25 ) ) );
		$out      = [ 'items' => [], 'total' => 0, 'actions' => [], 'store' => 'available' ];

		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			$out['store'] = 'missing';
			return $out;
		}
		if ( ! self::ensure() ) {
			$out['store'] = 'missing';
			return $out;
		}

		$table  = self::table();
		$where  = [];
		$values = [];

		$event = isset( $args['event'] ) ? self::normalize_event( $args['event'] ) : '';
		if ( '' !== $event ) {
			$where[]  = 'event = %s';
			$values[] = $event;
		}
		$type = isset( $args['entity_type'] ) ? (string) $args['entity_type'] : '';
		if ( '' !== $type ) {
			$where[]  = 'entity_type = %s';
			$values[] = substr( $type, 0, 32 );
		}
		$principal = isset( $args['principal'] ) ? (int) $args['principal'] : 0;
		if ( $principal > 0 ) {
			$where[]  = 'principal_id = %d';
			$values[] = $principal;
		}
		$entity_id = isset( $args['entity_id'] ) ? (string) $args['entity_id'] : '';
		if ( '' !== $entity_id ) {
			$where[]  = 'entity_id = %s';
			$values[] = substr( $entity_id, 0, 64 );
		}
		$actor = isset( $args['actor'] ) ? (int) $args['actor'] : 0;
		if ( $actor > 0 ) {
			$where[]  = 'actor_id = %d';
			$values[] = $actor;
		}

		$where_sql = empty( $where ) ? '' : ' WHERE ' . implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table}{$where_sql}";
		$total     = (int) ( empty( $values )
			? $wpdb->get_var( $count_sql )
			: $wpdb->get_var( $wpdb->prepare( $count_sql, $values ) ) );

		$offset    = ( $page - 1 ) * $per_page;
		$rows_sql  = "SELECT id, event, entity_type, entity_id, principal_id, actor_id, detail, created_at FROM {$table}{$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows_args = array_merge( $values, [ $per_page, $offset ] );
		$mode      = defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A';
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, $rows_args ), $mode );

		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$decoded = json_decode( (string) $row['detail'], true );
			$out['items'][] = [
				'id'           => (int) $row['id'],
				'event'        => (string) $row['event'],
				'entity_type'  => (string) $row['entity_type'],
				'entity_id'    => (string) $row['entity_id'],
				'principal_id' => (int) $row['principal_id'],
				'actor_id'     => (int) $row['actor_id'],
				'detail'       => is_array( $decoded ) ? $decoded : [],
				'created_at'   => (string) $row['created_at'],
			];
		}

		$actions = $wpdb->get_col( "SELECT DISTINCT event FROM {$table} ORDER BY event ASC" );
		$out['total']   = $total;
		$out['actions'] = array_values( is_array( $actions ) ? $actions : [] );

		return $out;
	}

	/**
	 * Keep the event key to a documented, printable shape.
	 *
	 * @param mixed $event
	 * @return string
	 */
	public static function normalize_event( $event ) {
		$event = is_scalar( $event ) ? strtolower( (string) $event ) : '';
		$event = preg_replace( '/[^a-z0-9._-]/', '', $event );
		return substr( (string) $event, 0, self::EVENT_MAX );
	}

	/**
	 * Remove detail keys that could leak secrets or documents.
	 *
	 * @param array $detail
	 * @return string JSON object.
	 */
	private static function safe_detail( array $detail ) {
		$blocked = [
			'password', 'secret', 'token', 'private_key', 'api_key', 'authorization',
			'card', 'cvv', 'iban_full', 'document', 'file_url', 'shaba', 'nationalcode',
			'national_code', 'email', 'mobile', 'phone',
		];

		$clean = [];
		foreach ( $detail as $key => $value ) {
			$key = strtolower( (string) $key );
			if ( in_array( $key, $blocked, true ) ) {
				continue;
			}
			if ( is_scalar( $value ) || null === $value ) {
				$clean[ $key ] = is_string( $value ) ? substr( $value, 0, 200 ) : $value;
			} elseif ( is_array( $value ) ) {
				$clean[ $key ] = array_slice( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 0, 20 );
			}
		}

		$json = function_exists( 'wp_json_encode' )
			? wp_json_encode( $clean )
			: json_encode( $clean );

		return is_string( $json ) ? $json : '{}';
	}
}
