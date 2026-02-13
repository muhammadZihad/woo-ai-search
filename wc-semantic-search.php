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
 * PSR-4-style autoloader for the WCSS namespace.
 *
 * Maps WCSS\ namespace to the includes/ directory. Class names are converted
 * from Capitalized_Words to hyphenated-lowercase with a class- prefix.
 * Interface files use an interface- prefix instead.
 *
 * @since 1.0.0
 *
 * @param string $class_name The fully-qualified class name.
 * @return void
 */
function wcss_autoloader( $class_name ) {
	$prefix     = 'WCSS\\';
	$base_dir   = WCSS_PLUGIN_DIR . 'includes/';
	$prefix_len = strlen( $prefix );

	if ( 0 !== strncmp( $prefix, $class_name, $prefix_len ) ) {
		return;
	}

	$relative_class = substr( $class_name, $prefix_len );
	$parts          = explode( '\\', $relative_class );
	$class_file     = array_pop( $parts );

	// Determine file prefix based on whether this is an interface.
	if ( substr( $class_file, -10 ) === '_Interface' ) {
		$file_prefix = 'interface-';
		// Strip the _Interface suffix since the file prefix already indicates the type.
		$class_file = substr( $class_file, 0, -10 );
	} else {
		$file_prefix = 'class-';
	}

	// Convert class name to file name: Capitalized_Words => capitalized-words.
	$file_name = $file_prefix . str_replace( '_', '-', strtolower( $class_file ) ) . '.php';

	// Build the subdirectory path from namespace parts.
	$sub_dir = '';
	if ( ! empty( $parts ) ) {
		$sub_dir = strtolower( implode( '/', $parts ) ) . '/';
	}

	$file = $base_dir . $sub_dir . $file_name;

	if ( file_exists( $file ) ) {
		require_once $file;
	}
}

spl_autoload_register( 'wcss_autoloader' );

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
