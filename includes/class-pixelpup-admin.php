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
	 * The menu icon: the PixelOtter mascot (an otter), drawn by CSS from an inline SVG (nothing to download), added with wp_add_inline_style().
	 * WordPress repaints a regular menu icon in the menu colour, and the mascot keeps its own.
	 */
	public static function menu_icon_css() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><defs><clipPath id="po"><rect x="4" y="8" width="24" height="20.5" rx="6.5"/></clipPath></defs><rect x="6" y="5.4" width="4.2" height="4.4" rx="1.6" fill="#7A4D22"/><rect x="21.8" y="5.4" width="4.2" height="4.4" rx="1.6" fill="#7A4D22"/><rect x="4" y="8" width="24" height="20.5" rx="6.5" fill="#8A5A2B"/><g clip-path="url(#po)"><rect x="6.6" y="15.6" width="18.8" height="11" rx="5.5" fill="#F3DFC1"/><rect x="4" y="25.6" width="24" height="3" fill="#4FA3D9"/></g><rect x="8.8" y="11.4" width="3.6" height="3.6" fill="#161829"/><rect x="19.6" y="11.4" width="3.6" height="3.6" fill="#161829"/><rect x="13.2" y="16.2" width="5.6" height="3.4" rx="1.4" fill="#161829"/><rect x="9.6" y="20.6" width="2.2" height="1.5" fill="#161829"/><rect x="20.2" y="20.6" width="2.2" height="1.5" fill="#161829"/><rect x="0.6" y="17.6" width="6.4" height="1.2" rx=".6" fill="#F3DFC1"/><rect x="0.6" y="20.4" width="6.4" height="1.2" rx=".6" fill="#F3DFC1"/><rect x="25" y="17.6" width="6.4" height="1.2" rx=".6" fill="#F3DFC1"/><rect x="25" y="20.4" width="6.4" height="1.2" rx=".6" fill="#F3DFC1"/></svg>';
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
