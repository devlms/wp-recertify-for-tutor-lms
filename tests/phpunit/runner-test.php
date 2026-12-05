<?php
/**
 * The daily run: reminders, then expiry.
 *
 * @package RecertifyForTutorLMS
 */

require_once __DIR__ . '/class-rftl-testcase.php';

use RecertifyForTutorLMS\History;
use RecertifyForTutorLMS\Runner;
use Tutor\Models\EnrollmentModel;
use Tutor\Models\LessonModel;
use Tutor\Models\CourseModel;

/**
 * Runner tests.
 *
 * @covers \RecertifyForTutorLMS\Runner
 */
class Runner_Test extends RFTL_TestCase {

	public function test_expired_completion_is_reset_and_archived(): void {
		$c    = $this->course( 365 );
		$user = $this->completed_learner( $c, 366 );
		$hash = tutor_utils()->is_completed_course( $c['course'], $user, false )->completed_hash;

		$result = Runner::run( $this->now );

		$this->assertSame( 1, $result['expired'] );
		$this->assertFalse( $this->is_completed( $c['course'], $user ) );
		$this->assertSame( '', (string) get_user_meta( $user, '_tutor_completed_lesson_id_' . $c['lesson'], true ) );
		$rows = History::for_user( $user );
		$this->assertCount( 1, $rows );
		$this->assertSame( $c['course'], (int) $rows[0]->course_id );
		$this->assertSame( $hash, $rows[0]->certificate );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $this->now - 366 * DAY_IN_SECONDS ), $rows[0]->completed_at );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $this->now ), $rows[0]->expired_at );
	}

	public function test_learner_stays_enrolled_after_reset(): void {
		$c    = $this->course( 365 );
		$user = $this->completed_learner( $c, 400 );

		Runner::run( $this->now );

		$this->assertNotFalse( EnrollmentModel::is_enrolled( $c['course'], $user ) );
	}

	public function test_valid_completion_is_untouched(): void {
		$c    = $this->course( 365 );
		$user = $this->completed_learner( $c, 364 );

		$result = Runner::run( $this->now );

		$this->assertSame( 0, $result['expired'] );
		$this->assertTrue( $this->is_completed( $c['course'], $user ) );
		$this->assertSame( array(), History::for_user( $user ) );
	}

	public function test_course_without_settings_is_never_reset(): void {
		$c    = $this->course( 0 );
		$user = $this->completed_learner( $c, 2000 );

		Runner::run( $this->now );

		$this->assertTrue( $this->is_completed( $c['course'], $user ) );
		$this->assertSame( array(), $this->mails() );
	}

	public function test_other_courses_of_the_learner_keep_their_progress(): void {
		$a    = $this->course( 365 );
		$b    = $this->course( 0 );
		$user = $this->completed_learner( $a, 400 );
		$this->enrol( $b['course'], $user );
		LessonModel::mark_lesson_complete( $b['lesson'], $user );
		CourseModel::mark_course_as_completed( $b['course'], $user );

		Runner::run( $this->now );

		$this->assertFalse( $this->is_completed( $a['course'], $user ) );
		$this->assertTrue( $this->is_completed( $b['course'], $user ) );
		$this->assertNotSame( '', (string) get_user_meta( $user, '_tutor_completed_lesson_id_' . $b['lesson'], true ) );
	}

	public function test_expiry_emails_the_learner_once_and_fires_an_action(): void {
		$c     = $this->course( 365 );
		$user  = $this->completed_learner( $c, 366 );
		$fired = array();
		add_action(
			'rftl_certification_expired',
			static function ( $course, $uid ) use ( &$fired ) {
				$fired[] = array( $course, $uid );
			},
			10,
			2
		);

		Runner::run( $this->now );
		Runner::run( $this->now + HOUR_IN_SECONDS );

		$mails = $this->mails();
		$this->assertCount( 1, $mails );
		$this->assertSame( get_userdata( $user )->user_email, $mails[0]['to'] );
		$this->assertStringContainsString( 'Fire safety', $mails[0]['subject'] );
		$this->assertStringContainsString( get_permalink( $c['course'] ), $mails[0]['body'] );
		$this->assertSame( array( array( $c['course'], $user ) ), $fired );
	}

	public function test_reminder_is_sent_once_per_threshold(): void {
		$c    = $this->course( 365, array( 30, 7 ) );
		$user = $this->completed_learner( $c, 345 ); // Expires in 20 days.

		$first  = Runner::run( $this->now );
		$second = Runner::run( $this->now + DAY_IN_SECONDS );

		$this->assertSame( 1, $first['reminded'] );
		$this->assertSame( 0, $second['reminded'] );
		$this->assertCount( 1, $this->mails() );
		$this->assertStringContainsString( 'Fire safety', $this->mails()[0]['subject'] );

		// 14 days later it expires in 6 days: the 7-day reminder goes out, once.
		$third  = Runner::run( $this->now + 14 * DAY_IN_SECONDS );
		$fourth = Runner::run( $this->now + 15 * DAY_IN_SECONDS );
		$this->assertSame( 1, $third['reminded'] );
		$this->assertSame( 0, $fourth['reminded'] );
		$this->assertCount( 2, $this->mails() );
		$this->assertTrue( $this->is_completed( $c['course'], $user ) );
	}

	public function test_missed_days_send_only_the_nearest_reminder(): void {
		$c = $this->course( 365, array( 30, 7 ) );
		$this->completed_learner( $c, 362 ); // Expires in 3 days, no reminder sent yet.

		$first  = Runner::run( $this->now );
		$second = Runner::run( $this->now + DAY_IN_SECONDS );

		$this->assertSame( 1, $first['reminded'] );
		$this->assertSame( 0, $second['reminded'] );
		$this->assertCount( 1, $this->mails() );
	}

	public function test_changing_reminder_days_does_not_send_an_earlier_reminder_again(): void {
		$c = $this->course( 365, array( 5 ) );
		$this->completed_learner( $c, 362 ); // Expires in 3 days: the 5-day reminder goes out.
		Runner::run( $this->now );

		\RecertifyForTutorLMS\Settings::save( $c['course'], 365, array( 30 ) );
		$result = Runner::run( $this->now + HOUR_IN_SECONDS );

		$this->assertSame( 0, $result['reminded'] );
		$this->assertCount( 1, $this->mails() );
	}

	public function test_no_reminder_before_the_first_threshold(): void {
		$c = $this->course( 365, array( 30, 7 ) );
		$this->completed_learner( $c, 300 ); // Expires in 65 days.

		$this->assertSame( 0, Runner::run( $this->now )['reminded'] );
		$this->assertSame( array(), $this->mails() );
	}

	public function test_a_new_completion_after_expiry_gets_its_own_reminders(): void {
		$c    = $this->course( 365, array( 30 ) );
		$user = $this->completed_learner( $c, 345 );
		Runner::run( $this->now ); // 30-day reminder for the first completion.
		$this->date_completion( $c['course'], $user, 366 );
		Runner::run( $this->now ); // Expired and reset.

		CourseModel::mark_course_as_completed( $c['course'], $user );
		$this->date_completion( $c['course'], $user, 345 );
		$result = Runner::run( $this->now );

		$this->assertSame( 1, $result['reminded'] );
		$this->assertCount( 3, $this->mails() ); // Reminder, expiry, reminder.
	}

	public function test_resets_are_capped_per_run(): void {
		$c = $this->course( 365 );
		$this->completed_learner( $c, 400 );
		$this->completed_learner( $c, 401 );
		$this->completed_learner( $c, 402 );
		add_filter(
			'rftl_max_resets_per_run',
			static function () {
				return 2;
			}
		);

		$this->assertSame( 2, Runner::run( $this->now )['expired'] );
		$this->assertSame( 1, Runner::run( $this->now )['expired'] );
		$this->assertSame( 0, Runner::run( $this->now )['expired'] );
	}

	public function test_oldest_completions_are_reset_first(): void {
		$c      = $this->course( 365 );
		$newer  = $this->completed_learner( $c, 370 );
		$oldest = $this->completed_learner( $c, 500 );
		add_filter(
			'rftl_max_resets_per_run',
			static function () {
				return 1;
			}
		);

		Runner::run( $this->now );

		$this->assertFalse( $this->is_completed( $c['course'], $oldest ) );
		$this->assertTrue( $this->is_completed( $c['course'], $newer ) );
	}

	public function test_quiz_attempts_go_and_auto_complete_does_not_bring_the_completion_back(): void {
		global $wpdb;
		$c     = $this->course( 365 );
		$user  = $this->completed_learner( $c, 400 );
		$other = $this->completed_learner( $c, 10 );
		$quiz  = self::factory()->post->create(
			array(
				'post_type'   => 'tutor_quiz',
				'post_parent' => wp_get_post_parent_id( $c['lesson'] ),
				'post_status' => 'publish',
			)
		);
		foreach ( array( $user, $other ) as $uid ) {
			$wpdb->insert(
				$wpdb->prefix . 'tutor_quiz_attempts',
				array(
					'course_id'          => $c['course'],
					'quiz_id'            => $quiz,
					'user_id'            => $uid,
					'total_marks'        => 10,
					'earned_marks'       => 9,
					'attempt_status'     => 'attempt_ended',
					'attempt_started_at' => '2025-01-01 10:00:00',
					'attempt_ended_at'   => '2025-01-01 10:20:00',
					'result'             => 'pass',
				)
			);
		}
		tutor_utils()->update_option( 'auto_course_complete_on_all_lesson_completion', 'on' );
		// Tutor 4.2.4's QuizModel::delete_quiz_attempt() calls wpdb::prepare() without placeholders; the delete still runs.
		$this->setExpectedIncorrectUsage( 'wpdb::prepare' );

		Runner::run( $this->now );

		$count = static function ( $uid ) use ( $wpdb, $c ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}tutor_quiz_attempts WHERE course_id = %d AND user_id = %d", $c['course'], $uid ) );
		};
		$this->assertSame( 0, $count( $user ) );
		$this->assertSame( 1, $count( $other ) );
		$this->assertFalse( CourseModel::can_autocomplete_course( $c['course'], $user ) );
		$this->assertFalse( $this->is_completed( $c['course'], $user ) );
	}

	public function test_a_learner_no_longer_enrolled_is_reset_without_emails(): void {
		global $wpdb;
		$c    = $this->course( 365, array( 30 ) );
		$gone = $this->completed_learner( $c, 400 );
		$left = $this->completed_learner( $c, 345 );
		$wpdb->update(
			$wpdb->posts,
			array( 'post_status' => 'cancel' ),
			array(
				'post_type'   => 'tutor_enrolled',
				'post_parent' => $c['course'],
			)
		);

		$result = Runner::run( $this->now );

		$this->assertSame( 1, $result['expired'] );
		$this->assertSame( 0, $result['reminded'] );
		$this->assertFalse( $this->is_completed( $c['course'], $gone ) );
		$this->assertTrue( $this->is_completed( $c['course'], $left ) );
		$this->assertSame( array(), $this->mails() );
	}

	public function test_a_reminder_that_fails_to_send_is_tried_again_next_run(): void {
		$c = $this->course( 365, array( 30 ) );
		$this->completed_learner( $c, 345 );
		$fail = static function () {
			return false;
		};
		add_filter( 'pre_wp_mail', $fail );
		$first = Runner::run( $this->now );
		remove_filter( 'pre_wp_mail', $fail );

		$second = Runner::run( $this->now + DAY_IN_SECONDS );

		$this->assertSame( 0, $first['reminded'] );
		$this->assertSame( 1, $second['reminded'] );
		$this->assertCount( 1, $this->mails() );
	}

	public function test_a_deleted_user_is_skipped(): void {
		$c    = $this->course( 365 );
		$user = $this->completed_learner( $c, 400 );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user );

		$result = Runner::run( $this->now );

		$this->assertSame( 0, $result['expired'] );
		$this->assertSame( array(), $this->mails() );
	}
}
