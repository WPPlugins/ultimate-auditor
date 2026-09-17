<?php
/**
 * Plugin Name: Ultimate Auditor
 * Plugin URI:  https://pluginauditor.com
 * Description: Audit your installed WordPress plugins for security, code quality, and standards issues, scored across six categories.
 * Version:     1.0.3
 * Author:      Mayank Majeji, Mahesh Pawar
 * Author URI:  https://profiles.wordpress.org/mayankmajeji/
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Text Domain: ultimate-auditor
 * Domain Path: /i18n/languages
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

if ( ! defined( 'WPINC' ) ) {
	die;
}

define( 'ULTAUD_VERSION', '1.0.3' );
define( 'ULTAUD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ULTAUD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ULTAUD_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
// API + app URLs. Production defaults; override in wp-config.php for local dev,
// e.g. define( 'ULTAUD_API_BASE', 'https://my-local.test/api' );.
if ( ! defined( 'ULTAUD_API_BASE' ) ) {
	define( 'ULTAUD_API_BASE', 'https://app.pluginauditor.com/api' );
}
if ( ! defined( 'ULTAUD_APP_URL' ) ) {
	define( 'ULTAUD_APP_URL', 'https://app.pluginauditor.com' );
}

// Autoloader.
require_once ULTAUD_PLUGIN_DIR . 'includes/class-loader.php';

/**
 * Initialize the plugin on plugins_loaded.
 */
function ultaud_init(): void {
	\UltimateAuditor\Init::get_instance()->init();
}
add_action( 'plugins_loaded', 'ultaud_init' );

// Activation hook.
register_activation_hook(
	__FILE__,
	function (): void {
		require_once ULTAUD_PLUGIN_DIR . 'includes/class-init.php';
		\UltimateAuditor\Init::get_instance()->activate();
	}
);

// Deactivation hook.
register_deactivation_hook(
	__FILE__,
	function (): void {
		require_once ULTAUD_PLUGIN_DIR . 'includes/class-init.php';
		\UltimateAuditor\Init::get_instance()->on_deactivate();
	}
);

// Uninstall hook.
register_uninstall_hook( __FILE__, array( 'UltimateAuditor\Settings', 'uninstall' ) );
