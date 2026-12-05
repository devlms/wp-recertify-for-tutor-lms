<?php
/**
 * PHPUnit bootstrap: the WordPress test suite inside wp-env, with Tutor LMS and this plugin loaded.
 *
 * @package RecertifyForTutorLMS
 */

$rftl_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/wordpress-phpunit';
require_once $rftl_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require WP_PLUGIN_DIR . '/tutor/tutor.php';
		require dirname( __DIR__, 2 ) . '/recertify-for-tutor-lms.php';
	}
);

require $rftl_tests_dir . '/includes/bootstrap.php';
