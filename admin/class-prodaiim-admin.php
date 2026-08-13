<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PRODAIIM_Admin {

	private $plugin_name;
	private $version;
	private $api;

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
		$this->api         = new PRODAIIM_API();
	}

	private function is_plugin_page( $hook ) {
		// Settings page under Media menu.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce not needed; only reading page slug for asset loading.
		if ( isset( $_GET['page'] ) && 'product-image-upscale' === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return true;
		}
		// Media Library list and single attachment edit.
		return in_array( $hook, array( 'upload.php', 'post.php' ), true );
	}

	public function enqueue_styles( $hook ) {
		if ( ! $this->is_plugin_page( $hook ) ) {
			return;
		}
		wp_enqueue_style( $this->plugin_name, PRODAIIM_PLUGIN_URL . 'assets/css/admin-style.css', array(), $this->version, 'all' );
	}

	public function enqueue_scripts( $hook ) {
		if ( ! $this->is_plugin_page( $hook ) ) {
			return;
		}
		wp_enqueue_script( $this->plugin_name, PRODAIIM_PLUGIN_URL . 'assets/js/admin-script.js', array( 'jquery' ), $this->version, true );

		wp_localize_script( $this->plugin_name, 'prodaiim_ajax', array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'prodaiim_upscale_nonce' ),
			'i18n'     => array(
				'requesting'  => __( 'Requesting...', 'product-image-upscale' ),
				'processing'  => __( 'Processing...', 'product-image-upscale' ),
				'eta'         => __( 'ETA: ~5s', 'product-image-upscale' ),
				'upscaled'    => __( 'Upscaled', 'product-image-upscale' ),
				'upscale'     => __( 'Upscale', 'product-image-upscale' ),
				'try_again'   => __( 'Try Again', 'product-image-upscale' ),
				'failed'      => __( 'Upscale Failed', 'product-image-upscale' ),
				'refresh'     => __( 'Processing started... please refresh later.', 'product-image-upscale' ),
				'timeout'     => __( 'Still processing. Please refresh the page later to check status.', 'product-image-upscale' ),
				'req_failed'  => __( 'Request failed', 'product-image-upscale' ),
				'check_fail'  => __( 'Status check failed', 'product-image-upscale' ),
			),
		));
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
	}

	/**
	 * Sanitize upscale factor to allowed values.
	 */
	public function sanitize_upscale_factor( $value ) {
		$value = intval( $value );
		return in_array( $value, array( 2, 4, 8 ), true ) ? $value : 2;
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

			<!-- Brand Header -->
			<div id="piu-header">
				<div id="piu-header-inner">
					<div id="piu-header-left">
						<div id="piu-logo">
							<svg width="36" height="36" viewBox="0 0 350 350" fill="none" xmlns="http://www.w3.org/2000/svg">
								<path fill-rule="evenodd" clip-rule="evenodd" d="M349.5 349.5H0V0H349.5V349.5ZM60 260V290H90V260H60ZM120 260V290H150V260H120ZM180 260V290H210V260H180ZM90 230V260H120V230H90ZM150 230V260H180V230H150ZM229 180V240H289V180H229ZM60 200V230H90V200H60ZM120 200V230H150V200H120ZM90 170V200H120V170H90ZM109 65V125H169V180H229V120H169V65H109ZM60 140V170H90V140H60ZM229 60V120H289V60H229Z" fill="white"/>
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

			<!-- Settings Card -->
			<div class="piu-card">
				<div class="piu-card-hd">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6366f1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
					<span><?php esc_html_e( 'Configuration', 'product-image-upscale' ); ?></span>
				</div>
				<form method="post" action="options.php">
					<?php settings_fields( 'prodaiim_settings_group' ); ?>
					<div class="piu-fld">
						<label for="prodaiim_api_key"><?php esc_html_e( 'API Key', 'product-image-upscale' ); ?></label>
						<input type="password" id="prodaiim_api_key" name="prodaiim_api_key" value="<?php echo esc_attr( get_option( 'prodaiim_api_key', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Enter your API key', 'product-image-upscale' ); ?>" />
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
					<div class="piu-ft">
						<?php submit_button( __( 'Save Settings', 'product-image-upscale' ), 'primary', 'submit', false, array( 'id' => 'piu-save' ) ); ?>
					</div>
				</form>
			</div>

			<!-- Help Card -->
			<div class="piu-card piu-card-muted">
				<div class="piu-help">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#6366f1" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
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
	 * Render Custom Column.
	 */
	public function manage_media_custom_column( $column_name, $post_id ) {
		if ( 'prodaiim_upscale' !== $column_name ) {
			return;
		}
		$this->render_upscale_ui( $post_id );
	}

	/**
	 * Shared UI Rendering Logic.
	 */
	private function render_upscale_ui( $post_id ) {
		if ( ! wp_attachment_is_image( $post_id ) ) {
			return;
		}

		$is_upscaled = get_post_meta( $post_id, '_prodaiim_is_upscaled', true );

		if ( $is_upscaled ) {
			echo '<div class="piu-status-pill piu-status-done">';
			echo '<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>';
			echo '<span>' . esc_html__( 'Upscaled', 'product-image-upscale' ) . '</span>';
			echo '</div>';
			return;
		}

		$metadata  = wp_get_attachment_metadata( $post_id );
		$file_path = get_attached_file( $post_id );
		$file_size = $file_path && file_exists( $file_path ) ? filesize( $file_path ) : 0;
		$width     = isset( $metadata['width'] ) ? $metadata['width'] : 0;
		$height    = isset( $metadata['height'] ) ? $metadata['height'] : 0;
		$max_size  = 50 * 1024 * 1024;
		$max_dim   = 1600;
		$too_large = ( $file_size > $max_size ) || ( $width > $max_dim || $height > $max_dim );

		if ( $too_large ) {
			$reason = $file_size > $max_size
				? sprintf(
					/* translators: %s: file size */
					__( 'Too large: %s (max 50 MB)', 'product-image-upscale' ),
					sprintf( '%.1f MB', $file_size / 1024 / 1024 )
				)
				: sprintf(
					/* translators: 1: current dimensions, 2: max dimensions */
					__( 'Too large: %1$s (max %2$s)', 'product-image-upscale' ),
					sprintf( '%dx%d', $width, $height ),
					sprintf( '%dx%d', $max_dim, $max_dim )
				);
			echo '<div class="piu-status-pill piu-status-warn"><span>' . esc_html( $reason ) . '</span></div>';
			return;
		}

		$default_scale = get_option( 'prodaiim_upscale_factor', 2 );
		?>
		<div class="piu-col piu-gap-2 piu-action-wrapper" data-id="<?php echo esc_attr( $post_id ); ?>">
			<button class="piu-btn-primary piu-upscale-btn" style="width: 100%; justify-content: center;">
				<svg class="piu-icon-sm" fill="none" stroke="currentColor" viewBox="0 0 24 24">
					<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
				</svg>
				<?php esc_html_e( 'Upscale', 'product-image-upscale' ); ?>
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
					<span><?php esc_html_e( 'Texture:', 'product-image-upscale' ); ?></span>
					<select class="piu-select piu-texture" style="flex:1;">
						<option value=""><?php esc_html_e( 'None', 'product-image-upscale' ); ?></option>
						<option value="Model"><?php esc_html_e( 'Model', 'product-image-upscale' ); ?></option>
						<option value="Fabric"><?php esc_html_e( 'Fabric', 'product-image-upscale' ); ?></option>
						<option value="Leather"><?php esc_html_e( 'Leather', 'product-image-upscale' ); ?></option>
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

		$post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
		$texture = isset( $_POST['texture'] ) ? sanitize_text_field( wp_unslash( $_POST['texture'] ) ) : '';
		$replace = isset( $_POST['replace'] ) && sanitize_text_field( wp_unslash( $_POST['replace'] ) ) === 'true';

		$image_url = wp_get_attachment_url( $post_id );

		if ( ! $image_url ) {
			wp_send_json_error( array( 'message' => __( 'Invalid Image.', 'product-image-upscale' ) ) );
			return;
		}

		// API requires HTTPS image URLs. WordPress stores whatever scheme was
		// in use at upload time, which may be http:// on sites that later
		// moved to HTTPS.
		$image_url = set_url_scheme( $image_url, 'https' );

		if ( 0 !== strpos( $image_url, 'https://' ) ) {
			wp_send_json_error( array( 'message' => __( 'The image URL is not served over HTTPS. Please enable HTTPS on your site before upscaling.', 'product-image-upscale' ) ) );
			return;
		}

		$file_path = get_attached_file( $post_id );
		$metadata  = wp_get_attachment_metadata( $post_id );
		$max_size  = 50 * 1024 * 1024;
		$max_dim   = 1600;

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

		if ( $metadata ) {
			$w = isset( $metadata['width'] ) ? $metadata['width'] : 0;
			$h = isset( $metadata['height'] ) ? $metadata['height'] : 0;
			if ( $w > $max_dim || $h > $max_dim ) {
				wp_send_json_error( array(
					'message' => sprintf(
						/* translators: 1: current dimensions, 2: max dimensions */
						__( 'Image too large (%1$s). Maximum is %2$s.', 'product-image-upscale' ),
						sprintf( '%dx%d', $w, $h ),
						sprintf( '%dx%d', $max_dim, $max_dim )
					),
				));
				return;
			}
		}

		$scale = isset( $_POST['scale'] ) ? intval( $_POST['scale'] ) : get_option( 'prodaiim_upscale_factor', 2 );
		if ( ! in_array( $scale, array( 2, 4, 8 ), true ) ) {
			$scale = 2;
		}

		$result = $this->api->upscale_image( $image_url, $texture, $scale );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			return;
		}

		if ( isset( $result['status'] ) && 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
			if ( $replace ) {
				$this->replace_attachment_file( $post_id, $result['output'] );
			}
			update_post_meta( $post_id, '_prodaiim_is_upscaled', true );

			$response_data = array(
				'message' => __( 'Image upscaled successfully.', 'product-image-upscale' ),
				'url'     => $result['output'],
				'status'  => 'succeeded',
			);

			// Include updated image details for live preview.
			$meta = wp_get_attachment_metadata( $post_id );
			if ( $meta ) {
				$response_data['width']  = isset( $meta['width'] ) ? $meta['width'] : 0;
				$response_data['height'] = isset( $meta['height'] ) ? $meta['height'] : 0;
			}
			$updated_file = get_attached_file( $post_id );
			if ( $updated_file && file_exists( $updated_file ) ) {
				$response_data['filesize'] = size_format( filesize( $updated_file ) );
			}
			$response_data['src'] = wp_get_attachment_url( $post_id );

			wp_send_json_success( $response_data );
			return;
		}

		if ( isset( $result['status'] ) && 'processing' === $result['status'] ) {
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
	 * Replace Attachment File Logic.
	 */
	private function replace_attachment_file( $post_id, $url ) {
		if ( ! preg_match( '#^https://#i', $url ) ) {
			return;
		}

		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$temp_file = download_url( $url );

		if ( is_wp_error( $temp_file ) ) {
			return;
		}

		$file_path = get_attached_file( $post_id );

		if ( $file_path && file_exists( $file_path ) ) {
			$copied = copy( $temp_file, $file_path );
			wp_delete_file( $temp_file );

			if ( $copied ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$attach_data = wp_generate_attachment_metadata( $post_id, $file_path );
				wp_update_attachment_metadata( $post_id, $attach_data );

				// Store version for cache busting.
				update_post_meta( $post_id, '_prodaiim_version', time() );
				clean_attachment_cache( $post_id );
			}
		} else {
			wp_delete_file( $temp_file );
		}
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

		$image_id = isset( $_POST['image_id'] ) ? sanitize_text_field( wp_unslash( $_POST['image_id'] ) ) : '';
		$post_id  = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
		$replace  = isset( $_POST['replace'] ) && sanitize_text_field( wp_unslash( $_POST['replace'] ) ) === 'true';

		if ( ! $image_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing Image ID.', 'product-image-upscale' ) ) );
			return;
		}

		$result = $this->api->get_status( $image_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			return;
		}

		if ( $result['success'] && 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
			if ( $replace ) {
				$this->replace_attachment_file( $post_id, $result['output'] );
			}

			update_post_meta( $post_id, '_prodaiim_is_upscaled', true );

			$response_data = array(
				'status' => 'succeeded',
				'url'    => $result['output'],
			);

			$meta = wp_get_attachment_metadata( $post_id );
			if ( $meta ) {
				$response_data['width']  = isset( $meta['width'] ) ? $meta['width'] : 0;
				$response_data['height'] = isset( $meta['height'] ) ? $meta['height'] : 0;
			}
			$updated_file = get_attached_file( $post_id );
			if ( $updated_file && file_exists( $updated_file ) ) {
				$response_data['filesize'] = size_format( filesize( $updated_file ) );
			}
			$response_data['src'] = wp_get_attachment_url( $post_id );

			wp_send_json_success( $response_data );
			return;
		}

		wp_send_json_success( array(
			'status' => $result['status'],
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
		if ( 'prodaiim_batch_upscale' !== $action ) {
			return $redirect_to;
		}

		$processed_count = 0;

		foreach ( $post_ids as $post_id ) {
			if ( get_post_meta( $post_id, '_prodaiim_is_upscaled', true ) ) {
				continue;
			}

			$file_path = get_attached_file( $post_id );
			$metadata  = wp_get_attachment_metadata( $post_id );
			$file_size = $file_path && file_exists( $file_path ) ? filesize( $file_path ) : 0;
			$w         = isset( $metadata['width'] ) ? $metadata['width'] : 0;
			$h         = isset( $metadata['height'] ) ? $metadata['height'] : 0;

			if ( $file_size > 50 * 1024 * 1024 || $w > 1600 || $h > 1600 ) {
				continue;
			}

			$image_url = wp_get_attachment_url( $post_id );
			$scale     = get_option( 'prodaiim_upscale_factor', 2 );

			if ( $image_url ) {
				$image_url = set_url_scheme( $image_url, 'https' );
				if ( 0 !== strpos( $image_url, 'https://' ) ) {
					continue;
				}
				$result = $this->api->upscale_image( $image_url, '', $scale );

				if ( ! is_wp_error( $result ) && isset( $result['status'] ) && 'succeeded' === $result['status'] && ! empty( $result['output'] ) ) {
					$this->replace_attachment_file( $post_id, $result['output'] );
					update_post_meta( $post_id, '_prodaiim_is_upscaled', true );
					$processed_count++;
				}
			}
		}

		$redirect_to = add_query_arg( 'bulk_upscaled', $processed_count, $redirect_to );

		return $redirect_to;
	}

}
