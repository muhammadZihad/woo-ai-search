<?php
/**
 * Pinecone vector storage implementation.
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
 * Class Pinecone_Storage
 *
 * Stores and searches embedding vectors using the Pinecone vector database.
 * Requires a Pinecone API key and an index URL.
 *
 * @since 1.0.0
 */
class Pinecone_Storage implements Vector_Storage_Interface {

	/**
	 * The Pinecone API key.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $api_key;

	/**
	 * The Pinecone index URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $index_url;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param string $api_key   The Pinecone API key.
	 * @param string $index_url The Pinecone index URL.
	 */
	public function __construct( string $api_key, string $index_url ) {
		$this->api_key   = $api_key;
		$this->index_url = untrailingslashit( $index_url );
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
		$body = wp_json_encode(
			array(
				'vectors' => array(
					array(
						'id'       => 'product_' . $product_id,
						'values'   => $embedding,
						'metadata' => array(
							'product_id'   => $product_id,
							'content_hash' => $content_hash,
						),
					),
				),
			)
		);

		$response = wp_remote_post(
			$this->index_url . '/vectors/upsert',
			array(
				'timeout' => 30,
				'headers' => array(
					'Api-Key'      => $this->api_key,
					'Content-Type' => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[WC Semantic Search] Pinecone upsert WP error: ' . $response->get_error_message() );
			return false;
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status_code ) {
			error_log(
				sprintf(
					'[WC Semantic Search] Pinecone upsert HTTP %d for product %d: %s',
					$status_code,
					$product_id,
					wp_remote_retrieve_body( $response )
				)
			);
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
		$body = wp_json_encode(
			array(
				'ids' => array( 'product_' . $product_id ),
			)
		);

		$response = wp_remote_post(
			$this->index_url . '/vectors/delete',
			array(
				'timeout' => 30,
				'headers' => array(
					'Api-Key'      => $this->api_key,
					'Content-Type' => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[WC Semantic Search] Pinecone delete error: ' . $response->get_error_message() );
			return false;
		}

		return 200 === wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Search for similar products by embedding vector.
	 *
	 * @since 1.0.0
	 *
	 * @param array $query_embedding Float array of the query embedding.
	 * @param int   $limit           Maximum number of results.
	 * @return array Array of associative arrays with 'product_id' and 'score' keys.
	 */
	public function search( array $query_embedding, int $limit = 10 ): array {
		$body = wp_json_encode(
			array(
				'vector'          => $query_embedding,
				'topK'            => $limit,
				'includeMetadata' => true,
			)
		);

		$response = wp_remote_post(
			$this->index_url . '/query',
			array(
				'timeout' => 30,
				'headers' => array(
					'Api-Key'      => $this->api_key,
					'Content-Type' => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			error_log( '[WC Semantic Search] Pinecone search error.' );
			return array();
		}

		$response_body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! isset( $response_body['matches'] ) || ! is_array( $response_body['matches'] ) ) {
			return array();
		}

		$results = array();

		foreach ( $response_body['matches'] as $match ) {
			if ( isset( $match['metadata']['product_id'], $match['score'] ) ) {
				$results[] = array(
					'product_id' => (int) $match['metadata']['product_id'],
					'score'      => (float) $match['score'],
				);
			}
		}

		return $results;
	}

	/**
	 * Remove all stored vectors.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True on success, false on failure.
	 */
	public function flush_all(): bool {
		$body = wp_json_encode(
			array(
				'deleteAll' => true,
			)
		);

		$response = wp_remote_post(
			$this->index_url . '/vectors/delete',
			array(
				'timeout' => 30,
				'headers' => array(
					'Api-Key'      => $this->api_key,
					'Content-Type' => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return 200 === wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Get the count of indexed product vectors.
	 *
	 * @since 1.0.0
	 *
	 * @return int The number of indexed products.
	 */
	public function get_indexed_count(): int {
		$response = wp_remote_get(
			$this->index_url . '/describe_index_stats',
			array(
				'timeout' => 15,
				'headers' => array(
					'Api-Key' => $this->api_key,
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return 0;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		return isset( $body['totalVectorCount'] ) ? (int) $body['totalVectorCount'] : 0;
	}

	/**
	 * Get the content hash for a product.
	 *
	 * Pinecone does not efficiently support single-record metadata lookup,
	 * so this method always returns an empty string to force re-indexing.
	 *
	 * @since 1.0.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return string Always returns empty string for Pinecone.
	 */
	public function get_content_hash( int $product_id ): string {
		return '';
	}

	/**
	 * Get a paginated list of all stored vectors.
	 *
	 * Not used for Pinecone — MySQL is the canonical source for migrations.
	 *
	 * @since 1.1.0
	 *
	 * @param int $page  The page number (1-based).
	 * @param int $limit The number of vectors per page.
	 * @return array Always returns empty array.
	 */
	public function get_all_vectors( int $page, int $limit = 50 ): array {
		return array();
	}
}
