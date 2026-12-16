<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 */
class PRODAIIM_Core {

	/**
	 * Unique identifier for the plugin.
	 */
	protected $plugin_name;

	/**
	 * Current version.
	 */
	protected $version;

	/**
	 * Define the core functionality of the plugin.
	 */
	public function __construct() {
		$this->plugin_name = 'product-image-upscale';
		$this->version     = PRODAIIM_VERSION;

		$this->load_textdomain();
		$this->load_dependencies();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Load the plugin text domain for translations.
	 */
	private function load_textdomain() {
		load_plugin_textdomain(
			'product-image-upscale',
			false,
			dirname( plugin_basename( PRODAIIM_PLUGIN_DIR . 'product-image-upscale.php' ) ) . '/languages'
		);
	}

	/**
	 * Load the required dependencies for this plugin.
	 */
	private function load_dependencies() {
		// Include Admin Class
		require_once PRODAIIM_PLUGIN_DIR . 'admin/class-prodaiim-admin.php';

        // Include API Class
        require_once PRODAIIM_PLUGIN_DIR . 'includes/class-prodaiim-api.php';
	}

	/**
	 * Register all of the hooks related to the admin area functionality.
	 */
	private function define_admin_hooks() {
		$plugin_admin = new PRODAIIM_Admin( $this->get_plugin_name(), $this->get_version() );

		// Enqueue Styles & Scripts
		add_action( 'admin_enqueue_scripts', array( $plugin_admin, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $plugin_admin, 'enqueue_scripts' ) );

		// Settings API
		add_action( 'admin_init', array( $plugin_admin, 'register_settings' ) );

		// Admin Menu
		add_action( 'admin_menu', array( $plugin_admin, 'add_plugin_admin_menu' ) );

        // Media Library Columns
        add_filter( 'manage_media_columns', array( $plugin_admin, 'add_media_columns' ) );
        add_action( 'manage_media_custom_column', array( $plugin_admin, 'manage_media_custom_column' ), 10, 2 );

        // Meta Box for Single Media Edit
        add_action( 'add_meta_boxes', array( $plugin_admin, 'add_upscale_meta_box' ) );

        // Cache-bust upscaled image URLs.
        add_filter( 'wp_get_attachment_url', array( $this, 'cache_bust_attachment_url' ), 10, 2 );
        add_filter( 'wp_get_attachment_image_src', array( $this, 'cache_bust_attachment_src' ), 10, 4 );

        // AJAX Handlers
        add_action( 'wp_ajax_prodaiim_upscale_image', array( $plugin_admin, 'ajax_upscale_image' ) );
        add_action( 'wp_ajax_prodaiim_check_status', array( $plugin_admin, 'ajax_check_status' ) );
        add_action( 'wp_ajax_prodaiim_get_products_images', array( $plugin_admin, 'ajax_get_products_images' ) );

        // Bulk Actions
        add_filter( 'bulk_actions-upload', array( $plugin_admin, 'register_bulk_actions' ) );
        add_filter( 'handle_bulk_actions-upload', array( $plugin_admin, 'handle_bulk_actions' ), 10, 3 );

        // Admin Notices (Bulk operation feedback)
        add_action( 'admin_notices', array( $plugin_admin, 'display_bulk_admin_notices' ) );

		// Catalog Audit, Cleanup & Credits Feedback Handlers
		add_action( 'wp_ajax_prodaiim_catalog_audit', array( $plugin_admin, 'ajax_catalog_audit' ) );
		add_action( 'wp_ajax_prodaiim_request_credits', array( $plugin_admin, 'ajax_request_credits' ) );
		add_action( 'wp_ajax_prodaiim_queue_background_upscale', array( $plugin_admin, 'ajax_queue_background_upscale' ) );
		add_action( 'wp_ajax_prodaiim_toggle_queue_pause', array( $plugin_admin, 'ajax_toggle_queue_pause' ) );
		add_action( 'wp_ajax_prodaiim_restore_original', array( $plugin_admin, 'ajax_restore_original' ) );
		add_action( 'wp_ajax_prodaiim_start_checkout', array( $plugin_admin, 'ajax_start_checkout' ) );
		add_action( 'wp_ajax_prodaiim_rescan_cleanup', array( $plugin_admin, 'ajax_rescan_cleanup' ) );
		add_action( 'wp_ajax_prodaiim_remove_old_image', array( $plugin_admin, 'ajax_remove_old_image' ) );
		add_action( 'admin_post_prodaiim_checkout', array( $plugin_admin, 'admin_post_checkout' ) );

		// REST API Routes
		add_action( 'rest_api_init', array( $plugin_admin, 'register_rest_routes' ) );

		// Add Settings link to plugin list
		add_filter( 'plugin_action_links_' . PRODAIIM_PLUGIN_BASENAME, array( $plugin_admin, 'add_action_links' ) );

		// Action Scheduler background attachment/image upscaling & async status polling
		add_action( 'prodaiim_process_background_image_upscale', array( $plugin_admin, 'process_background_image_upscale' ), 10, 7 );
		add_action( 'prodaiim_process_background_attachment_upscale', array( $plugin_admin, 'process_background_attachment_upscale' ), 10, 3 );
		add_action( 'prodaiim_poll_processing_job', array( $plugin_admin, 'process_poll_processing_job' ), 10, 8 );

		// WooCommerce-specific hooks (only when WooCommerce is active)
		if ( self::is_woocommerce_active() ) {
			add_action( 'add_meta_boxes_product', array( $plugin_admin, 'add_product_upscale_meta_box' ) );
			add_filter( 'bulk_actions-edit-product', array( $plugin_admin, 'register_product_bulk_actions' ) );
			add_filter( 'handle_bulk_actions-edit-product', array( $plugin_admin, 'handle_product_bulk_actions' ), 10, 3 );
			add_action( 'prodaiim_process_background_product_upscale', array( $plugin_admin, 'process_background_product_upscale' ), 10, 9 );
			add_action( 'save_post_product', array( $plugin_admin, 'maybe_autopilot_product_upscale' ), 20, 3 );
		}
	}

	/**
	 * Check if WooCommerce is active on the site.
	 *
	 * @return bool
	 */
	public static function is_woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

    /**
     * Define hooks for public facing side (if any).
     */
    private function define_public_hooks() {
        // Future: Frontend integration if needed
    }

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 */
	public function run() {
		// In a real framework we'd use a loader class, but for simplicity we added actions directly above.
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * Retrieve the version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Append cache-busting query parameter to upscaled attachment URLs.
	 */
	public function cache_bust_attachment_url( $url, $post_id ) {
		$version = get_post_meta( $post_id, '_prodaiim_version', true );
		if ( $version ) {
			$url = add_query_arg( 'v', $version, $url );
		}
		return $url;
	}

	/**
	 * Append cache-busting query parameter to upscaled attachment image src.
	 */
	public function cache_bust_attachment_src( $image, $attachment_id, $size, $icon ) {
		if ( $image && is_array( $image ) ) {
			$version = get_post_meta( $attachment_id, '_prodaiim_version', true );
			if ( $version ) {
				$image[0] = add_query_arg( 'v', $version, $image[0] );
			}
		}
		return $image;
	}
}
