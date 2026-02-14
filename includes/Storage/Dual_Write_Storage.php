<?php
/**
 * Dual-write vector storage decorator.
 *
 * Writes to both MySQL (canonical) and an external storage backend.
 * Searches delegate to the external driver for performance, with MySQL fallback.
 *
 * @package WC_Semantic_Search\Storage
 * @since   1.1.0
 */

namespace WCSS\Storage;

use WCSS\Interfaces\Vector_Storage_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Dual_Write_Storage
 *
 * Decorator implementing Vector_Storage_Interface that writes to both
 * a primary MySQL storage and a secondary external storage backend.
 * The primary (MySQL) is always the canonical data source.
 *
 * @since 1.1.0
 */
class Dual_Write_Storage implements Vector_Storage_Interface {

	/**
	 * Primary storage (MySQL — canonical copy).
	 *
	 * @since 1.1.0
	 * @var MySQL_Storage
	 */
	private $primary;

	/**
	 * Secondary storage (external driver: Pinecone, Supabase, etc.).
	 *
	 * @since 1.1.0
	 * @var Vector_Storage_Interface
	 */
	private $secondary;

	/**
	 * Constructor.
	 *
	 * @since 1.1.0
	 *
	 * @param MySQL_Storage            $primary   The canonical MySQL storage.
	 * @param Vector_Storage_Interface $secondary The external storage backend.
	 */
	public function __construct( MySQL_Storage $primary, Vector_Storage_Interface $secondary ) {
		$this->primary   = $primary;
		$this->secondary = $secondary;
	}

	/**
	 * Insert or update a product's embedding vector in both backends.
	 *
	 * MySQL (primary) is written first. If the external write fails,
	 * a warning is logged but the operation is still considered successful
	 * because the canonical copy was persisted.
	 *
	 * @since 1.1.0
	 *
	 * @param int    $product_id   The WooCommerce product ID.
	 * @param array  $embedding    Float array of the embedding vector.
	 * @param string $content_hash MD5 hash of the product text content.
	 * @return bool True if primary write succeeds, false on primary failure.
	 */
	public function upsert( int $product_id, array $embedding, string $content_hash ): bool {
		$primary_result = $this->primary->upsert( $product_id, $embedding, $content_hash );

		if ( ! $primary_result ) {
			return false;
		}

		$secondary_result = $this->secondary->upsert( $product_id, $embedding, $content_hash );

		if ( ! $secondary_result ) {
			error_log(
				sprintf(
					'[WC Semantic Search] Dual-write: secondary storage failed for product %d. MySQL copy is intact.',
					$product_id
				)
			);
		}

		return true;
	}

	/**
	 * Delete a product's embedding vector from both backends.
	 *
	 * Deletes from primary first, then secondary. Secondary failure is logged
	 * but does not cause the overall operation to fail.
	 *
	 * @since 1.1.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return bool True if primary delete succeeds, false on primary failure.
	 */
	public function delete( int $product_id ): bool {
		$primary_result = $this->primary->delete( $product_id );

		$secondary_result = $this->secondary->delete( $product_id );

		if ( ! $secondary_result ) {
			error_log(
				sprintf(
					'[WC Semantic Search] Dual-write: secondary delete failed for product %d.',
					$product_id
				)
			);
		}

		return $primary_result;
	}

	/**
	 * Search for similar products by embedding vector.
	 *
	 * Delegates to the secondary (external) driver for performance.
	 * Falls back to MySQL if the secondary returns no results.
	 *
	 * @since 1.1.0
	 *
	 * @param array $query_embedding Float array of the query embedding.
	 * @param int   $limit           Maximum number of results.
	 * @return array Array of associative arrays with 'product_id' and 'score' keys.
	 */
	public function search( array $query_embedding, int $limit = 10 ): array {
		$results = $this->secondary->search( $query_embedding, $limit );

		if ( ! empty( $results ) ) {
			return $results;
		}

		// Fallback to MySQL if external returned no results.
		return $this->primary->search( $query_embedding, $limit );
	}

	/**
	 * Remove all stored vectors from both backends.
	 *
	 * @since 1.1.0
	 *
	 * @return bool True if primary flush succeeds.
	 */
	public function flush_all(): bool {
		$primary_result = $this->primary->flush_all();

		$secondary_result = $this->secondary->flush_all();

		if ( ! $secondary_result ) {
			error_log( '[WC Semantic Search] Dual-write: secondary flush_all failed.' );
		}

		return $primary_result;
	}

	/**
	 * Get the count of indexed product vectors.
	 *
	 * Reads from MySQL (canonical source).
	 *
	 * @since 1.1.0
	 *
	 * @return int The number of indexed products.
	 */
	public function get_indexed_count(): int {
		return $this->primary->get_indexed_count();
	}

	/**
	 * Get the content hash for a product.
	 *
	 * Reads from MySQL (canonical source).
	 *
	 * @since 1.1.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return string The content hash, or empty string.
	 */
	public function get_content_hash( int $product_id ): string {
		return $this->primary->get_content_hash( $product_id );
	}

	/**
	 * Get a paginated list of all stored vectors.
	 *
	 * Reads from MySQL (canonical source).
	 *
	 * @since 1.1.0
	 *
	 * @param int $page  The page number (1-based).
	 * @param int $limit The number of vectors per page.
	 * @return array Array of vector data arrays.
	 */
	public function get_all_vectors( int $page, int $limit = 50 ): array {
		return $this->primary->get_all_vectors( $page, $limit );
	}

	/**
	 * Get the primary (MySQL) storage instance.
	 *
	 * Useful for migration operations that need direct access to MySQL.
	 *
	 * @since 1.1.0
	 *
	 * @return MySQL_Storage The primary MySQL storage.
	 */
	public function get_primary(): MySQL_Storage {
		return $this->primary;
	}

	/**
	 * Get the secondary (external) storage instance.
	 *
	 * @since 1.1.0
	 *
	 * @return Vector_Storage_Interface The secondary external storage.
	 */
	public function get_secondary(): Vector_Storage_Interface {
		return $this->secondary;
	}
}
