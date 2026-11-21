<?php
/**
 * WooCommerce adapter: test payment gateway, order tagging and cleanup.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Test orders are paid with a gateway that only exists for signed test
 * requests, never reduce stock or fire webhooks, and are deleted afterwards.
 */
class FormTester_Adapter_WooCommerce extends FormTester_Adapter {

	const META_KEY   = '_formtester_test_id';
	const GATEWAY_ID = 'formtester';

	/**
	 * Orders already recorded in this request.
	 *
	 * @var array<int,bool>
	 */
	private $seen = array();

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'woocommerce';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_order' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_global_hooks(): void {
		require_once FORMTESTER_DIR . 'includes/woocommerce/class-formtester-woo-gateway.php';

		add_filter( 'woocommerce_payment_gateways', array( $this, 'add_gateway' ) );
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_available_gateways' ), PHP_INT_MAX );
		add_filter( 'woocommerce_can_reduce_order_stock', array( $this, 'skip_stock_reduction' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_webhook_should_deliver', array( $this, 'skip_webhooks' ), PHP_INT_MAX, 3 );
		add_action( 'woocommerce_blocks_payment_method_type_registration', array( $this, 'register_blocks_gateway' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_test_hooks(): void {
		add_action( 'woocommerce_checkout_order_created', array( $this, 'on_order_created' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_order_created' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 10, 4 );
	}

	/**
	 * Registers the gateway class.
	 *
	 * @param array $gateways Gateway class names.
	 */
	public function add_gateway( $gateways ) {
		// Invisible to visitors: registered only for tests and in wp-admin (order screens).
		if ( FormTester_Context::is_test() || is_admin() ) {
			$gateways[] = 'FormTester_Woo_Gateway';
		}
		return $gateways;
	}

	/**
	 * Hides the test gateway from real customers.
	 *
	 * @param array $gateways Available gateways.
	 */
	public function filter_available_gateways( $gateways ) {
		if ( is_array( $gateways ) && ! FormTester_Context::is_test() ) {
			unset( $gateways[ self::GATEWAY_ID ] );
		}
		return $gateways;
	}

	/**
	 * Registers the gateway with the block checkout.
	 *
	 * @param object $registry Payment method registry.
	 */
	public function register_blocks_gateway( $registry ): void {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}
		require_once FORMTESTER_DIR . 'includes/woocommerce/class-formtester-woo-blocks-gateway.php';
		$registry->register( new FormTester_Woo_Blocks_Gateway() );
	}

	/**
	 * Whether an order was created by a test.
	 *
	 * @param WC_Order|int|null $order Order or ID.
	 */
	public static function is_test_order( $order ): bool {
		if ( is_numeric( $order ) ) {
			$order = wc_get_order( (int) $order );
		}
		return $order instanceof WC_Order && '' !== (string) $order->get_meta( self::META_KEY );
	}

	/**
	 * Test orders never change stock.
	 *
	 * @param bool     $can   Whether stock can be reduced.
	 * @param WC_Order $order Order.
	 */
	public function skip_stock_reduction( $can, $order ) {
		return self::is_test_order( $order ) ? false : $can;
	}

	/**
	 * Test orders never trigger webhooks.
	 *
	 * @param bool       $should  Whether to deliver.
	 * @param WC_Webhook $webhook Webhook.
	 * @param mixed      $arg     Resource ID.
	 */
	public function skip_webhooks( $should, $webhook, $arg ) {
		if ( $should && is_object( $webhook ) && method_exists( $webhook, 'get_resource' ) && 'order' === $webhook->get_resource() && is_numeric( $arg ) && self::is_test_order( (int) $arg ) ) {
			return false;
		}
		return $should;
	}

	/**
	 * Tags a new order with the test ID and records it.
	 *
	 * @param WC_Order $order Order.
	 */
	public function on_order_created( $order ): void {
		if ( ! $order instanceof WC_Order || isset( $this->seen[ $order->get_id() ] ) ) {
			return;
		}
		$this->seen[ $order->get_id() ] = true;

		$order->update_meta_data( self::META_KEY, FormTester_Context::test_id() );
		$order->save();

		$this->record_order( $order, $order->get_status() );
	}

	/**
	 * Records status changes of test orders.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public function on_status_changed( $order_id, $from, $to, $order ): void {
		if ( $order instanceof WC_Order && self::is_test_order( $order ) ) {
			$this->record_order( $order, (string) $to );
		}
	}

	/**
	 * Stores an order event.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $status Status.
	 */
	private function record_order( WC_Order $order, string $status ): void {
		FormTester_Store::record(
			FormTester_Store::TYPE_ORDER,
			$this->id(),
			array(
				'order_id'       => $order->get_id(),
				'status'         => $status,
				'total'          => (string) $order->get_total(),
				'currency'       => $order->get_currency(),
				'payment_method' => $order->get_payment_method(),
				'items'          => array_values(
					array_map(
						static function ( $item ) {
							return array(
								'name' => $item->get_name(),
								'qty'  => $item->get_quantity(),
							);
						},
						$order->get_items()
					)
				),
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function cleanup( array $events ): int {
		$ids = array_unique(
			array_filter(
				array_map(
					static function ( $event ) {
						return (int) ( $event['payload']['order_id'] ?? 0 );
					},
					$events
				)
			)
		);

		$removed = 0;
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order instanceof WC_Order && self::is_test_order( $order ) ) {
				$order->delete( true );
				++$removed;
			}
		}
		return $removed;
	}

	/**
	 * Store details the runner needs to build a checkout flow.
	 */
	public function store_info(): array {
		$checkout_id = (int) wc_get_page_id( 'checkout' );
		$product     = null;

		$candidates = wc_get_products(
			array(
				'status'       => 'publish',
				'type'         => 'simple',
				'stock_status' => 'instock',
				'limit'        => 10,
				'orderby'      => 'date',
				'order'        => 'ASC',
			)
		);
		foreach ( $candidates as $candidate ) {
			if ( $candidate->is_purchasable() && $candidate->is_visible() ) {
				$product = array(
					'id'    => $candidate->get_id(),
					'name'  => $candidate->get_name(),
					'url'   => $candidate->get_permalink(),
					'price' => $candidate->get_price(),
				);
				break;
			}
		}

		return array(
			'version'        => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'checkout_url'   => wc_get_checkout_url(),
			'cart_url'       => wc_get_cart_url(),
			'block_checkout' => $checkout_id > 0 && has_block( 'woocommerce/checkout', $checkout_id ),
			'coming_soon'    => 'yes' === get_option( 'woocommerce_coming_soon', 'no' ),
			'product'        => $product,
		);
	}
}
