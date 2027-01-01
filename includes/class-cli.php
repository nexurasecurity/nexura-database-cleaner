<?php
/**
 * WP-CLI commands: wp nexura-db <command>
 *
 * Every command uses the same engine as the admin screens: the same safety rules,
 * cleanup lock, batch cleaner, audit log and (with Pro) the automatic backup.
 *
 * @package NexuraDatabaseCleaner
 */

namespace NexuraDatabaseCleaner\Includes;

use NexuraDatabaseCleaner\Modules\Optimizer\Table_Optimizer;
use NexuraDatabaseCleaner\Modules\Options\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scan, clean and optimize the WordPress database.
 *
 * ## EXAMPLES
 *
 *     # Scan and show what can be cleaned
 *     $ wp nexura-db scan
 *
 *     # See what a cleanup would remove, without deleting anything
 *     $ wp nexura-db clean revisions spam_comments --dry-run
 *
 *     # Clean every item marked "safe"
 *     $ wp nexura-db clean --all-safe --yes
 *
 *     # Optimize every table that has overhead
 *     $ wp nexura-db optimize --all
 */
class CLI {

	/**
	 * Register the command.
	 */
	public static function register() {
		if ( class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'nexura-db', __CLASS__ );
		}
	}

	/**
	 * Run a full scan and list the items that have something to clean.
	 *
	 * ## OPTIONS
	 *
	 * [--all]
	 * : Also list items with nothing to clean.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp nexura-db scan
	 *     $ wp nexura-db scan --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function scan( $args, $assoc_args ) {
		$format = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$all    = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false );
		$scan   = Scanner::run_scan();

		$rows = array();
		foreach ( $scan['detections'] as $id => $item ) {
			if ( ! $all && (int) $item['count'] <= 0 ) {
				continue;
			}
			$rows[] = array(
				'item'  => $id,
				'title' => $item['title'],
				'risk'  => $item['risk'],
				'rows'  => (int) $item['count'],
			);
		}

		if ( 'table' !== $format ) {
			\WP_CLI\Utils\format_items(
				$format,
				array(
					array(
						'health_score'   => (int) $scan['health_score'],
						'database_size'  => $scan['db_stats']['total_size_human'],
						'cleanable_rows' => (int) $scan['total_cleanable_items'],
						'overhead'       => $scan['total_overhead_human'],
						'autoload'       => $scan['autoload']['total_human'],
						'items'          => $rows,
					),
				),
				array( 'health_score', 'database_size', 'cleanable_rows', 'overhead', 'autoload', 'items' )
			);
			return;
		}

		\WP_CLI::log(
			sprintf(
				'Health score: %d/100 | Database: %s | Cleanable rows: %s | Overhead: %s | Autoload: %s',
				(int) $scan['health_score'],
				$scan['db_stats']['total_size_human'],
				number_format_i18n( (int) $scan['total_cleanable_items'] ),
				$scan['total_overhead_human'],
				$scan['autoload']['total_human']
			)
		);

		if ( empty( $rows ) ) {
			\WP_CLI::success( 'Nothing to clean.' );
			return;
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'item', 'title', 'risk', 'rows' ) );
	}

	/**
	 * List every cleanup item ID.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * @subcommand items
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function items( $args, $assoc_args ) {
		$rows = array();
		foreach ( Detector::get_item_definitions() as $id => $def ) {
			$rows[] = array(
				'item'     => $id,
				'title'    => $def['title'],
				'category' => isset( $def['category'] ) ? $def['category'] : '',
				'risk'     => $def['risk'],
			);
		}
		\WP_CLI\Utils\format_items( \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ), $rows, array( 'item', 'title', 'category', 'risk' ) );
	}

	/**
	 * Clean one or more items in safe batches.
	 *
	 * ## OPTIONS
	 *
	 * [<item>...]
	 * : Item IDs to clean (see `wp nexura-db items`).
	 *
	 * [--all-safe]
	 * : Clean every item whose risk level is "safe".
	 *
	 * [--dry-run]
	 * : Count matching rows only. Nothing is deleted.
	 *
	 * [--batch-size=<number>]
	 * : Rows per batch.
	 * ---
	 * default: 100
	 * ---
	 *
	 * [--yes]
	 * : Skip the confirmation question.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp nexura-db clean revisions --dry-run
	 *     $ wp nexura-db clean revisions expired_transients --yes
	 *     $ wp nexura-db clean --all-safe --yes
	 *
	 * @param array $args       Item IDs.
	 * @param array $assoc_args Named arguments.
	 */
	public function clean( $args, $assoc_args ) {
		$definitions = Detector::get_item_definitions();
		$dry_run     = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$batch_size  = Safety::sanitize_batch_size( (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'batch-size', 100 ) );
		$items       = array_map( 'sanitize_key', (array) $args );

		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'all-safe', false ) ) {
			foreach ( $definitions as $id => $def ) {
				if ( Safety::RISK_SAFE === $def['risk'] ) {
					$items[] = $id;
				}
			}
		}
		$items = array_values( array_unique( $items ) );

		if ( empty( $items ) ) {
			\WP_CLI::error( 'Give at least one item ID, or use --all-safe. Run `wp nexura-db items` to see the IDs.' );
		}
		foreach ( $items as $item_id ) {
			if ( ! isset( $definitions[ $item_id ] ) ) {
				\WP_CLI::error( sprintf( 'Unknown item "%s". Run `wp nexura-db items` to see the IDs.', $item_id ) );
			}
		}

		if ( ! $dry_run ) {
			\WP_CLI::confirm( sprintf( 'Permanently delete the matching rows of %d item(s)? A backup is recommended.', count( $items ) ), $assoc_args );
		}

		$summary = array();
		$failed  = false;

		foreach ( $items as $item_id ) {
			$job_id  = '';
			$deleted = 0;
			$before  = null;
			$after   = 0;
			$status  = '';
			$guard   = 0;

			do {
				$result = Cleaner::clean_batch( $item_id, $batch_size, $dry_run, $job_id );
				if ( empty( $result['success'] ) ) {
					$status = 'FAILED: ' . ( isset( $result['message'] ) ? $result['message'] : 'unknown error' );
					$failed = true;
					break;
				}
				$job_id   = $result['job_id'];
				$before   = ( null === $before ) ? (int) $result['rows_before'] : $before;
				$deleted += (int) $result['rows_deleted'];
				$after    = (int) $result['remaining_count'];
				$status   = $result['status'];
				if ( 'FAILED' === $status ) {
					$failed = true;
				}
				++$guard;
			} while ( empty( $result['is_complete'] ) && $guard < 100000 );

			$summary[] = array(
				'item'    => $item_id,
				'before'  => (int) $before,
				'deleted' => $deleted,
				'after'   => $after,
				'status'  => $status,
			);
			\WP_CLI::log( sprintf( '%s: %s', $item_id, $status ) );
		}

		\WP_CLI\Utils\format_items( 'table', $summary, array( 'item', 'before', 'deleted', 'after', 'status' ) );

		if ( $failed ) {
			\WP_CLI::error( 'One or more items could not be cleaned.' );
		}
		\WP_CLI::success( $dry_run ? 'Dry run finished. Nothing was deleted.' : 'Cleanup finished.' );
	}

	/**
	 * Optimize tables (OPTIMIZE TABLE).
	 *
	 * ## OPTIONS
	 *
	 * [<table>...]
	 * : Table names to optimize.
	 *
	 * [--all]
	 * : Optimize every table of this site that has overhead.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp nexura-db optimize wp_options
	 *     $ wp nexura-db optimize --all
	 *
	 * @param array $args       Table names.
	 * @param array $assoc_args Named arguments.
	 */
	public function optimize( $args, $assoc_args ) {
		$tables = (array) $args;
		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'all', false ) ) {
			global $wpdb;
			foreach ( Table_Optimizer::get_optimizable_tables() as $table ) {
				// Only this site's tables, and only where space can really be given back.
				if ( ! empty( $table['has_overhead'] ) && 0 === strpos( $table['name'], $wpdb->base_prefix ) ) {
					$tables[] = $table['name'];
				}
			}
		}
		$tables = array_values( array_unique( $tables ) );
		if ( empty( $tables ) ) {
			\WP_CLI::success( 'No tables need optimizing.' );
			return;
		}

		$rows = array();
		foreach ( $tables as $table ) {
			$res    = Table_Optimizer::optimize_table( $table );
			$rows[] = array(
				'table'  => $table,
				'result' => ! empty( $res['success'] ) ? 'OK' : 'FAILED',
				'before' => isset( $res['size_before'] ) ? Database::format_size( $res['size_before'] ) : '',
				'after'  => isset( $res['size_after'] ) ? Database::format_size( $res['size_after'] ) : '',
				'note'   => isset( $res['message'] ) ? $res['message'] : '',
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'table', 'result', 'before', 'after', 'note' ) );
	}

	/**
	 * Show autoloaded options grouped by the plugin, theme or core part that owns them.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function autoload( $args, $assoc_args ) {
		$data = Options::autoload_by_source();
		$rows = array();
		foreach ( $data['groups'] as $group ) {
			$rows[] = array(
				'source'  => $group['label'],
				'status'  => ( 'plugin' === $group['type'] ) ? ( $group['active'] ? 'active' : 'inactive' ) : $group['type'],
				'options' => $group['count'],
				'size'    => $group['bytes_human'],
				'share'   => round( 100 * $group['share'], 1 ) . '%',
				'key'     => $group['key'],
			);
		}
		\WP_CLI::log( 'Total autoloaded: ' . Database::format_size( $data['total_bytes'] ) );
		\WP_CLI\Utils\format_items( \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ), $rows, array( 'source', 'status', 'options', 'size', 'share', 'key' ) );
	}

	/**
	 * Show the cleanup audit log.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : Number of entries.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function history( $args, $assoc_args ) {
		$rows = array();
		foreach ( Reporter::get_history( (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'limit', 20 ) ) as $entry ) {
			$rows[] = array(
				'date'    => $entry['date_human'],
				'item'    => $entry['item_name'],
				'job'     => $entry['job_id'],
				'deleted' => (int) $entry['rows_deleted'],
				'status'  => $entry['status'],
			);
		}
		\WP_CLI\Utils\format_items( \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' ), $rows, array( 'date', 'item', 'job', 'deleted', 'status' ) );
	}
}
