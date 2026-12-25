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
			'footer_text'    => 'This report was generated automatically by Maintenance Report by Paul Potoki',
			'recipients'     => get_option( 'admin_email' ),
			'send_day'       => 'last', // "last" day of month.
			'send_hour'      => 8,      // 8 AM, site time.
			'auto_email'     => 1,
			'track_logins'   => 1,
			'server_cron'    => 0,      // Heartbeat gaps only mean downtime when a real cron job runs.
			'delete_data'    => 0,      // Keep everything when the plugin is deleted.
		);
	}

	/**
	 * Fired on activation.
	 */
	public static function activate() {
		self::install();

		// Never email a report that fell due before the plugin was switched on.
		update_option( 'mrp_schedule_since', time(), false );

		// "plugins_loaded" has already fired by now, so our custom interval is not
		// registered yet and WordPress would refuse to schedule the heartbeat.
		add_filter( 'cron_schedules', array( 'MRP_Uptime_Monitor', 'add_schedule' ) );
		self::schedule_cron();
	}

	/**
	 * Upgrade tables/data after a plugin update (activation hooks don't run then).
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'mrp_db_version' ) !== MRP_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create or update the tables, set defaults and migrate old data.
	 */
	public static function install() {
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

		self::migrate_from_1_1();
		self::rename_default_footer();

		update_option( 'mrp_db_version', MRP_DB_VERSION );
	}

	/**
	 * Use the plugin's new name in saved footers that are still the old default.
	 */
	protected static function rename_default_footer() {
		$settings = get_option( 'mrp_settings' );
		$old      = 'This report was generated automatically by Maintenance Report by Potoki Paul';
		if ( is_array( $settings ) && isset( $settings['footer_text'] ) && $old === $settings['footer_text'] ) {
			$settings['footer_text'] = self::default_settings()['footer_text'];
			update_option( 'mrp_settings', $settings );
		}
	}

	/**
	 * Carry data over from versions before 1.2.0.
	 */
	protected static function migrate_from_1_1() {
		global $wpdb;

		if ( get_option( 'mrp_db_version' ) ) {
			return;
		}

		// If this month's "last day" report already went out, don't send it again.
		$settings = wp_parse_args( get_option( 'mrp_settings', array() ), self::default_settings() );
		if ( 'last' === $settings['send_day'] && get_option( 'mrp_sent_' . current_time( 'Y_m' ) ) ) {
			update_option( 'mrp_last_auto_period', current_time( 'Y-m' ), false );
		}
		update_option( 'mrp_schedule_since', time(), false );

		// Replaced by the hourly check.
		wp_clear_scheduled_hook( 'mrp_daily_check' );

		// The plugin records attempts, it does not block them: correct old titles.
		$wpdb->query(
			"UPDATE {$wpdb->prefix}mrp_logs
			SET title = REPLACE( title, 'Brute-force attempt blocked from', 'Brute-force attempt detected from' )
			WHERE source = 'auto' AND log_type = 'bruteforce'"
		);
	}

	/**
	 * Clean up scheduled events on deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'mrp_send_monthly_report' );
		wp_clear_scheduled_hook( 'mrp_daily_check' );
		wp_clear_scheduled_hook( 'mrp_hourly_check' );
		wp_clear_scheduled_hook( 'mrp_heartbeat' );

		// Time spent deactivated is not downtime.
		delete_option( 'mrp_last_heartbeat' );
		delete_option( 'mrp_monitoring_since' );
	}

	/**
	 * Make sure our recurring events exist. Safe to call on every request.
	 */
	public static function schedule_cron() {
		if ( ! wp_next_scheduled( 'mrp_hourly_check' ) ) {
			// Run hourly; the handler decides whether a report is due.
			wp_schedule_event( time() + 60, 'hourly', 'mrp_hourly_check' );
		}
		// Heartbeat every 5 minutes for uptime self-monitoring.
		if ( ! wp_next_scheduled( 'mrp_heartbeat' ) ) {
			wp_schedule_event( time() + 60, 'mrp_five_minutes', 'mrp_heartbeat' );
		}
	}
}
