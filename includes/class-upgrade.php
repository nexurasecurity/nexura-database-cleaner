<?php
/**
 * Version upgrade routine.
 *
 * Runs once per version change (and on activation) so sites updating from an
 * older release keep working without the user having to re-save anything.
 * Every step is idempotent and non-destructive: no user data is deleted, only
 * caches that changed format are dropped and cron events are re-armed.
 *
 * @package NexuraDatabaseCleaner
 */

namespace NexuraDatabaseCleaner\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Upgrade {

	const OPTION_VERSION = 'nexura_database_cleaner_version';

	/**
	 * Run migrations when the stored version differs from the code version.
	 *
	 * @param bool $force Run even if the version already matches (activation).
	 */
	public static function maybe_upgrade( $force = false ) {
		$stored = (string) get_option( self::OPTION_VERSION, '' );

		if ( ! $force && NEXURA_DATABASE_CLEANER_VERSION === $stored ) {
			return;
		}

		// 1. Settings must always be an array with a sane batch size (older builds could store scalars).
		$settings = get_option( 'nexura_database_cleaner_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$settings['batch_size'] = Safety::sanitize_batch_size( isset( $settings['batch_size'] ) ? $settings['batch_size'] : Safety::DEFAULT_BATCH_SIZE );
		update_option( 'nexura_database_cleaner_settings', $settings, false );

		// 2. Scan cache format changed in 1.1.0 (UTC timestamp, new preview keys). Drop it; next visit rescans.
		if ( '' === $stored || version_compare( $stored, '1.1.0', '<' ) ) {
			delete_option( 'nexura_database_cleaner_last_scan_results' );
			delete_option( 'nexura_database_cleaner_last_scan_timestamp' );
		}

		// 3. Stale lock from a previous request that died mid-batch.
		if ( ! Lock::is_locked() ) {
			delete_transient( Lock::LOCK_TRANSIENT );
		}

		// 4. Re-arm the free schedule if it is enabled but the cron event is missing
		// (deactivation clears it; older builds never re-created it).
		Scheduler::ensure_scheduled();

		update_option( self::OPTION_VERSION, NEXURA_DATABASE_CLEANER_VERSION, false );
	}
}
