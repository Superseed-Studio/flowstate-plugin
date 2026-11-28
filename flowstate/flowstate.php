<?php
/**
 * Plugin Name:       FlowState
 * Description:       Lets the FlowState Pro service run signed, automated tests of your forms and checkout without leaving test data behind.
 * Version:           0.5.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            FlowState
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flowstate
 *
 * @package FlowState
 */

defined( 'ABSPATH' ) || exit;

define( 'FLOWSTATE_VERSION', '0.5.0' );
define( 'FLOWSTATE_FILE', __FILE__ );
define( 'FLOWSTATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'FLOWSTATE_URL', plugin_dir_url( __FILE__ ) );

require_once FLOWSTATE_DIR . 'includes/class-flowstate-jwt.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-settings.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-auth.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-store.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-context.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-mail.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-pages.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-cf7.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-gravityforms.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-wpforms.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-forminator.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-fluentforms.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-ninjaforms.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-formidable.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-everestforms.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-wsform.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-elementorpro.php';
require_once FLOWSTATE_DIR . 'includes/adapters/class-flowstate-adapter-woocommerce.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-api.php';
// Direct-download builds update themselves; the WordPress.org build leaves this file out.
if ( file_exists( FLOWSTATE_DIR . 'includes/class-flowstate-updater.php' ) ) {
	require_once FLOWSTATE_DIR . 'includes/class-flowstate-updater.php';
}
require_once FLOWSTATE_DIR . 'includes/class-flowstate-updates.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-feed.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-antispam.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-security.php';
require_once FLOWSTATE_DIR . 'includes/class-flowstate-plugin.php';

if ( is_admin() ) {
	require_once FLOWSTATE_DIR . 'admin/class-flowstate-admin.php';
	require_once FLOWSTATE_DIR . 'admin/class-flowstate-onboarding.php';
}

register_activation_hook( __FILE__, array( 'FlowState_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FlowState_Plugin', 'deactivate' ) );

FlowState_Plugin::instance();
