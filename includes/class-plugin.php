<?php
/**
 * Wiring: autoload, tables, daily event, admin page, privacy.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * The daily WP-Cron hook.
	 */
	public const CRON_HOOK = 'rftl_daily';

	/**
	 * Load classes and register hooks.
	 */
	public static function boot(): void {
		foreach ( array( 'installer', 'settings', 'history', 'mail', 'runner', 'status', 'privacy', 'admin' ) as $file ) {
			require_once RFTL_DIR . '/includes/class-' . $file . '.php';
		}

		register_activation_hook( RFTL_FILE, array( self::class, 'activate' ) );
		register_deactivation_hook( RFTL_FILE, array( self::class, 'deactivate' ) );

		add_action( 'plugins_loaded', array( Installer::class, 'maybe_upgrade' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::CRON_HOOK, array( self::class, 'cron' ) );
		add_action( 'deleted_user', array( History::class, 'delete_user' ) );
		add_action( 'before_delete_post', array( History::class, 'delete_course' ) );
		Privacy::register();
		if ( is_admin() ) {
			Admin::register();
		}
	}

	/**
	 * Activation: tables and the daily event.
	 */
	public static function activate(): void {
		Installer::install();
		self::schedule();
	}

	/**
	 * Deactivation: stop the daily event. Data stays until uninstall.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Make sure the daily event exists.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * The daily event: run only while Tutor LMS is active.
	 */
	public static function cron(): void {
		if ( function_exists( 'tutor_utils' ) ) {
			Runner::run( time() );
		}
	}
}
