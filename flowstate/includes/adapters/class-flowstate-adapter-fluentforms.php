<?php
/**
 * Fluent Forms adapter.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fluent Forms stores submissions in its own tables; they are deleted on cleanup.
 */
class FlowState_Adapter_FluentForms extends FlowState_Adapter {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'fluentforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' ) || function_exists( 'wpFluentForm' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fluent Forms table.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, form_fields FROM %i WHERE status = 'published' ORDER BY id ASC", $table ) );
		$forms = array();
		foreach ( (array) $rows as $row ) {
			// Multi-step forms separate steps with "form_step" elements.
			$steps   = substr_count( (string) $row->form_fields, '"element":"form_step"' );
			$forms[] = array(
				'id'          => (string) $row->id,
				'title'       => (string) $row->title,
				'selector'    => '#fluentform_' . (int) $row->id,
				'page_count'  => $steps > 0 ? $steps + 1 : 1,
				'html_marker' => sprintf( 'id=["\']fluentform_%d["\']', (int) $row->id ),
			);
		}
		return $forms;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$id    = self::rx( $form_id );
		$regex = '/\[fluentform\s[^\]]*\bid=\\\\?["\']?' . $id . '\b|wp:fluentfo?r?m\/guten-block\s+\{[^}]*"formId":"?' . $id . '\b/';
		return FlowState_Pages::find( 'fluent', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_filter( 'fluentform/disable_captcha', '__return_true', PHP_INT_MAX );
		add_filter( 'fluentform/has_recaptcha', '__return_false', PHP_INT_MAX );
		add_filter( 'fluentform/has_hcaptcha', '__return_false', PHP_INT_MAX );
		add_filter( 'fluentform/has_turnstile', '__return_false', PHP_INT_MAX );
		add_filter( 'fluentform/honeypot_status', '__return_false', PHP_INT_MAX );
		add_filter( 'fluentform/token_based_spam_protection_status', '__return_false', PHP_INT_MAX );
		add_filter( 'fluentform/akismet_check_spam', '__return_false', PHP_INT_MAX );
		if ( FlowState_Context::disable_integrations() ) {
			add_filter( 'fluentform/global_notification_active_types', array( $this, 'email_only' ), PHP_INT_MAX );
		}
		add_action( 'fluentform/before_submission_confirmation', array( $this, 'on_submit' ), PHP_INT_MAX, 3 );
	}

	/**
	 * Keeps email notifications, drops integration feeds (CRM, Zapier, webhooks...).
	 *
	 * @param array $types Active notification types.
	 */
	public function email_only( $types ) {
		return is_array( $types ) ? array_intersect_key( $types, array( 'notifications' => true ) ) : $types;
	}

	/**
	 * Records the stored submission.
	 *
	 * @param int    $entry_id  Submission ID.
	 * @param array  $form_data Submitted data.
	 * @param object $form      Form.
	 */
	public function on_submit( $entry_id, $form_data, $form ): void {
		$fields = array();
		foreach ( (array) $form_data as $name => $value ) {
			if ( 0 !== strpos( (string) $name, '_' ) && '__fluent_form_embded_post_id' !== $name ) {
				$fields[ (string) $name ] = self::flatten( $value );
			}
		}
		$this->record_submission(
			(string) ( is_object( $form ) ? $form->id : '' ),
			array(
				'status'   => 'stored',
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
		global $wpdb;
		$removed = 0;
		foreach ( $events as $event ) {
			$id = (int) ( $event['payload']['entry_id'] ?? 0 );
			if ( $id <= 0 ) {
				continue;
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Fluent Forms tables.
			$wpdb->delete( $wpdb->prefix . 'fluentform_entry_details', array( 'submission_id' => $id ) );
			$wpdb->delete( $wpdb->prefix . 'fluentform_submission_meta', array( 'response_id' => $id ) );
			$wpdb->delete( $wpdb->prefix . 'fluentform_logs', array( 'source_id' => $id, 'source_type' => 'submission_item' ) );
			$removed += (int) $wpdb->delete( $wpdb->prefix . 'fluentform_submissions', array( 'id' => $id ) );
			// phpcs:enable
		}
		return $removed;
	}
}
