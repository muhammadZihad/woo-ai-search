<?php
/**
 * Indexing service.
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
 * Class Indexing_Service
 *
 * Handles product indexing on save and delete. Uses Action Scheduler
 * for background processing to avoid blocking the admin UI.
 *
 * @since 1.0.0
 */
class Indexing_Service {

	/**
	 * The Action Scheduler group name.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const AS_GROUP = 'wcss';

	/**
	 * The number of products to process per bulk reindex batch.
	 *
	 * @since 1.0.0
	 * @var int
	 */
	private const BATCH_SIZE = 20;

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
	 * The product text builder instance.
	 *
	 * @since 1.0.0
	 * @var Product_Text_Builder
	 */
	private $text_builder;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Embedding_Service        $embedding_service The embedding service.
	 * @param Vector_Storage_Interface $storage           The vector storage backend.
	 * @param Product_Text_Builder     $text_builder      The product text builder.
	 */
	public function __construct(
		Embedding_Service $embedding_service,
		Vector_Storage_Interface $storage,
		Product_Text_Builder $text_builder
	) {
		$this->embedding_service = $embedding_service;
		$this->storage           = $storage;
		$this->text_builder      = $text_builder;
	}

	/**
	 * Register WordPress hooks for indexing.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'save_post_product', array( $this, 'schedule_index_product' ), 10, 1 );
		add_action( 'before_delete_post', array( $this, 'handle_delete_product' ), 10, 1 );

		// Action Scheduler callbacks.
		add_action( 'wcss_index_single_product', array( $this, 'index_product' ), 10, 1 );
		add_action( 'wcss_bulk_reindex', array( $this, 'bulk_reindex' ), 10, 1 );
	}

	/**
	 * Schedule a single product for background indexing.
	 *
	 * Hooked to save_post_product. Only schedules if the product is published.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id The post ID.
	 * @return void
	 */
	public function schedule_index_product( int $post_id ) {
		// Skip autosaves and revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		$post = get_post( $post_id );

		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			// If unpublished, remove from index.
			$this->storage->delete( $post_id );
			return;
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action(
				'wcss_index_single_product',
				array( $post_id ),
				self::AS_GROUP
			);
		} else {
			// Fallback: index synchronously if Action Scheduler is unavailable.
			$this->index_product( $post_id );
		}
	}

	/**
	 * Index a single product.
	 *
	 * Builds the product text, checks content hash to skip if unchanged,
	 * generates an embedding, and upserts it into storage.
	 *
	 * @since 1.0.0
	 *
	 * @param int $product_id The WooCommerce product ID.
	 * @return void
	 */
	public function index_product( int $product_id ) {
		try {
			$product = wc_get_product( $product_id );

			if ( ! $product instanceof \WC_Product ) {
				error_log( '[WC Semantic Search] Cannot load product #' . $product_id );
				return;
			}

			// Only index published products.
			if ( 'publish' !== get_post_status( $product_id ) ) {
				return;
			}

			$text = $this->text_builder->build( $product );
			$hash = $this->text_builder->build_hash( $text );

			// Skip if content hasn't changed.
			$existing_hash = $this->storage->get_content_hash( $product_id );

			if ( $hash === $existing_hash && ! empty( $existing_hash ) ) {
				return;
			}

			$embedding = $this->embedding_service->get_embedding( $text );

			if ( empty( $embedding ) ) {
				error_log( '[WC Semantic Search] Failed to generate embedding for product #' . $product_id );
				return;
			}

			$result = $this->storage->upsert( $product_id, $embedding, $hash );

			if ( ! $result ) {
				error_log( '[WC Semantic Search] Failed to upsert vector for product #' . $product_id );
			}
		} catch ( \Exception $e ) {
			error_log( '[WC Semantic Search] Indexing error for product #' . $product_id . ': ' . $e->getMessage() );
		}
	}

	/**
	 * Handle product deletion by removing its vector from storage.
	 *
	 * @since 1.0.0
	 *
	 * @param int $post_id The post ID being deleted.
	 * @return void
	 */
	public function handle_delete_product( int $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}

		$this->storage->delete( $post_id );
	}

	/**
	 * Bulk reindex products in batches.
	 *
	 * Queries published products in pages, scheduling each one for individual
	 * indexing via Action Scheduler. If more pages remain, schedules the next batch.
	 *
	 * @since 1.0.0
	 *
	 * @param int $page The current page number (1-based).
	 * @return void
	 */
	public function bulk_reindex( int $page ) {
		try {
			$products = wc_get_products(
				array(
					'status'  => 'publish',
					'limit'   => self::BATCH_SIZE,
					'page'    => $page,
					'return'  => 'ids',
					'orderby' => 'ID',
					'order'   => 'ASC',
				)
			);

			if ( empty( $products ) ) {
				return;
			}

			foreach ( $products as $product_id ) {
				if ( function_exists( 'as_enqueue_async_action' ) ) {
					as_enqueue_async_action(
						'wcss_index_single_product',
						array( $product_id ),
						self::AS_GROUP
					);
				} else {
					$this->index_product( $product_id );
				}
			}

			// If we got a full batch, there may be more products. Schedule next page.
			if ( count( $products ) >= self::BATCH_SIZE ) {
				$next_page = $page + 1;

				if ( function_exists( 'as_enqueue_async_action' ) ) {
					as_enqueue_async_action(
						'wcss_bulk_reindex',
						array( $next_page ),
						self::AS_GROUP
					);
				} else {
					$this->bulk_reindex( $next_page );
				}
			}
		} catch ( \Exception $e ) {
			error_log( '[WC Semantic Search] Bulk reindex error on page ' . $page . ': ' . $e->getMessage() );
		}
	}
}
