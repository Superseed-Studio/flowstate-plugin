<?php
/**
 * Relaxes site-wide anti-spam plugins for verified test requests only.
 *
 * Form-plugin captchas are handled by each adapter; this covers standalone
 * plugins that protect many forms at once. WP Armour needs nothing: it checks a
 * value set by JavaScript, which the real test browser runs like any visitor.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Test-request hooks for Akismet, Simple Cloudflare Turnstile, hCaptcha for WP,
 * CleanTalk and OOPSpam.
 */
final class FormTester_Antispam {

	/**
	 * Registers hooks when the request is a verified test.
	 */
	public static function init(): void {
		if ( ! FormTester_Context::is_test() ) {
			return;
		}

		// Akismet: no key means no remote spam check.
		add_filter( 'akismet_get_api_key', '__return_empty_string', PHP_INT_MAX );

		// Simple Cloudflare Turnstile: treat the request as allowlisted.
		add_filter( 'cfturnstile_whitelisted', '__return_true', PHP_INT_MAX );

		// hCaptcha for WordPress: don't add or verify hCaptcha on this request.
		add_filter( 'hcap_activate', '__return_false', PHP_INT_MAX );

		// OOPSpam: a filtered score below 3 is ham.
		add_filter( 'oopspam_check_for_spam', array( __CLASS__, 'oopspam_ham' ), PHP_INT_MAX );

		// CleanTalk: its form integrations skip requests already marked as checked.
		$GLOBALS['cleantalk_executed'] = true; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- CleanTalk's own flag.
	}

	/**
	 * OOPSpam score for test submissions.
	 *
	 * @return int
	 */
	public static function oopspam_ham(): int {
		return 1;
	}
}
