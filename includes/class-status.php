<?php
/**
 * Where each enrolled learner of a course stands.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

defined( 'ABSPATH' ) || exit;

/**
 * Valid, expiring soon, due for reset, or not completed.
 */
final class Status {

	/**
	 * States in display order.
	 */
	public const STATES = array( 'due', 'expiring', 'valid', 'not_completed' );

	/**
	 * Every enrolled learner and every learner with a completion, with their state.
	 *
	 * @param int $course_id Course id.
	 * @param int $now       Now.
	 * @return object[] user_id, name, completed (int|null), expires (int|null), state.
	 */
	public static function for_course( int $course_id, int $now ): array {
		global $wpdb;
		$settings = Settings::get( $course_id );
		$warn     = $settings['reminders'] ? max( $settings['reminders'] ) : 0;

		$completed = array();
		foreach ( Runner::completions( $course_id ) as $row ) {
			$completed[ (int) $row->user_id ] = strtotime( $row->completed_gmt . ' UTC' );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Tutor enrolments are posts of type tutor_enrolled; no API lists them by course.
		$enrolled = array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE post_type = 'tutor_enrolled' AND post_parent = %d AND post_status = 'completed'",
					$course_id
				)
			)
		);
		// phpcs:enable

		$rows = array();
		foreach ( array_unique( array_merge( $enrolled, array_keys( $completed ) ) ) as $user_id ) {
			$user = get_userdata( $user_id );
			if ( ! $user ) {
				continue;
			}
			$done    = $completed[ $user_id ] ?? null;
			$expires = ( null !== $done && $settings['days'] > 0 ) ? $done + $settings['days'] * DAY_IN_SECONDS : null;
			if ( null === $done ) {
				$state = 'not_completed';
			} elseif ( null === $expires ) {
				$state = 'valid';
			} elseif ( $expires <= $now ) {
				$state = 'due';
			} elseif ( $warn && $expires - $warn * DAY_IN_SECONDS <= $now ) {
				$state = 'expiring';
			} else {
				$state = 'valid';
			}
			$rows[] = (object) array(
				'user_id'   => $user_id,
				'name'      => $user->display_name,
				'email'     => $user->user_email,
				'completed' => $done,
				'expires'   => $expires,
				'state'     => $state,
			);
		}//end foreach
		usort(
			$rows,
			static function ( $a, $b ) {
				$order = array_flip( self::STATES );
				return array( $order[ $a->state ], $a->expires ?? PHP_INT_MAX, $a->name ) <=> array( $order[ $b->state ], $b->expires ?? PHP_INT_MAX, $b->name );
			}
		);
		return $rows;
	}

	/**
	 * Learners per state.
	 *
	 * @param object[] $rows From for_course().
	 * @return array<string, int>
	 */
	public static function counts( array $rows ): array {
		$counts = array_fill_keys( self::STATES, 0 );
		foreach ( $rows as $row ) {
			++$counts[ $row->state ];
		}
		return $counts;
	}

	/**
	 * Past certifications in a course.
	 *
	 * @param int $course_id Course id.
	 * @return int
	 */
	public static function past_count( int $course_id ): int {
		return History::count_for_course( $course_id );
	}
}
