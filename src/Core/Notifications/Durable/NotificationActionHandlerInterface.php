<?php
/**
 * Interactive notification action handler contract (ER-10).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface NotificationActionHandlerInterface {

	/** @return string */
	public function key();

	/**
	 * Owning-module authorization. Must return exactly true.
	 *
	 * @param array<string, mixed> $request
	 * @return bool
	 */
	public function authorize( array $request );

	/**
	 * @param array<string, mixed> $request
	 * @return array{ok: bool, result: mixed, error_code: string}
	 */
	public function execute( array $request );
}
