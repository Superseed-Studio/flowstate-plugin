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
		add_filter( 'plugin_action_links_' . plugin_basename( FORMTESTER_FILE ), array( __CLASS__, 'action_links' ) );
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
			'badkey'       => array( 'error', __( 'That connection key is not valid. Copy it again from the Form Tester dashboard.', 'form-tester' ) ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = isset( $_GET['formtester_notice'] ) ? sanitize_key( wp_unslash( $_GET['formtester_notice'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Form Tester', 'form-tester' ); ?></h1>

			<?php if ( isset( $notices[ $notice ] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notices[ $notice ][0] ); ?> is-dismissible"><p><?php echo esc_html( $notices[ $notice ][1] ); ?></p></div>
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
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="connection_key"><?php echo $conn ? esc_html__( 'Replace connection key', 'form-tester' ) : esc_html__( 'Connection key', 'form-tester' ); ?></label></th>
						<td>
							<textarea id="connection_key" name="connection_key" rows="3" class="large-text code" placeholder="<?php esc_attr_e( 'Paste the key from the Form Tester dashboard', 'form-tester' ); ?>"></textarea>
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
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Recent test activity', 'form-tester' ); ?></h2>
			<?php self::render_events(); ?>
		</div>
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
