<?php
/**
 * Automatically monitors security-related events (failed logins / brute force).
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRP_Security_Monitor {

	/**
	 * Number of failed attempts from one IP that counts as a "brute-force" event.
	 */
	const BRUTEFORCE_THRESHOLD = 5;

	/**
	 * Window (seconds) to count attempts within.
	 */
	const WINDOW = 600; // 10 minutes.

	/**
	 * Most brute-force entries written per day. Anyone can trigger these without
	 * logging in, so a distributed attack must not be able to fill the database.
	 */
	const MAX_ENTRIES_PER_DAY = 200;

	/**
	 * Register hooks.
	 */
	public function init() {
		$settings = wp_parse_args( get_option( 'mrp_settings', array() ), MRP_Activator::default_settings() );
		if ( empty( $settings['track_logins'] ) ) {
			return;
		}
		// Fires for any failed login (wrong username OR wrong password).
		add_action( 'wp_login_failed', array( $this, 'handle_failed_login' ), 10, 2 );
	}

	/**
	 * Record failed logins and create a brute-force log entry when threshold is hit.
	 *
	 * Fires for ANY failed login attempt — whether the username/email does not
	 * exist or the password is incorrect.
	 *
	 * @param string         $username Attempted username/email.
	 * @param WP_Error|null  $error    Optional error object (since WP 5.4).
	 */
	public function handle_failed_login( $username, $error = null ) {
		$ip       = $this->get_ip();
		$username = $this->clean_username( $username );
		$hash     = md5( $this->network_of( $ip ) );
		$attempts = $this->count_attempt( 'mrp_fail_' . $hash );

		// Determine the reason (incorrect username/email vs incorrect password).
		$reason = 'failed';
		if ( is_wp_error( $error ) ) {
			$code = $error->get_error_code();
			if ( in_array( $code, array( 'incorrect_password' ), true ) ) {
				$reason = 'wrong_password';
			} elseif ( in_array( $code, array( 'invalid_username', 'invalid_email', 'invalidcombo' ), true ) ) {
				$reason = 'wrong_username';
			}
		}

		// Track total failed logins for the month using LOCAL time (matches
		// the slug used everywhere else, e.g. current_time('Y_m')).
		$month_slug = current_time( 'Y_m' );
		$month_key  = 'mrp_failed_logins_' . $month_slug;
		$this->increment_option( $month_key );

		// Optional per-reason breakdown counters.
		$reason_key = 'mrp_failed_' . $reason . '_' . $month_slug;
		$this->increment_option( $reason_key );

		if ( $attempts < self::BRUTEFORCE_THRESHOLD ) {
			return;
		}

		// One entry per attack: the flag lives for as long as attempts keep coming.
		// Simultaneous requests can jump past the threshold, so don't test for "=".
		$flag   = 'mrp_flagged_' . $hash;
		$logged = get_transient( $flag );
		set_transient( $flag, 1, self::WINDOW );

		$today = $logged ? 0 : MRP_Logger::count_auto_since( 'bruteforce', current_time( 'Y-m-d 00:00:00' ) );
		if ( ! $logged && $today < self::MAX_ENTRIES_PER_DAY ) {
			$is_last = self::MAX_ENTRIES_PER_DAY - 1 === $today;
			MRP_Logger::add(
				array(
					'log_type'    => 'bruteforce',
					'title'       => sprintf( 'Brute-force attempt detected from %s', $ip ),
					'description' => sprintf(
						'%d failed login attempts detected within %d minutes (last username tried: "%s"). Flagged automatically.',
						$attempts,
						self::WINDOW / 60,
						$username
					) . ( $is_last ? ' Daily limit reached: further attacks today only count towards failed logins.' : '' ),
					'severity'    => 'high',
					'source'      => 'auto',
					'meta'        => array(
						'ip'       => $ip,
						'username' => $username,
						'attempts' => $attempts,
					),
				)
			);
		}
	}

	/**
	 * Make an attempted username safe to store. It is attacker-controlled, and one
	 * that is too long would make the insert fail and keep the attack out of the log.
	 *
	 * @param mixed $username Attempted username/email.
	 * @return string
	 */
	protected function clean_username( $username ) {
		return is_string( $username ) ? substr( sanitize_user( substr( $username, 0, 200 ), true ), 0, 60 ) : '';
	}

	/**
	 * What attempts are counted against: the address itself for IPv4, the /64 for
	 * IPv6, because a single IPv6 customer can switch between all addresses in it.
	 *
	 * @param string $ip IP address.
	 * @return string
	 */
	protected function network_of( $ip ) {
		$bin = @inet_pton( $ip );
		if ( false === $bin || 16 !== strlen( $bin ) ) {
			return $ip;
		}
		// IPv4 written as IPv6 (::ffff:1.2.3.4) is still a single IPv4 address.
		if ( str_repeat( "\0", 10 ) . "\xff\xff" === substr( $bin, 0, 12 ) ) {
			return inet_ntop( substr( $bin, 12 ) );
		}
		return inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
	}

	/**
	 * Add one to a transient counter and restart its expiry. The increment is
	 * atomic, so parallel login attempts can't overwrite each other's count.
	 *
	 * @param string $key Transient name.
	 * @return int New count.
	 */
	protected function count_attempt( $key ) {
		if ( wp_using_ext_object_cache() ) {
			// Only one of several simultaneous first attempts can add the counter.
			if ( wp_cache_add( $key, 1, 'transient', self::WINDOW ) ) {
				return 1;
			}
			$count = max( 1, (int) wp_cache_incr( $key, 1, 'transient' ) );
			set_transient( $key, $count, self::WINDOW );
			return $count;
		}
		get_transient( $key ); // Clears the counter if it has expired.
		$this->increment_option( '_transient_' . $key );
		update_option( '_transient_timeout_' . $key, time() + self::WINDOW, false );
		return (int) get_option( '_transient_' . $key );
	}

	/**
	 * Atomically add one to a numeric option, creating it if needed.
	 *
	 * @param string $name Option name.
	 */
	protected function increment_option( $name ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no')
				ON DUPLICATE KEY UPDATE option_value = option_value + 1",
				$name
			)
		);

		// The query went around the options API, so drop what it has cached.
		wp_cache_delete( $name, 'options' );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ $name ] ) ) {
			unset( $notoptions[ $name ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}
	}

	/**
	 * Cloudflare's published edge IP ranges (IPv4 + IPv6), used to verify that a
	 * CF-Connecting-IP header actually came through Cloudflare before trusting it.
	 * Source: https://www.cloudflare.com/ips/
	 *
	 * @return array
	 */
	protected function cloudflare_ranges() {
		return array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
			'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
			'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
			'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		);
	}

	/**
	 * Check whether an IP falls within a CIDR range (IPv4 or IPv6).
	 *
	 * @param string $ip   IP to check.
	 * @param string $cidr CIDR range, e.g. "162.158.0.0/15".
	 * @return bool
	 */
	protected function ip_in_range( $ip, $cidr ) {
		list( $subnet, $bits ) = array_pad( explode( '/', $cidr ), 2, 32 );
		$bits = (int) $bits;

		$ip_bin     = @inet_pton( $ip );
		$subnet_bin = @inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}

		$bytes     = intdiv( $bits, 8 );
		$remainder = $bits % 8;

		if ( $bytes && substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}
		if ( $remainder ) {
			$mask = chr( ( 0xFF << ( 8 - $remainder ) ) & 0xFF );
			if ( ( $ip_bin[ $bytes ] & $mask ) !== ( $subnet_bin[ $bytes ] & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Best-effort client IP detection.
	 *
	 * Only trusts the CF-Connecting-IP header when the direct connection
	 * (REMOTE_ADDR) actually originates from a Cloudflare edge IP — otherwise
	 * anyone could spoof that header on a direct request to defeat per-IP
	 * brute-force counting entirely. X-Forwarded-For is not trusted at all
	 * since it's trivially spoofable without a verified proxy chain.
	 *
	 * @return string
	 */
	protected function get_ip() {
		$remote = ! empty( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		if ( $remote && filter_var( $remote, FILTER_VALIDATE_IP ) && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			foreach ( $this->cloudflare_ranges() as $range ) {
				if ( $this->ip_in_range( $remote, $range ) ) {
					$cf_ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
					if ( filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
						return $cf_ip;
					}
					break;
				}
			}
		}

		return $remote && filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : 'unknown';
	}

	/**
	 * Get total failed login count for a given month string (Y_m).
	 *
	 * @param string $month_slug e.g. 2026_05.
	 * @return int
	 */
	public static function get_failed_login_count( $month_slug ) {
		return (int) get_option( 'mrp_failed_logins_' . $month_slug, 0 );
	}
}
