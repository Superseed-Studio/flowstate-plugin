<?php
/**
 * Allowlists the test server's IP in security plugins, so firewalls and lockouts
 * don't block test runs while staying on for everyone else.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wordfence, AIOS (firewall allowlist), and Defender store an allowlist that
 * their firewall reads before WordPress loads, so the IP is added to their
 * settings (and removed again if it changes). Solid Security offers a runtime
 * filter, so nothing is stored for it.
 */
final class FlowState_Security {

	const OPT_AGENT_IP = 'flowstate_agent_ip';
	const OPT_ENABLED  = 'flowstate_allowlist_ip';
	const OPT_APPLIED  = 'flowstate_allowlisted';

	/**
	 * Registers hooks.
	 */
	public static function init(): void {
		add_filter( 'itsec_white_ips', array( __CLASS__, 'solid_white_ips' ) );
		add_action( 'activated_plugin', array( __CLASS__, 'sync' ) );
		add_action( FlowState_Plugin::CRON_HOOK, array( __CLASS__, 'sync' ) );
	}

	/**
	 * Agent IP learned from signed tokens, or ''.
	 */
	public static function agent_ip(): string {
		$ip = (string) get_option( self::OPT_AGENT_IP, '' );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Whether allowlisting is turned on (default yes).
	 */
	public static function enabled(): bool {
		// On by default; the WordPress.org build leaves other plugins' settings alone until an admin opts in.
		return (bool) get_option( self::OPT_ENABLED, ! defined( 'FLOWSTATE_DIRECTORY_BUILD' ) );
	}

	/**
	 * Stores the agent IP from a verified token and re-syncs if it changed.
	 *
	 * @param string $ip IP address.
	 */
	public static function learn_agent_ip( string $ip ): void {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || self::agent_ip() === $ip ) {
			return;
		}
		update_option( self::OPT_AGENT_IP, $ip, false );
		self::sync();
	}

	/**
	 * Solid Security: allowlist at runtime.
	 *
	 * @param array $ips Allowlisted IPs.
	 */
	public static function solid_white_ips( $ips ) {
		$ip = self::enabled() ? self::agent_ip() : '';
		if ( $ip ) {
			$ips   = is_array( $ips ) ? $ips : array();
			$ips[] = $ip;
		}
		return $ips;
	}

	/**
	 * Adds the current agent IP to each installed plugin's allowlist and removes
	 * any IP this plugin added earlier that is no longer current.
	 */
	public static function sync(): void {
		$current = self::enabled() ? self::agent_ip() : '';
		$applied = (array) get_option( self::OPT_APPLIED, array() );

		foreach ( self::stores() as $name => $store ) {
			if ( ! $store['available']() ) {
				continue;
			}
			$previous = (string) ( $applied[ $name ] ?? '' );
			$list     = $store['get']();
			if ( $previous && $previous !== $current ) {
				$list = array_values( array_diff( $list, array( $previous ) ) );
			}
			if ( $current && ! in_array( $current, $list, true ) ) {
				$list[] = $current;
			}
			if ( $list !== $store['get']() ) {
				$store['set']( $list );
			}
			if ( $current ) {
				$applied[ $name ] = $current;
			} else {
				unset( $applied[ $name ] );
			}
		}

		update_option( self::OPT_APPLIED, $applied, false );
	}

	/**
	 * Removes every IP this plugin added (deactivation or uninstall).
	 */
	public static function remove_all(): void {
		update_option( self::OPT_ENABLED, false, false );
		self::sync();
	}

	/**
	 * Plugins where the IP is currently allowlisted, for the settings screen.
	 *
	 * @return string[]
	 */
	public static function applied_to(): array {
		$applied = (array) get_option( self::OPT_APPLIED, array() );
		$labels  = array( 'wordfence' => 'Wordfence', 'aios' => 'All-In-One Security (firewall)', 'defender' => 'Defender' );
		$names   = array();
		foreach ( $applied as $key => $ip ) {
			if ( $ip === self::agent_ip() && isset( $labels[ $key ] ) ) {
				$names[] = $labels[ $key ];
			}
		}
		if ( self::enabled() && self::agent_ip() && ( defined( 'ITSEC_VERSION' ) || class_exists( 'ITSEC_Core' ) ) ) {
			$names[] = 'Solid Security';
		}
		return $names;
	}

	/**
	 * Security and firewall plugins active on this site, by name. Reported to the service so a
	 * blocked test can name the likely cause. Detection only: nothing is changed here.
	 *
	 * @return string[]
	 */
	public static function active_plugins(): array {
		$checks = array(
			'Wordfence'                 => defined( 'WORDFENCE_VERSION' ),
			'Solid Security'            => defined( 'ITSEC_VERSION' ) || class_exists( 'ITSEC_Core' ),
			'All-In-One Security'       => defined( 'AIO_WP_SECURITY_VERSION' ),
			'Defender'                  => defined( 'DEFENDER_VERSION' ) || class_exists( 'WP_Defender\\Defender' ),
			'Sucuri Security'           => defined( 'SUCURISCAN_INIT' ) || defined( 'SUCURISCAN' ),
			'Shield Security'           => defined( 'ICWP_WPSF_FULL_PATH' ) || class_exists( 'ICWP_WPSF_Shield_Security' ),
			'Jetpack Protect'           => defined( 'JETPACK_PROTECT_VERSION' ),
			'NinjaFirewall'             => defined( 'NFW_ENGINE_VERSION' ),
			'WP Cerber'                 => defined( 'CERBER_VER' ),
			'BBQ Firewall'              => defined( 'BBQ_VERSION' ),
			'MalCare'                   => defined( 'MCDATAPATH' ) || class_exists( 'MCWPAction' ),
			'Cloudflare (WordPress plugin)' => defined( 'CLOUDFLARE_PLUGIN_DIR' ),
		);
		return array_keys( array_filter( $checks ) );
	}

	/**
	 * Allowlist accessors per plugin.
	 *
	 * @return array<string,array{available:callable,get:callable,set:callable}>
	 */
	private static function stores(): array {
		$lines = static function ( $text ): array {
			return array_values( array_filter( array_map( 'trim', preg_split( '/[\s,]+/', (string) $text ) ) ) );
		};

		return array(
			'wordfence' => array(
				'available' => static fn() => class_exists( 'wfConfig' ),
				'get'       => static fn() => $lines( wfConfig::get( 'whitelisted', '' ) ),
				'set'       => static function ( array $ips ) {
					wfConfig::set( 'whitelisted', implode( ',', $ips ) );
				},
			),
			'aios'      => array(
				'available' => static fn() => class_exists( 'AIOS_Firewall_Resource' ),
				'get'       => static function () use ( $lines ): array {
					$list = AIOS_Firewall_Resource::request( AIOS_Firewall_Resource::ALLOW_LIST );
					$ips  = $list::get_ips();
					return is_array( $ips ) ? array_values( array_filter( array_map( 'trim', $ips ) ) ) : $lines( $ips );
				},
				'set'       => static function ( array $ips ) {
					$list = AIOS_Firewall_Resource::request( AIOS_Firewall_Resource::ALLOW_LIST );
					$list::add_ips( $ips ? $ips : '' );
				},
			),
			'defender'  => array(
				'available' => static fn() => function_exists( 'wd_di' ) && class_exists( '\WP_Defender\Model\Setting\Blacklist_Lockout' ),
				'get'       => static fn() => array_values( (array) wd_di()->get( '\WP_Defender\Model\Setting\Blacklist_Lockout' )->get_list( 'allowlist' ) ),
				'set'       => static function ( array $ips ) {
					$model               = wd_di()->get( '\WP_Defender\Model\Setting\Blacklist_Lockout' );
					$model->ip_whitelist = implode( PHP_EOL, $ips );
					$model->save();
				},
			),
		);
	}
}
