<?php
/**
 * Google Gemini embedding provider.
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
 * Class Gemini_Provider
 *
 * Generates text embeddings using the Google Gemini Embedding API.
 * Uses the gemini-embedding-001 model (768 dimensions by default,
 * supports up to 3072 dimensions via outputDimensionality).
 *
 * @since 1.0.0
 */
class Gemini_Provider implements Embedding_Provider_Interface {

	/**
	 * The Gemini API base URL.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const API_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-001:embedContent';

	/**
	 * The embedding model identifier.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const MODEL = 'models/gemini-embedding-001';

	/**
	 * The number of dimensions in the embedding vector.
	 *
	 * Using 768 for efficiency. The model supports up to 3072 dimensions.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private const DIMENSIONS = 768;

	/**
	 * The API key for authenticating with Google.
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
	 * @param string $api_key The Gemini API key.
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
		$url = add_query_arg( 'key', $this->api_key, self::API_BASE_URL );

		$body = wp_json_encode(
			array(
				'model'                => self::MODEL,
				'content'              => array(
					'parts' => array(
						array( 'text' => $text ),
					),
				),
				'outputDimensionality' => self::DIMENSIONS,
			)
		);

		if ( false === $body ) {
			error_log( '[WC Semantic Search] Gemini: Failed to encode request body.' );
			return array();
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type' => 'application/json',
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			error_log( '[WC Semantic Search] Gemini API error: ' . $response->get_error_message() );
			return array();
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status_code ) {
			error_log(
				'[WC Semantic Search] Gemini API returned HTTP ' . $status_code . ': '
				. wp_remote_retrieve_body( $response )
			);
			return array();
		}

		$response_body = json_decode( wp_remote_retrieve_body( $response ), true );

		if (
			! is_array( $response_body )
			|| ! isset( $response_body['embedding']['values'] )
			|| ! is_array( $response_body['embedding']['values'] )
		) {
			error_log( '[WC Semantic Search] Gemini: Unexpected response structure.' );
			return array();
		}

		return $response_body['embedding']['values'];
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
		return 'Gemini';
	}
}
