<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Data is kept unless "Delete all data when the plugin is removed" is on, so
 * that deleting and re-uploading the plugin doesn't lose the maintenance history.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete the current site's data, if its settings ask for that.
 */
function mrp_uninstall_site() {
	global $wpdb;

	$settings = get_option( 'mrp_settings' );
	if ( ! is_array( $settings ) || empty( $settings['delete_data'] ) ) {
		return;
	}

	foreach ( array( 'mrp_logs', 'mrp_updates', 'mrp_uptime' ) as $table ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore
	}

	foreach ( array( 'mrp_send_monthly_report', 'mrp_daily_check', 'mrp_hourly_check', 'mrp_heartbeat' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}

	// Exact names only: another plugin could be using the "mrp_" prefix too.
	$options = array(
		'mrp_settings',
		'mrp_db_version',
		'mrp_schedule_since',
		'mrp_last_sent',
		'mrp_last_auto_period',
		'mrp_auto_tries',
		'mrp_last_heartbeat',
		'mrp_monitoring_since',
	);
	$monthly = $wpdb->get_col(
		"SELECT option_name FROM {$wpdb->options}
		WHERE option_name REGEXP '^mrp_(sent|status|failed_logins|failed_failed|failed_wrong_password|failed_wrong_username)_[0-9]{4}_[0-9]{2}$'
		OR option_name REGEXP '^_transient_(timeout_)?mrp_(fail|flagged)_[0-9a-f]{32}$'"
	);
	foreach ( array_merge( $options, $monthly ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'mrp_pre_versions' );
}

if ( is_multisite() ) {
	// Every site has its own data and its own setting.
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $mrp_site_id ) {
		switch_to_blog( $mrp_site_id );
		mrp_uninstall_site();
		restore_current_blog();
	}
} else {
	mrp_uninstall_site();
}
