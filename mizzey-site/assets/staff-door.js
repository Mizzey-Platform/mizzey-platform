/* The staff door (specs/078 slice 1). WordPress's own form keeps working without this file; with it, a press is
   answered in place: one request per press, the password is never sent again, a refusal swaps the notice and the
   keycard, a sign-in plays the Signed in welcome (staff-welcome.js) and moves on, and a shopper at the door is told
   and taken to their account. */
(function () {
	'use strict';

	var form = document.getElementById('loginform');
	var aside = document.querySelector('.mizzey-staff-aside');
	/* WP 2FA's challenge has its own script (slice 2). */
	if (!form || !aside || !window.fetch || !window.DOMParser || document.body.classList.contains('mizzey-staff--challenge')) {
		return;
	}

	var data = {};
	try {
		data = JSON.parse(aside.getAttribute('data-mizzey-staff') || '{}');
	} catch (e) {
		data = {};
	}

	var email = document.getElementById('user_login');
	var password = document.getElementById('user_pass');
	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var timer = 0;

	/* The keycard comes in once, from the top end. */
	if (!reduced) {
		document.documentElement.classList.add('mizzey-staff-arriving');
	}

	/* Rings are for the keyboard: a tap or a click on a field leaves none, and typing into it keeps none;
	   moving with Tab or the arrows brings them back. */
	var root = document.documentElement;
	document.addEventListener('pointerdown', function () {
		root.setAttribute('data-mizzey-input', 'pointer');
	}, true);
	document.addEventListener('keydown', function (event) {
		if (/^(Tab|Arrow|Home|End|PageUp|PageDown)/.test(event.key || '')) {
			root.removeAttribute('data-mizzey-input');
		}
	}, true);

	if (email && data.placeholder) {
		email.setAttribute('placeholder', data.placeholder);
		email.setAttribute('autocomplete', 'username');
	}

	function initials(typed) {
		var name = String(typed || '').split('@')[0];
		var parts = name.split(/[._\-+\s]+/).filter(function (part) { return part !== ''; });
		return parts.slice(0, 2).map(function (part) { return part.charAt(0).toUpperCase(); }).join('');
	}

	function paintCard() {
		var card = document.querySelector('.mizzey-staff-card');
		if (!card || !email) {
			return;
		}
		var letters = initials(email.value);
		card.querySelector('.mizzey-staff-card__avatar').textContent = letters;
		card.querySelector('.mizzey-staff-card__name').textContent = letters ? data.member : data.nobody;
		card.classList.toggle('is-named', letters !== '');
	}

	if (email) {
		email.addEventListener('input', paintCard);
	}

	/* Show and Hide in words, in place of WordPress's eye. */
	var toggle = form.querySelector('.wp-hide-pw');
	function wordToggle() {
		if (!toggle || !password) {
			return;
		}
		var shown = password.getAttribute('type') === 'text';
		var words = shown ? data.hide : data.show;
		var label = toggle.querySelector('.text, .mizzey-staff-toggle-words');
		if (!label) {
			label = document.createElement('span');
			label.className = 'mizzey-staff-toggle-words';
			toggle.appendChild(label);
		}
		label.textContent = words;
		toggle.setAttribute('aria-label', words);
	}
	if (toggle) {
		toggle.addEventListener('click', function () {
			window.setTimeout(wordToggle, 0);
		});
		wordToggle();
	}

	/* Which notice the two fields are described by, as wp-login sets it: the one standing now, or none. */
	function describe() {
		var box = document.getElementById('login_error') || document.getElementById('login-message');
		[email, password].forEach(function (field) {
			if (!field) {
				return;
			}
			if (box) {
				field.setAttribute('aria-describedby', box.id);
			} else {
				field.removeAttribute('aria-describedby');
			}
		});
	}

	/* One notice in WordPress's own box, in place of whatever stood there. */
	function place(state, words, role) {
		var old = document.getElementById('login_error') || document.getElementById('login-message');
		var wrap = document.createElement('div');
		wrap.id = 'login_error';
		wrap.className = 'notice notice-error';
		var box = document.createElement('div');
		box.className = 'mizzey-staff-notice mizzey-staff-notice--' + state;
		box.setAttribute('role', role);
		var icon = document.createElement('span');
		icon.className = 'mizzey-staff-notice__icon';
		icon.setAttribute('aria-hidden', 'true');
		var text = document.createElement('p');
		text.className = 'mizzey-staff-notice__text';
		text.textContent = words;
		box.appendChild(icon);
		box.appendChild(text);
		wrap.appendChild(box);
		var intro = document.querySelector('.mizzey-staff-head__intro');
		if (intro) {
			intro.remove();
		}
		if (old) {
			old.replaceWith(wrap);
		} else {
			var head = document.querySelector('.mizzey-staff-head');
			if (head) {
				head.after(wrap);
			}
		}
		describe();
	}

	/* While signing in is paused the words count down from this page's own clock (the server sends the seconds left);
	   under a minute they say so, and at the end the notice goes and the form wakes. The server still decides. */
	var started = Date.now();
	function wake() {
		var box = document.getElementById('login_error');
		if (box) {
			box.remove();
		}
		document.body.classList.remove('mizzey-staff--locked');
		var reader = document.querySelector('.mizzey-staff-reader');
		if (reader) {
			reader.classList.remove('is-locked');
			reader.querySelector('.mizzey-staff-reader__words').textContent = data.ready || '';
		}
		var head = document.querySelector('.mizzey-staff-head');
		if (head && data.intro && !head.querySelector('.mizzey-staff-head__intro')) {
			var intro = document.createElement('p');
			intro.className = 'mizzey-staff-head__intro';
			intro.textContent = data.intro;
			head.appendChild(intro);
		}
		describe();
	}
	function countDown() {
		window.clearTimeout(timer);
		var wait = Number(data.wait || 0);
		if (!wait || !data.minutes || !document.body.classList.contains('mizzey-staff--locked')) {
			return;
		}
		var left = wait - Math.floor((Date.now() - started) / 1000);
		if (left <= 0) {
			wake();
			return;
		}
		var words = data.minutes[left < 60 ? 0 : Math.ceil(left / 60)];
		if (words) {
			var notice = document.querySelector('.mizzey-staff-notice--locked .mizzey-staff-notice__text');
			var reader = document.querySelector('.mizzey-staff-reader__words');
			if (notice && notice.textContent !== words[0]) {
				notice.textContent = words[0];
			}
			if (reader && reader.textContent !== words[1]) {
				reader.textContent = words[1];
			}
		}
		timer = window.setTimeout(countDown, 1000);
	}
	countDown();

	/* A session that ended keeps its email (the server read it from this browser's own signed cookie). */
	if (email && data.keep && !email.value) {
		email.value = data.keep;
		paintCard();
	}

	function swap(selector, from) {
		var mine = document.querySelector(selector);
		var theirs = from.querySelector(selector);
		if (mine && theirs) {
			mine.replaceWith(document.importNode(theirs, true));
		} else if (mine) {
			mine.remove();
		} else if (theirs) {
			var head = document.querySelector('.mizzey-staff-head');
			if (head) {
				head.after(document.importNode(theirs, true));
			}
		}
	}

	function answer(html) {
		var page = new DOMParser().parseFromString(html, 'text/html');
		if (!page.getElementById('loginform') || !page.querySelector('.mizzey-staff-notice')) {
			return false;
		}
		swap('.mizzey-staff-head', page);
		swap('#login_error', page);
		swap('#login-message', page);
		var theirs = page.querySelector('.mizzey-staff-aside');
		if (theirs) {
			var fresh = document.importNode(theirs, true);
			aside.replaceWith(fresh);
			aside = fresh;
			try {
				data = JSON.parse(aside.getAttribute('data-mizzey-staff') || '{}');
			} catch (e) {
				data = {};
			}
		}
		document.body.className = page.body.className;
		if (password) {
			password.value = '';
		}
		describe();
		paintCard();
		started = Date.now();
		countDown();
		var notice = document.querySelector('.mizzey-staff-notice');
		if (notice && password) {
			password.focus({ preventScroll: true });
		}
		return true;
	}

	/* A shopper at the staff door: told where they are going, the form emptied and the card back to "Your name". */
	function showEntrance() {
		place('entrance', data.entrance, 'status');
		if (email) {
			email.value = '';
		}
		if (password) {
			password.value = '';
		}
		paintCard();
	}

	/* One dot of the i-dot loader (the theme's components.php loader()). */
	function dot() {
		var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		svg.setAttribute('class', 'mizzey-loader__dot');
		svg.setAttribute('viewBox', '680 406.75 73.5 63.25');
		svg.setAttribute('fill', 'currentColor');
		svg.setAttribute('focusable', 'false');
		svg.setAttribute('aria-hidden', 'true');
		var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
		path.setAttribute('d', 'M692.62,406.81h48.33c8.47,0,14.5,8.22,11.96,16.3l-11.92,38c-1.64,5.23-6.49,8.79-11.97,8.79h-24.75c-5.52,0-10.38-3.6-12-8.87l-11.65-38C678.15,414.97,684.18,406.81,692.62,406.81Z');
		svg.appendChild(path);
		return svg;
	}

	/* Sign in while the server answers: the shopper sign-in's busy button (the board draws no waiting state for the
	   staff door). The loader lies over WordPress's input button and is named by the busy word. */
	var button = document.getElementById('wp-submit');
	var loader = null;
	function waiting() {
		form.setAttribute('aria-busy', 'true');
		if (!button || loader || !button.parentNode) {
			return;
		}
		loader = document.createElement('span');
		loader.className = 'mizzey-loader';
		loader.setAttribute('role', 'img');
		loader.setAttribute('aria-label', data.busy || button.value);
		loader.appendChild(dot());
		loader.appendChild(dot());
		loader.appendChild(dot());
		button.setAttribute('aria-busy', 'true');
		button.parentNode.appendChild(loader);
	}

	var busy = false;
	function ready() {
		busy = false;
		form.removeAttribute('aria-busy');
		if (button) {
			button.removeAttribute('aria-busy');
		}
		if (loader) {
			loader.remove();
			loader = null;
		}
	}

	/* Back to this page from the next one (the back button): the button is ready again. */
	window.addEventListener('pageshow', function (event) {
		if (event.persisted) {
			ready();
		}
	});

	form.addEventListener('submit', function (event) {
		event.preventDefault();
		if (busy) {
			return;
		}
		busy = true;
		waiting();
		var body = new FormData(form);
		var shared = window.mizzeyStaffWelcome;
		var target = shared ? shared.destination(form, data.admin) : '';
		fetch(form.action, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (response) {
				if (response.redirected && data.account && response.url.indexOf(data.account) === 0) {
					showEntrance();
					window.location.assign(response.url);
					return null;
				}
				return response.text().then(function (html) {
					return { response: response, html: html };
				});
			})
			.then(function (result) {
				if (result === null) {
					return false;
				}
				/* Signed in: the welcome, then on (the button stays busy until the page moves). */
				if (shared && shared.signedIn(result.response, result.html, target, data.welcome)) {
					return true;
				}
				if (result.response.redirected) {
					window.location.assign(result.response.url);
					return true;
				}
				if (!answer(result.html)) {
					document.open();
					document.write(result.html);
					document.close();
				}
				return false;
			})
			.catch(function () {
				/* The network failed: nothing is sent again by itself; the next press asks once more. */
				return false;
			})
			.then(function (leaving) {
				if (!leaving) {
					ready();
				}
			});
	});
}());
