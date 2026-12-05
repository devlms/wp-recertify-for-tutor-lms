<?php
/**
 * Past certifications and sent reminders.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The plugin's own tables.

/**
 * Reads and writes the plugin's tables.
 */
final class History {

	/**
	 * Past certifications of a learner, newest first.
	 *
	 * @param int $user_id User id.
	 * @return object[]
	 */
	public static function for_user( int $user_id ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$wpdb->prefix}rftl_history WHERE user_id = %d ORDER BY expired_at DESC, id DESC", $user_id )
		);
	}

	/**
	 * How many past certifications a course has.
	 *
	 * @param int $course_id Course id.
	 * @return int
	 */
	public static function count_for_course( int $course_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}rftl_history WHERE course_id = %d", $course_id )
		);
	}

	/**
	 * Archive a certification before its reset.
	 *
	 * @param int    $user_id      User id.
	 * @param int    $course_id    Course id.
	 * @param string $completed_at Completion time, GMT.
	 * @param string $expired_at   Expiry time, GMT.
	 * @param string $certificate  Tutor's completion hash (the certificate id in Tutor LMS Pro).
	 * @param int    $lessons      Lessons the learner had completed.
	 */
	public static function archive( int $user_id, int $course_id, string $completed_at, string $expired_at, string $certificate, int $lessons ): void {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'rftl_history',
			array(
				'user_id'           => $user_id,
				'course_id'         => $course_id,
				'completed_at'      => $completed_at,
				'expired_at'        => $expired_at,
				'certificate'       => $certificate,
				'lessons_completed' => $lessons,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d' )
		);
	}

	/**
	 * Reminder days already sent for a completion.
	 *
	 * @param int $completion_id Tutor's completion row (a comment id).
	 * @return int[]
	 */
	public static function sent_days( int $completion_id ): array {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( "SELECT days FROM {$wpdb->prefix}rftl_reminders WHERE completion_id = %d", $completion_id ) )
		);
	}

	/**
	 * Record a reminder. Returns false when it was already recorded (another run got there first).
	 *
	 * @param int    $user_id       User id.
	 * @param int    $course_id     Course id.
	 * @param int    $completion_id Completion row id.
	 * @param int    $days          Reminder threshold.
	 * @param string $sent_at       GMT time.
	 * @return bool
	 */
	public static function record_reminder( int $user_id, int $course_id, int $completion_id, int $days, string $sent_at ): bool {
		global $wpdb;
		$done = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->prefix}rftl_reminders (user_id, course_id, completion_id, days, sent_at) VALUES (%d, %d, %d, %d, %s)",
				$user_id,
				$course_id,
				$completion_id,
				$days,
				$sent_at
			)
		);
		return 1 === $done;
	}

	/**
	 * Remove a reminder record whose email could not be sent.
	 *
	 * @param int $completion_id Completion row id.
	 * @param int $days          Reminder threshold.
	 */
	public static function forget_reminder( int $completion_id, int $days ): void {
		global $wpdb;
		$wpdb->delete(
			$wpdb->prefix . 'rftl_reminders',
			array(
				'completion_id' => $completion_id,
				'days'          => $days,
			),
			array( '%d', '%d' )
		);
	}

	/**
	 * How many reminders a learner has been sent.
	 *
	 * @param int $user_id User id.
	 * @return int
	 */
	public static function reminders_sent( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}rftl_reminders WHERE user_id = %d", $user_id ) );
	}

	/**
	 * Remove everything about a user (deleted account or erasure request).
	 *
	 * @param int $user_id User id.
	 * @return int Rows removed.
	 */
	public static function delete_user( $user_id ): int {
		global $wpdb;
		$user_id = (int) $user_id;
		$n       = (int) $wpdb->delete( $wpdb->prefix . 'rftl_history', array( 'user_id' => $user_id ), array( '%d' ) );
		return $n + (int) $wpdb->delete( $wpdb->prefix . 'rftl_reminders', array( 'user_id' => $user_id ), array( '%d' ) );
	}

	/**
	 * Remove a deleted course's rows.
	 *
	 * @param int $post_id Post being deleted.
	 */
	public static function delete_course( $post_id ): void {
		global $wpdb;
		if ( ! function_exists( 'tutor' ) || get_post_type( $post_id ) !== tutor()->course_post_type ) {
			return;
		}
		$wpdb->delete( $wpdb->prefix . 'rftl_history', array( 'course_id' => (int) $post_id ), array( '%d' ) );
		$wpdb->delete( $wpdb->prefix . 'rftl_reminders', array( 'course_id' => (int) $post_id ), array( '%d' ) );
	}
}
