<?php
/**
 * $wpdb-backed durable notification store (ER-02/ER-03a/ER-04a/ER-05/ER-06).
 *
 * The only production implementation of NotificationStoreInterface. All SQL
 * uses prepared statements and whitelisted columns; every notification and
 * recipient read requires an explicit Principal scope. The store holds no
 * policy: services decide, the store persists.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/WpNotificationStoreHelpers.php';
require_once __DIR__ . '/WpNotificationStoreConfigTrait.php';
require_once __DIR__ . '/WpNotificationStoreCoreTrait.php';
require_once __DIR__ . '/WpNotificationStoreDeliveryTrait.php';
require_once __DIR__ . '/WpNotificationStoreAuditTrait.php';

final class WpNotificationStore implements NotificationStoreInterface {

	use WpNotificationStoreHelpers;
	use WpNotificationStoreConfigTrait;
	use WpNotificationStoreCoreTrait;
	use WpNotificationStoreDeliveryTrait;
	use WpNotificationStoreAuditTrait;

	/** @var object|null */
	private $db;

	/** @var string */
	private $prefix;

	/**
	 * @param object|null $db     Optional $wpdb-compatible object (tests).
	 * @param string      $prefix Optional table prefix (tests).
	 */
	public function __construct( $db = null, $prefix = '' ) {
		$this->db     = is_object( $db ) ? $db : null;
		$this->prefix = (string) $prefix;
	}
}
