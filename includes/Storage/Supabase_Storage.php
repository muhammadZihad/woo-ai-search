<?php
/**
 * Supabase vector storage implementation.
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
 * Class Supabase_Storage
 *
 * Stores and searches embedding vectors using Supabase with pgvector.
 * Requires a Supabase project URL and API key.
 *
 * Expects a Supabase table named `wcss_vectors` with columns:
 * - id (int8, primary key)
 * - product_id (int8, unique)
 * - embedding (vector)
 * - content_hash (text)
 * - updated_at (timestamptz)
 *
 * And a Supabase RPC function `wcss_vector_search(query_embedding vector, match_count int)`
 * that returns product_id and similarity score.
 *
 * @since 1.0.0
 */
class Supabase_Storage implements Vector_Storage_Interface {

	/**
	 * The Supabase project URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $supabase_url;

	/**
	 * The Supabase API key (service role key recommended).
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $api_key;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param string $supabase_url The Supabase project URL.
	 * @param string $api_key      The Supabase API key.
	 */
	public function __construct( string $supabase_url, string $api_key ) {
		$this->supabase_url = untrailingslashit( $supabase_url );
		$this->api_key      = $api_key;
	}

	/**
	 * Get common request headers for Supabase REST API.
	 *
	 * @since 1.0.0
	 *
	 * @return array The headers array.
	 */
	private function get_headers(): array {
		return array(
			'apikey'        => $this->api_key,
			'Authorization' => 'Bearer ' . $this->api_key,
			'Content-Type'  => 'application/json',
			'Prefer'        => 'return=minimal',
		);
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
				'product_id'   => $product_id,
				'embedding'    => $embedding,
				'content_hash' => $content_hash,
				'updated_at'   => current_time( 'c' ),
			)
		);

		$response = wp_remote_post(
			$this->supabase_url . '/rest/v1/wcss_vectors',
			array(
				'timeout' => 30,
				'headers' => array_merge(
					$this->get_headers(),
					array(
						'Prefer' => 'resolution=merge-duplicates,return=minimal',
					)
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[WC Semantic Search] Supabase upsert error: ' . $response->get_error_message() );
			return false;
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		return ( 200 <= $status_code && 300 > $status_code );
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
		$response = wp_remote_request(
			$this->supabase_url . '/rest/v1/wcss_vectors?product_id=eq.' . $product_id,
			array(
				'method'  => 'DELETE',
				'timeout' => 15,
				'headers' => $this->get_headers(),
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[WC Semantic Search] Supabase delete error: ' . $response->get_error_message() );
			return false;
		}

		return 200 <= wp_remote_retrieve_response_code( $response )
			&& 300 > wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Search for similar products by embedding vector.
	 *
	 * Calls the wcss_vector_search RPC function in Supabase.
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
				'query_embedding' => $query_embedding,
				'match_count'     => $limit,
			)
		);

		$response = wp_remote_post(
			$this->supabase_url . '/rest/v1/rpc/wcss_vector_search',
			array(
				'timeout' => 30,
				'headers' => $this->get_headers(),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			error_log( '[WC Semantic Search] Supabase search error.' );
			return array();
		}

		$response_body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $response_body ) ) {
			return array();
		}

		$results = array();

		foreach ( $response_body as $row ) {
			if ( isset( $row['product_id'], $row['similarity'] ) ) {
				$results[] = array(
					'product_id' => (int) $row['product_id'],
					'score'      => (float) $row['similarity'],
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
		$response = wp_remote_request(
			$this->supabase_url . '/rest/v1/wcss_vectors?id=gt.0',
			array(
				'method'  => 'DELETE',
				'timeout' => 30,
				'headers' => $this->get_headers(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return 200 <= wp_remote_retrieve_response_code( $response )
			&& 300 > wp_remote_retrieve_response_code( $response );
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
			$this->supabase_url . '/rest/v1/wcss_vectors?select=count',
			array(
				'timeout' => 15,
				'headers' => array_merge(
					$this->get_headers(),
					array(
						'Prefer' => 'count=exact',
					)
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return 0;
		}

		$content_range = wp_remote_retrieve_header( $response, 'content-range' );

		if ( ! empty( $content_range ) && preg_match( '/\/(\d+)$/', $content_range, $matches ) ) {
			return (int) $matches[1];
		}

		return 0;
	}

	/**
	 * Get the content hash for a product.
	 *
	 * @since 1.0.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return string The content hash, or empty string.
	 */
	public function get_content_hash( int $product_id ): string {
		$response = wp_remote_get(
			$this->supabase_url . '/rest/v1/wcss_vectors?product_id=eq.' . $product_id . '&select=content_hash',
			array(
				'timeout' => 15,
				'headers' => $this->get_headers(),
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( is_array( $body ) && ! empty( $body[0]['content_hash'] ) ) {
			return (string) $body[0]['content_hash'];
		}

		return '';
	}

	/**
	 * Get a paginated list of all stored vectors.
	 *
	 * Not used for Supabase — MySQL is the canonical source for migrations.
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
