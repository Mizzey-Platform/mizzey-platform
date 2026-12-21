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

	/* Signed in 1 to 3, then on to where WordPress sent the staff member. */
	function play(name, next, welcome) {
		var card = document.querySelector('.mizzey-staff-card__name');
		var avatar = document.querySelector('.mizzey-staff-card__avatar');
		var words = document.querySelector('.mizzey-staff-reader__words');
		var still = reduced();
		if (card) {
			card.textContent = name;
		}
		if (avatar) {
			avatar.textContent = initials(name);
		}
		/* The door's arrival gives way to the welcome. */
		root.classList.remove('mizzey-staff-arriving');
		root.classList.add('mizzey-staff-welcome');
		window.setTimeout(function () {
			root.classList.add('mizzey-staff-welcome-on');
			if (words && welcome) {
				words.textContent = welcome;
			}
		}, still ? 0 : 250);
		window.setTimeout(function () {
			window.location.assign(next);
		}, still ? 0 : 900);
	}

	/* True when the answer is a sign-in (it landed on the form's destination): the welcome plays, or with no name
	   the page moves straight on. False for anything else, which stays the caller's to handle. */
	function signedIn(response, html, target, welcome) {
		if (!response.redirected || target === '' || response.url.split('#')[0] !== target) {
			return false;
		}
		var page = new DOMParser().parseFromString(html, 'text/html');
		var name = page.querySelector('#wp-admin-bar-my-account .display-name');
		var text = name ? name.textContent.trim() : '';
		if (text !== '') {
			play(text, response.url, welcome);
		} else {
			window.location.assign(response.url);
		}
		return true;
	}

	window.mizzeyStaffWelcome = { destination: destination, signedIn: signedIn };
}());
