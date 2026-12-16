<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PRODAIIM_Admin {

	/**
	 * Meta key indicating an attachment was processed/upscaled by ProductImageUpscale AI.
	 */
	const META_IS_UPSCALED = '_prodaiim_is_upscaled';

	private $plugin_name;
	private $version;
	private $api;

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
		$this->api         = new PRODAIIM_API();
	}

	/**
	 * Check if image dimensions qualify as low-res based on threshold.
	 *
	 * @param int      $width     Image width in px.
	 * @param int      $height    Image height in px.
	 * @param int|null $threshold Custom threshold in px (defaults to option).
	 * @param int      $attach_id Optional attachment ID for filter context.
	 * @return bool True if either width or height is below threshold.
	 */
	public static function is_low_res( $width, $height, $threshold = null, $attach_id = 0 ) {
		$width  = (int) $width;
		$height = (int) $height;
		if ( null === $threshold ) {
			$threshold = (int) get_option( 'prodaiim_low_res_threshold', 1000 );
		}
		$is_low = ( ( $width > 0 && $width < $threshold ) || ( $height > 0 && $height < $threshold ) );

		/**
		 * Filter whether an image is considered low-res.
		 *
		 * @param bool $is_low    Whether image is low-res.
		 * @param int  $width     Image width in px.
		 * @param int  $height    Image height in px.
		 * @param int  $threshold Threshold in px.
		 * @param int  $attach_id Attachment ID (if available).
		 */
		return (bool) apply_filters( 'prodaiim_is_low_res', $is_low, $width, $height, $threshold, $attach_id );
	}

	private function is_plugin_page( $hook ) {
		// Settings page under Media menu.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce not needed; only reading page slug for asset loading.
		if ( isset( $_GET['page'] ) && in_array( sanitize_key( wp_unslash( $_GET['page'] ) ), array( 'product-image-upscale', 'product-image-upscale-audit' ), true ) ) {
			return true;
		}
		// Media Library list, single attachment edit, WooCommerce product edit, or WooCommerce products list screen.
		if ( in_array( $hook, array( 'upload.php', 'post.php', 'post-new.php', 'edit.php' ), true ) ) {
			if ( 'upload.php' === $hook ) {
				return true;
			}
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && in_array( $screen->post_type, array( 'attachment', 'product' ), true ) ) {
				return true;
			}
			global $post;
			if ( $post && in_array( $post->post_type, array( 'attachment', 'product' ), true ) ) {
				return true;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['post_type'] ) && 'product' === sanitize_key( wp_unslash( $_GET['post_type'] ) ) ) {
				return true;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['post'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$p_type = get_post_type( intval( $_GET['post'] ) );
				if ( in_array( $p_type, array( 'attachment', 'product' ), true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	public function enqueue_styles( $hook ) {
		if ( ! $this->is_plugin_page( $hook ) ) {
			return;
		}
		$ver = file_exists( PRODAIIM_PLUGIN_DIR . 'assets/css/admin-style.css' ) ? (string) filemtime( PRODAIIM_PLUGIN_DIR . 'assets/css/admin-style.css' ) : $this->version;
		wp_enqueue_style( $this->plugin_name, PRODAIIM_PLUGIN_URL . 'assets/css/admin-style.css', array(), $ver, 'all' );
	}

	public function enqueue_scripts( $hook ) {
		if ( ! $this->is_plugin_page( $hook ) ) {
			return;
		}
		$threshold = get_option( 'prodaiim_low_res_threshold', 1000 );
		$ver = file_exists( PRODAIIM_PLUGIN_DIR . 'assets/js/admin-script.js' ) ? (string) filemtime( PRODAIIM_PLUGIN_DIR . 'assets/js/admin-script.js' ) : $this->version;
		wp_enqueue_script( $this->plugin_name, PRODAIIM_PLUGIN_URL . 'assets/js/admin-script.js', array( 'jquery' ), $ver, true );

		$base_saas_url        = self::get_saas_base_url();
		$upgrade_pro_url      = $this->build_checkout_action_url( 'pro' );
		$upgrade_starter_url  = $this->build_checkout_action_url( 'starter' );
		$upgrade_topup_100    = $this->build_checkout_action_url( 'topup_100' );
		$upgrade_topup_500    = $this->build_checkout_action_url( 'topup_500' );
		$cached_api_key       = self::get_api_key();
		$cached_account       = $cached_api_key ? get_transient( 'prodaiim_account_' . md5( $cached_api_key ) ) : false;
		$billing_provider     = ( is_array( $cached_account ) && ! empty( $cached_account['billingProvider'] ) ) ? $cached_account['billingProvider'] : 'dodo';

		wp_localize_script( $this->plugin_name, 'prodaiim_ajax', array(
			'ajax_url'              => admin_url( 'admin-ajax.php' ),
			'nonce'                 => wp_create_nonce( 'prodaiim_upscale_nonce' ),
			'upgrade_url'           => $upgrade_pro_url,
			'upgrade_pro_url'       => $upgrade_pro_url,
			'upgrade_starter_url'   => $upgrade_starter_url,
			'upgrade_topup_100_url' => $upgrade_topup_100,
			'upgrade_topup_500_url' => $upgrade_topup_500,
			'billing_provider'      => $billing_provider,
			'is_queue_paused'       => $this->is_queue_paused(),
			'pricing_url'           => $base_saas_url . '/pricing?utm_source=woocommerce&utm_medium=plugin',
			'has_action_scheduler'  => function_exists( 'as_schedule_single_action' ),
			'default_safe_mode'     => (bool) get_option( 'prodaiim_safe_mode', 0 ),
			'default_scale'         => (int) get_option( 'prodaiim_upscale_factor', 2 ),
			'cleanup_url'           => admin_url( 'upload.php?page=product-image-upscale#piu-cleanup-card' ),
			'i18n'     => array(
				// Single upscale states
				'requesting'              => __( 'Requesting...', 'product-image-upscale' ),
				'processing'              => __( 'Processing...', 'product-image-upscale' ),
				'eta'                     => __( 'ETA: ~5s', 'product-image-upscale' ),
				'upscaled'                => __( 'Upscaled', 'product-image-upscale' ),
				'upscale'                 => __( 'Upscale', 'product-image-upscale' ),
				'upscale_selected'        => __( 'Upscale Selected', 'product-image-upscale' ),
				'try_again'               => __( 'Try Again', 'product-image-upscale' ),
				'failed'                  => __( 'Upscale Failed', 'product-image-upscale' ),
				'refresh'                 => __( 'Processing started... please refresh later.', 'product-image-upscale' ),
				'timeout'                 => __( 'Still processing. Please refresh the page later to check status.', 'product-image-upscale' ),
				'req_failed'              => __( 'Request failed', 'product-image-upscale' ),
				'check_fail'              => __( 'Status check failed', 'product-image-upscale' ),
				'select_at_least'         => __( 'Please select at least one image to upscale.', 'product-image-upscale' ),
				'select_at_least_product' => __( 'Please select at least one product to upscale images.', 'product-image-upscale' ),
				'batch_completed'         => __( 'Batch upscale completed!', 'product-image-upscale' ),
				'view_failed'             => __( 'View Failed Details', 'product-image-upscale' ),
				'hide_failed'             => __( 'Hide Failed Details', 'product-image-upscale' ),
				'retry_failed'            => __( 'Retry Failed', 'product-image-upscale' ),
				'retrying_failed'         => __( 'Retrying failed items...', 'product-image-upscale' ),
				'failed_items_title'      => __( 'Failed Items Breakdown', 'product-image-upscale' ),
				'primary_updated'         => __( 'Primary Image Updated', 'product-image-upscale' ),
				'reload_page'             => __( 'Reload Page', 'product-image-upscale' ),
				'close_and_reload'        => __( 'Close & Reload', 'product-image-upscale' ),
				'cancel'                  => __( 'Cancel', 'product-image-upscale' ),
				'close'                   => __( 'Close', 'product-image-upscale' ),
				'media_batch_title'       => __( 'Media Library AI Upscaler', 'product-image-upscale' ),
				'start_batch_upscale'     => __( 'Start Batch Upscale', 'product-image-upscale' ),
				'in_place_replace'        => __( 'Replace Original In-Place (Keep exact filenames)', 'product-image-upscale' ),
				// Bulk modal — header & scanning
				'bulk_title'              => __( 'Bulk AI Image Upscaler', 'product-image-upscale' ),
				'scanning_products'       => __( 'Scanning selected products for images...', 'product-image-upscale' ),
				'products_selected'       => __( 'Products Selected', 'product-image-upscale' ),
				'product_selected'        => __( 'Product Selected', 'product-image-upscale' ),
				'images_selected'         => __( 'Images Selected', 'product-image-upscale' ),
				'image_selected'          => __( 'Image Selected', 'product-image-upscale' ),
				'target_scope'            => __( 'Target Scope:', 'product-image-upscale' ),
				'selected_images_only'    => __( 'Selected images only', 'product-image-upscale' ),
				// Bulk modal — stats bar
				'total_images'            => __( 'Total Images', 'product-image-upscale' ),
				'low_res_label'           => sprintf( __( 'Low Res (< %dpx)', 'product-image-upscale' ), $threshold ),
				'all_high_res'            => __( 'All High Res', 'product-image-upscale' ),
				'already_upscaled'        => __( 'Already Upscaled', 'product-image-upscale' ),
				// Bulk modal — empty state
				'no_images_found'         => __( 'No eligible images found in selected products.', 'product-image-upscale' ),
				'no_images_assigned'      => __( 'None of the selected products have Featured or Gallery images assigned.', 'product-image-upscale' ),
				// Bulk modal — skip banners
				'one_product_no_images'   => __( '1 product has no images and will be skipped.', 'product-image-upscale' ),
				'n_products_no_images'    => __( 'products have no images and will be skipped.', 'product-image-upscale' ),
				'zero_images_skipped'     => __( '0 images — skipped', 'product-image-upscale' ),
				// Bulk modal — controls panel labels
				'images_to_upscale'       => __( 'Images to Upscale:', 'product-image-upscale' ),
				'scope_all'               => __( 'All images in each product', 'product-image-upscale' ),
				'scope_primary'           => __( 'Primary (Featured) image only', 'product-image-upscale' ),
				'upscale_factor_label'    => __( 'Upscale Factor:', 'product-image-upscale' ),
				'scale_2x'                => __( '2x - Fast (Double Resolution)', 'product-image-upscale' ),
				'scale_4x'                => __( '4x - High Detail (Quadruple)', 'product-image-upscale' ),
				'scale_8x'                => __( '8x - Ultra HD (Max Quality)', 'product-image-upscale' ),
				'texture_preset_label'    => __( 'Preset Mode:', 'product-image-upscale' ),
				'texture_none'            => __( 'Standard Product', 'product-image-upscale' ),
				'texture_model'           => __( 'Model / Portrait', 'product-image-upscale' ),
				'restore_original'        => __( 'Restore Original', 'product-image-upscale' ),
				'restoring'               => __( 'Restoring...', 'product-image-upscale' ),
				'restored_msg'            => __( 'Original image restored.', 'product-image-upscale' ),
				'restore_confirm'         => __( 'Restore the original un-upscaled image file?', 'product-image-upscale' ),
				'pause_queue'             => __( 'Pause Queue', 'product-image-upscale' ),
				'resume_queue'            => __( 'Resume Queue', 'product-image-upscale' ),
				'queue_paused'            => __( 'Background queue paused. Pending jobs are preserved.', 'product-image-upscale' ),
				'queue_resumed'           => __( 'Background queue resumed.', 'product-image-upscale' ),
				// Bulk modal — options checkboxes
				'safe_mode_title'         => __( 'Creates a new media attachment file instead of permanently overwriting', 'product-image-upscale' ),
				'safe_duplication'        => __( 'Safe Duplication:', 'product-image-upscale' ),
				'safe_mode_desc'          => __( 'Preserve original files', 'product-image-upscale' ),
				'set_as_featured'         => __( 'Set upscaled image as main featured image', 'product-image-upscale' ),
				'skip_upscaled'           => __( 'Skip already upscaled images', 'product-image-upscale' ),
				'only_low_res'            => sprintf( __( 'Only upscale low-resolution images (< %dpx)', 'product-image-upscale' ), $threshold ),
				// Bulk modal — product preview chips
				'images_label'            => __( 'images', 'product-image-upscale' ),
				'chip_main'               => __( 'Main', 'product-image-upscale' ),
				'chip_gallery'            => __( 'Gallery', 'product-image-upscale' ),
				// Bulk modal — queue info & progress
				'preparing_queue'         => __( 'Preparing queue...', 'product-image-upscale' ),
				'nothing_to_upscale'      => __( 'Nothing to Upscale', 'product-image-upscale' ),
				'no_match_criteria'       => __( 'No images match the selected scope and filter criteria.', 'product-image-upscale' ),
				'upscale_images'          => __( 'Upscale Images', 'product-image-upscale' ),
				'upscale_one'             => __( 'Upscale 1 Image', 'product-image-upscale' ),
				/* translators: %d: image count */
				'upscale_count'           => __( 'Upscale %d Images', 'product-image-upscale' ),
				/* translators: %d: image count */
				'large_batch_info'        => __( 'This batch includes %d images. Running live may take several minutes. You can also click Queue in Background.', 'product-image-upscale' ),
				'upscaling_item'          => __( 'Upscaling', 'product-image-upscale' ),
				// Bulk modal — footer & background queue
				'start_live_bulk'         => __( 'Start Live Bulk Upscale', 'product-image-upscale' ),
				'queue_background'        => __( 'Queue in Background', 'product-image-upscale' ),
				'queue_bg_title'          => __( 'Run in background via WooCommerce Action Scheduler', 'product-image-upscale' ),
				// Misc
				'set_main_image'          => __( 'Set as Main Product Image', 'product-image-upscale' ),
				'not_needed_overwrite'    => __( 'Not needed when overwriting original', 'product-image-upscale' ),
				'cancel_confirm'          => __( 'Upscaling is in progress. Are you sure you want to cancel remaining items?', 'product-image-upscale' ),
				// WebP & Old Image Cleanup
				'rescanning_links'        => __( 'Re-scanning...', 'product-image-upscale' ),
				'rescan_links'            => __( 'Re-Scan Links', 'product-image-upscale' ),
				'removing_old_image'      => __( 'Removing...', 'product-image-upscale' ),
				'remove_old_image'        => __( 'Remove Old Image', 'product-image-upscale' ),
				'confirm_remove_old'      => __( 'Permanently delete this old image and its backup from the Media Library? Make sure you have already updated all references.', 'product-image-upscale' ),
				'copied'                  => __( 'Copied!', 'product-image-upscale' ),
				'review_cleanup'          => __( 'Review in Old Image Cleanup', 'product-image-upscale' ),
			),
		));
	}

	/**
	 * Retrieve configured API key with WordPress Multisite network/main-site fallback.
	 *
	 * @return string
	 */
	public static function get_api_key() {
		$api_key = get_option( 'prodaiim_api_key', '' );
		if ( empty( $api_key ) && is_multisite() ) {
			$api_key = get_site_option( 'prodaiim_api_key', '' );
			if ( empty( $api_key ) ) {
				$main_site_id = (int) get_main_site_id();
				if ( $main_site_id && $main_site_id !== get_current_blog_id() ) {
					switch_to_blog( $main_site_id );
					$api_key = get_option( 'prodaiim_api_key', '' );
					restore_current_blog();
				}
			}
		}
		return is_string( $api_key ) ? trim( $api_key ) : '';
	}

	/**
	 * Retrieve configured custom API endpoint with WordPress Multisite fallback.
	 *
	 * @return string
	 */
	public static function get_api_endpoint() {
		$endpoint = get_option( 'prodaiim_api_endpoint', '' );
		if ( empty( $endpoint ) && is_multisite() ) {
			$endpoint = get_site_option( 'prodaiim_api_endpoint', '' );
			if ( empty( $endpoint ) ) {
				$main_site_id = (int) get_main_site_id();
				if ( $main_site_id && $main_site_id !== get_current_blog_id() ) {
					switch_to_blog( $main_site_id );
					$endpoint = get_option( 'prodaiim_api_endpoint', '' );
					restore_current_blog();
				}
			}
		}
		return is_string( $endpoint ) ? trim( $endpoint ) : '';
	}

	/**
	 * Check whether a SaaS base URL belongs to an allowlisted domain.
	 *
	 * @param string $url Base or API URL.
	 * @return bool
	 */
	public static function is_allowed_saas_url( $url ) {
		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) || empty( $parsed['scheme'] ) ) {
			return false;
		}
		$host   = strtolower( $parsed['host'] );
		$scheme = strtolower( $parsed['scheme'] );

		$allowed_hosts = apply_filters(
			'prodaiim_allowed_saas_hosts',
			array(
				strtolower( PRODAIIM_DOMAIN ),
				'productimageupscale.com',
				'www.productimageupscale.com',
				'api.productimageupscale.com',
				'localhost',
				'127.0.0.1',
			)
		);

		$is_local = in_array( $host, array( 'localhost', '127.0.0.1' ), true );
		if ( $is_local ) {
			return in_array( $scheme, array( 'http', 'https' ), true );
		}

		if ( 'https' !== $scheme ) {
			return false;
		}

		foreach ( (array) $allowed_hosts as $allowed ) {
			$allowed = strtolower( trim( (string) $allowed ) );
			if ( ! $allowed ) {
				continue;
			}
			if ( $host === $allowed || substr( $host, -strlen( '.' . $allowed ) ) === '.' . $allowed ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether a checkout redirect URL uses HTTPS and an allowlisted payment/app host.
	 *
	 * @param string $url Redirect URL returned from checkout API.
	 * @return bool
	 */
	public static function is_allowed_checkout_redirect_url( $url ) {
		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) || empty( $parsed['scheme'] ) ) {
			return false;
		}
		$host     = strtolower( $parsed['host'] );
		$scheme   = strtolower( $parsed['scheme'] );
		$saas_url = wp_parse_url( self::get_saas_base_url() );
		$saas_host = ( is_array( $saas_url ) && ! empty( $saas_url['host'] ) ) ? strtolower( $saas_url['host'] ) : '';

		$is_local = in_array( $host, array( 'localhost', '127.0.0.1' ), true );
		if ( ! $is_local && 'https' !== $scheme ) {
			return false;
		}
		if ( $is_local && ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		$allowed_hosts = apply_filters(
			'prodaiim_allowed_checkout_hosts',
			array_filter(
				array(
					'dodopayments.com',
					'checkout.dodopayments.com',
					'test.checkout.dodopayments.com',
					'live.checkout.dodopayments.com',
					'productimageupscale.com',
					'www.productimageupscale.com',
					$saas_host,
				)
			)
		);

		foreach ( (array) $allowed_hosts as $allowed ) {
			$allowed = strtolower( trim( (string) $allowed ) );
			if ( ! $allowed ) {
				continue;
			}
			if ( $host === $allowed || substr( $host, -strlen( '.' . $allowed ) ) === '.' . $allowed ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build a nonce-protected admin-post checkout URL for a supported billing plan or pack.
	 *
	 * @param string $plan Plan or pack slug.
	 * @return string
	 */
	public function build_checkout_action_url( $plan = 'pro' ) {
		$allowed_plans = array( 'starter', 'pro', 'pro_annual', 'annual', 'topup_100', 'topup_500' );
		$plan          = in_array( $plan, $allowed_plans, true ) ? $plan : 'pro';

		$base_url = add_query_arg(
			array(
				'action' => 'prodaiim_checkout',
				'plan'   => $plan,
			),
			admin_url( 'admin-post.php' )
		);

		return wp_nonce_url( $base_url, 'prodaiim_checkout_action' );
	}

	/**
	 * Determine the SaaS base URL dynamically.
	 * Respects custom prodaiim_api_endpoint or PRODAIIM_SAAS_URL constant (if allowlisted)
	 * while falling back cleanly to production.
	 *
	 * @return string
	 */
	public static function get_saas_base_url() {
		$api_endpoint = self::get_api_endpoint();
		if ( ! empty( $api_endpoint ) && false !== strpos( $api_endpoint, '/api/v1/' ) ) {
			$candidate = preg_replace( '#/api/v1/.*$#', '', $api_endpoint );
			if ( self::is_allowed_saas_url( $candidate ) ) {
				return rtrim( $candidate, '/' );
			}
		}
		if ( defined( 'PRODAIIM_SAAS_URL' ) && ! empty( PRODAIIM_SAAS_URL ) && self::is_allowed_saas_url( PRODAIIM_SAAS_URL ) ) {
			return rtrim( PRODAIIM_SAAS_URL, '/' );
		}
		return 'https://' . PRODAIIM_DOMAIN;
	}

	public function get_account_balance( $force_refresh = false ) {
		$api_key = self::get_api_key();
		if ( empty( $api_key ) ) {
			return null;
		}

		$cache_key = 'prodaiim_account_' . md5( $api_key );
		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( false !== $cached && is_array( $cached ) ) {
				return $cached;
			}
		}

		$base_url = self::get_saas_base_url();
		if ( ! self::is_allowed_saas_url( $base_url ) ) {
			return null;
		}
		$account_url = $base_url . '/api/v1/account';

		$response = wp_safe_remote_get( $account_url, array(
			'headers' => array(
				'x-api-key' => $api_key,
			),
			'timeout' => 8,
		) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! empty( $data ) && ! empty( $data['success'] ) ) {
			set_transient( $cache_key, $data, 5 * MINUTE_IN_SECONDS );
			return $data;
		}

		return null;
	}

	/**
	 * Register settings using the Settings API.
	 */
	public function register_settings() {
		register_setting( 'prodaiim_settings_group', 'prodaiim_api_key', array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'default'           => '',
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_upscale_factor', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_upscale_factor' ),
			'default'           => 2,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_low_res_threshold', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_threshold_factor' ),
			'default'           => 1000,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_safe_mode', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
			'default'           => 0,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_webp_output', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
			'default'           => 0,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_deep_url_scan', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
			'default'           => 0,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_autopilot_enabled', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
			'default'           => 0,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_autopilot_scale', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_upscale_factor' ),
			'default'           => 2,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_autopilot_safe_mode', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
			'default'           => 1,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_autopilot_only_low_res', array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
			'default'           => 1,
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_autopilot_scope', array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_autopilot_scope' ),
			'default'           => 'all',
		));

		register_setting( 'prodaiim_settings_group', 'prodaiim_autopilot_notices', array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_autopilot_notices' ),
			'default'           => 'queued_only',
		));
	}

	/**
	 * Sanitize upscale factor to allowed values.
	 */
	public function sanitize_upscale_factor( $value ) {
		$value = intval( $value );
		return in_array( $value, array( 2, 4, 8 ), true ) ? $value : 2;
	}

	/**
	 * Sanitize threshold factor to allowed values.
	 */
	public function sanitize_threshold_factor( $value ) {
		$value = intval( $value );
		return in_array( $value, array( 500, 600, 800, 1000, 1200, 1500, 2048 ), true ) ? $value : 1000;
	}

	/**
	 * Settings Page Registration.
	 */
	public function add_plugin_admin_menu() {
		add_submenu_page(
			'upload.php',
			__( 'Product Image Upscale Settings', 'product-image-upscale' ),
			__( 'Product Image Upscale', 'product-image-upscale' ),
			'manage_options',
			'product-image-upscale',
			array( $this, 'display_plugin_settings_page' )
		);

		if ( PRODAIIM_Core::is_woocommerce_active() ) {
			add_submenu_page(
				'upload.php',
				__( 'Catalog Image Audit', 'product-image-upscale' ),
				__( 'Image Audit', 'product-image-upscale' ),
				'manage_options',
				'product-image-upscale-audit',
				array( $this, 'display_catalog_audit_page' )
			);
		}
	}

	/**
	 * Add Settings link to Plugin List Page.
	 */
	public function add_action_links( $links ) {
		$settings_link = array(
			'<a href="' . admin_url( 'upload.php?page=product-image-upscale' ) . '">' . __( 'Settings', 'product-image-upscale' ) . '</a>',
		);
		return array_merge( $links, $settings_link );
	}

	/**
	 * Render the settings page.
	 */
	public function display_plugin_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$site_url = 'https://' . PRODAIIM_DOMAIN;
		?>
		<div id="piu-wrap">

			<?php settings_errors( 'prodaiim_settings_group' ); ?>

			<?php if ( isset( $_GET['upgraded'] ) ) : ?>
				<div class="notice notice-success is-dismissible" style="border-left-color: #10b981; padding: 12px 16px; margin: 16px 0; background: #ecfdf5; border-radius: 8px;">
					<p style="margin: 0; font-size: 13px; color: #065f46;">
						<strong style="color: #047857;"><?php esc_html_e( 'Purchase Confirmed!', 'product-image-upscale' ); ?></strong>
						<?php esc_html_e( 'Your credits or plan update is complete and ready for your store.', 'product-image-upscale' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['checkout_error'] ) ) : ?>
				<div class="notice notice-error is-dismissible" style="padding: 12px 16px; margin: 16px 0; border-radius: 8px;">
					<p style="margin: 0; font-size: 13px;">
						<strong><?php esc_html_e( 'Checkout could not be started.', 'product-image-upscale' ); ?></strong>
						<?php esc_html_e( 'Please verify your API key and account status, then try again.', 'product-image-upscale' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<!-- Brand Header -->
			<div id="piu-header">
				<div id="piu-header-inner">
					<div id="piu-header-left">
						<div id="piu-logo">
							<svg width="36" height="36" viewBox="0 0 350 350" fill="none" xmlns="http://www.w3.org/2000/svg">
								<defs><clipPath id="piu-settings-icon-clip"><rect width="350" height="350" rx="60"/></clipPath></defs>
								<g clip-path="url(#piu-settings-icon-clip)">
									<rect width="350" height="350" rx="60" fill="#ffffff"/>
									<path fill-rule="evenodd" clip-rule="evenodd" d="M349.5 349.5H0V0H349.5V349.5ZM60 260V290H90V260H60ZM120 260V290H150V260H120ZM180 260V290H210V260H180ZM90 230V260H120V230H90ZM150 230V260H180V230H150ZM229 180V240H289V180H229ZM60 200V230H90V200H60ZM120 200V230H150V200H120ZM90 170V200H120V170H90ZM109 65V125H169V180H229V120H169V65H109ZM60 140V170H90V140H60ZM229 60V120H289V60H229Z" fill="#2563EB"/>
								</g>
							</svg>
						</div>
						<div>
							<h1><?php esc_html_e( 'Product Image Upscale', 'product-image-upscale' ); ?></h1>
							<div class="piu-sub"><?php esc_html_e( 'AI-powered image upscaling for your store', 'product-image-upscale' ); ?></div>
						</div>
					</div>
					<a href="<?php echo esc_url( $site_url . '/app/dashboard?utm_source=woocommerce&utm_medium=plugin&utm_campaign=settings' ); ?>" target="_blank" rel="noopener" id="piu-dash-link">
						<?php esc_html_e( 'Visit Dashboard', 'product-image-upscale' ); ?>
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					</a>
				</div>
			</div>

			<?php
			$is_upgraded   = isset( $_GET['upgraded'] );
			$force_refresh = $is_upgraded || isset( $_GET['settings-updated'] );
			$api_key       = self::get_api_key();
			if ( $is_upgraded ) {
				$this->resume_queue();
			}
			if ( $force_refresh && ! empty( $api_key ) ) {
				delete_transient( 'prodaiim_account_' . md5( $api_key ) );
			}
			$account              = $this->get_account_balance( $force_refresh );
			if ( $account && ! empty( $account['credits'] ) && (int) $account['credits'] > 0 && get_transient( 'prodaiim_queue_paused_no_credits' ) ) {
				$this->resume_queue();
			}
			$is_shopify_account   = ( is_array( $account ) && ! empty( $account['billingProvider'] ) && 'shopify' === $account['billingProvider'] );
			$base_saas_url        = self::get_saas_base_url();
			$settings_upgrade_url = $this->build_checkout_action_url( 'pro' );
			$settings_starter_url = $this->build_checkout_action_url( 'starter' );
			$settings_topup_100   = $this->build_checkout_action_url( 'topup_100' );
			$settings_topup_500   = $this->build_checkout_action_url( 'topup_500' );
			?>

			<!-- Account & Plan Status Card -->
			<div class="piu-card piu-account-card">
				<div class="piu-card-hd" style="display: flex; align-items: center; justify-content: space-between;">
					<div style="display: flex; align-items: center; gap: 8px;">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
						<span><?php esc_html_e( 'Account & Subscription Status', 'product-image-upscale' ); ?></span>
					</div>
					<?php if ( ! empty( $account ) ) : ?>
						<?php if ( 'pro' === $account['tier'] ) : ?>
							<span class="piu-badge" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 11px; padding: 3px 10px; border-radius: 999px; font-weight: 700; text-transform: uppercase;">
								<?php esc_html_e( 'Pro Plan Active', 'product-image-upscale' ); ?>
							</span>
						<?php elseif ( 'starter' === $account['tier'] ) : ?>
							<span class="piu-badge" style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 11px; padding: 3px 10px; border-radius: 999px; font-weight: 700; text-transform: uppercase;">
								<?php esc_html_e( 'Starter Plan Active', 'product-image-upscale' ); ?>
							</span>
						<?php else : ?>
							<span class="piu-badge" style="background: #f7f6f3; color: #5c5b57; border: 1px solid #e6e4df; font-size: 11px; padding: 3px 10px; border-radius: 999px; font-weight: 700; text-transform: uppercase;">
								<?php esc_html_e( 'Free Evaluation Tier', 'product-image-upscale' ); ?>
							</span>
						<?php endif; ?>
					<?php endif; ?>
				</div>

				<div style="padding: 18px 24px;">
				<?php if ( empty( $api_key ) ) : ?>
					<div style="padding: 16px; background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; display: flex; align-items: center; justify-content: space-between; gap: 16px;">
						<div>
							<strong style="color: #92400e; font-size: 14px;"><?php esc_html_e( 'Connect your API Key to view live balance', 'product-image-upscale' ); ?></strong>
							<p style="margin: 4px 0 0; color: #b45309; font-size: 13px;">
								<?php esc_html_e( 'Enter your API key below to link this store, activate live credit tracking, and upscale images.', 'product-image-upscale' ); ?>
							</p>
						</div>
						<a href="<?php echo esc_url( $site_url . '/app/integrations?utm_source=woocommerce&utm_medium=plugin' ); ?>" target="_blank" rel="noopener" class="button" style="white-space: nowrap; font-weight: 600; background: #ffffff; border-color: #d6d3cd; color: #0f0f10;">
							<?php esc_html_e( 'Get API Key', 'product-image-upscale' ); ?> &rarr;
						</a>
					</div>
				<?php elseif ( empty( $account ) ) : ?>
					<div style="padding: 14px 16px; background: #f7f6f3; border: 1px solid #e6e4df; border-radius: 10px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
						<div>
							<strong style="color: #0f0f10; font-size: 14px;"><?php esc_html_e( 'API Key Connected', 'product-image-upscale' ); ?></strong>
							<p style="margin: 4px 0 0; color: #5c5b57; font-size: 13px;">
								<?php esc_html_e( 'Subscribe to Starter ($9/mo, 200 credits) or Pro ($19/mo, 2,000 credits), or buy non-expiring packs: 100 credits ($15) / 500 credits ($35).', 'product-image-upscale' ); ?>
							</p>
						</div>
						<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
							<a href="<?php echo esc_url( $settings_topup_100 ); ?>" class="button" style="background: #ffffff; border-color: #d6d3cd; color: #0f0f10; font-weight: 600; white-space: nowrap;">
								<?php esc_html_e( '100 Credits ($15)', 'product-image-upscale' ); ?>
							</a>
							<a href="<?php echo esc_url( $settings_topup_500 ); ?>" class="button" style="background: #ffffff; border-color: #d6d3cd; color: #0f0f10; font-weight: 600; white-space: nowrap;">
								<?php esc_html_e( '500 Credits ($35)', 'product-image-upscale' ); ?>
							</a>
							<a href="<?php echo esc_url( $settings_starter_url ); ?>" class="button" style="background: #ffffff; border-color: #d6d3cd; color: #0f0f10; font-weight: 600; white-space: nowrap;">
								<?php esc_html_e( 'Starter ($9/mo)', 'product-image-upscale' ); ?>
							</a>
							<a href="<?php echo esc_url( $settings_upgrade_url ); ?>" class="button button-primary" style="background: #111112; border-color: #111112; color: #ffffff; font-weight: 600; white-space: nowrap;">
								<?php esc_html_e( 'Pro ($19/mo)', 'product-image-upscale' ); ?>
							</a>
						</div>
					</div>
				<?php else : ?>
					<div style="display: flex; flex-direction: column; gap: 14px;">
						<div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; background: #f7f6f3; border: 1px solid #e6e4df; border-radius: 10px; padding: 16px 20px;">
							<div>
								<div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: #5c5b57; letter-spacing: 0.05em; margin-bottom: 4px;">
									<?php esc_html_e( 'Available Image Credits', 'product-image-upscale' ); ?>
								</div>
								<div style="font-size: 24px; font-weight: 800; color: #0f0f10; display: flex; align-items: baseline; gap: 6px; font-variant-numeric: tabular-nums;">
									<span><?php echo esc_html( number_format_i18n( $account['credits'] ) ); ?></span>
									<span style="font-size: 14px; font-weight: 500; color: #5c5b57;">
										<?php if ( ! empty( $account['purchasedCredits'] ) && (int) $account['purchasedCredits'] > 0 ) : ?>
											<?php
											$monthly_rem = isset( $account['monthlyCredits'] ) ? (int) $account['monthlyCredits'] : max( 0, (int) $account['credits'] - (int) $account['purchasedCredits'] );
											printf(
												/* translators: 1: monthly remaining, 2: monthly limit, 3: non-expiring top-up credits */
												esc_html__( 'credits (%1$s/%2$s monthly + %3$s non-expiring pack)', 'product-image-upscale' ),
												esc_html( number_format_i18n( $monthly_rem ) ),
												esc_html( number_format_i18n( $account['maxCredits'] ) ),
												esc_html( number_format_i18n( $account['purchasedCredits'] ) )
											);
											?>
										<?php else : ?>
											/ <?php echo esc_html( number_format_i18n( $account['maxCredits'] ) ); ?> <?php esc_html_e( 'credits', 'product-image-upscale' ); ?>
										<?php endif; ?>
									</span>
								</div>
							</div>

							<?php if ( $is_shopify_account ) : ?>
								<div style="font-size: 13px; color: #5c5b57;">
									<?php esc_html_e( 'Billing is managed through your Shopify Admin.', 'product-image-upscale' ); ?>
								</div>
							<?php elseif ( 'free' === $account['tier'] ) : ?>
								<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
									<button type="button" class="button" id="piu-open-eval-modal" style="font-size: 13px; font-weight: 500; background: #ffffff; border-color: #d6d3cd; color: #0f0f10;">
										<?php esc_html_e( 'Request Evaluation Credits', 'product-image-upscale' ); ?>
									</button>
									<a href="<?php echo esc_url( $settings_starter_url ); ?>" class="button button-secondary" style="background: #ffffff; border-color: #d6d3cd; color: #0f0f10; font-weight: 600; padding: 4px 14px; display: inline-flex; align-items: center; gap: 6px;">
										<?php esc_html_e( 'Starter ($9/mo)', 'product-image-upscale' ); ?>
									</a>
									<a href="<?php echo esc_url( $settings_upgrade_url ); ?>" class="button button-primary" style="background: #111112; border-color: #111112; color: #ffffff; font-weight: 600; padding: 4px 16px; display: inline-flex; align-items: center; gap: 6px;">
										<?php esc_html_e( 'Pro ($19/mo)', 'product-image-upscale' ); ?>
									</a>
								</div>
							<?php elseif ( 'starter' === $account['tier'] ) : ?>
								<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
									<span style="font-size: 13px; color: #059669; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; font-variant-numeric: tabular-nums;">
										<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
										<?php esc_html_e( '200 monthly credits active', 'product-image-upscale' ); ?>
									</span>
									<a href="<?php echo esc_url( $settings_upgrade_url ); ?>" class="button button-primary" style="background: #111112; border-color: #111112; color: #ffffff; font-weight: 600; padding: 4px 16px; display: inline-flex; align-items: center; gap: 6px;">
										<?php esc_html_e( 'Upgrade to Pro ($19/mo)', 'product-image-upscale' ); ?>
									</a>
									<a href="<?php echo esc_url( $site_url . '/app/settings?utm_source=woocommerce&utm_medium=plugin#billing' ); ?>" target="_blank" rel="noopener" class="button" style="background: #ffffff; border-color: #d6d3cd; color: #0f0f10;">
										<?php esc_html_e( 'Manage Subscription & Invoices', 'product-image-upscale' ); ?> &rarr;
									</a>
								</div>
							<?php else : ?>
								<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
									<span style="font-size: 13px; color: #059669; font-weight: 600; display: inline-flex; align-items: center; gap: 4px; font-variant-numeric: tabular-nums;">
										<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
										<?php esc_html_e( '2,000 monthly credits active', 'product-image-upscale' ); ?>
									</span>
									<a href="<?php echo esc_url( $site_url . '/app/settings?utm_source=woocommerce&utm_medium=plugin#billing' ); ?>" target="_blank" rel="noopener" class="button button-secondary" style="font-weight: 600; background: #ffffff; border-color: #d6d3cd; color: #0f0f10;">
										<?php esc_html_e( 'Manage Subscription & Invoices', 'product-image-upscale' ); ?> &rarr;
									</a>
									<a href="<?php echo esc_url( $site_url . '/app/dashboard?utm_source=woocommerce&utm_medium=plugin' ); ?>" target="_blank" rel="noopener" class="button" style="background: #ffffff; border-color: #d6d3cd; color: #0f0f10;">
										<?php esc_html_e( 'Account Dashboard', 'product-image-upscale' ); ?>
									</a>
								</div>
							<?php endif; ?>
						</div>

						<?php if ( ! $is_shopify_account ) : ?>
							<!-- Pay-As-You-Go Non-Expiring Credit Packs -->
							<div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; background: #ffffff; border: 1px solid #e6e4df; border-radius: 10px; padding: 14px 18px;">
								<div>
									<div style="font-size: 13px; font-weight: 700; color: #0f0f10; display: flex; align-items: center; gap: 8px;">
										<span><?php esc_html_e( 'Need Credits Without a Monthly Plan? Buy Non-Expiring Packs', 'product-image-upscale' ); ?></span>
									</div>
									<p class="piu-hint" style="margin: 3px 0 0; font-size: 12px;">
										<?php esc_html_e( 'One-time purchase, never expires across months. Monthly credits are always used first.', 'product-image-upscale' ); ?>
									</p>
								</div>
								<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-variant-numeric: tabular-nums;">
									<a href="<?php echo esc_url( $settings_topup_100 ); ?>" class="button" style="background: #ffffff; border-color: #d6d3cd; color: #0f0f10; font-weight: 600;">
										<?php esc_html_e( '100 Credits — $15 ($0.15/ea)', 'product-image-upscale' ); ?>
									</a>
									<a href="<?php echo esc_url( $settings_topup_500 ); ?>" class="button button-primary" style="background: #2563eb; border-color: #2563eb; color: #ffffff; font-weight: 600;">
										<?php esc_html_e( '500 Credits — $35 ($0.07/ea · Save 53%)', 'product-image-upscale' ); ?>
									</a>
								</div>
							</div>
						<?php endif; ?>

						<!-- Visual Credit Bar -->
						<?php
						$pct = $account['maxCredits'] > 0 ? min( 100, max( 0, round( ( $account['credits'] / $account['maxCredits'] ) * 100 ) ) ) : 0;
						$bar_color = $pct > 20 ? '#2563eb' : '#d97706';
						if ( 0 === (int) $account['credits'] ) {
							$bar_color = '#dc2626';
						}
						?>
						<div style="background: #e6e4df; height: 6px; border-radius: 999px; overflow: hidden; margin-top: -2px;">
							<div style="background: <?php echo esc_attr( $bar_color ); ?>; height: 100%; width: <?php echo esc_attr( $pct ); ?>%; transition: width 0.3s ease;"></div>
						</div>
					</div>
				<?php endif; ?>
				</div>
			</div>

			<?php
			$pending_cleanup = $this->get_pending_cleanup_items();
			$pending_count   = count( $pending_cleanup );
			if ( $pending_count > 0 ) {
				$this->render_cleanup_card( $pending_cleanup );
			}
			?>

			<!-- Settings Card -->
			<div class="piu-card">
				<div class="piu-card-hd">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
					<span><?php esc_html_e( 'Configuration', 'product-image-upscale' ); ?></span>
				</div>
				<form method="post" action="options.php">
					<?php settings_fields( 'prodaiim_settings_group' ); ?>
					<div class="piu-fld">
						<label for="prodaiim_api_key"><?php esc_html_e( 'API Key', 'product-image-upscale' ); ?></label>
						<?php $local_api_key = get_option( 'prodaiim_api_key', '' ); ?>
						<input type="password" id="prodaiim_api_key" name="prodaiim_api_key" value="<?php echo esc_attr( $local_api_key ); ?>" placeholder="<?php esc_attr_e( 'Enter your API key', 'product-image-upscale' ); ?>" />
						<?php if ( empty( $local_api_key ) && ! empty( $api_key ) ) : ?>
							<p class="piu-hint" style="color: #047857;">
								<?php esc_html_e( 'Using active API key inherited from your Multisite Network / Main Site.', 'product-image-upscale' ); ?>
							</p>
						<?php endif; ?>
						<p class="piu-hint">
							<?php
							printf(
								/* translators: %s: link to dashboard */
								esc_html__( 'Find your API key in your %s.', 'product-image-upscale' ),
								'<a href="' . esc_url( $site_url . '/app/integrations?utm_source=woocommerce&utm_medium=plugin&utm_campaign=settings' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Product Image Upscale dashboard', 'product-image-upscale' ) . '</a>'
							);
							?>
						</p>
					</div>
					<div class="piu-fld">
						<?php $upscale_factor = get_option( 'prodaiim_upscale_factor', 2 ); ?>
						<label for="prodaiim_upscale_factor"><?php esc_html_e( 'Default Upscale Factor', 'product-image-upscale' ); ?></label>
						<select id="prodaiim_upscale_factor" name="prodaiim_upscale_factor">
							<option value="2" <?php selected( $upscale_factor, 2 ); ?>><?php esc_html_e( '2x — Fast / Balanced', 'product-image-upscale' ); ?></option>
							<option value="4" <?php selected( $upscale_factor, 4 ); ?>><?php esc_html_e( '4x — High Detail', 'product-image-upscale' ); ?></option>
							<option value="8" <?php selected( $upscale_factor, 8 ); ?>><?php esc_html_e( '8x — Maximum Quality', 'product-image-upscale' ); ?></option>
						</select>
						<p class="piu-hint"><?php esc_html_e( 'Applied by default when upscaling from the Media Library. You can override per image.', 'product-image-upscale' ); ?></p>
					</div>
					<div class="piu-fld">
						<?php $low_res_threshold = get_option( 'prodaiim_low_res_threshold', 1000 ); ?>
						<label for="prodaiim_low_res_threshold"><?php esc_html_e( 'Low-Resolution Threshold', 'product-image-upscale' ); ?></label>
						<select id="prodaiim_low_res_threshold" name="prodaiim_low_res_threshold">
							<option value="500" <?php selected( $low_res_threshold, 500 ); ?>><?php esc_html_e( '500px', 'product-image-upscale' ); ?></option>
							<option value="600" <?php selected( $low_res_threshold, 600 ); ?>><?php esc_html_e( '600px', 'product-image-upscale' ); ?></option>
							<option value="800" <?php selected( $low_res_threshold, 800 ); ?>><?php esc_html_e( '800px', 'product-image-upscale' ); ?></option>
							<option value="1000" <?php selected( $low_res_threshold, 1000 ); ?>><?php esc_html_e( '1000px (Default)', 'product-image-upscale' ); ?></option>
							<option value="1200" <?php selected( $low_res_threshold, 1200 ); ?>><?php esc_html_e( '1200px', 'product-image-upscale' ); ?></option>
							<option value="1500" <?php selected( $low_res_threshold, 1500 ); ?>><?php esc_html_e( '1500px', 'product-image-upscale' ); ?></option>
							<option value="2048" <?php selected( $low_res_threshold, 2048 ); ?>><?php esc_html_e( '2048px', 'product-image-upscale' ); ?></option>
						</select>
						<p class="piu-hint"><?php esc_html_e( 'Images smaller than this will be flagged for upscaling in the Catalog Audit and Auto-Pilot.', 'product-image-upscale' ); ?></p>
					</div>
					<div class="piu-fld">
						<?php $safe_mode_opt = (int) get_option( 'prodaiim_safe_mode', 0 ); ?>
						<label><?php esc_html_e( 'Default File Handling Mode', 'product-image-upscale' ); ?></label>
						<div style="display: flex; flex-direction: column; gap: 8px; margin-top: 6px;">
							<label style="display: flex; align-items: flex-start; gap: 8px; cursor: pointer; font-size: 13px; color: #0f0f10;">
								<input type="radio" name="prodaiim_safe_mode" value="0" <?php checked( $safe_mode_opt, 0 ); ?> style="margin-top: 2px;" />
								<div>
									<strong><?php esc_html_e( 'Replace Original File In-Place (Recommended)', 'product-image-upscale' ); ?></strong>
									<p class="piu-hint" style="margin: 2px 0 0;"><?php esc_html_e( 'Keeps the exact original filename and URL. Automatically refreshes all WordPress thumbnail sizes without cluttering your Media Library with duplicate files or renaming.', 'product-image-upscale' ); ?></p>
								</div>
							</label>
							<label style="display: flex; align-items: flex-start; gap: 8px; cursor: pointer; font-size: 13px; color: #0f0f10;">
								<input type="radio" name="prodaiim_safe_mode" value="1" <?php checked( $safe_mode_opt, 1 ); ?> style="margin-top: 2px;" />
								<div>
									<strong><?php esc_html_e( 'Safe Duplication', 'product-image-upscale' ); ?></strong>
									<p class="piu-hint" style="margin: 2px 0 0;"><?php esc_html_e( 'Creates a new media attachment file with \'-upscaled-2x\' suffix and preserves the original file untouched.', 'product-image-upscale' ); ?></p>
								</div>
							</label>
						</div>
					</div>
					<div class="piu-fld">
						<?php
						$webp_output_opt = (int) get_option( 'prodaiim_webp_output', 0 );
						$webp_supported  = function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
						?>
						<div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
							<div>
								<label for="prodaiim_webp_output" style="margin-bottom: 4px; display: inline-flex; align-items: center; gap: 8px;">
									<span><?php esc_html_e( 'Convert Upscaled Images to WebP', 'product-image-upscale' ); ?></span>
									<?php if ( $webp_supported ) : ?>
										<span class="piu-badge" style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 10px; padding: 2px 8px; border-radius: 999px; font-weight: 700;"><?php esc_html_e( 'Server Ready', 'product-image-upscale' ); ?></span>
									<?php else : ?>
										<span class="piu-badge" style="background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; font-size: 10px; padding: 2px 8px; border-radius: 999px; font-weight: 700;"><?php esc_html_e( 'Unsupported on Server', 'product-image-upscale' ); ?></span>
									<?php endif; ?>
								</label>
								<p class="piu-hint" style="margin-top: 2px;">
									<?php esc_html_e( 'Automatically encode upscaled outputs as lightweight .webp files for faster store loading.', 'product-image-upscale' ); ?>
								</p>
							</div>
							<label class="piu-toggle-switch" title="<?php esc_attr_e( 'Toggle WebP Output', 'product-image-upscale' ); ?>">
								<input type="checkbox" name="prodaiim_webp_output" id="prodaiim_webp_output" value="1" <?php checked( $webp_output_opt, 1 ); ?> />
								<span class="piu-toggle-track"></span>
							</label>
						</div>
						<?php if ( ! $webp_supported ) : ?>
							<div class="piu-webp-notice piu-webp-notice-warn">
								<strong><?php esc_html_e( 'WebP encoding unavailable:', 'product-image-upscale' ); ?></strong>
								<?php esc_html_e( 'Your PHP GD/Imagick image editor does not support image/webp output. Upscaled images will safely fall back to their original format.', 'product-image-upscale' ); ?>
							</div>
						<?php endif; ?>
						<?php $show_webp_replace_notice = ( 1 === $webp_output_opt && 0 === $safe_mode_opt ); ?>
						<div id="piu-webp-replace-notice" class="piu-webp-notice piu-webp-notice-info" style="<?php echo $show_webp_replace_notice ? '' : 'display: none;'; ?>">
							<strong><?php esc_html_e( 'Replace Mode URL Protection:', 'product-image-upscale' ); ?></strong>
							<?php esc_html_e( 'WooCommerce product & variation links are automatically checked using fast indexed queries. Enable Deep URL Reference Scan below only if your store also hardcodes raw image URLs inside Elementor/page-builder posts.', 'product-image-upscale' ); ?>
						</div>
					</div>
					<div class="piu-fld">
						<?php $deep_url_scan_opt = (int) get_option( 'prodaiim_deep_url_scan', 0 ); ?>
						<div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;">
							<div>
								<label for="prodaiim_deep_url_scan" style="margin-bottom: 4px; display: inline-flex; align-items: center; gap: 8px;">
									<span><?php esc_html_e( 'Deep URL Reference Scan (Page Builders)', 'product-image-upscale' ); ?></span>
								</label>
								<p class="piu-hint" style="margin-top: 2px;">
									<?php esc_html_e( 'Opt-in check: searches post content and page-builder meta (such as Elementor) for hardcoded URLs during WebP conversion & Old Image Cleanup. Leave off on large catalogs to avoid slow database LIKE scans.', 'product-image-upscale' ); ?>
								</p>
							</div>
							<label class="piu-toggle-switch" title="<?php esc_attr_e( 'Toggle Deep URL Reference Scan', 'product-image-upscale' ); ?>">
								<input type="checkbox" name="prodaiim_deep_url_scan" id="prodaiim_deep_url_scan" value="1" <?php checked( $deep_url_scan_opt, 1 ); ?> />
								<span class="piu-toggle-track"></span>
							</label>
						</div>
					</div>
					<!-- Auto-Pilot Card -->
					<div class="piu-autopilot-section">
						<div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 12px;">
							<div>
								<div style="display: flex; align-items: center; gap: 8px;">
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
									<strong style="font-size: 15px; color: #0f0f10;"><?php esc_html_e( 'Auto-Pilot Background Sync', 'product-image-upscale' ); ?></strong>
									<?php if ( PRODAIIM_Core::is_woocommerce_active() ) : ?>
										<span class="piu-badge" style="background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; font-size: 11px; padding: 2px 8px; border-radius: 999px; font-weight: 600;"><?php esc_html_e( 'WooCommerce Ready', 'product-image-upscale' ); ?></span>
									<?php else : ?>
										<span class="piu-badge" style="background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; font-size: 11px; padding: 2px 8px; border-radius: 999px; font-weight: 600;"><?php esc_html_e( 'WooCommerce Inactive', 'product-image-upscale' ); ?></span>
									<?php endif; ?>
								</div>
								<p class="piu-hint" style="margin-top: 4px; margin-bottom: 0;">
									<?php esc_html_e( 'Automatically detect low-resolution images when products are saved or updated, and queue AI upscaling silently in the background via Action Scheduler.', 'product-image-upscale' ); ?>
								</p>
							</div>

							<!-- Toggle Switch -->
							<?php $autopilot_enabled = (int) get_option( 'prodaiim_autopilot_enabled', 0 ); ?>
							<label class="piu-toggle-switch" title="<?php esc_attr_e( 'Toggle Auto-Pilot Sync', 'product-image-upscale' ); ?>">
								<input type="checkbox" name="prodaiim_autopilot_enabled" id="prodaiim_autopilot_enabled" value="1" <?php checked( $autopilot_enabled, 1 ); ?> />
								<span class="piu-toggle-track"></span>
							</label>
						</div>

						<!-- Collapsible Nested Controls -->
						<div id="piu-autopilot-subfields" class="<?php echo $autopilot_enabled ? 'is-active' : 'is-disabled'; ?>" style="<?php echo ! $autopilot_enabled ? 'display: none;' : ''; ?>">
							<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
								<div class="piu-subfield-col">
									<?php $auto_scale = (int) get_option( 'prodaiim_autopilot_scale', 2 ); ?>
									<label for="prodaiim_autopilot_scale" style="display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #0f0f10;"><?php esc_html_e( 'Auto-Pilot Upscale Factor', 'product-image-upscale' ); ?></label>
									<select id="prodaiim_autopilot_scale" name="prodaiim_autopilot_scale" style="width: 100%;">
										<option value="2" <?php selected( $auto_scale, 2 ); ?>><?php esc_html_e( '2x — Fast (Double Resolution)', 'product-image-upscale' ); ?></option>
										<option value="4" <?php selected( $auto_scale, 4 ); ?>><?php esc_html_e( '4x — High Detail (Quadruple)', 'product-image-upscale' ); ?></option>
										<option value="8" <?php selected( $auto_scale, 8 ); ?>><?php esc_html_e( '8x — Ultra HD (Max Quality)', 'product-image-upscale' ); ?></option>
									</select>
								</div>
								<div class="piu-subfield-col">
									<?php $auto_scope = get_option( 'prodaiim_autopilot_scope', 'all' ); ?>
									<label for="prodaiim_autopilot_scope" style="display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #0f0f10;"><?php esc_html_e( 'Image Scope', 'product-image-upscale' ); ?></label>
									<select id="prodaiim_autopilot_scope" name="prodaiim_autopilot_scope" style="width: 100%;">
										<option value="all" <?php selected( $auto_scope, 'all' ); ?>><?php esc_html_e( 'All Images (Featured + Gallery)', 'product-image-upscale' ); ?></option>
										<option value="primary" <?php selected( $auto_scope, 'primary' ); ?>><?php esc_html_e( 'Featured Image Only', 'product-image-upscale' ); ?></option>
									</select>
								</div>
							</div>

							<div style="margin-top: 14px;">
								<?php $auto_notices = get_option( 'prodaiim_autopilot_notices', 'queued_only' ); ?>
								<label for="prodaiim_autopilot_notices" style="display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; color: #0f0f10;"><?php esc_html_e( 'Auto-Pilot Save Notifications', 'product-image-upscale' ); ?></label>
								<select id="prodaiim_autopilot_notices" name="prodaiim_autopilot_notices" style="width: 100%;">
									<option value="queued_only" <?php selected( $auto_notices, 'queued_only' ); ?>><?php esc_html_e( 'Only when images are queued (Recommended — Silent on routine edits)', 'product-image-upscale' ); ?></option>
									<option value="silent" <?php selected( $auto_notices, 'silent' ); ?>><?php esc_html_e( 'Completely Silent (No banners on product save)', 'product-image-upscale' ); ?></option>
									<option value="all" <?php selected( $auto_notices, 'all' ); ?>><?php esc_html_e( 'Always notify on every save (shows confirmation even when images are already optimized)', 'product-image-upscale' ); ?></option>
								</select>
							</div>

							<div style="margin-top: 14px; padding-top: 14px; border-top: 1px dashed #d6d3cd; display: flex; flex-direction: column; gap: 10px;">
								<?php $auto_safe = (int) get_option( 'prodaiim_autopilot_safe_mode', 1 ); ?>
								<label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: #0f0f10; cursor: pointer;">
									<input type="checkbox" name="prodaiim_autopilot_safe_mode" value="1" <?php checked( $auto_safe, 1 ); ?> />
									<span><strong><?php esc_html_e( 'Safe Mode Duplication:', 'product-image-upscale' ); ?></strong> <?php esc_html_e( 'Preserve original files and create new high-res attachments', 'product-image-upscale' ); ?></span>
								</label>

								<?php $auto_low_res = (int) get_option( 'prodaiim_autopilot_only_low_res', 1 ); ?>
								<label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: #0f0f10; cursor: pointer;">
									<input type="checkbox" name="prodaiim_autopilot_only_low_res" value="1" <?php checked( $auto_low_res, 1 ); ?> />
									<span><strong><?php esc_html_e( 'Smart Low-Res Filter:', 'product-image-upscale' ); ?></strong> <?php printf( esc_html__( 'Only upscale images smaller than %dpx (skips already high-res assets)', 'product-image-upscale' ), get_option( 'prodaiim_low_res_threshold', 1000 ) ); ?></span>
								</label>
							</div>
						</div>
					</div>

					<div class="piu-ft">
						<?php submit_button( __( 'Save Settings', 'product-image-upscale' ), 'primary', 'submit', false, array( 'id' => 'piu-save' ) ); ?>
					</div>
				</form>
			</div>

			<?php
			if ( 0 === $pending_count ) {
				$this->render_cleanup_card( $pending_cleanup );
			}
			?>

			<?php
			$credit_requests = get_option( 'prodaiim_credit_requests', array() );
			if ( ! empty( $credit_requests ) && is_array( $credit_requests ) ) :
				$recent_reqs = array_reverse( array_slice( $credit_requests, -5 ) );
			?>
			<!-- Credit Requests Card -->
			<div class="piu-card">
				<div class="piu-card-hd">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
					<span><?php esc_html_e( 'Evaluation Trial Credit Requests', 'product-image-upscale' ); ?></span>
				</div>
				<div style="padding: 18px 24px;">
				<p class="piu-hint" style="margin-top: 0; margin-bottom: 12px;">
					<?php esc_html_e( 'Trial credit requests submitted for large catalog testing. Requests are reviewed and processed within 24 hours.', 'product-image-upscale' ); ?>
				</p>
				<div style="overflow-x: auto;">
					<table class="widefat striped" style="border: 1px solid #e6e4df; border-radius: 8px;">
						<thead>
							<tr>
								<th style="font-weight: 600; padding: 10px 12px;"><?php esc_html_e( 'Date', 'product-image-upscale' ); ?></th>
								<th style="font-weight: 600; padding: 10px 12px;"><?php esc_html_e( 'Contact Email', 'product-image-upscale' ); ?></th>
								<th style="font-weight: 600; padding: 10px 12px;"><?php esc_html_e( 'Volume', 'product-image-upscale' ); ?></th>
								<th style="font-weight: 600; padding: 10px 12px;"><?php esc_html_e( 'Notes / Feedback', 'product-image-upscale' ); ?></th>
								<th style="font-weight: 600; padding: 10px 12px;"><?php esc_html_e( 'Status', 'product-image-upscale' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $recent_reqs as $r ) : ?>
								<tr>
									<td style="padding: 10px 12px; font-variant-numeric: tabular-nums;"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), isset( $r['time'] ) ? $r['time'] : time() ) ); ?></td>
									<td style="padding: 10px 12px;"><?php echo esc_html( isset( $r['email'] ) ? $r['email'] : '-' ); ?></td>
									<td style="padding: 10px 12px; font-variant-numeric: tabular-nums;"><?php echo esc_html( isset( $r['volume'] ) ? $r['volume'] : '-' ); ?></td>
									<td style="padding: 10px 12px; max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?php echo esc_attr( isset( $r['feedback'] ) ? $r['feedback'] : '' ); ?>">
										<?php echo esc_html( isset( $r['feedback'] ) ? $r['feedback'] : '-' ); ?>
									</td>
									<td style="padding: 10px 12px;">
										<span class="piu-badge" style="background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 11px; padding: 2px 8px; border-radius: 999px; font-weight: 600;">
											<?php esc_html_e( 'Submitted', 'product-image-upscale' ); ?>
										</span>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				</div>
			</div>
			<?php endif; ?>

			<!-- Help Card -->
			<div class="piu-card piu-card-muted">
				<div class="piu-help">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
					<div>
						<strong><?php esc_html_e( 'Need help getting started?', 'product-image-upscale' ); ?></strong>
						<p class="piu-hint">
							<?php
							printf(
								/* translators: %s: link to main site */
								esc_html__( 'Visit %s to create your account, grab your API key, and start upscaling product images right from your Media Library.', 'product-image-upscale' ),
								'<a href="' . esc_url( $site_url . '?utm_source=woocommerce&utm_medium=plugin&utm_campaign=help' ) . '" target="_blank" rel="noopener">' . esc_html( PRODAIIM_DOMAIN ) . '</a>'
							);
							?>
						</p>
					</div>
				</div>
			</div>

		</div>
		<?php
	}

	/**
	 * Add Custom Column.
	 */
	public function add_media_columns( $columns ) {
		$columns['prodaiim_upscale'] = __( 'Product Image Upscale', 'product-image-upscale' );
		return $columns;
	}

	/**
	 * Register Meta Box for Edit Attachment Screen.
	 */
	public function add_upscale_meta_box() {
		add_meta_box(
			'prodaiim_upscale_box',
			__( 'Product Image Upscale', 'product-image-upscale' ),
			array( $this, 'render_upscale_meta_box' ),
			'attachment',
			'side',
			'high'
		);
	}

	/**
	 * Render Meta Box Content.
	 */
	public function render_upscale_meta_box( $post ) {
		echo '<div style="padding: 10px 0;">';
		$this->render_upscale_ui( $post->ID );
		echo '</div>';
	}

	/**
	 * Register Product Upscaler Meta Box on WooCommerce Product Edit Screen.
	 *
	 * @param WP_Post $post Product post object.
	 */
	public function add_product_upscale_meta_box( $post ) {
		add_meta_box(
			'prodaiim_product_images_box',
			__( 'AI Product Image Upscaler', 'product-image-upscale' ),
			array( $this, 'render_product_upscale_meta_box' ),
			'product',
			'normal',
			'high'
		);
	}

	/**
	 * Render Product Upscaler Meta Box.
	 *
	 * @param WP_Post $post Product post object.
	 */

	/**
	 * Find which blog in a Multisite network contains the given attachment ID.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return int Blog ID or 0 if not found / single site.
	 */
	public function locate_attachment_blog_id( $attachment_id, $hint_url = '' ) {
		if ( ! is_multisite() ) {
			return 0;
		}

		$current_blog_id = get_current_blog_id();

		// Check if it exists on current site AND has valid metadata or attached file
		$current_post = get_post( $attachment_id );
		$current_meta = wp_get_attachment_metadata( $attachment_id );
		if ( $current_post && 'attachment' === $current_post->post_type && ! empty( $current_meta ) ) {
			return $current_blog_id;
		}

		static $blog_id_cache = array();
		if ( isset( $blog_id_cache[ $attachment_id ] ) ) {
			return $blog_id_cache[ $attachment_id ];
		}

		// 1. Check hint URL: In WordPress Multisite, subsite uploads contain /uploads/sites/{id}/ or /blogs.dir/{id}/
		if ( ! empty( $hint_url ) ) {
			if ( preg_match( '#/uploads/sites/(\d+)/#i', $hint_url, $url_matches ) || preg_match( '#/blogs\.dir/(\d+)/#i', $hint_url, $url_matches ) ) {
				$candidate_bid = (int) $url_matches[1];
				if ( $candidate_bid > 0 ) {
					switch_to_blog( $candidate_bid );
					$p = get_post( $attachment_id );
					$m = wp_get_attachment_metadata( $attachment_id );
					restore_current_blog();
					if ( ( $p && 'attachment' === $p->post_type ) || ! empty( $m ) ) {
						$blog_id_cache[ $attachment_id ] = $candidate_bid;
						return $candidate_bid;
					}
				}
			}
		}

		// 2. Check Network Media Library / Multisite Global Media site ID
		$media_site_id = (int) apply_filters( 'network-media-library/site_id', 0 );
		if ( ! $media_site_id ) {
			$media_site_id = (int) apply_filters( 'global_media.site_id', 0 );
		}
		if ( ! $media_site_id && defined( 'NETWORK_MEDIA_LIBRARY_SITE_ID' ) ) {
			$media_site_id = (int) NETWORK_MEDIA_LIBRARY_SITE_ID;
		}
		if ( $media_site_id && $media_site_id !== $current_blog_id ) {
			switch_to_blog( $media_site_id );
			$p = get_post( $attachment_id );
			$m = wp_get_attachment_metadata( $attachment_id );
			restore_current_blog();
			if ( ( $p && 'attachment' === $p->post_type ) || ! empty( $m ) ) {
				$blog_id_cache[ $attachment_id ] = $media_site_id;
				return $media_site_id;
			}
		}

		// 3. Check Main Network Site (usually Blog ID 1)
		$main_site_id = (int) get_main_site_id();
		if ( ! $main_site_id ) {
			$main_site_id = 1;
		}
		if ( $main_site_id !== $current_blog_id && $main_site_id !== $media_site_id ) {
			switch_to_blog( $main_site_id );
			$p = get_post( $attachment_id );
			$m = wp_get_attachment_metadata( $attachment_id );
			restore_current_blog();
			if ( ( $p && 'attachment' === $p->post_type ) || ! empty( $m ) ) {
				$blog_id_cache[ $attachment_id ] = $main_site_id;
				return $main_site_id;
			}
		}

		// 4. Check other sites in the network
		if ( function_exists( 'get_sites' ) ) {
			$sites = get_sites( array( 'number' => 100, 'fields' => 'ids' ) );
			foreach ( $sites as $bid ) {
				$bid = (int) $bid;
				if ( $bid === $current_blog_id || $bid === $media_site_id || $bid === $main_site_id ) {
					continue;
				}
				switch_to_blog( $bid );
				$p = get_post( $attachment_id );
				$m = wp_get_attachment_metadata( $attachment_id );
				restore_current_blog();
				if ( ( $p && 'attachment' === $p->post_type ) || ! empty( $m ) ) {
					$blog_id_cache[ $attachment_id ] = $bid;
					return $bid;
				}
			}
		}

		// 5. Fallback: if post exists on current site even without meta, return current site
		if ( $current_post && 'attachment' === $current_post->post_type ) {
			$blog_id_cache[ $attachment_id ] = $current_blog_id;
			return $current_blog_id;
		}

		$blog_id_cache[ $attachment_id ] = 0;
		return 0;
	}

	/**
	 * Get attachment information, with full WordPress Multisite & cross-site support.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|false Attachment info or false if not found.
	 */
	public function get_attachment_info( $attachment_id, $force_refresh = false ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 ) {
			return false;
		}

		static $info_cache = array();
		$current_blog_id   = is_multisite() ? get_current_blog_id() : 1;
		$cache_key         = $current_blog_id . '_' . $attachment_id;

		if ( ! $force_refresh && isset( $info_cache[ $cache_key ] ) ) {
			return $info_cache[ $cache_key ];
		}

		$info          = false;
		$owner_blog_id = $current_blog_id;
		$url           = '';
		$thumb         = '';
		$width         = 0;
		$height        = 0;
		$file_path     = '';
		$filesize      = '';
		$is_upscaled   = false;

		// 1. Primary retrieval: wp_get_attachment_image_src for 'full'
		// In WordPress core and cross-site media plugins (such as Network Media Library),
		// wp_get_attachment_image_src runs through 'image_downsize' and returns array( $url, $width, $height, $is_intermediate )
		$src_full = wp_get_attachment_image_src( $attachment_id, 'full' );
		if ( is_array( $src_full ) && ! empty( $src_full[0] ) ) {
			$url    = $src_full[0];
			$width  = ! empty( $src_full[1] ) ? (int) $src_full[1] : 0;
			$height = ! empty( $src_full[2] ) ? (int) $src_full[2] : 0;
		}

		if ( empty( $url ) ) {
			$url = wp_get_attachment_url( $attachment_id );
		}
		if ( empty( $url ) ) {
			$url = wp_get_attachment_image_url( $attachment_id, 'full' );
		}

		// Thumbnail URL
		$src_medium = wp_get_attachment_image_src( $attachment_id, 'medium' );
		if ( is_array( $src_medium ) && ! empty( $src_medium[0] ) ) {
			$thumb = $src_medium[0];
		} else {
			$thumb = wp_get_attachment_image_url( $attachment_id, 'medium' );
			if ( ! $thumb ) {
				$thumb = wp_get_attachment_thumb_url( $attachment_id );
			}
		}
		if ( empty( $thumb ) ) {
			$thumb = $url;
		}

		// Local metadata and file path
		$meta      = wp_get_attachment_metadata( $attachment_id );
		$file_path = get_attached_file( $attachment_id );
		if ( ( $width <= 0 || $height <= 0 ) && ! empty( $meta ) ) {
			if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$width  = (int) $meta['width'];
				$height = (int) $meta['height'];
			}
		}
		if ( $file_path && file_exists( $file_path ) ) {
			$filesize = size_format( (int) @filesize( $file_path ) );
		}
		$is_upscaled = (bool) get_post_meta( $attachment_id, '_prodaiim_is_upscaled', true );

		// 2. Multisite Cross-site owner blog resolution:
		// If in Multisite and either dimensions are missing, or file/meta is missing locally
		if ( is_multisite() && ( $width <= 0 || $height <= 0 || empty( $meta ) || ! $file_path || ! file_exists( $file_path ) ) ) {
			$found_blog_id = $this->locate_attachment_blog_id( $attachment_id, $url );
			if ( $found_blog_id && $found_blog_id !== $current_blog_id ) {
				$owner_blog_id = $found_blog_id;
				switch_to_blog( $owner_blog_id );
				$meta_switched      = wp_get_attachment_metadata( $attachment_id );
				$file_path_switched = get_attached_file( $attachment_id );
				$is_up_switched     = (bool) get_post_meta( $attachment_id, '_prodaiim_is_upscaled', true );
				$src_switched       = wp_get_attachment_image_src( $attachment_id, 'full' );

				if ( is_array( $src_switched ) && ! empty( $src_switched[0] ) ) {
					if ( empty( $url ) ) {
						$url = $src_switched[0];
					}
					if ( $width <= 0 && ! empty( $src_switched[1] ) ) {
						$width = (int) $src_switched[1];
					}
					if ( $height <= 0 && ! empty( $src_switched[2] ) ) {
						$height = (int) $src_switched[2];
					}
				}

				if ( ! empty( $meta_switched ) ) {
					$meta = $meta_switched;
					if ( $width <= 0 && ! empty( $meta_switched['width'] ) ) {
						$width = (int) $meta_switched['width'];
					}
					if ( $height <= 0 && ! empty( $meta_switched['height'] ) ) {
						$height = (int) $meta_switched['height'];
					}
				}

				if ( $file_path_switched && file_exists( $file_path_switched ) ) {
					$file_path = $file_path_switched;
					if ( empty( $filesize ) ) {
						$filesize = size_format( (int) @filesize( $file_path ) );
					}
				}

				if ( $is_up_switched ) {
					$is_upscaled = true;
				}

				restore_current_blog();
			}
		}

		// 3. Fallback: If URL still not found, check post GUID across network
		if ( empty( $url ) && is_multisite() && ! empty( $owner_blog_id ) ) {
			switch_to_blog( $owner_blog_id );
			$post_obj = get_post( $attachment_id );
			if ( $post_obj && ! empty( $post_obj->guid ) ) {
				$url = $post_obj->guid;
			}
			restore_current_blog();
		}

		// 4. Disk Path Resolution via WP_CONTENT_DIR:
		// In WordPress Multisite, all subsites share the same filesystem under WP_CONTENT_DIR.
		// If $file_path is missing or doesn't exist on disk, resolve it directly from the URL.
		if ( ( ! $file_path || ! file_exists( $file_path ) ) && ! empty( $url ) ) {
			$url_path = parse_url( $url, PHP_URL_PATH );
			if ( $url_path ) {
				$pos = strpos( $url_path, '/wp-content/' );
				if ( false !== $pos ) {
					$relative_sub = substr( $url_path, $pos + strlen( '/wp-content/' ) );
					$disk_cand    = WP_CONTENT_DIR . '/' . ltrim( $relative_sub, '/' );
					if ( file_exists( $disk_cand ) ) {
						$file_path = $disk_cand;
					}
				}
			}
		}

		// 5. Physical image inspection for dimensions & filesize
		if ( $file_path && file_exists( $file_path ) ) {
			if ( $width <= 0 || $height <= 0 ) {
				$img_size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file_path ) : @getimagesize( $file_path );
				if ( is_array( $img_size ) && ! empty( $img_size[0] ) && ! empty( $img_size[1] ) ) {
					$width  = (int) $img_size[0];
					$height = (int) $img_size[1];
				}
			}
			if ( empty( $filesize ) ) {
				$f_bytes = (int) @filesize( $file_path );
				if ( $f_bytes > 0 ) {
					$filesize = size_format( $f_bytes );
				}
			}
		}

		// 6. Filesize fallback from metadata
		if ( empty( $filesize ) && ! empty( $meta['filesize'] ) ) {
			$filesize = size_format( (int) $meta['filesize'] );
		}

		// 7. Fast Remote Header fallback (if hosted on S3/CDN/remote without local disk file)
		if ( ( $width <= 0 || $height <= 0 || empty( $filesize ) ) && ! empty( $url ) && 0 === strpos( $url, 'http' ) ) {
			static $remote_fetch_count = 0;
			$dim_transient_key = 'piu_dim_' . md5( $attachment_id . '_' . $url );
			$cached_remote_dim = $force_refresh ? false : get_transient( $dim_transient_key );
			if ( is_array( $cached_remote_dim ) ) {
				if ( $width <= 0 && ! empty( $cached_remote_dim['width'] ) ) {
					$width = (int) $cached_remote_dim['width'];
				}
				if ( $height <= 0 && ! empty( $cached_remote_dim['height'] ) ) {
					$height = (int) $cached_remote_dim['height'];
				}
				if ( empty( $filesize ) && ! empty( $cached_remote_dim['filesize'] ) ) {
					$filesize = $cached_remote_dim['filesize'];
				}
			} elseif ( $remote_fetch_count < 3 ) {
				$remote_fetch_count++;
				// Fast range fetch (first 32KB is plenty for JPEG, PNG, WEBP, GIF headers)
				$remote_res = wp_safe_remote_get( $url, array(
					'timeout'     => 2,
					'redirection' => 2,
					'headers'     => array(
						'Range'      => 'bytes=0-32767',
						'User-Agent' => 'WordPress/ProductImageUpscale',
					),
				) );

				$res_code = is_wp_error( $remote_res ) ? 0 : (int) wp_remote_retrieve_response_code( $remote_res );

				if ( ! is_wp_error( $remote_res ) && ( 200 === $res_code || 206 === $res_code ) ) {
					$chunk = wp_remote_retrieve_body( $remote_res );
					if ( ! empty( $chunk ) && function_exists( 'getimagesizefromstring' ) ) {
						$chunk_size = @getimagesizefromstring( $chunk );
						if ( is_array( $chunk_size ) && ! empty( $chunk_size[0] ) && ! empty( $chunk_size[1] ) ) {
							if ( $width <= 0 ) {
								$width = (int) $chunk_size[0];
							}
							if ( $height <= 0 ) {
								$height = (int) $chunk_size[1];
							}
						}
					}
					if ( empty( $filesize ) ) {
						$content_range = wp_remote_retrieve_header( $remote_res, 'content-range' );
						if ( $content_range && preg_match( '#/(\d+)$#', $content_range, $cr_match ) ) {
							$filesize = size_format( (int) $cr_match[1] );
						} else {
							$content_len = wp_remote_retrieve_header( $remote_res, 'content-length' );
							if ( $content_len && (int) $content_len > 32767 ) {
								$filesize = size_format( (int) $content_len );
							}
						}
					}
					set_transient( $dim_transient_key, array(
						'width'    => $width,
						'height'   => $height,
						'filesize' => $filesize,
					), WEEK_IN_SECONDS );
				} else {
					// Cache failure/non-200 for 1 hour to prevent blocking future page loads
					set_transient( $dim_transient_key, array(
						'width'    => 0,
						'height'   => 0,
						'filesize' => '',
					), HOUR_IN_SECONDS );
				}
			}
		}

		if ( ! empty( $url ) ) {
			$info = array(
				'id'          => $attachment_id,
				'blog_id'     => $owner_blog_id,
				'url'         => $url,
				'thumb_url'   => $thumb,
				'width'       => $width,
				'height'      => $height,
				'file_path'   => $file_path ? $file_path : '',
				'filesize'    => $filesize,
				'is_upscaled' => $is_upscaled,
			);
		}

		$info_cache[ $cache_key ] = $info;
		return $info;
	}


	/**
	 * Retrieve all images for a product including featured image, gallery, and variations.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $scope      'all' or 'primary'.
	 * @return array List of image data arrays.
	 */
	public function get_product_all_images( $product_id, $scope = 'all' ) {
		$product_id = (int) $product_id;
		$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$images_map = array();

		// 1. Primary image
		$main_id = $product ? (int) $product->get_image_id() : 0;
		if ( ! $main_id ) {
			$main_id = (int) get_post_thumbnail_id( $product_id );
		}

		if ( $main_id > 0 ) {
			$main_info = $this->get_attachment_info( $main_id );
			if ( $main_info && ! empty( $main_info['url'] ) ) {
				$images_map[ $main_id ] = array(
					'id'               => $main_id,
					'blog_id'          => $main_info['blog_id'],
					'url'              => $main_info['url'],
					'thumb_url'        => $main_info['thumb_url'],
					'width'            => $main_info['width'],
					'height'           => $main_info['height'],
					'file_path'        => $main_info['file_path'],
					'filesize'         => $main_info['filesize'],
					'is_upscaled'      => $main_info['is_upscaled'],
					'role'             => 'primary',
					'is_primary'       => true,
					'is_gallery'       => false,
					'is_variation'     => false,
					'variation_ids'    => array(),
					'variation_labels' => array(),
					'variation_name'   => '',
				);
			}
		}

		if ( 'primary' === $scope ) {
			return array_values( $images_map );
		}

		// 2. Gallery images
		$gallery_ids = array();
		if ( $product ) {
			$gallery_ids = $product->get_gallery_image_ids();
		}
		if ( empty( $gallery_ids ) ) {
			$gallery_raw = get_post_meta( $product_id, '_product_image_gallery', true );
			if ( is_array( $gallery_raw ) ) {
				$gallery_ids = array_filter( array_map( 'intval', $gallery_raw ) );
			} elseif ( is_string( $gallery_raw ) && '' !== trim( $gallery_raw ) ) {
				$gallery_ids = array_filter( array_map( 'intval', explode( ',', $gallery_raw ) ) );
			}
		}

		foreach ( $gallery_ids as $gid ) {
			$gid = (int) $gid;
			if ( $gid <= 0 ) {
				continue;
			}
			$g_info = $this->get_attachment_info( $gid );
			if ( ! $g_info || empty( $g_info['url'] ) ) {
				continue;
			}
			if ( isset( $images_map[ $gid ] ) ) {
				$images_map[ $gid ]['is_gallery'] = true;
			} else {
				$images_map[ $gid ] = array(
					'id'               => $gid,
					'blog_id'          => $g_info['blog_id'],
					'url'              => $g_info['url'],
					'thumb_url'        => $g_info['thumb_url'],
					'width'            => $g_info['width'],
					'height'           => $g_info['height'],
					'file_path'        => $g_info['file_path'],
					'filesize'         => $g_info['filesize'],
					'is_upscaled'      => $g_info['is_upscaled'],
					'role'             => 'gallery',
					'is_primary'       => false,
					'is_gallery'       => true,
					'is_variation'     => false,
					'variation_ids'    => array(),
					'variation_labels' => array(),
					'variation_name'   => '',
				);
			}
		}

		// 3. Variations
		if ( $product && $product->is_type( 'variable' ) ) {
			$children = $product->get_children();
			if ( ! empty( $children ) ) {
				foreach ( $children as $child_id ) {
					$child_id = (int) $child_id;
					$child_var = wc_get_product( $child_id );
					if ( ! $child_var ) {
						continue;
					}
					$var_img_id = (int) $child_var->get_image_id();
					if ( ! $var_img_id ) {
						$var_img_id = (int) get_post_thumbnail_id( $child_id );
					}
					if ( $var_img_id <= 0 ) {
						continue;
					}
					$v_info = $this->get_attachment_info( $var_img_id );
					if ( ! $v_info || empty( $v_info['url'] ) ) {
						continue;
					}

					$var_desc = '';
					if ( function_exists( 'wc_get_formatted_variation' ) ) {
						$var_desc = wc_get_formatted_variation( $child_var, true, false, false );
					}
					if ( empty( $var_desc ) ) {
						$var_desc = $child_var->get_name();
					}
					if ( empty( $var_desc ) ) {
						/* translators: %d: variation ID */
						$var_desc = sprintf( __( 'Variation #%d', 'product-image-upscale' ), $child_id );
					}

					if ( isset( $images_map[ $var_img_id ] ) ) {
						$images_map[ $var_img_id ]['is_variation'] = true;
						if ( ! in_array( $child_id, $images_map[ $var_img_id ]['variation_ids'], true ) ) {
							$images_map[ $var_img_id ]['variation_ids'][] = $child_id;
							$images_map[ $var_img_id ]['variation_labels'][] = $var_desc;
						}
						if ( empty( $images_map[ $var_img_id ]['variation_name'] ) ) {
							$images_map[ $var_img_id ]['variation_name'] = $var_desc;
						}
					} else {
						$images_map[ $var_img_id ] = array(
							'id'               => $var_img_id,
							'blog_id'          => $v_info['blog_id'],
							'url'              => $v_info['url'],
							'thumb_url'        => $v_info['thumb_url'],
							'width'            => $v_info['width'],
							'height'           => $v_info['height'],
							'file_path'        => $v_info['file_path'],
							'filesize'         => $v_info['filesize'],
							'is_upscaled'      => $v_info['is_upscaled'],
							'role'             => 'variation',
							'is_primary'       => false,
							'is_gallery'       => false,
							'is_variation'     => true,
							'variation_ids'    => array( $child_id ),
							'variation_labels' => array( $var_desc ),
							'variation_name'   => $var_desc,
						);
					}
				}
			}
		}

		return array_values( $images_map );
	}

	/**
	 * Link an upscaled media attachment to a product (primary, gallery, or variations).
	 *
	 * @param int  $product_id     Product ID.
	 * @param int  $old_attach_id  Original attachment ID.
	 * @param int  $new_attach_id  New upscaled attachment ID.
	 * @param bool $set_as_primary Whether explicitly marked to become primary.
	 * @return array Info on what was updated.
	 */
	public function link_upscaled_attachment_to_product( $product_id, $old_attach_id, $new_attach_id, $set_as_primary = false ) {
		$product_id    = (int) $product_id;
		$old_attach_id = (int) $old_attach_id;
		$new_attach_id = (int) $new_attach_id;

		$result = array(
			'is_primary'         => false,
			'gallery_updated'    => false,
			'updated_variations' => array(),
			'new_gallery_ids'    => '',
		);

		if ( $product_id <= 0 || $new_attach_id <= 0 ) {
			return $result;
		}

		$product            = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$current_primary_id = (int) get_post_thumbnail_id( $product_id );

		// 1. Primary Image:
		// If explicitly marked as primary OR the old image was already the primary image
		if ( $set_as_primary || ( $old_attach_id > 0 && $current_primary_id === $old_attach_id ) ) {
			set_post_thumbnail( $product_id, $new_attach_id );
			if ( $product ) {
				$product->set_image_id( $new_attach_id );
				$product->save();
			}
			$result['is_primary'] = true;
		}

		// 2. Gallery Images:
		// If old attachment was in the gallery, replace it in-place!
		$gallery_raw = get_post_meta( $product_id, '_product_image_gallery', true );
		$gallery_ids = array_filter( array_map( 'intval', explode( ',', (string) $gallery_raw ) ) );

		if ( $old_attach_id > 0 && in_array( $old_attach_id, $gallery_ids, true ) ) {
			$updated_gallery = array();
			foreach ( $gallery_ids as $gid ) {
				if ( (int) $gid === $old_attach_id ) {
					$updated_gallery[] = $new_attach_id;
				} else {
					$updated_gallery[] = (int) $gid;
				}
			}
			$gallery_ids = array_values( array_unique( $updated_gallery ) );
			update_post_meta( $product_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
			if ( $product ) {
				$product->set_gallery_image_ids( $gallery_ids );
				$product->save();
			}
			$result['gallery_updated'] = true;
			$result['new_gallery_ids'] = implode( ',', $gallery_ids );
		}

		// 3. Variations:
		if ( $product && $product->is_type( 'variable' ) ) {
			$children = $product->get_children();
			if ( ! empty( $children ) ) {
				foreach ( $children as $child_id ) {
					$child_id   = (int) $child_id;
					$var_img_id = (int) get_post_thumbnail_id( $child_id );
					if ( $var_img_id === $old_attach_id && $old_attach_id > 0 ) {
						set_post_thumbnail( $child_id, $new_attach_id );
						$child_var = wc_get_product( $child_id );
						if ( $child_var ) {
							$child_var->set_image_id( $new_attach_id );
							$child_var->save();
						}
						$result['updated_variations'][] = $child_id;
					}
				}
			}
		}

		// 4. Fallback: If not primary, not in gallery, and not a variation, append to gallery
		if ( ! $result['is_primary'] && ! $result['gallery_updated'] && empty( $result['updated_variations'] ) ) {
			if ( ! in_array( $new_attach_id, $gallery_ids, true ) ) {
				$gallery_ids[] = $new_attach_id;
				update_post_meta( $product_id, '_product_image_gallery', implode( ',', $gallery_ids ) );
				if ( $product ) {
					$product->set_gallery_image_ids( $gallery_ids );
					$product->save();
				}
				$result['gallery_updated'] = true;
				$result['new_gallery_ids'] = implode( ',', $gallery_ids );
			}
		}

		if ( empty( $result['new_gallery_ids'] ) ) {
			$result['new_gallery_ids'] = implode( ',', $gallery_ids );
		}

		return $result;
	}

	public function render_product_upscale_meta_box( $post ) {
		$images = $this->get_product_all_images( $post->ID );

		$default_scale = get_option( 'prodaiim_upscale_factor', 2 );
		$low_res_count = 0;

		foreach ( $images as $img ) {
			$width  = isset( $img['width'] ) ? (int) $img['width'] : 0;
			$height = isset( $img['height'] ) ? (int) $img['height'] : 0;
			if ( self::is_low_res( $width, $height, null, $img['id'] ) ) {
				$low_res_count++;
			}
		}
		?>
		<div class="piu-product-metabox-wrap" data-product-id="<?php echo esc_attr( $post->ID ); ?>">
			<?php
			$auto_scheduled  = (int) get_post_meta( $post->ID, '_prodaiim_autopilot_scheduled', true );
			$is_auto_running = $auto_scheduled && ( ( time() - $auto_scheduled ) < 300 );
			if ( $is_auto_running ) :
			?>
				<div class="piu-autopilot-running-banner" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 10px 14px; margin-bottom: 16px; color: #1d4ed8; font-size: 13px;">
					<div style="display: flex; align-items: center; gap: 10px;">
						<div class="piu-spinner" style="width: 16px; height: 16px; border: 2px solid #bfdbfe; border-top-color: #2563eb; border-radius: 50%; animation: piu-spin 0.8s linear infinite; flex-shrink: 0;"></div>
						<span><strong><?php esc_html_e( 'Auto-Pilot Active:', 'product-image-upscale' ); ?></strong> <?php esc_html_e( 'AI upscaling is currently queued in the background via Action Scheduler.', 'product-image-upscale' ); ?></span>
					</div>
					<button type="button" class="button button-small" onclick="window.location.reload();" style="font-size: 11px;"><?php esc_html_e( 'Refresh Status', 'product-image-upscale' ); ?></button>
				</div>
			<?php endif; ?>
			<?php if ( empty( $images ) ) : ?>
				<div class="piu-empty-state">
					<div class="piu-empty-icon">
						<svg class="piu-icon-lg" fill="none" stroke="currentColor" viewBox="0 0 24 24">
							<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
						</svg>
					</div>
					<div class="piu-empty-content">
						<div class="piu-empty-title"><?php esc_html_e( 'No product images found', 'product-image-upscale' ); ?></div>
						<div class="piu-empty-desc"><?php esc_html_e( 'Please assign a Product Image (Featured Image) or add Gallery Images to upscale them directly with AI. If you just added new images, click \'Update\' above to save them to the product.', 'product-image-upscale' ); ?></div>
					</div>
				</div>
			<?php else : ?>
				<!-- Toolbar Header -->
				<div class="piu-pmb-toolbar">
					<div class="piu-pmb-stats">
						<span class="piu-stat-badge piu-stat-total">
							<?php
							printf(
								/* translators: %d: image count */
								esc_html( _n( '%d Image Found', '%d Images Found', count( $images ), 'product-image-upscale' ) ),
								count( $images )
							);
							?>
						</span>
						<?php if ( $low_res_count > 0 ) : ?>
							<span class="piu-stat-badge piu-stat-warn">
								<?php
								printf(
									/* translators: %d: low resolution count */
									sprintf( esc_html( _n( '%1$d Needs Upscaling (< %2$dpx)', '%1$d Need Upscaling (< %2$dpx)', $low_res_count, 'product-image-upscale' ) ), $low_res_count, get_option( 'prodaiim_low_res_threshold', 1000 ) ),
									$low_res_count
								);
								?>
							</span>
						<?php else : ?>
							<span class="piu-stat-badge piu-stat-ok">
								<?php printf( esc_html__( 'All Images High Res (≥ %dpx)', 'product-image-upscale' ), get_option( 'prodaiim_low_res_threshold', 1000 ) ); ?>
							</span>
						<?php endif; ?>
					</div>

					<div class="piu-pmb-controls">
						<div class="piu-pmb-control-group">
							<label class="piu-control-label"><?php esc_html_e( 'Batch Scale:', 'product-image-upscale' ); ?></label>
							<select class="piu-select piu-global-scale">
								<option value="2" <?php selected( $default_scale, 2 ); ?>><?php esc_html_e( '2x - Fast', 'product-image-upscale' ); ?></option>
								<option value="4" <?php selected( $default_scale, 4 ); ?>><?php esc_html_e( '4x - High Detail', 'product-image-upscale' ); ?></option>
								<option value="8" <?php selected( $default_scale, 8 ); ?>><?php esc_html_e( '8x - Max Quality', 'product-image-upscale' ); ?></option>
							</select>
						</div>

						<div class="piu-pmb-control-group">
							<label class="piu-control-label"><?php esc_html_e( 'Preset:', 'product-image-upscale' ); ?></label>
							<select class="piu-select piu-global-texture">
								<option value=""><?php esc_html_e( 'Standard Product', 'product-image-upscale' ); ?></option>
								<option value="Model"><?php esc_html_e( 'Model / Portrait', 'product-image-upscale' ); ?></option>
							</select>
						</div>

						<button type="button" class="piu-btn-primary piu-bulk-upscale-btn" disabled>
							<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24">
								<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/>
							</svg>
							<span><?php esc_html_e( 'Upscale Selected', 'product-image-upscale' ); ?> (<span class="piu-selected-count">0</span>)</span>
						</button>
					</div>
				</div>

				<!-- Safety & Options Bar -->
				<div class="piu-pmb-options-bar">
					<?php $default_meta_safe = (bool) get_option( 'prodaiim_safe_mode', 0 ); ?>
					<label class="piu-checkbox-label" title="<?php esc_attr_e( 'Creates a new media attachment file instead of overwriting the original file.', 'product-image-upscale' ); ?>">
						<input type="checkbox" class="piu-global-safe-mode" <?php checked( $default_meta_safe ); ?>>
						<strong><?php esc_html_e( 'Safe Duplication:', 'product-image-upscale' ); ?></strong>
						<span><?php esc_html_e( 'Create new high-res image & preserve original', 'product-image-upscale' ); ?></span>
					</label>

					<label class="piu-select-all-label">
						<input type="checkbox" class="piu-select-all-checkbox">
						<span><?php esc_html_e( 'Select All Images', 'product-image-upscale' ); ?></span>
					</label>
				</div>

				<!-- Batch Progress Bar -->
				<div class="piu-bulk-progress-wrap" style="display:none;">
					<div class="piu-bulk-progress-bar"><div class="piu-bulk-progress-fill" style="width:0%;"></div></div>
					<div class="piu-bulk-progress-text"></div>
				</div>

				<!-- Image Cards Grid -->
				<div class="piu-image-grid">
					<?php foreach ( $images as $img ) :
						$img_id       = $img['id'];
						$width        = isset( $img['width'] ) ? (int) $img['width'] : 0;
						$height       = isset( $img['height'] ) ? (int) $img['height'] : 0;
						$threshold    = get_option( 'prodaiim_low_res_threshold', 1000 );
						$is_low_res   = self::is_low_res( $width, $height, $threshold, $img_id );
						$is_upscaled  = ! empty( $img['is_upscaled'] );
						$full_url     = $img['url'];
						$thumb_src    = ! empty( $img['thumb_url'] ) ? $img['thumb_url'] : $img['url'];
						$is_primary   = ( 'primary' === $img['role'] );
						$is_variation = ( 'variation' === $img['role'] );
						$var_name     = ! empty( $img['variation_name'] ) ? $img['variation_name'] : '';
						$var_ids_str  = ! empty( $img['variation_ids'] ) ? implode( ',', $img['variation_ids'] ) : '';
						$file_size    = ! empty( $img['filesize'] ) ? $img['filesize'] : '';
						?>
						<div class="piu-image-card <?php echo $is_primary ? 'piu-card-primary' : ( $is_variation ? 'piu-card-variation' : '' ); ?>" data-id="<?php echo esc_attr( $img_id ); ?>" data-role="<?php echo esc_attr( $img['role'] ); ?>" <?php if ( ! empty( $var_ids_str ) ) : ?>data-variation-ids="<?php echo esc_attr( $var_ids_str ); ?>"<?php endif; ?>>
							
							<div class="piu-card-preview-area">
								<a href="<?php echo esc_url( $full_url ); ?>" target="_blank" class="piu-preview-link" title="<?php esc_attr_e( 'View original full size image', 'product-image-upscale' ); ?>">
									<?php if ( $thumb_src ) : ?>
										<img src="<?php echo esc_url( $thumb_src ); ?>" alt="" class="piu-preview-img">
									<?php else : ?>
										<div class="piu-preview-placeholder"><?php esc_html_e( 'Preview unavailable', 'product-image-upscale' ); ?></div>
									<?php endif; ?>
									<span class="piu-view-full-badge">
										<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
										<span><?php esc_html_e( 'View Full', 'product-image-upscale' ); ?></span>
									</span>
								</a>

								<!-- Overlays -->
								<div class="piu-card-overlay-top-left">
									<input type="checkbox" class="piu-card-checkbox" value="<?php echo esc_attr( $img_id ); ?>">
								</div>
								
								<div class="piu-card-overlay-top-right piu-card-badges">
									<?php if ( $is_upscaled ) : ?>
										<span class="piu-status-pill piu-status-done">
											<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
											<span><?php esc_html_e( 'Upscaled', 'product-image-upscale' ); ?></span>
										</span>
									<?php elseif ( $is_low_res ) : ?>
										<span class="piu-status-pill piu-status-warn">
											<span><?php esc_html_e( 'Low Res', 'product-image-upscale' ); ?></span>
										</span>
									<?php endif; ?>
								</div>

								<div class="piu-card-overlay-bottom-left">
									<?php if ( $is_primary ) : ?>
										<span class="piu-badge piu-badge-primary"><?php esc_html_e( 'Main Image', 'product-image-upscale' ); ?></span>
									<?php elseif ( $is_variation ) : ?>
										<span class="piu-badge piu-badge-variation" title="<?php echo esc_attr( ! empty( $img['variation_labels'] ) ? implode( ', ', $img['variation_labels'] ) : $var_name ); ?>"><?php echo esc_html( $var_name ); ?></span>
									<?php endif; ?>
								</div>
							</div>

							<div class="piu-card-content">
								<div class="piu-card-meta-compact">
									<span class="piu-dim-val">
										<?php echo ( $width && $height ) ? esc_html( $width . ' × ' . $height . ' px' ) : esc_html__( 'Unknown', 'product-image-upscale' ); ?>
									</span>
									<?php if ( $file_size ) : ?>
										<span class="piu-meta-separator">•</span>
										<span class="piu-size-val"><?php echo esc_html( $file_size ); ?></span>
									<?php endif; ?>
								</div>

								<!-- Action Area -->
								<div class="piu-card-actions piu-action-wrapper" data-id="<?php echo esc_attr( $img_id ); ?>" data-product-id="<?php echo esc_attr( $post->ID ); ?>">
									<div class="piu-row piu-gap-1 piu-card-selectors">
										<select class="piu-select piu-scale" style="flex:1;">
											<option value="2" <?php selected( $default_scale, 2 ); ?>><?php esc_html_e( '2x', 'product-image-upscale' ); ?></option>
											<option value="4" <?php selected( $default_scale, 4 ); ?>><?php esc_html_e( '4x', 'product-image-upscale' ); ?></option>
											<option value="8" <?php selected( $default_scale, 8 ); ?>><?php esc_html_e( '8x', 'product-image-upscale' ); ?></option>
										</select>
										<select class="piu-select piu-texture" style="flex:1;">
											<option value=""><?php esc_html_e( 'Standard', 'product-image-upscale' ); ?></option>
											<option value="Model"><?php esc_html_e( 'Model', 'product-image-upscale' ); ?></option>
										</select>
									</div>

									<div class="piu-action-row" style="display:flex; gap:8px; align-items:center;">
										<button type="button" class="piu-btn-primary piu-upscale-btn piu-card-upscale-btn" style="flex:1; justify-content:center;">
											<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24">
												<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/>
											</svg>
											<span><?php esc_html_e( 'Upscale', 'product-image-upscale' ); ?></span>
										</button>
										<?php if ( ! $is_primary ) : ?>
											<label class="piu-set-primary-compact" title="<?php esc_attr_e( 'Set as Main Product Image', 'product-image-upscale' ); ?>" style="cursor:pointer; position:relative; width:36px; height:36px; display:flex; align-items:center; justify-content:center; border:1px solid #e6e4df; border-radius:8px; color:#787671; transition:all 0.2s;">
												<input type="checkbox" class="piu-set-primary-checkbox" style="position:absolute; opacity:0; width:0; height:0;">
												<svg class="piu-icon-sm piu-star-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/></svg>
											</label>
										<?php endif; ?>
									</div>
									<?php if ( $is_upscaled && $this->has_original_backup( $img_id ) ) : ?>
										<div class="piu-restore-row" style="margin-top:6px;">
											<button type="button" class="button button-small piu-restore-btn" style="width:100%; justify-content:center; font-size:11px;">
												<?php esc_html_e( 'Restore Original', 'product-image-upscale' ); ?>
											</button>
										</div>
									<?php endif; ?>
									<div class="piu-feedback"></div>
								</div>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Custom Column.
	 */
	public function manage_media_custom_column( $column_name, $post_id ) {
		if ( 'prodaiim_upscale' !== $column_name ) {
			return;
		}
		$this->render_upscale_ui( $post_id );
	}

	/**
	 * Verify whether an attachment belongs to a given WooCommerce product (featured, gallery, variation, or post_parent).
	 *
	 * @param int $product_id WooCommerce product post ID.
	 * @param int $attach_id  Attachment post ID.
	 * @return bool
	 */
	private function attachment_belongs_to_product( $product_id, $attach_id ) {
		$product_id = (int) $product_id;
		$attach_id  = (int) $attach_id;
		if ( $product_id <= 0 || $attach_id <= 0 ) {
			return false;
		}

		$images = $this->get_product_all_images( $product_id, 'all' );
		foreach ( $images as $img ) {
			if ( isset( $img['id'] ) && (int) $img['id'] === $attach_id ) {
				return true;
			}
		}

		return (int) wp_get_post_parent_id( $attach_id ) === $product_id;
	}

	/**
	 * Verify current user has edit_post capability for both attachment and optional bound product.
	 *
	 * @param int $attach_id  Attachment post ID.
	 * @param int $product_id Optional product post ID (0 for Media Library).
	 * @return array|WP_Error Array with resolved owner_blog_id on success, or WP_Error on failure.
	 */
	private function current_user_can_access_attachment_and_product( $attach_id, $product_id = 0 ) {
		$attach_id  = (int) $attach_id;
		$product_id = (int) $product_id;

		if ( $attach_id <= 0 ) {
			return new WP_Error( 'invalid_attachment', __( 'Invalid Image.', 'product-image-upscale' ) );
		}

		if ( $product_id > 0 ) {
			if ( 'product' !== get_post_type( $product_id ) ) {
				return new WP_Error( 'invalid_product', __( 'Invalid product.', 'product-image-upscale' ) );
			}
			if ( ! current_user_can( 'edit_post', $product_id ) ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to edit this product.', 'product-image-upscale' ) );
			}
			if ( ! $this->attachment_belongs_to_product( $product_id, $attach_id ) ) {
				return new WP_Error( 'product_mismatch', __( 'This image does not belong to the specified product.', 'product-image-upscale' ) );
			}
		}

		$owner_blog_id = is_multisite() ? $this->locate_attachment_blog_id( $attach_id ) : 0;
		$switched      = false;
		if ( is_multisite() && $owner_blog_id && (int) $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( (int) $owner_blog_id );
			$switched = true;
		}

		$valid_attachment = ( 'attachment' === get_post_type( $attach_id ) );
		$can_edit_attach  = $valid_attachment && current_user_can( 'edit_post', $attach_id );

		if ( $switched ) {
			restore_current_blog();
		}

		if ( ! $valid_attachment ) {
			return new WP_Error( 'invalid_attachment', __( 'Invalid Image.', 'product-image-upscale' ) );
		}
		if ( ! $can_edit_attach ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to edit this image.', 'product-image-upscale' ) );
		}

		return array(
			'owner_blog_id' => $owner_blog_id ? (int) $owner_blog_id : ( is_multisite() ? get_current_blog_id() : 1 ),
		);
	}

	/**
	 * Resolve validated backup file path within WordPress uploads directory for an attachment.
	 *
	 * @param int $attach_id Attachment post ID.
	 * @return string|false Backup path if present inside uploads, false otherwise.
	 */
	private function get_valid_backup_file_path( $attach_id ) {
		$backup_file = get_post_meta( (int) $attach_id, '_prodaiim_original_file', true );
		if ( empty( $backup_file ) || ! is_string( $backup_file ) || ! file_exists( $backup_file ) || ! is_readable( $backup_file ) ) {
			return false;
		}
		$real_backup = realpath( $backup_file );
		$upload_dir  = wp_upload_dir();
		$real_base   = ! empty( $upload_dir['basedir'] ) ? realpath( $upload_dir['basedir'] ) : false;
		if ( ! $real_backup || ! $real_base ) {
			return false;
		}
		$norm_backup = wp_normalize_path( $real_backup );
		$norm_base   = trailingslashit( wp_normalize_path( $real_base ) );
		if ( 0 !== strpos( $norm_backup, $norm_base ) ) {
			return false;
		}
		return $real_backup;
	}

	/**
	 * Check whether a valid _prodaiim_original_file backup exists on disk for an attachment.
	 *
	 * @param int $attach_id Attachment ID.
	 * @return bool
	 */
	public function has_original_backup( $attach_id ) {
		$attach_id = (int) $attach_id;
		if ( $attach_id <= 0 ) {
			return false;
		}
		$owner_blog_id = is_multisite() ? $this->locate_attachment_blog_id( $attach_id ) : 0;
		$switched      = false;
		if ( is_multisite() && $owner_blog_id && (int) $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( (int) $owner_blog_id );
			$switched = true;
		}
		$has = ( false !== $this->get_valid_backup_file_path( $attach_id ) );
		if ( $switched ) {
			restore_current_blog();
		}
		return $has;
	}

	/**
	 * Shared UI Rendering Logic.
	 */
	private function render_upscale_ui( $post_id ) {
		if ( ! wp_attachment_is_image( $post_id ) ) {
			return;
		}

		$mime_type = get_post_mime_type( $post_id );
		if ( 'image/gif' === $mime_type ) {
			echo '<div class="piu-status-pill piu-status-warn"><span>' . esc_html__( 'GIF not supported', 'product-image-upscale' ) . '</span></div>';
			return;
		}

		$is_upscaled = get_post_meta( $post_id, '_prodaiim_is_upscaled', true );

		if ( $is_upscaled ) {
			$has_backup = $this->has_original_backup( $post_id ) && current_user_can( 'edit_post', $post_id );
			echo '<div class="piu-action-wrapper" data-id="' . esc_attr( $post_id ) . '">';
			echo '<div class="piu-status-pill piu-status-done">';
			echo '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>';
			echo '<span>' . esc_html__( 'Upscaled', 'product-image-upscale' ) . '</span>';
			echo '</div>';
			if ( $has_backup ) {
				echo '<div class="piu-restore-row" style="margin-top:6px;">';
				echo '<button type="button" class="button button-small piu-restore-btn">' . esc_html__( 'Restore Original', 'product-image-upscale' ) . '</button>';
				echo '</div>';
			}
			echo '<div class="piu-feedback"></div>';
			echo '</div>';
			return;
		}

		$metadata  = wp_get_attachment_metadata( $post_id );
		$file_path = get_attached_file( $post_id );
		$file_size = $file_path && file_exists( $file_path ) ? filesize( $file_path ) : 0;
		$max_size  = 50 * 1024 * 1024;

		if ( $file_size > $max_size ) {
			$reason = sprintf(
				/* translators: %s: file size */
				__( 'Too large: %s (max 50 MB)', 'product-image-upscale' ),
				sprintf( '%.1f MB', $file_size / 1024 / 1024 )
			);
			echo '<div class="piu-status-pill piu-status-warn"><span>' . esc_html( $reason ) . '</span></div>';
			return;
		}

		$default_scale = get_option( 'prodaiim_upscale_factor', 2 );
		?>
		<div class="piu-col piu-gap-2 piu-action-wrapper" data-id="<?php echo esc_attr( $post_id ); ?>">
			<button class="piu-btn-primary piu-upscale-btn" style="width: 100%; justify-content: center;">
				<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24">
					<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/>
				</svg>
				<span><?php esc_html_e( 'Upscale', 'product-image-upscale' ); ?></span>
			</button>
			<div class="piu-col piu-gap-1">
				<div class="piu-row piu-items-center piu-gap-1 piu-text-xs piu-text-muted">
					<span><?php esc_html_e( 'Scale:', 'product-image-upscale' ); ?></span>
					<select class="piu-select piu-scale" style="flex:1;">
						<option value="2" <?php selected( $default_scale, 2 ); ?>><?php esc_html_e( '2x - Fast', 'product-image-upscale' ); ?></option>
						<option value="4" <?php selected( $default_scale, 4 ); ?>><?php esc_html_e( '4x - High Detail', 'product-image-upscale' ); ?></option>
						<option value="8" <?php selected( $default_scale, 8 ); ?>><?php esc_html_e( '8x - Max Quality', 'product-image-upscale' ); ?></option>
					</select>
				</div>
				<div class="piu-row piu-items-center piu-gap-1 piu-text-xs piu-text-muted">
					<span><?php esc_html_e( 'Preset:', 'product-image-upscale' ); ?></span>
					<select class="piu-select piu-texture" style="flex:1;">
						<option value=""><?php esc_html_e( 'Standard Product', 'product-image-upscale' ); ?></option>
						<option value="Model"><?php esc_html_e( 'Model / Portrait', 'product-image-upscale' ); ?></option>
					</select>
				</div>
			</div>
			<div class="piu-feedback"></div>
		</div>
		<?php
	}

	/**
	 * Handle AJAX Upscale Request.
	 */
	public function ajax_upscale_image() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$post_id        = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
		$product_id     = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
		$texture        = isset( $_POST['texture'] ) ? sanitize_text_field( wp_unslash( $_POST['texture'] ) ) : '';
		$replace        = isset( $_POST['replace'] ) && sanitize_text_field( wp_unslash( $_POST['replace'] ) ) === 'true';
		$set_as_primary = isset( $_POST['set_as_primary'] ) && sanitize_text_field( wp_unslash( $_POST['set_as_primary'] ) ) === 'true';

		$access = $this->current_user_can_access_attachment_and_product( $post_id, $product_id );
		if ( is_wp_error( $access ) ) {
			wp_send_json_error( array( 'message' => $access->get_error_message() ) );
			return;
		}

		$img_info = $this->get_attachment_info( $post_id );
		if ( ! $img_info || empty( $img_info['url'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid Image.', 'product-image-upscale' ) ) );
			return;
		}

		$image_url     = $img_info['url'];
		$owner_blog_id = ! empty( $img_info['blog_id'] ) ? (int) $img_info['blog_id'] : (int) $access['owner_blog_id'];

		$mime_type = '';
		if ( is_multisite() && $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( $owner_blog_id );
			$mime_type = get_post_mime_type( $post_id );
			restore_current_blog();
		} else {
			$mime_type = get_post_mime_type( $post_id );
		}

		if ( 'image/gif' === $mime_type ) {
			wp_send_json_error( array( 'message' => __( 'GIF files are not supported for AI upscaling. Please use JPG, PNG, or WebP.', 'product-image-upscale' ) ) );
			return;
		}

		// API requires HTTPS image URLs.
		$image_url = set_url_scheme( $image_url, 'https' );

		if ( 0 !== strpos( $image_url, 'https://' ) ) {
			wp_send_json_error( array( 'message' => __( 'The image URL is not served over HTTPS. Please enable HTTPS on your site before upscaling.', 'product-image-upscale' ) ) );
			return;
		}

		$file_path = ! empty( $img_info['file_path'] ) ? $img_info['file_path'] : '';
		$max_size  = 50 * 1024 * 1024;

		if ( $file_path && file_exists( $file_path ) && filesize( $file_path ) > $max_size ) {
			wp_send_json_error( array(
				'message' => sprintf(
					/* translators: %s: file size */
					__( 'Image too large (%s). Maximum is 50 MB.', 'product-image-upscale' ),
					sprintf( '%.1f MB', filesize( $file_path ) / 1024 / 1024 )
				),
			));
			return;
		}

		$scale = isset( $_POST['scale'] ) ? intval( $_POST['scale'] ) : get_option( 'prodaiim_upscale_factor', 2 );
		if ( ! in_array( $scale, array( 2, 4, 8 ), true ) ) {
			$scale = 2;
		}

		$result = $this->api->upscale_image( $image_url, $texture, $scale, $file_path );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			) );
			return;
		}

		if ( isset( $result['status'] ) && 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
			$applied = $this->apply_upscaled_result_detailed( $post_id, $result['output'], $product_id, $replace, $scale, $set_as_primary, $owner_blog_id );

			if ( ! empty( $applied['error'] ) && is_wp_error( $applied['error'] ) ) {
				wp_send_json_error( array( 'message' => $applied['error']->get_error_message() ) );
				return;
			}

			wp_send_json_success( $this->build_upscale_success_response( $post_id, $product_id, $result['output'], $applied ) );
			return;
		}

		if ( isset( $result['status'] ) && 'processing' === $result['status'] ) {
			if ( ! empty( $result['id'] ) ) {
				set_transient(
					'prodaiim_job_' . md5( (string) $result['id'] ),
					array(
						'post_id'    => (int) $post_id,
						'product_id' => (int) $product_id,
						'user_id'    => get_current_user_id(),
					),
					HOUR_IN_SECONDS
				);
			}
			wp_send_json_success( array(
				'message' => __( 'Processing started.', 'product-image-upscale' ),
				'status'  => 'processing',
				'id'      => $result['id'],
			));
			return;
		}

		wp_send_json_error( array( 'message' => __( 'Unknown response from API.', 'product-image-upscale' ) ) );
	}

	/**
	 * Check whether WebP output is enabled and supported by the server's image editor.
	 *
	 * @return bool
	 */
	public function is_webp_output_enabled() {
		return (bool) get_option( 'prodaiim_webp_output', 0 )
			&& function_exists( 'wp_image_editor_supports' )
			&& wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Detect actual MIME type of an image file from its binary contents.
	 *
	 * @param string $file_path Path to file on disk.
	 * @return string MIME type or empty string.
	 */
	private function detect_image_mime( $file_path ) {
		if ( empty( $file_path ) || ! file_exists( $file_path ) ) {
			return '';
		}

		$mime = '';
		if ( function_exists( 'wp_getimagesize' ) ) {
			$img_size = wp_getimagesize( $file_path );
			if ( is_array( $img_size ) && ! empty( $img_size['mime'] ) ) {
				$mime = $img_size['mime'];
			}
		} elseif ( function_exists( 'getimagesize' ) ) {
			$img_size = @getimagesize( $file_path );
			if ( is_array( $img_size ) && ! empty( $img_size['mime'] ) ) {
				$mime = $img_size['mime'];
			}
		}

		if ( empty( $mime ) ) {
			$checked = wp_check_filetype( $file_path );
			if ( ! empty( $checked['type'] ) ) {
				$mime = $checked['type'];
			}
		}

		if ( 'image/jpg' === $mime ) {
			$mime = 'image/jpeg';
		}

		return $mime;
	}

	/**
	 * Map an image MIME type to its canonical file extension.
	 *
	 * @param string $mime_type MIME type.
	 * @return string File extension without leading dot.
	 */
	private function get_extension_for_mime( $mime_type ) {
		switch ( strtolower( (string) $mime_type ) ) {
			case 'image/webp':
				return 'webp';
			case 'image/png':
				return 'png';
			case 'image/gif':
				return 'gif';
			case 'image/jpeg':
			case 'image/jpg':
			default:
				return 'jpg';
		}
	}

	/**
	 * Convert a temporary image file to the requested MIME type using WP_Image_Editor.
	 *
	 * Always checks $saved['path'] and cleans up the old $temp_file if a new path is produced.
	 *
	 * @param string $temp_file   Path to temporary image file.
	 * @param string $target_mime Desired output MIME type (e.g. 'image/jpeg', 'image/webp', 'image/png').
	 * @param int    $quality     Compression quality (0-100).
	 * @return string|WP_Error Path to converted image file or WP_Error on failure.
	 */
	public function convert_temp_image_file( $temp_file, $target_mime, $quality = 90 ) {
		if ( empty( $temp_file ) || ! file_exists( $temp_file ) ) {
			return new WP_Error( 'missing_temp_file', __( 'Temporary image file not found.', 'product-image-upscale' ) );
		}

		$target_mime = ( 'image/jpg' === $target_mime ) ? 'image/jpeg' : strtolower( (string) $target_mime );
		if ( empty( $target_mime ) ) {
			return $temp_file;
		}

		$source_mime = $this->detect_image_mime( $temp_file );
		if ( $source_mime && $source_mime === $target_mime ) {
			return $temp_file;
		}

		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		if ( function_exists( 'wp_image_editor_supports' ) && ! wp_image_editor_supports( array( 'mime_type' => $target_mime ) ) ) {
			return new WP_Error(
				'unsupported_mime',
				sprintf(
					/* translators: %s: MIME type */
					__( 'Image editor does not support %s output.', 'product-image-upscale' ),
					$target_mime
				)
			);
		}

		$editor = wp_get_image_editor( $temp_file );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		if ( method_exists( $editor, 'set_quality' ) ) {
			$editor->set_quality( (int) $quality );
		}

		$target_ext = $this->get_extension_for_mime( $target_mime );
		$dest_base  = preg_replace( '/\.[^.\/\\\\]+$/', '', $temp_file );
		$dest_file  = $dest_base . '-conv.' . $target_ext;

		$saved = $editor->save( $dest_file, $target_mime );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		if ( empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
			return new WP_Error( 'save_failed', __( 'Failed to write converted image file.', 'product-image-upscale' ) );
		}

		if ( $saved['path'] !== $temp_file && file_exists( $temp_file ) ) {
			wp_delete_file( $temp_file );
		}

		return $saved['path'];
	}

	/**
	 * Create a duplicated media attachment from an upscaled image URL (Safe Duplication).
	 *
	 * @param int    $source_post_id Original attachment ID.
	 * @param string $url            Remote upscaled image URL.
	 * @param int    $product_id     Optional product ID to attach to.
	 * @param int    $scale          Upscale factor.
	 * @param int    $owner_blog_id  Multisite blog ID.
	 * @param bool   $force_webp     Whether to force WebP output format.
	 * @return int|WP_Error New attachment ID on success or WP_Error.
	 */
	private function duplicate_and_create_attachment( $source_post_id, $url, $product_id = 0, $scale = 2, $owner_blog_id = 0, $force_webp = false ) {
		if ( ! preg_match( '#^https://#i', $url ) ) {
			return new WP_Error( 'invalid_url', __( 'Invalid image URL.', 'product-image-upscale' ) );
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		if ( ! function_exists( 'wp_read_image_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$temp_file = download_url( $url );
		if ( is_wp_error( $temp_file ) ) {
			return $temp_file;
		}

		if ( is_multisite() && $owner_blog_id && $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( $owner_blog_id );
			$orig_path  = get_attached_file( $source_post_id );
			$orig_title = get_the_title( $source_post_id );
			restore_current_blog();
		} else {
			$orig_path  = get_attached_file( $source_post_id );
			$orig_title = get_the_title( $source_post_id );
		}

		$orig_filename = $orig_path ? pathinfo( $orig_path, PATHINFO_FILENAME ) : '';
		$orig_ext      = $orig_path ? strtolower( (string) pathinfo( $orig_path, PATHINFO_EXTENSION ) ) : '';
		if ( empty( $orig_filename ) ) {
			$url_path = parse_url( $url, PHP_URL_PATH );
			if ( $url_path ) {
				$path_parts    = pathinfo( $url_path );
				$orig_filename = ! empty( $path_parts['filename'] ) ? $path_parts['filename'] : 'product-image';
				$orig_ext      = ! empty( $path_parts['extension'] ) ? strtolower( (string) $path_parts['extension'] ) : 'jpg';
			} else {
				$orig_filename = 'product-image';
				$orig_ext      = 'jpg';
			}
		}

		$use_webp = ( $force_webp && function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) )
			|| $this->is_webp_output_enabled();

		if ( $use_webp ) {
			$target_mime = 'image/webp';
			$target_ext  = 'webp';
		} else {
			$orig_type   = $orig_path ? wp_check_filetype( $orig_path ) : array();
			$target_mime = ! empty( $orig_type['type'] ) ? $orig_type['type'] : $this->detect_image_mime( $temp_file );
			if ( 'image/jpg' === $target_mime ) {
				$target_mime = 'image/jpeg';
			}
			$target_ext = ! empty( $orig_ext ) ? $orig_ext : $this->get_extension_for_mime( $target_mime );
		}

		// Convert downloaded bytes (typically PNG from Replicate) to the target format BEFORE sideloading.
		$converted_file = $this->convert_temp_image_file( $temp_file, $target_mime, 90 );
		if ( is_wp_error( $converted_file ) ) {
			// Fall back to the downloaded file's actual MIME & extension so bytes always match filename.
			$actual_mime = $this->detect_image_mime( $temp_file );
			if ( $actual_mime ) {
				$target_ext = $this->get_extension_for_mime( $actual_mime );
			}
			$sideload_file = $temp_file;
		} else {
			$sideload_file = $converted_file;
			$actual_mime   = $this->detect_image_mime( $sideload_file );
			if ( $actual_mime && $actual_mime !== $target_mime ) {
				$target_ext = $this->get_extension_for_mime( $actual_mime );
			}
		}

		// Clean up any double extensions and ensure filename extension matches actual bytes.
		$new_filename = sanitize_file_name( $orig_filename . '-upscaled-' . $scale . 'x.' . $target_ext );

		$file_array = array(
			'name'     => $new_filename,
			'tmp_name' => $sideload_file,
		);

		$parent_id  = $product_id ? $product_id : 0;
		if ( ! isset( $orig_title ) || empty( $orig_title ) ) {
			$orig_title = get_the_title( $source_post_id );
		}
		$post_title = $orig_title ? sprintf( __( '%s (Upscaled %dx)', 'product-image-upscale' ), $orig_title, $scale ) : '';

		if ( is_multisite() && $owner_blog_id && $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( $owner_blog_id );
			$new_attach_id = media_handle_sideload(
				$file_array,
				$parent_id,
				$post_title,
				array(
					'post_title' => $post_title,
				)
			);
			if ( ! is_wp_error( $new_attach_id ) ) {
				update_post_meta( $new_attach_id, '_prodaiim_is_upscaled', true );
				update_post_meta( $new_attach_id, '_prodaiim_source_id', $source_post_id );
				update_post_meta( $new_attach_id, '_prodaiim_version', time() );
			}
			restore_current_blog();
		} else {
			$new_attach_id = media_handle_sideload(
				$file_array,
				$parent_id,
				$post_title,
				array(
					'post_title' => $post_title,
				)
			);
			if ( ! is_wp_error( $new_attach_id ) ) {
				update_post_meta( $new_attach_id, '_prodaiim_is_upscaled', true );
				update_post_meta( $new_attach_id, '_prodaiim_source_id', $source_post_id );
				update_post_meta( $new_attach_id, '_prodaiim_version', time() );
			}
		}

		if ( is_wp_error( $new_attach_id ) ) {
			if ( file_exists( $sideload_file ) ) {
				wp_delete_file( $sideload_file );
			}
			return $new_attach_id;
		}

		return $new_attach_id;
	}

	/**
	 * Replace Attachment File Logic (Destructive Overwrite keeping original format/filename).
	 *
	 * @param int    $post_id Attachment ID.
	 * @param string $url     Remote upscaled image URL.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	private function replace_attachment_file( $post_id, $url ) {
		if ( ! preg_match( '#^https://#i', $url ) ) {
			return new WP_Error( 'invalid_url', __( 'Invalid image URL.', 'product-image-upscale' ) );
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$temp_file = download_url( $url );
		if ( is_wp_error( $temp_file ) ) {
			return $temp_file;
		}

		$file_path = get_attached_file( $post_id );

		if ( $file_path && file_exists( $file_path ) ) {
			// 1. Keep original backup before first destructive overwrite.
			if ( ! get_post_meta( $post_id, '_prodaiim_original_file', true ) ) {
				$path_info   = pathinfo( $file_path );
				$backup_file = $path_info['dirname'] . '/' . $path_info['filename'] . '-prodaiim-backup.' . $path_info['extension'];
				if ( @copy( $file_path, $backup_file ) ) {
					update_post_meta( $post_id, '_prodaiim_original_file', $backup_file );
				}
			}

			// 2. Format conversion if MIME types differ (e.g. downloaded PNG replacing JPEG original).
			$target_type = wp_check_filetype( $file_path );
			$target_mime = ! empty( $target_type['type'] ) ? $target_type['type'] : $this->detect_image_mime( $file_path );

			if ( $target_mime ) {
				$converted = $this->convert_temp_image_file( $temp_file, $target_mime, 90 );
				if ( is_wp_error( $converted ) ) {
					if ( file_exists( $temp_file ) ) {
						wp_delete_file( $temp_file );
					}
					return $converted;
				}
				$temp_file = $converted;
			}

			$copied = @copy( $temp_file, $file_path );
			if ( file_exists( $temp_file ) ) {
				wp_delete_file( $temp_file );
			}

			if ( $copied ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$attach_data = wp_generate_attachment_metadata( $post_id, $file_path );
				wp_update_attachment_metadata( $post_id, $attach_data );

				// Store version for cache busting.
				update_post_meta( $post_id, '_prodaiim_version', time() );
				clean_attachment_cache( $post_id );
				return true;
			}

			return new WP_Error( 'copy_failed', __( 'Failed to write replaced attachment file.', 'product-image-upscale' ) );
		}

		if ( file_exists( $temp_file ) ) {
			wp_delete_file( $temp_file );
		}
		return new WP_Error( 'missing_file', __( 'Original attachment file not found on disk.', 'product-image-upscale' ) );
	}

	/**
	 * Convert an existing attachment in-place to WebP (Case A: 0 hardcoded URL references).
	 *
	 * Preserves -prodaiim-backup of the original file, writes <stem>.webp next to the old file,
	 * updates attached file, post_mime_type, guid, deletes old non-WebP file & thumbnails, and
	 * regenerates attachment metadata.
	 *
	 * @param int    $post_id Attachment ID.
	 * @param string $url     Remote upscaled image URL.
	 * @return bool|WP_Error True on success or WP_Error on failure.
	 */
	private function replace_attachment_file_to_webp( $post_id, $url ) {
		if ( ! preg_match( '#^https://#i', $url ) ) {
			return new WP_Error( 'invalid_url', __( 'Invalid image URL.', 'product-image-upscale' ) );
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$temp_file = download_url( $url );
		if ( is_wp_error( $temp_file ) ) {
			return $temp_file;
		}

		$file_path = get_attached_file( $post_id );
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			if ( file_exists( $temp_file ) ) {
				wp_delete_file( $temp_file );
			}
			return new WP_Error( 'missing_file', __( 'Original attachment file not found on disk.', 'product-image-upscale' ) );
		}

		// 1. Preserve backup of original file before modifying anything.
		$existing_backup = get_post_meta( $post_id, '_prodaiim_original_file', true );
		if ( ! $existing_backup ) {
			$path_info   = pathinfo( $file_path );
			$backup_file = $path_info['dirname'] . '/' . $path_info['filename'] . '-prodaiim-backup.' . $path_info['extension'];
			if ( @copy( $file_path, $backup_file ) ) {
				update_post_meta( $post_id, '_prodaiim_original_file', $backup_file );
				$existing_backup = $backup_file;
			}
		}

		// 2. Convert downloaded output to image/webp.
		$converted = $this->convert_temp_image_file( $temp_file, 'image/webp', 90 );
		if ( is_wp_error( $converted ) ) {
			if ( file_exists( $temp_file ) ) {
				wp_delete_file( $temp_file );
			}
			return $converted;
		}
		$temp_file = $converted;

		// 3. Determine destination .webp path next to the old file.
		$path_info = pathinfo( $file_path );
		if ( isset( $path_info['extension'] ) && 'webp' === strtolower( $path_info['extension'] ) ) {
			$new_webp_path = $file_path;
		} else {
			$unique_name   = wp_unique_filename( $path_info['dirname'], $path_info['filename'] . '.webp' );
			$new_webp_path = trailingslashit( $path_info['dirname'] ) . $unique_name;
		}

		// 4. Collect old files and generated thumbnails before updating metadata.
		$old_meta            = wp_get_attachment_metadata( $post_id );
		$old_files_to_delete = array();
		if ( $file_path !== $new_webp_path ) {
			$old_files_to_delete[] = $file_path;
		}
		if ( ! empty( $old_meta['sizes'] ) && is_array( $old_meta['sizes'] ) ) {
			foreach ( $old_meta['sizes'] as $size_data ) {
				if ( ! empty( $size_data['file'] ) ) {
					$old_files_to_delete[] = trailingslashit( $path_info['dirname'] ) . $size_data['file'];
				}
			}
		}
		if ( ! empty( $old_meta['original_image'] ) ) {
			$old_files_to_delete[] = trailingslashit( $path_info['dirname'] ) . $old_meta['original_image'];
		}

		// 5. Write new .webp file.
		$copied = @copy( $temp_file, $new_webp_path );
		if ( file_exists( $temp_file ) ) {
			wp_delete_file( $temp_file );
		}
		if ( ! $copied ) {
			return new WP_Error( 'copy_failed', __( 'Failed to write WebP image file.', 'product-image-upscale' ) );
		}

		// 6. Update attached file, post_mime_type, and guid.
		update_attached_file( $post_id, $new_webp_path );

		$upload_dir = wp_upload_dir();
		$norm_base  = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) );
		$norm_new   = wp_normalize_path( $new_webp_path );
		$rel_path   = ( 0 === strpos( $norm_new, $norm_base ) ) ? substr( $norm_new, strlen( $norm_base ) ) : wp_basename( $new_webp_path );
		$new_guid   = trailingslashit( $upload_dir['baseurl'] ) . ltrim( $rel_path, '/' );

		wp_update_post( array(
			'ID'             => $post_id,
			'post_mime_type' => 'image/webp',
		) );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$wpdb->posts,
			array( 'guid' => $new_guid ),
			array( 'ID' => $post_id ),
			array( '%s' ),
			array( '%d' )
		);
		clean_post_cache( $post_id );

		// 7. Delete old non-WebP file & old thumbnails (never deleting backup or new WebP file).
		foreach ( array_unique( $old_files_to_delete ) as $old_f ) {
			if ( $old_f && $old_f !== $new_webp_path && $old_f !== $existing_backup && file_exists( $old_f ) ) {
				wp_delete_file( $old_f );
			}
		}

		// 8. Regenerate metadata & WebP thumbnails.
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attach_data = wp_generate_attachment_metadata( $post_id, $new_webp_path );
		wp_update_attachment_metadata( $post_id, $attach_data );

		update_post_meta( $post_id, '_prodaiim_version', time() );
		update_post_meta( $post_id, self::META_IS_UPSCALED, true );
		clean_attachment_cache( $post_id );

		return true;
	}

	/**
	 * Find hardcoded URL references to an attachment across wp_posts and wp_postmeta (opt-in deep scan).
	 *
	 * @param int       $attach_id     Attachment ID.
	 * @param int       $owner_blog_id Multisite blog ID (0 for current).
	 * @param bool|null $deep_scan     Explicit override or null to use opt-in setting.
	 * @return array List of referencing post records.
	 */
	public function find_image_url_references( $attach_id, $owner_blog_id = 0, $deep_scan = null ) {
		$attach_id = (int) $attach_id;
		if ( $attach_id <= 0 ) {
			return array();
		}

		if ( null === $deep_scan ) {
			$deep_scan = (bool) apply_filters( 'prodaiim_enable_deep_url_scan', (bool) get_option( 'prodaiim_deep_url_scan', 0 ), $attach_id );
		}
		if ( ! $deep_scan ) {
			return array();
		}

		$switched = false;
		if ( is_multisite() && $owner_blog_id && (int) $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( (int) $owner_blog_id );
			$switched = true;
		}

		global $wpdb;

		$file_path = get_attached_file( $attach_id );
		$meta      = wp_get_attachment_metadata( $attach_id );
		$rel_file  = get_post_meta( $attach_id, '_wp_attached_file', true );

		$filenames = array();
		if ( $file_path ) {
			$filenames[] = wp_basename( $file_path );
		} elseif ( $rel_file ) {
			$filenames[] = wp_basename( $rel_file );
		}

		if ( is_array( $meta ) ) {
			if ( ! empty( $meta['file'] ) ) {
				$filenames[] = wp_basename( $meta['file'] );
			}
			if ( ! empty( $meta['original_image'] ) ) {
				$filenames[] = wp_basename( $meta['original_image'] );
			}
			if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
				foreach ( $meta['sizes'] as $size_data ) {
					if ( ! empty( $size_data['file'] ) ) {
						$filenames[] = wp_basename( $size_data['file'] );
					}
				}
			}
		}

		$filenames = array_values( array_unique( array_filter( $filenames ) ) );
		if ( empty( $filenames ) ) {
			if ( $switched ) {
				restore_current_blog();
			}
			return array();
		}

		// Determine upload YYYY/MM subdir if present (e.g. '2026/11') to prevent cross-folder filename collisions.
		$attached_subdir = '';
		$rel_source      = ! empty( $rel_file ) ? $rel_file : ( is_array( $meta ) && ! empty( $meta['file'] ) ? $meta['file'] : '' );
		if ( $rel_source ) {
			$dir = trim( dirname( wp_normalize_path( $rel_source ) ), './' );
			if ( '' !== $dir && '.' !== $dir ) {
				$attached_subdir = $dir;
			}
		}

		// Build candidate search tokens (include rawurlencode for spaces).
		$search_tokens = array();
		foreach ( $filenames as $fname ) {
			$search_tokens[] = $fname;
			$encoded         = rawurlencode( $fname );
			if ( $encoded !== $fname ) {
				$search_tokens[] = $encoded;
			}
		}
		$search_tokens = array_values( array_unique( $search_tokens ) );

		$refs_by_post = array();

		// 1. Search wp_posts (post_content, post_excerpt).
		$post_like_clauses = array();
		$post_like_params  = array();
		foreach ( $search_tokens as $tok ) {
			$like                = '%' . $wpdb->esc_like( $tok ) . '%';
			$post_like_clauses[] = '(post_content LIKE %s OR post_excerpt LIKE %s)';
			$post_like_params[]  = $like;
			$post_like_params[]  = $like;
		}

		$post_sql = "SELECT ID, post_title, post_type, post_status, post_content, post_excerpt
			FROM {$wpdb->posts}
			WHERE ID != %d
			AND post_type NOT IN ('revision', 'attachment')
			AND post_status IN ('publish', 'draft', 'pending', 'future', 'private')
			AND (" . implode( ' OR ', $post_like_clauses ) . ')
			LIMIT 200';

		$post_params = array_merge( array( $attach_id ), $post_like_params );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$post_rows = $wpdb->get_results( $wpdb->prepare( $post_sql, $post_params ) );

		if ( ! empty( $post_rows ) ) {
			foreach ( $post_rows as $row ) {
				$matched_in = array();
				if ( $this->text_references_attachment_filenames( $row->post_content, $search_tokens, $attached_subdir ) ) {
					$matched_in[] = 'post_content';
				}
				if ( $this->text_references_attachment_filenames( $row->post_excerpt, $search_tokens, $attached_subdir ) ) {
					$matched_in[] = 'post_excerpt';
				}
				if ( ! empty( $matched_in ) ) {
					$pid = (int) $row->ID;
					$refs_by_post[ $pid ] = array(
						'post_id'     => $pid,
						'post_title'  => $row->post_title ? html_entity_decode( wp_strip_all_tags( $row->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : sprintf( __( '(Untitled #%d)', 'product-image-upscale' ), $pid ),
						'post_type'   => $row->post_type,
						'post_status' => $row->post_status,
						'sources'     => $matched_in,
						'edit_url'    => (string) get_edit_post_link( $pid, 'raw' ),
					);
				}
			}
		}

		// 2. Search wp_postmeta (_elementor_data, page builders, custom fields), excluding _prodaiim_* and attachment meta.
		$meta_like_clauses = array();
		$meta_like_params  = array();
		foreach ( $search_tokens as $tok ) {
			$like                = '%' . $wpdb->esc_like( $tok ) . '%';
			$meta_like_clauses[] = 'pm.meta_value LIKE %s';
			$meta_like_params[]  = $like;
		}

		$meta_sql = "SELECT pm.post_id, pm.meta_key, pm.meta_value, p.post_title, p.post_type, p.post_status
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.post_id != %d
			AND p.post_type != 'revision'
			AND p.post_status IN ('publish', 'draft', 'pending', 'future', 'private')
			AND pm.meta_key NOT LIKE %s
			AND pm.meta_key NOT IN ('_wp_attachment_metadata', '_wp_attached_file', '_wp_attachment_backup_sizes', '_edit_lock', '_edit_last')
			AND (" . implode( ' OR ', $meta_like_clauses ) . ')
			LIMIT 200';

		$meta_params = array_merge( array( $attach_id, $wpdb->esc_like( '_prodaiim_' ) . '%' ), $meta_like_params );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$meta_rows = $wpdb->get_results( $wpdb->prepare( $meta_sql, $meta_params ) );

		if ( ! empty( $meta_rows ) ) {
			foreach ( $meta_rows as $mrow ) {
				if ( ! $this->text_references_attachment_filenames( $mrow->meta_value, $search_tokens, $attached_subdir ) ) {
					continue;
				}
				$pid        = (int) $mrow->post_id;
				$source_key = 'postmeta:' . $mrow->meta_key;
				if ( ! isset( $refs_by_post[ $pid ] ) ) {
					$refs_by_post[ $pid ] = array(
						'post_id'     => $pid,
						'post_title'  => $mrow->post_title ? html_entity_decode( wp_strip_all_tags( $mrow->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : sprintf( __( '(Untitled #%d)', 'product-image-upscale' ), $pid ),
						'post_type'   => $mrow->post_type,
						'post_status' => $mrow->post_status,
						'sources'     => array( $source_key ),
						'edit_url'    => (string) get_edit_post_link( $pid, 'raw' ),
					);
				} elseif ( ! in_array( $source_key, $refs_by_post[ $pid ]['sources'], true ) ) {
					$refs_by_post[ $pid ]['sources'][] = $source_key;
				}
			}
		}

		if ( $switched ) {
			restore_current_blog();
		}

		return array_values( $refs_by_post );
	}

	/**
	 * Verify whether a text blob contains a genuine filename/URL match for the attachment.
	 *
	 * Handles JSON-escaped slashes (e.g. Elementor's \/) and avoids substring false positives.
	 *
	 * @param string $text            Content or meta value.
	 * @param array  $search_tokens   List of exact filenames (and URL-encoded variants).
	 * @param string $attached_subdir Upload subdir like '2026/11' or empty string.
	 * @return bool
	 */
	private function text_references_attachment_filenames( $text, $search_tokens, $attached_subdir = '' ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return false;
		}

		$normalized = str_replace( '\\/', '/', $text );

		foreach ( $search_tokens as $tok ) {
			$quoted  = preg_quote( $tok, '/' );
			$pattern = '/(?:^|[\/="\'\(\s,;])' . $quoted . '(?:$|[?"\'\)&\s<,\\\\])/i';
			if ( preg_match_all( $pattern, $normalized, $matches, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches[0] as $match_info ) {
					$offset = $match_info[1];
					if ( '' !== $attached_subdir && '/' === substr( $match_info[0], 0, 1 ) ) {
						$prefix = substr( $normalized, max( 0, $offset - 120 ), min( 120, $offset ) );
						if ( preg_match( '#/uploads/(\d{4}/\d{2})/$#i', $prefix . '/', $ym_match ) ) {
							if ( $ym_match[1] !== $attached_subdir ) {
								continue;
							}
						}
					}
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Find WooCommerce products or variations referencing an attachment ID via _thumbnail_id or _product_image_gallery.
	 *
	 * @param int $attach_id     Attachment ID.
	 * @param int $owner_blog_id Multisite blog ID (0 for current).
	 * @return array List of usage arrays.
	 */
	public function find_woocommerce_attachment_usages( $attach_id, $owner_blog_id = 0 ) {
		$attach_id = (int) $attach_id;
		if ( $attach_id <= 0 ) {
			return array();
		}

		$switched = false;
		if ( is_multisite() && $owner_blog_id && (int) $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( (int) $owner_blog_id );
			$switched = true;
		}

		global $wpdb;
		$usages = array();

		// 1. Featured / variation thumbnail (_thumbnail_id = $attach_id).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$thumb_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_parent, p.post_type, p.post_title
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_thumbnail_id'
				AND pm.meta_value = %s
				AND p.post_type IN ('product', 'product_variation')
				AND p.post_status IN ('publish', 'draft', 'pending', 'future', 'private')",
				(string) $attach_id
			)
		);

		if ( ! empty( $thumb_rows ) ) {
			foreach ( $thumb_rows as $row ) {
				$pid       = (int) $row->ID;
				$parent_id = ( 'product_variation' === $row->post_type && $row->post_parent ) ? (int) $row->post_parent : $pid;
				$usages[ $pid ] = array(
					'post_id'    => $pid,
					'parent_id'  => $parent_id,
					'post_type'  => $row->post_type,
					'post_title' => $row->post_title ? html_entity_decode( wp_strip_all_tags( $row->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : sprintf( __( 'Product #%d', 'product-image-upscale' ), $parent_id ),
					'usage'      => ( 'product_variation' === $row->post_type ) ? 'variation' : 'thumbnail',
					'edit_url'   => (string) get_edit_post_link( $parent_id, 'raw' ),
				);
			}
		}

		// 2. Product galleries (_product_image_gallery).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$gal_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_type, p.post_title, pm.meta_value
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_product_image_gallery'
				AND pm.meta_value LIKE %s
				AND p.post_type = 'product'
				AND p.post_status IN ('publish', 'draft', 'pending', 'future', 'private')",
				'%' . $wpdb->esc_like( (string) $attach_id ) . '%'
			)
		);

		if ( ! empty( $gal_rows ) ) {
			foreach ( $gal_rows as $grow ) {
				$ids = array_filter( array_map( 'intval', explode( ',', (string) $grow->meta_value ) ) );
				if ( in_array( $attach_id, $ids, true ) ) {
					$pid = (int) $grow->ID;
					if ( ! isset( $usages[ $pid ] ) ) {
						$usages[ $pid ] = array(
							'post_id'    => $pid,
							'parent_id'  => $pid,
							'post_type'  => $grow->post_type,
							'post_title' => $grow->post_title ? html_entity_decode( wp_strip_all_tags( $grow->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : sprintf( __( 'Product #%d', 'product-image-upscale' ), $pid ),
							'usage'      => 'gallery',
							'edit_url'   => (string) get_edit_post_link( $pid, 'raw' ),
						);
					}
				}
			}
		}

		if ( $switched ) {
			restore_current_blog();
		}

		return array_values( $usages );
	}

	/**
	 * Swap WooCommerce _thumbnail_id / _product_image_gallery / variation _thumbnail_id from old attachment to new attachment.
	 *
	 * @param int $old_attach_id Old attachment ID.
	 * @param int $new_attach_id New attachment ID.
	 * @param int $owner_blog_id Multisite blog ID.
	 */
	private function swap_woocommerce_attachment_usages( $old_attach_id, $new_attach_id, $owner_blog_id = 0 ) {
		$usages = $this->find_woocommerce_attachment_usages( $old_attach_id, $owner_blog_id );
		if ( empty( $usages ) ) {
			return;
		}

		$switched = false;
		if ( is_multisite() && $owner_blog_id && (int) $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( (int) $owner_blog_id );
			$switched = true;
		}

		$handled_parents = array();
		foreach ( $usages as $u ) {
			$target_product_id = ( 'product_variation' === $u['post_type'] && ! empty( $u['parent_id'] ) ) ? (int) $u['parent_id'] : (int) $u['post_id'];
			if ( $target_product_id > 0 && ! isset( $handled_parents[ $target_product_id ] ) ) {
				$this->link_upscaled_attachment_to_product( $target_product_id, $old_attach_id, $new_attach_id, false );
				$handled_parents[ $target_product_id ] = true;
			}
			if ( 'product_variation' === $u['post_type'] && (int) get_post_thumbnail_id( $u['post_id'] ) === (int) $old_attach_id ) {
				set_post_thumbnail( $u['post_id'], $new_attach_id );
			}
		}

		if ( $switched ) {
			restore_current_blog();
		}
	}

	/**
	 * Record an entry in _prodaiim_pending_cleanup for Case B WebP protection.
	 *
	 * @param int   $old_attach_id Original attachment ID.
	 * @param int   $new_attach_id New .webp attachment ID.
	 * @param array $references    Hardcoded URL references detected.
	 * @param int   $product_id    Associated product ID (or 0).
	 * @param int   $owner_blog_id Multisite blog ID (0 for current).
	 */
	private function record_pending_cleanup_item( $old_attach_id, $new_attach_id, $references, $product_id = 0, $owner_blog_id = 0 ) {
		$items = get_option( '_prodaiim_pending_cleanup', array() );
		if ( ! is_array( $items ) ) {
			$items = array();
		}

		$old_info = $this->get_attachment_info( $old_attach_id, true );
		$new_info = $this->get_attachment_info( $new_attach_id, true );

		$wc_usages = $this->find_woocommerce_attachment_usages( $old_attach_id, $owner_blog_id );

		$items[ (int) $old_attach_id ] = array(
			'old_attach_id' => (int) $old_attach_id,
			'new_attach_id' => (int) $new_attach_id,
			'old_url'       => $old_info ? $old_info['url'] : (string) wp_get_attachment_url( $old_attach_id ),
			'new_url'       => $new_info ? $new_info['url'] : (string) wp_get_attachment_url( $new_attach_id ),
			'blog_id'       => (int) $owner_blog_id,
			'product_id'    => (int) $product_id,
			'references'    => array_values( $references ),
			'wc_usages'     => array_values( $wc_usages ),
			'created_at'    => time(),
			'last_scanned'  => time(),
		);

		update_option( '_prodaiim_pending_cleanup', $items, false );
	}

	/**
	 * Get stored pending cleanup items, filtering out entries whose old attachment no longer exists.
	 *
	 * @return array
	 */
	public function get_pending_cleanup_items() {
		$items = get_option( '_prodaiim_pending_cleanup', array() );
		if ( ! is_array( $items ) || empty( $items ) ) {
			return array();
		}

		$cleaned = array();
		$dirty   = false;

		foreach ( $items as $key => $item ) {
			$old_id  = isset( $item['old_attach_id'] ) ? (int) $item['old_attach_id'] : (int) $key;
			$blog_id = isset( $item['blog_id'] ) ? (int) $item['blog_id'] : 0;

			$switched = false;
			if ( is_multisite() && $blog_id && $blog_id !== get_current_blog_id() ) {
				switch_to_blog( $blog_id );
				$switched = true;
			}
			$exists = ( $old_id > 0 && 'attachment' === get_post_type( $old_id ) );
			if ( $switched ) {
				restore_current_blog();
			}

			if ( $exists ) {
				$cleaned[ $old_id ] = $item;
			} else {
				$dirty = true;
			}
		}

		if ( $dirty ) {
			update_option( '_prodaiim_pending_cleanup', $cleaned, false );
		}

		return $cleaned;
	}

	/**
	 * Re-scan all pending cleanup items live and persist updated references.
	 *
	 * @return array Updated cleanup items.
	 */
	public function rescan_pending_cleanup_items() {
		$items   = $this->get_pending_cleanup_items();
		$updated = array();

		foreach ( $items as $old_id => $item ) {
			$old_id  = (int) $old_id;
			$blog_id = isset( $item['blog_id'] ) ? (int) $item['blog_id'] : 0;

			$refs      = $this->find_image_url_references( $old_id, $blog_id );
			$wc_usages = $this->find_woocommerce_attachment_usages( $old_id, $blog_id );

			$item['references']   = $refs;
			$item['wc_usages']    = $wc_usages;
			$item['last_scanned'] = time();

			$updated[ $old_id ] = $item;
		}

		update_option( '_prodaiim_pending_cleanup', $updated, false );
		return $updated;
	}

	/**
	 * Safely delete an old attachment from pending cleanup after live reference verification.
	 *
	 * Strictly refuses deletion if any hardcoded URL references or WooCommerce usages remain.
	 *
	 * @param int $old_attach_id Old attachment ID to delete.
	 * @return array|WP_Error Result array on success or WP_Error if blocked/failed.
	 */
	public function remove_old_cleanup_image( $old_attach_id ) {
		$old_attach_id = (int) $old_attach_id;
		if ( $old_attach_id <= 0 ) {
			return new WP_Error( 'invalid_attachment', __( 'Invalid attachment ID.', 'product-image-upscale' ) );
		}

		$items = get_option( '_prodaiim_pending_cleanup', array() );
		$items = is_array( $items ) ? $items : array();
		if ( ! isset( $items[ $old_attach_id ] ) ) {
			return new WP_Error( 'not_in_cleanup_queue', __( 'This attachment is not in the Old Image Cleanup queue.', 'product-image-upscale' ) );
		}
		$blog_id = isset( $items[ $old_attach_id ]['blog_id'] ) ? (int) $items[ $old_attach_id ]['blog_id'] : 0;

		$switched = false;
		if ( is_multisite() && $blog_id && $blog_id !== get_current_blog_id() ) {
			switch_to_blog( $blog_id );
			$switched = true;
		}

		if ( 'attachment' !== get_post_type( $old_attach_id ) ) {
			if ( $switched ) {
				restore_current_blog();
			}
			unset( $items[ $old_attach_id ] );
			update_option( '_prodaiim_pending_cleanup', $items, false );
			return array(
				'deleted'       => true,
				'old_attach_id' => $old_attach_id,
				'already_gone'  => true,
			);
		}

		// Live server-side re-verification before deleting!
		$refs      = $this->find_image_url_references( $old_attach_id, 0 );
		$wc_usages = $this->find_woocommerce_attachment_usages( $old_attach_id, 0 );

		$total_refs = count( $refs ) + count( $wc_usages );
		if ( $total_refs > 0 ) {
			if ( $switched ) {
				restore_current_blog();
			}
			if ( isset( $items[ $old_attach_id ] ) ) {
				$items[ $old_attach_id ]['references']   = $refs;
				$items[ $old_attach_id ]['wc_usages']    = $wc_usages;
				$items[ $old_attach_id ]['last_scanned'] = time();
				update_option( '_prodaiim_pending_cleanup', $items, false );
			}
			return new WP_Error(
				'references_exist',
				sprintf(
					/* translators: 1: attachment ID, 2: total reference count */
					__( 'Cannot remove image #%1$d: %2$d active reference(s) still remain. Update those references and click Re-Scan Links first.', 'product-image-upscale' ),
					$old_attach_id,
					$total_refs
				),
				array(
					'references' => $refs,
					'wc_usages'  => $wc_usages,
				)
			);
		}

		// Clean up backup file if one exists.
		$backup_file = get_post_meta( $old_attach_id, '_prodaiim_original_file', true );
		if ( $backup_file && file_exists( $backup_file ) ) {
			wp_delete_file( $backup_file );
		}

		$deleted = wp_delete_attachment( $old_attach_id, true );

		if ( $switched ) {
			restore_current_blog();
		}

		if ( ! $deleted ) {
			return new WP_Error( 'delete_failed', __( 'WordPress failed to delete the old attachment.', 'product-image-upscale' ) );
		}

		unset( $items[ $old_attach_id ] );
		update_option( '_prodaiim_pending_cleanup', $items, false );

		return array(
			'deleted'       => true,
			'old_attach_id' => $old_attach_id,
		);
	}

	/**
	 * Render the Old Image Cleanup card wrapper.
	 *
	 * @param array $pending_cleanup Pending cleanup items.
	 */
	private function render_cleanup_card( $pending_cleanup ) {
		$pending_count = count( $pending_cleanup );
		?>
		<div class="piu-card" id="piu-cleanup-card">
			<div class="piu-card-hd" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
				<div style="display: flex; align-items: center; gap: 8px;">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
					<span><?php esc_html_e( 'Old Image Cleanup', 'product-image-upscale' ); ?></span>
					<span id="piu-cleanup-count-badge" class="piu-badge" style="background: <?php echo $pending_count > 0 ? '#fffbeb' : '#f7f6f3'; ?>; color: <?php echo $pending_count > 0 ? '#92400e' : '#5c5b57'; ?>; border: 1px solid <?php echo $pending_count > 0 ? '#fde68a' : '#e6e4df'; ?>; font-size: 11px; padding: 2px 8px; border-radius: 999px; font-weight: 700; font-variant-numeric: tabular-nums;">
						<?php
						printf(
							/* translators: %d: pending cleanup count */
							esc_html__( '%d Pending', 'product-image-upscale' ),
							$pending_count
						);
						?>
					</span>
				</div>
				<button type="button" id="piu-rescan-cleanup-btn" class="button" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg>
					<span><?php esc_html_e( 'Re-Scan Links', 'product-image-upscale' ); ?></span>
				</button>
			</div>
			<div style="padding: 18px 24px;">
				<p class="piu-hint" style="margin-top: 0; margin-bottom: 14px;">
					<?php esc_html_e( 'Old images kept to protect Elementor or post links appear here. Update those pages to the new .webp URL, click Re-Scan Links, and remove the old file once 0 references remain.', 'product-image-upscale' ); ?>
				</p>
				<div id="piu-cleanup-feedback" style="display: none; margin-bottom: 12px;"></div>
				<div id="piu-cleanup-list-container">
					<?php echo $this->render_cleanup_items_html( $pending_cleanup ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside render_cleanup_items_html(). ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render HTML for the Old Image Cleanup list.
	 *
	 * @param array $items Pending cleanup items.
	 * @return string Escaped HTML.
	 */
	public function render_cleanup_items_html( $items ) {
		if ( empty( $items ) ) {
			return '<div class="piu-cleanup-empty" style="text-align: center; padding: 24px 16px; background: #f7f6f3; border: 1px dashed #d6d3cd; border-radius: 10px; color: #5c5b57; font-size: 13px;">'
				. esc_html__( 'No pending old images to clean up. All clear!', 'product-image-upscale' )
				. '</div>';
		}

		ob_start();
		?>
		<div class="piu-cleanup-list" style="display: flex; flex-direction: column; gap: 12px;">
			<?php foreach ( $items as $item ) :
				$old_id  = isset( $item['old_attach_id'] ) ? (int) $item['old_attach_id'] : 0;
				$new_id  = isset( $item['new_attach_id'] ) ? (int) $item['new_attach_id'] : 0;
				$blog_id = isset( $item['blog_id'] ) ? (int) $item['blog_id'] : 0;

				$switched = false;
				if ( is_multisite() && $blog_id && $blog_id !== get_current_blog_id() ) {
					switch_to_blog( $blog_id );
					$switched = true;
				}

				$old_thumb = $old_id ? wp_get_attachment_image_url( $old_id, 'thumbnail' ) : '';
				$old_file  = $old_id ? get_attached_file( $old_id ) : '';
				$old_name  = $old_file ? wp_basename( $old_file ) : ( ! empty( $item['old_url'] ) ? wp_basename( $item['old_url'] ) : '#' . $old_id );
				$old_url   = ! empty( $item['old_url'] ) ? $item['old_url'] : ( $old_id ? wp_get_attachment_url( $old_id ) : '' );

				$new_thumb = $new_id ? wp_get_attachment_image_url( $new_id, 'thumbnail' ) : '';
				$new_file  = $new_id ? get_attached_file( $new_id ) : '';
				$new_name  = $new_file ? wp_basename( $new_file ) : ( ! empty( $item['new_url'] ) ? wp_basename( $item['new_url'] ) : '#' . $new_id );
				$new_url   = $new_id ? wp_get_attachment_url( $new_id ) : ( ! empty( $item['new_url'] ) ? $item['new_url'] : '' );
				// Strip cache-bust query param when copying canonical WebP URL.
				$clean_new_url = $new_url ? remove_query_arg( 'v', $new_url ) : '';

				if ( $switched ) {
					restore_current_blog();
				}

				$refs       = isset( $item['references'] ) && is_array( $item['references'] ) ? $item['references'] : array();
				$wc_usages  = isset( $item['wc_usages'] ) && is_array( $item['wc_usages'] ) ? $item['wc_usages'] : array();
				$total_refs = count( $refs ) + count( $wc_usages );
				$is_ready   = ( 0 === $total_refs );
				?>
				<div class="piu-cleanup-row" data-old-id="<?php echo esc_attr( $old_id ); ?>" style="border: 1px solid <?php echo $is_ready ? '#a7f3d0' : '#e6e4df'; ?>; background: <?php echo $is_ready ? '#f0fdf4' : '#ffffff'; ?>; border-radius: 10px; padding: 14px 16px;">
					<div class="piu-cleanup-row-main">
						<div class="piu-cleanup-pair">
							<!-- Old Image -->
							<div class="piu-cleanup-media">
								<?php if ( $old_thumb ) : ?>
									<img src="<?php echo esc_url( $old_thumb ); ?>" alt="" style="width: 44px; height: 44px; object-fit: cover; border-radius: 6px; border: 1px solid #d6d3cd; flex-shrink: 0;" />
								<?php else : ?>
									<div style="width: 44px; height: 44px; border-radius: 6px; background: #f7f6f3; border: 1px solid #d6d3cd; flex-shrink: 0;"></div>
								<?php endif; ?>
								<div style="min-width: 0;">
									<div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #5c5b57; font-variant-numeric: tabular-nums;"><?php esc_html_e( 'Old Image', 'product-image-upscale' ); ?> (#<?php echo esc_html( $old_id ); ?>)</div>
									<div style="font-size: 12px; font-weight: 600; color: #0f0f10; word-break: break-word;"><?php echo esc_html( $old_name ); ?></div>
								</div>
							</div>

							<span class="piu-cleanup-arrow" aria-hidden="true">&rarr;</span>

							<!-- New WebP Image -->
							<div class="piu-cleanup-media">
								<?php if ( $new_thumb ) : ?>
									<img src="<?php echo esc_url( $new_thumb ); ?>" alt="" style="width: 44px; height: 44px; object-fit: cover; border-radius: 6px; border: 1px solid #93c5fd; flex-shrink: 0;" />
								<?php else : ?>
									<div style="width: 44px; height: 44px; border-radius: 6px; background: #eff6ff; border: 1px solid #bfdbfe; flex-shrink: 0;"></div>
								<?php endif; ?>
								<div style="min-width: 0;">
									<div style="font-size: 10px; font-weight: 700; text-transform: uppercase; color: #2563eb; font-variant-numeric: tabular-nums;"><?php esc_html_e( 'New WebP', 'product-image-upscale' ); ?> (#<?php echo esc_html( $new_id ); ?>)</div>
									<div style="font-size: 12px; font-weight: 600; color: #0f0f10; word-break: break-word;"><?php echo esc_html( $new_name ); ?></div>
									<?php if ( $clean_new_url ) : ?>
										<button type="button" class="button-link piu-cleanup-copy-url" data-url="<?php echo esc_attr( $clean_new_url ); ?>">
											<?php esc_html_e( 'Copy WebP URL', 'product-image-upscale' ); ?>
										</button>
									<?php endif; ?>
								</div>
							</div>
						</div>

						<!-- Status & Remove Action -->
						<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
							<?php if ( $is_ready ) : ?>
								<span class="piu-badge" style="background: #dcfce7; color: #166534; border: 1px solid #86efac; font-size: 11px; padding: 4px 10px; border-radius: 999px; font-weight: 700;">
									<?php esc_html_e( 'Ready to Clean', 'product-image-upscale' ); ?>
								</span>
							<?php else : ?>
								<span class="piu-badge" style="background: #fffbeb; color: #92400e; border: 1px solid #fde68a; font-size: 11px; padding: 4px 10px; border-radius: 999px; font-weight: 700; font-variant-numeric: tabular-nums;">
									<?php
									printf(
										/* translators: %d: reference count */
										esc_html( _n( '%d Reference Active', '%d References Active', $total_refs, 'product-image-upscale' ) ),
										$total_refs
									);
									?>
								</span>
							<?php endif; ?>

							<button type="button" class="button piu-cleanup-remove-btn" data-old-id="<?php echo esc_attr( $old_id ); ?>" <?php disabled( ! $is_ready ); ?>>
								<?php esc_html_e( 'Remove Old Image', 'product-image-upscale' ); ?>
							</button>
						</div>
					</div>

					<?php if ( ! $is_ready ) : ?>
						<div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed #e6e4df;">
							<div style="font-size: 11px; font-weight: 700; color: #5c5b57; margin-bottom: 6px;">
								<?php esc_html_e( 'Still referenced in:', 'product-image-upscale' ); ?>
							</div>
							<ul style="margin: 0; padding-left: 16px; font-size: 12px; color: #0f0f10; display: flex; flex-direction: column; gap: 4px;">
								<?php foreach ( $refs as $ref ) :
									$sources_str = ! empty( $ref['sources'] ) ? implode( ', ', $ref['sources'] ) : '';
									?>
									<li>
										<strong><?php echo esc_html( $ref['post_title'] ); ?></strong>
										<span style="color: #5c5b57;">(<?php echo esc_html( $ref['post_type'] ); ?><?php echo $sources_str ? ' — ' . esc_html( $sources_str ) : ''; ?>)</span>
										<?php if ( ! empty( $ref['edit_url'] ) ) : ?>
											<a href="<?php echo esc_url( $ref['edit_url'] ); ?>" target="_blank" rel="noopener" style="margin-left: 6px; font-weight: 600; color: #2563eb;">
												<?php esc_html_e( 'Edit', 'product-image-upscale' ); ?> &rarr;
											</a>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
								<?php foreach ( $wc_usages as $usage ) : ?>
									<li>
										<strong><?php echo esc_html( $usage['post_title'] ); ?></strong>
										<span style="color: #5c5b57;">(<?php echo esc_html( 'WooCommerce ' . $usage['usage'] ); ?>)</span>
										<?php if ( ! empty( $usage['edit_url'] ) ) : ?>
											<a href="<?php echo esc_url( $usage['edit_url'] ); ?>" target="_blank" rel="noopener" style="margin-left: 6px; font-weight: 600; color: #2563eb;">
												<?php esc_html_e( 'Edit', 'product-image-upscale' ); ?> &rarr;
											</a>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * AJAX handler: Re-scan all pending old image cleanup references.
	 */
	public function ajax_rescan_cleanup() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$items = $this->rescan_pending_cleanup_items();

		wp_send_json_success( array(
			'count' => count( $items ),
			'items' => array_values( $items ),
			'html'  => $this->render_cleanup_items_html( $items ),
		) );
	}

	/**
	 * AJAX handler: Safely remove an old image after live server-side reference verification.
	 */
	public function ajax_remove_old_image() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$old_attach_id = isset( $_POST['old_attach_id'] ) ? intval( $_POST['old_attach_id'] ) : 0;

		$res = $this->remove_old_cleanup_image( $old_attach_id );
		if ( is_wp_error( $res ) ) {
			$items = $this->get_pending_cleanup_items();
			wp_send_json_error( array(
				'message' => $res->get_error_message(),
				'code'    => $res->get_error_code(),
				'count'   => count( $items ),
				'html'    => $this->render_cleanup_items_html( $items ),
			) );
			return;
		}

		$items = $this->get_pending_cleanup_items();
		wp_send_json_success( array(
			'message'       => __( 'Old image deleted safely.', 'product-image-upscale' ),
			'old_attach_id' => $old_attach_id,
			'count'         => count( $items ),
			'html'          => $this->render_cleanup_items_html( $items ),
		) );
	}

	/**
	 * Apply upscaled output to WordPress attachment with full WebP & reference-protection details.
	 *
	 * @param int    $attach_id      Original attachment ID.
	 * @param string $output_url     URL of upscaled image on CDN.
	 * @param int    $product_id     Optional WooCommerce Product ID.
	 * @param bool   $replace        Whether to overwrite in place or duplicate.
	 * @param int    $scale          Upscale scale factor (2, 4, 8).
	 * @param bool   $set_as_primary Whether to set duplicated image as primary product thumbnail.
	 * @param int    $owner_blog_id  Blog ID for multisite support.
	 * @return array Result details including target_id, mode, link_info, webp_protected, warning_message, error.
	 */
	public function apply_upscaled_result_detailed( $attach_id, $output_url, $product_id = 0, $replace = true, $scale = 2, $set_as_primary = false, $owner_blog_id = 0 ) {
		$attach_id       = (int) $attach_id;
		$product_id      = (int) $product_id;
		$target_id       = $attach_id;
		$effective_mode  = $replace ? 'replace' : 'duplicate';
		$webp_enabled    = $this->is_webp_output_enabled();
		$webp_protected  = false;
		$references      = array();
		$warning_message = '';
		$error           = null;
		$link_info       = array(
			'is_primary'         => ( $product_id > 0 && (int) get_post_thumbnail_id( $product_id ) === $attach_id ),
			'gallery_updated'    => false,
			'updated_variations' => array(),
			'new_gallery_ids'    => $product_id > 0 ? (string) get_post_meta( $product_id, '_product_image_gallery', true ) : '',
		);

		$switched = false;
		if ( is_multisite() && $owner_blog_id && (int) $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( (int) $owner_blog_id );
			$switched = true;
		}

		if ( $replace ) {
			if ( $webp_enabled ) {
				// Scan for hardcoded URL references before converting in-place to .webp.
				$references = $this->find_image_url_references( $attach_id, 0 );

				if ( empty( $references ) ) {
					// Case A: 0 hardcoded URL references — safe to convert in-place to .webp.
					$res = $this->replace_attachment_file_to_webp( $attach_id, $output_url );
					if ( is_wp_error( $res ) ) {
						$error = $res;
					} else {
						update_post_meta( $attach_id, self::META_IS_UPSCALED, true );
					}
					if ( $switched ) {
						restore_current_blog();
						$switched = false;
					}
				} else {
					// Case B: >= 1 hardcoded URL references — keep original intact and create .webp duplicate.
					if ( $switched ) {
						restore_current_blog();
						$switched = false;
					}
					$new_attach_id = $this->duplicate_and_create_attachment( $attach_id, $output_url, $product_id, $scale, $owner_blog_id, true );
					if ( is_wp_error( $new_attach_id ) ) {
						$error = $new_attach_id;
					} else {
						$target_id      = (int) $new_attach_id;
						$effective_mode = 'duplicate';
						$webp_protected = true;

						if ( $product_id > 0 ) {
							$link_info = $this->link_upscaled_attachment_to_product( $product_id, $attach_id, $new_attach_id, $set_as_primary );
						}
						$this->swap_woocommerce_attachment_usages( $attach_id, $new_attach_id, $owner_blog_id );

						$this->record_pending_cleanup_item( $attach_id, $new_attach_id, $references, $product_id, $owner_blog_id );

						$warning_message = sprintf(
							/* translators: 1: new WebP attachment ID, 2: old attachment ID, 3: reference count */
							__( 'Created WebP copy (#%1$d). Original image (#%2$d) was preserved because %3$d hardcoded URL reference(s) were detected. Review in Settings → Old Image Cleanup.', 'product-image-upscale' ),
							$new_attach_id,
							$attach_id,
							count( $references )
						);
					}
				}
			} else {
				$res = $this->replace_attachment_file( $attach_id, $output_url );
				if ( is_wp_error( $res ) ) {
					$error = $res;
				} else {
					update_post_meta( $attach_id, self::META_IS_UPSCALED, true );
				}
				if ( $switched ) {
					restore_current_blog();
					$switched = false;
				}
			}
		} else {
			if ( $switched ) {
				restore_current_blog();
				$switched = false;
			}
			$new_attach_id = $this->duplicate_and_create_attachment( $attach_id, $output_url, $product_id, $scale, $owner_blog_id, $webp_enabled );
			if ( is_wp_error( $new_attach_id ) ) {
				$error = $new_attach_id;
			} else {
				$target_id = (int) $new_attach_id;
				if ( $product_id > 0 ) {
					$link_info = $this->link_upscaled_attachment_to_product( $product_id, $attach_id, $new_attach_id, $set_as_primary );
				}
			}
		}

		if ( $switched ) {
			restore_current_blog();
		}

		if ( null === $error ) {
			/**
			 * Action hook fired after an image is upscaled and applied.
			 *
			 * @param int    $attach_id  Original attachment ID.
			 * @param int    $product_id Associated WooCommerce product ID (or 0).
			 * @param string $mode       'replace' or 'duplicate'.
			 * @param int    $target_id  Active attachment ID after upscaling.
			 */
			do_action( 'prodaiim_image_upscaled', $attach_id, $product_id, $effective_mode, $target_id );
		}

		return array(
			'target_id'         => $target_id,
			'mode'              => $effective_mode,
			'effective_replace' => ( 'replace' === $effective_mode ),
			'link_info'         => $link_info,
			'webp_protected'    => $webp_protected,
			'references'        => $references,
			'warning_message'   => $warning_message,
			'error'             => $error,
		);
	}

	/**
	 * Build JSON response payload after an upscale completes.
	 *
	 * @param int    $post_id    Original attachment ID.
	 * @param int    $product_id Product ID (or 0).
	 * @param string $output_url Remote upscaled image URL.
	 * @param array  $applied    Result from apply_upscaled_result_detailed().
	 * @return array
	 */
	private function build_upscale_success_response( $post_id, $product_id, $output_url, $applied ) {
		$target_id = (int) $applied['target_id'];
		$link_info = $applied['link_info'];

		$response_data = array(
			'message'            => __( 'Image upscaled successfully.', 'product-image-upscale' ),
			'url'                => $output_url,
			'status'             => 'succeeded',
			'replace'            => ! empty( $applied['effective_replace'] ),
			'target_id'          => $target_id,
			'is_primary'         => ! empty( $link_info['is_primary'] ),
			'gallery_updated'    => ! empty( $link_info['gallery_updated'] ),
			'updated_variations' => ! empty( $link_info['updated_variations'] ) ? $link_info['updated_variations'] : array(),
			'new_gallery_ids'    => isset( $link_info['new_gallery_ids'] ) ? $link_info['new_gallery_ids'] : ( $product_id > 0 ? (string) get_post_meta( $product_id, '_product_image_gallery', true ) : '' ),
			'original_post_id'   => (int) $post_id,
			'webp_protected'     => ! empty( $applied['webp_protected'] ),
			'references_count'   => ! empty( $applied['references'] ) ? count( $applied['references'] ) : 0,
			'warning_message'    => ! empty( $applied['warning_message'] ) ? $applied['warning_message'] : '',
			'has_backup'         => $this->has_original_backup( $target_id ),
		);

		$updated_target_info = $this->get_attachment_info( $target_id, true );
		if ( $updated_target_info ) {
			$response_data['width']     = $updated_target_info['width'];
			$response_data['height']    = $updated_target_info['height'];
			$response_data['filesize']  = $updated_target_info['filesize'];
			$response_data['src']       = $updated_target_info['url'];
			$response_data['thumb_src'] = $updated_target_info['thumb_url'];
		} else {
			$response_data['src']       = $output_url;
			$response_data['thumb_src'] = $output_url;
		}

		return $response_data;
	}

	/**
	 * Apply upscaled output to WordPress attachment (replace or duplicate).
	 *
	 * @param int    $attach_id      Original attachment ID.
	 * @param string $output_url     URL of upscaled image on CDN.
	 * @param int    $product_id     Optional WooCommerce Product ID.
	 * @param bool   $replace        Whether to overwrite in place or duplicate.
	 * @param int    $scale          Upscale scale factor (2, 4, 8).
	 * @param bool   $set_as_primary Whether to set duplicated image as primary product thumbnail.
	 * @param int    $owner_blog_id  Blog ID for multisite support.
	 * @return int Target attachment ID ($attach_id if replaced, or newly created attachment ID).
	 */
	public function apply_upscaled_result( $attach_id, $output_url, $product_id = 0, $replace = true, $scale = 2, $set_as_primary = false, $owner_blog_id = 0 ) {
		$applied = $this->apply_upscaled_result_detailed( $attach_id, $output_url, $product_id, $replace, $scale, $set_as_primary, $owner_blog_id );
		return (int) $applied['target_id'];
	}

	/**
	 * Restore an attachment back to its preserved _prodaiim_original_file backup.
	 *
	 * Handles both same-format replacements and WebP replacements, deletes stale generated
	 * thumbnails, regenerates metadata, and clears upscaled status flags.
	 *
	 * @param int $attach_id Attachment post ID.
	 * @return array|WP_Error Attachment info array on success, or WP_Error on failure.
	 */
	public function restore_original_attachment( $attach_id ) {
		$attach_id = (int) $attach_id;
		if ( $attach_id <= 0 ) {
			return new WP_Error( 'invalid_attachment', __( 'Invalid image ID.', 'product-image-upscale' ) );
		}

		$owner_blog_id = is_multisite() ? $this->locate_attachment_blog_id( $attach_id ) : 0;
		$switched      = false;
		if ( is_multisite() && $owner_blog_id && (int) $owner_blog_id !== get_current_blog_id() ) {
			switch_to_blog( (int) $owner_blog_id );
			$switched = true;
		}

		if ( 'attachment' !== get_post_type( $attach_id ) ) {
			if ( $switched ) {
				restore_current_blog();
			}
			return new WP_Error( 'invalid_attachment', __( 'Attachment not found.', 'product-image-upscale' ) );
		}

		$backup_file = $this->get_valid_backup_file_path( $attach_id );
		if ( ! $backup_file ) {
			if ( $switched ) {
				restore_current_blog();
			}
			return new WP_Error( 'no_backup', __( 'No original backup file was found for this image.', 'product-image-upscale' ) );
		}

		$current_file = get_attached_file( $attach_id );
		$current_meta = wp_get_attachment_metadata( $attach_id );
		$backup_info  = pathinfo( $backup_file );
		$backup_ext   = isset( $backup_info['extension'] ) ? strtolower( $backup_info['extension'] ) : '';
		$current_info = $current_file ? pathinfo( $current_file ) : array();
		$current_ext  = isset( $current_info['extension'] ) ? strtolower( $current_info['extension'] ) : '';

		// Reconstruct original destination path when converted (e.g. .jpg -> .webp) or reuse current file path.
		if ( $current_file && $current_ext === $backup_ext ) {
			$restore_path = $current_file;
		} else {
			$orig_stem    = preg_replace( '/-prodaiim-backup$/', '', $backup_info['filename'] );
			$target_name  = $orig_stem . ( $backup_ext ? '.' . $backup_ext : '' );
			$restore_dir  = ! empty( $current_info['dirname'] ) ? $current_info['dirname'] : $backup_info['dirname'];
			$restore_path = trailingslashit( $restore_dir ) . $target_name;
		}

		if ( ! @copy( $backup_file, $restore_path ) ) {
			if ( $switched ) {
				restore_current_blog();
			}
			return new WP_Error( 'restore_copy_failed', __( 'Failed to copy backup file back to media library.', 'product-image-upscale' ) );
		}

		// Clean stale thumbnails and mismatched current file (e.g. .webp created during in-place conversion).
		$files_to_remove = array();
		if ( $current_file && $current_file !== $restore_path && $current_file !== $backup_file ) {
			$files_to_remove[] = $current_file;
		}
		if ( ! empty( $current_meta['sizes'] ) && is_array( $current_meta['sizes'] ) && ! empty( $current_info['dirname'] ) ) {
			foreach ( $current_meta['sizes'] as $size_data ) {
				if ( ! empty( $size_data['file'] ) ) {
					$files_to_remove[] = trailingslashit( $current_info['dirname'] ) . $size_data['file'];
				}
			}
		}
		foreach ( array_unique( $files_to_remove ) as $stale_file ) {
			if ( $stale_file && $stale_file !== $restore_path && $stale_file !== $backup_file && file_exists( $stale_file ) ) {
				wp_delete_file( $stale_file );
			}
		}

		// Update attachment path, MIME type, guid, and metadata.
		update_attached_file( $attach_id, $restore_path );
		$restored_filetype = wp_check_filetype( $restore_path );
		$restored_mime     = ! empty( $restored_filetype['type'] ) ? $restored_filetype['type'] : $this->detect_image_mime( $restore_path );
		if ( $restored_mime ) {
			wp_update_post( array(
				'ID'             => $attach_id,
				'post_mime_type' => $restored_mime,
			) );
		}

		if ( $current_file !== $restore_path ) {
			$upload_dir = wp_upload_dir();
			$norm_base  = wp_normalize_path( trailingslashit( $upload_dir['basedir'] ) );
			$norm_rest  = wp_normalize_path( $restore_path );
			$rel_path   = ( 0 === strpos( $norm_rest, $norm_base ) ) ? substr( $norm_rest, strlen( $norm_base ) ) : wp_basename( $restore_path );
			$new_guid   = trailingslashit( $upload_dir['baseurl'] ) . ltrim( $rel_path, '/' );

			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->posts,
				array( 'guid' => $new_guid ),
				array( 'ID' => $attach_id ),
				array( '%s' ),
				array( '%d' )
			);
			clean_post_cache( $attach_id );
		}

		if ( file_exists( $backup_file ) ) {
			wp_delete_file( $backup_file );
		}
		delete_post_meta( $attach_id, '_prodaiim_original_file' );
		delete_post_meta( $attach_id, self::META_IS_UPSCALED );
		update_post_meta( $attach_id, '_prodaiim_version', time() );

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attach_data = wp_generate_attachment_metadata( $attach_id, $restore_path );
		wp_update_attachment_metadata( $attach_id, $attach_data );
		clean_attachment_cache( $attach_id );

		if ( $switched ) {
			restore_current_blog();
		}

		return $this->get_attachment_info( $attach_id, true );
	}

	/**
	 * AJAX handler: 1-click Restore Original from _prodaiim_original_file backup.
	 */
	public function ajax_restore_original() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$post_id    = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
		$product_id = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;

		$access = $this->current_user_can_access_attachment_and_product( $post_id, $product_id );
		if ( is_wp_error( $access ) ) {
			wp_send_json_error( array( 'message' => $access->get_error_message() ) );
			return;
		}

		$restored_info = $this->restore_original_attachment( $post_id );
		if ( is_wp_error( $restored_info ) ) {
			wp_send_json_error( array( 'message' => $restored_info->get_error_message() ) );
			return;
		}

		$width     = ! empty( $restored_info['width'] ) ? (int) $restored_info['width'] : 0;
		$height    = ! empty( $restored_info['height'] ) ? (int) $restored_info['height'] : 0;
		$threshold = (int) get_option( 'prodaiim_low_res_threshold', 1000 );

		wp_send_json_success( array(
			'message'    => __( 'Original image restored.', 'product-image-upscale' ),
			'post_id'    => $post_id,
			'width'      => $width,
			'height'     => $height,
			'filesize'   => ! empty( $restored_info['filesize'] ) ? $restored_info['filesize'] : '',
			'src'        => ! empty( $restored_info['url'] ) ? $restored_info['url'] : '',
			'thumb_src'  => ! empty( $restored_info['thumb_url'] ) ? $restored_info['thumb_url'] : '',
			'is_low_res' => self::is_low_res( $width, $height, $threshold, $post_id ),
		) );
	}

	/**
	 * Handle AJAX status polling.
	 */
	public function ajax_check_status() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$image_id       = isset( $_POST['image_id'] ) ? sanitize_text_field( wp_unslash( $_POST['image_id'] ) ) : '';
		$post_id        = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
		$product_id     = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
		$scale          = isset( $_POST['scale'] ) ? intval( $_POST['scale'] ) : 2;
		if ( ! in_array( $scale, array( 2, 4, 8 ), true ) ) {
			$scale = 2;
		}
		$replace        = isset( $_POST['replace'] ) && sanitize_text_field( wp_unslash( $_POST['replace'] ) ) === 'true';
		$set_as_primary = isset( $_POST['set_as_primary'] ) && sanitize_text_field( wp_unslash( $_POST['set_as_primary'] ) ) === 'true';

		if ( ! $image_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing Image ID.', 'product-image-upscale' ) ) );
			return;
		}

		$access = $this->current_user_can_access_attachment_and_product( $post_id, $product_id );
		if ( is_wp_error( $access ) ) {
			wp_send_json_error( array( 'message' => $access->get_error_message() ) );
			return;
		}

		$job_key  = 'prodaiim_job_' . md5( $image_id );
		$job_meta = get_transient( $job_key );
		if ( is_array( $job_meta ) ) {
			if (
				( isset( $job_meta['post_id'] ) && (int) $job_meta['post_id'] !== $post_id ) ||
				( isset( $job_meta['product_id'] ) && (int) $job_meta['product_id'] !== $product_id )
			) {
				wp_send_json_error( array( 'message' => __( 'Job target mismatch.', 'product-image-upscale' ) ) );
				return;
			}
		}

		$result = $this->api->get_status( $image_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			) );
			return;
		}

		if ( $result['success'] && 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
			delete_transient( $job_key );
			$img_info      = $this->get_attachment_info( $post_id );
			$owner_blog_id = ! empty( $img_info['blog_id'] ) ? (int) $img_info['blog_id'] : (int) $access['owner_blog_id'];

			$applied = $this->apply_upscaled_result_detailed( $post_id, $result['output'], $product_id, $replace, $scale, $set_as_primary, $owner_blog_id );

			if ( ! empty( $applied['error'] ) && is_wp_error( $applied['error'] ) ) {
				wp_send_json_error( array( 'message' => $applied['error']->get_error_message() ) );
				return;
			}

			wp_send_json_success( $this->build_upscale_success_response( $post_id, $product_id, $result['output'], $applied ) );
			return;
		}

		if ( isset( $result['status'] ) && 'processing' !== $result['status'] ) {
			delete_transient( $job_key );
		}

		wp_send_json_success( array(
			'status'  => $result['status'],
			'message' => ! empty( $result['message'] ) ? $result['message'] : __( 'Upscale failed on server.', 'product-image-upscale' ),
		));
	}

	/**
	 * Add Batch Action.
	 */
	public function register_bulk_actions( $bulk_actions ) {
		$bulk_actions['prodaiim_batch_upscale'] = __( 'Batch Upscale with Product Image Upscale', 'product-image-upscale' );
		return $bulk_actions;
	}

	/**
	 * Handle bulk upscale action.
	 */
	public function handle_bulk_actions( $redirect_to, $action, $post_ids ) {
		if ( 'prodaiim_batch_upscale' !== $action || empty( $post_ids ) ) {
			return $redirect_to;
		}

		$scale     = (int) get_option( 'prodaiim_upscale_factor', 2 );
		$scale     = in_array( $scale, array( 2, 4, 8 ), true ) ? $scale : 2;
		$safe_mode = (bool) get_option( 'prodaiim_safe_mode', 0 );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			$queued_count = 0;
			foreach ( $post_ids as $index => $post_id ) {
				$post_id = intval( $post_id );
				if ( ! $post_id || 'attachment' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
					continue;
				}
				if ( 'image/gif' === get_post_mime_type( $post_id ) ) {
					continue;
				}
				as_schedule_single_action(
					time() + ( $queued_count * 2 ),
					'prodaiim_process_background_attachment_upscale',
					array(
						'attachment_id' => $post_id,
						'scale'         => $scale,
						'replace'       => ! $safe_mode,
					),
					'prodaiim-upscale'
				);
				$queued_count++;
			}
			$redirect_to = add_query_arg( 'prodaiim_media_queued', $queued_count, $redirect_to );
			return $redirect_to;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}

		$processed_count = 0;

		foreach ( $post_ids as $post_id ) {
			$post_id = intval( $post_id );
			if ( ! $post_id || 'attachment' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			if ( get_post_meta( $post_id, '_prodaiim_is_upscaled', true ) ) {
				continue;
			}

			if ( 'image/gif' === get_post_mime_type( $post_id ) ) {
				continue;
			}

			$file_path = get_attached_file( $post_id );
			$file_size = $file_path && file_exists( $file_path ) ? filesize( $file_path ) : 0;

			if ( $file_size > 50 * 1024 * 1024 ) {
				continue;
			}

			$image_url = wp_get_attachment_url( $post_id );

			if ( $image_url ) {
				$image_url = set_url_scheme( $image_url, 'https' );
				if ( 0 !== strpos( $image_url, 'https://' ) ) {
					continue;
				}
				$result = $this->api->upscale_image( $image_url, '', $scale, $file_path );

				if ( is_wp_error( $result ) && 'no_credits' === $result->get_error_code() ) {
					$this->handle_out_of_credits_pause();
					break;
				}

				if ( ! is_wp_error( $result ) && isset( $result['status'] ) ) {
					if ( 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
						$this->apply_upscaled_result( $post_id, $result['output'], 0, ! $safe_mode, $scale );
						$processed_count++;
					} elseif ( 'processing' === $result['status'] && ! empty( $result['id'] ) && function_exists( 'as_schedule_single_action' ) ) {
						as_schedule_single_action(
							time() + 10,
							'prodaiim_poll_processing_job',
							array(
								'image_id'       => (string) $result['id'],
								'attach_id'      => (int) $post_id,
								'product_id'     => 0,
								'scale'          => (int) $scale,
								'replace'        => (bool) ( ! $safe_mode ),
								'set_as_primary' => false,
								'owner_blog_id'  => 0,
								'attempt'        => 1,
							),
							'prodaiim-upscale'
						);
						$processed_count++;
					}
				}
			}
		}

		$redirect_to = add_query_arg( 'bulk_upscaled', $processed_count, $redirect_to );

		return $redirect_to;
	}

	/**
	 * Process background attachment upscale via Action Scheduler.
	 *
	 * @param int  $attachment_id Attachment post ID.
	 * @param int  $scale         Scale factor (2, 4, 8).
	 * @param bool $replace       Whether to overwrite original file in-place.
	 */
	public function process_background_attachment_upscale( $attachment_id, $scale = 2, $replace = true ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}

		$attachment_id = intval( $attachment_id );
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return;
		}

		if ( $this->is_queue_paused() ) {
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 120,
					'prodaiim_process_background_attachment_upscale',
					array(
						'attachment_id' => $attachment_id,
						'scale'         => (int) $scale,
						'replace'       => (bool) $replace,
					),
					'prodaiim-upscale'
				);
			}
			return;
		}

		if ( 'image/gif' === get_post_mime_type( $attachment_id ) ) {
			return;
		}

		$file_path = get_attached_file( $attachment_id );
		$file_size = $file_path && file_exists( $file_path ) ? filesize( $file_path ) : 0;

		if ( $file_size > 50 * 1024 * 1024 ) {
			return;
		}

		$image_url = wp_get_attachment_url( $attachment_id );
		if ( ! $image_url ) {
			return;
		}

		$image_url = set_url_scheme( $image_url, 'https' );
		if ( 0 !== strpos( $image_url, 'https://' ) ) {
			return;
		}

		$scale = in_array( intval( $scale ), array( 2, 4, 8 ), true ) ? intval( $scale ) : 2;

		$result = $this->api->upscale_image( $image_url, '', $scale, $file_path );

		if ( is_wp_error( $result ) && 'no_credits' === $result->get_error_code() ) {
			$this->handle_out_of_credits_pause();
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 120,
					'prodaiim_process_background_attachment_upscale',
					array(
						'attachment_id' => $attachment_id,
						'scale'         => (int) $scale,
						'replace'       => (bool) $replace,
					),
					'prodaiim-upscale'
				);
			}
			return;
		}

		if ( ! is_wp_error( $result ) && isset( $result['status'] ) ) {
			if ( 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
				$this->apply_upscaled_result( $attachment_id, $result['output'], 0, $replace, $scale );
			} elseif ( 'processing' === $result['status'] && ! empty( $result['id'] ) && function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 10,
					'prodaiim_poll_processing_job',
					array(
						'image_id'       => (string) $result['id'],
						'attach_id'      => (int) $attachment_id,
						'product_id'     => 0,
						'scale'          => (int) $scale,
						'replace'        => (bool) $replace,
						'set_as_primary' => false,
						'owner_blog_id'  => 0,
						'attempt'        => 1,
					),
					'prodaiim-upscale'
				);
			}
		}
	}

	/**
	 * Register Bulk Action for WooCommerce Products list.
	 *
	 * @param array $bulk_actions Existing bulk actions.
	 * @return array
	 */
	public function register_product_bulk_actions( $bulk_actions ) {
		$bulk_actions['prodaiim_bulk_upscale_products'] = __( 'Upscale Images with AI', 'product-image-upscale' );
		return $bulk_actions;
	}

	/**
	 * AJAX endpoint: Retrieve all images and metadata for selected product IDs.
	 */
	public function ajax_get_products_images() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_products' ) && ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$product_ids = isset( $_POST['product_ids'] ) ? array_filter( array_map( 'intval', (array) $_POST['product_ids'] ) ) : array();

		if ( empty( $product_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No products specified.', 'product-image-upscale' ) ) );
			return;
		}

		$products_data           = array();
		$total_images            = 0;
		$low_res_count           = 0;
		$already_upscaled_count  = 0;
		$no_image_products_count = 0;

		foreach ( $product_ids as $pid ) {
			$pid = intval( $pid );
			if ( $pid <= 0 || 'product' !== get_post_type( $pid ) || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
			$p_title = html_entity_decode( get_the_title( $pid ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( empty( $p_title ) ) {
				/* translators: %d: product ID */
				$p_title = sprintf( __( 'Product #%d', 'product-image-upscale' ), $pid );
			}

			$images = $this->get_product_all_images( $pid );

			if ( empty( $images ) ) {
				$no_image_products_count++;
			}

			$formatted_images = array();
			foreach ( $images as $img ) {
				$img_id      = $img['id'];
				$width       = isset( $img['width'] ) ? (int) $img['width'] : 0;
				$height      = isset( $img['height'] ) ? (int) $img['height'] : 0;
				$threshold   = get_option( 'prodaiim_low_res_threshold', 1000 );
				$is_low_res  = self::is_low_res( $width, $height, $threshold, $img_id );
				$is_upscaled = ! empty( $img['is_upscaled'] );
				$file_path   = ! empty( $img['file_path'] ) ? $img['file_path'] : '';
				$file_size   = ! empty( $img['filesize'] ) ? $img['filesize'] : '';
				$thumb_src   = ! empty( $img['thumb_url'] ) ? $img['thumb_url'] : $img['url'];
				$full_src    = $img['url'];

				if ( $is_low_res ) {
					$low_res_count++;
				}
				if ( $is_upscaled ) {
					$already_upscaled_count++;
				}
				$total_images++;

				$formatted_images[] = array(
					'id'             => $img_id,
					'role'           => $img['role'],
					'variation_name' => ! empty( $img['variation_name'] ) ? $img['variation_name'] : '',
					'width'          => $width,
					'height'         => $height,
					'is_low_res'     => $is_low_res,
					'is_upscaled'    => $is_upscaled,
					'filesize'       => $file_size,
					'thumb_src'      => $thumb_src ? $thumb_src : $full_src,
					'src'            => $full_src,
				);
			}

			$products_data[] = array(
				'id'       => $pid,
				'title'    => $p_title,
				'edit_url' => get_edit_post_link( $pid, 'raw' ),
				'images'   => $formatted_images,
			);
		}

		if ( empty( $products_data ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		wp_send_json_success( array(
			'products'                => $products_data,
			'total_products'          => count( $products_data ),
			'total_images'            => $total_images,
			'low_res_count'           => $low_res_count,
			'already_upscaled_count'  => $already_upscaled_count,
			'no_image_products_count' => $no_image_products_count,
			'has_action_scheduler'    => function_exists( 'as_schedule_single_action' ),
		) );
	}

	/**
	 * Handle WooCommerce Products List Bulk Action.
	 *
	 * @param string $redirect_to URL to redirect to after bulk action.
	 * @param string $action      Action being executed.
	 * @param array  $post_ids    Array of product IDs.
	 * @return string
	 */
	public function handle_product_bulk_actions( $redirect_to, $action, $post_ids ) {
		if ( 'prodaiim_bulk_upscale_products' !== $action || empty( $post_ids ) ) {
			return $redirect_to;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$scale     = isset( $_REQUEST['prodaiim_bulk_scale'] ) ? intval( $_REQUEST['prodaiim_bulk_scale'] ) : get_option( 'prodaiim_upscale_factor', 2 );
		$scale     = in_array( $scale, array( 2, 4, 8 ), true ) ? $scale : 2;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$texture   = isset( $_REQUEST['prodaiim_bulk_texture'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['prodaiim_bulk_texture'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$safe_mode = ! isset( $_REQUEST['prodaiim_bulk_safe_mode'] ) || 'false' !== sanitize_text_field( wp_unslash( $_REQUEST['prodaiim_bulk_safe_mode'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$scope     = isset( $_REQUEST['prodaiim_bulk_scope'] ) && 'primary' === sanitize_text_field( wp_unslash( $_REQUEST['prodaiim_bulk_scope'] ) ) ? 'primary' : 'all';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$set_primary = ! isset( $_REQUEST['prodaiim_bulk_set_primary'] ) || 'false' !== sanitize_text_field( wp_unslash( $_REQUEST['prodaiim_bulk_set_primary'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skip_upscaled = ! isset( $_REQUEST['prodaiim_bulk_skip_upscaled'] ) || 'false' !== sanitize_text_field( wp_unslash( $_REQUEST['prodaiim_bulk_skip_upscaled'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$only_low_res = isset( $_REQUEST['prodaiim_bulk_only_low_res'] ) && 'true' === sanitize_text_field( wp_unslash( $_REQUEST['prodaiim_bulk_only_low_res'] ) );

		$scheduled_products  = 0;
		$total_images_queued = 0;

		if ( function_exists( 'as_schedule_single_action' ) ) {
			$time_offset = 0;
			foreach ( $post_ids as $pid ) {
				$pid     = intval( $pid );
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( $pid ) : null;
				if ( ( ! $product && 'product' !== get_post_type( $pid ) ) || ! current_user_can( 'edit_post', $pid ) ) {
					continue;
				}

				$queued = $this->enqueue_product_image_jobs(
					$pid,
					array(
						'scale'         => $scale,
						'texture'       => $texture,
						'safe_mode'     => $safe_mode,
						'scope'         => $scope,
						'set_primary'   => $set_primary,
						'skip_upscaled' => $skip_upscaled,
						'only_low_res'  => $only_low_res,
						'delay_offset'  => $time_offset,
					)
				);

				if ( $queued > 0 ) {
					$scheduled_products++;
					$total_images_queued += $queued;
					$time_offset         += $queued;
				}
			}

			$redirect_to = add_query_arg(
				array(
					'prodaiim_bulk_queued'   => $scheduled_products,
					'prodaiim_queued_images' => $total_images_queued,
				),
				$redirect_to
			);
		} else {
			// If Action Scheduler is not installed, redirect with notice
			$redirect_to = add_query_arg( 'prodaiim_no_scheduler', 1, $redirect_to );
		}

		return $redirect_to;
	}

	/**
	 * Enqueue individual Action Scheduler jobs for each eligible image in a WooCommerce product.
	 *
	 * @param int   $product_id WooCommerce product post ID.
	 * @param array $args       Queue options (scale, texture, safe_mode, scope, set_primary, skip_upscaled, only_low_res, selected_image_ids, delay_offset).
	 * @return int Number of per-image jobs scheduled.
	 */
	public function enqueue_product_image_jobs( $product_id, $args = array() ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return 0;
		}

		$product_id = (int) $product_id;
		$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product && 'product' !== get_post_type( $product_id ) ) {
			return 0;
		}

		$scale              = isset( $args['scale'] ) && in_array( (int) $args['scale'], array( 2, 4, 8 ), true ) ? (int) $args['scale'] : 2;
		$texture            = isset( $args['texture'] ) ? sanitize_text_field( $args['texture'] ) : '';
		$safe_mode          = isset( $args['safe_mode'] ) ? (bool) $args['safe_mode'] : true;
		$scope              = ( isset( $args['scope'] ) && 'primary' === $args['scope'] ) ? 'primary' : 'all';
		$set_primary        = isset( $args['set_primary'] ) ? (bool) $args['set_primary'] : true;
		$skip_upscaled      = isset( $args['skip_upscaled'] ) ? (bool) $args['skip_upscaled'] : true;
		$only_low_res       = isset( $args['only_low_res'] ) ? (bool) $args['only_low_res'] : false;
		$selected_image_ids = ! empty( $args['selected_image_ids'] ) && is_array( $args['selected_image_ids'] ) ? array_map( 'intval', $args['selected_image_ids'] ) : array();
		$delay_offset       = isset( $args['delay_offset'] ) ? max( 0, (int) $args['delay_offset'] ) : 0;
		$initial_delay      = isset( $args['initial_delay'] ) ? max( 0, (int) $args['initial_delay'] ) : 0;

		$images    = $this->get_product_all_images( $product_id, $scope );
		$threshold = (int) get_option( 'prodaiim_low_res_threshold', 1000 );
		$queued    = 0;
		$seen_ids  = array();

		foreach ( $images as $img ) {
			$attach_id = isset( $img['id'] ) ? (int) $img['id'] : 0;
			if ( $attach_id <= 0 || isset( $seen_ids[ $attach_id ] ) ) {
				continue;
			}
			$seen_ids[ $attach_id ] = true;

			if ( ! empty( $selected_image_ids ) && ! in_array( $attach_id, $selected_image_ids, true ) ) {
				continue;
			}
			if ( $skip_upscaled && ! empty( $img['is_upscaled'] ) ) {
				continue;
			}
			if ( $only_low_res ) {
				$w = isset( $img['width'] ) ? (int) $img['width'] : 0;
				$h = isset( $img['height'] ) ? (int) $img['height'] : 0;
				if ( ! self::is_low_res( $w, $h, $threshold, $attach_id ) ) {
					continue;
				}
			}

			$owner_blog_id     = ! empty( $img['blog_id'] ) ? (int) $img['blog_id'] : 0;
			$item_set_primary  = ( isset( $img['role'] ) && 'primary' === $img['role'] && $set_primary );
			$scheduled_at      = time() + $initial_delay + ( ( $delay_offset + $queued ) * 2 );

			as_schedule_single_action(
				$scheduled_at,
				'prodaiim_process_background_image_upscale',
				array(
					'attach_id'      => $attach_id,
					'product_id'     => $product_id,
					'scale'          => $scale,
					'texture'        => $texture,
					'safe_mode'      => $safe_mode,
					'set_as_primary' => $item_set_primary,
					'owner_blog_id'  => $owner_blog_id,
				),
				'prodaiim-upscale'
			);
			$queued++;
		}

		return $queued;
	}

	/**
	 * Process a single queued product image upscale via Action Scheduler.
	 *
	 * @param int    $attach_id      Attachment post ID.
	 * @param int    $product_id     Associated WooCommerce product ID.
	 * @param int    $scale          Scale factor (2, 4, 8).
	 * @param string $texture        Optional preset mode.
	 * @param bool   $safe_mode      Preserve original attachment if true.
	 * @param bool   $set_as_primary Set duplicated image as product thumbnail.
	 * @param int    $owner_blog_id  Multisite owner blog ID.
	 */
	public function process_background_image_upscale( $attach_id, $product_id = 0, $scale = 2, $texture = '', $safe_mode = true, $set_as_primary = false, $owner_blog_id = 0 ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}

		$attach_id     = (int) $attach_id;
		$product_id    = (int) $product_id;
		$owner_blog_id = (int) $owner_blog_id;
		if ( $attach_id <= 0 ) {
			return;
		}

		if ( $this->is_queue_paused() ) {
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 120,
					'prodaiim_process_background_image_upscale',
					array(
						'attach_id'      => $attach_id,
						'product_id'     => $product_id,
						'scale'          => (int) $scale,
						'texture'        => (string) $texture,
						'safe_mode'      => (bool) $safe_mode,
						'set_as_primary' => (bool) $set_as_primary,
						'owner_blog_id'  => $owner_blog_id,
					),
					'prodaiim-upscale'
				);
			}
			return;
		}

		$img_info = $this->get_attachment_info( $attach_id );
		if ( ! $img_info || empty( $img_info['url'] ) ) {
			return;
		}

		$scale     = in_array( (int) $scale, array( 2, 4, 8 ), true ) ? (int) $scale : 2;
		$image_url = set_url_scheme( $img_info['url'], 'https' );
		if ( 0 !== strpos( $image_url, 'https://' ) ) {
			return;
		}
		$file_path = ! empty( $img_info['file_path'] ) ? $img_info['file_path'] : '';

		$result = $this->api->upscale_image( $image_url, $texture, $scale, $file_path );

		if ( is_wp_error( $result ) && 'no_credits' === $result->get_error_code() ) {
			$this->handle_out_of_credits_pause();
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 120,
					'prodaiim_process_background_image_upscale',
					array(
						'attach_id'      => $attach_id,
						'product_id'     => $product_id,
						'scale'          => $scale,
						'texture'        => (string) $texture,
						'safe_mode'      => (bool) $safe_mode,
						'set_as_primary' => (bool) $set_as_primary,
						'owner_blog_id'  => $owner_blog_id,
					),
					'prodaiim-upscale'
				);
			}
			return;
		}

		if ( ! is_wp_error( $result ) && isset( $result['status'] ) ) {
			if ( 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
				$this->apply_upscaled_result( $attach_id, $result['output'], $product_id, ! $safe_mode, $scale, (bool) $set_as_primary, $owner_blog_id );
			} elseif ( 'processing' === $result['status'] && ! empty( $result['id'] ) && function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 10,
					'prodaiim_poll_processing_job',
					array(
						'image_id'       => (string) $result['id'],
						'attach_id'      => $attach_id,
						'product_id'     => $product_id,
						'scale'          => $scale,
						'replace'        => ! $safe_mode,
						'set_as_primary' => (bool) $set_as_primary,
						'owner_blog_id'  => $owner_blog_id,
						'attempt'        => 1,
					),
					'prodaiim-upscale'
				);
			}
		}

		if ( $product_id > 0 ) {
			update_post_meta( $product_id, '_prodaiim_last_bulk_upscaled', time() );
			delete_post_meta( $product_id, '_prodaiim_autopilot_scheduled' );
		}
	}

	/**
	 * Backwards-compatible Action Scheduler handler for legacy per-product jobs.
	 * Fans out queued images into individual per-image jobs when Action Scheduler is available.
	 */
	public function process_background_product_upscale( $product_id, $scale = 2, $texture = '', $safe_mode = true, $scope = 'all', $set_primary = true, $skip_upscaled = true, $only_low_res = false, $selected_image_ids = array() ) {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product && 'product' !== get_post_type( $product_id ) ) {
			return;
		}

		if ( $this->is_queue_paused() ) {
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 120,
					'prodaiim_process_background_product_upscale',
					array(
						'product_id'         => (int) $product_id,
						'scale'              => (int) $scale,
						'texture'            => (string) $texture,
						'safe_mode'          => (bool) $safe_mode,
						'scope'              => (string) $scope,
						'set_primary'        => (bool) $set_primary,
						'skip_upscaled'      => (bool) $skip_upscaled,
						'only_low_res'       => (bool) $only_low_res,
						'selected_image_ids' => (array) $selected_image_ids,
					),
					'prodaiim-upscale'
				);
			}
			return;
		}

		if ( function_exists( 'as_schedule_single_action' ) ) {
			$this->enqueue_product_image_jobs(
				$product_id,
				array(
					'scale'              => $scale,
					'texture'            => $texture,
					'safe_mode'          => $safe_mode,
					'scope'              => $scope,
					'set_primary'        => $set_primary,
					'skip_upscaled'      => $skip_upscaled,
					'only_low_res'       => $only_low_res,
					'selected_image_ids' => $selected_image_ids,
				)
			);
			return;
		}

		$images = $this->get_product_all_images( $product_id, $scope );
		foreach ( $images as $img ) {
			$attach_id = (int) $img['id'];
			if ( ! empty( $selected_image_ids ) && is_array( $selected_image_ids ) && ! in_array( $attach_id, array_map( 'intval', $selected_image_ids ), true ) ) {
				continue;
			}
			if ( $skip_upscaled && ! empty( $img['is_upscaled'] ) ) {
				continue;
			}
			$this->process_background_image_upscale(
				$attach_id,
				(int) $product_id,
				$scale,
				$texture,
				$safe_mode,
				( 'primary' === $img['role'] && $set_primary ),
				! empty( $img['blog_id'] ) ? (int) $img['blog_id'] : 0
			);
		}
	}

	/**
	 * Display admin notices for bulk upscaling operations.
	 */
	public function display_bulk_admin_notices() {
		// Check for Out-of-Credits or manual paused background queue notice
		if ( $this->is_queue_paused() && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) {
			$pause_info   = get_option( 'prodaiim_queue_paused', array() );
			$is_credit_pause = ( is_array( $pause_info ) && isset( $pause_info['reason'] ) && 'no_credits' === $pause_info['reason'] ) || (bool) get_transient( 'prodaiim_queue_paused_no_credits' );
			if ( $is_credit_pause ) {
				$checkout_pro_url   = $this->build_checkout_action_url( 'pro' );
				$checkout_pack_url  = $this->build_checkout_action_url( 'topup_100' );
				?>
				<div class="notice notice-error is-dismissible piu-admin-notice piu-credit-exhausted-notice">
					<div class="piu-notice-inner">
						<div class="piu-notice-body">
							<p><strong><?php esc_html_e( 'ProductImageUpscale AI — Action Required:', 'product-image-upscale' ); ?></strong></p>
							<p><?php esc_html_e( 'Background image upscaling has been paused because your account has run out of credits. Your queued jobs are safely preserved—add credits or upgrade, then click Resume Queue.', 'product-image-upscale' ); ?></p>
							<p style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-top:6px;">
								<a href="<?php echo esc_url( $checkout_pack_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Buy 100 Credits ($15)', 'product-image-upscale' ); ?></a>
								<a href="<?php echo esc_url( $checkout_pro_url ); ?>" class="button button-primary"><?php esc_html_e( 'Upgrade to Pro ($19/mo)', 'product-image-upscale' ); ?></a>
								<button type="button" class="button piu-toggle-queue-pause-btn" data-action="resume"><?php esc_html_e( 'Resume Queue', 'product-image-upscale' ); ?></button>
							</p>
						</div>
					</div>
				</div>
				<?php
			}
		}

		// Check for single product Auto-Pilot notice
		global $post;
		$current_pid = $post ? (int) $post->ID : ( isset( $_GET['post'] ) ? intval( $_GET['post'] ) : 0 );
		$notify_pref = get_option( 'prodaiim_autopilot_notices', 'queued_only' );

		if ( 'silent' === $notify_pref ) {
			if ( $current_pid > 0 ) {
				delete_transient( 'prodaiim_autopilot_notice_' . get_current_user_id() . '_' . $current_pid );
				delete_transient( 'prodaiim_autopilot_notice_' . $current_pid );
			}
		} elseif ( $current_pid > 0 ) {
			$transient_key = 'prodaiim_autopilot_notice_' . get_current_user_id() . '_' . $current_pid;
			$notice_status = get_transient( $transient_key );
			if ( false === $notice_status ) {
				$transient_key = 'prodaiim_autopilot_notice_' . $current_pid;
				$notice_status = get_transient( $transient_key );
			}

			if ( $notice_status ) {
				delete_transient( $transient_key );
				delete_transient( 'prodaiim_autopilot_notice_' . get_current_user_id() . '_' . $current_pid );
				delete_transient( 'prodaiim_autopilot_notice_' . $current_pid );

				if ( 'already_optimized' === $notice_status ) {
					?>
					<div class="notice notice-info is-dismissible piu-admin-notice">
						<div class="piu-notice-inner">
							<div class="piu-notice-icon piu-icon-success">
								<svg class="piu-icon-md" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
									<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
								</svg>
							</div>
							<div class="piu-notice-body">
								<p><strong><?php esc_html_e( 'Product Image Upscale: Auto-Pilot', 'product-image-upscale' ); ?></strong></p>
								<p><?php esc_html_e( 'All product images are already high-resolution or upscaled. No background processing required.', 'product-image-upscale' ); ?></p>
							</div>
						</div>
					</div>
					<?php
				} else {
					$notice_count = intval( $notice_status );
					?>
					<div class="notice notice-info is-dismissible piu-admin-notice">
						<div class="piu-notice-inner">
							<div class="piu-notice-icon">
								<svg class="piu-icon-md" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
									<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
								</svg>
							</div>
							<div class="piu-notice-body">
								<p><strong><?php esc_html_e( 'Product Image Upscale: Auto-Pilot Active', 'product-image-upscale' ); ?></strong></p>
								<p>
									<?php
									printf(
										/* translators: %d: image count */
										esc_html( _n( 'Auto-Pilot detected %d low-resolution image and scheduled AI upscaling in the background. It will be updated automatically via WooCommerce Action Scheduler.', 'Auto-Pilot detected %d low-resolution images and scheduled AI upscaling in the background. They will be updated automatically via WooCommerce Action Scheduler.', $notice_count, 'product-image-upscale' ) ),
										$notice_count
									);
									?>
								</p>
							</div>
						</div>
					</div>
					<?php
				}
			} elseif ( (int) get_post_meta( $current_pid, '_prodaiim_autopilot_scheduled', true ) && ( time() - (int) get_post_meta( $current_pid, '_prodaiim_autopilot_scheduled', true ) ) < 120 ) {
				?>
				<div class="notice notice-info is-dismissible piu-admin-notice">
					<div class="piu-notice-inner">
						<div class="piu-notice-icon">
							<svg class="piu-icon-md" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
							</svg>
						</div>
						<div class="piu-notice-body">
							<p><strong><?php esc_html_e( 'Product Image Upscale: AI Upscaling in Progress', 'product-image-upscale' ); ?></strong></p>
							<p><?php esc_html_e( 'Auto-Pilot is currently upscaling product images in the background via Action Scheduler. This page will display updated images once complete.', 'product-image-upscale' ); ?></p>
						</div>
					</div>
				</div>
				<?php
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['prodaiim_bulk_queued'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$queued_count = intval( $_GET['prodaiim_bulk_queued'] );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$image_count  = isset( $_GET['prodaiim_queued_images'] ) ? intval( $_GET['prodaiim_queued_images'] ) : 0;
			?>
			<div class="notice notice-info is-dismissible piu-admin-notice">
				<div class="piu-notice-inner">
					<div class="piu-notice-icon">
						<svg class="piu-icon-md" fill="none" stroke="currentColor" viewBox="0 0 24 24">
							<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
						</svg>
					</div>
					<div class="piu-notice-body">
						<p><strong><?php esc_html_e( 'Product Image Upscale: Background Job Started', 'product-image-upscale' ); ?></strong></p>
						<p>
							<?php
							$action_scheduler_url = admin_url( 'admin.php?page=wc-status&tab=action-scheduler&status=in-progress' );
							$scheduler_link       = '<a href="' . esc_url( $action_scheduler_url ) . '" target="_blank" rel="noopener noreferrer" style="font-weight: 600; text-decoration: underline;">' . esc_html__( 'WooCommerce Action Scheduler', 'product-image-upscale' ) . ' &rarr;</a>';
							printf(
								/* translators: 1: product count, 2: image count, 3: action scheduler link */
								esc_html__( 'AI upscaling has been scheduled in the background for %1$d products (%2$d images). You can monitor live progress in %3$s.', 'product-image-upscale' ),
								$queued_count,
								$image_count,
								$scheduler_link
							);
							?>
						</p>
					</div>
				</div>
			</div>
			<?php
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['prodaiim_media_queued'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$media_queued_count = intval( $_GET['prodaiim_media_queued'] );
			?>
			<div class="notice notice-info is-dismissible piu-admin-notice">
				<div class="piu-notice-inner">
					<div class="piu-notice-icon">
						<svg class="piu-icon-md" fill="none" stroke="currentColor" viewBox="0 0 24 24">
							<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
						</svg>
					</div>
					<div class="piu-notice-body">
						<p><strong><?php esc_html_e( 'Media Library: AI Upscaling Queued', 'product-image-upscale' ); ?></strong></p>
						<p>
							<?php
							printf(
								/* translators: %d: image count */
								esc_html( _n( '%d media attachment has been scheduled for background AI upscaling via Action Scheduler.', '%d media attachments have been scheduled for background AI upscaling via Action Scheduler.', $media_queued_count, 'product-image-upscale' ) ),
								$media_queued_count
							);
							?>
						</p>
					</div>
				</div>
			</div>
			<?php
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['bulk_upscaled'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$upscaled_count = intval( $_GET['bulk_upscaled'] );
			?>
			<div class="notice notice-success is-dismissible piu-admin-notice">
				<div class="piu-notice-inner">
					<div class="piu-notice-icon piu-icon-success">
						<svg class="piu-icon-md" fill="none" stroke="currentColor" viewBox="0 0 24 24">
							<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
						</svg>
					</div>
					<div class="piu-notice-body">
						<p>
							<?php
							printf(
								/* translators: %d: count */
								esc_html( _n( '%d image successfully upscaled.', '%d images successfully upscaled.', $upscaled_count, 'product-image-upscale' ) ),
								$upscaled_count
							);
							?>
						</p>
					</div>
				</div>
			</div>
			<?php
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['prodaiim_no_scheduler'] ) ) {
			?>
			<div class="notice notice-warning is-dismissible piu-admin-notice">
				<div class="piu-notice-inner">
					<div class="piu-notice-body">
						<p><strong><?php esc_html_e( 'Action Scheduler Not Found', 'product-image-upscale' ); ?></strong></p>
						<p><?php esc_html_e( 'WooCommerce Action Scheduler is not active on this site. Please use the Live Bulk Upscale modal from the Products list.', 'product-image-upscale' ); ?></p>
					</div>
				</div>
			</div>
			<?php
		}
	}


	/**
	 * Sanitize checkbox inputs (1 or 0).
	 *
	 * @param mixed $value Input value.
	 * @return int
	 */
	public function sanitize_checkbox( $value ) {
		return ! empty( $value ) ? 1 : 0;
	}

	/**
	 * Sanitize Auto-Pilot scope option.
	 *
	 * @param string $value Input value.
	 * @return string
	 */
	public function sanitize_autopilot_scope( $value ) {
		return in_array( $value, array( 'all', 'primary' ), true ) ? $value : 'all';
	}

	/**
	 * Sanitize Auto-Pilot notifications option.
	 *
	 * @param string $value Input value.
	 * @return string
	 */
	public function sanitize_autopilot_notices( $value ) {
		return in_array( $value, array( 'queued_only', 'silent', 'all' ), true ) ? $value : 'queued_only';
	}

	/**
	 * Auto-Pilot: Automatically schedule background upscale when a WooCommerce product is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an existing post being updated.
	 */
	public function maybe_autopilot_product_upscale( $post_id, $post, $update ) {
		// 1. Guard against autosave, revisions, and non-product types.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post || 'product' !== $post->post_type ) {
			return;
		}
		if ( in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) {
			return;
		}

		// 2. User permissions check.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// 3. Check if Auto-Pilot is enabled in settings.
		if ( ! (bool) get_option( 'prodaiim_autopilot_enabled', 0 ) ) {
			return;
		}

		// 4. Check if API Key is configured (including Multisite fallback).
		$api_key = self::get_api_key();
		if ( empty( $api_key ) ) {
			return;
		}

		// 5. Check if Action Scheduler is available.
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		// 6. Anti-flood / Deduplication lock:
		// Prevent multiple schedules within 30 seconds for the same product.
		$last_scheduled = (int) get_post_meta( $post_id, '_prodaiim_autopilot_scheduled', true );
		if ( $last_scheduled && ( time() - $last_scheduled ) < 30 ) {
			return;
		}

		// Read Auto-Pilot options
		$scale         = (int) get_option( 'prodaiim_autopilot_scale', 2 );
		$scale         = in_array( $scale, array( 2, 4, 8 ), true ) ? $scale : 2;
		$safe_mode     = (bool) get_option( 'prodaiim_autopilot_safe_mode', 1 );
		$only_low_res  = (bool) get_option( 'prodaiim_autopilot_only_low_res', 1 );
		$scope         = get_option( 'prodaiim_autopilot_scope', 'all' );
		$scope         = in_array( $scope, array( 'all', 'primary' ), true ) ? $scope : 'all';
		$notify_pref   = get_option( 'prodaiim_autopilot_notices', 'queued_only' );
		$notify_pref   = in_array( $notify_pref, array( 'queued_only', 'silent', 'all' ), true ) ? $notify_pref : 'queued_only';
		$set_primary   = true;
		$skip_upscaled = true;

		// 7. Check if product actually has eligible images
		$images = $this->get_product_all_images( $post_id, $scope );

		if ( empty( $images ) ) {
			return;
		}

		// Verify eligibility: find at least one image that needs upscaling
		$eligible_count = 0;
		foreach ( $images as $img ) {
			// Skip if already upscaled
			if ( ! empty( $img['is_upscaled'] ) ) {
				continue;
			}

			// If only_low_res, verify dimensions
			if ( $only_low_res ) {
				$w         = isset( $img['width'] ) ? (int) $img['width'] : 0;
				$h         = isset( $img['height'] ) ? (int) $img['height'] : 0;
				$threshold = get_option( 'prodaiim_low_res_threshold', 1000 );
				if ( ! self::is_low_res( $w, $h, $threshold, $img['id'] ) ) {
					continue;
				}
			}

			$eligible_count++;
		}

		if ( $eligible_count === 0 ) {
			// Only show notification if user explicitly chose verbose 'all' notifications
			if ( 'all' === $notify_pref ) {
				set_transient( 'prodaiim_autopilot_notice_' . get_current_user_id() . '_' . $post_id, 'already_optimized', 60 );
				set_transient( 'prodaiim_autopilot_notice_' . $post_id, 'already_optimized', 60 );
			}
			return;
		}

		// Set scheduled lock timestamp
		update_post_meta( $post_id, '_prodaiim_autopilot_scheduled', time() );

		// Set transient notice for top of edit product page (if not in silent mode)
		if ( 'silent' !== $notify_pref ) {
			set_transient( 'prodaiim_autopilot_notice_' . get_current_user_id() . '_' . $post_id, $eligible_count, 60 );
			set_transient( 'prodaiim_autopilot_notice_' . $post_id, $eligible_count, 60 );
		}

		// Schedule individual per-image jobs via Action Scheduler with a 5 second initial buffer
		$queued_jobs = $this->enqueue_product_image_jobs(
			(int) $post_id,
			array(
				'scale'         => $scale,
				'texture'       => '',
				'safe_mode'     => $safe_mode,
				'scope'         => $scope,
				'set_primary'   => $set_primary,
				'skip_upscaled' => $skip_upscaled,
				'only_low_res'  => $only_low_res,
				'initial_delay' => 5,
			)
		);
		if ( $queued_jobs <= 0 ) {
			delete_post_meta( $post_id, '_prodaiim_autopilot_scheduled' );
		}
	}

	/**
	 * Register WP REST API Route for Catalog Audit.
	 */
	public function register_rest_routes() {
		register_rest_route( 'prodaiim/v1', '/audit', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'rest_catalog_audit' ),
			'permission_callback' => function() {
				return current_user_can( 'edit_products' ) || current_user_can( 'manage_options' );
			},
		) );
	}

	/**
	 * REST API callback for Catalog Audit.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response
	 */
	public function rest_catalog_audit( $request ) {
		return rest_ensure_response( $this->perform_catalog_audit() );
	}

	/**
	 * Get count of pending or running background tasks in Action Scheduler.
	 *
	 * @return int
	 */
	public function get_pending_background_tasks_count() {
		if ( ! class_exists( 'ActionScheduler' ) || ! interface_exists( 'ActionScheduler_Store' ) ) {
			return 0;
		}

		try {
			$store = ActionScheduler::store();
			$count = 0;

			$hooks = array(
				'prodaiim_process_background_image_upscale',
				'prodaiim_process_background_product_upscale',
				'prodaiim_process_background_attachment_upscale',
			);

			foreach ( $hooks as $hook ) {
				$pending = $store->query_actions( array(
					'hook'     => $hook,
					'status'   => ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 500,
				) );
				$running = $store->query_actions( array(
					'hook'     => $hook,
					'status'   => ActionScheduler_Store::STATUS_RUNNING,
					'per_page' => 500,
				) );
				$count += count( $pending ) + count( $running );
			}

			return $count;
		} catch ( Exception $e ) {
			return 0;
		}
	}

	/**
	 * AJAX endpoint for Catalog Audit.
	 */
	public function ajax_catalog_audit() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_products' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$limit = 150;
		if ( isset( $_POST['audit_limit'] ) ) {
			$req_limit = intval( $_POST['audit_limit'] );
			if ( in_array( $req_limit, array( 100, 150, 300, 500, -1 ), true ) ) {
				$limit = $req_limit;
			}
		}

		$data = $this->perform_catalog_audit( $limit );
		wp_send_json_success( $data );
	}

	/**
	 * Perform Catalog Image Audit: Scan products and inspect image dimensions.
	 *
	 * @param int $limit Number of products to scan (-1 for all).
	 * @return array
	 */
	public function perform_catalog_audit( $limit = 150 ) {
		$product_counts       = wp_count_posts( 'product' );
		$total_store_products = isset( $product_counts->publish ) ? (int) $product_counts->publish : 0;
		if ( isset( $product_counts->draft ) ) {
			$total_store_products += (int) $product_counts->draft;
		}

		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => $limit,
			'fields'         => 'ids',
		);

		/**
		 * Filter catalog audit query arguments.
		 *
		 * @param array $args Query arguments passed to get_posts().
		 */
		$args = apply_filters( 'prodaiim_catalog_audit_query_args', $args );

		$product_ids = get_posts( $args );

		$total_products       = count( $product_ids );
		$total_images_scanned = 0;
		$low_res_images_count = 0;
		$already_upscaled     = 0;
		$high_res_count       = 0;
		$products_needing_fix = array();

		foreach ( $product_ids as $pid ) {
			$p_images = $this->get_product_all_images( $pid );

			$product_has_low_res = false;
			$low_res_for_product = array();

			foreach ( $p_images as $img_info ) {
				$aid = $img_info['id'];
				$total_images_scanned++;

				$is_upscaled = ! empty( $img_info['is_upscaled'] );
				if ( $is_upscaled ) {
					$already_upscaled++;
					continue;
				}

				$w   = isset( $img_info['width'] ) ? (int) $img_info['width'] : 0;
				$h   = isset( $img_info['height'] ) ? (int) $img_info['height'] : 0;
				$url = ! empty( $img_info['thumb_url'] ) ? $img_info['thumb_url'] : $img_info['url'];

				$threshold = get_option( 'prodaiim_low_res_threshold', 1000 );
				if ( self::is_low_res( $w, $h, $threshold, $aid ) ) {
					$low_res_images_count++;
					$product_has_low_res = true;
					$attached_file = get_attached_file( $aid );
					$filename      = $attached_file ? wp_basename( $attached_file ) : wp_basename( $img_info['url'] );
					$low_res_for_product[] = array(
						'id'             => $aid,
						'filename'       => $filename,
						'type'           => $img_info['role'],
						'variation_name' => ! empty( $img_info['variation_name'] ) ? $img_info['variation_name'] : '',
						'width'          => $w,
						'height'         => $h,
						'url'            => $url,
						'full_url'       => $img_info['url'],
					);
				} else {
					$high_res_count++;
				}
			}

			if ( $product_has_low_res ) {
				$products_needing_fix[] = array(
					'id'             => $pid,
					'title'          => html_entity_decode( wp_strip_all_tags( get_the_title( $pid ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'edit_url'       => get_edit_post_link( $pid, 'raw' ),
					'view_url'       => get_permalink( $pid ),
					'low_res_images' => $low_res_for_product,
				);
			}
		}

		return array(
			'total_products'       => $total_products,
			'total_store_products' => $total_store_products,
			'total_images_scanned' => $total_images_scanned,
			'low_res_count'        => $low_res_images_count,
			'already_upscaled'     => $already_upscaled,
			'high_res_count'       => $high_res_count,
			'products'             => $products_needing_fix,
		);
	}

	/**
	 * Display Catalog Image Audit Page.
	 */
	public function display_catalog_audit_page() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_products' ) ) {
			return;
		}

		$site_url = 'https://' . PRODAIIM_DOMAIN;
		?>
		<div id="piu-wrap" style="max-width: 960px;">

			<?php if ( isset( $_GET['checkout_error'] ) ) : ?>
				<div class="notice notice-error is-dismissible" style="padding: 12px 16px; margin: 16px 0; border-radius: 8px;">
					<p style="margin: 0; font-size: 13px;">
						<strong><?php esc_html_e( 'Checkout could not be started.', 'product-image-upscale' ); ?></strong>
						<?php esc_html_e( 'Please verify your API key and account status, then try again.', 'product-image-upscale' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<!-- Brand Header -->
			<div id="piu-header">
				<div id="piu-header-inner">
					<div id="piu-header-left">
						<div id="piu-logo">
							<svg width="36" height="36" viewBox="0 0 350 350" fill="none" xmlns="http://www.w3.org/2000/svg">
								<defs><clipPath id="piu-audit-icon-clip"><rect width="350" height="350" rx="60"/></clipPath></defs>
								<g clip-path="url(#piu-audit-icon-clip)">
									<rect width="350" height="350" rx="60" fill="#ffffff"/>
									<path fill-rule="evenodd" clip-rule="evenodd" d="M349.5 349.5H0V0H349.5V349.5ZM60 260V290H90V260H60ZM120 260V290H150V260H120ZM180 260V290H210V260H180ZM90 230V260H120V230H90ZM150 230V260H180V230H150ZM229 180V240H289V180H229ZM60 200V230H90V200H60ZM120 200V230H150V200H120ZM90 170V200H120V170H90ZM109 65V125H169V180H229V120H169V65H109ZM60 140V170H90V140H60ZM229 60V120H289V60H229Z" fill="#2563EB"/>
								</g>
							</svg>
						</div>
						<div>
							<h1><?php esc_html_e( 'WooCommerce Catalog Image Audit', 'product-image-upscale' ); ?></h1>
							<div class="piu-sub" style="font-variant-numeric: tabular-nums;"><?php printf( esc_html__( 'Audit your store images and detect low-resolution assets (< %dpx)', 'product-image-upscale' ), get_option( 'prodaiim_low_res_threshold', 1000 ) ); ?></div>
						</div>
					</div>
					<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
						<select id="piu-audit-limit-select" style="font-size: 13px; font-weight: 600; padding: 7px 12px; border-radius: 8px; border: 1px solid #d6d3cd; background: #f7f6f3; color: #0f0f10; cursor: pointer; font-variant-numeric: tabular-nums;">
							<option value="150" selected style="color: #0f0f10; background: #ffffff;"><?php esc_html_e( 'Scan: 150 Products', 'product-image-upscale' ); ?></option>
							<option value="300" style="color: #0f0f10; background: #ffffff;"><?php esc_html_e( 'Scan: 300 Products', 'product-image-upscale' ); ?></option>
							<option value="500" style="color: #0f0f10; background: #ffffff;"><?php esc_html_e( 'Scan: 500 Products', 'product-image-upscale' ); ?></option>
							<option value="-1" style="color: #0f0f10; background: #ffffff;"><?php esc_html_e( 'Scan: All Products', 'product-image-upscale' ); ?></option>
						</select>
						<button type="button" id="piu-run-audit-btn" class="piu-btn-primary" style="padding: 9px 18px !important; border-radius: 8px !important; font-size: 13px !important;">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg>
							<span><?php esc_html_e( 'Scan Catalog Now', 'product-image-upscale' ); ?></span>
						</button>
					</div>
				</div>
			</div>

			<?php
			$pending_tasks = $this->get_pending_background_tasks_count();
			$is_paused     = $this->is_queue_paused();
			if ( $pending_tasks > 0 || $is_paused ) :
			?>
				<div class="piu-card" id="piu-queue-status-card" style="padding: 14px 18px; margin-bottom: 16px; background: <?php echo $is_paused ? '#fffbeb' : '#f7f6f3'; ?>; border: 1px solid <?php echo $is_paused ? '#fde68a' : '#e6e4df'; ?>; border-radius: 10px; display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
					<div style="display: flex; align-items: center; gap: 10px;">
						<?php if ( $is_paused ) : ?>
							<span class="piu-badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; font-size: 11px; padding: 2px 8px; border-radius: 999px; font-weight: 700; text-transform: uppercase;">
								<?php esc_html_e( 'Paused', 'product-image-upscale' ); ?>
							</span>
						<?php else : ?>
							<div class="piu-spinner" style="width: 16px; height: 16px; border: 2px solid #e6e4df; border-top-color: #2563eb; border-radius: 50%; animation: piu-spin 0.8s linear infinite; flex-shrink: 0;"></div>
						<?php endif; ?>
						<div>
							<strong style="color: #0f0f10; font-size: 14px;">
								<?php echo $is_paused ? esc_html__( 'Background AI Upscaling Paused', 'product-image-upscale' ) : esc_html__( 'Background AI Upscaling in Progress', 'product-image-upscale' ); ?>
							</strong>
							<p style="margin: 2px 0 0; color: #5c5b57; font-size: 13px; font-variant-numeric: tabular-nums;">
								<?php
								printf(
									/* translators: %d: number of tasks */
									esc_html__( '%d image job(s) safely preserved in WooCommerce Action Scheduler.', 'product-image-upscale' ),
									$pending_tasks
								);
								?>
							</p>
						</div>
					</div>
					<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
						<button type="button" id="piu-toggle-queue-pause-btn" class="button piu-toggle-queue-pause-btn" data-action="<?php echo $is_paused ? 'resume' : 'pause'; ?>" style="font-weight: 600;">
							<?php echo $is_paused ? esc_html__( 'Resume Queue', 'product-image-upscale' ) : esc_html__( 'Pause Queue', 'product-image-upscale' ); ?>
						</button>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status&tab=action-scheduler&status=in-progress' ) ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary" style="background: #111112; border-color: #111112; color: #ffffff; font-weight: 600; white-space: nowrap;">
							<?php esc_html_e( 'View Queue in Action Scheduler', 'product-image-upscale' ); ?> &rarr;
						</a>
					</div>
				</div>
			<?php endif; ?>

			<!-- Audit Summary Stats Grid -->
			<div id="piu-audit-stats" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 16px;">
				<div class="piu-card" style="padding: 18px 20px; text-align: center;">
					<div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: #5c5b57; letter-spacing: 0.05em;"><?php esc_html_e( 'Products Scanned', 'product-image-upscale' ); ?></div>
					<div id="piu-stat-products" style="font-size: 28px; font-weight: 800; color: #0f0f10; margin-top: 4px; font-variant-numeric: tabular-nums;">-</div>
				</div>
				<div class="piu-card" style="padding: 18px 20px; text-align: center;">
					<div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: #b45309; letter-spacing: 0.05em; font-variant-numeric: tabular-nums;"><?php printf( esc_html__( 'Low-Res (< %dpx)', 'product-image-upscale' ), get_option( 'prodaiim_low_res_threshold', 1000 ) ); ?></div>
					<div id="piu-stat-lowres" style="font-size: 28px; font-weight: 800; color: #b45309; margin-top: 4px; font-variant-numeric: tabular-nums;">-</div>
				</div>
				<div class="piu-card" style="padding: 18px 20px; text-align: center;">
					<div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: #047857; letter-spacing: 0.05em;"><?php esc_html_e( 'High-Res Ready', 'product-image-upscale' ); ?></div>
					<div id="piu-stat-highres" style="font-size: 28px; font-weight: 800; color: #059669; margin-top: 4px; font-variant-numeric: tabular-nums;">-</div>
				</div>
				<div class="piu-card" style="padding: 18px 20px; text-align: center;">
					<div style="font-size: 11px; text-transform: uppercase; font-weight: 700; color: #5c5b57; letter-spacing: 0.05em;"><?php esc_html_e( 'AI Upscaled', 'product-image-upscale' ); ?></div>
					<div id="piu-stat-upscaled" style="font-size: 28px; font-weight: 800; color: #2563eb; margin-top: 4px; font-variant-numeric: tabular-nums;">-</div>
				</div>
			</div>

			<!-- Audit Results Container -->
			<div class="piu-card" id="piu-audit-results-card">
				<div class="piu-card-hd" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
					<div style="display: flex; align-items: center; gap: 8px;">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
						<span class="piu-card-hd-title" style="font-weight: 700; font-size: 15px; color: #0f0f10;"><?php esc_html_e( 'Products Requiring Attention', 'product-image-upscale' ); ?></span>
					</div>
					<div style="display: flex; align-items: center; gap: 12px;">
						<span id="piu-audit-counter" style="font-size: 12px; color: #5c5b57; font-weight: 600; font-variant-numeric: tabular-nums;"></span>
						<button type="button" id="piu-audit-upscale-selected-btn" class="piu-btn-primary piu-hidden" style="display: none !important;" disabled="disabled">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
							<span id="piu-audit-upscale-btn-text"><?php esc_html_e( 'Batch Queue', 'product-image-upscale' ); ?></span>
						</button>
					</div>
				</div>

				<div id="piu-audit-body" style="padding: 24px;">
					<div id="piu-audit-placeholder" style="text-align: center; padding: 40px 20px;">
						<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#787671" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="margin: 0 auto 16px;"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
						<h3 style="font-size: 16px; font-weight: 700; color: #0f0f10; margin: 0 0 8px;"><?php esc_html_e( 'Scan your catalog to find low-resolution product images', 'product-image-upscale' ); ?></h3>
						<p style="color: #5c5b57; font-size: 13px; max-width: 480px; margin: 0 auto 20px;">
							<?php printf( esc_html__( 'Click the button below to analyze your store catalog. The tool will check all featured and gallery images and list any under %dpx.', 'product-image-upscale' ), get_option( 'prodaiim_low_res_threshold', 1000 ) ); ?>
						</p>
						<button type="button" class="piu-btn-primary piu-scan-trigger-btn" style="padding: 10px 20px !important; border-radius: 8px !important;">
							<?php esc_html_e( 'Start Catalog Scan', 'product-image-upscale' ); ?>
						</button>
					</div>

					<div id="piu-audit-loading" style="display: none; text-align: center; padding: 40px 20px;">
						<div class="piu-spinner" style="width: 32px; height: 32px; border: 3px solid #e6e4df; border-top-color: #2563eb; border-radius: 50%; animation: piu-spin 0.8s linear infinite; margin: 0 auto 16px;"></div>
						<p style="font-weight: 600; color: #0f0f10; margin-bottom: 4px;"><?php esc_html_e( 'Scanning WooCommerce catalog attachments...', 'product-image-upscale' ); ?></p>
						<span style="font-size: 12px; color: #5c5b57;"><?php esc_html_e( 'Inspecting image dimensions and upscale history', 'product-image-upscale' ); ?></span>
					</div>

					<div id="piu-audit-table-wrapper" style="display: none; overflow-x: auto;">
						<table class="piu-audit-table" style="width: 100%; border-collapse: collapse;">
							<thead>
								<tr style="border-bottom: 2px solid #e6e4df; text-align: left; font-size: 12px; text-transform: uppercase; color: #5c5b57;">
									<th style="padding: 12px 10px; width: 36px; text-align: center;">
										<input type="checkbox" id="piu-audit-select-all" checked style="margin: 0; cursor: pointer;" title="<?php esc_attr_e( 'Select / Deselect All', 'product-image-upscale' ); ?>" />
									</th>
									<th style="padding: 12px 10px;"><?php esc_html_e( 'Asset', 'product-image-upscale' ); ?></th>
									<th style="padding: 12px 10px;"><?php esc_html_e( 'File Details', 'product-image-upscale' ); ?></th>
									<th style="padding: 12px 10px;"><?php esc_html_e( 'Resolution Delta', 'product-image-upscale' ); ?></th>
									<th style="padding: 12px 10px; text-align: right;"><?php esc_html_e( 'Actions', 'product-image-upscale' ); ?></th>
								</tr>
							</thead>
							<tbody id="piu-audit-table-body">
							</tbody>
						</table>
					</div>

					<div id="piu-audit-all-good" style="display: none; text-align: center; padding: 40px 20px;">
						<div style="width: 52px; height: 52px; background: #ecfdf5; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; color: #059669;">
							<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
						</div>
						<h3 style="font-size: 16px; font-weight: 700; color: #065f46; margin: 0 0 6px;"><?php esc_html_e( 'All Catalog Images Are High Resolution!', 'product-image-upscale' ); ?></h3>
						<p style="color: #047857; font-size: 13px; max-width: 440px; margin: 0 auto;">
							<?php printf( esc_html__( 'Great job! Every product in your store meets or exceeds the %dpx resolution standard, or has already been AI upscaled.', 'product-image-upscale' ), get_option( 'prodaiim_low_res_threshold', 1000 ) ); ?>
						</p>
					</div>
				</div>
			</div>

		</div>
		<?php
	}

	/**
	 * AJAX endpoint: Request Beta Credit Increase.
	 */
	public function ajax_request_credits() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$feedback     = isset( $_POST['feedback'] ) ? sanitize_textarea_field( wp_unslash( $_POST['feedback'] ) ) : '';
		$volume       = isset( $_POST['image_volume'] ) ? sanitize_text_field( wp_unslash( $_POST['image_volume'] ) ) : '';
		$product_type = isset( $_POST['product_types'] ) ? sanitize_text_field( wp_unslash( $_POST['product_types'] ) ) : '';
		$email        = isset( $_POST['contact_email'] ) ? sanitize_email( wp_unslash( $_POST['contact_email'] ) ) : get_option( 'admin_email' );

		if ( empty( $feedback ) ) {
			wp_send_json_error( array( 'message' => __( 'Please share a brief note about your store or image needs.', 'product-image-upscale' ) ) );
			return;
		}

		// Store request record locally
		$requests = get_option( 'prodaiim_credit_requests', array() );
		if ( ! is_array( $requests ) ) {
			$requests = array();
		}
		$requests[] = array(
			'time'         => time(),
			'email'        => $email,
			'volume'       => $volume,
			'product_type' => $product_type,
			'feedback'     => $feedback,
			'site_url'     => home_url(),
		);
		if ( count( $requests ) > 20 ) {
			$requests = array_slice( $requests, -20 );
		}
		update_option( 'prodaiim_credit_requests', $requests, false );

		// Forward to SaaS API endpoint (respect custom allowlisted API endpoint if configured)
		$api_key  = self::get_api_key();
		$base_url = self::get_saas_base_url();
		$saas_url = $base_url . '/api/v1/feedback';

		if ( self::is_allowed_saas_url( $saas_url ) ) {
			$response = wp_safe_remote_post( $saas_url, array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'x-api-key'    => $api_key,
				),
				'body'    => wp_json_encode( array(
					'type'        => 'credit_increase_request',
					'siteUrl'     => home_url(),
					'email'       => $email,
					'volume'      => $volume,
					'productType' => $product_type,
					'feedback'    => $feedback,
				) ),
				'timeout' => 15,
			) );

			if ( is_wp_error( $response ) ) {
				error_log( 'ProductImageUpscale credit request remote error: ' . $response->get_error_message() );
			}
		}


		wp_send_json_success( array(
			'message' => __( 'Thank you! Your credit increase request has been submitted. We will review your account shortly.', 'product-image-upscale' ),
		) );
	}

	/**
	 * Check whether background queue processing is persistently paused.
	 *
	 * @return bool
	 */
	public function is_queue_paused() {
		$paused = get_option( 'prodaiim_queue_paused', false );
		if ( ! empty( $paused ) ) {
			return true;
		}
		return (bool) get_transient( 'prodaiim_queue_paused_no_credits' );
	}

	/**
	 * Set persistent non-destructive pause state without deleting queued jobs.
	 *
	 * @param string $reason Pause reason ('manual' or 'no_credits').
	 */
	public function pause_queue( $reason = 'manual' ) {
		$reason = in_array( $reason, array( 'manual', 'no_credits' ), true ) ? $reason : 'manual';
		update_option(
			'prodaiim_queue_paused',
			array(
				'reason'    => $reason,
				'paused_at' => time(),
			),
			false
		);
		if ( 'no_credits' === $reason ) {
			set_transient( 'prodaiim_queue_paused_no_credits', time(), DAY_IN_SECONDS );
		}
	}

	/**
	 * Clear persistent pause flags so queued jobs resume automatically.
	 */
	public function resume_queue() {
		delete_option( 'prodaiim_queue_paused' );
		delete_transient( 'prodaiim_queue_paused_no_credits' );
	}

	/**
	 * AJAX handler: Non-destructively pause or resume background queue jobs.
	 */
	public function ajax_toggle_queue_pause() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) && ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		if ( 'pause' === $mode ) {
			$this->pause_queue( 'manual' );
			wp_send_json_success( array(
				'paused'  => true,
				'message' => __( 'Background queue paused. Pending jobs are preserved.', 'product-image-upscale' ),
			) );
			return;
		}

		$this->resume_queue();
		wp_send_json_success( array(
			'paused'  => false,
			'message' => __( 'Background queue resumed.', 'product-image-upscale' ),
		) );
	}

	/**
	 * Handle pausing background jobs when account runs out of credits (non-destructive).
	 */
	public function handle_out_of_credits_pause() {
		$this->pause_queue( 'no_credits' );

		/**
		 * Action fired when the background queue is paused due to exhausted credits.
		 */
		do_action( 'prodaiim_queue_paused_no_credits' );
	}

	/**
	 * Poll async prediction status from Action Scheduler.
	 *
	 * @param string $image_id       API prediction ID.
	 * @param int    $attach_id      Target attachment post ID.
	 * @param int    $product_id     Associated WooCommerce product ID.
	 * @param int    $scale          Upscale scale factor.
	 * @param bool   $replace        Whether to overwrite file in place.
	 * @param bool   $set_as_primary Whether to set duplicated attachment as primary thumbnail.
	 * @param int    $owner_blog_id  Multisite blog ID.
	 * @param int    $attempt        Current retry attempt (up to 10).
	 */
	public function process_poll_processing_job( $image_id, $attach_id, $product_id = 0, $scale = 2, $replace = true, $set_as_primary = false, $owner_blog_id = 0, $attempt = 1 ) {
		if ( empty( $image_id ) || empty( $attach_id ) ) {
			return;
		}

		if ( $this->is_queue_paused() ) {
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 120,
					'prodaiim_poll_processing_job',
					array(
						'image_id'       => (string) $image_id,
						'attach_id'      => (int) $attach_id,
						'product_id'     => (int) $product_id,
						'scale'          => (int) $scale,
						'replace'        => (bool) $replace,
						'set_as_primary' => (bool) $set_as_primary,
						'owner_blog_id'  => (int) $owner_blog_id,
						'attempt'        => (int) $attempt,
					),
					'prodaiim-upscale'
				);
			}
			return;
		}

		$result = $this->api->get_status( $image_id );

		if ( is_wp_error( $result ) && 'no_credits' === $result->get_error_code() ) {
			$this->handle_out_of_credits_pause();
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action(
					time() + 120,
					'prodaiim_poll_processing_job',
					array(
						'image_id'       => (string) $image_id,
						'attach_id'      => (int) $attach_id,
						'product_id'     => (int) $product_id,
						'scale'          => (int) $scale,
						'replace'        => (bool) $replace,
						'set_as_primary' => (bool) $set_as_primary,
						'owner_blog_id'  => (int) $owner_blog_id,
						'attempt'        => (int) $attempt,
					),
					'prodaiim-upscale'
				);
			}
			return;
		}

		if ( ! is_wp_error( $result ) && ! empty( $result['success'] ) ) {
			if ( 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
				$this->apply_upscaled_result( $attach_id, $result['output'], $product_id, $replace, $scale, $set_as_primary, $owner_blog_id );
				return;
			}

			if ( 'processing' === $result['status'] && $attempt < 10 && function_exists( 'as_schedule_single_action' ) ) {
				$next_attempt = (int) $attempt + 1;
				$delay        = 10 * (int) $attempt;
				as_schedule_single_action(
					time() + $delay,
					'prodaiim_poll_processing_job',
					array(
						'image_id'       => (string) $image_id,
						'attach_id'      => (int) $attach_id,
						'product_id'     => (int) $product_id,
						'scale'          => (int) $scale,
						'replace'        => (bool) $replace,
						'set_as_primary' => (bool) $set_as_primary,
						'owner_blog_id'  => (int) $owner_blog_id,
						'attempt'        => (int) $next_attempt,
					),
					'prodaiim-upscale'
				);
			}
		}
	}

	/**
	 * AJAX endpoint to queue products or selected images in the background via Action Scheduler.
	 */
	public function ajax_queue_background_upscale() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'edit_products' ) && ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			wp_send_json_error( array( 'message' => __( 'Action Scheduler is required for background queue processing.', 'product-image-upscale' ) ) );
			return;
		}

		$scale              = isset( $_POST['scale'] ) ? intval( $_POST['scale'] ) : 2;
		$scale              = in_array( $scale, array( 2, 4, 8 ), true ) ? $scale : 2;
		$texture            = isset( $_POST['texture'] ) ? sanitize_text_field( wp_unslash( $_POST['texture'] ) ) : '';
		$safe_mode          = isset( $_POST['safe_mode'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['safe_mode'] ) );
		$scope              = isset( $_POST['scope'] ) ? sanitize_text_field( wp_unslash( $_POST['scope'] ) ) : 'all';
		$set_primary        = isset( $_POST['set_primary'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['set_primary'] ) );
		$skip_upscaled      = isset( $_POST['skip_upscaled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['skip_upscaled'] ) );
		$only_low_res       = isset( $_POST['only_low_res'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['only_low_res'] ) );
		$product_ids        = isset( $_POST['product_ids'] ) ? array_filter( array_map( 'intval', (array) $_POST['product_ids'] ) ) : array();
		$selected_image_ids = isset( $_POST['selected_image_ids'] ) ? array_filter( array_map( 'intval', (array) $_POST['selected_image_ids'] ) ) : array();

		if ( empty( $product_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No products selected for upscaling.', 'product-image-upscale' ) ) );
			return;
		}

		// Clear an explicit pause flag only if explicitly resuming, or preserve pause if paused;
		// queued per-image actions run immediately unless paused.
		$scheduled_products  = 0;
		$total_images_queued = 0;

		foreach ( $product_ids as $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 || 'product' !== get_post_type( $pid ) || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}

			// Verify edit_post permission on explicit attachment selections too.
			$verified_selected_ids = array();
			if ( ! empty( $selected_image_ids ) ) {
				$images = $this->get_product_all_images( $pid, $scope );
				foreach ( $images as $img ) {
					$aid = (int) $img['id'];
					if ( ! in_array( $aid, $selected_image_ids, true ) ) {
						continue;
					}
					$access = $this->current_user_can_access_attachment_and_product( $aid, $pid );
					if ( ! is_wp_error( $access ) ) {
						$verified_selected_ids[] = $aid;
					}
				}
				if ( empty( $verified_selected_ids ) ) {
					continue;
				}
			}

			$queued = $this->enqueue_product_image_jobs(
				$pid,
				array(
					'scale'              => $scale,
					'texture'            => $texture,
					'safe_mode'          => $safe_mode,
					'scope'              => $scope,
					'set_primary'        => $set_primary,
					'skip_upscaled'      => $skip_upscaled,
					'only_low_res'       => $only_low_res,
					'selected_image_ids' => $verified_selected_ids,
					'delay_offset'       => $total_images_queued,
				)
			);

			if ( $queued > 0 ) {
				$scheduled_products++;
				$total_images_queued += $queued;
			}
		}

		if ( $scheduled_products > 0 ) {
			wp_send_json_success( array(
				'message'         => sprintf(
					/* translators: 1: number of images, 2: number of products */
					__( 'Successfully queued %1$d images across %2$d products for AI background upscaling.', 'product-image-upscale' ),
					$total_images_queued,
					$scheduled_products
				),
				'queued_images'   => $total_images_queued,
				'queued_products' => $scheduled_products,
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'No eligible images you have permission to edit matched your criteria.', 'product-image-upscale' ) ) );
		}
	}

	/**
	 * AJAX endpoint to initiate a secure checkout session without exposing API keys in URLs.
	 */
	public function ajax_start_checkout() {
		check_ajax_referer( 'prodaiim_upscale_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'product-image-upscale' ) ) );
			return;
		}

		$allowed_plans = array( 'starter', 'pro', 'pro_annual', 'annual', 'topup_100', 'topup_500' );
		$raw_plan      = isset( $_POST['plan'] ) ? sanitize_key( wp_unslash( $_POST['plan'] ) ) : 'pro';
		$plan          = in_array( $raw_plan, $allowed_plans, true ) ? $raw_plan : 'pro';
		$api_key       = self::get_api_key();
		$base_saas_url = self::get_saas_base_url();
		$store_url     = admin_url( 'upload.php?page=product-image-upscale' );

		if ( empty( $api_key ) ) {
			wp_send_json_error( array( 'message' => __( 'Please configure and save your API Key first.', 'product-image-upscale' ) ) );
			return;
		}

		if ( ! self::is_allowed_saas_url( $base_saas_url ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid SaaS endpoint configuration.', 'product-image-upscale' ) ) );
			return;
		}

		$endpoint = $base_saas_url . '/api/v1/checkout?plan=' . rawurlencode( $plan ) . '&store_url=' . rawurlencode( $store_url );
		$response = wp_safe_remote_post( $endpoint, array(
			'headers' => array(
				'x-api-key'    => $api_key,
				'Content-Type' => 'application/json',
			),
			'timeout' => 20,
		) );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( array( 'message' => $response->get_error_message() ) );
			return;
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $status_code && ! empty( $body['checkout_url'] ) && self::is_allowed_checkout_redirect_url( $body['checkout_url'] ) ) {
			wp_send_json_success( array( 'checkout_url' => esc_url_raw( $body['checkout_url'] ) ) );
			return;
		}

		wp_send_json_error( array( 'message' => ! empty( $body['error'] ) ? $body['error'] : __( 'Failed to generate checkout session.', 'product-image-upscale' ) ) );
	}

	/**
	 * Admin-post action handler to securely redirect to checkout without API keys in URL query params.
	 */
	public function admin_post_checkout() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized access.', 'product-image-upscale' ) );
		}

		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'prodaiim_checkout_action' ) ) {
			wp_die( esc_html__( 'Security verification failed. Please go back, refresh the page, and try again.', 'product-image-upscale' ) );
		}

		$allowed_plans = array( 'starter', 'pro', 'pro_annual', 'annual', 'topup_100', 'topup_500' );
		$raw_plan      = isset( $_GET['plan'] ) ? sanitize_key( wp_unslash( $_GET['plan'] ) ) : 'pro';
		$plan          = in_array( $raw_plan, $allowed_plans, true ) ? $raw_plan : 'pro';
		$api_key       = self::get_api_key();
		$base_saas_url = self::get_saas_base_url();
		$store_url     = admin_url( 'upload.php?page=product-image-upscale' );

		if ( empty( $api_key ) || ! self::is_allowed_saas_url( $base_saas_url ) ) {
			wp_safe_redirect( add_query_arg( 'page', 'product-image-upscale', admin_url( 'upload.php' ) ) );
			exit;
		}

		$endpoint = $base_saas_url . '/api/v1/checkout?plan=' . rawurlencode( $plan ) . '&store_url=' . rawurlencode( $store_url );
		$response = wp_safe_remote_post( $endpoint, array(
			'headers' => array(
				'x-api-key'    => $api_key,
				'Content-Type' => 'application/json',
			),
			'timeout' => 20,
		) );

		if ( ! is_wp_error( $response ) ) {
			$status_code = wp_remote_retrieve_response_code( $response );
			$body        = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( 200 === $status_code && ! empty( $body['checkout_url'] ) && self::is_allowed_checkout_redirect_url( $body['checkout_url'] ) ) {
				wp_redirect( esc_url_raw( $body['checkout_url'] ) );
				exit;
			}
		}

		// Fallback redirect if checkout creation fails or redirect host is not allowlisted
		wp_safe_redirect( add_query_arg( array( 'page' => 'product-image-upscale', 'checkout_error' => '1' ), admin_url( 'upload.php' ) ) );
		exit;
	}

}
