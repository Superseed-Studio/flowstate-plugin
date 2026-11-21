<?php
/**
 * Captures or redirects outgoing mail during tests.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * In "capture" mode mail is recorded and never sent. In "redirect" mode it is
 * sent only to the test inbox, with Cc/Bcc stripped.
 */
final class FormTester_Mail {

	const BODY_LIMIT = 20000;

	/**
	 * Messages already logged in this request, by fingerprint.
	 *
	 * @var array<string,bool>
	 */
	private static $logged = array();

	/**
	 * Hooks mail filters.
	 */
	public static function init(): void {
		add_filter( 'wp_mail', array( __CLASS__, 'filter_wp_mail' ), PHP_INT_MAX );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'pre_wp_mail' ), PHP_INT_MAX, 2 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'mail_failed' ) );
	}

	/**
	 * Redirect mode: rewrites recipients to the test inbox.
	 *
	 * @param array $atts wp_mail() arguments.
	 */
	public static function filter_wp_mail( $atts ) {
		if ( ! is_array( $atts ) || ! FormTester_Context::is_test() || FormTester_Settings::MAIL_REDIRECT !== FormTester_Context::mail_mode() ) {
			return $atts;
		}

		$inbox = FormTester_Context::inbox();
		if ( ! is_email( $inbox ) ) {
			// Misconfigured inbox: fall back to capture rather than mailing real people.
			return $atts;
		}

		self::record( $atts, FormTester_Settings::MAIL_REDIRECT, $inbox );

		$atts['to']      = $inbox;
		$atts['headers'] = self::strip_copy_headers( $atts['headers'] ?? array() );
		return $atts;
	}

	/**
	 * Capture mode (and redirect fallback): records the mail and short-circuits sending.
	 *
	 * @param null|bool $short_circuit Existing value.
	 * @param array     $atts          wp_mail() arguments.
	 */
	public static function pre_wp_mail( $short_circuit, $atts ) {
		if ( null !== $short_circuit || ! FormTester_Context::is_test() ) {
			return $short_circuit;
		}

		if ( FormTester_Settings::MAIL_REDIRECT === FormTester_Context::mail_mode() ) {
			$inbox = FormTester_Context::inbox();
			if ( is_email( $inbox ) ) {
				return $short_circuit; // Already rewritten in filter_wp_mail(); let it send.
			}
		}

		self::record( (array) $atts, FormTester_Settings::MAIL_CAPTURE, '' );
		return true;
	}

	/**
	 * Records send failures.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function mail_failed( $error ): void {
		if ( ! FormTester_Context::is_test() || ! is_wp_error( $error ) ) {
			return;
		}
		$data = $error->get_error_data();
		FormTester_Store::record(
			FormTester_Store::TYPE_MAIL_FAIL,
			'mail',
			array(
				'message' => $error->get_error_message(),
				'subject' => is_array( $data ) ? (string) ( $data['subject'] ?? '' ) : '',
			)
		);
	}

	/**
	 * Stores a mail event.
	 *
	 * @param array  $atts  wp_mail() arguments.
	 * @param string $mode  Mail mode.
	 * @param string $inbox Redirect address, if any.
	 */
	private static function record( array $atts, string $mode, string $inbox ): void {
		$to = $atts['to'] ?? array();
		if ( is_string( $to ) ) {
			$to = array_map( 'trim', explode( ',', $to ) );
		}

		$headers = $atts['headers'] ?? array();
		if ( is_string( $headers ) ) {
			$headers = preg_split( "/\r\n|\n/", $headers );
		}

		$attachments = array_map( 'basename', array_filter( (array) ( $atts['attachments'] ?? array() ), 'is_string' ) );
		$to          = array_values( array_filter( array_map( 'strval', (array) $to ) ) );

		// Some mail plugins (e.g. Postmark) run the wp_mail filter several times for one
		// message. Already rewritten to the inbox means a later pass of a logged message.
		if ( '' !== $inbox && array( strtolower( $inbox ) ) === array_map( 'strtolower', $to ) ) {
			return;
		}
		$fingerprint = md5( wp_json_encode( array( $mode, $to, (string) ( $atts['subject'] ?? '' ), (string) ( $atts['message'] ?? '' ) ) ) );
		if ( isset( self::$logged[ $fingerprint ] ) ) {
			return;
		}
		self::$logged[ $fingerprint ] = true;

		FormTester_Store::record(
			FormTester_Store::TYPE_EMAIL,
			'mail',
			array(
				'mode'        => $mode,
				'to'          => $to,
				'redirect_to' => $inbox,
				'subject'     => (string) ( $atts['subject'] ?? '' ),
				'headers'     => array_values( array_filter( array_map( 'strval', (array) $headers ) ) ),
				'body'        => substr( (string) ( $atts['message'] ?? '' ), 0, self::BODY_LIMIT ),
				'attachments' => array_values( $attachments ),
			)
		);
	}

	/**
	 * Removes Cc and Bcc headers.
	 *
	 * @param string|array $headers Headers.
	 * @return array
	 */
	private static function strip_copy_headers( $headers ): array {
		if ( is_string( $headers ) ) {
			$headers = preg_split( "/\r\n|\n/", $headers );
		}
		return array_values(
			array_filter(
				(array) $headers,
				static function ( $line ) {
					return is_string( $line ) && ! preg_match( '/^\s*b?cc\s*:/i', $line );
				}
			)
		);
	}
}
