<?php
/**
 * Shared $wpdb helpers for the durable notification store.
 *
 * Trait files are explicitly required by WpNotificationStore.php because the
 * project uses PSR-4 class autoloading (traits are not autoloaded).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WpNotificationStoreHelpers {

	/** @return object|null */
	private function db() {
		if ( is_object( $this->db ) ) {
			return $this->db;
		}
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
			return $GLOBALS['wpdb'];
		}

		return null;
	}

	/** @return string */
	private function prefix() {
		if ( '' !== (string) $this->prefix ) {
			return (string) $this->prefix;
		}
		$db = $this->db();
		if ( $db && isset( $db->prefix ) && '' !== (string) $db->prefix ) {
			return (string) $db->prefix;
		}

		return 'wp_';
	}

	/**
	 * Physical table name for a logical store table.
	 *
	 * The schema installer names the notification identity table
	 * `{$prefix}sma_notifications` (no `notification_` segment — see
	 * ARCHITECTURE.md §Data model), while every supporting table uses
	 * `{$prefix}sma_notification_<name>`. The two spellings MUST stay in
	 * sync with NotificationSchemaInstaller::install(), otherwise every
	 * durable read/write silently fails against a missing table.
	 *
	 * @param string $name Logical table name.
	 * @return string
	 */
	private function table( $name ) {
		$name = (string) $name;
		if ( 'notifications' === $name ) {
			return $this->prefix() . 'sma_notifications';
		}

		return $this->prefix() . 'sma_notification_' . $name;
	}

	/**
	 * Allowed columns per table (prevents arbitrary column injection).
	 *
	 * @param string $table
	 * @return string[]
	 */
	private function columns( $table ) {
		$map = [
			'notifications' => [
				'id', 'event_id', 'event_key', 'event_name', 'event_version', 'source_module',
				'principal_id', 'principal_snapshot', 'category_key', 'importance_key', 'impact_key',
				'classification_snapshot', 'retention_policy_key', 'retention_band', 'retention_days',
				'retention_permanent', 'retention_action', 'expires_at', 'status', 'title_en', 'body_en',
				'title_fa', 'body_fa', 'payload_snapshot', 'origin_snapshot', 'actor_id',
				'bulk_campaign_id', 'created_at', 'updated_at', 'archived_at', 'deleted_at',
			],
			'recipients' => [
				'id', 'notification_id', 'principal_id', 'user_id', 'audience', 'resolution_basis',
				'relationship_snapshot', 'read_at', 'in_app_read_at', 'email_read_state',
				'created_at', 'updated_at',
			],
			'deliveries' => [
				'id', 'notification_id', 'recipient_id', 'principal_id', 'channel', 'provider_key',
				'status', 'attempt_count', 'max_attempts', 'next_attempt_at', 'delivered_at',
				'read_state', 'last_error_code', 'last_error_message', 'created_at', 'updated_at',
			],
			'delivery_attempts' => [
				'id', 'delivery_id', 'attempt_no', 'status', 'error_code', 'error_message',
				'provider_ref', 'attempted_at',
			],
			'actions' => [
				'id', 'notification_id', 'action_key', 'label_en', 'label_fa', 'destination_type',
				'target', 'required_capability', 'handler_key', 'idempotency_scope', 'created_at',
			],
			'action_executions' => [
				'id', 'notification_id', 'action_key', 'actor_id', 'principal_id',
				'idempotency_key', 'status', 'result_json', 'executed_at',
			],
			'categories' => [
				'id', 'category_key', 'label_en', 'label_fa', 'description', 'active',
				'group_availability', 'sort_order', 'created_at', 'updated_at',
			],
			'category_access' => [
				'id', 'principal_id', 'admin_user_id', 'category_key', 'allowed', 'changed_by', 'changed_at',
			],
			'category_fields' => [
				'id', 'category_key', 'field_key', 'approved', 'approved_by', 'approved_at',
			],
			'importance_levels' => [
				'id', 'level_key', 'label_en', 'label_fa', 'rank', 'active', 'visual_json',
				'channel_policy_json', 'created_at', 'updated_at',
			],
			'impact_levels' => [
				'id', 'level_key', 'label_en', 'label_fa', 'rank', 'active', 'created_at', 'updated_at',
			],
			'templates' => [
				'id', 'importance_key', 'locale', 'title_template', 'body_template', 'active',
				'created_at', 'updated_at',
			],
			'retention_policies' => [
				'id', 'policy_key', 'label_en', 'label_fa', 'duration_days', 'permanent',
				'expiry_action', 'active', 'created_at', 'updated_at',
			],
			'retention_matrix' => [ 'id', 'importance_key', 'impact_key', 'policy_key', 'updated_at' ],
			'preferences' => [
				'id', 'scope', 'principal_id', 'user_id', 'category_key', 'channel', 'enabled',
				'mandatory', 'group_key', 'updated_by', 'updated_at',
			],
			'bulk_campaigns' => [
				'id', 'sender_id', 'principal_id', 'target_type', 'target_snapshot', 'category_key',
				'importance_key', 'impact_key', 'channels_json', 'preview_json', 'status',
				'total_targets', 'processed_count', 'cursor_value', 'results_json', 'created_at',
				'executed_at', 'updated_at',
			],
			'audit' => [
				'id', 'principal_id', 'notification_id', 'actor_id', 'event_type', 'detail_json',
				'prev_hash', 'record_hash', 'created_at',
			],
			'analytics_daily' => [
				'id', 'principal_id', 'day_key', 'category_key', 'importance_key', 'impact_key',
				'channel', 'generated_count', 'delivered_count', 'failed_count', 'read_count',
				'action_count', 'updated_at',
			],
			'queue' => [
				'id', 'job_key', 'job_type', 'notification_id', 'principal_id', 'payload_json',
				'status', 'attempts', 'available_at', 'locked_until', 'last_error', 'created_at', 'updated_at',
			],
		];

		return $map[ (string) $table ] ?? [];
	}

	/**
	 * JSON columns decoded on read / encoded on write.
	 *
	 * @param string $table
	 * @return string[]
	 */
	private function jsonColumns( $table ) {
		$map = [
			'notifications'    => [ 'classification_snapshot', 'payload_snapshot', 'origin_snapshot' ],
			'categories'       => [ 'group_availability' ],
			'importance_levels'=> [ 'visual_json', 'channel_policy_json' ],
			'bulk_campaigns'   => [ 'target_snapshot', 'channels_json', 'preview_json', 'results_json' ],
			'action_executions'=> [ 'result_json' ],
			'audit'            => [ 'detail_json' ],
			'queue'            => [ 'payload_json' ],
			'recipients'       => [ 'relationship_snapshot' ],
		];

		return $map[ (string) $table ] ?? [];
	}

	/**
	 * @param string               $table
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function filterColumns( $table, array $row ) {
		$allowed = $this->columns( $table );
		$json    = $this->jsonColumns( $table );
		$out     = [];
		foreach ( $row as $key => $value ) {
			if ( ! in_array( (string) $key, $allowed, true ) ) {
				continue;
			}
			if ( in_array( (string) $key, $json, true ) && ( is_array( $value ) || is_object( $value ) ) ) {
				$value = $this->encodeJson( $value );
			}
			if ( is_bool( $value ) ) {
				$value = $value ? 1 : 0;
			}
			$out[ (string) $key ] = $value;
		}

		return $out;
	}

	/** @param mixed $value @return string */
	private function encodeJson( $value ) {
		$encoded = json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		return false === $encoded ? 'null' : $encoded;
	}

	/**
	 * @param string               $table
	 * @param array<string, mixed> $row
	 * @return int 0 on failure.
	 */
	private function insertRow( $table, array $row ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'insert' ) ) {
			return 0;
		}
		$row = $this->filterColumns( $table, $row );
		/*
		 * wpdb::insert() writes an explicit NULL, and MySQL rejects that for a
		 * `NOT NULL ... DEFAULT ''` column ("Column cannot be null"). Omitting
		 * the key lets the schema default apply, and is equivalent to NULL for
		 * nullable columns. This is what keeps the delivery row (whose error
		 * columns are NOT NULL DEFAULT '') from being silently dropped.
		 */
		$row = array_filter(
			$row,
			static function ( $value ) {
				return null !== $value;
			}
		);
		if ( empty( $row ) ) {
			return 0;
		}
		$result = $db->insert( $this->table( $table ), $row );
		if ( false === $result ) {
			return 0;
		}

		return (int) $db->insert_id;
	}

	/**
	 * @param string               $table
	 * @param int                  $id
	 * @param array<string, mixed> $fields
	 * @return bool
	 */
	private function updateRow( $table, $id, array $fields ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'update' ) ) {
			return false;
		}
		$fields = $this->filterColumns( $table, $fields );
		if ( empty( $fields ) ) {
			return false;
		}
		if ( in_array( 'updated_at', $this->columns( $table ), true ) && ! isset( $fields['updated_at'] ) ) {
			$fields['updated_at'] = $this->now();
		}
		$result = $db->update( $this->table( $table ), $fields, [ 'id' => (int) $id ] );

		return false !== $result;
	}

	/**
	 * @param string $table
	 * @param int    $id
	 * @return array<string, mixed>|null
	 */
	private function getRow( $table, $id ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_row' ) ) {
			return null;
		}
		$sql  = $this->prepare( 'SELECT * FROM `' . $this->table( $table ) . '` WHERE id = %d LIMIT 1', [ (int) $id ] );
		$row  = $db->get_row( $sql, 'ARRAY_A' );
		if ( ! is_array( $row ) ) {
			return null;
		}

		return $this->decodeRow( $table, $row );
	}

	/**
	 * @param string  $sql
	 * @param mixed[] $args
	 * @return string
	 */
	private function prepare( $sql, array $args = [] ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'prepare' ) || empty( $args ) ) {
			return (string) $sql;
		}

		return (string) $db->prepare( (string) $sql, ...$args );
	}

	/**
	 * @param string  $sql
	 * @param mixed[] $args
	 * @return array<int, array<string, mixed>>
	 */
	private function queryRows( $sql, array $args = [] ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_results' ) ) {
			return [];
		}
		$rows = $db->get_results( $this->prepare( $sql, $args ), 'ARRAY_A' );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * @param string  $sql
	 * @param mixed[] $args
	 * @return mixed
	 */
	private function queryVar( $sql, array $args = [] ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_var' ) ) {
			return null;
		}

		return $db->get_var( $this->prepare( $sql, $args ) );
	}

	/**
	 * @param string               $table
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function decodeRow( $table, array $row ) {
		foreach ( $this->jsonColumns( $table ) as $column ) {
			if ( array_key_exists( $column, $row ) && is_string( $row[ $column ] ) && '' !== $row[ $column ] ) {
				$decoded = json_decode( $row[ $column ], true );
				if ( null !== $decoded || 'null' === trim( $row[ $column ] ) ) {
					$row[ $column ] = $decoded;
				}
			}
		}

		return $row;
	}

	/**
	 * @param string $table
	 * @param array<int, array<string, mixed>> $rows
	 * @return array<int, array<string, mixed>>
	 */
	private function decodeRows( $table, array $rows ) {
		$out = [];
		foreach ( $rows as $row ) {
			$out[] = $this->decodeRow( $table, $row );
		}

		return $out;
	}

	/** @return string */
	private function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
