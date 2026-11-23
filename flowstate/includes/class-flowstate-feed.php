<?php
/**
 * Reads this site's test status from the FlowState Pro service.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fetches the board data for the Monitor tab. Uses the per-site secret that comes with the
 * connection key; sites connected before it existed need to reconnect once.
 */
final class FlowState_Feed {

	const CACHE_KEY = 'flowstate_feed';

	/**
	 * Board data, or an error to show.
	 *
	 * @param bool $fresh Skip the short cache.
	 * @return array|WP_Error
	 */
	public static function board( bool $fresh = false ) {
		$conn = FlowState_Settings::connection();
		if ( ! $conn || empty( $conn['api_base'] ) || ! FlowState_Settings::is_http_url( $conn['api_base'] ) ) {
			return new WP_Error( 'flowstate_not_connected', __( 'Connect this site to FlowState first.', 'flowstate' ) );
		}
		if ( empty( $conn['feed_key'] ) ) {
			return new WP_Error( 'flowstate_no_feed_key', __( 'Reconnect once to turn on live status.', 'flowstate' ) );
		}

		if ( ! $fresh ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$res = wp_remote_get(
			trailingslashit( $conn['api_base'] ) . 'api/site-feed/' . rawurlencode( $conn['site_id'] ),
			array(
				'timeout' => 8,
				'headers' => array( 'Authorization' => 'Bearer ' . $conn['feed_key'] ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'flowstate_feed_unreachable', $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $data ) || ! isset( $data['columns'] ) ) {
			$why = 401 === $code ? __( 'The service did not accept this site\'s key. Reconnect to fix it.', 'flowstate' ) : sprintf( /* translators: %d: HTTP status. */ __( 'The service answered HTTP %d.', 'flowstate' ), $code );
			return new WP_Error( 'flowstate_feed_failed', $why );
		}

		set_transient( self::CACHE_KEY, $data, 10 );
		return $data;
	}
}
