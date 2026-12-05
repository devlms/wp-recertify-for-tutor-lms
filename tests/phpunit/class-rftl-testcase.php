<?php
/**
 * Shared helpers: courses with a topic and a lesson, enrolled learners, completions dated in the past.
 *
 * @package RecertifyForTutorLMS
 */

use RecertifyForTutorLMS\Installer;
use RecertifyForTutorLMS\Settings;
use Tutor\Models\CourseModel;
use Tutor\Models\EnrollmentModel;
use Tutor\Models\LessonModel;

/**
 * Base test case.
 */
abstract class RFTL_TestCase extends WP_UnitTestCase {

	/**
	 * A fixed "now" for every test: 2026-06-01 12:00 UTC.
	 *
	 * @var int
	 */
	protected $now = 1780315200;

	/**
	 * Create the plugin tables and clear sent mail.
	 */
	public function set_up(): void {
		parent::set_up();
		Installer::install();
		reset_phpmailer_instance();
		// wp-env's site host is localhost, and PHPMailer refuses wordpress@localhost as a sender.
		add_filter(
			'wp_mail_from',
			static function () {
				return 'wordpress@example.org';
			}
		);
	}

	/**
	 * A published course with one topic and one lesson.
	 *
	 * @param int $days      Days a completion stays valid; 0 leaves the course off.
	 * @param int[] $reminders Reminder days before expiry.
	 * @return array{course:int, lesson:int}
	 */
	protected function course( int $days = 365, array $reminders = array( 30, 7 ) ): array {
		$course = self::factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
				'post_title'  => 'Fire safety',
			)
		);
		$topic  = self::factory()->post->create(
			array(
				'post_type'   => 'topics',
				'post_parent' => $course,
				'post_status' => 'publish',
			)
		);
		$lesson = self::factory()->post->create(
			array(
				'post_type'   => tutor()->lesson_post_type,
				'post_parent' => $topic,
				'post_status' => 'publish',
			)
		);
		if ( $days > 0 ) {
			Settings::save( $course, $days, $reminders );
		}
		return array(
			'course' => $course,
			'lesson' => $lesson,
		);
	}

	/**
	 * An enrolled learner who completed the lesson and the course $ago days before $this->now.
	 *
	 * @param array $c   Course from course().
	 * @param float $ago Days ago.
	 * @return int User id.
	 */
	protected function completed_learner( array $c, float $ago ): int {
		$user = self::factory()->user->create(
			array(
				'role'       => 'subscriber',
				'user_email' => 'learner' . wp_rand() . '@example.com',
			)
		);
		$this->enrol( $c['course'], $user );
		LessonModel::mark_lesson_complete( $c['lesson'], $user );
		CourseModel::mark_course_as_completed( $c['course'], $user );
		$this->date_completion( $c['course'], $user, $ago );
		return $user;
	}

	/**
	 * Enrol a user in a free course (Tutor completes free enrolments at once).
	 *
	 * @param int $course Course id.
	 * @param int $user   User id.
	 */
	protected function enrol( int $course, int $user ): void {
		EnrollmentModel::do_enroll( $course, 0, $user );
	}

	/**
	 * Move a completion back in time.
	 *
	 * @param int   $course Course id.
	 * @param int   $user   User id.
	 * @param float $ago    Days before $this->now.
	 */
	protected function date_completion( int $course, int $user, float $ago ): void {
		global $wpdb;
		$gmt = gmdate( 'Y-m-d H:i:s', (int) ( $this->now - $ago * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$wpdb->comments,
			array(
				'comment_date'     => get_date_from_gmt( $gmt ),
				'comment_date_gmt' => $gmt,
			),
			array(
				'comment_post_ID' => $course,
				'user_id'         => $user,
				'comment_type'    => 'course_completed',
			)
		);
	}

	/**
	 * Whether Tutor sees the course as completed, without its cache.
	 *
	 * @param int $course Course id.
	 * @param int $user   User id.
	 * @return bool
	 */
	protected function is_completed( int $course, int $user ): bool {
		return (bool) tutor_utils()->is_completed_course( $course, $user, false );
	}

	/**
	 * Mail sent since set_up, as [to, subject, body].
	 *
	 * @return array<int, array{to:string, subject:string, body:string}>
	 */
	protected function mails(): array {
		$out = array();
		foreach ( tests_retrieve_phpmailer_instance()->mock_sent as $m ) {
			$out[] = array(
				'to'      => $m['to'][0][0],
				'subject' => $m['subject'],
				'body'    => $m['body'],
			);
		}
		return $out;
	}
}
