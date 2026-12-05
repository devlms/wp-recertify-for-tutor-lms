<?php
/**
 * Personal data export and erasure, and cleanup when a user or course goes.
 *
 * @package RecertifyForTutorLMS
 */

require_once __DIR__ . '/class-rftl-testcase.php';

use RecertifyForTutorLMS\History;
use RecertifyForTutorLMS\Privacy;
use RecertifyForTutorLMS\Runner;

/**
 * Privacy tests.
 *
 * @covers \RecertifyForTutorLMS\Privacy
 * @covers \RecertifyForTutorLMS\History
 */
class Privacy_Test extends RFTL_TestCase {

	public function test_exporter_lists_past_certifications(): void {
		$c    = $this->course( 365 );
		$user = $this->completed_learner( $c, 400 );
		Runner::run( $this->now );

		$out = Privacy::export( get_userdata( $user )->user_email, 1 );

		$this->assertTrue( $out['done'] );
		$this->assertCount( 1, $out['data'] );
		$values = wp_list_pluck( $out['data'][0]['data'], 'value', 'name' );
		$this->assertSame( 'Fire safety', $values['Course'] );
	}

	public function test_exporter_for_unknown_email_is_empty(): void {
		$out = Privacy::export( 'nobody@example.com', 1 );
		$this->assertSame( array(), $out['data'] );
		$this->assertTrue( $out['done'] );
	}

	public function test_eraser_removes_history_and_reminders(): void {
		$c    = $this->course( 365, array( 30 ) );
		$user = $this->completed_learner( $c, 400 );
		Runner::run( $this->now );
		$this->completed_learner( $c, 345 ); // Someone else, reminded.
		$other = $this->completed_learner( $c, 345 );
		Runner::run( $this->now );

		$out = Privacy::erase( get_userdata( $user )->user_email, 1 );

		$this->assertTrue( $out['items_removed'] );
		$this->assertSame( array(), History::for_user( $user ) );
		$this->assertSame( 1, History::reminders_sent( $other ) );
	}

	public function test_deleting_a_user_removes_their_rows(): void {
		$c    = $this->course( 365 );
		$user = $this->completed_learner( $c, 400 );
		Runner::run( $this->now );
		require_once ABSPATH . 'wp-admin/includes/user.php';

		wp_delete_user( $user );

		$this->assertSame( array(), History::for_user( $user ) );
	}

	public function test_registered_with_wordpress(): void {
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$this->assertArrayHasKey( 'recertify-for-tutor-lms', $exporters );
		$this->assertArrayHasKey( 'recertify-for-tutor-lms', $erasers );
	}
}
