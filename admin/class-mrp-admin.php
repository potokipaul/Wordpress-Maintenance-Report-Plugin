<?php
/**
 * Admin area: menus, settings, manual logs, preview, PDF, actions.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Admin {

	/**
	 * Log entries shown per page.
	 */
	const LOGS_PER_PAGE = 50;

	/**
	 * Hook up admin actions.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Action handlers (admin-post).
		add_action( 'admin_post_mrp_add_log', array( $this, 'handle_add_log' ) );
		add_action( 'admin_post_mrp_delete_log', array( $this, 'handle_delete_log' ) );
		add_action( 'admin_post_mrp_bulk_delete_logs', array( $this, 'handle_bulk_delete_logs' ) );
		add_action( 'admin_post_mrp_add_downtime', array( $this, 'handle_add_downtime' ) );
		add_action( 'admin_post_mrp_delete_downtime', array( $this, 'handle_delete_downtime' ) );
		add_action( 'admin_post_mrp_bulk_delete_downtime', array( $this, 'handle_bulk_delete_downtime' ) );
		add_action( 'admin_post_mrp_send_test', array( $this, 'handle_send_test' ) );
		add_action( 'admin_post_mrp_view_report', array( $this, 'handle_view_report' ) );
		add_action( 'admin_post_mrp_reset_heartbeat', array( $this, 'handle_reset_heartbeat' ) );
	}

	/**
	 * Admin menu + submenus.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Maintenance Report', 'maintenance-report-pro' ),
			__( 'Maint. Report', 'maintenance-report-pro' ),
			'manage_options',
			'mrp-dashboard',
			array( $this, 'render_dashboard' ),
			'dashicons-chart-area',
			81
		);
		add_submenu_page( 'mrp-dashboard', __( 'Dashboard', 'maintenance-report-pro' ), __( 'Dashboard', 'maintenance-report-pro' ), 'manage_options', 'mrp-dashboard', array( $this, 'render_dashboard' ) );
		add_submenu_page( 'mrp-dashboard', __( 'Maintenance Log', 'maintenance-report-pro' ), __( 'Maintenance Log', 'maintenance-report-pro' ), 'manage_options', 'mrp-logs', array( $this, 'render_logs' ) );
		add_submenu_page( 'mrp-dashboard', __( 'Settings', 'maintenance-report-pro' ), __( 'Settings', 'maintenance-report-pro' ), 'manage_options', 'mrp-settings', array( $this, 'render_settings' ) );
	}

	/**
	 * Register the settings group.
	 */
	public function register_settings() {
		register_setting( 'mrp_settings_group', 'mrp_settings', array( $this, 'sanitize_settings' ) );
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param array $input Raw.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$input    = is_array( $input ) ? array_filter( $input, 'is_scalar' ) : array();
		$out      = array();
		$send_day = $input['send_day'] ?? 'last';
		$out['company_name']  = sanitize_text_field( $input['company_name'] ?? '' );
		$out['client_name']   = sanitize_text_field( $input['client_name'] ?? '' );
		$out['logo_url']      = esc_url_raw( $input['logo_url'] ?? '' );
		$out['primary_color'] = sanitize_hex_color( $input['primary_color'] ?? '' ) ?: '#2563eb';
		$out['footer_text']   = sanitize_textarea_field( $input['footer_text'] ?? '' );
		$out['recipients']    = $this->sanitize_recipients( $input['recipients'] ?? '' );
		$out['send_day']      = is_numeric( $send_day ) ? max( 1, min( 28, (int) $send_day ) ) : 'last';
		$out['send_hour']     = min( 23, absint( $input['send_hour'] ?? 8 ) );
		$out['auto_email']    = empty( $input['auto_email'] ) ? 0 : 1;
		$out['track_logins']  = empty( $input['track_logins'] ) ? 0 : 1;
		$out['server_cron']   = empty( $input['server_cron'] ) ? 0 : 1;
		$out['delete_data']   = empty( $input['delete_data'] ) ? 0 : 1;
		return $out;
	}

	/**
	 * Keep only valid addresses, and say which ones were dropped.
	 *
	 * @param string $value Comma-separated addresses.
	 * @return string
	 */
	protected function sanitize_recipients( $value ) {
		$all   = array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $value ) ) ) );
		$valid = array_filter( $all, 'is_email' );
		$bad   = array_diff( $all, $valid );
		if ( $bad ) {
			add_settings_error(
				'mrp_settings',
				'mrp_bad_recipients',
				/* translators: %s: rejected addresses */
				esc_html( sprintf( __( 'These recipients are not valid email addresses and were removed: %s', 'maintenance-report-pro' ), implode( ', ', $bad ) ) )
			);
		}
		return implode( ', ', array_unique( $valid ) );
	}

	/**
	 * Enqueue admin CSS/JS (only on our pages).
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'mrp-' ) ) {
			return;
		}
		// The file time makes browsers fetch a changed file even when the version is the same.
		wp_enqueue_style( 'mrp-admin', MRP_PLUGIN_URL . 'admin/css/admin.css', array(), MRP_VERSION . '.' . filemtime( MRP_PLUGIN_DIR . 'admin/css/admin.css' ) );
		wp_enqueue_script( 'mrp-admin', MRP_PLUGIN_URL . 'admin/js/admin.js', array( 'jquery' ), MRP_VERSION . '.' . filemtime( MRP_PLUGIN_DIR . 'admin/js/admin.js' ), true );

		// Media uploader for logo selection.
		if ( false !== strpos( $hook, 'mrp-settings' ) ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Helper: collect data for the currently-selected month.
	 *
	 * @return array [ $data, $year, $month ]
	 */
	protected function selected_period_data() {
		list( $year, $month ) = $this->requested_period( $_GET );
		$collector = new MRP_Data_Collector();
		return array( $collector->collect( $year, $month ), $year, $month );
	}

	/**
	 * Dashboard page.
	 */
	public function render_dashboard() {
		list( $data, $year, $month ) = $this->selected_period_data();
		$last_sent = get_option( 'mrp_last_sent' );
		$settings  = wp_parse_args( get_option( 'mrp_settings', array() ), MRP_Activator::default_settings() );
		include MRP_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	/**
	 * Logs page.
	 */
	public function render_logs() {
		$total = MRP_Logger::count_all();
		$pages = max( 1, (int) ceil( $total / self::LOGS_PER_PAGE ) );
		$paged = max( 1, min( $pages, absint( $_GET['paged'] ?? 1 ) ) );
		$logs  = MRP_Logger::get_recent( self::LOGS_PER_PAGE, ( $paged - 1 ) * self::LOGS_PER_PAGE );
		// Show downtime events for the current month on this screen.
		$start         = current_time( 'Y-m-01 00:00:00' );
		$end           = gmdate( 'Y-m-t 23:59:59', strtotime( $start ) );
		$uptime_events = MRP_Uptime_Monitor::get_events( $start, $end );
		include MRP_PLUGIN_DIR . 'admin/views/logs.php';
	}

	/**
	 * Settings page.
	 */
	public function render_settings() {
		$settings = wp_parse_args( get_option( 'mrp_settings', array() ), MRP_Activator::default_settings() );
		include MRP_PLUGIN_DIR . 'admin/views/settings.php';
	}

	/* ------------------------------------------------------------------ */
	/* Action handlers                                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * Add a manual log entry.
	 */
	public function handle_add_log() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_add_log' ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		MRP_Logger::add(
			array(
				'log_type'    => $this->allowed_key( 'log_type', MRP_Logger::types(), 'note' ),
				'title'       => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
				'description' => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
				'severity'    => $this->allowed_key( 'severity', MRP_Logger::severities(), 'info' ),
				'source'      => 'manual',
				'logged_at'   => $this->posted_date(),
			)
		);
		wp_safe_redirect( add_query_arg( array( 'page' => 'mrp-logs', 'mrp_msg' => 'log_added' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete a log entry.
	 */
	public function handle_delete_log() {
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_delete_log_' . $id ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		MRP_Logger::delete( $id );
		wp_safe_redirect( add_query_arg( array( 'page' => 'mrp-logs', 'mrp_msg' => 'log_deleted' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete every log entry ticked in the list.
	 */
	public function handle_bulk_delete_logs() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_bulk_delete_logs' ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		$ids     = isset( $_POST['log_ids'] ) ? array_map( 'absint', (array) $_POST['log_ids'] ) : array();
		$deleted = MRP_Logger::delete_many( $ids );

		wp_safe_redirect( add_query_arg(
			array(
				'page'      => 'mrp-logs',
				'paged'     => max( 1, absint( $_POST['paged'] ?? 1 ) ),
				'mrp_msg'   => $deleted ? 'logs_deleted' : 'none_selected',
				'mrp_count' => $deleted,
			),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/**
	 * Read a posted value that must be one of a fixed set of keys.
	 *
	 * @param string $field   POST field.
	 * @param array  $allowed Allowed keys => labels.
	 * @param string $default Fallback.
	 * @return string
	 */
	protected function allowed_key( $field, $allowed, $default ) {
		$value = sanitize_key( $_POST[ $field ] ?? '' );
		return isset( $allowed[ $value ] ) ? $value : $default;
	}

	/**
	 * Read the posted "logged_at" date (Y-m-d), or now if missing or invalid.
	 *
	 * @return string MySQL datetime.
	 */
	protected function posted_date() {
		$parts = explode( '-', sanitize_text_field( wp_unslash( $_POST['logged_at'] ?? '' ) ) );
		if ( 3 === count( $parts ) && (int) $parts[0] >= 1970 && (int) $parts[0] <= 2100 && checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
			return sprintf( '%04d-%02d-%02d 12:00:00', $parts[0], $parts[1], $parts[2] );
		}
		return current_time( 'mysql' );
	}

	/**
	 * Read the requested month from the request, defaulting to the current one.
	 *
	 * @param array $request $_GET or $_POST.
	 * @return int[] [ year, month ]
	 */
	protected function requested_period( $request ) {
		if ( isset( $request['mrp_period'] ) && is_string( $request['mrp_period'] ) && preg_match( '/^(\d{4})-(\d{1,2})$/', $request['mrp_period'], $m ) ) {
			$year  = (int) $m[1];
			$month = (int) $m[2];
		} else {
			$year  = absint( $request['mrp_year'] ?? 0 );
			$month = absint( $request['mrp_month'] ?? 0 );
		}
		if ( $year < 2000 || $year > 2100 || $month < 1 || $month > 12 ) {
			return array( (int) current_time( 'Y' ), (int) current_time( 'n' ) );
		}
		return array( $year, $month );
	}

	/**
	 * Add a manual downtime record.
	 */
	public function handle_add_downtime() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_add_downtime' ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		$minutes = absint( $_POST['minutes'] ?? 0 );
		$note    = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );
		$note    = '' !== $note ? $note : __( 'Manual downtime entry', 'maintenance-report-pro' );
		$when    = $this->posted_date();

		$uptime = new MRP_Uptime_Monitor();
		$uptime->log_event( 'down', $note, $minutes, $when );

		wp_safe_redirect( add_query_arg( array( 'page' => 'mrp-logs', 'mrp_msg' => 'downtime_added' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete a downtime record.
	 */
	public function handle_delete_downtime() {
		$id = absint( $_GET['id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_delete_downtime_' . $id ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		MRP_Uptime_Monitor::delete( $id );
		wp_safe_redirect( add_query_arg( array( 'page' => 'mrp-logs', 'mrp_msg' => 'downtime_deleted' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete every downtime record ticked in the list.
	 */
	public function handle_bulk_delete_downtime() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_bulk_delete_downtime' ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		$ids     = isset( $_POST['downtime_ids'] ) ? array_map( 'absint', (array) $_POST['downtime_ids'] ) : array();
		$deleted = MRP_Uptime_Monitor::delete_many( $ids );

		wp_safe_redirect( add_query_arg(
			array(
				'page'      => 'mrp-logs',
				'mrp_msg'   => $deleted ? 'downtimes_deleted' : 'none_selected',
				'mrp_count' => $deleted,
			),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/**
	 * Manually reset the uptime heartbeat baseline.
	 */
	public function handle_reset_heartbeat() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_reset_heartbeat' ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		MRP_Uptime_Monitor::reset_heartbeat();
		wp_safe_redirect( add_query_arg( array( 'page' => 'mrp-settings', 'mrp_msg' => 'heartbeat_reset' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Send a test/real email of the current month report.
	 */
	public function handle_send_test() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_send_test' ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		list( $year, $month ) = $this->requested_period( $_POST );

		$plugin = new MRP_Plugin();
		$ok     = $plugin->send_report( $year, $month );

		wp_safe_redirect( add_query_arg(
			array( 'page' => 'mrp-dashboard', 'mrp_year' => $year, 'mrp_month' => $month, 'mrp_msg' => $ok ? 'sent' : 'send_failed' ),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/**
	 * Output the full report HTML in a standalone page (for viewing / printing to PDF).
	 */
	public function handle_view_report() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_view_report' ) ) {
			wp_die( 'Unauthorized', '', array( 'response' => 403 ) );
		}
		list( $year, $month ) = $this->requested_period( $_GET );

		$collector = new MRP_Data_Collector();
		$data      = $collector->collect( $year, $month );
		$report    = new MRP_Report();

		// Add a small print toolbar at the top of the report body.
		$print_bar = '<div style="text-align:center;padding:16px;background:#0f172a;" class="mrp-no-print">
			<button onclick="window.print()" style="background:#2563eb;color:#fff;border:0;padding:10px 24px;border-radius:8px;font-size:14px;font-weight:700;cursor:pointer;">Print / Save as PDF</button>
		</div>
		<style>@media print{.mrp-no-print{display:none!important;}}</style>';

		// Inside <body>: anything before the doctype would put browsers in quirks mode.
		$html = $report->render( $data );
		$pos  = strpos( $html, '>', strpos( $html, '<body' ) ) + 1;
		echo substr( $html, 0, $pos ) . $print_bar . substr( $html, $pos ); // phpcs:ignore
		exit;
	}
}
