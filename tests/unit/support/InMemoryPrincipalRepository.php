<?php
/**
 * In-memory Principal repository (test support).
 *
 * Implements the production PrincipalRepositoryInterface without a
 * database so domain rules (cardinality, explicit association, mapping,
 * provider state) can be exercised deterministically. It is ALSO used by
 * the in-CodeMode principal suite when no live WordPress is present.
 *
 * @package SMA\Tests\Support
 */

namespace SMA\Tests\Support;

use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalRepositoryInterface;

final class InMemoryPrincipalRepository implements PrincipalRepositoryInterface {

	/** @var array<int, array<string, mixed>> */
	private $principals = [];

	/** @var int */
	private $nextId = 1;

	/** @var array<int, array<int, array<string, mixed>>> principal_id => user_id => row */
	private $admins = [];

	/** @var array<string, array{principal_id: int, alias_type: string, alias_ref: string}> */
	private $aliases = [];

	/** @var array<string, array<string, mixed>> "type|ref" => row */
	private $mappings = [];

	/** @var array<int, array<string, mixed>> */
	private $auditLog = [];

	/**
	 * @param array<string, mixed> $data
	 * @return Principal|null
	 */
	public function seed( array $data ) {
		return $this->insertPrincipal( $data );
	}

	/**
	 * Insert WITHOUT the P0 uniqueness guard. Test-only: simulates a
	 * corrupted/legacy store so the resolver's cardinality denial can be
	 * proven (the guard is the normal path; the resolver must ALSO deny).
	 *
	 * @param array<string, mixed> $data
	 * @return Principal|null
	 */
	public function forceInsert( array $data ) {
		$key = (string) ( $data['principal_key'] ?? '' );
		if ( '' === $key ) {
			return null;
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		$id  = $this->nextId++;
		$this->principals[ $id ] = [
			'id'                 => $id,
			'principal_key'      => $key,
			'principal_type'     => (string) ( $data['principal_type'] ?? '' ),
			'status'             => (string) ( $data['status'] ?? Principal::STATUS_ACTIVE ),
			'label'              => (string) ( $data['label'] ?? '' ),
			'site_id'            => (int) ( $data['site_id'] ?? 0 ),
			'provider'           => $data['provider'] ?? null,
			'provider_vendor_id' => $data['provider_vendor_id'] ?? null,
			'provider_state'     => (string) ( $data['provider_state'] ?? Principal::PROVIDER_STATE_NOT_APPLICABLE ),
			'validated_at'       => $data['validated_at'] ?? null,
			'created_by'         => (int) ( $data['created_by'] ?? 0 ),
			'created_at'         => (string) ( $data['created_at'] ?? $now ),
			'updated_at'         => (string) ( $data['updated_at'] ?? $now ),
		];

		return Principal::fromRow( $this->principals[ $id ] );
	}

	/**
	 * @return Principal[]
	 */
	public function activeSingleVendors( $siteId ) {
		return $this->filter(
			static function ( $row ) use ( $siteId ) {
				return Principal::TYPE_SINGLE_VENDOR === $row['principal_type']
					&& Principal::STATUS_ACTIVE === $row['status']
					&& (int) $row['site_id'] === (int) $siteId;
			}
		);
	}

	/**
	 * @return Principal|null
	 */
	public function findByKey( $key ) {
		foreach ( $this->principals as $row ) {
			if ( $row['principal_key'] === (string) $key ) {
				return Principal::fromRow( $row );
			}
		}

		return null;
	}

	/**
	 * @return Principal|null
	 */
	public function findById( $id ) {
		$row = $this->principals[ (int) $id ] ?? null;

		return is_array( $row ) ? Principal::fromRow( $row ) : null;
	}

	/**
	 * @return Principal|null
	 */
	public function findProviderVendor( $provider, $vendorId ) {
		foreach ( $this->principals as $row ) {
			if ( Principal::TYPE_PROVIDER_VENDOR === $row['principal_type']
				&& (string) $row['provider'] === (string) $provider
				&& (int) $row['provider_vendor_id'] === (int) $vendorId ) {
				return Principal::fromRow( $row );
			}
		}

		return null;
	}

	/**
	 * @param array<string, mixed> $data
	 * @return Principal|null
	 */
	public function insertPrincipal( array $data ) {
		$key = (string) ( $data['principal_key'] ?? '' );
		if ( '' === $key ) {
			return null;
		}
		$existing = $this->findByKey( $key );
		if ( null !== $existing ) {
			return $existing;
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		$id  = $this->nextId++;
		$this->principals[ $id ] = [
			'id'                 => $id,
			'principal_key'      => $key,
			'principal_type'     => (string) ( $data['principal_type'] ?? '' ),
			'status'             => (string) ( $data['status'] ?? Principal::STATUS_ACTIVE ),
			'label'              => (string) ( $data['label'] ?? '' ),
			'site_id'            => (int) ( $data['site_id'] ?? 0 ),
			'provider'           => $data['provider'] ?? null,
			'provider_vendor_id' => $data['provider_vendor_id'] ?? null,
			'provider_state'     => (string) ( $data['provider_state'] ?? Principal::PROVIDER_STATE_NOT_APPLICABLE ),
			'validated_at'       => $data['validated_at'] ?? null,
			'created_by'         => (int) ( $data['created_by'] ?? 0 ),
			'created_at'         => (string) ( $data['created_at'] ?? $now ),
			'updated_at'         => (string) ( $data['updated_at'] ?? $now ),
		];

		// Storage-level P0 uniqueness (mirrors the generated column).
		if ( Principal::TYPE_SINGLE_VENDOR === $this->principals[ $id ]['principal_type']
			&& Principal::STATUS_ACTIVE === $this->principals[ $id ]['status'] ) {
			$dupes = $this->activeSingleVendors( $this->principals[ $id ]['site_id'] );
			if ( count( $dupes ) > 1 ) {
				unset( $this->principals[ $id ] );

				return null;
			}
		}

		return Principal::fromRow( $this->principals[ $id ] );
	}

	/**
	 * @param int                  $id
	 * @param array<string, mixed> $fields
	 * @return bool
	 */
	public function updatePrincipal( $id, array $fields ) {
		$id = (int) $id;
		if ( ! isset( $this->principals[ $id ] ) ) {
			return false;
		}
		foreach ( [ 'status', 'label', 'provider_state', 'validated_at' ] as $allowed ) {
			if ( array_key_exists( $allowed, $fields ) ) {
				$this->principals[ $id ][ $allowed ] = $fields[ $allowed ];
			}
		}
		$this->principals[ $id ]['updated_at'] = gmdate( 'Y-m-d H:i:s' );

		return true;
	}

	/**
	 * @return Principal[]
	 */
	public function activePrincipalsForUser( $userId ) {
		$ids = [];
		foreach ( $this->admins as $principalId => $users ) {
			if ( isset( $users[ (int) $userId ] ) && Principal::STATUS_ACTIVE === $users[ (int) $userId ]['status'] ) {
				$ids[] = (int) $principalId;
			}
		}
		sort( $ids );

		$out = [];
		foreach ( $ids as $principalId ) {
			$row = $this->principals[ $principalId ] ?? null;
			if ( is_array( $row ) && Principal::STATUS_ACTIVE === $row['status'] ) {
				$out[] = Principal::fromRow( $row );
			}
		}

		return $out;
	}

	/**
	 * @return int
	 */
	public function activeAssociationCount( $principalId ) {
		$count = 0;
		foreach ( ( $this->admins[ (int) $principalId ] ?? [] ) as $row ) {
			if ( Principal::STATUS_ACTIVE === $row['status'] ) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function activeAssociations( $principalId ) {
		$out = [];
		foreach ( ( $this->admins[ (int) $principalId ] ?? [] ) as $userId => $row ) {
			if ( Principal::STATUS_ACTIVE === $row['status'] ) {
				$out[] = [
					'user_id'    => (int) $userId,
					'granted_by' => (int) $row['granted_by'],
					'granted_at' => (string) $row['granted_at'],
				];
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a['user_id'] <=> $b['user_id'];
			}
		);

		return $out;
	}

	/**
	 * @return bool
	 */
	public function isAuthorized( $userId, $principalId ) {
		$row = $this->admins[ (int) $principalId ][ (int) $userId ] ?? null;

		return is_array( $row ) && Principal::STATUS_ACTIVE === $row['status'];
	}

	/**
	 * @return bool
	 */
	public function grantAdmin( $principalId, $userId, $actorId, $reason ) {
		$principalId = (int) $principalId;
		$userId      = (int) $userId;
		if ( ! isset( $this->principals[ $principalId ] ) || $userId < 1 ) {
			return false;
		}
		$existing = $this->admins[ $principalId ][ $userId ] ?? null;
		$this->admins[ $principalId ][ $userId ] = [
			'status'     => Principal::STATUS_ACTIVE,
			'granted_by' => (int) $actorId,
			'granted_at' => is_array( $existing ) ? $existing['granted_at'] : gmdate( 'Y-m-d H:i:s' ),
			'revoked_by' => 0,
			'revoked_at' => null,
			'reason'     => (string) $reason,
		];

		return true;
	}

	/**
	 * @return bool
	 */
	public function revokeAdmin( $principalId, $userId, $actorId, $reason ) {
		$principalId = (int) $principalId;
		$userId      = (int) $userId;
		$row         = $this->admins[ $principalId ][ $userId ] ?? null;
		if ( ! is_array( $row ) || Principal::STATUS_ACTIVE !== $row['status'] ) {
			return false;
		}
		$this->admins[ $principalId ][ $userId ]['status']     = 'revoked';
		$this->admins[ $principalId ][ $userId ]['revoked_by'] = (int) $actorId;
		$this->admins[ $principalId ][ $userId ]['revoked_at'] = gmdate( 'Y-m-d H:i:s' );
		$this->admins[ $principalId ][ $userId ]['reason']     = (string) $reason;

		return true;
	}

	/**
	 * @return bool
	 */
	public function addLegacyAlias( $principalId, $aliasType, $aliasRef, $actorId ) {
		$key = $aliasType . '|' . $aliasRef;
		if ( isset( $this->aliases[ $key ] ) ) {
			return true;
		}
		$this->aliases[ $key ] = [
			'principal_id' => (int) $principalId,
			'alias_type'   => (string) $aliasType,
			'alias_ref'    => (string) $aliasRef,
			'created_by'   => (int) $actorId,
		];

		return true;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function legacyAliases( $principalId ) {
		$out = [];
		foreach ( $this->aliases as $row ) {
			if ( (int) $row['principal_id'] === (int) $principalId ) {
				$out[] = [ 'alias_type' => $row['alias_type'], 'alias_ref' => $row['alias_ref'] ];
			}
		}

		return $out;
	}

	/**
	 * @return Principal[]
	 */
	public function candidatePrincipalsForVendor( $vendorId, $siteId ) {
		$out = [];
		foreach ( $this->principals as $row ) {
			if ( Principal::STATUS_ACTIVE !== $row['status'] || (int) $row['site_id'] !== (int) $siteId ) {
				continue;
			}
			$matches = Principal::TYPE_PROVIDER_VENDOR === $row['principal_type']
				&& (int) $row['provider_vendor_id'] === (int) $vendorId;
			if ( ! $matches && Principal::TYPE_SINGLE_VENDOR === $row['principal_type'] ) {
				$aliasKey = 'legacy_vendor|' . (string) $vendorId;
				$matches  = isset( $this->aliases[ $aliasKey ] )
					&& (int) $this->aliases[ $aliasKey ]['principal_id'] === (int) $row['id'];
			}
			if ( $matches ) {
				$out[] = Principal::fromRow( $row );
			}
		}

		return $out;
	}

	/**
	 * @return bool
	 */
	public function recordLegacyMapping( $recordType, $recordRef, $principalId, $status, $detail ) {
		$this->mappings[ $recordType . '|' . $recordRef ] = [
			'id'           => count( $this->mappings ) + 1,
			'legacy_type'  => (string) $recordType,
			'legacy_ref'   => (string) $recordRef,
			'principal_id' => null === $principalId ? null : (int) $principalId,
			'status'       => (string) $status,
			'detail'       => (string) $detail,
			'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			'updated_at'   => gmdate( 'Y-m-d H:i:s' ),
		];

		return true;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function legacyMapping( $recordType, $recordRef ) {
		return $this->mappings[ $recordType . '|' . $recordRef ] ?? null;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function listLegacyMappings( $status = '' ) {
		$out = [];
		foreach ( $this->mappings as $row ) {
			if ( '' === (string) $status || $row['status'] === (string) $status ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * @return void
	 */
	public function audit( $principalId, $actorId, $action, array $detail = [] ) {
		$this->auditLog[] = [
			'principal_id' => null === $principalId ? null : (int) $principalId,
			'actor_id'     => (int) $actorId,
			'action'       => (string) $action,
			'detail'       => $detail,
		];
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function auditLog() {
		return $this->auditLog;
	}

	/**
	 * @param callable $predicate
	 * @return Principal[]
	 */
	private function filter( $predicate ) {
		$out = [];
		foreach ( $this->principals as $row ) {
			if ( call_user_func( $predicate, $row ) ) {
				$out[] = Principal::fromRow( $row );
			}
		}

		return $out;
	}
}
