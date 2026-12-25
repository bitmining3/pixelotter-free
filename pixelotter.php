<?php
/**
 * Plugin Name:       PixelOtter – Media Folders
 * Description:       Media library manager with folders. Stable URLs, big libraries, its own interface.
 * Version:           0.30.20
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            UNIFYPIXELS
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pixelotter
 * Domain Path:       /languages
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

// The free and the Pro edition use the same code names, so only one of them can run. If a copy is already loaded, this one stays out of the way and says why.
if ( defined( 'PIXELPUP_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Another copy of PixelOtter is already active, so this one did not load. Deactivate one of the two.', 'pixelotter' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'PIXELPUP_VERSION', '0.30.20' );
define( 'PIXELPUP_FILE', __FILE__ );
define( 'PIXELPUP_DIR', plugin_dir_path( __FILE__ ) );
define( 'PIXELPUP_URL', plugin_dir_url( __FILE__ ) );
// Edition of this build: 'pro' when the Pro folder is present, 'free' when it is not (the free edition does not ship it).
define( 'PIXELPUP_EDITION', file_exists( PIXELPUP_DIR . 'includes/pro/loader.php' ) ? 'pro' : 'free' );

require_once PIXELPUP_DIR . 'includes/class-pixelpup-taxonomy.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-folders.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-i18n.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-sizes.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-duplicates.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-filenames.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-thumbnails.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-rest.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-alt.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-organize.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-lifecycle.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-settings.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-modal.php';
require_once PIXELPUP_DIR . 'includes/class-pixelpup-admin.php';

Pixelpup_I18n::init();
Pixelpup_Taxonomy::init();
Pixelpup_Sizes::init();
Pixelpup_Duplicates::init();
Pixelpup_Filenames::init();
Pixelpup_Thumbnails::init();
Pixelpup_REST::init();
Pixelpup_Alt::init();
Pixelpup_Organize::init();
Pixelpup_Settings::init();
Pixelpup_Lifecycle::init();
Pixelpup_Modal::init();
if ( 'pro' === PIXELPUP_EDITION ) {
	require_once PIXELPUP_DIR . 'includes/pro/loader.php';
}
if ( is_admin() ) {
	Pixelpup_Admin::init();
}
