<?php
/**
 * Settings screen.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * Top-level FlowState menu.
 */
final class FlowState_Admin {

	const SLUG = 'flowstate';

	/**
	 * Hooks admin screens.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
		add_action( 'admin_post_flowstate_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_flowstate_check_updates', array( __CLASS__, 'check_updates' ) );
		add_action( 'admin_post_flowstate_connect_start', array( __CLASS__, 'connect_start' ) );
		add_action( 'admin_init', array( __CLASS__, 'connect_return' ) );
		add_action( 'admin_init', array( __CLASS__, 'activation_redirect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'connect_notice' ) );
		add_action( 'admin_post_flowstate_dismiss_notice', array( __CLASS__, 'dismiss_notice' ) );
		add_action( 'wp_ajax_flowstate_board', array( __CLASS__, 'ajax_board' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FLOWSTATE_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	const TABS = array( 'monitor', 'connect', 'settings', 'logs' );

	/**
	 * Tab to show: ?tab=connect|settings|logs, Connect by default.
	 */
	private static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$default = FlowState_Settings::connection() ? 'monitor' : 'connect';
		return in_array( $tab, self::TABS, true ) ? $tab : $default;
	}

	/**
	 * URL of one tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 */
	public static function tab_url( string $tab, array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * First screen after activating the plugin: the setup wizard (the Connect tab if setup was done or skipped). Skipped when several plugins are
	 * activated at once, as WordPress does for its own redirect.
	 */
	public static function activation_redirect(): void {
		if ( ! get_transient( FlowState_Settings::TRANSIENT_ACTIVATED ) ) {
			return;
		}
		delete_transient( FlowState_Settings::TRANSIENT_ACTIVATED );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads WordPress's own flag.
		if ( isset( $_GET['activate-multi'] ) || wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_safe_redirect( FlowState_Settings::connection() || get_option( FlowState_Onboarding::OPT_DONE ) ? self::tab_url( FlowState_Settings::connection() ? 'monitor' : 'connect' ) : FlowState_Onboarding::url() );
		exit;
	}

	const META_NOTICE_DISMISSED = 'flowstate_connect_notice_dismissed';

	/**
	 * URL that starts the Connect handshake (opened in a new tab).
	 */
	public static function connect_start_url( bool $wizard = false ): string {
		$url = admin_url( 'admin-post.php?action=flowstate_connect_start' . ( $wizard ? '&wizard=1' : '' ) );
		return wp_nonce_url( $url, 'flowstate_connect_start' );
	}

	/**
	 * "FlowState is installed: Connect" box. Used as an admin notice and at the top of the Connect tab.
	 *
	 * @param bool $dismissible Show the dismiss link (admin notice only).
	 */
	private static function connect_box( bool $dismissible ): void {
		?>
		<div class="notice notice-info flowstate-connect-box" style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;padding:14px 16px;border-left-color:#171717">
			<img src="<?php echo esc_url( FLOWSTATE_URL . 'assets/images/flowstate-mark.svg' ); ?>" alt="" width="40" height="40" style="border-radius:9px;flex:none">
			<div style="flex:1;min-width:240px">
				<p style="margin:0;font-size:14px"><strong><?php esc_html_e( 'FlowState is installed', 'flowstate' ); ?></strong></p>
				<p style="margin:4px 0 0"><?php esc_html_e( 'Connect it to start testing your forms. It takes about a minute.', 'flowstate' ); ?></p>
			</div>
			<p style="margin:0;display:flex;gap:12px;align-items:center">
				<a class="button button-primary button-hero" style="min-height:44px" href="<?php echo esc_url( self::connect_start_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Connect to FlowState', 'flowstate' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'flowstate' ); ?></span></a>
				<?php if ( $dismissible ) : ?>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=flowstate_dismiss_notice' ), 'flowstate_dismiss_notice' ) ); ?>"><?php esc_html_e( 'Not now', 'flowstate' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Until the site is connected: a reminder on the Dashboard and Plugins screens (admins only,
	 * dismissible per user). Nothing is sent anywhere until the admin clicks Connect.
	 */
	public static function connect_notice(): void {
		if ( FlowState_Settings::connection() || ! current_user_can( 'manage_options' ) || get_user_meta( get_current_user_id(), self::META_NOTICE_DISMISSED, true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		self::connect_box( true );
	}

	/**
	 * "Not now" on the reminder.
	 */
	public static function dismiss_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'flowstate' ), 403 );
		}
		check_admin_referer( 'flowstate_dismiss_notice' );
		update_user_meta( get_current_user_id(), self::META_NOTICE_DISMISSED, 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * URL that forces an update check.
	 *
	 * @param string $return_to Where to go afterwards.
	 */
	private static function check_updates_url( string $return_to ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => 'flowstate_check_updates', 'return_to' => rawurlencode( $return_to ) ), admin_url( 'admin-post.php' ) ), 'flowstate_check_updates' );
	}

	/**
	 * Adds "Check for updates" under the plugin on the Plugins screen.
	 *
	 * @param array  $meta Row meta links.
	 * @param string $file Plugin basename.
	 */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( FLOWSTATE_FILE ) === $file && current_user_can( 'update_plugins' ) ) {
			$meta[] = '<a href="' . esc_url( self::check_updates_url( 'plugins.php' ) ) . '">' . esc_html__( 'Check for updates', 'flowstate' ) . '</a>';
		}
		return $meta;
	}

	/**
	 * Clears cached release info and re-runs WordPress's plugin update check.
	 */
	public static function check_updates(): void {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'flowstate' ), 403 );
		}
		check_admin_referer( 'flowstate_check_updates' );

		FlowState_Updater::clear_cache();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();

		$return_to = isset( $_GET['return_to'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['return_to'] ) ) ) : 'plugins.php';
		$allowed   = array( 'plugins.php', 'admin.php?page=' . self::SLUG . '&tab=settings' );
		wp_safe_redirect( admin_url( in_array( $return_to, $allowed, true ) ? $return_to : 'plugins.php' ) );
		exit;
	}

	/**
	 * Adds the top-level FlowState menu with one entry per screen.
	 */
	public static function menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><g fill="none" stroke="#a7aaad" stroke-width="1.9" stroke-linecap="round"><path d="M3 6.4c1.9-2.1 3.8-2.1 5.7 0s3.8 2.1 5.7 0 2.6-1.4 2.6-1.4"/><path d="M3 10.6c1.9-1.2 3.8-1.2 5.7 0s3.8 1.2 5.7 0 2.6-.6 2.6-.6"/><path d="M3 14.4h14"/></g></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Inline menu icon.
		add_menu_page( __( 'FlowState', 'flowstate' ), __( 'FlowState', 'flowstate' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ), $icon, 58 );
		$subs = array(
			'monitor'  => __( 'Monitor', 'flowstate' ),
			'connect'  => __( 'Connect', 'flowstate' ),
			'settings' => __( 'Settings', 'flowstate' ),
			'logs'     => __( 'Logs', 'flowstate' ),
		);
		foreach ( $subs as $tab => $label ) {
			add_submenu_page( self::SLUG, $label . ' ‹ ' . __( 'FlowState', 'flowstate' ), $label, 'manage_options', 'monitor' === $tab ? self::SLUG : self::SLUG . '&tab=' . $tab, 'monitor' === $tab ? array( __CLASS__, 'render' ) : '__return_null' );
		}
	}

	/**
	 * Highlights the submenu entry that matches the open tab.
	 *
	 * @param string|null $file Current submenu file.
	 */
	public static function submenu_file( $file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( isset( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			$tab = self::current_tab();
			return 'monitor' === $tab ? self::SLUG : self::SLUG . '&tab=' . $tab;
		}
		return $file;
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::tab_url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'flowstate' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings page URL.
	 */
	private static function settings_url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Step 1 of "Connect": remember a random state for 10 minutes and send the admin to the
	 * service, which asks them to confirm and sends them back here with a one-time code.
	 */
	public static function connect_start(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'flowstate' ), 403 );
		}
		check_admin_referer( 'flowstate_connect_start' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked above.
		if ( ! empty( $_GET['wizard'] ) ) {
			set_transient( FlowState_Onboarding::TRANSIENT_WIZARD, 1, 30 * MINUTE_IN_SECONDS );
		}
		$state = wp_generate_password( 32, false, false );
		set_transient( FlowState_Settings::TRANSIENT_CONNECT_STATE, array( 'state' => $state, 'user' => get_current_user_id() ), 10 * MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array(
				'site_url'  => apply_filters( 'flowstate_site_url', home_url() ),
				'site_name' => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'return'    => self::tab_url( 'connect' ),
				'state'     => $state,
			),
			FlowState_Settings::service_url() . '/connect'
		);
		// The service is a fixed, trusted URL (not user input), so a plain redirect is intended.
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		wp_redirect( $url );
		exit;
	}

	/**
	 * Step 2: back from the service with ?flowstate_code=…&state=…. The state must match the one
	 * stored for this admin (this is what stops someone linking your site to their account), then
	 * the code is swapped for the connection key server to server.
	 */
	public static function connect_return(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The state parameter is the CSRF check, below.
		if ( ! isset( $_GET['page'], $_GET['flowstate_code'] ) || self::SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$code  = sanitize_text_field( wp_unslash( (string) $_GET['flowstate_code'] ) );
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['state'] ) ) : '';
		// phpcs:enable
		$stored = get_transient( FlowState_Settings::TRANSIENT_CONNECT_STATE );
		delete_transient( FlowState_Settings::TRANSIENT_CONNECT_STATE ); // One try per state.

		$wizard = (bool) get_transient( FlowState_Onboarding::TRANSIENT_WIZARD );
		$notice = 'connect_state';
		if ( is_array( $stored ) && '' !== $state && hash_equals( (string) $stored['state'], $state ) && (int) $stored['user'] === get_current_user_id() ) {
			$notice = 'connect_failed';
			$res    = wp_remote_post(
				FlowState_Settings::service_url() . '/api/connect/exchange',
				array(
					'timeout' => 20,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'code'     => $code,
							'site_url' => apply_filters( 'flowstate_site_url', home_url() ),
						)
					),
				)
			);
			if ( is_wp_error( $res ) ) {
				set_transient( FlowState_Settings::TRANSIENT_CONNECT_ERROR, $res->get_error_message(), MINUTE_IN_SECONDS );
			} else {
				$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
				if ( 200 === (int) wp_remote_retrieve_response_code( $res ) && is_array( $data ) && ! empty( $data['key'] ) ) {
					$result = FlowState_Settings::connect( (string) $data['key'] );
					if ( true === $result ) {
						$notice   = 'connected_auto';
						$continue = self::continue_url();
						if ( $wizard ) {
							delete_transient( FlowState_Onboarding::TRANSIENT_WIZARD );
							wp_safe_redirect( FlowState_Onboarding::url( 'done' ) );
							exit;
						}
						if ( $continue ) {
							// Carry on in the dashboard (choose a form, first test). The address comes from the
							// signed connection key and must be on the service's own host.
							// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
							wp_redirect( $continue );
							exit;
						}
					} else {
						set_transient( FlowState_Settings::TRANSIENT_CONNECT_ERROR, $result->get_error_message(), MINUTE_IN_SECONDS );
					}
				} else {
					$message = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : sprintf( 'HTTP %d', (int) wp_remote_retrieve_response_code( $res ) );
					set_transient( FlowState_Settings::TRANSIENT_CONNECT_ERROR, $message, MINUTE_IN_SECONDS );
				}
			}
		}

		if ( $wizard ) {
			delete_transient( FlowState_Onboarding::TRANSIENT_WIZARD );
			wp_safe_redirect( FlowState_Onboarding::url( 'connect', array( 'flowstate_notice' => $notice ) ) );
			exit;
		}
		// Redirect so the code and state leave the address bar.
		wp_safe_redirect( self::tab_url( 'connect', array( 'flowstate_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Dashboard address to continue onboarding after connecting, or '' when the stored service
	 * address isn't on the configured service host.
	 */
	public static function continue_url(): string {
		$conn = FlowState_Settings::connection();
		if ( ! $conn || empty( $conn['api_base'] ) || empty( $conn['site_id'] ) ) {
			return '';
		}
		$api_host     = wp_parse_url( $conn['api_base'], PHP_URL_HOST );
		$service_host = wp_parse_url( FlowState_Settings::service_url(), PHP_URL_HOST );
		if ( ! $api_host || strtolower( (string) $api_host ) !== strtolower( (string) $service_host ) ) {
			return '';
		}
		return trailingslashit( $conn['api_base'] ) . 'start/sites/' . rawurlencode( $conn['site_id'] );
	}

	/**
	 * Handles the settings form.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'flowstate' ), 403 );
		}
		check_admin_referer( 'flowstate_save' );

		$notice = 'saved';
		$tab    = isset( $_POST['tab'] ) && in_array( sanitize_key( wp_unslash( $_POST['tab'] ) ), self::TABS, true ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'settings';
		$action = isset( $_POST['flowstate_action'] ) ? sanitize_key( wp_unslash( $_POST['flowstate_action'] ) ) : 'save';

		if ( 'disconnect' === $action ) {
			FlowState_Settings::disconnect();
			$notice = 'disconnected';
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by connect().
			$key = isset( $_POST['connection_key'] ) ? trim( wp_unslash( (string) $_POST['connection_key'] ) ) : '';
			if ( '' !== $key ) {
				$result = FlowState_Settings::connect( $key );
				$notice = is_wp_error( $result ) ? 'badkey' : 'connected';
			}

			if ( 'settings' === $tab ) {
			$mode = isset( $_POST['mail_mode'] ) ? sanitize_key( wp_unslash( $_POST['mail_mode'] ) ) : FlowState_Settings::MAIL_CAPTURE;
			update_option( FlowState_Settings::OPT_MAIL_MODE, FlowState_Settings::MAIL_REDIRECT === $mode ? $mode : FlowState_Settings::MAIL_CAPTURE, false );

			$inbox = isset( $_POST['inbox'] ) ? sanitize_text_field( wp_unslash( $_POST['inbox'] ) ) : '';
			update_option( FlowState_Settings::OPT_INBOX, $inbox, false );

			update_option( FlowState_Settings::OPT_DISABLE_INTEGRATIONS, ! empty( $_POST['disable_integrations'] ), false );

			$allowlist = ! empty( $_POST['allowlist_ip'] );
			if ( FlowState_Security::enabled() !== $allowlist ) {
				update_option( FlowState_Security::OPT_ENABLED, $allowlist, false );
				FlowState_Security::sync();
			}
			}
		}

		wp_safe_redirect( self::tab_url( $tab, array( 'flowstate_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Renders the page: a header, notices and the current tab.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tab     = self::current_tab();
		$conn    = FlowState_Settings::connection();
		$notices = array(
			'saved'          => array( 'success', __( 'Settings saved.', 'flowstate' ) ),
			'connected'      => array( 'success', __( 'Site connected.', 'flowstate' ) ),
			'disconnected'   => array( 'success', __( 'Site disconnected.', 'flowstate' ) ),
			'connected_auto' => array( 'success', __( 'Connected to FlowState.', 'flowstate' ) ),
			'connect_state'  => array( 'error', __( 'The connect request expired or did not start from this site, so nothing was changed. Click Connect to FlowState to try again.', 'flowstate' ) ),
			'connect_failed' => array( 'error', __( 'Could not finish connecting.', 'flowstate' ) ),
			'badkey'         => array( 'error', __( 'That connection key is not valid. Copy it again from the FlowState dashboard.', 'flowstate' ) ),
		);
		$labels  = array(
			'monitor'  => __( 'Monitor', 'flowstate' ),
			'connect'  => __( 'Connect', 'flowstate' ),
			'settings' => __( 'Settings', 'flowstate' ),
			'logs'     => __( 'Logs', 'flowstate' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = isset( $_GET['flowstate_notice'] ) ? sanitize_key( wp_unslash( $_GET['flowstate_notice'] ) ) : '';
		?>
		<div class="wrap">
			<h1 style="display:flex;align-items:center;gap:10px"><img src="<?php echo esc_url( FLOWSTATE_URL . 'assets/images/flowstate-mark.svg' ); ?>" alt="" width="32" height="32" style="border-radius:7px"><?php esc_html_e( 'FlowState', 'flowstate' ); ?></h1>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'FlowState sections', 'flowstate' ); ?>">
				<?php foreach ( $labels as $id => $label ) : ?>
					<a href="<?php echo esc_url( self::tab_url( $id ) ); ?>" class="nav-tab <?php echo $id === $tab ? 'nav-tab-active' : ''; ?>"<?php echo $id === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible" style="margin-top:15px"><p><?php echo esc_html( $notices[ $notice ][1] ); ?>
					<?php
					if ( 'connect_failed' === $notice ) {
						$why = get_transient( FlowState_Settings::TRANSIENT_CONNECT_ERROR );
						delete_transient( FlowState_Settings::TRANSIENT_CONNECT_ERROR );
						echo $why ? ' ' . esc_html( (string) $why ) : '';
					}
					if ( 'connected_auto' === $notice && $conn && ! empty( $conn['api_base'] ) ) {
						echo ' <a class="button button-primary" href="' . esc_url( trailingslashit( $conn['api_base'] ) . 'sites/' . rawurlencode( $conn['site_id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Find forms now', 'flowstate' ) . '</a>';
					}
					?>
				</p></div>
			<?php endif; ?>

			<?php
			if ( 'monitor' === $tab ) {
				self::render_monitor_tab();
			} elseif ( 'settings' === $tab ) {
				self::render_settings_tab();
			} elseif ( 'logs' === $tab ) {
				self::render_logs_tab();
			} else {
				self::render_connect_tab( $conn );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Monitor tab: the live board. The columns are filled by PHP the first time and refreshed by
	 * a small script that asks admin-ajax for fresh markup every 15 seconds while the tab is visible.
	 */
	private static function render_monitor_tab(): void {
		?>
		<style>
			.fs-board { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:16px; align-items:start; margin-top:16px; }
			@media (max-width:1100px) { .fs-board { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
			@media (max-width:600px) { .fs-board { grid-template-columns:1fr; } }
			.fs-col { --tint:#8c8f94; border-radius:12px; padding:12px; min-height:120px; background:color-mix(in srgb, var(--tint) 10%, #fff); border:1px solid color-mix(in srgb, var(--tint) 35%, #dcdcde); }
			.fs-col.queued { --tint:#8c8f94; } .fs-col.testing { --tint:#dba617; } .fs-col.passed { --tint:#00a32a; } .fs-col.attention { --tint:#d63638; }
			.fs-col h2 { margin:0 0 10px 2px; font-size:14px; display:flex; align-items:center; gap:8px; }
			.fs-col h2 .dot { width:8px; height:8px; border-radius:50%; background:var(--tint); } .fs-col h2 .n { margin-left:auto; font-weight:400; color:#646970; }
			.fs-tile { background:#fff; border:1px solid #dcdcde; border-radius:8px; padding:9px 11px; margin-bottom:8px; }
			.fs-tile strong { display:block; } .fs-tile span { display:block; color:#646970; font-size:12px; margin-top:2px; word-break:break-word; }
			.fs-col.testing .fs-tile { animation:fs-pulse 1.6s ease-in-out infinite; }
			@keyframes fs-pulse { 50% { box-shadow:0 0 0 3px color-mix(in srgb, var(--tint) 35%, transparent); } }
			@media (prefers-reduced-motion:reduce) { .fs-col.testing .fs-tile { animation:none; } }
			.fs-empty { color:#646970; margin:4px 2px; font-size:13px; }
			.fs-status { display:inline-block; padding:1px 8px; border-radius:99px; font-size:12px; font-weight:600; background:#f0f0f1; color:#50575e; }
			.fs-status.passed { background:#d1f0da; color:#00561a; } .fs-status.failed, .fs-status.error { background:#fcdada; color:#8a1f20; }
			.fs-status.running { background:#fcf0c8; color:#6e4f00; } .fs-status.blocked, .fs-status.infra { background:#fcf0c8; color:#6e4f00; }
		</style>
		<p class="description" style="margin-top:12px"><?php esc_html_e( 'Where each test flow for this site is right now. Updates itself every 15 seconds.', 'flowstate' ); ?></p>
		<div id="fs-monitor"><?php echo self::board_markup( FlowState_Feed::board() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in board_markup(). ?></div>
		<script>
		( function () {
			var box = document.getElementById( 'fs-monitor' );
			var url = <?php echo wp_json_encode( add_query_arg( array( 'action' => 'flowstate_board', '_wpnonce' => wp_create_nonce( 'flowstate_board' ) ), admin_url( 'admin-ajax.php' ) ) ); ?>;
			function refresh() {
				if ( document.hidden ) { return; }
				fetch( url, { credentials: 'same-origin' } )
					.then( function ( r ) { return r.ok ? r.text() : null; } )
					.then( function ( t ) { if ( t ) { box.innerHTML = t; } } )
					.catch( function () {} );
			}
			setInterval( refresh, 15000 );
			document.addEventListener( 'visibilitychange', refresh );
		}() );
		</script>
		<?php
	}

	/**
	 * Admin-ajax: fresh board markup.
	 */
	public static function ajax_board(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( '', 403 );
		}
		check_ajax_referer( 'flowstate_board' );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo self::board_markup( FlowState_Feed::board( true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in board_markup().
		wp_die();
	}

	/**
	 * Time since an ISO date, e.g. "5 mins ago".
	 *
	 * @param string|null $iso Date.
	 */
	private static function ago( $iso ): string {
		$t = $iso ? strtotime( (string) $iso ) : false;
		/* translators: %s: time span such as "5 mins". */
		return $t ? sprintf( __( '%s ago', 'flowstate' ), human_time_diff( $t ) ) : __( 'never', 'flowstate' );
	}

	/**
	 * The four columns plus recent runs, or a message when the feed is not available.
	 *
	 * @param array|WP_Error $data Board data.
	 */
	private static function board_markup( $data ): string {
		if ( is_wp_error( $data ) ) {
			$out = '<div class="notice notice-warning inline"><p>' . esc_html( $data->get_error_message() );
			if ( in_array( $data->get_error_code(), array( 'flowstate_no_feed_key', 'flowstate_feed_failed' ), true ) ) {
				$out .= ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=flowstate_connect_start' ), 'flowstate_connect_start' ) ) . '">' . esc_html__( 'Reconnect to FlowState', 'flowstate' ) . '</a>';
			} elseif ( 'flowstate_not_connected' === $data->get_error_code() ) {
				$out .= ' <a class="button button-primary" href="' . esc_url( self::tab_url( 'connect' ) ) . '">' . esc_html__( 'Connect', 'flowstate' ) . '</a>';
			}
			return $out . '</p></div>';
		}

		$titles = array(
			'queued'    => __( 'Queued', 'flowstate' ),
			'testing'   => __( 'Testing', 'flowstate' ),
			'passed'    => __( 'Passed', 'flowstate' ),
			'attention' => __( 'Needs attention', 'flowstate' ),
		);
		$out    = '<div class="fs-board">';
		foreach ( $titles as $id => $title ) {
			$cards = isset( $data['columns'][ $id ] ) && is_array( $data['columns'][ $id ] ) ? $data['columns'][ $id ] : array();
			$out  .= '<section class="fs-col ' . esc_attr( $id ) . '" aria-label="' . esc_attr( $title ) . '"><h2><span class="dot"></span>' . esc_html( $title ) . '<span class="n">' . count( $cards ) . '</span></h2>';
			if ( ! $cards ) {
				$out .= '<p class="fs-empty">' . esc_html__( 'Nothing here.', 'flowstate' ) . '</p>';
			}
			foreach ( $cards as $card ) {
				if ( 'queued' === $id ) {
					$sub = (string) ( $card['schedule'] ?? '' );
				} elseif ( 'testing' === $id ) {
					/* translators: %s: time since start. */
					$sub = sprintf( __( 'Started %s', 'flowstate' ), self::ago( $card['at'] ?? null ) );
				} elseif ( 'passed' === $id ) {
					$sub = self::ago( $card['at'] ?? null );
				} else {
					$sub = 'infra' === ( $card['status'] ?? '' ) ? __( 'Test server problem, not your site', 'flowstate' ) : ( ( $card['error'] ?? '' ) ?: __( 'Last run failed', 'flowstate' ) );
				}
				$out .= '<div class="fs-tile"><strong>' . esc_html( (string) ( $card['name'] ?? '' ) ) . '</strong><span>' . esc_html( (string) $sub ) . '</span></div>';
			}
			$out .= '</section>';
		}
		$out .= '</div>';

		$notes = array();
		if ( ! empty( $data['idle'] ) ) {
			/* translators: %d: number of flows. */
			$notes[] = sprintf( _n( '%d flow has not run yet.', '%d flows have not run yet.', (int) $data['idle'], 'flowstate' ), (int) $data['idle'] );
		}
		if ( ! empty( $data['paused'] ) ) {
			/* translators: %d: number of flows. */
			$notes[] = sprintf( _n( '%d flow is paused.', '%d flows are paused.', (int) $data['paused'], 'flowstate' ), (int) $data['paused'] );
		}
		if ( $notes ) {
			$out .= '<p class="description">' . esc_html( implode( ' ', $notes ) ) . '</p>';
		}

		$runs = isset( $data['runs'] ) && is_array( $data['runs'] ) ? $data['runs'] : array();
		$out .= '<h2>' . esc_html__( 'Recent runs', 'flowstate' ) . '</h2>';
		if ( ! $runs ) {
			return $out . '<p>' . esc_html__( 'No runs yet.', 'flowstate' ) . '</p>';
		}
		$out .= '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Status', 'flowstate' ) . '</th><th>' . esc_html__( 'Flow', 'flowstate' ) . '</th><th>' . esc_html__( 'Started', 'flowstate' ) . '</th><th>' . esc_html__( 'Took', 'flowstate' ) . '</th><th>' . esc_html__( 'Detail', 'flowstate' ) . '</th></tr></thead><tbody>';
		foreach ( $runs as $run ) {
			$ms   = isset( $run['duration_ms'] ) ? (int) $run['duration_ms'] : null;
			$out .= '<tr><td><span class="fs-status ' . esc_attr( sanitize_html_class( (string) ( $run['status'] ?? '' ) ) ) . '">' . esc_html( 'infra' === ( $run['status'] ?? '' ) ? __( 'server issue', 'flowstate' ) : (string) ( $run['status'] ?? '' ) ) . '</span></td>'
				. '<td>' . esc_html( (string) ( $run['flow_name'] ?? '' ) ) . '</td>'
				. '<td>' . esc_html( self::ago( $run['started_at'] ?? null ) ) . '</td>'
				. '<td>' . esc_html( null === $ms ? '' : ( $ms < 1000 ? $ms . ' ms' : round( $ms / 1000, 1 ) . ' s' ) ) . '</td>'
				. '<td>' . esc_html( (string) ( $run['error'] ?? '' ) ) . '</td></tr>';
		}
		return $out . '</tbody></table>';
	}

	/**
	 * Connect tab: the Connect box until connected, then status, plan (information only) and the
	 * manual connection-key fallback.
	 *
	 * @param array|null $conn Stored connection.
	 */
	private static function render_connect_tab( $conn ): void {
		if ( ! $conn ) {
			echo '<div style="margin-top:16px">';
			self::connect_box( false );
			echo '</div>';
		}
		$plan = null;
		if ( $conn ) {
			$feed = FlowState_Feed::board();
			$plan = ! is_wp_error( $feed ) && ! empty( $feed['plan']['name'] ) ? $feed['plan'] : null;
		}
		?>
		<h2><?php esc_html_e( 'Connection', 'flowstate' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="flowstate_save" />
			<input type="hidden" name="tab" value="connect" />
			<?php wp_nonce_field( 'flowstate_save' ); ?>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'flowstate' ); ?></th>
					<td>
						<?php if ( $conn ) : ?>
							<span style="display:inline-block;padding:2px 9px;border-radius:6px;background:#E1F3E6;color:#14532D;font-weight:600"><?php esc_html_e( 'Connected', 'flowstate' ); ?></span>
							<p class="description">
								<?php
								/* translators: 1: site ID, 2: date. */
								printf( esc_html__( 'Site ID %1$s, connected %2$s.', 'flowstate' ), '<code>' . esc_html( $conn['site_id'] ) . '</code>', esc_html( wp_date( get_option( 'date_format' ), (int) $conn['connected_at'] ) ) );
								?>
							</p>
							<p style="display:flex;gap:8px;flex-wrap:wrap">
								<?php if ( ! empty( $conn['api_base'] ) && FlowState_Settings::is_http_url( $conn['api_base'] ) ) : ?>
									<a class="button" href="<?php echo esc_url( trailingslashit( $conn['api_base'] ) . 'sites/' . rawurlencode( $conn['site_id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open in FlowState', 'flowstate' ); ?></a>
								<?php endif; ?>
								<a class="button" href="<?php echo esc_url( self::connect_start_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Reconnect', 'flowstate' ); ?></a>
								<button type="submit" name="flowstate_action" value="disconnect" class="button"><?php esc_html_e( 'Disconnect', 'flowstate' ); ?></button>
							</p>
						<?php else : ?>
							<span style="display:inline-block;padding:2px 9px;border-radius:6px;background:#F6F5F4;color:rgba(0,0,0,.7);font-weight:600"><?php esc_html_e( 'Not connected', 'flowstate' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<?php if ( $plan ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Plan', 'flowstate' ); ?></th>
						<td>
							<strong><?php echo esc_html( (string) $plan['name'] ); ?></strong>
							<?php if ( ! empty( $plan['summary'] ) ) : ?>
								<p class="description"><?php echo esc_html( (string) $plan['summary'] ); ?>. <?php esc_html_e( 'Manage your plan in the FlowState dashboard.', 'flowstate' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Connect manually', 'flowstate' ); ?></th>
					<td>
						<details>
							<summary><?php esc_html_e( 'Connect manually (with a connection key)', 'flowstate' ); ?></summary>
							<p><label for="connection_key" class="screen-reader-text"><?php esc_html_e( 'Connection key', 'flowstate' ); ?></label>
							<textarea id="connection_key" name="connection_key" rows="3" class="large-text code" placeholder="<?php esc_attr_e( 'Paste the key from the FlowState dashboard', 'flowstate' ); ?>"></textarea></p>
							<p class="description"><?php esc_html_e( 'Copy it from the site page in the FlowState dashboard, then press Save key.', 'flowstate' ); ?></p>
							<p><button type="submit" name="flowstate_action" value="save" class="button"><?php esc_html_e( 'Save key', 'flowstate' ); ?></button></p>
						</details>
					</td>
				</tr>
			</table>
		</form>
		<?php
	}

	/**
	 * Settings tab: test behaviour and updates.
	 */
	private static function render_settings_tab(): void {
		$mode = FlowState_Settings::mail_mode();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="flowstate_save" />
			<input type="hidden" name="tab" value="settings" />
			<?php wp_nonce_field( 'flowstate_save' ); ?>

			<h2><?php esc_html_e( 'During tests', 'flowstate' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Emails', 'flowstate' ); ?></th>
					<td>
						<fieldset>
							<label><input type="radio" name="mail_mode" value="capture" <?php checked( $mode, 'capture' ); ?> /> <?php esc_html_e( 'Capture: record test emails, send nothing', 'flowstate' ); ?></label><br />
							<label><input type="radio" name="mail_mode" value="redirect" <?php checked( $mode, 'redirect' ); ?> /> <?php esc_html_e( 'Redirect: send test emails only to the test inbox below (checks real delivery)', 'flowstate' ); ?></label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="inbox"><?php esc_html_e( 'Test inbox', 'flowstate' ); ?></label></th>
					<td>
						<input id="inbox" name="inbox" type="text" class="regular-text code" value="<?php echo esc_attr( FlowState_Settings::inbox() ); ?>" placeholder="tests+{test_id}@example.com" />
						<p class="description"><?php esc_html_e( 'Used in Redirect mode. {test_id} is replaced with the test run ID.', 'flowstate' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Integrations', 'flowstate' ); ?></th>
					<td>
						<label><input type="checkbox" name="disable_integrations" value="1" <?php checked( FlowState_Settings::disable_integrations() ); ?> /> <?php esc_html_e( 'Skip CRM, newsletter and webhook feeds for test submissions', 'flowstate' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Security plugins', 'flowstate' ); ?></th>
					<td>
						<label><input type="checkbox" name="allowlist_ip" value="1" <?php checked( FlowState_Security::enabled() ); ?> /> <?php esc_html_e( 'Allowlist the FlowState test server in Wordfence, Solid Security, All-In-One Security and Defender', 'flowstate' ); ?></label>
						<p class="description">
							<?php
							$ip = FlowState_Security::agent_ip();
							if ( ! $ip ) {
								esc_html_e( 'The test server IP is learned on the first test run.', 'flowstate' );
							} else {
								$where = FlowState_Security::applied_to();
								/* translators: 1: IP address, 2: plugin names. */
								printf( esc_html__( 'Test server: %1$s. Allowlisted in: %2$s.', 'flowstate' ), '<code>' . esc_html( $ip ) . '</code>', esc_html( $where ? implode( ', ', $where ) : __( 'no security plugins found', 'flowstate' ) ) );
							}
							?>
						</p>
					</td>
				</tr>
			</table>

			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Updates', 'flowstate' ); ?></h2>
		<?php self::render_update_status(); ?>
		<?php
	}

	/**
	 * Logs tab: recent test activity.
	 */
	private static function render_logs_tab(): void {
		?>
		<h2><?php esc_html_e( 'Recent test activity', 'flowstate' ); ?></h2>
		<?php
		self::render_events();
	}

	/**
	 * Installed vs latest version.
	 */
	private static function render_update_status(): void {
		$release = FlowState_Updater::latest_release();
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Installed', 'flowstate' ); ?></th>
				<td><?php echo esc_html( FLOWSTATE_VERSION ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Latest release', 'flowstate' ); ?></th>
				<td>
					<?php if ( is_wp_error( $release ) ) : ?>
						<span style="color:#b32d2e"><?php echo esc_html( $release->get_error_message() ); ?></span>
					<?php else : ?>
						<?php echo esc_html( $release['version'] ); ?>
						<?php if ( version_compare( $release['version'], FLOWSTATE_VERSION, '>' ) ) : ?>
							— <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'update available', 'flowstate' ); ?></a>
						<?php else : ?>
							<span class="description"><?php esc_html_e( '(up to date)', 'flowstate' ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
					<p class="description">
						<?php
						if ( FlowState_Updater::uses_service() ) {
							/* translators: %s: service address. */
							printf( esc_html__( 'From the FlowState Pro service (%s).', 'flowstate' ), '<code>' . esc_html( wp_parse_url( FlowState_Settings::service_url(), PHP_URL_HOST ) ) . '</code>' );
						} else {
							/* translators: %s: GitHub repository. */
							printf( esc_html__( 'From GitHub repository %s.', 'flowstate' ), '<code>' . esc_html( FlowState_Updater::repo() ) . '</code>' );
							echo ' ';
							echo FlowState_Updater::has_token() ? esc_html__( 'Access token configured.', 'flowstate' ) : esc_html__( 'No access token (needed for a private repository).', 'flowstate' );
						}
						?>
					</p>
					<p><a class="button" href="<?php echo esc_url( self::check_updates_url( 'admin.php?page=' . self::SLUG . '&tab=settings' ) ); ?>"><?php esc_html_e( 'Check for updates', 'flowstate' ); ?></a></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Recent events table.
	 */
	private static function render_events(): void {
		$events = FlowState_Store::recent( 30 );
		if ( ! $events ) {
			echo '<p>' . esc_html__( 'No test activity yet. Test data is removed after each run.', 'flowstate' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Time (UTC)', 'flowstate' ); ?></th>
				<th><?php esc_html_e( 'Test', 'flowstate' ); ?></th>
				<th><?php esc_html_e( 'Event', 'flowstate' ); ?></th>
				<th><?php esc_html_e( 'Source', 'flowstate' ); ?></th>
				<th><?php esc_html_e( 'Detail', 'flowstate' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $events as $event ) : ?>
				<tr>
					<td><?php echo esc_html( $event['created_at'] ); ?></td>
					<td><code><?php echo esc_html( substr( $event['test_id'], 0, 8 ) ); ?></code></td>
					<td><?php echo esc_html( $event['type'] ); ?></td>
					<td><?php echo esc_html( $event['source'] ); ?></td>
					<td><?php echo esc_html( self::summary( $event ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * One-line description of an event.
	 *
	 * @param array $event Event.
	 */
	private static function summary( array $event ): string {
		$p = $event['payload'];
		switch ( $event['type'] ) {
			case FlowState_Store::TYPE_EMAIL:
				return sprintf( '%s → %s', $p['subject'] ?? '', implode( ', ', (array) ( $p['to'] ?? array() ) ) );
			case FlowState_Store::TYPE_SUBMISSION:
				return sprintf( 'Form %s, status %s', $p['form_id'] ?? '?', $p['status'] ?? 'ok' );
			case FlowState_Store::TYPE_ORDER:
				return sprintf( 'Order #%s, %s', $p['order_id'] ?? '?', $p['status'] ?? '' );
			default:
				return (string) ( $p['message'] ?? '' );
		}
	}
}
