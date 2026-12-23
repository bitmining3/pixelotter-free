<?php
/**
 * Settings page "PixelOtter > Settings" and the language choice of each user.
 *
 * The language is a personal choice (like the language of the WordPress profile): two administrators can use
 * PixelOtter in two languages. "Automatic" follows WordPress.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen.
 */
class Pixelpup_Settings {

	const PAGE        = 'pixelpup-settings';
	const USER_META   = 'pixelpup_locale';
	const OPT_DELETE  = 'pixelpup_delete_data_on_uninstall';
	const ACTION      = 'pixelpup_save_settings';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
	}

	/**
	 * Native names of the languages PixelOtter can ship with. Only those whose files are present are offered.
	 *
	 * @return array locale => name.
	 */
	private static function names() {
		return array(
			'en_US' => 'English',
			'fr_FR' => 'Français',
			'es_ES' => 'Español',
			'de_DE' => 'Deutsch',
			'pt_BR' => 'Português (Brasil)',
			'it_IT' => 'Italiano',
			'nl_NL' => 'Nederlands',
			'ru_RU' => 'Русский',
			'ja'    => '日本語',
		);
	}

	/**
	 * Languages available in languages/ (English is the source text, always available).
	 *
	 * @return array locale => name.
	 */
	public static function available() {
		$out = array( 'en_US' => 'English' );
		foreach ( self::names() as $locale => $name ) {
			if ( 'en_US' !== $locale && is_readable( PIXELPUP_DIR . 'languages/pixelotter-' . $locale . '.mo' ) ) {
				$out[ $locale ] = $name;
			}
		}
		return $out;
	}

	/**
	 * Language chosen by a user, or '' for automatic.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public static function user_locale( $user_id ) {
		if ( ! $user_id ) {
			return '';
		}
		$locale = (string) get_user_meta( $user_id, self::USER_META, true );
		return isset( self::available()[ $locale ] ) ? $locale : '';
	}

	/**
	 * Settings entry under the PixelOtter menu. The first entry is renamed so the menu reads "Manager" and "Settings".
	 */
	public static function menu() {
		$cap = Pixelpup_REST::capability();
		add_submenu_page( Pixelpup_Admin::SLUG, __( 'Media manager', 'pixelotter' ), __( 'Manager', 'pixelotter' ), $cap, Pixelpup_Admin::SLUG, array( 'Pixelpup_Admin', 'render' ) );
		add_submenu_page( Pixelpup_Admin::SLUG, __( 'PixelOtter settings', 'pixelotter' ), __( 'Settings', 'pixelotter' ), $cap, self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Page output.
	 */
	public static function render() {
		if ( ! current_user_can( Pixelpup_REST::capability() ) ) {
			return;
		}
		$mine = self::user_locale( get_current_user_id() );
		echo '<div class="wrap"><h1>' . esc_html__( 'PixelOtter settings', 'pixelotter' ) . '</h1>';
		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'pixelotter' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row"><label for="pixelpup_locale">' . esc_html__( 'Language', 'pixelotter' ) . '</label></th><td>';
		echo '<select name="pixelpup_locale" id="pixelpup_locale">';
		echo '<option value=""' . selected( $mine, '', false ) . '>' . esc_html__( 'Automatic (WordPress language)', 'pixelotter' ) . '</option>';
		foreach ( self::available() as $locale => $name ) {
			echo '<option value="' . esc_attr( $locale ) . '"' . selected( $mine, $locale, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'The language of PixelOtter for you. Other users keep their own choice.', 'pixelotter' ) . '</p></td></tr>';

		if ( current_user_can( 'manage_options' ) ) {
			echo '<tr><th scope="row">' . esc_html__( 'Uninstall', 'pixelotter' ) . '</th><td><fieldset><label for="pixelpup_delete_data">';
			echo '<input type="checkbox" name="pixelpup_delete_data" id="pixelpup_delete_data" value="1"' . checked( (int) get_option( self::OPT_DELETE, 0 ), 1, false ) . ' /> ';
			echo esc_html__( 'Delete PixelOtter data when the plugin is deleted', 'pixelotter' ) . '</label>';
			echo '<p class="description">' . esc_html__( 'Removes the folders, the shared links and the results of the unused media scan. Your media files are never deleted.', 'pixelotter' ) . '</p></fieldset></td></tr>';
		}

		echo '<tr><th scope="row">' . esc_html__( 'About', 'pixelotter' ) . '</th><td>';
		echo esc_html(
			sprintf(
				/* translators: 1: plugin version, 2: edition name (Pro or Free) */
				__( 'PixelOtter %1$s, %2$s edition', 'pixelotter' ),
				PIXELPUP_VERSION,
				'pro' === PIXELPUP_EDITION ? __( 'Pro', 'pixelotter' ) : __( 'Free', 'pixelotter' )
			)
		);
		echo '</td></tr></tbody></table>';
		submit_button( __( 'Save changes', 'pixelotter' ) );
		echo '</form></div>';
	}

	/**
	 * Saves the form.
	 */
	public static function save() {
		check_admin_referer( self::ACTION );
		if ( ! current_user_can( Pixelpup_REST::capability() ) ) {
			wp_die( esc_html__( 'You cannot change these settings.', 'pixelotter' ), '', array( 'response' => 403 ) );
		}
		$locale = isset( $_POST['pixelpup_locale'] ) ? sanitize_text_field( wp_unslash( $_POST['pixelpup_locale'] ) ) : '';
		if ( '' !== $locale && isset( self::available()[ $locale ] ) ) {
			update_user_meta( get_current_user_id(), self::USER_META, $locale );
		} else {
			delete_user_meta( get_current_user_id(), self::USER_META );
		}
		if ( current_user_can( 'manage_options' ) ) {
			update_option( self::OPT_DELETE, empty( $_POST['pixelpup_delete_data'] ) ? 0 : 1, false );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'saved' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
