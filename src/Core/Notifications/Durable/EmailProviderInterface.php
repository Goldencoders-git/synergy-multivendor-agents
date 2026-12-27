<?php
/**
 * Email provider contract (ER-07a).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface EmailProviderInterface {

	/** @return string */
	public function key();

	/** @return bool */
	public function isAvailable();

	/**
	 * @param array<string, mixed> $request
	 * @return array{ok: bool, error_code: string, error_message: string, provider_ref: string}
	 */
	public function send( array $request );
}
