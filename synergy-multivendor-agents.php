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

if ( class_exists( 'SMA\Plugin' ) ) {
    $the_plugin = new Plugin();
}

register_activation_hook( __FILE__, [ $the_plugin, 'activate' ] );
register_deactivation_hook( __FILE__, [ $the_plugin, 'deactivate' ] );