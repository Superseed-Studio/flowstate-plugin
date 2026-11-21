<?php
/**
 * Ninja Forms adapter.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ninja Forms stores submissions as nf_sub posts; they are deleted on cleanup.
 * Forms render client-side inside #nf-form-{id}-cont.
 */
class FormTester_Adapter_NinjaForms extends FormTester_Adapter {

	/**
	 * Captcha-style field types removed during tests.
	 */
	const CAPTCHA_TYPES = array( 'recaptcha', 'recaptcha_v3', 'hcaptcha', 'turnstile', 'akismet' );

	/**
	 * Actions kept when integrations are disabled.
	 */
	const NATIVE_ACTIONS = array( 'email', 'save', 'successmessage', 'redirect' );

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'ninjaforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return function_exists( 'Ninja_Forms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		$forms = array();
		foreach ( (array) Ninja_Forms()->form()->get_forms() as $form ) {
			$id      = (int) $form->get_id();
			$forms[] = array(
				'id'          => (string) $id,
				'title'       => (string) $form->get_setting( 'title' ),
				'selector'    => '#nf-form-' . $id . '-cont',
				'page_count'  => 1, // Multi-part forms are a paid add-on; Next buttons are still followed.
				'html_marker' => sprintf( 'id=["\']nf-form-%d-cont["\']', $id ),
			);
		}
		return $forms;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$id    = self::rx( $form_id );
		$regex = '/\[ninja_forms?\s[^\]]*\bid=\\\\?["\']?' . $id . '\b|wp:ninja-forms\/form\s+\{[^}]*"formID":"?' . $id . '\b/';
		return FormTester_Pages::find( 'ninja', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_filter( 'ninja_forms_form_fields', array( $this, 'remove_captcha_fields' ), PHP_INT_MAX );
		add_filter( 'ninja_forms_action_recaptcha__verify_response', '__return_true', PHP_INT_MAX );
		if ( FormTester_Context::disable_integrations() ) {
			add_filter( 'ninja_forms_submission_actions', array( $this, 'native_actions_only' ), PHP_INT_MAX );
		}
		add_action( 'ninja_forms_after_submission', array( $this, 'on_submit' ), PHP_INT_MAX );
	}

	/**
	 * Field type of a field model or array.
	 *
	 * @param mixed $field Field.
	 */
	private static function field_type( $field ): string {
		if ( is_object( $field ) && method_exists( $field, 'get_setting' ) ) {
			return (string) $field->get_setting( 'type' );
		}
		return is_array( $field ) ? (string) ( $field['type'] ?? $field['settings']['type'] ?? '' ) : '';
	}

	/**
	 * Drops captcha fields before render and processing.
	 *
	 * @param array $fields Fields.
	 */
	public function remove_captcha_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		return array_filter(
			$fields,
			static function ( $field ) {
				return ! in_array( self::field_type( $field ), self::CAPTCHA_TYPES, true );
			}
		);
	}

	/**
	 * Deactivates non-native actions (CRM, newsletter, webhooks).
	 *
	 * @param array $actions Form actions.
	 */
	public function native_actions_only( $actions ) {
		foreach ( (array) $actions as $key => $action ) {
			$type = (string) ( $action['settings']['type'] ?? '' );
			if ( '' !== $type && ! in_array( $type, self::NATIVE_ACTIONS, true ) ) {
				$actions[ $key ]['settings']['active'] = 0;
			}
		}
		return $actions;
	}

	/**
	 * Records the submission.
	 *
	 * @param array $data Submission data (fields, actions, form_id).
	 */
	public function on_submit( $data ): void {
		$fields = array();
		foreach ( (array) ( $data['fields'] ?? array() ) as $field ) {
			$type = (string) ( $field['type'] ?? '' );
			if ( in_array( $type, array( 'submit', 'hr', 'html', 'hidden' ), true ) || in_array( $type, self::CAPTCHA_TYPES, true ) ) {
				continue;
			}
			$label            = (string) ( ( $field['label'] ?? '' ) !== '' ? $field['label'] : ( $field['key'] ?? 'field' ) );
			$fields[ $label ] = self::flatten( $field['value'] ?? '' );
		}
		$errors = array_filter( (array) ( $data['errors'] ?? array() ) );
		$this->record_submission(
			(string) ( $data['form_id'] ?? '' ),
			array(
				'status'   => $errors ? 'error' : 'submitted',
				'ok'       => ! $errors,
				'entry_id' => (int) ( $data['actions']['save']['sub_id'] ?? 0 ),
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
			$id = (int) ( $event['payload']['entry_id'] ?? 0 );
			if ( $id > 0 && 'nf_sub' === get_post_type( $id ) && wp_delete_post( $id, true ) ) {
				++$removed;
			}
		}
		return $removed;
	}
}
