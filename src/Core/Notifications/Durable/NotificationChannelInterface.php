<?php
/**
 * Channel contract (ER-14).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface NotificationChannelInterface {

	/** @return string */
	public function key();

	/** @return bool */
	public function isAvailable( array $context = [] );

	/**
	 * @param array<string, mixed> $request
	 * @return array{ok: bool, status: string, error_code: string, error_message: string, provider_ref: string}
	 */
	public function deliver( array $request );
}
