<?php
/**
 * Translations.
 *
 * Every visible text goes through the "pixelotter" text domain, in PHP and in JavaScript.
 * The languages listed in Pixelpup_Settings ship in the plugin (languages/). Other languages come from
 * translate.wordpress.org once the plugin is published; WordPress loads them by itself.
 * A user can pick a language of their own in the settings: it replaces the WordPress language for that user only.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Translation loading.
 */
class Pixelpup_I18n {

	const DOMAIN = 'pixelotter';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'load' ) );
		add_filter( 'plugin_locale', array( __CLASS__, 'locale' ), 10, 2 );
		add_filter( 'gettext', array( __CLASS__, 'gettext' ), 10, 3 );
		add_filter( 'gettext_with_context', array( __CLASS__, 'gettext_ctx' ), 10, 4 );
		add_filter( 'ngettext', array( __CLASS__, 'ngettext' ), 10, 5 );
		add_filter( 'load_script_translation_file', array( __CLASS__, 'script_file' ), 10, 3 );
	}

	/**
	 * Loads the plugin translations from languages/ (used when no translation is
	 * available from WordPress.org for the site language).
	 */
	public static function load() {
		load_plugin_textdomain( self::DOMAIN, false, dirname( plugin_basename( PIXELPUP_FILE ) ) . '/languages' );
	}

	/**
	 * Connects the JavaScript translations of a script handle to the plugin languages folder.
	 *
	 * @param string $handle Registered script handle.
	 */
	public static function script( $handle ) {
		wp_set_script_translations( $handle, self::DOMAIN, PIXELPUP_DIR . 'languages' );
	}

	/**
	 * The language chosen by the current user replaces the WordPress language, for this plugin only.
	 *
	 * @param string $locale Locale WordPress would use.
	 * @param string $domain Text domain.
	 * @return string
	 */
	public static function locale( $locale, $domain ) {
		if ( self::DOMAIN !== $domain || ! is_user_logged_in() ) {
			return $locale;
		}
		$mine = Pixelpup_Settings::user_locale( get_current_user_id() );
		return $mine ? $mine : $locale;
	}

	/**
	 * Translation catalogue of the language chosen by the current user, or null when none is chosen
	 * (WordPress then translates as usual). Needed because WordPress 6.5+ looks texts up in the
	 * site language only, whatever the plugin_locale filter says.
	 *
	 * @return MO|false|null
	 */
	private static function catalogue() {
		static $cache = array();
		if ( ! is_user_logged_in() ) {
			return null;
		}
		$mine = Pixelpup_Settings::user_locale( get_current_user_id() );
		if ( ! $mine || determine_locale() === $mine ) {
			return null;
		}
		if ( ! array_key_exists( $mine, $cache ) ) {
			$cache[ $mine ] = false; // Chosen language without a catalogue (English): keep the original text.
			$file           = PIXELPUP_DIR . 'languages/' . self::DOMAIN . '-' . $mine . '.mo';
			if ( is_readable( $file ) ) {
				if ( ! class_exists( 'MO' ) ) {
					require_once ABSPATH . WPINC . '/pomo/mo.php';
				}
				$mo = new MO();
				if ( $mo->import_from_file( $file ) ) {
					$cache[ $mine ] = $mo;
				}
			}
		}
		return $cache[ $mine ];
	}

	public static function gettext( $translated, $text, $domain ) {
		if ( self::DOMAIN !== $domain ) {
			return $translated;
		}
		$mo = self::catalogue();
		if ( null === $mo ) {
			return $translated;
		}
		return $mo ? $mo->translate( $text ) : $text;
	}

	public static function gettext_ctx( $translated, $text, $context, $domain ) {
		if ( self::DOMAIN !== $domain ) {
			return $translated;
		}
		$mo = self::catalogue();
		if ( null === $mo ) {
			return $translated;
		}
		return $mo ? $mo->translate( $text, $context ) : $text;
	}

	public static function ngettext( $translated, $single, $plural, $number, $domain ) {
		if ( self::DOMAIN !== $domain ) {
			return $translated;
		}
		$mo = self::catalogue();
		if ( null === $mo ) {
			return $translated;
		}
		if ( $mo ) {
			return $mo->translate_plural( $single, $plural, $number );
		}
		return 1 === (int) $number ? $single : $plural;
	}

	/**
	 * Same for the texts of the screens that run in the browser: use the file of the chosen language.
	 *
	 * @param string|false $file   Translation file WordPress would read.
	 * @param string       $handle Script handle.
	 * @param string       $domain Text domain.
	 * @return string|false
	 */
	public static function script_file( $file, $handle, $domain ) {
		if ( self::DOMAIN !== $domain || ! $file || ! is_user_logged_in() ) {
			return $file;
		}
		$mine = Pixelpup_Settings::user_locale( get_current_user_id() );
		if ( ! $mine ) {
			return $file;
		}
		return preg_replace( '/pixelotter-[A-Za-z_]+-([0-9a-f]{32})\.json$/', 'pixelotter-' . $mine . '-$1.json', $file );
	}
}
