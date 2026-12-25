<?php
/**
 * Records WordPress core / plugin / theme update history (from -> to versions).
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Update_Tracker {

	/**
	 * Cache of versions captured *before* an upgrade runs.
	 *
	 * @var array
	 */
	protected $pre_versions = array();

	/**
	 * Core version this request started with. Core updates never fire
	 * "upgrader_pre_install", so it has to be remembered up front.
	 *
	 * @var string
	 */
	protected $core_version = '';

	/**
	 * Register hooks.
	 */
	public function init() {
		$this->core_version = isset( $GLOBALS['wp_version'] ) ? $GLOBALS['wp_version'] : '';

		// Capture versions before an upgrade actually runs.
		add_filter( 'upgrader_pre_install', array( $this, 'capture_pre_versions' ), 10, 2 );
		// Record after the upgrade completes (covers single + bulk, plugin/theme/core).
		add_action( 'upgrader_process_complete', array( $this, 'record_update' ), 10, 2 );
	}

	/**
	 * Before installing, snapshot the currently-installed versions.
	 *
	 * @param bool|WP_Error $response Install response (passed through).
	 * @param array         $hook_extra Context.
	 * @return mixed
	 */
	public function capture_pre_versions( $response, $hook_extra ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		// Snapshot all plugin versions.
		$plugins = get_plugins();
		foreach ( $plugins as $file => $data ) {
			$this->pre_versions[ 'plugin:' . $file ] = $data['Version'];
		}

		// Snapshot all theme versions.
		foreach ( wp_get_themes() as $slug => $theme ) {
			$this->pre_versions[ 'theme:' . $slug ] = $theme->get( 'Version' );
		}

		// Persist temporarily in case object is recreated mid-process.
		set_transient( 'mrp_pre_versions', $this->pre_versions, HOUR_IN_SECONDS );

		return $response;
	}

	/**
	 * After upgrade completes, work out from/to versions and store them.
	 *
	 * @param WP_Upgrader $upgrader  Upgrader instance.
	 * @param array       $hook_extra Context: type, action, plugins/themes.
	 */
	public function record_update( $upgrader, $hook_extra ) {
		$action = isset( $hook_extra['action'] ) ? $hook_extra['action'] : '';
		$type   = isset( $hook_extra['type'] ) ? $hook_extra['type'] : '';

		$pre = $this->pre_versions;
		if ( empty( $pre ) ) {
			$pre = (array) get_transient( 'mrp_pre_versions' );
		}

		// Uploading a ZIP over an existing plugin/theme is an "install", but it is
		// an update as far as the report is concerned.
		if ( 'install' === $action ) {
			if ( 'plugin' === $type && is_callable( array( $upgrader, 'plugin_info' ) ) ) {
				$item = $upgrader->plugin_info();
			} elseif ( 'theme' === $type && is_callable( array( $upgrader, 'theme_info' ) ) ) {
				$theme = $upgrader->theme_info();
				$item  = $theme ? $theme->get_stylesheet() : '';
			}
			if ( empty( $item ) || ! isset( $pre[ $type . ':' . $item ] ) ) {
				return; // Failed, or a brand new install.
			}
			$hook_extra[ $type ] = $item;
		} elseif ( 'update' !== $action ) {
			return;
		}

		switch ( $type ) {
			case 'plugin':
				$this->record_plugins( $hook_extra, $pre );
				break;
			case 'theme':
				$this->record_themes( $hook_extra, $pre );
				break;
			case 'core':
				$this->record_core();
				break;
		}

		delete_transient( 'mrp_pre_versions' );
	}

	/**
	 * Record plugin updates.
	 *
	 * @param array $hook_extra Context.
	 * @param array $pre        Pre-update versions.
	 */
	protected function record_plugins( $hook_extra, $pre ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();

		$files = array();
		if ( ! empty( $hook_extra['plugins'] ) ) {
			$files = (array) $hook_extra['plugins'];
		} elseif ( ! empty( $hook_extra['plugin'] ) ) {
			$files = array( $hook_extra['plugin'] );
		}

		foreach ( $files as $file ) {
			$name = isset( $all[ $file ]['Name'] ) ? $all[ $file ]['Name'] : $file;
			$to   = isset( $all[ $file ]['Version'] ) ? $all[ $file ]['Version'] : '';
			$from = isset( $pre[ 'plugin:' . $file ] ) ? $pre[ 'plugin:' . $file ] : '';

			if ( $from === $to ) {
				continue; // Nothing actually changed.
			}

			$this->insert( 'plugin', $name, $file, $from, $to );
		}
	}

	/**
	 * Record theme updates.
	 *
	 * @param array $hook_extra Context.
	 * @param array $pre        Pre-update versions.
	 */
	protected function record_themes( $hook_extra, $pre ) {
		$slugs = array();
		if ( ! empty( $hook_extra['themes'] ) ) {
			$slugs = (array) $hook_extra['themes'];
		} elseif ( ! empty( $hook_extra['theme'] ) ) {
			$slugs = array( $hook_extra['theme'] );
		}

		foreach ( $slugs as $slug ) {
			$theme = wp_get_theme( $slug );
			$name  = $theme->get( 'Name' ) ? $theme->get( 'Name' ) : $slug;
			$to    = $theme->get( 'Version' );
			$from  = isset( $pre[ 'theme:' . $slug ] ) ? $pre[ 'theme:' . $slug ] : '';

			if ( $from === $to ) {
				continue;
			}

			$this->insert( 'theme', $name, $slug, $from, $to );
		}
	}

	/**
	 * Record a WordPress core update.
	 */
	protected function record_core() {
		// Re-read fresh core version.
		require ABSPATH . WPINC . '/version.php'; // sets $wp_version.
		$to   = isset( $wp_version ) ? $wp_version : get_bloginfo( 'version' );
		$from = $this->core_version;

		if ( $from === $to || '' === $to ) {
			return;
		}

		$this->insert( 'core', 'WordPress', 'wordpress', $from, $to );
	}

	/**
	 * Insert an update history record.
	 *
	 * @param string $type Item type.
	 * @param string $name Display name.
	 * @param string $slug Slug/file.
	 * @param string $from From version.
	 * @param string $to   To version.
	 */
	protected function insert( $type, $name, $slug, $from, $to ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_updates';

		$wpdb->insert(
			$table,
			array(
				'item_type'    => $type,
				'item_name'    => $name,
				'item_slug'    => $slug,
				'version_from' => $from ? $from : '—',
				'version_to'   => $to,
				'updated_at'   => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Get recorded updates within a date window, optionally by type.
	 *
	 * @param string $start Date.
	 * @param string $end   Date.
	 * @param string $type  Optional: core|plugin|theme.
	 * @return array
	 */
	public static function get_between( $start, $end, $type = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'mrp_updates';

		if ( $type ) {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table} WHERE updated_at BETWEEN %s AND %s AND item_type = %s ORDER BY updated_at DESC",
				$start,
				$end,
				$type
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table} WHERE updated_at BETWEEN %s AND %s ORDER BY updated_at DESC",
				$start,
				$end
			);
		}

		return $wpdb->get_results( $sql, ARRAY_A );
	}
}
