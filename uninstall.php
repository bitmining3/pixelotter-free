<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Folders are kept by default. They are deleted only if the option
 * `pixelpup_delete_data_on_uninstall` is set to 1. Media files are never touched.
 *
 * @package PixelOtter
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( (int) get_option( 'pixelpup_delete_data_on_uninstall', 0 ) ) {
	global $wpdb;
	$pixelpup_tt_ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'pixelpup_folder' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$pixelpup_t_ids  = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'pixelpup_folder' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $pixelpup_tt_ids ) {
		$pixelpup_in = $wpdb->prepare( implode( ',', array_fill( 0, count( $pixelpup_tt_ids ), '%d' ) ), $pixelpup_tt_ids ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ($pixelpup_in)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ($pixelpup_in)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
	}
	if ( $pixelpup_t_ids ) {
		$pixelpup_in = $wpdb->prepare( implode( ',', array_fill( 0, count( $pixelpup_t_ids ), '%d' ) ), $pixelpup_t_ids ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE term_id IN ($pixelpup_in)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		$wpdb->query( "DELETE FROM {$wpdb->terms} WHERE term_id IN ($pixelpup_in)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
	}
}
if ( (int) get_option( 'pixelpup_delete_data_on_uninstall', 0 ) ) {
	global $wpdb;
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'pixelpup_shares' ); // phpcs:ignore WordPress.DB
	delete_option( 'pixelpup_shares_db' );
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'pixelpup_used' ); // phpcs:ignore WordPress.DB
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_pixelpup_unused' ) ); // phpcs:ignore WordPress.DB
	delete_option( 'pixelpup_used_db' );
	delete_option( 'pixelpup_share_page' );
	delete_option( 'pixelpup_unused_job' );
	delete_option( 'pixelpup_welcome_done' );
	delete_metadata( 'user', 0, 'pixelpup_locale', '', true );
	delete_option( 'pixelpup_redirects' );
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'pixelpup_undo' ); // phpcs:ignore WordPress.DB
	delete_option( 'pixelpup_undo_db' );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_pixelpup_redirect' ) ); // phpcs:ignore WordPress.DB
}
wp_clear_scheduled_hook( 'pixelpup_share_cleanup' );
// Pro only: the Pro folder frees the licence slot and forgets the key (the free edition has no such file).
if ( file_exists( __DIR__ . '/includes/pro/uninstall.php' ) ) {
	require_once __DIR__ . '/includes/pro/uninstall.php';
}
delete_option( 'pixelpup_delete_data_on_uninstall' );
