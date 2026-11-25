<?php
/**
 * Self-updates. By default the FlowState Pro service tells the site what the newest release
 * is and where to download it, so nothing needs configuring on the site.
 *
 * Advanced: define FLOWSTATE_UPDATE_REPO ("owner/name") or FLOWSTATE_GITHUB_TOKEN in wp-config.php
 * to read GitHub releases directly instead. Releases are tagged "plugin-vX.Y.Z" and carry a
 * "flowstate.zip" asset (built by .github/workflows/release-plugin.yml). For a private
 * repository, define a read-only token:
 *
 *     define( 'FLOWSTATE_GITHUB_TOKEN', 'github_pat_...' );
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks WordPress's plugin update system.
 */
final class FlowState_Updater {

	const DEFAULT_REPO = 'Superseed-Studio/flowstate';
	const TAG_PREFIX   = 'plugin-v';
	const ASSET_NAME   = 'flowstate.zip';
	const SLUG         = 'flowstate';
	const CACHE_KEY    = 'flowstate_update_release';
	const CACHE_TTL    = 6 * HOUR_IN_SECONDS;
	const ERROR_TTL    = HOUR_IN_SECONDS;

	/**
	 * Registers hooks.
	 */
	public static function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download_package' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ), 10, 0 );
	}

	/**
	 * GitHub repository ("owner/name").
	 */
	public static function repo(): string {
		$repo = defined( 'FLOWSTATE_UPDATE_REPO' ) ? (string) FLOWSTATE_UPDATE_REPO : self::DEFAULT_REPO;
		/**
		 * Filters the GitHub repository updates are pulled from.
		 *
		 * @param string $repo "owner/name".
		 */
		return (string) apply_filters( 'flowstate_update_repo', $repo );
	}

	/**
	 * Whether updates come from the FlowState Pro service (the default) rather than GitHub directly.
	 */
	public static function uses_service(): bool {
		$direct = defined( 'FLOWSTATE_UPDATE_REPO' ) || defined( 'FLOWSTATE_GITHUB_TOKEN' );
		/**
		 * Filters whether updates come from the FlowState Pro service.
		 *
		 * @param bool $service True unless a repository or token is configured.
		 */
		return (bool) apply_filters( 'flowstate_updates_from_service', ! $direct );
	}

	/**
	 * Token for private repositories, if configured.
	 */
	private static function token(): string {
		return defined( 'FLOWSTATE_GITHUB_TOKEN' ) ? trim( (string) FLOWSTATE_GITHUB_TOKEN ) : '';
	}

	/**
	 * Whether a token is configured (for the settings screen).
	 */
	public static function has_token(): bool {
		return '' !== self::token();
	}

	/**
	 * Plugin basename, e.g. "flowstate/flowstate.php".
	 */
	private static function basename(): string {
		return plugin_basename( FLOWSTATE_FILE );
	}

	/**
	 * Headers for GitHub API calls.
	 *
	 * @param string $accept Accept header.
	 */
	private static function headers( string $accept = 'application/vnd.github+json' ): array {
		$headers = array(
			'Accept'               => $accept,
			'User-Agent'           => 'FlowState-Updater/' . FLOWSTATE_VERSION,
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		if ( self::has_token() ) {
			$headers['Authorization'] = 'Bearer ' . self::token();
		}
		return $headers;
	}

	/**
	 * Latest published plugin release, cached.
	 *
	 * @param bool $force Skip the cache.
	 * @return array{version:string,tag:string,url:string,notes:string,published:string,asset_api:string,asset_size:int}|WP_Error
	 */
	public static function latest_release( bool $force = false ) {
		$cached = $force ? false : get_site_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return isset( $cached['error'] ) ? new WP_Error( 'flowstate_update', $cached['error'] ) : $cached;
		}

		$release = self::fetch_release();
		if ( is_wp_error( $release ) ) {
			set_site_transient( self::CACHE_KEY, array( 'error' => $release->get_error_message() ), self::ERROR_TTL );
			return $release;
		}

		set_site_transient( self::CACHE_KEY, $release, self::CACHE_TTL );
		return $release;
	}

	/**
	 * Queries GitHub for the newest non-draft, non-prerelease plugin release.
	 *
	 * @return array|WP_Error
	 */
	private static function fetch_release() {
		if ( self::uses_service() ) {
			return self::fetch_service_release();
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::repo() . '/releases?per_page=30',
			array(
				'headers' => self::headers(),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$hint = ( 404 === $code || 401 === $code ) && ! self::has_token()
				? ' The repository is private: define FLOWSTATE_GITHUB_TOKEN in wp-config.php.'
				: '';
			return new WP_Error( 'flowstate_update', sprintf( 'GitHub returned HTTP %d.%s', $code, $hint ) );
		}

		$releases = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $releases ) ) {
			return new WP_Error( 'flowstate_update', 'GitHub returned an unreadable response.' );
		}

		foreach ( $releases as $release ) {
			$tag = (string) ( $release['tag_name'] ?? '' );
			if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) || 0 !== strpos( $tag, self::TAG_PREFIX ) ) {
				continue;
			}
			foreach ( (array) ( $release['assets'] ?? array() ) as $asset ) {
				if ( self::ASSET_NAME === ( $asset['name'] ?? '' ) ) {
					return array(
						'version'    => substr( $tag, strlen( self::TAG_PREFIX ) ),
						'tag'        => $tag,
						'url'        => (string) ( $release['html_url'] ?? '' ),
						'notes'      => (string) ( $release['body'] ?? '' ),
						'published'  => (string) ( $release['published_at'] ?? '' ),
						'asset_api'  => (string) ( $asset['url'] ?? '' ),
						'asset_size' => (int) ( $asset['size'] ?? 0 ),
					);
				}
			}
		}

		return new WP_Error( 'flowstate_update', 'No published plugin release found.' );
	}

	/**
	 * Asks the FlowState Pro service for the newest release.
	 *
	 * @return array|WP_Error
	 */
	private static function fetch_service_release() {
		$response = wp_remote_get(
			FlowState_Settings::service_url() . '/api/plugin/latest',
			array(
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'FlowState-Updater/' . FLOWSTATE_VERSION,
				),
				'timeout' => 15,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $data ) || empty( $data['version'] ) || empty( $data['download'] ) ) {
			$why = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : sprintf( 'HTTP %d', $code );
			return new WP_Error( 'flowstate_update', 'The FlowState service could not provide update information: ' . $why );
		}
		// Only follow a download address on the service itself.
		if ( 0 !== strpos( (string) $data['download'], FlowState_Settings::service_url() . '/' ) ) {
			return new WP_Error( 'flowstate_update', 'The FlowState service returned an unexpected download address.' );
		}

		return array(
			'version'    => (string) $data['version'],
			'tag'        => self::TAG_PREFIX . $data['version'],
			'url'        => (string) ( $data['homepage'] ?? '' ),
			'notes'      => (string) ( $data['notes'] ?? '' ),
			'published'  => (string) ( $data['published'] ?? '' ),
			'asset_api'  => (string) $data['download'],
			'asset_size' => (int) ( $data['size'] ?? 0 ),
		);
	}

	/**
	 * Adds our update to WordPress's update list when a newer release exists.
	 *
	 * @param object $transient update_plugins transient.
	 */
	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		$release = self::latest_release();
		if ( is_wp_error( $release ) ) {
			return $transient;
		}

		$item = (object) array(
			'id'           => self::repo(),
			'slug'         => self::SLUG,
			'plugin'       => self::basename(),
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['asset_api'],
			'requires_php' => '8.0',
		);

		if ( version_compare( $release['version'], FLOWSTATE_VERSION, '>' ) ) {
			$transient->response[ self::basename() ] = $item;
		} else {
			$transient->no_update[ self::basename() ] = $item;
		}

		return $transient;
	}

	/**
	 * Supplies the "View details" popup.
	 *
	 * @param false|object|array $result Result.
	 * @param string             $action API action.
	 * @param object             $args   Arguments.
	 */
	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = self::latest_release();
		if ( is_wp_error( $release ) ) {
			return $result;
		}

		return (object) array(
			'name'          => 'FlowState',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => 'FlowState',
			'homepage'      => $release['url'],
			'requires_php'  => '8.0',
			'last_updated'  => $release['published'],
			'download_link' => $release['asset_api'],
			'sections'      => array(
				'changelog' => '<pre>' . esc_html( $release['notes'] ) . '</pre>',
			),
		);
	}

	/**
	 * Downloads our package. GitHub answers asset requests with a redirect to
	 * signed storage that rejects the Authorization header, so the token is
	 * sent only to GitHub and the redirect is followed without it.
	 *
	 * @param false|string|WP_Error $reply    Short-circuit value.
	 * @param string                $package  Package URL.
	 * @param WP_Upgrader           $upgrader Upgrader.
	 * @return false|string|WP_Error Local file path, or $reply to let WordPress handle it.
	 */
	public static function download_package( $reply, $package, $upgrader ) {
		$prefix = 'https://api.github.com/repos/' . self::repo() . '/releases/assets/';
		if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, $prefix ) ) {
			return $reply;
		}

		if ( isset( $upgrader->skin ) && method_exists( $upgrader->skin, 'feedback' ) ) {
			$upgrader->skin->feedback( 'downloading_package', $package );
		}

		$response = wp_remote_get(
			$package,
			array(
				'headers'     => self::headers( 'application/octet-stream' ),
				'redirection' => 0,
				'timeout'     => 30,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$location = (string) wp_remote_retrieve_header( $response, 'location' );

		$file = wp_tempnam( self::ASSET_NAME );
		if ( ! $file ) {
			return new WP_Error( 'flowstate_update', 'Could not create a temporary file.' );
		}

		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) && '' !== $location ) {
			$download = wp_remote_get(
				$location,
				array(
					'timeout'  => 300,
					'stream'   => true,
					'filename' => $file,
				)
			);
		} elseif ( 200 === $code ) {
			// Served directly: write the body we already have.
			file_put_contents( $file, wp_remote_retrieve_body( $response ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temp file.
			return $file;
		} else {
			wp_delete_file( $file );
			return new WP_Error( 'flowstate_update', sprintf( 'GitHub refused the download (HTTP %d). Check FLOWSTATE_GITHUB_TOKEN.', $code ) );
		}

		if ( is_wp_error( $download ) || 200 !== (int) wp_remote_retrieve_response_code( $download ) ) {
			wp_delete_file( $file );
			return is_wp_error( $download ) ? $download : new WP_Error( 'flowstate_update', 'Downloading the update failed.' );
		}

		return $file;
	}

	/**
	 * Forgets the cached release (after an update, or on "Check for updates").
	 */
	public static function clear_cache(): void {
		delete_site_transient( self::CACHE_KEY );
	}
}
