<?php
/**
 * Orphan metadata and relationships cleaner module
 *
 * @package NexuraDatabaseCleaner
 */

namespace NexuraDatabaseCleaner\Modules\Orphan_Meta;

use NexuraDatabaseCleaner\Includes\Safety;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery
class Orphan_Meta {

	/**
	 * Count orphaned post metadata.
	 *
	 * @return int
	 */
	public static function count_orphan_post_meta() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} pm
			 LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID
			 WHERE p.ID IS NULL"
		);
	}

	/**
	 * Count orphaned comment metadata.
	 *
	 * @return int
	 */
	public static function count_orphan_comment_meta() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->commentmeta} cm
			 LEFT JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
			 WHERE c.comment_ID IS NULL"
		);
	}

	/**
	 * Count orphaned user metadata.
	 *
	 * @return int
	 */
	public static function count_orphan_user_meta() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} um
			 LEFT JOIN {$wpdb->users} u ON um.user_id = u.ID
			 WHERE u.ID IS NULL"
		);
	}

	/**
	 * Count orphaned term metadata.
	 *
	 * @return int
	 */
	public static function count_orphan_term_meta() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->termmeta} tm
			 LEFT JOIN {$wpdb->terms} t ON tm.term_id = t.term_id
			 WHERE t.term_id IS NULL"
		);
	}

	/**
	 * Count orphaned term relationships.
	 *
	 * @return int
	 */
	public static function count_orphan_term_relationships() {
		return (int) self::orphan_relationship_query( 'COUNT(*)', null, 'get_var' );
	}

	/**
	 * Preview orphaned post metadata.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function preview_orphan_post_meta( $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_id, pm.post_id, pm.meta_key, SUBSTRING(pm.meta_value, 1, 100) AS meta_value
				 FROM {$wpdb->postmeta} pm
				 LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID
				 WHERE p.ID IS NULL
				 ORDER BY pm.meta_id DESC
				 LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Preview orphaned comment metadata.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function preview_orphan_comment_meta( $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT cm.meta_id, cm.comment_id, cm.meta_key, SUBSTRING(cm.meta_value, 1, 100) AS meta_value
				 FROM {$wpdb->commentmeta} cm
				 LEFT JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
				 WHERE c.comment_ID IS NULL
				 ORDER BY cm.meta_id DESC
				 LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Preview orphaned user metadata.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function preview_orphan_user_meta( $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT um.umeta_id, um.user_id, um.meta_key, SUBSTRING(um.meta_value, 1, 100) AS meta_value
				 FROM {$wpdb->usermeta} um
				 LEFT JOIN {$wpdb->users} u ON um.user_id = u.ID
				 WHERE u.ID IS NULL
				 ORDER BY um.umeta_id DESC
				 LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Preview orphaned term metadata.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function preview_orphan_term_meta( $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tm.meta_id, tm.term_id, tm.meta_key, SUBSTRING(tm.meta_value, 1, 100) AS meta_value
				 FROM {$wpdb->termmeta} tm
				 LEFT JOIN {$wpdb->terms} t ON tm.term_id = t.term_id
				 WHERE t.term_id IS NULL
				 ORDER BY tm.meta_id DESC
				 LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Preview orphaned term relationships.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function preview_orphan_term_relationships( $limit = 20 ) {
		return (array) self::orphan_relationship_query( 'tr.object_id, tr.term_taxonomy_id, tt.taxonomy', absint( $limit ) );
	}

	/**
	 * Clean a batch of orphaned post metadata.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_orphan_post_meta( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$meta_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.meta_id FROM {$wpdb->postmeta} pm
				 LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID
				 WHERE p.ID IS NULL
				 LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $meta_ids ) ) {
			return 0;
		}

		$id_list = implode( ',', array_map( 'absint', $meta_ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN ({$id_list})" );
	}

	/**
	 * Clean a batch of orphaned comment metadata.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_orphan_comment_meta( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$meta_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT cm.meta_id FROM {$wpdb->commentmeta} cm
				 LEFT JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
				 WHERE c.comment_ID IS NULL
				 LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $meta_ids ) ) {
			return 0;
		}

		$id_list = implode( ',', array_map( 'absint', $meta_ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$wpdb->commentmeta} WHERE meta_id IN ({$id_list})" );
	}

	/**
	 * Clean a batch of orphaned user metadata.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_orphan_user_meta( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$meta_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT um.umeta_id FROM {$wpdb->usermeta} um
				 LEFT JOIN {$wpdb->users} u ON um.user_id = u.ID
				 WHERE u.ID IS NULL
				 LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $meta_ids ) ) {
			return 0;
		}

		$id_list = implode( ',', array_map( 'absint', $meta_ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE umeta_id IN ({$id_list})" );
	}

	/**
	 * Clean a batch of orphaned term metadata.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_orphan_term_meta( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$meta_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT tm.meta_id FROM {$wpdb->termmeta} tm
				 LEFT JOIN {$wpdb->terms} t ON tm.term_id = t.term_id
				 WHERE t.term_id IS NULL
				 LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $meta_ids ) ) {
			return 0;
		}

		$id_list = implode( ',', array_map( 'absint', $meta_ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_id IN ({$id_list})" );
	}

	/**
	 * Clean a batch of orphaned term relationships.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_orphan_term_relationships( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );
		$pairs      = self::orphan_relationship_query( 'tr.object_id, tr.term_taxonomy_id', $batch_size );

		if ( empty( $pairs ) ) {
			return 0;
		}

		$cleaned = 0;
		foreach ( $pairs as $pair ) {
			$cleaned += (int) $wpdb->delete(
				$wpdb->term_relationships,
				array(
					'object_id'        => (int) $pair['object_id'],
					'term_taxonomy_id' => (int) $pair['term_taxonomy_id'],
				),
				array( '%d', '%d' )
			);
		}

		return $cleaned;
	}

	/*
	 * Duplicates are compared byte by byte. The default collation ignores case and accents, so a
	 * plain "=" would treat "Red" and "red" as the same value and delete one of them.
	 */

	/**
	 * Count duplicated post metadata.
	 * Optimized for large (2GB - 4GB+) databases.
	 *
	 * @return int
	 */
	public static function count_duplicated_post_meta() {
		global $wpdb;

		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
			@set_time_limit( 120 );
		}

		return (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT pm1.meta_id)
			 FROM {$wpdb->postmeta} pm1
			 INNER JOIN {$wpdb->postmeta} pm2 
			   ON pm1.post_id = pm2.post_id 
			   AND pm1.meta_key = pm2.meta_key
			   AND CAST(pm1.meta_key AS BINARY) = CAST(pm2.meta_key AS BINARY)
			   AND CAST(pm1.meta_value AS BINARY) <=> CAST(pm2.meta_value AS BINARY)
			   AND pm1.meta_id > pm2.meta_id"
		);
	}

	/**
	 * Clean a batch of duplicated post metadata.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_duplicated_post_meta( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm1.meta_id
				 FROM {$wpdb->postmeta} pm1
				 INNER JOIN {$wpdb->postmeta} pm2 
				   ON pm1.post_id = pm2.post_id 
				   AND pm1.meta_key = pm2.meta_key
				   AND CAST(pm1.meta_key AS BINARY) = CAST(pm2.meta_key AS BINARY)
				   AND CAST(pm1.meta_value AS BINARY) <=> CAST(pm2.meta_value AS BINARY)
				   AND pm1.meta_id > pm2.meta_id
				 LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$id_list = implode( ',', array_map( 'absint', $ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN ({$id_list})" );
	}

	/**
	 * Count duplicated user metadata.
	 *
	 * @return int
	 */
	public static function count_duplicated_user_meta() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT um1.umeta_id)
			 FROM {$wpdb->usermeta} um1
			 INNER JOIN {$wpdb->usermeta} um2 
			   ON um1.user_id = um2.user_id 
			   AND um1.meta_key = um2.meta_key 
			   AND CAST(um1.meta_key AS BINARY) = CAST(um2.meta_key AS BINARY)
			   AND CAST(um1.meta_value AS BINARY) <=> CAST(um2.meta_value AS BINARY)
			   AND um1.umeta_id > um2.umeta_id"
		);
	}

	/**
	 * Clean a batch of duplicated user metadata.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_duplicated_user_meta( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT um1.umeta_id
				 FROM {$wpdb->usermeta} um1
				 INNER JOIN {$wpdb->usermeta} um2 
				   ON um1.user_id = um2.user_id 
				   AND um1.meta_key = um2.meta_key 
				   AND CAST(um1.meta_key AS BINARY) = CAST(um2.meta_key AS BINARY)
				   AND CAST(um1.meta_value AS BINARY) <=> CAST(um2.meta_value AS BINARY)
				   AND um1.umeta_id > um2.umeta_id
				 LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$id_list = implode( ',', array_map( 'absint', $ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE umeta_id IN ({$id_list})" );
	}

	/**
	 * Count duplicated comment metadata.
	 *
	 * @return int
	 */
	public static function count_duplicated_comment_meta() {
		global $wpdb;
		return (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT cm1.meta_id)
			 FROM {$wpdb->commentmeta} cm1
			 INNER JOIN {$wpdb->commentmeta} cm2 
			   ON cm1.comment_id = cm2.comment_id 
			   AND cm1.meta_key = cm2.meta_key 
			   AND CAST(cm1.meta_key AS BINARY) = CAST(cm2.meta_key AS BINARY)
			   AND CAST(cm1.meta_value AS BINARY) <=> CAST(cm2.meta_value AS BINARY)
			   AND cm1.meta_id > cm2.meta_id"
		);
	}

	/**
	 * Clean a batch of duplicated comment metadata.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_duplicated_comment_meta( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT cm1.meta_id
				 FROM {$wpdb->commentmeta} cm1
				 INNER JOIN {$wpdb->commentmeta} cm2 
				   ON cm1.comment_id = cm2.comment_id 
				   AND cm1.meta_key = cm2.meta_key 
				   AND CAST(cm1.meta_key AS BINARY) = CAST(cm2.meta_key AS BINARY)
				   AND CAST(cm1.meta_value AS BINARY) <=> CAST(cm2.meta_value AS BINARY)
				   AND cm1.meta_id > cm2.meta_id
				 LIMIT %d",
				$batch_size
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$id_list = implode( ',', array_map( 'absint', $ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$wpdb->commentmeta} WHERE meta_id IN ({$id_list})" );
	}

	/**
	 * Count oEmbed cache entries in postmeta.
	 *
	 * @return int
	 */
	public static function count_oembed_caches() {
		global $wpdb;
		$like = $wpdb->esc_like( '_oembed_' ) . '%';
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
				$like
			)
		);
	}

	/**
	 * Clean a batch of oEmbed cache entries.
	 *
	 * @param int $batch_size
	 * @return int
	 */
	public static function clean_oembed_caches( $batch_size = 100 ) {
		global $wpdb;
		$batch_size = Safety::sanitize_batch_size( $batch_size );
		$like       = $wpdb->esc_like( '_oembed_' ) . '%';

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s LIMIT %d",
				$like,
				$batch_size
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$id_list = implode( ',', array_map( 'absint', $ids ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN ({$id_list})" );
	}

	/**
	 * Taxonomies whose term relationships do NOT point at posts and must therefore
	 * never be treated as "orphans": link categories (object = wp_links row) and
	 * taxonomies registered only for users or other non-post objects.
	 *
	 * @return string[]
	 */
	private static function non_post_taxonomies() {
		$exclude    = array( 'link_category' );
		$post_types = get_post_types();

		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			$object_types = (array) $taxonomy->object_type;
			if ( empty( array_intersect( $object_types, $post_types ) ) ) {
				$exclude[] = $taxonomy->name;
			}
		}

		return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'nexura_database_cleaner_orphan_relationship_excluded_taxonomies', $exclude ) ) ) );
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Identifiers are fixed core table/column names; value lists are bound as %s placeholders.
	/**
	 * Run an orphan term-relationship query with the excluded taxonomies bound as placeholders.
	 *
	 * @param string   $select   SELECT list.
	 * @param int|null $limit    Optional LIMIT.
	 * @param string   $method   get_var|get_results.
	 * @return mixed
	 */
	private static function orphan_relationship_query( $select, $limit = null, $method = 'get_results' ) {
		global $wpdb;
		$exclude      = self::non_post_taxonomies();
		$placeholders = implode( ',', array_fill( 0, count( $exclude ), '%s' ) );
		$args         = $exclude;
		$limit_sql    = '';
		if ( null !== $limit ) {
			$limit_sql = ' LIMIT %d';
			$args[]    = absint( $limit );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $select is a fixed column list from this class; $placeholders is a list of %s.
		$sql = $wpdb->prepare(
			"SELECT {$select} FROM {$wpdb->term_relationships} tr
			 LEFT JOIN {$wpdb->posts} p ON tr.object_id = p.ID
			 LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			 WHERE p.ID IS NULL AND ( tt.taxonomy IS NULL OR tt.taxonomy NOT IN ({$placeholders}) ){$limit_sql}",
			$args
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		return 'get_var' === $method ? $wpdb->get_var( $sql ) : $wpdb->get_results( $sql, ARRAY_A );
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Identifiers are fixed core table/column names; value lists are bound as %s placeholders.
	/**
	 * Preview duplicated meta rows (the copies that would be deleted; the oldest row is kept).
	 *
	 * @param string $type  post|user|comment.
	 * @param int    $limit Max rows.
	 * @return array
	 */
	public static function preview_duplicated_meta( $type, $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );

		switch ( $type ) {
			case 'user':
				$table  = $wpdb->usermeta;
				$id_col = 'umeta_id';
				$obj    = 'user_id';
				break;
			case 'comment':
				$table  = $wpdb->commentmeta;
				$id_col = 'meta_id';
				$obj    = 'comment_id';
				break;
			default:
				$table  = $wpdb->postmeta;
				$id_col = 'meta_id';
				$obj    = 'post_id';
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table/column names are core identifiers chosen above.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT m1.{$id_col} AS meta_id, m1.{$obj} AS object_id, m1.meta_key, SUBSTRING(m1.meta_value, 1, 100) AS meta_value, MIN(m2.{$id_col}) AS kept_meta_id
				 FROM {$table} m1
				 INNER JOIN {$table} m2
				   ON m1.{$obj} = m2.{$obj}
				   AND m1.meta_key = m2.meta_key
				   AND CAST(m1.meta_key AS BINARY) = CAST(m2.meta_key AS BINARY)
				   AND CAST(m1.meta_value AS BINARY) <=> CAST(m2.meta_value AS BINARY)
				   AND m1.{$id_col} > m2.{$id_col}
				 GROUP BY m1.{$id_col}, m1.{$obj}, m1.meta_key, m1.meta_value
				 ORDER BY m1.{$id_col} DESC
				 LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

	/**
	 * Preview oEmbed cache rows.
	 *
	 * @param int $limit Max rows.
	 * @return array
	 */
	public static function preview_oembed_caches( $limit = 20 ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_id, post_id, meta_key, SUBSTRING(meta_value, 1, 100) AS meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ORDER BY meta_id DESC LIMIT %d",
				$wpdb->esc_like( '_oembed_' ) . '%',
				absint( $limit )
			),
			ARRAY_A
		);
	}
}
