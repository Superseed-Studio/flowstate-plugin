<?php
/**
 * Validates tokens issued by the Form Tester runner.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Token checks shared by the test context and the REST API.
 */
final class FormTester_Auth {

	const HEADER = 'HTTP_X_FORMTESTER_SIGNATURE';

	const SCOPE_TEST = 'test';
	const SCOPE_API  = 'api';

	/**
	 * Longest token lifetime accepted, in seconds.
	 */
	const MAX_LIFETIME = 3600;

	/**
	 * Raw token from the request header, without a "Bearer " prefix.
	 */
	public static function header_token(): string {
		if ( empty( $_SERVER[ self::HEADER ] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified cryptographically.
		$token = trim( wp_unslash( (string) $_SERVER[ self::HEADER ] ) );
		if ( 0 === stripos( $token, 'Bearer ' ) ) {
			$token = trim( substr( $token, 7 ) );
		}
		return $token;
	}

	/**
	 * Normalizes a URL to host[:port]/path, lowercased host, no trailing slash.
	 *
	 * Must match normalizeSiteUrl() in the runner.
	 *
	 * @param string $url URL.
	 */
	public static function normalize_url( string $url ): string {
		$url = trim( $url );
		// Token audiences carry no scheme ("example.com/blog"); without one, PHP parses the host as a path.
		if ( '' !== $url && false === strpos( $url, '://' ) ) {
			$url = 'https://' . $url;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		$path = rtrim( $parts['path'] ?? '', '/' );
		return $host . $path;
	}

	/**
	 * The audience tokens for this site must carry.
	 */
	public static function site_audience(): string {
		/**
		 * Filters the site URL that tokens are bound to.
		 *
		 * @param string $url Defaults to home_url().
		 */
		return self::normalize_url( (string) apply_filters( 'formtester_site_url', home_url() ) );
	}

	/**
	 * Verifies a token for the given scope.
	 *
	 * @param string $token JWT.
	 * @param string $scope Required scope.
	 * @return array|WP_Error Claims on success.
	 */
	public static function verify( string $token, string $scope ) {
		$conn = FormTester_Settings::connection();
		if ( null === $conn ) {
			return new WP_Error( 'formtester_not_connected', 'Site is not connected.', array( 'status' => 403 ) );
		}

		$claims = FormTester_JWT::verify( $token, $conn['public_key'] );
		if ( is_wp_error( $claims ) ) {
			$claims->add_data( array( 'status' => 401 ) );
			return $claims;
		}

		$checks = array(
			'iss'   => 'formtester' === ( $claims['iss'] ?? '' ),
			'sub'   => hash_equals( $conn['site_id'], (string) ( $claims['sub'] ?? '' ) ),
			'aud'   => self::site_audience() === self::normalize_url( (string) ( $claims['aud'] ?? '' ) ),
			'scope' => $scope === ( $claims['scope'] ?? '' ),
			'jti'   => is_string( $claims['jti'] ?? null ) && '' !== $claims['jti'] && strlen( $claims['jti'] ) <= 128,
			'life'  => (int) $claims['exp'] <= time() + self::MAX_LIFETIME,
		);

		foreach ( $checks as $name => $ok ) {
			if ( ! $ok ) {
				$message = 'Token rejected (' . $name . ').';
				if ( 'aud' === $name ) {
					// Safe to reveal: only reached after the signature has been verified.
					$message = sprintf(
						'Token rejected (aud): it is for "%s" but this site identifies as "%s". Make the site URL in Form Tester match, or set the formtester_site_url filter.',
						self::normalize_url( (string) ( $claims['aud'] ?? '' ) ),
						self::site_audience()
					);
				}
				return new WP_Error( 'formtester_claim_' . $name, $message, array( 'status' => 401 ) );
			}
		}

		return $claims;
	}
}
