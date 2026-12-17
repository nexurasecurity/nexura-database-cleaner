<?php
/**
 * Post Revisions, Auto-drafts, and Trash cleaner module
 *
 * @package NexuraDatabaseCleaner
 */

namespace NexuraDatabaseCleaner\Modules\Revisions;

use NexuraDatabaseCleaner\Includes\Safety;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery
class Revisions {

	/**
	 * Auto-drafts younger than this are left alone: one may belong to an editor
	 * screen that is open right now. WordPress itself purges them after 7 days.
	 */
	const AUTO_DRAFT_MIN_AGE = DAY_IN_SECONDS;

	/**
	 * Site-local cutoff date for auto-drafts that are safe to delete.
	 *
	 * @return string
	 */
	private static function auto_draft_cutoff() {
		// Drafts keep post_modified_gmt at 0000-00-00, so compare the site-local post_modified column.
		return wp_date( 'Y-m-d H:i:s', time() - (int) apply_filters( 'nexura_database_cleaner_auto_draft_min_age', self::AUTO_DRAFT_MIN_AGE ) );
	}

	/**
	 * Count post revisions.
	 *
	 * @return int
	 */
	public static function count_revisions() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
	}

	/**
	 * Count auto-draft posts.
	 *
	 * @return int
	 */
	public static function count_auto_drafts() {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified < %s",
				self::auto_draft_cutoff()
			)
		);
	}

	/**
	 * Count trashed posts.
	 *
	 * @return int
	 */
	public static function count_trashed_posts() {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" );
	}

	/**
	 * Preview revisions.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function preview_revisions( $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_parent, post_date, post_modified FROM {$wpdb->posts} WHERE post_type = 'revision' ORDER BY ID DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Preview auto-drafts.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function preview_auto_drafts( $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_type, post_date FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified < %s ORDER BY ID DESC LIMIT %d",
				self::auto_draft_cutoff(),
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Preview trashed posts.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function preview_trashed_posts( $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_type, post_modified FROM {$wpdb->posts} WHERE post_status = 'trash' ORDER BY ID DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Clean a batch of post revisions.
	 *
	 * @param int $batch_size
	 * @return int Number of rows cleaned.
	 */
	public static function clean_revisions( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$cleaned = 0;
		foreach ( $ids as $post_id ) {
			// Use WordPress core API exclusively per repot.text Section 10
			$deleted = wp_delete_post_revision( (int) $post_id );
			if ( $deleted instanceof \WP_Post || ! empty( $deleted ) ) {
				$cleaned++;
			} else {
				// Log failure and skip item - never execute raw SQL fallback
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( sprintf( 'Database Cleaner: Could not safely remove revision ID %d via wp_delete_post_revision. Skipped.', (int) $post_id ) );
				}
			}
		}

		return $cleaned;
	}

	/**
	 * Clean a batch of auto drafts.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_auto_drafts( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_modified < %s LIMIT %d",
				self::auto_draft_cutoff(),
				$batch_size
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$cleaned = 0;
		foreach ( $ids as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				$cleaned++;
			}
		}

		return $cleaned;
	}

	/**
	 * Clean a batch of trashed posts.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_trashed_posts( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash' LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$cleaned = 0;
		foreach ( $ids as $post_id ) {
			if ( wp_delete_post( (int) $post_id, true ) ) {
				$cleaned++;
			}
		}

		return $cleaned;
	}
}
