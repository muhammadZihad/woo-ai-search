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

		if (
			! empty( $sanitized['embedding_provider'] )
			&& $sanitized['embedding_provider'] !== $old_provider
			&& ! empty( $old_provider )
		) {
			set_transient( 'wcss_reindex_notice', true, DAY_IN_SECONDS );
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
				<p>
					<button type="button" id="wcss-reindex-btn" class="button button-secondary">
						<?php esc_html_e( 'Reindex All Products', 'wc-semantic-search' ); ?>
					</button>
					<span id="wcss-reindex-spinner" class="spinner" style="float: none;"></span>
				</p>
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
				'ajax_url'        => admin_url( 'admin-ajax.php' ),
				'nonce'           => wp_create_nonce( 'wcss_reindex_nonce' ),
				'reindex_confirm' => esc_html__( 'Are you sure you want to reindex all products? This may take a while and will use API credits.', 'wc-semantic-search' ),
				'reindexing'      => esc_html__( 'Reindexing...', 'wc-semantic-search' ),
				'reindex_text'    => esc_html__( 'Reindex All Products', 'wc-semantic-search' ),
			)
		);
	}

	/**
	 * Display admin notices (e.g., reindex notice after provider change).
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function display_admin_notices() {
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
	}
}
