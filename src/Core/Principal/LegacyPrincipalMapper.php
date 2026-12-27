<?php
/**
 * Deterministic legacy → Principal mapping (P8.2; P-06 / OPEN-11).
 *
 * Existing agreement, attribution and commission records were written
 * before durable Principals existed. This mapper NEVER guesses:
 *
 *   - exactly one candidate Principal  → mapped;
 *   - no candidate Principal          → unmapped (recorded, reported);
 *   - more than one candidate         → ambiguous (recorded, reported).
 *
 * Each decision is persisted once per legacy record (idempotent upsert), so
 * a rerun is safe and a newly created Principal can resolve a previously
 * unmapped record on the next controlled pass. Ambiguity is never resolved
 * by ordering, recency or administrator identity.
 *
 * Historical records are never rewritten: the mapping table is additive
 * evidence, not a migration of the source rows.
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LegacyPrincipalMapper {

	const RECORD_AGREEMENT   = 'agreement';
	const RECORD_ATTRIBUTION = 'attribution';
	const RECORD_COMMISSION  = 'commission';

	const STATUS_MAPPED    = 'mapped';
	const STATUS_UNMAPPED  = 'unmapped';
	const STATUS_AMBIGUOUS = 'ambiguous';

	const REASON_NO_VENDOR            = 'no_vendor_reference';
	const REASON_NO_CANDIDATE         = 'no_candidate_principal';
	const REASON_MULTIPLE_CANDIDATES  = 'multiple_candidate_principals';
	const REASON_ENVIRONMENT          = 'legacy_storage_unavailable';

	/**
	 * Legacy record discovery table. Post type, vendor meta key and label
	 * mirror the authoritative CommercialGateway constants; duplicated here
	 * so the mapper stays usable without constructing the gateway (and so
	 * the dependency direction stays Core → nothing).
	 *
	 * @var array<string, array{post_type: string, vendor_meta: string}>
	 */
	private static $sources = [
		self::RECORD_AGREEMENT   => [
			'post_type'   => 'sma_agreement_type',
			'vendor_meta' => 'sma_agree_vendor',
		],
		self::RECORD_ATTRIBUTION => [
			'post_type'   => 'sma_attribution_type',
			'vendor_meta' => 'sma_attr_vendor',
		],
		self::RECORD_COMMISSION  => [
			'post_type'   => 'sma_commission_type',
			'vendor_meta' => 'sma_comm_payer_vendor',
		],
	];

	/** @var PrincipalRepositoryInterface */
	private $repository;

	/**
	 * @param PrincipalRepositoryInterface|null $repository
	 */
	public function __construct( PrincipalRepositoryInterface $repository = null ) {
		$this->repository = $repository instanceof PrincipalRepositoryInterface
			? $repository
			: new WpPrincipalRepository();
	}

	/**
	 * Record types this mapper understands.
	 *
	 * @return string[]
	 */
	public function recordTypes() {
		return array_keys( self::$sources );
	}

	/**
	 * Scan every known legacy record type for one site. Idempotent.
	 *
	 * @param int $siteId
	 * @return array{ok: bool, scanned: int, mapped: int, unmapped: int, ambiguous: int, skipped: int, processed: int}
	 */
	public function scan( $siteId = 0 ) {
		$siteId = (int) $siteId > 0 ? (int) $siteId : 1;
		$summary = [
			'ok'        => true,
			'scanned'   => 0,
			'mapped'    => 0,
			'unmapped'  => 0,
			'ambiguous' => 0,
			'skipped'   => 0,
			'processed' => 0,
		];

		foreach ( $this->recordTypes() as $recordType ) {
			$records = $this->legacyRecords( $recordType );
			if ( null === $records ) {
				// Enumeration unavailable: never mark the migration complete,
				// because unmapped records would silently stay invisible.
				$summary['ok'] = false;
				continue;
			}

			foreach ( $records as $record ) {
				$summary['scanned']++;
				$decision = $this->mapRecord(
					$recordType,
					(string) $record['ref'],
					(int) $record['vendor_id'],
					$siteId
				);
				if ( ! $decision['ok'] ) {
					$summary['ok'] = false;
					continue;
				}
				$summary['processed']++;
				if ( ! empty( $decision['skipped'] ) ) {
					$summary['skipped']++;
					continue;
				}
				$summary[ $decision['status'] ]++;
			}
		}

		return $summary;
	}

	/**
	 * Map ONE legacy record. The decision is deterministic given the
	 * Principal table state, and idempotent (a repeated call re-evaluates
	 * and upserts the same row).
	 *
	 * @param string $recordType
	 * @param string $recordRef
	 * @param int    $vendorId
	 * @param int    $siteId
	 * @return array{ok: bool, skipped: bool, status: string, principal_id: int, reason: string}
	 */
	public function mapRecord( $recordType, $recordRef, $vendorId, $siteId = 0 ) {
		$recordType = (string) $recordType;
		$recordRef  = (string) $recordRef;
		$siteId     = (int) $siteId > 0 ? (int) $siteId : 1;

		if ( ! isset( self::$sources[ $recordType ] ) || '' === $recordRef ) {
			return [
				'ok'           => false,
				'skipped'      => false,
				'status'       => self::STATUS_UNMAPPED,
				'principal_id' => 0,
				'reason'       => self::REASON_ENVIRONMENT,
			];
		}

		// An existing mapped decision is final; anything else may converge
		// once a matching Principal exists.
		$existing = $this->repository->legacyMapping( $recordType, $recordRef );
		if ( is_array( $existing ) && self::STATUS_MAPPED === (string) ( $existing['status'] ?? '' ) ) {
			return [
				'ok'           => true,
				'skipped'      => true,
				'status'       => self::STATUS_MAPPED,
				'principal_id' => (int) ( $existing['principal_id'] ?? 0 ),
				'reason'       => '',
			];
		}

		if ( (int) $vendorId < 1 ) {
			return $this->record( $recordType, $recordRef, self::STATUS_UNMAPPED, 0, self::REASON_NO_VENDOR );
		}

		$candidates = $this->repository->candidatePrincipalsForVendor( (int) $vendorId, $siteId );
		if ( count( $candidates ) > 1 ) {
			return $this->record(
				$recordType,
				$recordRef,
				self::STATUS_AMBIGUOUS,
				0,
				self::REASON_MULTIPLE_CANDIDATES . ':' . count( $candidates )
			);
		}
		if ( 1 !== count( $candidates ) ) {
			return $this->record( $recordType, $recordRef, self::STATUS_UNMAPPED, 0, self::REASON_NO_CANDIDATE );
		}

		$principal = $candidates[0];
		return $this->record(
			$recordType,
			$recordRef,
			self::STATUS_MAPPED,
			$principal->id(),
			'principal_key=' . $principal->key()
		);
	}

	/**
	 * Persisted mapping for one record.
	 *
	 * @param string $recordType
	 * @param string $recordRef
	 * @return array<string, mixed>|null
	 */
	public function mappingFor( $recordType, $recordRef ) {
		return $this->repository->legacyMapping( (string) $recordType, (string) $recordRef );
	}

	/**
	 * Reportable mapping rows (optionally filtered by status).
	 *
	 * @param string $status
	 * @return array<int, array<string, mixed>>
	 */
	public function report( $status = '' ) {
		return $this->repository->listLegacyMappings( (string) $status );
	}

	/**
	 * @param string $recordType
	 * @param string $recordRef
	 * @param string $status
	 * @param int    $principalId
	 * @param string $reason
	 * @return array{ok: bool, skipped: bool, status: string, principal_id: int, reason: string}
	 */
	private function record( $recordType, $recordRef, $status, $principalId, $reason ) {
		$stored = $this->repository->recordLegacyMapping(
			$recordType,
			$recordRef,
			$principalId > 0 ? $principalId : null,
			$status,
			$reason
		);

		return [
			'ok'           => (bool) $stored,
			'skipped'      => false,
			'status'       => (string) $status,
			'principal_id' => (int) $principalId,
			'reason'       => (string) $reason,
		];
	}

	/**
	 * Enumerate one legacy record type through the WordPress post API.
	 * Returns null when the API is unavailable (tests/partial installs),
	 * so the caller never marks a migration complete on missing evidence.
	 *
	 * @param string $recordType
	 * @return array<int, array{ref: string, vendor_id: int}>|null
	 */
	private function legacyRecords( $recordType ) {
		if ( ! function_exists( 'get_posts' ) || ! function_exists( 'get_post_meta' ) ) {
			return null;
		}

		$source = self::$sources[ $recordType ];
		$posts  = get_posts(
			[
				'post_type'        => $source['post_type'],
				'post_status'      => 'any',
				'numberposts'      => -1,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			]
		);

		if ( ! is_array( $posts ) ) {
			return null;
		}

		$out = [];
		foreach ( $posts as $post ) {
			$id = is_object( $post ) && isset( $post->ID ) ? (int) $post->ID : (int) $post;
			if ( $id < 1 ) {
				continue;
			}
			$out[] = [
				'ref'       => (string) $id,
				'vendor_id' => (int) get_post_meta( $id, $source['vendor_meta'], true ),
			];
		}

		return $out;
	}
}
