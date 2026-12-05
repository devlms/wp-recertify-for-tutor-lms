<?php
/**
 * Emails to learners.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

defined( 'ABSPATH' ) || exit;

/**
 * Reminder and expiry emails, plain text, in the learner's language.
 */
final class Mail {

	/**
	 * Remind a learner that their completion expires soon.
	 *
	 * @param int $user_id   User id.
	 * @param int $course_id Course id.
	 * @param int $expires   Expiry time.
	 */
	public static function reminder( int $user_id, int $course_id, int $expires ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$switched = switch_to_user_locale( $user_id );
		$course   = get_the_title( $course_id );
		$date     = wp_date( get_option( 'date_format' ), $expires );
		/* translators: 1: course title, 2: date. */
		$subject = sprintf( __( 'Your "%1$s" completion expires on %2$s', 'recertify-for-tutor-lms' ), $course, $date );
		$body    = sprintf(
			/* translators: 1: learner name, 2: course title, 3: date, 4: course link. */
			__( "Hello %1\$s,\n\nYour completion of \"%2\$s\" expires on %3\$s. After that date your progress in the course is reset and you will need to complete it again.\n\nYou can take it again here:\n%4\$s", 'recertify-for-tutor-lms' ),
			$user->display_name,
			$course,
			$date,
			get_permalink( $course_id )
		);
		$sent = self::send( $user->user_email, $subject, $body );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $sent;
	}

	/**
	 * Tell a learner their completion expired and the course is ready to take again.
	 *
	 * @param int $user_id   User id.
	 * @param int $course_id Course id.
	 */
	public static function expired( int $user_id, int $course_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}
		$switched = switch_to_user_locale( $user_id );
		$course   = get_the_title( $course_id );
		/* translators: %s: course title. */
		$subject = sprintf( __( 'Please complete "%s" again', 'recertify-for-tutor-lms' ), $course );
		$body    = sprintf(
			/* translators: 1: learner name, 2: course title, 3: course link. */
			__( "Hello %1\$s,\n\nYour completion of \"%2\$s\" has expired, so your progress in the course was reset. You are still enrolled. Please complete it again:\n%3\$s", 'recertify-for-tutor-lms' ),
			$user->display_name,
			$course,
			get_permalink( $course_id )
		);
		$sent = self::send( $user->user_email, $subject, $body );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $sent;
	}

	/**
	 * Send, with filters for sites that want their own wording.
	 *
	 * @param string $to      Address.
	 * @param string $subject Subject.
	 * @param string $body    Body.
	 * @return bool Whether WordPress accepted it.
	 */
	private static function send( string $to, string $subject, string $body ): bool {
		return (bool) wp_mail(
			$to,
			(string) apply_filters( 'rftl_mail_subject', $subject, $to ),
			(string) apply_filters( 'rftl_mail_body', $body, $to )
		);
	}
}
