<?php
/**
 * Plugin bootstrap.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires components together.
 */
final class FlowState_Plugin {

	const CRON_HOOK = 'flowstate_cleanup';

	/**
	 * Tests older than this (seconds) are cleaned up even if the runner never asked.
	 */
	const STALE_AFTER = HOUR_IN_SECONDS;

	/**
	 * Singleton.
	 *
	 * @var FlowState_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Available adapters, keyed by ID.
	 *
	 * @var FlowState_Adapter[]
	 */
	private $adapters = array();

	/**
	 * Returns the singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 */
	private function __construct() {
		FlowState_Mail::init();
		if ( class_exists( 'FlowState_Updater' ) ) {
			FlowState_Updater::init();
		}
		FlowState_Updates::init();
		FlowState_Security::init();

		add_action( 'plugins_loaded', array( $this, 'load_adapters' ), 20 );
		add_action( 'send_headers', array( $this, 'no_cache_for_tests' ) );
		add_action( 'rest_api_init', array( 'FlowState_API', 'register_routes' ) );
		add_action( self::CRON_HOOK, array( $this, 'cleanup_stale' ) );

		if ( is_admin() ) {
			add_action( 'plugins_loaded', array( 'FlowState_Admin', 'init' ) );
			add_action( 'plugins_loaded', array( 'FlowState_Onboarding', 'init' ) );
		}
	}

	/**
	 * Activation: tables and cron.
	 */
	public static function activate(): void {
		FlowState_Store::install();
		set_transient( FlowState_Settings::TRANSIENT_ACTIVATED, 1, MINUTE_IN_SECONDS ); // Sends the admin to the Connect tab.
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Deactivation: cron.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		FlowState_Security::remove_all(); // Take the test server's IP back out of security plugins.
	}

	/**
	 * Instantiates adapters for installed form plugins.
	 */
	public function load_adapters(): void {
		if ( get_option( 'flowstate_db_version' ) !== FlowState_Store::DB_VERSION ) {
			FlowState_Store::install();
		}

		FlowState_Antispam::init();

		$classes = array(
			'FlowState_Adapter_CF7',
			'FlowState_Adapter_GravityForms',
			'FlowState_Adapter_WPForms',
			'FlowState_Adapter_Forminator',
			'FlowState_Adapter_FluentForms',
			'FlowState_Adapter_NinjaForms',
			'FlowState_Adapter_Formidable',
			'FlowState_Adapter_EverestForms',
			'FlowState_Adapter_WSForm',
			'FlowState_Adapter_ElementorPro',
			'FlowState_Adapter_WooCommerce',
		);

		/**
		 * Filters adapter class names. Add your own FlowState_Adapter subclasses here.
		 *
		 * @param string[] $classes Class names.
		 */
		$classes = apply_filters( 'flowstate_adapters', $classes );

		foreach ( $classes as $class ) {
			if ( ! class_exists( $class ) || ! is_subclass_of( $class, 'FlowState_Adapter' ) ) {
				continue;
			}
			$adapter = new $class();
			if ( ! $adapter->is_available() ) {
				continue;
			}
			$this->adapters[ $adapter->id() ] = $adapter;
			$adapter->register_global_hooks();
			if ( FlowState_Context::is_test() ) {
				$adapter->register_test_hooks();
			}
		}
	}

	/**
	 * Active adapters.
	 *
	 * @return FlowState_Adapter[]
	 */
	public function adapters(): array {
		return $this->adapters;
	}

	/**
	 * Keeps test responses out of page caches.
	 */
	public function no_cache_for_tests(): void {
		if ( ! FlowState_Context::is_test() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Cache plugin convention.
		}
		nocache_headers();
	}

	/**
	 * Removes everything a test created.
	 *
	 * @param string $test_id Test ID.
	 * @return array<string,int> Items removed per adapter.
	 */
	public function cleanup_test( string $test_id ): array {
		$events  = FlowState_Store::for_test( $test_id );
		$removed = array();

		foreach ( $this->adapters as $id => $adapter ) {
			$own = array_values(
				array_filter(
					$events,
					static function ( $event ) use ( $id ) {
						return $event['source'] === $id;
					}
				)
			);
			if ( $own ) {
				try {
					$removed[ $id ] = $adapter->cleanup( $own );
				} catch ( \Throwable $e ) {
					$removed[ $id ] = 0;
				}
			}
		}

		FlowState_Store::delete_test( $test_id );
		return $removed;
	}

	/**
	 * Cron: cleans up tests the runner abandoned.
	 */
	public function cleanup_stale(): void {
		foreach ( FlowState_Store::stale_test_ids( self::STALE_AFTER ) as $test_id ) {
			$this->cleanup_test( $test_id );
		}
		FlowState_Store::purge_nonces();
	}
}
