<?php
/**
 * Uptime self-monitoring via a cron heartbeat + manual downtime logging.
 *
 * How it works:
 *  - A WP-cron event ("mrp_heartbeat") runs every 5 minutes and stores the
 *    timestamp of the last successful run.
 *  - On each heartbeat we look at the gap since the previous heartbeat. If the
 *    gap is much larger than expected, the site/cron was likely down, so we log
 *    the estimated downtime minutes.
 *  - Admins can also log downtime manually (e.g. host maintenance).
 *  - Uptime % for a month = (total minutes - downtime minutes) / total minutes.
 *
 * Note: a true full-server outage can't be self-detected in real time (WP isn't
 * running), but the heartbeat gap detection captures it on recovery.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Uptime_Monitor {

	/**
	 * Expected interval between heartbeats (seconds).
	 */
	const INTERVAL = 300; // 5 minutes.

	/**
	 * Gap (seconds) above which we treat the difference as downtime.
	 * Allows some slack because WP-cron is traffic-dependent.
	 */
	const DOWNTIME_THRESHOLD = 1800; // 30 minutes.

	/**
	 * Register hooks.
	 */
	public function init() {
		// Custom 5-minute schedule.
		add_filter( 'cron_schedules', array( $this, 'add_schedule' ) );
		add_action( 'mrp_heartbeat', array( $this, 'heartbeat' ) );
	}

	/**
	 * Add a 5-minute cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_schedule( $schedules ) {
		if ( ! isset( $schedules['mrp_five_minutes'] ) ) {
			$schedules['mrp_five_minutes'] = array(
				'interval' => self::INTERVAL,
				'display'  => __( 'Every 5 Minutes (Maintenance Report)', 'maintenance-report-pro' ),
			);
		}
		return $schedules;
	}

	/**
	 * Heartbeat handler: detect gaps and record downtime.
	 *
	 * The heartbeat baseline is reset at the start of each calendar month so the
	 * uptime calculation always reflects the current reporting period and a gap
	 * that spans a month boundary is not counted twice.
	 */
	public function heartbeat() {
		$now         = time();
		$last        = (int) get_option( 'mrp_last_heartbeat', 0 );
		$this_month  = current_time( 'Y_m' );
		$last_month  = get_option( 'mrp_heartbeat_month', '' );

		// New month detected: reset the baseline and skip gap detection this run.
		if ( $last_month !== $this_month ) {
			update_option( 'mrp_heartbeat_month', $this_month, false );
			update_option( 'mrp_last_heartbeat', $now, false );
			return;
		}

		if ( $last > 0 ) {
			$gap = $now - $last;
			if ( $gap > self::DOWNTIME_THRESHOLD ) {
				// Downtime detected since the last successful heartbeat.
				$minutes = (int) round( $gap / 60 );
				$this->log_event(
					'down',
					sprintf( 'Heartbeat gap detected (~%d min). Site or WP-cron was unreachable.', $minutes ),
					$minutes,
					gmdate( 'Y-m-d H:i:s', $last )
				);
			}
		}

		update_option( 'mrp_last_heartbeat', $now, false );
	}

	/**
	 * Manually reset the heartbeat baseline (e.g. from settings).
	 */
	public static function reset_heartbeat() {
		update_option( 'mrp_last_heartbeat', time(), false );
		update_option( 'mrp_heartbeat_month', current_time( 'Y_m' ), false );
	}

	/**
	 * Insert an uptime/downtime event.
	 *
	 * @param string $type    up|down.
	 * @param string $note    Description.
	 * @param int    $minutes Downtime minutes.
	 * @param string $when    Datetime (mysql). Defaults to now.
	 * @return int|false
	 */
	public function log_event( $type, $note, $minutes = 0, $when = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_uptime';

		$inserted = $wpdb->insert(
			$table,
			array(
				'event_type' => sanitize_text_field( $type ),
				'note'       => sanitize_text_field( $note ),
				'minutes'    => absint( $minutes ),
				'logged_at'  => $when ? $when : current_time( 'mysql' ),
			),
			array( '%s', '%s', '%d', '%s' )
		);

		return $inserted ? $wpdb->insert_id : false;
	}

	/**
	 * Delete an uptime event.
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_uptime';
		return (bool) $wpdb->delete( $table, array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/**
	 * Get downtime events within a window.
	 *
	 * @param string $start Date.
	 * @param string $end   Date.
	 * @return array
	 */
	public static function get_events( $start, $end ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_uptime';
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE logged_at BETWEEN %s AND %s ORDER BY logged_at DESC",
				$start,
				$end
			),
			ARRAY_A
		);
	}

	/**
	 * Calculate uptime stats for a month.
	 *
	 * @param int    $year  Year.
	 * @param int    $month Month.
	 * @param string $start Date.
	 * @param string $end   Date.
	 * @return array
	 */
	public static function get_stats( $year, $month, $start, $end ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_uptime';

		$downtime_minutes = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(minutes),0) FROM {$table} WHERE event_type = 'down' AND logged_at BETWEEN %s AND %s",
				$start,
				$end
			)
		);

		$incidents = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE event_type = 'down' AND logged_at BETWEEN %s AND %s",
				$start,
				$end
			)
		);

		// Total minutes in the month (cap to "now" for the current month so the
		// percentage isn't diluted by future days).
		$days_in_month = (int) gmdate( 't', strtotime( $start ) );
		$month_start   = strtotime( $start );
		$month_end     = strtotime( $end );
		$now           = current_time( 'timestamp' );
		$effective_end = ( $now < $month_end ) ? $now : $month_end;
		$total_minutes = max( 1, (int) round( ( $effective_end - $month_start ) / 60 ) );

		$up_minutes = max( 0, $total_minutes - $downtime_minutes );
		$percent    = round( ( $up_minutes / $total_minutes ) * 100, 2 );
		if ( $percent > 100 ) {
			$percent = 100;
		}

		return array(
			'percent'          => $percent,
			'downtime_minutes' => $downtime_minutes,
			'incidents'        => $incidents,
			'total_minutes'    => $total_minutes,
			'monitoring'       => (bool) get_option( 'mrp_last_heartbeat', 0 ),
		);
	}

	/**
	 * Human-friendly minutes.
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	public static function humanize( $minutes ) {
		$minutes = (int) $minutes;
		if ( $minutes < 60 ) {
			return $minutes . 'm';
		}
		$hours = floor( $minutes / 60 );
		$mins  = $minutes % 60;
		if ( $hours < 24 ) {
			return $mins ? "{$hours}h {$mins}m" : "{$hours}h";
		}
		$days  = floor( $hours / 24 );
		$hours = $hours % 24;
		return "{$days}d {$hours}h";
	}
}
