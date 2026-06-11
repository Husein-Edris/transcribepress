<?php
/**
 * Plugin Name:       TranscribePress
 * Plugin URI:        https://github.com/Husein-Edris/transcribepress
 * Description:       Private, on-device audio & video transcription. Whisper AI runs in your browser (WebGPU/WASM) — media files never leave your machine, only the text is saved.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Edris Husein
 * Author URI:        https://edrishusein.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       transcribepress
 */

defined( 'ABSPATH' ) || exit;

define( 'TRANSCRIBEPRESS_VERSION', '1.0.0' );
define( 'TRANSCRIBEPRESS_FILE', __FILE__ );
define( 'TRANSCRIBEPRESS_PATH', plugin_dir_path( __FILE__ ) );
define( 'TRANSCRIBEPRESS_URL', plugin_dir_url( __FILE__ ) );

require_once TRANSCRIBEPRESS_PATH . 'includes/class-tp-install.php';
require_once TRANSCRIBEPRESS_PATH . 'includes/class-tp-models.php';
require_once TRANSCRIBEPRESS_PATH . 'includes/class-tp-rest.php';
require_once TRANSCRIBEPRESS_PATH . 'includes/class-tp-admin.php';

register_activation_hook( __FILE__, array( 'TP_Install', 'activate' ) );

add_action( 'plugins_loaded', array( 'TP_Install', 'maybe_upgrade' ) );
add_action( 'rest_api_init', array( 'TP_Rest', 'register_routes' ) );

if ( is_admin() ) {
	TP_Admin::init();
}

/**
 * Capability required to use the transcriber and manage own history.
 *
 * @return string
 */
function transcribepress_capability() {
	return apply_filters( 'transcribepress_capability', 'edit_posts' );
}
