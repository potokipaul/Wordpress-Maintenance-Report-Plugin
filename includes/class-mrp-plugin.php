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
	 * How long after its due date a missed report is still sent (seconds).
	 */
	const CATCH_UP = 604800; // 7 days.

	/**
	 * Attempts per report before giving up.
	 */
	const MAX_TRIES = 12;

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

		// Upgrade tables and (re)create missing cron events, even when the plugin
		// was updated without being re-activated.
		add_action( 'init', array( 'MRP_Activator', 'maybe_upgrade' ) );
		add_action( 'init', array( 'MRP_Activator', 'schedule_cron' ), 20 );

		// Hourly cron saves a status snapshot and sends the report once it is due.
		add_action( 'mrp_hourly_check', array( $this, 'hourly_check' ) );
		add_action( 'update_option_mrp_settings', array( $this, 'on_settings_change' ), 10, 2 );

		// Direct hook for manual/forced sends.
		add_action( 'mrp_send_monthly_report', array( $this, 'send_report_now' ) );
	}

	/**
	 * Fired hourly by cron.
	 */
	public function hourly_check() {
		$collector = new MRP_Data_Collector();
		$collector->save_status_snapshot();

		$this->maybe_send_report();
	}

	/**
	 * Changing the schedule must not trigger a report for a date already passed.
	 *
	 * @param mixed $old Previous settings.
	 * @param mixed $new New settings.
	 */
	public function on_settings_change( $old, $new ) {
		$old = wp_parse_args( is_array( $old ) ? $old : array(), MRP_Activator::default_settings() );
		$new = wp_parse_args( is_array( $new ) ? $new : array(), MRP_Activator::default_settings() );

		foreach ( array( 'send_day', 'send_hour', 'auto_email' ) as $key ) {
			if ( (string) $old[ $key ] !== (string) $new[ $key ] ) {
				update_option( 'mrp_schedule_since', time(), false );
				return;
			}
		}
	}

	/**
	 * When a report goes out, and which month it covers.
	 *
	 * "Last day of the month" covers the month that is ending. A fixed day covers
	 * the previous month, which is the last complete one.
	 *
	 * @param array             $settings Plugin settings.
	 * @param DateTimeImmutable $month    Any moment in the month it is sent.
	 * @return array { @type DateTimeImmutable $due, @type DateTimeImmutable $period }
	 */
	protected static function report_slot( $settings, $month ) {
		$first   = $month->modify( 'first day of this month' )->setTime( 0, 0 );
		$is_last = ! is_numeric( $settings['send_day'] );
		$day     = $is_last ? (int) $first->format( 't' ) : max( 1, min( 28, (int) $settings['send_day'] ) );

		return array(
			'due'    => $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $day )->setTime( min( 23, (int) $settings['send_hour'] ), 0 ),
			'period' => $is_last ? $first : $first->modify( '-1 month' ),
		);
	}

	/**
	 * The most recent slot that is already due.
	 *
	 * @param array             $settings Plugin settings.
	 * @param DateTimeImmutable $now      Current site time.
	 * @return array See report_slot().
	 */
	public static function latest_slot( $settings, $now ) {
		$slot = self::report_slot( $settings, $now );
		if ( $slot['due'] > $now ) {
			$slot = self::report_slot( $settings, $now->modify( 'first day of last month' ) );
		}
		return $slot;
	}

	/**
	 * The next slot still to come.
	 *
	 * @param array             $settings Plugin settings.
	 * @param DateTimeImmutable $now      Current site time.
	 * @return array See report_slot().
	 */
	public static function next_slot( $settings, $now ) {
		$slot = self::report_slot( $settings, $now );
		if ( $slot['due'] <= $now ) {
			$slot = self::report_slot( $settings, $now->modify( 'first day of next month' ) );
		}
		return $slot;
	}

	/**
	 * Send the scheduled report if one is due and has not gone out yet. Because
	 * this looks back at the last due date, a missed cron run or a failed email is
	 * picked up by the next hourly check.
	 */
	public function maybe_send_report() {
		$settings = wp_parse_args( get_option( 'mrp_settings', array() ), MRP_Activator::default_settings() );

		if ( empty( $settings['auto_email'] ) || '' === trim( $settings['recipients'] ) ) {
			return;
		}

		$now    = new DateTimeImmutable( 'now', wp_timezone() );
		$slot   = self::latest_slot( $settings, $now );
		$due    = $slot['due']->getTimestamp();
		$period = $slot['period']->format( 'Y-m' );

		if (
			$due < (int) get_option( 'mrp_schedule_since', 0 )       // Due before the schedule was set up.
			|| $now->getTimestamp() - $due > self::CATCH_UP          // Too late to be useful.
			|| get_option( 'mrp_last_auto_period', '' ) >= $period   // Already sent.
		) {
			return;
		}

		// Give up after repeated failures rather than trying every hour for days.
		$tries = get_option( 'mrp_auto_tries' );
		$count = ( is_array( $tries ) && $tries['period'] === $period ) ? (int) $tries['count'] : 0;
		if ( $count >= self::MAX_TRIES ) {
			return;
		}

		if ( $this->send_report( (int) $slot['period']->format( 'Y' ), (int) $slot['period']->format( 'n' ) ) ) {
			update_option( 'mrp_last_auto_period', $period, false );
			delete_option( 'mrp_auto_tries' );
		} else {
			update_option(
				'mrp_auto_tries',
				array(
					'period' => $period,
					'count'  => $count + 1,
				),
				false
			);
		}
	}

	/**
	 * Generate and email the report for the current month immediately.
	 *
	 * @return bool
	 */
	public function send_report_now() {
		return $this->send_report( (int) current_time( 'Y' ), (int) current_time( 'n' ) );
	}

	/**
	 * Generate and email the report for a given month.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @return bool
	 */
	public function send_report( $year, $month ) {
		$collector = new MRP_Data_Collector();
		$data      = $collector->collect( $year, $month );

		$report = new MRP_Report();
		$html   = $report->render( $data );

		$mailer = new MRP_Mailer();
		return $mailer->send( $data, $html );
	}
}
