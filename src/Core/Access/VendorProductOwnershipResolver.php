<?php
/**
 * Vendor-product ownership resolver (Phase 8.1; P8-D4 vendor portal base).
 *
 * Answers the OWNERSHIP question for marketplace products on behalf of
 * the vendor portal: a product is owned by the identity iff the product
 * post author equals the identity id.
 *
 * Design notes:
 *   - The post-existence/post-type/post-author semantics MIRROR the
 *     approved Phase 5 contract verbatim
 *     (CommercialGateway::productExists()/productAuthor(): never by
 *     title or display name, post type 'product' only) without Core
 *     depending on the Commercial layer.
 *   - The VENDOR-OF-RECORD qualification (author role in the permitted
 *     seller roles) REMAINS in the commercial services — this resolver
 *     answers the narrower resource-ownership question only, and never
 *     widens it.
 *   - The question is strictly OWNERSHIP: an administrator does not own
 *     another vendor's product.
 *
 * @package SMA\Core\Access
 */

namespace SMA\Core\Access;

use SMA\Core\Identity\IdentityInterface;

final class VendorProductOwnershipResolver implements OwnershipResolverInterface {

	/**
	 * The exact AccessManager resource type answered here.
	 */
	const RESOURCE_TYPE = 'vendor_product';

	/**
	 * @return string
	 */
	public function resourceType() {
		return self::RESOURCE_TYPE;
	}

	/**
	 * Product ownership = the product's post author is the identity.
	 *
	 * @param int                $resourceId Pre-validated product id.
	 * @param IdentityInterface $identity   Authenticated identity.
	 * @return AccessDecision
	 */
	public function resolveOwnership( $resourceId, IdentityInterface $identity ) {
		$post = false;
		if ( function_exists( 'get_post' ) ) {
			$post = get_post( $resourceId );
		}
		if ( ! $post || ! is_object( $post ) ) {
			return AccessDecision::unavailable( 'resource not found' );
		}
		if ( ! property_exists( $post, 'post_type' ) || $post->post_type !== 'product' ) {
			return AccessDecision::unavailable( 'resource not found' );
		}
		if ( (int) $post->post_author !== (int) $identity->id() ) {
			return AccessDecision::denied( 'not the record owner' );
		}

		return AccessDecision::allowed();
	}
}
