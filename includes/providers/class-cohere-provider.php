<?php
/**
 * Cohere embedding provider.
 *
 * @package WC_Semantic_Search\Providers
 * @since   1.0.0
 */

namespace WCSS\Providers;

use WCSS\Interfaces\Embedding_Provider_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Cohere_Provider
 *
 * Generates text embeddings using the Cohere Embed API v2.
 * Uses the embed-english-v3.0 model (1024 dimensions).
 *
 * @since 1.0.0
 */
class Cohere_Provider implements Embedding_Provider_Interface {

	/**
	 * The Cohere Embed API endpoint.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const API_URL = 'https://api.cohere.com/v2/embed';

	/**
	 * The embedding model to use.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const MODEL = 'embed-english-v3.0';

	/**
	 * The number of dimensions in the embedding vector.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private const DIMENSIONS = 1024;

	/**
	 * The API key for authenticating with Cohere.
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
	 * @param string $api_key The Cohere API key.
	 */
	public function __construct( string $api_key ) {
		$this->api_key = $api_key;
	}

	/**
	 * Generate an embedding vector for the given text.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text The text to embed.
	 * @return array Float array of embedding dimensions, or empty array on failure.
	 */
	public function generate_embedding( string $text ): array {
		$body = wp_json_encode(
			array(
				'model'           => self::MODEL,
				'texts'           => array( $text ),
				'input_type'      => 'search_document',
				'embedding_types' => array( 'float' ),
			)
		);

		if ( false === $body ) {
			error_log( '[WC Semantic Search] Cohere: Failed to encode request body.' );
			return array();
		}

		$response = wp_remote_post(
			self::API_URL,
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[WC Semantic Search] Cohere API error: ' . $response->get_error_message() );
			return array();
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status_code ) {
			error_log(
				'[WC Semantic Search] Cohere API returned HTTP ' . $status_code . ': '
				. wp_remote_retrieve_body( $response )
			);
			return array();
		}

		$response_body = json_decode( wp_remote_retrieve_body( $response ), true );

		if (
			! is_array( $response_body )
			|| ! isset( $response_body['embeddings']['float'][0] )
			|| ! is_array( $response_body['embeddings']['float'][0] )
		) {
			error_log( '[WC Semantic Search] Cohere: Unexpected response structure.' );
			return array();
		}

		return $response_body['embeddings']['float'][0];
	}

	/**
	 * Get the number of dimensions in the embedding vector.
	 *
	 * @since 1.0.0
	 *
	 * @return int The embedding dimension count.
	 */
	public function get_dimensions(): int {
		return self::DIMENSIONS;
	}

	/**
	 * Get the provider's human-readable name.
	 *
	 * @since 1.0.0
	 *
	 * @return string The provider name.
	 */
	public function get_provider_name(): string {
		return 'Cohere';
	}
}
