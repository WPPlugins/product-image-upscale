<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package PRODAIIM_Core
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove all plugin options, transients, scheduled actions, and post meta for the active blog.
 */
function prodaiim_uninstall_cleanup_site() {
	$options = array(
		'prodaiim_api_key',
		'prodaiim_api_endpoint',
		'prodaiim_upscale_factor',
		'prodaiim_low_res_threshold',
		'prodaiim_safe_mode',
		'prodaiim_webp_output',
		'prodaiim_deep_url_scan',
		'prodaiim_autopilot_enabled',
		'prodaiim_autopilot_scale',
		'prodaiim_autopilot_scope',
		'prodaiim_autopilot_notices',
		'prodaiim_autopilot_safe_mode',
		'prodaiim_autopilot_only_low_res',
		'prodaiim_credit_requests',
		'prodaiim_queue_paused',
		'_prodaiim_pending_cleanup',
	);

	foreach ( $options as $option_name ) {
		delete_option( $option_name );
	}

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'prodaiim_process_background_image_upscale', array(), 'prodaiim-upscale' );
		as_unschedule_all_actions( 'prodaiim_process_background_product_upscale', array(), 'prodaiim-upscale' );
		as_unschedule_all_actions( 'prodaiim_process_background_attachment_upscale', array(), 'prodaiim-upscale' );
		as_unschedule_all_actions( 'prodaiim_poll_processing_job', array(), 'prodaiim-upscale' );
	}

	global $wpdb;

	// Remove all _prodaiim_* attachment & product post meta keys.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time cleanup during uninstall; no caching needed.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( '_prodaiim_' ) . '%'
		)
	);

	// Clean plugin transients cleanly.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_prodaiim_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_prodaiim_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	delete_site_option( 'prodaiim_api_key' );
	delete_site_option( 'prodaiim_api_endpoint' );
	delete_site_option( 'prodaiim_queue_paused' );

	if ( function_exists( 'get_sites' ) ) {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 500,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			prodaiim_uninstall_cleanup_site();
			restore_current_blog();
		}
	} else {
		prodaiim_uninstall_cleanup_site();
	}
} else {
	prodaiim_uninstall_cleanup_site();
}
