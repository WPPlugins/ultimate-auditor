<?php
/**
 * Settings Tab View
 *
 * @package UltimateAuditor
 *
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * Template variables are scoped to this file.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'ultimate-auditor' ) );
}

use UltimateAuditor\Settings;

use UltimateAuditor\Api_Client;

$settings     = Settings::get_instance();
$api_key      = $settings->get_option( 'api_key', '' );
$is_connected = $settings->is_connected();
$verify_cache = $settings->get_verify_cache();

// If connected but cache expired, re-verify from API.
if ( $is_connected && ! is_array( $verify_cache ) ) {
	$api   = Api_Client::get_instance();
	$fresh = $api->verify( $api_key );
	if ( ! is_wp_error( $fresh ) && is_array( $fresh ) ) {
		$verify_cache = $fresh;
	}
}

$plugin_version = defined( 'ULTAUD_VERSION' ) ? ULTAUD_VERSION : '1.0.0';

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection
$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

$nav_items = array(
	'ultimate-auditor' => __( 'Dashboard', 'ultimate-auditor' ),
	'ultaud-plugins'   => __( 'Plugins', 'ultimate-auditor' ),
	'ultaud-settings'  => __( 'Settings', 'ultimate-auditor' ),
	'ultaud-help'      => __( 'Help', 'ultimate-auditor' ),
);
?>
<div class="ua-page ua-page--settings">
	<div class="ua-header">
		<div class="ua-header-inner">
			<div class="ua-left">
				<a class="ua-logo" href="<?php echo esc_url( admin_url( 'admin.php?page=ultimate-auditor' ) ); ?>">
					<img alt="Ultimate Auditor" src="<?php echo esc_url( ULTAUD_PLUGIN_URL . 'assets/images/favicon.svg' ); ?>" width="28" height="28" style="display: block;" />
					<span class="ua-brand">Ultimate Auditor</span>
				</a>
				<span class="ua-version">v<?php echo esc_html( $plugin_version ); ?></span>
			</div>
			<nav class="ua-nav">
				<?php foreach ( $nav_items as $page_slug => $page_label ) : ?>
					<a class="ua-nav-item<?php echo $current_page === $page_slug ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page_slug ) ); ?>">
						<?php echo esc_html( $page_label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
		</div>
	</div>

	<div class="ua-body">
		<div class="ua-body-header">
			<div class="ua-bh-left">
				<img alt="Ultimate Auditor" src="<?php echo esc_url( ULTAUD_PLUGIN_URL . 'assets/images/favicon.svg' ); ?>" width="32" height="32" />
			</div>
			<div class="ua-bh-right">
				<h1><?php esc_html_e( 'Settings', 'ultimate-auditor' ); ?></h1>
				<p class="ua-page-desc"><?php esc_html_e( 'Connect your API key and manage your Ultimate Auditor settings.', 'ultimate-auditor' ); ?></p>
			</div>
		</div>

		<div class="ua-settings-body">
			<div class="ua-section">
				<!-- API Key Field -->
				<div class="ua-field-group">
					<div class="ua-group-title">
						<h2><?php esc_html_e( 'API Key', 'ultimate-auditor' ); ?></h2>
					</div>
					<div class="ua-field">
						<div class="ua-label">
							<label for="ultaud-api-key"><strong><?php esc_html_e( 'API Key', 'ultimate-auditor' ); ?></strong></label>
						</div>
						<div class="ua-option">
							<div class="ua-input ua-input-with-toggle">
								<input type="password"
									id="ultaud-api-key"
									class="regular-text"
									value="<?php echo esc_attr( $api_key ); ?>"
									placeholder="ultauditor_site_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
									<?php echo $is_connected ? 'readonly' : ''; ?>
								/>
								<button type="button" class="button button-secondary" id="ultaud-toggle-key">
									<?php esc_html_e( 'Show', 'ultimate-auditor' ); ?>
								</button>
							</div>
							<div class="ua-description">
								<p>
									<?php
									printf(
										/* translators: %s: link to app.pluginauditor.com */
										esc_html__( 'Enter your API key from %s to connect.', 'ultimate-auditor' ),
										sprintf(
											'<a href="%s" target="_blank" rel="noopener noreferrer">app.pluginauditor.com</a>',
											esc_url( ULTAUD_APP_URL . '/profile?tab=api-key' )
										)
									);
									?>
								</p>
								<p class="ua-field-hint">
									<?php esc_html_e( 'Your API key is stored securely in your WordPress database.', 'ultimate-auditor' ); ?>
								</p>
								<?php if ( ! $is_connected ) : ?>
									<p>
										<a href="<?php echo esc_url( ULTAUD_APP_URL . '/register' ); ?>" target="_blank" rel="noopener noreferrer">
											<?php esc_html_e( "Don't have an account? Get your free API key", 'ultimate-auditor' ); ?> &rarr;
										</a>
									</p>
								<?php endif; ?>
							</div>
						</div>
					</div>
					<div class="ua-field">
						<div class="ua-label"></div>
						<div class="ua-option">
							<?php if ( $is_connected ) : ?>
								<button type="button" class="button button-secondary" id="ultaud-disconnect-btn">
									<?php esc_html_e( 'Disconnect', 'ultimate-auditor' ); ?>
								</button>
							<?php else : ?>
								<button type="button" class="button button-primary" id="ultaud-connect-btn">
									<?php esc_html_e( 'Connect', 'ultimate-auditor' ); ?>
								</button>
							<?php endif; ?>
							<span id="ultaud-connect-spinner" class="ua-spinner" style="display:none;"></span>
							<span id="ultaud-connect-message"></span>
						</div>
					</div>
				</div>

				<!-- Connection Status -->
				<div class="ua-field-group">
					<div class="ua-group-title">
						<h2><?php esc_html_e( 'Connection Status', 'ultimate-auditor' ); ?></h2>
					</div>
					<div id="ultaud-connection-status" class="ua-status-card <?php echo $is_connected ? 'ua-status-connected' : 'ua-status-disconnected'; ?>">
						<?php if ( $is_connected && is_array( $verify_cache ) ) : ?>
							<div class="ua-status-icon">
								<span class="dashicons dashicons-yes-alt"></span>
							</div>
							<div class="ua-status-details">
								<strong><?php esc_html_e( 'Connected', 'ultimate-auditor' ); ?></strong>
								<p>
									<?php
									printf(
										/* translators: %s: plan name */
										esc_html__( 'Plan: %s', 'ultimate-auditor' ),
										esc_html( ucfirst( $verify_cache['plan'] ?? 'free' ) )
									);
									?>
								</p>
								<p><?php esc_html_e( 'Site:', 'ultimate-auditor' ); ?> <?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></p>
								<?php
								$last_verify = $settings->get_option( 'last_verify' );
								if ( $last_verify ) :
									?>
									<p><?php esc_html_e( 'Last Verified:', 'ultimate-auditor' ); ?> <?php echo esc_html( human_time_diff( (int) $last_verify, time() ) . ' ' . __( 'ago', 'ultimate-auditor' ) ); ?></p>
								<?php endif; ?>
							</div>
						<?php else : ?>
							<div class="ua-status-icon">
								<span class="dashicons dashicons-dismiss"></span>
							</div>
							<div class="ua-status-details">
								<strong><?php esc_html_e( 'Not Connected', 'ultimate-auditor' ); ?></strong>
								<p><?php esc_html_e( 'Enter your API key above and click Connect.', 'ultimate-auditor' ); ?></p>
							</div>
						<?php endif; ?>
					</div>
				</div>

				<!-- Scan Usage -->
				<?php if ( $is_connected && is_array( $verify_cache ) ) : ?>
					<div class="ua-field-group">
						<div class="ua-group-title">
							<h2><?php esc_html_e( 'Scan Usage', 'ultimate-auditor' ); ?></h2>
						</div>
						<div class="ua-usage-bar-wrapper" id="ultaud-usage-wrapper">
							<?php
							$quota      = $verify_cache['quota'] ?? array();
							$scans_used = (int) ( $quota['used'] ?? 0 );
							$scan_limit = (int) ( $quota['limit'] ?? 30 );
							$percentage = $scan_limit > 0 ? min( 100, round( ( $scans_used / $scan_limit ) * 100 ) ) : 0;
							?>
							<div class="ua-usage-label">
								<?php
								printf(
									/* translators: 1: scans used, 2: scan limit */
									esc_html__( '%1$d of %2$d scans used this month', 'ultimate-auditor' ),
									(int) $scans_used,
									(int) $scan_limit
								);
								?>
							</div>
							<div class="ua-usage-bar">
								<div class="ua-usage-fill" style="width: <?php echo esc_attr( (string) $percentage ); ?>%;"></div>
							</div>
						</div>
					</div>
				<?php endif; ?>

				<!-- Account Link -->
				<div class="ua-field-group">
					<div class="ua-field">
						<div class="ua-option">
							<a href="<?php echo esc_url( ULTAUD_APP_URL . '/profile' ); ?>" target="_blank" rel="noopener noreferrer" class="ua-external-link">
								<?php esc_html_e( 'Manage your account on app.pluginauditor.com', 'ultimate-auditor' ); ?> &rarr;
							</a>
							<p class="ua-field-hint ua-service-links">
								<?php esc_html_e( 'This plugin sends data to pluginauditor.com.', 'ultimate-auditor' ); ?>
								<a href="https://pluginauditor.com/terms" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Terms of Use', 'ultimate-auditor' ); ?>"><?php esc_html_e( 'Terms of Use', 'ultimate-auditor' ); ?></a>
								&middot;
								<a href="https://pluginauditor.com/privacy" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Privacy Policy', 'ultimate-auditor' ); ?>"><?php esc_html_e( 'Privacy Policy', 'ultimate-auditor' ); ?></a>
							</p>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
