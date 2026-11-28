<?php
/**
 * Setup wizard and Dashboard widget.
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

/**
 * A short, branded setup wizard shown on activation, and the "FlowState" widget on the WordPress
 * Dashboard.
 */
final class FlowState_Onboarding {

	const PAGE               = 'flowstate-setup';
	const OPT_DONE           = 'flowstate_wizard_done';
	const TRANSIENT_WIZARD   = 'flowstate_wizard';
	const STEPS              = array( 'welcome', 'testing', 'connect', 'done' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'hidden_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_render' ), 20 );
		add_action( 'admin_post_flowstate_wizard_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_flowstate_wizard_skip', array( __CLASS__, 'skip' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_widget' ) );
	}

	/**
	 * Registers the wizard as a hidden page (no menu entry) so WordPress allows the address.
	 */
	public static function hidden_page(): void {
		add_submenu_page( 'options.php', __( 'Set up FlowState', 'flowstate' ), '', 'manage_options', self::PAGE, '__return_null' );
	}

	/**
	 * Address of a wizard step.
	 *
	 * @param string $step Step id.
	 * @param array  $args Extra query args.
	 */
	public static function url( string $step = 'welcome', array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE, 'step' => $step ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Step asked for, falling back sensibly: "done" needs a connection, nothing else is skipped.
	 */
	private static function current_step(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$step = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : 'welcome';
		$step = in_array( $step, self::STEPS, true ) ? $step : 'welcome';
		if ( 'done' === $step && ! FlowState_Settings::connection() ) {
			return 'connect';
		}
		return $step;
	}

	/**
	 * Renders the wizard as a page of its own (no WordPress menus), then stops.
	 */
	public static function maybe_render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( ! isset( $_GET['page'] ) || self::PAGE !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'flowstate' ), 403 );
		}
		self::render( self::current_step() );
		exit;
	}

	/**
	 * Saves the "Safe testing" step and moves on.
	 */
	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'flowstate' ), 403 );
		}
		check_admin_referer( 'flowstate_wizard_save' );

		$mode = isset( $_POST['mail_mode'] ) ? sanitize_key( wp_unslash( $_POST['mail_mode'] ) ) : FlowState_Settings::MAIL_CAPTURE;
		$mode = FlowState_Settings::MAIL_REDIRECT === $mode ? $mode : FlowState_Settings::MAIL_CAPTURE;
		$inbox = isset( $_POST['inbox'] ) ? sanitize_text_field( wp_unslash( $_POST['inbox'] ) ) : '';
		if ( FlowState_Settings::MAIL_REDIRECT === $mode && '' === $inbox ) {
			$mode = FlowState_Settings::MAIL_CAPTURE; // Nowhere to send to, so keep the safe default.
		}
		update_option( FlowState_Settings::OPT_MAIL_MODE, $mode, false );
		update_option( FlowState_Settings::OPT_INBOX, $inbox, false );

		wp_safe_redirect( self::url( 'connect' ) );
		exit;
	}

	/**
	 * "Skip setup": remember it and go to the main screen.
	 */
	public static function skip(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'flowstate' ), 403 );
		}
		check_admin_referer( 'flowstate_wizard_skip' );
		update_option( self::OPT_DONE, 1, false );
		wp_safe_redirect( FlowState_Admin::tab_url( FlowState_Settings::connection() ? 'monitor' : 'connect' ) );
		exit;
	}

	/**
	 * Wizard markup.
	 *
	 * @param string $step Step id.
	 */
	private static function render( string $step ): void {
		$conn  = FlowState_Settings::connection();
		$index = (int) array_search( $step, self::STEPS, true );
		$label = array(
			__( 'Welcome', 'flowstate' ),
			__( 'Safe testing', 'flowstate' ),
			__( 'Connect', 'flowstate' ),
			__( 'Done', 'flowstate' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$notice = isset( $_GET['flowstate_notice'] ) ? sanitize_key( wp_unslash( $_GET['flowstate_notice'] ) ) : '';
		$error  = '';
		if ( 'connect_failed' === $notice ) {
			$why = get_transient( FlowState_Settings::TRANSIENT_CONNECT_ERROR );
			delete_transient( FlowState_Settings::TRANSIENT_CONNECT_ERROR );
			$error = __( 'We could not finish connecting.', 'flowstate' ) . ( $why ? ' ' . (string) $why : '' ) . ' ' . __( 'Please try again.', 'flowstate' );
		} elseif ( 'connect_state' === $notice ) {
			$error = __( 'That connection request expired, so nothing was changed. Please try again.', 'flowstate' );
		}
		if ( 'done' === $step ) {
			update_option( self::OPT_DONE, 1, false );
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<title><?php esc_html_e( 'Set up FlowState', 'flowstate' ); ?></title>
	<style>
		:root { --navy:#16233b; --blue:#0069CC; --blue-d:#0057A8; --ink:#171717; --muted:#5f6368; --line:#e4e2de; --bg:#f6f5f4; --ok:#14532D; --okbg:#E1F3E6; }
		* { box-sizing:border-box; }
		body { margin:0; min-height:100vh; background:var(--bg); color:var(--ink); font:16px/1.55 Inter,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; display:flex; flex-direction:column; align-items:center; padding:32px 16px 48px; }
		.fs-brand { display:flex; align-items:center; gap:10px; font-weight:700; font-size:20px; letter-spacing:-.02em; margin-bottom:28px; }
		.fs-brand img { width:36px; height:36px; border-radius:9px; display:block; }
		.fs-steps { list-style:none; margin:0 0 20px; padding:0; display:flex; gap:8px; align-items:center; font-size:13px; color:var(--muted); }
		.fs-steps li { display:flex; align-items:center; gap:8px; }
		.fs-steps li + li::before { content:""; width:20px; height:1px; background:var(--line); }
		.fs-steps .n { width:24px; height:24px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-weight:700; font-size:12px; background:#fff; border:1px solid var(--line); }
		.fs-steps .on .n { background:var(--navy); border-color:var(--navy); color:#fff; }
		.fs-steps .past .n { background:var(--okbg); border-color:var(--okbg); color:var(--ok); }
		.fs-steps .on { color:var(--ink); font-weight:600; }
		.fs-card { width:100%; max-width:560px; background:#fff; border:1px solid var(--line); border-radius:16px; padding:36px; box-shadow:0 1px 2px rgba(0,0,0,.04),0 8px 24px rgba(0,0,0,.05); }
		h1 { margin:0 0 10px; font-size:28px; line-height:1.2; letter-spacing:-.02em; }
		p { margin:0 0 16px; }
		.lead { font-size:17px; color:var(--muted); }
		ul.ticks { list-style:none; margin:0 0 24px; padding:0; display:grid; gap:12px; }
		ul.ticks li { display:flex; gap:12px; align-items:flex-start; }
		ul.ticks .tick { flex:none; width:24px; height:24px; border-radius:50%; background:var(--okbg); color:var(--ok); display:inline-flex; align-items:center; justify-content:center; font-weight:700; font-size:14px; margin-top:1px; }
		.fs-btn { display:inline-flex; align-items:center; justify-content:center; min-height:48px; padding:0 24px; border:0; border-radius:10px; background:var(--blue); color:#fff; font:inherit; font-weight:600; text-decoration:none; cursor:pointer; }
		.fs-btn:hover { background:var(--blue-d); color:#fff; }
		.fs-btn:focus-visible, .fs-link:focus-visible, input:focus-visible { outline:3px solid rgba(0,105,204,.4); outline-offset:2px; }
		.fs-actions { display:flex; align-items:center; gap:20px; flex-wrap:wrap; margin-top:8px; }
		.fs-link { color:var(--muted); background:none; border:0; padding:0; font:inherit; text-decoration:underline; text-underline-offset:2px; cursor:pointer; }
		.fs-link:hover { color:var(--ink); }
		.fs-skip { margin-top:20px; font-size:14px; }
		.fs-opt { display:flex; gap:12px; align-items:flex-start; padding:14px 16px; border:1px solid var(--line); border-radius:12px; margin-bottom:12px; cursor:pointer; }
		.fs-opt:has(input:checked) { border-color:var(--blue); background:#F2F8FE; }
		.fs-opt input[type=radio] { margin:4px 0 0; accent-color:var(--blue); }
		.fs-opt strong { display:block; }
		.fs-opt span { color:var(--muted); font-size:14px; }
		.fs-field { margin:4px 0 20px 30px; }
		.fs-field input { width:100%; min-height:44px; padding:0 12px; border:1px solid #c9c7c2; border-radius:8px; font:inherit; }
		.fs-field small { display:block; color:var(--muted); margin-top:6px; }
		.fs-err { background:#FBEAE6; color:#8a1f20; border-radius:10px; padding:12px 14px; margin:0 0 20px; font-size:15px; }
		.fs-badge { display:inline-flex; align-items:center; gap:6px; padding:3px 12px; border-radius:99px; background:var(--okbg); color:var(--ok); font-weight:600; font-size:14px; margin-bottom:16px; }
		.fs-note { font-size:14px; color:var(--muted); }
		@media (max-width:520px) { .fs-card { padding:24px; } h1 { font-size:24px; } .fs-steps .t { display:none; } .fs-steps .on .t { display:inline; } }
	</style>
</head>
<body>
	<div class="fs-brand"><img src="<?php echo esc_url( FLOWSTATE_URL . 'assets/images/flowstate-mark.svg' ); ?>" alt="" width="36" height="36"><?php esc_html_e( 'FlowState', 'flowstate' ); ?></div>

	<ol class="fs-steps" aria-label="<?php esc_attr_e( 'Setup progress', 'flowstate' ); ?>">
		<?php foreach ( $label as $i => $text ) : ?>
			<li class="<?php echo $i === $index ? 'on' : ( $i < $index ? 'past' : '' ); ?>"<?php echo $i === $index ? ' aria-current="step"' : ''; ?>><span class="n"><?php echo $i < $index ? '&#10003;' : (int) ( $i + 1 ); ?></span><span class="t"><?php echo esc_html( $text ); ?></span></li>
		<?php endforeach; ?>
	</ol>

	<main class="fs-card">
		<?php if ( 'welcome' === $step ) : ?>
			<h1><?php esc_html_e( 'Welcome to FlowState', 'flowstate' ); ?></h1>
			<p class="lead"><?php esc_html_e( 'FlowState tests your forms and checkout for you, so you hear about a problem before your customers do. Setup takes about two minutes.', 'flowstate' ); ?></p>
			<ul class="ticks">
				<li><span class="tick" aria-hidden="true">&#10003;</span><span><strong><?php esc_html_e( 'It fills in and submits your forms', 'flowstate' ); ?></strong><br><?php esc_html_e( 'In a real browser, the way a visitor would.', 'flowstate' ); ?></span></li>
				<li><span class="tick" aria-hidden="true">&#10003;</span><span><strong><?php esc_html_e( 'It checks the result', 'flowstate' ); ?></strong><br><?php esc_html_e( 'The entry was saved and the email really arrived.', 'flowstate' ); ?></span></li>
				<li><span class="tick" aria-hidden="true">&#10003;</span><span><strong><?php esc_html_e( 'It leaves nothing behind', 'flowstate' ); ?></strong><br><?php esc_html_e( 'Test entries are removed, and no real emails are sent.', 'flowstate' ); ?></span></li>
			</ul>
			<div class="fs-actions"><a class="fs-btn" href="<?php echo esc_url( self::url( 'testing' ) ); ?>"><?php esc_html_e( 'Get started', 'flowstate' ); ?></a></div>

		<?php elseif ( 'testing' === $step ) : ?>
			<h1><?php esc_html_e( 'What should happen to test emails?', 'flowstate' ); ?></h1>
			<p class="lead"><?php esc_html_e( 'When FlowState submits a form, your site will try to send the notification email. Choose what happens to it. You can change this later.', 'flowstate' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="flowstate_wizard_save">
				<?php wp_nonce_field( 'flowstate_wizard_save' ); ?>
				<label class="fs-opt"><input type="radio" name="mail_mode" value="capture" <?php checked( FlowState_Settings::mail_mode(), FlowState_Settings::MAIL_CAPTURE ); ?>><span><strong><?php esc_html_e( 'Keep them on this site (recommended)', 'flowstate' ); ?></strong><span><?php esc_html_e( 'Test emails are recorded and never sent. Nobody gets spammed.', 'flowstate' ); ?></span></span></label>
				<label class="fs-opt"><input type="radio" name="mail_mode" value="redirect" <?php checked( FlowState_Settings::mail_mode(), FlowState_Settings::MAIL_REDIRECT ); ?>><span><strong><?php esc_html_e( 'Send them to a test inbox', 'flowstate' ); ?></strong><span><?php esc_html_e( 'Also checks that email delivery works, not just that your site tried to send.', 'flowstate' ); ?></span></span></label>
				<div class="fs-field">
					<label for="fs-inbox" class="fs-note"><?php esc_html_e( 'Test inbox address (only for the option above)', 'flowstate' ); ?></label>
					<input id="fs-inbox" name="inbox" type="text" value="<?php echo esc_attr( FlowState_Settings::inbox() ); ?>" placeholder="tests+{test_id}@example.com">
					<small><?php esc_html_e( '{test_id} is replaced with a different code for each test.', 'flowstate' ); ?></small>
				</div>
				<div class="fs-actions">
					<button class="fs-btn" type="submit"><?php esc_html_e( 'Continue', 'flowstate' ); ?></button>
					<a class="fs-link" href="<?php echo esc_url( self::url( 'welcome' ) ); ?>"><?php esc_html_e( 'Back', 'flowstate' ); ?></a>
				</div>
			</form>

		<?php elseif ( 'connect' === $step ) : ?>
			<h1><?php esc_html_e( 'Connect this site to FlowState', 'flowstate' ); ?></h1>
			<?php if ( $error ) : ?>
				<p class="fs-err" role="alert"><?php echo esc_html( $error ); ?></p>
			<?php endif; ?>
			<?php if ( $conn ) : ?>
				<p class="fs-badge">&#10003; <?php esc_html_e( 'Already connected', 'flowstate' ); ?></p>
				<p class="lead"><?php esc_html_e( 'This site is connected to your FlowState account.', 'flowstate' ); ?></p>
				<div class="fs-actions"><a class="fs-btn" href="<?php echo esc_url( self::url( 'done' ) ); ?>"><?php esc_html_e( 'Continue', 'flowstate' ); ?></a></div>
			<?php else : ?>
				<p class="lead"><?php esc_html_e( 'You will sign in or create a free FlowState account, confirm this site, and come straight back here. No password and no card needed.', 'flowstate' ); ?></p>
				<div class="fs-actions">
					<a class="fs-btn" href="<?php echo esc_url( FlowState_Admin::connect_start_url( true ) ); ?>"><?php esc_html_e( 'Connect to FlowState', 'flowstate' ); ?></a>
					<a class="fs-link" href="<?php echo esc_url( self::url( 'testing' ) ); ?>"><?php esc_html_e( 'Back', 'flowstate' ); ?></a>
				</div>
			<?php endif; ?>

		<?php else : ?>
			<p class="fs-badge">&#10003; <?php esc_html_e( 'Connected', 'flowstate' ); ?></p>
			<h1><?php esc_html_e( 'You are all set', 'flowstate' ); ?></h1>
			<p class="lead"><?php esc_html_e( 'Next, pick the form you want to test first. FlowState finds your forms for you, and your first test takes a minute.', 'flowstate' ); ?></p>
			<div class="fs-actions">
				<?php $next = FlowState_Admin::continue_url(); ?>
				<?php if ( $next ) : ?>
					<a class="fs-btn" href="<?php echo esc_url( $next ); ?>"><?php esc_html_e( 'Choose a form to test', 'flowstate' ); ?></a>
				<?php endif; ?>
				<a class="<?php echo $next ? 'fs-link' : 'fs-btn'; ?>" href="<?php echo esc_url( FlowState_Admin::tab_url( 'monitor' ) ); ?>"><?php esc_html_e( 'Go to FlowState in WordPress', 'flowstate' ); ?></a>
			</div>
		<?php endif; ?>

		<?php if ( 'done' !== $step ) : ?>
			<form class="fs-skip" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="flowstate_wizard_skip">
				<?php wp_nonce_field( 'flowstate_wizard_skip' ); ?>
				<button class="fs-link" type="submit"><?php esc_html_e( 'Skip setup for now', 'flowstate' ); ?></button>
			</form>
		<?php endif; ?>
	</main>
</body>
</html>
		<?php
	}

	/**
	 * Adds the Dashboard widget for people who can manage the plugin.
	 */
	public static function register_widget(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'flowstate_status', __( 'FlowState: form and checkout tests', 'flowstate' ), array( __CLASS__, 'widget' ) );
	}

	/**
	 * Widget body: a setup prompt until connected, then live counts and anything that needs attention.
	 */
	public static function widget(): void {
		?>
		<style>
			#flowstate_status .fs-w-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:8px; margin:0 0 12px; }
			#flowstate_status .fs-w-stat { border-radius:8px; padding:10px 8px; text-align:center; background:#f6f7f7; border:1px solid #dcdcde; }
			#flowstate_status .fs-w-stat strong { display:block; font-size:22px; line-height:1.1; }
			#flowstate_status .fs-w-stat span { font-size:12px; color:#50575e; }
			#flowstate_status .fs-w-stat.ok { background:#edfaef; border-color:#b8e6c1; } #flowstate_status .fs-w-stat.ok strong { color:#00561a; }
			#flowstate_status .fs-w-stat.bad { background:#fcf0f1; border-color:#f0b8bb; } #flowstate_status .fs-w-stat.bad strong { color:#8a1f20; }
			#flowstate_status .fs-w-head { display:flex; align-items:center; gap:10px; margin:0 0 10px; }
			#flowstate_status .fs-w-head img { border-radius:7px; flex:none; }
			#flowstate_status ul.fs-w-list { margin:0 0 12px; } #flowstate_status ul.fs-w-list li { margin:0 0 6px; }
			#flowstate_status .fs-w-actions { display:flex; gap:8px; flex-wrap:wrap; margin:0; }
			@media (max-width:480px) { #flowstate_status .fs-w-stats { grid-template-columns:repeat(2,minmax(0,1fr)); } }
		</style>
		<?php
		$mark = '<img src="' . esc_url( FLOWSTATE_URL . 'assets/images/flowstate-mark.svg' ) . '" alt="" width="32" height="32">';
		$conn = FlowState_Settings::connection();

		if ( ! $conn ) {
			echo '<div class="fs-w-head">' . $mark . '<strong>' . esc_html__( 'Finish setting up FlowState', 'flowstate' ) . '</strong></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			echo '<p>' . esc_html__( 'Connect this site and FlowState will test your forms and checkout automatically, and tell you if something breaks.', 'flowstate' ) . '</p>';
			echo '<p class="fs-w-actions"><a class="button button-primary" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Start setup', 'flowstate' ) . '</a></p>';
			return;
		}

		$feed = FlowState_Feed::board();
		if ( is_wp_error( $feed ) ) {
			echo '<div class="fs-w-head">' . $mark . '<strong>' . esc_html__( 'FlowState', 'flowstate' ) . '</strong></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			echo '<p>' . esc_html( $feed->get_error_message() ) . '</p>';
			echo '<p class="fs-w-actions"><a class="button" href="' . esc_url( FlowState_Admin::tab_url( 'connect' ) ) . '">' . esc_html__( 'Open connection settings', 'flowstate' ) . '</a></p>';
			return;
		}

		$cols  = isset( $feed['columns'] ) && is_array( $feed['columns'] ) ? $feed['columns'] : array();
		$count = static function ( string $id ) use ( $cols ): int {
			return isset( $cols[ $id ] ) && is_array( $cols[ $id ] ) ? count( $cols[ $id ] ) : 0;
		};
		$attention = isset( $cols['attention'] ) && is_array( $cols['attention'] ) ? array_slice( $cols['attention'], 0, 3 ) : array();
		$bad       = $count( 'attention' );
		$runs      = isset( $feed['runs'] ) && is_array( $feed['runs'] ) ? $feed['runs'] : array();
		$last      = $runs && ! empty( $runs[0]['started_at'] ) ? strtotime( (string) $runs[0]['started_at'] ) : false;

		echo '<div class="fs-w-head">' . $mark . '<strong>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		echo esc_html( $bad ? __( 'Something needs your attention', 'flowstate' ) : __( 'All tests are passing', 'flowstate' ) );
		echo '</strong></div>';

		$tiles = array(
			array( 'passed', __( 'Passed', 'flowstate' ), 'ok' ),
			array( 'attention', __( 'Needs attention', 'flowstate' ), $bad ? 'bad' : '' ),
			array( 'testing', __( 'Testing', 'flowstate' ), '' ),
			array( 'queued', __( 'Queued', 'flowstate' ), '' ),
		);
		echo '<div class="fs-w-stats">';
		foreach ( $tiles as $tile ) {
			echo '<div class="fs-w-stat ' . esc_attr( $tile[2] ) . '"><strong>' . (int) $count( $tile[0] ) . '</strong><span>' . esc_html( $tile[1] ) . '</span></div>';
		}
		echo '</div>';

		if ( $attention ) {
			echo '<ul class="fs-w-list">';
			foreach ( $attention as $card ) {
				$why = 'infra' === ( $card['status'] ?? '' ) ? __( 'Test server problem, not your site', 'flowstate' ) : ( ( $card['error'] ?? '' ) ?: __( 'Last run failed', 'flowstate' ) );
				echo '<li><strong>' . esc_html( (string) ( $card['name'] ?? '' ) ) . '</strong><br><span class="description">' . esc_html( (string) $why ) . '</span></li>';
			}
			echo '</ul>';
		}

		if ( $last ) {
			/* translators: %s: time span such as "5 mins". */
			echo '<p class="description">' . esc_html( sprintf( __( 'Last test run %s ago.', 'flowstate' ), human_time_diff( $last ) ) ) . '</p>';
		}

		echo '<p class="fs-w-actions"><a class="button button-primary" href="' . esc_url( FlowState_Admin::tab_url( 'monitor' ) ) . '">' . esc_html__( 'Open monitor', 'flowstate' ) . '</a>';
		if ( ! empty( $conn['api_base'] ) && FlowState_Settings::is_http_url( $conn['api_base'] ) ) {
			echo '<a class="button" href="' . esc_url( trailingslashit( $conn['api_base'] ) . 'sites/' . rawurlencode( (string) $conn['site_id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in FlowState', 'flowstate' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'flowstate' ) . '</span></a>';
		}
		echo '</p>';
	}
}
