<?php
/**
 * Database size history and before/after records.
 *
 * Keeps two small, non-autoloaded records:
 * - a size snapshot of the whole database after each scan, cleanup and optimization;
 * - the before/after size of the last optimized tables.
 *
 * Sizes come from MySQL table statistics (data + index length). InnoDB does not give
 * disk space back after DELETE until the table is optimized, so cleanups mostly show
 * their effect in row counts, and optimizations show it in bytes.
 *
 * @package NexuraDatabaseCleaner
 */

namespace NexuraDatabaseCleaner\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery
class Size_Tracker {

	const OPTION_SNAPSHOTS     = 'nexura_database_cleaner_size_history';
	const OPTION_OPTIMIZATIONS = 'nexura_database_cleaner_optimize_log';
	const MAX_SNAPSHOTS        = 60;
	const MAX_OPTIMIZATIONS    = 20;

	/**
	 * Cached list of tables in the current database.
	 *
	 * @var string[]|null
	 */
	private static $tables = null;

	/**
	 * Names of every table in the current database.
	 *
	 * @param bool $refresh Re-read the list.
	 * @return string[]
	 */
	public static function existing_tables( $refresh = false ) {
		global $wpdb;

		if ( null === self::$tables || $refresh ) {
			$list         = $wpdb->get_col( 'SHOW TABLES' );
			self::$tables = is_array( $list ) ? array_map( 'strval', $list ) : array();
		}

		return self::$tables;
	}

	/**
	 * Size statistics for the given tables.
	 *
	 * @param string[] $tables Full table names.
	 * @return array<string,array{bytes:float,avg_row:float,rows:int}>
	 */
	public static function table_sizes( $tables ) {
		global $wpdb;

		$tables = array_values( array_filter( array_map( 'strval', (array) $tables ) ) );
		if ( empty( $tables ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a list of %s.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT TABLE_NAME AS name, DATA_LENGTH AS data_length, INDEX_LENGTH AS index_length, AVG_ROW_LENGTH AS avg_row, TABLE_ROWS AS table_rows
				 FROM information_schema.TABLES
				 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$placeholders})",
				$tables
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		$sizes = array();
		foreach ( (array) $rows as $row ) {
			$sizes[ $row['name'] ] = array(
				'bytes'   => (float) $row['data_length'] + (float) $row['index_length'],
				'avg_row' => (float) $row['avg_row'],
				'rows'    => (int) $row['table_rows'],
			);
		}

		return $sizes;
	}

	/**
	 * Total size (data + index) of the given tables.
	 *
	 * @param string[] $tables Full table names.
	 * @return float
	 */
	public static function total_bytes( $tables ) {
		$total = 0.0;
		foreach ( self::table_sizes( $tables ) as $size ) {
			$total += $size['bytes'];
		}
		return $total;
	}

	/**
	 * Rough size of the row data a cleanup removed: rows x average row length of the
	 * item's main table. It is an estimate and is always labelled as one.
	 *
	 * @param string[] $tables Item tables; the first one is the main table.
	 * @param int      $rows   Rows removed.
	 * @return float
	 */
	public static function estimate_removed_bytes( $tables, $rows ) {
		$tables = array_values( (array) $tables );
		if ( empty( $tables ) || $rows <= 0 ) {
			return 0.0;
		}
		$sizes = self::table_sizes( array( $tables[0] ) );
		if ( empty( $sizes[ $tables[0] ]['avg_row'] ) ) {
			return 0.0;
		}
		return (float) $rows * $sizes[ $tables[0] ]['avg_row'];
	}

	/**
	 * Store a whole-database size snapshot.
	 *
	 * Snapshots closer than five minutes apart replace each other, so a bulk
	 * optimization of 40 tables leaves one point, not 40.
	 *
	 * @param string     $reason scan|cleanup|optimize|schedule.
	 * @param float|null $bytes  Known total size, or null to measure it now.
	 */
	public static function record_snapshot( $reason, $bytes = null ) {
		if ( null === $bytes ) {
			$stats = Database::get_database_stats();
			$bytes = isset( $stats['total_size'] ) ? (float) $stats['total_size'] : 0.0;
		}
		if ( $bytes <= 0 ) {
			return;
		}

		$history = self::get_snapshots();
		$entry   = array(
			't'      => time(),
			'bytes'  => (float) $bytes,
			'reason' => sanitize_key( $reason ),
		);

		$last = end( $history );
		if ( is_array( $last ) && ( $entry['t'] - (int) $last['t'] ) < 5 * MINUTE_IN_SECONDS ) {
			array_pop( $history );
		}
		$history[] = $entry;

		if ( count( $history ) > self::MAX_SNAPSHOTS ) {
			$history = array_slice( $history, -self::MAX_SNAPSHOTS );
		}

		update_option( self::OPTION_SNAPSHOTS, $history, false );
	}

	/**
	 * Store the before/after size of one optimized table.
	 *
	 * @param string $table  Table name.
	 * @param float  $before Bytes before OPTIMIZE (data + index + free).
	 * @param float  $after  Bytes after OPTIMIZE.
	 */
	public static function record_optimization( $table, $before, $after ) {
		$log = self::get_optimizations();
		array_unshift(
			$log,
			array(
				't'      => time(),
				'table'  => sanitize_text_field( $table ),
				'before' => (float) $before,
				'after'  => (float) $after,
			)
		);
		update_option( self::OPTION_OPTIMIZATIONS, array_slice( $log, 0, self::MAX_OPTIMIZATIONS ), false );
	}

	/**
	 * Allocated size of one table, including free space inside it.
	 *
	 * @param string $table Table name.
	 * @return float
	 */
	public static function allocated_bytes( $table ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT DATA_LENGTH + INDEX_LENGTH + DATA_FREE AS allocated FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
				$table
			)
		);

		return $row ? (float) $row->allocated : 0.0;
	}

	/**
	 * Snapshots, oldest first.
	 *
	 * @return array
	 */
	public static function get_snapshots() {
		$history = get_option( self::OPTION_SNAPSHOTS, array() );
		return is_array( $history ) ? array_values( $history ) : array();
	}

	/**
	 * Optimization records, newest first.
	 *
	 * @return array
	 */
	public static function get_optimizations() {
		$log = get_option( self::OPTION_OPTIMIZATIONS, array() );
		return is_array( $log ) ? array_values( $log ) : array();
	}

	/**
	 * Remove both records.
	 */
	public static function clear() {
		delete_option( self::OPTION_SNAPSHOTS );
		delete_option( self::OPTION_OPTIMIZATIONS );
	}
}
