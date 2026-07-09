<?php
/**
 * Core plugin orchestrator: hooks, cron, scheduling.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Plugin {

	/**
	 * Wire everything up.
	 */
	public function run() {
		// Security monitoring.
		$monitor = new MRP_Security_Monitor();
		$monitor->init();

		// Update history tracking (records WP/plugin/theme upgrades going forward).
		$tracker = new MRP_Update_Tracker();
		$tracker->init();

		// Uptime self-monitoring (heartbeat + downtime).
		$uptime = new MRP_Uptime_Monitor();
		$uptime->init();

		// Admin UI.
		if ( is_admin() ) {
			$admin = new MRP_Admin();
			$admin->init();
		}

		// Daily cron checks if today is "report day".
		add_action( 'mrp_daily_check', array( $this, 'maybe_send_report' ) );

		// Direct hook for manual/forced sends.
		add_action( 'mrp_send_monthly_report', array( $this, 'send_report_now' ) );

		// Reset failed-login counter when a new month begins is handled lazily by month-keyed options.
	}

	/**
	 * Fired daily. Sends the report if today is the configured send day.
	 */
	public function maybe_send_report() {
		$settings = wp_parse_args( get_option( 'mrp_settings', array() ), MRP_Activator::default_settings() );

		if ( empty( $settings['auto_email'] ) ) {
			return;
		}

		$today      = (int) current_time( 'j' );
		$last_day   = (int) current_time( 't' );
		$send_day   = $settings['send_day'];
		$is_lastday = ( 'last' === $send_day && $today === $last_day );
		$is_setday  = ( is_numeric( $send_day ) && (int) $send_day === $today );

		if ( ! $is_lastday && ! $is_setday ) {
			return;
		}

		// Guard against double-send within the same month.
		$guard_key = 'mrp_sent_' . current_time( 'Y_m' );
		if ( get_option( $guard_key ) ) {
			return;
		}

		$this->send_report_now();
		update_option( $guard_key, current_time( 'mysql' ), false );
	}

	/**
	 * Generate and email the report for the current month immediately.
	 *
	 * @return bool
	 */
	public function send_report_now() {
		$year  = (int) current_time( 'Y' );
		$month = (int) current_time( 'n' );

		$collector = new MRP_Data_Collector();
		$data      = $collector->collect( $year, $month );

		$report = new MRP_Report();
		$html   = $report->render( $data );

		$mailer = new MRP_Mailer();
		return $mailer->send( $data, $html );
	}
}
