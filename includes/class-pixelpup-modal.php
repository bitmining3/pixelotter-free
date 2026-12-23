<?php
/**
 * Folders inside the WordPress media window ("Choose a media").
 *
 * Page builders (Elementor, Beaver Builder, Gutenberg, Divi...) all open the standard WordPress media
 * window. Adding the folder tree to it makes PixelOtter useful in each of them without any
 * builder-specific code. The same tree shows in the native Media Library grid.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Media window integration.
 */
class Pixelpup_Modal {

	/**
	 * Hooks. Not limited to the admin: some builders open the media window on the front end.
	 */
	public static function init() {
		add_action( 'wp_enqueue_media', array( __CLASS__, 'assets' ) );
		add_filter( 'ajax_query_attachments_args', array( __CLASS__, 'filter_query' ) );
		add_action( 'add_attachment', array( __CLASS__, 'file_from_request' ) );
	}

	/**
	 * Loads the tree script and style with the media window.
	 */
	public static function assets() {
		if ( ! current_user_can( Pixelpup_REST::capability() ) ) {
			return;
		}
		wp_enqueue_style( 'pixelpup-modal', PIXELPUP_URL . 'assets/modal.css', array( 'media-views' ), PIXELPUP_VERSION );
		wp_enqueue_script( 'pixelpup-modal', PIXELPUP_URL . 'assets/modal.js', array( 'media-views', 'wp-api-fetch', 'wp-i18n' ), PIXELPUP_VERSION, true );
		wp_add_inline_script( 'pixelpup-modal', 'window.pixelpupModal = ' . wp_json_encode( array( 'edition' => PIXELPUP_EDITION ) ) . ';', 'before' );
		Pixelpup_I18n::script( 'pixelpup-modal' );
	}

	/**
	 * Limits the media window list to one folder ("pixelpup_folder": a folder ID or "none").
	 *
	 * WordPress drops unknown query keys before this filter, so the value is read from the request.
	 *
	 * @param array $args WP_Query arguments.
	 * @return array
	 */
	public static function filter_query( $args ) {
		$query = isset( $_REQUEST['query'] ) && is_array( $_REQUEST['query'] ) ? map_deep( wp_unslash( $_REQUEST['query'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WordPress checked the nonce for this AJAX action; this only narrows a read, and map_deep sanitizes it.
		if ( empty( $query['pixelpup_folder'] ) ) {
			return $args;
		}
		$folder = $query['pixelpup_folder'];
		if ( 'none' === $folder ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => Pixelpup_Taxonomy::NAME,
					'operator' => 'NOT EXISTS',
				),
			);
		} elseif ( (int) $folder && Pixelpup_Folders::tt_id( (int) $folder ) ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy'         => Pixelpup_Taxonomy::NAME,
					'field'            => 'term_id',
					'terms'            => (int) $folder,
					'include_children' => true,
				),
			);
		}
		return $args;
	}

	/**
	 * Files a media uploaded from the media window in the folder that was open ("pixelpup_folder").
	 *
	 * @param int $id Attachment ID.
	 */
	public static function file_from_request( $id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress checked the upload nonce.
		$folder = isset( $_REQUEST['pixelpup_folder'] ) ? (int) $_REQUEST['pixelpup_folder'] : 0;
		if ( $folder && Pixelpup_Folders::tt_id( $folder ) && current_user_can( Pixelpup_REST::capability() ) ) {
			wp_set_object_terms( $id, array( $folder ), Pixelpup_Taxonomy::NAME );
			Pixelpup_Folders::forget_sizes();
		}
	}
}
