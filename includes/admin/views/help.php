<?php
/**
 * Help Tab View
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

$settings       = Settings::get_instance();
$plugin_version = defined( 'ULTAUD_VERSION' ) ? ULTAUD_VERSION : '1.0.0';

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection
$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

$nav_items = array(
	'ultimate-auditor' => __( 'Dashboard', 'ultimate-auditor' ),
	'ultaud-plugins'   => __( 'Plugins', 'ultimate-auditor' ),
	'ultaud-settings'  => __( 'Settings', 'ultimate-auditor' ),
	'ultaud-help'      => __( 'Help', 'ultimate-auditor' ),
);

// Help vertical sub-tabs.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter
$help_tab = isset( $_GET['help_tab'] ) ? sanitize_key( wp_unslash( $_GET['help_tab'] ) ) : 'support';

if ( ! in_array( $help_tab, array( 'support', 'faq' ), true ) ) {
	$help_tab = 'support';
}

global $wp_version;

$faqs = array(
	array(
		'q' => __( 'What is Ultimate Auditor?', 'ultimate-auditor' ),
		'a' => sprintf(
			/* translators: %s: link to Plugin Auditor (pluginauditor.com) */
			__( 'Ultimate Auditor is a WordPress plugin that connects your site to %s, a SaaS service that audits WordPress plugins across six categories: security, code quality, performance, compatibility, privacy, and accessibility. It scores each plugin and pinpoints every issue to the exact file and line, so you can run those audits directly from your WordPress admin.', 'ultimate-auditor' ),
			'<a href="https://pluginauditor.com" target="_blank" rel="noopener noreferrer">Plugin Auditor</a>'
		),
	),
	array(
		'q' => __( 'How do I get an API key?', 'ultimate-auditor' ),
		'a' => sprintf(
			/* translators: %s: link to app.pluginauditor.com */
			__( 'Sign up for a free account at %s. Your API key will be available in your account dashboard.', 'ultimate-auditor' ),
			sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">app.pluginauditor.com</a>',
				esc_url( ULTAUD_APP_URL )
			)
		),
	),
	array(
		'q' => __( 'How many scans can I perform?', 'ultimate-auditor' ),
		'a' => sprintf(
			/* translators: %s: link to the terms of use */
			__( 'Your account includes 30 scans per day for now. Limits reset daily and may change in the future, see the %s.', 'ultimate-auditor' ),
			'<a href="https://pluginauditor.com/terms" target="_blank" rel="noopener noreferrer">terms of use</a>'
		),
	),
	array(
		'q' => __( 'What do the scores and severities mean?', 'ultimate-auditor' ),
		'a' => __( 'Each plugin gets a score from 0 to 100 across six categories: security, code quality, performance, compatibility, privacy, and accessibility. Issues are flagged by severity (critical, high, medium, low) so you can prioritise what to fix first.', 'ultimate-auditor' ),
	),
	array(
		'q' => __( 'Where can I view full scan results?', 'ultimate-auditor' ),
		'a' => __( 'After scanning, you will be redirected to app.pluginauditor.com where you can view the full detailed scan report.', 'ultimate-auditor' ),
	),
);
?>
<div class="ua-page ua-page--help">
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
				<h1><?php esc_html_e( 'Help', 'ultimate-auditor' ); ?></h1>
				<p class="ua-page-desc"><?php esc_html_e( 'Support resources and FAQs.', 'ultimate-auditor' ); ?></p>
			</div>
		</div>

		<div class="ua-2col">
			<aside class="ua-vtabs">
				<a class="ua-vtab<?php echo 'support' === $help_tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=ultaud-help&help_tab=support' ) ); ?>">
					<span class="ua-vtab-icon">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
					</span>
					<span class="ua-vtab-text"><?php esc_html_e( 'Support', 'ultimate-auditor' ); ?></span>
				</a>
				<a class="ua-vtab<?php echo 'faq' === $help_tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=ultaud-help&help_tab=faq' ) ); ?>">
					<span class="ua-vtab-icon">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
					</span>
					<span class="ua-vtab-text"><?php esc_html_e( 'FAQs', 'ultimate-auditor' ); ?></span>
				</a>
			</aside>

			<section class="ua-2col-content">
				<div class="ua-toolbar">
					<button type="button" class="ua-collapse-btn" data-ua-toggle="vtabs">
						<span class="ua-collapse-icon icon-open" aria-hidden="true">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 19l-7-7 7-7"/><path d="M18 19V5"/></svg>
						</span>
						<span class="ua-collapse-icon icon-close" aria-hidden="true" style="display:none;">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 5l7 7-7 7"/><path d="M6 5v14"/></svg>
						</span>
					</button>
					<div></div>
				</div>

				<div class="ua-content">
					<div class="ua-section">
						<?php if ( 'support' === $help_tab ) : ?>
							<div class="ua-field-group">
								<div class="ua-support-cards">
									<div class="ua-support-card ua-card">
										<h2><?php esc_html_e( 'Support', 'ultimate-auditor' ); ?></h2>
										<p><?php esc_html_e( 'Need help? Contact our support team or browse existing support topics.', 'ultimate-auditor' ); ?></p>
										<a class="button button-primary" href="https://wordpress.org/support/plugin/ultimate-auditor/" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'Get Support', 'ultimate-auditor' ); ?>">
											<?php esc_html_e( 'Get Support', 'ultimate-auditor' ); ?>
										</a>
									</div>
									<div class="ua-support-card ua-card">
										<h2><?php esc_html_e( 'Account', 'ultimate-auditor' ); ?></h2>
										<p><?php esc_html_e( 'Manage your account, API keys, and subscription on app.pluginauditor.com.', 'ultimate-auditor' ); ?></p>
										<a class="button button-primary" href="<?php echo esc_url( ULTAUD_APP_URL . '/profile' ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'My Account', 'ultimate-auditor' ); ?>">
											<?php esc_html_e( 'My Account', 'ultimate-auditor' ); ?>
										</a>
									</div>
								</div>
							</div>

						<?php elseif ( 'faq' === $help_tab ) : ?>
							<div class="ua-field-group">
								<div class="ua-group-title">
									<h2><?php esc_html_e( 'Frequently Asked Questions', 'ultimate-auditor' ); ?></h2>
								</div>
								<div class="ua-faqs">
									<?php foreach ( $faqs as $index => $faq ) : ?>
										<div class="ua-faq-item">
											<button class="ua-faq-question" type="button" aria-expanded="false" aria-controls="ua-faq-<?php echo esc_attr( (string) $index ); ?>">
												<span><?php echo esc_html( $faq['q'] ); ?></span>
												<span class="ua-faq-arrow">&#9660;</span>
											</button>
											<div class="ua-faq-answer" id="ua-faq-<?php echo esc_attr( (string) $index ); ?>" style="display: none;">
												<p>
												<?php
												echo wp_kses(
													$faq['a'],
													array(
														'a' => array(
															'href' => array(),
															'target' => array(),
															'rel'  => array(),
														),
													)
												);
												?>
													</p>
											</div>
										</div>
									<?php endforeach; ?>
								</div>
							</div>

						<?php endif; ?>
					</div>
				</div>
			</section>
		</div>
	</div>
</div>
