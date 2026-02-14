<?php
/**
 * Admin settings page.
 *
 * @package WC_Semantic_Search\Admin
 * @since   1.0.0
 */

namespace WCSS\Admin;

use WCSS\Interfaces\Vector_Storage_Interface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Settings_Page
 *
 * Renders the plugin settings page under WooCommerce menu using the
 * WordPress Settings API. Handles settings registration, sanitization,
 * and the reindex AJAX action.
 *
 * @since 1.0.0
 */
class Settings_Page {

	/**
	 * The settings page slug.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const PAGE_SLUG = 'wcss-settings';

	/**
	 * The option group for Settings API.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const OPTION_GROUP = 'wcss_settings_group';

	/**
	 * The option name in wp_options table.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private const OPTION_NAME = 'wcss_settings';

	/**
	 * The vector storage instance for displaying index status.
	 *
	 * @since 1.0.0
	 * @var Vector_Storage_Interface
	 */
	private $storage;

	/**
	 * The hook suffix returned by add_submenu_page.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Vector_Storage_Interface $storage The vector storage backend.
	 */
	public function __construct( Vector_Storage_Interface $storage ) {
		$this->storage = $storage;
	}

	/**
	 * Register WordPress hooks for the settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_ajax_wcss_reindex', array( $this, 'ajax_reindex' ) );
		add_action( 'wp_ajax_wcss_reindex_now', array( $this, 'ajax_reindex_now' ) );
		add_action( 'wp_ajax_wcss_migrate_storage', array( $this, 'ajax_migrate_storage' ) );
		add_action( 'wp_ajax_wcss_dismiss_migration', array( $this, 'ajax_dismiss_migration' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'display_admin_notices' ) );
	}

	/**
	 * Add submenu page under WooCommerce.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function add_menu_page() {
		$this->hook_suffix = add_submenu_page(
			'woocommerce',
			__( 'Semantic Search', 'wc-semantic-search' ),
			__( 'Semantic Search', 'wc-semantic-search' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings, sections, and fields using the Settings API.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);

		// Embedding Provider section.
		add_settings_section(
			'wcss_embedding_section',
			__( 'Embedding Provider', 'wc-semantic-search' ),
			array( $this, 'render_embedding_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'embedding_provider',
			__( 'Provider', 'wc-semantic-search' ),
			array( $this, 'render_provider_field' ),
			self::PAGE_SLUG,
			'wcss_embedding_section'
		);

		add_settings_field(
			'openai_api_key',
			__( 'OpenAI API Key', 'wc-semantic-search' ),
			array( $this, 'render_openai_key_field' ),
			self::PAGE_SLUG,
			'wcss_embedding_section',
			array( 'class' => 'wcss-provider-row wcss-provider-openai' )
		);

		add_settings_field(
			'gemini_api_key',
			__( 'Gemini API Key', 'wc-semantic-search' ),
			array( $this, 'render_gemini_key_field' ),
			self::PAGE_SLUG,
			'wcss_embedding_section',
			array( 'class' => 'wcss-provider-row wcss-provider-gemini' )
		);

		add_settings_field(
			'cohere_api_key',
			__( 'Cohere API Key', 'wc-semantic-search' ),
			array( $this, 'render_cohere_key_field' ),
			self::PAGE_SLUG,
			'wcss_embedding_section',
			array( 'class' => 'wcss-provider-row wcss-provider-cohere' )
		);

		// Vector Storage section.
		add_settings_section(
			'wcss_storage_section',
			__( 'Vector Storage', 'wc-semantic-search' ),
			array( $this, 'render_storage_section' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'vector_storage',
			__( 'Storage Backend', 'wc-semantic-search' ),
			array( $this, 'render_storage_field' ),
			self::PAGE_SLUG,
			'wcss_storage_section'
		);

		add_settings_field(
			'pinecone_api_key',
			__( 'Pinecone API Key', 'wc-semantic-search' ),
			array( $this, 'render_pinecone_key_field' ),
			self::PAGE_SLUG,
			'wcss_storage_section',
			array( 'class' => 'wcss-storage-row wcss-storage-pinecone' )
		);

		add_settings_field(
			'pinecone_index_url',
			__( 'Pinecone Index URL', 'wc-semantic-search' ),
			array( $this, 'render_pinecone_url_field' ),
			self::PAGE_SLUG,
			'wcss_storage_section',
			array( 'class' => 'wcss-storage-row wcss-storage-pinecone' )
		);

		add_settings_field(
			'supabase_url',
			__( 'Supabase Project URL', 'wc-semantic-search' ),
			array( $this, 'render_supabase_url_field' ),
			self::PAGE_SLUG,
			'wcss_storage_section',
			array( 'class' => 'wcss-storage-row wcss-storage-supabase' )
		);

		add_settings_field(
			'supabase_api_key',
			__( 'Supabase API Key', 'wc-semantic-search' ),
			array( $this, 'render_supabase_key_field' ),
			self::PAGE_SLUG,
			'wcss_storage_section',
			array( 'class' => 'wcss-storage-row wcss-storage-supabase' )
		);
	}

	/**
	 * Sanitize and validate settings input.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input The raw settings input.
	 * @return array The sanitized settings.
	 */
	public function sanitize_settings( $input ) {
		$sanitized = array();
		$old       = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $old ) ) {
			$old = array();
		}

		$sanitized['embedding_provider'] = isset( $input['embedding_provider'] )
			? sanitize_key( $input['embedding_provider'] )
			: '';

		$sanitized['openai_api_key'] = isset( $input['openai_api_key'] )
			? sanitize_text_field( $input['openai_api_key'] )
			: '';

		$sanitized['gemini_api_key'] = isset( $input['gemini_api_key'] )
			? sanitize_text_field( $input['gemini_api_key'] )
			: '';

		$sanitized['cohere_api_key'] = isset( $input['cohere_api_key'] )
			? sanitize_text_field( $input['cohere_api_key'] )
			: '';

		$sanitized['vector_storage'] = isset( $input['vector_storage'] )
			? sanitize_key( $input['vector_storage'] )
			: 'mysql';

		$sanitized['pinecone_api_key'] = isset( $input['pinecone_api_key'] )
			? sanitize_text_field( $input['pinecone_api_key'] )
			: '';

		$sanitized['pinecone_index_url'] = isset( $input['pinecone_index_url'] )
			? esc_url_raw( $input['pinecone_index_url'] )
			: '';

		$sanitized['supabase_url'] = isset( $input['supabase_url'] )
			? esc_url_raw( $input['supabase_url'] )
			: '';

		$sanitized['supabase_api_key'] = isset( $input['supabase_api_key'] )
			? sanitize_text_field( $input['supabase_api_key'] )
			: '';

		// Detect provider change and set reindex notice.
		$old_provider = isset( $old['embedding_provider'] ) ? $old['embedding_provider'] : '';
		$provider_changed = (
			! empty( $sanitized['embedding_provider'] )
			&& $sanitized['embedding_provider'] !== $old_provider
			&& ! empty( $old_provider )
		);

		if ( $provider_changed ) {
			set_transient( 'wcss_reindex_notice', true, DAY_IN_SECONDS );
			// Clear any pending migration — old vectors have wrong dimensions now.
			delete_transient( 'wcss_storage_migration_pending' );
		}

		// Detect storage backend change and set migration transient.
		$old_storage = isset( $old['vector_storage'] ) ? $old['vector_storage'] : 'mysql';
		$new_storage = $sanitized['vector_storage'];

		if ( $new_storage !== $old_storage && ! empty( $old_storage ) ) {
			if ( $provider_changed ) {
				// Provider also changed — vectors are incompatible, need full reindex instead of migration.
				delete_transient( 'wcss_storage_migration_pending' );
			} elseif ( 'mysql' === $new_storage ) {
				// Switching back to MySQL — no migration needed, MySQL already has all data.
				delete_transient( 'wcss_storage_migration_pending' );
				set_transient( 'wcss_storage_switch_mysql_notice', true, DAY_IN_SECONDS );
			} else {
				// Switching to an external driver — need to migrate from MySQL.
				set_transient(
					'wcss_storage_migration_pending',
					array(
						'from' => $old_storage,
						'to'   => $new_storage,
					),
					DAY_IN_SECONDS
				);
			}
		}

		return $sanitized;
	}

	/**
	 * Render the main settings page.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$indexed_count = $this->storage->get_indexed_count();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button( __( 'Save Settings', 'wc-semantic-search' ) );
				?>
			</form>

			<hr>

			<div class="wcss-index-status">
				<h2><?php esc_html_e( 'Index Status', 'wc-semantic-search' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: %d: number of indexed products. */
						esc_html__( 'Products indexed: %d', 'wc-semantic-search' ),
						$indexed_count
					);
					?>
				</p>
				<div class="wcss-reindex-buttons">
					<button type="button" id="wcss-reindex-btn" class="button button-secondary">
						<?php esc_html_e( 'Reindex in Background', 'wc-semantic-search' ); ?>
					</button>
					<button type="button" id="wcss-reindex-now-btn" class="button button-primary">
						<?php esc_html_e( 'Reindex Now', 'wc-semantic-search' ); ?>
					</button>
					<span id="wcss-reindex-spinner" class="spinner" style="float: none;"></span>
				</div>
				<div id="wcss-reindex-progress" style="display: none;">
					<div class="wcss-progress-bar">
						<div class="wcss-progress-bar__fill" id="wcss-progress-fill"></div>
					</div>
					<p class="wcss-progress-text" id="wcss-progress-text"></p>
				</div>
				<div id="wcss-reindex-message"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render the embedding provider section description.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_embedding_section() {
		echo '<p>' . esc_html__(
			'Select an embedding provider and enter the corresponding API key.',
			'wc-semantic-search'
		) . '</p>';
	}

	/**
	 * Render the vector storage section description.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_storage_section() {
		echo '<p>' . esc_html__(
			'Select a vector storage backend. MySQL works out of the box. External services require configuration.',
			'wc-semantic-search'
		) . '</p>';
	}

	/**
	 * Render the embedding provider dropdown field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_provider_field() {
		$settings = get_option( self::OPTION_NAME, array() );
		$current  = isset( $settings['embedding_provider'] ) ? $settings['embedding_provider'] : '';

		$providers = array(
			''       => __( '-- Select Provider --', 'wc-semantic-search' ),
			'openai' => __( 'OpenAI', 'wc-semantic-search' ),
			'gemini' => __( 'Gemini', 'wc-semantic-search' ),
			'cohere' => __( 'Cohere', 'wc-semantic-search' ),
		);

		echo '<select name="' . esc_attr( self::OPTION_NAME ) . '[embedding_provider]" id="wcss-embedding-provider">';
		foreach ( $providers as $value => $label ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $value ),
				selected( $current, $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Render the OpenAI API key field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_openai_key_field() {
		$this->render_text_field( 'openai_api_key', 'password' );
	}

	/**
	 * Render the Gemini API key field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_gemini_key_field() {
		$this->render_text_field( 'gemini_api_key', 'password' );
	}

	/**
	 * Render the Cohere API key field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_cohere_key_field() {
		$this->render_text_field( 'cohere_api_key', 'password' );
	}

	/**
	 * Render the vector storage dropdown field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_storage_field() {
		$settings = get_option( self::OPTION_NAME, array() );
		$current  = isset( $settings['vector_storage'] ) ? $settings['vector_storage'] : 'mysql';

		$backends = array(
			'mysql'    => __( 'MySQL (Default)', 'wc-semantic-search' ),
			'pinecone' => __( 'Pinecone', 'wc-semantic-search' ),
			'supabase' => __( 'Supabase', 'wc-semantic-search' ),
		);

		echo '<select name="' . esc_attr( self::OPTION_NAME ) . '[vector_storage]" id="wcss-vector-storage">';
		foreach ( $backends as $value => $label ) {
			printf(
				'<option value="%s" %s>%s</option>',
				esc_attr( $value ),
				selected( $current, $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Render the Pinecone API key field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_pinecone_key_field() {
		$this->render_text_field( 'pinecone_api_key', 'password' );
	}

	/**
	 * Render the Pinecone index URL field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_pinecone_url_field() {
		$this->render_text_field( 'pinecone_index_url', 'url' );
	}

	/**
	 * Render the Supabase project URL field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_supabase_url_field() {
		$this->render_text_field( 'supabase_url', 'url' );
	}

	/**
	 * Render the Supabase API key field.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_supabase_key_field() {
		$this->render_text_field( 'supabase_api_key', 'password' );
	}

	/**
	 * Render a text/password/url input field.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field_key The settings field key.
	 * @param string $type      The input type (text, password, url).
	 * @return void
	 */
	private function render_text_field( string $field_key, string $type = 'text' ) {
		$settings = get_option( self::OPTION_NAME, array() );
		$value    = isset( $settings[ $field_key ] ) ? $settings[ $field_key ] : '';

		printf(
			'<input type="%s" name="%s[%s]" value="%s" class="regular-text" autocomplete="off" />',
			esc_attr( $type ),
			esc_attr( self::OPTION_NAME ),
			esc_attr( $field_key ),
			esc_attr( $value )
		);
	}

	/**
	 * Handle the AJAX reindex request.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function ajax_reindex() {
		check_ajax_referer( 'wcss_reindex_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wc-semantic-search' ) )
			);
		}

		// Check if an embedding provider is configured.
		$settings = get_option( self::OPTION_NAME, array() );

		if ( empty( $settings['embedding_provider'] ) ) {
			wp_send_json_error(
				array( 'message' => esc_html__( 'Please select an embedding provider first.', 'wc-semantic-search' ) )
			);
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( 'wcss_bulk_reindex', array( 1 ), 'wcss' );
			wp_send_json_success(
				array( 'message' => esc_html__( 'Reindexing has been scheduled. Products will be indexed in the background.', 'wc-semantic-search' ) )
			);
		} else {
			wp_send_json_error(
				array( 'message' => esc_html__( 'Action Scheduler is not available. Please ensure WooCommerce is active.', 'wc-semantic-search' ) )
			);
		}
	}

	/**
	 * Handle the synchronous AJAX reindex request.
	 *
	 * Processes a single batch of products per request and returns progress
	 * data so the JS client can call back for the next batch until complete.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function ajax_reindex_now() {
		check_ajax_referer( 'wcss_reindex_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wc-semantic-search' ) )
			);
		}

		$settings = get_option( self::OPTION_NAME, array() );

		if ( empty( $settings['embedding_provider'] ) ) {
			wp_send_json_error(
				array( 'message' => esc_html__( 'Please select an embedding provider first.', 'wc-semantic-search' ) )
			);
		}

		$page       = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$batch_size = 5;

		// Carry forward cumulative counters from previous batches.
		$cumulative_indexed = isset( $_POST['cumulative_indexed'] ) ? absint( $_POST['cumulative_indexed'] ) : 0;
		$cumulative_skipped = isset( $_POST['cumulative_skipped'] ) ? absint( $_POST['cumulative_skipped'] ) : 0;
		$cumulative_errors  = isset( $_POST['cumulative_errors'] ) ? absint( $_POST['cumulative_errors'] ) : 0;

		// Get total published products for progress calculation.
		$total_products = (int) wp_count_posts( 'product' )->publish;

		$product_ids = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => $batch_size,
				'page'    => $page,
				'return'  => 'ids',
				'orderby' => 'ID',
				'order'   => 'ASC',
			)
		);

		if ( empty( $product_ids ) ) {
			wp_send_json_success(
				$this->build_reindex_response( true, $page, 0, $total_products, $cumulative_indexed, $cumulative_skipped, $cumulative_errors, '' )
			);
		}

		// Build dependencies for synchronous indexing.
		$plugin_settings = \WCSS\Plugin::get_settings();
		$provider        = $this->build_provider_from_settings( $plugin_settings );

		if ( ! $provider ) {
			wp_send_json_error(
				array( 'message' => esc_html__( 'Failed to initialize embedding provider. Check your API key.', 'wc-semantic-search' ) )
			);
		}

		$embedding_service = new \WCSS\Services\Embedding_Service( $provider );
		$text_builder      = new \WCSS\Services\Product_Text_Builder();

		$batch_indexed = 0;
		$batch_skipped = 0;
		$batch_errors  = 0;
		$first_error   = '';

		foreach ( $product_ids as $product_id ) {
			try {
				$product = wc_get_product( $product_id );

				if ( ! $product instanceof \WC_Product ) {
					++$batch_errors;
					if ( empty( $first_error ) ) {
						$first_error = 'Product #' . $product_id . ' could not be loaded.';
					}
					continue;
				}

				$text = $text_builder->build( $product );
				$hash = $text_builder->build_hash( $text );

				// Skip if content hasn't changed.
				$existing_hash = $this->storage->get_content_hash( $product_id );

				if ( $hash === $existing_hash && ! empty( $existing_hash ) ) {
					++$batch_skipped;
					continue;
				}

				$embedding = $embedding_service->get_embedding( $text );

				if ( empty( $embedding ) ) {
					++$batch_errors;
					if ( empty( $first_error ) ) {
						$first_error = 'Embedding generation failed for product #' . $product_id
							. ' (' . esc_html( $product->get_name() ) . ').'
							. ' The API may have returned an error — check that your API key is valid and has credits.';
					}
					continue;
				}

				$result = $this->storage->upsert( $product_id, $embedding, $hash );

				if ( $result ) {
					++$batch_indexed;
				} else {
					++$batch_errors;
					if ( empty( $first_error ) ) {
						$first_error = 'Database upsert failed for product #' . $product_id . '. Check error logs for details.';
					}
				}
			} catch ( \Exception $e ) {
				error_log( '[WC Semantic Search] Sync reindex error for product #' . $product_id . ': ' . $e->getMessage() );
				++$batch_errors;
				if ( empty( $first_error ) ) {
					$first_error = 'Exception for product #' . $product_id . ': ' . $e->getMessage();
				}
			}
		}

		// Update cumulative counters.
		$cumulative_indexed += $batch_indexed;
		$cumulative_skipped += $batch_skipped;
		$cumulative_errors  += $batch_errors;

		$has_more = count( $product_ids ) >= $batch_size;

		// If the entire first batch failed on embeddings, abort early with a clear error.
		if ( 1 === $page && 0 === $batch_indexed && 0 === $batch_skipped && $batch_errors > 0 ) {
			wp_send_json_error(
				array(
					'message'     => sprintf(
						/* translators: 1: number of failed products, 2: error details. */
						esc_html__( 'All %1$d products in the first batch failed. Error: %2$s', 'wc-semantic-search' ),
						$batch_errors,
						esc_html( $first_error )
					),
					'first_error' => esc_html( $first_error ),
				)
			);
		}

		wp_send_json_success(
			$this->build_reindex_response(
				! $has_more,
				$page,
				count( $product_ids ),
				$total_products,
				$cumulative_indexed,
				$cumulative_skipped,
				$cumulative_errors,
				$first_error
			)
		);
	}

	/**
	 * Build the JSON response array for a reindex batch.
	 *
	 * @since 1.1.0
	 *
	 * @param bool   $done               Whether all batches are complete.
	 * @param int    $page               Current page number.
	 * @param int    $batch_count         Number of products in this batch.
	 * @param int    $total_products      Total published products.
	 * @param int    $cumulative_indexed  Total successfully indexed so far.
	 * @param int    $cumulative_skipped  Total skipped (unchanged) so far.
	 * @param int    $cumulative_errors   Total errors so far.
	 * @param string $first_error         The first error message encountered, if any.
	 * @return array The response data array.
	 */
	private function build_reindex_response(
		bool $done,
		int $page,
		int $batch_count,
		int $total_products,
		int $cumulative_indexed,
		int $cumulative_skipped,
		int $cumulative_errors,
		string $first_error
	): array {
		$batch_size = 5;
		$items_done = min( ( ( $page - 1 ) * $batch_size ) + $batch_count, $total_products );

		if ( $done ) {
			if ( $cumulative_errors > 0 && 0 === $cumulative_indexed ) {
				$message = sprintf(
					/* translators: 1: error count, 2: error detail. */
					esc_html__( 'Reindexing finished with errors. 0 products indexed, %1$d failed. First error: %2$s', 'wc-semantic-search' ),
					$cumulative_errors,
					esc_html( $first_error )
				);
			} elseif ( $cumulative_errors > 0 ) {
				$message = sprintf(
					/* translators: 1: indexed count, 2: skipped count, 3: error count. */
					esc_html__( 'Reindexing complete. %1$d indexed, %2$d unchanged (skipped), %3$d failed.', 'wc-semantic-search' ),
					$cumulative_indexed,
					$cumulative_skipped,
					$cumulative_errors
				);
			} else {
				$message = sprintf(
					/* translators: 1: indexed count, 2: skipped count. */
					esc_html__( 'Reindexing complete! %1$d indexed, %2$d unchanged (skipped).', 'wc-semantic-search' ),
					$cumulative_indexed,
					$cumulative_skipped
				);
			}
		} else {
			$message = sprintf(
				/* translators: 1: progress count, 2: total, 3: indexed so far, 4: error count so far. */
				esc_html__( 'Processing %1$d of %2$d products... (%3$d indexed, %4$d errors)', 'wc-semantic-search' ),
				$items_done,
				$total_products,
				$cumulative_indexed,
				$cumulative_errors
			);
		}

		return array(
			'done'               => $done,
			'next_page'          => $page + 1,
			'items_done'         => $items_done,
			'total'              => $total_products,
			'cumulative_indexed' => $cumulative_indexed,
			'cumulative_skipped' => $cumulative_skipped,
			'cumulative_errors'  => $cumulative_errors,
			'first_error'        => esc_html( $first_error ),
			'message'            => $message,
		);
	}

	/**
	 * Build an embedding provider instance from settings.
	 *
	 * Used by the synchronous reindex handler to create a provider
	 * without depending on the Plugin class's static state.
	 *
	 * @since 1.1.0
	 *
	 * @param array $settings The plugin settings array.
	 * @return \WCSS\Interfaces\Embedding_Provider_Interface|null The provider or null.
	 */
	private function build_provider_from_settings( array $settings ) {
		$provider_slug = isset( $settings['embedding_provider'] ) ? $settings['embedding_provider'] : '';

		switch ( $provider_slug ) {
			case 'openai':
				$api_key = isset( $settings['openai_api_key'] ) ? $settings['openai_api_key'] : '';
				if ( ! empty( $api_key ) ) {
					return new \WCSS\Providers\OpenAI_Provider( $api_key );
				}
				break;

			case 'gemini':
				$api_key = isset( $settings['gemini_api_key'] ) ? $settings['gemini_api_key'] : '';
				if ( ! empty( $api_key ) ) {
					return new \WCSS\Providers\Gemini_Provider( $api_key );
				}
				break;

			case 'cohere':
				$api_key = isset( $settings['cohere_api_key'] ) ? $settings['cohere_api_key'] : '';
				if ( ! empty( $api_key ) ) {
					return new \WCSS\Providers\Cohere_Provider( $api_key );
				}
				break;
		}

		return null;
	}

	/**
	 * Enqueue admin CSS and JS on the settings page only.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook ) {
		if ( $hook !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'wcss-admin',
			WCSS_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			WCSS_VERSION
		);

		wp_enqueue_script(
			'wcss-admin',
			WCSS_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			WCSS_VERSION,
			true
		);

		wp_localize_script(
			'wcss-admin',
			'wcss_admin',
			array(
				'ajax_url'             => admin_url( 'admin-ajax.php' ),
				'nonce'                => wp_create_nonce( 'wcss_reindex_nonce' ),
				'reindex_confirm'      => esc_html__( 'Are you sure you want to reindex all products? This will use API credits.', 'wc-semantic-search' ),
				'reindex_now_confirm'  => esc_html__( 'This will reindex all products synchronously right now. The page will be busy until complete. Continue?', 'wc-semantic-search' ),
				'reindexing'           => esc_html__( 'Scheduling...', 'wc-semantic-search' ),
				'reindex_text'         => esc_html__( 'Reindex in Background', 'wc-semantic-search' ),
				'reindex_now_text'     => esc_html__( 'Reindex Now', 'wc-semantic-search' ),
				'reindexing_now'       => esc_html__( 'Indexing...', 'wc-semantic-search' ),
				'migrate_confirm'      => esc_html__( 'This will copy all vectors from MySQL to the new storage backend. Continue?', 'wc-semantic-search' ),
				'migrating'            => esc_html__( 'Migrating...', 'wc-semantic-search' ),
				'migrate_text'         => esc_html__( 'Migrate Now', 'wc-semantic-search' ),
			)
		);
	}

	/**
	 * Display admin notices (e.g., reindex notice after provider change).
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Added migration and MySQL switch notices.
	 *
	 * @return void
	 */
	public function display_admin_notices() {
		// Reindex notice (provider changed).
		if ( get_transient( 'wcss_reindex_notice' ) ) {
			echo '<div class="notice notice-warning is-dismissible">';
			echo '<p>';
			echo esc_html__(
				'WC Semantic Search: Embedding provider has changed. Please reindex all products for search to work correctly.',
				'wc-semantic-search'
			);
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ) . '">';
			echo esc_html__( 'Go to settings', 'wc-semantic-search' );
			echo '</a>';
			echo '</p>';
			echo '</div>';
			delete_transient( 'wcss_reindex_notice' );
		}

		// MySQL switch notice (no migration needed).
		if ( get_transient( 'wcss_storage_switch_mysql_notice' ) ) {
			echo '<div class="notice notice-success is-dismissible">';
			echo '<p>';
			echo esc_html__(
				'WC Semantic Search: Storage switched to MySQL. No migration needed — MySQL already has all your vector data.',
				'wc-semantic-search'
			);
			echo '</p>';
			echo '</div>';
			delete_transient( 'wcss_storage_switch_mysql_notice' );
		}

		// Migration notice (storage changed to an external driver).
		$migration = get_transient( 'wcss_storage_migration_pending' );

		if ( is_array( $migration ) && ! empty( $migration['to'] ) ) {
			$storage_labels = array(
				'mysql'    => __( 'MySQL', 'wc-semantic-search' ),
				'pinecone' => __( 'Pinecone', 'wc-semantic-search' ),
				'supabase' => __( 'Supabase', 'wc-semantic-search' ),
			);

			$target_label = isset( $storage_labels[ $migration['to'] ] )
				? $storage_labels[ $migration['to'] ]
				: esc_html( $migration['to'] );

			echo '<div class="notice notice-info wcss-migration-notice" id="wcss-migration-notice">';
			echo '<p>';
			printf(
				/* translators: %s: name of the new storage backend. */
				esc_html__( 'WC Semantic Search: Storage changed to %s. Migrate existing vectors to the new backend?', 'wc-semantic-search' ),
				'<strong>' . esc_html( $target_label ) . '</strong>'
			);
			echo '</p>';
			echo '<p>';
			echo '<button type="button" id="wcss-migrate-now-btn" class="button button-primary">';
			echo esc_html__( 'Migrate Now', 'wc-semantic-search' );
			echo '</button>';
			echo ' <button type="button" id="wcss-dismiss-migration-btn" class="button button-secondary">';
			echo esc_html__( 'Dismiss', 'wc-semantic-search' );
			echo '</button>';
			echo ' <span id="wcss-migrate-spinner" class="spinner" style="float: none;"></span>';
			echo '</p>';
			echo '<div id="wcss-migrate-progress" style="display: none;">';
			echo '<div class="wcss-progress-bar">';
			echo '<div class="wcss-progress-bar__fill" id="wcss-migrate-progress-fill"></div>';
			echo '</div>';
			echo '<p class="wcss-progress-text" id="wcss-migrate-progress-text"></p>';
			echo '</div>';
			echo '<div id="wcss-migrate-message"></div>';
			echo '</div>';
		}
	}

	/**
	 * Handle the AJAX storage migration request.
	 *
	 * Processes a single batch of vectors per request and returns progress
	 * data so the JS client can call back for the next batch until complete.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function ajax_migrate_storage() {
		check_ajax_referer( 'wcss_reindex_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wc-semantic-search' ) )
			);
		}

		$migration = get_transient( 'wcss_storage_migration_pending' );

		if ( ! is_array( $migration ) || empty( $migration['to'] ) ) {
			wp_send_json_error(
				array( 'message' => esc_html__( 'No pending migration found.', 'wc-semantic-search' ) )
			);
		}

		$target_slug = $migration['to'];
		$settings    = \WCSS\Plugin::get_settings();
		$target      = \WCSS\Plugin::build_storage_from_slug( $target_slug, $settings );

		if ( ! $target ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: storage backend name. */
						esc_html__( 'Failed to initialize %s storage. Check your configuration.', 'wc-semantic-search' ),
						esc_html( $target_slug )
					),
				)
			);
		}

		$mysql = \WCSS\Plugin::build_mysql_storage();

		$page       = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$batch_size = 50;

		// Get total vectors in MySQL for progress.
		$total_vectors = $mysql->get_indexed_count();

		$migration_service = new \WCSS\Services\Migration_Service( $mysql, $target );
		$result            = $migration_service->migrate_batch( $page, $batch_size );

		// Carry forward cumulative counters.
		$cumulative_migrated = ( isset( $_POST['cumulative_migrated'] ) ? absint( $_POST['cumulative_migrated'] ) : 0 ) + $result['migrated'];
		$cumulative_errors   = ( isset( $_POST['cumulative_errors'] ) ? absint( $_POST['cumulative_errors'] ) : 0 ) + $result['errors'];

		$done = ! $result['has_more'];

		$storage_labels = array(
			'pinecone' => __( 'Pinecone', 'wc-semantic-search' ),
			'supabase' => __( 'Supabase', 'wc-semantic-search' ),
		);

		$target_label = isset( $storage_labels[ $target_slug ] )
			? $storage_labels[ $target_slug ]
			: esc_html( $target_slug );

		if ( $done ) {
			// Clear the migration transient upon completion.
			delete_transient( 'wcss_storage_migration_pending' );

			if ( $cumulative_errors > 0 ) {
				$message = sprintf(
					/* translators: 1: migrated count, 2: target name, 3: error count. */
					esc_html__( 'Migration complete. %1$d vectors migrated to %2$s. %3$d errors occurred.', 'wc-semantic-search' ),
					$cumulative_migrated,
					esc_html( $target_label ),
					$cumulative_errors
				);
			} else {
				$message = sprintf(
					/* translators: 1: migrated count, 2: target name. */
					esc_html__( 'Migration complete! %1$d vectors migrated to %2$s. 0 errors.', 'wc-semantic-search' ),
					$cumulative_migrated,
					esc_html( $target_label )
				);
			}
		} else {
			$items_done = min( $page * $batch_size, $total_vectors );
			$message    = sprintf(
				/* translators: 1: progress count, 2: total, 3: target name. */
				esc_html__( 'Migrating %1$d of %2$d vectors to %3$s...', 'wc-semantic-search' ),
				$items_done,
				$total_vectors,
				esc_html( $target_label )
			);
		}

		wp_send_json_success(
			array(
				'done'                => $done,
				'next_page'           => $page + 1,
				'items_done'          => $done ? $total_vectors : min( $page * $batch_size, $total_vectors ),
				'total'               => $total_vectors,
				'cumulative_migrated' => $cumulative_migrated,
				'cumulative_errors'   => $cumulative_errors,
				'message'             => $message,
			)
		);
	}

	/**
	 * Handle the AJAX dismiss migration notice request.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function ajax_dismiss_migration() {
		check_ajax_referer( 'wcss_reindex_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error(
				array( 'message' => esc_html__( 'You do not have permission to perform this action.', 'wc-semantic-search' ) )
			);
		}

		delete_transient( 'wcss_storage_migration_pending' );

		wp_send_json_success(
			array( 'message' => esc_html__( 'Migration notice dismissed.', 'wc-semantic-search' ) )
		);
	}
}
