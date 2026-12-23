<?php
/**
 * Life of the plugin on a site: links on the Plugins screen and upgrades between versions.
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugins screen links and version migrations.
 */
class Pixelpup_Lifecycle {

	const OPT_VERSION = 'pixelpup_version';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'plugin_action_links_' . plugin_basename( PIXELPUP_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_upgrade' ), 20 );
		register_activation_hook( PIXELPUP_FILE, array( __CLASS__, 'maybe_upgrade' ) );
	}

	/**
	 * "Open PixelOtter" and "Settings" next to Deactivate on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		if ( ! Pixelpup_REST::can() ) {
			return $links;
		}
		$mine = array(
			'open'     => '<a href="' . esc_url( admin_url( 'admin.php?page=pixelpup' ) ) . '"><strong>' . esc_html__( 'Open PixelOtter', 'pixelotter' ) . '</strong></a>',
			'settings' => '<a href="' . esc_url( admin_url( 'admin.php?page=' . Pixelpup_Settings::PAGE ) ) . '">' . esc_html__( 'Settings', 'pixelotter' ) . '</a>',
		);
		return $mine + $links;
	}

	/**
	 * Migrations, oldest first: version => callable. A migration runs once, when the site comes from an older version.
	 * Keep them idempotent and quick; heavy work belongs in a batch started from there.
	 *
	 * @return array<string,callable>
	 */
	public static function migrations() {
		// Each part of the plugin adds its own migrations: version => callable.
		$list = (array) apply_filters( 'pixelpup_migrations', array() );
		uksort( $list, 'version_compare' );
		return $list;
	}

	/**
	 * Runs the migrations the site has not seen yet, then records the version.
	 */
	public static function maybe_upgrade() {
		$from = (string) get_option( self::OPT_VERSION, '' );
		if ( PIXELPUP_VERSION === $from ) {
			return;
		}
		$seen = '' === $from ? '0' : $from;
		foreach ( self::migrations() as $version => $callback ) {
			if ( version_compare( $seen, $version, '<' ) && is_callable( $callback ) ) {
				call_user_func( $callback, $seen );
			}
		}
		update_option( self::OPT_VERSION, PIXELPUP_VERSION, true );
		if ( '' !== $from ) {
			/**
			 * Fires after PixelOtter was upgraded on this site.
			 *
			 * @param string $from Version before.
			 * @param string $to   Version now.
			 */
			do_action( 'pixelpup_upgraded', $from, PIXELPUP_VERSION );
		}
	}
}
