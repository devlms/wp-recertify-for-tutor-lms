<?php
/**
 * E2E seed, run with: wp eval-file. A course "Fire safety" with three learners who finished it 10, 350 and 400 days ago.
 *
 * @package RecertifyForTutorLMS
 */

use Tutor\Models\CourseModel;
use Tutor\Models\EnrollmentModel;

global $wpdb;
foreach ( get_posts( array( 'post_type' => 'courses', 'title' => 'Fire safety', 'post_status' => 'any', 'numberposts' => -1 ) ) as $old ) {
	wp_delete_post( $old->ID, true );
}
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_type = 'course_completed'" );
foreach ( array( 'rftl_history', 'rftl_reminders' ) as $t ) {
	$wpdb->query( "DELETE FROM {$wpdb->prefix}{$t}" ); // phpcs:ignore
}

$course = wp_insert_post( array( 'post_type' => 'courses', 'post_status' => 'publish', 'post_title' => 'Fire safety' ) );
$topic  = wp_insert_post( array( 'post_type' => 'topics', 'post_status' => 'publish', 'post_parent' => $course, 'post_title' => 'Week 1' ) );
wp_insert_post( array( 'post_type' => 'lesson', 'post_status' => 'publish', 'post_parent' => $topic, 'post_title' => 'Evacuation routes' ) );

foreach ( array( 'amina.haddad' => array( 'Amina Haddad', 10 ), 'lucas.moreau' => array( 'Lucas Moreau', 350 ), 'priya.nair' => array( 'Priya Nair', 400 ) ) as $login => $info ) {
	$user = get_user_by( 'login', $login );
	$id   = $user ? $user->ID : wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => $login . '@example.com', 'display_name' => $info[0], 'role' => 'subscriber' ) );
	EnrollmentModel::do_enroll( $course, 0, $id );
	CourseModel::mark_course_as_completed( $course, $id );
	$gmt = gmdate( 'Y-m-d H:i:s', time() - $info[1] * DAY_IN_SECONDS );
	$wpdb->update( $wpdb->comments, array( 'comment_date_gmt' => $gmt, 'comment_date' => get_date_from_gmt( $gmt ) ), array( 'comment_post_ID' => $course, 'user_id' => $id, 'comment_type' => 'course_completed' ) ); // phpcs:ignore
}
echo $course; // phpcs:ignore
