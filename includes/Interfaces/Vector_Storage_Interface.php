<?php
/**
 * Vector storage interface.
 *
 * @package WC_Semantic_Search\Interfaces
 * @since   1.0.0
 */

namespace WCSS\Interfaces;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface Vector_Storage_Interface
 *
 * Defines the contract for all vector storage backend implementations.
 * The storage layer is responsible only for persisting and querying vectors.
 * Embedding generation is handled separately by the embedding service.
 *
 * @since 1.0.0
 */
interface Vector_Storage_Interface {

	/**
	 * Insert or update a product's embedding vector.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $product_id   The WooCommerce product ID.
	 * @param array  $embedding    Float array of the embedding vector.
	 * @param string $content_hash MD5 hash of the product text content.
	 * @return bool True on success, false on failure.
	 */
	public function upsert( int $product_id, array $embedding, string $content_hash ): bool;

	/**
	 * Delete a product's embedding vector.
	 *
	 * @since 1.0.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete( int $product_id ): bool;

	/**
	 * Search for similar products by embedding vector.
	 *
	 * @since 1.0.0
	 *
	 * @param array $query_embedding Float array of the query embedding.
	 * @param int   $limit           Maximum number of results.
	 * @return array Array of associative arrays with 'product_id' and 'score' keys,
	 *               sorted by score descending.
	 */
	public function search( array $query_embedding, int $limit = 10 ): array;

	/**
	 * Remove all stored vectors.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True on success, false on failure.
	 */
	public function flush_all(): bool;

	/**
	 * Get the count of indexed product vectors.
	 *
	 * @since 1.0.0
	 *
	 * @return int The number of indexed products.
	 */
	public function get_indexed_count(): int;

	/**
	 * Get the content hash for a product, or empty string if not indexed.
	 *
	 * @since 1.0.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return string The content hash, or empty string.
	 */
	public function get_content_hash( int $product_id ): string;

	/**
	 * Get a paginated list of all stored vectors.
	 *
	 * Used for migrating data between storage backends. Each element is an
	 * associative array with keys: 'product_id' (int), 'embedding' (float[]),
	 * and 'content_hash' (string).
	 *
	 * @since 1.1.0
	 *
	 * @param int $page  The page number (1-based).
	 * @param int $limit The number of vectors per page.
	 * @return array Array of vector data arrays.
	 */
	public function get_all_vectors( int $page, int $limit = 50 ): array;
}
