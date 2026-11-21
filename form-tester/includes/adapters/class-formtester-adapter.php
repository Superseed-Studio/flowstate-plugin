<?php
/**
 * Base class for form/checkout plugin adapters.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * An adapter knows how to list one plugin's forms, relax its anti-spam checks
 * for verified tests, record what a test submitted, and remove it afterwards.
 */
abstract class FormTester_Adapter {

	/**
	 * Longest value stored per field.
	 */
	const VALUE_LIMIT = 2000;

	/**
	 * Unique adapter ID, also used as the event source.
	 */
	abstract public function id(): string;

	/**
	 * Whether the plugin this adapter supports is active.
	 */
	abstract public function is_available(): bool;

	/**
	 * Forms this plugin provides.
	 *
	 * @return array<int,array{id:string,title:string,selector:string,page_count:int,html_marker:string}> html_marker is a JavaScript regex source that matches the rendered form.
	 */
	public function list_forms(): array {
		return array();
	}

	/**
	 * Published pages that embed the form.
	 *
	 * @param string $form_id Form ID.
	 * @return array<int,array{id:int,title:string,url:string}>
	 */
	public function find_pages( string $form_id ): array {
		unset( $form_id );
		return array();
	}

	/**
	 * Hooks that run on every request (keep these cheap).
	 */
	public function register_global_hooks(): void {}

	/**
	 * Hooks that run only during verified test requests.
	 */
	public function register_test_hooks(): void {}

	/**
	 * Removes data created by a test.
	 *
	 * @param array $events This adapter's events for the test.
	 * @return int Items removed.
	 */
	public function cleanup( array $events ): int {
		unset( $events );
		return 0;
	}

	/**
	 * Records a submission event.
	 *
	 * @param string $form_id Form ID.
	 * @param array  $data    Extra payload (fields, status, entry_id...).
	 */
	protected function record_submission( string $form_id, array $data ): void {
		FormTester_Store::record( FormTester_Store::TYPE_SUBMISSION, $this->id(), array( 'form_id' => $form_id ) + $data );
	}

	/**
	 * Flattens a submitted value to a bounded string.
	 *
	 * @param mixed $value Value.
	 */
	protected static function flatten( $value ): string {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( array( __CLASS__, 'flatten' ), $value ) );
		} elseif ( is_object( $value ) ) {
			$value = wp_json_encode( $value );
		}
		return substr( (string) $value, 0, self::VALUE_LIMIT );
	}

	/**
	 * Builds a regex alternative that matches an ID exactly.
	 *
	 * @param string $id ID.
	 */
	protected static function rx( string $id ): string {
		return preg_quote( $id, '/' );
	}
}
