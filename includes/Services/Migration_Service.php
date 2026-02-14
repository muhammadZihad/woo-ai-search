<?php
/**
 * Storage migration service.
 *
 * Handles paginated migration of vectors from MySQL (canonical) to a target
 * storage driver. Used when the user switches between storage backends.
 *
 * @package WC_Semantic_Search\Services
 * @since   1.1.0
 */

namespace WCSS\Services;

use WCSS\Storage\MySQL_Storage;
use WCSS\Interfaces\Vector_Storage_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Migration_Service
 *
 * Reads vectors from MySQL in batches and upserts them into the target
 * storage driver. No re-embedding is needed because vectors are preserved.
 *
 * @since 1.1.0
 */
class Migration_Service {

	/**
	 * Source storage (MySQL — canonical copy).
	 *
	 * @since 1.1.0
	 * @var MySQL_Storage
	 */
	private $source;

	/**
	 * Target storage (the new external driver).
	 *
	 * @since 1.1.0
	 * @var Vector_Storage_Interface
	 */
	private $target;

	/**
	 * Constructor.
	 *
	 * @since 1.1.0
	 *
	 * @param MySQL_Storage            $source The canonical MySQL storage to read from.
	 * @param Vector_Storage_Interface $target The storage driver to migrate data to.
	 */
	public function __construct( MySQL_Storage $source, Vector_Storage_Interface $target ) {
		$this->source = $source;
		$this->target = $target;
	}

	/**
	 * Migrate a single batch of vectors from source to target.
	 *
	 * @since 1.1.0
	 *
	 * @param int $page       The page number (1-based).
	 * @param int $batch_size The number of vectors to process per batch.
	 * @return array {
	 *     Migration batch result.
	 *
	 *     @type int  $migrated Number of vectors successfully migrated in this batch.
	 *     @type int  $errors   Number of vectors that failed to migrate in this batch.
	 *     @type bool $has_more Whether more batches remain.
	 * }
	 */
	public function migrate_batch( int $page, int $batch_size = 50 ): array {
		$vectors  = $this->source->get_all_vectors( $page, $batch_size );
		$migrated = 0;
		$errors   = 0;

		foreach ( $vectors as $vector ) {
			$result = $this->target->upsert(
				$vector['product_id'],
				$vector['embedding'],
				$vector['content_hash']
			);

			if ( $result ) {
				$migrated++;
			} else {
				$errors++;
				error_log(
					sprintf(
						'[WC Semantic Search] Migration: failed to upsert product %d to target storage.',
						$vector['product_id']
					)
				);
			}
		}

		// If we got fewer vectors than the batch size, there are no more pages.
		$has_more = count( $vectors ) >= $batch_size;

		return array(
			'migrated' => $migrated,
			'errors'   => $errors,
			'has_more' => $has_more,
		);
	}
}
