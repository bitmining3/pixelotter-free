<?php
/**
 * Deferred thumbnails.
 *
 * WordPress builds every image size while the file is uploaded, which is what makes big uploads slow on
 * shared hosting. For uploads made from the PixelOtter screen, the file is saved at once and the sizes are
 * built afterwards, a few images at a time (by the open screen, with WP-Cron as a safety net).
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Deferred thumbnail generation.
 */
class Pixelpup_Thumbnails {

	const META = '_pixelpup_pending_thumbs'; // "1" = waiting, "failed" = gave up.
	const CRON = 'pixelpup_make_thumbnails';
	const KEEP = '_pixelpup_keep_size'; // "1" = WordPress must not scale this image down (the user chose to keep its size).

	/**
	 * True while an upload that defers its sizes is being inserted.
	 *
	 * @var bool
	 */
	private static $deferring = false;

	/**
	 * True until the attachment of that upload has been flagged as waiting for its sizes.
	 *
	 * Depending on the WordPress version, the "after insert" hook runs before or after the metadata is
	 * generated, so the two states are tracked separately.
	 *
	 * @var bool
	 */
	private static $to_mark = false;

	/**
	 * True while an upload that must keep its full size is being inserted.
	 *
	 * @var bool
	 */
	private static $keep = false;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'rest_pre_insert_attachment', array( __CLASS__, 'maybe_defer' ), 10, 2 );
		add_filter( 'intermediate_image_sizes_advanced', array( __CLASS__, 'no_sizes_now' ) );
		add_action( 'rest_after_insert_attachment', array( __CLASS__, 'mark_pending' ), 5 );
		add_action( 'add_attachment', array( __CLASS__, 'remember_keep' ), 5 );
		add_filter( 'big_image_size_threshold', array( __CLASS__, 'threshold' ), 10, 4 );
		add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'metadata_done' ), 999 );
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
	}

	/**
	 * Is deferring on? (Filter "pixelpup_defer_thumbnails", default yes.)
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) apply_filters( 'pixelpup_defer_thumbnails', true );
	}

	/**
	 * Called just before an attachment is created through the REST API.
	 *
	 * @param object          $prepared Attachment data.
	 * @param WP_REST_Request $req      Request.
	 * @return object
	 */
	public static function maybe_defer( $prepared, $req ) {
		self::$deferring = self::enabled() && $req->get_param( 'pixelpup_defer' ) && current_user_can( Pixelpup_REST::capability() );
		self::$to_mark   = self::$deferring;
		self::$keep      = (bool) $req->get_param( 'pixelpup_keep_size' ) && current_user_can( Pixelpup_REST::capability() );
		return $prepared;
	}

	/**
	 * Remembers on the media that its size must be kept, because the sizes may be built later, in another request.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function remember_keep( $id ) {
		if ( self::$keep ) {
			update_post_meta( (int) $id, self::KEEP, '1' );
		}
	}

	/**
	 * WordPress scales every image bigger than 2560 px down to that size and keeps the original aside. When the
	 * person chose "Original size" (or more than 2560 px) in the import dialog, that choice is respected.
	 *
	 * @param int|false $threshold Biggest side allowed, or false for no limit.
	 * @param array     $size      Image size (width, height).
	 * @param string    $file      File path.
	 * @param int       $id        Attachment ID (0 if unknown).
	 * @return int|false
	 */
	public static function threshold( $threshold, $size = array(), $file = '', $id = 0 ) {
		if ( self::$keep || ( $id && get_post_meta( (int) $id, self::KEEP, true ) ) ) {
			return false;
		}
		return $threshold;
	}

	/**
	 * While deferring, WordPress is told there is no size to build.
	 *
	 * @param array $sizes Sizes.
	 * @return array
	 */
	public static function no_sizes_now( $sizes ) {
		return self::$deferring ? array() : $sizes;
	}

	/**
	 * Sizes are built normally again once this upload's metadata exists.
	 *
	 * @param array $metadata Metadata.
	 * @return array
	 */
	public static function metadata_done( $metadata ) {
		self::$deferring = false;
		self::$keep      = false;
		return $metadata;
	}

	/**
	 * Remembers that an image still needs its sizes.
	 *
	 * @param WP_Post $attachment Inserted attachment.
	 */
	public static function mark_pending( $attachment ) {
		if ( ! self::$to_mark ) {
			return;
		}
		self::$to_mark = false;
		if ( wp_attachment_is_image( $attachment->ID ) ) {
			update_post_meta( $attachment->ID, self::META, '1' );
			if ( ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_single_event( time() + 60, self::CRON );
			}
		}
	}

	/**
	 * How many images are waiting.
	 *
	 * @return int
	 */
	public static function pending() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = '1'", self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Builds the sizes of a few waiting images.
	 *
	 * @param int $limit   Most images to do.
	 * @param int $seconds Time budget; stops after the image that goes over.
	 * @return int[] IDs done.
	 */
	public static function process( $limit = 3, $seconds = 20 ) {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = '1' ORDER BY meta_id ASC LIMIT %d", self::META, max( 1, (int) $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$done  = array();
		$start = microtime( true );
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( 'attachment' !== get_post_type( $id ) ) {
				delete_post_meta( $id, self::META );
				continue;
			}
			$res = wp_update_image_subsizes( $id );
			if ( is_wp_error( $res ) ) {
				update_post_meta( $id, self::META, 'failed' ); // Never retried in a loop; the original file is still served.
			} else {
				delete_post_meta( $id, self::META );
			}
			$done[] = $id;
			if ( microtime( true ) - $start > $seconds ) {
				break;
			}
		}
		return $done;
	}

	/**
	 * WP-Cron safety net: works when nobody has the screen open.
	 */
	public static function cron() {
		self::process( 5, 25 );
		if ( self::pending() > 0 && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 30, self::CRON );
		}
	}
}
