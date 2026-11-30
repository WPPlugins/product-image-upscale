<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package PRODAIIM_Core
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove plugin options.
delete_option( 'prodaiim_api_key' );
delete_option( 'prodaiim_upscale_factor' );
delete_option( 'prodaiim_low_res_threshold' );
delete_option( 'prodaiim_safe_mode' );
delete_option( 'prodaiim_webp_output' );
delete_option( '_prodaiim_pending_cleanup' );

// Remove post meta from all attachments.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time cleanup during uninstall; no caching needed.
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_prodaiim_is_upscaled' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time cleanup during uninstall; no caching needed.
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_prodaiim_version' ) );
