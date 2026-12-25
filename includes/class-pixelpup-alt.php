<?php
/**
 * Alternative text of images: count of the images that have none.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST route for the missing alternative text count.
 */
class Pixelpup_Alt {

	const META = '_wp_attachment_image_alt';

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
			'/media/noalt',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_count' ),
				'permission_callback' => $perm,
			)
		);
	}

	/**
	 * GET /media/noalt : how many images of a view have no alternative text.
	 * Takes the same folder, children and search parameters as the media list.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function rest_count( $req ) {
		$args                   = Pixelpup_REST::media_args( array_merge( $req->get_params(), array( 'noalt' => 1 ) ) );
		$args['fields']         = 'ids';
		$args['posts_per_page'] = 1;
		$args['no_found_rows']  = false;
		$q                      = new WP_Query( $args );
		$count                  = (int) $q->found_posts;

		// Media attached to a post the user cannot read are not shown in the lists, so they are not counted.
		$args['post_parent__not_in'] = array( 0 );
		$args['posts_per_page']      = 500;
		$args['no_found_rows']       = true;
		$args['paged']               = 1;
		do {
			$page = new WP_Query( $args );
			foreach ( $page->posts as $id ) {
				if ( ! Pixelpup_REST::can_see( (int) $id ) ) {
					--$count;
				}
			}
			++$args['paged'];
		} while ( count( $page->posts ) === 500 );
		return rest_ensure_response( array( 'count' => max( 0, $count ) ) );
	}
}
