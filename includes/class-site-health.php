<?php
/**
 * Site Health integration (Tools → Site Health).
 *
 * Adds one status test that reads the last saved scan (it never runs a scan on its
 * own, so the Site Health screen stays fast) and an "Info" tab section.
 *
 * @package NexuraDatabaseCleaner
 */

namespace NexuraDatabaseCleaner\Includes;

use NexuraDatabaseCleaner\Modules\Options\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Site_Health {

	const TEST_ID = 'nexura_database_cleaner_db_health';

	/**
	 * Register the filters.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'register_test' ) );
		add_filter( 'debug_information', array( __CLASS__, 'debug_information' ) );
	}

	/**
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public static function register_test( $tests ) {
		$tests['direct'][ self::TEST_ID ] = array(
			'label' => __( 'Database health', 'nexura-database-cleaner' ),
			'test'  => array( __CLASS__, 'run_test' ),
		);
		return $tests;
	}

	/**
	 * Last saved scan, or null.
	 *
	 * @return array|null
	 */
	private static function last_scan() {
		$scan = get_option( 'nexura_database_cleaner_last_scan_results', false );
		return ( is_array( $scan ) && isset( $scan['health_score'] ) ) ? $scan : null;
	}

	/**
	 * Site Health status test.
	 *
	 * @return array
	 */
	public static function run_test() {
		$scan_url = admin_url( 'admin.php?page=nexura-database-cleaner-scan' );
		$result   = array(
			'label'       => '',
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Performance', 'nexura-database-cleaner' ),
				'color' => 'blue',
			),
			'description' => '',
			'actions'     => sprintf(
				'<p><a href="%1$s">%2$s</a></p>',
				esc_url( $scan_url ),
				esc_html__( 'Open Database Cleaner scan', 'nexura-database-cleaner' )
			),
			'test'        => self::TEST_ID,
		);

		$scan = self::last_scan();
		if ( null === $scan ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'Your database has not been scanned yet', 'nexura-database-cleaner' );
			$result['description'] = '<p>' . esc_html__( 'Run a scan to see revisions, expired transients, orphaned data and table overhead. A scan only reads; it does not change anything.', 'nexura-database-cleaner' ) . '</p>';
			return $result;
		}

		$score     = (int) $scan['health_score'];
		$cleanable = isset( $scan['total_cleanable_items'] ) ? (int) $scan['total_cleanable_items'] : 0;
		$overhead  = isset( $scan['total_overhead_human'] ) ? $scan['total_overhead_human'] : '';
		$scanned   = isset( $scan['timestamp'] ) ? (int) $scan['timestamp'] : 0;
		$stale     = $scanned > 0 && ( time() - $scanned ) > 30 * DAY_IN_SECONDS;

		$details = sprintf(
			/* translators: 1: health score, 2: number of rows, 3: overhead size, 4: date */
			__( 'Health score %1$d/100. %2$s rows can be cleaned and %3$s of table overhead was found in the last scan (%4$s).', 'nexura-database-cleaner' ),
			$score,
			number_format_i18n( $cleanable ),
			$overhead,
			$scanned ? wp_date( get_option( 'date_format' ), $scanned ) : '—'
		);

		if ( $score >= 80 ) {
			$result['label'] = __( 'Your database is in good shape', 'nexura-database-cleaner' );
		} else {
			$result['status'] = 'recommended';
			$result['label']  = __( 'Your database has clutter that can be cleaned', 'nexura-database-cleaner' );
		}

		$result['description'] = '<p>' . esc_html( $details ) . '</p>';
		if ( $stale ) {
			$result['description'] .= '<p>' . esc_html__( 'The last scan is more than 30 days old. Run a new scan for current numbers.', 'nexura-database-cleaner' ) . '</p>';
		}

		return $result;
	}

	/**
	 * "Info" tab section.
	 *
	 * @param array $info Debug information.
	 * @return array
	 */
	public static function debug_information( $info ) {
		$scan     = self::last_scan();
		$schedule = get_option( Scheduler::OPTION_SETTINGS, array() );
		$autoload = Options::get_autoload_stats();
		$is_pro   = function_exists( 'nexura_database_cleaner_is_premium' ) && nexura_database_cleaner_is_premium();
		$na       = __( 'Not scanned yet', 'nexura-database-cleaner' );

		$fields = array(
			'version'   => array(
				'label' => __( 'Version', 'nexura-database-cleaner' ),
				'value' => NEXURA_DATABASE_CLEANER_VERSION . ( $is_pro ? ' (Pro)' : '' ),
			),
			'score'     => array(
				'label' => __( 'Health score', 'nexura-database-cleaner' ),
				'value' => $scan ? (int) $scan['health_score'] . '/100' : $na,
			),
			'last_scan' => array(
				'label' => __( 'Last scan', 'nexura-database-cleaner' ),
				'value' => ( $scan && ! empty( $scan['timestamp'] ) ) ? wp_date( 'Y-m-d H:i', (int) $scan['timestamp'] ) : $na,
				'debug' => ( $scan && ! empty( $scan['timestamp'] ) ) ? gmdate( 'c', (int) $scan['timestamp'] ) : 'none',
			),
			'db_size'   => array(
				'label' => __( 'Database size (last scan)', 'nexura-database-cleaner' ),
				'value' => ( $scan && isset( $scan['db_stats']['total_size_human'] ) ) ? $scan['db_stats']['total_size_human'] : $na,
			),
			'cleanable' => array(
				'label' => __( 'Rows that can be cleaned', 'nexura-database-cleaner' ),
				'value' => $scan ? number_format_i18n( (int) $scan['total_cleanable_items'] ) : $na,
			),
			'overhead'  => array(
				'label' => __( 'Table overhead', 'nexura-database-cleaner' ),
				'value' => ( $scan && isset( $scan['total_overhead_human'] ) ) ? $scan['total_overhead_human'] : $na,
			),
			'autoload'  => array(
				'label' => __( 'Autoloaded options', 'nexura-database-cleaner' ),
				'value' => sprintf( '%s (%s)', $autoload['total_human'], number_format_i18n( $autoload['count'] ) ),
			),
			'schedule'  => array(
				'label' => __( 'Scheduled cleanup', 'nexura-database-cleaner' ),
				'value' => ( is_array( $schedule ) && ! empty( $schedule['enabled'] ) )
					? ( isset( $schedule['frequency'] ) ? $schedule['frequency'] : 'weekly' )
					: __( 'Off', 'nexura-database-cleaner' ),
			),
		);

		$info['nexura-database-cleaner'] = array(
			'label'  => __( 'Nexura Database Cleaner', 'nexura-database-cleaner' ),
			'fields' => $fields,
		);

		return $info;
	}
}
