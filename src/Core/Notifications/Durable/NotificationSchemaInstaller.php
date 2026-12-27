<?php
/**
 * Phase 9 central-notification schema installer.
 *
 * Mirrors the approved durable-installer pattern used by the financial and
 * Principal layers:
 *
 *   - CREATE TABLE IF NOT EXISTS only; no destructive ALTER/DROP;
 *   - a version marker is written ONLY after a statement-clean install;
 *   - a failed install leaves the marker untouched, so durable
 *     notification processing fails closed instead of half-enabling.
 *
 * The physical schema is an engineering resolution (ER-02/ER-03a/ER-04a/
 * ER-05/ER-06/ER-11a/ER-13) under the approved Phase 9 requirements. The
 * audit table is deliberately separate from the notification tables so
 * notification retention can never silently delete audit evidence.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NotificationSchemaInstaller {

	const SCHEMA_VERSION = '1';
	const VERSION_OPTION = 'sma_notification_schema_version';

	/** @var object|null */
	private $db;

	/** @var string */
	private $prefix;

	/**
	 * @param object|null $db     Optional $wpdb-compatible object.
	 * @param string      $prefix Optional table prefix (tests).
	 */
	public function __construct( $db = null, $prefix = '' ) {
		$this->db     = is_object( $db ) ? $db : null;
		$this->prefix = (string) $prefix;
	}

	/** @return object|null */
	private function db() {
		if ( null !== $this->db ) {
			return $this->db;
		}
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
			return $GLOBALS['wpdb'];
		}

		return null;
	}

	/** @return string */
	public function prefix() {
		if ( '' !== $this->prefix ) {
			return $this->prefix;
		}
		$db = $this->db();
		if ( $db && isset( $db->prefix ) ) {
			return (string) $db->prefix;
		}

		return 'wp_';
	}

	/** @return string */
	public function installedMarker() {
		if ( ! function_exists( 'get_option' ) ) {
			return '';
		}
		$value = get_option( self::VERSION_OPTION, false );

		return ( is_string( $value ) || is_int( $value ) ) && '' !== (string) $value ? (string) $value : '';
	}

	/** @return bool */
	public function isInstalled() {
		return $this->installedMarker() === self::SCHEMA_VERSION;
	}

	/**
	 * DDL statements. Public for static/schema tests.
	 *
	 * @return string[]
	 */
	public function statements() {
		$p = $this->prefix();

		return [
			"CREATE TABLE IF NOT EXISTS {$p}sma_notifications (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				event_id VARCHAR(191) NOT NULL DEFAULT '',
				event_key VARCHAR(191) NOT NULL,
				event_name VARCHAR(191) NOT NULL,
				event_version VARCHAR(32) NOT NULL DEFAULT '1',
				source_module VARCHAR(191) NOT NULL DEFAULT '',
				principal_id BIGINT UNSIGNED NOT NULL,
				principal_snapshot VARCHAR(191) NOT NULL DEFAULT '',
				category_key VARCHAR(64) NOT NULL,
				importance_key VARCHAR(64) NOT NULL,
				impact_key VARCHAR(64) NOT NULL,
				classification_snapshot TEXT NULL,
				retention_policy_key VARCHAR(64) NOT NULL,
				retention_band VARCHAR(32) NOT NULL DEFAULT '',
				retention_days INT UNSIGNED NULL DEFAULT NULL,
				retention_permanent TINYINT(1) NOT NULL DEFAULT 0,
				retention_action VARCHAR(16) NOT NULL DEFAULT 'delete',
				expires_at DATETIME NULL DEFAULT NULL,
				status VARCHAR(16) NOT NULL DEFAULT 'active',
				title_en VARCHAR(255) NOT NULL DEFAULT '',
				body_en TEXT NULL,
				title_fa VARCHAR(255) NOT NULL DEFAULT '',
				body_fa TEXT NULL,
				payload_snapshot TEXT NULL,
				origin_snapshot TEXT NULL,
				actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				bulk_campaign_id BIGINT UNSIGNED NULL DEFAULT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				archived_at DATETIME NULL DEFAULT NULL,
				deleted_at DATETIME NULL DEFAULT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_event_key (event_key),
				KEY idx_principal_status (principal_id, status),
				KEY idx_principal_created (principal_id, created_at),
				KEY idx_category (category_key),
				KEY idx_importance (importance_key),
				KEY idx_impact (impact_key),
				KEY idx_retention (status, retention_permanent, expires_at),
				KEY idx_campaign (bulk_campaign_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_recipients (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				notification_id BIGINT UNSIGNED NOT NULL,
				principal_id BIGINT UNSIGNED NOT NULL,
				user_id BIGINT UNSIGNED NOT NULL,
				audience VARCHAR(32) NOT NULL,
				resolution_basis VARCHAR(191) NOT NULL DEFAULT '',
				relationship_snapshot TEXT NULL,
				read_at DATETIME NULL DEFAULT NULL,
				in_app_read_at DATETIME NULL DEFAULT NULL,
				email_read_state VARCHAR(24) NOT NULL DEFAULT 'unknown',
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_notification_user (notification_id, user_id),
				KEY idx_user_principal (user_id, principal_id),
				KEY idx_principal (principal_id),
				KEY idx_notification (notification_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_deliveries (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				notification_id BIGINT UNSIGNED NOT NULL,
				recipient_id BIGINT UNSIGNED NOT NULL,
				principal_id BIGINT UNSIGNED NOT NULL,
				channel VARCHAR(32) NOT NULL,
				provider_key VARCHAR(64) NOT NULL DEFAULT '',
				status VARCHAR(24) NOT NULL DEFAULT 'pending',
				attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
				max_attempts INT UNSIGNED NOT NULL DEFAULT 3,
				next_attempt_at DATETIME NULL DEFAULT NULL,
				delivered_at DATETIME NULL DEFAULT NULL,
				read_state VARCHAR(24) NOT NULL DEFAULT 'unknown',
				last_error_code VARCHAR(64) NOT NULL DEFAULT '',
				last_error_message VARCHAR(255) NOT NULL DEFAULT '',
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_notification_recipient_channel (notification_id, recipient_id, channel),
				KEY idx_status_next (status, next_attempt_at),
				KEY idx_principal_channel (principal_id, channel),
				KEY idx_notification (notification_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_delivery_attempts (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				delivery_id BIGINT UNSIGNED NOT NULL,
				attempt_no INT UNSIGNED NOT NULL,
				status VARCHAR(24) NOT NULL,
				error_code VARCHAR(64) NOT NULL DEFAULT '',
				error_message VARCHAR(255) NOT NULL DEFAULT '',
				provider_ref VARCHAR(191) NOT NULL DEFAULT '',
				attempted_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_delivery_attempt (delivery_id, attempt_no),
				KEY idx_delivery (delivery_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_actions (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				notification_id BIGINT UNSIGNED NOT NULL,
				action_key VARCHAR(64) NOT NULL,
				label_en VARCHAR(191) NOT NULL DEFAULT '',
				label_fa VARCHAR(191) NOT NULL DEFAULT '',
				destination_type VARCHAR(24) NOT NULL DEFAULT 'navigate',
				target VARCHAR(255) NOT NULL DEFAULT '',
				required_capability VARCHAR(64) NOT NULL DEFAULT '',
				handler_key VARCHAR(64) NOT NULL DEFAULT '',
				idempotency_scope VARCHAR(32) NOT NULL DEFAULT 'actor',
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_notification_action (notification_id, action_key),
				KEY idx_notification (notification_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_action_executions (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				notification_id BIGINT UNSIGNED NOT NULL,
				action_key VARCHAR(64) NOT NULL,
				actor_id BIGINT UNSIGNED NOT NULL,
				principal_id BIGINT UNSIGNED NOT NULL,
				idempotency_key VARCHAR(191) NOT NULL,
				status VARCHAR(24) NOT NULL,
				result_json TEXT NULL,
				executed_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_action_idempotency (idempotency_key),
				KEY idx_notification (notification_id),
				KEY idx_actor (actor_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_categories (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				category_key VARCHAR(64) NOT NULL,
				label_en VARCHAR(191) NOT NULL DEFAULT '',
				label_fa VARCHAR(191) NOT NULL DEFAULT '',
				description VARCHAR(255) NOT NULL DEFAULT '',
				active TINYINT(1) NOT NULL DEFAULT 1,
				group_availability TEXT NULL,
				sort_order INT NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_category_key (category_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_category_access (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				principal_id BIGINT UNSIGNED NOT NULL,
				admin_user_id BIGINT UNSIGNED NOT NULL,
				category_key VARCHAR(64) NOT NULL,
				allowed TINYINT(1) NOT NULL DEFAULT 1,
				changed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				changed_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_principal_user_category (principal_id, admin_user_id, category_key),
				KEY idx_user_principal (admin_user_id, principal_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_category_fields (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				category_key VARCHAR(64) NOT NULL,
				field_key VARCHAR(64) NOT NULL,
				approved TINYINT(1) NOT NULL DEFAULT 1,
				approved_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				approved_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_category_field (category_key, field_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_importance_levels (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				level_key VARCHAR(64) NOT NULL,
				label_en VARCHAR(191) NOT NULL DEFAULT '',
				label_fa VARCHAR(191) NOT NULL DEFAULT '',
				`rank` INT NOT NULL DEFAULT 0,
				active TINYINT(1) NOT NULL DEFAULT 1,
				visual_json TEXT NULL,
				channel_policy_json TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_importance_key (level_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_impact_levels (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				level_key VARCHAR(64) NOT NULL,
				label_en VARCHAR(191) NOT NULL DEFAULT '',
				label_fa VARCHAR(191) NOT NULL DEFAULT '',
				`rank` INT NOT NULL DEFAULT 0,
				active TINYINT(1) NOT NULL DEFAULT 1,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_impact_key (level_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_templates (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				importance_key VARCHAR(64) NOT NULL,
				locale VARCHAR(8) NOT NULL,
				title_template VARCHAR(255) NOT NULL DEFAULT '',
				body_template TEXT NULL,
				active TINYINT(1) NOT NULL DEFAULT 1,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_importance_locale (importance_key, locale)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_retention_policies (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				policy_key VARCHAR(64) NOT NULL,
				label_en VARCHAR(191) NOT NULL DEFAULT '',
				label_fa VARCHAR(191) NOT NULL DEFAULT '',
				duration_days INT UNSIGNED NULL DEFAULT NULL,
				permanent TINYINT(1) NOT NULL DEFAULT 0,
				expiry_action VARCHAR(16) NOT NULL DEFAULT 'delete',
				active TINYINT(1) NOT NULL DEFAULT 1,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_policy_key (policy_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_retention_matrix (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				importance_key VARCHAR(64) NOT NULL,
				impact_key VARCHAR(64) NOT NULL,
				policy_key VARCHAR(64) NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_importance_impact (importance_key, impact_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_preferences (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				scope VARCHAR(16) NOT NULL,
				principal_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				category_key VARCHAR(64) NOT NULL DEFAULT '*',
				channel VARCHAR(32) NOT NULL DEFAULT '*',
				enabled TINYINT(1) NOT NULL DEFAULT 1,
				mandatory TINYINT(1) NOT NULL DEFAULT 0,
				group_key VARCHAR(32) NOT NULL DEFAULT '',
				updated_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_preference_scope (scope, principal_id, user_id, category_key, channel)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_bulk_campaigns (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				sender_id BIGINT UNSIGNED NOT NULL,
				principal_id BIGINT UNSIGNED NOT NULL,
				target_type VARCHAR(32) NOT NULL,
				target_snapshot TEXT NULL,
				category_key VARCHAR(64) NOT NULL,
				importance_key VARCHAR(64) NOT NULL DEFAULT '',
				impact_key VARCHAR(64) NOT NULL DEFAULT '',
				channels_json TEXT NULL,
				preview_json TEXT NULL,
				status VARCHAR(24) NOT NULL DEFAULT 'draft',
				total_targets INT UNSIGNED NOT NULL DEFAULT 0,
				processed_count INT UNSIGNED NOT NULL DEFAULT 0,
				cursor_value BIGINT UNSIGNED NOT NULL DEFAULT 0,
				results_json TEXT NULL,
				created_at DATETIME NOT NULL,
				executed_at DATETIME NULL DEFAULT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_principal (principal_id),
				KEY idx_status (status)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_audit (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				principal_id BIGINT UNSIGNED NULL DEFAULT NULL,
				notification_id BIGINT UNSIGNED NULL DEFAULT NULL,
				actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				event_type VARCHAR(64) NOT NULL,
				detail_json TEXT NULL,
				prev_hash CHAR(64) NOT NULL DEFAULT '',
				record_hash CHAR(64) NOT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_principal (principal_id),
				KEY idx_notification (notification_id),
				KEY idx_event (event_type),
				KEY idx_created (created_at),
				KEY idx_actor (actor_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_analytics_daily (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				principal_id BIGINT UNSIGNED NOT NULL,
				day_key DATE NOT NULL,
				category_key VARCHAR(64) NOT NULL DEFAULT '*',
				importance_key VARCHAR(64) NOT NULL DEFAULT '*',
				impact_key VARCHAR(64) NOT NULL DEFAULT '*',
				channel VARCHAR(32) NOT NULL DEFAULT '*',
				generated_count INT UNSIGNED NOT NULL DEFAULT 0,
				delivered_count INT UNSIGNED NOT NULL DEFAULT 0,
				failed_count INT UNSIGNED NOT NULL DEFAULT 0,
				read_count INT UNSIGNED NOT NULL DEFAULT 0,
				action_count INT UNSIGNED NOT NULL DEFAULT 0,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_rollup (principal_id, day_key, category_key, importance_key, impact_key, channel),
				KEY idx_principal_day (principal_id, day_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$p}sma_notification_queue (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				job_key VARCHAR(191) NOT NULL,
				job_type VARCHAR(32) NOT NULL,
				notification_id BIGINT UNSIGNED NULL DEFAULT NULL,
				principal_id BIGINT UNSIGNED NULL DEFAULT NULL,
				payload_json TEXT NULL,
				status VARCHAR(20) NOT NULL DEFAULT 'pending',
				attempts INT UNSIGNED NOT NULL DEFAULT 0,
				available_at DATETIME NOT NULL,
				locked_until DATETIME NULL DEFAULT NULL,
				last_error VARCHAR(255) NOT NULL DEFAULT '',
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_job_key (job_key),
				KEY idx_status_available (status, available_at),
				KEY idx_notification (notification_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
		];
	}

	/**
	 * Idempotent install. Returns false (marker untouched) on failure.
	 *
	 * @return bool
	 */
	public function install() {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'query' ) ) {
			return false;
		}

		foreach ( $this->statements() as $statement ) {
			$result = $db->query( $statement );
			if ( false === $result ) {
				return false;
			}
		}

		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return false;
		}

		$existing = $this->installedMarker();
		if ( self::SCHEMA_VERSION === $existing ) {
			return true;
		}
		if ( '' !== $existing ) {
			return (bool) update_option( self::VERSION_OPTION, self::SCHEMA_VERSION, false );
		}
		if ( function_exists( 'add_option' ) ) {
			return (bool) add_option( self::VERSION_OPTION, self::SCHEMA_VERSION, '', false );
		}

		return false;
	}
}
