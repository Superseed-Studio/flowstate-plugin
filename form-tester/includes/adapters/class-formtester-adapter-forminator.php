<?php
/**
 * Forminator adapter.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Forminator stores entries; they are deleted when the test is cleaned up.
 */
class FormTester_Adapter_Forminator extends FormTester_Adapter {

	/**
	 * Entry created in this request, captured before Forminator saves fields.
	 *
	 * @var array{entry_id:int,fields:array}|null
	 */
	private $pending = null;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'forminator';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( 'Forminator_API' ) || defined( 'FORMINATOR_VERSION' );
	}

	/**
	 * Stored form meta (fields and settings).
	 *
	 * @param int $id Form post ID.
	 */
	private static function meta( int $id ): array {
		$meta = get_post_meta( $id, 'forminator_form_meta', true );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		$forms = array();
		$posts = get_posts(
			array(
				'post_type'   => 'forminator_forms',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$meta  = self::meta( $post->ID );
			$pages = 1;
			foreach ( (array) ( $meta['fields'] ?? array() ) as $field ) {
				if ( 'page-break' === ( $field['type'] ?? '' ) ) {
					++$pages;
				}
			}
			$forms[] = array(
				'id'          => (string) $post->ID,
				'title'       => (string) ( $meta['settings']['formName'] ?? $post->post_title ),
				'selector'    => '#forminator-module-' . $post->ID,
				'page_count'  => $pages,
				'html_marker' => sprintf( 'id=["\']forminator-module-%d["\']', $post->ID ),
			);
		}
		return $forms;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$id    = self::rx( $form_id );
		$regex = '/\[forminator_form\s[^\]]*\bid=\\\\?["\']?' . $id . '\b|wp:forminator\/forms\s+\{[^}]*"module_id":"?' . $id . '\b/';
		return FormTester_Pages::find( 'forminator', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_filter( 'forminator_spam_protection', '__return_false', PHP_INT_MAX );
		add_filter( 'forminator_disabled_fields', array( $this, 'disable_captcha_fields' ), PHP_INT_MAX );
		if ( FormTester_Context::disable_integrations() ) {
			// Turning add-ons off globally breaks Forminator's renderer, so empty each
			// add-on's per-form settings instead (no CRM/newsletter/webhook sends).
			add_action( 'forminator_addons_loaded', array( $this, 'blank_addon_settings' ) );
			if ( did_action( 'forminator_addons_loaded' ) ) {
				$this->blank_addon_settings();
			}
		}
		add_action( 'forminator_custom_form_submit_before_set_fields', array( $this, 'capture_entry' ), 1, 3 );
		add_action( 'forminator_form_after_save_entry', array( $this, 'on_saved' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Gives every registered add-on empty form settings for this request.
	 */
	public function blank_addon_settings(): void {
		if ( ! function_exists( 'forminator_get_registered_addons' ) ) {
			return;
		}
		foreach ( array_keys( (array) forminator_get_registered_addons() ) as $slug ) {
			add_filter( 'forminator_addon_' . $slug . '_get_form_settings_values', '__return_empty_array', PHP_INT_MAX );
		}
	}

	/**
	 * Removes captcha fields before render and validation.
	 *
	 * @param array $types Disabled field types.
	 */
	public function disable_captcha_fields( $types ) {
		$types = is_array( $types ) ? $types : array();
		$types[] = 'captcha';
		return array_values( array_unique( $types ) );
	}

	/**
	 * Remembers the new entry and its submitted fields.
	 *
	 * @param object $entry      Forminator_Form_Entry_Model.
	 * @param int    $form_id    Form ID.
	 * @param array  $field_data Submitted fields ([{name, value}]).
	 */
	public function capture_entry( $entry, $form_id, $field_data = array() ): void {
		$fields = array();
		foreach ( (array) $field_data as $field ) {
			$name = (string) ( $field['name'] ?? '' );
			if ( '' !== $name && 0 !== strpos( $name, '_' ) ) {
				$fields[ $name ] = self::flatten( $field['value'] ?? '' );
			}
		}
		$this->pending = array(
			'entry_id' => is_object( $entry ) && isset( $entry->entry_id ) ? (int) $entry->entry_id : 0,
			'fields'   => $fields,
		);
	}

	/**
	 * Records the saved entry.
	 *
	 * @param int   $form_id  Form ID.
	 * @param array $response Submit response.
	 */
	public function on_saved( $form_id, $response = array() ): void {
		$pending       = $this->pending ?? array( 'entry_id' => 0, 'fields' => array() );
		$this->pending = null;
		$this->record_submission(
			(string) $form_id,
			array(
				'status'   => 'saved',
				'ok'       => ! is_array( $response ) || ! isset( $response['success'] ) || (bool) $response['success'],
				'message'  => is_array( $response ) ? wp_strip_all_tags( (string) ( $response['message'] ?? '' ) ) : '',
				'entry_id' => $pending['entry_id'],
				'fields'   => $pending['fields'],
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function cleanup( array $events ): int {
		if ( ! class_exists( 'Forminator_Form_Entry_Model' ) ) {
			return 0;
		}
		$removed = 0;
		foreach ( $events as $event ) {
			$entry_id = (int) ( $event['payload']['entry_id'] ?? 0 );
			if ( $entry_id > 0 ) {
				Forminator_Form_Entry_Model::delete_by_entry( $entry_id );
				++$removed;
			}
		}
		return $removed;
	}
}
