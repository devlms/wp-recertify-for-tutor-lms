<?php
/**
 * Per-course settings.
 *
 * @package RecertifyForTutorLMS
 */

require_once __DIR__ . '/class-rftl-testcase.php';

use RecertifyForTutorLMS\Settings;

/**
 * Settings tests.
 *
 * @covers \RecertifyForTutorLMS\Settings
 */
class Settings_Test extends RFTL_TestCase {

	public function test_a_new_course_is_off(): void {
		$c = $this->course( 0 );
		$this->assertSame(
			array(
				'days'      => 0,
				'reminders' => array(),
			),
			Settings::get( $c['course'] )
		);
	}

	public function test_saved_settings_round_trip_with_reminders_sorted_and_unique(): void {
		$c = $this->course( 0 );
		$this->assertTrue( Settings::save( $c['course'], 365, array( 7, 30, 7 ) ) );
		$this->assertSame(
			array(
				'days'      => 365,
				'reminders' => array( 30, 7 ),
			),
			Settings::get( $c['course'] )
		);
	}

	public function test_reminders_must_fall_inside_the_validity(): void {
		$c   = $this->course( 0 );
		$err = Settings::save( $c['course'], 30, array( 30, 7 ) );
		$this->assertWPError( $err );
		$this->assertSame( 'rftl_reminder_range', $err->get_error_code() );
	}

	public function test_days_out_of_range_are_refused(): void {
		$c = $this->course( 0 );
		$this->assertWPError( Settings::save( $c['course'], -1, array() ) );
		$this->assertWPError( Settings::save( $c['course'], 3651, array() ) );
	}

	public function test_zero_days_turns_it_off(): void {
		$c = $this->course( 365 );
		$this->assertTrue( Settings::save( $c['course'], 0, array() ) );
		$this->assertSame( 0, Settings::get( $c['course'] )['days'] );
		$this->assertNotContains( $c['course'], Settings::courses() );
	}

	public function test_courses_lists_only_courses_that_are_on(): void {
		$on  = $this->course( 365 );
		$off = $this->course( 0 );
		$this->assertContains( $on['course'], Settings::courses() );
		$this->assertNotContains( $off['course'], Settings::courses() );
	}

	public function test_parse_reminders_from_text(): void {
		$this->assertSame( array( 30, 7, 1 ), Settings::parse_reminders( '7, 30 1 , x' ) );
		$this->assertSame( array(), Settings::parse_reminders( '' ) );
	}
}
