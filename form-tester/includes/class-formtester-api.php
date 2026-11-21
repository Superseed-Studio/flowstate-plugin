<?php
/**
 * REST API used by the runner. Every request needs a single-use, api-scope token.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /formtester/v1.
 */
final class FormTester_API {

	const NS = 'formtester/v1';

	/**
	 * Registers routes.
	 */
	public static function register_routes(): void {
		$auth = array( __CLASS__, 'authorize' );

		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => $auth,
			)
		);

		register_rest_route(
			self::NS,
			'/forms',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'forms' ),
				'permission_callback' => $auth,
			)
		);

		$test_args = array(
			'id' => array(
				'required'          => true,
				'validate_callback' => static function ( $value ) {
					return is_string( $value ) && FormTester_Store::is_uuid( $value );
				},
			),
		);

		register_rest_route(
			self::NS,
			'/tests/(?P<id>[0-9a-fA-F-]{36})',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'test_events' ),
					'permission_callback' => $auth,
					'args'                => $test_args,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'test_cleanup' ),
					'permission_callback' => $auth,
					'args'                => $test_args,
				),
			)
		);
	}

	/**
	 * Permission callback: valid api-scope token that has not been used before.
	 *
	 * @return true|WP_Error
	 */
	public static function authorize() {
		$claims = FormTester_Auth::verify( FormTester_Auth::header_token(), FormTester_Auth::SCOPE_API );
		if ( is_wp_error( $claims ) ) {
			return $claims;
		}
		if ( ! FormTester_Store::consume_nonce( (string) $claims['jti'], (int) $claims['exp'] ) ) {
			return new WP_Error( 'formtester_replay', 'Token already used.', array( 'status' => 401 ) );
		}
		// Signed claims keep the service URL (for update pings) and test server IP current.
		if ( ! empty( $claims['api_base'] ) ) {
			FormTester_Settings::update_api_base( (string) $claims['api_base'] );
		}
		if ( ! empty( $claims['agent_ip'] ) ) {
			FormTester_Security::learn_agent_ip( (string) $claims['agent_ip'] );
		}
		nocache_headers();
		return true;
	}

	/**
	 * GET /status
	 */
	public static function status(): WP_REST_Response {
		global $wp_version;

		$adapters = array_keys( FormTester_Plugin::instance()->adapters() );

		$data = array(
			'plugin_version' => FORMTESTER_VERSION,
			'wp_version'     => $wp_version,
			'php_version'    => PHP_VERSION,
			'site_url'       => home_url(),
			'adapters'       => $adapters,
			'mail_mode'      => FormTester_Settings::mail_mode(),
			'last_update'    => FormTester_Updates::last(),
			'allowlisted_in' => FormTester_Security::applied_to(),
			'woocommerce'    => null,
		);

		$woo = FormTester_Plugin::instance()->adapters()['woocommerce'] ?? null;
		if ( $woo instanceof FormTester_Adapter_WooCommerce ) {
			$data['woocommerce'] = $woo->store_info();
		}

		return new WP_REST_Response( $data );
	}

	/**
	 * GET /forms
	 */
	public static function forms(): WP_REST_Response {
		$forms = array();
		foreach ( FormTester_Plugin::instance()->adapters() as $adapter ) {
			foreach ( $adapter->list_forms() as $form ) {
				$form['adapter'] = $adapter->id();
				$form['pages']   = $adapter->find_pages( (string) $form['id'] );
				$forms[]         = $form;
			}
		}
		return new WP_REST_Response(
			array(
				'forms'     => $forms,
				'site_urls' => FormTester_Pages::site_urls(),
			)
		);
	}

	/**
	 * GET /tests/{id}
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function test_events( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'test_id' => $request['id'],
				'events'  => FormTester_Store::for_test( (string) $request['id'] ),
			)
		);
	}

	/**
	 * DELETE /tests/{id}
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function test_cleanup( WP_REST_Request $request ): WP_REST_Response {
		$removed = FormTester_Plugin::instance()->cleanup_test( (string) $request['id'] );
		return new WP_REST_Response(
			array(
				'test_id' => $request['id'],
				'removed' => (object) $removed,
			)
		);
	}
}
