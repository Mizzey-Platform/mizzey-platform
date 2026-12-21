/* The staff door's second step (specs/078 slice 2). WP 2FA's own form keeps working without this file: its nonce,
   its fields and its checks stay its own. With it, the 6-digit code is drawn as six boxes, a press is answered in
   place (one request per press), a refused code keeps its digits and shows the drawn line under the field, and a
   real sign-in plays the Signed in welcome before the page moves on. The staff member's name is printed only from
   the page WordPress returns after both steps passed; without it the page simply moves on. */
(function () {
	'use strict';

	var body = document.body;
	if (!body || !body.classList.contains('mizzey-staff--challenge') || !window.fetch || !window.DOMParser) {
		return;
	}

	var root = document.documentElement;
	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var data = {};
	var aside = document.querySelector('.mizzey-staff-aside');
	try {
		data = JSON.parse((aside && aside.getAttribute('data-mizzey-staff')) || '{}');
	} catch (e) {
		data = {};
	}

	/* Rings are for the keyboard: a tap leaves none; Tab or the arrows bring them back. */
	document.addEventListener('pointerdown', function () {
		root.setAttribute('data-mizzey-input', 'pointer');
	}, true);
	document.addEventListener('keydown', function (event) {
		if (/^(Tab|Arrow|Home|End|PageUp|PageDown)/.test(event.key || '')) {
			root.removeAttribute('data-mizzey-input');
		}
	}, true);

	function backup() {
		return body.classList.contains('mizzey-staff--backup');
	}

	/* The alert line stands between the code and Confirm. */
	function placeAlert() {
		var form = document.getElementById('loginform');
		var error = document.getElementById('login_error');
		var submit = form && form.querySelector('p.submit');
		if (form && error && submit && error.querySelector('.mizzey-staff-alert')) {
			form.insertBefore(error, submit);
		}
	}

	/* Six boxes over WP 2FA's own field: the field takes the typing, the paste and the code the phone offers. */
	function enhance(keep) {
		var input = document.getElementById('authcode');
		if (!input) {
			return;
		}
		if (typeof keep === 'string') {
			input.value = keep;
		}
		/* No drawn placeholder here: WP 2FA's codes are 16 digits and its field refuses a dash (open item). */
		if (backup()) {
			input.setAttribute('autocomplete', 'off');
			input.setAttribute('dir', 'ltr');
			return;
		}
		var holder = input.closest('p');
		if (!holder) {
			return;
		}
		input.setAttribute('autocomplete', 'one-time-code');
		input.setAttribute('inputmode', 'numeric');
		input.setAttribute('maxlength', '6');
		var boxes = document.createElement('span');
		boxes.className = 'mizzey-staff-code__boxes';
		var label = holder.querySelector('label');
		boxes.setAttribute('role', 'group');
		if (label) {
			boxes.setAttribute('aria-label', label.textContent.replace(/:\s*$/, ''));
		}
		for (var i = 0; i < 6; i++) {
			var box = document.createElement('span');
			box.className = 'mizzey-staff-code__box';
			box.setAttribute('aria-hidden', 'true');
			boxes.appendChild(box);
		}
		input.parentNode.insertBefore(boxes, input);
		boxes.appendChild(input);
		holder.classList.add('mizzey-staff-code');
		holder.setAttribute('data-mizzey-code-enhanced', '');
		function paint() {
			var digits = input.value.replace(/\D/g, '').slice(0, 6);
			if (digits !== input.value) {
				input.value = digits;
			}
			var focused = document.activeElement === input;
			Array.prototype.forEach.call(boxes.children, function (cell, index) {
				if (cell === input) {
					return;
				}
				cell.textContent = digits.charAt(index);
				cell.classList.toggle('is-active', focused && index === Math.min(digits.length, 5) && digits.length < 6);
			});
		}
		input.addEventListener('input', paint);
		input.addEventListener('focus', paint);
		input.addEventListener('blur', paint);
		paint();
	}

	function initials(name) {
		return name.split(/\s+/).filter(function (part) { return part !== ''; }).slice(0, 2)
			.map(function (part) { return part.charAt(0).toUpperCase(); }).join('');
	}

	/* Signed in 1 to 3, then on to where WordPress sent the staff member. */
	function welcome(name, next) {
		var card = document.querySelector('.mizzey-staff-card__name');
		var avatar = document.querySelector('.mizzey-staff-card__avatar');
		var words = document.querySelector('.mizzey-staff-reader__words');
		var held = reduced ? 0 : 900;
		if (card) {
			card.textContent = name;
		}
		if (avatar) {
			avatar.textContent = initials(name);
		}
		root.classList.add('mizzey-staff-welcome');
		window.setTimeout(function () {
			root.classList.add('mizzey-staff-welcome-on');
			if (words && data.welcome) {
				words.textContent = data.welcome;
			}
		}, reduced ? 0 : 250);
		window.setTimeout(function () {
			window.location.assign(next);
		}, held);
	}

	/* A refusal: WP 2FA's reprinted challenge (with its fresh nonce) takes the place of this one, the digits kept. */
	function answer(html, typed) {
		var page = new DOMParser().parseFromString(html, 'text/html');
		var theirs = page.getElementById('login');
		var mine = document.getElementById('login');
		if (!theirs || !mine || !page.body.classList.contains('mizzey-staff--challenge') || !page.querySelector('#loginform input[name="wp-auth-nonce"]')) {
			return false;
		}
		mine.replaceWith(document.importNode(theirs, true));
		body.className = page.body.className;
		placeAlert();
		enhance(typed);
		var input = document.getElementById('authcode');
		if (input) {
			input.focus({ preventScroll: true });
		}
		return true;
	}

	var busy = false;
	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!form || form.id !== 'loginform') {
			return;
		}
		event.preventDefault();
		if (busy) {
			return;
		}
		busy = true;
		form.setAttribute('aria-busy', 'true');
		var input = document.getElementById('authcode');
		var typed = input ? input.value : '';
		var sent = new FormData(form);
		var submit = event.submitter || form.querySelector('#wp-submit');
		if (submit && submit.name) {
			sent.append(submit.name, submit.value);
		}
		fetch(form.getAttribute('action') || window.location.href, { method: 'POST', body: new URLSearchParams(sent), credentials: 'same-origin' })
			.then(function (response) {
				return response.text().then(function (html) {
					return { response: response, html: html };
				});
			})
			.then(function (result) {
				if (result.response.redirected) {
					var page = new DOMParser().parseFromString(result.html, 'text/html');
					var name = page.querySelector('#wp-admin-bar-my-account .display-name');
					var text = name ? name.textContent.trim() : '';
					if (text !== '') {
						welcome(text, result.response.url);
					} else {
						window.location.assign(result.response.url);
					}
					return;
				}
				busy = false;
				form.removeAttribute('aria-busy');
				if (!answer(result.html, typed)) {
					document.open();
					document.write(result.html);
					document.close();
				}
			})
			.catch(function () {
				/* The network failed: nothing is sent again by itself; the next press asks once more. */
				busy = false;
				form.removeAttribute('aria-busy');
			});
	});

	placeAlert();
	enhance();
}());
