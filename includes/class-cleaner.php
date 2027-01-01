<?php
/**
 * Safe Batch Cleaner Engine
 *
 * Implements server-side authority, before/after count verification,
 * mutex locking, and authoritative audit logging (repot.text Sections 5, 6, 7, 8, 33, 34).
 *
 * @package NexuraDatabaseCleaner
 */

namespace NexuraDatabaseCleaner\Includes;

use NexuraDatabaseCleaner\Modules\Revisions\Revisions;
use NexuraDatabaseCleaner\Modules\Comments\Comments;
use NexuraDatabaseCleaner\Modules\Transients\Transients;
use NexuraDatabaseCleaner\Modules\Orphan_Meta\Orphan_Meta;
use NexuraDatabaseCleaner\Modules\WooCommerce\Action_Scheduler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cleaner {

	/**
	 * Run a batch cleanup for a specific item with authoritative server verification.
	 *
	 * @param string $item_id
	 * @param int $batch_size
	 * @param bool $dry_run
	 * @param string $job_id Optional job ID
	 * @param array  $args {
	 *     Optional behaviour flags.
	 *
	 *     @type bool $log  Write the audit log entry when the job completes. Default true.
	 *     @type bool $lock Acquire/release the mutex lock. Callers that already hold the
	 *                      lock for this job (scheduler, network clean) pass false. Default true.
	 * }
	 * @return array
	 */
	public static function clean_batch( $item_id, $batch_size = 100, $dry_run = false, $job_id = '', $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'log'  => true,
				'lock' => true,
			)
		);

		$definitions = Detector::get_item_definitions();
		if ( ! isset( $definitions[ $item_id ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid cleanup item specified.', 'nexura-database-cleaner' ),
			);
		}

		$def = $definitions[ $item_id ];

		// Safety check: Unknown risk items cannot be cleaned (Section 14 & Safety rules)
		if ( ! Safety::is_operation_permitted( $def['risk'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Safety policy prevents deleting unverified or unknown items.', 'nexura-database-cleaner' ),
			);
		}

		$batch_size = Safety::sanitize_batch_size( $batch_size );
		$job_id     = ( ! empty( $job_id ) && preg_match( '/^NEXURA-[0-9]{8}-[A-Z0-9]{6}$/', $job_id ) ) ? $job_id : Lock::generate_job_id();

		// Dry Run mode (repot.text Section 7): 100% non-destructive
		if ( $dry_run ) {
			$current_count = Detector::count_item( $item_id );

			return array(
				'success'         => true,
				'item_id'         => $item_id,
				'item_name'       => $def['title'],
				'job_id'          => $job_id,
				'dry_run'         => true,
				'rows_before'     => $current_count,
				'cleaned_count'   => 0,
				'rows_deleted'    => 0,
				'remaining_count' => $current_count,
				'is_complete'     => true,
				'verification'    => 'Passed',
				'status'          => 'DRY_RUN',
				'message'         => sprintf(
					/* translators: %d: number of items */
					__( 'Dry Run — No data was changed. %d matching records inspected.', 'nexura-database-cleaner' ),
					$current_count
				),
			);
		}

		// Mutex lock to prevent concurrent cleanups (Section 33)
		if ( $args['lock'] && ! Lock::acquire_lock( $job_id, 'clean_' . $item_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'Another cleanup operation is currently in progress. Please wait for it to finish.', 'nexura-database-cleaner' ),
			);
		}

		// Step 1: Count before deletion (Section 8)
		$rows_before = Detector::count_item( $item_id );
		if ( $rows_before <= 0 ) {
			if ( $args['lock'] ) {
				Lock::release_lock( $job_id );
			}
			self::forget_job( $job_id, $item_id );
			return array(
				'success'         => true,
				'item_id'         => $item_id,
				'item_name'       => $def['title'],
				'job_id'          => $job_id,
				'dry_run'         => false,
				'rows_before'     => 0,
				'cleaned_count'   => 0,
				'rows_deleted'    => 0,
				'remaining_count' => 0,
				'is_complete'     => true,
				'verification'    => 'Passed',
				'status'          => 'SKIPPED',
				'message'         => __( 'No items found to clean.', 'nexura-database-cleaner' ),
			);
		}

		$item_tables = Detector::item_tables( $item_id );

		// First batch of a job: give extensions (Pro automatic backup) a chance to run or veto.
		if ( ! self::job_started( $job_id, $item_id ) ) {
			/**
			 * Runs once per cleanup job, before its first row is deleted.
			 *
			 * Return a WP_Error to stop the job; nothing is deleted and the lock is released.
			 *
			 * @param true|\WP_Error $proceed     True to continue.
			 * @param string         $item_id     Item being cleaned.
			 * @param string         $job_id      Job ID.
			 * @param string[]       $item_tables Tables the item writes to.
			 */
			$proceed = apply_filters( 'nexura_database_cleaner_before_clean', true, $item_id, $job_id, $item_tables );
			if ( is_wp_error( $proceed ) ) {
				if ( $args['lock'] ) {
					Lock::release_lock( $job_id );
				}
				return array(
					'success' => false,
					'item_id' => $item_id,
					'job_id'  => $job_id,
					'status'  => 'BLOCKED',
					'message' => $proceed->get_error_message(),
				);
			}
		}

		// Step 2: Execute deletion batch
		$cleaned_count = 0;

		switch ( $item_id ) {
			case 'revisions':
				$cleaned_count = Revisions::clean_revisions( $batch_size );
				break;
			case 'auto_drafts':
				$cleaned_count = Revisions::clean_auto_drafts( $batch_size );
				break;
			case 'trashed_posts':
				$cleaned_count = Revisions::clean_trashed_posts( $batch_size );
				break;
			case 'spam_comments':
				$cleaned_count = Comments::clean_spam( $batch_size );
				break;
			case 'trashed_comments':
				$cleaned_count = Comments::clean_trash( $batch_size );
				break;
			case 'pingbacks':
				$cleaned_count = Comments::clean_pingbacks( $batch_size );
				break;
			case 'trackbacks':
				$cleaned_count = Comments::clean_trackbacks( $batch_size );
				break;
			case 'expired_transients':
				$cleaned_count = Transients::clean_expired_transients( $batch_size );
				break;
			case 'expired_site_transients':
				$cleaned_count = Transients::clean_expired_site_transients( $batch_size );
				break;
			case 'orphan_post_meta':
				$cleaned_count = Orphan_Meta::clean_orphan_post_meta( $batch_size );
				break;
			case 'orphan_comment_meta':
				$cleaned_count = Orphan_Meta::clean_orphan_comment_meta( $batch_size );
				break;
			case 'orphan_user_meta':
				$cleaned_count = Orphan_Meta::clean_orphan_user_meta( $batch_size );
				break;
			case 'orphan_term_meta':
				$cleaned_count = Orphan_Meta::clean_orphan_term_meta( $batch_size );
				break;
			case 'orphan_term_relationships':
				$cleaned_count = Orphan_Meta::clean_orphan_term_relationships( $batch_size );
				break;
			case 'duplicated_post_meta':
				$cleaned_count = Orphan_Meta::clean_duplicated_post_meta( $batch_size );
				break;
			case 'duplicated_user_meta':
				$cleaned_count = Orphan_Meta::clean_duplicated_user_meta( $batch_size );
				break;
			case 'duplicated_comment_meta':
				$cleaned_count = Orphan_Meta::clean_duplicated_comment_meta( $batch_size );
				break;
			case 'oembed_caches':
				$cleaned_count = Orphan_Meta::clean_oembed_caches( $batch_size );
				break;
			case 'as_completed_actions':
				$cleaned_count = Action_Scheduler::clean_completed_actions( $batch_size, 30 );
				break;
			case 'as_failed_actions':
				$cleaned_count = Action_Scheduler::clean_failed_actions( $batch_size );
				break;
			case 'as_canceled_actions':
				$cleaned_count = Action_Scheduler::clean_canceled_actions( $batch_size );
				break;
			case 'as_orphan_logs':
				$cleaned_count = Action_Scheduler::clean_orphan_logs( $batch_size );
				break;
			default:
				$filtered = apply_filters( 'nexura_database_cleaner_clean_item', null, $item_id, $batch_size );
				if ( null === $filtered ) {
					if ( $args['lock'] ) {
						Lock::release_lock( $job_id );
					}
					return array(
						'success' => false,
						'message' => __( 'This cleanup item is not available.', 'nexura-database-cleaner' ),
					);
				}
				$cleaned_count = absint( $filtered );
				break;
		}

		// Step 3: Count after deletion (Section 8)
		$rows_after   = Detector::count_item( $item_id );
		$actual_delta = max( 0, $rows_before - $rows_after );

		// Use the authoritative delta if cleaner returned a different number
		$effective_deleted = ( $actual_delta > 0 ) ? $actual_delta : $cleaned_count;

		// Step 4: Verification status check (Section 8)
		if ( $effective_deleted <= 0 && $rows_after > 0 ) {
			$verification = 'Failed';
		} else {
			$verification = ( $rows_after <= ( $rows_before - $effective_deleted ) ) ? 'Passed' : 'Partial';
		}
		$status       = ( 0 === $rows_after ) ? 'SUCCESS' : ( ( $effective_deleted > 0 ) ? 'PARTIAL' : 'FAILED' );
		$is_complete  = ( 0 === $rows_after || 0 === $effective_deleted );

		// Invalidate cached scan results so subsequent scans fetch fresh counts
		delete_option( 'nexura_database_cleaner_last_scan_results' );
		delete_option( 'nexura_database_cleaner_last_scan_timestamp' );

		// Accumulate totals across every batch of the same job so the audit log
		// reports the whole job, not just the last batch.
		$job = self::remember_job( $job_id, $item_id, $rows_before, $effective_deleted );

		if ( $is_complete ) {
			// Step 5: Server-side audit logging (Section 6)
			$bytes_estimated = Detector::estimate_bytes( $item_id, $job['deleted'] );

			if ( $args['log'] && $job['deleted'] > 0 ) {
				Reporter::log( array(
					'job_id'         => $job_id,
					'item_id'        => $item_id,
					'item_name'      => $def['title'],
					'rows_before'    => $job['before'],
					'rows_deleted'   => $job['deleted'],
					'rows_after'     => $rows_after,
					'status'         => ( 0 === $rows_after ) ? 'SUCCESS' : 'PARTIAL',
					'verification'   => ( $rows_after <= max( 0, $job['before'] - $job['deleted'] ) ) ? 'Passed' : 'Partial',
					'storage_status' => self::storage_label( $bytes_estimated ),
					'bytes_estimated' => $bytes_estimated,
					'tables'         => $item_tables,
				) );
			}

			// Rows were found but none could be removed: say so in the history instead of staying silent.
			if ( $args['log'] && $job['deleted'] <= 0 && $rows_after > 0 ) {
				Reporter::log( array(
					'job_id'         => $job_id,
					'item_id'        => $item_id,
					'item_name'      => $def['title'],
					'rows_before'    => $job['before'],
					'rows_deleted'   => 0,
					'rows_after'     => $rows_after,
					'status'         => 'FAILED',
					'verification'   => 'Failed',
					'storage_status' => __( 'Nothing was removed', 'nexura-database-cleaner' ),
					'tables'         => $item_tables,
				) );
			}

			if ( $job['deleted'] > 0 ) {
				Size_Tracker::record_snapshot( 'cleanup' );
			}

			self::forget_job( $job_id, $item_id );

			// Always release the lock once the job is finished, even when nothing could be
			// deleted, so the next cleanup is never blocked for the lock TTL.
			if ( $args['lock'] ) {
				Lock::release_lock( $job_id );
			}
		}

		return array(
			'success'         => true,
			'item_id'         => $item_id,
			'item_name'       => $def['title'],
			'job_id'          => $job_id,
			'dry_run'         => false,
			'rows_before'     => $rows_before,
			'cleaned_count'   => $effective_deleted,
			'rows_deleted'    => $effective_deleted,
			'rows_after'      => $rows_after,
			'remaining_count' => $rows_after,
			'verification'    => $verification,
			'status'          => $status,
			'is_complete'     => $is_complete,
			'bytes_estimated' => isset( $bytes_estimated ) ? $bytes_estimated : 0,
		);
	}

	/**
	 * Human label for the estimated row data a job removed.
	 *
	 * @param float $bytes Estimated bytes.
	 * @return string
	 */
	public static function storage_label( $bytes ) {
		if ( $bytes <= 0 ) {
			return __( 'Not measured', 'nexura-database-cleaner' );
		}
		return sprintf(
			/* translators: %s: size such as 1.2 MB */
			__( '~%s of row data (estimate)', 'nexura-database-cleaner' ),
			Database::format_size( $bytes )
		);
	}

	/**
	 * Whether a job already ran at least one batch for this item.
	 *
	 * @param string $job_id  Job ID.
	 * @param string $item_id Item ID.
	 * @return bool
	 */
	private static function job_started( $job_id, $item_id ) {
		return false !== get_transient( 'nexura_database_cleaner_job_' . md5( $job_id . '|' . $item_id ) );
	}

	/**
	 * Store running totals for a multi-batch job.
	 *
	 * @param string $job_id      Job ID.
	 * @param string $item_id     Item being cleaned.
	 * @param int    $rows_before Rows counted before this batch.
	 * @param int    $deleted     Rows deleted by this batch.
	 * @return array{before:int,deleted:int}
	 */
	private static function remember_job( $job_id, $item_id, $rows_before, $deleted ) {
		$key = 'nexura_database_cleaner_job_' . md5( $job_id . '|' . $item_id );
		$job = get_transient( $key );
		if ( ! is_array( $job ) ) {
			$job = array(
				'before'  => (int) $rows_before,
				'deleted' => 0,
				'item'    => $item_id,
			);
		}
		$job['deleted'] += (int) $deleted;
		set_transient( $key, $job, HOUR_IN_SECONDS );

		return $job;
	}

	/**
	 * Drop the running totals of a finished job.
	 *
	 * @param string $job_id  Job ID.
	 * @param string $item_id Item ID.
	 */
	private static function forget_job( $job_id, $item_id ) {
		delete_transient( 'nexura_database_cleaner_job_' . md5( $job_id . '|' . $item_id ) );
	}
}
