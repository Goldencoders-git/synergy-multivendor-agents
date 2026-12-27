<?php
/**
 * Server-side notification authorization (P9-SEC-01…05; ER-03a/ER-10).
 *
 * Possession is never authorization. Every protected operation calls this
 * class on the current request. Administrator access requires an explicit
 * Principal association and a category grant that was not restricted.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\WpPrincipalRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NotificationAuthorizer {

	const AUDIENCE_ADMIN = 'administrator';

	/** @var PrincipalRepositoryInterface */
	private $principals;

	/** @var NotificationStoreInterface */
	private $store;

	/**
	 * @param PrincipalRepositoryInterface|null $principals
	 * @param NotificationStoreInterface|null   $store
	 */
	public function __construct( PrincipalRepositoryInterface $principals = null, NotificationStoreInterface $store = null ) {
		$this->principals = $principals instanceof PrincipalRepositoryInterface ? $principals : new WpPrincipalRepository();
		$this->store      = $store instanceof NotificationStoreInterface ? $store : new WpNotificationStore();
	}

	/**
	 * @param int $principalId
	 * @return Principal|null
	 */
	public function principal( $principalId ) {
		$principal = $this->principals->findById( (int) $principalId );

		return $principal instanceof Principal ? $principal : null;
	}

	/**
	 * @param int $principalId
	 * @return bool
	 */
	public function principalActive( $principalId ) {
		$principal = $this->principal( $principalId );

		return null !== $principal && $principal->isActive();
	}

	/**
	 * Explicit Administrator association, optionally category-restricted.
	 *
	 * @param int    $userId
	 * @param int    $principalId
	 * @param string $categoryKey
	 * @return bool
	 */
	public function adminAuthorized( $userId, $principalId, $categoryKey = '' ) {
		$userId      = (int) $userId;
		$principalId = (int) $principalId;
		if ( $userId < 1 || $principalId < 1 ) {
			return false;
		}
		if ( ! $this->principals->isAuthorized( $userId, $principalId ) ) {
			return false;
		}
		if ( '' !== (string) $categoryKey && ! $this->categoryAllowed( $userId, $principalId, $categoryKey ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Default is access to every category; an explicit `false` row restricts.
	 *
	 * @param int    $userId
	 * @param int    $principalId
	 * @param string $categoryKey
	 * @return bool
	 */
	public function categoryAllowed( $userId, $principalId, $categoryKey ) {
		$access = $this->store->categoryAccess( (int) $principalId, (int) $userId );
		if ( array_key_exists( (string) $categoryKey, $access ) ) {
			return (bool) $access[ (string) $categoryKey ];
		}

		return true;
	}

	/**
	 * Recipient-scoped lookup. A row is never proof of viewing authorization;
	 * callers must have already resolved the current identity/Principal
	 * context. Administrator rows additionally require a live association.
	 *
	 * @param int      $userId
	 * @param int      $principalId
	 * @param string[] $audiences
	 * @param int      $notificationId
	 * @return array<string, mixed>|null
	 */
	public function recipientFor( $userId, $principalId, array $audiences, $notificationId ) {
		$recipient = $this->store->recipient( (int) $notificationId, (int) $userId, (int) $principalId );
		if ( null === $recipient || ! in_array( (string) $recipient['audience'], $audiences, true ) ) {
			return null;
		}
		$notification = $this->store->notification( (int) $notificationId );
		if ( null === $notification || (int) $notification['principal_id'] !== (int) $principalId ) {
			return null;
		}
		if ( in_array( (string) $recipient['audience'], [ 'administrator', 'principal' ], true ) ) {
			if ( ! $this->adminAuthorized( $userId, $principalId, (string) $notification['category_key'] ) ) {
				return null;
			}
		}

		return $recipient;
	}

	/**
	 * Full read decision for one notification.
	 *
	 * @param int      $userId
	 * @param int      $principalId
	 * @param string[] $audiences
	 * @param int      $notificationId
	 * @return bool
	 */
	public function canRead( $userId, $principalId, array $audiences, $notificationId ) {
		return null !== $this->recipientFor( $userId, $principalId, $audiences, $notificationId );
	}

	/**
	 * @param int $principalId
	 * @param int $userId
	 * @return array<string, mixed>
	 */
	public function categoryAccessMap( $principalId, $userId ) {
		return $this->store->categoryAccess( (int) $principalId, (int) $userId );
	}
}
