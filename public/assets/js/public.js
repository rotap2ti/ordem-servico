(function () {
	'use strict';

	var box = document.querySelector('.os-share');
	if (!box) { return; }

	var url = box.getAttribute('data-os-url') || window.location.href;
	var title = box.getAttribute('data-os-title') || document.title;
	var notice = box.querySelector('[data-os-copied]');

	function showCopied() {
		if (!notice) { return; }
		notice.hidden = false;
		window.setTimeout(function () { notice.hidden = true; }, 2500);
	}

	function fallbackCopy() {
		var field = document.createElement('textarea');
		field.value = url;
		field.setAttribute('readonly', '');
		field.style.position = 'fixed';
		field.style.opacity = '0';
		document.body.appendChild(field);
		field.select();
		try { document.execCommand('copy'); showCopied(); } catch (e) { window.prompt('Copie o link:', url); }
		document.body.removeChild(field);
	}

	var copyBtn = box.querySelector('[data-os-copy]');
	if (copyBtn) {
		copyBtn.addEventListener('click', function () {
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(url).then(showCopied, fallbackCopy);
			} else {
				fallbackCopy();
			}
		});
	}

	var nativeBtn = box.querySelector('[data-os-native]');
	if (nativeBtn && navigator.share) {
		nativeBtn.hidden = false;
		nativeBtn.addEventListener('click', function () {
			navigator.share({ title: title, url: url }).catch(function () {});
		});
	}
})();
