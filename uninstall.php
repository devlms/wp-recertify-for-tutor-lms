<?php
/**
 * Uninstall: remove the plugin's tables, settings and schedule. Tutor LMS data is not touched.
 *
 * @package RecertifyForTutorLMS
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own tables, fixed names.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rftl_history" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rftl_reminders" );
// phpcs:enable
delete_post_meta_by_key( '_rftl_valid_days' );
delete_post_meta_by_key( '_rftl_reminder_days' );
delete_option( 'rftl_db_version' );
wp_clear_scheduled_hook( 'rftl_daily' );
