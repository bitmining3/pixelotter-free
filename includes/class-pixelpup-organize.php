<?php
/**
 * First arrangement: offers to file the media that already exist, by type (images, documents, videos, audio).
 *
 * Only reads and counts here. The move itself goes through the usual move route, so it can be undone.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Welcome offer and counts by type.
 */
class Pixelpup_Organize {

	const DONE = 'pixelpup_welcome_done';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Routes.
	 */
	public static function routes() {
		$perm = array( 'Pixelpup_REST', 'can' );
		register_rest_route(
			Pixelpup_REST::NS,
			'/organize',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'rest_get' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'rest_done' ),
					'permission_callback' => $perm,
				),
			)
		);
	}

	/**
	 * Unfiled media by type.
	 *
	 * @return array{image:int,document:int,video:int,audio:int,total:int}
	 */
	public static function counts() {
		global $wpdb;
		$tt  = Pixelpup_Folders::all_tt_ids();
		$not = $tt ? "AND NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} r WHERE r.object_id = p.ID AND r.term_taxonomy_id IN (" . Pixelpup_Folders::ids_in( $tt ) . '))' : '';
		$rows = $wpdb->get_results(
			"SELECT SUBSTRING_INDEX(p.post_mime_type, '/', 1) AS t, COUNT(*) AS n FROM {$wpdb->posts} p
			WHERE p.post_type = 'attachment' AND p.post_status <> 'trash' $not GROUP BY t" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- IDs cast to integers above.
		);
		$out = array(
			'image'    => 0,
			'document' => 0,
			'video'    => 0,
			'audio'    => 0,
		);
		foreach ( $rows as $r ) {
			$key = in_array( $r->t, array( 'application', 'text' ), true ) ? 'document' : $r->t;
			if ( isset( $out[ $key ] ) ) {
				$out[ $key ] += (int) $r->n;
			}
		}
		$out['total'] = array_sum( $out );
		return $out;
	}

	/**
	 * GET /organize : counts, and whether the welcome offer should show (no folder yet, media waiting, not answered).
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_get() {
		$counts = self::counts();
		$show   = '1' !== get_option( self::DONE ) && $counts['total'] > 0 && ! Pixelpup_Folders::all_tt_ids();
		return rest_ensure_response( array( 'show' => $show ) + $counts );
	}

	/**
	 * POST /organize : the person answered (arranged, or will do it by hand): do not offer again by itself.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_done() {
		update_option( self::DONE, '1', false );
		return rest_ensure_response( array( 'ok' => true ) );
	}
}
