<?php
/**
 * Fired when the plugin is uninstalled.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// 1. Clean options
delete_option( 'smartfilter_settings' );
delete_option( 'smartfilter_license_data' );
delete_option( 'smartfilter_db_version' );

// 2. Clean transients
global $wpdb;
$smartfilter_like_1 = $wpdb->esc_like( '_transient_smartfilter_' ) . '%';
$smartfilter_like_2 = $wpdb->esc_like( '_transient_timeout_smartfilter_' ) . '%';
$smartfilter_like_3 = $wpdb->esc_like( '_transient_sf_' ) . '%';
$smartfilter_like_4 = $wpdb->esc_like( '_transient_timeout_sf_' ) . '%';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transient cleanup on plugin uninstallation.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$smartfilter_like_1,
		$smartfilter_like_2,
		$smartfilter_like_3,
		$smartfilter_like_4
	)
);

if ( function_exists( 'wp_cache_flush' ) ) {
	wp_cache_flush();
}

// Note: Custom tables (wp_smartfilter_sets, wp_smartfilter_index, wp_smartfilter_analytics)
// are retained by default to prevent irreversible data loss during plugin reinstall or update.
