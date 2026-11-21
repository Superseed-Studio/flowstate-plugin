<?php
/**
 * Block checkout integration for the test gateway.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Exposes the test gateway to the Cart and Checkout blocks during tests.
 */
final class FormTester_Woo_Blocks_Gateway extends AbstractPaymentMethodType {

	/**
	 * Payment method name.
	 *
	 * @var string
	 */
	protected $name = 'formtester';

	/**
	 * No settings to load.
	 */
	public function initialize() {}

	/**
	 * Active only during tests.
	 */
	public function is_active() {
		return FormTester_Context::is_test();
	}

	/**
	 * Script that registers the method client-side.
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'formtester-blocks-gateway',
			FORMTESTER_URL . 'assets/js/blocks-gateway.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ),
			FORMTESTER_VERSION,
			true
		);
		return array( 'formtester-blocks-gateway' );
	}

	/**
	 * Data passed to the script as "formtester_data".
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => __( 'Test payment', 'form-tester' ),
			'description' => __( 'Automated test order. No money is taken.', 'form-tester' ),
			'supports'    => array( 'products' ),
		);
	}
}
