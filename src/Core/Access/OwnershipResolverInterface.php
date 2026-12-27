<?php
/**
 * Portal resource-ownership resolver contract (Phase 8.1).
 *
 * The Phase 8 scope (P8-D2/D3) introduces participant-owned resource
 * questions beyond the Phase 1 withdraw-record contract: WooCommerce
 * orders owned by the buying client and marketplace products owned by
 * their author/vendor. Rather than inventing future business shapes
 * inside AccessManager (its P4.2 rule: types without a contract behind
 * them stay DENIED), a contract-backed resolver is registered per type.
 *
 * Resolver discipline (fail-closed by construction):
 *   - resolvers answer ONE ownership question and may return only the
 *     existing decision vocabulary (allowed / denied / unavailable) —
 *     identity presence is verified by AccessManager BEFORE dispatch,
 *   - a type without a registered resolver stays DENIED
 *     ('unknown resource type'), exactly as before,
 *   - re-registration and built-in-type overrides are REFUSED.
 *
 * @package SMA\Core\Access
 */

namespace SMA\Core\Access;

use SMA\Core\Identity\IdentityInterface;

interface OwnershipResolverInterface {

	/**
	 * The exact resource type this resolver answers (AccessManager
	 * refuses registration when this does not match the registered key).
	 *
	 * @return string
	 */
	public function resourceType();

	/**
	 * Resolve ownership of ONE resource for an ALREADY-AUTHENTICATED
	 * identity. The id arrives pre-validated (integer >= 1).
	 *
	 * @param int                $resourceId Validated positive resource id.
	 * @param IdentityInterface $identity   The evaluated identity.
	 * @return AccessDecision Never null; no Throwable expected — a
	 *                        resolver failure must not be more permissive
	 *                        than a deny.
	 */
	public function resolveOwnership( $resourceId, IdentityInterface $identity );
}
