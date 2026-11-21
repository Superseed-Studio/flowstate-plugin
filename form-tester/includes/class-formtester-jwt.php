<?php
/**
 * Minimal RS256 JWT verification (no external dependencies).
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Verifies RS256-signed JSON Web Tokens with the OpenSSL extension.
 */
final class FormTester_JWT {

	/**
	 * Allowed clock skew, in seconds.
	 */
	const LEEWAY = 30;

	/**
	 * Decodes base64url without padding.
	 *
	 * @param string $data Encoded data.
	 * @return string|false
	 */
	public static function b64url_decode( string $data ) {
		$remainder = strlen( $data ) % 4;
		if ( $remainder ) {
			$data .= str_repeat( '=', 4 - $remainder );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- JWT decoding.
		return base64_decode( strtr( $data, '-_', '+/' ), true );
	}

	/**
	 * Verifies a token's signature and time claims.
	 *
	 * @param string $jwt        Compact JWT.
	 * @param string $public_key PEM-encoded RSA public key.
	 * @return array|WP_Error Claims on success.
	 */
	public static function verify( string $jwt, string $public_key ) {
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) ) {
			return new WP_Error( 'formtester_jwt_malformed', 'Malformed token.' );
		}

		list( $h64, $p64, $s64 ) = $parts;

		$header    = json_decode( (string) self::b64url_decode( $h64 ), true );
		$claims    = json_decode( (string) self::b64url_decode( $p64 ), true );
		$signature = self::b64url_decode( $s64 );

		if ( ! is_array( $header ) || ! is_array( $claims ) || false === $signature ) {
			return new WP_Error( 'formtester_jwt_malformed', 'Malformed token.' );
		}

		if ( 'RS256' !== ( $header['alg'] ?? '' ) ) {
			return new WP_Error( 'formtester_jwt_alg', 'Unsupported token algorithm.' );
		}

		$key = openssl_pkey_get_public( $public_key );
		if ( false === $key ) {
			return new WP_Error( 'formtester_jwt_key', 'Invalid public key.' );
		}

		if ( 1 !== openssl_verify( $h64 . '.' . $p64, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return new WP_Error( 'formtester_jwt_signature', 'Invalid token signature.' );
		}

		$now = time();

		if ( ! isset( $claims['exp'] ) || ! is_numeric( $claims['exp'] ) || (int) $claims['exp'] + self::LEEWAY < $now ) {
			return new WP_Error( 'formtester_jwt_expired', 'Token expired.' );
		}

		foreach ( array( 'nbf', 'iat' ) as $claim ) {
			if ( isset( $claims[ $claim ] ) && (int) $claims[ $claim ] - self::LEEWAY > $now ) {
				return new WP_Error( 'formtester_jwt_early', 'Token not yet valid.' );
			}
		}

		return $claims;
	}
}
