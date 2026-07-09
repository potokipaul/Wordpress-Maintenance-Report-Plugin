<?php
/**
 * Report HTML template.
 *
 * Available variables (set in MRP_Report::render):
 *
 * @var array  $data    Collected report data.
 * @var array  $s       Settings.
 * @var string $primary Primary color.
 * @var string $accent  Accent color.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$period   = $data['period'];
$core     = $data['core'];
$plugins  = $data['plugin_updates'];
$themes   = $data['theme_updates'];
$content  = $data['content'];
$security = $data['security'];
$health   = $data['health'];
$logs     = $data['logs'];
$uptime   = isset( $data['uptime'] ) ? $data['uptime'] : array( 'percent' => 100, 'downtime_minutes' => 0, 'incidents' => 0, 'monitoring' => false );
$uptime_events = isset( $data['uptime_events'] ) ? $data['uptime_events'] : array();

// Health color.
$health_color = $health['score'] >= 90 ? $accent : ( $health['score'] >= 75 ? '#f59e0b' : '#ef4444' );

// Content chart data.
$content_chart = array();
foreach ( $content['by_type'] as $row ) {
	$content_chart[] = array( 'label' => $row['label'], 'value' => $row['count'] );
}
if ( $content['media'] > 0 ) {
	$content_chart[] = array( 'label' => __( 'Media uploads', 'maintenance-report-pro' ), 'value' => $content['media'] );
}
if ( $content['comments'] > 0 ) {
	$content_chart[] = array( 'label' => __( 'Comments', 'maintenance-report-pro' ), 'value' => $content['comments'] );
}

// Security chart data.
$security_chart = array(
	array( 'label' => __( 'Failed logins', 'maintenance-report-pro' ), 'value' => $security['failed_logins'] ),
	array( 'label' => __( 'Brute-force blocked', 'maintenance-report-pro' ), 'value' => $security['bruteforce'] ),
	array( 'label' => __( 'Security fixes', 'maintenance-report-pro' ), 'value' => $security['security_fix'] ),
	array( 'label' => __( 'Malware removed', 'maintenance-report-pro' ), 'value' => $security['malware'] ),
	array( 'label' => __( 'Backups', 'maintenance-report-pro' ), 'value' => $security['backup'] ),
);

$log_types = MRP_Logger::types();
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo esc_html( sprintf( 'Maintenance Report — %s', $period['label'] ) ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial, Helvetica, sans-serif;color:#1f2937;-webkit-font-smoothing:antialiased;">
<center style="width:100%;background:#f1f5f9;padding:24px 0;">
<table role="presentation" cellpadding="0" cellspacing="0" width="680" style="width:680px;max-width:680px;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(15,23,42,.08);">

	<!-- ===== HEADER / BRANDING ===== -->
	<tr>
		<td style="background:linear-gradient(135deg,<?php echo esc_attr( $primary ); ?>,<?php echo esc_attr( $accent ); ?>);padding:32px 36px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
				<tr>
					<td valign="middle">
						<?php if ( ! empty( $s['logo_url'] ) ) : ?>
							<img src="<?php echo esc_url( $s['logo_url'] ); ?>" alt="<?php echo esc_attr( $s['company_name'] ); ?>" style="max-height:48px;max-width:200px;display:block;margin-bottom:10px;">
						<?php endif; ?>
						<div style="color:#ffffff;font-size:13px;letter-spacing:.16em;text-transform:uppercase;opacity:.9;">Website Maintenance Report</div>
						<div style="color:#ffffff;font-size:28px;font-weight:800;margin-top:4px;"><?php echo esc_html( $period['label'] ); ?></div>
					</td>
					<td valign="middle" align="right" style="color:#ffffff;font-size:13px;line-height:1.6;">
						<strong style="font-size:15px;"><?php echo esc_html( $s['company_name'] ); ?></strong><br>
						<?php if ( ! empty( $s['client_name'] ) ) : ?>
							Prepared for: <?php echo esc_html( $s['client_name'] ); ?><br>
						<?php endif; ?>
						<span style="opacity:.85;"><?php echo esc_html( $data['site']['name'] ); ?></span>
					</td>
				</tr>
			</table>
		</td>
	</tr>

	<!-- ===== OVERVIEW: HEALTH SCORE ===== -->
	<tr>
		<td style="padding:28px 36px 8px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
				<tr>
					<td width="160" valign="middle" align="center">
						<?php echo MRP_Charts::donut_email( $health['score'], $health_color, __( 'Health', 'maintenance-report-pro' ) ); // phpcs:ignore ?>
					</td>
					<td valign="middle" style="padding-left:20px;">
						<div style="font-size:13px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;">Overall Site Health</div>
						<div style="font-size:24px;font-weight:800;color:<?php echo esc_attr( $health_color ); ?>;margin:4px 0;"><?php echo esc_html( $health['grade'] ); ?></div>
						<div style="font-size:13px;color:#4b5563;line-height:1.6;">
							<?php
							if ( empty( $health['reasons'] ) ) {
								echo '✓ Everything is up to date and running smoothly.';
							} else {
								echo 'Action items: ' . esc_html( implode( ' · ', $health['reasons'] ) );
							}
							?>
						</div>
					</td>
				</tr>
			</table>
		</td>
	</tr>

	<!-- ===== KPI GRID ===== -->
	<tr>
		<td style="padding:12px 28px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
				<tr>
					<?php
					echo MRP_Charts::kpi_card( $plugins['history_count'], __( 'Plugins updated', 'maintenance-report-pro' ), $primary, MRP_Charts::icon( 'plugin', $primary ) ); // phpcs:ignore
					echo MRP_Charts::kpi_card( $themes['history_count'], __( 'Themes updated', 'maintenance-report-pro' ), $primary, MRP_Charts::icon( 'theme', $primary ) ); // phpcs:ignore
					echo MRP_Charts::kpi_card( $content['total'], __( 'Posts/Pages added', 'maintenance-report-pro' ), $accent, MRP_Charts::icon( 'doc', $accent ) ); // phpcs:ignore
					echo MRP_Charts::kpi_card( $uptime['percent'] . '%', __( 'Uptime', 'maintenance-report-pro' ), '#0ea5e9', MRP_Charts::icon( 'pulse', '#0ea5e9' ) ); // phpcs:ignore
					echo MRP_Charts::kpi_card( $security['failed_logins'], __( 'Failed logins', 'maintenance-report-pro' ), '#ef4444', MRP_Charts::icon( 'lock', '#ef4444' ) ); // phpcs:ignore
					?>
				</tr>
			</table>
		</td>
	</tr>

	<!-- ===== SECTION: UPDATES PERFORMED ===== -->
	<tr>
		<td style="padding:20px 36px 4px;">
			<h2 style="font-size:17px;color:#111827;margin:0 0 12px;border-left:4px solid <?php echo esc_attr( $primary ); ?>;padding-left:10px;">Updates Performed This Month</h2>

			<!-- WordPress core update history -->
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;margin-bottom:10px;">
				<tr>
					<td style="padding:14px 16px;">
						<strong style="color:#111827;">WordPress Core</strong>
						<span style="font-size:13px;color:#6b7280;">&nbsp;— currently running v<?php echo esc_html( $core['current'] ); ?></span>
						<?php if ( ! empty( $core['history'] ) ) : ?>
							<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;border-top:1px solid #e5e7eb;">
								<?php foreach ( $core['history'] as $h ) : ?>
									<tr>
										<td style="padding:8px 0;font-size:13px;color:#374151;border-bottom:1px solid #eef2f7;">WordPress <span style="color:#9ca3af;font-size:11px;">(<?php echo esc_html( date_i18n( 'M j', strtotime( $h['updated_at'] ) ) ); ?>)</span></td>
										<td align="right" style="padding:8px 0;font-size:12px;color:#166534;border-bottom:1px solid #eef2f7;"><?php echo esc_html( $h['version_from'] ); ?> → <strong><?php echo esc_html( $h['version_to'] ); ?></strong></td>
									</tr>
								<?php endforeach; ?>
							</table>
						<?php elseif ( $core['update_available'] ) : ?>
							<div style="margin-top:6px;"><span style="background:#fef3c7;color:#92400e;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;">Update available: v<?php echo esc_html( $core['latest'] ); ?></span></div>
						<?php else : ?>
							<div style="margin-top:6px;"><span style="background:#eef2ff;color:#3730a3;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;">No core update this month · up to date</span></div>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<!-- Plugin update history -->
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;margin-bottom:10px;">
				<tr>
					<td style="padding:14px 16px;">
						<strong style="color:#111827;">Plugins Updated</strong>
						<span style="font-size:13px;color:#6b7280;">&nbsp;— <?php echo (int) $plugins['history_count']; ?> updated this month · <?php echo (int) $plugins['active']; ?> active of <?php echo (int) $plugins['total']; ?> installed</span>
						<?php if ( ! empty( $plugins['history'] ) ) : ?>
							<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;border-top:1px solid #e5e7eb;">
								<?php foreach ( $plugins['history'] as $p ) : ?>
									<tr>
										<td style="padding:8px 0;font-size:13px;color:#374151;border-bottom:1px solid #eef2f7;"><?php echo esc_html( $p['item_name'] ); ?> <span style="color:#9ca3af;font-size:11px;">(<?php echo esc_html( date_i18n( 'M j', strtotime( $p['updated_at'] ) ) ); ?>)</span></td>
										<td align="right" style="padding:8px 0;font-size:12px;color:#166534;border-bottom:1px solid #eef2f7;"><?php echo esc_html( $p['version_from'] ); ?> → <strong><?php echo esc_html( $p['version_to'] ); ?></strong></td>
									</tr>
								<?php endforeach; ?>
							</table>
						<?php else : ?>
							<div style="margin-top:6px;"><span style="background:#eef2ff;color:#3730a3;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;">No plugins were updated this month</span></div>
						<?php endif; ?>
						<?php if ( ! empty( $plugins['pending_updates'] ) ) : ?>
							<div style="margin-top:10px;font-size:12px;color:#92400e;">⚠ <?php echo (int) $plugins['pending_count']; ?> plugin update(s) still pending:
								<?php
								$names = array();
								foreach ( $plugins['pending_updates'] as $pp ) {
									$names[] = $pp['name'] . ' (' . $pp['current'] . '→' . $pp['new_version'] . ')';
								}
								echo esc_html( implode( ', ', $names ) );
								?>
							</div>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<!-- Theme update history -->
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;">
				<tr>
					<td style="padding:14px 16px;">
						<strong style="color:#111827;">Themes Updated</strong>
						<span style="font-size:13px;color:#6b7280;">&nbsp;— <?php echo (int) $themes['history_count']; ?> updated this month · Active: <?php echo esc_html( $themes['active'] ); ?></span>
						<?php if ( ! empty( $themes['history'] ) ) : ?>
							<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;border-top:1px solid #e5e7eb;">
								<?php foreach ( $themes['history'] as $t ) : ?>
									<tr>
										<td style="padding:8px 0;font-size:13px;color:#374151;border-bottom:1px solid #eef2f7;"><?php echo esc_html( $t['item_name'] ); ?> <span style="color:#9ca3af;font-size:11px;">(<?php echo esc_html( date_i18n( 'M j', strtotime( $t['updated_at'] ) ) ); ?>)</span></td>
										<td align="right" style="padding:8px 0;font-size:12px;color:#166534;border-bottom:1px solid #eef2f7;"><?php echo esc_html( $t['version_from'] ); ?> → <strong><?php echo esc_html( $t['version_to'] ); ?></strong></td>
									</tr>
								<?php endforeach; ?>
							</table>
						<?php else : ?>
							<div style="margin-top:6px;"><span style="background:#eef2ff;color:#3730a3;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;">No themes were updated this month</span></div>
						<?php endif; ?>
						<?php if ( ! empty( $themes['pending_updates'] ) ) : ?>
							<div style="margin-top:10px;font-size:12px;color:#92400e;">⚠ <?php echo (int) $themes['pending_count']; ?> theme update(s) still pending.</div>
						<?php endif; ?>
					</td>
				</tr>
			</table>
		</td>
	</tr>

	<!-- ===== SECTION: UPTIME ===== -->
	<tr>
		<td style="padding:24px 36px 4px;">
			<h2 style="font-size:17px;color:#111827;margin:0 0 12px;border-left:4px solid #0ea5e9;padding-left:10px;">Website Uptime</h2>
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;">
				<tr>
					<td width="150" align="center" valign="middle" style="padding:18px;">
						<?php
						$up_color = $uptime['percent'] >= 99.5 ? '#10b981' : ( $uptime['percent'] >= 98 ? '#f59e0b' : '#ef4444' );
						echo MRP_Charts::donut_email( $uptime['percent'] . '%', $up_color, __( 'Uptime', 'maintenance-report-pro' ) ); // phpcs:ignore
						?>
					</td>
					<td valign="middle" style="padding:18px;">
						<div style="font-size:22px;font-weight:800;color:<?php echo esc_attr( $up_color ); ?>;"><?php echo esc_html( $uptime['percent'] ); ?>% uptime</div>
						<div style="font-size:13px;color:#4b5563;line-height:1.8;margin-top:6px;">
							Downtime: <strong><?php echo esc_html( MRP_Uptime_Monitor::humanize( $uptime['downtime_minutes'] ) ); ?></strong> across <strong><?php echo (int) $uptime['incidents']; ?></strong> incident(s).<br>
							<?php if ( empty( $uptime['monitoring'] ) ) : ?>
								<span style="color:#9ca3af;">Monitoring will begin once the heartbeat runs.</span>
							<?php else : ?>
								<span style="color:#16a34a;">✓ Heartbeat monitoring active.</span>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $uptime_events ) ) : ?>
							<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;">
								<?php foreach ( array_slice( $uptime_events, 0, 5 ) as $ev ) : ?>
									<tr>
										<td style="padding:5px 0;font-size:12px;color:#6b7280;border-top:1px solid #eef2f7;white-space:nowrap;"><?php echo esc_html( date_i18n( 'M j, g:ia', strtotime( $ev['logged_at'] ) ) ); ?></td>
										<td style="padding:5px 0 5px 10px;font-size:12px;color:#374151;border-top:1px solid #eef2f7;"><?php echo esc_html( $ev['note'] ); ?> <?php echo $ev['minutes'] ? '<strong>(' . esc_html( MRP_Uptime_Monitor::humanize( $ev['minutes'] ) ) . ')</strong>' : ''; ?></td>
									</tr>
								<?php endforeach; ?>
							</table>
						<?php endif; ?>
					</td>
				</tr>
			</table>
		</td>
	</tr>

	<!-- ===== SECTION: CONTENT ===== -->
	<tr>
		<td style="padding:24px 36px 4px;">
			<h2 style="font-size:17px;color:#111827;margin:0 0 12px;border-left:4px solid <?php echo esc_attr( $accent ); ?>;padding-left:10px;">Content Activity</h2>
			<div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:16px;">
				<?php echo MRP_Charts::bar( $content_chart, $accent ); // phpcs:ignore ?>
			</div>
		</td>
	</tr>

	<!-- ===== SECTION: SECURITY ===== -->
	<tr>
		<td style="padding:24px 36px 4px;">
			<h2 style="font-size:17px;color:#111827;margin:0 0 12px;border-left:4px solid #ef4444;padding-left:10px;">Security &amp; Protection</h2>
			<div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:16px;">
				<?php echo MRP_Charts::bar( $security_chart, '#ef4444' ); // phpcs:ignore ?>
			</div>
		</td>
	</tr>

	<!-- ===== SECTION: MAINTENANCE LOG ===== -->
	<tr>
		<td style="padding:24px 36px 4px;">
			<h2 style="font-size:17px;color:#111827;margin:0 0 12px;border-left:4px solid <?php echo esc_attr( $primary ); ?>;padding-left:10px;">Maintenance Log</h2>
			<?php if ( empty( $logs ) ) : ?>
				<p style="color:#9ca3af;font-style:italic;">No specific maintenance events were logged this month.</p>
			<?php else : ?>
				<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;">
					<tr style="background:#f1f5f9;">
						<th align="left" style="padding:10px 12px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;">Date</th>
						<th align="left" style="padding:10px 12px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;">Type</th>
						<th align="left" style="padding:10px 12px;font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:.05em;">Details</th>
					</tr>
					<?php foreach ( $logs as $log ) :
						$sev_color = array(
							'critical' => '#dc2626',
							'high'     => '#ea580c',
							'medium'   => '#d97706',
							'low'      => '#65a30d',
							'info'     => '#2563eb',
						);
						$dot = isset( $sev_color[ $log['severity'] ] ) ? $sev_color[ $log['severity'] ] : '#6b7280';
						?>
						<tr>
							<td style="padding:10px 12px;font-size:12px;color:#6b7280;border-top:1px solid #eef2f7;white-space:nowrap;"><?php echo esc_html( date_i18n( 'M j', strtotime( $log['logged_at'] ) ) ); ?></td>
							<td style="padding:10px 12px;font-size:12px;border-top:1px solid #eef2f7;white-space:nowrap;">
								<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:<?php echo esc_attr( $dot ); ?>;margin-right:6px;"></span>
								<?php echo esc_html( isset( $log_types[ $log['log_type'] ] ) ? $log_types[ $log['log_type'] ] : $log['log_type'] ); ?>
							</td>
							<td style="padding:10px 12px;font-size:13px;color:#374151;border-top:1px solid #eef2f7;">
								<strong><?php echo esc_html( $log['title'] ); ?></strong>
								<?php if ( ! empty( $log['description'] ) ) : ?>
									<br><span style="color:#6b7280;font-size:12px;"><?php echo esc_html( $log['description'] ); ?></span>
								<?php endif; ?>
								<?php if ( 'auto' === $log['source'] ) : ?>
									<span style="background:#eff6ff;color:#1d4ed8;font-size:10px;padding:1px 6px;border-radius:4px;margin-left:6px;">AUTO</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
		</td>
	</tr>

	<!-- ===== FOOTER ===== -->
	<tr>
		<td style="padding:28px 36px;background:#0f172a;margin-top:20px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
				<tr>
					<td style="color:#cbd5e1;font-size:12px;line-height:1.7;">
						<strong style="color:#ffffff;"><?php echo esc_html( $s['company_name'] ); ?></strong><br>
						<?php echo esc_html( $s['footer_text'] ); ?><br>
						<span style="color:#64748b;">Report generated on <?php echo esc_html( date_i18n( 'F j, Y \a\t g:i a', strtotime( $period['generated'] ) ) ); ?> · <a href="<?php echo esc_url( $data['site']['url'] ); ?>" style="color:#60a5fa;text-decoration:none;"><?php echo esc_html( $data['site']['url'] ); ?></a></span>
					</td>
				</tr>
			</table>
		</td>
	</tr>

</table>
</center>
</body>
</html>
