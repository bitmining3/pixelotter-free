<?php
/**
 * Weight of every media file, kept in post meta so that folder totals are fast.
 *
 * Reads the size of the file really served, not the one received: WordPress may scale a big photo down right after
 * the upload. Folder totals and the size of a shared ZIP therefore agree with the disk.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stored file weights.
 */
class Pixelpup_Sizes {

	const META = '_pixelpup_size';

	/** Version of the weight correction (see refresh_sizes). */
	const SIZE_V = '2';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_attachment', array( __CLASS__, 'on_add' ) );
		add_filter( 'wp_update_attachment_metadata', array( __CLASS__, 'refresh_size' ), 20, 2 );
	}

	/**
	 * Stores the weight of a new media.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function on_add( $id ) {
		self::store( (int) $id );
	}

	/**
	 * Reads and stores the weight of one media.
	 *
	 * @param int $id Attachment ID.
	 * @return int Weight in bytes (0 when the file is missing).
	 */
	public static function store( $id ) {
		$id   = (int) $id;
		$file = get_attached_file( $id );
		if ( $file ) {
			clearstatcache( true, $file );
		}
		$size = ( $file && is_readable( $file ) ) ? (int) filesize( $file ) : 0;
		update_post_meta( $id, self::META, $size );
		Pixelpup_Folders::forget_sizes();
		return $size;
	}

	/**
	 * Keeps the stored weight equal to the file that is really served.
	 *
	 * @param array $data Attachment metadata (returned unchanged).
	 * @param int   $id   Attachment ID.
	 * @return array
	 */
	public static function refresh_size( $data, $id ) {
		$id   = (int) $id;
		$file = get_attached_file( $id );
		if ( $file ) {
			clearstatcache( true, $file );
		}
		$size = ( $file && is_readable( $file ) ) ? (int) filesize( $file ) : 0;
		if ( ! metadata_exists( 'post', $id, self::META ) || (int) get_post_meta( $id, self::META, true ) !== $size ) {
			update_post_meta( $id, self::META, $size );
			Pixelpup_Folders::forget_sizes();
		}
		return $data;
	}

	/**
	 * One-time correction of the weights stored by earlier versions (they kept the size of the file as received,
	 * before WordPress scaled it down). Works through the library by batches; "pixelpup_size_v" says when it is done.
	 *
	 * @param int $limit Batch size.
	 * @return bool True while there is more to do.
	 */
	public static function refresh_sizes( $limit = 1000 ) {
		if ( get_option( 'pixelpup_size_v' ) === self::SIZE_V ) {
			return false;
		}
		global $wpdb;
		$cursor = (int) get_option( 'pixelpup_size_cursor', 0 );
		$ids    = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID > %d ORDER BY ID ASC LIMIT %d", $cursor, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
		}
		$changed = false;
		foreach ( $ids as $id ) {
			$file = get_attached_file( (int) $id );
			$size = ( $file && is_readable( $file ) ) ? (int) filesize( $file ) : 0;
			if ( ! metadata_exists( 'post', (int) $id, self::META ) || (int) get_post_meta( (int) $id, self::META, true ) !== $size ) {
				update_post_meta( (int) $id, self::META, $size );
				$changed = true;
			}
		}
		if ( $changed ) {
			Pixelpup_Folders::forget_sizes();
		}
		if ( count( $ids ) < $limit ) {
			update_option( 'pixelpup_size_v', self::SIZE_V, false );
			delete_option( 'pixelpup_size_cursor' );
			return false;
		}
		update_option( 'pixelpup_size_cursor', (int) end( $ids ), false );
		return true;
	}
}
