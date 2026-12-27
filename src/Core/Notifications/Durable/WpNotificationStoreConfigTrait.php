<?php
/**
 * Durable notification store: configuration and seed data.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WpNotificationStoreConfigTrait {

	public function importanceLevels() {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'importance_levels' ) . '` ORDER BY `rank` ASC, id ASC' );

		return $this->decodeRows( 'importance_levels', $rows );
	}

	public function saveImportance( array $row ) {
		$key = isset( $row['level_key'] ) ? (string) $row['level_key'] : '';
		if ( '' === $key ) {
			return false;
		}
		if ( isset( $row['visual'] ) && ! isset( $row['visual_json'] ) ) {
			$row['visual_json'] = $row['visual'];
		}
		if ( isset( $row['channel_policy'] ) && ! isset( $row['channel_policy_json'] ) ) {
			$row['channel_policy_json'] = $row['channel_policy'];
		}
		unset( $row['visual'], $row['channel_policy'] );
		$row['level_key'] = $key;
		$existing = $this->queryVar( 'SELECT id FROM `' . $this->table( 'importance_levels' ) . '` WHERE level_key = %s LIMIT 1', [ $key ] );
		if ( $existing ) {
			$row['updated_at'] = $this->now();
			return $this->updateRow( 'importance_levels', (int) $existing, $row );
		}
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $this->now();

		return 0 < $this->insertRow( 'importance_levels', $row );
	}

	public function impactLevels() {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'impact_levels' ) . '` ORDER BY `rank` ASC, id ASC' );

		return $this->decodeRows( 'impact_levels', $rows );
	}

	public function saveImpact( array $row ) {
		$key = isset( $row['level_key'] ) ? (string) $row['level_key'] : '';
		if ( '' === $key ) {
			return false;
		}
		$row['level_key'] = $key;
		$existing = $this->queryVar( 'SELECT id FROM `' . $this->table( 'impact_levels' ) . '` WHERE level_key = %s LIMIT 1', [ $key ] );
		if ( $existing ) {
			$row['updated_at'] = $this->now();
			return $this->updateRow( 'impact_levels', (int) $existing, $row );
		}
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $this->now();

		return 0 < $this->insertRow( 'impact_levels', $row );
	}

	public function categories() {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'categories' ) . '` ORDER BY sort_order ASC, id ASC' );

		return $this->decodeRows( 'categories', $rows );
	}

	public function category( $key ) {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'categories' ) . '` WHERE category_key = %s LIMIT 1', [ (string) $key ] );

		return empty( $rows ) ? null : $this->decodeRow( 'categories', $rows[0] );
	}

	public function saveCategory( array $row ) {
		$key = isset( $row['category_key'] ) ? (string) $row['category_key'] : '';
		if ( '' === $key ) {
			return false;
		}
		if ( isset( $row['fields'] ) ) {
			$fields = is_array( $row['fields'] ) ? $row['fields'] : [];
			unset( $row['fields'] );
			foreach ( $fields as $field ) {
				$this->saveCategoryField( $key, (string) $field, true, (int) ( $row['changed_by'] ?? 0 ) );
			}
		}
		$row['category_key'] = $key;
		$existing = $this->queryVar( 'SELECT id FROM `' . $this->table( 'categories' ) . '` WHERE category_key = %s LIMIT 1', [ $key ] );
		if ( $existing ) {
			$row['updated_at'] = $this->now();
			return $this->updateRow( 'categories', (int) $existing, $row );
		}
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $this->now();
		$row['sort_order'] = isset( $row['sort_order'] ) ? (int) $row['sort_order'] : ( (int) $this->queryVar( 'SELECT MAX(sort_order) FROM `' . $this->table( 'categories' ) . '`' ) + 1 );
		$inserted = 0 < $this->insertRow( 'categories', $row );
		if ( $inserted ) {
			foreach ( NotificationDefaults::universalFields() as $field ) {
				$this->saveCategoryField( $key, (string) $field, true, (int) ( $row['changed_by'] ?? 0 ) );
			}
		}

		return $inserted;
	}

	public function categoryFields( $categoryKey ) {
		$rows = $this->queryRows(
			'SELECT field_key FROM `' . $this->table( 'category_fields' ) . '` WHERE category_key = %s AND approved = 1 ORDER BY id ASC',
			[ (string) $categoryKey ]
		);
		$out = [];
		foreach ( $rows as $row ) {
			$out[] = (string) $row['field_key'];
		}

		return $out;
	}

	public function saveCategoryField( $categoryKey, $fieldKey, $approved, $actorId ) {
		$categoryKey = (string) $categoryKey;
		$fieldKey    = (string) $fieldKey;
		if ( '' === $categoryKey || '' === $fieldKey ) {
			return false;
		}
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'category_fields' ) . '` WHERE category_key = %s AND field_key = %s LIMIT 1',
			[ $categoryKey, $fieldKey ]
		);
		$values = [
			'category_key' => $categoryKey,
			'field_key'    => $fieldKey,
			'approved'     => $approved ? 1 : 0,
			'approved_by'  => (int) $actorId,
			'approved_at'  => $this->now(),
		];
		if ( $existing ) {
			return $this->updateRow( 'category_fields', (int) $existing, $values );
		}

		return 0 < $this->insertRow( 'category_fields', $values );
	}

	public function categoryAccess( $principalId, $userId ) {
		$rows = $this->queryRows(
			'SELECT category_key, allowed FROM `' . $this->table( 'category_access' ) . '` WHERE principal_id = %d AND admin_user_id = %d',
			[ (int) $principalId, (int) $userId ]
		);
		$out = [];
		foreach ( $rows as $row ) {
			$out[ (string) $row['category_key'] ] = (bool) (int) $row['allowed'];
		}

		return $out;
	}

	public function setCategoryAccess( $principalId, $userId, $categoryKey, $allowed, $actorId ) {
		$principalId = (int) $principalId;
		$userId      = (int) $userId;
		$categoryKey = (string) $categoryKey;
		if ( $principalId < 1 || $userId < 1 || '' === $categoryKey ) {
			return false;
		}
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'category_access' ) . '` WHERE principal_id = %d AND admin_user_id = %d AND category_key = %s LIMIT 1',
			[ $principalId, $userId, $categoryKey ]
		);
		$values = [
			'principal_id'  => $principalId,
			'admin_user_id' => $userId,
			'category_key'  => $categoryKey,
			'allowed'       => $allowed ? 1 : 0,
			'changed_by'    => (int) $actorId,
			'changed_at'    => $this->now(),
		];
		if ( $existing ) {
			return $this->updateRow( 'category_access', (int) $existing, $values );
		}

		return 0 < $this->insertRow( 'category_access', $values );
	}

	public function templates() {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'templates' ) . '` ORDER BY importance_key ASC, locale ASC' );

		return $this->decodeRows( 'templates', $rows );
	}

	public function template( $importanceKey, $locale ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'templates' ) . '` WHERE importance_key = %s AND locale = %s LIMIT 1',
			[ (string) $importanceKey, (string) $locale ]
		);

		return empty( $rows ) ? null : $this->decodeRow( 'templates', $rows[0] );
	}

	public function saveTemplate( array $row ) {
		$importance = isset( $row['importance_key'] ) ? (string) $row['importance_key'] : '';
		$locale     = isset( $row['locale'] ) ? (string) $row['locale'] : '';
		if ( '' === $importance || '' === $locale ) {
			return false;
		}
		$row['active'] = isset( $row['active'] ) ? (int) $row['active'] : 1;
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'templates' ) . '` WHERE importance_key = %s AND locale = %s LIMIT 1',
			[ $importance, $locale ]
		);
		if ( $existing ) {
			$row['updated_at'] = $this->now();
			return $this->updateRow( 'templates', (int) $existing, $row );
		}
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $this->now();

		return 0 < $this->insertRow( 'templates', $row );
	}

	public function retentionPolicies() {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'retention_policies' ) . '` ORDER BY duration_days IS NULL ASC, duration_days ASC, id ASC' );

		return $this->decodeRows( 'retention_policies', $rows );
	}

	public function retentionPolicy( $key ) {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'retention_policies' ) . '` WHERE policy_key = %s LIMIT 1', [ (string) $key ] );

		return empty( $rows ) ? null : $this->decodeRow( 'retention_policies', $rows[0] );
	}

	public function saveRetentionPolicy( array $row ) {
		$key = isset( $row['policy_key'] ) ? (string) $row['policy_key'] : '';
		if ( '' === $key ) {
			return false;
		}
		$row['policy_key'] = $key;
		$existing = $this->queryVar( 'SELECT id FROM `' . $this->table( 'retention_policies' ) . '` WHERE policy_key = %s LIMIT 1', [ $key ] );
		if ( $existing ) {
			$row['updated_at'] = $this->now();
			return $this->updateRow( 'retention_policies', (int) $existing, $row );
		}
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $this->now();

		return 0 < $this->insertRow( 'retention_policies', $row );
	}

	public function retentionMatrix() {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'retention_matrix' ) . '` ORDER BY importance_key ASC, impact_key ASC' );

		return $this->decodeRows( 'retention_matrix', $rows );
	}

	public function saveRetentionCell( $importanceKey, $impactKey, $policyKey ) {
		if ( null === $this->retentionPolicy( $policyKey ) ) {
			return false;
		}
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'retention_matrix' ) . '` WHERE importance_key = %s AND impact_key = %s LIMIT 1',
			[ (string) $importanceKey, (string) $impactKey ]
		);
		$values = [
			'importance_key' => (string) $importanceKey,
			'impact_key'     => (string) $impactKey,
			'policy_key'     => (string) $policyKey,
			'updated_at'     => $this->now(),
		];
		if ( $existing ) {
			return $this->updateRow( 'retention_matrix', (int) $existing, $values );
		}

		return 0 < $this->insertRow( 'retention_matrix', $values );
	}

	public function preferences( $scope, $principalId = 0, $userId = 0 ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'preferences' ) . '` WHERE scope = %s AND (principal_id = 0 OR principal_id = %d) AND (user_id = 0 OR user_id = %d) ORDER BY id ASC',
			[ (string) $scope, (int) $principalId, (int) $userId ]
		);

		return $this->decodeRows( 'preferences', $rows );
	}

	public function savePreference( array $row ) {
		$scope = (string) ( $row['scope'] ?? '' );
		if ( ! in_array( $scope, [ 'admin', 'user' ], true ) ) {
			return false;
		}
		$row = array_merge(
			[
				'principal_id' => 0,
				'user_id'      => 0,
				'category_key' => '*',
				'channel'      => '*',
				'enabled'      => 1,
				'mandatory'    => 0,
				'group_key'    => '',
				'updated_by'   => 0,
			],
			$row
		);
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'preferences' ) . '` WHERE scope = %s AND principal_id = %d AND user_id = %d AND category_key = %s AND channel = %s LIMIT 1',
			[ $scope, (int) $row['principal_id'], (int) $row['user_id'], (string) $row['category_key'], (string) $row['channel'] ]
		);
		$row['updated_at'] = $this->now();
		if ( $existing ) {
			return $this->updateRow( 'preferences', (int) $existing, $row );
		}

		return 0 < $this->insertRow( 'preferences', $row );
	}

	public function getSetting( $key, $default = null ) {
		if ( ! function_exists( 'get_option' ) ) {
			return $default;
		}
		$value = get_option( 'sma_notification_setting_' . (string) $key, '__sma_missing__' );
		if ( '__sma_missing__' === $value ) {
			return $default;
		}

		return $value;
	}

	public function setSetting( $key, $value ) {
		if ( ! function_exists( 'update_option' ) ) {
			return false;
		}

		return (bool) update_option( 'sma_notification_setting_' . (string) $key, $value, false );
	}

	/**
	 * Idempotent seed of approved defaults (P9-PO-26…29).
	 *
	 * @return void
	 */
	public function seedDefaults() {
		foreach ( NotificationDefaults::importanceLevels() as $row ) {
			$this->saveImportance( $row );
		}
		foreach ( NotificationDefaults::impactLevels() as $row ) {
			$this->saveImpact( $row );
		}
		foreach ( NotificationDefaults::categories() as $row ) {
			$fields = $row['fields'];
			$row['fields'] = $fields;
			$this->saveCategory( $row );
		}
		foreach ( NotificationDefaults::templates() as $row ) {
			$this->saveTemplate( $row );
		}
		foreach ( NotificationDefaults::retentionPolicies() as $row ) {
			$this->saveRetentionPolicy( $row );
		}
		foreach ( NotificationDefaults::retentionMatrix() as $row ) {
			$this->saveRetentionCell( $row['importance_key'], $row['impact_key'], $row['policy_key'] );
		}
		foreach ( NotificationDefaults::preferences() as $row ) {
			$this->savePreference( $row );
		}
		if ( null === $this->getSetting( 'channels' ) ) {
			$this->setSetting( 'channels', NotificationDefaults::channelSettings() );
		}
	}
}
