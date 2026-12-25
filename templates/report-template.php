<?php
/**
 * Report HTML template.
 *
 * Available variables (set in MRP_Report::render):
 *
 * @var array  $data    Collected report data.
 * @var array  $s       Settings.
 * @var string $primary Primary color.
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

// Health color: green, amber or red, whatever the brand color is.
$health_color = $health['score'] >= 90 ? '#10b981' : ( $health['score'] >= 75 ? '#f59e0b' : '#ef4444' );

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

$severity_colors = array(
	'critical' => '#dc2626',
	'high'     => '#ea580c',
	'medium'   => '#d97706',
	'low'      => '#65a30d',
	'info'     => '#2563eb',
);

// Each security bar takes the color of the most severe entry of its type.
$severity_rank = array_flip( array_keys( MRP_Logger::severities() ) );
$type_severity = array();
foreach ( $logs as $log ) {
	$type = $log['log_type'];
	if ( isset( $severity_rank[ $log['severity'] ] ) && ( ! isset( $type_severity[ $type ] ) || $severity_rank[ $log['severity'] ] > $severity_rank[ $type_severity[ $type ] ] ) ) {
		$type_severity[ $type ] = $log['severity'];
	}
}
$type_color = function ( $type ) use ( $type_severity, $severity_colors ) {
	return $severity_colors[ isset( $type_severity[ $type ] ) ? $type_severity[ $type ] : 'info' ];
};

// Security chart data. Failed logins are only counted, not logged, so they have no severity of their own.
$security_chart = array(
	array( 'label' => __( 'Failed logins', 'maintenance-report-pro' ), 'value' => $security['failed_logins'], 'color' => $severity_colors['info'] ),
	array( 'label' => __( 'Brute-force attempts', 'maintenance-report-pro' ), 'value' => $security['bruteforce'], 'color' => $type_color( 'bruteforce' ) ),
	array( 'label' => __( 'Security fixes', 'maintenance-report-pro' ), 'value' => $security['security_fix'], 'color' => $type_color( 'security_fix' ) ),
	array( 'label' => __( 'Malware removed', 'maintenance-report-pro' ), 'value' => $security['malware'], 'color' => $type_color( 'malware' ) ),
	array( 'label' => __( 'Backups', 'maintenance-report-pro' ), 'value' => $security['backup'], 'color' => $type_color( 'backup' ) ),
);

$log_types = MRP_Logger::types();

// Automatic brute-force entries are summed up in one line: there can be hundreds,
// and attacker IPs and usernames don't belong in a client email.
$bruteforce_ips = array();
foreach ( $logs as $i => $log ) {
	if ( 'auto' === $log['source'] && 'bruteforce' === $log['log_type'] ) {
		$meta             = json_decode( (string) $log['meta'], true );
		$bruteforce_ips[] = isset( $meta['ip'] ) ? $meta['ip'] : '';
		unset( $logs[ $i ] );
	}
}

$figures = array(
	array( number_format_i18n( $plugins['history_count'] ), __( 'Plugins updated', 'maintenance-report-pro' ) ),
	array( number_format_i18n( $themes['history_count'] ), __( 'Themes updated', 'maintenance-report-pro' ) ),
);
$figures[] = array( $uptime['percent'] . '%', __( 'Uptime', 'maintenance-report-pro' ) );
$figures[] = array( number_format_i18n( $security['failed_logins'] ), __( 'Failed logins', 'maintenance-report-pro' ) );

// The three update groups share one layout: title, summary, rows, pending.
$update_groups = array(
	array(
		'title'   => __( 'WordPress core', 'maintenance-report-pro' ),
		/* translators: %s: version */
		'meta'    => sprintf( __( 'Running %s', 'maintenance-report-pro' ), $core['current'] ),
		'history' => $core['history'],
		'empty'   => $core['update_available'] ? __( 'No core update this month.', 'maintenance-report-pro' ) : __( 'No core update this month. Up to date.', 'maintenance-report-pro' ),
		'pending' => $core['update_available'] ? array( 'WordPress (' . $core['current'] . ' → ' . $core['latest'] . ')' ) : array(),
	),
	array(
		'title'   => __( 'Plugins', 'maintenance-report-pro' ),
		/* translators: 1: updated, 2: active, 3: installed */
		'meta'    => sprintf( __( '%1$d updated, %2$d active of %3$d installed', 'maintenance-report-pro' ), $plugins['history_count'], $plugins['active'], $plugins['total'] ),
		'history' => $plugins['history'],
		'empty'   => __( 'No plugins were updated this month.', 'maintenance-report-pro' ),
		'pending' => $plugins['pending_updates'],
	),
	array(
		'title'   => __( 'Themes', 'maintenance-report-pro' ),
		/* translators: 1: updated, 2: theme name */
		'meta'    => sprintf( __( '%1$d updated, active theme: %2$s', 'maintenance-report-pro' ), $themes['history_count'], $themes['active'] ),
		'history' => $themes['history'],
		'empty'   => __( 'No themes were updated this month.', 'maintenance-report-pro' ),
		'pending' => $themes['pending_updates'],
	),
);

$on_brand = MRP_Charts::takes_white_text( $primary ) ? '#ffffff' : MRP_Charts::INK;
$ink      = MRP_Charts::INK;
$muted    = MRP_Charts::MUTED;
$font     = MRP_Charts::FONT;
$table    = 'role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"';
$text     = $font . 'font-size:14px;line-height:1.5;color:' . $ink . ';';
$quiet    = $font . 'font-size:13px;line-height:1.5;color:' . $muted . ';';
$line     = 'border-top:1px solid #e5e9ee;';
$h2       = $font . 'margin:0 0 14px;font-size:19px;line-height:1.3;font-weight:600;color:' . $ink . ';';
$section  = 'padding:36px 40px 0;';
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( sprintf( '%s: %s', __( 'Maintenance Report', 'maintenance-report-pro' ), $period['label'] ) ); ?></title>
<style>
* { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
@media (max-width: 620px) {
	.px { padding-left: 20px !important; padding-right: 20px !important; }
	.st, .st > tbody, .st > tbody > tr, .st > tbody > tr > td { display: block !important; width: auto !important; }
	.st > tbody > tr > td { padding-left: 0 !important; padding-right: 0 !important; text-align: left !important; }
	.st > tbody > tr > td + td { padding-top: 18px !important; }
	.cols > tbody > tr > td + td { padding-top: 32px !important; }
	.by { padding-top: 0 !important; }
	.figs, .figs > tbody, .figs > tbody > tr { display: block !important; width: auto !important; overflow: hidden; }
	.figs > tbody > tr > td { display: block !important; float: left; width: 50% !important; box-sizing: border-box; }
	.figs > tbody > tr > td:nth-child(odd) { border-left: 0 !important; }
	.figs > tbody > tr > td:nth-child(n+3) { border-top: 1px solid #d5dbe3; }
	.figs > tbody > tr > td:last-child:nth-child(odd) { width: 100% !important; }
	.log, .log > tbody, .log > tbody > tr { display: block !important; }
	.log > tbody > tr { border-top: 1px solid #e5e9ee; padding: 12px 0; }
	.log > tbody > tr.head { display: none !important; }
	.log > tbody > tr > td { display: block !important; width: auto !important; border: 0 !important; padding: 0 !important; }
	.log > tbody > tr > td.meta { display: inline-block !important; padding: 0 12px 4px 0 !important; }
}
@media print {
	body, .page { background: #ffffff !important; }
	body { zoom: .86; }
	.outer { padding: 0 !important; }
	.sheet { max-width: none !important; }
	.px { padding-left: 14mm !important; padding-right: 14mm !important; }
	.sec { padding-top: 24px !important; }
	.log td { padding-top: 7px !important; padding-bottom: 7px !important; }
	tr tr tr { break-inside: avoid; }
	h2, h3 { break-after: avoid; }
}
/* The sheet runs edge to edge; its own padding makes the side margins. */
@page { margin: 12mm 0; }
@page :first { margin-top: 0; }
</style>
</head>
<body style="margin:0;padding:0;background:#eef1f4;">
<table <?php echo $table; ?> class="page" bgcolor="#eef1f4"><tr><td align="center" class="outer" style="padding:28px 12px;">
<table role="presentation" class="sheet" width="720" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:720px;background:#ffffff;text-align:left;">

	<!-- Header -->
	<tr>
		<td class="px" bgcolor="<?php echo esc_attr( $primary ); ?>" style="background:<?php echo esc_attr( $primary ); ?>;padding:34px 40px;">
			<table <?php echo $table; ?> class="st">
				<tr>
					<td valign="bottom" style="<?php echo esc_attr( $font ); ?>color:<?php echo esc_attr( $on_brand ); ?>;">
						<?php if ( ! empty( $s['logo_url'] ) ) : ?>
							<img src="<?php echo esc_url( $s['logo_url'] ); ?>" alt="<?php echo esc_attr( $s['company_name'] ); ?>" height="44" style="display:block;height:44px;width:auto;max-width:200px;border:0;margin-bottom:18px;">
						<?php endif; ?>
						<div style="font-size:16px;line-height:1.5;"><?php esc_html_e( 'Website maintenance report', 'maintenance-report-pro' ); ?></div>
						<h1 style="margin:2px 0 0;white-space:nowrap;font-size:34px;line-height:1.15;font-weight:700;color:<?php echo esc_attr( $on_brand ); ?>;"><?php echo esc_html( $period['label'] ); ?></h1>
					</td>
					<td valign="bottom" align="right" style="<?php echo esc_attr( $font ); ?>color:<?php echo esc_attr( $on_brand ); ?>;">
						<?php // Same line heights as the left side, so both lines sit level with the title and month. ?>
						<?php if ( ! empty( $s['client_name'] ) ) : ?>
							<div style="font-size:16px;line-height:1.5;font-weight:600;"><?php echo esc_html( $s['company_name'] ); ?></div>
							<div class="by" style="margin-top:2px;padding-top:14px;font-size:14px;line-height:25px;"><?php
								/* translators: %s: client name */
								echo esc_html( sprintf( __( 'Prepared for %s', 'maintenance-report-pro' ), $s['client_name'] ) );
							?></div>
						<?php else : ?>
							<div style="font-size:16px;line-height:25px;font-weight:600;"><?php echo esc_html( $s['company_name'] ); ?></div>
						<?php endif; ?>
					</td>
				</tr>
			</table>
		</td>
	</tr>

	<!-- Site health -->
	<tr>
		<td class="px" style="padding:32px 40px 0;">
			<table <?php echo $table; ?>>
				<tr>
					<td width="138" valign="middle"><?php echo MRP_Charts::ring( $health['score'], $health_color, __( 'out of 100', 'maintenance-report-pro' ) ); // phpcs:ignore ?></td>
					<td valign="middle" style="<?php echo esc_attr( $text ); ?>">
						<div style="color:<?php echo esc_attr( $muted ); ?>;"><?php esc_html_e( 'Overall site health', 'maintenance-report-pro' ); ?></div>
						<div style="font-size:26px;line-height:1.3;font-weight:700;"><?php echo esc_html( $health['grade'] ); ?></div>
						<div style="font-size:15px;margin-top:2px;"><?php
							if ( empty( $health['reasons'] ) ) {
								esc_html_e( 'Everything is up to date and running smoothly.', 'maintenance-report-pro' );
							} else {
								/* translators: %s: list of action items */
								echo esc_html( sprintf( __( 'Action items: %s', 'maintenance-report-pro' ), implode( ', ', $health['reasons'] ) ) );
							}
						?></div>
						<div style="<?php echo esc_attr( $quiet ); ?>margin-top:2px;"><?php
							/* translators: %s: date */
							echo esc_html( sprintf( __( 'Status as of %s', 'maintenance-report-pro' ), date_i18n( 'F j, Y', strtotime( $data['status_as_of'] ) ) ) );
						?></div>
					</td>
				</tr>
			</table>
		</td>
	</tr>

	<!-- Key figures -->
	<tr>
		<td class="px" style="padding:28px 40px 0;">
			<table <?php echo $table; ?> class="figs" bgcolor="#f4f6f9" style="background:#f4f6f9;border-radius:10px;"><tr>
				<?php foreach ( $figures as $i => $figure ) : ?>
					<td valign="top" width="<?php echo (int) ( 100 / count( $figures ) ); ?>%" style="<?php echo esc_attr( $quiet ); ?>padding:18px 20px 16px;<?php echo $i ? 'border-left:1px solid #d5dbe3;' : ''; ?>">
						<?php echo esc_html( $figure[1] ); ?>
						<div style="margin-top:4px;font-size:30px;line-height:1.2;font-weight:700;color:<?php echo esc_attr( $ink ); ?>;"><?php echo esc_html( $figure[0] ); ?></div>
					</td>
				<?php endforeach; ?>
			</tr></table>
		</td>
	</tr>

	<!-- Updates -->
	<tr>
		<td class="px sec" style="<?php echo esc_attr( $section ); ?>">
			<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'Updates performed this month', 'maintenance-report-pro' ); ?></h2>
			<?php foreach ( $update_groups as $i => $group ) : ?>
				<table <?php echo $table; ?> style="<?php echo $i ? 'margin-top:20px;' : ''; ?>">
					<tr>
						<td colspan="3" style="<?php echo esc_attr( $text ); ?>padding-bottom:8px;"><strong style="font-size:15px;font-weight:600;"><?php echo esc_html( $group['title'] ); ?></strong> &nbsp;<span style="font-size:13px;color:<?php echo esc_attr( $muted ); ?>;"><?php echo esc_html( $group['meta'] ); ?></span></td>
					</tr>
					<?php foreach ( $group['history'] as $h ) : ?>
						<tr>
							<td style="<?php echo esc_attr( $text . $line ); ?>padding:9px 12px 9px 0;"><?php echo esc_html( $h['item_name'] ); ?></td>
							<td width="34%" style="<?php echo esc_attr( $text . $line ); ?>padding:9px 12px 9px 0;"><span style="color:<?php echo esc_attr( $muted ); ?>;"><?php echo in_array( $h['version_from'], array( '', '—' ), true ) ? '' : esc_html( $h['version_from'] ) . ' '; ?>&rarr;</span> <strong style="font-weight:600;"><?php echo esc_html( $h['version_to'] ); ?></strong></td>
							<td width="60" align="right" style="<?php echo esc_attr( $quiet . $line ); ?>padding:9px 0;white-space:nowrap;"><?php echo esc_html( date_i18n( 'M j', strtotime( $h['updated_at'] ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if ( ! $group['history'] ) : ?>
						<tr><td colspan="3" style="<?php echo esc_attr( $text . $line ); ?>padding:9px 0;color:<?php echo esc_attr( $muted ); ?>;"><?php echo esc_html( $group['empty'] ); ?></td></tr>
					<?php endif; ?>
					<?php
					if ( $group['pending'] ) :
						$names = array();
						foreach ( $group['pending'] as $item ) {
							$names[] = is_array( $item ) ? $item['name'] . ' (' . $item['current'] . ' → ' . $item['new_version'] . ')' : $item;
						}
						?>
						<tr><td colspan="3" bgcolor="#fdf3e1" style="<?php echo esc_attr( $text ); ?>background:#fdf3e1;border-radius:6px;padding:9px 12px;color:#6f4000;"><strong style="font-weight:600;"><?php
							/* translators: %d: number of updates */
							echo esc_html( sprintf( _n( '%d update still pending:', '%d updates still pending:', count( $names ), 'maintenance-report-pro' ), count( $names ) ) );
						?></strong> <?php echo esc_html( implode( ', ', $names ) ); ?></td></tr>
					<?php endif; ?>
				</table>
			<?php endforeach; ?>
		</td>
	</tr>

	<!-- Uptime -->
	<tr>
		<td class="px sec" style="<?php echo esc_attr( $section ); ?>">
			<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'Website uptime', 'maintenance-report-pro' ); ?></h2>
			<table <?php echo $table; ?> bgcolor="#f4f6f9" style="background:#f4f6f9;border-radius:10px;"><tr><td style="padding:20px 22px;">
				<table <?php echo $table; ?> class="st"><tr>
					<td width="170" valign="top" style="<?php echo esc_attr( $text ); ?>">
						<div style="font-size:32px;line-height:1.2;font-weight:700;color:<?php echo $uptime['percent'] >= 99.5 ? '#157347' : ( $uptime['percent'] >= 98 ? '#8a5200' : '#b42318' ); ?>;"><?php echo esc_html( $uptime['percent'] ); ?>%</div>
						<?php esc_html_e( 'uptime', 'maintenance-report-pro' ); ?>
					</td>
					<td valign="top" style="<?php echo esc_attr( $text ); ?>">
						<?php
						/* translators: 1: duration, 2: number of incidents */
						echo esc_html( ! $uptime['incidents'] ? __( 'No downtime was recorded this month.', 'maintenance-report-pro' ) : sprintf( _n( 'Downtime: %1$s across %2$d incident.', 'Downtime: %1$s across %2$d incidents.', $uptime['incidents'], 'maintenance-report-pro' ), MRP_Uptime_Monitor::humanize( $uptime['downtime_minutes'] ), $uptime['incidents'] ) );
						?>
						<br><span style="color:<?php echo esc_attr( $muted ); ?>;"><?php echo empty( $uptime['monitoring'] ) ? esc_html__( 'Based on downtime recorded in the maintenance log.', 'maintenance-report-pro' ) : esc_html__( 'Heartbeat monitoring active.', 'maintenance-report-pro' ); ?></span>
						<?php if ( $uptime_events ) : ?>
							<table <?php echo $table; ?> style="margin-top:12px;">
								<?php foreach ( array_slice( $uptime_events, 0, 5 ) as $ev ) : ?>
									<tr>
										<td valign="top" width="112" style="<?php echo esc_attr( $quiet ); ?>padding:8px 12px 8px 0;border-top:1px solid #dce1e8;white-space:nowrap;"><?php echo esc_html( date_i18n( 'M j, g:ia', strtotime( $ev['logged_at'] ) ) ); ?></td>
										<td valign="top" style="<?php echo esc_attr( $text ); ?>padding:8px 0;border-top:1px solid #dce1e8;"><?php echo esc_html( $ev['note'] ); ?><?php echo $ev['minutes'] ? ' <strong style="font-weight:600;">(' . esc_html( MRP_Uptime_Monitor::humanize( $ev['minutes'] ) ) . ')</strong>' : ''; ?></td>
									</tr>
								<?php endforeach; ?>
							</table>
						<?php endif; ?>
					</td>
				</tr></table>
			</td></tr></table>
		</td>
	</tr>

	<!-- Content (left out when there was none) and security -->
	<tr>
		<td class="px sec" style="<?php echo esc_attr( $section ); ?>">
			<table <?php echo $table; ?> class="st cols"><tr>
				<?php if ( $content_chart ) : ?>
				<td valign="top" width="50%" style="padding-right:22px;">
					<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'Content activity', 'maintenance-report-pro' ); ?></h2>
					<?php echo MRP_Charts::bar( $content_chart, $primary ); // phpcs:ignore ?>
				</td>
				<?php endif; ?>
				<td valign="top" width="<?php echo $content_chart ? '50%' : '100%'; ?>"<?php echo $content_chart ? ' style="padding-left:22px;"' : ''; ?>>
					<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'Security', 'maintenance-report-pro' ); ?></h2>
					<?php echo MRP_Charts::bar( $security_chart, $primary ); // phpcs:ignore ?>
				</td>
			</tr></table>
		</td>
	</tr>

	<!-- Maintenance log -->
	<tr>
		<td class="px sec" style="padding:24px 40px 0;">
			<h2 style="<?php echo esc_attr( $h2 ); ?>"><?php esc_html_e( 'Maintenance log', 'maintenance-report-pro' ); ?></h2>
			<?php if ( ! $logs && ! $bruteforce_ips ) : ?>
				<div style="<?php echo esc_attr( $text ); ?>color:<?php echo esc_attr( $muted ); ?>;"><?php esc_html_e( 'No specific maintenance events were logged this month.', 'maintenance-report-pro' ); ?></div>
			<?php endif; ?>
			<?php if ( $logs ) : ?>
				<table width="100%" cellpadding="0" cellspacing="0" border="0" class="log">
					<tr class="head">
						<th align="left" width="62" style="<?php echo esc_attr( $quiet ); ?>padding:0 12px 8px 0;font-weight:400;"><?php esc_html_e( 'Date', 'maintenance-report-pro' ); ?></th>
						<th align="left" width="200" style="<?php echo esc_attr( $quiet ); ?>padding:0 12px 8px 0;font-weight:400;"><?php esc_html_e( 'Type', 'maintenance-report-pro' ); ?></th>
						<th align="left" style="<?php echo esc_attr( $quiet ); ?>padding:0 0 8px;font-weight:400;"><?php esc_html_e( 'Details', 'maintenance-report-pro' ); ?></th>
					</tr>
					<?php foreach ( $logs as $log ) : ?>
						<tr>
							<td class="meta" valign="top" style="<?php echo esc_attr( $quiet . $line ); ?>padding:11px 12px 11px 0;white-space:nowrap;"><?php echo esc_html( date_i18n( 'M j', strtotime( $log['logged_at'] ) ) ); ?></td>
							<td class="meta" valign="top" style="<?php echo esc_attr( $quiet . $line ); ?>padding:11px 12px 11px 0;"><span style="display:inline-block;width:8px;height:8px;border-radius:4px;background:<?php echo esc_attr( isset( $severity_colors[ $log['severity'] ] ) ? $severity_colors[ $log['severity'] ] : $muted ); ?>;margin-right:7px;"></span><?php echo esc_html( isset( $log_types[ $log['log_type'] ] ) ? $log_types[ $log['log_type'] ] : $log['log_type'] ); ?></td>
							<td valign="top" style="<?php echo esc_attr( $text . $line ); ?>padding:10px 0 11px;">
								<strong style="font-weight:600;"><?php echo esc_html( $log['title'] ); ?></strong>
								<?php if ( 'auto' === $log['source'] ) : ?>
									<span style="font-size:13px;color:<?php echo esc_attr( $muted ); ?>;"><?php esc_html_e( '(automatic)', 'maintenance-report-pro' ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $log['description'] ) ) : ?>
									<br><span style="color:<?php echo esc_attr( $muted ); ?>;"><?php echo nl2br( esc_html( $log['description'] ) ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
			<?php if ( $bruteforce_ips ) : ?>
				<div style="<?php echo esc_attr( $text . $line ); ?>padding-top:11px;"><?php
					echo esc_html( sprintf(
						/* translators: 1: number of brute-force attempts, 2: number of IP addresses */
						__( 'Brute-force login attempts detected: %1$d, from %2$d IP address(es).', 'maintenance-report-pro' ),
						count( $bruteforce_ips ),
						count( array_unique( $bruteforce_ips ) )
					) );
				?></div>
			<?php endif; ?>
		</td>
	</tr>

	<!-- Footer -->
	<tr>
		<td class="px sec" style="padding:36px 40px;">
			<div style="<?php echo esc_attr( $quiet ); ?>border-top:2px solid <?php echo esc_attr( $primary ); ?>;padding-top:18px;line-height:1.6;">
				<strong style="font-size:15px;font-weight:600;color:<?php echo esc_attr( $ink ); ?>;"><?php echo esc_html( $s['company_name'] ); ?></strong><br>
				<?php if ( ! empty( $s['footer_text'] ) ) : ?>
					<?php echo esc_html( $s['footer_text'] ); ?><br>
				<?php endif; ?>
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Report generated on %s', 'maintenance-report-pro' ), date_i18n( 'F j, Y, g:i a', strtotime( $period['generated'] ) ) ) );
				?>
				<br><a href="<?php echo esc_url( $data['site']['url'] ); ?>" style="color:<?php echo esc_attr( $muted ); ?>;"><?php echo esc_html( $data['site']['url'] ); ?></a>
			</div>
		</td>
	</tr>

</table>
</td></tr></table>
</body>
</html>
