<?php
/**
 * Uptime self-monitoring via a cron heartbeat + manual downtime logging.
 *
 * How it works:
 *  - A WP-cron event ("mrp_heartbeat") runs every 5 minutes and stores the
 *    timestamp of the last successful run.
 *  - WP-cron only runs when the site has visitors, so on its own a gap between
 *    heartbeats may simply mean "no traffic". Gaps are therefore only counted as
 *    downtime when the "server_cron" setting says a real cron job is running.
 *  - Admins can also log downtime manually (e.g. host maintenance).
 *  - Uptime % = (monitored minutes - downtime minutes) / monitored minutes. When
 *    nothing was measured or logged it is 100%.
 *
 * Note: a full-server outage can't be self-detected in real time (WP isn't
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
	 */
	const DOWNTIME_THRESHOLD = 1800; // 30 minutes.

	/**
	 * Register hooks.
	 */
	public function init() {
		// Custom 5-minute schedule.
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedule' ) );
		add_action( 'mrp_heartbeat', array( $this, 'heartbeat' ) );
	}

	/**
	 * Add a 5-minute cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public static function add_schedule( $schedules ) {
		if ( ! isset( $schedules['mrp_five_minutes'] ) ) {
			$schedules['mrp_five_minutes'] = array(
				'interval' => self::INTERVAL,
				'display'  => __( 'Every 5 Minutes (Maintenance Report)', 'maintenance-report-pro' ),
			);
		}
		return $schedules;
	}

	/**
	 * Whether heartbeat gaps can be trusted to mean downtime.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = wp_parse_args( get_option( 'mrp_settings', array() ), MRP_Activator::default_settings() );
		return ! empty( $settings['server_cron'] );
	}

	/**
	 * Heartbeat handler: detect gaps and record downtime.
	 */
	public function heartbeat() {
		$now  = time();
		$last = (int) get_option( 'mrp_last_heartbeat', 0 );

		if ( ! self::is_enabled() ) {
			delete_option( 'mrp_monitoring_since' );
		} elseif ( ! $last || ! get_option( 'mrp_monitoring_since' ) ) {
			// Monitoring has just been switched on: start measuring from here.
			update_option( 'mrp_monitoring_since', $now, false );
		} elseif ( $now - $last > self::DOWNTIME_THRESHOLD ) {
			$this->record_gap( $last, $now );
		}

		update_option( 'mrp_last_heartbeat', $now, false );
	}

	/**
	 * Store a heartbeat gap as downtime, split at month boundaries so each month's
	 * report only counts its own share.
	 *
	 * @param int $from Unix timestamp.
	 * @param int $to   Unix timestamp.
	 */
	protected function record_gap( $from, $to ) {
		while ( $from < $to ) {
			$next_month = ( new DateTimeImmutable( '@' . $from ) )
				->setTimezone( wp_timezone() )
				->modify( 'first day of next month' )
				->setTime( 0, 0 )
				->getTimestamp();
			$until      = min( $to, $next_month );
			$minutes    = (int) round( ( $until - $from ) / 60 );

			if ( $minutes > 0 ) {
				$this->log_event(
					'down',
					/* translators: %d: minutes */
					sprintf( __( 'No heartbeat for about %d minutes. The site or its cron job was unreachable.', 'maintenance-report-pro' ), $minutes ),
					$minutes,
					wp_date( 'Y-m-d H:i:s', $from )
				);
			}
			$from = $until;
		}
	}

	/**
	 * Manually reset the heartbeat baseline (e.g. from settings).
	 */
	public static function reset_heartbeat() {
		update_option( 'mrp_last_heartbeat', time(), false );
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
				'note'       => mb_substr( sanitize_text_field( $note ), 0, 255 ),
				'minutes'    => min( 527040, absint( $minutes ) ), // At most a year.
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
	 * Delete several uptime events at once.
	 *
	 * @param int[] $ids IDs.
	 * @return int Number of events deleted.
	 */
	public static function delete_many( $ids ) {
		global $wpdb;
		$ids = array_unique( array_filter( array_map( 'absint', (array) $ids ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$table        = $wpdb->prefix . 'mrp_uptime';
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", array_values( $ids ) ) );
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

		$tz          = wp_timezone();
		$month_start = ( new DateTimeImmutable( $start, $tz ) )->getTimestamp();
		$month_end   = ( new DateTimeImmutable( $end, $tz ) )->getTimestamp();
		$until       = min( time(), $month_end );

		// Was the heartbeat measuring during any part of this month?
		$since    = (int) get_option( 'mrp_monitoring_since', 0 );
		$measured = self::is_enabled() && $since > 0 && $since < $until;

		$percent = 100;
		if ( $measured || $incidents > 0 ) {
			$from = $month_start;
			if ( $measured ) {
				// Only count time we actually monitored, stretched back to include
				// any downtime logged by hand before monitoring began.
				$from  = max( $month_start, $since );
				$first = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT MIN(logged_at) FROM {$table} WHERE event_type = 'down' AND logged_at BETWEEN %s AND %s",
						$start,
						$end
					)
				);
				if ( $first ) {
					$from = min( $from, ( new DateTimeImmutable( $first, $tz ) )->getTimestamp() );
				}
			}
			$total_minutes = max( 1, (int) round( ( $until - $from ) / 60 ) );
			$up_minutes    = max( 0, $total_minutes - $downtime_minutes );
			$percent       = round( ( $up_minutes / $total_minutes ) * 100, 2 );
		}

		return array(
			'percent'          => $percent,
			'downtime_minutes' => $downtime_minutes,
			'incidents'        => $incidents,
			'monitoring'       => $measured,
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
