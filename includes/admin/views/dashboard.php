<?php
/**
 * Dashboard View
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

require_once __DIR__ . '/render.php';

$settings     = Settings::get_instance();
$api_key      = $settings->get_option( 'api_key', '' );
$is_connected = $settings->is_connected();
$verify_cache = $settings->get_verify_cache();
$grade_cache  = $settings->get_option( 'grade_cache', array() );

if ( $is_connected && ! is_array( $verify_cache ) ) {
	$api   = Api_Client::get_instance();
	$fresh = $api->verify( $api_key );
	if ( ! is_wp_error( $fresh ) && is_array( $fresh ) ) {
		$verify_cache = $fresh;
	}
}

if ( ! is_array( $grade_cache ) ) {
	$grade_cache = array();
}

$plugin_version = defined( 'ULTAUD_VERSION' ) ? ULTAUD_VERSION : '1.0.0';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

$nav_items = array(
	'ultimate-auditor' => __( 'Dashboard', 'ultimate-auditor' ),
	'ultaud-plugins'   => __( 'Plugins', 'ultimate-auditor' ),
	'ultaud-settings'  => __( 'Settings', 'ultimate-auditor' ),
	'ultaud-help'      => __( 'Help', 'ultimate-auditor' ),
);

// ── Quota ───────────────────────────────────────────────────────────────────
$scans_used    = 0;
$scan_limit    = 30;
$is_unlimited  = false;
$percentage    = 0;
$resets_at_fmt = '';

if ( $is_connected && is_array( $verify_cache ) ) {
	$quota        = $verify_cache['quota'] ?? array();
	$scans_used   = (int) ( $quota['used'] ?? 0 );
	$scan_limit   = (int) ( $quota['limit'] ?? 30 );
	$is_unlimited = $scan_limit < 0;
	$resets_at    = $quota['resets_at'] ?? '';
	if ( $resets_at ) {
		$reset_ts      = strtotime( $resets_at );
		$resets_at_fmt = $reset_ts ? date_i18n( get_option( 'date_format' ), $reset_ts ) : '';
	}
	if ( ! $is_unlimited && $scan_limit > 0 ) {
		$percentage = min( 100, round( ( $scans_used / $scan_limit ) * 100 ) );
	}
}

// ── Plugin data ─────────────────────────────────────────────────────────────
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$all_plugins    = get_plugins();
$total_plugins  = count( $all_plugins );
$active_plugins = count( array_filter( array_keys( $all_plugins ), 'is_plugin_active' ) );

$update_plugins = get_site_transient( 'update_plugins' );
$wporg_slugs    = array();
if ( $update_plugins ) {
	if ( ! empty( $update_plugins->response ) ) {
		$wporg_slugs = array_merge( $wporg_slugs, array_keys( $update_plugins->response ) );
	}
	if ( ! empty( $update_plugins->no_update ) ) {
		$wporg_slugs = array_merge( $wporg_slugs, array_keys( $update_plugins->no_update ) );
	}
}

$plugin_icon_map   = array();
$plugin_update_map = array();
if ( $update_plugins ) {
	foreach ( array( 'response', 'no_update' ) as $ua_bucket ) {
		if ( empty( $update_plugins->$ua_bucket ) ) {
			continue;
		}
		foreach ( $update_plugins->$ua_bucket as $ua_pf => $ua_data ) {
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

$installed_slugs = array();
foreach ( array_keys( $all_plugins ) as $pf ) {
	$installed_slugs[] = dirname( $pf );
}

/**
 * Normalise a cache entry to the score/severity shape (ignores legacy grade-only rows).
 *
 * @param mixed $entry Raw cache value.
 * @return array{score:?int,severity:array<string,int>,flags:array<string,mixed>,report_url:string,date:int}|null
 */
$ultaud_norm = function ( $entry ) {
	if ( ! is_array( $entry ) ) {
		return null;
	}
	$score    = array_key_exists( 'score', $entry ) && null !== $entry['score'] ? (int) $entry['score'] : null;
	$severity = is_array( $entry['severity'] ?? null ) ? $entry['severity'] : array();
	$scanned  = null !== $score || ! empty( $severity );
	if ( ! $scanned ) {
		return null;
	}
	return array(
		'score'      => $score,
		'severity'   => $severity,
		'categories' => is_array( $entry['categories'] ?? null ) ? $entry['categories'] : array(),
		'flags'      => is_array( $entry['flags'] ?? null ) ? $entry['flags'] : array(),
		'report_url' => (string) ( $entry['report_url'] ?? '' ),
		'date'       => (int) ( $entry['date'] ?? 0 ),
	);
};

// ── Aggregate scan data across installed plugins ─────────────────────────────
$severity_totals     = array(
	'critical' => 0,
	'high'     => 0,
	'medium'   => 0,
	'low'      => 0,
);
$scanned_plugins     = 0;
$needs_attention     = 0;
$attention_list      = array();
$maintenance_list    = array();
$recently_scanned    = array();
	$category_totals = array();
	$category_counts = array();

foreach ( $all_plugins as $pf => $pdata ) {
	$pslug = dirname( $pf );
	$row   = $ultaud_norm( $grade_cache[ $pslug ] ?? null );
	if ( null === $row ) {
		continue;
	}

	++$scanned_plugins;

	foreach ( $severity_totals as $sk => $sv ) {
		$severity_totals[ $sk ] += (int) ( $row['severity'][ $sk ] ?? 0 );
	}

	foreach ( $row['categories'] as $cat_key => $cat_val ) {
		if ( is_numeric( $cat_val ) ) {
			$category_totals[ $cat_key ] = ( $category_totals[ $cat_key ] ?? 0 ) + (int) $cat_val;
			$category_counts[ $cat_key ] = ( $category_counts[ $cat_key ] ?? 0 ) + 1;
		}
	}

	$crit_high = ultaud_has_crit_high( $row['severity'] );
	if ( $crit_high ) {
		++$needs_attention;
		$attention_list[] = array(
			'name'       => $pdata['Name'],
			'score'      => $row['score'],
			'severity'   => $row['severity'],
			'weight'     => ultaud_severity_weight( $row['severity'] ),
			'report_url' => $row['report_url'],
			'is_active'  => is_plugin_active( $pf ),
			'categories' => $row['categories'],
			'flags'      => $row['flags'],
			'icon'       => $plugin_icon_map[ $pf ] ?? '',
		);
	}

	$flags = $row['flags'];
	if ( ! empty( $flags['update_available'] ) || ! empty( $flags['abandoned'] ) || ! empty( $flags['closed'] ) ) {
		$maintenance_list[] = array(
			'name'  => $pdata['Name'],
			'flags' => $flags,
		);
	}

	if ( $row['date'] > 0 ) {
		$recently_scanned[] = array(
			'name'           => $pdata['Name'],
			'version'        => (string) ( $pdata['Version'] ?? '' ),
			'is_active'      => is_plugin_active( $pf ),
			'is_wporg'       => in_array( $pf, $wporg_slugs, true ),
			'score'          => $row['score'],
			'severity'       => $row['severity'],
			'categories'     => $row['categories'],
			'date'           => $row['date'],
			'report_url'     => $row['report_url'],
			'icon'           => $plugin_icon_map[ $pf ] ?? '',
			'update_version' => $plugin_update_map[ $pf ] ?? '',
		);
	}
}

$unscanned_plugins = $total_plugins - $scanned_plugins;

// Worst-first: highest severity weight, then lowest score.
usort(
	$attention_list,
	function ( $a, $b ) {
		if ( $a['weight'] !== $b['weight'] ) {
			return $b['weight'] - $a['weight'];
		}
		return ( $a['score'] ?? 100 ) - ( $b['score'] ?? 100 );
	}
);

usort(
	$recently_scanned,
	function ( $a, $b ) {
		return $b['date'] - $a['date'];
	}
);
$recently_scanned = array_slice( $recently_scanned, 0, 5 );

$total_issues = array_sum( $severity_totals );

	// Site-wide per-category average across scanned plugins (null if never scored).
	$category_scores = array();
foreach ( ultaud_category_config() as $cat_key => $cat_label ) {
	$category_scores[ $cat_key ] = ! empty( $category_counts[ $cat_key ] )
		? (int) round( $category_totals[ $cat_key ] / $category_counts[ $cat_key ] )
		: null;
}

	// Real WordPress updates pending for installed plugins.
	$updates_available = ( $update_plugins && ! empty( $update_plugins->response ) ) ? count( $update_plugins->response ) : 0;
?>
<div class="ua-page ua-page--dashboard">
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
				<h1><?php esc_html_e( 'Dashboard', 'ultimate-auditor' ); ?></h1>
				<p class="ua-page-desc"><?php esc_html_e( 'A full audit of every plugin installed on your site, across six categories.', 'ultimate-auditor' ); ?></p>
			</div>
		</div>

		<div class="ua-dash-content">

		<?php if ( ! $is_connected ) : ?>

			<div class="ua-welcome-wrap">
				<div class="ua-card ua-welcome-card">
					<div class="ua-welcome-icon">
						<img alt="" src="<?php echo esc_url( ULTAUD_PLUGIN_URL . 'assets/images/favicon.svg' ); ?>"
							width="52" height="52" style="height:56px;width:auto;display:block;" />
					</div>
					<h2><?php esc_html_e( 'Welcome to Ultimate Auditor', 'ultimate-auditor' ); ?></h2>
					<p><?php esc_html_e( 'Scan your installed WordPress plugins for security, code quality, and standards issues.', 'ultimate-auditor' ); ?></p>
					<p><?php esc_html_e( 'Connect your API key to get started — it only takes a minute.', 'ultimate-auditor' ); ?></p>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=ultaud-settings' ) ); ?>">
						<?php esc_html_e( 'Connect API Key', 'ultimate-auditor' ); ?>
					</a>
				</div>
			</div>

		<?php else : ?>

			<?php
			$plan        = is_array( $verify_cache ) ? (string) ( $verify_cache['plan'] ?? 'free' ) : 'free';
			$plan_label  = ucwords( str_replace( array( '_', '-' ), ' ', $plan ) );
			$last_verify = $settings->get_option( 'last_verify' );
			$plugins_url = admin_url( 'admin.php?page=ultaud-plugins' );
			?>

			<!-- ── Status bar ──────────────────────────────────────────────── -->
			<div class="ua-status-bar">
				<div class="ua-status-meta">
					<span class="ua-status-conn">
						<span class="ua-status-dot" aria-hidden="true"></span>
						<?php esc_html_e( 'Connected', 'ultimate-auditor' ); ?>
					</span>
					<span class="ua-status-field">
						<span class="ua-status-key"><?php esc_html_e( 'Plan', 'ultimate-auditor' ); ?></span>
						<span class="ua-status-val"><?php echo esc_html( $plan_label ); ?></span>
					</span>
					<span class="ua-status-field ua-status-scans">
						<span class="ua-status-key"><?php esc_html_e( 'Scans', 'ultimate-auditor' ); ?></span>
						<?php if ( $is_unlimited ) : ?>
							<span class="ua-status-val"><?php esc_html_e( 'Unlimited', 'ultimate-auditor' ); ?></span>
						<?php else : ?>
							<span class="ua-status-track" aria-hidden="true">
								<span class="ua-status-fill<?php echo $percentage >= 80 ? ' ua-usage-fill--warning' : ''; ?>" style="width:<?php echo esc_attr( (string) $percentage ); ?>%;"></span>
							</span>
							<span class="ua-status-val"><?php echo esc_html( $scans_used . ' / ' . $scan_limit ); ?></span>
						<?php endif; ?>
					</span>
					<?php if ( $last_verify ) : ?>
					<span class="ua-status-field">
						<span class="ua-status-key"><?php esc_html_e( 'Last synced', 'ultimate-auditor' ); ?></span>
						<span class="ua-status-val">
							<?php
							/* translators: %s: human-readable time difference, e.g. "2 hours" */
							printf( esc_html__( '%s ago', 'ultimate-auditor' ), esc_html( human_time_diff( (int) $last_verify, time() ) ) );
							?>
						</span>
					</span>
					<?php endif; ?>
				</div>
				<div class="ua-status-actions">
					<a class="button button-secondary" href="<?php echo esc_url( $plugins_url ); ?>"><?php esc_html_e( 'Check a plugin', 'ultimate-auditor' ); ?></a>
					<a class="button button-primary" href="<?php echo esc_url( $plugins_url ); ?>"><?php esc_html_e( 'Scan all now', 'ultimate-auditor' ); ?></a>
				</div>
			</div>

			<!-- ── Stat cards ──────────────────────────────────────────────── -->
			<div class="ua-stat-cards">
				<div class="ua-card ua-stat-card">
					<span class="ua-tile-num"><?php echo esc_html( (string) $scanned_plugins ); ?></span>
					<span class="ua-tile-label"><?php esc_html_e( 'plugins scanned', 'ultimate-auditor' ); ?></span>
				</div>
				<div class="ua-card ua-stat-card">
					<span class="ua-tile-num<?php echo $severity_totals['critical'] > 0 ? ' is-critical' : ''; ?>"><?php echo esc_html( (string) $severity_totals['critical'] ); ?></span>
					<span class="ua-tile-label"><?php esc_html_e( 'critical findings', 'ultimate-auditor' ); ?></span>
				</div>
				<div class="ua-card ua-stat-card">
					<span class="ua-tile-num<?php echo $severity_totals['high'] > 0 ? ' is-high' : ''; ?>"><?php echo esc_html( (string) $severity_totals['high'] ); ?></span>
					<span class="ua-tile-label"><?php esc_html_e( 'high findings', 'ultimate-auditor' ); ?></span>
				</div>
				<div class="ua-card ua-stat-card">
					<span class="ua-tile-num"><?php echo esc_html( (string) $updates_available ); ?></span>
					<span class="ua-tile-label"><?php esc_html_e( 'updates available', 'ultimate-auditor' ); ?></span>
				</div>
			</div>

			<!-- ── Site scores ─────────────────────────────────────────────── -->
			<div class="ua-card ua-site-scores">
				<div class="ua-card-head">
					<h2><?php esc_html_e( 'Site scores', 'ultimate-auditor' ); ?></h2>
					<span class="ua-card-note">
						<?php
						/* translators: %d: number of installed plugins */
						printf( esc_html( _n( 'across %d installed plugin', 'across %d installed plugins', $total_plugins, 'ultimate-auditor' ) ), (int) $total_plugins );
						?>
					</span>
				</div>

				<?php if ( $scanned_plugins > 0 ) : ?>
					<div class="ua-cat-bars">
						<?php
						foreach ( ultaud_category_config() as $cat_key => $cat_label ) :
							$cscore = $category_scores[ $cat_key ] ?? null;
							$ccolor = ultaud_score_color( $cscore );
							?>
							<div class="ua-cat-bar">
								<div class="ua-cat-bar-head">
									<span class="ua-cat-bar-label"><?php echo esc_html( $cat_label ); ?></span>
									<span class="ua-cat-bar-score" style="color:<?php echo esc_attr( $ccolor ); ?>;"><?php echo null === $cscore ? '&mdash;' : esc_html( (string) $cscore ); ?></span>
								</div>
								<div class="ua-cat-bar-track">
									<div class="ua-cat-bar-fill" style="width:<?php echo esc_attr( (string) ( null === $cscore ? 0 : $cscore ) ); ?>%;background:<?php echo esc_attr( $ccolor ); ?>;"></div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<p class="ua-muted ua-cat-empty"><?php esc_html_e( 'Scan your plugins to see site-wide category scores.', 'ultimate-auditor' ); ?></p>
				<?php endif; ?>
			</div>

			<!-- ── Needs attention ─────────────────────────────────────────── -->
			<div class="ua-card ua-dash-attention">
				<div class="ua-card-head">
					<h2><?php esc_html_e( 'Needs attention', 'ultimate-auditor' ); ?></h2>
					<a class="ua-card-link" href="<?php echo esc_url( $plugins_url ); ?>">
						<?php esc_html_e( 'All plugins', 'ultimate-auditor' ); ?> &rarr;
					</a>
				</div>

				<?php if ( ! empty( $attention_list ) ) : ?>
					<ul class="ua-attention-list">
						<?php
						foreach ( $attention_list as $item ) :
							$at_crit = (int) ( $item['severity']['critical'] ?? 0 );
							$at_high = (int) ( $item['severity']['high'] ?? 0 );

							if ( $at_crit > 0 && $at_high > 0 ) {
								$sev_txt = sprintf(
									/* translators: 1: critical count, 2: high count */
									esc_html__( '%1$d critical and %2$d high findings', 'ultimate-auditor' ),
									$at_crit,
									$at_high
								);
							} elseif ( $at_crit > 0 ) {
								/* translators: %d: critical count */
								$sev_txt = sprintf( esc_html( _n( '%d critical finding', '%d critical findings', $at_crit, 'ultimate-auditor' ) ), $at_crit );
							} else {
								/* translators: %d: high count */
								$sev_txt = sprintf( esc_html( _n( '%d high-severity finding', '%d high-severity findings', $at_high, 'ultimate-auditor' ) ), $at_high );
							}

							$weak_cats = array();
							$cat_cfg   = ultaud_category_config();
							if ( is_array( $item['categories'] ?? null ) ) {
								$poor = array();
								foreach ( $item['categories'] as $ck => $cv ) {
									if ( is_numeric( $cv ) && (int) $cv < 65 && isset( $cat_cfg[ $ck ] ) ) {
										$poor[ $ck ] = (int) $cv;
									}
								}
								asort( $poor );
								foreach ( array_slice( array_keys( $poor ), 0, 2 ) as $ck ) {
									$weak_cats[] = $cat_cfg[ $ck ];
								}
							}
							$cat_txt = ! empty( $weak_cats ) ? ' (' . esc_html( implode( ', ', $weak_cats ) ) . ')' : '';
							$upd_txt = ! empty( $item['flags']['update_available'] ) ? esc_html__( ', and an update is available', 'ultimate-auditor' ) : '';
							?>
						<li class="ua-attention-row">
							<span class="ua-attention-ico">
								<?php
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in helper
								echo ultaud_plugin_icon_html( $item['name'], $item['icon'] ?? '', 28 );
								?>
							</span>
							<span class="ua-attention-text">
								<strong><?php echo esc_html( $item['name'] ); ?></strong>
								<?php
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- all fragments escaped above
								echo ' &mdash; ' . $sev_txt . $cat_txt . $upd_txt;
								?>
							</span>
						</li>
						<?php endforeach; ?>
					</ul>
				<?php elseif ( $scanned_plugins > 0 ) : ?>
					<div class="ua-attention-empty">
						<svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#16805e" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>
						<p><?php esc_html_e( 'No critical or high issues across your scanned plugins.', 'ultimate-auditor' ); ?></p>
					</div>
				<?php else : ?>
					<div class="ua-attention-empty">
						<img alt="" src="<?php echo esc_url( ULTAUD_PLUGIN_URL . 'assets/images/favicon.svg' ); ?>" width="40" height="40" style="height:44px;width:auto;display:block;margin:0 auto;" />
						<p><?php esc_html_e( 'No plugins scanned yet. Run your first scan to see results here.', 'ultimate-auditor' ); ?></p>
						<a class="button button-primary" href="<?php echo esc_url( $plugins_url ); ?>">
							<?php esc_html_e( 'Scan Plugins', 'ultimate-auditor' ); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>

			<!-- ── Recent plugins ──────────────────────────────────────────── -->
			<?php if ( ! empty( $recently_scanned ) ) : ?>
			<div class="ua-card ua-dash-recent">
				<div class="ua-card-head">
					<h2><?php esc_html_e( 'Recent plugins', 'ultimate-auditor' ); ?></h2>
					<a class="ua-card-link" href="<?php echo esc_url( $plugins_url ); ?>">
						<?php esc_html_e( 'All plugins', 'ultimate-auditor' ); ?> &rarr;
					</a>
				</div>
				<div class="ua-table-scroll">
					<table class="ua-plugins-table ua-recent-table widefat">
						<thead>
							<tr>
								<th class="ua-col-name"><?php esc_html_e( 'Plugin', 'ultimate-auditor' ); ?></th>
								<th class="ua-col-version"><?php esc_html_e( 'Version', 'ultimate-auditor' ); ?></th>
								<th class="ua-col-scores"><?php esc_html_e( 'Scores & issues', 'ultimate-auditor' ); ?></th>
								<th class="ua-col-lastscan"><?php esc_html_e( 'Last scan', 'ultimate-auditor' ); ?></th>
								<th class="ua-col-report"><?php esc_html_e( 'Report', 'ultimate-auditor' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							foreach ( $recently_scanned as $rs ) :
								$rs_crit = (int) ( $rs['severity']['critical'] ?? 0 );
								$rs_high = (int) ( $rs['severity']['high'] ?? 0 );
								?>
							<tr class="ua-plugin-row">
								<td class="ua-col-name">
									<div class="ua-name-cell">
										<?php
										// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in helper
										echo ultaud_plugin_icon_html( $rs['name'], $rs['icon'] ?? '', 40 );
										?>
										<div class="ua-pc-meta">
											<span class="ua-pc-title"><?php echo esc_html( $rs['name'] ); ?></span>
											<span class="ua-pc-sub">
												<?php if ( $rs['is_active'] ) : ?>
													<span class="ua-badge ua-badge-active"><?php esc_html_e( 'Active', 'ultimate-auditor' ); ?></span>
												<?php else : ?>
													<span class="ua-badge ua-badge-inactive"><?php esc_html_e( 'Inactive', 'ultimate-auditor' ); ?></span>
												<?php endif; ?>
												<?php if ( $rs['is_wporg'] ) : ?>
													<span class="ua-badge ua-badge-wporg"><?php esc_html_e( 'WP.org', 'ultimate-auditor' ); ?></span>
												<?php else : ?>
													<span class="ua-badge ua-badge-custom"><?php esc_html_e( 'Third-Party', 'ultimate-auditor' ); ?></span>
												<?php endif; ?>
											</span>
										</div>
									</div>
								</td>
								<td class="ua-col-version">
									<?php if ( $rs['version'] ) : ?>
										<span class="ua-ver-current">v<?php echo esc_html( $rs['version'] ); ?></span>
										<?php if ( ! empty( $rs['update_version'] ) ) : ?>
											<span class="ua-ver-update">&uarr; <?php echo esc_html( $rs['update_version'] ); ?></span>
										<?php else : ?>
											<span class="ua-ver-uptodate"><?php esc_html_e( 'up to date', 'ultimate-auditor' ); ?></span>
										<?php endif; ?>
									<?php else : ?>
										<span class="ua-muted">&mdash;</span>
									<?php endif; ?>
								</td>
								<td class="ua-col-scores">
									<div class="ua-recent-scores">
										<?php if ( ! empty( $rs['categories'] ) ) : ?>
											<?php
											// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in helper
											echo ultaud_category_rings_html( $rs['categories'], 'sm' );
											?>
										<?php else : ?>
											<?php
											// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup escaped in helper
											echo ultaud_score_pill_html( $rs['score'] );
											?>
										<?php endif; ?>
										<div class="ua-issue-nums">
											<div class="ua-issue">
												<span class="ua-issue-num<?php echo $rs_crit > 0 ? ' is-critical' : ''; ?>"><?php echo esc_html( (string) $rs_crit ); ?></span>
												<span class="ua-issue-label"><?php esc_html_e( 'Critical', 'ultimate-auditor' ); ?></span>
											</div>
											<div class="ua-issue">
												<span class="ua-issue-num<?php echo $rs_high > 0 ? ' is-high' : ''; ?>"><?php echo esc_html( (string) $rs_high ); ?></span>
												<span class="ua-issue-label"><?php esc_html_e( 'High', 'ultimate-auditor' ); ?></span>
											</div>
										</div>
									</div>
								</td>
								<td class="ua-col-lastscan">
									<?php
									/* translators: %s: human-readable time difference, e.g. "5 hours" */
									printf( esc_html__( '%s ago', 'ultimate-auditor' ), esc_html( human_time_diff( $rs['date'], time() ) ) );
									?>
								</td>
								<td class="ua-col-report">
									<?php if ( $rs['report_url'] ) : ?>
										<a class="button button-secondary ua-report-btn" href="<?php echo esc_url( $rs['report_url'] ); ?>" target="_blank" rel="noopener noreferrer">
											<?php esc_html_e( 'View report', 'ultimate-auditor' ); ?>
										</a>
									<?php else : ?>
										<span class="ua-muted">&mdash;</span>
									<?php endif; ?>
								</td>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
			<?php endif; ?>

		<?php endif; // is_connected. ?>

		</div><!-- .ua-dash-content -->
	</div><!-- .ua-body -->
</div><!-- .ua-page -->
