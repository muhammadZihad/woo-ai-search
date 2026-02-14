<?php
/**
 * Main plugin orchestrator.
 *
 * @package WC_Semantic_Search
 * @since   1.0.0
 */

namespace WCSS;

use WCSS\Interfaces\Embedding_Provider_Interface;
use WCSS\Interfaces\Vector_Storage_Interface;
use WCSS\Providers\OpenAI_Provider;
use WCSS\Providers\Gemini_Provider;
use WCSS\Providers\Cohere_Provider;
use WCSS\Storage\MySQL_Storage;
use WCSS\Storage\Dual_Write_Storage;
use WCSS\Services\Embedding_Service;
use WCSS\Services\Product_Text_Builder;
use WCSS\Services\Indexing_Service;
use WCSS\Services\Search_Service;
use WCSS\Admin\Settings_Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Plugin
 *
 * Acts as a simple dependency injection container. Reads plugin settings,
 * instantiates the correct provider and storage implementations, wires up
 * services, and registers all WordPress hooks.
 *
 * @since 1.0.0
 */
class Plugin {

	/**
	 * Plugin settings array.
	 *
	 * @since 1.0.0
	 * @var array
	 */
	private static $settings = array();

	/**
	 * The embedding provider instance.
	 *
	 * @since 1.0.0
	 * @var Embedding_Provider_Interface|null
	 */
	private static $provider = null;

	/**
	 * The vector storage instance.
	 *
	 * @since 1.0.0
	 * @var Vector_Storage_Interface|null
	 */
	private static $storage = null;

	/**
	 * Initialize the plugin.
	 *
	 * Reads settings, builds the dependency graph, and registers hooks.
	 * Called on the plugins_loaded action.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function init() {
		self::$settings = self::get_settings();

		// Build dependencies.
		self::$storage  = self::build_storage();
		self::$provider = self::build_provider();

		// Only wire services if we have a configured provider.
		$embedding_service = null;

		if ( self::$provider instanceof Embedding_Provider_Interface ) {
			$embedding_service = new Embedding_Service( self::$provider );

			$text_builder    = new Product_Text_Builder();
			$indexing_service = new Indexing_Service( $embedding_service, self::$storage, $text_builder );
			$indexing_service->register_hooks();

			$search_service  = new Search_Service( $embedding_service, self::$storage );
			$search_override = new Search_Override( $search_service );
			$search_override->register_hooks();
		}

		// Admin settings page — always loaded in admin context.
		if ( is_admin() ) {
			$settings_page = new Settings_Page( self::$storage );
			$settings_page->register_hooks();
		}
	}

	/**
	 * Retrieve plugin settings with defaults.
	 *
	 * @since 1.0.0
	 *
	 * @return array The plugin settings.
	 */
	public static function get_settings() {
		$defaults = array(
			'embedding_provider' => '',
			'openai_api_key'     => '',
			'gemini_api_key'     => '',
			'cohere_api_key'     => '',
			'vector_storage'     => 'mysql',
			'pinecone_api_key'   => '',
			'pinecone_index_url' => '',
			'supabase_url'       => '',
			'supabase_api_key'   => '',
		);

		$settings = get_option( 'wcss_settings', array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, $defaults );
	}

	/**
	 * Build the embedding provider based on plugin settings.
	 *
	 * @since 1.0.0
	 *
	 * @return Embedding_Provider_Interface|null The provider instance or null if not configured.
	 */
	private static function build_provider() {
		$provider_slug = self::$settings['embedding_provider'];

		switch ( $provider_slug ) {
			case 'openai':
				$api_key = self::$settings['openai_api_key'];
				if ( ! empty( $api_key ) ) {
					return new OpenAI_Provider( $api_key );
				}
				break;

			case 'gemini':
				$api_key = self::$settings['gemini_api_key'];
				if ( ! empty( $api_key ) ) {
					return new Gemini_Provider( $api_key );
				}
				break;

			case 'cohere':
				$api_key = self::$settings['cohere_api_key'];
				if ( ! empty( $api_key ) ) {
					return new Cohere_Provider( $api_key );
				}
				break;
		}

		return null;
	}

	/**
	 * Build the vector storage backend based on plugin settings.
	 *
	 * When an external driver is configured, wraps it in Dual_Write_Storage
	 * so that MySQL always holds a canonical copy of all vectors.
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Uses Dual_Write_Storage for external drivers.
	 *
	 * @return Vector_Storage_Interface The storage instance.
	 */
	private static function build_storage() {
		$mysql    = self::build_mysql_storage();
		$external = self::build_external_storage();

		if ( $external ) {
			return new Dual_Write_Storage( $mysql, $external );
		}

		return $mysql;
	}

	/**
	 * Build the canonical MySQL storage instance.
	 *
	 * @since 1.1.0
	 *
	 * @return MySQL_Storage The MySQL storage instance.
	 */
	public static function build_mysql_storage() {
		global $wpdb;
		return new MySQL_Storage( $wpdb );
	}

	/**
	 * Build an external storage driver based on current settings, or null.
	 *
	 * @since 1.1.0
	 *
	 * @return Vector_Storage_Interface|null The external storage, or null if not configured / using MySQL.
	 */
	public static function build_external_storage() {
		$settings     = self::$settings ?: self::get_settings();
		$storage_slug = $settings['vector_storage'];

		return self::build_storage_from_slug( $storage_slug, $settings );
	}

	/**
	 * Build a specific storage driver from its slug.
	 *
	 * Returns a non-MySQL storage instance for external drivers, or null if
	 * the slug is 'mysql' or the required credentials are missing.
	 *
	 * @since 1.1.0
	 *
	 * @param string $slug     The storage driver slug (mysql, pinecone, supabase).
	 * @param array  $settings Optional settings array; defaults to current plugin settings.
	 * @return Vector_Storage_Interface|null The storage instance, or null.
	 */
	public static function build_storage_from_slug( string $slug, array $settings = array() ) {
		if ( empty( $settings ) ) {
			$settings = self::$settings ?: self::get_settings();
		}

		switch ( $slug ) {
			case 'pinecone':
				$api_key   = $settings['pinecone_api_key'] ?? '';
				$index_url = $settings['pinecone_index_url'] ?? '';
				if ( ! empty( $api_key ) && ! empty( $index_url ) ) {
					return new \WCSS\Storage\Pinecone_Storage( $api_key, $index_url );
				}
				break;

			case 'supabase':
				$url     = $settings['supabase_url'] ?? '';
				$api_key = $settings['supabase_api_key'] ?? '';
				if ( ! empty( $url ) && ! empty( $api_key ) ) {
					return new \WCSS\Storage\Supabase_Storage( $url, $api_key );
				}
				break;
		}

		return null;
	}
}
