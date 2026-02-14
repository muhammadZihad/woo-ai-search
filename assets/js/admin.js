/**
 * WC Semantic Search - Admin JavaScript.
 *
 * Handles the reindex AJAX actions and conditional field visibility
 * on the plugin settings page.
 *
 * @package WC_Semantic_Search
 * @since   1.0.0
 */

/* global jQuery, wcss_admin */
( function( $ ) {
	'use strict';

	/**
	 * Toggle provider-specific API key fields based on selected provider.
	 *
	 * @since 1.0.0
	 */
	function toggleProviderFields() {
		var provider = $( '#wcss-embedding-provider' ).val();

		$( '.wcss-provider-row' ).hide();

		if ( provider ) {
			$( '.wcss-provider-' + provider ).show();
		}
	}

	/**
	 * Toggle storage-specific configuration fields based on selected backend.
	 *
	 * @since 1.0.0
	 */
	function toggleStorageFields() {
		var storage = $( '#wcss-vector-storage' ).val();

		$( '.wcss-storage-row' ).hide();

		if ( 'mysql' !== storage && storage ) {
			$( '.wcss-storage-' + storage ).show();
		}
	}

	/**
	 * Disable or enable both reindex buttons.
	 *
	 * @since 1.1.0
	 *
	 * @param {boolean} disabled Whether to disable the buttons.
	 */
	function setButtonsDisabled( disabled ) {
		$( '#wcss-reindex-btn, #wcss-reindex-now-btn' ).prop( 'disabled', disabled );
	}

	/**
	 * Handle the background reindex button click.
	 *
	 * @since 1.0.0
	 */
	function handleReindex() {
		$( '#wcss-reindex-btn' ).on( 'click', function( e ) {
			e.preventDefault();

			if ( ! confirm( wcss_admin.reindex_confirm ) ) {
				return;
			}

			var $button  = $( this );
			var $spinner = $( '#wcss-reindex-spinner' );
			var $message = $( '#wcss-reindex-message' );

			setButtonsDisabled( true );
			$button.text( wcss_admin.reindexing );
			$spinner.addClass( 'is-active' );
			$message.html( '' );
			$( '#wcss-reindex-progress' ).hide();

			$.ajax( {
				url:      wcss_admin.ajax_url,
				type:     'POST',
				dataType: 'json',
				data:     {
					action: 'wcss_reindex',
					nonce:  wcss_admin.nonce
				},
				success: function( response ) {
					if ( response.success ) {
						$message.html(
							'<div class="notice notice-success inline"><p>' +
							response.data.message +
							'</p></div>'
						);
					} else {
						$message.html(
							'<div class="notice notice-error inline"><p>' +
							response.data.message +
							'</p></div>'
						);
					}
				},
				error: function() {
					$message.html(
						'<div class="notice notice-error inline"><p>' +
						'An unexpected error occurred. Please try again.' +
						'</p></div>'
					);
				},
				complete: function() {
					setButtonsDisabled( false );
					$button.text( wcss_admin.reindex_text );
					$spinner.removeClass( 'is-active' );
				}
			} );
		} );
	}

	/**
	 * Handle the synchronous "Reindex Now" button click.
	 *
	 * Sends batched AJAX requests, processing a few products per call,
	 * and displays a progress bar with live status updates including
	 * error counts and details.
	 *
	 * @since 1.1.0
	 */
	function handleReindexNow() {
		$( '#wcss-reindex-now-btn' ).on( 'click', function( e ) {
			e.preventDefault();

			if ( ! confirm( wcss_admin.reindex_now_confirm ) ) {
				return;
			}

			var $button   = $( this );
			var $spinner  = $( '#wcss-reindex-spinner' );
			var $message  = $( '#wcss-reindex-message' );
			var $progress = $( '#wcss-reindex-progress' );
			var $fill     = $( '#wcss-progress-fill' );
			var $text     = $( '#wcss-progress-text' );

			setButtonsDisabled( true );
			$button.text( wcss_admin.reindexing_now );
			$spinner.addClass( 'is-active' );
			$message.html( '' );
			$progress.show();
			$fill.css( 'width', '0%' ).removeClass( 'wcss-progress-bar__fill--error' );
			$text.text( '' );

			processBatch( 1, 0, 0, 0 );

			/**
			 * Process a single batch and recurse until done.
			 *
			 * @param {number} page              The batch page number (1-based).
			 * @param {number} cumulativeIndexed  Running total of successfully indexed.
			 * @param {number} cumulativeSkipped  Running total of skipped (unchanged).
			 * @param {number} cumulativeErrors   Running total of errors.
			 */
			function processBatch( page, cumulativeIndexed, cumulativeSkipped, cumulativeErrors ) {
				$.ajax( {
					url:      wcss_admin.ajax_url,
					type:     'POST',
					dataType: 'json',
					data:     {
						action:             'wcss_reindex_now',
						nonce:              wcss_admin.nonce,
						page:               page,
						cumulative_indexed: cumulativeIndexed,
						cumulative_skipped: cumulativeSkipped,
						cumulative_errors:  cumulativeErrors
					},
					success: function( response ) {
						if ( ! response.success ) {
							// Hard failure — abort entirely.
							$fill.css( 'width', '100%' ).addClass( 'wcss-progress-bar__fill--error' );
							$message.html(
								'<div class="notice notice-error inline"><p><strong>' +
								response.data.message +
								'</strong></p></div>'
							);
							finishReindex();
							return;
						}

						var data    = response.data;
						var percent = data.total > 0
							? Math.round( ( data.items_done / data.total ) * 100 )
							: 100;

						$fill.css( 'width', percent + '%' );
						$text.text( data.message );

						if ( data.done ) {
							$fill.css( 'width', '100%' );

							// Choose notice type based on results.
							var noticeType = 'success';
							if ( data.cumulative_errors > 0 && data.cumulative_indexed === 0 ) {
								noticeType = 'error';
								$fill.addClass( 'wcss-progress-bar__fill--error' );
							} else if ( data.cumulative_errors > 0 ) {
								noticeType = 'warning';
								$fill.addClass( 'wcss-progress-bar__fill--warning' );
							}

							var html = '<div class="notice notice-' + noticeType + ' inline"><p>' +
								data.message + '</p>';

							// Show first error detail if any errors occurred.
							if ( data.cumulative_errors > 0 && data.first_error ) {
								html += '<p><em>' + data.first_error + '</em></p>';
							}

							html += '</div>';
							$message.html( html );
							finishReindex();
						} else {
							// Process the next batch, forwarding cumulative counters.
							processBatch(
								data.next_page,
								data.cumulative_indexed,
								data.cumulative_skipped,
								data.cumulative_errors
							);
						}
					},
					error: function( jqXHR, textStatus ) {
						$fill.css( 'width', '100%' ).addClass( 'wcss-progress-bar__fill--error' );
						$message.html(
							'<div class="notice notice-error inline"><p>' +
							'An unexpected error occurred during indexing (' + textStatus + '). ' +
							'Some products may not have been indexed. Check your server error logs.' +
							'</p></div>'
						);
						finishReindex();
					}
				} );
			}

			/**
			 * Reset UI state after reindex completes or fails.
			 */
			function finishReindex() {
				setButtonsDisabled( false );
				$button.text( wcss_admin.reindex_now_text );
				$spinner.removeClass( 'is-active' );
			}
		} );
	}

	/**
	 * Handle the "Migrate Now" button click in the migration notice.
	 *
	 * Sends batched AJAX requests to migrate vectors from MySQL to the
	 * new storage backend, with a progress bar and status updates.
	 *
	 * @since 1.1.0
	 */
	function handleMigrateNow() {
		$( '#wcss-migrate-now-btn' ).on( 'click', function( e ) {
			e.preventDefault();

			if ( ! confirm( wcss_admin.migrate_confirm ) ) {
				return;
			}

			var $button   = $( this );
			var $dismiss  = $( '#wcss-dismiss-migration-btn' );
			var $spinner  = $( '#wcss-migrate-spinner' );
			var $message  = $( '#wcss-migrate-message' );
			var $progress = $( '#wcss-migrate-progress' );
			var $fill     = $( '#wcss-migrate-progress-fill' );
			var $text     = $( '#wcss-migrate-progress-text' );

			$button.prop( 'disabled', true ).text( wcss_admin.migrating );
			$dismiss.prop( 'disabled', true );
			$spinner.addClass( 'is-active' );
			$message.html( '' );
			$progress.show();
			$fill.css( 'width', '0%' )
				.removeClass( 'wcss-progress-bar__fill--error wcss-progress-bar__fill--warning' );
			$text.text( '' );

			processMigrateBatch( 1, 0, 0 );

			/**
			 * Process a single migration batch and recurse until done.
			 *
			 * @param {number} page               The batch page number (1-based).
			 * @param {number} cumulativeMigrated  Running total of migrated vectors.
			 * @param {number} cumulativeErrors    Running total of errors.
			 */
			function processMigrateBatch( page, cumulativeMigrated, cumulativeErrors ) {
				$.ajax( {
					url:      wcss_admin.ajax_url,
					type:     'POST',
					dataType: 'json',
					data:     {
						action:              'wcss_migrate_storage',
						nonce:               wcss_admin.nonce,
						page:                page,
						cumulative_migrated: cumulativeMigrated,
						cumulative_errors:   cumulativeErrors
					},
					success: function( response ) {
						if ( ! response.success ) {
							$fill.css( 'width', '100%' ).addClass( 'wcss-progress-bar__fill--error' );
							$message.html(
								'<div class="notice notice-error inline"><p><strong>' +
								response.data.message +
								'</strong></p></div>'
							);
							finishMigrate();
							return;
						}

						var data    = response.data;
						var percent = data.total > 0
							? Math.round( ( data.items_done / data.total ) * 100 )
							: 100;

						$fill.css( 'width', percent + '%' );
						$text.text( data.message );

						if ( data.done ) {
							$fill.css( 'width', '100%' );

							var noticeType = 'success';
							if ( data.cumulative_errors > 0 && data.cumulative_migrated === 0 ) {
								noticeType = 'error';
								$fill.addClass( 'wcss-progress-bar__fill--error' );
							} else if ( data.cumulative_errors > 0 ) {
								noticeType = 'warning';
								$fill.addClass( 'wcss-progress-bar__fill--warning' );
							}

							$message.html(
								'<div class="notice notice-' + noticeType + ' inline"><p>' +
								data.message +
								'</p></div>'
							);
							finishMigrate();

							// Hide the migration notice after successful completion.
							if ( data.cumulative_errors === 0 ) {
								setTimeout( function() {
									$( '#wcss-migration-notice' ).fadeOut( 400 );
								}, 3000 );
							}
						} else {
							processMigrateBatch(
								data.next_page,
								data.cumulative_migrated,
								data.cumulative_errors
							);
						}
					},
					error: function( jqXHR, textStatus ) {
						$fill.css( 'width', '100%' ).addClass( 'wcss-progress-bar__fill--error' );
						$message.html(
							'<div class="notice notice-error inline"><p>' +
							'An unexpected error occurred during migration (' + textStatus + '). ' +
							'Check your server error logs.' +
							'</p></div>'
						);
						finishMigrate();
					}
				} );
			}

			/**
			 * Reset UI state after migration completes or fails.
			 */
			function finishMigrate() {
				$button.prop( 'disabled', false ).text( wcss_admin.migrate_text );
				$dismiss.prop( 'disabled', false );
				$spinner.removeClass( 'is-active' );
			}
		} );
	}

	/**
	 * Handle the "Dismiss" button click in the migration notice.
	 *
	 * @since 1.1.0
	 */
	function handleDismissMigration() {
		$( '#wcss-dismiss-migration-btn' ).on( 'click', function( e ) {
			e.preventDefault();

			var $notice = $( '#wcss-migration-notice' );

			$.ajax( {
				url:      wcss_admin.ajax_url,
				type:     'POST',
				dataType: 'json',
				data:     {
					action: 'wcss_dismiss_migration',
					nonce:  wcss_admin.nonce
				},
				success: function() {
					$notice.fadeOut( 400 );
				}
			} );
		} );
	}

	/**
	 * Initialize on document ready.
	 */
	$( document ).ready( function() {
		toggleProviderFields();
		toggleStorageFields();
		handleReindex();
		handleReindexNow();
		handleMigrateNow();
		handleDismissMigration();

		$( '#wcss-embedding-provider' ).on( 'change', toggleProviderFields );
		$( '#wcss-vector-storage' ).on( 'change', toggleStorageFields );
	} );

} )( jQuery );
