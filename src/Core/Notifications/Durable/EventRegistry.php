<?php
/**
 * Claim-bound event-definition registry (ER-14).
 *
 * Modules may register through the documented WordPress action
 * `sma_notifications_register_events`, so ordinary extensions require no
 * core code change.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EventRegistry {

	/** @var array<string, NotificationEventDefinitionInterface> */
	private $definitions = [];

	/** @var string */
	private $claim = '';

	/**
	 * @param string $moduleId Full module id; `core` for Core.
	 * @return void
	 * @throws \InvalidArgumentException
	 */
	public function openClaim( $moduleId ) {
		$moduleId = trim( (string) $moduleId );
		if ( '' === $moduleId || ! preg_match( '/^[a-z0-9][a-z0-9_.\-]*$/', $moduleId ) ) {
			throw new \InvalidArgumentException( 'Invalid event-registry claim.' );
		}
		$this->claim = $moduleId;
	}

	/** @return void */
	public function closeClaim() {
		$this->claim = '';
	}

	/**
	 * @param NotificationEventDefinitionInterface $definition
	 * @return bool
	 */
	public function register( NotificationEventDefinitionInterface $definition ) {
		if ( '' === $this->claim ) {
			return false;
		}
		$name = (string) $definition->name();
		if ( '' === $name || preg_match( '/[^a-zA-Z0-9_.\-]/', $name ) ) {
			return false;
		}
		if ( 0 === strpos( $name, 'core.' ) && 'core' !== $this->claim ) {
			return false; // `core.` is reserved.
		}
		if ( 'core' !== $this->claim && 0 !== strpos( $name, $this->claim . '.' ) ) {
			return false; // Definitions must live under the claim namespace.
		}
		$key = $name . '@' . (string) $definition->version();
		if ( isset( $this->definitions[ $key ] ) ) {
			return false; // Immutable: no silent replacement.
		}
		$this->definitions[ $key ] = $definition;

		return true;
	}

	/**
	 * @param string $name
	 * @param string $version
	 * @return NotificationEventDefinitionInterface|null
	 */
	public function definition( $name, $version = '1' ) {
		return $this->definitions[ (string) $name . '@' . (string) $version ] ?? null;
	}

	/** @return NotificationEventDefinitionInterface[] */
	public function definitions() {
		return array_values( $this->definitions );
	}

	/**
	 * Register Core's seed definitions for the system's own event domains.
	 *
	 * @return void
	 */
	public function registerCoreDefaults() {
		$existing = $this->claim;
		$this->openClaim( 'core' );
		$defaults = [
			[ 'core.order.event', 'orders', 'normal', 'low', [ 'order_id', 'order_status', 'order_total', 'currency' ] ],
			[ 'core.payment.event', 'payments', 'important', 'high', [ 'payment_id', 'amount', 'currency', 'status' ] ],
			[ 'core.commission.event', 'commissions', 'normal', 'medium', [ 'commission_id', 'commission_amount', 'currency', 'period' ] ],
			[ 'core.security.event', 'security', 'critical', 'severe', [ 'event_label', 'account_login' ] ],
			[ 'core.account.event', 'account', 'important', 'medium', [ 'account_login', 'change_type' ] ],
			[ 'core.access.event', 'access_management', 'important', 'high', [ 'principal_label', 'target_login', 'role' ] ],
			[ 'core.system.event', 'system_operations', 'critical', 'severe', [ 'operation', 'service' ] ],
		];
		foreach ( $defaults as $item ) {
			$this->register(
				new NotificationEventDefinition(
					$item[0],
					'1',
					$item[4],
					[
						'category_key'   => $item[1],
						'importance_key' => $item[2],
						'impact_key'     => $item[3],
					],
					'default'
				)
			);
		}
		$this->claim = $existing;
	}
}
