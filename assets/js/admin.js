(function ($) {
	'use strict';

	$(function () {
		function switchTab(tabId) {
			$('.maigl-tab').removeClass('is-active');
			$('.maigl-tab[data-tab="' + tabId + '"]').addClass('is-active');
			$('.maigl-tab-panel').removeClass('is-active');
			$('#maigl-panel-' + tabId).addClass('is-active');
		}

		$('.maigl-tab, .maigl-tab-trigger').on('click', function (e) {
			e.preventDefault();
			var tabId = $(this).data('tab');
			if (tabId) {
				switchTab(tabId);
			}
		});

		function showNotice($el, msg, ok) {
			$el.removeClass('is-success is-error').addClass(ok ? 'is-success' : 'is-error').text(msg).fadeIn(150);
		}

		$('#maigl-regen-llms-btn').on('click', function () {
			var $btn = $(this);
			$btn.prop('disabled', true);
			$.post(maiglAdmin.ajaxUrl, {
				action: 'maigl_regenerate_llms',
				nonce: maiglAdmin.nonce
			}).done(function (res) {
				if (res.success && res.data) {
					$('#maigl-llms-preview').text(res.data.content);
					showNotice($('#maigl-llms-notice'), res.data.message, true);
				} else {
					showNotice($('#maigl-llms-notice'), maiglAdmin.i18n.error, false);
				}
			}).always(function () {
				$btn.prop('disabled', false);
			});
		});

		$('#maigl-validate-llms-btn').on('click', function () {
			var $btn = $(this);
			$btn.prop('disabled', true);
			$.post(maiglAdmin.ajaxUrl, {
				action: 'maigl_validate_llms',
				nonce: maiglAdmin.nonce
			}).done(function (res) {
				showNotice($('#maigl-llms-notice'), (res.data && res.data.message) ? res.data.message : maiglAdmin.i18n.error, !!res.success);
			}).always(function () {
				$btn.prop('disabled', false);
			});
		});

		$('.maigl-preset-btn').on('click', function () {
			var preset = $(this).data('preset');
			$('.maigl-bot-select').each(function () {
				var group = $(this).data('bot-group');
				if (preset === 'block_all') {
					$(this).val('disallow');
				} else if (preset === 'allow_all') {
					$(this).val('allow');
				} else if (preset === 'geo') {
					$(this).val(group === 'search' ? 'allow' : 'disallow');
				}
			});
			$('#maigl-preset-notice').fadeIn(150);
		});

		$('#maigl-sim-btn').on('click', function () {
			var $btn = $(this);
			$btn.prop('disabled', true);
			$.post(maiglAdmin.ajaxUrl, {
				action: 'maigl_simulate_bot',
				nonce: maiglAdmin.nonce,
				bot: $('#maigl-sim-bot').val(),
				path: $('#maigl-sim-path').val()
			}).done(function (res) {
				if (res.success && res.data) {
					showNotice($('#maigl-sim-result'), res.data.message, !!res.data.allowed);
				} else {
					showNotice($('#maigl-sim-result'), maiglAdmin.i18n.error, false);
				}
			}).always(function () {
				$btn.prop('disabled', false);
			});
		});
	});
})(jQuery);
