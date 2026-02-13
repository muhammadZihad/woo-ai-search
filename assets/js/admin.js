/**
 * WC Semantic Search - Admin JavaScript.
 *
 * Handles the reindex AJAX action and conditional field visibility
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
	 * Handle the reindex button click.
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

			$button.prop( 'disabled', true ).text( wcss_admin.reindexing );
			$spinner.addClass( 'is-active' );
			$message.html( '' );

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
					$button.prop( 'disabled', false ).text( wcss_admin.reindex_text );
					$spinner.removeClass( 'is-active' );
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

		$( '#wcss-embedding-provider' ).on( 'change', toggleProviderFields );
		$( '#wcss-vector-storage' ).on( 'change', toggleStorageFields );
	} );

} )( jQuery );
