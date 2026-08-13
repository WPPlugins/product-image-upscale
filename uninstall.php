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

// Remove post meta from all attachments.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time cleanup during uninstall; no caching needed.
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_prodaiim_is_upscaled' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time cleanup during uninstall; no caching needed.
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_prodaiim_version' ) );
