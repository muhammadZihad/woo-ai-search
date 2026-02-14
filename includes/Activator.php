<?php
/**
 * Plugin activator.
 *
 * @package WC_Semantic_Search
 * @since   1.0.0
 */

namespace WCSS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Activator
 *
 * Handles plugin activation tasks such as creating the custom database table.
 *
 * @since 1.0.0
 */
class Activator {

	/**
	 * Run activation routines.
	 *
	 * Creates the wcss_vectors database table and stores the DB version option.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		update_option( 'wcss_db_version', WCSS_VERSION );
	}

	/**
	 * Create the custom database table for vector storage.
	 *
	 * Uses dbDelta() for safe table creation and future schema migrations.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		$table_name      = $wpdb->prefix . 'wcss_vectors';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			product_id bigint(20) unsigned NOT NULL,
			embedding longtext NOT NULL,
			content_hash varchar(32) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY product_id (product_id),
			KEY updated_at (updated_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
