<?php
/**
 * Durable notification store contract (ER-02/ER-03a/ER-04a/ER-05/ER-06).
 *
 * The central engine talks to this port only. Two implementations exist:
 * a WordPress/$wpdb store and an in-memory store used by the framework-free
 * test suite. No service imports $wpdb, SQL or provider code directly.
 *
 * Filename intentionally breaks PSR-4 class-name matching for the interface
 * only if the interface name differs; the interface is autoloaded by its
 * exact class name, so the file is named after the interface.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface NotificationStoreInterface {

	/* ---- Configuration ------------------------------------------------- */

	/** @return array<int, array<string, mixed>> */
	public function importanceLevels();

	/** @param array<string, mixed> $row @return bool */
	public function saveImportance( array $row );

	/** @return array<int, array<string, mixed>> */
	public function impactLevels();

	/** @param array<string, mixed> $row @return bool */
	public function saveImpact( array $row );

	/** @return array<int, array<string, mixed>> */
	public function categories();

	/** @param string $key @return array<string, mixed>|null */
	public function category( $key );

	/** @param array<string, mixed> $row @return bool */
	public function saveCategory( array $row );

	/** @param string $categoryKey @return string[] */
	public function categoryFields( $categoryKey );

	/** @param string $categoryKey @param string $fieldKey @param bool $approved @param int $actorId @return bool */
	public function saveCategoryField( $categoryKey, $fieldKey, $approved, $actorId );

	/** @param int $principalId @param int $userId @return array<string, bool> category_key => allowed */
	public function categoryAccess( $principalId, $userId );

	/** @param int $principalId @param int $userId @param string $categoryKey @param bool $allowed @param int $actorId @return bool */
	public function setCategoryAccess( $principalId, $userId, $categoryKey, $allowed, $actorId );

	/** @return array<int, array<string, mixed>> */
	public function templates();

	/** @param string $importanceKey @param string $locale @return array<string, mixed>|null */
	public function template( $importanceKey, $locale );

	/** @param array<string, mixed> $row @return bool */
	public function saveTemplate( array $row );

	/** @return array<int, array<string, mixed>> */
	public function retentionPolicies();

	/** @param string $key @return array<string, mixed>|null */
	public function retentionPolicy( $key );

	/** @param array<string, mixed> $row @return bool */
	public function saveRetentionPolicy( array $row );

	/** @return array<int, array<string, mixed>> */
	public function retentionMatrix();

	/** @param string $importanceKey @param string $impactKey @param string $policyKey @return bool */
	public function saveRetentionCell( $importanceKey, $impactKey, $policyKey );

	/** @param string $scope @param int $principalId @param int $userId @return array<int, array<string, mixed>> */
	public function preferences( $scope, $principalId = 0, $userId = 0 );

	/** @param array<string, mixed> $row @return bool */
	public function savePreference( array $row );

	/** @param string $key @param mixed $default @return mixed */
	public function getSetting( $key, $default = null );

	/** @param string $key @param mixed $value @return bool */
	public function setSetting( $key, $value );

	/* ---- Notifications ------------------------------------------------- */

	/** @param array<string, mixed> $row @return int */
	public function createNotification( array $row );

	/** @param int $id @param array<string, mixed> $fields @return bool */
	public function updateNotification( $id, array $fields );

	/** @param int $id @return array<string, mixed>|null */
	public function notification( $id );

	/** @param string $eventKey @return array<string, mixed>|null */
	public function notificationByEventKey( $eventKey );

	/**
	 * @param array<string, mixed> $filters principal_id is REQUIRED.
	 * @return array<int, array<string, mixed>>
	 */
	public function notifications( array $filters );

	/** @param array<string, mixed> $filters @return int */
	public function countNotifications( array $filters );

	/** @param string $now @param int $limit @return array<int, array<string, mixed>> */
	public function expiredNotifications( $now, $limit = 100 );

	/** @param int $id @return bool */
	public function purgeNotification( $id );

	/* ---- Recipients ---------------------------------------------------- */

	/** @param array<string, mixed> $row @return int */
	public function addRecipient( array $row );

	/** @param int $notificationId @return array<int, array<string, mixed>> */
	public function recipients( $notificationId );

	/** @param int $notificationId @param int $userId @param int|null $principalId @return array<string, mixed>|null */
	public function recipient( $notificationId, $userId, $principalId = null );

	/** @param int $id @return array<string, mixed>|null */
	public function recipientById( $id );

	/** @param int $id @param array<string, mixed> $fields @return bool */
	public function updateRecipient( $id, array $fields );

	/**
	 * Recipient-scoped notification projection (participant inbox).
	 *
	 * @param int    $userId
	 * @param int    $principalId
	 * @param string[] $audiences
	 * @param array<string, mixed> $filters
	 * @return array<int, array<string, mixed>>
	 */
	public function recipientNotifications( $userId, $principalId, array $audiences, array $filters = [] );

	/** @param int $userId @param int $principalId @param string[] $audiences @return int */
	public function unreadCount( $userId, $principalId, array $audiences );

	/* ---- Deliveries ---------------------------------------------------- */

	/** @param array<string, mixed> $row @return int */
	public function addDelivery( array $row );

	/** @param int $id @return array<string, mixed>|null */
	public function delivery( $id );

	/** @param int $notificationId @param int $recipientId @param string $channel @return array<string, mixed>|null */
	public function deliveryFor( $notificationId, $recipientId, $channel );

	/** @param int $notificationId @return array<int, array<string, mixed>> */
	public function deliveries( $notificationId );

	/** @param int $id @param array<string, mixed> $fields @return bool */
	public function updateDelivery( $id, array $fields );

	/** @param array<string, mixed> $row @return int */
	public function addDeliveryAttempt( array $row );

	/** @param int $deliveryId @return array<int, array<string, mixed>> */
	public function deliveryAttempts( $deliveryId );

	/* ---- Queue --------------------------------------------------------- */

	/** @param array<string, mixed> $row @return int */
	public function enqueue( array $row );

	/** @param string $jobKey @return array<string, mixed>|null */
	public function jobByKey( $jobKey );

	/** @param int $id @return array<string, mixed>|null */
	public function job( $id );

	/** @param int $limit @param string $now @return array<int, array<string, mixed>> */
	public function claimJobs( $limit, $now );

	/** @param int $id @param array<string, mixed> $fields @return bool */
	public function updateJob( $id, array $fields );

	/** @param string $now @return int */
	public function reclaimExpiredJobs( $now );

	/* ---- Actions ------------------------------------------------------- */

	/** @param array<string, mixed> $row @return int */
	public function addAction( array $row );

	/** @param int $notificationId @return array<int, array<string, mixed>> */
	public function actions( $notificationId );

	/** @param string $idempotencyKey @return array<string, mixed>|null */
	public function actionExecution( $idempotencyKey );

	/** @param array<string, mixed> $row @return bool */
	public function addActionExecution( array $row );

	/* ---- Audit --------------------------------------------------------- */

	/** @param array<string, mixed> $row @return int */
	public function appendAudit( array $row );

	/** @param int|null $principalId @return string */
	public function lastAuditHash( $principalId = null );

	/** @param array<string, mixed> $filters @return array<int, array<string, mixed>> */
	public function auditRecords( array $filters );

	/** @param array<string, mixed> $filters @return int */
	public function auditCount( array $filters );

	/** @param int $limit @return array<int, array<string, mixed>> */
	public function auditChain( $limit = 10000 );

	/* ---- Bulk campaigns ------------------------------------------------ */

	/** @param array<string, mixed> $row @return int */
	public function createCampaign( array $row );

	/** @param int $id @param array<string, mixed> $fields @return bool */
	public function updateCampaign( $id, array $fields );

	/** @param int $id @return array<string, mixed>|null */
	public function campaign( $id );

	/** @param array<string, mixed> $filters @return array<int, array<string, mixed>> */
	public function campaigns( array $filters );

	/* ---- Analytics ----------------------------------------------------- */

	/** @param array<string, mixed> $filters @return array<string, mixed> */
	public function analytics( array $filters );

	/** @param array<string, mixed> $dimensions @return void */
	public function incrementRollup( array $dimensions );
}
