<?php
/**
 * Per-course settings, kept in post meta.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * How long a completion stays valid in a course, and when reminders go out.
 */
final class Settings {

	/**
	 * Meta key: days a completion stays valid (0 or missing: off).
	 */
	public const META_DAYS = '_rftl_valid_days';

	/**
	 * Meta key: reminder days before expiry, comma separated, largest first.
	 */
	public const META_REMINDERS = '_rftl_reminder_days';

	/**
	 * Longest validity accepted: ten years.
	 */
	public const MAX_DAYS = 3650;

	/**
	 * Settings of a course.
	 *
	 * @param int $course_id Course id.
	 * @return array{days:int, reminders:int[]}
	 */
	public static function get( int $course_id ): array {
		$days = (int) get_post_meta( $course_id, self::META_DAYS, true );
		if ( $days <= 0 ) {
			return array(
				'days'      => 0,
				'reminders' => array(),
			);
		}
		return array(
			'days'      => $days,
			'reminders' => self::parse_reminders( (string) get_post_meta( $course_id, self::META_REMINDERS, true ) ),
		);
	}

	/**
	 * Save a course's settings. 0 days turns it off.
	 *
	 * @param int   $course_id Course id.
	 * @param int   $days      Days a completion stays valid, 0 to 3650.
	 * @param int[] $reminders Reminder days before expiry; each must be shorter than $days.
	 * @return true|WP_Error
	 */
	public static function save( int $course_id, int $days, array $reminders ) {
		if ( $days < 0 || $days > self::MAX_DAYS ) {
			return new WP_Error(
				'rftl_days_range',
				/* translators: %d: the longest validity in days. */
				sprintf( __( 'Valid for must be between 1 and %d days, or 0 to turn it off.', 'recertify-for-tutor-lms' ), self::MAX_DAYS )
			);
		}
		if ( 0 === $days ) {
			delete_post_meta( $course_id, self::META_DAYS );
			delete_post_meta( $course_id, self::META_REMINDERS );
			return true;
		}
		$reminders = self::normalise( $reminders );
		if ( $reminders && $reminders[0] >= $days ) {
			return new WP_Error(
				'rftl_reminder_range',
				/* translators: %d: validity in days. */
				sprintf( __( 'Each reminder must be shorter than the validity (%d days).', 'recertify-for-tutor-lms' ), $days )
			);
		}
		update_post_meta( $course_id, self::META_DAYS, $days );
		update_post_meta( $course_id, self::META_REMINDERS, implode( ',', $reminders ) );
		return true;
	}

	/**
	 * Ids of courses where recertification is on.
	 *
	 * @return int[]
	 */
	public static function courses(): array {
		$ids = get_posts(
			array(
				'post_type'      => function_exists( 'tutor' ) ? tutor()->course_post_type : 'courses',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few courses; meta is the setting.
				'meta_query'     => array(
					array(
						'key'     => self::META_DAYS,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Reminder days from what an admin typed: numbers separated by commas or spaces.
	 *
	 * @param string $text Input.
	 * @return int[] Positive, unique, largest first.
	 */
	public static function parse_reminders( string $text ): array {
		$parts = preg_split( '/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			if ( ctype_digit( $part ) ) {
				$out[] = (int) $part;
			}
		}
		return self::normalise( $out );
	}

	/**
	 * Positive, unique, largest first.
	 *
	 * @param int[] $days Days.
	 * @return int[]
	 */
	private static function normalise( array $days ): array {
		$days = array_values( array_unique( array_filter( array_map( 'intval', $days ), static fn( $d ) => $d > 0 ) ) );
		rsort( $days );
		return $days;
	}
}
