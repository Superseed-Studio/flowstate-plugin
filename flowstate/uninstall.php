<?php
/**
 * Removes plugin data.
 *
 * @package FlowState
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-flowstate-jwt.php';
require_once __DIR__ . '/includes/class-flowstate-settings.php';
require_once __DIR__ . '/includes/class-flowstate-store.php';

FlowState_Store::uninstall();

foreach ( array(
	FlowState_Settings::OPT_CONNECTION,
	FlowState_Settings::OPT_MAIL_MODE,
	FlowState_Settings::OPT_INBOX,
	FlowState_Settings::OPT_DISABLE_INTEGRATIONS,
	'flowstate_db_version',
) as $option ) {
	delete_option( $option );
}

wp_clear_scheduled_hook( 'flowstate_cleanup' );

delete_site_transient( 'flowstate_update_release' );

foreach ( array( 'flowstate_last_update', 'flowstate_agent_ip', 'flowstate_allowlist_ip', 'flowstate_allowlisted' ) as $option ) {
	delete_option( $option );
}
