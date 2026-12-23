<?php
/**
 * Admin screen "Media > PixelOtter".
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the page and loads the manager script and style.
 */
class Pixelpup_Admin {

	const SLUG = 'pixelpup';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_icon_css' ) );
	}

	/**
	 * Adds the page as its own entry in the admin menu, right under Media, and keeps a shortcut under Media.
	 */
	public static function menu() {
		$cap = Pixelpup_REST::capability();
		add_menu_page(
			__( 'Media manager', 'pixelotter' ),
			__( 'PixelOtter', 'pixelotter' ),
			$cap,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'none',
			10.5
		);
		// Same screen, for those who look under Media.
		add_submenu_page( 'upload.php', __( 'Media manager', 'pixelotter' ), __( 'PixelOtter', 'pixelotter' ), $cap, 'admin.php?page=' . self::SLUG );
	}

	/**
	 * The menu icon: the PixelOtter mascot (an otter) in its own orange, drawn by CSS from an inline SVG (nothing to download), added with wp_add_inline_style().
	 * WordPress repaints a regular menu icon in the menu colour, and the mascot keeps its own.
	 */
	public static function menu_icon_css() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect x="2" y="7" width="28" height="21" rx="5" fill="#F28C38"/><circle cx="6.5" cy="7.6" r="2.7" fill="#F28C38"/><circle cx="25.5" cy="7.6" r="2.7" fill="#F28C38"/><rect x="5" y="15" width="22" height="12" rx="6" fill="#FBE6CF"/><rect x="8.5" y="11" width="4" height="4" fill="#1B2236"/><rect x="19.5" y="11" width="4" height="4" fill="#1B2236"/><rect x="13.5" y="16" width="5" height="3.5" rx="1" fill="#1B2236"/><rect x="7.5" y="20" width="2" height="1.3" fill="#1B2236"/><rect x="7.5" y="22.5" width="2" height="1.3" fill="#1B2236"/><rect x="22.5" y="20" width="2" height="1.3" fill="#1B2236"/><rect x="22.5" y="22.5" width="2" height="1.3" fill="#1B2236"/><rect x="15" y="21.5" width="2" height="2" fill="#1B2236"/></svg>';
		// Not base64: WordPress's own script repaints base64 SVG menu icons in the menu colour.
		$url = 'data:image/svg+xml,' . rawurlencode( $svg );
		wp_register_style( 'pixelpup-menu-icon', false, array(), PIXELPUP_VERSION );
		wp_enqueue_style( 'pixelpup-menu-icon' );
		wp_add_inline_style( 'pixelpup-menu-icon', '#adminmenu .toplevel_page_pixelpup .wp-menu-image{background:url("' . esc_attr( $url ) . '") center / 20px 20px no-repeat;}#adminmenu .toplevel_page_pixelpup .wp-menu-image:before{content:"";}' );
	}

	/**
	 * Page output: the screen is drawn by JavaScript in this container.
	 */
	public static function render() {
		echo '<div id="pixelpup-root" class="pixelpup-root"></div>';
		echo '<noscript>' . esc_html__( 'PixelOtter needs JavaScript to work.', 'pixelotter' ) . '</noscript>';
	}

	/**
	 * Loads assets on the PixelOtter page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'pixelpup-manager', PIXELPUP_URL . 'assets/manager.css', array(), PIXELPUP_VERSION );
		wp_enqueue_script(
			'pixelpup-manager',
			PIXELPUP_URL . 'build/manager.js',
			array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
			PIXELPUP_VERSION,
			true
		);
		$data = array(
			'version' => PIXELPUP_VERSION,
			'edition' => PIXELPUP_EDITION,
			'locale'  => str_replace( '_', '-', get_user_locale() ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'upload'  => esc_url_raw( rest_url( 'wp/v2/media' ) ),
			'defer'   => Pixelpup_Thumbnails::enabled(),
			'manage'  => current_user_can( Pixelpup_REST::manage_capability() ),
			'avif'    => array(
				'url'    => PIXELPUP_URL . 'assets/avif/',
				// WordPress accepts AVIF files (6.5+), and the server may or may not be able to build thumbnails from them.
				'upload' => in_array( 'image/avif', get_allowed_mime_types(), true ),
				'thumbs' => (bool) wp_image_editor_supports( array( 'mime_type' => 'image/avif' ) ),
			),
		);
		// Other parts of the plugin add their own settings (sharing, for example).
		$data = apply_filters( 'pixelpup_admin_data', $data );
		wp_add_inline_script( 'pixelpup-manager', 'window.pixelpupData = ' . wp_json_encode( $data ) . ';', 'before' );
		Pixelpup_I18n::script( 'pixelpup-manager' );
	}
}
