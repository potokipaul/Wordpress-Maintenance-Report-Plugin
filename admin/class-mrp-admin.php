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
	 * Hook up admin actions.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// Action handlers (admin-post).
		add_action( 'admin_post_mrp_add_log', array( $this, 'handle_add_log' ) );
		add_action( 'admin_post_mrp_delete_log', array( $this, 'handle_delete_log' ) );
		add_action( 'admin_post_mrp_add_downtime', array( $this, 'handle_add_downtime' ) );
		add_action( 'admin_post_mrp_delete_downtime', array( $this, 'handle_delete_downtime' ) );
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
		$out = array();
		$out['company_name']  = sanitize_text_field( $input['company_name'] ?? '' );
		$out['client_name']   = sanitize_text_field( $input['client_name'] ?? '' );
		$out['logo_url']      = esc_url_raw( $input['logo_url'] ?? '' );
		$out['primary_color'] = sanitize_hex_color( $input['primary_color'] ?? '#2563eb' );
		$out['accent_color']  = sanitize_hex_color( $input['accent_color'] ?? '#10b981' );
		$out['footer_text']   = sanitize_textarea_field( $input['footer_text'] ?? '' );
		$out['recipients']    = sanitize_text_field( $input['recipients'] ?? '' );
		$out['send_day']      = sanitize_text_field( $input['send_day'] ?? 'last' );
		$out['send_hour']     = absint( $input['send_hour'] ?? 8 );
		$out['auto_email']    = isset( $input['auto_email'] ) ? 1 : 0;
		$out['track_logins']  = isset( $input['track_logins'] ) ? 1 : 0;
		return $out;
	}

	/**
	 * Enqueue admin CSS/JS (Chart.js only on our pages).
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'mrp-' ) ) {
			return;
		}
		wp_enqueue_style( 'mrp-admin', MRP_PLUGIN_URL . 'admin/css/admin.css', array(), MRP_VERSION );
		wp_enqueue_script( 'mrp-chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', array(), '4.4.1', true );
		wp_enqueue_script( 'mrp-admin', MRP_PLUGIN_URL . 'admin/js/admin.js', array( 'mrp-chartjs', 'jquery' ), MRP_VERSION, true );

		// Media uploader for logo selection.
		wp_enqueue_media();
	}

	/**
	 * Helper: collect data for the currently-selected month.
	 *
	 * @return array [ $data, $year, $month ]
	 */
	protected function selected_period_data() {
		$year  = isset( $_GET['mrp_year'] ) ? absint( $_GET['mrp_year'] ) : (int) current_time( 'Y' );
		$month = isset( $_GET['mrp_month'] ) ? absint( $_GET['mrp_month'] ) : (int) current_time( 'n' );
		$collector = new MRP_Data_Collector();
		return array( $collector->collect( $year, $month ), $year, $month );
	}

	/**
	 * Dashboard page.
	 */
	public function render_dashboard() {
		list( $data, $year, $month ) = $this->selected_period_data();
		$last_sent = get_option( 'mrp_last_sent' );
		include MRP_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	/**
	 * Logs page.
	 */
	public function render_logs() {
		$logs = MRP_Logger::get_recent( 100 );
		// Show downtime events for the current month on this screen.
		$start          = current_time( 'Y-m-01 00:00:00' );
		$end            = gmdate( 'Y-m-t 23:59:59', strtotime( $start ) );
		$uptime_events  = MRP_Uptime_Monitor::get_events( $start, $end );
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
			wp_die( 'Unauthorized' );
		}
		MRP_Logger::add(
			array(
				'log_type'    => sanitize_text_field( $_POST['log_type'] ?? 'note' ),
				'title'       => sanitize_text_field( $_POST['title'] ?? '' ),
				'description' => sanitize_textarea_field( $_POST['description'] ?? '' ),
				'severity'    => sanitize_text_field( $_POST['severity'] ?? 'info' ),
				'source'      => 'manual',
				'logged_at'   => ! empty( $_POST['logged_at'] ) ? sanitize_text_field( $_POST['logged_at'] ) . ' 12:00:00' : current_time( 'mysql' ),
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
			wp_die( 'Unauthorized' );
		}
		MRP_Logger::delete( $id );
		wp_safe_redirect( add_query_arg( array( 'page' => 'mrp-logs', 'mrp_msg' => 'log_deleted' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Add a manual downtime record.
	 */
	public function handle_add_downtime() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_add_downtime' ) ) {
			wp_die( 'Unauthorized' );
		}
		$minutes = absint( $_POST['minutes'] ?? 0 );
		$note    = sanitize_text_field( $_POST['note'] ?? 'Manual downtime entry' );
		$when    = ! empty( $_POST['logged_at'] ) ? sanitize_text_field( $_POST['logged_at'] ) . ' 12:00:00' : current_time( 'mysql' );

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
			wp_die( 'Unauthorized' );
		}
		MRP_Uptime_Monitor::delete( $id );
		wp_safe_redirect( add_query_arg( array( 'page' => 'mrp-logs', 'mrp_msg' => 'downtime_deleted' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Manually reset the uptime heartbeat baseline.
	 */
	public function handle_reset_heartbeat() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'mrp_reset_heartbeat' ) ) {
			wp_die( 'Unauthorized' );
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
			wp_die( 'Unauthorized' );
		}
		$year  = absint( $_POST['mrp_year'] ?? current_time( 'Y' ) );
		$month = absint( $_POST['mrp_month'] ?? current_time( 'n' ) );

		$collector = new MRP_Data_Collector();
		$data      = $collector->collect( $year, $month );
		$report    = new MRP_Report();
		$html      = $report->render( $data );
		$mailer    = new MRP_Mailer();
		$ok        = $mailer->send( $data, $html );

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
			wp_die( 'Unauthorized' );
		}
		$year  = absint( $_GET['mrp_year'] ?? current_time( 'Y' ) );
		$month = absint( $_GET['mrp_month'] ?? current_time( 'n' ) );

		$collector = new MRP_Data_Collector();
		$data      = $collector->collect( $year, $month );
		$report    = new MRP_Report();

		// Add a small print toolbar at the top, then the report.
		$print_bar = '<div style="text-align:center;padding:16px;background:#0f172a;" class="mrp-no-print">
			<button onclick="window.print()" style="background:#2563eb;color:#fff;border:0;padding:10px 24px;border-radius:8px;font-size:14px;font-weight:700;cursor:pointer;">🖨 Print / Save as PDF</button>
		</div>
		<style>@media print{.mrp-no-print{display:none!important;}}</style>';

		echo $print_bar; // phpcs:ignore
		echo $report->render( $data ); // phpcs:ignore
		exit;
	}
}
