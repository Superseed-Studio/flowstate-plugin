<?php
/**
 * Tells the service when plugins, themes or WordPress core were updated, so it
 * can re-run this site's tests straight away.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Records updates and pings the service. The ping carries no secret: the service
 * only acts after confirming the update through the signed /status endpoint.
 */
final class FormTester_Updates {

	const OPTION = 'formtester_last_update';

	/**
	 * Registers hooks.
	 */
	public static function init(): void {
		add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrade' ), 99, 2 );
		add_action( 'automatic_updates_complete', array( __CLASS__, 'on_auto_updates' ), 99 );
	}

	/**
	 * Manual or bulk updates from wp-admin / WP-CLI.
	 *
	 * @param WP_Upgrader $upgrader   Upgrader.
	 * @param array       $hook_extra Details: type, action, plugins/themes.
	 */
	public static function on_upgrade( $upgrader, $hook_extra ): void {
		if ( ! is_array( $hook_extra ) || 'update' !== ( $hook_extra['action'] ?? '' ) ) {
			return;
		}
		$type  = (string) ( $hook_extra['type'] ?? '' );
		$items = array();
		if ( 'plugin' === $type ) {
			$items = array_map( static fn( $p ) => 'plugin:' . dirname( (string) $p ), (array) ( $hook_extra['plugins'] ?? ( isset( $hook_extra['plugin'] ) ? array( $hook_extra['plugin'] ) : array() ) ) );
		} elseif ( 'theme' === $type ) {
			$items = array_map( static fn( $t ) => 'theme:' . $t, (array) ( $hook_extra['themes'] ?? ( isset( $hook_extra['theme'] ) ? array( $hook_extra['theme'] ) : array() ) ) );
		} elseif ( 'core' === $type ) {
			$items = array( 'core:' . get_bloginfo( 'version' ) );
		} else {
			return; // Translations and others don't change behaviour.
		}
		self::record( $items );
	}

	/**
	 * Background auto-updates.
	 *
	 * @param array $results Results by type (plugin, theme, core, translation).
	 */
	public static function on_auto_updates( $results ): void {
		$items = array();
		foreach ( array( 'plugin', 'theme', 'core' ) as $type ) {
			foreach ( (array) ( $results[ $type ] ?? array() ) as $result ) {
				if ( is_object( $result ) && ! empty( $result->result ) && ! is_wp_error( $result->result ) ) {
					$slug    = $result->item->slug ?? ( $result->item->theme ?? ( $result->item->version ?? '' ) );
					$items[] = $type . ':' . $slug;
				}
			}
		}
		if ( $items ) {
			self::record( $items );
		}
	}

	/**
	 * Stores the update and pings the service (non-blocking).
	 *
	 * @param string[] $items What changed, e.g. "plugin:woocommerce".
	 */
	private static function record( array $items ): void {
		$items = array_values( array_unique( array_filter( $items ) ) );
		if ( ! $items ) {
			return;
		}
		update_option(
			self::OPTION,
			array(
				'at'    => gmdate( 'c' ),
				'items' => array_slice( $items, 0, 50 ),
			),
			false
		);

		$conn = FormTester_Settings::connection();
		if ( ! $conn || empty( $conn['api_base'] ) || ! FormTester_Settings::is_http_url( $conn['api_base'] ) ) {
			return;
		}
		wp_remote_post(
			trailingslashit( $conn['api_base'] ) . 'hooks/site-updated',
			array(
				'blocking' => false,
				'timeout'  => 3,
				'headers'  => array( 'content-type' => 'application/json' ),
				'body'     => wp_json_encode( array( 'site_id' => $conn['site_id'] ) ),
			)
		);
	}

	/**
	 * Last recorded update, for the status endpoint.
	 *
	 * @return array{at:string,items:string[]}|null
	 */
	public static function last(): ?array {
		$last = get_option( self::OPTION );
		return is_array( $last ) && ! empty( $last['at'] ) ? $last : null;
	}
}
