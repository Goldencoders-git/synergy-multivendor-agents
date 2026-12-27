<?php
/**
 * Approved Phase 9 seed data and fixed vocabularies.
 *
 * P9-PO-26/27/28/29 require predefined categories, impact levels, retention
 * defaults and per-category field allow-lists. They are DATA seeded into
 * configuration tables, not hard-coded enums, so administrators can manage
 * them as the approved requirements allow.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NotificationDefaults {

	const AUDIENCE_REPRESENTATIVE = 'representative';
	const AUDIENCE_MARKETER       = 'marketer';
	const AUDIENCE_PRINCIPAL      = 'principal';
	const AUDIENCE_VENDOR         = 'vendor';
	const AUDIENCE_ADMIN          = 'administrator';

	const CHANNEL_IN_APP = 'in_app';
	const CHANNEL_EMAIL  = 'email';

	const STATUS_ACTIVE   = 'active';
	const STATUS_ARCHIVED = 'archived';
	const STATUS_DELETED  = 'deleted';

	/**
	 * Placeholders every category may always use (title + message are the
	 * event's own recipient-facing content; site_name is system data).
	 *
	 * @return string[]
	 */
	public static function universalFields() {
		return [ 'title', 'message', 'site_name' ];
	}

	/**
	 * Prohibited placeholder keys. A payload/placeholder with one of these
	 * names is never rendered, even if a category allow-list is misconfigured.
	 *
	 * @return string[]
	 */
	public static function prohibitedFields() {
		return [
			'password',
			'passwd',
			'user_pass',
			'token',
			'access_token',
			'refresh_token',
			'secret',
			'client_secret',
			'api_key',
			'apikey',
			'credential',
			'credentials',
			'authorization',
			'cookie',
			'session',
			'private_key',
			'card_number',
			'cvv',
		];
	}

	/** @return array<int, array<string, mixed>> */
	public static function importanceLevels() {
		return [
			[ 'level_key' => 'normal', 'label_en' => 'Normal', 'label_fa' => 'عادی', 'rank' => 0, 'active' => 1, 'visual' => [ 'color' => 'info' ], 'channel_policy' => [ 'in_app' => true, 'email' => true ] ],
			[ 'level_key' => 'important', 'label_en' => 'Important', 'label_fa' => 'مهم', 'rank' => 2, 'active' => 1, 'visual' => [ 'color' => 'warning' ], 'channel_policy' => [ 'in_app' => true, 'email' => true ] ],
			[ 'level_key' => 'critical', 'label_en' => 'Critical', 'label_fa' => 'بحرانی', 'rank' => 3, 'active' => 1, 'visual' => [ 'color' => 'error' ], 'channel_policy' => [ 'in_app' => true, 'email' => true ] ],
		];
	}

	/** @return array<int, array<string, mixed>> */
	public static function impactLevels() {
		return [
			[ 'level_key' => 'low', 'label_en' => 'Low', 'label_fa' => 'کم', 'rank' => 0, 'active' => 1 ],
			[ 'level_key' => 'medium', 'label_en' => 'Medium', 'label_fa' => 'متوسط', 'rank' => 1, 'active' => 1 ],
			[ 'level_key' => 'high', 'label_en' => 'High', 'label_fa' => 'زیاد', 'rank' => 2, 'active' => 1 ],
			[ 'level_key' => 'severe', 'label_en' => 'Severe', 'label_fa' => 'شدید', 'rank' => 3, 'active' => 1 ],
		];
	}

	/**
	 * Predefined categories for the system's own event domains
	 * (P9-PO-26). No additional business category is invented.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function categories() {
		return [
			[
				'category_key'        => 'orders',
				'label_en'            => 'Orders',
				'label_fa'            => 'سفارش‌ها',
				'description'         => 'Order lifecycle notifications',
				'group_availability'  => [ 'representative', 'marketer', 'principal', 'vendor', 'administrator' ],
				'fields'              => [ 'order_id', 'order_status', 'order_total', 'currency' ],
			],
			[
				'category_key'        => 'payments',
				'label_en'            => 'Payments',
				'label_fa'            => 'پرداخت‌ها',
				'description'         => 'Payment and settlement notifications',
				'group_availability'  => [ 'representative', 'marketer', 'principal', 'vendor', 'administrator' ],
				'fields'              => [ 'payment_id', 'amount', 'currency', 'status' ],
			],
			[
				'category_key'        => 'commissions',
				'label_en'            => 'Commissions',
				'label_fa'            => 'کمیسیون‌ها',
				'description'         => 'Commission calculation notifications',
				'group_availability'  => [ 'representative', 'marketer', 'principal', 'administrator' ],
				'fields'              => [ 'commission_id', 'commission_amount', 'currency', 'period' ],
			],
			[
				'category_key'        => 'security',
				'label_en'            => 'Security',
				'label_fa'            => 'امنیت',
				'description'         => 'Security and suspicious-activity notifications',
				'group_availability'  => [ 'principal', 'vendor', 'administrator' ],
				'fields'              => [ 'event_label', 'account_login' ],
			],
			[
				'category_key'        => 'account',
				'label_en'            => 'Account',
				'label_fa'            => 'حساب کاربری',
				'description'         => 'Account and profile change notifications',
				'group_availability'  => [ 'representative', 'marketer', 'principal', 'vendor', 'administrator' ],
				'fields'              => [ 'account_login', 'change_type' ],
			],
			[
				'category_key'        => 'access_management',
				'label_en'            => 'Access management',
				'label_fa'            => 'مدیریت دسترسی',
				'description'         => 'Role, capability and association changes',
				'group_availability'  => [ 'principal', 'administrator' ],
				'fields'              => [ 'principal_label', 'target_login', 'role' ],
			],
			[
				'category_key'        => 'system_operations',
				'label_en'            => 'System operations',
				'label_fa'            => 'عملیات سیستم',
				'description'         => 'Operational, service and delivery failures',
				'group_availability'  => [ 'principal', 'vendor', 'administrator' ],
				'fields'              => [ 'operation', 'service' ],
			],
		];
	}

	/** @return array<int, array<string, mixed>> */
	public static function templates() {
		return [
			[ 'importance_key' => 'normal', 'locale' => 'en', 'title_template' => '{{title}}', 'body_template' => '{{message}}' ],
			[ 'importance_key' => 'normal', 'locale' => 'fa', 'title_template' => '{{title}}', 'body_template' => '{{message}}' ],
			[ 'importance_key' => 'important', 'locale' => 'en', 'title_template' => 'Important: {{title}}', 'body_template' => '{{message}}' ],
			[ 'importance_key' => 'important', 'locale' => 'fa', 'title_template' => 'مهم: {{title}}', 'body_template' => '{{message}}' ],
			[ 'importance_key' => 'critical', 'locale' => 'en', 'title_template' => 'Critical: {{title}}', 'body_template' => '{{message}}' ],
			[ 'importance_key' => 'critical', 'locale' => 'fa', 'title_template' => 'بحرانی: {{title}}', 'body_template' => '{{message}}' ],
		];
	}

	/** @return array<int, array<string, mixed>> */
	public static function retentionPolicies() {
		return [
			[ 'policy_key' => 'p30_delete', 'label_en' => '30 days (delete)', 'label_fa' => '۳۰ روز (حذف)', 'duration_days' => 30, 'permanent' => 0, 'expiry_action' => 'delete' ],
			[ 'policy_key' => 'p90_delete', 'label_en' => '90 days (delete)', 'label_fa' => '۹۰ روز (حذف)', 'duration_days' => 90, 'permanent' => 0, 'expiry_action' => 'delete' ],
			[ 'policy_key' => 'p180_archive', 'label_en' => '180 days (archive)', 'label_fa' => '۱۸۰ روز (بایگانی)', 'duration_days' => 180, 'permanent' => 0, 'expiry_action' => 'archive' ],
			[ 'policy_key' => 'p365_archive', 'label_en' => '365 days (archive)', 'label_fa' => '۳۶۵ روز (بایگانی)', 'duration_days' => 365, 'permanent' => 0, 'expiry_action' => 'archive' ],
			[ 'policy_key' => 'permanent', 'label_en' => 'Permanent', 'label_fa' => 'همیشگی', 'duration_days' => null, 'permanent' => 1, 'expiry_action' => 'permanent' ],
		];
	}

	/**
	 * Default importance x impact -> policy mapping derived from the
	 * documented precedence (higher retention rank wins), §8.3.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function retentionMatrix() {
		$policies = [ 0 => 'p30_delete', 1 => 'p90_delete', 2 => 'p180_archive', 3 => 'p365_archive' ];
		$impRank  = [ 'normal' => 0, 'important' => 2, 'critical' => 3 ];
		$imptRank = [ 'low' => 0, 'medium' => 1, 'high' => 2, 'severe' => 3 ];

		$matrix = [];
		foreach ( $impRank as $importance => $imp ) {
			foreach ( $imptRank as $impact => $impt ) {
				$rank = max( (int) $imp, (int) $impt );
				$matrix[] = [
					'importance_key' => $importance,
					'impact_key'     => $impact,
					'policy_key'     => $policies[ $rank ],
				];
			}
		}

		return $matrix;
	}

	/** @return array<int, array<string, mixed>> */
	public static function preferences() {
		return [
			[ 'scope' => 'admin', 'principal_id' => 0, 'user_id' => 0, 'category_key' => '*', 'channel' => '*', 'enabled' => 1, 'mandatory' => 0, 'group_key' => '*' ],
			[ 'scope' => 'admin', 'principal_id' => 0, 'user_id' => 0, 'category_key' => 'security', 'channel' => '*', 'enabled' => 1, 'mandatory' => 1, 'group_key' => '*' ],
			[ 'scope' => 'admin', 'principal_id' => 0, 'user_id' => 0, 'category_key' => 'access_management', 'channel' => '*', 'enabled' => 1, 'mandatory' => 1, 'group_key' => '*' ],
		];
	}

	/** @return array<string, mixed> */
	public static function channelSettings() {
		return [
			'in_app' => [ 'enabled' => true, 'provider' => 'core.in_app' ],
			'email'  => [ 'enabled' => true, 'provider' => 'core.wp_mail', 'from_name' => '', 'from_address' => '' ],
			'retry'  => [ 'max_attempts' => 3, 'interval_seconds' => 300 ],
		];
	}
}
