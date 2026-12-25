<?php
/**
 * Maintenance Log view (add + list manual & auto entries).
 *
 * @var array $logs
 * @var array $uptime_events Downtime this month.
 *
 * @package MaintenanceReportPro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$types      = MRP_Logger::types();
$severities = MRP_Logger::severities();
$msg        = isset( $_GET['mrp_msg'] ) ? sanitize_text_field( $_GET['mrp_msg'] ) : '';
?>
<div class="wrap mrp-wrap">
	<h1 class="mrp-title">Maintenance Log</h1>
	<p class="mrp-sub">Record security fixes, backups, optimizations and notes. Brute-force attempts are added automatically.</p>

	<?php if ( 'log_added' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p>Log entry added.</p></div>
	<?php elseif ( 'log_deleted' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p>Log entry deleted.</p></div>
	<?php elseif ( 'logs_deleted' === $msg ) :
		$count = absint( $_GET['mrp_count'] ?? 0 ); ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( _n( '%d log entry deleted.', '%d log entries deleted.', $count, 'maintenance-report-pro' ), $count ) ); ?></p></div>
	<?php elseif ( 'none_selected' === $msg ) : ?>
		<div class="notice notice-warning is-dismissible"><p>No entries were selected, so nothing was deleted.</p></div>
	<?php elseif ( 'downtime_added' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p>Downtime entry added.</p></div>
	<?php elseif ( 'downtime_deleted' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p>Downtime entry deleted.</p></div>
	<?php elseif ( 'downtimes_deleted' === $msg ) :
		$count = absint( $_GET['mrp_count'] ?? 0 ); ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sprintf( _n( '%d downtime entry deleted.', '%d downtime entries deleted.', $count, 'maintenance-report-pro' ), $count ) ); ?></p></div>
	<?php endif; ?>

	<div class="mrp-cards-row">
		<!-- Add form -->
		<div class="mrp-card mrp-card-narrow">
			<h2>Add Log Entry</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mrp_add_log' ); ?>
				<input type="hidden" name="action" value="mrp_add_log">

				<label class="mrp-field">
					<span>Type</span>
					<select name="log_type">
						<?php foreach ( $types as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="mrp-field">
					<span>Severity</span>
					<select name="severity">
						<?php foreach ( $severities as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="mrp-field">
					<span>Title</span>
					<input type="text" name="title" required placeholder="e.g. Patched XSS vulnerability in contact form">
				</label>

				<label class="mrp-field">
					<span>Description</span>
					<textarea name="description" rows="3" placeholder="Optional details..."></textarea>
				</label>

				<label class="mrp-field">
					<span>Date</span>
					<input type="date" name="logged_at" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
				</label>

				<button type="submit" class="button button-primary">Add Entry</button>
			</form>
		</div>

		<!-- List -->
		<div class="mrp-card">
			<h2>Entries <span class="mrp-count"><?php echo esc_html( number_format_i18n( $total ) ); ?></span></h2>
			<?php if ( empty( $logs ) ) : ?>
				<p class="mrp-muted">No log entries yet.</p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mrp-bulk-form" data-one="log entry" data-many="log entries">
				<?php wp_nonce_field( 'mrp_bulk_delete_logs' ); ?>
				<input type="hidden" name="action" value="mrp_bulk_delete_logs">
				<input type="hidden" name="paged" value="<?php echo esc_attr( $paged ); ?>">
				<div class="mrp-bulkbar">
					<button type="submit" class="button mrp-bulk-delete">Delete all selected</button>
					<span class="mrp-muted">Entries stay until you delete them. Deleting one also removes it from that month's report.</span>
				</div>
				<table class="mrp-table mrp-logtable">
					<thead>
						<tr><th class="mrp-cb"><input type="checkbox" class="mrp-select-all" aria-label="Select all entries on this page"></th><th>Date</th><th>Type</th><th>Severity</th><th>Title</th><th></th></tr>
					</thead>
					<tbody>
						<?php foreach ( $logs as $log ) :
							$sev_class = 'mrp-sev-' . esc_attr( $log['severity'] ); ?>
							<tr>
								<td class="mrp-cb"><input type="checkbox" name="log_ids[]" value="<?php echo esc_attr( $log['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( 'Select "%s"', $log['title'] ) ); ?>"></td>
								<td class="mrp-muted mrp-nowrap"><?php echo esc_html( date_i18n( 'M j, Y', strtotime( $log['logged_at'] ) ) ); ?></td>
								<td><?php echo esc_html( isset( $types[ $log['log_type'] ] ) ? $types[ $log['log_type'] ] : $log['log_type'] ); ?>
									<?php if ( 'auto' === $log['source'] ) : ?><span class="mrp-auto">AUTO</span><?php endif; ?>
								</td>
								<td><span class="mrp-sev <?php echo $sev_class; ?>"><?php echo esc_html( ucfirst( $log['severity'] ) ); ?></span></td>
								<td>
									<strong><?php echo esc_html( $log['title'] ); ?></strong>
									<?php if ( ! empty( $log['description'] ) ) : ?>
										<br><span class="mrp-muted"><?php echo esc_html( wp_trim_words( $log['description'], 18 ) ); ?></span>
									<?php endif; ?>
								</td>
								<td class="mrp-right">
									<a class="mrp-del" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mrp_delete_log&id=' . $log['id'] ), 'mrp_delete_log_' . $log['id'] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( 'Delete "%s"', $log['title'] ) ); ?>" data-mrp-confirm="Delete this log entry?">Delete</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</form>
				<?php if ( $pages > 1 ) : ?>
					<div class="mrp-pagination">
						<?php
						echo wp_kses_post( paginate_links( array(
							'base'    => add_query_arg( 'paged', '%#%', admin_url( 'admin.php?page=mrp-logs' ) ),
							'format'  => '',
							'current' => $paged,
							'total'   => $pages,
						) ) );
						?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</div>

	<!-- ===== UPTIME / DOWNTIME ===== -->
	<h2 class="mrp-title" style="font-size:18px;margin-top:30px;">Uptime &amp; Downtime</h2>
	<p class="mrp-sub">Log planned or host downtime here so the report reflects it. Automatic measuring can be switched on in Settings.</p>

	<div class="mrp-cards-row">
		<div class="mrp-card mrp-card-narrow">
			<h2>Log Downtime</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mrp_add_downtime' ); ?>
				<input type="hidden" name="action" value="mrp_add_downtime">

				<label class="mrp-field">
					<span>Date</span>
					<input type="date" name="logged_at" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
				</label>
				<label class="mrp-field">
					<span>Duration (minutes)</span>
					<input type="number" min="1" name="minutes" value="" placeholder="e.g. 45" required>
				</label>
				<label class="mrp-field">
					<span>Reason / note</span>
					<input type="text" name="note" placeholder="e.g. Host maintenance window">
				</label>
				<button type="submit" class="button button-primary">Add Downtime</button>
			</form>
		</div>

		<div class="mrp-card">
			<h2>Downtime This Month</h2>
			<?php if ( empty( $uptime_events ) ) : ?>
				<p class="mrp-muted">No downtime recorded this month.</p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mrp-bulk-form" data-one="downtime entry" data-many="downtime entries">
				<?php wp_nonce_field( 'mrp_bulk_delete_downtime' ); ?>
				<input type="hidden" name="action" value="mrp_bulk_delete_downtime">
				<div class="mrp-bulkbar">
					<button type="submit" class="button mrp-bulk-delete">Delete all selected</button>
					<span class="mrp-muted">Deleting an entry also removes it from this month's uptime.</span>
				</div>
				<table class="mrp-table mrp-logtable">
					<thead><tr><th class="mrp-cb"><input type="checkbox" class="mrp-select-all" aria-label="Select all downtime entries"></th><th>When</th><th>Duration</th><th>Note</th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $uptime_events as $ev ) : ?>
						<tr>
							<td class="mrp-cb"><input type="checkbox" name="downtime_ids[]" value="<?php echo esc_attr( $ev['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( 'Select "%s"', $ev['note'] ) ); ?>"></td>
							<td class="mrp-muted"><?php echo esc_html( date_i18n( 'M j, Y g:ia', strtotime( $ev['logged_at'] ) ) ); ?></td>
							<td><strong><?php echo esc_html( MRP_Uptime_Monitor::humanize( $ev['minutes'] ) ); ?></strong></td>
							<td><?php echo esc_html( $ev['note'] ); ?></td>
							<td class="mrp-right">
								<a class="mrp-del" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mrp_delete_downtime&id=' . $ev['id'] ), 'mrp_delete_downtime_' . $ev['id'] ) ); ?>" data-mrp-confirm="Delete this downtime entry?">Delete</a>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</form>
			<?php endif; ?>
		</div>
	</div>
</div>
