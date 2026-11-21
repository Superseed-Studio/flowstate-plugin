<?php
/**
 * Finds published pages that embed a given form.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scans post content and page-builder data (Elementor, Bricks, Beaver Builder,
 * Breakdance, Oxygen) for a form's shortcode or block. Forms placed inside a
 * builder template or reusable block are traced to the pages using it; forms in
 * a site-wide header or footer template resolve to the home page.
 */
final class FormTester_Pages {

	/**
	 * Builder meta keys that hold page layouts.
	 */
	const BUILDER_META_KEYS = array(
		'_elementor_data',
		'_bricks_page_content_2',
		'_bricks_page_header_2',
		'_bricks_page_footer_2',
		'_fl_builder_data',
		'_breakdance_data',
		'ct_builder_shortcodes',
		'_ct_builder_json',
	);

	/**
	 * Post types that hold reusable templates rather than pages.
	 */
	const TEMPLATE_TYPES = array(
		'wp_block',
		'bricks_template',
		'elementor_library',
		'fl-builder-template',
		'breakdance_template',
		'ct_template',
	);

	/**
	 * Builder meta keys that mark a template as a site-wide header or footer.
	 */
	const SITEWIDE_TYPE_KEYS = array( '_bricks_template_type', '_elementor_template_type' );

	/**
	 * Most candidate rows inspected per lookup.
	 */
	const ROW_LIMIT = 100;

	/**
	 * Published pages that embed something matching $regex.
	 *
	 * @param string $needle Cheap SQL LIKE prefilter.
	 * @param string $regex  PCRE pattern confirming the embed.
	 * @param int    $limit  Max results.
	 * @return array<int,array{id:int,title:string,url:string}>
	 */
	public static function find( string $needle, string $regex, int $limit = 3 ): array {
		$found = array();

		foreach ( self::candidates( $needle, true ) as $row ) {
			if ( ! self::matches( $regex, $row->content ) ) {
				continue;
			}
			if ( in_array( $row->post_type, self::TEMPLATE_TYPES, true ) ) {
				foreach ( self::pages_using_template( (int) $row->ID ) as $page ) {
					$found[ $page['url'] ] = $page;
				}
			} else {
				$page                  = self::page( (int) $row->ID );
				$found[ $page['url'] ] = $page;
			}
			if ( count( $found ) >= $limit ) {
				break;
			}
		}

		return array_slice( array_values( $found ), 0, $limit );
	}

	/**
	 * Published posts (content or builder meta) containing $needle, pages first.
	 *
	 * @param string $needle           LIKE prefilter.
	 * @param bool   $include_templates Also return template posts.
	 * @return object[] Rows with ID, post_type, content.
	 */
	private static function candidates( string $needle, bool $include_templates ): array {
		global $wpdb;

		$types = array_values( get_post_types( array( 'public' => true ) ) );
		if ( $include_templates ) {
			$types = array_merge( $types, self::TEMPLATE_TYPES );
		}
		$types = array_values( array_unique( array_diff( $types, array( 'attachment' ) ) ) );
		if ( empty( $types ) ) {
			return array();
		}

		$like       = '%' . $wpdb->esc_like( $needle ) . '%';
		$type_in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$meta_in    = implode( ',', array_fill( 0, count( self::BUILDER_META_KEYS ), '%s' ) );
		$order      = "ORDER BY p.post_type = 'page' DESC, p.ID ASC";
		$row_limit  = self::ROW_LIMIT;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built above.
		$content = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_type, p.post_content AS content FROM {$wpdb->posts} p
				 WHERE p.post_status = 'publish' AND p.post_content LIKE %s AND p.post_type IN ({$type_in}) {$order} LIMIT {$row_limit}",
				array_merge( array( $like ), $types )
			)
		);

		$meta = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_type, pm.meta_value AS content FROM {$wpdb->postmeta} pm
				 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE p.post_status = 'publish' AND pm.meta_key IN ({$meta_in}) AND pm.meta_value LIKE %s AND p.post_type IN ({$type_in}) {$order} LIMIT {$row_limit}",
				array_merge( self::BUILDER_META_KEYS, array( $like ), $types )
			)
		);
		// phpcs:enable

		return array_merge( (array) $content, (array) $meta );
	}

	/**
	 * Matches raw text and its unescaped form (builder JSON stores id=\"2\").
	 *
	 * @param string $regex   Pattern.
	 * @param string $content Text.
	 */
	private static function matches( string $regex, string $content ): bool {
		return (bool) preg_match( $regex, $content ) || ( false !== strpos( $content, '\\' ) && preg_match( $regex, stripslashes( $content ) ) );
	}

	/**
	 * Pages that include a template or reusable block, or the home page when
	 * the template is a site-wide header/footer.
	 *
	 * @param int $template_id Template post ID.
	 * @return array<int,array{id:int,title:string,url:string}>
	 */
	private static function pages_using_template( int $template_id ): array {
		foreach ( self::SITEWIDE_TYPE_KEYS as $key ) {
			if ( in_array( get_post_meta( $template_id, $key, true ), array( 'header', 'footer' ), true ) ) {
				return array( self::home() );
			}
		}

		$id    = preg_quote( (string) $template_id, '/' );
		$regex = '/\[(?:bricks_template|elementor-template|fl_builder_insert_layout)[^\]]*\bid=\\\\?["\']?' . $id . '\b'
			. '|"ref":' . $id . '\b'
			. '|"template_id":"?' . $id . '\b'
			. '|s:8:"template";(?:i:' . $id . ';|s:\d+:"' . $id . '")/';

		$pages = array();
		foreach ( self::candidates( (string) $template_id, false ) as $row ) {
			if ( self::matches( $regex, $row->content ) ) {
				$page                  = self::page( (int) $row->ID );
				$pages[ $page['url'] ] = $page;
			}
		}
		return array_values( $pages );
	}

	/**
	 * Page summary.
	 *
	 * @param int $id Post ID.
	 */
	private static function page( int $id ): array {
		return array(
			'id'    => $id,
			'title' => (string) get_the_title( $id ),
			'url'   => (string) get_permalink( $id ),
		);
	}

	/**
	 * Home page summary.
	 */
	private static function home(): array {
		return array(
			'id'    => (int) get_option( 'page_on_front' ),
			'title' => 'Home',
			'url'   => home_url( '/' ),
		);
	}

	/**
	 * Public URLs the runner can scan when a form's page can't be found from
	 * the database (widgets, theme files, custom shortcodes, unknown builders).
	 *
	 * @param int $limit Max URLs.
	 * @return string[]
	 */
	public static function site_urls( int $limit = 300 ): array {
		$urls  = array( home_url( '/' ) );
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		usort(
			$types,
			static function ( $a, $b ) {
				return ( 'page' === $b ) <=> ( 'page' === $a ); // Pages first.
			}
		);

		foreach ( $types as $type ) {
			$ids = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => $limit,
					'fields'         => 'ids',
					'orderby'        => 'menu_order date',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);
			foreach ( $ids as $id ) {
				$urls[] = (string) get_permalink( $id );
				if ( count( $urls ) >= $limit ) {
					break 2;
				}
			}
		}

		return array_values( array_unique( array_filter( $urls ) ) );
	}
}
