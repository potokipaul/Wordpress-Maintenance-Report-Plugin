<?php
/**
 * Handles reading & writing maintenance log entries.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Logger {

	/**
	 * Allowed log types.
	 *
	 * @return array
	 */
	public static function types() {
		return array(
			'security_fix'  => __( 'Security Fix', 'maintenance-report-pro' ),
			'bruteforce'    => __( 'Brute-force Blocked', 'maintenance-report-pro' ),
			'malware'       => __( 'Malware Removed', 'maintenance-report-pro' ),
			'backup'        => __( 'Backup Performed', 'maintenance-report-pro' ),
			'optimization'  => __( 'Performance / Optimization', 'maintenance-report-pro' ),
			'uptime'        => __( 'Uptime / Downtime', 'maintenance-report-pro' ),
			'note'          => __( 'General Note', 'maintenance-report-pro' ),
		);
	}

	/**
	 * Severity levels.
	 *
	 * @return array
	 */
	public static function severities() {
		return array(
			'info'     => __( 'Info', 'maintenance-report-pro' ),
			'low'      => __( 'Low', 'maintenance-report-pro' ),
			'medium'   => __( 'Medium', 'maintenance-report-pro' ),
			'high'     => __( 'High', 'maintenance-report-pro' ),
			'critical' => __( 'Critical', 'maintenance-report-pro' ),
		);
	}

	/**
	 * Insert a log entry.
	 *
	 * @param array $args Log data.
	 * @return int|false Insert ID or false.
	 */
	public static function add( $args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_logs';

		$defaults = array(
			'log_type'    => 'note',
			'title'       => '',
			'description' => '',
			'severity'    => 'info',
			'source'      => 'manual',
			'meta'        => '',
			'logged_at'   => current_time( 'mysql' ),
		);
		$data = wp_parse_args( $args, $defaults );

		if ( is_array( $data['meta'] ) ) {
			$data['meta'] = wp_json_encode( $data['meta'] );
		}

		$inserted = $wpdb->insert(
			$table,
			array(
				'log_type'    => sanitize_text_field( $data['log_type'] ),
				'title'       => sanitize_text_field( $data['title'] ),
				'description' => sanitize_textarea_field( $data['description'] ),
				'severity'    => sanitize_text_field( $data['severity'] ),
				'source'      => sanitize_text_field( $data['source'] ),
				'meta'        => $data['meta'],
				'logged_at'   => $data['logged_at'],
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $inserted ? $wpdb->insert_id : false;
	}

	/**
	 * Delete a log entry.
	 *
	 * @param int $id Log ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_logs';
		return (bool) $wpdb->delete( $table, array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/**
	 * Get logs between two dates.
	 *
	 * @param string $start Y-m-d H:i:s.
	 * @param string $end   Y-m-d H:i:s.
	 * @param string $type  Optional log type filter.
	 * @return array
	 */
	public static function get_between( $start, $end, $type = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_logs';

		if ( $type ) {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table} WHERE logged_at BETWEEN %s AND %s AND log_type = %s ORDER BY logged_at DESC",
				$start,
				$end,
				$type
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table} WHERE logged_at BETWEEN %s AND %s ORDER BY logged_at DESC",
				$start,
				$end
			);
		}

		return $wpdb->get_results( $sql, ARRAY_A );
	}

	/**
	 * Get the most recent logs (for dashboard listing).
	 *
	 * @param int $limit Number of rows.
	 * @return array
	 */
	public static function get_recent( $limit = 50 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_logs';
		$sql   = $wpdb->prepare( "SELECT * FROM {$table} ORDER BY logged_at DESC LIMIT %d", $limit );
		return $wpdb->get_results( $sql, ARRAY_A );
	}

	/**
	 * Count logs grouped by type within a window.
	 *
	 * @param string $start Date.
	 * @param string $end   Date.
	 * @return array type => count
	 */
	public static function count_by_type( $start, $end ) {
		global $wpdb;
		$table   = $wpdb->prefix . 'mrp_logs';
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT log_type, COUNT(*) AS total FROM {$table} WHERE logged_at BETWEEN %s AND %s GROUP BY log_type",
				$start,
				$end
			),
			ARRAY_A
		);

		$counts = array();
		foreach ( $results as $row ) {
			$counts[ $row['log_type'] ] = (int) $row['total'];
		}
		return $counts;
	}
}
