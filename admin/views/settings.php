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

$next = wp_next_scheduled( 'mrp_daily_check' );
$msg  = isset( $_GET['mrp_msg'] ) ? sanitize_text_field( $_GET['mrp_msg'] ) : '';
?>
<div class="wrap mrp-wrap">
	<h1 class="mrp-title">⚙ Settings</h1>
	<p class="mrp-sub">Branding, recipients and scheduling for your monthly maintenance report.</p>

	<?php if ( 'heartbeat_reset' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p>✓ Uptime heartbeat baseline reset.</p></div>
	<?php endif; ?>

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

				<div class="mrp-color-row">
					<label class="mrp-field">
						<span>Primary color</span>
						<input type="color" name="mrp_settings[primary_color]" value="<?php echo esc_attr( $settings['primary_color'] ); ?>">
					</label>
					<label class="mrp-field">
						<span>Accent color</span>
						<input type="color" name="mrp_settings[accent_color]" value="<?php echo esc_attr( $settings['accent_color'] ); ?>">
					</label>
				</div>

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
						<option value="last" <?php selected( $settings['send_day'], 'last' ); ?>>Last day of the month</option>
						<?php for ( $d = 1; $d <= 28; $d++ ) : ?>
							<option value="<?php echo $d; ?>" <?php selected( (string) $settings['send_day'], (string) $d ); ?>>Day <?php echo $d; ?> of each month</option>
						<?php endfor; ?>
					</select>
				</label>

				<label class="mrp-check">
					<input type="checkbox" name="mrp_settings[auto_email]" value="1" <?php checked( $settings['auto_email'], 1 ); ?>>
					Automatically email the report each month
				</label>

				<label class="mrp-check">
					<input type="checkbox" name="mrp_settings[track_logins]" value="1" <?php checked( $settings['track_logins'], 1 ); ?>>
					Auto-track failed logins &amp; brute-force attempts
				</label>

				<?php if ( $next ) : ?>
					<p class="mrp-hint">⏱ Next scheduled check: <strong><?php echo esc_html( date_i18n( 'M j, Y g:i a', $next ) ); ?></strong></p>
				<?php endif; ?>
			</div>
		</div>

		<?php submit_button( 'Save Settings' ); ?>
	</form>

	<!-- Uptime heartbeat controls (separate form — not part of settings save) -->
	<div class="mrp-card" style="margin-top:8px;">
		<h2>Uptime Heartbeat</h2>
		<p class="mrp-hint" style="margin-bottom:12px;">
			Uptime is tracked by a 5-minute heartbeat and resets automatically at the start of each month.
			Use this if you want to reset the baseline now (e.g. after migrating hosts).
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mrp_reset_heartbeat' ); ?>
			<input type="hidden" name="action" value="mrp_reset_heartbeat">
			<button type="submit" class="button button-secondary">↻ Reset heartbeat now</button>
		</form>
	</div>
</div>
