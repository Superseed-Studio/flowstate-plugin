<?php
/**
 * Plugin settings and connection key handling.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes plugin options.
 */
final class FormTester_Settings {

	const OPT_CONNECTION           = 'formtester_connection';
	const OPT_MAIL_MODE            = 'formtester_mail_mode';
	const OPT_INBOX                = 'formtester_inbox';
	const OPT_DISABLE_INTEGRATIONS = 'formtester_disable_integrations';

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
		$json = FormTester_JWT::b64url_decode( trim( $key ) );
		$data = false === $json ? null : json_decode( $json, true );

		if ( ! is_array( $data ) || 1 !== ( $data['v'] ?? null ) ) {
			return new WP_Error( 'formtester_bad_key', __( 'That connection key is not valid.', 'form-tester' ) );
		}

		$site_id    = (string) ( $data['siteId'] ?? '' );
		$public_key = (string) ( $data['publicKey'] ?? '' );
		$api_base   = (string) ( $data['apiBase'] ?? '' );

		if ( ! preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $site_id ) || false === openssl_pkey_get_public( $public_key ) ) {
			return new WP_Error( 'formtester_bad_key', __( 'That connection key is not valid.', 'form-tester' ) );
		}

		update_option(
			self::OPT_CONNECTION,
			array(
				'site_id'      => $site_id,
				'public_key'   => $public_key,
				'api_base'     => esc_url_raw( $api_base ),
				'connected_at' => time(),
			),
			false
		);

		return true;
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
