<?php
/**
 * Folder operations: create, move media, count, bulk move.
 *
 * One media sits in at most one folder. A media with no folder is "unfiled".
 *
 * @package PixelOtter
 */

defined( 'ABSPATH' ) || exit;

/**
 * Folder service.
 */
class Pixelpup_Folders {

	/**
	 * Creates a folder.
	 *
	 * @param string $name   Folder name.
	 * @param int    $parent Parent folder term ID, 0 for the root.
	 * @param string $color  Optional hex color.
	 * @return int|WP_Error Term ID.
	 */
	public static function create( $name, $parent = 0, $color = '' ) {
		$res = wp_insert_term( $name, Pixelpup_Taxonomy::NAME, array( 'parent' => (int) $parent ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $color ) {
			update_term_meta( $res['term_id'], 'pixelpup_color', $color );
		}
		return (int) $res['term_id'];
	}

	/**
	 * Term taxonomy ID of a folder term.
	 *
	 * @param int $term_id Term ID.
	 * @return int
	 */
	public static function tt_id( $term_id ) {
		$term = get_term( (int) $term_id, Pixelpup_Taxonomy::NAME );
		return ( $term && ! is_wp_error( $term ) ) ? (int) $term->term_taxonomy_id : 0;
	}

	/**
	 * Token of the move in progress: while set, move() remembers where each media came from so the move can be undone.
	 *
	 * @var string
	 */
	public static $undo = '';

	/**
	 * Numbers to put inside an SQL "IN ( … )": every value is turned into an integer, and an empty list gives 0
	 * (an ID that does not exist), so a hostile value or an empty list can never break or widen a query.
	 *
	 * @param array $list Values.
	 * @return string Comma-separated integers, never empty.
	 */
	public static function ids_in( array $list ) {
		$ints = array_values( array_unique( array_map( 'intval', $list ) ) );
		return $ints ? implode( ',', $ints ) : '0';
	}

	/**
	 * Name of the table holding the "undo" memory.
	 *
	 * @return string
	 */
	public static function undo_table() {
		global $wpdb;
		return $wpdb->prefix . 'pixelpup_undo';
	}

	/**
	 * Creates the undo table when needed (one cheap option check per call).
	 */
	public static function ensure_undo_table() {
		global $wpdb;
		if ( '1' === get_option( 'pixelpup_undo_db' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::undo_table();
		dbDelta( "CREATE TABLE {$table} (
			token varchar(32) NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			prev_tt bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			PRIMARY KEY  (token, object_id)
		) {$wpdb->get_charset_collate()};" );
		update_option( 'pixelpup_undo_db', '1', false );
	}

	/**
	 * Key of an undo memory: the token chosen by the browser, tied to the user, so that nobody can put back
	 * the media another user moved by guessing a token.
	 *
	 * @param string $token Token chosen by the browser.
	 * @return string Letters and digits, 32 characters at most; empty when the token is empty.
	 */
	private static function undo_key( $token ) {
		$token = preg_replace( '/[^a-zA-Z0-9]/', '', (string) $token );
		if ( '' === $token ) {
			return '';
		}
		return substr( 'u' . get_current_user_id() . 'x' . $token, 0, 32 );
	}

	/**
	 * Starts remembering the moves of one user action. Old memories (over a day) are dropped.
	 *
	 * @param string $token Token chosen by the browser (letters and digits).
	 */
	public static function start_undo( $token ) {
		global $wpdb;
		$token = self::undo_key( $token );
		if ( '' === $token ) {
			return;
		}
		self::ensure_undo_table();
		self::$undo = $token;
		$table      = self::undo_table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
	}

	/**
	 * Stores the current folder of these media (0 = unfiled) before they are moved.
	 *
	 * @param int[] $ids    Attachment IDs (already checked).
	 * @param int[] $all_tt Term taxonomy IDs of all PixelOtter folders.
	 */
	private static function remember( array $ids, array $all_tt ) {
		global $wpdb;
		$table = self::undo_table();
		$in_ids = self::ids_in( $ids );
		$tt     = self::ids_in( $all_tt );
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$table} (token, object_id, prev_tt, created)
				SELECT %s, p.ID, COALESCE(r.term_taxonomy_id, 0), %s FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID AND r.term_taxonomy_id IN ($tt)
				WHERE p.ID IN ($in_ids)",
				self::$undo,
				gmdate( 'Y-m-d H:i:s' )
			)
		);
	}

	/**
	 * Puts every media of a remembered move back in the folder it came from.
	 * A folder that no longer exists sends its media back to "unfiled".
	 *
	 * @param string $token Token of the move.
	 * @param bool   $check Put back only the media the current user may still edit.
	 * @return int Number of media put back.
	 */
	public static function undo( $token, $check = false ) {
		global $wpdb;
		$token = self::undo_key( $token );
		if ( '' === $token || '1' !== get_option( 'pixelpup_undo_db' ) ) {
			return 0;
		}
		$table = self::undo_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT object_id, prev_tt FROM {$table} WHERE token = %s", $token ) );
		if ( ! $rows ) {
			return 0;
		}
		$groups = array();
		foreach ( $rows as $r ) {
			$groups[ (int) $r->prev_tt ][] = (int) $r->object_id;
		}
		$map  = self::tt_to_term();
		$back = 0;
		self::$undo = '';
		foreach ( $groups as $tt => $ids ) {
			$term = $tt && isset( $map[ $tt ] ) ? $map[ $tt ] : 0;
			foreach ( array_chunk( $ids, 2000 ) as $chunk ) {
				$back += self::move( $chunk, $term, $check );
			}
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE token = %s", $token ) );
		self::recount();
		return $back;
	}

	/**
	 * Moves a list of media into a folder (0 = unfiled), with direct SQL.
	 * Does not recount: call recount() once at the end of a series of moves.
	 *
	 * @param int[] $ids       Attachment IDs.
	 * @param int   $folder_id Target folder term ID, 0 for unfiled.
	 * @param bool  $check     Keep only the media the current user may edit (always true for a request from a person).
	 * @return int Number of media moved.
	 */
	public static function move( array $ids, $folder_id, $check = false ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$target = $folder_id ? self::tt_id( $folder_id ) : 0;
		if ( $folder_id && ! $target ) {
			return 0;
		}
		// Keep only real media: an ID of a post or a page must never get a folder.
		$in_ids = $wpdb->prepare( implode( ',', array_fill( 0, count( $ids ), '%d' ) ), $ids ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		$ids    = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID IN ($in_ids)" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		if ( $check && $ids ) {
			_prime_post_caches( $ids, false, false );
			$ids = array_values(
				array_filter(
					$ids,
					static function ( $id ) {
						return current_user_can( 'edit_post', $id );
					}
				)
			);
			if ( ! $ids ) {
				return 0;
			}
		}
		if ( ! $ids ) {
			return 0;
		}
		$all_tt = self::all_tt_ids();
		$in_ids = $wpdb->prepare( implode( ',', array_fill( 0, count( $ids ), '%d' ) ), $ids ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.

		if ( self::$undo ) {
			self::remember( $ids, $all_tt );
		}

		$wpdb->query( 'START TRANSACTION' );
		if ( $all_tt ) {
			$in_tt = $wpdb->prepare( implode( ',', array_fill( 0, count( $all_tt ), '%d' ) ), $all_tt ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
			$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ($in_ids) AND term_taxonomy_id IN ($in_tt)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		}
		if ( $target ) {
			$rows = array();
			foreach ( $ids as $id ) {
				$rows[] = $wpdb->prepare( '(%d,%d,0)', $id, $target );
			}
			$values = implode( ',', $rows );
			$wpdb->query( "INSERT INTO {$wpdb->term_relationships} (object_id, term_taxonomy_id, term_order) VALUES $values" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		}
		$wpdb->query( 'COMMIT' );

		// Object caches for these media are stale now.
		wp_cache_set_last_changed( 'terms' );
		foreach ( $ids as $id ) {
			wp_cache_delete( $id, Pixelpup_Taxonomy::NAME . '_relationships' );
		}
		return count( $ids );
	}

	/**
	 * Bulk move by selection, in batches. The browser sends the selection (not the IDs),
	 * the server walks it.
	 *
	 * Selection keys (all optional): folder (term ID, or 'none' for unfiled), date_from,
	 * date_to (Y-m-d), mime (like "image/%" or "application/pdf"), exclude_folder (term ID to skip).
	 *
	 * @param array $selection Selection.
	 * @param int   $target    Target folder term ID, 0 for unfiled.
	 * @param int   $batch     Batch size.
	 * @param int   $limit     Maximum media to move (0 = all).
	 * @param bool  $check     Move only the media the current user may edit.
	 * @return array{moved:int,batches:int}
	 */
	public static function move_selection( array $selection, $target, $batch = 2000, $limit = 0, $check = false ) {
		global $wpdb;
		$where  = array( "p.post_type = 'attachment'" );
		$join   = '';
		$tt_ids = self::all_tt_ids();

		if ( isset( $selection['folder'] ) ) {
			if ( 'none' === $selection['folder'] ) {
				if ( $tt_ids ) {
					$where[] = "NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} r WHERE r.object_id = p.ID AND r.term_taxonomy_id IN (" . self::ids_in( $tt_ids ) . '))';
				}
			} else {
				$join   = "INNER JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID";
				$where[] = $wpdb->prepare( 'r.term_taxonomy_id = %d', self::tt_id( $selection['folder'] ) );
			}
		}
		if ( ! empty( $selection['exclude_folder'] ) ) {
			$skip = self::tt_id( $selection['exclude_folder'] );
			if ( $skip ) {
				$where[] = "NOT EXISTS (SELECT 1 FROM {$wpdb->term_relationships} x WHERE x.object_id = p.ID AND x.term_taxonomy_id = " . (int) $skip . ')';
			}
		}
		if ( ! empty( $selection['date_from'] ) ) {
			$where[] = $wpdb->prepare( 'p.post_date >= %s', $selection['date_from'] . ' 00:00:00' );
		}
		if ( ! empty( $selection['date_to'] ) ) {
			$where[] = $wpdb->prepare( 'p.post_date <= %s', $selection['date_to'] . ' 23:59:59' );
		}
		if ( ! empty( $selection['mime'] ) ) {
			$where[] = $wpdb->prepare( 'p.post_mime_type LIKE %s', $selection['mime'] );
		}
		$sql = "SELECT p.ID FROM {$wpdb->posts} p $join WHERE " . implode( ' AND ', $where ) . ' ORDER BY p.ID ASC';

		// Walk by ID ranges (keyset), never OFFSET: a move changes what the selection returns.
		$moved   = 0;
		$batches = 0;
		$last    = 0;
		while ( true ) {
			$take = $limit ? min( $batch, $limit - $moved ) : $batch;
			if ( $take <= 0 ) {
				break;
			}
			$page_sql = str_replace( 'ORDER BY', $wpdb->prepare( 'AND p.ID > %d ORDER BY', $last ), $sql ) . $wpdb->prepare( ' LIMIT %d', $take ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
			$ids      = $wpdb->get_col( $page_sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
			if ( ! $ids ) {
				break;
			}
			$last   = (int) end( $ids );
			$moved += self::move( $ids, $target, $check );
			++$batches;
		}
		return array(
			'moved'   => $moved,
			'batches' => $batches,
		);
	}

	/**
	 * Counts media per folder with one grouped query on the relationship table.
	 *
	 * @return array<int,int> Folder term ID => media count.
	 */
	public static function counts() {
		global $wpdb;
		$map = self::tt_to_term();
		if ( ! $map ) {
			return array();
		}
		$keys = array_keys( $map );
		$in   = $wpdb->prepare( implode( ',', array_fill( 0, count( $keys ), '%d' ) ), $keys ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		$rows = $wpdb->get_results( "SELECT term_taxonomy_id AS tt, COUNT(*) AS n FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ($in) GROUP BY term_taxonomy_id" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
		$out  = array_fill_keys( array_values( $map ), 0 );
		foreach ( $rows as $r ) {
			$out[ $map[ (int) $r->tt ] ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * Writes the folder counters in the term table from the real relationships.
	 */
	public static function recount() {
		global $wpdb;
		$counts = self::counts();
		foreach ( $counts as $term_id => $n ) {
			$wpdb->update( $wpdb->term_taxonomy, array( 'count' => $n ), array( 'term_id' => $term_id, 'taxonomy' => Pixelpup_Taxonomy::NAME ) );
		}
		clean_term_cache( array_keys( $counts ), Pixelpup_Taxonomy::NAME );
		self::forget_sizes();
	}

	/**
	 * Weight of the original files per folder (bytes, files placed directly in the folder).
	 * One grouped query on the size post meta, cached for an hour and dropped on every change.
	 *
	 * @return array<int,int> Folder term ID => bytes.
	 */
	public static function sizes() {
		$cached = get_transient( 'pixelpup_sizes' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$map = self::tt_to_term();
		$out = array();
		if ( $map ) {
			$keys = array_keys( $map );
			$in   = $wpdb->prepare( implode( ',', array_fill( 0, count( $keys ), '%d' ) ), $keys ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list was built with %d placeholders.
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB
				$wpdb->prepare(
					"SELECT r.term_taxonomy_id AS tt, SUM(CAST(m.meta_value AS UNSIGNED)) AS bytes
					FROM {$wpdb->term_relationships} r
					INNER JOIN {$wpdb->postmeta} m ON m.post_id = r.object_id AND m.meta_key = %s
					WHERE r.term_taxonomy_id IN ($in)
					GROUP BY r.term_taxonomy_id", // phpcs:ignore WordPress.DB
					Pixelpup_Sizes::META
				)
			);
			foreach ( $rows as $row ) {
				if ( isset( $map[ (int) $row->tt ] ) ) {
					$out[ $map[ (int) $row->tt ] ] = (int) $row->bytes;
				}
			}
		}
		set_transient( 'pixelpup_sizes', $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Drops the cached folder weights.
	 */
	public static function forget_sizes() {
		delete_transient( 'pixelpup_sizes' );
	}

	/**
	 * Term taxonomy IDs of every folder.
	 *
	 * @return int[]
	 */
	public static function all_tt_ids() {
		return array_keys( self::tt_to_term() );
	}

	/**
	 * Map term_taxonomy_id => term_id for every folder.
	 *
	 * @return array<int,int>
	 */
	private static function tt_to_term() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id AS tt, term_id AS t FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", Pixelpup_Taxonomy::NAME ) );
		$map  = array();
		foreach ( $rows as $r ) {
			$map[ (int) $r->tt ] = (int) $r->t;
		}
		return $map;
	}
}
