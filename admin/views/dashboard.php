<?php
/**
 * Dashboard view.
 *
 * @var array $data      Collected data.
 * @var int   $year      Selected year.
 * @var int   $month     Selected month.
 * @var mixed $last_sent Last-sent info.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$plugins  = $data['plugin_updates'];
$themes   = $data['theme_updates'];
$content  = $data['content'];
$security = $data['security'];
$health   = $data['health'];
$core     = $data['core'];
$uptime   = $data['uptime'];
$uptime_events = $data['uptime_events'];

// Build month selector options for last 12 months.
$months = array();
for ( $i = 0; $i < 12; $i++ ) {
	$ts       = strtotime( "-{$i} months", current_time( 'timestamp' ) );
	$months[] = array(
		'y'     => (int) gmdate( 'Y', $ts ),
		'm'     => (int) gmdate( 'n', $ts ),
		'label' => date_i18n( 'F Y', $ts ),
	);
}

// Chart data for JS.
$content_labels = array();
$content_values = array();
foreach ( $content['by_type'] as $row ) {
	$content_labels[] = $row['label'];
	$content_values[] = $row['count'];
}
$content_labels[] = __( 'Media', 'maintenance-report-pro' );
$content_values[] = $content['media'];
$content_labels[] = __( 'Comments', 'maintenance-report-pro' );
$content_values[] = $content['comments'];

// Security chart data — only include metrics that have a value (> 0) so unset
// values are hidden from the chart entirely.
$security_rows = array(
	array( 'label' => __( 'Failed logins (blocked)', 'maintenance-report-pro' ), 'value' => (int) $security['failed_logins'], 'color' => '#ef4444' ),
	array( 'label' => __( 'Brute-force events', 'maintenance-report-pro' ),     'value' => (int) $security['bruteforce'],    'color' => '#f97316' ),
	array( 'label' => __( 'Security fixes', 'maintenance-report-pro' ),         'value' => (int) $security['security_fix'],  'color' => '#3b82f6' ),
	array( 'label' => __( 'Malware removed', 'maintenance-report-pro' ),        'value' => (int) $security['malware'],       'color' => '#f59e0b' ),
	array( 'label' => __( 'Backups', 'maintenance-report-pro' ),                'value' => (int) $security['backup'],        'color' => '#10b981' ),
);
$security_labels = array();
$security_values = array();
$security_colors = array();
foreach ( $security_rows as $sr ) {
	if ( $sr['value'] > 0 ) {
		$security_labels[] = $sr['label'];
		$security_values[] = $sr['value'];
		$security_colors[] = $sr['color'];
	}
}

$msg = isset( $_GET['mrp_msg'] ) ? sanitize_text_field( $_GET['mrp_msg'] ) : '';
?>
<div class="wrap mrp-wrap">

	<div class="mrp-topbar">
		<div>
			<h1 class="mrp-title">📊 Maintenance Report</h1>
			<p class="mrp-sub">Overview for <strong><?php echo esc_html( $data['period']['label'] ); ?></strong></p>
		</div>
		<form method="get" class="mrp-period-form">
			<input type="hidden" name="page" value="mrp-dashboard">
			<select name="mrp_period" onchange="mrpChangePeriod(this)">
				<?php foreach ( $months as $mo ) :
					$selected = ( $mo['y'] === $year && $mo['m'] === $month ) ? 'selected' : ''; ?>
					<option value="<?php echo esc_attr( $mo['y'] . '-' . $mo['m'] ); ?>" <?php echo $selected; ?>><?php echo esc_html( $mo['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</form>
	</div>

	<?php if ( 'sent' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p>✓ Report emailed successfully.</p></div>
	<?php elseif ( 'send_failed' === $msg ) : ?>
		<div class="notice notice-error is-dismissible"><p>✗ Could not send the email. Check your WordPress mail configuration (SMTP).</p></div>
	<?php endif; ?>

	<!-- Action buttons -->
	<div class="mrp-actions">
		<a class="button button-primary button-hero" target="_blank"
			href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mrp_view_report&mrp_year=' . $year . '&mrp_month=' . $month ), 'mrp_view_report' ) ); ?>">
			👁 View / Download PDF
		</a>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
			<?php wp_nonce_field( 'mrp_send_test' ); ?>
			<input type="hidden" name="action" value="mrp_send_test">
			<input type="hidden" name="mrp_year" value="<?php echo esc_attr( $year ); ?>">
			<input type="hidden" name="mrp_month" value="<?php echo esc_attr( $month ); ?>">
			<button type="submit" class="button button-secondary button-hero">✉ Email this report now</button>
		</form>
	</div>

	<?php if ( $last_sent && ! empty( $last_sent['time'] ) ) : ?>
		<p class="mrp-lastsent">Last email sent: <strong><?php echo esc_html( $last_sent['period'] ); ?></strong> on <?php echo esc_html( date_i18n( 'M j, Y g:i a', strtotime( $last_sent['time'] ) ) ); ?> to <?php echo esc_html( $last_sent['to'] ); ?></p>
	<?php endif; ?>

	<!-- KPI cards -->
	<div class="mrp-kpi-grid">
		<div class="mrp-kpi">
			<div class="mrp-kpi-icon" style="background:#eff6ff;color:#2563eb;">⬆</div>
			<div class="mrp-kpi-num"><?php echo (int) $plugins['history_count']; ?></div>
			<div class="mrp-kpi-label">Plugins updated</div>
		</div>
		<div class="mrp-kpi">
			<div class="mrp-kpi-icon" style="background:#f0fdf4;color:#16a34a;">🎨</div>
			<div class="mrp-kpi-num"><?php echo (int) $themes['history_count']; ?></div>
			<div class="mrp-kpi-label">Themes updated</div>
		</div>
		<div class="mrp-kpi">
			<div class="mrp-kpi-icon" style="background:#fef9c3;color:#ca8a04;">📝</div>
			<div class="mrp-kpi-num"><?php echo (int) $content['total']; ?></div>
			<div class="mrp-kpi-label">Posts &amp; pages added</div>
		</div>
		<div class="mrp-kpi">
			<div class="mrp-kpi-icon" style="background:#e0f2fe;color:#0284c7;">📡</div>
			<div class="mrp-kpi-num"><?php echo esc_html( $uptime['percent'] ); ?>%</div>
			<div class="mrp-kpi-label">Uptime</div>
		</div>
		<div class="mrp-kpi">
			<div class="mrp-kpi-icon" style="background:#fee2e2;color:#dc2626;">🔑</div>
			<div class="mrp-kpi-num"><?php echo (int) $security['failed_logins']; ?></div>
			<div class="mrp-kpi-label">Failed logins (blocked)</div>
		</div>
		<div class="mrp-kpi">
			<div class="mrp-kpi-icon" style="background:#ede9fe;color:#7c3aed;">🔧</div>
			<div class="mrp-kpi-num"><?php echo (int) $security['security_fix']; ?></div>
			<div class="mrp-kpi-label">Security fixes</div>
		</div>
	</div>

	<!-- Charts row -->
	<div class="mrp-cards-row">
		<div class="mrp-card">
			<h2>Site Health</h2>
			<div class="mrp-health">
				<canvas id="mrpHealthChart" width="180" height="180"></canvas>
				<div class="mrp-health-meta">
					<div class="mrp-grade" style="color:<?php echo $health['score'] >= 90 ? '#16a34a' : ( $health['score'] >= 75 ? '#d97706' : '#dc2626' ); ?>"><?php echo esc_html( $health['grade'] ); ?></div>
					<ul>
						<?php if ( empty( $health['reasons'] ) ) : ?>
							<li>✓ Everything is up to date.</li>
						<?php else : foreach ( $health['reasons'] as $r ) : ?>
							<li>• <?php echo esc_html( $r ); ?></li>
						<?php endforeach; endif; ?>
					</ul>
				</div>
			</div>
		</div>

		<div class="mrp-card">
			<h2>Content Activity</h2>
			<canvas id="mrpContentChart" height="180"></canvas>
		</div>
	</div>

	<div class="mrp-cards-row">
		<div class="mrp-card">
			<h2>Security &amp; Failed Logins</h2>
			<canvas id="mrpSecurityChart" height="200"></canvas>
		</div>
		<div class="mrp-card mrp-card-narrow">
			<h2>Uptime</h2>
			<div style="text-align:center;">
				<canvas id="mrpUptimeChart" width="170" height="170" style="max-width:170px;margin:0 auto;"></canvas>
			</div>
			<table class="mrp-table" style="margin-top:10px;">
				<tr><td class="mrp-muted">Downtime</td><td class="mrp-right"><strong><?php echo esc_html( MRP_Uptime_Monitor::humanize( $uptime['downtime_minutes'] ) ); ?></strong></td></tr>
				<tr><td class="mrp-muted">Incidents</td><td class="mrp-right"><strong><?php echo (int) $uptime['incidents']; ?></strong></td></tr>
				<tr><td class="mrp-muted">Monitoring</td><td class="mrp-right"><?php echo $uptime['monitoring'] ? '<span class="mrp-badge mrp-badge-ok">Active</span>' : '<span class="mrp-badge mrp-badge-warn">Pending</span>'; ?></td></tr>
			</table>
		</div>
	</div>

	<!-- Updates performed (history) -->
	<div class="mrp-card">
		<h2>Updates Performed This Month</h2>
		<?php
		$all_history = array_merge(
			array_map( function ( $h ) { $h['_t'] = 'WordPress'; return $h; }, $core['history'] ),
			array_map( function ( $h ) { $h['_t'] = 'Plugin'; return $h; }, $plugins['history'] ),
			array_map( function ( $h ) { $h['_t'] = 'Theme'; return $h; }, $themes['history'] )
		);
		usort( $all_history, function ( $a, $b ) { return strcmp( $b['updated_at'], $a['updated_at'] ); } );
		?>
		<?php if ( empty( $all_history ) ) : ?>
			<p class="mrp-muted">No WordPress, plugin or theme updates were recorded this month. (Update history is recorded automatically from the moment the plugin is active — past updates won't appear.)</p>
		<?php else : ?>
			<table class="mrp-table">
				<thead><tr><th>Date</th><th>Type</th><th>Name</th><th class="mrp-right">From → To</th></tr></thead>
				<tbody>
				<?php foreach ( $all_history as $h ) : ?>
					<tr>
						<td class="mrp-muted"><?php echo esc_html( date_i18n( 'M j, Y', strtotime( $h['updated_at'] ) ) ); ?></td>
						<td><span class="mrp-badge" style="background:#eef2ff;color:#3730a3;"><?php echo esc_html( $h['_t'] ); ?></span></td>
						<td><strong><?php echo esc_html( $h['item_name'] ); ?></strong></td>
						<td class="mrp-right"><?php echo esc_html( $h['version_from'] ); ?> → <strong style="color:#16a34a;"><?php echo esc_html( $h['version_to'] ); ?></strong></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>

	<!-- Pending updates summary -->
	<div class="mrp-card">
		<h2>Current Status &amp; Pending Updates</h2>
		<table class="mrp-table">
			<tr>
				<td><strong>WordPress Core</strong><br><span class="mrp-muted">v<?php echo esc_html( $core['current'] ); ?></span></td>
				<td class="mrp-right">
					<?php if ( $core['update_available'] ) : ?>
						<span class="mrp-badge mrp-badge-warn">Update to <?php echo esc_html( $core['latest'] ); ?></span>
					<?php else : ?>
						<span class="mrp-badge mrp-badge-ok">Up to date</span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<td><strong>Plugins</strong><br><span class="mrp-muted"><?php echo (int) $plugins['active']; ?> active / <?php echo (int) $plugins['total']; ?> installed</span></td>
				<td class="mrp-right">
					<?php if ( $plugins['pending_count'] ) : ?>
						<span class="mrp-badge mrp-badge-warn"><?php echo (int) $plugins['pending_count']; ?> pending</span>
					<?php else : ?>
						<span class="mrp-badge mrp-badge-ok">All up to date</span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<td><strong>Themes</strong><br><span class="mrp-muted">Active: <?php echo esc_html( $themes['active'] ); ?></span></td>
				<td class="mrp-right">
					<?php if ( $themes['pending_count'] ) : ?>
						<span class="mrp-badge mrp-badge-warn"><?php echo (int) $themes['pending_count']; ?> pending</span>
					<?php else : ?>
						<span class="mrp-badge mrp-badge-ok">All up to date</span>
					<?php endif; ?>
				</td>
			</tr>
		</table>
	</div>

</div>

<script>
window.mrpData = {
	health: <?php echo (int) $health['score']; ?>,
	healthColor: "<?php echo $health['score'] >= 90 ? '#16a34a' : ( $health['score'] >= 75 ? '#d97706' : '#dc2626' ); ?>",
	contentLabels: <?php echo wp_json_encode( $content_labels ); ?>,
	contentValues: <?php echo wp_json_encode( array_map( 'intval', $content_values ) ); ?>,
	securityLabels: <?php echo wp_json_encode( $security_labels ); ?>,
	securityValues: <?php echo wp_json_encode( $security_values ); ?>,
	securityColors: <?php echo wp_json_encode( $security_colors ); ?>,
	uptime: <?php echo (float) $uptime['percent']; ?>,
	uptimeColor: "<?php echo $uptime['percent'] >= 99.5 ? '#10b981' : ( $uptime['percent'] >= 98 ? '#f59e0b' : '#ef4444' ); ?>"
};
function mrpChangePeriod(sel){
	var parts = sel.value.split('-');
	var url = new URL(window.location.href);
	url.searchParams.set('mrp_year', parts[0]);
	url.searchParams.set('mrp_month', parts[1]);
	window.location.href = url.toString();
}
</script>
