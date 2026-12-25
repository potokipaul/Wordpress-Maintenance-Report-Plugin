<?php
/**
 * Dashboard view.
 *
 * @var array $data      Collected data.
 * @var int   $year      Selected year.
 * @var int   $month     Selected month.
 * @var mixed $last_sent Last-sent info.
 * @var array $settings  Plugin settings.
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
$now      = new DateTimeImmutable( 'now', wp_timezone() );
$is_now   = $now->format( 'Y-n' ) === $year . '-' . $month;

// Last 12 months. Counting back from the 1st: "-1 month" from the 31st skips months.
$months = array();
for ( $i = 0; $i < 12; $i++ ) {
	$first = $now->modify( 'first day of this month' )->modify( "-{$i} months" );

	$months[ $first->format( 'Y-n' ) ] = wp_date( 'F Y', $first->getTimestamp() );
}

// Everything that was updated, newest first.
$updates = array();
foreach ( array(
	__( 'WordPress', 'maintenance-report-pro' ) => $core['history'],
	__( 'Plugin', 'maintenance-report-pro' )    => $plugins['history'],
	__( 'Theme', 'maintenance-report-pro' )     => $themes['history'],
) as $type => $rows ) {
	foreach ( $rows as $row ) {
		$row['type'] = $type;
		$updates[]   = $row;
	}
}
usort( $updates, function ( $a, $b ) {
	return strcmp( $b['updated_at'], $a['updated_at'] );
} );

// Activity lists; empty rows are left out.
$content_rows = array();
foreach ( $content['by_type'] as $row ) {
	$content_rows[ $row['label'] ] = (int) $row['count'];
}
$content_rows[ __( 'Media uploads', 'maintenance-report-pro' ) ] = (int) $content['media'];
$content_rows[ __( 'Comments', 'maintenance-report-pro' ) ]      = (int) $content['comments'];

$lists = array(
	array(
		'title' => __( 'Content activity', 'maintenance-report-pro' ),
		'empty' => __( 'Nothing was published or uploaded this month.', 'maintenance-report-pro' ),
		'rows'  => array_filter( $content_rows ),
	),
	array(
		'title' => __( 'Security', 'maintenance-report-pro' ),
		'empty' => __( 'No security activity was recorded this month.', 'maintenance-report-pro' ),
		'rows'  => array_filter( array(
			__( 'Failed logins', 'maintenance-report-pro' )        => (int) $security['failed_logins'],
			__( 'Brute-force attempts', 'maintenance-report-pro' ) => (int) $security['bruteforce'],
			__( 'Security fixes', 'maintenance-report-pro' )       => (int) $security['security_fix'],
			__( 'Malware removed', 'maintenance-report-pro' )      => (int) $security['malware'],
			__( 'Backups', 'maintenance-report-pro' )              => (int) $security['backup'],
		) ),
	),
);

$status = array(
	array( 'WordPress', 'v' . $core['current'], $core['update_available'] ? 1 : 0 ),
	array(
		__( 'Plugins', 'maintenance-report-pro' ),
		/* translators: 1: active plugins, 2: installed plugins */
		sprintf( __( '%1$d active of %2$d', 'maintenance-report-pro' ), $plugins['active'], $plugins['total'] ),
		(int) $plugins['pending_count'],
	),
	array( __( 'Themes', 'maintenance-report-pro' ), $themes['active'], (int) $themes['pending_count'] ),
);

$level     = $health['score'] >= 90 ? 'good' : ( $health['score'] >= 75 ? 'fair' : 'poor' );
$next_slot = MRP_Plugin::next_slot( $settings, $now );
$view_url  = wp_nonce_url( admin_url( 'admin-post.php?action=mrp_view_report&mrp_year=' . $year . '&mrp_month=' . $month ), 'mrp_view_report' );
$msg       = isset( $_GET['mrp_msg'] ) ? sanitize_key( $_GET['mrp_msg'] ) : '';
?>
<div class="wrap mrp-wrap">

	<div class="mrp-topbar">
		<h1 class="mrp-title"><?php esc_html_e( 'Maintenance Report', 'maintenance-report-pro' ); ?></h1>

		<div class="mrp-actions">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="mrp-dashboard">
				<select name="mrp_period" class="mrp-period" aria-label="<?php esc_attr_e( 'Report month', 'maintenance-report-pro' ); ?>">
					<?php foreach ( $months as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $year . '-' . $month ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<noscript><button class="button"><?php esc_html_e( 'Show', 'maintenance-report-pro' ); ?></button></noscript>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mrp_send_test' ); ?>
				<input type="hidden" name="action" value="mrp_send_test">
				<input type="hidden" name="mrp_year" value="<?php echo esc_attr( $year ); ?>">
				<input type="hidden" name="mrp_month" value="<?php echo esc_attr( $month ); ?>">
				<button type="submit" class="button" data-mrp-confirm="<?php
					/* translators: 1: month, 2: email addresses */
					echo esc_attr( sprintf( __( 'Email the %1$s report to %2$s?', 'maintenance-report-pro' ), $data['period']['label'], $settings['recipients'] ) );
				?>"><?php esc_html_e( 'Email report', 'maintenance-report-pro' ); ?></button>
			</form>
			<a class="button button-primary" target="_blank" href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View / save PDF', 'maintenance-report-pro' ); ?></a>
		</div>
	</div>

	<?php if ( 'sent' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Report emailed.', 'maintenance-report-pro' ); ?></p></div>
	<?php elseif ( 'send_failed' === $msg ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'The email could not be sent. Check the recipients in Settings and your site\'s mail (SMTP) setup.', 'maintenance-report-pro' ); ?></p></div>
	<?php endif; ?>

	<section class="mrp-card mrp-summary">
		<div class="mrp-health mrp-<?php echo esc_attr( $level ); ?>">
			<svg class="mrp-ring" viewBox="0 0 100 100" role="img" aria-label="<?php echo esc_attr( sprintf( __( 'Health score: %d out of 100', 'maintenance-report-pro' ), $health['score'] ) ); ?>">
				<circle cx="50" cy="50" r="44" pathLength="100"/>
				<circle class="mrp-ring-value" cx="50" cy="50" r="44" pathLength="100" stroke-dasharray="<?php echo (int) $health['score']; ?> 100" transform="rotate(-90 50 50)"/>
				<text x="50" y="51" text-anchor="middle" dominant-baseline="middle"><?php echo (int) $health['score']; ?></text>
			</svg>
			<div>
				<h2><?php esc_html_e( 'Site health', 'maintenance-report-pro' ); ?></h2>
				<p class="mrp-grade"><?php echo esc_html( $health['grade'] ); ?></p>
				<p class="mrp-muted"><?php echo esc_html( $health['reasons'] ? implode( '. ', $health['reasons'] ) . '.' : __( 'Everything is up to date.', 'maintenance-report-pro' ) ); ?></p>
			</div>
		</div>

		<dl class="mrp-stats">
			<div>
				<dt><?php esc_html_e( 'Updates installed', 'maintenance-report-pro' ); ?></dt>
				<dd><?php echo esc_html( number_format_i18n( count( $updates ) ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Posts and pages', 'maintenance-report-pro' ); ?></dt>
				<dd><?php echo esc_html( number_format_i18n( $content['total'] ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Failed logins', 'maintenance-report-pro' ); ?></dt>
				<dd><?php echo esc_html( number_format_i18n( $security['failed_logins'] ) ); ?></dd>
			</div>
			<div>
				<dt><?php esc_html_e( 'Uptime', 'maintenance-report-pro' ); ?></dt>
				<dd><?php echo esc_html( $uptime['percent'] ); ?>%</dd>
				<?php if ( $uptime['downtime_minutes'] ) : ?>
					<dd class="mrp-muted"><?php echo esc_html( sprintf( __( '%s down', 'maintenance-report-pro' ), MRP_Uptime_Monitor::humanize( $uptime['downtime_minutes'] ) ) ); ?></dd>
				<?php endif; ?>
			</div>
		</dl>
	</section>

	<div class="mrp-grid">
		<section class="mrp-card">
			<h2><?php esc_html_e( 'Updates installed', 'maintenance-report-pro' ); ?></h2>
			<?php if ( empty( $updates ) ) : ?>
				<p class="mrp-muted"><?php esc_html_e( 'No updates were recorded this month. Updates are tracked from the moment this plugin is active.', 'maintenance-report-pro' ); ?></p>
			<?php else : ?>
				<table class="mrp-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Name', 'maintenance-report-pro' ); ?></th>
							<th><?php esc_html_e( 'Version', 'maintenance-report-pro' ); ?></th>
							<th class="mrp-right"><?php esc_html_e( 'Date', 'maintenance-report-pro' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $updates as $u ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $u['item_name'] ); ?></strong><?php if ( 'core' !== $u['item_type'] ) : ?> <span class="mrp-muted"><?php echo esc_html( $u['type'] ); ?></span><?php endif; ?></td>
								<td class="mrp-num"><span class="mrp-muted"><?php echo esc_html( $u['version_from'] ); ?> →</span> <?php echo esc_html( $u['version_to'] ); ?></td>
								<td class="mrp-right mrp-muted mrp-nowrap"><?php echo esc_html( date_i18n( 'M j', strtotime( $u['updated_at'] ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>

		<section class="mrp-card">
			<h2><?php esc_html_e( 'Pending updates', 'maintenance-report-pro' ); ?></h2>
			<table class="mrp-table">
				<?php foreach ( $status as list( $name, $detail, $pending ) ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $name ); ?></strong><br><span class="mrp-muted"><?php echo esc_html( $detail ); ?></span></td>
						<td class="mrp-right">
							<?php if ( $pending ) : ?>
								<span class="mrp-badge mrp-badge-warn"><?php echo esc_html( sprintf( __( '%d pending', 'maintenance-report-pro' ), $pending ) ); ?></span>
							<?php else : ?>
								<span class="mrp-badge mrp-badge-ok"><?php esc_html_e( 'Up to date', 'maintenance-report-pro' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php if ( ! $is_now ) : ?>
				<p class="mrp-muted"><?php echo esc_html( sprintf( __( 'Health and pending updates as of %s.', 'maintenance-report-pro' ), date_i18n( 'F j, Y', strtotime( $data['status_as_of'] ) ) ) ); ?></p>
			<?php elseif ( array_sum( array_column( $status, 2 ) ) && current_user_can( 'update_core' ) ) : ?>
				<p><a href="<?php echo esc_url( self_admin_url( 'update-core.php' ) ); ?>"><?php esc_html_e( 'Go to Updates', 'maintenance-report-pro' ); ?></a></p>
			<?php endif; ?>
		</section>

		<?php foreach ( $lists as $list ) : ?>
			<section class="mrp-card mrp-half">
				<h2><?php echo esc_html( $list['title'] ); ?></h2>
				<?php if ( empty( $list['rows'] ) ) : ?>
					<p class="mrp-muted"><?php echo esc_html( $list['empty'] ); ?></p>
				<?php else : ?>
					<ul class="mrp-bars">
						<?php foreach ( $list['rows'] as $label => $value ) : ?>
							<li>
								<span><?php echo esc_html( $label ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $value ) ); ?></strong>
								<i style="width:<?php echo esc_attr( max( 1, round( $value / max( $list['rows'] ) * 100 ) ) ); ?>%"></i>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>

	<p class="mrp-muted mrp-delivery">
		<?php
		if ( empty( $settings['auto_email'] ) ) {
			esc_html_e( 'Automatic emails are off.', 'maintenance-report-pro' );
		} else {
			/* translators: 1: month, 2: date */
			echo esc_html( sprintf( __( 'The %1$s report will be emailed on %2$s.', 'maintenance-report-pro' ), wp_date( 'F', $next_slot['period']->getTimestamp() ), wp_date( 'F j', $next_slot['due']->getTimestamp() ) ) );
		}
		if ( is_array( $last_sent ) && ! empty( $last_sent['time'] ) ) {
			$sent_on = date_i18n( 'F j', strtotime( $last_sent['time'] ) );
			echo ' ' . esc_html( empty( $last_sent['ok'] )
				/* translators: 1: month, 2: date */
				? sprintf( __( 'The last attempt (%1$s, on %2$s) failed.', 'maintenance-report-pro' ), $last_sent['period'], $sent_on )
				/* translators: 1: month, 2: date, 3: email addresses */
				: sprintf( __( 'Last sent: %1$s, on %2$s, to %3$s.', 'maintenance-report-pro' ), $last_sent['period'], $sent_on, $last_sent['to'] ) );
		}
		?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=mrp-settings' ) ); ?>"><?php esc_html_e( 'Change in Settings', 'maintenance-report-pro' ); ?></a>
	</p>
</div>
