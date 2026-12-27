<?php
/**
 * WordPress persistence for durable Principals (P8.2; P-01…P-08).
 *
 * This is the only Principal class that touches $wpdb. All SQL is prepared;
 * table names are Core-owned and fixed. Missing storage never widens
 * access: reads return empty/null and writes return false, so callers fail
 * closed.
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WpPrincipalRepository implements PrincipalRepositoryInterface {

	/** @var object|null */
	private $db;

	/** @var string */
	private $prefix;

	/**
	 * @param object|null $db     Optional $wpdb-compatible object.
	 * @param string      $prefix Optional prefix (tests).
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
	 * @param string $name
	 * @return string
	 */
	private function table( $name ) {
		$prefix = '' !== $this->prefix ? $this->prefix : 'wp_';
		$db     = $this->db();
		if ( '' === $this->prefix && $db && isset( $db->prefix ) ) {
			$prefix = (string) $db->prefix;
		}

		return $prefix . $name;
	}

	/**
	 * @param int $siteId
	 * @return Principal[]
	 */
	public function activeSingleVendors( $siteId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_results' ) ) {
			return [];
		}

		$rows = $db->get_results(
			$db->prepare(
				'SELECT * FROM ' . $this->table( 'sma_principals' )
				. " WHERE principal_type = 'single_vendor' AND status = 'active' AND site_id = %d ORDER BY id ASC",
				(int) $siteId
			),
			ARRAY_A
		);

		return $this->mapRows( $rows );
	}

	/**
	 * @param string $key
	 * @return Principal|null
	 */
	public function findByKey( $key ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_row' ) || '' === (string) $key ) {
			return null;
		}

		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM ' . $this->table( 'sma_principals' ) . ' WHERE principal_key = %s LIMIT 1',
				(string) $key
			),
			ARRAY_A
		);

		return Principal::fromRow( $row );
	}

	/**
	 * @param int $id
	 * @return Principal|null
	 */
	public function findById( $id ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_row' ) || (int) $id < 1 ) {
			return null;
		}

		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM ' . $this->table( 'sma_principals' ) . ' WHERE id = %d LIMIT 1',
				(int) $id
			),
			ARRAY_A
		);

		return Principal::fromRow( $row );
	}

	/**
	 * @param string $provider
	 * @param int    $vendorId
	 * @return Principal|null
	 */
	public function findProviderVendor( $provider, $vendorId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_row' ) || '' === (string) $provider || (int) $vendorId < 1 ) {
			return null;
		}

		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM ' . $this->table( 'sma_principals' )
				. " WHERE principal_type = 'provider_vendor' AND provider = %s AND provider_vendor_id = %d LIMIT 1",
				(string) $provider,
				(int) $vendorId
			),
			ARRAY_A
		);

		return Principal::fromRow( $row );
	}

	/**
	 * @param array<string, mixed> $data
	 * @return Principal|null
	 */
	public function insertPrincipal( array $data ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'insert' ) ) {
			return null;
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		$row = [
			'principal_key'      => (string) ( $data['principal_key'] ?? '' ),
			'principal_type'     => (string) ( $data['principal_type'] ?? '' ),
			'status'             => (string) ( $data['status'] ?? Principal::STATUS_ACTIVE ),
			'label'              => (string) ( $data['label'] ?? '' ),
			'site_id'            => (int) ( $data['site_id'] ?? 0 ),
			'provider'           => isset( $data['provider'] ) ? $data['provider'] : null,
			'provider_vendor_id' => isset( $data['provider_vendor_id'] ) ? (int) $data['provider_vendor_id'] : null,
			'provider_state'     => (string) ( $data['provider_state'] ?? Principal::PROVIDER_STATE_NOT_APPLICABLE ),
			'validated_at'       => isset( $data['validated_at'] ) ? $data['validated_at'] : null,
			'created_by'         => (int) ( $data['created_by'] ?? 0 ),
			'created_at'         => (string) ( $data['created_at'] ?? $now ),
			'updated_at'         => (string) ( $data['updated_at'] ?? $now ),
		];

		$formats = [ '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s' ];
		$result  = $db->insert( $this->table( 'sma_principals' ), $row, $formats );
		if ( false === $result ) {
			// Unique-key race: return the row that won instead of creating a
			// duplicate (idempotent creation, P-02/P-03).
			$existing = $this->findByKey( $row['principal_key'] );
			if ( null !== $existing ) {
				return $existing;
			}

			return null;
		}

		return $this->findById( (int) $db->insert_id );
	}

	/**
	 * @param int                  $id
	 * @param array<string, mixed> $fields
	 * @return bool
	 */
	public function updatePrincipal( $id, array $fields ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'update' ) || (int) $id < 1 || empty( $fields ) ) {
			return false;
		}

		$allowed = [ 'status', 'label', 'provider_state', 'validated_at' ];
		$row     = [];
		$formats = [];
		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				continue;
			}
			$row[ $key ] = $fields[ $key ];
			$formats[]   = in_array( $key, [ 'status', 'label', 'provider_state', 'validated_at', 'updated_at' ], true ) ? '%s' : '%d';
		}
		if ( empty( $row ) ) {
			return false;
		}
		$row['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		$formats[]         = '%s';

		return false !== $db->update( $this->table( 'sma_principals' ), $row, [ 'id' => (int) $id ], $formats, [ '%d' ] );
	}

	/**
	 * @param int $userId
	 * @return Principal[]
	 */
	public function activePrincipalsForUser( $userId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_results' ) || (int) $userId < 1 ) {
			return [];
		}

		$rows = $db->get_results(
			$db->prepare(
				'SELECT p.* FROM ' . $this->table( 'sma_principals' ) . ' p INNER JOIN '
				. $this->table( 'sma_principal_admins' ) . " a ON a.principal_id = p.id
				WHERE a.user_id = %d AND a.status = 'active' AND p.status = 'active'
				ORDER BY p.id ASC",
				(int) $userId
			),
			ARRAY_A
		);

		return $this->mapRows( $rows );
	}

	/**
	 * @param int $principalId
	 * @return int
	 */
	public function activeAssociationCount( $principalId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_var' ) || (int) $principalId < 1 ) {
			return 0;
		}

		$count = $db->get_var(
			$db->prepare(
				'SELECT COUNT(*) FROM ' . $this->table( 'sma_principal_admins' )
				. " WHERE principal_id = %d AND status = 'active'",
				(int) $principalId
			)
		);

		return (int) $count;
	}

	/**
	 * @param int $principalId
	 * @return array<int, array<string, mixed>>
	 */
	public function activeAssociations( $principalId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_results' ) || (int) $principalId < 1 ) {
			return [];
		}

		$rows = $db->get_results(
			$db->prepare(
				'SELECT user_id, granted_by, granted_at FROM ' . $this->table( 'sma_principal_admins' )
				. " WHERE principal_id = %d AND status = 'active' ORDER BY user_id ASC",
				(int) $principalId
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * @param int $userId
	 * @param int $principalId
	 * @return bool
	 */
	public function isAuthorized( $userId, $principalId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_var' ) || (int) $userId < 1 || (int) $principalId < 1 ) {
			return false;
		}

		$found = $db->get_var(
			$db->prepare(
				'SELECT id FROM ' . $this->table( 'sma_principal_admins' )
				. " WHERE principal_id = %d AND user_id = %d AND status = 'active' LIMIT 1",
				(int) $principalId,
				(int) $userId
			)
		);

		return null !== $found && '' !== $found;
	}

	/**
	 * @param int    $principalId
	 * @param int    $userId
	 * @param int    $actorId
	 * @param string $reason
	 * @return bool
	 */
	public function grantAdmin( $principalId, $userId, $actorId, $reason ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'query' ) || (int) $principalId < 1 || (int) $userId < 1 ) {
			return false;
		}

		$now  = gmdate( 'Y-m-d H:i:s' );
		$sql  = 'INSERT INTO ' . $this->table( 'sma_principal_admins' )
			. ' (principal_id, user_id, status, granted_by, granted_at, revoked_by, revoked_at, reason)'
			. " VALUES (%d, %d, 'active', %d, %s, 0, NULL, %s)"
			. " ON DUPLICATE KEY UPDATE status = 'active', granted_by = VALUES(granted_by),"
			. ' granted_at = VALUES(granted_at), revoked_by = 0, revoked_at = NULL, reason = VALUES(reason)';
		$result = $db->query(
			$db->prepare( $sql, (int) $principalId, (int) $userId, (int) $actorId, $now, (string) $reason )
		);

		return false !== $result;
	}

	/**
	 * @param int    $principalId
	 * @param int    $userId
	 * @param int    $actorId
	 * @param string $reason
	 * @return bool
	 */
	public function revokeAdmin( $principalId, $userId, $actorId, $reason ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'query' ) ) {
			return false;
		}

		$now    = gmdate( 'Y-m-d H:i:s' );
		$result = $db->query(
			$db->prepare(
				'UPDATE ' . $this->table( 'sma_principal_admins' )
				. " SET status = 'revoked', revoked_by = %d, revoked_at = %s, reason = %s
				WHERE principal_id = %d AND user_id = %d AND status = 'active'",
				(int) $actorId,
				$now,
				(string) $reason,
				(int) $principalId,
				(int) $userId
			)
		);

		return false !== $result;
	}

	/**
	 * @param int    $principalId
	 * @param string $aliasType
	 * @param string $aliasRef
	 * @param int    $actorId
	 * @return bool
	 */
	public function addLegacyAlias( $principalId, $aliasType, $aliasRef, $actorId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'query' ) || (int) $principalId < 1 || '' === (string) $aliasRef ) {
			return false;
		}

		$result = $db->query(
			$db->prepare(
				'INSERT INTO ' . $this->table( 'sma_principal_legacy_alias' )
				. ' (principal_id, alias_type, alias_ref, created_by, created_at) VALUES (%d, %s, %s, %d, %s)'
				. ' ON DUPLICATE KEY UPDATE principal_id = VALUES(principal_id)',
				(int) $principalId,
				(string) $aliasType,
				(string) $aliasRef,
				(int) $actorId,
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		return false !== $result;
	}

	/**
	 * @param int $principalId
	 * @return array<int, array<string, mixed>>
	 */
	public function legacyAliases( $principalId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_results' ) || (int) $principalId < 1 ) {
			return [];
		}

		$rows = $db->get_results(
			$db->prepare(
				'SELECT alias_type, alias_ref FROM ' . $this->table( 'sma_principal_legacy_alias' )
				. ' WHERE principal_id = %d ORDER BY id ASC',
				(int) $principalId
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * @param int $vendorId
	 * @param int $siteId
	 * @return Principal[]
	 */
	public function candidatePrincipalsForVendor( $vendorId, $siteId ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_results' ) || (int) $vendorId < 1 ) {
			return [];
		}

		$rows = $db->get_results(
			$db->prepare(
				'SELECT DISTINCT p.* FROM ' . $this->table( 'sma_principals' ) . ' p LEFT JOIN '
				. $this->table( 'sma_principal_legacy_alias' ) . " a ON a.principal_id = p.id
				WHERE p.status = 'active' AND p.site_id = %d AND (
					(p.principal_type = 'provider_vendor' AND p.provider_vendor_id = %d)
					OR (p.principal_type = 'single_vendor' AND a.alias_type = 'legacy_vendor' AND a.alias_ref = %s)
				) ORDER BY p.id ASC",
				(int) $siteId,
				(int) $vendorId,
				(string) $vendorId
			),
			ARRAY_A
		);

		return $this->mapRows( $rows );
	}

	/**
	 * @param string   $recordType
	 * @param string   $recordRef
	 * @param int|null $principalId
	 * @param string   $status
	 * @param string   $detail
	 * @return bool
	 */
	public function recordLegacyMapping( $recordType, $recordRef, $principalId, $status, $detail ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'query' ) ) {
			return false;
		}

		$now    = gmdate( 'Y-m-d H:i:s' );
		$result = $db->query(
			$db->prepare(
				'INSERT INTO ' . $this->table( 'sma_principal_legacy_map' )
				. ' (legacy_type, legacy_ref, principal_id, status, detail, created_at, updated_at)'
				. ' VALUES (%s, %s, %d, %s, %s, %s, %s)'
				. ' ON DUPLICATE KEY UPDATE principal_id = VALUES(principal_id), status = VALUES(status),'
				. ' detail = VALUES(detail), updated_at = VALUES(updated_at)',
				(string) $recordType,
				(string) $recordRef,
				null === $principalId ? 0 : (int) $principalId,
				(string) $status,
				(string) $detail,
				$now,
				$now
			)
		);

		return false !== $result;
	}

	/**
	 * @param string $recordType
	 * @param string $recordRef
	 * @return array<string, mixed>|null
	 */
	public function legacyMapping( $recordType, $recordRef ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_row' ) ) {
			return null;
		}

		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM ' . $this->table( 'sma_principal_legacy_map' )
				. ' WHERE legacy_type = %s AND legacy_ref = %s LIMIT 1',
				(string) $recordType,
				(string) $recordRef
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param string $status
	 * @return array<int, array<string, mixed>>
	 */
	public function listLegacyMappings( $status = '' ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'get_results' ) ) {
			return [];
		}

		$sql = 'SELECT * FROM ' . $this->table( 'sma_principal_legacy_map' );
		if ( '' !== (string) $status ) {
			$sql .= $db->prepare( ' WHERE status = %s', (string) $status );
		}
		$sql .= ' ORDER BY id ASC';

		$rows = $db->get_results( $sql, ARRAY_A );

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * @param int|null             $principalId
	 * @param int                  $actorId
	 * @param string               $action
	 * @param array<string, mixed> $detail
	 * @return void
	 */
	public function audit( $principalId, $actorId, $action, array $detail = [] ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'insert' ) ) {
			return;
		}

		$db->insert(
			$this->table( 'sma_principal_audit' ),
			[
				'principal_id' => null === $principalId ? null : (int) $principalId,
				'actor_id'     => (int) $actorId,
				'action'       => (string) $action,
				'detail'       => function_exists( 'wp_json_encode' ) ? wp_json_encode( $detail ) : json_encode( $detail ),
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			],
			[ '%d', '%d', '%s', '%s', '%s' ]
		);
	}

	/**
	 * @param mixed $rows
	 * @return Principal[]
	 */
	private function mapRows( $rows ) {
		$out = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$principal = Principal::fromRow( $row );
			if ( null !== $principal ) {
				$out[] = $principal;
			}
		}

		return $out;
	}
}
