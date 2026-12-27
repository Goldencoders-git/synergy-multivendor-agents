<?php
/**
 * Queue job processor contract (ER-06).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface NotificationJobProcessorInterface {

	/**
	 * @param array<string, mixed> $job
	 * @return array{ok: bool, retry: bool, error: string}
	 */
	public function processJob( array $job );
}
