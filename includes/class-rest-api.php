<?php
/**
 * REST API — inbound calls from pluginauditor.com.
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

namespace UltimateAuditor; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- "UltimateAuditor" is the plugin's namespace prefix.

defined( 'ABSPATH' ) || exit;

/**
 * Class Rest_Api
 *
 * All endpoints live under wp-json/ultimate-auditor/v1/.
 * Auth is via the X-UA-Key header (must match the stored api_key option).
 *
 * Routes:
 *
 *  POST  prepare-rescan
 *        Checks the plugin is installed and active, creates a ZIP, stores it
 *        with a one-time download token (5-minute TTL).
 *        Returns: { download_url, token, expires_at, plugin_status }
 *
 *  GET   download-plugin?token=xxx
 *        Serves the ZIP for a valid token, deletes token + file after serving.
 *        One-time use — a second request with the same token returns 410.
 *
 *  GET   sync-plugins
 *        Returns the full installed plugin list with active/inactive status.
 *        Called when the user clicks "Sync Plugins" in the dashboard.
 */
class Rest_Api {

	private const ROUTE_NAMESPACE = 'ultimate-auditor/v1';
	private const TOKEN_TTL       = 300; // seconds — 5 minutes.

	/**
	 * Register all REST routes.
	 * Hooked onto rest_api_init.
	 */
	public function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/prepare-rescan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_prepare_rescan' ),
				'permission_callback' => array( $this, 'verify_key' ),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/download-plugin',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_download' ),
				'permission_callback' => array( $this, 'verify_download_token' ),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/sync-plugins',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle_sync_plugins' ),
				'permission_callback' => array( $this, 'verify_key' ),
			)
		);
	}

	// ── Auth ──────────────────────────────────────────────────────────────────

	/**
	 * Permission callback: the X-UA-Key header must match the stored API key.
	 * Uses hash_equals to prevent timing attacks.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return bool
	 */
	public function verify_key( \WP_REST_Request $request ): bool {
		$stored = Settings::get_instance()->get_option( 'api_key', '' );

		if ( empty( $stored ) ) {
			return false; // Plugin is not connected — reject everything.
		}

		$provided = (string) $request->get_header( 'X-UA-Key' );

		return hash_equals( $stored, $provided );
	}

	/**
	 * Permission callback: the request must carry a valid, unexpired one-time
	 * download token (issued by /prepare-rescan). The token is the credential.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return bool
	 */
	public function verify_download_token( \WP_REST_Request $request ): bool {
		$token = sanitize_text_field( (string) ( $request->get_param( 'token' ) ?? '' ) );

		if ( '' === $token ) {
			return false;
		}

		return is_array( get_transient( 'ultaud_dl_' . $token ) );
	}

	// ── Endpoints ─────────────────────────────────────────────────────────────

	/**
	 * POST /prepare-rescan
	 *
	 * Verifies the plugin exists and is active, creates a ZIP, issues a
	 * one-time download token, and returns the download URL.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public function handle_prepare_rescan( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->verify_key( $request ) ) {
			return new \WP_REST_Response( array( 'message' => 'Unauthorized.' ), 401 );
		}

		$plugin_path = sanitize_text_field( (string) ( $request->get_param( 'plugin_path' ) ?? '' ) );

		if ( empty( $plugin_path ) ) {
			return new \WP_REST_Response( array( 'message' => 'plugin_path is required.' ), 422 );
		}

		// Prevent directory traversal.
		if ( strpos( $plugin_path, '..' ) !== false || strpos( $plugin_path, '/' ) !== false ) {
			return new \WP_REST_Response( array( 'message' => 'Invalid plugin_path.' ), 422 );
		}

		$plugin_dir = WP_PLUGIN_DIR . '/' . $plugin_path;

		if ( ! is_dir( $plugin_dir ) ) {
			return new \WP_REST_Response(
				array(
					'message'       => 'Plugin directory not found.',
					'plugin_status' => 'missing',
				),
				404
			);
		}

		// Determine the plugin's current active/inactive status.
		$plugin_status = $this->get_plugin_status( $plugin_path );

		// Create the ZIP.
		$scanner  = new Plugin_Scanner();
		$zip_path = $scanner->zip_plugin( $plugin_dir );

		if ( ! $zip_path ) {
			return new \WP_REST_Response( array( 'message' => 'Could not create plugin ZIP.' ), 500 );
		}

		// Generate a one-time token and cache the zip path.
		$token      = bin2hex( random_bytes( 32 ) ); // 64-char hex token
		$expires_at = time() + self::TOKEN_TTL;

		set_transient(
			'ultaud_dl_' . $token,
			array(
				'zip_path'    => $zip_path,
				'plugin_path' => $plugin_path,
				'expires_at'  => $expires_at,
			),
			self::TOKEN_TTL
		);

		$download_url = rest_url( self::ROUTE_NAMESPACE . '/download-plugin' );

		return new \WP_REST_Response(
			array(
				'download_url'  => $download_url,
				'token'         => $token,
				'expires_at'    => $expires_at,
				'plugin_status' => $plugin_status,
			),
			200
		);
	}

	/**
	 * GET /download-plugin?token=xxx
	 *
	 * Serves the ZIP for a valid one-time token, then invalidates the token
	 * and deletes the ZIP file. A second request with the same token → 410.
	 *
	 * Note: on success this method outputs binary data and exits — it never
	 * returns a WP_REST_Response. WordPress is fine with early exit() inside
	 * REST callbacks.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response On failure only — success path exits.
	 */
	public function handle_download( \WP_REST_Request $request ): \WP_REST_Response {
		$token = sanitize_text_field( (string) ( $request->get_param( 'token' ) ?? '' ) );

		if ( empty( $token ) ) {
			return new \WP_REST_Response( array( 'message' => 'Token required.' ), 400 );
		}

		$data = get_transient( 'ultaud_dl_' . $token );

		if ( ! is_array( $data ) ) {
			return new \WP_REST_Response( array( 'message' => 'Invalid or expired token.' ), 410 );
		}

		$zip_path = $data['zip_path'] ?? '';

		if ( ! file_exists( $zip_path ) ) {
			delete_transient( 'ultaud_dl_' . $token );
			return new \WP_REST_Response( array( 'message' => 'ZIP file no longer available.' ), 410 );
		}

		// Consume token immediately — prevents replay even if download fails midway.
		delete_transient( 'ultaud_dl_' . $token );

		// Flush any output buffering WordPress may have started.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$filename = basename( $zip_path );
		$filesize = (int) filesize( $zip_path );

		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . $filesize );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $zip_path );

		// Clean up the temp ZIP.
		wp_delete_file( $zip_path );

		exit;
	}

	/**
	 * GET /sync-plugins
	 *
	 * Returns the full list of installed plugins and their active/inactive
	 * status. Called on-demand when the user clicks "Sync Plugins" in the
	 * pluginauditor.com dashboard. No polling — triggered manually.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response
	 */
	public function handle_sync_plugins( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->verify_key( $request ) ) {
			return new \WP_REST_Response( array( 'message' => 'Unauthorized.' ), 401 );
		}

		$scanner = new Plugin_Scanner();
		$plugins = $scanner->get_installed_plugins();

		$payload = array();
		foreach ( $plugins as $data ) {
			$payload[] = array(
				'plugin_path' => $data['slug'],    // folder name (or standalone basename).
				'plugin_slug' => $data['slug'],
				'name'        => $data['name'],
				'version'     => $data['version'],
				'is_active'   => $data['is_active'],
				'is_wporg'    => $data['is_wporg'],
			);
		}

		return new \WP_REST_Response(
			array(
				'plugins'   => $payload,
				'total'     => count( $payload ),
				'synced_at' => time(),
			),
			200
		);
	}

	// ── Helpers ───────────────────────────────────────────────────────────────

	/**
	 * Get the active/inactive/missing status of a plugin by its folder name.
	 *
	 * @param string $plugin_path Folder name (e.g. "contact-form-7").
	 * @return string "active" | "inactive" | "missing"
	 */
	private function get_plugin_status( string $plugin_path ): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins = get_plugins();

		foreach ( $all_plugins as $plugin_file => $plugin_data ) {
			if ( dirname( $plugin_file ) !== $plugin_path ) {
				continue;
			}
			return is_plugin_active( $plugin_file ) ? 'active' : 'inactive';
		}

		return 'missing';
	}
}
