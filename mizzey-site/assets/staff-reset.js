/* The staff door's password reset (specs/078 slice 3). WordPress's own forms keep working without this file; with it,
   Send the link and Send a new link answer in place, the new password has Show in words, the live strength and the
   drawn correction, and WordPress's weak-password confirmation still guards a weak one. A password is never written
   into the page as text: Show only changes the field's type. */
(function () {
	'use strict';

	var body = document.body;
	if (!body || !body.classList.contains('mizzey-staff--reset')) {
		return;
	}

	var root = document.documentElement;
	var data = {};
	var staff = {};
	function read() {
		var aside = document.querySelector('.mizzey-staff-aside');
		try {
			var words = document.querySelector('[data-mizzey-reset]');
			data = JSON.parse((words && words.getAttribute('data-mizzey-reset')) || '{}');
			staff = JSON.parse((aside && aside.getAttribute('data-mizzey-staff')) || '{}');
		} catch (e) {
			data = {};
			staff = {};
		}
	}
	read();

	/* Rings are for the keyboard: a tap or a click leaves none; Tab or the arrows bring them back. */
	document.addEventListener('pointerdown', function () {
		root.setAttribute('data-mizzey-input', 'pointer');
	}, true);
	document.addEventListener('keydown', function (event) {
		if (/^(Tab|Arrow|Home|End|PageUp|PageDown)/.test(event.key || '')) {
			root.removeAttribute('data-mizzey-input');
		}
	}, true);

	function alertNode(text, id) {
		var line = document.createElement('p');
		line.className = 'mizzey-staff-correction';
		if (id) {
			line.id = id;
		}
		line.innerHTML = '<span class="mizzey-staff-alert" role="alert"><span class="mizzey-staff-alert__icon" aria-hidden="true"></span><span class="mizzey-staff-alert__text"></span></span>';
		line.querySelector('.mizzey-staff-alert__text').textContent = text;
		return line;
	}

	/* A refusal said in the box above the form, as the server says it. */
	function say(text) {
		var form = document.getElementById('lostpasswordform') || document.getElementById('resetpassform');
		if (!form || !text) {
			return;
		}
		var box = document.getElementById('login_error');
		if (!box) {
			box = document.createElement('div');
			box.id = 'login_error';
			box.className = 'notice notice-error';
			form.parentNode.insertBefore(box, form);
		}
		box.innerHTML = '<span class="mizzey-staff-alert" role="alert"><span class="mizzey-staff-alert__icon" aria-hidden="true"></span><span class="mizzey-staff-alert__text"></span></span>';
		box.querySelector('.mizzey-staff-alert__text').textContent = text;
	}

	function request(url, init) {
		return fetch(url, Object.assign({ credentials: 'same-origin' }, init)).then(function (response) {
			return response.text().then(function (html) {
				return { response: response, html: html };
			});
		});
	}

	/* The next screen of the reset takes this one's place; anything else is a plain page load. */
	function answer(html) {
		var page = new DOMParser().parseFromString(html, 'text/html');
		var theirs = page.getElementById('login');
		var mine = document.getElementById('login');
		var aside = page.querySelector('.mizzey-staff-aside');
		if (!theirs || !mine || !page.body || !page.body.classList.contains('mizzey-staff--reset')) {
			return false;
		}
		mine.replaceWith(document.importNode(theirs, true));
		var old = document.querySelector('.mizzey-staff-aside');
		if (aside && old) {
			old.replaceWith(document.importNode(aside, true));
		}
		body.className = page.body.className;
		if (page.title) {
			document.title = page.title;
		}
		read();
		enhance();
		var focus = document.querySelector('#login .mizzey-staff-head__title');
		if (focus) {
			/* Focus moved by the script, not by the keyboard: no ring. */
			root.setAttribute('data-mizzey-input', 'pointer');
			focus.setAttribute('tabindex', '-1');
			focus.focus({ preventScroll: true });
		}
		return true;
	}

	/* Show and Hide in words for one password field. */
	function showHide(input, button) {
		function paint() {
			var shown = input.getAttribute('type') === 'text';
			var words = shown ? staff.hide : staff.show;
			var label = button.querySelector('.mizzey-staff-toggle-words');
			if (!label) {
				label = document.createElement('span');
				label.className = 'mizzey-staff-toggle-words';
				button.appendChild(label);
			}
			label.textContent = words || '';
			button.setAttribute('aria-label', words || '');
			button.setAttribute('aria-pressed', shown ? 'true' : 'false');
		}
		button.addEventListener('click', function (event) {
			event.preventDefault();
			input.setAttribute('type', input.getAttribute('type') === 'text' ? 'password' : 'text');
			paint();
		});
		input.setAttribute('type', 'password');
		paint();
	}

	/* WordPress's levels, read as the sign-up meter reads them: 0 and 1 weak, 2 fair, 3 good, 4 strong. */
	var LEVELS = ['weak', 'weak', 'fair', 'good', 'strong'];
	var FILLED = { weak: 1, fair: 2, good: 3, strong: 4 };

	function score(value) {
		var meter = window.wp && window.wp.passwordStrength;
		if (!meter || value === '') {
			return -1;
		}
		var disallowed = typeof meter.userInputDisallowedList === 'function' ? meter.userInputDisallowedList() : [];
		return meter.meter(value, disallowed, value);
	}

	function enhance() {
		var lost = document.getElementById('lostpasswordform');
		if (lost && !lost.hasAttribute('data-mizzey-ready')) {
			lost.setAttribute('data-mizzey-ready', '1');
			/* The drawn line says an empty field, in place of the browser's own bubble. */
			lost.noValidate = true;
			var email = document.getElementById('user_login');
			if (email) {
				email.setAttribute('placeholder', 'name@mizzey.com');
				email.setAttribute('autocomplete', 'username');
				email.setAttribute('inputmode', 'email');
			}
		}

		var form = document.getElementById('resetpassform');
		if (!form || form.hasAttribute('data-mizzey-ready')) {
			return;
		}
		form.setAttribute('data-mizzey-ready', '1');
		var pass1 = document.getElementById('pass1');
		var pass2 = document.getElementById('pass2');
		var submit = document.getElementById('wp-submit');
		var weak = form.querySelector('.pw-weak');
		var weakBox = document.getElementById('pw-weak');
		if (!pass1 || !pass2) {
			return;
		}
		/* WordPress's suggested password is not offered: the field starts empty. */
		pass1.removeAttribute('data-pw');
		pass1.value = '';

		var first = form.querySelector('.wp-hide-pw');
		if (first) {
			first.removeAttribute('data-toggle');
			showHide(pass1, first);
		}
		var holder = document.createElement('div');
		holder.className = 'wp-pwd';
		pass2.parentNode.insertBefore(holder, pass2);
		holder.appendChild(pass2);
		pass2.classList.add('password-input');
		var second = document.createElement('button');
		second.type = 'button';
		second.className = 'button wp-hide-pw';
		holder.appendChild(second);
		showHide(pass2, second);

		var meter = null;
		var words = null;
		if (window.wp && window.wp.passwordStrength) {
			meter = document.createElement('div');
			meter.className = 'mizzey-staff-strength';
			meter.innerHTML = '<span class="mizzey-staff-strength__bar" aria-hidden="true"><i class="mizzey-staff-strength__segment"></i><i class="mizzey-staff-strength__segment"></i><i class="mizzey-staff-strength__segment"></i><i class="mizzey-staff-strength__segment"></i></span>'
				+ '<p class="mizzey-staff-strength__words" id="mizzey-staff-strength" aria-live="polite"><b class="mizzey-staff-strength__level"></b> <span class="mizzey-staff-strength__guidance"></span></p>';
			words = meter.querySelector('.mizzey-staff-strength__words');
			meter.querySelector('.mizzey-staff-strength__guidance').textContent = data.guidance || '';
			var wrap = pass1.closest('.wp-pwd');
			wrap.parentNode.insertBefore(meter, wrap.nextSibling);
			form.classList.add('has-meter');
			pass1.setAttribute('aria-describedby', 'mizzey-staff-strength');
		}

		function gate(level) {
			if (!weak || !submit) {
				return;
			}
			var tooWeak = level >= 0 && level < 3;
			weak.classList.toggle('is-needed', tooWeak);
			if (!tooWeak && weakBox) {
				weakBox.checked = false;
			}
			submit.disabled = tooWeak && !(weakBox && weakBox.checked);
		}

		function paint() {
			var level = score(pass1.value);
			if (meter) {
				var name = level >= 0 ? LEVELS[Math.min(level, 4)] : '';
				var filled = name ? FILLED[name] : 0;
				Array.prototype.forEach.call(meter.querySelectorAll('.mizzey-staff-strength__segment'), function (segment, index) {
					segment.classList.toggle('is-on', index < filled);
				});
				var label = name && data.strength ? data.strength[name] + '.' : '';
				meter.querySelector('.mizzey-staff-strength__level').textContent = label;
				meter.setAttribute('data-level', name);
			}
			gate(level);
		}

		function clearCorrection() {
			var line = document.getElementById('mizzey-staff-correction');
			if (line && pass1.value === pass2.value) {
				line.remove();
				pass2.removeAttribute('aria-describedby');
				pass2.removeAttribute('aria-invalid');
			}
		}

		pass1.addEventListener('input', function () {
			paint();
			clearCorrection();
		});
		pass2.addEventListener('input', clearCorrection);
		if (weakBox) {
			weakBox.addEventListener('change', function () {
				paint();
			});
		}
		if (document.getElementById('mizzey-staff-correction')) {
			pass2.setAttribute('aria-describedby', 'mizzey-staff-correction');
			pass2.setAttribute('aria-invalid', 'true');
		}
		paint();
	}

	enhance();

	var busy = false;

	/* Send a new link: the request screen, answered in place. */
	document.addEventListener('click', function (event) {
		var link = event.target && event.target.closest ? event.target.closest('.mizzey-staff-head__action a') : null;
		if (!link || busy || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return;
		}
		event.preventDefault();
		busy = true;
		var href = link.href;
		request(href, { method: 'GET' })
			.then(function (result) {
				busy = false;
				if (result.response.redirected || !answer(result.html)) {
					window.location.assign(href);
					return;
				}
				window.history.replaceState(null, '', href);
			})
			.catch(function () {
				busy = false;
				window.location.assign(href);
			});
	});

	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!form || (form.id !== 'lostpasswordform' && form.id !== 'resetpassform')) {
			return;
		}
		event.preventDefault();
		if (busy) {
			return;
		}
		if (form.id === 'lostpasswordform') {
			var email = document.getElementById('user_login');
			if (email && email.value.trim() === '') {
				say(data.empty);
				email.focus({ preventScroll: true });
				return;
			}
		} else {
			var pass1 = document.getElementById('pass1');
			var pass2 = document.getElementById('pass2');
			var submitButton = document.getElementById('wp-submit');
			if (submitButton && submitButton.disabled) {
				return;
			}
			if (pass1 && pass2 && pass1.value !== pass2.value) {
				var old = document.getElementById('mizzey-staff-correction');
				if (old) {
					old.remove();
				}
				var line = alertNode(data.mismatch || '', 'mizzey-staff-correction');
				var wrap = form.querySelector('.user-pass2-wrap');
				wrap.parentNode.insertBefore(line, wrap.nextSibling);
				pass2.setAttribute('aria-describedby', 'mizzey-staff-correction');
				pass2.setAttribute('aria-invalid', 'true');
				pass2.focus({ preventScroll: true });
				return;
			}
		}
		busy = true;
		body.classList.add('is-busy');
		form.setAttribute('aria-busy', 'true');
		var sent = new FormData(form);
		var submit = event.submitter || form.querySelector('#wp-submit');
		if (submit && submit.name) {
			sent.append(submit.name, submit.value);
		}
		var reset = form.id === 'resetpassform';
		request(form.getAttribute('action') || window.location.href, { method: 'POST', body: new URLSearchParams(sent) })
			.then(function (result) {
				/* A saved password lands on the sign-in form, which is the door's own page. */
				if (reset && result.response.redirected) {
					window.location.assign(result.response.url);
					return;
				}
				busy = false;
				body.classList.remove('is-busy');
				form.removeAttribute('aria-busy');
				if (answer(result.html)) {
					if (result.response.redirected) {
						window.history.replaceState(null, '', result.response.url);
					}
					return;
				}
				if (result.response.redirected) {
					window.location.assign(result.response.url);
					return;
				}
				document.open();
				document.write(result.html);
				document.close();
			})
			.catch(function () {
				/* The network failed: nothing is sent again by itself; the line says so. */
				busy = false;
				body.classList.remove('is-busy');
				form.removeAttribute('aria-busy');
				say(data.offline);
			});
	});
})();
