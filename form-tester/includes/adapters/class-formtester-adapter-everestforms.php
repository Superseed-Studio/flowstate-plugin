<?php
/**
 * Everest Forms adapter.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everest Forms stores entries in evf_entries; they are deleted on cleanup.
 */
class FormTester_Adapter_EverestForms extends FormTester_Adapter {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'everestforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return function_exists( 'evf' ) || class_exists( 'EverestForms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		$forms = array();
		$posts = get_posts(
			array(
				'post_type'   => 'everest_form',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$forms[] = array(
				'id'          => (string) $post->ID,
				'title'       => (string) $post->post_title,
				'selector'    => '#evf-form-' . $post->ID,
				'page_count'  => 1, // Multi-part is a paid add-on; Next buttons are still followed.
				'html_marker' => sprintf( 'id=["\']evf-form-%d["\']', $post->ID ),
			);
		}
		return $forms;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$id    = self::rx( $form_id );
		$regex = '/\[everest_form\s[^\]]*\bid=\\\\?["\']?' . $id . '\b|wp:everest-forms\/form-selector\s+\{[^}]*"formId":"?' . $id . '\b/';
		return FormTester_Pages::find( 'everest', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_filter( 'everest_forms_process_honeypot', '__return_false', PHP_INT_MAX );
		add_filter( 'everest_forms_recaptcha_disabled', '__return_true', PHP_INT_MAX );
		add_action( 'everest_forms_process_complete', array( $this, 'on_submit' ), PHP_INT_MAX, 4 );
	}

	/**
	 * Records the entry.
	 *
	 * @param array $fields    Processed fields.
	 * @param array $entry     Raw entry.
	 * @param array $form_data Form data.
	 * @param int   $entry_id  Entry ID.
	 */
	public function on_submit( $fields, $entry, $form_data, $entry_id ): void {
		$values = array();
		foreach ( (array) $fields as $field ) {
			$label            = (string) ( ( $field['name'] ?? '' ) !== '' ? $field['name'] : ( $field['meta_key'] ?? 'field' ) );
			$values[ $label ] = self::flatten( $field['value'] ?? '' );
		}
		$this->record_submission(
			(string) ( $form_data['id'] ?? '' ),
			array(
				'status'   => 'processed',
				'ok'       => true,
				'entry_id' => (int) $entry_id,
				'fields'   => $values,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function cleanup( array $events ): int {
		global $wpdb;
		$removed = 0;
		foreach ( $events as $event ) {
			$id = (int) ( $event['payload']['entry_id'] ?? 0 );
			if ( $id <= 0 ) {
				continue;
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Everest Forms tables.
			$wpdb->delete( $wpdb->prefix . 'evf_entrymeta', array( 'entry_id' => $id ) );
			$removed += (int) $wpdb->delete( $wpdb->prefix . 'evf_entries', array( 'entry_id' => $id ) );
			// phpcs:enable
		}
		return $removed;
	}
}
