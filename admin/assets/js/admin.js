(function () {
	'use strict';

	var i18n = (window.OSAdmin && window.OSAdmin.i18n) || {};

	function toast(message) {
		var el = document.createElement('div');
		el.className = 'os-toast';
		el.textContent = message;
		document.body.appendChild(el);
		window.setTimeout(function () { el.remove(); }, 2200);
	}

	function copyText(text) {
		function fallback() {
			var field = document.createElement('textarea');
			field.value = text;
			field.setAttribute('readonly', '');
			field.style.position = 'fixed';
			field.style.opacity = '0';
			document.body.appendChild(field);
			field.select();
			var ok = false;
			try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
			document.body.removeChild(field);
			if (ok) { toast(i18n.copied || 'Copied'); } else { window.prompt(i18n.copyFail || 'Copy:', text); }
		}
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(function () { toast(i18n.copied || 'Copied'); }, fallback);
		} else {
			fallback();
		}
	}

	/* Copiar link e compartilhamento nativo */
	document.addEventListener('click', function (event) {
		var copy = event.target.closest('[data-os-copy]');
		if (copy) {
			event.preventDefault();
			copyText(copy.getAttribute('data-os-copy'));
			return;
		}

		var nativeBtn = event.target.closest('[data-os-native]');
		if (nativeBtn && navigator.share) {
			event.preventDefault();
			navigator.share({
				title: nativeBtn.getAttribute('data-os-title') || document.title,
				url: nativeBtn.getAttribute('data-os-url')
			}).catch(function () {});
			return;
		}

		/* Menu de compartilhamento */
		var toggle = event.target.closest('.os-share-toggle');
		var openMenus = document.querySelectorAll('.os-share-menu:not([hidden])');
		if (toggle) {
			var menu = toggle.parentNode.querySelector('.os-share-menu');
			var willOpen = menu.hidden;
			Array.prototype.forEach.call(openMenus, function (m) { m.hidden = true; });
			menu.hidden = !willOpen;
			toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
			event.preventDefault();
			return;
		}
		if (!event.target.closest('.os-share-menu')) {
			Array.prototype.forEach.call(openMenus, function (m) { m.hidden = true; });
		}

		/* Confirmações */
		var confirmLink = event.target.closest('[data-os-confirm]');
		if (confirmLink) {
			var key = confirmLink.getAttribute('data-os-confirm');
			var map = { 'delete': i18n.confirmDelete, renew: i18n.confirmRenew, revoke: i18n.confirmRevoke };
			if (map[key] && !window.confirm(map[key])) {
				event.preventDefault();
			}
		}
	});

	if (navigator.share) {
		Array.prototype.forEach.call(document.querySelectorAll('[data-os-native]'), function (b) { b.hidden = false; });
	}

	/* Serviços dinâmicos */
	var list = document.getElementById('os-services');
	var tpl = document.getElementById('os-service-template');
	var addBtn = document.getElementById('os-add-service');

	function refreshRemoveButtons() {
		if (!list) { return; }
		var rows = list.querySelectorAll('.os-service-row');
		Array.prototype.forEach.call(rows, function (row) {
			row.querySelector('.os-remove-service').disabled = rows.length < 2;
		});
		if (addBtn) {
			var max = parseInt(list.getAttribute('data-max'), 10) || 50;
			addBtn.disabled = rows.length >= max;
		}
	}

	if (list && tpl && addBtn) {
		addBtn.addEventListener('click', function () {
			list.appendChild(tpl.content.cloneNode(true));
			var rows = list.querySelectorAll('.os-service-row');
			rows[rows.length - 1].querySelector('textarea').focus();
			refreshRemoveButtons();
		});
		list.addEventListener('click', function (event) {
			var btn = event.target.closest('.os-remove-service');
			if (!btn) { return; }
			var rows = list.querySelectorAll('.os-service-row');
			if (rows.length > 1) {
				btn.closest('.os-service-row').remove();
				refreshRemoveButtons();
			}
		});
		refreshRemoveButtons();

		var form = document.getElementById('os-order-form');
		if (form) {
			form.addEventListener('submit', function (event) {
				var any = Array.prototype.some.call(list.querySelectorAll('textarea'), function (t) { return t.value.trim() !== ''; });
				if (!any) {
					event.preventDefault();
					list.querySelector('textarea').focus();
					toast('Informe ao menos um serviço.');
				}
			});
		}
	}

	/* Seletor de logotipo (biblioteca de mídia) */
	var selectBtn = document.getElementById('os-logo-select');
	if (selectBtn && window.wp && wp.media) {
		var frame;
		var idField = document.getElementById('os-logo-id');
		var preview = document.getElementById('os-logo-preview');
		var removeBtn = document.getElementById('os-logo-remove');

		selectBtn.addEventListener('click', function () {
			if (!frame) {
				frame = wp.media({
					title: i18n.chooseLogo,
					button: { text: i18n.useLogo },
					library: { type: ['image/jpeg', 'image/png', 'image/gif'] },
					multiple: false
				});
				frame.on('select', function () {
					var att = frame.state().get('selection').first().toJSON();
					idField.value = att.id;
					var url = (att.sizes && att.sizes.medium) ? att.sizes.medium.url : att.url;
					preview.innerHTML = '';
					var img = document.createElement('img');
					img.src = url;
					img.alt = '';
					preview.appendChild(img);
					removeBtn.hidden = false;
				});
			}
			frame.open();
		});
		removeBtn.addEventListener('click', function () {
			idField.value = '0';
			preview.innerHTML = '';
			removeBtn.hidden = true;
		});
	}
})();
