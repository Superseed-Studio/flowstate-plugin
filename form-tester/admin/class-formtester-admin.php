<?php
/**
 * Settings screen.
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings → Form Tester.
 */
final class FormTester_Admin {

	const SLUG = 'form-tester';

	/**
	 * Hooks admin screens.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_formtester_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_formtester_check_updates', array( __CLASS__, 'check_updates' ) );
		add_action( 'admin_post_formtester_connect_start', array( __CLASS__, 'connect_start' ) );
		add_action( 'admin_init', array( __CLASS__, 'connect_return' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FORMTESTER_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	/**
	 * URL that forces an update check.
	 *
	 * @param string $return_to Where to go afterwards.
	 */
	private static function check_updates_url( string $return_to ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => 'formtester_check_updates', 'return_to' => rawurlencode( $return_to ) ), admin_url( 'admin-post.php' ) ), 'formtester_check_updates' );
	}

	/**
	 * Adds "Check for updates" under the plugin on the Plugins screen.
	 *
	 * @param array  $meta Row meta links.
	 * @param string $file Plugin basename.
	 */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( FORMTESTER_FILE ) === $file && current_user_can( 'update_plugins' ) ) {
			$meta[] = '<a href="' . esc_url( self::check_updates_url( 'plugins.php' ) ) . '">' . esc_html__( 'Check for updates', 'form-tester' ) . '</a>';
		}
		return $meta;
	}

	/**
	 * Clears cached release info and re-runs WordPress's plugin update check.
	 */
	public static function check_updates(): void {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'form-tester' ), 403 );
		}
		check_admin_referer( 'formtester_check_updates' );

		FormTester_Updater::clear_cache();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();

		$return_to = isset( $_GET['return_to'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['return_to'] ) ) ) : 'plugins.php';
		$allowed   = array( 'plugins.php', 'options-general.php?page=' . self::SLUG );
		wp_safe_redirect( admin_url( in_array( $return_to, $allowed, true ) ? $return_to : 'plugins.php' ) );
		exit;
	}

	/**
	 * Adds the settings page.
	 */
	public static function menu(): void {
		add_options_page( __( 'Form Tester', 'form-tester' ), __( 'Form Tester', 'form-tester' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'form-tester' ) . '</a>' );
		return $links;
	}

	/**
	 * Settings page URL.
	 */
	private static function settings_url(): string {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/**
	 * Step 1 of "Connect": remember a random state for 10 minutes and send the admin to the
	 * service, which asks them to confirm and sends them back here with a one-time code.
	 */
	public static function connect_start(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'form-tester' ), 403 );
		}
		check_admin_referer( 'formtester_connect_start' );

		$state = wp_generate_password( 32, false, false );
		set_transient( FormTester_Settings::TRANSIENT_CONNECT_STATE, array( 'state' => $state, 'user' => get_current_user_id() ), 10 * MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array(
				'site_url'  => apply_filters( 'formtester_site_url', home_url() ),
				'site_name' => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'return'    => self::settings_url(),
				'state'     => $state,
			),
			FormTester_Settings::service_url() . '/connect'
		);
		// The service is a fixed, trusted URL (not user input), so a plain redirect is intended.
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		wp_redirect( $url );
		exit;
	}

	/**
	 * Step 2: back from the service with ?formtester_code=…&state=…. The state must match the one
	 * stored for this admin (this is what stops someone linking your site to their account), then
	 * the code is swapped for the connection key server to server.
	 */
	public static function connect_return(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The state parameter is the CSRF check, below.
		if ( ! isset( $_GET['page'], $_GET['formtester_code'] ) || self::SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$code  = sanitize_text_field( wp_unslash( (string) $_GET['formtester_code'] ) );
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['state'] ) ) : '';
		// phpcs:enable
		$stored = get_transient( FormTester_Settings::TRANSIENT_CONNECT_STATE );
		delete_transient( FormTester_Settings::TRANSIENT_CONNECT_STATE ); // One try per state.

		$notice = 'connect_state';
		if ( is_array( $stored ) && '' !== $state && hash_equals( (string) $stored['state'], $state ) && (int) $stored['user'] === get_current_user_id() ) {
			$notice = 'connect_failed';
			$res    = wp_remote_post(
				FormTester_Settings::service_url() . '/api/connect/exchange',
				array(
					'timeout' => 20,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'code'     => $code,
							'site_url' => apply_filters( 'formtester_site_url', home_url() ),
						)
					),
				)
			);
			if ( is_wp_error( $res ) ) {
				set_transient( FormTester_Settings::TRANSIENT_CONNECT_ERROR, $res->get_error_message(), MINUTE_IN_SECONDS );
			} else {
				$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
				if ( 200 === (int) wp_remote_retrieve_response_code( $res ) && is_array( $data ) && ! empty( $data['key'] ) ) {
					$result = FormTester_Settings::connect( (string) $data['key'] );
					if ( true === $result ) {
						$notice = 'connected_auto';
					} else {
						set_transient( FormTester_Settings::TRANSIENT_CONNECT_ERROR, $result->get_error_message(), MINUTE_IN_SECONDS );
					}
				} else {
					$message = is_array( $data ) && ! empty( $data['error'] ) ? (string) $data['error'] : sprintf( 'HTTP %d', (int) wp_remote_retrieve_response_code( $res ) );
					set_transient( FormTester_Settings::TRANSIENT_CONNECT_ERROR, $message, MINUTE_IN_SECONDS );
				}
			}
		}

		// Redirect so the code and state leave the address bar.
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'formtester_notice' => $notice ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/**
	 * Handles the settings form.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'form-tester' ), 403 );
		}
		check_admin_referer( 'formtester_save' );

		$notice = 'saved';
		$action = isset( $_POST['formtester_action'] ) ? sanitize_key( wp_unslash( $_POST['formtester_action'] ) ) : 'save';

		if ( 'disconnect' === $action ) {
			FormTester_Settings::disconnect();
			$notice = 'disconnected';
		} else {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by connect().
			$key = isset( $_POST['connection_key'] ) ? trim( wp_unslash( (string) $_POST['connection_key'] ) ) : '';
			if ( '' !== $key ) {
				$result = FormTester_Settings::connect( $key );
				$notice = is_wp_error( $result ) ? 'badkey' : 'connected';
			}

			$mode = isset( $_POST['mail_mode'] ) ? sanitize_key( wp_unslash( $_POST['mail_mode'] ) ) : FormTester_Settings::MAIL_CAPTURE;
			update_option( FormTester_Settings::OPT_MAIL_MODE, FormTester_Settings::MAIL_REDIRECT === $mode ? $mode : FormTester_Settings::MAIL_CAPTURE, false );

			$inbox = isset( $_POST['inbox'] ) ? sanitize_text_field( wp_unslash( $_POST['inbox'] ) ) : '';
			update_option( FormTester_Settings::OPT_INBOX, $inbox, false );

			update_option( FormTester_Settings::OPT_DISABLE_INTEGRATIONS, ! empty( $_POST['disable_integrations'] ), false );

			$allowlist = ! empty( $_POST['allowlist_ip'] );
			if ( FormTester_Security::enabled() !== $allowlist ) {
				update_option( FormTester_Security::OPT_ENABLED, $allowlist, false );
				FormTester_Security::sync();
			}
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'formtester_notice' => $notice ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/**
	 * Renders the settings page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$conn    = FormTester_Settings::connection();
		$mode    = FormTester_Settings::mail_mode();
		$notices = array(
			'saved'        => array( 'success', __( 'Settings saved.', 'form-tester' ) ),
			'connected'    => array( 'success', __( 'Site connected.', 'form-tester' ) ),
			'disconnected' => array( 'success', __( 'Site disconnected.', 'form-tester' ) ),
			'connected_auto' => array( 'success', __( 'Connected to Form Tester.', 'form-tester' ) ),
			'connect_state'  => array( 'error', __( 'The connect request expired or did not start from this site, so nothing was changed. Click Connect to Form Tester to try again.', 'form-tester' ) ),
			'connect_failed' => array( 'error', __( 'Could not finish connecting.', 'form-tester' ) ),
			'badkey'       => array( 'error', __( 'That connection key is not valid. Copy it again from the Form Tester dashboard.', 'form-tester' ) ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = isset( $_GET['formtester_notice'] ) ? sanitize_key( wp_unslash( $_GET['formtester_notice'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Form Tester', 'form-tester' ); ?></h1>

			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?>
					<?php
					if ( 'connect_failed' === $notice ) {
						$why = get_transient( FormTester_Settings::TRANSIENT_CONNECT_ERROR );
						delete_transient( FormTester_Settings::TRANSIENT_CONNECT_ERROR );
						echo $why ? ' ' . esc_html( (string) $why ) : '';
					}
					if ( 'connected_auto' === $notice && $conn && ! empty( $conn['api_base'] ) ) {
						echo ' <a class="button button-primary" href="' . esc_url( trailingslashit( $conn['api_base'] ) . 'sites/' . rawurlencode( $conn['site_id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Find forms now', 'form-tester' ) . '</a>';
					}
					?>
				</p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="formtester_save" />
				<?php wp_nonce_field( 'formtester_save' ); ?>

				<h2><?php esc_html_e( 'Connection', 'form-tester' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'form-tester' ); ?></th>
						<td>
							<?php if ( $conn ) : ?>
								<strong style="color:#008a20"><?php esc_html_e( 'Connected', 'form-tester' ); ?></strong>
								<p class="description">
									<?php
									/* translators: 1: site ID, 2: date. */
									printf( esc_html__( 'Site ID %1$s, connected %2$s.', 'form-tester' ), '<code>' . esc_html( $conn['site_id'] ) . '</code>', esc_html( wp_date( get_option( 'date_format' ), (int) $conn['connected_at'] ) ) );
									?>
								</p>
								<p><button type="submit" name="formtester_action" value="disconnect" class="button"><?php esc_html_e( 'Disconnect', 'form-tester' ); ?></button></p>
							<?php else : ?>
								<strong><?php esc_html_e( 'Not connected', 'form-tester' ); ?></strong>
							<?php endif; ?>
							<p>
								<a class="button <?php echo $conn ? '' : 'button-primary'; ?>" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=formtester_connect_start' ), 'formtester_connect_start' ) ); ?>"><?php echo $conn ? esc_html__( 'Reconnect to Form Tester', 'form-tester' ) : esc_html__( 'Connect to Form Tester', 'form-tester' ); ?></a>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Connect manually', 'form-tester' ); ?></th>
						<td>
							<details>
								<summary><?php esc_html_e( 'Paste a connection key instead', 'form-tester' ); ?></summary>
								<p><label for="connection_key" class="screen-reader-text"><?php esc_html_e( 'Connection key', 'form-tester' ); ?></label>
								<textarea id="connection_key" name="connection_key" rows="3" class="large-text code" placeholder="<?php esc_attr_e( 'Paste the key from the Form Tester dashboard', 'form-tester' ); ?>"></textarea></p>
								<p class="description"><?php esc_html_e( 'Copy it from the site page in the Form Tester dashboard, then press Save changes below.', 'form-tester' ); ?></p>
							</details>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'During tests', 'form-tester' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Emails', 'form-tester' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="mail_mode" value="capture" <?php checked( $mode, 'capture' ); ?> /> <?php esc_html_e( 'Capture: record test emails, send nothing', 'form-tester' ); ?></label><br />
								<label><input type="radio" name="mail_mode" value="redirect" <?php checked( $mode, 'redirect' ); ?> /> <?php esc_html_e( 'Redirect: send test emails only to the test inbox below (checks real delivery)', 'form-tester' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="inbox"><?php esc_html_e( 'Test inbox', 'form-tester' ); ?></label></th>
						<td>
							<input id="inbox" name="inbox" type="text" class="regular-text code" value="<?php echo esc_attr( FormTester_Settings::inbox() ); ?>" placeholder="tests+{test_id}@example.com" />
							<p class="description"><?php esc_html_e( 'Used in Redirect mode. {test_id} is replaced with the test run ID.', 'form-tester' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Integrations', 'form-tester' ); ?></th>
						<td>
							<label><input type="checkbox" name="disable_integrations" value="1" <?php checked( FormTester_Settings::disable_integrations() ); ?> /> <?php esc_html_e( 'Skip CRM, newsletter and webhook feeds for test submissions', 'form-tester' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Security plugins', 'form-tester' ); ?></th>
						<td>
							<label><input type="checkbox" name="allowlist_ip" value="1" <?php checked( FormTester_Security::enabled() ); ?> /> <?php esc_html_e( 'Allowlist the Form Tester test server in Wordfence, Solid Security, All-In-One Security and Defender', 'form-tester' ); ?></label>
							<p class="description">
								<?php
								$ip = FormTester_Security::agent_ip();
								if ( ! $ip ) {
									esc_html_e( 'The test server IP is learned on the first test run.', 'form-tester' );
								} else {
									$where = FormTester_Security::applied_to();
									/* translators: 1: IP address, 2: plugin names. */
									printf( esc_html__( 'Test server: %1$s. Allowlisted in: %2$s.', 'form-tester' ), '<code>' . esc_html( $ip ) . '</code>', esc_html( $where ? implode( ', ', $where ) : __( 'no security plugins found', 'form-tester' ) ) );
								}
								?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Updates', 'form-tester' ); ?></h2>
			<?php self::render_update_status(); ?>

			<h2><?php esc_html_e( 'Recent test activity', 'form-tester' ); ?></h2>
			<?php self::render_events(); ?>
		</div>
		<?php
	}

	/**
	 * Installed vs latest version.
	 */
	private static function render_update_status(): void {
		$release = FormTester_Updater::latest_release();
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Installed', 'form-tester' ); ?></th>
				<td><?php echo esc_html( FORMTESTER_VERSION ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Latest release', 'form-tester' ); ?></th>
				<td>
					<?php if ( is_wp_error( $release ) ) : ?>
						<span style="color:#b32d2e"><?php echo esc_html( $release->get_error_message() ); ?></span>
					<?php else : ?>
						<?php echo esc_html( $release['version'] ); ?>
						<?php if ( version_compare( $release['version'], FORMTESTER_VERSION, '>' ) ) : ?>
							— <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'update available', 'form-tester' ); ?></a>
						<?php else : ?>
							<span class="description"><?php esc_html_e( '(up to date)', 'form-tester' ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
					<p class="description">
						<?php
						/* translators: %s: GitHub repository. */
						printf( esc_html__( 'From GitHub repository %s.', 'form-tester' ), '<code>' . esc_html( FormTester_Updater::repo() ) . '</code>' );
						echo ' ';
						echo FormTester_Updater::has_token() ? esc_html__( 'Access token configured.', 'form-tester' ) : esc_html__( 'No access token (needed for a private repository).', 'form-tester' );
						?>
					</p>
					<p><a class="button" href="<?php echo esc_url( self::check_updates_url( 'options-general.php?page=' . self::SLUG ) ); ?>"><?php esc_html_e( 'Check for updates', 'form-tester' ); ?></a></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Recent events table.
	 */
	private static function render_events(): void {
		$events = FormTester_Store::recent( 30 );
		if ( ! $events ) {
			echo '<p>' . esc_html__( 'No test activity yet. Test data is removed after each run.', 'form-tester' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Time (UTC)', 'form-tester' ); ?></th>
				<th><?php esc_html_e( 'Test', 'form-tester' ); ?></th>
				<th><?php esc_html_e( 'Event', 'form-tester' ); ?></th>
				<th><?php esc_html_e( 'Source', 'form-tester' ); ?></th>
				<th><?php esc_html_e( 'Detail', 'form-tester' ); ?></th>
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
			case FormTester_Store::TYPE_EMAIL:
				return sprintf( '%s → %s', $p['subject'] ?? '', implode( ', ', (array) ( $p['to'] ?? array() ) ) );
			case FormTester_Store::TYPE_SUBMISSION:
				return sprintf( 'Form %s, status %s', $p['form_id'] ?? '?', $p['status'] ?? 'ok' );
			case FormTester_Store::TYPE_ORDER:
				return sprintf( 'Order #%s, %s', $p['order_id'] ?? '?', $p['status'] ?? '' );
			default:
				return (string) ( $p['message'] ?? '' );
		}
	}
}
