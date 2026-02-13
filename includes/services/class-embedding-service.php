<?php
/**
 * Embedding service.
 *
 * @package WC_Semantic_Search\Services
 * @since   1.0.0
 */

namespace WCSS\Services;

use WCSS\Interfaces\Embedding_Provider_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Embedding_Service
 *
 * Thin orchestration layer between callers and the embedding provider.
 * Handles transient caching of embeddings to reduce API calls.
 *
 * @since 1.0.0
 */
class Embedding_Service {

	/**
	 * The cache TTL in seconds (1 hour).
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private const CACHE_TTL = HOUR_IN_SECONDS;

	/**
	 * The transient key prefix.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const CACHE_PREFIX = 'wcss_emb_';

	/**
	 * The embedding provider instance.
	 *
	 * @since 1.0.0
	 * @var Embedding_Provider_Interface
	 */
	private $provider;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Embedding_Provider_Interface $provider The embedding provider.
	 */
	public function __construct( Embedding_Provider_Interface $provider ) {
		$this->provider = $provider;
	}

	/**
	 * Get an embedding for the given text, using transient cache.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text The text to embed.
	 * @return array Float array of the embedding, or empty array on failure.
	 */
	public function get_embedding( string $text ): array {
		$cache_key = self::CACHE_PREFIX . md5( $text );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$embedding = $this->provider->generate_embedding( $text );

		if ( ! empty( $embedding ) ) {
			set_transient( $cache_key, $embedding, self::CACHE_TTL );
		}

		return $embedding;
	}

	/**
	 * Get the injected embedding provider.
	 *
	 * @since 1.0.0
	 *
	 * @return Embedding_Provider_Interface The provider instance.
	 */
	public function get_provider(): Embedding_Provider_Interface {
		return $this->provider;
	}
}
