<?php
/**
 * WooCommerce search override.
 *
 * @package WC_Semantic_Search
 * @since   1.0.0
 */

namespace WCSS;

use WCSS\Services\Search_Service;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Search_Override
 *
 * Hooks into WooCommerce's product query to replace the default keyword search
 * with hybrid semantic + keyword search results. Falls back gracefully to the
 * default WooCommerce search if semantic search fails or is not configured.
 *
 * @since 1.0.0
 */
class Search_Override {

	/**
	 * The search service instance.
	 *
	 * @since 1.0.0
	 * @var Search_Service
	 */
	private $search_service;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Search_Service $search_service The search service.
	 */
	public function __construct( Search_Service $search_service ) {
		$this->search_service = $search_service;
	}

	/**
	 * Register WordPress hooks for the search override.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'woocommerce_product_query', array( $this, 'override_product_search' ), 10, 2 );
	}

	/**
	 * Override the WooCommerce product search query with semantic results.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_Query $query The WP_Query instance for the product query.
	 * @param object    $wc_query The WC_Query instance.
	 * @return void
	 */
	public function override_product_search( \WP_Query $query, $wc_query ) {
		$search_term = $query->get( 's' );

		if ( empty( $search_term ) ) {
			return;
		}

		try {
			/**
			 * Filters the maximum number of semantic search results.
			 *
			 * @since 1.0.0
			 *
			 * @param int $limit The maximum number of results. Default 20.
			 */
			$limit = apply_filters( 'wcss_search_limit', 20 );

			$product_ids = $this->search_service->search( $search_term, $limit );

			if ( empty( $product_ids ) ) {
				// No semantic results — fall back to default WC search.
				return;
			}

			// Override query to use our ranked results.
			$query->set( 'post__in', $product_ids );
			$query->set( 'orderby', 'post__in' );

			// Remove the search parameter to prevent WordPress from applying
			// its own keyword matching on top of our curated results.
			$query->set( 's', '' );

		} catch ( \Exception $e ) {
			error_log( '[WC Semantic Search] Search override error: ' . $e->getMessage() );
			// Fall through to default WC search.
		}
	}
}
