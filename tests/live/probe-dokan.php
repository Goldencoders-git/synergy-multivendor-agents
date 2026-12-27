<?php
/**
 * Read-only probe: Dokan detection surface and vendor adapter state in the
 * live runtime. Used to distinguish "Dokan absent" from "Dokan present but
 * not detected" for P9-PO-23.
 *
 * Usage: php tests/live/probe-dokan.php
 *
 * @package SMA\Tests\Live
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 2 );
}

$wp_root = getenv( 'SMA_WP_ROOT' ) ?: 'D:/wamp64/www/wordpressProjects';
$_SERVER['HTTP_HOST']      = 'projects.test';
$_SERVER['SERVER_NAME']    = 'projects.test';
$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SCRIPT_NAME']    = '/index.php';
define( 'WP_USE_THEMES', false );
require_once $wp_root . '/wp-load.php';

$report = [
	'dokan_version_const'   => defined( 'DOKAN_PLUGIN_VERSION' ) ? DOKAN_PLUGIN_VERSION : null,
	'dokan_plugin_file'     => defined( 'DOKAN_PLUGIN_FILE' ) ? DOKAN_PLUGIN_FILE : null,
	'fn_vendor_by_user'     => function_exists( 'dokan_get_vendor_by_user_id' ),
	'fn_store_info'         => function_exists( 'dokan_get_store_info' ),
	'class_vendor'          => class_exists( 'WeDevs\\Dokan\\Vendor\\Vendor' ),
	'class_vendor_alt'      => class_exists( 'WeDevs_Dokan_Vendor' ),
	'active_plugins'        => array_values( (array) get_option( 'active_plugins' ) ),
	'dokan_functions_hint'  => [],
];

if ( function_exists( 'get_plugins' ) ) {
	$all = get_plugins();
	foreach ( $all as $file => $meta ) {
		if ( 0 === stripos( $file, 'dokan' ) ) {
			$report['dokan_plugins'][ $file ] = $meta['Version'] ?? '?';
		}
	}
}

$adapter = new \SMA\Portal\DokanProviderAdapter();
$report['adapter'] = [
	'id'           => $adapter->id(),
	'is_available' => $adapter->isAvailable(),
	'is_operational' => $adapter->isOperational(),
	'capabilities' => $adapter->capabilities(),
];

$resolver = new \SMA\Core\Notifications\Durable\VendorSurfaceResolver();
$report['surface'] = $resolver->surface();

echo json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
