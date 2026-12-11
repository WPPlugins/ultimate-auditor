<?php
/**
 * Plugin initialization class
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

namespace UltimateAuditor; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- "UltimateAuditor" is the plugin's namespace prefix.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Init
 */
class Init {

	/**
	 * Singleton instance.
	 *
	 * @var Init|null
	 */
	private static ?Init $instance = null;

	/**
	 * Settings instance.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Admin hooks registered flag.
	 *
	 * @var bool
	 */
	private static bool $admin_hooks_registered = false;

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Init {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize the plugin.
	 */
	public function init(): void {
		if ( defined( 'ULTAUD_INIT_DONE' ) ) {
			return;
		}
		define( 'ULTAUD_INIT_DONE', true );

		$this->load_dependencies();
		$this->settings = Settings::get_instance();
		$this->init_hooks();
	}

	/**
	 * Load plugin dependencies.
	 */
	private function load_dependencies(): void {
		// All classes are autoloaded via class-loader.php.
	}

	/**
	 * Initialize WordPress hooks.
	 */
	private function init_hooks(): void {
		// REST API — available on all requests, not just admin.
		add_action( 'rest_api_init', array( new Rest_Api(), 'register_routes' ) );

		// Plugin lifecycle hooks — fire-and-forget status pushes to pluginauditor.com.
		// These are event-driven (not polling) so they have no ongoing performance cost.
		add_action( 'activated_plugin', array( $this, 'on_plugin_activated' ), 10, 1 );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_deactivated' ), 10, 1 );
		add_action( 'deleted_plugin', array( $this, 'on_plugin_deleted' ), 10, 1 );

		if ( is_admin() && ! self::$admin_hooks_registered ) {
			$admin = new Admin\Admin();

			add_action( 'admin_menu', array( $this->settings, 'add_admin_menu' ) );
			add_action( 'admin_enqueue_scripts', array( $admin, 'enqueue_assets' ) );
			add_filter( 'admin_body_class', array( $admin, 'add_admin_body_class' ) );
			add_action( 'in_admin_header', array( $admin, 'hide_admin_notices' ) );
			add_action( 'wp_ajax_ultaud_scan', array( new Admin\Ajax_Handler(), 'handle_scan' ) );
			add_action( 'wp_ajax_ultaud_scan_status', array( new Admin\Ajax_Handler(), 'handle_scan_status' ) );
			add_action( 'wp_ajax_ultaud_scan_batch', array( new Admin\Ajax_Handler(), 'handle_scan_batch' ) );
			add_action( 'wp_ajax_ultaud_connect', array( new Admin\Ajax_Handler(), 'handle_connect' ) );
			add_action( 'wp_ajax_ultaud_disconnect', array( new Admin\Ajax_Handler(), 'handle_disconnect' ) );
			add_filter( 'plugin_action_links', array( $admin, 'add_plugin_action_links' ), 10, 2 );
			add_filter( 'plugin_action_links_' . ULTAUD_PLUGIN_BASENAME, array( $admin, 'add_settings_action_link' ) );
			add_action( 'admin_init', array( $this, 'maybe_activation_redirect' ) );

			self::$admin_hooks_registered = true;
		}
	}

	/**
	 * Push a plugin status change to pluginauditor.com.
	 * Fire-and-forget (blocking=false) — never delays the WP admin UI.
	 *
	 * @param string $plugin_file Plugin file relative to wp-content/plugins (e.g. "cf7/cf7.php").
	 * @param string $status      New status: "active" | "inactive" | "deleted".
	 */
	private function push_plugin_status( string $plugin_file, string $status ): void {
		$api_key = Settings::get_instance()->get_option( 'api_key', '' );

		if ( empty( $api_key ) ) {
			return; // Not connected — nothing to push.
		}

		$plugin_path = dirname( $plugin_file );
		if ( '.' === $plugin_path ) {
			$plugin_path = basename( $plugin_file, '.php' ); // standalone file plugin.
		}

		// Debounce: skip the push if the same status for this plugin was already
		// sent very recently, so rapid duplicate hook fires don't repeat the call.
		$dedupe_key = 'ultaud_status_' . md5( $plugin_path );
		if ( get_transient( $dedupe_key ) === $status ) {
			return;
		}
		set_transient( $dedupe_key, $status, 2 * MINUTE_IN_SECONDS );

		$base_url = rtrim( ULTAUD_API_BASE, '/' );

		wp_remote_post(
			$base_url . '/plugin/status',
			array(
				'timeout'  => 5,
				'blocking' => false, // Fire and forget.
				'headers'  => array( 'Accept' => 'application/json' ),
				'body'     => array(
					'api_key'     => $api_key,
					'site_url'    => rtrim( home_url(), '/' ),
					'plugin_path' => $plugin_path,
					'status'      => $status,
				),
			)
		);
	}

	/**
	 * Fired when any plugin is activated.
	 *
	 * @param string $plugin_file Plugin file (e.g. "contact-form-7/wp-contact-form-7.php").
	 */
	public function on_plugin_activated( string $plugin_file ): void {
		$this->push_plugin_status( $plugin_file, 'active' );
	}

	/**
	 * Fired when any plugin is deactivated.
	 *
	 * @param string $plugin_file Plugin file.
	 */
	public function on_plugin_deactivated( string $plugin_file ): void {
		$this->push_plugin_status( $plugin_file, 'inactive' );
	}

	/**
	 * Fired when any plugin is deleted.
	 *
	 * @param string $plugin_file Plugin file.
	 */
	public function on_plugin_deleted( string $plugin_file ): void {
		$this->push_plugin_status( $plugin_file, 'deleted' );
	}

	/**
	 * Plugin activation.
	 */
	public function activate(): void {
		$this->settings = Settings::get_instance();
		$this->settings->add_default_options();

		// Flag a one-time redirect to the Settings page on the next admin load.
		set_transient( 'ultaud_activation_redirect', true, 30 );
	}

	/**
	 * Redirect to the Settings page once, right after single-plugin activation.
	 * Skips bulk activation so it never hijacks a multi-plugin activate.
	 */
	public function maybe_activation_redirect(): void {
		if ( ! get_transient( 'ultaud_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'ultaud_activation_redirect' );

		// Don't hijack "Activate" on a bulk selection.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of core's bulk-activate marker.
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=ultaud-settings' ) );
		exit;
	}

	/**
	 * Plugin deactivation — notify the API server.
	 */
	public function on_deactivate(): void {
		Api_Client::get_instance()->deactivate_site();
	}
}
