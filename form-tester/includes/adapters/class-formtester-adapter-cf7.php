<?php
/**
 * Contact Form 7 adapter.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Contact Form 7 does not store entries itself; Flamingo storage is skipped during tests.
 */
class FormTester_Adapter_CF7 extends FormTester_Adapter {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'cf7';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'WPCF7_VERSION' ) && class_exists( 'WPCF7_ContactForm' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		$forms = array();
		foreach ( WPCF7_ContactForm::find( array( 'posts_per_page' => -1 ) ) as $form ) {
			$id      = (string) $form->id();
			$forms[] = array(
				'id'       => $id,
				'title'    => (string) $form->title(),
				'selector'   => sprintf( 'div.wpcf7[id^="wpcf7-f%s-"] form', $id ),
				'page_count' => 1,
				'html_marker' => sprintf( 'id=["\']wpcf7-f%s-', $id ),
			);
		}
		return $forms;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$ids  = array( self::rx( $form_id ) );
		$form = WPCF7_ContactForm::get_instance( (int) $form_id );
		if ( $form && method_exists( $form, 'hash' ) ) {
			$ids[] = self::rx( substr( (string) $form->hash(), 0, 7 ) );
		}
		$alt   = implode( '|', $ids );
		$regex = '/\[contact-form-7[^\]]*\bid=["\']?(?:' . $alt . ')\b|wp:contact-form-7\/contact-form-selector\s+\{[^}]*"id":' . self::rx( $form_id ) . '\b/';
		return FormTester_Pages::find( 'contact-form-7', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		// Spam checks (reCAPTCHA, Turnstile, Akismet, disallowed words) all go through these.
		add_filter( 'wpcf7_skip_spam_check', '__return_true', PHP_INT_MAX );
		add_filter( 'wpcf7_spam', '__return_false', PHP_INT_MAX );
		add_filter( 'wpcf7_submission_has_disallowed_words', '__return_false', PHP_INT_MAX );

		// Keep test submissions out of Flamingo.
		add_filter( 'wpcf7_flamingo_submit_if', '__return_empty_array', PHP_INT_MAX );

		add_action( 'wpcf7_submit', array( $this, 'on_submit' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Records the submission and its outcome.
	 *
	 * @param WPCF7_ContactForm $form   Form.
	 * @param array             $result Result with "status" (mail_sent, mail_failed, validation_failed, spam, aborted).
	 */
	public function on_submit( $form, $result ): void {
		$fields     = array();
		$submission = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;

		if ( $submission ) {
			foreach ( (array) $submission->get_posted_data() as $name => $value ) {
				if ( 0 === strpos( (string) $name, '_' ) ) {
					continue;
				}
				$fields[ $name ] = self::flatten( $value );
			}
		}

		$invalid = array();
		foreach ( (array) ( $result['invalid_fields'] ?? array() ) as $name => $info ) {
			$invalid[ $name ] = is_array( $info ) ? (string) ( $info['reason'] ?? '' ) : '';
		}

		$this->record_submission(
			(string) $form->id(),
			array(
				'status'         => (string) ( $result['status'] ?? '' ),
				'ok'             => 'mail_sent' === ( $result['status'] ?? '' ),
				'message'        => (string) ( $result['message'] ?? '' ),
				'invalid_fields' => $invalid,
				'fields'         => $fields,
			)
		);
	}
}
