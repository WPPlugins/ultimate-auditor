<?php
/**
 * Autoloader class for UltimateAuditor
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

namespace UltimateAuditor; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- "UltimateAuditor" is the plugin's namespace prefix.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Loader
 */
class Loader {

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'autoload' ) );
	}

	/**
	 * Autoload the plugin's classes.
	 *
	 * Every branch requires a fixed, literal path. The class name only selects a
	 * branch; it never forms part of an include path. Nothing here is derived
	 * from user input, so file inclusion is impossible by construction.
	 *
	 * @param string $class_name The fully-qualified class name to load.
	 */
	public static function autoload( string $class_name ): void {
		switch ( $class_name ) {
			case 'UltimateAuditor\\Api_Client':
				require_once ULTAUD_PLUGIN_DIR . 'includes/class-api-client.php';
				break;
			case 'UltimateAuditor\\Init':
				require_once ULTAUD_PLUGIN_DIR . 'includes/class-init.php';
				break;
			case 'UltimateAuditor\\Plugin_Scanner':
				require_once ULTAUD_PLUGIN_DIR . 'includes/class-plugin-scanner.php';
				break;
			case 'UltimateAuditor\\Rest_Api':
				require_once ULTAUD_PLUGIN_DIR . 'includes/class-rest-api.php';
				break;
			case 'UltimateAuditor\\Settings':
				require_once ULTAUD_PLUGIN_DIR . 'includes/class-settings.php';
				break;
			case 'UltimateAuditor\\Admin\\Admin':
				require_once ULTAUD_PLUGIN_DIR . 'includes/admin/class-admin.php';
				break;
			case 'UltimateAuditor\\Admin\\Ajax_Handler':
				require_once ULTAUD_PLUGIN_DIR . 'includes/admin/class-ajax-handler.php';
				break;
		}
	}
}

// Register the autoloader.
Loader::register();
