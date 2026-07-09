/* Maintenance Report Pro — admin charts & media uploader */
(function ($) {
	'use strict';

	$(function () {

		/* ---- Chart.js dashboard charts ---- */
		if (window.mrpData && typeof Chart !== 'undefined') {

			// Health donut
			var healthEl = document.getElementById('mrpHealthChart');
			if (healthEl) {
				new Chart(healthEl, {
					type: 'doughnut',
					data: {
						datasets: [{
							data: [mrpData.health, 100 - mrpData.health],
							backgroundColor: [mrpData.healthColor, '#e5e7eb'],
							borderWidth: 0
						}]
					},
					options: {
						cutout: '72%',
						plugins: { legend: { display: false }, tooltip: { enabled: false } }
					},
					plugins: [{
						id: 'centerText',
						beforeDraw: function (chart) {
							var ctx = chart.ctx;
							var w = chart.width, h = chart.height;
							ctx.save();
							ctx.font = '700 32px sans-serif';
							ctx.fillStyle = '#111827';
							ctx.textAlign = 'center';
							ctx.textBaseline = 'middle';
							ctx.fillText(mrpData.health, w / 2, h / 2 - 4);
							ctx.font = '12px sans-serif';
							ctx.fillStyle = '#6b7280';
							ctx.fillText('/ 100', w / 2, h / 2 + 18);
							ctx.restore();
						}
					}]
				});
			}

			// Uptime donut
			var uptimeEl = document.getElementById('mrpUptimeChart');
			if (uptimeEl) {
				new Chart(uptimeEl, {
					type: 'doughnut',
					data: {
						datasets: [{
							data: [mrpData.uptime, Math.max(0, 100 - mrpData.uptime)],
							backgroundColor: [mrpData.uptimeColor, '#e5e7eb'],
							borderWidth: 0
						}]
					},
					options: {
						cutout: '72%',
						plugins: { legend: { display: false }, tooltip: { enabled: false } }
					},
					plugins: [{
						id: 'uptimeText',
						beforeDraw: function (chart) {
							var ctx = chart.ctx, w = chart.width, h = chart.height;
							ctx.save();
							ctx.font = '700 26px sans-serif';
							ctx.fillStyle = '#111827';
							ctx.textAlign = 'center';
							ctx.textBaseline = 'middle';
							ctx.fillText(mrpData.uptime + '%', w / 2, h / 2 - 2);
							ctx.font = '11px sans-serif';
							ctx.fillStyle = '#6b7280';
							ctx.fillText('uptime', w / 2, h / 2 + 18);
							ctx.restore();
						}
					}]
				});
			}

			// Content bar
			var contentEl = document.getElementById('mrpContentChart');
			if (contentEl) {
				new Chart(contentEl, {
					type: 'bar',
					data: {
						labels: mrpData.contentLabels,
						datasets: [{
							label: 'Items created',
							data: mrpData.contentValues,
							backgroundColor: '#10b981',
							borderRadius: 6
						}]
					},
					options: {
						plugins: { legend: { display: false } },
						scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
					}
				});
			}

			// Security bar (only renders metrics that have a value)
			var secEl = document.getElementById('mrpSecurityChart');
			if (secEl) {
				if (mrpData.securityValues && mrpData.securityValues.length) {
					new Chart(secEl, {
						type: 'bar',
						data: {
							labels: mrpData.securityLabels,
							datasets: [{
								label: 'Events',
								data: mrpData.securityValues,
								backgroundColor: mrpData.securityColors,
								borderRadius: 6
							}]
						},
						options: {
							indexAxis: 'y',
							plugins: { legend: { display: false } },
							scales: { x: { beginAtZero: true, ticks: { precision: 0 } } }
						}
					});
				} else {
					var msg = document.createElement('p');
					msg.style.cssText = 'color:#9ca3af;font-style:italic;margin:8px 0;';
					msg.textContent = 'No security activity recorded for this period.';
					secEl.parentNode.replaceChild(msg, secEl);
				}
			}
		}

		/* ---- Media uploader for logo ---- */
		var frame;
		$('#mrp_upload_logo').on('click', function (e) {
			e.preventDefault();
			if (frame) { frame.open(); return; }
			frame = wp.media({
				title: 'Select or upload logo',
				button: { text: 'Use this logo' },
				multiple: false
			});
			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				$('#mrp_logo_url').val(attachment.url);
			});
			frame.open();
		});

	});
})(jQuery);
