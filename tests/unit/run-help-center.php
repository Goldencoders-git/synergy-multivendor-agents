<?php
/**
 * Focused unit test: in-product Help Center (User Guide addendum).
 *
 * No WordPress, no database, no network. Exercises the real HelpCenter
 * registry over the shipped JSON files plus static source pins for the two
 * REST controllers and their wiring.
 *
 * Usage: php tests/unit/run-help-center.php
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

const SMA_HELP_EXIT_OK      = 0;
const SMA_HELP_EXIT_FAILURE = 1;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$plugin_root = dirname( __DIR__, 2 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

$failures = 0;
$checks   = 0;

/**
 * @param bool   $condition
 * @param string $label
 * @return void
 */
function check( $condition, $label ) {
	global $failures, $checks;
	$checks++;
	if ( $condition ) {
		echo "[PASS] {$label}\n";
		return;
	}
	$failures++;
	echo "[FAIL] {$label}\n";
}

/**
 * @param array<int, array<string, mixed>> $chapters
 * @return string[]
 */
function chapter_ids( array $chapters ) {
	return array_map( static function ( $chapter ) {
		return (string) ( $chapter['id'] ?? '' );
	}, $chapters );
}

/**
 * @param array<int, array<string, mixed>> $chapters
 * @return string[]
 */
function topic_ids( array $chapters ) {
	$ids = [];
	foreach ( $chapters as $chapter ) {
		foreach ( isset( $chapter['topics'] ) && is_array( $chapter['topics'] ) ? $chapter['topics'] : [] as $topic ) {
			$ids[] = (string) ( $topic['id'] ?? '' );
		}
	}

	return $ids;
}

use SMA\Help\HelpCenter;

/* ---------------------------------------------------------------------
 * Registry and content integrity.
 * ------------------------------------------------------------------ */

$admin_en = HelpCenter::admin_payload( 'en' );
check( 'admin' === $admin_en['guide'], 'admin guide key is admin' );
check( 'administrator' === $admin_en['audience'], 'admin guide audience is administrator' );
check( count( $admin_en['chapters'] ) >= 10, 'admin guide has at least ten chapters' );
check( count( topic_ids( $admin_en['chapters'] ) ) >= 25, 'admin guide has at least twenty-five topics' );

$required_fields = [ 'id', 'title', 'purpose', 'when', 'permissions', 'prerequisites', 'steps', 'expected', 'warnings', 'troubleshooting' ];
$missing = [];
foreach ( $admin_en['chapters'] as $chapter ) {
	foreach ( $chapter['topics'] as $topic ) {
		foreach ( $required_fields as $field ) {
			if ( ! array_key_exists( $field, $topic ) ) {
				$missing[] = $topic['id'] . ':' . $field;
			}
		}
		if ( ! is_array( $topic['steps'] ) || count( $topic['steps'] ) === 0 ) {
			$missing[] = $topic['id'] . ':steps:empty';
		}
	}
}
check( empty( $missing ), 'every admin topic carries all documented procedure fields' );

$admin_fa = HelpCenter::admin_payload( 'fa' );
check( chapter_ids( $admin_en['chapters'] ) === chapter_ids( $admin_fa['chapters'] ), 'admin chapters match between English and Persian' );
check( topic_ids( $admin_en['chapters'] ) === topic_ids( $admin_fa['chapters'] ), 'admin topics match between English and Persian' );
check( 'fa' === $admin_fa['locale'], 'Persian payload is localized' );
check( $admin_fa['title'] !== $admin_en['title'], 'Persian title is translated, not copied' );

$admin_text = strtolower( wp_json_encode_help( $admin_en ) );
check( false !== strpos( $admin_text, 'sma_admin_rest_withdraw_immutable' ), 'admin guide states the immutable-withdrawal error code' );
check( false !== strpos( $admin_text, 'sandbox' ) || false !== strpos( $admin_text, 'test adapter' ), 'admin guide explains Sandbox payment rules' );
check( false !== strpos( $admin_text, 'approval' ) && false !== strpos( $admin_text, 'executed' ), 'admin guide distinguishes approval from execution' );

/* ---------------------------------------------------------------------
 * Role guides: parity across locales and server-side flag filtering.
 * ------------------------------------------------------------------ */

foreach ( [ 'principal', 'representative', 'marketer', 'affiliate', 'customer' ] as $guide_key ) {
	$en = HelpCenter::guide( $guide_key, 'en' );
	$fa = HelpCenter::guide( $guide_key, 'fa' );
	check( is_array( $en ) && is_array( $fa ), $guide_key . ' guide loads in both locales' );
	check( chapter_ids( $en['chapters'] ) === chapter_ids( $fa['chapters'] ), $guide_key . ' chapters match across locales' );
	check( topic_ids( $en['chapters'] ) === topic_ids( $fa['chapters'] ), $guide_key . ' topics match across locales' );
}

$rep_without = HelpCenter::portal_payload( 'representative', [ 'supervises_marketers' => false ], 'en' );
check( 'representative' === $rep_without['guide'], 'representative payload selects the representative guide' );
check( ! in_array( 'supervision-supervise', topic_ids( $rep_without['chapters'] ), true ), 'representative without subordinates gets no subordinate-management topic' );
check( false === strpos( strtolower( json_encode( $rep_without ) ), 'manage your supervised marketers' ), 'subordinate-management text is not present without the flag' );

$rep_with = HelpCenter::portal_payload( 'representative', [ 'supervises_marketers' => true ], 'en' );
check( in_array( 'supervision-supervise', topic_ids( $rep_with['chapters'] ), true ), 'representative with subordinates receives the subordinate-management topic' );

$marketer_online = HelpCenter::portal_payload( 'marketer', [ 'contact_access' => false, 'offline' => false ], 'en' );
check( ! in_array( 'contact-access', topic_ids( $marketer_online['chapters'] ), true ), 'online marketer does not receive the customer-contact topic' );
$marketer_offline = HelpCenter::portal_payload( 'marketer', [ 'contact_access' => true, 'offline' => true ], 'en' );
check( in_array( 'contact-access', topic_ids( $marketer_offline['chapters'] ), true ), 'offline marketer receives the customer-contact topic' );

$affiliate = HelpCenter::portal_payload( 'affiliate', [ 'active_affiliate' => true ], 'en' );
check( 'affiliate' === $affiliate['guide'], 'affiliate payload selects the affiliate guide' );
check( in_array( 'active-affiliations', topic_ids( $affiliate['chapters'] ), true ), 'affiliate receives the active-affiliations topic' );

$principal_with = HelpCenter::portal_payload( 'principal', [ 'principal_manager' => true ], 'en' );
check( 'principal' === $principal_with['guide'], 'principal payload selects the principal guide' );
check( in_array( 'escalation-request', topic_ids( $principal_with['chapters'] ), true ), 'principal manager with the flag receives the escalation topic' );
$principal_without = HelpCenter::portal_payload( 'principal', [ 'principal_manager' => false ], 'en' );
check( is_array( $principal_without ) && ! in_array( 'escalation-request', topic_ids( $principal_without['chapters'] ), true ), 'principal without the flag receives no escalation topic' );
check( in_array( 'subordinates-review', topic_ids( $principal_with['chapters'] ), true ), 'principal guide documents subordinate review' );
check( false === strpos( strtolower( (string) json_encode( $principal_with ) ), 'manage_options' ), 'principal guide never mentions the administrator capability' );
check( false === strpos( strtolower( (string) json_encode( $principal_with ) ), 'administrator guide' ), 'principal guide does not include the administrator guide title' );
check( null === HelpCenter::portal_payload( 'administrator', [], 'en' ), 'an administrator gets no portal guide' );
check( null === HelpCenter::portal_payload( 'unknown', [], 'en' ), 'an unknown role gets no portal guide' );

$customer = HelpCenter::client_payload( 'en' );
check( 'customer' === $customer['guide'], 'client payload selects the customer guide' );
check( false === strpos( strtolower( json_encode( $customer ) ), 'manage_options' ), 'customer guide never exposes administrative instructions' );
check( false !== strpos( strtolower( json_encode( $customer ) ), 'own orders' ), 'customer guide describes own orders' );

/* No role guide may leak administrator-only instructions or the admin title. */
foreach ( [ $principal_with, $rep_with, $marketer_offline, $affiliate, $customer ] as $payload ) {
	$text = strtolower( (string) json_encode( $payload ) );
	check( false === strpos( $text, 'manage_options' ), $payload['guide'] . ' guide never mentions the administrator capability' );
	check( 'administrator' !== $payload['audience'], $payload['guide'] . ' guide audience is not administrator' );
	check( false === strpos( $text, 'principals-access' ), $payload['guide'] . ' guide carries no administrator-only topic' );
	check( false === strpos( $text, strtolower( $admin_en['title'] ) ), $payload['guide'] . ' guide does not include the administrator guide title' );
}

/* Locale handling and path safety. */
check( 'fa' === HelpCenter::normalize_locale( 'fa_IR' ), 'fa_IR normalizes to fa' );
check( 'en' === HelpCenter::normalize_locale( 'en_US' ), 'en_US normalizes to en' );
check( 'en' === HelpCenter::normalize_locale( 'de_DE' ), 'an unsupported locale falls back to en' );
check( null === HelpCenter::guide( '../admin', 'en' ), 'a traversal guide key is refused' );
check( null === HelpCenter::guide( 'admin/../../x', 'en' ), 'a nested traversal guide key is refused' );

/* ---------------------------------------------------------------------
 * REST controllers: static contract pins.
 * ------------------------------------------------------------------ */

$admin_ctl = file_get_contents( $plugin_root . '/src/Help/HelpRestController.php' );
check( 1 === substr_count( $admin_ctl, 'register_rest_route(' ), 'one admin help route is registered' );
check( false !== strpos( $admin_ctl, "'/help'" ), 'admin help route path is /help' );
check( 1 === substr_count( $admin_ctl, "'permission_callback' => [ \$this, 'require_admin' ]" ), 'admin help route carries the admin gate' );
check( false === strpos( $admin_ctl, 'CREATABLE' ), 'admin help route is read-only' );
check( false !== strpos( $admin_ctl, 'HelpCenter::admin_payload(' ), 'admin help route serves only the administrator guide' );

$portal_ctl = file_get_contents( $plugin_root . '/src/Help/PortalHelpController.php' );
check( 2 === substr_count( $portal_ctl, 'register_rest_route(' ), 'two portal help routes are registered' );
check( false !== strpos( $portal_ctl, "'/portal/help'" ) && false !== strpos( $portal_ctl, "'/portal/client-help'" ), 'portal help routes are /portal/help and /portal/client-help' );
check( 2 === substr_count( $portal_ctl, "'permission_callback' => [ \$this, 'require_" ), 'both portal help routes carry a permission gate' );
check( false === strpos( $portal_ctl, 'CREATABLE' ), 'portal help routes are read-only' );
check( false !== strpos( $portal_ctl, 'HelpCenter::portal_payload(' ) && false !== strpos( $portal_ctl, 'portal_payload( $role, $flags' ), 'portal guide is chosen from the resolved role and server flags' );
check( false !== strpos( $portal_ctl, 'allowsContact' ), 'marketer contact flag is derived server-side' );
check( false !== strpos( $portal_ctl, 'supervises_marketers' ), 'representative subordinate flag is derived server-side' );
check( false === strpos( $portal_ctl, 'get_param( \'guide' ) && false === strpos( $portal_ctl, 'get_param( \'role' ), 'no request parameter selects the guide or role' );

$plugin = file_get_contents( $plugin_root . '/src/Plugin.php' );
check( false !== strpos( $plugin, 'new Help\\HelpRestController()' ), 'admin help controller is wired in the plugin' );
check( false !== strpos( $plugin, 'new Help\\PortalHelpController( $gateway )' ), 'portal help controller is wired in the plugin' );
$closure_pos = strpos( $plugin, "add_action( 'rest_api_init'" );
$help_pos    = strpos( $plugin, 'new Help\\HelpRestController()' );
check( false !== $closure_pos && false !== $help_pos && $help_pos > $closure_pos, 'help routes register inside the existing rest_api_init closure' );

$identity = file_get_contents( $plugin_root . '/src/Portal/PortalIdentityResolver.php' );
check( false !== strpos( $identity, "ROLE_AFFILIATE      = 'affiliate'" ), 'affiliate is a resolved portal identity' );

/**
 * Local JSON encoding for assertions (no WordPress dependency).
 *
 * @param mixed $value Value.
 * @return string
 */
function wp_json_encode_help( $value ) {
	return (string) json_encode( $value );
}

echo "------------------------------------------------------------\n";
echo 'Passed: ' . ( $checks - $failures ) . ', Failed: ' . $failures . ', Total: ' . $checks . "\n";
exit( $failures > 0 ? SMA_HELP_EXIT_FAILURE : SMA_HELP_EXIT_OK );
