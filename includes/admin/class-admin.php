<?php
/**
 * Admin class — menu registration, asset enqueuing, action links
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

namespace UltimateAuditor\Admin; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- "UltimateAuditor" is the plugin's namespace prefix.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use UltimateAuditor\Settings;

/**
 * Class Admin
 */
class Admin {

	/**
	 * Plugin admin screen IDs.
	 *
	 * @var array<int, string>
	 */
	private const PLUGIN_SCREEN_IDS = array(
		'toplevel_page_ultimate-auditor',
		'ultimate-auditor_page_ultaud-settings',
		'ultimate-auditor_page_ultaud-plugins',
		'ultimate-auditor_page_ultaud-help',
	);

	/**
	 * Enqueue admin CSS and JS on plugin pages only.
	 */
	public function enqueue_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checking page slug for asset enqueuing only
		$page           = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$is_plugin_page = in_array( $page, array( 'ultimate-auditor', 'ultaud-settings', 'ultaud-plugins', 'ultaud-help' ), true );

		if ( ! $is_plugin_page && ! in_array( $screen->id, self::PLUGIN_SCREEN_IDS, true ) ) {
			return;
		}

		// Serve minified assets in production; readable ones when SCRIPT_DEBUG is on.
		$suffix = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';

		$css_rel = 'assets/css/admin' . $suffix . '.css';
		if ( ! file_exists( ULTAUD_PLUGIN_DIR . $css_rel ) ) {
			$css_rel = 'assets/css/admin.css';
		}
		wp_enqueue_style(
			'ultaud-admin',
			ULTAUD_PLUGIN_URL . $css_rel,
			array(),
			(string) filemtime( ULTAUD_PLUGIN_DIR . $css_rel )
		);

		$js_rel = 'assets/js/admin' . $suffix . '.js';
		if ( ! file_exists( ULTAUD_PLUGIN_DIR . $js_rel ) ) {
			$js_rel = 'assets/js/admin.js';
		}
		wp_enqueue_script(
			'ultaud-admin',
			ULTAUD_PLUGIN_URL . $js_rel,
			array( 'jquery' ),
			(string) filemtime( ULTAUD_PLUGIN_DIR . $js_rel ),
			true
		);

		wp_localize_script(
			'ultaud-admin',
			'ultaudAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'ultaud_scan_nonce' ),
				'pluginUrl'  => ULTAUD_PLUGIN_URL,
				'siteUrl'    => home_url(),
				'resultBase' => 'https://pluginauditor.com/scan/',
			)
		);

		// System info data for Help tab copy feature.
		global $wp_version;
		wp_localize_script(
			'ultaud-admin',
			'ultaudSystemInfo',
			array(
				'plugin_version' => ULTAUD_VERSION,
				'wp_version'     => $wp_version ?? '',
				'php_version'    => PHP_VERSION,
				'memory_limit'   => (string) ini_get( 'memory_limit' ),
				'api_connected'  => Settings::get_instance()->is_connected() ? 'Yes' : 'No',
			)
		);
	}

	/**
	 * Add custom body class on plugin pages.
	 *
	 * @param string $classes Existing admin body classes.
	 * @return string
	 */
	public function add_admin_body_class( string $classes ): string {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return $classes;
		}

		$screen = get_current_screen();
		if ( ! $screen ) {
			return $classes;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checking page slug for display only
		$page           = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$is_plugin_page = in_array( $page, array( 'ultimate-auditor', 'ultaud-settings', 'ultaud-plugins', 'ultaud-help' ), true );

		if ( $is_plugin_page || in_array( $screen->id, self::PLUGIN_SCREEN_IDS, true ) ) {
			$classes .= ' ultaud-admin';
		}

		return $classes;
	}

	/**
	 * Remove third-party admin notices from plugin pages.
	 */
	public function hide_admin_notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, self::PLUGIN_SCREEN_IDS, true ) ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	/**
	 * Add score badge and scan link to every plugin row in plugins.php.
	 *
	 * @param array<int, string> $links       Existing action links.
	 * @param string             $plugin_file Plugin file path.
	 * @return array<int, string>
	 */
	public function add_plugin_action_links( array $links, string $plugin_file ): array {
		$settings    = Settings::get_instance();
		$grade_cache = $settings->get_option( 'grade_cache', array() );

		if ( ! is_array( $grade_cache ) ) {
			$grade_cache = array();
		}

		// Derive slug from plugin file.
		$slug = dirname( $plugin_file );
		if ( '.' === $slug ) {
			$slug = basename( $plugin_file, '.php' );
		}

		// Add score badge if a score is cached.
		$cached = $grade_cache[ $slug ] ?? null;
		if ( is_array( $cached ) && isset( $cached['score'] ) && null !== $cached['score'] ) {
			$score = (int) $cached['score'];
			if ( $score >= 90 ) {
				$color = '#15803d';
			} elseif ( $score >= 50 ) {
				$color = '#b45309';
			} else {
				$color = '#b91c1c';
			}

			$links[] = sprintf(
				'<span class="ultaud-grade-badge" style="color:%s;font-weight:700;">%s %d</span>',
				esc_attr( $color ),
				esc_html__( 'Score:', 'ultimate-auditor' ),
				$score
			);
		}

		// Add scan link if connected.
		if ( $settings->is_connected() ) {
			$links[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=ultaud-plugins' ) ),
				esc_html__( 'Scan', 'ultimate-auditor' )
			);
		}

		return $links;
	}

	/**
	 * Add a "Settings" link to the Ultimate Auditor row on the Plugins screen.
	 * Registered on plugin_action_links_{basename}, so it targets our row only.
	 *
	 * @param array<int|string, string> $links Existing action links.
	 * @return array<int|string, string>
	 */
	public function add_settings_action_link( array $links ): array {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=ultaud-settings' ) ),
			esc_html__( 'Settings', 'ultimate-auditor' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}
}
