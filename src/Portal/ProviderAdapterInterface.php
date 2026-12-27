<?php
/**
 * Provider adapter contract (Phase 8.2; P8-D8).
 *
 * The adapter is the ONLY place provider-specific code may exist. Core
 * and portal code speak this small contract; they never reference a
 * provider class, function, table or assumption.
 *
 * Rules encoded by the contract (P8-D8/P8-D10):
 *   - availability is not validation;
 *   - operational means the validation APIs are present;
 *   - a vendor is valid only when the adapter can prove it;
 *   - absent/partial/provider-invalid states return zero/false (fail
 *     closed) rather than falling back to a capability.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ProviderAdapterInterface {

	/**
	 * Stable adapter id (e.g. `dokan`).
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Whether the provider plugin is present/loadable. Presence is NOT
	 * validation.
	 *
	 * @return bool
	 */
	public function isAvailable();

	/**
	 * Whether the APIs required for vendor validation are all present.
	 * A partial provider is unavailable for validation (fail closed).
	 *
	 * @return bool
	 */
	public function isOperational();

	/**
	 * Resolve the provider vendor id for a WordPress user, after
	 * validation. Zero means no valid vendor.
	 *
	 * @param int $userId
	 * @return int
	 */
	public function vendorIdForUser( $userId );

	/**
	 * Whether the given provider vendor id is a current, valid vendor.
	 *
	 * @param int $vendorId
	 * @return bool
	 */
	public function vendorExists( $vendorId );

	/**
	 * Business display label for a validated vendor (empty when unknown).
	 *
	 * @param int $vendorId
	 * @return string
	 */
	public function vendorLabel( $vendorId );

	/**
	 * Non-sensitive capability report for diagnostics.
	 *
	 * @return array<string, bool>
	 */
	public function capabilities();
}
