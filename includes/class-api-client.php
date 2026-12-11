<?php
/**
 * API Client class for communicating with pluginauditor.com
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

namespace UltimateAuditor; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- "UltimateAuditor" is the plugin's namespace prefix.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Api_Client
 */
class Api_Client {

	/**
	 * Singleton instance.
	 *
	 * @var Api_Client|null
	 */
	private static ?Api_Client $instance = null;

	/**
	 * API base URL.
	 *
	 * @var string
	 */
	private string $base_url;

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->base_url = rtrim( ULTAUD_API_BASE, '/' );
	}

	/**
	 * Get the singleton instance.
	 */
	public static function get_instance(): Api_Client {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Get the stored API key.
	 */
	private function get_api_key(): string {
		return (string) Settings::get_instance()->get_option( 'api_key', '' );
	}

	/**
	 * Get the normalised site URL (no trailing slash).
	 */
	private function get_site_url(): string {
		return rtrim( home_url(), '/' );
	}

	/**
	 * Make an API request.
	 *
	 * @param string               $endpoint The API endpoint (e.g. '/plugin/verify').
	 * @param array<string, mixed> $body     Request body params.
	 * @param string               $method   HTTP method.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function request( string $endpoint, array $body = array(), string $method = 'POST' ) {
		$body = array_merge(
			$body,
			array(
				'api_key'  => $this->get_api_key(),
				'site_url' => $this->get_site_url(),
			)
		);

		$args = array(
			'timeout' => 60,
			'headers' => array(
				'Accept' => 'application/json',
			),
			'body'    => $body,
		);

		if ( 'GET' === $method ) {
			$url      = add_query_arg( $body, $this->base_url . $endpoint );
			$response = wp_remote_get(
				$url,
				array(
					'timeout' => 60,
					'headers' => array( 'Accept' => 'application/json' ),
				)
			);
		} else {
			$response = wp_remote_post( $this->base_url . $endpoint, $args );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'invalid_response', __( 'Invalid API response.', 'ultimate-auditor' ) );
		}

		if ( $code >= 400 ) {
			$message    = $data['message'] ?? __( 'API request failed.', 'ultimate-auditor' );
			$error_code = $data['code'] ?? $data['error'] ?? 'api_error';
			return new \WP_Error( $error_code, $message );
		}

		return $data;
	}

	/**
	 * Verify API key and site registration.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function verify() {
		$result = $this->request( '/plugin/verify' );

		if ( ! is_wp_error( $result ) ) {
			$settings = Settings::get_instance();
			$settings->update_option( 'verify_cache', $result );
			$settings->update_option( 'last_verify', time() );

			if ( ! empty( $result['site_registered'] ) ) {
				$settings->update_option( 'site_registered', true );
			}
		}

		return $result;
	}

	/**
	 * Register the site with the API.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function register_site() {
		global $wp_version;

		return $this->request(
			'/plugin/register',
			array(
				'site_name'      => get_bloginfo( 'name' ),
				'wp_version'     => $wp_version,
				'plugin_version' => ULTAUD_VERSION,
			)
		);
	}

	/**
	 * Deactivate the site on the API server.
	 */
	public function deactivate_site(): void {
		$api_key = $this->get_api_key();
		if ( empty( $api_key ) ) {
			return;
		}

		// Short timeout — fire-and-forget. Deactivation must not block the WP admin UI.
		wp_remote_post(
			$this->base_url . '/plugin/deactivate',
			array(
				'timeout'  => 5,
				'blocking' => false,
				'headers'  => array( 'Accept' => 'application/json' ),
				'body'     => array(
					'api_key'  => $api_key,
					'site_url' => $this->get_site_url(),
				),
			)
		);
	}

	/**
	 * Submit a WP.org plugin for scanning by slug and version.
	 *
	 * Submit-then-poll: with async=1 the API answers at once with a scan_id and
	 * status "processing", then runs the scan after its response. Poll the
	 * result with get_scan_status(). Scanning a large plugin in a single request
	 * outlasted the request timeout (cURL error 28) and the API's proxy limit (HTTP 524).
	 *
	 * @param string $slug         Plugin slug.
	 * @param string $version      Plugin version.
	 * @param string $plugin_path  Folder name on disk (defaults to slug).
	 * @param string $bulk_scan_id    Optional bulk scan session ID for grouping results.
	 * @param int    $bulk_total_count Total plugins in the bulk session (0 = not a bulk scan).
	 * @return array<string, mixed>|\WP_Error
	 */
	public function scan_wporg( string $slug, string $version, string $plugin_path = '', string $bulk_scan_id = '', int $bulk_total_count = 0 ) {
		$body = array(
			'scan_mode'   => 'wporg',
			'slug'        => $slug,
			'version'     => $version,
			'slim'        => '1',
			'async'       => '1',
			'plugin_path' => $plugin_path ? $plugin_path : $slug,
		);

		if ( ! empty( $bulk_scan_id ) ) {
			$body['bulk_scan_id']     = $bulk_scan_id;
			$body['bulk_total_count'] = $bulk_total_count;
		}

		return $this->request( '/scan', $body );
	}

	/**
	 * Submit a non-WP.org plugin for scanning by uploading a ZIP.
	 *
	 * Submit-then-poll, like scan_wporg(): the API answers once the upload is
	 * received and runs the scan after its response.
	 *
	 * @param string $zip_path     Absolute path to the ZIP file.
	 * @param string $plugin_path  Folder name on disk (e.g. "my-premium-plugin").
	 * @param string $bulk_scan_id    Optional bulk scan session ID for grouping results.
	 * @param int    $bulk_total_count Total plugins in the bulk session (0 = not a bulk scan).
	 * @return array<string, mixed>|\WP_Error
	 */
	public function scan_zip( string $zip_path, string $plugin_path = '', string $bulk_scan_id = '', int $bulk_total_count = 0 ) {
		if ( ! file_exists( $zip_path ) ) {
			return new \WP_Error( 'file_not_found', __( 'ZIP file not found.', 'ultimate-auditor' ) );
		}

		$boundary = wp_generate_password( 24, false );
		$payload  = '';

		// Add regular fields.
		$fields = array(
			'api_key'     => $this->get_api_key(),
			'site_url'    => $this->get_site_url(),
			'slim'        => '1',
			'async'       => '1',
			'plugin_path' => $plugin_path,
		);

		if ( ! empty( $bulk_scan_id ) ) {
			$fields['bulk_scan_id']     = $bulk_scan_id;
			$fields['bulk_total_count'] = (string) $bulk_total_count;
		}

		foreach ( $fields as $name => $value ) {
			$payload .= '--' . $boundary . "\r\n";
			$payload .= 'Content-Disposition: form-data; name="' . $name . '"' . "\r\n\r\n";
			$payload .= $value . "\r\n";
		}

		// Add file field.
		$filename = basename( $zip_path );

		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		$file_contents = $wp_filesystem ? $wp_filesystem->get_contents( $zip_path ) : false;
		if ( false === $file_contents ) {
			return new \WP_Error( 'file_read_error', __( 'Could not read ZIP file.', 'ultimate-auditor' ) );
		}

		$payload .= '--' . $boundary . "\r\n";
		$payload .= 'Content-Disposition: form-data; name="plugin"; filename="' . $filename . '"' . "\r\n";
		$payload .= 'Content-Type: application/zip' . "\r\n\r\n";
		$payload .= $file_contents . "\r\n";
		$payload .= '--' . $boundary . '--' . "\r\n";

		$response = wp_remote_post(
			$this->base_url . '/scan',
			array(
				'timeout' => 60,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
				),
				'body'    => $payload,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'invalid_response', __( 'Invalid API response.', 'ultimate-auditor' ) );
		}

		if ( $code >= 400 ) {
			$message    = $data['message'] ?? __( 'Scan failed.', 'ultimate-auditor' );
			$error_code = $data['code'] ?? $data['error'] ?? 'scan_error';
			return new \WP_Error( $error_code, $message );
		}

		return $data;
	}

	/**
	 * Check on a submitted scan: GET /scan/{id}?slim=1.
	 *
	 * Returns the API response: status "processing" (keep polling), "complete"
	 * (the compact summary in data), or "failed" (with a message). The API key
	 * is deliberately not sent: the endpoint needs only the scan ID, and a key in
	 * a query string would end up in server and proxy logs.
	 *
	 * @param string $scan_id The scan UUID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function get_scan_status( string $scan_id ) {
		$response = wp_remote_get(
			$this->base_url . '/scan/' . rawurlencode( $scan_id ) . '?slim=1',
			array(
				'timeout' => 20,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'invalid_response', __( 'Invalid API response.', 'ultimate-auditor' ) );
		}

		if ( $code >= 400 ) {
			$message    = $data['message'] ?? __( 'Could not check the scan.', 'ultimate-auditor' );
			$error_code = $data['code'] ?? $data['error'] ?? 'scan_error';
			return new \WP_Error( $error_code, $message );
		}

		return $data;
	}

	/**
	 * Scan multiple WP.org plugins in a single batch request.
	 *
	 * @param array<int, array{slug: string, version: string, plugin_path?: string}> $plugins List of plugins to scan.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function scan_batch( array $plugins ) {
		$timeout = max( 300, count( $plugins ) * 15 );

		$response = wp_remote_post(
			$this->base_url . '/scan/batch',
			array(
				'timeout' => $timeout,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'api_key'  => $this->get_api_key(),
						'site_url' => $this->get_site_url(),
						'plugins'  => $plugins,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'invalid_response', __( 'Invalid API response.', 'ultimate-auditor' ) );
		}

		if ( $code >= 400 ) {
			$message    = $data['message'] ?? __( 'Batch scan failed.', 'ultimate-auditor' );
			$error_code = $data['code'] ?? $data['error'] ?? 'api_error';
			return new \WP_Error( $error_code, $message );
		}

		return $data;
	}

	/**
	 * Get scan result by ID.
	 *
	 * A completed scan result is immutable, so it is cached in a transient to
	 * avoid a redundant external request when the same report is viewed again.
	 *
	 * @param string $scan_id The scan UUID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function get_scan( string $scan_id ) {
		$scan_id   = sanitize_text_field( $scan_id );
		$cache_key = 'ultaud_scan_' . md5( $scan_id );

		$cached = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$result = $this->request( '/scan/' . $scan_id, array(), 'GET' );

		if ( ! is_wp_error( $result ) ) {
			set_transient( $cache_key, $result, 10 * MINUTE_IN_SECONDS );
		}

		return $result;
	}
}
