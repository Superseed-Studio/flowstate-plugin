<?php
/**
 * Plugin bootstrap.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires components together.
 */
final class FormTester_Plugin {

	const CRON_HOOK = 'formtester_cleanup';

	/**
	 * Tests older than this (seconds) are cleaned up even if the runner never asked.
	 */
	const STALE_AFTER = HOUR_IN_SECONDS;

	/**
	 * Singleton.
	 *
	 * @var FormTester_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Available adapters, keyed by ID.
	 *
	 * @var FormTester_Adapter[]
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
		FormTester_Mail::init();
		FormTester_Updater::init();
		FormTester_Updates::init();
		FormTester_Security::init();

		add_action( 'plugins_loaded', array( $this, 'load_adapters' ), 20 );
		add_action( 'send_headers', array( $this, 'no_cache_for_tests' ) );
		add_action( 'rest_api_init', array( 'FormTester_API', 'register_routes' ) );
		add_action( self::CRON_HOOK, array( $this, 'cleanup_stale' ) );

		if ( is_admin() ) {
			add_action( 'plugins_loaded', array( 'FormTester_Admin', 'init' ) );
		}
	}

	/**
	 * Activation: tables and cron.
	 */
	public static function activate(): void {
		FormTester_Store::install();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Deactivation: cron.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		FormTester_Security::remove_all(); // Take the test server's IP back out of security plugins.
	}

	/**
	 * Instantiates adapters for installed form plugins.
	 */
	public function load_adapters(): void {
		if ( get_option( 'formtester_db_version' ) !== FormTester_Store::DB_VERSION ) {
			FormTester_Store::install();
		}

		FormTester_Antispam::init();

		$classes = array(
			'FormTester_Adapter_CF7',
			'FormTester_Adapter_GravityForms',
			'FormTester_Adapter_WPForms',
			'FormTester_Adapter_Forminator',
			'FormTester_Adapter_FluentForms',
			'FormTester_Adapter_NinjaForms',
			'FormTester_Adapter_Formidable',
			'FormTester_Adapter_EverestForms',
			'FormTester_Adapter_WSForm',
			'FormTester_Adapter_WooCommerce',
		);

		/**
		 * Filters adapter class names. Add your own FormTester_Adapter subclasses here.
		 *
		 * @param string[] $classes Class names.
		 */
		$classes = apply_filters( 'formtester_adapters', $classes );

		foreach ( $classes as $class ) {
			if ( ! class_exists( $class ) || ! is_subclass_of( $class, 'FormTester_Adapter' ) ) {
				continue;
			}
			$adapter = new $class();
			if ( ! $adapter->is_available() ) {
				continue;
			}
			$this->adapters[ $adapter->id() ] = $adapter;
			$adapter->register_global_hooks();
			if ( FormTester_Context::is_test() ) {
				$adapter->register_test_hooks();
			}
		}
	}

	/**
	 * Active adapters.
	 *
	 * @return FormTester_Adapter[]
	 */
	public function adapters(): array {
		return $this->adapters;
	}

	/**
	 * Keeps test responses out of page caches.
	 */
	public function no_cache_for_tests(): void {
		if ( ! FormTester_Context::is_test() ) {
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
		$events  = FormTester_Store::for_test( $test_id );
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

		FormTester_Store::delete_test( $test_id );
		return $removed;
	}

	/**
	 * Cron: cleans up tests the runner abandoned.
	 */
	public function cleanup_stale(): void {
		foreach ( FormTester_Store::stale_test_ids( self::STALE_AFTER ) as $test_id ) {
			$this->cleanup_test( $test_id );
		}
		FormTester_Store::purge_nonces();
	}
}
