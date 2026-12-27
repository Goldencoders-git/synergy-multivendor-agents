<?php
/**
 * Principal-scoped analytics and export (ER-13).
 *
 * Rollup/live aggregates are always filtered by Principal; no unscoped
 * aggregate path exists. Export enforces the same scope and is audited.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AnalyticsService {

	/** @var NotificationStoreInterface */
	private $store;

	/** @var NotificationAuthorizer */
	private $authorizer;

	/** @var AuditTrail */
	private $audit;

	/**
	 * @param NotificationStoreInterface $store
	 * @param NotificationAuthorizer     $authorizer
	 * @param AuditTrail                 $audit
	 */
	public function __construct( NotificationStoreInterface $store, NotificationAuthorizer $authorizer, AuditTrail $audit ) {
		$this->store      = $store;
		$this->authorizer = $authorizer;
		$this->audit      = $audit;
	}

	/**
	 * @param int                  $userId
	 * @param int                  $principalId
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>|null Null = denied.
	 */
	public function dashboard( $userId, $principalId, array $filters = [] ) {
		$principalId = (int) $principalId;
		if ( ! $this->authorizer->adminAuthorized( $userId, $principalId ) ) {
			return null;
		}
		$filters['principal_id'] = $principalId;

		return $this->store->analytics( $filters );
	}

	/**
	 * CSV export of Principal-scoped notification rows. No secrets; categories
	 * and classifications only.
	 *
	 * @param int                  $userId
	 * @param int                  $principalId
	 * @param array<string, mixed> $filters
	 * @return string|null Null = denied.
	 */
	public function exportCsv( $userId, $principalId, array $filters = [] ) {
		$principalId = (int) $principalId;
		if ( ! $this->authorizer->adminAuthorized( $userId, $principalId ) ) {
			return null;
		}
		$filters['principal_id'] = $principalId;
		$filters['per_page']     = 200;
		$filters['page']         = 1;

		$lines   = [];
		$lines[] = 'id,created_at,category,importance,impact,status,event_name,title';
		for ( $page = 1; $page <= 100; $page++ ) {
			$filters['page'] = $page;
			$rows            = $this->store->notifications( $filters );
			if ( empty( $rows ) ) {
				break;
			}
			foreach ( $rows as $row ) {
				$lines[] = implode(
					',',
					array_map(
						[ $this, 'csvCell' ],
						[
							(int) $row['id'],
							(string) $row['created_at'],
							(string) $row['category_key'],
							(string) $row['importance_key'],
							(string) $row['impact_key'],
							(string) $row['status'],
							(string) $row['event_name'],
							(string) ( $row['title_en'] ?? '' ),
						]
					)
				);
			}
			if ( count( $rows ) < 200 ) {
				break;
			}
		}

		$this->audit->append(
			$this->store,
			'analytics.exported',
			[ 'format' => 'csv', 'rows' => max( 0, count( $lines ) - 1 ), 'filters' => $this->safeFilters( $filters ) ],
			$principalId,
			null,
			(int) $userId
		);

		return implode( "\n", $lines );
	}

	/**
	 * @param string $value
	 * @return string
	 */
	private function csvCell( $value ) {
		$value = str_replace( [ "\r", "\n" ], ' ', (string) $value );
		if ( false !== strpos( $value, ',' ) || false !== strpos( $value, '"' ) ) {
			return '"' . str_replace( '"', '""', $value ) . '"';
		}

		return $value;
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>
	 */
	private function safeFilters( array $filters ) {
		$out = [];
		foreach ( [ 'category_key', 'importance_key', 'impact_key', 'date_from', 'date_to' ] as $key ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$out[ $key ] = (string) $filters[ $key ];
			}
		}

		return $out;
	}
}
