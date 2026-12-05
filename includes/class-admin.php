<?php
/**
 * Tutor LMS > Recertify: the course list, and per course its settings and learners.
 *
 * @package RecertifyForTutorLMS
 */

namespace RecertifyForTutorLMS;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
final class Admin {

	/**
	 * Page slug.
	 */
	public const SLUG = 'rftl';

	/**
	 * Capability to see and change the settings.
	 */
	public const CAP = 'manage_options';

	/**
	 * Error from the last save, shown inline.
	 *
	 * @var \WP_Error|null
	 */
	private static $error = null;

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
	}

	/**
	 * Add the page under Tutor LMS, or under Tools if Tutor's menu is missing.
	 */
	public static function menu(): void {
		$parent = function_exists( 'tutor' ) ? 'tutor' : 'tools.php';
		$hook   = add_submenu_page(
			$parent,
			__( 'Recertify', 'recertify-for-tutor-lms' ),
			__( 'Recertify', 'recertify-for-tutor-lms' ),
			self::CAP,
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( self::class, 'handle_post' ) );
			add_action( 'admin_print_styles-' . $hook, array( self::class, 'styles' ) );
		}
	}

	/**
	 * Save a course's settings (POST, then redirect so a reload does not post again).
	 */
	public static function handle_post(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only checks that this is our form; verified below.
		if ( ! isset( $_POST['rftl_course'] ) ) {
			return;
		}
		$course_id = absint( $_POST['rftl_course'] );
		check_admin_referer( 'rftl_save_' . $course_id );
		if ( ! current_user_can( self::CAP ) || get_post_type( $course_id ) !== tutor()->course_post_type ) {
			wp_die( esc_html__( 'You cannot change this course.', 'recertify-for-tutor-lms' ), 403 );
		}
		$days      = isset( $_POST['rftl_days'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['rftl_days'] ) ) : 0;
		$reminders = Settings::parse_reminders( isset( $_POST['rftl_reminders'] ) ? sanitize_text_field( wp_unslash( $_POST['rftl_reminders'] ) ) : '' );
		$result    = Settings::save( $course_id, $days, $reminders );
		if ( is_wp_error( $result ) ) {
			self::$error = $result;
			return;
		}
		wp_safe_redirect( self::url( $course_id, array( 'saved' => 1 ) ) );
		exit;
	}

	/**
	 * Page styles: only layout; colours come from WordPress admin.
	 */
	public static function styles(): void {
		echo '<style>
			.rftl .rftl-summary { margin: 0 0 1em; }
			.rftl .rftl-state { display: inline-flex; align-items: center; gap: 4px; white-space: nowrap; }
			.rftl .rftl-state .dashicons { font-size: 18px; width: 18px; height: 18px; }
			.rftl .rftl-due .dashicons { color: #b32d2e; }
			.rftl .rftl-expiring .dashicons { color: #996800; }
			.rftl .rftl-valid .dashicons { color: #00a32a; }
			.rftl .rftl-not_completed .dashicons { color: #646970; }
			.rftl .rftl-settings input[type=number] { width: 7em; }
			.rftl .rftl-scroll { overflow-x: auto; }
			.rftl .rftl-scroll table { min-width: 560px; }
		</style>';
	}

	/**
	 * Render the list or one course.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection.
		$course_id = isset( $_GET['course'] ) ? absint( $_GET['course'] ) : 0;
		echo '<div class="wrap rftl">';
		if ( $course_id && get_post_type( $course_id ) === tutor()->course_post_type ) {
			self::render_course( $course_id );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	/**
	 * All courses with their settings and counts.
	 */
	private static function render_list(): void {
		echo '<h1>' . esc_html__( 'Recertify', 'recertify-for-tutor-lms' ) . '</h1>';
		echo '<p>' . esc_html__( 'Choose how long a completion stays valid in each course. When it expires, the learner\'s progress in that course is reset and they are asked to complete it again.', 'recertify-for-tutor-lms' ) . '</p>';
		self::render_next_run();

		$courses = get_posts(
			array(
				'post_type'      => tutor()->course_post_type,
				'post_status'    => array( 'publish', 'private', 'draft', 'future', 'pending' ),
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- One row per course.
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		if ( ! $courses ) {
			echo '<p>' . esc_html__( 'There are no Tutor LMS courses yet.', 'recertify-for-tutor-lms' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=tutor' ) ) . '">' . esc_html__( 'Create a course', 'recertify-for-tutor-lms' ) . '</a></p>';
			return;
		}

		$now = time();
		echo '<table class="wp-list-table widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Courses', 'recertify-for-tutor-lms' ) . '</caption><thead><tr>';
		foreach ( array( __( 'Course', 'recertify-for-tutor-lms' ), __( 'Valid for', 'recertify-for-tutor-lms' ), __( 'Reminders', 'recertify-for-tutor-lms' ), __( 'Learners', 'recertify-for-tutor-lms' ) ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'recertify-for-tutor-lms' ) . '</span></th>';
		echo '</tr></thead><tbody>';
		foreach ( $courses as $course ) {
			$s = Settings::get( $course->ID );
			echo '<tr><th scope="row">' . esc_html( get_the_title( $course ) ) . '</th>';
			if ( $s['days'] > 0 ) {
				/* translators: %d: number of days. */
				echo '<td>' . esc_html( sprintf( _n( '%d day', '%d days', $s['days'], 'recertify-for-tutor-lms' ), $s['days'] ) ) . '</td>';
				echo '<td>' . esc_html( self::reminders_text( $s['reminders'] ) ) . '</td>';
				echo '<td>' . esc_html( self::counts_text( Status::counts( Status::for_course( $course->ID, $now ) ) ) ) . '</td>';
				/* translators: %s: course title, for screen readers. */
				$label = sprintf( __( 'Learners and settings<span class="screen-reader-text"> for %s</span>', 'recertify-for-tutor-lms' ), esc_html( get_the_title( $course ) ) );
			} else {
				echo '<td>' . esc_html__( 'Off', 'recertify-for-tutor-lms' ) . '</td><td></td><td></td>';
				/* translators: %s: course title, for screen readers. */
				$label = sprintf( __( 'Set up<span class="screen-reader-text"> %s</span>', 'recertify-for-tutor-lms' ), esc_html( get_the_title( $course ) ) );
			}
			echo '<td><a href="' . esc_url( self::url( $course->ID ) ) . '">' . wp_kses( $label, array( 'span' => array( 'class' => true ) ) ) . '</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * One course: settings form, then learners.
	 *
	 * @param int $course_id Course id.
	 */
	private static function render_course( int $course_id ): void {
		$s = Settings::get( $course_id );
		echo '<p><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All courses', 'recertify-for-tutor-lms' ) . '</a></p>';
		echo '<h1>' . esc_html( get_the_title( $course_id ) ) . '</h1>';

		$days      = $s['days'];
		$reminders = implode( ', ', $s['reminders'] );
		if ( self::$error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( self::$error->get_error_message() ) . '</p></div>';
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in handle_post; refilling the form.
			$days      = isset( $_POST['rftl_days'] ) ? (int) $_POST['rftl_days'] : $days;
			$reminders = isset( $_POST['rftl_reminders'] ) ? sanitize_text_field( wp_unslash( $_POST['rftl_reminders'] ) ) : $reminders;
			// phpcs:enable
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		} elseif ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved. The next daily run uses these settings.', 'recertify-for-tutor-lms' ) . '</p></div>';
		}

		echo '<form method="post" class="rftl-settings">';
		wp_nonce_field( 'rftl_save_' . $course_id );
		echo '<input type="hidden" name="rftl_course" value="' . esc_attr( (string) $course_id ) . '">';
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="rftl_days">' . esc_html__( 'Valid for (days)', 'recertify-for-tutor-lms' ) . '</label></th><td>';
		echo '<input type="number" min="0" max="' . esc_attr( (string) Settings::MAX_DAYS ) . '" id="rftl_days" name="rftl_days" value="' . esc_attr( $days ? (string) $days : '' ) . '" placeholder="365" aria-describedby="rftl_days_help">';
		echo '<p class="description" id="rftl_days_help">' . esc_html__( 'Days from the learner\'s completion until it expires. Leave empty or enter 0 to turn it off.', 'recertify-for-tutor-lms' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="rftl_reminders">' . esc_html__( 'Reminders (days before expiry)', 'recertify-for-tutor-lms' ) . '</label></th><td>';
		echo '<input type="text" class="regular-text" id="rftl_reminders" name="rftl_reminders" value="' . esc_attr( $reminders ) . '" placeholder="30, 7" aria-describedby="rftl_reminders_help">';
		echo '<p class="description" id="rftl_reminders_help">' . esc_html__( 'Separate days with commas. Each learner gets each reminder once.', 'recertify-for-tutor-lms' ) . '</p></td></tr></table>';
		submit_button( __( 'Save', 'recertify-for-tutor-lms' ) );
		echo '</form>';

		echo '<h2>' . esc_html__( 'Learners', 'recertify-for-tutor-lms' ) . '</h2>';
		self::render_next_run();
		$rows = Status::for_course( $course_id, time() );
		$past = Status::past_count( $course_id );
		if ( $s['days'] > 0 && $rows ) {
			echo '<p class="rftl-summary">' . esc_html( self::counts_text( Status::counts( $rows ) ) );
			if ( $past ) {
				/* translators: %d: number of past certifications. */
				echo ' &middot; ' . esc_html( sprintf( _n( '%d past certification', '%d past certifications', $past, 'recertify-for-tutor-lms' ), $past ) );
			}
			echo '</p>';
		}
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'Nobody is enrolled in this course yet.', 'recertify-for-tutor-lms' ) . '</p>';
			return;
		}

		$per_page = 100;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Paging only.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$pages = (int) ceil( count( $rows ) / $per_page );
		$paged = min( $paged, max( 1, $pages ) );
		$links = paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%', self::url( $course_id ) ),
				'format'  => '',
				'current' => $paged,
				'total'   => $pages,
			)
		);
		$rows  = array_slice( $rows, ( $paged - 1 ) * $per_page, $per_page );

		echo '<div class="rftl-scroll"><table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Learners', 'recertify-for-tutor-lms' ) . '</caption><thead><tr>';
		foreach ( array( __( 'Learner', 'recertify-for-tutor-lms' ), __( 'Completed', 'recertify-for-tutor-lms' ), __( 'Expires', 'recertify-for-tutor-lms' ), __( 'State', 'recertify-for-tutor-lms' ) ) as $h ) {
			echo '<th scope="col">' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$format = get_option( 'date_format' );
		foreach ( $rows as $r ) {
			echo '<tr><th scope="row">' . esc_html( $r->name ) . '<br><span class="description">' . esc_html( $r->email ) . '</span></th>';
			echo '<td>' . esc_html( $r->completed ? wp_date( $format, $r->completed ) : '' ) . '</td>';
			echo '<td>' . esc_html( $r->expires ? wp_date( $format, $r->expires ) : '' ) . '</td>';
			echo '<td>' . self::state_html( $s['days'] > 0 ? $r->state : 'off_' . $r->state ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped in state_html.
		}
		echo '</tbody></table></div>';
		if ( $links ) {
			echo '<nav class="tablenav" aria-label="' . esc_attr__( 'Learner pages', 'recertify-for-tutor-lms' ) . '"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></nav>';
		}
	}

	/**
	 * When the daily run happens next.
	 */
	private static function render_next_run(): void {
		$next = wp_next_scheduled( Plugin::CRON_HOOK );
		if ( $next ) {
			/* translators: %s: date and time. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Next daily run: %s.', 'recertify-for-tutor-lms' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next ) ) ) . '</p>';
		}
	}

	/**
	 * A state with an icon and words, so it does not rely on colour.
	 *
	 * @param string $state State, or off_<state> when the course is off.
	 * @return string HTML.
	 */
	private static function state_html( string $state ): string {
		$map                  = array(
			'due'           => array( 'warning', __( 'Reset at next run', 'recertify-for-tutor-lms' ) ),
			'expiring'      => array( 'clock', __( 'Expiring soon', 'recertify-for-tutor-lms' ) ),
			'valid'         => array( 'yes-alt', __( 'Valid', 'recertify-for-tutor-lms' ) ),
			'not_completed' => array( 'minus', __( 'Not completed', 'recertify-for-tutor-lms' ) ),
			'off_valid'     => array( 'yes-alt', __( 'Completed', 'recertify-for-tutor-lms' ) ),
		);
		$key                  = isset( $map[ $state ] ) ? $state : ( 0 === strpos( $state, 'off_' ) ? substr( $state, 4 ) : $state );
		list( $icon, $label ) = $map[ $key ] ?? $map['not_completed'];
		$class                = 0 === strpos( $key, 'off_' ) ? 'valid' : $key;
		return '<span class="rftl-state rftl-' . esc_attr( $class ) . '"><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $label ) . '</span>';
	}

	/**
	 * "2 valid, 1 expiring soon, 1 reset at next run, 3 not completed", skipping zeros.
	 *
	 * @param array<string, int> $counts Per state.
	 * @return string
	 */
	private static function counts_text( array $counts ): string {
		$parts = array();
		$words = array(
			/* translators: %d: number of learners. */
			'due'           => _n_noop( '%d reset at next run', '%d reset at next run', 'recertify-for-tutor-lms' ),
			/* translators: %d: number of learners. */
			'expiring'      => _n_noop( '%d expiring soon', '%d expiring soon', 'recertify-for-tutor-lms' ),
			/* translators: %d: number of learners. */
			'valid'         => _n_noop( '%d valid', '%d valid', 'recertify-for-tutor-lms' ),
			/* translators: %d: number of learners. */
			'not_completed' => _n_noop( '%d not completed', '%d not completed', 'recertify-for-tutor-lms' ),
		);
		foreach ( $words as $state => $noop ) {
			if ( ! empty( $counts[ $state ] ) ) {
				$parts[] = sprintf( translate_nooped_plural( $noop, $counts[ $state ], 'recertify-for-tutor-lms' ), $counts[ $state ] );
			}
		}
		return $parts ? implode( ', ', $parts ) : __( 'No learners', 'recertify-for-tutor-lms' );
	}

	/**
	 * Reminder days as text.
	 *
	 * @param int[] $days Days.
	 * @return string
	 */
	private static function reminders_text( array $days ): string {
		if ( ! $days ) {
			return __( 'None', 'recertify-for-tutor-lms' );
		}
		/* translators: %s: list of days, such as "30, 7". */
		return sprintf( __( '%s days before', 'recertify-for-tutor-lms' ), implode( ', ', $days ) );
	}

	/**
	 * Page URL.
	 *
	 * @param int   $course_id Course id, 0 for the list.
	 * @param array $args      Extra query args.
	 * @return string
	 */
	public static function url( int $course_id = 0, array $args = array() ): string {
		$args = array_merge( array( 'page' => self::SLUG ), $course_id ? array( 'course' => $course_id ) : array(), $args );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}
}
