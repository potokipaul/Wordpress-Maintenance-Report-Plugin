<?php
/**
 * Settings view.
 *
 * @var array $settings
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$slot = MRP_Plugin::next_slot( $settings, new DateTimeImmutable( 'now', wp_timezone() ) );
$beat = (int) get_option( 'mrp_last_heartbeat', 0 );
$msg  = isset( $_GET['mrp_msg'] ) ? sanitize_text_field( $_GET['mrp_msg'] ) : '';
?>
<div class="wrap mrp-wrap">
	<h1 class="mrp-title">Settings</h1>
	<p class="mrp-sub">Branding, recipients and scheduling for your monthly maintenance report.</p>

	<?php if ( 'heartbeat_reset' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p>Uptime heartbeat baseline reset.</p></div>
	<?php endif; ?>

	<?php settings_errors(); ?>

	<form method="post" action="options.php">
		<?php settings_fields( 'mrp_settings_group' ); ?>

		<div class="mrp-cards-row">
			<div class="mrp-card">
				<h2>Branding</h2>

				<label class="mrp-field">
					<span>Company / Agency name</span>
					<input type="text" name="mrp_settings[company_name]" value="<?php echo esc_attr( $settings['company_name'] ); ?>">
				</label>

				<label class="mrp-field">
					<span>Client name (optional)</span>
					<input type="text" name="mrp_settings[client_name]" value="<?php echo esc_attr( $settings['client_name'] ); ?>" placeholder="Shown as 'Prepared for'">
				</label>

				<label class="mrp-field">
					<span>Logo URL</span>
					<span class="mrp-logo-row">
						<input type="text" id="mrp_logo_url" name="mrp_settings[logo_url]" value="<?php echo esc_attr( $settings['logo_url'] ); ?>" placeholder="https://...">
						<button type="button" class="button" id="mrp_upload_logo">Choose</button>
					</span>
				</label>

				<label class="mrp-field">
					<span>Primary color</span>
					<input type="color" name="mrp_settings[primary_color]" value="<?php echo esc_attr( $settings['primary_color'] ); ?>">
				</label>

				<label class="mrp-field">
					<span>Footer text</span>
					<textarea name="mrp_settings[footer_text]" rows="2"><?php echo esc_textarea( $settings['footer_text'] ); ?></textarea>
				</label>
			</div>

			<div class="mrp-card">
				<h2>Delivery &amp; Schedule</h2>

				<label class="mrp-field">
					<span>Recipient email(s)</span>
					<input type="text" name="mrp_settings[recipients]" value="<?php echo esc_attr( $settings['recipients'] ); ?>" placeholder="admin@site.com, client@site.com">
					<small class="mrp-hint">Comma-separated for multiple recipients.</small>
				</label>

				<label class="mrp-field">
					<span>Send on</span>
					<select name="mrp_settings[send_day]">
						<option value="last" <?php selected( $settings['send_day'], 'last' ); ?>>Last day of the month (covers that month)</option>
						<?php for ( $d = 1; $d <= 28; $d++ ) : ?>
							<option value="<?php echo $d; ?>" <?php selected( (string) $settings['send_day'], (string) $d ); ?>>Day <?php echo $d; ?> (covers the previous month)</option>
						<?php endfor; ?>
					</select>
				</label>

				<label class="mrp-field">
					<span>Send at</span>
					<select name="mrp_settings[send_hour]">
						<?php for ( $h = 0; $h <= 23; $h++ ) : ?>
							<option value="<?php echo $h; ?>" <?php selected( (int) $settings['send_hour'], $h ); ?>><?php echo esc_html( date_i18n( get_option( 'time_format' ), $h * HOUR_IN_SECONDS ) ); ?></option>
						<?php endfor; ?>
					</select>
					<small class="mrp-hint">Site time. A report sent on the last day only includes activity up to this hour; pick day 1 to cover the whole month.</small>
				</label>

				<label class="mrp-check">
					<input type="checkbox" name="mrp_settings[auto_email]" value="1" <?php checked( $settings['auto_email'], 1 ); ?>>
					Automatically email the report each month
				</label>

				<label class="mrp-check">
					<input type="checkbox" name="mrp_settings[track_logins]" value="1" <?php checked( $settings['track_logins'], 1 ); ?>>
					Auto-track failed logins &amp; brute-force attempts
				</label>

				<label class="mrp-check">
					<input type="checkbox" name="mrp_settings[server_cron]" value="1" <?php checked( $settings['server_cron'], 1 ); ?>>
					Measure uptime: my server runs a real cron job at least every 15 minutes
					<small class="mrp-hint">WordPress's built-in cron only runs when someone visits, so without a real cron job a quiet hour looks the same as an outage. Leave this off and uptime shows as 100%, less any downtime you log yourself.</small>
				</label>

				<label class="mrp-check">
					<input type="checkbox" name="mrp_settings[delete_data]" value="1" <?php checked( $settings['delete_data'], 1 ); ?>>
					Delete all data when the plugin is removed
					<small class="mrp-hint">Permanently erases the maintenance log, update history, uptime records and these settings when you delete the plugin. Leave this off if you update by deleting the plugin and uploading a new ZIP. Deactivating never deletes anything.</small>
				</label>

				<?php if ( ! empty( $settings['auto_email'] ) ) : ?>
					<p class="mrp-hint">Next report: <strong><?php echo esc_html( wp_date( 'M j, Y g:i a', $slot['due']->getTimestamp() ) ); ?></strong>, covering <?php echo esc_html( wp_date( 'F Y', $slot['period']->getTimestamp() ) ); ?>.</p>
				<?php endif; ?>
			</div>
		</div>

		<?php submit_button( 'Save Settings' ); ?>
	</form>

	<!-- Uptime heartbeat controls (separate form — not part of settings save) -->
	<div class="mrp-card" style="margin-top:8px;">
		<h2>Uptime Heartbeat</h2>
		<p class="mrp-hint" style="margin-bottom:12px;">
			Last heartbeat: <strong><?php echo esc_html( $beat ? wp_date( 'M j, Y g:i a', $beat ) : 'none yet' ); ?></strong>.
			Reset it after planned work, such as moving hosts, so that the gap isn't counted as downtime.
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mrp_reset_heartbeat' ); ?>
			<input type="hidden" name="action" value="mrp_reset_heartbeat">
			<button type="submit" class="button button-secondary">Reset heartbeat</button>
		</form>
	</div>
</div>
