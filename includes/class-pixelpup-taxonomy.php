<?php
/**
 * Folder taxonomy.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the folder taxonomy and its term meta.
 */
class Pixelpup_Taxonomy {

	const NAME = 'pixelpup_folder';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the taxonomy on attachments.
	 *
	 * Folders are private data: no public URL, no WordPress admin screen, no REST route
	 * from core (the plugin ships its own). The count callback is the generic one, which
	 * counts every media in the folder. The core callback for attachments only counts
	 * media attached to a published post, so unattached media would show 0.
	 */
	public static function register() {
		register_taxonomy(
			self::NAME,
			'attachment',
			array(
				'labels'                => array(
					'name'          => __( 'Folders', 'pixelotter' ),
					'singular_name' => __( 'Folder', 'pixelotter' ),
				),
				'hierarchical'          => true,
				'public'                => false,
				'show_ui'               => false,
				'show_in_rest'          => false,
				'show_admin_column'     => false,
				'rewrite'               => false,
				'query_var'             => false,
				'update_count_callback' => '_update_generic_term_count',
			)
		);

		register_term_meta(
			self::NAME,
			'pixelpup_color',
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'sanitize_hex_color',
				'show_in_rest'      => false,
			)
		);
		register_term_meta(
			self::NAME,
			'pixelpup_order',
			array(
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => false,
			)
		);
	}
}
