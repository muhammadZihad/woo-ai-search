<?php
/**
 * Plugin deactivator.
 *
 * @package WC_Semantic_Search
 * @since   1.0.0
 */

namespace WCSS;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Deactivator
 *
 * Handles plugin deactivation tasks such as unscheduling background actions.
 *
 * @since 1.0.0
 */
class Deactivator {

	/**
	 * Run deactivation routines.
	 *
	 * Unschedules all pending Action Scheduler actions in the wcss group.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'wcss_index_single_product', null, 'wcss' );
			as_unschedule_all_actions( 'wcss_bulk_reindex', null, 'wcss' );
		}
	}
}
