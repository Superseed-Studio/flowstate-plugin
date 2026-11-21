<?php
/**
 * Finds published pages that embed a given form.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Content scanner for shortcodes and blocks.
 */
final class FormTester_Pages {

	/**
	 * Published posts whose content contains $needle and matches $regex.
	 *
	 * @param string $needle Cheap SQL LIKE prefilter.
	 * @param string $regex  PCRE pattern confirming the embed.
	 * @param int    $limit  Max results.
	 * @return array<int,array{id:int,title:string,url:string}>
	 */
	public static function find( string $needle, string $regex, int $limit = 3 ): array {
		global $wpdb;

		$types = array_values( get_post_types( array( 'public' => true ) ) );
		if ( empty( $types ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$args         = array_merge( array( '%' . $wpdb->esc_like( $needle ) . '%' ), $types );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE %s AND post_type IN ({$placeholders}) ORDER BY post_type = 'page' DESC, ID ASC LIMIT 50", $args ) );

		$found = array();
		foreach ( (array) $rows as $row ) {
			if ( ! preg_match( $regex, $row->post_content ) ) {
				continue;
			}
			$found[] = array(
				'id'    => (int) $row->ID,
				'title' => (string) $row->post_title,
				'url'   => (string) get_permalink( (int) $row->ID ),
			);
			if ( count( $found ) >= $limit ) {
				break;
			}
		}

		return $found;
	}
}
