<?php
/**
 * Database tables.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin's two tables.
 */
final class Installer {

	/**
	 * Option holding the installed schema version.
	 */
	public const OPTION = 'rftl_db_version';

	/**
	 * Schema version.
	 */
	public const DB_VERSION = '1';

	/**
	 * Create or update the tables.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		// One row per expired certification: what the learner had before the reset.
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rftl_history (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				course_id bigint(20) unsigned NOT NULL,
				completed_at datetime NOT NULL,
				expired_at datetime NOT NULL,
				certificate varchar(64) NOT NULL DEFAULT '',
				lessons_completed int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY user_id (user_id),
				KEY course_id (course_id)
			) $charset;"
		);

		// One row per reminder sent, keyed by the completion so a new completion gets new reminders.
		dbDelta(
			"CREATE TABLE {$wpdb->prefix}rftl_reminders (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				course_id bigint(20) unsigned NOT NULL,
				completion_id bigint(20) unsigned NOT NULL,
				days int(10) unsigned NOT NULL,
				sent_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY completion_days (completion_id,days),
				KEY user_id (user_id)
			) $charset;"
		);

		update_option( self::OPTION, self::DB_VERSION, false );
	}

	/**
	 * Install when the stored schema version differs (updates replace files without activation).
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::OPTION ) !== self::DB_VERSION ) {
			self::install();
		}
	}
}
