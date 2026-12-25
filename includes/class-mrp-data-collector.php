<?php
/**
 * Collects all the data that goes into a report for a given month.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Data_Collector {

	/**
	 * Build the full data set for a month.
	 *
	 * @param int $year  Four digit year.
	 * @param int $month 1-12.
	 * @return array
	 */
	public function collect( $year, $month ) {
		$start = sprintf( '%04d-%02d-01 00:00:00', $year, $month );
		$end   = gmdate( 'Y-m-t 23:59:59', strtotime( $start ) );

		$status = $this->get_status( $year, $month );

		return array(
			'period'         => array(
				'year'       => $year,
				'month'      => $month,
				'month_name' => date_i18n( 'F', mktime( 0, 0, 0, $month, 1, $year ) ),
				'label'      => date_i18n( 'F Y', mktime( 0, 0, 0, $month, 1, $year ) ),
				'start'      => $start,
				'end'        => $end,
				'generated'  => current_time( 'mysql' ),
			),
			'site'           => array(
				'name' => get_bloginfo( 'name' ),
				'url'  => home_url(),
			),
			'status_as_of'   => $status['time'],
			'core'           => $status['core'] + $this->get_history( $start, $end, 'core' ),
			'plugin_updates' => $status['plugins'] + $this->get_history( $start, $end, 'plugin' ),
			'theme_updates'  => $status['themes'] + $this->get_history( $start, $end, 'theme' ),
			'content'        => $this->get_content_stats( $start, $end ),
			'security'       => $this->get_security_stats( $start, $end, $year, $month ),
			'uptime'         => MRP_Uptime_Monitor::get_stats( $year, $month, $start, $end ),
			'uptime_events'  => MRP_Uptime_Monitor::get_events( $start, $end ),
			'logs'           => MRP_Logger::get_between( $start, $end ),
			'health'         => $this->get_health_score( $status ),
		);
	}

	/**
	 * Versions and pending updates for a month. These only exist "right now", so
	 * past months use the last snapshot saved during that month. Months without a
	 * snapshot fall back to the live status; "time" says which date it describes.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @return array
	 */
	protected function get_status( $year, $month ) {
		$slug = sprintf( '%04d_%02d', $year, $month );
		if ( current_time( 'Y_m' ) !== $slug ) {
			$saved = get_option( 'mrp_status_' . $slug );
			if ( is_array( $saved ) && isset( $saved['time'], $saved['core'], $saved['plugins'], $saved['themes'] ) ) {
				return $saved;
			}
		}
		return $this->get_live_status();
	}

	/**
	 * Current versions and pending updates.
	 *
	 * @return array
	 */
	protected function get_live_status() {
		return array(
			'time'    => current_time( 'mysql' ),
			'core'    => $this->get_core_info(),
			'plugins' => $this->get_plugin_updates(),
			'themes'  => $this->get_theme_updates(),
		);
	}

	/**
	 * Remember the current status for this month's report (called hourly by cron).
	 */
	public function save_status_snapshot() {
		update_option( 'mrp_status_' . current_time( 'Y_m' ), $this->get_live_status(), false );
	}

	/**
	 * Updates actually performed during the period (from -> to history).
	 *
	 * @param string $start Period start.
	 * @param string $end   Period end.
	 * @param string $type  core|plugin|theme.
	 * @return array
	 */
	protected function get_history( $start, $end, $type ) {
		$history = MRP_Update_Tracker::get_between( $start, $end, $type );
		return array(
			'history'       => $history,
			'history_count' => count( $history ),
		);
	}

	/**
	 * WordPress core version + available updates.
	 *
	 * @return array
	 */
	protected function get_core_info() {
		global $wp_version;
		$update_available = false;
		$latest           = $wp_version;

		// Not loaded outside wp-admin, e.g. when cron builds the scheduled report.
		if ( ! function_exists( 'get_core_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}
		$updates = get_core_updates();
		if ( ! empty( $updates ) && isset( $updates[0]->response ) && 'upgrade' === $updates[0]->response ) {
			$update_available = true;
			$latest           = $updates[0]->current;
		}

		return array(
			'current'          => $wp_version,
			'latest'           => $latest,
			'update_available' => $update_available,
		);
	}

	/**
	 * Plugins: total, active, and those with updates available.
	 *
	 * @return array
	 */
	protected function get_plugin_updates() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins   = get_plugins();
		$active         = (array) get_option( 'active_plugins', array() );
		$update_plugins = get_site_transient( 'update_plugins' );

		$pending = array();
		if ( $update_plugins && ! empty( $update_plugins->response ) ) {
			foreach ( $update_plugins->response as $file => $info ) {
				$name = isset( $all_plugins[ $file ]['Name'] ) ? $all_plugins[ $file ]['Name'] : $file;
				$pending[] = array(
					'name'        => $name,
					'current'     => isset( $all_plugins[ $file ]['Version'] ) ? $all_plugins[ $file ]['Version'] : '?',
					'new_version' => isset( $info->new_version ) ? $info->new_version : '?',
				);
			}
		}

		return array(
			'total'           => count( $all_plugins ),
			'active'          => count( $active ),
			'pending_updates' => $pending,
			'pending_count'   => count( $pending ),
			'up_to_date'      => max( 0, count( $all_plugins ) - count( $pending ) ),
		);
	}

	/**
	 * Themes: total + updates available.
	 *
	 * @return array
	 */
	protected function get_theme_updates() {
		$all_themes    = wp_get_themes();
		$update_themes = get_site_transient( 'update_themes' );

		$pending = array();
		if ( $update_themes && ! empty( $update_themes->response ) ) {
			foreach ( $update_themes->response as $slug => $info ) {
				$theme   = wp_get_theme( $slug );
				$pending[] = array(
					'name'        => $theme->get( 'Name' ) ? $theme->get( 'Name' ) : $slug,
					'current'     => $theme->get( 'Version' ),
					'new_version' => isset( $info['new_version'] ) ? $info['new_version'] : '?',
				);
			}
		}

		return array(
			'total'           => count( $all_themes ),
			'active'          => wp_get_theme()->get( 'Name' ),
			'pending_updates' => $pending,
			'pending_count'   => count( $pending ),
			'up_to_date'      => max( 0, count( $all_themes ) - count( $pending ) ),
		);
	}

	/**
	 * Content published within the month: posts, pages, comments.
	 *
	 * @param string $start Date.
	 * @param string $end   Date.
	 * @return array
	 */
	protected function get_content_stats( $start, $end ) {
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$by_type    = array();
		$total      = 0;

		foreach ( $post_types as $pt ) {
			if ( 'attachment' === $pt->name ) {
				continue;
			}
			$query = new WP_Query(
				array(
					'post_type'      => $pt->name,
					'post_status'    => 'publish',
					'date_query'     => array(
						array(
							'after'     => $start,
							'before'    => $end,
							'inclusive' => true,
						),
					),
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => false,
				)
			);
			if ( $query->found_posts > 0 ) {
				$by_type[ $pt->name ] = array(
					'label' => $pt->labels->name,
					'count' => (int) $query->found_posts,
				);
				$total += (int) $query->found_posts;
			}
		}

		// Comments within window.
		$comment_count = get_comments(
			array(
				'date_query' => array(
					array(
						'after'     => $start,
						'before'    => $end,
						'inclusive' => true,
					),
				),
				'count'      => true,
			)
		);

		// Media uploads within window.
		$media_query = new WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'date_query'     => array(
					array(
						'after'     => $start,
						'before'    => $end,
						'inclusive' => true,
					),
				),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		return array(
			'by_type'  => $by_type,
			'total'    => $total,
			'comments' => (int) $comment_count,
			'media'    => (int) $media_query->found_posts,
		);
	}

	/**
	 * Security stats: counts of each log type + failed logins.
	 *
	 * @param string $start Date.
	 * @param string $end   Date.
	 * @param int    $year  Year.
	 * @param int    $month Month.
	 * @return array
	 */
	protected function get_security_stats( $start, $end, $year, $month ) {
		$counts        = MRP_Logger::count_by_type( $start, $end );
		$month_slug    = sprintf( '%04d_%02d', $year, $month );
		$failed_logins = MRP_Security_Monitor::get_failed_login_count( $month_slug );

		return array(
			'bruteforce'   => isset( $counts['bruteforce'] ) ? $counts['bruteforce'] : 0,
			'security_fix' => isset( $counts['security_fix'] ) ? $counts['security_fix'] : 0,
			'malware'      => isset( $counts['malware'] ) ? $counts['malware'] : 0,
			'backup'       => isset( $counts['backup'] ) ? $counts['backup'] : 0,
			'failed_logins'=> $failed_logins,
			'all_counts'   => $counts,
		);
	}

	/**
	 * A simple computed "health score" out of 100.
	 *
	 * @param array $status Status from get_status().
	 * @return array
	 */
	protected function get_health_score( $status ) {
		$score   = 100;
		$reasons = array();

		$core = $status['core'];
		if ( $core['update_available'] ) {
			$score -= 15;
			$reasons[] = 'WordPress core update pending';
		}

		$plugins = $status['plugins'];
		if ( $plugins['pending_count'] > 0 ) {
			$score -= min( 25, $plugins['pending_count'] * 5 );
			$reasons[] = $plugins['pending_count'] . ' plugin update(s) pending';
		}

		$themes = $status['themes'];
		if ( $themes['pending_count'] > 0 ) {
			$score -= min( 15, $themes['pending_count'] * 5 );
			$reasons[] = $themes['pending_count'] . ' theme update(s) pending';
		}

		$score = max( 0, $score );

		if ( $score >= 90 ) {
			$grade = 'Excellent';
		} elseif ( $score >= 75 ) {
			$grade = 'Good';
		} elseif ( $score >= 50 ) {
			$grade = 'Needs Attention';
		} else {
			$grade = 'Critical';
		}

		return array(
			'score'   => $score,
			'grade'   => $grade,
			'reasons' => $reasons,
		);
	}
}
