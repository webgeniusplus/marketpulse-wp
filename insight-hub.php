<?php
/**
 * Plugin Name: BizGrowHub
 * Plugin URI: https://bizgrowhub.shop
 * Description: Connects your WordPress/WooCommerce store to BizGrowHub dashboard for license management, event tracking, activity logs, site health monitoring, and remote actions.
 * Version: 1.1.0
 * Author: BizGrowHub
 * License: GPL v2 or later
 * Text Domain: bizgrowhub
 * Requires at least: 5.0
 * Tested up to: 6.6
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Runtime constants (path-dependent, cannot be class constants)
define( 'BIZGROWHUB_PLUGIN_FILE', __FILE__ );
define( 'BIZGROWHUB_PLUGIN_DIR',  plugin_dir_path( __FILE__ ) );
define( 'BIZGROWHUB_PLUGIN_URL',  plugin_dir_url( __FILE__ ) );

// Load Composer PSR-4 autoloader
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
    require_once __DIR__ . '/vendor/autoload.php';
}

use BizGrowHub\Plugin;

/**
 * Boot the plugin — all services wired via DI container.
 */
function bizgrowhub_boot(): void {
    Plugin::getInstance()->boot();
}
add_action( 'plugins_loaded', 'bizgrowhub_boot' );

register_activation_hook( __FILE__, [ Plugin::class, 'activate' ] );
register_deactivation_hook( __FILE__, [ Plugin::class, 'deactivate' ] );
