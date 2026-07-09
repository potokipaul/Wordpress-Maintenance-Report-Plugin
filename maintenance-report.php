<?php
/**
 * Plugin Name:       Maintenance Report by Potoki Paul
 * Plugin URI:        https://potokipaul.com/
 * Description:        Generates beautiful monthly website maintenance reports (WordPress/theme/plugin update history, content created, uptime, security activity) with charts, full branding, scheduled email delivery and PDF export.
 * Version:           1.1.1
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            Potoki Paul
 * Author URI:        https://potokipaul.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       maintenance-report-pro
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'MRP_VERSION', '1.1.1' );
define( 'MRP_PLUGIN_FILE', __FILE__ );
define( 'MRP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MRP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MRP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Load all dependencies.
 */
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-activator.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-logger.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-data-collector.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-charts.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-report.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-mailer.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-security-monitor.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-update-tracker.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-uptime-monitor.php';
require_once MRP_PLUGIN_DIR . 'admin/class-mrp-admin.php';
require_once MRP_PLUGIN_DIR . 'includes/class-mrp-plugin.php';

/**
 * Activation / Deactivation hooks.
 */
register_activation_hook( __FILE__, array( 'MRP_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MRP_Activator', 'deactivate' ) );

/**
 * Boot the plugin.
 */
function mrp_run_plugin() {
	$plugin = new MRP_Plugin();
	$plugin->run();
}
add_action( 'plugins_loaded', 'mrp_run_plugin' );

/**
 * Add a Settings shortcut on the plugins list.
 *
 * @param array $links Action links.
 * @return array
 */
function mrp_plugin_action_links( $links ) {
	$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=mrp-settings' ) ) . '">' . esc_html__( 'Settings', 'maintenance-report-pro' ) . '</a>';
	array_unshift( $links, $settings );
	return $links;
}
add_filter( 'plugin_action_links_' . MRP_PLUGIN_BASENAME, 'mrp_plugin_action_links' );
