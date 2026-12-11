<?php
/**
 * AJAX Handler class
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

namespace UltimateAuditor\Admin; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- "UltimateAuditor" is the plugin's namespace prefix.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use UltimateAuditor\Api_Client;
use UltimateAuditor\Plugin_Scanner;
use UltimateAuditor\Settings;

/**
 * Class Ajax_Handler
 */
class Ajax_Handler {

	/**
	 * Handle the AJAX scan request.
	 */
	public function handle_scan(): void {
		check_ajax_referer( 'ultaud_scan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ultimate-auditor' ) ) );
		}

		// Zipping + uploading a large plugin can take well over 30 s on shared hosting.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Extends max execution time for long scan/upload work; silently ignored on hosts where it is disabled.
		@set_time_limit( 120 );

		$plugin_file      = isset( $_POST['plugin_file'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin_file'] ) ) : '';
		$slug             = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
		$version          = isset( $_POST['version'] ) ? sanitize_text_field( wp_unslash( $_POST['version'] ) ) : '';
		$is_wporg         = isset( $_POST['is_wporg'] ) ? (bool) sanitize_text_field( wp_unslash( $_POST['is_wporg'] ) ) : false;
		$bulk_scan_id     = isset( $_POST['bulk_scan_id'] ) ? sanitize_text_field( wp_unslash( $_POST['bulk_scan_id'] ) ) : '';
		$bulk_total_count = isset( $_POST['bulk_total_count'] ) ? absint( wp_unslash( $_POST['bulk_total_count'] ) ) : 0;

		// plugin_path = the folder name used on disk (matches what we store in site_plugins).
		// For folder plugins it equals the slug; for standalone-file plugins (hello.php) it
		// equals the filename without extension.  Sent by JS from plugin_data.slug.
		$plugin_path = isset( $_POST['plugin_path'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin_path'] ) ) : $slug;

		if ( empty( $slug ) ) {
			wp_send_json_error( array( 'message' => __( 'Plugin slug is required.', 'ultimate-auditor' ) ) );
		}

		$client = Api_Client::get_instance();

		if ( $is_wporg ) {
			$result = $client->scan_wporg( $slug, $version, $plugin_path, $bulk_scan_id, $bulk_total_count );
		} else {
			// Only a genuinely installed plugin file may be zipped. Validating
			// $plugin_file against the installed-plugins list confines the path
			// built below to a real plugin folder and prevents any directory
			// traversal from a crafted plugin_file value.
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if ( '' === $plugin_file || ! array_key_exists( $plugin_file, get_plugins() ) ) {
				wp_send_json_error( array( 'message' => __( 'Unknown or invalid plugin.', 'ultimate-auditor' ) ) );
			}

			$plugin_dir_name = dirname( $plugin_file );

			// Single-file plugins (e.g. hello.php) have no folder of their own;
			// there is nothing safe to archive, so reject rather than zip the
			// entire plugins directory.
			if ( '.' === $plugin_dir_name ) {
				wp_send_json_error( array( 'message' => __( 'Single-file plugins cannot be scanned this way.', 'ultimate-auditor' ) ) );
			}

			$scanner  = new Plugin_Scanner();
			$zip_dir  = WP_PLUGIN_DIR . '/' . $plugin_dir_name;
			$zip_path = $scanner->zip_plugin( $zip_dir );

			if ( ! $zip_path ) {
				wp_send_json_error( array( 'message' => __( 'Could not create ZIP archive.', 'ultimate-auditor' ) ) );
			}

			try {
				$result = $client->scan_zip( $zip_path, $plugin_path, $bulk_scan_id, $bulk_total_count );
			} finally {
				// Guaranteed cleanup — runs even if scan_zip() throws unexpectedly.
				wp_delete_file( $zip_path );
			}
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
		}

		// Submit-then-poll: the API accepted the scan and runs it after its response.
		// The browser now polls ultaud_scan_status with this scan_id until it finishes.
		if ( 'processing' === ( $result['status'] ?? '' ) ) {
			wp_send_json_success(
				array(
					'pending' => true,
					'scan_id' => sanitize_text_field( $result['scan_id'] ?? '' ),
				)
			);
		}

		// An API that answers with the finished result in one request is handled as before.
		wp_send_json_success( $this->finalize_scan( $slug, $result ) );
	}

	/**
	 * Handle the AJAX scan-status poll for a submitted scan.
	 *
	 * Each call makes one short request to the API, so neither this site's PHP
	 * time limit nor the API's proxy limit applies to how long the scan takes.
	 */
	public function handle_scan_status(): void {
		check_ajax_referer( 'ultaud_scan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ultimate-auditor' ) ) );
		}

		$scan_id = isset( $_POST['scan_id'] ) ? sanitize_text_field( wp_unslash( $_POST['scan_id'] ) ) : '';
		$slug    = isset( $_POST['slug'] ) ? sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';

		// Scan IDs are UUIDs; accepting nothing else keeps the value from altering the API request path.
		if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $scan_id ) || '' === $slug ) {
			wp_send_json_error( array( 'message' => __( 'Invalid scan.', 'ultimate-auditor' ) ) );
		}

		$result = Api_Client::get_instance()->get_scan_status( $scan_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
		}

		$status = $result['status'] ?? '';

		if ( 'processing' === $status ) {
			wp_send_json_success(
				array(
					'pending' => true,
					'scan_id' => $scan_id,
				)
			);
		}

		if ( 'complete' !== $status || empty( $result['success'] ) ) {
			wp_send_json_error(
				array(
					'message' => $result['message'] ?? __( 'Scan failed.', 'ultimate-auditor' ),
					'code'    => 'scan_failed',
				)
			);
		}

		wp_send_json_success( $this->finalize_scan( $slug, $result ) );
	}

	/**
	 * Cache a finished scan's result and return the payload the plugins table renders.
	 *
	 * @param string               $slug   Plugin slug (the grade cache key).
	 * @param array<string, mixed> $result Finished scan response from the API.
	 * @return array<string, mixed>
	 */
	private function finalize_scan( string $slug, array $result ): array {
		// Cache the scan result (score + severity + categories + flags + behavior).
		$settings = Settings::get_instance();
		$cache    = $settings->get_option( 'grade_cache', array() );

		if ( ! is_array( $cache ) ) {
			$cache = array();
		}

		$data  = is_array( $result['data'] ?? null ) ? $result['data'] : array();
		$sev   = is_array( $data['severity'] ?? null ) ? array_map( 'intval', $data['severity'] ) : array();
		$cats  = is_array( $data['categories'] ?? null ) ? array_map( 'intval', $data['categories'] ) : array();
		$flags = is_array( $data['flags'] ?? null ) ? $data['flags'] : array();
		$behav = is_array( $data['behavior'] ?? null ) ? $data['behavior'] : array();
		$sid   = sanitize_text_field( $result['scan_id'] ?? '' );
		$rurl  = sanitize_url( $data['report_url'] ?? '' );

		$cache[ $slug ] = array(
			'score'      => isset( $data['score'] ) ? (int) $data['score'] : null,
			'categories' => $cats,
			'severity'   => $sev,
			'flags'      => $flags,
			'behavior'   => $behav,
			'report_url' => $rurl ? $rurl : ( $sid ? ULTAUD_APP_URL . '/scan/' . $sid : '' ),
			'scan_id'    => $sid,
			'date'       => time(),
		);
		$settings->update_option( 'grade_cache', $cache );

		// Increment the local quota counter — avoids a second API round-trip per scan.
		// The full verify_cache is refreshed the next time the Settings page loads.
		$verify_cache = $settings->get_verify_cache();
		if ( is_array( $verify_cache ) ) {
			$used                          = (int) ( $verify_cache['quota']['used'] ?? 0 );
			$verify_cache['quota']['used'] = $used + 1;
			$settings->update_option( 'verify_cache', $verify_cache );
		}

		$has_crit_high = ( ( $sev['critical'] ?? 0 ) + ( $sev['high'] ?? 0 ) ) > 0;

		return array(
			'scan_id'       => $sid,
			'result_url'    => $cache[ $slug ]['report_url'],
			'score'         => $cache[ $slug ]['score'],
			'categories'    => $cats,
			'severity'      => $sev,
			'flags'         => $flags,
			'has_crit_high' => $has_crit_high,
		);
	}

	/**
	 * Handle the AJAX batch scan request (WP.org plugins only).
	 */
	public function handle_scan_batch(): void {
		check_ajax_referer( 'ultaud_scan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ultimate-auditor' ) ) );
		}

		// Batch requests wait on the remote API for every plugin — allow adequate time.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- Extends max execution time for long scan/upload work; silently ignored on hosts where it is disabled.
		@set_time_limit( 120 );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-field below
		$raw     = isset( $_POST['plugins'] ) ? wp_unslash( $_POST['plugins'] ) : '';
		$plugins = json_decode( is_string( $raw ) ? $raw : '', true );

		if ( ! is_array( $plugins ) || empty( $plugins ) ) {
			wp_send_json_error( array( 'message' => __( 'No plugins provided.', 'ultimate-auditor' ) ) );
		}

		$sanitized = array();
		foreach ( $plugins as $plugin ) {
			$slug        = sanitize_text_field( $plugin['slug'] ?? '' );
			$version     = sanitize_text_field( $plugin['version'] ?? '' );
			$plugin_path = sanitize_text_field( $plugin['plugin_path'] ?? $slug );
			if ( ! empty( $slug ) ) {
				$sanitized[] = array(
					'slug'        => $slug,
					'version'     => $version,
					'plugin_path' => $plugin_path ? $plugin_path : $slug,
				);
			}
		}

		if ( empty( $sanitized ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid plugins provided.', 'ultimate-auditor' ) ) );
		}

		$client = Api_Client::get_instance();
		$result = $client->scan_batch( $sanitized );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'code'    => $result->get_error_code(),
				)
			);
		}

		// Cache grades for all successful results.
		$settings = Settings::get_instance();
		$cache    = $settings->get_option( 'grade_cache', array() );

		if ( ! is_array( $cache ) ) {
			$cache = array();
		}

		$results = $result['results'] ?? array();
		foreach ( $results as $item ) {
			$slug = $item['slug'] ?? '';
			if ( empty( $slug ) ) {
				continue;
			}

			$data  = is_array( $item['data'] ?? null ) ? $item['data'] : $item;
			$sev   = is_array( $data['severity'] ?? null ) ? array_map( 'intval', $data['severity'] ) : array();
			$cats  = is_array( $data['categories'] ?? null ) ? array_map( 'intval', $data['categories'] ) : array();
			$flags = is_array( $data['flags'] ?? null ) ? $data['flags'] : array();
			$behav = is_array( $data['behavior'] ?? null ) ? $data['behavior'] : array();
			$sid   = sanitize_text_field( $item['scan_id'] ?? '' );
			$rurl  = sanitize_url( $data['report_url'] ?? '' );

			$cache[ $slug ] = array(
				'score'      => isset( $data['score'] ) ? (int) $data['score'] : null,
				'categories' => $cats,
				'severity'   => $sev,
				'flags'      => $flags,
				'behavior'   => $behav,
				'report_url' => $rurl ? $rurl : ( $sid ? ULTAUD_APP_URL . '/scan/' . $sid : '' ),
				'scan_id'    => $sid,
				'date'       => time(),
			);
		}
		$settings->update_option( 'grade_cache', $cache );

		// Increment local quota counter by the number of successful results.
		$verify_cache = $settings->get_verify_cache();
		if ( is_array( $verify_cache ) ) {
			$used                          = (int) ( $verify_cache['quota']['used'] ?? 0 );
			$verify_cache['quota']['used'] = $used + count( $results );
			$settings->update_option( 'verify_cache', $verify_cache );
		}

		wp_send_json_success(
			array(
				'session_id' => $result['session_id'] ?? '',
				'results'    => $results,
				'errors'     => $result['errors'] ?? array(),
				'summary'    => $result['summary'] ?? array(),
			)
		);
	}

	/**
	 * Handle the AJAX connect (verify + register) request.
	 */
	public function handle_connect(): void {
		check_ajax_referer( 'ultaud_scan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ultimate-auditor' ) ) );
		}

		$api_key = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';

		// Validate API key format: ultaud_ + 40 hex chars.
		if ( ! preg_match( '/^ultauditor_site_[0-9a-f]{40}$/i', $api_key ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid API key format. Must start with ultauditor_site_ followed by 40 characters.', 'ultimate-auditor' ) ) );
		}

		$settings = Settings::get_instance();
		$settings->update_option( 'api_key', $api_key );

		$client = Api_Client::get_instance();
		$result = $client->verify();

		if ( is_wp_error( $result ) ) {
			// Clear the key on failure.
			$settings->update_option( 'api_key', '' );
			$settings->update_option( 'verify_cache', null );
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		// If site is not registered and auto_add is false, register explicitly.
		if ( empty( $result['site_registered'] ) && empty( $result['auto_add'] ) ) {
			$register_result = $client->register_site();
			if ( is_wp_error( $register_result ) ) {
				wp_send_json_error( array( 'message' => $register_result->get_error_message() ) );
			}
		}

		// Cache the verify response and timestamp.
		$settings->update_option( 'verify_cache', $result );
		$settings->update_option( 'last_verify', time() );

		wp_send_json_success(
			array(
				'message'         => __( 'Connected successfully.', 'ultimate-auditor' ),
				'plan'            => $result['plan'] ?? 'free',
				'scan_limit'      => $result['scan_limit'] ?? 30,
				'scans_used'      => $result['scans_used'] ?? 0,
				'quota_remaining' => $result['quota_remaining'] ?? 30,
			)
		);
	}

	/**
	 * Handle the AJAX disconnect request.
	 */
	public function handle_disconnect(): void {
		check_ajax_referer( 'ultaud_scan_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'ultimate-auditor' ) ) );
		}

		$settings = Settings::get_instance();
		$settings->update_option( 'api_key', '' );
		$settings->update_option( 'site_registered', false );
		$settings->update_option( 'verify_cache', null );
		$settings->update_option( 'last_verify', null );

		wp_send_json_success(
			array(
				'message' => __( 'Disconnected successfully.', 'ultimate-auditor' ),
			)
		);
	}
}
