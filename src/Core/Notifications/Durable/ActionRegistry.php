<?php
/**
 * Claim-bound action-handler registry (ER-10/ER-14).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ActionRegistry {

	/** @var array<string, array{handler: NotificationActionHandlerInterface, owner: string}> */
	private $handlers = [];

	/**
	 * @param NotificationActionHandlerInterface $handler
	 * @param string                             $owner
	 * @return bool
	 */
	public function register( NotificationActionHandlerInterface $handler, $owner = 'core' ) {
		$key = (string) $handler->key();
		if ( '' === $key || preg_match( '/[^a-z0-9_.\-]/', $key ) ) {
			return false;
		}
		if ( isset( $this->handlers[ $key ] ) ) {
			return false;
		}
		$this->handlers[ $key ] = [ 'handler' => $handler, 'owner' => (string) $owner ];

		return true;
	}

	/**
	 * @param string $key
	 * @return NotificationActionHandlerInterface|null
	 */
	public function handler( $key ) {
		return $this->handlers[ (string) $key ]['handler'] ?? null;
	}

	/** @return string[] */
	public function keys() {
		return array_keys( $this->handlers );
	}
}
