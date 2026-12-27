<?php
/**
 * Event definition contract (P9-API-04 / ER-14).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface NotificationEventDefinitionInterface {

	/** @return string */
	public function name();

	/** @return string */
	public function version();

	/** @return string[] */
	public function payloadSchema();

	/** @return array<string, string> category_key, importance_key, impact_key */
	public function defaultClassification();

	/** @return string */
	public function recipientResolverKey();
}
