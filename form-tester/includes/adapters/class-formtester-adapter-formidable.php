<?php
/**
 * Formidable Forms adapter.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Formidable stores entries; they are deleted on cleanup.
 */
class FormTester_Adapter_Formidable extends FormTester_Adapter {

	/**
	 * Captcha-style field types skipped during validation.
	 */
	const CAPTCHA_TYPES = array( 'captcha', 'turnstile', 'hcaptcha', 'recaptcha' );

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'formidable';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( 'FrmForm' ) && class_exists( 'FrmEntry' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		$forms = array();
		$all   = FrmForm::getAll(
			array(
				'is_template'    => 0,
				'status'         => 'published',
				'parent_form_id' => 0,
			)
		);
		foreach ( (array) $all as $form ) {
			$breaks  = class_exists( 'FrmField' ) ? count( (array) FrmField::get_all_types_in_form( $form->id, 'break' ) ) : 0;
			$forms[] = array(
				'id'          => (string) $form->id,
				'title'       => (string) $form->name,
				'selector'    => '#form_' . $form->form_key,
				'page_count'  => $breaks + 1,
				'html_marker' => sprintf( 'id=["\']form_%s["\']', preg_quote( (string) $form->form_key, '/' ) ),
				'key'         => (string) $form->form_key,
			);
		}
		return $forms;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$ids = array( self::rx( $form_id ) );
		$key = class_exists( 'FrmForm' ) ? FrmForm::get_key_by_id( (int) $form_id ) : '';
		if ( $key ) {
			$ids[] = self::rx( (string) $key );
		}
		$alt   = implode( '|', $ids );
		$regex = '/\[formidable\s[^\]]*\bid=\\\\?["\']?(?:' . $alt . ')\b|wp:formidable\/simple-form\s+\{[^}]*"formId":"?' . self::rx( $form_id ) . '\b/';
		return FormTester_Pages::find( 'formidable', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_filter( 'frm_run_antispam', '__return_false', PHP_INT_MAX );
		add_filter( 'frm_run_honeypot', '__return_false', PHP_INT_MAX );
		add_filter( 'frm_check_blacklist', '__return_false', PHP_INT_MAX );
		add_filter( 'frm_check_denylist', '__return_false', PHP_INT_MAX );
		add_filter( 'frm_fields_to_validate', array( $this, 'skip_captcha_fields' ), PHP_INT_MAX );
		add_action( 'frm_after_create_entry', array( $this, 'on_entry' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Removes captcha fields from validation.
	 *
	 * @param array $fields Fields.
	 */
	public function skip_captcha_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}
		return array_values(
			array_filter(
				$fields,
				static function ( $field ) {
					return ! ( is_object( $field ) && in_array( $field->type, self::CAPTCHA_TYPES, true ) );
				}
			)
		);
	}

	/**
	 * Records the entry.
	 *
	 * @param int $entry_id Entry ID.
	 * @param int $form_id  Form ID.
	 */
	public function on_entry( $entry_id, $form_id ): void {
		$fields = array();
		$entry  = FrmEntry::getOne( (int) $entry_id, true );
		$labels = array();
		if ( class_exists( 'FrmField' ) ) {
			foreach ( (array) FrmField::get_all_for_form( (int) $form_id ) as $field ) {
				$labels[ $field->id ] = $field->name;
			}
		}
		foreach ( (array) ( $entry->metas ?? array() ) as $field_id => $value ) {
			$fields[ (string) ( $labels[ $field_id ] ?? 'field_' . $field_id ) ] = self::flatten( $value );
		}
		$this->record_submission(
			(string) $form_id,
			array(
				'status'   => 'created',
				'ok'       => true,
				'entry_id' => (int) $entry_id,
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
			if ( $id > 0 && FrmEntry::destroy( $id ) ) {
				++$removed;
			}
		}
		return $removed;
	}
}
