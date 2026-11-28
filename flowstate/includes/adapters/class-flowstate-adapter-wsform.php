<?php
/**
 * WS Form adapter (Lite and Pro).
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * WS Form stores submissions; they are deleted on cleanup.
 */
class FlowState_Adapter_WSForm extends FlowState_Adapter {

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'wsform';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( 'WS_Form_Submit' ) && class_exists( 'WS_Form_Form' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_forms(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'wsf_form';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WS Form table.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, label FROM %i WHERE status = 'publish' ORDER BY id ASC", $table ) );
		$forms = array();
		foreach ( (array) $rows as $row ) {
			$id      = (int) $row->id;
			$forms[] = array(
				'id'          => (string) $id,
				'title'       => (string) $row->label,
				'selector'    => sprintf( 'form.wsf-form[data-id="%d"]', $id ),
				'page_count'  => 1, // Tabs are followed via their Next buttons.
				'html_marker' => sprintf( 'class=["\'][^"\']*wsf-form[^"\']*["\'][^>]*data-id=["\']%d["\']', $id ),
			);
		}
		return $forms;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_pages( string $form_id ): array {
		$id    = self::rx( $form_id );
		$regex = '/\[ws_form\s[^\]]*\bid=\\\\?["\']?' . $id . '\b|wp:wsf-block\/form-add\s+\{[^}]*"form_id":"?' . $id . '\b/';
		return FlowState_Pages::find( 'ws_form', $regex ) ?: FlowState_Pages::find( 'wsf-block', $regex );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_action( 'wsf_submit_post_complete', array( $this, 'on_submit' ), PHP_INT_MAX );
	}

	/**
	 * Records the submission.
	 *
	 * @param WS_Form_Submit $submit Submission.
	 */
	public function on_submit( $submit ): void {
		$fields = array();
		foreach ( (array) ( $submit->meta ?? array() ) as $key => $meta ) {
			if ( 0 !== strpos( (string) $key, 'field_' ) ) {
				continue;
			}
			$value = is_array( $meta ) ? ( $meta['value'] ?? '' ) : $meta;
			$label = is_array( $meta ) && ! empty( $meta['label'] ) ? (string) $meta['label'] : (string) $key;
			$fields[ $label ] = self::flatten( $value );
		}
		$this->record_submission(
			(string) ( $submit->form_id ?? '' ),
			array(
				'status'   => (string) ( $submit->status ?? 'publish' ),
				'ok'       => true,
				'entry_id' => (int) ( $submit->id ?? 0 ),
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
			if ( $id <= 0 ) {
				continue;
			}
			try {
				$submit     = new WS_Form_Submit();
				$submit->id = $id;
				$submit->db_delete( true, true, true ); // Permanent, update counts, no capability check (cron/REST).
				++$removed;
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return $removed;
	}
}
