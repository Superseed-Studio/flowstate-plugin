<?php
/**
 * Storage for test events and used token IDs.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Database access for plugin-owned tables.
 */
final class FlowState_Store {

	const DB_VERSION = '1';

	const TYPE_SUBMISSION = 'submission';
	const TYPE_EMAIL      = 'email';
	const TYPE_MAIL_FAIL  = 'email_failed';
	const TYPE_ORDER      = 'order';
	const TYPE_ERROR      = 'error';
	const TYPE_USER       = 'user';

	/**
	 * Largest payload stored per event, in bytes.
	 */
	const MAX_PAYLOAD = 65535;

	/**
	 * Events table name.
	 */
	public static function events_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'flowstate_events';
	}

	/**
	 * Used-token table name.
	 */
	public static function nonces_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'flowstate_nonces';
	}

	/**
	 * Creates or upgrades tables.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$events  = self::events_table();
		$nonces  = self::nonces_table();

		dbDelta(
			"CREATE TABLE {$events} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				test_id varchar(64) NOT NULL,
				type varchar(32) NOT NULL,
				source varchar(64) NOT NULL DEFAULT '',
				payload longtext NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY test_id (test_id),
				KEY created_at (created_at)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$nonces} (
				jti varchar(128) NOT NULL,
				expires_at datetime NOT NULL,
				PRIMARY KEY  (jti),
				KEY expires_at (expires_at)
			) {$charset};"
		);

		update_option( 'flowstate_db_version', self::DB_VERSION, false );
	}

	/**
	 * Drops plugin tables.
	 */
	public static function uninstall(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::events_table() ) );
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::nonces_table() ) );
		// phpcs:enable
	}

	/**
	 * Whether a string is a UUID.
	 *
	 * @param string $value Value.
	 */
	public static function is_uuid( string $value ): bool {
		return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value );
	}

	/**
	 * Records an event for the current test. No-op outside a test.
	 *
	 * @param string $type    Event type.
	 * @param string $source  Adapter or component that produced it.
	 * @param array  $payload Data.
	 */
	public static function record( string $type, string $source, array $payload ): void {
		if ( ! FlowState_Context::is_test() ) {
			return;
		}
		self::insert( FlowState_Context::test_id(), $type, $source, $payload );
	}

	/**
	 * Inserts an event row.
	 *
	 * @param string $test_id Test ID.
	 * @param string $type    Event type.
	 * @param string $source  Source.
	 * @param array  $payload Data.
	 */
	public static function insert( string $test_id, string $type, string $source, array $payload ): void {
		global $wpdb;

		$json = wp_json_encode( $payload, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES );
		if ( false === $json ) {
			$json = '{}';
		}
		if ( strlen( $json ) > self::MAX_PAYLOAD ) {
			$json = wp_json_encode( array( 'truncated' => true, 'excerpt' => substr( $json, 0, 2000 ) ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin-owned table.
		$wpdb->insert(
			self::events_table(),
			array(
				'test_id'    => $test_id,
				'type'       => substr( $type, 0, 32 ),
				'source'     => substr( $source, 0, 64 ),
				'payload'    => $json,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Events for a test, oldest first.
	 *
	 * @param string $test_id Test ID.
	 * @return array<int,array{id:int,type:string,source:string,payload:array,created_at:string}>
	 */
	public static function for_test( string $test_id ): array {
		global $wpdb;
		$table = self::events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, type, source, payload, created_at FROM %i WHERE test_id = %s ORDER BY id ASC", $table, $test_id ), ARRAY_A );
		return array_map( array( __CLASS__, 'hydrate' ), $rows ? $rows : array() );
	}

	/**
	 * Most recent events across all tests.
	 *
	 * @param int $limit Max rows.
	 */
	public static function recent( int $limit = 30 ): array {
		global $wpdb;
		$table = self::events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, test_id, type, source, payload, created_at FROM %i ORDER BY id DESC LIMIT %d", $table, $limit ), ARRAY_A );
		return array_map( array( __CLASS__, 'hydrate' ), $rows ? $rows : array() );
	}

	/**
	 * Test IDs whose first event is older than the given age.
	 *
	 * @param int $seconds Age.
	 * @return string[]
	 */
	public static function stale_test_ids( int $seconds ): array {
		global $wpdb;
		$table  = self::events_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $seconds );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		return $wpdb->get_col( $wpdb->prepare( "SELECT test_id FROM %i GROUP BY test_id HAVING MIN(created_at) < %s LIMIT 200", $table, $cutoff ) );
	}

	/**
	 * Deletes all events of a test.
	 *
	 * @param string $test_id Test ID.
	 */
	public static function delete_test( string $test_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Plugin-owned table.
		$wpdb->delete( self::events_table(), array( 'test_id' => $test_id ) );
	}

	/**
	 * Marks a token ID as used. Returns false if it was already used.
	 *
	 * @param string $jti Token ID.
	 * @param int    $exp Token expiry (unix time).
	 */
	public static function consume_nonce( string $jti, int $exp ): bool {
		global $wpdb;
		$table = self::nonces_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (jti, expires_at) VALUES (%s, %s)", $table, $jti, gmdate( 'Y-m-d H:i:s', $exp + FlowState_JWT::LEEWAY ) ) );
		return 1 === $inserted;
	}

	/**
	 * Deletes expired token IDs.
	 */
	public static function purge_nonces(): void {
		global $wpdb;
		$table = self::nonces_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE expires_at < %s", $table, gmdate( 'Y-m-d H:i:s' ) ) );
	}

	/**
	 * Decodes a row.
	 *
	 * @param array $row Row.
	 */
	private static function hydrate( array $row ): array {
		$row['id']      = (int) $row['id'];
		$payload        = json_decode( $row['payload'], true );
		$row['payload'] = is_array( $payload ) ? $payload : array();
		return $row;
	}
}
