<?php
/**
 * SmartFiles Uninstall
 *
 * Runs when the plugin is deleted from the WordPress admin.
 * Removes all plugin data: options, database tables, transients.
 *
 * @package SmartFiles
 */

// Security check — this file must only be called by WordPress uninstall
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// ── 1. Delete all plugin options ────────────────────────────────────────────
$option_keys = [
	'smartfiles_version',
	'smartfiles_db_version',
	'smartfiles_root_directory',
	'smartfiles_allowed_roles',
	'smartfiles_show_hidden_files',
	'smartfiles_max_upload_size',
	'smartfiles_enable_archive',
	'smartfiles_enable_search',
	'smartfiles_enable_audit_log',
	'smartfiles_audit_log_retention',
	'smartfiles_items_per_page',
	'smartfiles_theme',
	'smartfiles_role_permissions',
	'smartfiles_enable_ai',
	'smartfiles_ai_api_key',
];

foreach ( $option_keys as $key ) {
	delete_option( $key );
}

// Also delete any options added dynamically with the smartfiles_ prefix.
// Use a wildcard query to catch any we may have missed.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", 'smartfiles\_%' )
);

// ── 2. Drop database tables ──────────────────────────────────────────────────
$log_table = $wpdb->prefix . 'smartfiles_log';
$wpdb->query( "DROP TABLE IF EXISTS `{$log_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safe (prefix + hardcoded string).

// ── 3. Delete transients ─────────────────────────────────────────────────────
delete_transient( 'smartfiles_analytics' );

// Also clean up any transient with smartfiles prefix.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		'_transient_smartfiles\_%',
		'_transient_timeout_smartfiles\_%'
	)
);

// ── 4. Clear scheduled cron events ───────────────────────────────────────────
$cron_hooks = [
	'smartfiles_purge_logs',
];
foreach ( $cron_hooks as $hook ) {
	$timestamp = wp_next_scheduled( $hook );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, $hook );
	}
}
wp_clear_scheduled_hook( 'smartfiles_purge_logs' );

// ── 5. Multisite cleanup ──────────────────────────────────────────────────────
// If running on multisite, clean up options for each site
if ( is_multisite() ) {
	$sites = get_sites( [ 'fields' => 'ids', 'number' => 0 ] );
	foreach ( $sites as $site_id ) {
		switch_to_blog( $site_id );
		foreach ( $option_keys as $key ) {
			delete_option( $key );
		}
		$log_table = $wpdb->prefix . 'smartfiles_log';
		$wpdb->query( "DROP TABLE IF EXISTS `{$log_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safe.
		delete_transient( 'smartfiles_analytics' );
		restore_current_blog();
	}
}
