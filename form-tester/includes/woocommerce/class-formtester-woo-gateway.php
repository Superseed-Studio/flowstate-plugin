<?php
/**
 * Test payment gateway. Loaded only after WooCommerce.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'WC_Payment_Gateway' ) && ! class_exists( 'FormTester_Woo_Gateway' ) ) {

	/**
	 * Completes payment immediately. Available only to verified test requests.
	 */
	class FormTester_Woo_Gateway extends WC_Payment_Gateway {

		/**
		 * Sets up the gateway.
		 */
		public function __construct() {
			$this->id                 = FormTester_Adapter_WooCommerce::GATEWAY_ID;
			$this->method_title       = __( 'Form Tester test payment', 'form-tester' );
			$this->method_description = __( 'Used only by signed Form Tester test runs. Real customers never see it.', 'form-tester' );
			$this->title              = __( 'Test payment', 'form-tester' );
			$this->description        = __( 'Automated test order. No money is taken.', 'form-tester' );
			$this->has_fields         = false;
			$this->supports           = array( 'products' );
			$this->enabled            = 'yes';
		}

		/**
		 * Only available during tests.
		 */
		public function is_available() {
			return FormTester_Context::is_test();
		}

		/**
		 * Marks the order paid.
		 *
		 * @param int $order_id Order ID.
		 */
		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || ! FormTester_Context::is_test() ) {
				return array( 'result' => 'failure' );
			}

			$order->payment_complete( 'formtester-' . substr( FormTester_Context::test_id(), 0, 8 ) );
			$order->add_order_note( __( 'Paid with Form Tester test payment.', 'form-tester' ) );

			if ( function_exists( 'WC' ) && WC()->cart ) {
				WC()->cart->empty_cart();
			}

			return array(
				'result'   => 'success',
				'redirect' => $this->get_return_url( $order ),
			);
		}
	}
}
