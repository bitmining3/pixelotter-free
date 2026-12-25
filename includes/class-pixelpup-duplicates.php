<?php
/**
 * Duplicate detection by file content.
 *
 * Every media gets a SHA-256 fingerprint of its file (post meta _pixelpup_sha256).
 * The screen computes the same fingerprint in the browser before uploading and asks
 * which ones already exist, so identical files are not uploaded twice.
 * Nothing is ever deleted here.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fingerprints and lookups.
 */
class Pixelpup_Duplicates {

	const META = '_pixelpup_sha256';
	const SRC  = '_pixelpup_src_sha256';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'add_attachment', array( __CLASS__, 'on_add' ) );
		add_action( 'rest_after_insert_attachment', array( __CLASS__, 'remember_source' ), 5, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Fingerprints a new media.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function on_add( $id ) {
		self::store( (int) $id );
	}

	/**
	 * When the browser optimized a file before sending it, it also sends the fingerprint of the original:
	 * uploading the same original again is then recognized as already in the library.
	 *
	 * @param WP_Post         $attachment Inserted attachment.
	 * @param WP_REST_Request $request    Request.
	 */
	public static function remember_source( $attachment, $request ) {
		$src = strtolower( (string) $request->get_param( 'pixelpup_src' ) );
		if ( preg_match( '/^[a-f0-9]{64}$/', $src ) ) {
			update_post_meta( $attachment->ID, self::SRC, $src );
		}
	}

	/**
	 * Computes and stores the fingerprint of one media ("none" when the file is missing).
	 *
	 * @param int $id Attachment ID.
	 * @return string Hash, or "none".
	 */
	public static function store( $id ) {
		$file = get_attached_file( $id );
		$hash = ( $file && is_readable( $file ) ) ? hash_file( 'sha256', $file ) : false;
		$hash = $hash ? $hash : 'none';
		update_post_meta( $id, self::META, $hash );
		Pixelpup_Sizes::store( $id );
		return $hash;
	}

	/**
	 * Finds existing media for a list of fingerprints.
	 *
	 * @param string[] $hashes SHA-256 values (64 hex characters).
	 * @return array<string,array> Hash => media (id, title, folder name).
	 */
	public static function find( array $hashes ) {
		global $wpdb;
		$hashes = array_values( array_unique( array_filter( $hashes, static function ( $h ) {
			return is_string( $h ) && preg_match( '/^[a-f0-9]{64}$/', $h );
		} ) ) );
		if ( ! $hashes ) {
			return array();
		}
		$in   = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of %s is built from the list.
				"SELECT m.meta_value AS hash, MIN(m.post_id) AS id FROM {$wpdb->postmeta} m
				INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'attachment'
				WHERE m.meta_key IN (%s, %s) AND m.meta_value IN ($in) GROUP BY m.meta_value", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( self::META, self::SRC ), $hashes )
			)
		);
		$out = array();
		foreach ( $rows as $row ) {
			$terms         = wp_get_object_terms( (int) $row->id, Pixelpup_Taxonomy::NAME, array( 'fields' => 'names' ) );
			$out[ $row->hash ] = array(
				'id'     => (int) $row->id,
				'title'  => get_the_title( (int) $row->id ),
				'folder' => ( ! is_wp_error( $terms ) && $terms ) ? $terms[0] : '',
			);
		}
		return $out;
	}

	/**
	 * Fingerprints a batch of existing media that have none yet.
	 *
	 * @param int $limit Batch size.
	 * @return int Number of media processed (less than $limit means the work is done).
	 */
	public static function index_batch( $limit = 50 ) {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} z ON z.post_id = p.ID AND z.meta_key = %s
				WHERE p.post_type = 'attachment' AND ( m.meta_id IS NULL OR z.meta_id IS NULL ) ORDER BY p.ID ASC LIMIT %d",
				self::META,
				Pixelpup_Sizes::META,
				$limit
			)
		);
		foreach ( $ids as $id ) {
			self::store( (int) $id );
		}
		return count( $ids );
	}

	/**
	 * How far the fingerprinting got.
	 *
	 * @return array{total:int,remaining:int}
	 */
	public static function progress() {
		global $wpdb;
		$total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$remaining = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} z ON z.post_id = p.ID AND z.meta_key = %s
				WHERE p.post_type = 'attachment' AND ( m.meta_id IS NULL OR z.meta_id IS NULL )",
				self::META,
				Pixelpup_Sizes::META
			)
		);
		return array( 'total' => $total, 'remaining' => $remaining );
	}

	/**
	 * Route used by uploads: which fingerprints already exist.
	 */
	public static function routes() {
		$perm = array( 'Pixelpup_REST', 'can' );
		register_rest_route(
			Pixelpup_REST::NS,
			'/media/check',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_check' ),
				'permission_callback' => $perm,
			)
		);
	}

	/**
	 * POST /media/check : which fingerprints already exist ("hashes" = list of SHA-256).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function rest_check( $req ) {
		$hashes = is_array( $req['hashes'] ) ? array_slice( $req['hashes'], 0, 500 ) : array();
		$found  = array();
		foreach ( self::find( $hashes ) as $hash => $media ) {
			if ( Pixelpup_REST::can_see( (int) $media['id'] ) ) {
				$found[ $hash ] = $media;
			}
		}
		return rest_ensure_response( array( 'found' => (object) $found ) );
	}
}
