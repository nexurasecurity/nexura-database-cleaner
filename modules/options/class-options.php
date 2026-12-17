<?php
/**
 * Options Analyzer Module
 *
 * Implements strict option protection, autoload classification (PROTECTED, REVIEW, SAFE),
 * and safe autoload toggling (repot.text Sections 11 & 12).
 *
 * @package NexuraDatabaseCleaner
 */

namespace NexuraDatabaseCleaner\Modules\Options;

use NexuraDatabaseCleaner\Includes\Database;
use NexuraDatabaseCleaner\Includes\Safety;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery
class Options {

	/**
	 * Default size threshold for large options in bytes (100 KB).
	 */
	const LARGE_OPTION_THRESHOLD = 102400;

	/**
	 * Minimum list of protected WordPress options that must NEVER have their
	 * autoload or existence modified by automated cleanup (repot.text Section 11).
	 */
	const PROTECTED_OPTIONS = array(
		'siteurl',
		'home',
		'blogname',
		'blogdescription',
		'admin_email',
		'users_can_register',
		'default_role',
		'active_plugins',
		'template',
		'stylesheet',
		'cron',
		'rewrite_rules',
		'db_version',
		'db_upgraded',
		'initial_db_version',
		'permalink_structure',
		'category_base',
		'tag_base',
		'upload_path',
		'upload_url_path',
		'wp_user_roles',
		'WPLANG',
		'sidebars_widgets',
		'widget_block',
		'auto_core_update_notified',
		'fresh_site',
		'site_icon',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
		'nexura_database_cleaner_version',
		'nexura_database_cleaner_settings',
		'nexura_database_cleaner_schedule_settings',
		'nexura_database_cleaner_cleanup_history',
		'nexura_database_cleaner_size_history',
		'nexura_database_cleaner_optimize_log',
		'nexura_database_cleaner_pro_tools',
	);

	/**
	 * Check if an option is strictly protected.
	 *
	 * @param string $option_name
	 * @return bool
	 */
	public static function is_protected_option( $option_name ) {
		$option_name = (string) $option_name;
		if ( in_array( $option_name, self::PROTECTED_OPTIONS, true ) ) {
			return true;
		}
		// The roles option is stored as {$prefix}user_roles.
		global $wpdb;
		if ( $option_name === $wpdb->prefix . 'user_roles' || $option_name === $wpdb->base_prefix . 'user_roles' ) {
			return true;
		}
		return (bool) apply_filters( 'nexura_database_cleaner_is_protected_option', false, $option_name );
	}

	/**
	 * Autoload column values that mean "loaded on every request".
	 * WordPress 6.6+ uses on / auto-on / auto; older versions use yes.
	 *
	 * @return string[]
	 */
	public static function autoload_values() {
		if ( function_exists( 'wp_autoload_values_to_autoload' ) ) {
			$values = (array) wp_autoload_values_to_autoload();
		} else {
			$values = array( 'yes', 'on', 'auto-on', 'auto' );
		}
		$values[] = 'yes';
		return array_values( array_unique( array_map( 'strval', $values ) ) );
	}

	/**
	 * Whether an autoload column value means the option is autoloaded.
	 *
	 * @param string $value Raw autoload column value.
	 * @return bool
	 */
	public static function is_autoloaded( $value ) {
		return in_array( (string) $value, self::autoload_values(), true );
	}

	/**
	 * Classify an option: PROTECTED, SAFE, REVIEW, or UNKNOWN (repot.text Section 12).
	 *
	 * @param string $option_name
	 * @return string
	 */
	public static function classify_option( $option_name ) {
		if ( self::is_protected_option( $option_name ) ) {
			return 'PROTECTED';
		}

		// Known temporary caches or transients in options table
		if ( 0 === strpos( $option_name, '_transient_' ) || 0 === strpos( $option_name, '_site_transient_' ) ) {
			return 'SAFE';
		}

		// Known core options that shouldn't be altered lightly
		if ( 0 === strpos( $option_name, 'wp_' ) || 0 === strpos( $option_name, 'widget_' ) || 0 === strpos( $option_name, 'theme_mods_' ) ) {
			return 'REVIEW';
		}

		return 'REVIEW';
	}

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Identifiers are fixed core table/column names; value lists are bound as %s placeholders.
	/**
	 * Get autoload stats (total count and total size in bytes).
	 *
	 * @return array
	 */
	public static function get_autoload_stats() {
		global $wpdb;

		$values       = self::autoload_values();
		$placeholders = implode( ',', array_fill( 0, count( $values ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a list of %s.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) as count, SUM(LENGTH(option_value)) as total_bytes FROM {$wpdb->options} WHERE autoload IN ({$placeholders})", $values ) );

		$total_bytes = (float) ( isset( $row->total_bytes ) ? $row->total_bytes : 0 );
		$count       = (int) ( isset( $row->count ) ? $row->count : 0 );

		return array(
			'count'            => $count,
			'total_bytes'      => $total_bytes,
			'total_human'      => Database::format_size( $total_bytes ),
			'is_warning_level' => $total_bytes > 800000, // WP recommendation is usually < 800KB
		);
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Identifiers are fixed core table/column names; value lists are bound as %s placeholders.
	/**
	 * Get largest autoloaded options with protection classification.
	 *
	 * @param int $limit
	 * @return array
	 */
	public static function get_largest_autoloaded_options( $limit = 20 ) {
		global $wpdb;
		$limit = absint( $limit );

		$values       = self::autoload_values();
		$placeholders = implode( ',', array_fill( 0, count( $values ), '%s' ) );
		$values[]     = $limit;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $placeholders is a list of %s.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_id, option_name, LENGTH(option_value) AS size_bytes, autoload
				 FROM {$wpdb->options}
				 WHERE autoload IN ({$placeholders})
				 ORDER BY size_bytes DESC
				 LIMIT %d",
				$values
			),
			ARRAY_A
		);
		if ( empty( $results ) ) {
			return array();
		}

		foreach ( $results as &$opt ) {
			$opt['size_human']     = Database::format_size( $opt['size_bytes'] );
			$opt['is_protected']   = self::is_protected_option( $opt['option_name'] );
			$opt['classification'] = self::classify_option( $opt['option_name'] );
			$opt['is_autoloaded']  = self::is_autoloaded( $opt['autoload'] );
		}

		return $results;
	}
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

	/**
	 * Get large options above threshold with classification.
	 *
	 * @param int $threshold Bytes
	 * @param int $limit
	 * @return array
	 */
	public static function get_large_options( $threshold = self::LARGE_OPTION_THRESHOLD, $limit = 50 ) {
		global $wpdb;
		$threshold = absint( $threshold );
		$limit     = absint( $limit );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_id, option_name, LENGTH(option_value) AS size_bytes, autoload
				 FROM {$wpdb->options}
				 WHERE LENGTH(option_value) >= %d
				 ORDER BY size_bytes DESC
				 LIMIT %d",
				$threshold,
				$limit
			),
			ARRAY_A
		);
		if ( empty( $results ) ) {
			return array();
		}

		foreach ( $results as &$opt ) {
			$opt['size_human']     = Database::format_size( $opt['size_bytes'] );
			$opt['is_protected']   = self::is_protected_option( $opt['option_name'] );
			$opt['classification'] = self::classify_option( $opt['option_name'] );
			$opt['is_autoloaded']  = self::is_autoloaded( $opt['autoload'] );
		}

		return $results;
	}

	/**
	 * Toggle autoload status for an option (e.g. from 'yes' to 'no').
	 * Rejects any request targeting a protected option (repot.text Section 11).
	 *
	 * @param int $option_id
	 * @param string $autoload 'yes' or 'no'
	 * @return array Result array with success boolean and message.
	 */
	public static function set_autoload( $option_id, $autoload = 'no' ) {
		global $wpdb;
		$option_id = absint( $option_id );
		$autoload  = ( 'yes' === $autoload ) ? 'yes' : 'no';

		// Verify option name
		$option_name = $wpdb->get_var(
			$wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_id = %d", $option_id )
		);

		if ( empty( $option_name ) ) {
			return array(
				'success' => false,
				'message' => __( 'Option not found.', 'nexura-database-cleaner' ),
			);
		}

		// Security: Prevent modifying protected options
		if ( self::is_protected_option( $option_name ) ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: option name */
					__( 'Option "%s" is a critical WordPress core setting and is protected from modification.', 'nexura-database-cleaner' ),
					esc_html( $option_name )
				),
			);
		}

		if ( function_exists( 'wp_set_option_autoload' ) ) {
			// WordPress 6.4+: core API keeps alloptions / notoptions caches consistent
			// and writes the right value for the running version (on/off or yes/no).
			// It returns false when the value was already set, which is not an error here.
			wp_set_option_autoload( $option_name, 'yes' === $autoload );
			$updated = true;
		} else {
			$updated = $wpdb->update(
				$wpdb->options,
				array( 'autoload' => $autoload ),
				array( 'option_id' => $option_id ),
				array( '%s' ),
				array( '%d' )
			);
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( $option_name, 'options' );
		}

		if ( false === $updated ) {
			return array(
				'success' => false,
				'message' => __( 'Database update failed.', 'nexura-database-cleaner' ),
			);
		}

		return array(
			'success'  => true,
			'message'  => sprintf(
				/* translators: 1: option name, 2: autoload status */
				__( 'Autoload for "%1$s" updated to "%2$s".', 'nexura-database-cleaner' ),
				esc_html( $option_name ),
				esc_html( $autoload )
			),
			'autoload' => $autoload,
		);
	}
	/**
	 * WordPress core option names that are autoloaded on a normal install.
	 */
	const CORE_OPTION_NAMES = array(
		'siteurl', 'home', 'blogname', 'blogdescription', 'users_can_register', 'admin_email', 'start_of_week',
		'use_balanceTags', 'use_smilies', 'require_name_email', 'comments_notify', 'posts_per_rss', 'rss_use_excerpt',
		'mailserver_url', 'mailserver_login', 'mailserver_pass', 'mailserver_port', 'default_category',
		'default_comment_status', 'default_ping_status', 'default_pingback_flag', 'posts_per_page', 'date_format',
		'time_format', 'links_updated_date_format', 'comment_moderation', 'moderation_notify', 'permalink_structure',
		'rewrite_rules', 'hack_file', 'blog_charset', 'moderation_keys', 'active_plugins', 'category_base',
		'ping_sites', 'comment_max_links', 'gmt_offset', 'default_email_category', 'recently_edited', 'template',
		'stylesheet', 'comment_registration', 'html_type', 'use_trackback', 'default_role', 'db_version',
		'uploads_use_yearmonth_folders', 'upload_path', 'blog_public', 'default_link_category', 'show_on_front',
		'tag_base', 'show_avatars', 'avatar_rating', 'upload_url_path', 'thumbnail_size_w', 'thumbnail_size_h',
		'thumbnail_crop', 'medium_size_w', 'medium_size_h', 'avatar_default', 'large_size_w', 'large_size_h',
		'image_default_link_type', 'image_default_size', 'image_default_align', 'close_comments_for_old_posts',
		'close_comments_days_old', 'thread_comments', 'thread_comments_depth', 'page_comments', 'comments_per_page',
		'default_comments_page', 'comment_order', 'sticky_posts', 'widget_categories', 'widget_text', 'widget_rss',
		'uninstall_plugins', 'timezone_string', 'page_for_posts', 'page_on_front', 'default_post_format',
		'link_manager_enabled', 'finished_splitting_shared_terms', 'site_icon', 'medium_large_size_w',
		'medium_large_size_h', 'wp_page_for_privacy_policy', 'show_comments_cookies_opt_in', 'admin_email_lifespan',
		'disallowed_keys', 'comment_previously_approved', 'auto_plugin_theme_update_emails', 'auto_update_core_dev',
		'auto_update_core_minor', 'auto_update_core_major', 'wp_force_deactivated_plugins', 'wp_attachment_pages_enabled',
		'initial_db_version', 'cron', 'recovery_keys', 'https_detection_errors', 'fresh_site', 'sidebars_widgets',
		'user_count', 'db_upgraded', 'WPLANG', 'recently_activated', 'can_compress_scripts', 'recovery_mode_email_last_sent',
		'theme_switched', 'auto_core_update_notified', 'nav_menu_options', 'current_theme', 'site_logo',
		'wp_notes_notify', 'wp_calendar_block_has_published_posts', 'new_admin_email',
	);

	/**
	 * Option-name prefixes for plugins whose options do not start with their folder name.
	 * Keys are plugin folder names.
	 */
	const KNOWN_SOURCE_KEYS = array(
		'wordpress-seo'           => array( 'wpseo', 'yoast' ),
		'wordpress-seo-premium'   => array( 'wpseo', 'yoast' ),
		'woocommerce'             => array( 'woocommerce', 'wc_', '_wc_', 'wcpay' ),
		'seo-by-rank-math'        => array( 'rank_math', 'rank-math' ),
		'all-in-one-seo-pack'     => array( 'aioseo' ),
		'wordfence'               => array( 'wordfence', 'wf_' ),
		'elementor'               => array( 'elementor', '_elementor' ),
		'elementor-pro'           => array( 'elementor_pro', '_elementor_pro' ),
		'jetpack'                 => array( 'jetpack' ),
		'litespeed-cache'         => array( 'litespeed' ),
		'wp-rocket'               => array( 'wp_rocket', 'rocket_' ),
		'w3-total-cache'          => array( 'w3tc' ),
		'contact-form-7'          => array( 'wpcf7' ),
		'updraftplus'             => array( 'updraft' ),
		'advanced-custom-fields'  => array( 'acf_', 'acf-' ),
		'wpforms-lite'            => array( 'wpforms' ),
		'wpforms'                 => array( 'wpforms' ),
		'google-site-kit'         => array( 'googlesitekit' ),
		'akismet'                 => array( 'akismet', 'wordpress_api_key' ),
		'wp-mail-smtp'            => array( 'wp_mail_smtp' ),
		'google-analytics-for-wordpress' => array( 'monsterinsights' ),
		'wp-super-cache'          => array( 'wpsupercache', 'ossdl_' ),
		'autoptimize'             => array( 'autoptimize' ),
		'really-simple-ssl'       => array( 'rlrsssl', 'rsssl' ),
		'duplicate-post'          => array( 'duplicate_post' ),
		'classic-editor'          => array( 'classic-editor' ),
		'nexura-database-cleaner' => array( 'nexura_database_cleaner' ),
		'nexura-database-cleaner-pro' => array( 'nexura_database_cleaner' ),
	);

	/**
	 * Autoloaded options grouped by the plugin, theme or core part that owns them.
	 *
	 * Attribution is by option-name prefix, so it is a best guess and is shown as one.
	 *
	 * @return array{total_bytes:float,groups:array}
	 */
	public static function autoload_by_source() {
		global $wpdb;

		$values       = self::autoload_values();
		$placeholders = implode( ',', array_fill( 0, count( $values ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a list of %s.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name, LENGTH(option_value) AS size_bytes FROM {$wpdb->options} WHERE autoload IN ({$placeholders})", $values ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		$sources = self::plugin_sources();
		$theme   = get_option( 'stylesheet' );
		$groups  = array();
		$total   = 0.0;

		foreach ( (array) $rows as $row ) {
			$name  = (string) $row['option_name'];
			$bytes = (float) $row['size_bytes'];
			$total += $bytes;
			$lower = strtolower( $name );

			if ( 0 === strpos( $name, '_transient_' ) || 0 === strpos( $name, '_site_transient_' ) ) {
				$key   = 'transients';
				$group = array( 'type' => 'transient', 'label' => __( 'Transients (no expiry)', 'nexura-database-cleaner' ) );
			} elseif ( in_array( $name, self::CORE_OPTION_NAMES, true ) || self::is_protected_option( $name ) || 0 === strpos( $name, 'widget_' ) || $name === $wpdb->prefix . 'user_roles' ) {
				$key   = 'core';
				$group = array( 'type' => 'core', 'label' => __( 'WordPress core', 'nexura-database-cleaner' ) );
			} elseif ( 0 === strpos( $name, 'theme_mods_' ) ) {
				$is_active_theme = ( ( 'theme_mods_' . $theme ) === $name );
				$key             = $is_active_theme ? 'theme_active' : 'theme_inactive';
				$group           = array(
					'type'  => 'theme',
					'label' => $is_active_theme ? __( 'Active theme settings', 'nexura-database-cleaner' ) : __( 'Theme settings (inactive themes)', 'nexura-database-cleaner' ),
				);
			} elseif ( 0 === strpos( $lower, 'fs_' ) ) {
				$key   = 'freemius';
				$group = array( 'type' => 'shared', 'label' => __( 'Freemius SDK (shared by plugins that use it)', 'nexura-database-cleaner' ) );
			} else {
				$match = self::match_source( $lower, $sources );
				if ( $match ) {
					$key   = 'plugin:' . $match['file'];
					$group = array(
						'type'   => 'plugin',
						'label'  => $match['name'],
						'plugin' => $match['file'],
						'active' => $match['active'],
					);
				} else {
					$prefix = self::name_prefix( $name );
					$key    = 'unknown:' . $prefix;
					$group  = array(
						'type'  => 'unknown',
						/* translators: %s: option name prefix */
						'label' => sprintf( __( 'Unknown source: %s…', 'nexura-database-cleaner' ), $prefix ),
					);
				}
			}

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array_merge(
					array(
						'key'    => $key,
						'count'  => 0,
						'bytes'  => 0.0,
						'names'  => array(),
						'top'    => array(),
						'active' => null,
					),
					$group
				);
			}
			$groups[ $key ]['count']++;
			$groups[ $key ]['bytes']  += $bytes;
			$groups[ $key ]['names'][] = $name;
			$groups[ $key ]['top'][]   = array( 'name' => $name, 'bytes' => $bytes );
		}

		foreach ( $groups as &$group ) {
			usort(
				$group['top'],
				static function ( $a, $b ) {
					return $b['bytes'] <=> $a['bytes'];
				}
			);
			$group['top']         = array_slice( $group['top'], 0, 5 );
			$group['bytes_human'] = Database::format_size( $group['bytes'] );
			$group['share']       = $total > 0 ? $group['bytes'] / $total : 0;
			$group['can_disable'] = ( 'plugin' === $group['type'] && false === $group['active'] ) || 'theme_inactive' === $group['key'];
			$group['suggestion']  = self::source_suggestion( $group );
		}
		unset( $group );

		uasort(
			$groups,
			static function ( $a, $b ) {
				return $b['bytes'] <=> $a['bytes'];
			}
		);

		return array(
			'total_bytes' => $total,
			'groups'      => array_values( $groups ),
		);
	}

	/**
	 * Turn autoload off for every option of one group.
	 *
	 * Only allowed for options of an installed but inactive plugin, or of inactive themes:
	 * nothing reads them on a normal page view, and get_option() still works if the plugin
	 * is turned back on. Protected options are never touched.
	 *
	 * @param string $group_key Group key from autoload_by_source().
	 * @return array{success:bool,message:string,changed?:int}
	 */
	public static function disable_group_autoload( $group_key ) {
		$data  = self::autoload_by_source();
		$group = null;
		foreach ( $data['groups'] as $candidate ) {
			if ( $candidate['key'] === $group_key ) {
				$group = $candidate;
				break;
			}
		}

		if ( null === $group || empty( $group['can_disable'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Autoload can only be turned off in one step for inactive plugins and inactive themes.', 'nexura-database-cleaner' ),
			);
		}

		$names = array();
		foreach ( $group['names'] as $name ) {
			if ( ! self::is_protected_option( $name ) ) {
				$names[] = $name;
			}
		}

		if ( empty( $names ) ) {
			return array(
				'success' => false,
				'message' => __( 'No options to change.', 'nexura-database-cleaner' ),
			);
		}

		if ( function_exists( 'wp_set_options_autoload' ) ) {
			wp_set_options_autoload( $names, false );
		} else {
			global $wpdb;
			foreach ( $names as $name ) {
				$wpdb->update( $wpdb->options, array( 'autoload' => 'no' ), array( 'option_name' => $name ), array( '%s' ), array( '%s' ) );
				wp_cache_delete( $name, 'options' );
			}
			wp_cache_delete( 'alloptions', 'options' );
		}

		return array(
			'success' => true,
			'changed' => count( $names ),
			'message' => sprintf(
				/* translators: 1: number of options, 2: group label, 3: size */
				_n( 'Autoload turned off for %1$d option of %2$s (%3$s no longer loads on every page).', 'Autoload turned off for %1$d options of %2$s (%3$s no longer loads on every page).', count( $names ), 'nexura-database-cleaner' ),
				count( $names ),
				$group['label'],
				$group['bytes_human']
			),
		);
	}

	/**
	 * Installed plugins with the option-name prefixes they are likely to use.
	 *
	 * @return array<int,array{file:string,name:string,active:bool,keys:string[]}>
	 */
	private static function plugin_sources() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$sources = array();
		foreach ( get_plugins() as $file => $data ) {
			$dir  = ( false !== strpos( $file, '/' ) ) ? dirname( $file ) : basename( $file, '.php' );
			$dir  = strtolower( $dir );
			$keys = array( $dir, str_replace( '-', '_', $dir ) );
			if ( ! empty( $data['TextDomain'] ) ) {
				$keys[] = strtolower( $data['TextDomain'] );
				$keys[] = str_replace( '-', '_', strtolower( $data['TextDomain'] ) );
			}
			// Generic names would match unrelated options.
			$keys = array_filter(
				$keys,
				static function ( $key ) {
					return strlen( $key ) >= 5 && ! in_array( $key, array( 'wordpress', 'plugin', 'plugins', 'default' ), true );
				}
			);
			if ( isset( self::KNOWN_SOURCE_KEYS[ $dir ] ) ) {
				$keys = array_merge( $keys, self::KNOWN_SOURCE_KEYS[ $dir ] );
			}

			$sources[] = array(
				'file'   => $file,
				'name'   => ! empty( $data['Name'] ) ? $data['Name'] : $dir,
				'active' => is_plugin_active( $file ),
				'keys'   => array_values( array_unique( $keys ) ),
			);
		}

		/**
		 * Filter the plugin → option-prefix map used by the autoload breakdown.
		 *
		 * @param array $sources Installed plugins with their option-name prefixes.
		 */
		return (array) apply_filters( 'nexura_database_cleaner_autoload_sources', $sources );
	}

	/**
	 * Plugin whose prefix matches the option name. Longest prefix wins; an active
	 * plugin wins a tie, so an option is never blamed on an inactive plugin by mistake.
	 *
	 * @param string $lower_name Lower-case option name.
	 * @param array  $sources    From plugin_sources().
	 * @return array|null
	 */
	private static function match_source( $lower_name, $sources ) {
		$best     = null;
		$best_len = 0;
		foreach ( $sources as $source ) {
			foreach ( $source['keys'] as $key ) {
				$len = strlen( $key );
				if ( $len > 0 && 0 === strpos( $lower_name, $key ) && ( $len > $best_len || ( $len === $best_len && $source['active'] && ! $best['active'] ) ) ) {
					$best     = $source;
					$best_len = $len;
				}
			}
		}
		return $best;
	}

	/**
	 * Grouping prefix for an unmatched option name: first part before _ - or . (two parts if short).
	 *
	 * @param string $name Option name.
	 * @return string
	 */
	private static function name_prefix( $name ) {
		$parts  = preg_split( '/[_\-.]/', ltrim( $name, '_' ), -1, PREG_SPLIT_NO_EMPTY );
		$prefix = isset( $parts[0] ) ? $parts[0] : $name;
		if ( strlen( $prefix ) < 4 && isset( $parts[1] ) ) {
			$prefix .= '_' . $parts[1];
		}
		return strtolower( $prefix );
	}

	/**
	 * Plain advice for one group.
	 *
	 * @param array $group Group.
	 * @return string
	 */
	private static function source_suggestion( $group ) {
		$large = $group['bytes'] >= 100 * KB_IN_BYTES;

		switch ( $group['type'] ) {
			case 'plugin':
				if ( false === $group['active'] ) {
					return __( 'This plugin is not active, but its options still load on every page. Turning autoload off is safe and can be undone. If you removed the plugin for good, Pro can delete its leftover options.', 'nexura-database-cleaner' );
				}
				return $large
					? __( 'An active plugin loads this much on every page. Look in its settings for logs, caches or stats it keeps in options. Do not turn autoload off for an active plugin unless its documentation says so.', 'nexura-database-cleaner' )
					: '';
			case 'theme':
				return ( 'theme_inactive' === $group['key'] )
					? __( 'Settings of themes you are not using. Turning autoload off is safe.', 'nexura-database-cleaner' )
					: '';
			case 'transient':
				return $large
					? __( 'Transients saved without an expiry are autoloaded by WordPress. The plugin that saves them is the place to fix this; deleting them only helps until they are saved again.', 'nexura-database-cleaner' )
					: '';
			case 'unknown':
				return $group['bytes'] >= 50 * KB_IN_BYTES
					? __( 'Not matched to an installed plugin. It may be left over from a deleted plugin. Check the option names before changing them.', 'nexura-database-cleaner' )
					: '';
			default:
				return '';
		}
	}
}
