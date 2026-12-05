<?php
/**
 * WordPress personal data export and erasure.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

defined( 'ABSPATH' ) || exit;

/**
 * Exports and erases past certifications and reminder records.
 */
final class Privacy {

	/**
	 * Register the exporter, the eraser and the privacy policy text.
	 */
	public static function register(): void {
		add_filter(
			'wp_privacy_personal_data_exporters',
			static function ( $exporters ) {
				$exporters['recertify-for-tutor-lms'] = array(
					'exporter_friendly_name' => __( 'Recertify for Tutor LMS', 'recertify-for-tutor-lms' ),
					'callback'               => array( self::class, 'export' ),
				);
				return $exporters;
			}
		);
		add_filter(
			'wp_privacy_personal_data_erasers',
			static function ( $erasers ) {
				$erasers['recertify-for-tutor-lms'] = array(
					'eraser_friendly_name' => __( 'Recertify for Tutor LMS', 'recertify-for-tutor-lms' ),
					'callback'             => array( self::class, 'erase' ),
				);
				return $erasers;
			}
		);
		add_action( 'admin_init', array( self::class, 'policy' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Recertify for Tutor LMS', 'recertify-for-tutor-lms' ),
				wpautop( __( 'When a course completion expires, we keep a record of it: the course, when you completed it, when it expired, the certificate id and how many lessons you had completed. We also record which reminder emails we sent you. These records are deleted with your account.', 'recertify-for-tutor-lms' ) )
			);
		}
	}

	/**
	 * Exporter callback.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (all rows fit on one).
	 * @return array{data: array, done: bool}
	 */
	public static function export( $email, $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes it.
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( $user ) {
			foreach ( History::for_user( $user->ID ) as $row ) {
				$data[] = array(
					'group_id'    => 'rftl-past-certifications',
					'group_label' => __( 'Past certifications', 'recertify-for-tutor-lms' ),
					'item_id'     => 'rftl-history-' . $row->id,
					'data'        => array(
						array(
							'name'  => __( 'Course', 'recertify-for-tutor-lms' ),
							'value' => get_the_title( (int) $row->course_id ),
						),
						array(
							'name'  => __( 'Completed', 'recertify-for-tutor-lms' ),
							'value' => $row->completed_at,
						),
						array(
							'name'  => __( 'Expired', 'recertify-for-tutor-lms' ),
							'value' => $row->expired_at,
						),
						array(
							'name'  => __( 'Certificate id', 'recertify-for-tutor-lms' ),
							'value' => $row->certificate,
						),
						array(
							'name'  => __( 'Lessons completed', 'recertify-for-tutor-lms' ),
							'value' => (string) $row->lessons_completed,
						),
					),
				);
			}//end foreach
		}//end if
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Eraser callback.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: array, done: bool}
	 */
	public static function erase( $email, $page = 1 ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes it.
		$user    = get_user_by( 'email', $email );
		$removed = $user ? History::delete_user( $user->ID ) : 0;
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
