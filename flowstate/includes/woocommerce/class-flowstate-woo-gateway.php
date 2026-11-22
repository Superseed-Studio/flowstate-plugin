<?php
/**
 * Test payment gateway. Loaded only after WooCommerce.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

if ( class_exists( 'WC_Payment_Gateway' ) && ! class_exists( 'FlowState_Woo_Gateway' ) ) {

	/**
	 * Completes payment immediately. Available only to verified test requests.
	 */
	class FlowState_Woo_Gateway extends WC_Payment_Gateway {

		/**
		 * Sets up the gateway.
		 */
		public function __construct() {
			$this->id                 = FlowState_Adapter_WooCommerce::GATEWAY_ID;
			$this->method_title       = __( 'FlowState test payment', 'flowstate' );
			$this->method_description = __( 'Used only by signed FlowState test runs. Real customers never see it.', 'flowstate' );
			$this->title              = __( 'Test payment', 'flowstate' );
			$this->description        = __( 'Automated test order. No money is taken.', 'flowstate' );
			$this->has_fields         = false;
			$this->supports           = array( 'products' );
			$this->enabled            = 'yes';
		}

		/**
		 * Only available during tests.
		 */
		public function is_available() {
			return FlowState_Context::is_test();
		}

		/**
		 * Marks the order paid.
		 *
		 * @param int $order_id Order ID.
		 */
		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || ! FlowState_Context::is_test() ) {
				return array( 'result' => 'failure' );
			}

			$order->payment_complete( 'flowstate-' . substr( FlowState_Context::test_id(), 0, 8 ) );
			$order->add_order_note( __( 'Paid with FlowState test payment.', 'flowstate' ) );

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
