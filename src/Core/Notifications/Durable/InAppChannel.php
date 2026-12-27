<?php
/**
 * In-App channel: delivery is the durable notification + recipient row.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class InAppChannel implements NotificationChannelInterface {

	const KEY = 'in_app';

	public function key() {
		return self::KEY;
	}

	public function isAvailable( array $context = [] ) {
		unset( $context );
		return true;
	}

	public function deliver( array $request ) {
		if ( empty( $request['notification_id'] ) || empty( $request['recipient_id'] ) ) {
			return [
				'ok'            => false,
				'status'        => 'failed',
				'error_code'    => 'in_app_missing_record',
				'error_message' => 'In-App delivery requires a persisted notification and recipient.',
				'provider_ref'  => '',
			];
		}

		return [
			'ok'            => true,
			'status'        => 'delivered',
			'error_code'    => '',
			'error_message' => '',
			'provider_ref'  => '',
		];
	}
}
