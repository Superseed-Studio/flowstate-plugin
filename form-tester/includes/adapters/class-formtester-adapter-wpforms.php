<?php
/**
 * WPForms adapter (Lite and Pro).
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * WPForms Pro stores entries; they are deleted when the test is cleaned up.
 */
class FormTester_Adapter_WPForms extends FormTester_Adapter {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'wpforms';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return function_exists( 'wpforms' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		$forms = array();
		$posts = get_posts(
			array(
				'post_type'   => 'wpforms',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$forms[] = array(
				'id'         => (string) $post->ID,
				'title'      => (string) $post->post_title,
				'selector'   => '#wpforms-form-' . $post->ID,
				'page_count' => self::page_count( (string) $post->post_content ),
				'html_marker' => sprintf( 'id=["\']wpforms-form-%s["\']', $post->ID ),
			);
		}
		return $forms;
	}

	/**
	 * Number of pages in a form. Page breaks marked "top" or "bottom" only
	 * frame the form; every other page break starts a new page.
	 *
	 * @param string $content Form JSON (post_content).
	 */
	private static function page_count( string $content ): int {
		// Page breaks only render in WPForms Pro; Lite shows every field on one page.
		if ( ! function_exists( 'wpforms' ) || ! method_exists( wpforms(), 'is_pro' ) || ! wpforms()->is_pro() ) {
			return 1;
		}
		$data  = json_decode( $content, true );
		$pages = 1;
		foreach ( (array) ( $data['fields'] ?? array() ) as $field ) {
			if ( 'pagebreak' === ( $field['type'] ?? '' ) && ! in_array( $field['position'] ?? '', array( 'top', 'bottom' ), true ) ) {
				++$pages;
			}
		}
		return $pages;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$id    = self::rx( $form_id );
		$regex = '/\[wpforms\s[^\]]*\bid=["\']?' . $id . '\b|wp:wpforms\/form-selector\s+\{[^}]*"formId":"?' . $id . '\b/';
		return FormTester_Pages::find( 'wpforms', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_filter( 'wpforms_process_bypass_captcha', '__return_true', PHP_INT_MAX );
		add_filter( 'wpforms_frontend_recaptcha_disable', '__return_true', PHP_INT_MAX );
		add_filter( 'wpforms_forms_anti_spam_v3_is_honeypot_enabled', '__return_false', PHP_INT_MAX );
		add_filter( 'wpforms_frontend_form_data', array( $this, 'relax_form_data' ), PHP_INT_MAX );
		add_filter( 'wpforms_process_before_form_data', array( $this, 'relax_form_data' ), PHP_INT_MAX );
		add_action( 'wpforms_process_complete', array( $this, 'on_submit' ), PHP_INT_MAX, 4 );
	}

	/**
	 * Turns off anti-spam, captcha fields and (optionally) integrations for this request.
	 *
	 * @param array $form_data Form settings and fields.
	 */
	public function relax_form_data( $form_data ) {
		if ( ! is_array( $form_data ) ) {
			return $form_data;
		}

		foreach ( array( 'recaptcha', 'antispam', 'antispam_v3', 'akismet', 'store_spam_entries' ) as $setting ) {
			$form_data['settings'][ $setting ] = '0';
		}

		if ( ! empty( $form_data['fields'] ) && is_array( $form_data['fields'] ) ) {
			foreach ( $form_data['fields'] as $key => $field ) {
				if ( in_array( $field['type'] ?? '', array( 'captcha', 'turnstile', 'hcaptcha', 'recaptcha' ), true ) ) {
					unset( $form_data['fields'][ $key ] );
				}
			}
		}

		if ( FormTester_Context::disable_integrations() ) {
			$form_data['providers']                    = array();
			$form_data['settings']['webhooks_enable']  = '0';
			$form_data['settings']['webhooks']         = array();
		}

		return $form_data;
	}

	/**
	 * Records the submission.
	 *
	 * @param array $fields    Processed fields.
	 * @param array $entry     Raw entry.
	 * @param array $form_data Form data.
	 * @param int   $entry_id  Stored entry ID (0 in Lite).
	 */
	public function on_submit( $fields, $entry, $form_data, $entry_id ): void {
		$values = array();
		foreach ( (array) $fields as $field ) {
			$label            = (string) ( ( $field['name'] ?? '' ) !== '' ? $field['name'] : 'field_' . ( $field['id'] ?? '' ) );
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
		$handler = $this->entry_handler();
		if ( ! $handler ) {
			return 0;
		}

		$removed = 0;
		foreach ( $events as $event ) {
			$entry_id = (int) ( $event['payload']['entry_id'] ?? 0 );
			if ( $entry_id > 0 && $handler->delete( $entry_id ) ) {
				++$removed;
			}
		}
		return $removed;
	}

	/**
	 * WPForms Pro entry handler, if available.
	 *
	 * @return object|null
	 */
	private function entry_handler() {
		$wpforms = wpforms();
		$handler = null;
		if ( method_exists( $wpforms, 'get' ) ) {
			$handler = $wpforms->get( 'entry' );
		} elseif ( method_exists( $wpforms, 'obj' ) ) {
			$handler = $wpforms->obj( 'entry' );
		} elseif ( isset( $wpforms->entry ) ) {
			$handler = $wpforms->entry;
		}
		return ( is_object( $handler ) && method_exists( $handler, 'delete' ) ) ? $handler : null;
	}
}
