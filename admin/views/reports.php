<?php
/**
 * Reports & Audit History View
 *
 * Implements factual storage reporting, Job ID display, and verification status
 * per repot.text Sections 4, 6, 8, 32, 51, 52.
 *
 * @package NexuraDatabaseCleaner
 */

use NexuraDatabaseCleaner\Includes\Cleaner;
use NexuraDatabaseCleaner\Includes\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
include NEXURA_DATABASE_CLEANER_PATH . 'admin/views/header.php';
?>

<div class="nexdbc-content">
	<div class="nexdbc-section-title nexdbc-flex-between">
		<div>
			<h2><?php esc_html_e( 'Cleanup History & Verification Reports', 'nexura-database-cleaner' ); ?></h2>
			<p><?php esc_html_e( 'Authoritative audit trail of database maintenance operations, verified rows removed, and server status.', 'nexura-database-cleaner' ); ?></p>
			<?php
			nexura_database_cleaner_upgrade_prompt(
				__( 'History and charts stay free. Pro adds an automatic backup before every cleanup and a separate schedule for each cleaner.', 'nexura-database-cleaner' )
			);
			?>
		</div>
		<div>
			<?php if ( ! empty( $history ) ) : ?>
				<button id="nexdbc-btn-clear-history" class="button button-secondary">
					<span class="dashicons dashicons-trash"></span> <?php esc_html_e( 'Clear Audit Log', 'nexura-database-cleaner' ); ?>
				</button>
			<?php endif; ?>
		</div>
	</div>

	<?php
	$size_points   = isset( $size_snapshots ) && is_array( $size_snapshots ) ? $size_snapshots : array();
	$optimizations = isset( $optimizations ) && is_array( $optimizations ) ? array_slice( $optimizations, 0, 8 ) : array();
	$cleanups      = array();
	foreach ( (array) $history as $log_entry ) {
		if ( empty( $log_entry['dry_run'] ) && ! empty( $log_entry['rows_deleted'] ) && isset( $log_entry['rows_before'], $log_entry['rows_after'] ) && 'drop_table' !== $log_entry['item_id'] ) {
			$cleanups[] = $log_entry;
		}
		if ( count( $cleanups ) >= 8 ) {
			break;
		}
	}
	?>
	<div class="nexdbc-card nexdbc-chart-card">
		<h3 class="nexdbc-card-header"><?php esc_html_e( 'Database size over time', 'nexura-database-cleaner' ); ?></h3>
		<?php if ( count( $size_points ) < 2 ) : ?>
			<p class="nexdbc-chart-empty"><?php esc_html_e( 'A point is added after each scan, cleanup and optimization. The chart appears once there are two points.', 'nexura-database-cleaner' ); ?></p>
		<?php else : ?>
			<?php
			$first_point = reset( $size_points );
			$last_point  = end( $size_points );
			$values      = wp_list_pluck( $size_points, 'bytes' );
			$min_bytes   = min( $values );
			$max_bytes   = max( $values );
			$span        = max( 1, $max_bytes - $min_bytes );
			$chart_w     = 600;
			$chart_h     = 160;
			$pad_x       = 8;
			$pad_y       = 14;
			$step        = ( $chart_w - 2 * $pad_x ) / max( 1, count( $size_points ) - 1 );
			$coords      = array();
			foreach ( $size_points as $point_index => $point ) {
				$x        = $pad_x + $point_index * $step;
				$y        = $pad_y + ( 1 - ( ( $point['bytes'] - $min_bytes ) / $span ) ) * ( $chart_h - 2 * $pad_y );
				$coords[] = array( round( $x, 1 ), round( $y, 1 ), $point );
			}
			$change       = $last_point['bytes'] - $first_point['bytes'];
			$change_label = ( $change < 0 ? '−' : '+' ) . Database::format_size( abs( $change ) );
			$reasons      = array(
				'scan'     => __( 'Scan', 'nexura-database-cleaner' ),
				'cleanup'  => __( 'Cleanup', 'nexura-database-cleaner' ),
				'optimize' => __( 'Optimization', 'nexura-database-cleaner' ),
			);
			?>
			<div class="nexdbc-chart-stats">
				<div><span><?php esc_html_e( 'Now', 'nexura-database-cleaner' ); ?></span><strong><?php echo esc_html( Database::format_size( $last_point['bytes'] ) ); ?></strong></div>
				<div>
					<span>
						<?php
						/* translators: %s: date of the first record */
						printf( esc_html__( 'First record (%s)', 'nexura-database-cleaner' ), esc_html( wp_date( get_option( 'date_format' ), $first_point['t'] ) ) );
						?>
					</span>
					<strong><?php echo esc_html( Database::format_size( $first_point['bytes'] ) ); ?></strong>
				</div>
				<div><span><?php esc_html_e( 'Change', 'nexura-database-cleaner' ); ?></span><strong><?php echo esc_html( $change_label ); ?></strong></div>
			</div>
			<div class="nexdbc-line-chart">
				<div class="nexdbc-line-axis">
					<span><?php echo esc_html( Database::format_size( $max_bytes ) ); ?></span>
					<span><?php echo esc_html( Database::format_size( $min_bytes ) ); ?></span>
				</div>
				<svg viewBox="0 0 <?php echo esc_attr( $chart_w ); ?> <?php echo esc_attr( $chart_h ); ?>" role="img" aria-label="<?php esc_attr_e( 'Database size over time', 'nexura-database-cleaner' ); ?>">
					<line x1="0" y1="<?php echo esc_attr( $pad_y ); ?>" x2="<?php echo esc_attr( $chart_w ); ?>" y2="<?php echo esc_attr( $pad_y ); ?>" class="nexdbc-grid" />
					<line x1="0" y1="<?php echo esc_attr( $chart_h - $pad_y ); ?>" x2="<?php echo esc_attr( $chart_w ); ?>" y2="<?php echo esc_attr( $chart_h - $pad_y ); ?>" class="nexdbc-grid" />
					<polyline class="nexdbc-line" points="<?php echo esc_attr( implode( ' ', array_map( static function ( $c ) { return $c[0] . ',' . $c[1]; }, $coords ) ) ); ?>" />
					<?php foreach ( $coords as $coord ) : ?>
						<?php
						$tip = sprintf(
							'%1$s · %2$s · %3$s',
							wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $coord[2]['t'] ),
							Database::format_size( $coord[2]['bytes'] ),
							isset( $reasons[ $coord[2]['reason'] ] ) ? $reasons[ $coord[2]['reason'] ] : $coord[2]['reason']
						);
						?>
						<g class="nexdbc-point" tabindex="0">
							<title><?php echo esc_html( $tip ); ?></title>
							<circle class="nexdbc-point-hit" cx="<?php echo esc_attr( $coord[0] ); ?>" cy="<?php echo esc_attr( $coord[1] ); ?>" r="10" />
							<circle class="nexdbc-point-dot" cx="<?php echo esc_attr( $coord[0] ); ?>" cy="<?php echo esc_attr( $coord[1] ); ?>" r="4" />
						</g>
					<?php endforeach; ?>
				</svg>
			</div>
			<p class="nexdbc-chart-note"><?php esc_html_e( 'Size is data + indexes as reported by MySQL. InnoDB keeps the space of deleted rows inside the table until the table is optimized, so the drop usually shows after an optimization.', 'nexura-database-cleaner' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="nexdbc-card nexdbc-chart-card">
		<h3 class="nexdbc-card-header"><?php esc_html_e( 'Before and after', 'nexura-database-cleaner' ); ?></h3>
		<?php if ( empty( $optimizations ) && empty( $cleanups ) ) : ?>
			<p class="nexdbc-chart-empty"><?php esc_html_e( 'Run a cleanup or optimize a table to see the before and after here.', 'nexura-database-cleaner' ); ?></p>
		<?php else : ?>
			<div class="nexdbc-legend">
				<span><i class="nexdbc-swatch nexdbc-swatch-before"></i><?php esc_html_e( 'Before', 'nexura-database-cleaner' ); ?></span>
				<span><i class="nexdbc-swatch nexdbc-swatch-after"></i><?php esc_html_e( 'After', 'nexura-database-cleaner' ); ?></span>
			</div>
			<div class="nexdbc-ba-grid">
				<?php if ( ! empty( $optimizations ) ) : ?>
					<div>
						<h4><?php esc_html_e( 'Optimized tables (size on disk)', 'nexura-database-cleaner' ); ?></h4>
						<?php $max_opt = max( 1, max( wp_list_pluck( $optimizations, 'before' ) ) ); ?>
						<?php foreach ( $optimizations as $opt_row ) : ?>
							<?php $saved = max( 0, $opt_row['before'] - $opt_row['after'] ); ?>
							<div class="nexdbc-ba-row">
								<div class="nexdbc-ba-label">
									<code><?php echo esc_html( $opt_row['table'] ); ?></code>
									<span>
										<?php
										/* translators: %s: size freed */
										echo esc_html( $saved > 0 ? sprintf( __( 'freed %s', 'nexura-database-cleaner' ), Database::format_size( $saved ) ) : __( 'already compact', 'nexura-database-cleaner' ) );
										?>
									</span>
								</div>
								<div class="nexdbc-ba-bars">
									<div class="nexdbc-bar nexdbc-bar-before" style="width: <?php echo esc_attr( max( 1, round( 100 * $opt_row['before'] / $max_opt, 2 ) ) ); ?>%;" title="<?php echo esc_attr( Database::format_size( $opt_row['before'] ) ); ?>"></div>
									<div class="nexdbc-bar nexdbc-bar-after" style="width: <?php echo esc_attr( max( 1, round( 100 * $opt_row['after'] / $max_opt, 2 ) ) ); ?>%;" title="<?php echo esc_attr( Database::format_size( $opt_row['after'] ) ); ?>"></div>
								</div>
								<div class="nexdbc-ba-values"><?php echo esc_html( Database::format_size( $opt_row['before'] ) . ' → ' . Database::format_size( $opt_row['after'] ) ); ?></div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<?php if ( ! empty( $cleanups ) ) : ?>
					<div>
						<h4><?php esc_html_e( 'Recent cleanups (matching rows)', 'nexura-database-cleaner' ); ?></h4>
						<?php foreach ( $cleanups as $clean_row ) : ?>
							<?php $max_rows = max( 1, (int) $clean_row['rows_before'] ); ?>
							<div class="nexdbc-ba-row">
								<div class="nexdbc-ba-label">
									<strong><?php echo esc_html( ! empty( $clean_row['item_name'] ) ? $clean_row['item_name'] : $clean_row['item_id'] ); ?></strong>
									<span><?php echo esc_html( ! empty( $clean_row['bytes_estimated'] ) ? Cleaner::storage_label( $clean_row['bytes_estimated'] ) : $clean_row['date_human'] ); ?></span>
								</div>
								<div class="nexdbc-ba-bars">
									<div class="nexdbc-bar nexdbc-bar-before" style="width: 100%;" title="<?php echo esc_attr( number_format_i18n( $clean_row['rows_before'] ) ); ?>"></div>
									<div class="nexdbc-bar nexdbc-bar-after" style="width: <?php echo esc_attr( max( 0.5, round( 100 * $clean_row['rows_after'] / $max_rows, 2 ) ) ); ?>%;" title="<?php echo esc_attr( number_format_i18n( $clean_row['rows_after'] ) ); ?>"></div>
								</div>
								<div class="nexdbc-ba-values">
									<?php
									/* translators: 1: rows before, 2: rows after */
									printf( esc_html__( '%1$s → %2$s rows', 'nexura-database-cleaner' ), esc_html( number_format_i18n( $clean_row['rows_before'] ) ), esc_html( number_format_i18n( $clean_row['rows_after'] ) ) );
									?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>

	<div class="nexdbc-card">
		<table class="wp-list-table widefat fixed striped nexdbc-table">
			<thead>
				<tr>
					<th style="width: 18%;"><?php esc_html_e( 'Date & Time', 'nexura-database-cleaner' ); ?></th>
					<th style="width: 25%;"><?php esc_html_e( 'Item Processed', 'nexura-database-cleaner' ); ?></th>
					<th style="width: 15%;"><?php esc_html_e( 'Job ID', 'nexura-database-cleaner' ); ?></th>
					<th style="width: 14%;"><?php esc_html_e( 'Rows Deleted', 'nexura-database-cleaner' ); ?></th>
					<th style="width: 14%;"><?php esc_html_e( 'Storage Status', 'nexura-database-cleaner' ); ?></th>
					<th style="width: 14%;"><?php esc_html_e( 'Verification', 'nexura-database-cleaner' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $history ) ) : ?>
					<tr>
						<td colspan="6" class="nexdbc-empty-notice-table">
							<span class="dashicons dashicons-clock nexdbc-icon-muted"></span>
							<p><?php esc_html_e( 'No cleanup operations logged yet. Run a cleanup operation to generate an audit report.', 'nexura-database-cleaner' ); ?></p>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $history as $entry ) : ?>
						<?php
						$status       = ! empty( $entry['status'] ) ? $entry['status'] : 'SUCCESS';
						$verification = ! empty( $entry['verification'] ) ? $entry['verification'] : 'Passed';
						$is_dry_run   = ! empty( $entry['dry_run'] ) || 'DRY_RUN' === $status;
						$badge_class  = 'nexdbc-badge-safe';
						if ( 'PARTIAL' === $status ) {
							$badge_class = 'nexdbc-badge-medium';
						} elseif ( 'FAILED' === $status ) {
							$badge_class = 'nexdbc-badge-high';
						} elseif ( $is_dry_run ) {
							$badge_class = 'nexdbc-badge-low';
						}
						?>
						<tr>
							<td><?php echo esc_html( $entry['date_human'] ); ?></td>
							<td>
								<strong><?php echo esc_html( ! empty( $entry['item_name'] ) ? $entry['item_name'] : $entry['item_id'] ); ?></strong>
								<?php if ( $is_dry_run ) : ?>
									<span class="nexdbc-badge nexdbc-badge-low" style="margin-left: 5px;"><?php esc_html_e( 'Dry Run', 'nexura-database-cleaner' ); ?></span>
								<?php endif; ?>
							</td>
							<td><code><?php echo esc_html( ! empty( $entry['job_id'] ) ? $entry['job_id'] : '—' ); ?></code></td>
							<td>
								<strong><?php echo esc_html( number_format_i18n( ! empty( $entry['rows_deleted'] ) ? $entry['rows_deleted'] : ( ! empty( $entry['rows_cleaned'] ) ? $entry['rows_cleaned'] : 0 ) ) ); ?></strong>
								<?php if ( isset( $entry['rows_before'] ) && isset( $entry['rows_after'] ) ) : ?>
									<div style="font-size: 11px; color: #646970;">
										<?php
										/* translators: 1: row count before cleanup, 2: row count after cleanup */
										printf( esc_html__( 'Before: %1$s | After: %2$s', 'nexura-database-cleaner' ), esc_html( number_format_i18n( $entry['rows_before'] ) ), esc_html( number_format_i18n( $entry['rows_after'] ) ) );
										?>
									</div>
								<?php endif; ?>
							</td>
							<td>
								<span style="font-size: 12px; color: #50575e;">
									<?php echo esc_html( ! empty( $entry['storage_status'] ) ? $entry['storage_status'] : ( ! empty( $entry['freed_human'] ) ? $entry['freed_human'] : __( 'Not measured', 'nexura-database-cleaner' ) ) ); ?>
								</span>
							</td>
							<td>
								<span class="nexdbc-badge <?php echo esc_attr( $badge_class ); ?>">
									<span class="dashicons <?php echo 'FAILED' === $status ? 'dashicons-warning' : 'dashicons-yes'; ?>"></span> <?php echo esc_html( $status ); ?> (<?php echo esc_html( $verification ); ?>)
								</span>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>

<?php
include NEXURA_DATABASE_CLEANER_PATH . 'admin/views/footer.php';
