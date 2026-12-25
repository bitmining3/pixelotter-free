<?php
/**
 * REST API (namespace pixelpup/v1).
 *
 * Who can use it: users who can upload files (filter "pixelpup_capability").
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes for folders and media.
 */
class Pixelpup_REST {

	const NS = 'pixelpup/v1';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'rest_after_insert_attachment', array( __CLASS__, 'file_in_folder' ), 10, 2 );
	}

	/**
	 * Capability needed to use the manager.
	 *
	 * @return string
	 */
	public static function capability() {
		return apply_filters( 'pixelpup_capability', 'upload_files' );
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public static function can() {
		return current_user_can( self::capability() );
	}

	/**
	 * Capability needed to change what belongs to everybody: create, rename, move and delete folders,
	 * and run the tools that read or rewrite the whole library (scans, merging duplicates).
	 * Using the folders (seeing them, filing one's own media) only needs the capability above.
	 *
	 * @return string
	 */
	public static function manage_capability() {
		return apply_filters( 'pixelpup_manage_capability', 'edit_others_posts' );
	}

	/**
	 * Permission callback for the actions that change the shared organisation of the library.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::capability() ) && current_user_can( self::manage_capability() );
	}

	/**
	 * Registers the routes.
	 */
	public static function routes() {
		$perm   = array( __CLASS__, 'can' );
		$manage = array( __CLASS__, 'can_manage' );

		register_rest_route(
			self::NS,
			'/folders',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_folders' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_folder' ),
					'permission_callback' => $manage,
					'args'                => array(
						'name'   => array( 'type' => 'string', 'required' => true ),
						'parent' => array( 'type' => 'integer', 'default' => 0 ),
						'color'  => array( 'type' => 'string', 'default' => '' ),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/folders/order',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'order_folders' ),
				'permission_callback' => $manage,
				'args'                => array(
					'ids' => array( 'type' => 'array', 'required' => true, 'items' => array( 'type' => 'integer' ) ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/folders/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'update_folder' ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'delete_folder' ),
					'permission_callback' => $manage,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/media',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'list_media' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/media/undo',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'undo_move' ),
				'permission_callback' => $perm,
				'args'                => array(
					'token' => array( 'type' => 'string', 'required' => true ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/media/index',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'index_media' ),
				'permission_callback' => $manage,
			)
		);
		register_rest_route(
			self::NS,
			'/media/move',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'move_media' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/media/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'update_media' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/media/thumbnails',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'make_thumbnails' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/media/delete',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'delete_media' ),
				'permission_callback' => $perm,
			)
		);
	}

	/**
	 * Folder as sent to the screen.
	 *
	 * @param WP_Term $term   Term.
	 * @param int[]   $counts Direct counts by term ID.
	 * @return array
	 */
	private static function folder_item( $term, $counts ) {
		return array(
			'id'     => (int) $term->term_id,
			'name'   => $term->name,
			'parent' => (int) $term->parent,
			'color'  => (string) get_term_meta( $term->term_id, 'pixelpup_color', true ),
			'order'  => (int) get_term_meta( $term->term_id, 'pixelpup_order', true ),
			'direct' => isset( $counts[ $term->term_id ] ) ? (int) $counts[ $term->term_id ] : 0,
		);
	}

	/**
	 * GET /folders : every folder with its counters.
	 * "direct" = media placed in the folder; "total" = direct + all sub-folders.
	 * "unfiled" = media in no folder.
	 *
	 * @return WP_REST_Response
	 */
	public static function list_folders() {
		$terms  = get_terms(
			array(
				'taxonomy'   => Pixelpup_Taxonomy::NAME,
				'hide_empty' => false,
			)
		);
		$counts = Pixelpup_Folders::counts();
		$sizes  = Pixelpup_Folders::sizes();
		$items  = array();
		$by_id  = array();
		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			$item                     = self::folder_item( $term, $counts );
			$item['total']            = $item['direct'];
			$item['bytes']            = isset( $sizes[ $item['id'] ] ) ? (int) $sizes[ $item['id'] ] : 0;
			$item['bytes_total']      = $item['bytes'];
			$by_id[ $item['id'] ]     = $item;
		}
		// Add each folder's direct count to all its ancestors.
		foreach ( $by_id as $id => $item ) {
			$guard  = 0;
			$parent = $item['parent'];
			while ( $parent && isset( $by_id[ $parent ] ) && $guard++ < 50 ) {
				$by_id[ $parent ]['total']       += $item['direct'];
				$by_id[ $parent ]['bytes_total'] += $item['bytes'];
				$parent                     = $by_id[ $parent ]['parent'];
			}
		}
		$items = array_values( $by_id );
		usort(
			$items,
			static function ( $a, $b ) {
				return array( $a['order'], strtolower( $a['name'] ) ) <=> array( $b['order'], strtolower( $b['name'] ) );
			}
		);

		$all      = (int) array_sum( (array) wp_count_attachments() );
		$in_dirs  = array_sum( $counts );
		return rest_ensure_response(
			array(
				'folders' => $items,
				'all'     => $all,
				'unfiled' => max( 0, $all - $in_dirs ),
				'thumbs_pending' => Pixelpup_Thumbnails::pending(),
			)
		);
	}

	/**
	 * POST /folders
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_folder( $req ) {
		$name = trim( wp_strip_all_tags( (string) $req['name'] ) );
		if ( '' === $name ) {
			return new WP_Error( 'pixelpup_empty_name', __( 'The folder needs a name.', 'pixelotter' ), array( 'status' => 400 ) );
		}
		$color = sanitize_hex_color( (string) $req['color'] );
		$id    = Pixelpup_Folders::create( $name, (int) $req['parent'], $color ? $color : '' );
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		return new WP_REST_Response( array( 'id' => $id ), 201 );
	}

	/**
	 * POST /folders/order : sets the display order of sibling folders (the ids, in the wanted order).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function order_folders( $req ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $req['ids'] ) ) ) );
		if ( count( $ids ) < 2 ) {
			return new WP_Error( 'pixelpup_bad_order', __( 'Nothing to reorder.', 'pixelotter' ), array( 'status' => 400 ) );
		}
		$parent = null;
		foreach ( $ids as $id ) {
			$term = get_term( $id, Pixelpup_Taxonomy::NAME );
			if ( ! $term || is_wp_error( $term ) ) {
				return new WP_Error( 'pixelpup_not_found', __( 'Folder not found.', 'pixelotter' ), array( 'status' => 404 ) );
			}
			if ( null === $parent ) {
				$parent = (int) $term->parent;
			} elseif ( (int) $term->parent !== $parent ) {
				return new WP_Error( 'pixelpup_bad_order', __( 'Only folders at the same level can be reordered.', 'pixelotter' ), array( 'status' => 400 ) );
			}
		}
		foreach ( $ids as $i => $id ) {
			update_term_meta( $id, 'pixelpup_order', $i + 1 );
		}
		return rest_ensure_response( array( 'ids' => $ids ) );
	}

	/**
	 * POST /folders/<id> : rename, recolor, move to another parent.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_folder( $req ) {
		$id   = (int) $req['id'];
		$term = get_term( $id, Pixelpup_Taxonomy::NAME );
		if ( ! $term || is_wp_error( $term ) ) {
			return new WP_Error( 'pixelpup_not_found', __( 'Folder not found.', 'pixelotter' ), array( 'status' => 404 ) );
		}
		$args = array();
		if ( null !== $req->get_param( 'name' ) ) {
			$name = trim( wp_strip_all_tags( (string) $req['name'] ) );
			if ( '' === $name ) {
				return new WP_Error( 'pixelpup_empty_name', __( 'The folder needs a name.', 'pixelotter' ), array( 'status' => 400 ) );
			}
			$args['name'] = $name;
		}
		if ( null !== $req->get_param( 'parent' ) ) {
			$parent = (int) $req['parent'];
			if ( $parent === $id || ( $parent && term_is_ancestor_of( $id, $parent, Pixelpup_Taxonomy::NAME ) ) ) {
				return new WP_Error( 'pixelpup_bad_parent', __( 'A folder cannot be moved inside itself.', 'pixelotter' ), array( 'status' => 400 ) );
			}
			$args['parent'] = $parent;
		}
		if ( $args ) {
			$res = wp_update_term( $id, Pixelpup_Taxonomy::NAME, $args );
			if ( is_wp_error( $res ) ) {
				$res->add_data( array( 'status' => 400 ) );
				return $res;
			}
		}
		if ( null !== $req->get_param( 'color' ) ) {
			$color = sanitize_hex_color( (string) $req['color'] );
			if ( $color ) {
				update_term_meta( $id, 'pixelpup_color', $color );
			} else {
				delete_term_meta( $id, 'pixelpup_color' );
			}
		}
		return rest_ensure_response( array( 'id' => $id ) );
	}

	/**
	 * DELETE /folders/<id> : the media go back to "unfiled", sub-folders move up one level.
	 * No file is ever deleted.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_folder( $req ) {
		$id   = (int) $req['id'];
		$term = get_term( $id, Pixelpup_Taxonomy::NAME );
		if ( ! $term || is_wp_error( $term ) ) {
			return new WP_Error( 'pixelpup_not_found', __( 'Folder not found.', 'pixelotter' ), array( 'status' => 404 ) );
		}
		// wp_delete_term() moves the children to the parent of the deleted term.
		$res = wp_delete_term( $id, Pixelpup_Taxonomy::NAME );
		if ( is_wp_error( $res ) ) {
			$res->add_data( array( 'status' => 400 ) );
			return $res;
		}
		return rest_ensure_response( array( 'deleted' => $id ) );
	}

	/**
	 * WP_Query arguments for a view of the media: a folder (or all, or unfiled) and the filters.
	 * Shared by the list, the count of images without alternative text, and the alternative text tool.
	 *
	 * Reads: folder ("all", "none" or a folder ID), children (1 = include sub-folders), search,
	 * mime ("image", "video", "audio", "application", "text"), noalt (1 = images without alternative text).
	 *
	 * @param WP_REST_Request|array $req Request or array of parameters.
	 * @return array
	 */
	public static function media_args( $req ) {
		$get    = function ( $k ) use ( $req ) {
			return isset( $req[ $k ] ) ? $req[ $k ] : null;
		};
		$folder = $get( 'folder' ) ? (string) $get( 'folder' ) : 'all';

		$args = array(
			'post_type'              => 'attachment',
			'post_status'            => 'inherit',
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);
		if ( 'none' === $folder ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => Pixelpup_Taxonomy::NAME,
					'operator' => 'NOT EXISTS',
				),
			);
		} elseif ( 'all' !== $folder ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy'         => Pixelpup_Taxonomy::NAME,
					'field'            => 'term_id',
					'terms'            => (int) $folder,
					'include_children' => (bool) $get( 'children' ),
				),
			);
		}
		if ( $get( 'search' ) ) {
			$args['s'] = sanitize_text_field( (string) $get( 'search' ) );
		}
		if ( $get( 'mime' ) && in_array( $get( 'mime' ), array( 'image', 'video', 'audio', 'application', 'text' ), true ) ) {
			$args['post_mime_type'] = $get( 'mime' );
		}
		$meta = array();
		if ( $get( 'noalt' ) ) {
			// Images whose alternative text is missing or empty.
			$args['post_mime_type'] = 'image';
			$meta[]                 = array(
				'relation' => 'OR',
				array(
					'key'     => '_wp_attachment_image_alt',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wp_attachment_image_alt',
					'value'   => '',
					'compare' => '=',
				),
			);
		}
		// Extra conditions from other parts of the plugin (the unused media view, for example).
		$meta = apply_filters( 'pixelpup_media_meta_query', $meta, $get );
		if ( $get( 'older' ) ) {
			$args['date_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'column' => 'post_date',
					'before' => gmdate( 'Y-m-d', strtotime( '-' . max( 1, (int) $get( 'older' ) ) . ' months' ) ),
				),
			);
		}
		if ( $meta ) {
			$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		return $args;
	}

	/**
	 * GET /media : a page of media for one folder.
	 *
	 * Params: folder ("all", "none" or a folder ID), children (1 = include sub-folders),
	 * search, mime ("image", "video", "audio", "application"), noalt (1 = images without alternative text), unused (1 = flagged by the last analysis), older (months), page, per_page (max 200).
	 * The answer holds "has_more" and, when cheap to know, "total" (never a COUNT on a big table).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function list_media( $req ) {
		$ids_only = (bool) $req['ids_only']; // Only the numbers (up to 5,000 a page): to select everything a view holds.
		$per_page = max( 1, min( $ids_only ? 5000 : 200, (int) ( $req['per_page'] ? $req['per_page'] : 60 ) ) );
		$page     = max( 1, (int) ( $req['page'] ? $req['page'] : 1 ) );

		$args                   = self::media_args( $req );
		$args['posts_per_page'] = $per_page + 1; // One extra row tells if there is a next page.
		$args['paged']          = $page;
		if ( $ids_only ) {
			$args['fields']         = 'ids';
			$args['posts_per_page'] = $per_page; // Exact pages: no extra row, or each page would skip one.
			$q                      = new WP_Query( $args );
			$ids                    = array_values( array_filter( array_map( 'intval', $q->posts ), array( __CLASS__, 'can_see' ) ) );
			return rest_ensure_response(
				array(
					'ids'      => $ids,
					'has_more' => count( $q->posts ) === $per_page,
				)
			);
		}

		$q     = new WP_Query( $args );
		$posts = $q->posts;
		$more  = count( $posts ) > $per_page;
		$posts = array_slice( $posts, 0, $per_page );
		$posts = array_values(
			array_filter(
				$posts,
				function ( $p ) {
					return self::can_see( $p->ID );
				}
			)
		);

		$ids = wp_list_pluck( $posts, 'ID' );
		$tt  = $ids ? wp_get_object_terms( $ids, Pixelpup_Taxonomy::NAME, array( 'fields' => 'all_with_object_id' ) ) : array();
		$dir = array();
		foreach ( is_wp_error( $tt ) ? array() : $tt as $t ) {
			$dir[ (int) $t->object_id ] = (int) $t->term_id;
		}

		$items = array();
		foreach ( $posts as $p ) {
			$thumb   = wp_get_attachment_image_src( $p->ID, 'medium' );
			$item    = array(
				'id'     => (int) $p->ID,
				'title'  => get_the_title( $p ),
				'mime'   => $p->post_mime_type,
				'date'   => mysql2date( 'c', $p->post_date_gmt, false ),
				'url'    => esc_url_raw( (string) wp_get_attachment_url( $p->ID ) ),
				'thumb'  => $thumb && '1' !== get_post_meta( $p->ID, Pixelpup_Thumbnails::META, true ) ? $thumb[0] : '',
				'folder' => isset( $dir[ $p->ID ] ) ? $dir[ $p->ID ] : 0,
			) + self::media_fields( $p );
			$items[] = apply_filters( 'pixelpup_media_item', $item, $p );
		}
		return rest_ensure_response(
			array(
				'items'    => $items,
				'page'     => $page,
				'has_more' => $more,
			)
		);
	}

	/**
	 * Whether the current user may see a media in the lists: media attached to a post
	 * (for instance a private one) the user cannot read is left out.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public static function can_see( $id ) {
		$parent = (int) wp_get_post_parent_id( $id );
		return ! $parent || current_user_can( 'read_post', $parent );
	}

	/**
	 * Fields shown and edited in the large view.
	 *
	 * @param WP_Post $p Attachment.
	 * @return array
	 */
	private static function media_fields( $p ) {
		$meta  = wp_get_attachment_metadata( $p->ID );
		$large = wp_get_attachment_image_src( $p->ID, 'large' );
		$size  = (int) get_post_meta( $p->ID, Pixelpup_Sizes::META, true );
		return array(
			'alt'         => (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true ),
			'caption'     => $p->post_excerpt,
			'description' => $p->post_content,
			'filename'    => wp_basename( (string) get_attached_file( $p->ID ) ),
			'bytes'       => $size,
			'width'       => is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0,
			'height'      => is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0,
			'large'       => $large ? esc_url_raw( $large[0] ) : '',
			'pending'     => '1' === get_post_meta( $p->ID, Pixelpup_Thumbnails::META, true ),
			'author'      => get_the_author_meta( 'display_name', $p->post_author ),
			'edit'        => current_user_can( 'edit_post', $p->ID ) ? esc_url_raw( (string) get_edit_post_link( $p->ID, 'raw' ) ) : '',
		);
	}

	/**
	 * POST /media/<id> : saves title, alt text, caption and description.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_media( $req ) {
		$id = (int) $req['id'];
		$p  = get_post( $id );
		if ( ! $p || 'attachment' !== $p->post_type ) {
			return new WP_Error( 'pixelpup_not_found', __( 'Media not found.', 'pixelotter' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'pixelpup_forbidden', __( 'You are not allowed to edit this media.', 'pixelotter' ), array( 'status' => 403 ) );
		}
		$update = array( 'ID' => $id );
		if ( null !== $req['title'] ) {
			$update['post_title'] = sanitize_text_field( $req['title'] );
		}
		if ( null !== $req['caption'] ) {
			$update['post_excerpt'] = wp_kses_post( $req['caption'] );
		}
		if ( null !== $req['description'] ) {
			$update['post_content'] = wp_kses_post( $req['description'] );
		}
		if ( count( $update ) > 1 ) {
			$res = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		if ( null !== $req['alt'] ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $req['alt'] ) );
		}
		$p = get_post( $id );
		return rest_ensure_response( array( 'title' => get_the_title( $p ) ) + self::media_fields( $p ) );
	}

	/**
	 * POST /media/move : move media to a folder (folder 0 = unfiled).
	 *
	 * Body: ids (list of IDs), or selection (an object, see Pixelpup_Folders::move_selection),
	 * and folder. For a selection, "limit" caps one call so the browser can loop with a
	 * progress bar ("done" tells when it is over).
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function move_media( $req ) {
		$folder = (int) $req['folder'];
		if ( $folder && ! Pixelpup_Folders::tt_id( $folder ) ) {
			return new WP_Error( 'pixelpup_not_found', __( 'Folder not found.', 'pixelotter' ), array( 'status' => 404 ) );
		}
		if ( $req['undo'] ) {
			Pixelpup_Folders::start_undo( (string) $req['undo'] );
		}
		if ( is_array( $req['ids'] ) ) {
			// Each media is checked against the user's own right to edit it, whatever their role on the library.
			$ids = array_slice( array_map( 'intval', $req['ids'] ), 0, 2000 );
			$n   = Pixelpup_Folders::move( $ids, $folder, true );
			Pixelpup_Folders::recount();
			return rest_ensure_response( array( 'moved' => $n, 'done' => true ) );
		}
		if ( is_array( $req['selection'] ) ) {
			if ( ! current_user_can( self::manage_capability() ) ) {
				return new WP_Error( 'pixelpup_forbidden', __( 'You cannot move a whole selection of the library.', 'pixelotter' ), array( 'status' => 403 ) );
			}
			$limit = max( 1, min( 20000, (int) ( $req['limit'] ? $req['limit'] : 10000 ) ) );
			$sel   = $req['selection'];
			if ( $folder ) {
				// Media already in the target must not be walked again.
				$sel['exclude_folder'] = $folder;
			}
			$res = Pixelpup_Folders::move_selection( $sel, $folder, 2000, $limit, true );
			Pixelpup_Folders::recount();
			return rest_ensure_response(
				array(
					'moved' => $res['moved'],
					'done'  => $res['moved'] < $limit,
				)
			);
		}
		return new WP_Error( 'pixelpup_no_selection', __( 'Nothing to move.', 'pixelotter' ), array( 'status' => 400 ) );
	}

	/**
	 * POST /media/undo : puts the media of a move back where they were.
	 *
	 * @param WP_REST_Request $req Request ("token" given with the move).
	 * @return WP_REST_Response
	 */
	public static function undo_move( $req ) {
		// Media the user can no longer edit are left where they are.
		return rest_ensure_response( array( 'restored' => Pixelpup_Folders::undo( (string) $req['token'], true ) ) );
	}

	/**
	 * POST /media/thumbnails : builds the sizes of a few images whose thumbnails were deferred.
	 *
	 * @param WP_REST_Request $req Request ("limit": 1 to 5).
	 * @return WP_REST_Response
	 */
	public static function make_thumbnails( $req ) {
		$limit = max( 1, min( 5, (int) ( $req['limit'] ? $req['limit'] : 3 ) ) );
		$done  = array();
		foreach ( Pixelpup_Thumbnails::process( $limit, 20 ) as $id ) {
			if ( ! self::can_see( $id ) ) {
				continue; // The sizes are built, but nothing is shown about media attached to a post the user cannot read.
			}
			$thumb  = wp_get_attachment_image_src( $id, 'medium' );
			$done[] = array(
				'id'    => $id,
				'thumb' => $thumb ? $thumb[0] : '',
			) + self::media_fields( get_post( $id ) );
		}
		return rest_ensure_response(
			array(
				'done'      => $done,
				'remaining' => Pixelpup_Thumbnails::pending(),
			)
		);
	}

	/**
	 * POST /media/delete : permanently deletes media (file, thumbnails, database row).
	 *
	 * Body: ids (list), or selection {folder: ID|'none'} with "limit" so the browser can loop with a
	 * progress bar. Each media is checked against the user's own capability to delete it.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_media( $req ) {
		global $wpdb;
		$ids = array();
		if ( is_array( $req['ids'] ) ) {
			$ids = array_slice( array_map( 'intval', $req['ids'] ), 0, 200 );
		} elseif ( is_array( $req['selection'] ) && isset( $req['selection']['folder'] ) ) {
			$limit = max( 1, min( 100, (int) ( $req['limit'] ? $req['limit'] : 50 ) ) );
			$f     = $req['selection']['folder'];
			if ( 'none' === $f ) {
				$tt  = Pixelpup_Folders::all_tt_ids();
				$not = $tt ? " AND NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} r WHERE r.object_id = p.ID AND r.term_taxonomy_id IN (" . Pixelpup_Folders::ids_in( $tt ) . '))' : '';
				$ids = $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'attachment'" . $not . ' ORDER BY p.ID ASC LIMIT ' . $limit ); // phpcs:ignore WordPress.DB.PreparedSQL
			} else {
				$tt = Pixelpup_Folders::tt_id( (int) $f );
				if ( ! $tt ) {
					return new WP_Error( 'pixelpup_not_found', __( 'Folder not found.', 'pixelotter' ), array( 'status' => 404 ) );
				}
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID WHERE p.post_type = 'attachment' AND r.term_taxonomy_id = %d ORDER BY p.ID ASC LIMIT %d", $tt, $limit ) );
			}
		} else {
			return new WP_Error( 'pixelpup_no_selection', __( 'Nothing to delete.', 'pixelotter' ), array( 'status' => 400 ) );
		}
		$deleted = 0;
		$denied  = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( 'attachment' !== get_post_type( $id ) ) {
				continue;
			}
			if ( ! current_user_can( 'delete_post', $id ) ) {
				++$denied;
				continue;
			}
			if ( wp_delete_attachment( $id, true ) ) {
				++$deleted;
			}
		}
		Pixelpup_Folders::recount();
		return rest_ensure_response(
			array(
				'deleted' => $deleted,
				'denied'  => $denied,
				// A selection stops when nothing more can be deleted, otherwise it would loop on protected media.
				'done'    => ! $ids || ( $deleted + $denied ) < count( $ids ) || ( $denied && ! $deleted ),
			)
		);
	}

	/**
	 * Files a media uploaded through /wp/v2/media in the folder named by the "pixelpup_folder" parameter.
	 *
	 * @param WP_Post         $attachment Inserted attachment.
	 * @param WP_REST_Request $req        Request.
	 */
	public static function file_in_folder( $attachment, $req ) {
		$folder = (int) $req->get_param( 'pixelpup_folder' );
		if ( $folder && Pixelpup_Folders::tt_id( $folder ) && current_user_can( self::capability() ) ) {
			wp_set_object_terms( $attachment->ID, array( $folder ), Pixelpup_Taxonomy::NAME );
			Pixelpup_Folders::forget_sizes();
		}
	}

	/**
	 * POST /media/index : fingerprints existing media in small batches ("limit", max 100), then corrects stored weights.
	 * "more" tells the screen to call again; "total" and "remaining" let it show real progress.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function index_media( $req ) {
		$limit = max( 1, min( 100, (int) ( $req['limit'] ? $req['limit'] : 50 ) ) );
		$n     = Pixelpup_Duplicates::index_batch( $limit );
		$more  = $n >= $limit;
		if ( ! $more ) {
			// Fingerprints are done: bring the stored weights in line with the files really served.
			$more = Pixelpup_Sizes::refresh_sizes();
		}
		return rest_ensure_response( array( 'processed' => $n, 'more' => $more ) + Pixelpup_Duplicates::progress() );
	}
}
