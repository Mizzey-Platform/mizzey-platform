/* The Signed in welcome (specs/078, FR-009), shared by the staff door (a password-only sign-in) and WP 2FA's
   challenge: the keycard straightens and drops, swipes and lights the reader, then says Welcome in, and the page
   moves on. It plays only when WordPress's answer landed where the form asked to go, and the staff member's name is
   read from that signed-in page; with no name the page simply moves on. No animation decides a result. */
(function () {
	'use strict';

	var root = document.documentElement;

	function reduced() {
		return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
	}

	function initials(name) {
		return name.split(/\s+/).filter(function (part) { return part !== ''; }).slice(0, 2)
			.map(function (part) { return part.charAt(0).toUpperCase(); }).join('');
	}

	/* Where the form asked WordPress to go: its redirect_to, or the address WordPress uses when that is empty. */
	function destination(form, fallback) {
		var field = form.querySelector('input[name="redirect_to"]');
		var value = field && field.value !== '' ? field.value : (fallback || '');
		if (value === '') {
			return '';
		}
		try {
			return new URL(value, window.location.href).href.split('#')[0];
		} catch (e) {
			return '';
		}
	}

	/* The lit dot's ring (--mizzey-elevation-staff-reader-on, 6 px): the light comes on only once the swiping card has
	   cleared the dot and its ring (the board's Signed in 2 frame), within the 250 to 500 ms frame. */
	var RING = 6;
	function cleared() {
		var card = document.querySelector('.mizzey-staff-card');
		var dot = document.querySelector('.mizzey-staff-reader__dot');
		if (!card || !dot) {
			return true;
		}
		var c = card.getBoundingClientRect();
		var d = dot.getBoundingClientRect();
		return c.left >= d.right + RING || c.right <= d.left - RING;
	}

	/* Signed in 1 to 3, then on to where WordPress sent the staff member. */
	function play(name, next, welcome) {
		var card = document.querySelector('.mizzey-staff-card__name');
		var avatar = document.querySelector('.mizzey-staff-card__avatar');
		var words = document.querySelector('.mizzey-staff-reader__words');
		var still = reduced();
		var lit = false;
		if (card) {
			card.textContent = name;
		}
		if (avatar) {
			avatar.textContent = initials(name);
		}
		function light() {
			if (lit) {
				return;
			}
			lit = true;
			root.classList.add('mizzey-staff-welcome-on');
			if (words && welcome) {
				words.textContent = welcome;
			}
		}
		function watch() {
			if (lit) {
				return;
			}
			if (cleared()) {
				light();
				return;
			}
			window.requestAnimationFrame(watch);
		}
		/* The door's arrival gives way to the welcome. */
		root.classList.remove('mizzey-staff-arriving');
		root.classList.add('mizzey-staff-welcome');
		if (still) {
			light();
		} else {
			window.setTimeout(watch, 250);
			window.setTimeout(light, 500);
		}
		window.setTimeout(function () {
			window.location.assign(next);
		}, still ? 0 : 900);
	}

	/* True when the answer is a sign-in (it landed on the form's destination): the welcome plays, or with no name
	   the page moves straight on, once `settle` lets it (the busy button's hold). False for anything else, which stays
	   the caller's to handle. */
	function signedIn(response, html, target, welcome, settle) {
		if (!response.redirected || target === '' || response.url.split('#')[0] !== target) {
			return false;
		}
		var page = new DOMParser().parseFromString(html, 'text/html');
		var name = page.querySelector('#wp-admin-bar-my-account .display-name');
		var text = name ? name.textContent.trim() : '';
		(settle || now)(function () {
			if (text !== '') {
				play(text, response.url, welcome);
			} else {
				window.location.assign(response.url);
			}
		});
		return true;
	}

	function now(then) {
		if (then) {
			then();
		}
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

	/* The press, as C1-Components "Honest feedback" draws it, on Sign in and on the challenge's Confirm: at once the
	   button is disabled (aria-disabled, so WordPress's input keeps its focus and its place in the form data; the CSS
	   takes its pointer and keeps its look and width); after 400 ms the label gives way to the loader and the busy
	   word, and once shown that stays at least 500 ms. An answer before 400 ms shows no loader at all.
	   settle(then): then runs once the hold allows (the button stays disabled, the page is moving on).
	   release(then): the button returns, then `then` (a refusal's notice). reset(): back at once (the back button). */
	var SHOW = 400;
	var HOLD = 500;
	function press(button, word) {
		var loader = null;
		var shown = 0;
		var timer = 0;
		if (!button) {
			return { settle: now, release: now, reset: now };
		}
		button.setAttribute('aria-disabled', 'true');
		timer = window.setTimeout(function () {
			timer = 0;
			if (!button.parentNode) {
				return;
			}
			loader = document.createElement('span');
			loader.className = 'mizzey-loader';
			loader.setAttribute('role', 'status');
			var dots = document.createElement('span');
			dots.className = 'mizzey-loader__dots';
			dots.appendChild(dot());
			dots.appendChild(dot());
			dots.appendChild(dot());
			var label = document.createElement('span');
			label.className = 'mizzey-loader__word';
			label.textContent = word || button.value;
			loader.appendChild(dots);
			loader.appendChild(label);
			button.setAttribute('aria-busy', 'true');
			button.parentNode.appendChild(loader);
			shown = Date.now();
		}, SHOW);
		function reset() {
			if (timer) {
				window.clearTimeout(timer);
				timer = 0;
			}
			button.removeAttribute('aria-disabled');
			button.removeAttribute('aria-busy');
			if (loader) {
				loader.remove();
				loader = null;
			}
		}
		function settle(then) {
			if (timer) {
				window.clearTimeout(timer);
				timer = 0;
			}
			var wait = loader ? Math.max(0, shown + HOLD - Date.now()) : 0;
			if (wait > 0) {
				window.setTimeout(function () {
					now(then);
				}, wait);
			} else {
				now(then);
			}
		}
		function release(then) {
			settle(function () {
				reset();
				now(then);
			});
		}
		return { settle: settle, release: release, reset: reset };
	}

	window.mizzeyStaffWelcome = { destination: destination, signedIn: signedIn, press: press };
}());
