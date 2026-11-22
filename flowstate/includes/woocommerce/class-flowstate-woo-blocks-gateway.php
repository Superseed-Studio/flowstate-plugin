<?php
/**
 * Block checkout integration for the test gateway.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

/**
 * Exposes the test gateway to the Cart and Checkout blocks during tests.
 */
final class FlowState_Woo_Blocks_Gateway extends AbstractPaymentMethodType {

	/**
	 * Payment method name.
	 *
	 * @var string
	 */
	protected $name = 'flowstate';

	/**
	 * No settings to load.
	 */
	public function initialize() {}

	/**
	 * Active only during tests.
	 */
	public function is_active() {
		return FlowState_Context::is_test();
	}

	/**
	 * Script that registers the method client-side.
	 */
	public function get_payment_method_script_handles() {
		wp_register_script(
			'flowstate-blocks-gateway',
			FLOWSTATE_URL . 'assets/js/blocks-gateway.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ),
			FLOWSTATE_VERSION,
			true
		);
		return array( 'flowstate-blocks-gateway' );
	}

	/**
	 * Data passed to the script as "flowstate_data".
	 */
	public function get_payment_method_data() {
		return array(
			'title'       => __( 'Test payment', 'flowstate' ),
			'description' => __( 'Automated test order. No money is taken.', 'flowstate' ),
			'supports'    => array( 'products' ),
		);
	}
}
