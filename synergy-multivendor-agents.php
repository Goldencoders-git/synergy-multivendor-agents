<?php
/**
 * Synergy Multivendor Agents
 *
 * @package           SynergyMultivendorAgents
 * @author            Babak Masroornia
 * @copyright         2025 Babak Masroornia
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Synergy Multivendor Agents
 * Description:       Synergy WooCommerce Agents Plugin to work with mutivendor woocommerce shop agents
 * Version:           1.0.1
 * Requires at least: 5.2
 * Requires PHP:      7.4
 * Author:            Babak Masroornia
 * Text Domain:       synergy-ma-trans
 * License:           GPL v2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 */
 

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

/**
 * Bootstrap the plugin.
 */
require_once 'vendor/autoload.php';

use SMA\Plugin;

/**
 * R-16: declare WooCommerce HPOS (custom order tables) compatibility.
 *
 * Added only after the order/refund/commission reads in this plugin were
 * audited and converted to the WooCommerce CRUD/query API (wc_get_orders /
 * wc_get_order) and no unsafe shop_order postmeta query remains in the
 * financial paths. Verified on the HPOS-enabled shared environment.
 */
add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );

if ( class_exists( 'SMA\Plugin' ) ) {
    $the_plugin = new Plugin();
}

register_activation_hook( __FILE__, [ $the_plugin, 'activate' ] );
register_deactivation_hook( __FILE__, [ $the_plugin, 'deactivate' ] );