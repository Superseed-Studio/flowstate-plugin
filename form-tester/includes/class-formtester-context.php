<?php
/**
 * Detects whether the current request belongs to a signed test run.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-request test context. A request is a test only when it carries a valid
 * test-scope token; query strings and cookies are never trusted on their own.
 */
final class FormTester_Context {

	/**
	 * Whether detection has run.
	 *
	 * @var bool
	 */
	private static $resolved = false;

	/**
	 * Verified claims, or null.
	 *
	 * @var array|null
	 */
	private static $claims = null;

	/**
	 * Verified test claims for this request, or null.
	 */
	public static function claims(): ?array {
		if ( self::$resolved ) {
			return self::$claims;
		}
		self::$resolved = true;

		$token = FormTester_Auth::header_token();
		if ( '' === $token ) {
			return null;
		}

		$claims = FormTester_Auth::verify( $token, FormTester_Auth::SCOPE_TEST );
		if ( is_wp_error( $claims ) || ! FormTester_Store::is_uuid( (string) ( $claims['test_id'] ?? '' ) ) ) {
			return null;
		}

		self::$claims = $claims;
		return self::$claims;
	}

	/**
	 * Whether this request is part of a verified test.
	 */
	public static function is_test(): bool {
		return null !== self::claims();
	}

	/**
	 * Current test ID, or an empty string.
	 */
	public static function test_id(): string {
		$claims = self::claims();
		return $claims ? (string) $claims['test_id'] : '';
	}

	/**
	 * Current test type (e.g. "form", "checkout"), or an empty string.
	 */
	public static function test_type(): string {
		$claims = self::claims();
		return $claims ? (string) ( $claims['test_type'] ?? '' ) : '';
	}

	/**
	 * Whether third-party integrations should be suppressed for this test.
	 * The token can override the site setting.
	 */
	public static function disable_integrations(): bool {
		$claims = self::claims();
		if ( $claims && isset( $claims['opts']['disable_integrations'] ) ) {
			return (bool) $claims['opts']['disable_integrations'];
		}
		return FormTester_Settings::disable_integrations();
	}

	/**
	 * Resets cached detection (used by tests).
	 */
	public static function reset(): void {
		self::$resolved = false;
		self::$claims   = null;
	}
}
