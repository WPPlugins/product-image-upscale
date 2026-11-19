<?php
/**
 * Plugin Name: ProductImageUpscale – AI Image Upscaler
 * Plugin URI:  https://www.productimageupscale.com
 * Description: AI-powered image upscaling for WooCommerce & WordPress with Auto-Pilot background sync on product save, bulk actions, and 2x, 4x, 8x enhancement via productimageupscale.com.
 * Version:     1.1.8
 * Author:      Puskal Kafle
 * Author URI:  https://www.puskalkafle.com.np
 * Text Domain: product-image-upscale
 * Domain Path: /languages
 * Requires at least: 5.8
 * Tested up to:      7.0
 * Requires PHP:      7.4
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define Constants
define( 'PRODAIIM_VERSION', '1.1.8' );
define( 'PRODAIIM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PRODAIIM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PRODAIIM_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'PRODAIIM_DOMAIN', 'www.productimageupscale.com' );

/**
 * Activation hook — set default options.
 */
function prodaiim_activate() {
	add_option( 'prodaiim_api_key', '' );
	add_option( 'prodaiim_upscale_factor', 2 );
}
register_activation_hook( __FILE__, 'prodaiim_activate' );

/**
 * Main Plugin Class
 */
require_once PRODAIIM_PLUGIN_DIR . 'includes/class-prodaiim-core.php';

/**
 * Initialize the plugin.
 */
function prodaiim_init() {
	$plugin = new PRODAIIM_Core();
	$plugin->run();
}
add_action( 'plugins_loaded', 'prodaiim_init' );
