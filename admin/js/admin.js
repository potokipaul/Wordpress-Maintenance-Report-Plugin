/* Maintenance Report: admin screens */
(function ($) {
	'use strict';

	$(function () {

		/* Dashboard: show the chosen month straight away */
		$('.mrp-period').on('change', function () {
			this.form.submit();
		});

		/* Anything that needs a yes/no first */
		$('.mrp-wrap').on('click', '[data-mrp-confirm]', function () {
			return window.confirm(this.getAttribute('data-mrp-confirm'));
		});

		/* Log and downtime lists: select all + delete selected */
		$('.mrp-bulk-form').each(function () {
			var $form = $(this);
			var $all = $form.find('.mrp-select-all');
			var $boxes = $form.find('tbody input[type="checkbox"]');
			var $button = $form.find('.mrp-bulk-delete');

			var refresh = function () {
				var count = $boxes.filter(':checked').length;
				$button.prop('disabled', !count).text('Delete all selected' + (count ? ' (' + count + ')' : ''));
				$all.prop({
					checked: count === $boxes.length,
					indeterminate: count > 0 && count < $boxes.length
				});
			};

			$all.on('change', function () {
				$boxes.prop('checked', this.checked);
				refresh();
			});
			$boxes.on('change', refresh);
			$form.on('submit', function () {
				var count = $boxes.filter(':checked').length;
				return window.confirm('Delete ' + count + ' ' + $form.data(count === 1 ? 'one' : 'many') + '? This cannot be undone.');
			});
			refresh();
		});

		/* Settings: media uploader for the logo */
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
