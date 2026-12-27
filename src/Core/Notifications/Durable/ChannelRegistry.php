<?php
/**
 * Claim-bound channel registry (ER-14).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ChannelRegistry {

	/** @var array<string, array{channel: NotificationChannelInterface, owner: string}> */
	private $channels = [];

	/**
	 * @param NotificationChannelInterface $channel
	 * @param string                       $owner
	 * @return bool
	 */
	public function register( NotificationChannelInterface $channel, $owner = 'core' ) {
		$key = (string) $channel->key();
		if ( '' === $key || preg_match( '/[^a-z0-9_\-]/', $key ) ) {
			return false;
		}
		if ( 0 === strpos( $key, 'core_' ) && 'core' !== $owner ) {
			return false;
		}
		if ( isset( $this->channels[ $key ] ) ) {
			return false; // Immutable, no silent replacement.
		}
		$this->channels[ $key ] = [ 'channel' => $channel, 'owner' => (string) $owner ];

		return true;
	}

	/** @return void */
	public function registerCoreDefaults() {
		$this->register( new InAppChannel(), 'core' );
		$this->register( new EmailChannel(), 'core' );
	}

	/**
	 * @param string $key
	 * @return NotificationChannelInterface|null
	 */
	public function channel( $key ) {
		return $this->channels[ (string) $key ]['channel'] ?? null;
	}

	/** @return string[] */
	public function keys() {
		return array_keys( $this->channels );
	}
}
