/**
 * وردپرس‌پزشک — اسکریپت مدیریتی (Vanilla JS، بدون وابستگی/CDN)
 * مسئول: اسکن مرحله‌ای با پیشرفت واقعی، لغو امن، فرم مثبت کاذب، wizard.
 */
(function () {
	'use strict';

	var data = window.wpdtData || {};
	var i18n = data.i18n || {};
	var restBase = data.restUrl || '';
	var nonce = data.nonce || '';

	function api(path, options) {
		options = options || {};
		options.headers = Object.assign({
			'Content-Type': 'application/json',
			'X-WP-Nonce': nonce
		}, options.headers || {});
		if (options.body && 'object' === typeof options.body) {
			options.body = JSON.stringify(options.body);
		}
		options.credentials = 'same-origin';
		return window.fetch(restBase + path, options)
			.then(function (res) {
				if (403 === res.status || 401 === res.status) {
					throw new Error('forbidden');
				}
				return res.json().catch(function () { return {}; });
			});
	}

	/* ---------- صفحهٔ اسکن ---------- */
	var scanForm = document.getElementById('wpdt-scan-form');
	if (scanForm) {
		var startBtn = document.getElementById('wpdt-start');
		var cancelBtn = document.getElementById('wpdt-cancel');
		var progressCard = document.getElementById('wpdt-progress-card');
		var progressBar = documentCard();
		var progressText = document.querySelector('.wpdt-progress-text');
		var logList = document.getElementById('wpdt-scan-log');
		var resultCard = document.getElementById('wpdt-scan-result');
		var resultText = document.getElementById('wpdt-result-text');
		var scanId = 0;
		var cancelled = false;

		function documentCard() {
			var el = document.querySelector('.wpdt-progress-bar');
			return el || document.createElement('div');
		}

		function log(msg, cls) {
			if (!logList) { return; }
			var li = document.createElement('li');
			li.textContent = msg;
			if (cls) { li.className = cls; }
			logList.appendChild(li);
			logList.scrollTop = logList.scrollHeight;
		}

		function setProgress(pct, text) {
			if (progressBar) { progressBar.style.width = pct + '%'; }
			var track = document.querySelector('.wpdt-progress');
			if (track) { track.setAttribute('aria-valuenow', String(pct)); }
			if (progressText && text) { progressText.textContent = text; }
		}

		function runSteps() {
			// حلقهٔ مرحله‌ای: هر گام یک درخواست کوتاه — مطابق مدل اجرای سرور.
			function step() {
				if (cancelled) { return; }
				api('scans/' + scanId + '/step', { method: 'POST' })
					.then(function (res) {
						if (res && res.message_fa) { log(res.message_fa, 'ok'); }
						if (res && 'number' === typeof res.progress) { setProgress(res.progress, 'در حال اجرا… ' + res.progress + '٪'); }
						if (res && res.done) {
							setProgress(100, 'پایان یافت.');
							if (cancelBtn) { cancelBtn.hidden = true; }
							if (resultCard) {
								resultCard.hidden = false;
								var msg = 'اسکن ' + (res.status === 'completed' ? 'کامل شد' : 'پایان یافت') + '.';
								if ('number' === typeof res.findings_count) {
									msg += ' تعداد یافته‌ها: ' + res.findings_count + '.';
								}
								if (resultText) { resultText.textContent = msg; }
							}
							if (startBtn) { startBtn.disabled = false; }
							return;
						}
						// ادامهٔ گام بعدی با تأخیر کوتاه برای مرورگر.
						window.setTimeout(step, 350);
					})
					.catch(function () {
						log('خطا در اجرای گام؛ دوباره تلاش می‌شود…', 'err');
						window.setTimeout(step, 1500);
					});
				}
				step();
			}

		if (startBtn) {
			startBtn.addEventListener('click', function (e) {
				e.preventDefault();
				var collectors = [];
				var boxes = scanForm.querySelectorAll('input[name="wpdt-collector"]:checked');
				boxes.forEach(function (b) { collectors.push(b.value); });
				if (0 === collectors.length) {
					window.alert('حداقل یک بخش را انتخاب کنید.');
					return;
				}
				var optLog = document.getElementById('wpdt-opt-log');
				var optSample = document.getElementById('wpdt-opt-sample');
				var payload = {
					collectors: collectors,
					with_log_analysis: !!(optLog && optLog.checked),
					with_query_sampling: !!(optSample && optSample.checked)
					};
				startBtn.disabled = true;
				cancelled = false;
				if (logList) { logList.innerHTML = ''; }
				if (progressCard) { progressCard.hidden = false; }
				if (resultCard) { resultCard.hidden = true; }
				setProgress(0, i18n.starting || 'در حال شروع…');
				api('scans', { method: 'POST', body: payload })
					.then(function (res) {
						if (res && res.ok && res.scan_id) {
							scanId = res.scan_id;
							if (cancelBtn) { cancelBtn.hidden = false; }
							(res.warnings || []).forEach(function (w) { log(w, 'err'); });
							log('اسکن آغاز شد (شناسه: ' + scanId + ')', 'ok');
							runSteps();
						} else {
							setProgress(0, res && res.message_fa ? res.message_fa : (i18n.failed || 'شروع ناموفق بود.'));
							startBtn.disabled = false;
						}
					})
					.catch(function () {
						setProgress(0, i18n.networkError || 'خطای شبکه.');
						startBtn.disabled = false;
					});
			});
		}

		if (cancelBtn) {
			cancelBtn.addEventListener('click', function () {
				if (0 === scanId) { return; }
				if (!window.confirm(i18n.confirmCancel || 'لغو شود؟')) { return; }
				cancelled = true;
				api('scans/' + scanId + '/cancel', { method: 'POST' })
					.then(function (res) {
							if (res && res.message_fa) { log(res.message_fa, 'err'); }
							setProgress(0, i18n.cancelled || 'اسکن لغو شد.');
							if (cancelBtn) { cancelBtn.hidden = true; }
							if (startBtn) { startBtn.disabled = false; }
						});
				});
		}
	}

	/* ---------- فرم مثبت کاذب ---------- */
	document.querySelectorAll('.wpdt-fp-form').forEach(function (form) {
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var msg = form.querySelector('.wpdt-fp-msg');
			var textarea = form.querySelector('textarea');
			if (!textarea || '' === textarea.value.trim()) {
				if (msg) { msg.textContent = 'دلیل را بنویسید.'; }
				return;
			}
			// یافته از فهرست صفحه: شناسه ردیف دیتابیسی در data-finding-id قرار می‌گیرد (در قالب).
			var findingId = parseInt(form.getAttribute('data-finding-id') || '0', 10);
			if (0 === findingId) {
				if (msg) { msg.textContent = 'شناسهٔ یافته در دسترس نیست؛ از فهرست یافته‌ها با نگه‌داشتن کلید Ctrl صفحه را تازه‌سازی کنید.'; }
				return;
			}
			api('findings/' + findingId + '/suppress', {
				method: 'POST',
				body: { reason: textarea.value.trim() }
			}).then(function (res) {
				if (msg) { msg.textContent = res && res.message_fa ? res.message_fa : 'ثبت شد.'; }
				window.setTimeout(function () { window.location.reload(); }, 800);
			}).catch(function () {
				if (msg) { msg.textContent = 'ثبت ناموفق بود؛ دوباره تلاش کنید.'; }
			});
		});
	});

	/* ---------- wizard ---------- */
	var dismissBtn = document.getElementById('wpdt-dismiss-wizard');
	if (dismissBtn) {
		dismissBtn.addEventListener('click', function () {
			api('settings', {
				method: 'POST',
				body: { wizard_dismissed: true }
			}).catch(function () { /* بی‌اثر در خطا */ });
			var wizard = document.querySelector('.wpdt-wizard');
			if (wizard) { wizard.remove(); }
		});
	}

	/* ---------- افزودن مسیر allowlist ---------- */
	var addPathBtn = document.getElementById('wpdt-add-path');
	if (addPathBtn) {
		addPathBtn.addEventListener('click', function () {
			var container = document.getElementById('wpdt-allowlist');
			if (!container) { return; }
			var input = document.createElement('input');
			input.type = 'text';
			input.dir = 'ltr';
			input.name = 'log_allowlist[]';
			input.className = 'wpdt-allowlist-input';
			input.placeholder = '/home/username/logs/error_log';
			container.insertBefore(input, addPathBtn);
			input.focus();
		});
	}
})();
