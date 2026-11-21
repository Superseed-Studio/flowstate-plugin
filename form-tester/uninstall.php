<?php
/**
 * Removes plugin data.
 *
 * @package FormTester
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-formtester-jwt.php';
require_once __DIR__ . '/includes/class-formtester-settings.php';
require_once __DIR__ . '/includes/class-formtester-store.php';

FormTester_Store::uninstall();

foreach ( array(
	FormTester_Settings::OPT_CONNECTION,
	FormTester_Settings::OPT_MAIL_MODE,
	FormTester_Settings::OPT_INBOX,
	FormTester_Settings::OPT_DISABLE_INTEGRATIONS,
	'formtester_db_version',
) as $option ) {
	delete_option( $option );
}

wp_clear_scheduled_hook( 'formtester_cleanup' );

delete_site_transient( 'formtester_update_release' );

foreach ( array( 'formtester_last_update', 'formtester_agent_ip', 'formtester_allowlist_ip', 'formtester_allowlisted' ) as $option ) {
	delete_option( $option );
}
