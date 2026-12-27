<?php
/**
 * Representative defaults — storage, validation and precedence
 * (PO-ADMIN-02).
 *
 * WHAT A DEFAULT IS: a value used when a NEW representative is created. A
 * default never rewrites an existing representative's settings. The three
 * layers are explicit and stored explicitly:
 *
 *   1. System default      option `sma_representative_defaults` → `system`
 *   2. Principal default   option `sma_representative_defaults` → `principals[<id>]`
 *   3. Representative      option `sma_representative_defaults` → `representatives[<id>]`
 *
 * PRECEDENCE (highest first): representative → principal → system. An empty
 * value means "not set", so the next layer answers. This class has ONE
 * writer, `save()`, which only stores the layer the caller names. No code
 * path here touches an existing user's commission settings.
 *
 * The legacy option `synergy_representative_setting` is READ as the seed of
 * the system layer when the new option is absent, so an installation that
 * already configured defaults keeps showing the same values. The new option
 * is authoritative once written; the legacy option is never modified here.
 *
 * @package SMA\AdminApp
 */

namespace SMA\AdminApp;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class RepresentativeDefaults.
 */
final class RepresentativeDefaults {

	/**
	 * Storage option. One option keeps a layer update atomic.
	 */
	const OPTION = 'sma_representative_defaults';

	/**
	 * Layer keys. `system` has no target; the other two are keyed by id.
	 */
	const SCOPE_SYSTEM        = 'system';
	const SCOPE_PRINCIPAL     = 'principals';
	const SCOPE_REPRESENTATIVE = 'representatives';

	/**
	 * The editable fields. Nothing else is stored.
	 *
	 * @var string[]
	 */
	const FIELDS = [ 'label', 'commission_type', 'commission' ];

	/**
	 * Commission type vocabulary accepted by the stores that already exist.
	 *
	 * @var string[]
	 */
	const COMMISSION_TYPES = [ 'fixed', 'percent', 'percentage', 'flat' ];

	/**
	 * Highest-precedence layer first. Documented for the UI and the report.
	 *
	 * @return string[]
	 */
	public static function precedence(): array {
		return [ self::SCOPE_REPRESENTATIVE, self::SCOPE_PRINCIPAL, self::SCOPE_SYSTEM ];
	}

	/**
	 * The stored layers.
	 *
	 * @return array{system:array,principals:array,representatives:array}
	 */
	public static function store(): array {
		$raw = function_exists( 'get_option' ) ? get_option( self::OPTION, [] ) : [];
		$raw = is_array( $raw ) ? $raw : [];

		return [
			'system'          => self::clean_layer( isset( $raw['system'] ) ? $raw['system'] : [] ),
			'principals'      => self::clean_index( isset( $raw['principals'] ) ? $raw['principals'] : [] ),
			'representatives' => self::clean_index( isset( $raw['representatives'] ) ? $raw['representatives'] : [] ),
		];
	}

	/**
	 * The seeded system layer: the stored value, else the legacy option.
	 *
	 * @return array
	 */
	public static function system_layer(): array {
		$store = self::store();
		if ( self::has_any_value( $store['system'] ) ) {
			return $store['system'];
		}

		$legacy = function_exists( 'get_option' ) ? get_option( 'synergy_representative_setting', [] ) : [];
		$legacy = is_array( $legacy ) ? $legacy : [];

		return [
			'label'           => isset( $legacy['representative_label'] ) ? (string) $legacy['representative_label'] : '',
			'commission_type' => isset( $legacy['representative_commission_type'] ) ? (string) $legacy['representative_commission_type'] : '',
			'commission'      => isset( $legacy['representative_commission'] ) ? (string) $legacy['representative_commission'] : '',
		];
	}

	/**
	 * The complete precedence view for one target.
	 *
	 * Each field reports the winning value and the layer it came from, so the
	 * administration screen can show WHY a value is in effect.
	 *
	 * @param int $principal_id Principal (vendor) id, 0 when not applicable.
	 * @param int $user_id      Representative user id, 0 when not applicable.
	 * @return array<string, array{value:string, source:string}>
	 */
	public static function effective( int $principal_id = 0, int $user_id = 0 ): array {
		$store = self::store();
		$system = self::system_layer();

		$principal = $principal_id > 0 && isset( $store['principals'][ (string) $principal_id ] )
			? $store['principals'][ (string) $principal_id ]
			: [];
		$representative = $user_id > 0 && isset( $store['representatives'][ (string) $user_id ] )
			? $store['representatives'][ (string) $user_id ]
			: [];

		$out = [];
		foreach ( self::FIELDS as $field ) {
			$out[ $field ] = [ 'value' => '', 'source' => '' ];
			foreach ( [ self::SCOPE_REPRESENTATIVE => $representative, self::SCOPE_PRINCIPAL => $principal, self::SCOPE_SYSTEM => $system ] as $source => $layer ) {
				if ( isset( $layer[ $field ] ) && '' !== (string) $layer[ $field ] ) {
					$out[ $field ] = [ 'value' => (string) $layer[ $field ], 'source' => $source ];
					break;
				}
			}
		}

		return $out;
	}

	/**
	 * The values a NEW representative would receive.
	 *
	 * @param int $principal_id Principal (vendor) id.
	 * @return array<string, string>
	 */
	public static function for_new_representative( int $principal_id = 0 ): array {
		$effective = self::effective( $principal_id, 0 );
		$values    = [];
		foreach ( $effective as $field => $entry ) {
			$values[ $field ] = $entry['value'];
		}

		return $values;
	}

	/**
	 * Writes ONE layer. Never touches another layer, never touches a user.
	 *
	 * @param string $scope     system|principals|representatives.
	 * @param int    $target_id Principal or user id (0 for the system layer).
	 * @param array  $values    Field => value. An empty value clears the field.
	 * @return array|WP_Error The new store, or a validation error.
	 */
	public static function save( string $scope, int $target_id, array $values ) {
		if ( ! in_array( $scope, [ self::SCOPE_SYSTEM, self::SCOPE_PRINCIPAL, self::SCOPE_REPRESENTATIVE ], true ) ) {
			return new WP_Error( 'sma_defaults_scope', __( 'Unknown defaults scope.', 'synergy-ma-trans' ), [ 'status' => 400 ] );
		}

		if ( self::SCOPE_SYSTEM !== $scope && $target_id <= 0 ) {
			return new WP_Error( 'sma_defaults_target', __( 'A target id is required for this scope.', 'synergy-ma-trans' ), [ 'status' => 400 ] );
		}

		$layer = [];
		foreach ( self::FIELDS as $field ) {
			if ( ! array_key_exists( $field, $values ) ) {
				continue;
			}

			$value = is_scalar( $values[ $field ] ) ? trim( (string) $values[ $field ] ) : '';

			if ( 'commission_type' === $field && '' !== $value && ! in_array( $value, self::COMMISSION_TYPES, true ) ) {
				return new WP_Error( 'sma_defaults_commission_type', __( 'Unknown commission type.', 'synergy-ma-trans' ), [ 'status' => 400 ] );
			}

			if ( 'commission' === $field && '' !== $value ) {
				if ( ! is_numeric( $value ) || (float) $value < 0 ) {
					return new WP_Error( 'sma_defaults_commission', __( 'The commission must be zero or a positive number.', 'synergy-ma-trans' ), [ 'status' => 400 ] );
				}
				$value = (string) (float) $value;
			}

			if ( 'label' === $field ) {
				$value = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $value ) : $value;
			}

			$layer[ $field ] = $value;
		}

		$store = self::store();
		if ( self::SCOPE_SYSTEM === $scope ) {
			// The system layer is complete after a write: a field the caller
			// omitted is cleared, so "not set" is a real state.
			$store['system'] = $layer;
		} else {
			$key = (string) $target_id;
			if ( self::has_any_value( $layer ) ) {
				$store[ $scope ][ $key ] = $layer;
			} else {
				unset( $store[ $scope ][ $key ] ); // reset to inherit
			}
		}

		update_option( self::OPTION, $store, false );

		return $store;
	}

	/**
	 * Normalises one layer.
	 *
	 * @param mixed $layer Raw.
	 * @return array
	 */
	private static function clean_layer( $layer ): array {
		$layer = is_array( $layer ) ? $layer : [];
		$out   = [];
		foreach ( self::FIELDS as $field ) {
			$out[ $field ] = isset( $layer[ $field ] ) && is_scalar( $layer[ $field ] )
				? (string) $layer[ $field ]
				: '';
		}

		return $out;
	}

	/**
	 * Normalises an id-keyed map of layers.
	 *
	 * @param mixed $index Raw.
	 * @return array
	 */
	private static function clean_index( $index ): array {
		$index = is_array( $index ) ? $index : [];
		$out   = [];
		foreach ( $index as $id => $layer ) {
			$id = (int) $id;
			if ( $id <= 0 ) {
				continue;
			}
			$out[ (string) $id ] = self::clean_layer( $layer );
		}

		return $out;
	}

	/**
	 * Whether a layer holds at least one value.
	 *
	 * @param array $layer Layer.
	 * @return bool
	 */
	private static function has_any_value( array $layer ): bool {
		foreach ( self::FIELDS as $field ) {
			if ( isset( $layer[ $field ] ) && '' !== (string) $layer[ $field ] ) {
				return true;
			}
		}

		return false;
	}
}
