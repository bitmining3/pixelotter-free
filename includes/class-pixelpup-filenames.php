<?php
/**
 * Long file names.
 *
 * WordPress stores the full address of each media in a column limited to 255 characters
 * and refuses the media when the file name is too long ("Could not insert attachment into
 * the database"). Names coming from phones or exports can be much longer. This shortens
 * them, keeping the extension and a short fingerprint so they stay unique. The title shown
 * in the library keeps the original name.
 *
 * @package Pixelpup
 */

defined( 'ABSPATH' ) || exit;

/**
 * File name shortening.
 */
class Pixelpup_Filenames {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'sanitize_file_name', array( __CLASS__, 'shorten' ), 20 );
	}

	/**
	 * Shortens a file name when its address would not fit.
	 *
	 * @param string $name Sanitized file name.
	 * @return string
	 */
	public static function shorten( $name ) {
		$dir  = wp_get_upload_dir();
		$room = 235 - strlen( trailingslashit( $dir['url'] ) ); // Margin for "-1" suffixes and the like.
		$max  = max( 40, min( 120, $room ) );
		if ( strlen( $name ) <= $max ) {
			return $name;
		}
		$ext  = pathinfo( $name, PATHINFO_EXTENSION );
		$ext  = $ext ? '.' . $ext : '';
		$id   = substr( md5( $name ), 0, 6 );
		$base = substr( pathinfo( $name, PATHINFO_FILENAME ), 0, max( 10, $max - strlen( $ext ) - 7 ) );
		return rtrim( $base, '-_.' ) . '-' . $id . $ext;
	}
}
