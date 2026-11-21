<?php
/**
 * Gravity Forms adapter.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gravity Forms stores entries; they are deleted when the test is cleaned up.
 */
class FormTester_Adapter_GravityForms extends FormTester_Adapter {

	/**
	 * Captcha-style field types whose validation is skipped.
	 */
	const CAPTCHA_TYPES = array( 'captcha', 'turnstile', 'hcaptcha', 'recaptcha', 'cleantalk' );

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'gravityforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( 'GFAPI' ) && class_exists( 'GFForms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		$forms = array();
		foreach ( (array) GFAPI::get_forms( true, false ) as $form ) {
			$id    = (string) $form['id'];
			$pages = 1;
			foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
				if ( is_object( $field ) && 'page' === $field->type ) {
					++$pages;
				}
			}
			$forms[] = array(
				'id'         => $id,
				'title'      => (string) $form['title'],
				'selector'   => '#gform_' . $id,
				'page_count' => $pages,
				'html_marker' => sprintf( 'id=["\']gform_%s["\']', $id ),
			);
		}
		return $forms;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$id    = self::rx( $form_id );
		$regex = '/\[gravityforms?\s[^\]]*\bid=["\']?' . $id . '\b|wp:gravityforms\/form\s+\{[^}]*"formId":"?' . $id . '\b/';
		return FormTester_Pages::find( 'gravityform', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_filter( 'gform_entry_is_spam', '__return_false', PHP_INT_MAX );
		add_filter( 'gform_field_validation', array( $this, 'skip_captcha_validation' ), PHP_INT_MAX, 4 );

		// Send notifications in-request so they are captured with the test context.
		add_filter( 'gform_is_asynchronous_notifications_enabled', '__return_false', PHP_INT_MAX );

		if ( FormTester_Context::disable_integrations() ) {
			// Skips every add-on feed: Mailchimp, HubSpot, Zapier, webhooks, user registration...
			add_filter( 'gform_addon_pre_process_feeds', '__return_empty_array', PHP_INT_MAX );
		}

		add_action( 'gform_after_submission', array( $this, 'on_submit' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Marks captcha fields valid.
	 *
	 * @param array    $result Validation result.
	 * @param mixed    $value  Value.
	 * @param array    $form   Form.
	 * @param GF_Field $field  Field.
	 */
	public function skip_captcha_validation( $result, $value, $form, $field ) {
		if ( is_object( $field ) && in_array( $field->type, self::CAPTCHA_TYPES, true ) ) {
			return array(
				'is_valid' => true,
				'message'  => '',
			);
		}
		return $result;
	}

	/**
	 * Records the entry.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public function on_submit( $entry, $form ): void {
		$fields = array();
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			if ( ! is_object( $field ) || in_array( $field->type, array_merge( self::CAPTCHA_TYPES, array( 'html', 'section', 'page' ) ), true ) ) {
				continue;
			}
			$label            = (string) ( $field->label ? $field->label : 'field_' . $field->id );
			$value            = method_exists( $field, 'get_value_export' ) ? $field->get_value_export( $entry, (string) $field->id, true ) : rgar( $entry, (string) $field->id );
			$fields[ $label ] = self::flatten( $value );
		}

		$this->record_submission(
			(string) $form['id'],
			array(
				'status'   => (string) rgar( $entry, 'status' ),
				'ok'       => 'spam' !== rgar( $entry, 'status' ),
				'entry_id' => (int) rgar( $entry, 'id' ),
				'fields'   => $fields,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function cleanup( array $events ): int {
		$removed = 0;
		foreach ( $events as $event ) {
			$entry_id = (int) ( $event['payload']['entry_id'] ?? 0 );
			if ( $entry_id > 0 && true === GFAPI::delete_entry( $entry_id ) ) {
				++$removed;
			}
		}
		return $removed;
	}
}
