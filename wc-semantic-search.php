<?php
/**
 * WC Semantic Search
 *
 * @package    WC_Semantic_Search
 * @author     Developer
 * @copyright  2026 Developer
 * @license    GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       WC Semantic Search
 * Plugin URI:        https://example.com/wc-semantic-search
 * Description:       Semantic product search for WooCommerce using AI embeddings.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Developer
 * Author URI:        https://example.com
 * Text Domain:       wc-semantic-search
 * Domain Path:       /languages
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires Plugins:  woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin version.
 *
 * @since 1.0.0
 * @var string
 */
define( 'WCSS_VERSION', '1.0.0' );

/**
 * Plugin main file path.
 *
 * @since 1.0.0
 * @var string
 */
define( 'WCSS_PLUGIN_FILE', __FILE__ );

/**
 * Plugin directory path with trailing slash.
 *
 * @since 1.0.0
 * @var string
 */
define( 'WCSS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

/**
 * Plugin directory URL with trailing slash.
 *
 * @since 1.0.0
 * @var string
 */
define( 'WCSS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load Composer autoloader.
 *
 * Handles class autoloading for the WCSS namespace (via classmap),
 * Symfony VarDumper, and the helpers.php file that provides dd()/dump().
 *
 * @since 1.1.0
 */
$wcss_autoloader = WCSS_PLUGIN_DIR . 'vendor/autoload.php';

if ( file_exists( $wcss_autoloader ) ) {
	require_once $wcss_autoloader;
} else {
	// Composer not installed — show admin notice and bail.
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html__(
				'WC Semantic Search: Composer dependencies are not installed. Please run "composer install" in the plugin directory.',
				'wc-semantic-search'
			);
			echo '</p></div>';
		}
	);
	return;
}

unset( $wcss_autoloader );

/**
 * Run activation routines.
 *
 * @since 1.0.0
 *
 * @return void
 */
function wcss_activate() {
	WCSS\Activator::activate();
}

register_activation_hook( __FILE__, 'wcss_activate' );

/**
 * Run deactivation routines.
 *
 * @since 1.0.0
 *
 * @return void
 */
function wcss_deactivate() {
	WCSS\Deactivator::deactivate();
}

register_deactivation_hook( __FILE__, 'wcss_deactivate' );

/**
 * Initialize the plugin on plugins_loaded.
 *
 * @since 1.0.0
 *
 * @return void
 */
function wcss_init() {
	WCSS\Plugin::init();
}

add_action( 'plugins_loaded', 'wcss_init' );