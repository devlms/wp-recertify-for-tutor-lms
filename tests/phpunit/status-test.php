<?php
/**
 * The status of each enrolled learner in a course, and the daily schedule.
 *
 * @package RecertifyForTutorLMS
 */

require_once __DIR__ . '/class-rftl-testcase.php';

use RecertifyForTutorLMS\Plugin;
use RecertifyForTutorLMS\Runner;
use RecertifyForTutorLMS\Status;

/**
 * Status tests.
 *
 * @covers \RecertifyForTutorLMS\Status
 * @covers \RecertifyForTutorLMS\Plugin
 */
class Status_Test extends RFTL_TestCase {

	public function test_each_learner_gets_a_state(): void {
		$c        = $this->course( 365, array( 30 ) );
		$valid    = $this->completed_learner( $c, 10 );
		$soon     = $this->completed_learner( $c, 350 );
		$overdue  = $this->completed_learner( $c, 370 ); // Past expiry, not reset yet.
		$enrolled = self::factory()->user->create();
		$this->enrol( $c['course'], $enrolled );

		$rows = Status::for_course( $c['course'], $this->now );

		$by_user = wp_list_pluck( $rows, 'state', 'user_id' );
		$this->assertSame( 'valid', $by_user[ $valid ] );
		$this->assertSame( 'expiring', $by_user[ $soon ] );
		$this->assertSame( 'due', $by_user[ $overdue ] );
		$this->assertSame( 'not_completed', $by_user[ $enrolled ] );
		$expires = wp_list_pluck( $rows, 'expires', 'user_id' );
		$this->assertSame( $this->now + 355 * DAY_IN_SECONDS, $expires[ $valid ] );
		$this->assertNull( $expires[ $enrolled ] );
	}

	public function test_expiring_soon_follows_the_first_reminder(): void {
		$c    = $this->course( 365, array( 60, 7 ) );
		$user = $this->completed_learner( $c, 310 ); // 55 days left.

		$rows = Status::for_course( $c['course'], $this->now );

		$this->assertSame( 'expiring', wp_list_pluck( $rows, 'state', 'user_id' )[ $user ] );
	}

	public function test_counts_and_past_certifications(): void {
		$c = $this->course( 365 );
		$this->completed_learner( $c, 10 );
		$reset = $this->completed_learner( $c, 400 );
		Runner::run( $this->now );

		$counts = Status::counts( Status::for_course( $c['course'], $this->now ) );

		$this->assertSame( 1, $counts['valid'] );
		$this->assertSame( 1, $counts['not_completed'] );
		$this->assertSame( 1, Status::past_count( $c['course'] ) );
		$this->assertSame( 'not_completed', wp_list_pluck( Status::for_course( $c['course'], $this->now ), 'state', 'user_id' )[ $reset ] );
	}

	public function test_daily_event_is_scheduled_and_runs_the_runner(): void {
		Plugin::schedule();
		$this->assertNotFalse( wp_next_scheduled( Plugin::CRON_HOOK ) );
		$this->assertSame( 10, has_action( Plugin::CRON_HOOK, array( Plugin::class, 'cron' ) ) );
	}
}
