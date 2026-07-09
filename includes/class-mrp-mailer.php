<?php
/**
 * Sends the report by email.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Mailer {

	/**
	 * Send the monthly report email.
	 *
	 * @param array  $data Collected data.
	 * @param string $html Rendered HTML.
	 * @return bool
	 */
	public function send( $data, $html ) {
		$settings   = wp_parse_args( get_option( 'mrp_settings', array() ), MRP_Activator::default_settings() );
		$recipients = array_filter( array_map( 'trim', explode( ',', $settings['recipients'] ) ) );

		if ( empty( $recipients ) ) {
			return false;
		}

		$subject = sprintf(
			/* translators: 1: site name, 2: period label */
			__( 'Maintenance Report for %1$s — %2$s', 'maintenance-report-pro' ),
			$data['site']['name'],
			$data['period']['label']
		);

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			sprintf( 'From: %s <%s>', $settings['company_name'], get_option( 'admin_email' ) ),
		);

		$sent = wp_mail( $recipients, $subject, $html, $headers );

		// Record that we sent it (so the dashboard can show last-sent).
		update_option(
			'mrp_last_sent',
			array(
				'period' => $data['period']['label'],
				'time'   => current_time( 'mysql' ),
				'to'     => implode( ', ', $recipients ),
				'ok'     => $sent,
			),
			false
		);

		return $sent;
	}
}
