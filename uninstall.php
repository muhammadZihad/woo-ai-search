<?php
/**
 * Uninstall handler for WC Semantic Search.
 *
 * Fired when the plugin is deleted from the WordPress admin.
 * Removes all plugin data including the custom table, options, and transients.
 *
 * @package WC_Semantic_Search
 * @since   1.0.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	die;
}

global $wpdb;

// Drop the custom vectors table.
$table_name = $wpdb->prefix . 'wcss_vectors';
$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL

// Delete plugin options.
delete_option( 'wcss_settings' );
delete_option( 'wcss_db_version' );

// Delete all plugin transients.
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	WHERE option_name LIKE '\_transient\_wcss\_%'
	OR option_name LIKE '\_transient\_timeout\_wcss\_%'"
); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
