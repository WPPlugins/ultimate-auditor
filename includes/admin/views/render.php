<?php
/**
 * Shared render helpers for admin views (scores, severity, flags, categories).
 *
 * Included by dashboard.php and plugins.php. All output is escaped here so
 * callers can echo the returned markup directly.
 *
 * @package UltimateAuditor
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'ultaud_score_color' ) ) {
	/**
	 * Colour for a 0-100 score (null = never scanned).
	 *
	 * @param int|null $score Score value.
	 */
	function ultaud_score_color( ?int $score ): string {
		if ( null === $score ) {
			return '#6b7280'; // grey — limited coverage.
		}
		if ( $score >= 90 ) {
			return '#15803d'; // green — good.
		}
		if ( $score >= 50 ) {
			return '#b45309'; // amber — needs review.
		}
		return '#b91c1c'; // red — weak.
	}
}

if ( ! function_exists( 'ultaud_plugin_avatar_html' ) ) {
	/**
	 * A 40x40 rounded letter avatar for a plugin, coloured from its name.
	 *
	 * @param string $name Plugin name.
	 * @param int    $dim  Square size in px.
	 */
	function ultaud_plugin_avatar_html( string $name, int $dim = 40 ): string {
		$name    = trim( $name );
		$letter  = '' !== $name ? strtoupper( mb_substr( $name, 0, 1 ) ) : '?';
		$palette = array( '#2563eb', '#0A7E69', '#7c3aed', '#db2777', '#ea580c', '#0891b2', '#4f46e5', '#059669' );
		$idx     = ( ord( $letter ) ) % count( $palette );
		$color   = $palette[ $idx ];

		return sprintf(
			'<svg class="ua-plugin-avatar" width="%1$d" height="%1$d" viewBox="0 0 40 40" aria-hidden="true">'
			. '<rect width="40" height="40" rx="8" fill="%2$s"></rect>'
			. '<text x="20" y="20" dy="0.35em" text-anchor="middle" font-family="system-ui,-apple-system,sans-serif" font-size="20" font-weight="600" fill="#ffffff">%3$s</text>'
			. '</svg>',
			(int) $dim,
			esc_attr( $color ),
			esc_html( $letter )
		);
	}
}

if ( ! function_exists( 'ultaud_plugin_icon_html' ) ) {
	/**
	 * A plugin's real icon (from the wp.org update transient) when available,
	 * otherwise a coloured letter avatar.
	 *
	 * @param string $name     Plugin name.
	 * @param string $icon_url Icon URL, or '' when none is known.
	 * @param int    $dim      Square size in px.
	 */
	function ultaud_plugin_icon_html( string $name, string $icon_url = '', int $dim = 40 ): string {
		if ( '' !== $icon_url ) {
			return sprintf(
				'<img class="ua-plugin-icon" src="%1$s" alt="" width="%2$d" height="%2$d" loading="lazy" />',
				esc_url( $icon_url ),
				(int) $dim
			);
		}
		return ultaud_plugin_avatar_html( $name, $dim );
	}
}

if ( ! function_exists( 'ultaud_score_ring_colors' ) ) {
	/**
	 * Ring colour set for a score: arc (bright), text (dark), fill (soft tint).
	 * Mirrors the web app exactly.
	 *
	 * @param int|null $score Score value.
	 * @return array{arc:string,text:string,fill:string}
	 */
	function ultaud_score_ring_colors( ?int $score ): array {
		if ( null === $score ) {
			return array(
				'arc'  => '#9ca3af',
				'text' => '#6b7280',
				'fill' => '#f9fafb',
			);
		}
		if ( $score >= 90 ) {
			return array(
				'arc'  => '#22c55e',
				'text' => '#15803d',
				'fill' => '#f0fdf4',
			);
		}
		if ( $score >= 50 ) {
			return array(
				'arc'  => '#f59e0b',
				'text' => '#b45309',
				'fill' => '#fffbeb',
			);
		}
		return array(
			'arc'  => '#ef4444',
			'text' => '#b91c1c',
			'fill' => '#fef2f2',
		);
	}
}

if ( ! function_exists( 'ultaud_score_soft_color' ) ) {
	/**
	 * Soft/tinted fill for a score ring's centre, matching the score band.
	 *
	 * @param int|null $score Score value.
	 */
	function ultaud_score_soft_color( ?int $score ): string {
		if ( null === $score ) {
			return '#f3f4f6'; // grey tint.
		}
		if ( $score >= 90 ) {
			return '#dcfce7'; // green tint.
		}
		if ( $score >= 50 ) {
			return '#fef3c7'; // amber tint.
		}
		return '#fee2e2'; // red tint.
	}
}

if ( ! function_exists( 'ultaud_severity_config' ) ) {
	/**
	 * Ordered severity definitions: key => [label, colour].
	 *
	 * @return array<string, array{label: string, color: string}>
	 */
	function ultaud_severity_config(): array {
		return array(
			'critical' => array(
				'label' => __( 'Critical', 'ultimate-auditor' ),
				'color' => '#b91c1c',
			),
			'high'     => array(
				'label' => __( 'High', 'ultimate-auditor' ),
				'color' => '#c2410c',
			),
			'medium'   => array(
				'label' => __( 'Medium', 'ultimate-auditor' ),
				'color' => '#a16207',
			),
			'low'      => array(
				'label' => __( 'Low', 'ultimate-auditor' ),
				'color' => '#15803d',
			),
		);
	}
}

if ( ! function_exists( 'ultaud_category_config' ) ) {
	/**
	 * Ordered category definitions: key => label.
	 *
	 * @return array<string, string>
	 */
	function ultaud_category_config(): array {
		return array(
			'security'      => __( 'Security', 'ultimate-auditor' ),
			'standards'     => __( 'Code Quality', 'ultimate-auditor' ),
			'performance'   => __( 'Performance', 'ultimate-auditor' ),
			'compatibility' => __( 'Compatibility', 'ultimate-auditor' ),
			'privacy'       => __( 'Privacy', 'ultimate-auditor' ),
			'accessibility' => __( 'Accessibility', 'ultimate-auditor' ),
		);
	}
}

if ( ! function_exists( 'ultaud_behavior_config' ) ) {
	/**
	 * Behaviour footprint definitions: key => label.
	 *
	 * @return array<string, string>
	 */
	function ultaud_behavior_config(): array {
		return array(
			'db_tables'    => __( 'DB tables', 'ultimate-auditor' ),
			'cron_events'  => __( 'Cron events', 'ultimate-auditor' ),
			'rest_routes'  => __( 'REST routes', 'ultimate-auditor' ),
			'capabilities' => __( 'Capabilities', 'ultimate-auditor' ),
			'depends_on'   => __( 'Depends on', 'ultimate-auditor' ),
		);
	}
}

if ( ! function_exists( 'ultaud_has_crit_high' ) ) {
	/**
	 * Whether a severity map has at least one critical or high issue.
	 *
	 * @param array<string, int>|null $sev Severity counts.
	 */
	function ultaud_has_crit_high( ?array $sev ): bool {
		if ( ! is_array( $sev ) ) {
			return false;
		}
		return ( (int) ( $sev['critical'] ?? 0 ) + (int) ( $sev['high'] ?? 0 ) ) > 0;
	}
}

if ( ! function_exists( 'ultaud_severity_weight' ) ) {
	/**
	 * Ranking weight for sorting plugins worst-first (critical counts double).
	 *
	 * @param array<string, int>|null $sev Severity counts.
	 */
	function ultaud_severity_weight( ?array $sev ): int {
		if ( ! is_array( $sev ) ) {
			return 0;
		}
		return (int) ( $sev['critical'] ?? 0 ) * 2 + (int) ( $sev['high'] ?? 0 );
	}
}

if ( ! function_exists( 'ultaud_score_pill_html' ) ) {
	/**
	 * A score pill. Renders a muted dash when never scanned.
	 *
	 * @param int|null $score Score value.
	 */
	function ultaud_score_pill_html( ?int $score ): string {
		if ( null === $score ) {
			return '<span class="ua-muted">&mdash;</span>';
		}
		$color = ultaud_score_color( $score );
		return sprintf(
			'<span class="ua-score-pill" style="color:%1$s;border-color:%1$s;">%2$s</span>',
			esc_attr( $color ),
			esc_html( (string) $score )
		);
	}
}

if ( ! function_exists( 'ultaud_severity_chips_html' ) ) {
	/**
	 * Severity chips for the non-zero counts, highest severity first.
	 *
	 * @param array<string, int>|null $sev      Severity counts.
	 * @param bool                    $show_zero When true, renders a "Clean" chip if no issues.
	 */
	function ultaud_severity_chips_html( ?array $sev, bool $show_zero = false ): string {
		$sev = is_array( $sev ) ? $sev : array();
		$out = '';
		foreach ( ultaud_severity_config() as $key => $cfg ) {
			$count = (int) ( $sev[ $key ] ?? 0 );
			if ( $count <= 0 ) {
				continue;
			}
			$out .= sprintf(
				'<span class="ua-sev-chip ua-sev-chip--%1$s" title="%3$s">%2$d %3$s</span>',
				esc_attr( $key ),
				(int) $count,
				esc_html( $cfg['label'] )
			);
		}
		if ( '' === $out && $show_zero ) {
			return '<span class="ua-sev-chip ua-sev-chip--clean">' . esc_html__( 'No issues', 'ultimate-auditor' ) . '</span>';
		}
		return $out;
	}
}

if ( ! function_exists( 'ultaud_category_rings_html' ) ) {
	/**
	 * The six category score rings with numeric values and labels.
	 *
	 * @param array<string, mixed>|null $categories Category score map.
	 * @param string                    $size       'sm' or 'md' ring size modifier.
	 */
	function ultaud_category_rings_html( ?array $categories, string $size = 'md' ): string {
		$categories = is_array( $categories ) ? $categories : array();
		$size_class = 'sm' === $size ? ' ua-cat-rings--sm' : '';
		$dim        = 'sm' === $size ? 40 : 48;
		$circ       = 125.66; // 2 * PI * r, r = 20.
		$out        = '<div class="ua-cat-rings' . esc_attr( $size_class ) . '">';
		foreach ( ultaud_category_config() as $cat_key => $cat_label ) {
			$has    = array_key_exists( $cat_key, $categories ) && null !== $categories[ $cat_key ];
			$score  = $has ? (int) $categories[ $cat_key ] : null;
			$colors = ultaud_score_ring_colors( $score );
			$dash   = round( ( ( $score ?? 0 ) / 100 ) * $circ, 2 );
			$title  = $has
				? sprintf( '%s: %d/100', $cat_label, (int) $score )
				: sprintf( '%s: %s', $cat_label, __( 'not scored', 'ultimate-auditor' ) );

			$svg  = '<svg class="ua-cat-ring" width="' . $dim . '" height="' . $dim . '" viewBox="0 0 52 52" aria-hidden="true">';
			$svg .= '<circle cx="26" cy="26" r="20" fill="' . esc_attr( $colors['fill'] ) . '" stroke="#e5e7eb" stroke-width="3.5"></circle>';
			$svg .= '<circle cx="26" cy="26" r="20" fill="none" stroke="' . esc_attr( $colors['arc'] ) . '" stroke-width="3.5" stroke-dasharray="' . esc_attr( (string) $dash ) . ' ' . esc_attr( (string) $circ ) . '" stroke-linecap="round" transform="rotate(-90 26 26)"></circle>';
			$svg .= '<text x="26" y="30" text-anchor="middle" font-size="13" font-weight="700" fill="' . esc_attr( $colors['text'] ) . '">' . ( $has ? esc_html( (string) $score ) : '&mdash;' ) . '</text>';
			$svg .= '</svg>';

			$out .= sprintf(
				'<div class="ua-cat-ring-wrap" title="%1$s">%2$s<span class="ua-cat-ring-label">%3$s</span></div>',
				esc_attr( $title ),
				$svg,
				esc_html( $cat_label )
			);
		}
		$out .= '</div>';
		return $out;
	}
}

if ( ! function_exists( 'ultaud_flag_chips_html' ) ) {
	/**
	 * Maintenance flag chips (update available, abandoned, closed).
	 *
	 * @param array<string, mixed>|null $flags Flag map.
	 */
	function ultaud_flag_chips_html( ?array $flags ): string {
		$flags = is_array( $flags ) ? $flags : array();
		$defs  = array(
			'update_available' => array(
				'label' => __( 'Update available', 'ultimate-auditor' ),
				'class' => 'ua-flag--update',
			),
			'abandoned'        => array(
				'label' => __( 'Abandoned', 'ultimate-auditor' ),
				'class' => 'ua-flag--abandoned',
			),
			'closed'           => array(
				'label' => __( 'Closed on WP.org', 'ultimate-auditor' ),
				'class' => 'ua-flag--closed',
			),
		);
		$out   = '';
		foreach ( $defs as $key => $def ) {
			if ( empty( $flags[ $key ] ) ) {
				continue;
			}
			$out .= sprintf(
				'<span class="ua-flag %1$s">%2$s</span>',
				esc_attr( $def['class'] ),
				esc_html( $def['label'] )
			);
		}
		return $out;
	}
}
