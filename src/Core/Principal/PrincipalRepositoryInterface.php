<?php
/**
 * Principal persistence contract (P8.2; P-01…P-08).
 *
 * Core owns Principal identity and lifecycle. The production implementation
 * is WpPrincipalRepository (dedicated MySQL tables); tests inject an
 * in-memory implementation so domain rules are exercised without a
 * database.
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface PrincipalRepositoryInterface {

	/**
	 * Active single-vendor Principals for one site. The caller MUST count
	 * this result and fail closed unless it is exactly one (P-02).
	 *
	 * @param int $siteId
	 * @return Principal[]
	 */
	public function activeSingleVendors( $siteId );

	/**
	 * @param string $key
	 * @return Principal|null
	 */
	public function findByKey( $key );

	/**
	 * @param int $id
	 * @return Principal|null
	 */
	public function findById( $id );

	/**
	 * @param string $provider
	 * @param int    $vendorId
	 * @return Principal|null
	 */
	public function findProviderVendor( $provider, $vendorId );

	/**
	 * Insert one Principal. Returns the created Principal (or null when the
	 * insert failed). Callers must make creation idempotent.
	 *
	 * @param array<string, mixed> $data
	 * @return Principal|null
	 */
	public function insertPrincipal( array $data );

	/**
	 * @param int                  $id
	 * @param array<string, mixed> $fields
	 * @return bool
	 */
	public function updatePrincipal( $id, array $fields );

	/**
	 * Active Principals explicitly associated with one WordPress account.
	 *
	 * @param int $userId
	 * @return Principal[]
	 */
	public function activePrincipalsForUser( $userId );

	/**
	 * @param int $principalId
	 * @return int
	 */
	public function activeAssociationCount( $principalId );

	/**
	 * Active associations for one Principal (administrator directory).
	 *
	 * @param int $principalId
	 * @return array<int, array<string, mixed>>
	 */
	public function activeAssociations( $principalId );

	/**
	 * @param int $userId
	 * @param int $principalId
	 * @return bool
	 */
	public function isAuthorized( $userId, $principalId );

	/**
	 * @param int    $principalId
	 * @param int    $userId
	 * @param int    $actorId
	 * @param string $reason
	 * @return bool
	 */
	public function grantAdmin( $principalId, $userId, $actorId, $reason );

	/**
	 * @param int    $principalId
	 * @param int    $userId
	 * @param int    $actorId
	 * @param string $reason
	 * @return bool
	 */
	public function revokeAdmin( $principalId, $userId, $actorId, $reason );

	/**
	 * Explicit legacy vendor alias for a Principal. Used only when a
	 * mapping is unambiguous; aliases are never guessed.
	 *
	 * @param int    $principalId
	 * @param string $aliasType
	 * @param string $aliasRef
	 * @param int    $actorId
	 * @return bool
	 */
	public function addLegacyAlias( $principalId, $aliasType, $aliasRef, $actorId );

	/**
	 * @param int $principalId
	 * @return array<int, array<string, mixed>>
	 */
	public function legacyAliases( $principalId );

	/**
	 * Principals that could own a legacy vendor reference. Returns every
	 * candidate; the mapper fails closed unless exactly one exists.
	 *
	 * @param int $vendorId
	 * @param int $siteId
	 * @return Principal[]
	 */
	public function candidatePrincipalsForVendor( $vendorId, $siteId );

	/**
	 * Idempotent mapping record (one row per legacy record).
	 *
	 * @param string   $recordType
	 * @param string   $recordRef
	 * @param int|null $principalId
	 * @param string   $status
	 * @param string   $detail
	 * @return bool
	 */
	public function recordLegacyMapping( $recordType, $recordRef, $principalId, $status, $detail );

	/**
	 * @param string $recordType
	 * @param string $recordRef
	 * @return array<string, mixed>|null
	 */
	public function legacyMapping( $recordType, $recordRef );

	/**
	 * @param string $status Optional status filter.
	 * @return array<int, array<string, mixed>>
	 */
	public function listLegacyMappings( $status = '' );

	/**
	 * Append an attributable audit event.
	 *
	 * @param int|null             $principalId
	 * @param int                  $actorId
	 * @param string               $action
	 * @param array<string, mixed> $detail
	 * @return void
	 */
	public function audit( $principalId, $actorId, $action, array $detail = [] );
}
