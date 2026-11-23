<?php
/**
 * Plugin settings and connection key handling.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes plugin options.
 */
final class FlowState_Settings {

	const OPT_CONNECTION           = 'flowstate_connection';
	const OPT_MAIL_MODE            = 'flowstate_mail_mode';
	const OPT_INBOX                = 'flowstate_inbox';
	const OPT_DISABLE_INTEGRATIONS = 'flowstate_disable_integrations';

	const TRANSIENT_CONNECT_STATE = 'flowstate_connect_state';
	const TRANSIENT_CONNECT_ERROR = 'flowstate_connect_error';
	const TRANSIENT_ACTIVATED     = 'flowstate_activated';

	/**
	 * Where the hosted service lives. Override with the FLOWSTATE_SERVICE_URL constant
	 * (wp-config.php) or the flowstate_service_url filter, e.g. for a local dev service.
	 */
	public static function service_url(): string {
		$url = defined( 'FLOWSTATE_SERVICE_URL' ) ? (string) FLOWSTATE_SERVICE_URL : 'https://connect.flowstatepro.app';
		$url = (string) apply_filters( 'flowstate_service_url', $url );
		return untrailingslashit( self::is_http_url( $url ) ? $url : 'https://connect.flowstatepro.app' );
	}

	/**
	 * Mail is recorded and never sent.
	 */
	const MAIL_CAPTURE = 'capture';

	/**
	 * Mail is sent to the test inbox instead of the real recipients.
	 */
	const MAIL_REDIRECT = 'redirect';

	/**
	 * Stored connection, or null when not connected.
	 *
	 * @return array{site_id:string,public_key:string,api_base:string,connected_at:int}|null
	 */
	public static function connection(): ?array {
		$conn = get_option( self::OPT_CONNECTION );
		if ( ! is_array( $conn ) || empty( $conn['site_id'] ) || empty( $conn['public_key'] ) ) {
			return null;
		}
		return $conn;
	}

	/**
	 * Parses and stores a connection key produced by the runner.
	 *
	 * @param string $key Base64url-encoded JSON connection key.
	 * @return true|WP_Error
	 */
	public static function connect( string $key ) {
		$json = FlowState_JWT::b64url_decode( trim( $key ) );
		$data = false === $json ? null : json_decode( $json, true );

		if ( ! is_array( $data ) || 1 !== ( $data['v'] ?? null ) ) {
			return new WP_Error( 'flowstate_bad_key', __( 'That connection key is not valid.', 'flowstate' ) );
		}

		$site_id    = (string) ( $data['siteId'] ?? '' );
		$public_key = (string) ( $data['publicKey'] ?? '' );
		$api_base   = (string) ( $data['apiBase'] ?? '' );

		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $site_id ) || false === openssl_pkey_get_public( $public_key ) ) {
			return new WP_Error( 'flowstate_bad_key', __( 'That connection key is not valid.', 'flowstate' ) );
		}

		$feed_key = (string) ( $data['feedKey'] ?? '' );
		update_option(
			self::OPT_CONNECTION,
			array(
				'site_id'      => $site_id,
				'public_key'   => $public_key,
				'api_base'     => esc_url_raw( $api_base ),
				'feed_key'     => preg_match( '/^[a-f0-9]{64}$/', $feed_key ) ? $feed_key : '',
				'connected_at' => time(),
			),
			false
		);
		delete_transient( 'flowstate_feed' );

		return true;
	}

	/**
	 * Updates where the service lives (from a verified token), e.g. after the
	 * service moved from a local runner to its hosted URL.
	 *
	 * @param string $api_base Service base URL.
	 */
	public static function update_api_base( string $api_base ): void {
		$conn = self::connection();
		if ( ! $conn || ! self::is_http_url( $api_base ) || $conn['api_base'] === $api_base ) {
			return;
		}
		$conn['api_base'] = esc_url_raw( $api_base );
		update_option( self::OPT_CONNECTION, $conn, false );
	}

	/**
	 * Whether a string is an absolute http(s) URL.
	 *
	 * @param string $url URL.
	 */
	public static function is_http_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		return is_array( $parts ) && in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) && ! empty( $parts['host'] );
	}

	/**
	 * Removes the stored connection.
	 */
	public static function disconnect(): void {
		delete_option( self::OPT_CONNECTION );
	}

	/**
	 * Current mail handling mode.
	 */
	public static function mail_mode(): string {
		$mode = get_option( self::OPT_MAIL_MODE, self::MAIL_CAPTURE );
		return self::MAIL_REDIRECT === $mode ? self::MAIL_REDIRECT : self::MAIL_CAPTURE;
	}

	/**
	 * Test inbox address template; "{test_id}" is replaced per test.
	 */
	public static function inbox(): string {
		return (string) get_option( self::OPT_INBOX, '' );
	}

	/**
	 * Whether third-party integrations (CRM, webhooks, feeds) are suppressed during tests.
	 */
	public static function disable_integrations(): bool {
		return (bool) get_option( self::OPT_DISABLE_INTEGRATIONS, true );
	}
}
