<?php
/**
 * Settings management class
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

namespace UltimateAuditor; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- "UltimateAuditor" is the plugin's namespace prefix.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Settings
 */
class Settings {

	/**
	 * Option name in wp_options table.
	 */
	private const OPTION_NAME = 'ultaud_settings';

	/**
	 * Singleton instance.
	 *
	 * @var Settings|null
	 */
	private static ?Settings $instance = null;

	/**
	 * Default option values.
	 *
	 * @var array<string, mixed>
	 */
	private array $defaults = array(
		'api_key'         => '',
		'site_registered' => false,
		'last_verify'     => null,
		'verify_cache'    => null,
		'grade_cache'     => array(),
	);

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Settings {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Get all settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings(): array {
		$settings = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		return wp_parse_args( $settings, $this->defaults );
	}

	/**
	 * Get a single option value.
	 *
	 * @param string $key     The option key.
	 * @param mixed  $fallback Default value if key doesn't exist.
	 * @return mixed
	 */
	public function get_option( string $key, $fallback = null ) {
		$settings = $this->get_settings();
		if ( array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}
		return $fallback;
	}

	/**
	 * Update a single option value.
	 *
	 * @param string $key   The option key.
	 * @param mixed  $value The value to set.
	 * @return bool
	 */
	public function update_option( string $key, $value ): bool {
		$settings         = $this->get_settings();
		$settings[ $key ] = $value;
		return update_option( self::OPTION_NAME, $settings );
	}

	/**
	 * Add default options on activation.
	 */
	public function add_default_options(): void {
		if ( get_option( self::OPTION_NAME ) === false ) {
			// autoload = 'no' — settings and the scan cache are only needed on
			// the plugin's own admin pages, not on every WordPress page load.
			add_option( self::OPTION_NAME, $this->defaults, '', 'no' );
		}
	}

	/**
	 * Brand monogram as a base64 SVG data URI for the admin menu icon.
	 * Falls back to a dashicon if the bundled SVG can't be read.
	 *
	 * @return string
	 */
	private function menu_icon(): string {
		$svg_path = ULTAUD_PLUGIN_DIR . 'assets/images/favicon.svg';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a small bundled plugin asset.
		$svg = is_readable( $svg_path ) ? file_get_contents( $svg_path ) : '';
		if ( '' === $svg ) {
			return 'dashicons-shield';
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding an inline SVG for a data URI, not obfuscation.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/**
	 * Register admin menu and submenu pages.
	 */
	public function add_admin_menu(): void {
		// Main menu page (Dashboard).
		add_menu_page(
			__( 'Ultimate Auditor', 'ultimate-auditor' ),
			__( 'Ultimate Auditor', 'ultimate-auditor' ),
			'manage_options',
			'ultimate-auditor',
			array( $this, 'render_dashboard_page' ),
			$this->menu_icon(),
			30
		);

		// Dashboard submenu — duplicate of main page for consistent label.
		add_submenu_page(
			'ultimate-auditor',
			__( 'Dashboard', 'ultimate-auditor' ),
			__( 'Dashboard', 'ultimate-auditor' ),
			'manage_options',
			'ultimate-auditor',
			array( $this, 'render_dashboard_page' )
		);

		// Plugins submenu.
		add_submenu_page(
			'ultimate-auditor',
			__( 'Plugins', 'ultimate-auditor' ),
			__( 'Plugins', 'ultimate-auditor' ),
			'manage_options',
			'ultaud-plugins',
			array( $this, 'render_plugins_page' )
		);

		// Settings submenu.
		add_submenu_page(
			'ultimate-auditor',
			__( 'Settings', 'ultimate-auditor' ),
			__( 'Settings', 'ultimate-auditor' ),
			'manage_options',
			'ultaud-settings',
			array( $this, 'render_settings_page' )
		);

		// Help submenu.
		add_submenu_page(
			'ultimate-auditor',
			__( 'Help', 'ultimate-auditor' ),
			__( 'Help', 'ultimate-auditor' ),
			'manage_options',
			'ultaud-help',
			array( $this, 'render_help_page' )
		);
	}

	/**
	 * Render the Dashboard page.
	 */
	public function render_dashboard_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ultimate-auditor' ) );
		}
		require_once ULTAUD_PLUGIN_DIR . 'includes/admin/views/dashboard.php';
	}

	/**
	 * Render the Settings page.
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ultimate-auditor' ) );
		}
		require_once ULTAUD_PLUGIN_DIR . 'includes/admin/views/settings.php';
	}

	/**
	 * Render the Plugins page.
	 */
	public function render_plugins_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ultimate-auditor' ) );
		}
		require_once ULTAUD_PLUGIN_DIR . 'includes/admin/views/plugins.php';
	}

	/**
	 * Render the Help page.
	 */
	public function render_help_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ultimate-auditor' ) );
		}
		require_once ULTAUD_PLUGIN_DIR . 'includes/admin/views/help.php';
	}

	/**
	 * Check if the API key is connected and valid.
	 *
	 * @return bool
	 */
	public function is_connected(): bool {
		$api_key  = $this->get_option( 'api_key', '' );
		$verified = $this->get_option( 'verify_cache' );

		// Consider connected if we have an API key and verify_cache contains valid data.
		// The API may return success:true, or just plan/quota fields directly.
		if ( empty( $api_key ) || ! is_array( $verified ) ) {
			return false;
		}

		// Check for explicit success flag or presence of plan data (both valid).
		return ! empty( $verified['success'] ) || isset( $verified['plan'] );
	}

	/**
	 * Get cached verify data.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_verify_cache(): ?array {
		$cache     = $this->get_option( 'verify_cache' );
		$last      = $this->get_option( 'last_verify' );
		$cache_ttl = 3600; // 1 hour.

		if ( ! is_array( $cache ) || empty( $last ) ) {
			return null;
		}

		if ( ( time() - (int) $last ) > $cache_ttl ) {
			return null; // Expired.
		}

		return $cache;
	}

	/**
	 * Delete all plugin data on uninstall.
	 */
	public static function uninstall(): void {
		delete_option( self::OPTION_NAME );
		delete_transient( 'ultaud_connected' );
	}
}
