/**
 * Ultimate Auditor and Scanner — Admin JavaScript
 *
 * @package UltimateAuditor
 */

/* global jQuery, ultaudAdmin, ultaudSystemInfo */
(function ($) {
	'use strict';

	// ========================================
	// Score + Severity Helpers (mirror _render.php)
	// ========================================
	function scoreColor(score) {
		if (score === null || score === '' || isNaN(score)) { return '#6b7280'; } // grey
		score = parseInt(score, 10);
		if (score >= 90) { return '#15803d'; } // green
		if (score >= 50) { return '#b45309'; } // amber
		return '#b91c1c'; // red
	}

	function scoreRingColors(score) {
		if (score === null || score === '' || isNaN(score)) {
			return { arc: '#9ca3af', text: '#6b7280', fill: '#f9fafb' };
		}
		score = parseInt(score, 10);
		if (score >= 90) { return { arc: '#22c55e', text: '#15803d', fill: '#f0fdf4' }; }
		if (score >= 50) { return { arc: '#f59e0b', text: '#b45309', fill: '#fffbeb' }; }
		return { arc: '#ef4444', text: '#b91c1c', fill: '#fef2f2' };
	}

	var categoryConfig = [
		{ key: 'security',      label: 'Security' },
		{ key: 'standards',     label: 'Code Quality' },
		{ key: 'performance',   label: 'Performance' },
		{ key: 'compatibility', label: 'Compatibility' },
		{ key: 'privacy',       label: 'Privacy' },
		{ key: 'accessibility', label: 'Accessibility' }
	];

	function buildCategoryRings(categories, size) {
		categories = categories || {};
		var dim = size === 'sm' ? 40 : 48;
		var circ = 125.66; // 2 * PI * r, r = 20.
		var svgNS = 'http://www.w3.org/2000/svg';
		var $wrap = $('<div>').addClass('ua-cat-rings' + (size === 'sm' ? ' ua-cat-rings--sm' : ''));

		categoryConfig.forEach(function (cfg) {
			var has = Object.prototype.hasOwnProperty.call(categories, cfg.key) && categories[cfg.key] !== null;
			var score = has ? parseInt(categories[cfg.key], 10) : null;
			var c = scoreRingColors(score);
			var dash = Math.round(((score || 0) / 100) * circ * 100) / 100;

			var svg = document.createElementNS(svgNS, 'svg');
			svg.setAttribute('class', 'ua-cat-ring');
			svg.setAttribute('width', dim);
			svg.setAttribute('height', dim);
			svg.setAttribute('viewBox', '0 0 52 52');
			svg.setAttribute('aria-hidden', 'true');

			var track = document.createElementNS(svgNS, 'circle');
			track.setAttribute('cx', '26'); track.setAttribute('cy', '26'); track.setAttribute('r', '20');
			track.setAttribute('fill', c.fill); track.setAttribute('stroke', '#e5e7eb'); track.setAttribute('stroke-width', '3.5');

			var arc = document.createElementNS(svgNS, 'circle');
			arc.setAttribute('cx', '26'); arc.setAttribute('cy', '26'); arc.setAttribute('r', '20');
			arc.setAttribute('fill', 'none'); arc.setAttribute('stroke', c.arc); arc.setAttribute('stroke-width', '3.5');
			arc.setAttribute('stroke-dasharray', dash + ' ' + circ);
			arc.setAttribute('stroke-linecap', 'round');
			arc.setAttribute('transform', 'rotate(-90 26 26)');

			var text = document.createElementNS(svgNS, 'text');
			text.setAttribute('x', '26'); text.setAttribute('y', '30'); text.setAttribute('text-anchor', 'middle');
			text.setAttribute('font-size', '13'); text.setAttribute('font-weight', '700'); text.setAttribute('fill', c.text);
			text.textContent = has ? String(score) : '—';

			svg.appendChild(track); svg.appendChild(arc); svg.appendChild(text);

			$('<div>').addClass('ua-cat-ring-wrap')
				.attr('title', cfg.label + (has ? ': ' + score + '/100' : ''))
				.append(svg)
				.append($('<span>').addClass('ua-cat-ring-label').text(cfg.label))
				.appendTo($wrap);
		});
		return $wrap;
	}

	function buildIssueNums(sev) {
		sev = sev || {};
		var crit = parseInt(sev.critical, 10) || 0;
		var high = parseInt(sev.high, 10) || 0;
		var $wrap = $('<div>').addClass('ua-issue-nums');
		$wrap.append(
			$('<div>').addClass('ua-issue').append(
				$('<span>').addClass('ua-issue-num' + (crit > 0 ? ' is-critical' : '')).text(String(crit)),
				$('<span>').addClass('ua-issue-label').text('Critical')
			),
			$('<div>').addClass('ua-issue').append(
				$('<span>').addClass('ua-issue-num' + (high > 0 ? ' is-high' : '')).text(String(high)),
				$('<span>').addClass('ua-issue-label').text('High')
			)
		);
		return $wrap;
	}

	var severityConfig = [
		{ key: 'critical', label: 'Critical' },
		{ key: 'high',     label: 'High' },
		{ key: 'medium',   label: 'Medium' },
		{ key: 'low',      label: 'Low' }
	];

	var flagConfig = [
		{ key: 'update_available', label: 'Update available', cls: 'ua-flag--update' },
		{ key: 'abandoned',        label: 'Abandoned',        cls: 'ua-flag--abandoned' },
		{ key: 'closed',           label: 'Closed on WP.org', cls: 'ua-flag--closed' }
	];

	function buildScorePill(score) {
		if (score === null || score === '' || typeof score === 'undefined') {
			return $('<span>').addClass('ua-muted').html('&mdash;');
		}
		var color = scoreColor(score);
		return $('<span>').addClass('ua-score-pill')
			.css({ color: color, 'border-color': color })
			.text(String(parseInt(score, 10)));
	}

	function buildSeverityChips(sev) {
		sev = sev || {};
		var $frag = $('<span>');
		var any = false;
		severityConfig.forEach(function (cfg) {
			var count = parseInt(sev[cfg.key], 10) || 0;
			if (count <= 0) { return; }
			any = true;
			$frag.append(
				$('<span>').addClass('ua-sev-chip ua-sev-chip--' + cfg.key)
					.attr('title', cfg.label)
					.text(count + ' ' + cfg.label)
			);
		});
		if (!any) {
			$frag.append($('<span>').addClass('ua-sev-chip ua-sev-chip--clean').text('No issues'));
		}
		return $frag.children();
	}

	function buildFlagChips(flags) {
		flags = flags || {};
		var $frag = $('<span>');
		flagConfig.forEach(function (cfg) {
			if (!flags[cfg.key]) { return; }
			$frag.append($('<span>').addClass('ua-flag ' + cfg.cls).text(cfg.label));
		});
		return $frag.children();
	}

	// ========================================
	// Quota Modal Helpers
	// ========================================
	var quotaErrorCodes = ['quota_exceeded', 'scan_limit_reached', 'rate_limit'];
	var quotaErrorKeywords = ['used all', 'scan limit', 'monthly limit', 'limit reached', 'quota', 'exceeded your'];

	function isQuotaError(res) {
		if (res.data && res.data.code && quotaErrorCodes.indexOf(res.data.code) !== -1) {
			return true;
		}
		var msg = (res.data && res.data.message) ? res.data.message.toLowerCase() : '';
		for (var i = 0; i < quotaErrorKeywords.length; i++) {
			if (msg.indexOf(quotaErrorKeywords[i]) !== -1) {
				return true;
			}
		}
		return false;
	}

	function showQuotaModal(message) {
		var $modal = $('#ua-quota-modal');
		if ($modal.length) {
			if (message) {
				$modal.find('#ua-quota-modal-message').text(message);
			}
			$modal.fadeIn(200);
		}
	}

	function hideQuotaModal() {
		$('#ua-quota-modal').fadeOut(200);
	}

	$(document).on('click', '.ua-modal-close, .ua-modal-dismiss, .ua-modal-overlay', function () {
		hideQuotaModal();
	});

	/**
	 * Create a safe error span without using .html() with untrusted content.
	 */
	function errorSpan(message) {
		return $('<span>').addClass('ua-error').text(message || 'Scan failed.');
	}

	/**
	 * Return a human-readable message from a failed jQuery AJAX call.
	 */
	function networkErrorMessage(jqXHR, textStatus) {
		if (textStatus === 'timeout') {
			return 'Request timed out. The scan may still be running — refresh the page to check.';
		}
		if (jqXHR.status === 0) {
			return 'Could not reach the server. Check your internet connection and try again.';
		}
		if (jqXHR.status >= 500) {
			return 'Server error (' + jqXHR.status + '). Please try again in a moment.';
		}
		return 'Request failed (' + jqXHR.status + '). Please try again.';
	}

	/**
	 * Update a row's scores (rings), issue counts, flags and meta after a scan.
	 */
	function updateRowAfterScan($row, res) {
		var data = res.data || {};
		var score = (typeof data.score === 'undefined' || data.score === null) ? null : parseInt(data.score, 10);
		var categories = data.categories || {};
		var sev = data.severity || {};
		var flags = data.flags || {};
		var hasCritHigh = data.has_crit_high ? '1' : '0';

		// Scores column: rings if categories present, otherwise a score pill.
		var $scores = $row.find('.ua-col-scores').empty();
		if (categories && Object.keys(categories).length) {
			$scores.append(buildCategoryRings(categories, 'sm'));
		} else {
			$scores.append(buildScorePill(score));
		}

		// Issues column: Critical / High numbers.
		$row.find('.ua-col-issues').empty().append(buildIssueNums(sev));

		// Flags in the plugin meta.
		var $flags = buildFlagChips(flags);
		var $meta = $row.find('.ua-pc-meta');
		$meta.find('.ua-pc-flags').remove();
		if ($flags.length) {
			$('<span>').addClass('ua-pc-flags').append($flags).appendTo($meta);
		}

		// Scanned time in the meta.
		$row.find('.ua-pc-scanned').text('Scanned just now');

		// Report link in the action cell.
		if (data.result_url && /^https?:\/\//i.test(data.result_url)) {
			var $action = $row.find('.ua-col-action');
			if (!$action.find('.ua-pc-report').length) {
				$('<a>').addClass('ua-view-report ua-pc-report')
					.attr('href', data.result_url)
					.attr('target', '_blank')
					.attr('rel', 'noopener noreferrer')
					.text('Report \u2192')
					.insertAfter($action.find('.ua-scan-btn'));
			} else {
				$action.find('.ua-pc-report').attr('href', data.result_url);
			}
		}

		// Row data attributes for filter tabs.
		$row.attr('data-score', score === null ? '' : String(score))
			.attr('data-has-crit-high', hasCritHigh)
			.attr('data-scanned', '1');
	}

	// ========================================
	// Scan runner: submit, then poll until the scan finishes
	// ========================================
	// A large plugin takes longer than a single request may stay open (the old
	// one-request scan hit cURL error 28 and HTTP 524). The API accepts the scan
	// at once and returns a scan_id; we then ask for its status every few seconds,
	// so every request stays short.
	var POLL_INTERVAL_MS      = 3000;
	var POLL_MAX_MS           = 10 * 60 * 1000;
	var POLL_MAX_NET_FAILURES = 3;

	/**
	 * Run one scan. Resolves with the final AJAX response (success with the
	 * result, or an error with a message), or rejects with (jqXHR, textStatus)
	 * on a network failure, the same contract as the $.post it replaces.
	 */
	function runScan(payload) {
		var deferred    = $.Deferred();
		var startedAt   = Date.now();
		var netFailures = 0;

		function poll(scanId) {
			if (Date.now() - startedAt > POLL_MAX_MS) {
				deferred.resolve({
					success: false,
					data: { message: 'This scan is taking longer than expected. Check your Plugin Auditor dashboard for the result.' }
				});
				return;
			}

			setTimeout(function () {
				$.post(ultaudAdmin.ajaxUrl, {
					action:  'ultaud_scan_status',
					nonce:   ultaudAdmin.nonce,
					scan_id: scanId,
					slug:    payload.slug
				})
				.done(function (res) {
					netFailures = 0;
					if (res.success && res.data && res.data.pending) {
						poll(scanId);
					} else {
						deferred.resolve(res);
					}
				})
				.fail(function (jqXHR, textStatus) {
					// One dropped poll doesn't mean the scan failed; it keeps running on the server.
					netFailures++;
					if (netFailures >= POLL_MAX_NET_FAILURES) {
						deferred.reject(jqXHR, textStatus);
					} else {
						poll(scanId);
					}
				});
			}, POLL_INTERVAL_MS);
		}

		$.post(ultaudAdmin.ajaxUrl, $.extend({ action: 'ultaud_scan', nonce: ultaudAdmin.nonce }, payload))
			.done(function (res) {
				if (res.success && res.data && res.data.pending) {
					poll(res.data.scan_id);
				} else {
					deferred.resolve(res);
				}
			})
			.fail(function (jqXHR, textStatus) {
				deferred.reject(jqXHR, textStatus);
			});

		return deferred.promise();
	}

	// ========================================
	// Scan Button Handler
	// ========================================
	$(document).on('click', '.ua-scan-btn', function () {
		var $btn = $(this);
		var $row = $btn.closest('tr');
		var data = $btn.data();

		// Store current label so we can restore it on error.
		if (!$btn.data('original-label')) {
			$btn.data('original-label', $btn.text().trim());
		}

		$btn.prop('disabled', true).html('<span class="ua-spinner" style="margin:0;"></span>');
		$row.find('.ua-scan-status').html('');

		runScan({
			plugin_file: data.pluginFile,
			slug: data.slug,
			version: data.version,
			is_wporg: data.isWporg ? 1 : 0,
			plugin_path: data.pluginPath || data.slug
		})
		.done(function (res) {
			if (res.success) {
				updateRowAfterScan($row, res);
				$btn.prop('disabled', false).text('Re-scan');
			} else if (isQuotaError(res)) {
				showQuotaModal(res.data.message);
				$btn.prop('disabled', false).text($btn.data('original-label') || 'Scan');
			} else {
				$row.find('.ua-scan-status').empty().append(errorSpan(res.data.message || 'Scan failed.'));
				$btn.prop('disabled', false).text($btn.data('original-label') || 'Scan');
			}
		})
		.fail(function (jqXHR, textStatus) {
			$row.find('.ua-scan-status').empty().append(errorSpan(networkErrorMessage(jqXHR, textStatus)));
			$btn.prop('disabled', false).text($btn.data('original-label') || 'Scan');
		});
	});

	// ========================================
	// Select All / Bulk Scan Checkbox
	// ========================================
	function updateBulkBtn() {
		var checked = $('.ua-plugin-cb:checked').length;
		$('#ua-bulk-scan-btn').prop('disabled', checked === 0)
			.text(checked > 0 ? 'Scan Selected (' + checked + ')' : 'Scan Selected');
	}

	$(document).on('change', '#ua-select-all', function () {
		$('.ua-plugin-cb').prop('checked', this.checked);
		updateBulkBtn();
	});

	$(document).on('change', '.ua-plugin-cb', function () {
		var total = $('.ua-plugin-cb').length;
		var checked = $('.ua-plugin-cb:checked').length;
		$('#ua-select-all').prop('checked', total === checked);
		updateBulkBtn();
	});

	// ========================================
	// Bulk Scan Handler — sequential, one plugin at a time
	// ========================================
	$(document).on('click', '#ua-bulk-scan-btn', function () {
		var $btn    = $(this);
		var $status = $('#ua-bulk-scan-status');
		var $rows   = $('.ua-plugin-cb:checked').closest('tr');

		if ($rows.length === 0) {
			return;
		}

		$btn.prop('disabled', true);
		$status.text('');

		// Generate a unique ID for this bulk scan session.
		// Sent with every individual scan request so the API can group results together.
		var bulkScanId = 'bulk_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);

		// Build a flat queue — all plugins, wporg and third-party, processed one at a time.
		// This avoids batch-request timeouts entirely: each individual scan request is fast
		// and well within PHP's max_execution_time.
		var queue = [];
		$rows.each(function () {
			queue.push($(this));
		});

		// Mark every selected row as queued upfront so the user can see
		// all pending plugins at a glance before processing begins.
		$.each(queue, function (i, $row) {
			var $rowBtn = $row.find('.ua-scan-btn');
			if (!$rowBtn.data('original-label')) {
				$rowBtn.data('original-label', $rowBtn.text().trim());
			}
			$rowBtn.prop('disabled', true);
			$row.find('.ua-scan-status').html(
				'<span class="ua-queued-indicator">' +
				'<span class="ua-queued-dots"></span>' +
				(i + 1) + ' of ' + queue.length +
				'</span>'
			);
		});

		var total     = queue.length;
		var completed = 0;
		var failed    = 0;
		var stopped   = false;

		function updateProgress() {
			$status.text('Scanning ' + (completed + 1) + ' of ' + total + '…' + (failed > 0 ? ' (' + failed + ' failed)' : ''));
		}

		function finish() {
			if (stopped) { return; }
			$status.text('Done! ' + (total - failed) + ' of ' + total + ' scanned.' + (failed > 0 ? ' ' + failed + ' failed.' : ''));
			$btn.prop('disabled', false).text('Scan Selected');
			$('.ua-plugin-cb, #ua-select-all').prop('checked', false);
			updateBulkBtn();
		}

		function scanNext() {
			if (stopped || queue.length === 0) {
				finish();
				return;
			}

			var $row    = queue.shift();
			var $rowBtn = $row.find('.ua-scan-btn');

			if (!$rowBtn.data('original-label')) {
				$rowBtn.data('original-label', $rowBtn.text().trim());
			}

			$rowBtn.prop('disabled', true).html('<span class="ua-spinner" style="margin:0;"></span>');
			$row.find('.ua-scan-status').empty(); // clear the queued indicator
			updateProgress();

			runScan({
				plugin_file:        $row.data('plugin-file'),
				slug:               $row.data('slug'),
				version:            $row.data('version'),
				is_wporg:           $row.data('is-wporg') ? 1 : 0,
				plugin_path:        $row.data('plugin-path') || $row.data('slug'),
				bulk_scan_id:       bulkScanId,
				bulk_total_count:   total
			})
			.done(function (res) {
				if (res.success) {
					updateRowAfterScan($row, res);
					$rowBtn.prop('disabled', false).text('Re-scan');
				} else if (isQuotaError(res)) {
					stopped = true;
					queue   = [];
					showQuotaModal(res.data.message);
					$rowBtn.prop('disabled', false).text($rowBtn.data('original-label') || 'Scan');
					$status.text('Stopped — scan limit reached.');
					$btn.prop('disabled', false).text('Scan Selected');
					$('.ua-plugin-cb, #ua-select-all').prop('checked', false);
					updateBulkBtn();
					return;
				} else {
					failed++;
					$row.find('.ua-scan-status').empty().append(errorSpan(res.data.message || 'Scan failed.'));
					$rowBtn.prop('disabled', false).text($rowBtn.data('original-label') || 'Scan');
				}
			})
			.fail(function (jqXHR, textStatus) {
				failed++;
				$row.find('.ua-scan-status').empty().append(errorSpan(networkErrorMessage(jqXHR, textStatus)));
				$rowBtn.prop('disabled', false).text($rowBtn.data('original-label') || 'Scan');
			})
			.always(function () {
				completed++;
				scanNext();
			});
		}

		scanNext();
	});

	// ========================================
	// Show / Hide API Key
	// ========================================
	$(document).on('click', '#ultaud-toggle-key', function () {
		var $input = $('#ultaud-api-key');
		var isHidden = $input.attr('type') === 'password';
		$input.attr('type', isHidden ? 'text' : 'password');
		$(this).text(isHidden ? 'Hide' : 'Show');
	});

	// ========================================
	// Connect Button
	// ========================================
	$(document).on('click', '#ultaud-connect-btn', function () {
		var $btn = $(this);
		var $spinner = $('#ultaud-connect-spinner');
		var $message = $('#ultaud-connect-message');
		var apiKey = $('#ultaud-api-key').val().trim();

		// Client-side format validation.
		if (!/^ultauditor_site_[0-9a-f]{40}$/i.test(apiKey)) {
			$message.removeClass('success').addClass('error')
				.text('Invalid API key format. Must start with ultauditor_site_ followed by 40 characters.');
			return;
		}

		$btn.prop('disabled', true);
		$spinner.show();
		$message.text('').removeClass('success error');

		$.post(ultaudAdmin.ajaxUrl, {
			action: 'ultaud_connect',
			nonce: ultaudAdmin.nonce,
			api_key: apiKey
		})
		.done(function (res) {
			if (res.success) {
				$message.removeClass('error').addClass('success')
					.text(res.data.message || 'Connected!');
				// Reload the page to update the status card.
				setTimeout(function () {
					window.location.reload();
				}, 800);
			} else {
				$message.removeClass('success').addClass('error')
					.text(res.data.message || 'Connection failed.');
				$btn.prop('disabled', false);
			}
		})
		.fail(function () {
			$message.removeClass('success').addClass('error')
				.text('Network error. Please try again.');
			$btn.prop('disabled', false);
		})
		.always(function () {
			$spinner.hide();
		});
	});

	// ========================================
	// Disconnect Button
	// ========================================
	$(document).on('click', '#ultaud-disconnect-btn', function () {
		if (!window.confirm('Are you sure you want to disconnect your API key? Scan history will be preserved.')) {
			return;
		}

		var $btn = $(this);
		var $message = $('#ultaud-connect-message');

		$btn.prop('disabled', true);

		$.post(ultaudAdmin.ajaxUrl, {
			action: 'ultaud_disconnect',
			nonce: ultaudAdmin.nonce
		})
		.done(function (res) {
			if (res.success) {
				$message.removeClass('error').addClass('success')
					.text(res.data.message || 'Disconnected.');
				setTimeout(function () {
					window.location.reload();
				}, 800);
			} else {
				$message.removeClass('success').addClass('error')
					.text(res.data.message || 'Disconnect failed.');
				$btn.prop('disabled', false);
			}
		})
		.fail(function () {
			$message.removeClass('success').addClass('error')
				.text('Network error. Please try again.');
			$btn.prop('disabled', false);
		});
	});

	// ========================================
	// Vertical Tab Collapse
	// ========================================
	$(document).on('click', ".ua-collapse-btn[data-ua-toggle='vtabs']", function () {
		var $grid = $(this).closest('.ua-2col');
		if ($grid.length) {
			$grid.toggleClass('is-collapsed');
		}
	});

	// ========================================
	// Dashboard Show More / Less
	// ========================================
	$(document).on('click', '.ua-show-more-btn', function () {
		var $list = $(this).closest('.ua-list-collapsible');
		var isExpanded = $list.hasClass('is-expanded');

		if (isExpanded) {
			$list.removeClass('is-expanded');
			$(this).text($(this).data('show-text'));
		} else {
			// Store original text before first toggle.
			if (!$(this).data('show-text')) {
				$(this).data('show-text', $(this).text());
			}
			$list.addClass('is-expanded');
			$(this).text('Show less');
		}
	});

	// ========================================
	// Plugin Filter Tabs
	// ========================================
	$(document).on('click', '.ua-filter-tab', function () {
		var $tab    = $(this);
		var filter  = $tab.data('filter');
		var $rows   = $('.ua-plugins-table tbody tr');

		$('.ua-filter-tab').removeClass('is-active');
		$tab.addClass('is-active');

		$rows.filter('.ua-plugin-row').each(function () {
			var $row      = $(this);
			var isScanned = $row.attr('data-scanned') === '1';
			var critHigh  = $row.attr('data-has-crit-high') === '1';
			var show;

			if (filter === 'not-scanned') {
				show = !isScanned;
			} else if (filter === 'needs-attention') {
				show = critHigh;
			} else {
				show = true;
			}

			$row.toggle(show);
		});
	});

	// ========================================
	// FAQ Accordion
	// ========================================
	$(document).on('click', '.ua-faq-question', function () {
		var $item = $(this).closest('.ua-faq-item');
		var $answer = $item.find('.ua-faq-answer');
		var isOpen = $item.hasClass('is-open');

		// Close all others.
		$('.ua-faq-item').not($item).removeClass('is-open')
			.find('.ua-faq-answer').slideUp(200);
		$('.ua-faq-question').not(this).attr('aria-expanded', 'false');

		if (isOpen) {
			$item.removeClass('is-open');
			$answer.slideUp(200);
			$(this).attr('aria-expanded', 'false');
		} else {
			$item.addClass('is-open');
			$answer.slideDown(200);
			$(this).attr('aria-expanded', 'true');
		}
	});

	// ========================================
	// System Info Copy to Clipboard
	// ========================================
	$(document).on('click', '#ua-copy-system-info', function () {
		if (!window.ultaudSystemInfo) {
			return;
		}

		var data = window.ultaudSystemInfo;
		var info = [
			'Ultimate Auditor: v' + data.plugin_version,
			'WordPress: v' + data.wp_version,
			'PHP: v' + data.php_version,
			'Memory Limit: ' + data.memory_limit,
			'API Connected: ' + data.api_connected
		].join('\n');

		function showCopied() {
			var $msg = $('#ua-copy-msg');
			$msg.show();
			setTimeout(function () {
				$msg.hide();
			}, 1500);
		}

		function fallbackCopy(text) {
			var ta = document.createElement('textarea');
			ta.value = text;
			ta.setAttribute('readonly', '');
			ta.style.position = 'absolute';
			ta.style.left = '-9999px';
			document.body.appendChild(ta);
			ta.select();
			try {
				document.execCommand('copy');
				showCopied();
			} catch (err) {
				/* eslint-disable-next-line no-console */
				console.error('Copy failed', err);
			}
			document.body.removeChild(ta);
		}

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(info).then(showCopied, function () {
				fallbackCopy(info);
			});
		} else {
			fallbackCopy(info);
		}
	});

	// ========================================
	// Score Ring + Count-Up Animation
	// ========================================
	$(function () {
		var $ring = $('.ua-score-ring');
		if ( ! $ring.length ) { return; }

		var $arc   = $ring.find('.ua-score-ring-arc');
		var $val   = $ring.closest('.ua-dash-score-wrap').find('.ua-score-value');
		var score  = parseInt( $ring.data('score'), 10 ) || 0;
		var target = parseFloat( $arc.data('target-offset') );

		// Animate the arc stroke after a short paint delay.
		setTimeout( function () {
			$arc.css( 'stroke-dashoffset', isNaN(target) ? $arc.attr('stroke-dasharray') : target );
		}, 80 );

		// Count-up the numeric score if element exists.
		if ( $val.length && score > 0 ) {
			var duration = 900;
			var startTs  = null;

			function countStep(ts) {
				if ( ! startTs ) { startTs = ts; }
				var progress = Math.min( (ts - startTs) / duration, 1 );
				var eased    = 1 - Math.pow( 1 - progress, 3 );
				$val.text( Math.round( eased * score ) );
				if ( progress < 1 ) {
					requestAnimationFrame( countStep );
				}
			}

			setTimeout( function () {
				requestAnimationFrame( countStep );
			}, 80 );
		}
	});

})(jQuery);
