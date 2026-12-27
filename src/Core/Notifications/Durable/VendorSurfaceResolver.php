<?php
/**
 * Vendor surface selection (P9-PO-23).
 *
 * Dokan is optional and presentation-only: when active the inbox is hosted in
 * the Dokan dashboard; otherwise Synergy provides an independent panel. Both
 * surfaces call the same Principal-scoped authorization service, so provider
 * presence never becomes a security boundary.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

use SMA\Portal\DokanProviderAdapter;
use SMA\Portal\ProviderAdapterInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class VendorSurfaceResolver {

	const SURFACE_DOKAN   = 'dokan';
	const SURFACE_SYNERGY = 'synergy';

	/** @var ProviderAdapterInterface */
	private $adapter;

	/**
	 * @param ProviderAdapterInterface|null $adapter
	 */
	public function __construct( ProviderAdapterInterface $adapter = null ) {
		$this->adapter = $adapter instanceof ProviderAdapterInterface ? $adapter : new DokanProviderAdapter();
	}

	/** @return bool */
	public function dokanActive() {
		return $this->adapter->isAvailable() && $this->adapter->isOperational();
	}

	/** @return string */
	public function surface() {
		return $this->dokanActive() ? self::SURFACE_DOKAN : self::SURFACE_SYNERGY;
	}

	/**
	 * @param int $userId
	 * @return int
	 */
	public function vendorIdForUser( $userId ) {
		return (int) $this->adapter->vendorIdForUser( (int) $userId );
	}
}
