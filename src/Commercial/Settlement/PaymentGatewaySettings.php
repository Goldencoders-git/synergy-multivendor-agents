<?php
/**
 * Payment gateway configuration boundary (Final Release Readiness workstream).
 *
 * The plugin ships exactly ONE payment adapter: the isolated, network-free
 * TestPaymentAdapter. No real provider is selected or connected by the
 * plugin or by this settings layer. This class owns the provider-neutral
 * configuration view, validation and adapter resolution:
 *
 *  - The selected adapter id is stored in `sma_commercial_payment_adapter`
 *    (default `test_adapter`).
 *  - The callback HMAC secret is stored write-only in the existing
 *    `sma_commercial_payment_callback_secret` option (empty = every callback
 *    is refused, fail-closed). The secret value is NEVER returned by any
 *    read view, API response or audit entry.
 *  - Only adapters registered in `availableAdapters()` are accepted. An
 *    unknown/corrupt stored value resolves to NO adapter (fail-closed), never
 *    silently to the test adapter.
 *  - A real provider adapter must be added by approved code through the
 *    `sma_commercial_payment_adapter` filter and then connected/tested
 *    personally by the Product Owner. A Mock/Test adapter pass is NOT proof
 *    of real gateway connectivity.
 *
 * @package SMA\Commercial\Settlement
 */

namespace SMA\Commercial\Settlement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PaymentGatewaySettings.
 */
final class PaymentGatewaySettings {

	const OPTION_ADAPTER = 'sma_commercial_payment_adapter';
	const OPTION_SECRET  = 'sma_commercial_payment_callback_secret';
	const ADAPTER_TEST   = 'test_adapter';

	/**
	 * Adapter ids that may be selected through the settings route.
	 *
	 * Built-in: test_adapter only. Additional adapters are registered by
	 * approved code through the `sma_commercial_payment_adapters` filter;
	 * the shipped plugin registers NO real provider.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function availableAdapters() {
		$adapters = [
			self::ADAPTER_TEST => [
				'id'         => self::ADAPTER_TEST,
				'label'      => 'Test adapter (isolated, network-free, NOT a real gateway)',
				'mode'       => 'test',
				'production' => false,
				'description' => 'Deterministic local test adapter. It performs no network I/O and cannot prove real gateway connectivity.',
			],
		];

		$filtered = apply_filters( 'sma_commercial_payment_adapters', $adapters );
		if ( ! is_array( $filtered ) ) {
			return $adapters;
		}

		$clean = [];
		foreach ( $filtered as $id => $meta ) {
			$id = is_string( $id ) ? sanitize_key( $id ) : '';
			if ( '' === $id || ! is_array( $meta ) ) {
				continue;
			}
			$clean[ $id ] = array_merge(
				[
					'id'          => $id,
					'label'       => $id,
					'mode'        => 'test',
					'production'  => false,
					'description' => '',
				],
				$meta,
				[ 'id' => $id ]
			);
		}

		return $clean;
	}

	/**
	 * The stored adapter id (raw string, default test_adapter).
	 *
	 * @return string
	 */
	public static function configuredAdapterId() {
		$stored = get_option( self::OPTION_ADAPTER, self::ADAPTER_TEST );
		$stored = is_string( $stored ) ? sanitize_key( $stored ) : '';
		return '' !== $stored ? $stored : self::ADAPTER_TEST;
	}

	/**
	 * The stored callback secret ('' = fail-closed callbacks).
	 *
	 * @return string
	 */
	public static function callbackSecret() {
		$secret = get_option( self::OPTION_SECRET, '' );
		return is_string( $secret ) ? $secret : '';
	}

	/**
	 * The callback endpoint URL shown to the operator (never a secret).
	 *
	 * @return string
	 */
	public static function callbackUrl() {
		if ( function_exists( 'rest_url' ) ) {
			return (string) rest_url( 'sma-commercial/v1/settlement/payment/callback' );
		}
		return '/wp-json/sma-commercial/v1/settlement/payment/callback';
	}

	/**
	 * Public configuration view. Never contains the secret value.
	 *
	 * @return array<string, mixed>
	 */
	public static function view() {
		$adapters = self::availableAdapters();
		$current  = self::configuredAdapterId();

		$list = [];
		foreach ( $adapters as $adapter ) {
			$list[] = [
				'id'          => (string) $adapter['id'],
				'label'       => (string) $adapter['label'],
				'mode'        => (string) $adapter['mode'],
				'production'  => ! empty( $adapter['production'] ),
				'description' => (string) $adapter['description'],
			];
		}

		$known = isset( $adapters[ $current ] );

		return [
			'adapter'                    => $current,
			'adapter_available'          => $known,
			'adapter_label'              => $known ? (string) $adapters[ $current ]['label'] : '',
			'adapters'                   => $list,
			'callback_url'               => self::callbackUrl(),
			'callback_secret_configured' => '' !== self::callbackSecret(),
			'real_gateway_connected'     => false,
			'note'                       => 'No real payment provider is connected or verified. The Test adapter is non-production; real gateway connection and end-to-end testing are performed personally by the Product Owner.',
		];
	}

	/**
	 * Validate and persist the gateway settings.
	 *
	 * Rules:
	 *  - adapter must be one of the available adapter ids (unknown refused);
	 *  - callback_secret is write-only: omitted/empty keeps the stored value;
	 *  - a non-empty new secret must be 16..256 printable characters with no
	 *    control characters;
	 *  - clear_secret removes the stored secret (callbacks stay fail-closed);
	 *  - the response never includes the secret, only whether it is configured.
	 *
	 * @param array<string, mixed> $input adapter, callback_secret, clear_secret.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function save( array $input ) {
		$adapters = self::availableAdapters();
		$adapter  = isset( $input['adapter'] ) && is_string( $input['adapter'] )
			? sanitize_key( $input['adapter'] )
			: '';

		if ( '' === $adapter || ! isset( $adapters[ $adapter ] ) ) {
			return new \WP_Error(
				'sma_payment_gateway_invalid_adapter',
				'Unknown payment adapter. Select an available adapter.',
				[ 'status' => 400 ]
			);
		}

		$clear = ! empty( $input['clear_secret'] );
		$raw   = isset( $input['callback_secret'] ) && is_string( $input['callback_secret'] )
			? $input['callback_secret']
			: '';
		$new   = '' !== $raw ? $raw : '';

		if ( '' !== $new ) {
			if ( strlen( $new ) < 16 || strlen( $new ) > 256 ) {
				return new \WP_Error(
					'sma_payment_gateway_invalid_secret',
					'The callback secret must be between 16 and 256 characters.',
					[ 'status' => 400 ]
				);
			}
			if ( preg_match( '/[\x00-\x1F\x7F]/', $new ) ) {
				return new \WP_Error(
					'sma_payment_gateway_invalid_secret',
					'The callback secret contains invalid control characters.',
					[ 'status' => 400 ]
				);
			}
		}

		$previous = self::configuredAdapterId();
		$changed  = ( $previous !== $adapter );
		if ( $changed ) {
			update_option( self::OPTION_ADAPTER, $adapter, false );
		}

		$secret_changed = false;
		$secret_cleared = false;
		if ( $clear ) {
			$had = '' !== self::callbackSecret();
			update_option( self::OPTION_SECRET, '', false );
			$secret_changed = $had;
			$secret_cleared = true;
		} elseif ( '' !== $new ) {
			update_option( self::OPTION_SECRET, $new, false );
			$secret_changed = true;
		}

		if ( class_exists( '\SMA\Core\Audit\AdminAudit' ) ) {
			try {
				$actor = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
				\SMA\Core\Audit\AdminAudit::record(
					'payment.gateway.updated',
					'payment_gateway',
					$adapter,
					[
						'adapter'        => $adapter,
						'changed'        => $changed,
						'secret_changed' => $secret_changed,
						'secret_cleared' => $secret_cleared,
					],
					$actor,
					$actor
				);
			} catch ( \Throwable $error ) {
				unset( $error );
			}
		}

		return array_merge(
			[ 'saved' => true, 'changed' => $changed, 'secret_changed' => $secret_changed, 'secret_cleared' => $secret_cleared ],
			self::view()
		);
	}

	/**
	 * Resolve an adapter instance for the given id.
	 *
	 * Fail-closed: an unknown id returns null (no payment adapter), never the
	 * test adapter. Real adapters must be provided through the
	 * `sma_commercial_payment_adapter` filter: callable receives
	 * ($adapter, $adapterId, $callbackSecret) and returns a
	 * PaymentAdapterInterface or null.
	 *
	 * @param string $adapterId      Selected adapter id.
	 * @param string $callbackSecret Callback HMAC secret.
	 * @param mixed  $testScript     Test-only deterministic script (test adapter).
	 * @return PaymentAdapterInterface|null
	 */
	public static function adapterFor( $adapterId, $callbackSecret = '', $testScript = null ) {
		$adapterId = is_string( $adapterId ) ? sanitize_key( $adapterId ) : '';
		if ( '' === $adapterId ) {
			return null;
		}

		if ( self::ADAPTER_TEST === $adapterId ) {
			return new TestPaymentAdapter( (string) $callbackSecret, $testScript );
		}

		$registered = apply_filters( 'sma_commercial_payment_adapters', [] );
		if ( ! is_array( $registered ) || ! isset( $registered[ $adapterId ] ) ) {
			return null;
		}

		$adapter = apply_filters( 'sma_commercial_payment_adapter', null, $adapterId, (string) $callbackSecret );
		if ( $adapter instanceof PaymentAdapterInterface ) {
			return $adapter;
		}

		return null;
	}

	/**
	 * Resolve the configured adapter for the current request.
	 *
	 * @param mixed $testScript Test-only deterministic script.
	 * @return PaymentAdapterInterface|null
	 */
	public static function configuredAdapter( $testScript = null ) {
		return self::adapterFor( self::configuredAdapterId(), self::callbackSecret(), $testScript );
	}
}
