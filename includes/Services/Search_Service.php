<?php
/**
 * Search service.
 *
 * @package WC_Semantic_Search\Services
 * @since   1.0.0
 */

namespace WCSS\Services;

use WCSS\Interfaces\Vector_Storage_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Search_Service
 *
 * Implements hybrid search combining semantic similarity with keyword relevance.
 * Final score = 0.7 * semantic_score + 0.3 * keyword_score.
 *
 * @since 1.0.0
 */
class Search_Service {

	/**
	 * Weight for semantic score in hybrid ranking.
	 *
	 * @since 1.0.0
	 * @var float
	 */
	private const SEMANTIC_WEIGHT = 0.7;

	/**
	 * Weight for keyword score in hybrid ranking.
	 *
	 * @since 1.0.0
	 * @var float
	 */
	private const KEYWORD_WEIGHT = 0.3;

	/**
	 * The embedding service instance.
	 *
	 * @since 1.0.0
	 * @var Embedding_Service
	 */
	private $embedding_service;

	/**
	 * The vector storage instance.
	 *
	 * @since 1.0.0
	 * @var Vector_Storage_Interface
	 */
	private $storage;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Embedding_Service        $embedding_service The embedding service.
	 * @param Vector_Storage_Interface $storage           The vector storage backend.
	 */
	public function __construct(
		Embedding_Service $embedding_service,
		Vector_Storage_Interface $storage
	) {
		$this->embedding_service = $embedding_service;
		$this->storage           = $storage;
	}

	/**
	 * Perform a hybrid semantic + keyword search.
	 *
	 * @since 1.0.0
	 *
	 * @param string $query The search query string.
	 * @param int    $limit Maximum number of results to return.
	 * @return array Array of product IDs sorted by hybrid score descending.
	 */
	public function search( string $query, int $limit = 10 ): array {
		$query = trim( $query );

		if ( empty( $query ) ) {
			return array();
		}

		// Get semantic results.
		$embedding = $this->embedding_service->get_embedding( $query );

		if ( empty( $embedding ) ) {
			return array();
		}

		$semantic_results = $this->storage->search( $embedding, $limit * 2 );

		if ( empty( $semantic_results ) ) {
			return array();
		}

		// Build semantic scores map.
		$semantic_scores = array();
		foreach ( $semantic_results as $result ) {
			$semantic_scores[ $result['product_id'] ] = (float) $result['score'];
		}

		// Get keyword results via WP_Query.
		$keyword_scores = $this->get_keyword_scores( $query, $limit * 2 );

		// Merge scores using hybrid formula.
		$all_product_ids = array_unique(
			array_merge(
				array_keys( $semantic_scores ),
				array_keys( $keyword_scores )
			)
		);

		$hybrid_scores = array();

		foreach ( $all_product_ids as $product_id ) {
			$sem_score = isset( $semantic_scores[ $product_id ] ) ? $semantic_scores[ $product_id ] : 0.0;
			$kw_score  = isset( $keyword_scores[ $product_id ] ) ? $keyword_scores[ $product_id ] : 0.0;

			$hybrid_scores[ $product_id ] = ( self::SEMANTIC_WEIGHT * $sem_score )
				+ ( self::KEYWORD_WEIGHT * $kw_score );
		}

		// Sort by hybrid score descending.
		arsort( $hybrid_scores );

		// Return top $limit product IDs.
		$sorted_ids = array_keys( $hybrid_scores );

		return array_slice( $sorted_ids, 0, $limit );
	}

	/**
	 * Get keyword relevance scores from a standard WP_Query search.
	 *
	 * Products are scored from 1.0 (first result) to near 0 based on their
	 * position in the default WordPress search results.
	 *
	 * @since 1.0.0
	 *
	 * @param string $query The search query.
	 * @param int    $limit Maximum number of results.
	 * @return array Associative array of product_id => score.
	 */
	private function get_keyword_scores( string $query, int $limit ): array {
		$args = array(
			's'              => $query,
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'fields'         => 'ids',
			'orderby'        => 'relevance',
			'order'          => 'DESC',
		);

		$wp_query = new \WP_Query( $args );
		$post_ids = $wp_query->posts;

		if ( empty( $post_ids ) ) {
			return array();
		}

		$scores = array();
		$total  = count( $post_ids );

		foreach ( $post_ids as $index => $product_id ) {
			// Normalize score: first result = 1.0, last = small positive value.
			$scores[ $product_id ] = 1.0 - ( $index / max( $total, 1 ) );
		}

		return $scores;
	}
}
