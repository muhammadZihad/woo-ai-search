<?php
/**
 * MySQL vector storage implementation.
 *
 * @package WC_Semantic_Search\Storage
 * @since   1.0.0
 */

namespace WCSS\Storage;

use WCSS\Interfaces\Vector_Storage_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class MySQL_Storage
 *
 * Stores embedding vectors in a custom WordPress database table.
 * Cosine similarity is computed in PHP, making this suitable for
 * small-to-medium product catalogs (up to ~5,000 products).
 *
 * @since 1.0.0
 */
class MySQL_Storage implements Vector_Storage_Interface {

	/**
	 * WordPress database access object.
	 *
	 * @since 1.0.0
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param \wpdb $wpdb WordPress database access object.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * Get the full table name with prefix.
	 *
	 * @since 1.0.0
	 *
	 * @return string The table name.
	 */
	private function get_table_name(): string {
		return $this->wpdb->prefix . 'wcss_vectors';
	}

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
	public function upsert( int $product_id, array $embedding, string $content_hash ): bool {
		$table          = $this->get_table_name();
		$embedding_json = wp_json_encode( $embedding );

		if ( false === $embedding_json ) {
			error_log( '[WC Semantic Search] Failed to JSON-encode embedding for product ' . $product_id );
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $this->wpdb->query(
			$this->wpdb->prepare(
				"INSERT INTO {$table} ( product_id, embedding, content_hash, updated_at )
				VALUES ( %d, %s, %s, %s )
				ON DUPLICATE KEY UPDATE
					embedding = VALUES( embedding ),
					content_hash = VALUES( content_hash ),
					updated_at = VALUES( updated_at )",
				$product_id,
				$embedding_json,
				$content_hash,
				current_time( 'mysql', true )
			)
		);

		if ( false === $result ) {
			error_log( '[WC Semantic Search] DB error on upsert: ' . $this->wpdb->last_error );
			return false;
		}

		return true;
	}

	/**
	 * Delete a product's embedding vector.
	 *
	 * @since 1.0.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete( int $product_id ): bool {
		$table = $this->get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $this->wpdb->delete(
			$table,
			array( 'product_id' => $product_id ),
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Search for similar products by embedding vector.
	 *
	 * Fetches all stored vectors and computes cosine similarity in PHP.
	 *
	 * @since 1.0.0
	 *
	 * @param array $query_embedding Float array of the query embedding.
	 * @param int   $limit           Maximum number of results.
	 * @return array Array of associative arrays with 'product_id' and 'score' keys,
	 *               sorted by score descending.
	 */
	public function search( array $query_embedding, int $limit = 10 ): array {
		$table = $this->get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$rows = $this->wpdb->get_results(
			"SELECT product_id, embedding FROM {$table}",
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$results = array();

		foreach ( $rows as $row ) {
			$stored_embedding = json_decode( $row['embedding'], true );

			if ( ! is_array( $stored_embedding ) || empty( $stored_embedding ) ) {
				continue;
			}

			$score = $this->compute_cosine_similarity( $query_embedding, $stored_embedding );

			$results[] = array(
				'product_id' => (int) $row['product_id'],
				'score'      => $score,
			);
		}

		// Sort by score descending.
		usort(
			$results,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		return array_slice( $results, 0, $limit );
	}

	/**
	 * Remove all stored vectors.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True on success, false on failure.
	 */
	public function flush_all(): bool {
		$table = $this->get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $this->wpdb->query( "TRUNCATE TABLE {$table}" );

		return false !== $result;
	}

	/**
	 * Get the count of indexed product vectors.
	 *
	 * @since 1.0.0
	 *
	 * @return int The number of indexed products.
	 */
	public function get_indexed_count(): int {
		$table = $this->get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$count = $this->wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		return (int) $count;
	}

	/**
	 * Get the content hash for a product, or empty string if not indexed.
	 *
	 * @since 1.0.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return string The content hash, or empty string.
	 */
	public function get_content_hash( int $product_id ): string {
		$table = $this->get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$hash = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT content_hash FROM {$table} WHERE product_id = %d",
				$product_id
			)
		);

		return is_string( $hash ) ? $hash : '';
	}

	/**
	 * Get a paginated list of all stored vectors.
	 *
	 * @since 1.1.0
	 *
	 * @param int $page  The page number (1-based).
	 * @param int $limit The number of vectors per page.
	 * @return array Array of vector data arrays with 'product_id', 'embedding', 'content_hash'.
	 */
	public function get_all_vectors( int $page, int $limit = 50 ): array {
		$table  = $this->get_table_name();
		$offset = ( $page - 1 ) * $limit;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT product_id, embedding, content_hash FROM {$table} ORDER BY id ASC LIMIT %d OFFSET %d",
				$limit,
				$offset
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$vectors = array();

		foreach ( $rows as $row ) {
			$embedding = json_decode( $row['embedding'], true );

			if ( ! is_array( $embedding ) || empty( $embedding ) ) {
				continue;
			}

			$vectors[] = array(
				'product_id'   => (int) $row['product_id'],
				'embedding'    => $embedding,
				'content_hash' => (string) $row['content_hash'],
			);
		}

		return $vectors;
	}

	/**
	 * Compute the cosine similarity between two vectors.
	 *
	 * Cosine similarity = (A . B) / (||A|| * ||B||)
	 * Returns a value between -1 and 1, where 1 means identical direction.
	 *
	 * @since 1.0.0
	 *
	 * @param array $vector_a First embedding vector (float array).
	 * @param array $vector_b Second embedding vector (float array).
	 * @return float The cosine similarity score.
	 */
	private function compute_cosine_similarity( array $vector_a, array $vector_b ): float {
		$dot_product = 0.0;
		$magnitude_a = 0.0;
		$magnitude_b = 0.0;
		$length      = min( count( $vector_a ), count( $vector_b ) );

		for ( $i = 0; $i < $length; $i++ ) {
			$a = (float) $vector_a[ $i ];
			$b = (float) $vector_b[ $i ];

			$dot_product += $a * $b;
			$magnitude_a += $a * $a;
			$magnitude_b += $b * $b;
		}

		$magnitude_a = sqrt( $magnitude_a );
		$magnitude_b = sqrt( $magnitude_b );

		if ( 0.0 === $magnitude_a || 0.0 === $magnitude_b ) {
			return 0.0;
		}

		return $dot_product / ( $magnitude_a * $magnitude_b );
	}
}
