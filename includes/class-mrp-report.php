<?php
/**
 * Renders the maintenance report HTML from collected data.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Report {

	/**
	 * Settings.
	 *
	 * @var array
	 */
	protected $settings;

	public function __construct() {
		$this->settings = wp_parse_args( get_option( 'mrp_settings', array() ), MRP_Activator::default_settings() );
	}

	/**
	 * Render full report HTML.
	 *
	 * @param array $data Collected data.
	 * @return string
	 */
	public function render( $data ) {
		$s       = $this->settings;
		$primary = $s['primary_color'];

		ob_start();
		include MRP_PLUGIN_DIR . 'templates/report-template.php';
		// Indentation is wasted bytes, and Gmail cuts off messages over 102 KB.
		return preg_replace( '/>\s+</', '> <', ob_get_clean() );
	}

	/**
	 * Accessor for templates.
	 *
	 * @return array
	 */
	public function get_settings() {
		return $this->settings;
	}
}
