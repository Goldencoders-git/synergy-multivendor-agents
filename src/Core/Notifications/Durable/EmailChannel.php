<?php
/**
 * Email channel (provider-neutral; ER-07a).
 *
 * One provider failure is converted into a structured result and never
 * escapes into the engine or sibling channels.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EmailChannel implements NotificationChannelInterface {

	const KEY = 'email';

	/** @var EmailProviderInterface */
	private $provider;

	/**
	 * @param EmailProviderInterface|null $provider
	 */
	public function __construct( EmailProviderInterface $provider = null ) {
		$this->provider = $provider instanceof EmailProviderInterface ? $provider : new WpMailEmailProvider();
	}

	public function key() {
		return self::KEY;
	}

	public function isAvailable( array $context = [] ) {
		unset( $context );
		return $this->provider->isAvailable();
	}

	public function deliver( array $request ) {
		if ( empty( $request['to'] ) ) {
			return [
				'ok'            => false,
				'status'        => 'failed',
				'error_code'    => 'missing_recipient_email',
				'error_message' => 'No email address is available for this recipient.',
				'provider_ref'  => '',
			];
		}

		try {
			$result = $this->provider->send( $request );
		} catch ( \Throwable $error ) {
			return [
				'ok'            => false,
				'status'        => 'failed',
				'error_code'    => 'provider_exception',
				'error_message' => 'Email provider failed.',
				'provider_ref'  => '',
			];
		}

		if ( empty( $result['ok'] ) ) {
			return [
				'ok'            => false,
				'status'        => 'failed',
				'error_code'    => (string) ( $result['error_code'] ?? 'send_failed' ),
				'error_message' => (string) ( $result['error_message'] ?? 'Email delivery failed.' ),
				'provider_ref'  => '',
			];
		}

		return [
			'ok'            => true,
			'status'        => 'delivered',
			'error_code'    => '',
			'error_message' => '',
			'provider_ref'  => (string) ( $result['provider_ref'] ?? '' ),
		];
	}
}
