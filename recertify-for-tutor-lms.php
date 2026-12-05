<?php
/**
 * Plugin Name:       Recertify for Tutor LMS
 * Plugin URI:        https://github.com/devlms/wp-recertify-for-tutor-lms
 * Description:       Course completions expire after a set number of days. Learners get reminders before, then their progress is reset so they take the course again.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  tutor
 * Author:            DevLMS
 * Author URI:        https://devlms.com
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       recertify-for-tutor-lms
 *
 * @package RecertifyForTutorLMS
 */

defined( 'ABSPATH' ) || exit;

define( 'RFTL_VERSION', '0.1.0' );
define( 'RFTL_FILE', __FILE__ );
define( 'RFTL_DIR', __DIR__ );

require_once RFTL_DIR . '/includes/class-plugin.php';

\RecertifyForTutorLMS\Plugin::boot();
