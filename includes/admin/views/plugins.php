<?php
/**
 * Plugins Tab View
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
use UltimateAuditor\Plugin_Scanner;

require_once __DIR__ . '/render.php';

$settings     = Settings::get_instance();
$is_connected = $settings->is_connected();
$grade_cache  = $settings->get_option( 'grade_cache', array() );
$verify_cache = $settings->get_verify_cache();

if ( ! is_array( $grade_cache ) ) {
	$grade_cache = array();
}

$has_any_scans = ! empty( $grade_cache );

$scanner        = new Plugin_Scanner();
$ultaud_plugins = $scanner->get_installed_plugins();

$plugin_version = defined( 'ULTAUD_VERSION' ) ? ULTAUD_VERSION : '1.0.0';

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page detection
$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

$nav_items = array(
	'ultimate-auditor' => __( 'Dashboard', 'ultimate-auditor' ),
	'ultaud-plugins'   => __( 'Plugins', 'ultimate-auditor' ),
	'ultaud-settings'  => __( 'Settings', 'ultimate-auditor' ),
	'ultaud-help'      => __( 'Help', 'ultimate-auditor' ),
);

// Left-hand sub-navigation (vertical tabs). The sidebar is hidden automatically
// whenever there is only one item, so the content spans the full width.
$vtabs      = array(
	array(
		'label'  => __( 'Installed Plugins', 'ultimate-auditor' ),
		'url'    => admin_url( 'admin.php?page=ultaud-plugins' ),
		'active' => true,
		'icon'   => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>',
	),
);
$show_vtabs = count( $vtabs ) > 1;

// Quota info for inline warning.
$scans_used = 0;
$scan_limit = 30;
$quota_pct  = 0;
if ( $is_connected && is_array( $verify_cache ) ) {
	$quota      = $verify_cache['quota'] ?? array();
	$scans_used = (int) ( $quota['used'] ?? 0 );
	$scan_limit = (int) ( $quota['limit'] ?? 30 );
	if ( $scan_limit > 0 ) {
		$quota_pct = min( 100, (int) round( ( $scans_used / $scan_limit ) * 100 ) );
	}
}

// Per-row computed data (active status, score, severity, scan counts for filter tabs).
$count_total           = 0;
$count_not_scanned     = 0;
$count_needs_attention = 0;

// Real plugin icons + pending update versions from the wp.org update transient.
$ua_updates        = get_site_transient( 'update_plugins' );
$plugin_icon_map   = array();
$plugin_update_map = array();
if ( $ua_updates ) {
	foreach ( array( 'response', 'no_update' ) as $ua_bucket ) {
		if ( empty( $ua_updates->$ua_bucket ) ) {
			continue;
		}
		foreach ( $ua_updates->$ua_bucket as $ua_pf => $ua_data ) {
			$ua_icons = ( isset( $ua_data->icons ) && is_array( $ua_data->icons ) ) ? $ua_data->icons : array();
			$ua_icon  = $ua_icons['2x'] ?? $ua_icons['1x'] ?? $ua_icons['svg'] ?? $ua_icons['default'] ?? '';
			if ( $ua_icon && empty( $plugin_icon_map[ $ua_pf ] ) ) {
				$plugin_icon_map[ $ua_pf ] = $ua_icon;
			}
			if ( ! empty( $ua_data->new_version ) ) {
				$plugin_update_map[ $ua_pf ] = (string) $ua_data->new_version;
			}
		}
	}
}

$row_data = array();
foreach ( $ultaud_plugins as $plugin_file => $ultaud_plugin ) {
	$slug       = $ultaud_plugin['slug'];
	$cached     = is_array( $grade_cache[ $slug ] ?? null ) ? $grade_cache[ $slug ] : array();
	$score      = array_key_exists( 'score', $cached ) && null !== $cached['score'] ? (int) $cached['score'] : null;
	$severity   = is_array( $cached['severity'] ?? null ) ? $cached['severity'] : array();
	$categories = is_array( $cached['categories'] ?? null ) ? $cached['categories'] : array();
	$flags      = is_array( $cached['flags'] ?? null ) ? $cached['flags'] : array();
	$behavior   = is_array( $cached['behavior'] ?? null ) ? $cached['behavior'] : array();
	$is_active  = is_plugin_active( $plugin_file );
	$is_scanned = ! empty( $cached ) && ( null !== $score || ! empty( $severity ) );
	// Only surface a last-scanned date for entries that carry the new score/severity
	// shape, so legacy grade-only rows read consistently as "Never".
	$scan_date = $is_scanned ? ( $cached['date'] ?? null ) : null;
	$crit_high = ultaud_has_crit_high( $severity );

	if ( ! $is_scanned ) {
		++$count_not_scanned;
	}
	if ( $crit_high ) {
		++$count_needs_attention;
	}
	++$count_total;

	$row_css = '';
	if ( $crit_high ) {
		$row_css = 'ua-row-critical';
	} elseif ( (int) ( $severity['medium'] ?? 0 ) > 0 ) {
		$row_css = 'ua-row-warning';
	}

	$btn_label = $is_scanned ? __( 'Re-scan', 'ultimate-auditor' ) : __( 'Scan', 'ultimate-auditor' );

	$row_data[ $plugin_file ] = array(
		'slug'           => $slug,
		'score'          => $score,
		'severity'       => $severity,
		'categories'     => $categories,
		'flags'          => $flags,
		'behavior'       => $behavior,
		'scan_date'      => $scan_date,
		'is_active'      => $is_active,
		'is_scanned'     => $is_scanned,
		'crit_high'      => $crit_high,
		'row_css'        => $row_css,
		'btn_label'      => $btn_label,
		'report_url'     => (string) ( $cached['report_url'] ?? '' ),
		'scan_id'        => (string) ( $cached['scan_id'] ?? '' ),
		'icon'           => $plugin_icon_map[ $plugin_file ] ?? '',
		'update_version' => $plugin_update_map[ $plugin_file ] ?? '',
	);
}
?>
<div class="ua-page ua-page--plugins">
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
				<h1><?php esc_html_e( 'Plugins', 'ultimate-auditor' ); ?></h1>
				<p class="ua-page-desc"><?php esc_html_e( 'Scan and audit every plugin installed on your site, across six categories.', 'ultimate-auditor' ); ?></p>
			</div>
		</div>

		<div class="ua-2col<?php echo $show_vtabs ? '' : ' ua-2col--no-sidebar'; ?>">
			<?php if ( $show_vtabs ) : ?>
			<aside class="ua-vtabs">
				<?php foreach ( $vtabs as $vtab ) : ?>
					<a class="ua-vtab<?php echo ! empty( $vtab['active'] ) ? ' is-active' : ''; ?>" href="<?php echo esc_url( $vtab['url'] ); ?>">
						<span class="ua-vtab-icon">
							<?php
							echo wp_kses(
								$vtab['icon'],
								array(
									'svg'  => array(
										'width'           => array(),
										'height'          => array(),
										'viewbox'         => array(),
										'fill'            => array(),
										'stroke'          => array(),
										'stroke-width'    => array(),
										'stroke-linecap'  => array(),
										'stroke-linejoin' => array(),
									),
									'rect' => array(
										'x'      => array(),
										'y'      => array(),
										'width'  => array(),
										'height' => array(),
										'rx'     => array(),
									),
									'path' => array( 'd' => array() ),
								)
							);
							?>
						</span>
						<span class="ua-vtab-text"><?php echo esc_html( $vtab['label'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</aside>
			<?php endif; ?>

			<section class="ua-2col-content">

				<div class="ua-content">
					<?php if ( ! $is_connected ) : ?>
						<div class="ua-onboarding">
							<div class="ua-onboarding-icon">
								<img alt="" src="<?php echo esc_url( ULTAUD_PLUGIN_URL . 'assets/images/favicon.svg' ); ?>"
									width="48" height="48" style="height:52px;width:auto;display:block;margin:0 auto;" />
							</div>
							<h2><?php esc_html_e( 'Connect your API key to start scanning', 'ultimate-auditor' ); ?></h2>
							<p><?php esc_html_e( 'Create a free account and paste your API key to begin auditing your installed plugins for security, code quality, and standards issues.', 'ultimate-auditor' ); ?></p>
							<div class="ua-onboarding-actions" style="display:flex;align-items:center;justify-content:center;gap:16px;flex-wrap:wrap;">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=ultaud-settings' ) ); ?>" class="button button-primary">
									<?php esc_html_e( 'Go to Settings', 'ultimate-auditor' ); ?>
								</a>
								<a href="<?php echo esc_url( ULTAUD_APP_URL . '/profile?tab=api-key' ); ?>" target="_blank" rel="noopener noreferrer" class="ua-onboarding-link">
									<?php esc_html_e( 'Get your API key', 'ultimate-auditor' ); ?> &rarr;
								</a>
							</div>
						</div>
					<?php elseif ( ! $has_any_scans ) : ?>
						<div class="ua-onboarding">
							<div class="ua-onboarding-icon">
								<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#5344f4" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
									<circle cx="11" cy="11" r="8"/>
									<line x1="21" y1="21" x2="16.65" y2="16.65"/>
									<line x1="11" y1="8" x2="11" y2="14"/>
									<line x1="8" y1="11" x2="14" y2="11"/>
								</svg>
							</div>
							<h2><?php esc_html_e( "You haven't scanned any plugins yet", 'ultimate-auditor' ); ?></h2>
							<p><?php esc_html_e( 'Select one or more plugins below and click Scan, or use Scan Selected to audit multiple at once.', 'ultimate-auditor' ); ?></p>
						</div>
					<?php endif; ?>

					<?php if ( $is_connected && $quota_pct >= 80 && $scan_limit > 0 ) : ?>
						<div class="ua-quota-notice">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
							<?php
							printf(
								/* translators: 1: scans used, 2: scan limit */
								esc_html__( '%1$d of %2$d scans used this month.', 'ultimate-auditor' ),
								(int) $scans_used,
								(int) $scan_limit
							);
							?>
							<a href="<?php echo esc_url( ULTAUD_APP_URL . '/dashboard' ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e( 'Upgrade for more scans', 'ultimate-auditor' ); ?> &rarr;
							</a>
						</div>
					<?php endif; ?>

					<div class="ua-section">
						<?php if ( $is_connected && ! empty( $ultaud_plugins ) ) : ?>
							<div class="ua-filter-bar" role="tablist">
								<button type="button" class="ua-filter-tab is-active" data-filter="all">
									<?php esc_html_e( 'All', 'ultimate-auditor' ); ?>
									<span class="ua-filter-count"><?php echo esc_html( (string) $count_total ); ?></span>
								</button>
								<button type="button" class="ua-filter-tab" data-filter="not-scanned">
									<?php esc_html_e( 'Not Scanned', 'ultimate-auditor' ); ?>
									<span class="ua-filter-count"><?php echo esc_html( (string) $count_not_scanned ); ?></span>
								</button>
								<button type="button" class="ua-filter-tab" data-filter="needs-attention">
									<?php esc_html_e( 'Needs Attention', 'ultimate-auditor' ); ?>
									<span class="ua-filter-count"><?php echo esc_html( (string) $count_needs_attention ); ?></span>
								</button>
							</div>
						<?php endif; ?>

						<?php if ( $is_connected && ! empty( $ultaud_plugins ) ) : ?>
							<div class="ua-bulk-actions ua-bulk-actions--sticky" id="ua-bulk-bar">
								<button type="button" class="button button-primary" id="ua-bulk-scan-btn" disabled>
									<?php esc_html_e( 'Scan Selected', 'ultimate-auditor' ); ?>
								</button>
								<span id="ua-bulk-scan-status" class="ua-bulk-status"></span>
							</div>
						<?php endif; ?>

						<div class="ua-table-scroll">
							<table class="ua-plugins-table ua-recent-table widefat">
								<thead>
									<tr>
										<?php if ( $is_connected ) : ?>
											<th class="ua-col-cb"><input type="checkbox" id="ua-select-all" aria-label="<?php esc_attr_e( 'Select all plugins', 'ultimate-auditor' ); ?>" /></th>
										<?php endif; ?>
										<th class="ua-col-name"><?php esc_html_e( 'Plugin', 'ultimate-auditor' ); ?></th>
										<th class="ua-col-version"><?php esc_html_e( 'Version', 'ultimate-auditor' ); ?></th>
										<th class="ua-col-scores"><?php esc_html_e( 'Scores & issues', 'ultimate-auditor' ); ?></th>
										<th class="ua-col-lastscan"><?php esc_html_e( 'Last scan', 'ultimate-auditor' ); ?></th>
										<th class="ua-col-action"><?php esc_html_e( 'Action', 'ultimate-auditor' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php if ( empty( $ultaud_plugins ) ) : ?>
										<tr>
											<td colspan="<?php echo $is_connected ? '6' : '5'; ?>"><?php esc_html_e( 'No plugins found.', 'ultimate-auditor' ); ?></td>
										</tr>
									<?php else : ?>
										<?php
										foreach ( $ultaud_plugins as $plugin_file => $ultaud_plugin ) :
											$rd      = $row_data[ $plugin_file ];
											$rd_crit = (int) ( $rd['severity']['critical'] ?? 0 );
											$rd_high = (int) ( $rd['severity']['high'] ?? 0 );
											?>
											<tr class="ua-plugin-row <?php echo esc_attr( $rd['row_css'] ); ?>"
												data-plugin-file="<?php echo esc_attr( $plugin_file ); ?>"
												data-slug="<?php echo esc_attr( $rd['slug'] ); ?>"
												data-version="<?php echo esc_attr( $ultaud_plugin['version'] ); ?>"
												data-is-wporg="<?php echo esc_attr( $ultaud_plugin['is_wporg'] ? '1' : '0' ); ?>"
												data-plugin-path="<?php echo esc_attr( $rd['slug'] ); ?>"
												data-score="<?php echo esc_attr( null === $rd['score'] ? '' : (string) $rd['score'] ); ?>"
												data-has-crit-high="<?php echo $rd['crit_high'] ? '1' : '0'; ?>"
												data-scanned="<?php echo esc_attr( $rd['is_scanned'] ? '1' : '0' ); ?>"
												data-active="<?php echo esc_attr( $rd['is_active'] ? '1' : '0' ); ?>">
											<?php if ( $is_connected ) : ?>
												<td class="ua-col-cb"><input type="checkbox" class="ua-plugin-cb" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: plugin name */ __( 'Select %s', 'ultimate-auditor' ), $ultaud_plugin['name'] ) ); ?>" value="<?php echo esc_attr( $plugin_file ); ?>" /></td>
											<?php endif; ?>
												<td class="ua-col-name">
													<div class="ua-name-cell">
														<?php
														// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in helper
														echo ultaud_plugin_icon_html( $ultaud_plugin['name'], $rd['icon'] ?? '', 40 );
														?>
														<div class="ua-pc-meta">
															<span class="ua-pc-title"><?php echo esc_html( $ultaud_plugin['name'] ); ?></span>
															<span class="ua-pc-sub">
																<?php if ( $rd['is_active'] ) : ?>
																	<span class="ua-badge ua-badge-active"><?php esc_html_e( 'Active', 'ultimate-auditor' ); ?></span>
																<?php else : ?>
																	<span class="ua-badge ua-badge-inactive"><?php esc_html_e( 'Inactive', 'ultimate-auditor' ); ?></span>
																<?php endif; ?>
																<?php if ( $ultaud_plugin['is_wporg'] ) : ?>
																	<span class="ua-badge ua-badge-wporg"><?php esc_html_e( 'WP.org', 'ultimate-auditor' ); ?></span>
																<?php else : ?>
																	<span class="ua-badge ua-badge-custom"><?php esc_html_e( 'Third-Party', 'ultimate-auditor' ); ?></span>
																<?php endif; ?>
															</span>
															<?php
															$flag_html = ultaud_flag_chips_html( $rd['flags'] );
															if ( $flag_html ) :
																?>
																<span class="ua-pc-flags">
																	<?php
																	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in helper
																	echo $flag_html;
																	?>
																</span>
															<?php endif; ?>
														</div>
													</div>
												</td>
												<td class="ua-col-version">
													<?php if ( $ultaud_plugin['version'] ) : ?>
														<span class="ua-ver-current">v<?php echo esc_html( $ultaud_plugin['version'] ); ?></span>
														<?php if ( ! empty( $rd['update_version'] ) ) : ?>
															<span class="ua-ver-update">&uarr; <?php echo esc_html( $rd['update_version'] ); ?></span>
														<?php else : ?>
															<span class="ua-ver-uptodate"><?php esc_html_e( 'up to date', 'ultimate-auditor' ); ?></span>
														<?php endif; ?>
													<?php else : ?>
														<span class="ua-muted">&mdash;</span>
													<?php endif; ?>
												</td>
												<td class="ua-col-scores">
													<div class="ua-recent-scores">
														<?php if ( $rd['is_scanned'] && ! empty( $rd['categories'] ) ) : ?>
															<?php
															// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in helper
															echo ultaud_category_rings_html( $rd['categories'], 'sm' );
															?>
														<?php elseif ( $rd['is_scanned'] ) : ?>
															<?php
															// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in helper
															echo ultaud_score_pill_html( $rd['score'] );
															?>
														<?php else : ?>
															<span class="ua-muted"><?php esc_html_e( 'Not scanned yet', 'ultimate-auditor' ); ?></span>
														<?php endif; ?>
														<?php if ( $rd['is_scanned'] ) : ?>
															<div class="ua-issue-nums">
																<div class="ua-issue">
																	<span class="ua-issue-num<?php echo $rd_crit > 0 ? ' is-critical' : ''; ?>"><?php echo esc_html( (string) $rd_crit ); ?></span>
																	<span class="ua-issue-label"><?php esc_html_e( 'Critical', 'ultimate-auditor' ); ?></span>
																</div>
																<div class="ua-issue">
																	<span class="ua-issue-num<?php echo $rd_high > 0 ? ' is-high' : ''; ?>"><?php echo esc_html( (string) $rd_high ); ?></span>
																	<span class="ua-issue-label"><?php esc_html_e( 'High', 'ultimate-auditor' ); ?></span>
																</div>
															</div>
														<?php endif; ?>
													</div>
												</td>
												<td class="ua-col-lastscan">
													<?php
													if ( $rd['scan_date'] ) {
														/* translators: %s: human-readable time difference, e.g. "5 hours" */
														printf( esc_html__( '%s ago', 'ultimate-auditor' ), esc_html( human_time_diff( (int) $rd['scan_date'], time() ) ) );
													} else {
														echo '<span class="ua-muted">' . esc_html__( 'Never', 'ultimate-auditor' ) . '</span>';
													}
													?>
												</td>
												<td class="ua-col-action">
													<?php if ( $is_connected ) : ?>
														<button type="button"
															class="button button-primary ua-scan-btn"
															data-plugin-file="<?php echo esc_attr( $plugin_file ); ?>"
															data-slug="<?php echo esc_attr( $rd['slug'] ); ?>"
															data-version="<?php echo esc_attr( $ultaud_plugin['version'] ); ?>"
															data-is-wporg="<?php echo esc_attr( $ultaud_plugin['is_wporg'] ? '1' : '0' ); ?>"
															data-plugin-path="<?php echo esc_attr( $rd['slug'] ); ?>">
															<?php echo esc_html( $rd['btn_label'] ); ?>
														</button>
														<?php if ( $rd['report_url'] ) : ?>
															<a class="ua-view-report ua-pc-report" href="<?php echo esc_url( $rd['report_url'] ); ?>" target="_blank" rel="noopener noreferrer">
																<?php esc_html_e( 'View report', 'ultimate-auditor' ); ?> &rarr;
															</a>
														<?php endif; ?>
													<?php else : ?>
														<a href="<?php echo esc_url( admin_url( 'admin.php?page=ultaud-settings' ) ); ?>" class="ua-muted ua-connect-link">
															<?php esc_html_e( 'Connect API key', 'ultimate-auditor' ); ?>
														</a>
													<?php endif; ?>
													<span class="ua-scan-status"></span>
												</td>
											</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
						</div><!-- .ua-table-scroll -->
					</div>
				</div>
			</section>
		</div>
	</div>

	<!-- Quota Exhausted Modal -->
	<div id="ua-quota-modal" class="ua-modal" style="display:none;">
		<div class="ua-modal-overlay"></div>
		<div class="ua-modal-dialog">
			<button type="button" class="ua-modal-close" aria-label="Close">&times;</button>
			<div class="ua-modal-icon">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#d32f2f" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<circle cx="12" cy="12" r="10"/>
					<line x1="12" y1="8" x2="12" y2="12"/>
					<line x1="12" y1="16" x2="12.01" y2="16"/>
				</svg>
			</div>
			<h3 class="ua-modal-title"><?php esc_html_e( 'Scan Limit Reached', 'ultimate-auditor' ); ?></h3>
			<p class="ua-modal-message" id="ua-quota-modal-message">
				<?php esc_html_e( "You've used all your scans for this month on your current plan.", 'ultimate-auditor' ); ?>
			</p>
			<p class="ua-modal-sub">
				<?php esc_html_e( 'Your scan limit will reset at the start of next month.', 'ultimate-auditor' ); ?>
			</p>
			<div class="ua-modal-actions">
				<a href="<?php echo esc_url( ULTAUD_APP_URL . '/dashboard' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary">
					<?php esc_html_e( 'View Dashboard', 'ultimate-auditor' ); ?>
				</a>
				<button type="button" class="button ua-modal-dismiss"><?php esc_html_e( 'Close', 'ultimate-auditor' ); ?></button>
			</div>
		</div>
	</div>
</div>
