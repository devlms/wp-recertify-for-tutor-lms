<?php
/**
 * The daily run: reminders first, then expiry.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

defined( 'ABSPATH' ) || exit;

/**
 * Sends reminders and resets expired completions.
 */
final class Runner {

	/**
	 * Default number of resets in one run.
	 */
	public const MAX_RESETS = 200;

	/**
	 * Run for every course that has recertification on.
	 *
	 * @param int $now Unix time to treat as now.
	 * @return array{reminded:int, expired:int}
	 */
	public static function run( int $now ): array {
		$out = array(
			'reminded' => 0,
			'expired'  => 0,
		);
		/**
		 * How many completions one run may reset. The rest wait for the next run, oldest first.
		 *
		 * @param int $max Default 200.
		 */
		$left = max( 0, (int) apply_filters( 'rftl_max_resets_per_run', self::MAX_RESETS ) );

		foreach ( Settings::courses() as $course_id ) {
			$settings = Settings::get( $course_id );
			$valid    = $settings['days'] * DAY_IN_SECONDS;
			foreach ( self::completions( $course_id ) as $row ) {
				if ( ! get_userdata( (int) $row->user_id ) ) {
					continue;
				}
				$expires = strtotime( $row->completed_gmt . ' UTC' ) + $valid;
				if ( $expires <= $now ) {
					if ( $left > 0 && self::expire( $course_id, $row, $now ) ) {
						--$left;
						++$out['expired'];
					}
					continue;
				}
				if ( self::enrolled( $course_id, (int) $row->user_id ) && self::remind( $course_id, $row, $settings['reminders'], $expires, $now ) ) {
					++$out['reminded'];
				}
			}
		}
		return $out;
	}

	/**
	 * Tutor LMS completions of a course, oldest first.
	 *
	 * @param int $course_id Course id.
	 * @return object[] With comment_ID, user_id, completed_gmt, hash.
	 */
	public static function completions( int $course_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Tutor keeps completions as comments; no API lists them per course.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT comment_ID, user_id, comment_date_gmt AS completed_gmt, comment_content AS hash
				   FROM {$wpdb->comments}
				  WHERE comment_agent = 'TutorLMSPlugin' AND comment_type = 'course_completed' AND comment_post_ID = %d
			   ORDER BY comment_date_gmt ASC, comment_ID ASC",
				$course_id
			)
		);
	}

	/**
	 * Send the nearest reminder that is due and not sent yet for this completion.
	 *
	 * @param int    $course_id Course id.
	 * @param object $row       Completion.
	 * @param int[]  $reminders Reminder days, largest first.
	 * @param int    $expires   Expiry time.
	 * @param int    $now       Now.
	 * @return bool Whether a reminder went out.
	 */
	private static function remind( int $course_id, $row, array $reminders, int $expires, int $now ): bool {
		$due = array_filter( $reminders, static fn( $d ) => $expires - $d * DAY_IN_SECONDS <= $now );
		if ( ! $due ) {
			return false;
		}
		$nearest = min( $due );
		$sent    = History::sent_days( (int) $row->comment_ID );
		if ( $sent && min( $sent ) <= $nearest ) {
			return false;
		}
		// Record first: a second run at the same moment cannot send it twice.
		if ( ! History::record_reminder( (int) $row->user_id, $course_id, (int) $row->comment_ID, $nearest, gmdate( 'Y-m-d H:i:s', $now ) ) ) {
			return false;
		}
		if ( ! Mail::reminder( (int) $row->user_id, $course_id, $expires ) ) {
			// Not sent: forget it so the next run tries again.
			History::forget_reminder( (int) $row->comment_ID, $nearest );
			return false;
		}
		return true;
	}

	/**
	 * Whether a learner still has an active enrolment in the course.
	 *
	 * @param int $course_id Course id.
	 * @param int $user_id   User id.
	 * @return bool
	 */
	private static function enrolled( int $course_id, int $user_id ): bool {
		global $wpdb;
		// Not EnrollmentModel::is_enrolled(): it caches a "no" for the whole request, so it can be stale within one run.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_parent = %d AND post_author = %d AND post_status = 'completed' LIMIT 1",
				$course_id,
				$user_id
			)
		);
	}

	/**
	 * Archive a completion, then reset the learner's progress in that course through Tutor LMS.
	 *
	 * @param int    $course_id Course id.
	 * @param object $row       Completion.
	 * @param int    $now       Now.
	 * @return bool
	 */
	private static function expire( int $course_id, $row, int $now ): bool {
		$user_id  = (int) $row->user_id;
		$enrolled = self::enrolled( $course_id, $user_id );
		$lessons  = 0;
		foreach ( tutor_utils()->get_course_content_ids_by( tutor()->lesson_post_type, tutor()->course_post_type, $course_id ) as $lesson_id ) {
			if ( get_user_meta( $user_id, '_tutor_completed_lesson_id_' . $lesson_id, true ) ) {
				++$lessons;
			}
		}
		History::archive( $user_id, $course_id, $row->completed_gmt, gmdate( 'Y-m-d H:i:s', $now ), (string) $row->hash, $lessons );
		tutor_utils()->delete_course_progress( $course_id, $user_id );

		if ( tutor_utils()->is_completed_course( $course_id, $user_id, false ) ) {
			return false;
		}
		// Learners who left the course lose the completion too, but get no "take it again" email.
		if ( $enrolled ) {
			Mail::expired( $user_id, $course_id );
		}

		/**
		 * After a learner's completion of a course expired and their progress was reset.
		 *
		 * @param int $course_id Course id.
		 * @param int $user_id   User id.
		 */
		do_action( 'rftl_certification_expired', $course_id, $user_id );
		return true;
	}
}
