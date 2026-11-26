<?php
/**
 * Elementor Pro Forms adapter.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Elementor Pro's Form widget. Forms are widgets stored in a page's _elementor_data, not posts,
 * so forms are found by reading that data. Submissions are saved to the e_submissions tables
 * ("Collect Submissions"); test submissions are deleted from there on cleanup.
 *
 * Written against Elementor Pro 4.4. The captcha bypass needs 4.0.3 or newer, which added the
 * validation/skip_types filter; older versions keep their captcha and the test is blocked by it.
 */
class FlowState_Adapter_ElementorPro extends FlowState_Adapter {

	/**
	 * Submit actions kept when integrations are skipped. Everything else (webhook, Mailchimp,
	 * ActiveCampaign, Slack, third-party actions...) is dropped for test submissions.
	 */
	const KEPT_ACTIONS = array( 'email', 'email2', 'redirect', 'save-to-database' );

	/**
	 * Field types that exist only to stop bots.
	 */
	const SPAM_FIELD_TYPES = array( 'recaptcha', 'recaptcha_v3', 'honeypot', 'hcaptcha', 'turnstile' );

	/**
	 * Most posts read when listing forms.
	 */
	const POST_LIMIT = 500;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'elementorpro';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return defined( 'ELEMENTOR_PRO_VERSION' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reads builder data in bulk.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, pm.meta_value AS data FROM {$wpdb->postmeta} pm
				 JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				 WHERE pm.meta_key = '_elementor_data' AND p.post_status = 'publish' AND pm.meta_value LIKE %s
				 ORDER BY p.post_type = 'page' DESC, p.ID ASC LIMIT %d",
				'%' . $wpdb->esc_like( '"widgetType":"form"' ) . '%',
				self::POST_LIMIT
			)
		);
		// phpcs:enable

		$forms = array();
		foreach ( (array) $rows as $row ) {
			$data = json_decode( (string) $row->data, true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			foreach ( self::form_widgets( $data ) as $widget ) {
				$id = (string) ( $widget['id'] ?? '' );
				if ( '' === $id || isset( $forms[ $id ] ) ) {
					continue;
				}
				$settings = (array) ( $widget['settings'] ?? array() );
				$name     = trim( (string) ( $settings['form_name'] ?? '' ) );
				$steps    = 0;
				foreach ( (array) ( $settings['form_fields'] ?? array() ) as $field ) {
					if ( 'step' === ( $field['field_type'] ?? '' ) ) {
						++$steps;
					}
				}
				$forms[ $id ] = array(
					'id'          => $id,
					'title'       => ( '' !== $name ? $name : __( 'Elementor form', 'flowstate' ) ) . ' (' . get_the_title( (int) $row->ID ) . ')',
					'selector'    => 'form.elementor-form:has(input[name="form_id"][value="' . $id . '"])',
					'page_count'  => 1 + $steps,
					'html_marker' => sprintf( 'name=["\']form_id["\']\s+value=["\']%s["\']', self::rx( $id ) ),
				);
			}
		}
		return array_values( $forms );
	}

	/**
	 * Form widgets anywhere in an element tree.
	 *
	 * @param array $elements Elements.
	 * @return array[]
	 */
	private static function form_widgets( array $elements ): array {
		$found = array();
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) ) {
				continue;
			}
			if ( 'form' === ( $element['widgetType'] ?? '' ) ) {
				$found[] = $element;
			}
			if ( ! empty( $element['elements'] ) && is_array( $element['elements'] ) ) {
				$found = array_merge( $found, self::form_widgets( $element['elements'] ) );
			}
		}
		return $found;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$id    = self::rx( $form_id );
		$regex = '/"id":"' . $id . '"[^{}]*?"elType":"widget"|"elType":"widget"[^{}]*?"id":"' . $id . '"/';
		return FlowState_Pages::find( $form_id, $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		// Strips reCAPTCHA, honeypot, hCaptcha and Turnstile fields before validation, so the other
		// checks (required fields, Akismet) still run.
		add_filter( 'elementor_pro/forms/validation/skip_types', array( $this, 'skip_types' ), PHP_INT_MAX );
		add_filter( 'elementor_pro/forms/submit_actions', array( $this, 'submit_actions' ), PHP_INT_MAX );
		add_action( 'elementor_pro/forms/validation', array( $this, 'on_validation' ), PHP_INT_MAX, 2 );
		add_action( 'elementor_pro/forms/new_record', array( $this, 'on_submit' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Bot-only field types to ignore.
	 *
	 * @param mixed $types Types already skipped.
	 */
	public function skip_types( $types ): array {
		return array_values( array_unique( array_merge( (array) $types, self::SPAM_FIELD_TYPES ) ) );
	}

	/**
	 * Drops CRM, newsletter and webhook actions when integrations are skipped.
	 *
	 * @param mixed $actions Action names.
	 */
	public function submit_actions( $actions ): array {
		$actions = (array) $actions;
		if ( ! FlowState_Context::disable_integrations() ) {
			return $actions;
		}
		return array_values( array_intersect( $actions, self::KEPT_ACTIONS ) );
	}

	/**
	 * Records a submission that failed validation (new_record only fires for good ones).
	 *
	 * @param object $record       Form_Record.
	 * @param object $ajax_handler Ajax_Handler.
	 */
	public function on_validation( $record, $ajax_handler ): void {
		$errors = is_object( $ajax_handler ) && isset( $ajax_handler->errors ) ? (array) $ajax_handler->errors : array();
		if ( ! $errors ) {
			return;
		}
		$this->record_submission(
			self::form_id( $ajax_handler ),
			array(
				'status'  => 'validation_failed',
				'ok'      => false,
				'message' => self::flatten( array_values( $errors ) ),
				'fields'  => self::field_values( $record ),
			)
		);
	}

	/**
	 * Records a submission that passed validation and ran its actions.
	 *
	 * @param object $record       Form_Record.
	 * @param object $ajax_handler Ajax_Handler.
	 */
	public function on_submit( $record, $ajax_handler ): void {
		$errors = is_object( $ajax_handler ) && isset( $ajax_handler->errors ) ? (array) $ajax_handler->errors : array();
		$this->record_submission(
			self::form_id( $ajax_handler ),
			array(
				'status' => $errors ? 'error' : 'processed',
				'ok'     => ! $errors,
				'fields' => self::field_values( $record ),
			)
		);
	}

	/**
	 * Element ID of the form being submitted.
	 *
	 * @param object $ajax_handler Ajax_Handler.
	 */
	private static function form_id( $ajax_handler ): string {
		$form = is_object( $ajax_handler ) && method_exists( $ajax_handler, 'get_current_form' ) ? $ajax_handler->get_current_form() : null;
		return (string) ( is_array( $form ) ? ( $form['id'] ?? '' ) : '' );
	}

	/**
	 * Submitted values by field label.
	 *
	 * @param object $record Form_Record.
	 * @return array<string,string>
	 */
	private static function field_values( $record ): array {
		$values = array();
		$fields = is_object( $record ) && method_exists( $record, 'get' ) ? $record->get( 'fields' ) : array();
		foreach ( (array) $fields as $key => $field ) {
			if ( ! is_array( $field ) || in_array( $field['type'] ?? '', self::SPAM_FIELD_TYPES, true ) ) {
				continue;
			}
			$label            = (string) ( '' !== ( $field['title'] ?? '' ) ? $field['title'] : ( $field['id'] ?? $key ) );
			$values[ $label ] = self::flatten( $field['value'] ?? '' );
		}
		return $values;
	}

	/**
	 * Deletes the submissions that tests saved under "Collect Submissions". A submission is matched by
	 * its form and by a test email address (flowstate.…) among its values, so real submissions are
	 * never touched.
	 *
	 * @param array $events This adapter's events for the test.
	 */
	public function cleanup( array $events ): int {
		global $wpdb;

		$table  = $wpdb->prefix . 'e_submissions';
		$values = $wpdb->prefix . 'e_submissions_values';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return 0; // Collect Submissions was never used on this site.
		}

		$removed = 0;
		foreach ( $events as $event ) {
			$form_id = (string) ( $event['payload']['form_id'] ?? '' );
			if ( '' === $form_id ) {
				continue;
			}
			foreach ( (array) ( $event['payload']['fields'] ?? array() ) as $value ) {
				if ( ! is_string( $value ) || 0 !== strpos( $value, 'flowstate.' ) ) {
					continue;
				}
				// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Elementor Pro tables.
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT DISTINCT s.id FROM {$table} s JOIN {$values} v ON v.submission_id = s.id WHERE s.element_id = %s AND v.value = %s",
						$form_id,
						$value
					)
				);
				foreach ( $ids as $id ) {
					$wpdb->delete( $wpdb->prefix . 'e_submissions_actions_log', array( 'submission_id' => (int) $id ) );
					$wpdb->delete( $values, array( 'submission_id' => (int) $id ) );
					$removed += (int) $wpdb->delete( $table, array( 'id' => (int) $id ) );
				}
				// phpcs:enable
			}
		}
		return $removed;
	}
}
