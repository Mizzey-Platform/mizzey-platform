/* The staff door (specs/078 slice 1). WordPress's own form keeps working without this file; with it, a press is
   answered in place: one request per press, the password is never sent again, a refusal swaps the notice and the
   keycard, a sign-in moves on, and a shopper at the door is told and taken to their account. */
(function () {
	'use strict';

	var form = document.getElementById('loginform');
	var aside = document.querySelector('.mizzey-staff-aside');
	if (!form || !aside || !window.fetch || !window.DOMParser) {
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

	/* Rings are for the keyboard: a tap or a click on a field leaves none, a key brings them back. */
	var root = document.documentElement;
	document.addEventListener('pointerdown', function () {
		root.setAttribute('data-mizzey-input', 'pointer');
	}, true);
	document.addEventListener('keydown', function () {
		root.removeAttribute('data-mizzey-input');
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

	/* While signing in is paused, the words count down by the minute; the server still decides every press. */
	function countDown() {
		window.clearTimeout(timer);
		var until = Number(data.until || 0);
		if (!until || !data.minutes) {
			return;
		}
		var left = Math.max(0, Math.ceil((until * 1000 - Date.now()) / 60000));
		var words = data.minutes[left] || data.minutes[String(left)];
		if (words) {
			var notice = document.querySelector('.mizzey-staff-notice--locked .mizzey-staff-notice__text');
			var reader = document.querySelector('.mizzey-staff-reader__words');
			if (notice) {
				notice.textContent = words[0];
			}
			if (reader) {
				reader.textContent = words[1];
			}
		}
		if (left > 0) {
			timer = window.setTimeout(countDown, ((until * 1000 - Date.now()) % 60000) || 60000);
		}
	}
	countDown();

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
		paintCard();
		countDown();
		var notice = document.querySelector('.mizzey-staff-notice');
		if (notice && password) {
			password.focus({ preventScroll: true });
		}
		return true;
	}

	function showEntrance() {
		var old = document.querySelector('.mizzey-staff-notice');
		var box = document.createElement('div');
		box.className = 'mizzey-staff-notice mizzey-staff-notice--entrance';
		box.setAttribute('role', 'status');
		var text = document.createElement('p');
		text.className = 'mizzey-staff-notice__text';
		text.textContent = data.entrance;
		box.appendChild(text);
		if (old) {
			old.replaceWith(box);
		} else {
			var head = document.querySelector('.mizzey-staff-head');
			if (head) {
				head.after(box);
			}
		}
	}

	var busy = false;
	form.addEventListener('submit', function (event) {
		event.preventDefault();
		if (busy) {
			return;
		}
		busy = true;
		form.setAttribute('aria-busy', 'true');
		var body = new FormData(form);
		fetch(form.action, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (response) {
				if (response.redirected && data.account && response.url.indexOf(data.account) === 0) {
					showEntrance();
					window.location.assign(response.url);
					return null;
				}
				if (response.redirected) {
					window.location.assign(response.url);
					return null;
				}
				return response.text();
			})
			.then(function (html) {
				if (html === null) {
					return;
				}
				if (!answer(html)) {
					document.open();
					document.write(html);
					document.close();
				}
			})
			.catch(function () {
				/* The network failed: nothing is sent again by itself; the next press asks once more. */
			})
			.then(function () {
				busy = false;
				form.removeAttribute('aria-busy');
			});
	});
}());
