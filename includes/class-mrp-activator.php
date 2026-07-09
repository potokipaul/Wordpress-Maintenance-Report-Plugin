<?php
/**
 * Fired during plugin activation and deactivation.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Activator {

	/**
	 * Default plugin settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'company_name'   => get_bloginfo( 'name' ),
			'client_name'    => '',
			'logo_url'       => '',
			'primary_color'  => '#2563eb',
			'accent_color'   => '#10b981',
			'footer_text'    => 'This report was generated automatically by Maintenance Report by Potoki Paul',
			'recipients'     => get_option( 'admin_email' ),
			'send_day'       => 'last', // "last" day of month.
			'send_hour'      => 8,      // 8 AM.
			'auto_email'     => 1,
			'track_logins'   => 1,
		);
	}

	/**
	 * Create database tables, set defaults, schedule cron.
	 */
	public static function activate() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();
		$logs_table      = $wpdb->prefix . 'mrp_logs';
		$updates_table   = $wpdb->prefix . 'mrp_updates';
		$uptime_table    = $wpdb->prefix . 'mrp_uptime';

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$logs_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			log_type VARCHAR(50) NOT NULL DEFAULT 'note',
			title VARCHAR(255) NOT NULL DEFAULT '',
			description TEXT NULL,
			severity VARCHAR(20) NOT NULL DEFAULT 'info',
			source VARCHAR(20) NOT NULL DEFAULT 'manual',
			meta TEXT NULL,
			logged_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY log_type (log_type),
			KEY logged_at (logged_at)
		) {$charset_collate};";

		dbDelta( $sql );

		// Update history table (WP core / plugins / themes upgraded from -> to).
		$sql_updates = "CREATE TABLE {$updates_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			item_type VARCHAR(20) NOT NULL DEFAULT 'plugin',
			item_name VARCHAR(255) NOT NULL DEFAULT '',
			item_slug VARCHAR(255) NOT NULL DEFAULT '',
			version_from VARCHAR(50) NOT NULL DEFAULT '',
			version_to VARCHAR(50) NOT NULL DEFAULT '',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY item_type (item_type),
			KEY updated_at (updated_at)
		) {$charset_collate};";

		dbDelta( $sql_updates );

		// Uptime heartbeat / downtime table.
		$sql_uptime = "CREATE TABLE {$uptime_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			event_type VARCHAR(20) NOT NULL DEFAULT 'up',
			note VARCHAR(255) NOT NULL DEFAULT '',
			minutes INT(11) NOT NULL DEFAULT 0,
			logged_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY event_type (event_type),
			KEY logged_at (logged_at)
		) {$charset_collate};";

		dbDelta( $sql_uptime );

		// Save default settings only if not present.
		if ( false === get_option( 'mrp_settings' ) ) {
			add_option( 'mrp_settings', self::default_settings() );
		}

		// Schedule the monthly report.
		self::schedule_cron();

		// Store a baseline snapshot so "updates this month" can be diffed.
		if ( false === get_option( 'mrp_snapshot' ) ) {
			add_option( 'mrp_snapshot', array() );
		}
	}

	/**
	 * Clean up scheduled events on deactivation.
	 */
	public static function deactivate() {
		$timestamp = wp_next_scheduled( 'mrp_send_monthly_report' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'mrp_send_monthly_report' );
		}
		wp_clear_scheduled_hook( 'mrp_send_monthly_report' );
		wp_clear_scheduled_hook( 'mrp_daily_check' );
		wp_clear_scheduled_hook( 'mrp_heartbeat' );
	}

	/**
	 * Schedule daily check (which fires the report on the last day of month).
	 */
	public static function schedule_cron() {
		if ( ! wp_next_scheduled( 'mrp_daily_check' ) ) {
			// Run daily; the handler decides whether it is the report day.
			wp_schedule_event( strtotime( 'tomorrow 1:00am' ), 'daily', 'mrp_daily_check' );
		}
		// Heartbeat every 5 minutes for uptime self-monitoring.
		if ( ! wp_next_scheduled( 'mrp_heartbeat' ) ) {
			wp_schedule_event( time() + 60, 'mrp_five_minutes', 'mrp_heartbeat' );
		}
	}
}
