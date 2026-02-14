<?php
/**
 * Embedding provider interface.
 *
 * @package WC_Semantic_Search\Interfaces
 * @since   1.0.0
 */

namespace WCSS\Interfaces;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface Embedding_Provider_Interface
 *
 * Defines the contract for all embedding provider implementations.
 * Each provider must be able to generate embeddings, report its dimension
 * count, and identify itself by name.
 *
 * @since 1.0.0
 */
interface Embedding_Provider_Interface {

	/**
	 * Generate an embedding vector for the given text.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text The text to embed.
	 * @return array Float array of embedding dimensions, or empty array on failure.
	 */
	public function generate_embedding( string $text ): array;

	/**
	 * Get the number of dimensions in the embedding vector.
	 *
	 * @since 1.0.0
	 *
	 * @return int The embedding dimension count.
	 */
	public function get_dimensions(): int;

	/**
	 * Get the provider's human-readable name.
	 *
	 * @since 1.0.0
	 *
	 * @return string The provider name.
	 */
	public function get_provider_name(): string;
}
