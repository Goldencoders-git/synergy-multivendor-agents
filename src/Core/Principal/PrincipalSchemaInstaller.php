<?php
/**
 * Principal schema installer (P8.2; P-01/P-02).
 *
 * Mirrors the approved durable-financial-schema pattern: idempotent
 * CREATE TABLE IF NOT EXISTS statements, no destructive ALTER/DROP, and a
 * version marker written only after a statement-clean install. A failed
 * install leaves the marker untouched so Principal-scoped operations fail
 * closed.
 *
 * Tables (all Core-owned):
 *   {prefix}sma_principals            durable identity/lifecycle records
 *   {prefix}sma_principal_admins      explicit Administrator associations
 *   {prefix}sma_principal_legacy_map  per-record legacy mapping evidence
 *   {prefix}sma_principal_legacy_alias explicit legacy vendor aliases
 *   {prefix}sma_principal_audit       append-only attributable audit trail
 *
 * The `active_scope` generated column makes "exactly one active P0 per
 * site" a storage-level invariant as well as a lifecycle rule (P-02).
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalSchemaInstaller {

	const SCHEMA_VERSION    = '1';
	const VERSION_OPTION    = 'sma_principal_schema_version';

	const MIGRATION_VERSION = '1';
	const MIGRATION_OPTION  = 'sma_principal_migration_version';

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

	/**
	 * @return object|null
	 */
	private function db() {
		if ( null !== $this->db ) {
			return $this->db;
		}
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
			return $GLOBALS['wpdb'];
		}

		return null;
	}

	/**
	 * @return string
	 */
	private function prefix() {
		if ( '' !== $this->prefix ) {
			return $this->prefix;
		}
		$db = $this->db();
		if ( $db && isset( $db->prefix ) ) {
			return (string) $db->prefix;
		}

		return 'wp_';
	}

	/**
	 * @return string
	 */
	public function installedMarker() {
		if ( ! function_exists( 'get_option' ) ) {
			return '';
		}
		$value = get_option( self::VERSION_OPTION, false );

		return ( is_string( $value ) || is_int( $value ) ) && '' !== (string) $value ? (string) $value : '';
	}

	/**
	 * @return bool
	 */
	public function isInstalled() {
		return $this->installedMarker() === self::SCHEMA_VERSION;
	}

	/**
	 * @return string
	 */
	public function migrationMarker() {
		if ( ! function_exists( 'get_option' ) ) {
			return '';
		}
		$value = get_option( self::MIGRATION_OPTION, false );

		return ( is_string( $value ) || is_int( $value ) ) && '' !== (string) $value ? (string) $value : '';
	}

	/**
	 * Whether the one-time P0 migration has already run.
	 *
	 * @return bool
	 */
	public function migrationComplete() {
		return $this->migrationMarker() === self::MIGRATION_VERSION;
	}

	/**
	 * Mark the controlled P0/legacy migration complete.
	 *
	 * @return bool
	 */
	public function markMigrationComplete() {
		if ( ! function_exists( 'update_option' ) ) {
			return false;
		}
		$existing = $this->migrationMarker();
		if ( '' === $existing && function_exists( 'add_option' ) ) {
			return (bool) add_option( self::MIGRATION_OPTION, self::MIGRATION_VERSION, '', false );
		}

		return (bool) update_option( self::MIGRATION_OPTION, self::MIGRATION_VERSION, false );
	}

	/**
	 * DDL statements. Exposed for static tests and diagnostics.
	 *
	 * @return string[]
	 */
	public function statements() {
		$p  = $this->prefix();
		$tP = $p . 'sma_principals';
		$tA = $p . 'sma_principal_admins';
		$tM = $p . 'sma_principal_legacy_map';
		$tL = $p . 'sma_principal_legacy_alias';
		$tU = $p . 'sma_principal_audit';

		return [
			"CREATE TABLE IF NOT EXISTS {$tP} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				principal_key VARCHAR(191) NOT NULL,
				principal_type VARCHAR(32) NOT NULL,
				status VARCHAR(20) NOT NULL DEFAULT 'active',
				label VARCHAR(191) NOT NULL DEFAULT '',
				site_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				provider VARCHAR(64) NULL DEFAULT NULL,
				provider_vendor_id BIGINT UNSIGNED NULL DEFAULT NULL,
				provider_state VARCHAR(20) NOT NULL DEFAULT 'not_applicable',
				validated_at DATETIME NULL DEFAULT NULL,
				created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				active_scope VARCHAR(191) GENERATED ALWAYS AS (
					CASE WHEN principal_type = 'single_vendor' AND status = 'active'
						THEN CONCAT('p0:', site_id) END
				) STORED,
				PRIMARY KEY (id),
				UNIQUE KEY uq_principal_key (principal_key),
				UNIQUE KEY uq_active_single_vendor (active_scope),
				UNIQUE KEY uq_provider_vendor (provider, provider_vendor_id),
				KEY idx_site_status (site_id, status),
				KEY idx_type_status (principal_type, status)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tA} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				principal_id BIGINT UNSIGNED NOT NULL,
				user_id BIGINT UNSIGNED NOT NULL,
				status VARCHAR(20) NOT NULL DEFAULT 'active',
				granted_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				granted_at DATETIME NOT NULL,
				revoked_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				revoked_at DATETIME NULL DEFAULT NULL,
				reason VARCHAR(191) NOT NULL DEFAULT '',
				PRIMARY KEY (id),
				UNIQUE KEY uq_principal_user (principal_id, user_id),
				KEY idx_user_status (user_id, status),
				KEY idx_principal_status (principal_id, status)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tM} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				legacy_type VARCHAR(64) NOT NULL,
				legacy_ref VARCHAR(191) NOT NULL,
				principal_id BIGINT UNSIGNED NULL DEFAULT NULL,
				status VARCHAR(20) NOT NULL DEFAULT 'unmapped',
				detail TEXT NULL,
				created_at DATETIME NOT NULL,
				updated_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_legacy_record (legacy_type, legacy_ref),
				KEY idx_status (status),
				KEY idx_principal (principal_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tL} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				principal_id BIGINT UNSIGNED NOT NULL,
				alias_type VARCHAR(32) NOT NULL,
				alias_ref VARCHAR(191) NOT NULL,
				created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_alias (alias_type, alias_ref),
				KEY idx_principal (principal_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tU} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				principal_id BIGINT UNSIGNED NULL DEFAULT NULL,
				actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				action VARCHAR(64) NOT NULL,
				detail TEXT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_principal (principal_id),
				KEY idx_action (action),
				KEY idx_created (created_at)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
		];
	}

	/**
	 * Idempotent install. Returns false without advancing the marker when a
	 * statement fails.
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
