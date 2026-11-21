<?php
/**
 * Plugin Name:       Form Tester
 * Description:       Lets the Form Tester service run signed, automated tests of your forms and checkout without leaving test data behind.
 * Version:           0.1.7
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Form Tester
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       form-tester
 *
 * @package FormTester
 */

defined( 'ABSPATH' ) || exit;

define( 'FORMTESTER_VERSION', '0.1.7' );
define( 'FORMTESTER_FILE', __FILE__ );
define( 'FORMTESTER_DIR', plugin_dir_path( __FILE__ ) );
define( 'FORMTESTER_URL', plugin_dir_url( __FILE__ ) );

require_once FORMTESTER_DIR . 'includes/class-formtester-jwt.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-settings.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-auth.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-store.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-context.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-mail.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-pages.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-cf7.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-gravityforms.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-wpforms.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-forminator.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-fluentforms.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-ninjaforms.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-formidable.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-everestforms.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-wsform.php';
require_once FORMTESTER_DIR . 'includes/adapters/class-formtester-adapter-woocommerce.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-api.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-updater.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-updates.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-antispam.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-security.php';
require_once FORMTESTER_DIR . 'includes/class-formtester-plugin.php';

if ( is_admin() ) {
	require_once FORMTESTER_DIR . 'admin/class-formtester-admin.php';
}

register_activation_hook( __FILE__, array( 'FormTester_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FormTester_Plugin', 'deactivate' ) );

FormTester_Plugin::instance();
