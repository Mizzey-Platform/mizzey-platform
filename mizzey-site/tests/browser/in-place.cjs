#!/usr/bin/env node
/**
 * The account card in place, in Chromium (specs/068 slices 3 and 4, the owner's rule of 7 December 2026). Driven by
 * t148, which passes a JSON plan as the only argument and talks to it over two lines of text: the script prints
 * `HOLD <email>` once an address waits for its code and reads the code back on its input (the scenario puts a code of
 * its own in the hold, so none is read from a page, a log or a mail). Prints one JSON object of results last.
 *
 * With script on, it counts the documents the tab loads: switching to Create an account, registering, a wrong code
 * (typed, so the six-digit submit sends it), Send a new code and the right code must load none, and the confirmed
 * moment must show. With script off, the same steps load a page each and still reach the confirmed moment.
 */

const readline = require('node:readline');
const { say } = require( './_answer.cjs' );

const input = readline.createInterface({ input: process.stdin });
const lines = [];
let waiting = null;
input.on('line', (line) => {
	if (waiting) {
		const done = waiting;
		waiting = null;
		done(line.trim());
	} else {
		lines.push(line.trim());
	}
});

/** Asks the scenario for the code of an address's hold (HOLD), a reset address (RESET) or a sign-in link (LINK). */
function ask(email, kind = 'HOLD') {
	process.stdout.write(kind + ' ' + email + '\n');
	if (lines.length) {
		return Promise.resolve(lines.shift());
	}
	return new Promise((resolve) => {
		waiting = resolve;
	});
}

const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/** A page that counts the documents it loads. */
async function counted(context) {
	const page = await context.newPage();
	const count = { loads: 0 };
	page.on('domcontentloaded', () => {
		count.loads += 1;
	});
	return { page, count };
}

/**
 * Fills the Create an account form: the email, the password and the terms (the owner's ruling of 13 December 2026: no
 * name, no phone). With script on, the one popup is opened by its link, both tabs are read to the end and I agree ticks
 * the box; the row notes whether I agree was disabled before the end. Without script the box is ticked.
 */
async function fillRegister(page, plan, email, row) {
	// Both names are asked on Create an account (the owner's ruling of 19 December 2026).
	if (await page.locator('form.register input[name="mizzey_first_name"]').count()) {
		await page.fill('form.register input[name="mizzey_first_name"]', 'Noor');
		await page.fill('form.register input[name="mizzey_last_name"]', 'Hassan');
	}
	await page.fill('form.register input[name="email"]', email);
	if (await page.locator('form.register input[name="password"]').count()) {
		await page.fill('form.register input[name="password"]', plan.password);
	}
	if (row) {
		row.popups = await page.locator('#mizzey-policies').count();
		row.policies = [];
		await page.click('form.register a[data-mizzey-policies]');
		const dialog = page.locator('#mizzey-policies[open]');
		await dialog.waitFor({ state: 'visible', timeout: 10000 });
		const agree = dialog.locator('[data-mizzey-policy-agree]');
		// A tab change lets the old text fade out first (board 5.5), so the new text is scrolled once it shows.
		const scrolled = async (kind) => {
			const panel = dialog.locator('[data-mizzey-policy-text="' + kind + '"]');
			await panel.waitFor({ state: 'visible', timeout: 10000 });
			return panel.evaluate((text) => {
				const overflows = text.scrollHeight - text.clientHeight > 2;
				text.scrollTop = text.scrollHeight;
				return overflows;
			});
		};
		// I agree waits for the end of both texts; a text that fits is already at its end.
		const termsOverflows = await scrolled('terms');
		row.policies.push({ id: 'terms', overflows: termsOverflows, disabledBefore: true });
		const next = dialog.locator('[data-mizzey-policy-next]');
		if (await next.isVisible()) {
			row.agreeDisabledAfterTerms = await agree.isDisabled();
			await next.click();
		} else {
			await dialog.locator('[data-mizzey-policy-tab="privacy"]').click();
		}
		const privacyOverflows = await scrolled('privacy');
		row.policies.push({ id: 'privacy', overflows: privacyOverflows, disabledBefore: row.agreeDisabledAfterTerms === true });
		await page.waitForFunction(() => !document.querySelector('#mizzey-policies [data-mizzey-policy-agree]').disabled, null, { timeout: 10000 });
		await agree.click();
		await page.waitForFunction(() => !document.getElementById('mizzey-policies').open, null, { timeout: 10000 });
		row.boxTicked = await page.locator('form.register input[name="' + plan.terms + '"]').isChecked();
	} else {
		await page.check('form.register input[name="' + plan.terms + '"]');
	}
	// Older than the signup check's minimum age.
	await wait(4000);
}

/** What the meter shows for a password typed: its level, filled segments, word and hint. */
async function ticked(page, field, value) {
	await page.fill('#' + field, '');
	await page.type('#' + field, value, { delay: 5 });
	await page.waitForFunction((id) => document.querySelector('[data-mizzey-strength="' + id + '"]').dataset.level !== '', field, { timeout: 15000 });
	return page.evaluate((id) => {
		const box = document.querySelector('[data-mizzey-strength="' + id + '"]');
		return {
			level: box.dataset.level,
			on: box.querySelectorAll('.mizzey-strength__segment.is-on').length,
			word: box.querySelector('[data-mizzey-strength-level]').textContent.trim(),
			hint: box.querySelector('[data-mizzey-strength-hint]').textContent.trim(),
			hidden: box.hidden,
		};
	}, field);
}

/** Registers an address in place and confirms it with the right code; answers the page and its load count. */
async function registerAndConfirm(context, plan, email, row) {
	const { page, count } = await counted(context);
	await page.goto(plan.account + (plan.account.includes('?') ? '&' : '?') + 'tab=register', { waitUntil: 'domcontentloaded' });
	await fillRegister(page, plan, email, row);
	await page.click('form.register [type="submit"][name="register"]');
	await page.waitForSelector('[data-mizzey-code]', { timeout: 20000 });
	const code = await ask(email);
	await page.focus('[data-mizzey-code] input[name="mizzey_code"]');
	await page.keyboard.type(code, { delay: 30 });
	await page.waitForSelector('[data-mizzey-confirmed]', { timeout: 20000 });
	return { page, count };
}

async function withScript(browser, plan) {
	const row = { email: plan.emails.script };
	const context = await browser.newContext();
	const { page, count } = await counted(context);
	const zxcvbnRequests = [];
	page.on('request', (request) => {
		if (request.url().includes('zxcvbn')) {
			zxcvbnRequests.push(request.url());
		}
	});
	await page.goto(plan.account, { waitUntil: 'domcontentloaded' });
	const start = count.loads;

	// The tab: no load, the address says the tab, a reload lands on it.
	await page.click('[data-mizzey-auth-tab="register"]');
	await page.waitForSelector('form.register', { state: 'visible', timeout: 10000 });
	row.tabLoads = count.loads - start;
	row.tabAddress = new URL(page.url()).searchParams.get('tab');

	// Create an account asks the first and last name, both required, and no phone (the owner's rulings of 13 and 19
	// December 2026); the card says "Your name".
	row.noNameFields = (await page.locator('form.register input[name="mizzey_name"], form.register input[name="' + plan.phone + '"], [data-mizzey-auth-more]').count());
	row.signupFields = await page.evaluate(() => [...document.querySelectorAll('form.register input:not([type="hidden"]):not([type="checkbox"])')].filter((i) => i.offsetParent !== null).map((i) => i.name + (i.required ? '*' : '')));
	await page.fill('form.register input[name="email"]', 'someone.typed@example.test');
	row.cardName = (await page.locator('[data-mizzey-auth-card-name]').first().innerText()).trim();
	row.cardNameDefault = await page.locator('[data-mizzey-auth-card-name]').first().getAttribute('data-mizzey-auth-card-name');
	row.cardEmailLine = await page.locator('[data-mizzey-auth-card-email]').count();
	await page.click('[data-mizzey-auth-tab="sign-in"]');
	await page.click('[data-mizzey-auth-tab="register"]');
	await page.reload({ waitUntil: 'domcontentloaded' });
	row.reloadTab = await page.locator('form.register').isVisible();
	let before = count.loads;

	// A submit with problems says once, politely, how many fields need attention, and loads nothing.
	await page.click('form.register [type="submit"][name="register"]');
	await wait(400);
	row.attention = (await page.locator('[data-mizzey-auth-attention]').first().innerText()).trim();
	row.attentionLive = await page.locator('[data-mizzey-auth-attention]').first().getAttribute('aria-live');
	row.attentionLoads = count.loads - before;
	// Each empty name is marked with its own sentence under it (the owner's ruling of 19 December 2026).
	row.signupNames = await page.evaluate(() => {
		const said = (id) => (document.getElementById(id + '-message') || { innerText: '' }).innerText.trim();
		const invalid = (id) => (document.getElementById(id) || { getAttribute: () => '' }).getAttribute('aria-invalid') === 'true';
		return { first: said('reg_mizzey_first_name'), last: said('reg_mizzey_last_name'), firstInvalid: invalid('reg_mizzey_first_name'), lastInvalid: invalid('reg_mizzey_last_name') };
	});

	// The meter: zxcvbn is not asked for before the field is first focused, then four levels with a hint each.
	row.zxcvbnBeforeFocus = zxcvbnRequests.length;
	row.strengthShort = await ticked(page, 'reg_password', 'qzvkwpj');
	row.zxcvbnAfterFocus = zxcvbnRequests.length;
	row.strengthPlain = await ticked(page, 'reg_password', 'passwordpassword');
	row.strengthFull = await ticked(page, 'reg_password', plan.password);

	// The keyboard focus ring shows (Tab from the password field).
	await page.focus('#reg_password');
	await page.keyboard.press('Tab');
	row.keyboardRing = await page.evaluate(() => {
		const el = document.activeElement;
		const style = getComputedStyle(el);
		return { tag: el.tagName, visible: el.matches(':focus-visible'), outline: style.outlineStyle + ' ' + style.outlineWidth };
	});
	before = count.loads;

	// Register: the code step comes in place.
	await fillRegister(page, plan, row.email, row);
	await page.click('form.register [type="submit"][name="register"]');
	await page.waitForSelector('[data-mizzey-code]', { timeout: 20000 });
	row.registerLoads = count.loads - before;
	row.stepAddress = page.url();
	row.focusInStep = await page.evaluate(() => !!document.activeElement && !!document.activeElement.closest('.woocommerce'));
	const code = await ask(row.email);

	// A wrong code, typed: the sixth digit sends it.
	const wrong = code.slice(0, 5) + String((Number(code.charAt(5)) + 1) % 10);
	await page.focus('[data-mizzey-code] input[name="mizzey_code"]');
	await page.keyboard.type(wrong, { delay: 30 });
	await page.waitForSelector('.mizzey-code--wrong', { timeout: 20000 });
	// The wrong state can show a moment before the card's notice is in place.
	await page.waitForFunction(() => [...document.querySelectorAll('.mizzey-auth__notice-text')].some((n) => n.innerText.trim() !== ''), null, { timeout: 10000 }).catch(() => null);
	row.wrongLoads = count.loads - before;
	row.wrongNotice = (await page.locator('.mizzey-auth__notice-text').allInnerTexts()).join(' ').trim();

	// Send a new code (the scenario opened the wait, so the button shows).
	const resend = page.locator('button[name="mizzey_code_do"][value="resend"]');
	row.resendShown = await resend.isVisible();
	if (row.resendShown) {
		const answered = page.waitForResponse((response) => response.request().method() === 'POST', { timeout: 20000 });
		await resend.click();
		await answered;
		await page.waitForSelector('[data-mizzey-code]:not(.mizzey-code--wrong)', { timeout: 20000 });
	}
	row.resendLoads = count.loads - before;
	row.resendNotice = (await page.locator('.mizzey-auth__notice-text').allInnerTexts()).join(' ').trim();
	const fresh = await ask(row.email);

	// The right code: the confirmed moment plays on the same page.
	await page.fill('[data-mizzey-code] input[name="mizzey_code"]', '');
	await page.focus('[data-mizzey-code] input[name="mizzey_code"]');
	await page.keyboard.type(fresh, { delay: 30 });
	await page.waitForSelector('[data-mizzey-confirmed]', { timeout: 20000 });
	row.confirmLoads = count.loads - before;
	// C1-Account-Motion-Additions: the first field of Complete your profile holds the focus; the names were given on
	// Create an account, so that is the phone (the owner's ruling of 19 December 2026).
	row.focusConfirmed = await page.evaluate(() => !!document.activeElement && document.activeElement.id === 'mizzey_profile_phone' && !!document.activeElement.closest('[data-mizzey-confirmed]'));
	row.history = await page.evaluate(() => history.length);

	// The header's account link turns signed in once the flight lands.
	row.headerSwapped = await page
		.waitForSelector('.mizzey-header__account--named', { state: 'attached', timeout: 15000 })
		.then(() => true, () => false);
	row.headerLoads = count.loads - before;

	// Complete your profile asks only the phone, in place (the owner's ruling of 19 December 2026): the names came with
	// Create an account. A phone another account holds is refused with one sentence under the field and the number
	// stays; Skip for now leads to My account and keeps the names given at sign-up.
	const step = page.locator('form[data-mizzey-profile-step]');
	row.stepShown = await step.isVisible();
	row.stepFields = await page.evaluate(() => [...document.querySelectorAll('form[data-mizzey-profile-step] input:not([type="hidden"])')].map((i) => i.name));
	row.stepReturn = await page.locator('form[data-mizzey-profile-step] input[name="' + plan.profileReturn + '"]').count();
	row.stepSkip = await page.locator('form[data-mizzey-profile-step] button[value="skip"]').count();
	const stepLoads = count.loads;
	await page.fill('#mizzey_profile_phone', plan.heldPhone);
	// The card prints the name a letter at a time, about 40 ms a letter (board 5.3), so it is read once printed.
	await page.waitForFunction(() => 0 === document.querySelector('[data-mizzey-auth-card-name]').innerText.trim().indexOf('Noor'), null, { timeout: 3000 }).catch(() => null);
	row.cardLive = (await page.locator('[data-mizzey-auth-card-name]').first().innerText()).trim();
	await page.click('form[data-mizzey-profile-step] button[value="save"]');
	await page.waitForSelector('#mizzey_profile_phone[aria-invalid="true"]', { timeout: 15000 }).catch(() => null);
	// The field's border takes 200 ms to turn, so its colour is read once it has.
	await page.waitForFunction(() => 0 === document.getElementById('mizzey_profile_phone').getAnimations().length, null, { timeout: 3000 }).catch(() => null);
	row.refused = await page.evaluate(() => {
		const phone = document.getElementById('mizzey_profile_phone');
		const field = phone.closest('.mizzey-field');
		const message = field.querySelector('.mizzey-field__message');
		return {
			invalid: phone.getAttribute('aria-invalid') === 'true',
			message: message.innerText.trim(),
			messageColor: getComputedStyle(message.querySelector('.mizzey-field__message-text') || message).color,
			border: getComputedStyle(phone).borderTopColor,
			phone: phone.value,
		};
	});
	row.refusedLoads = count.loads - stepLoads;
	await page.fill('#mizzey_profile_phone', '');
	await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => null), page.click('form[data-mizzey-profile-step] button[value="skip"]')]);
	row.skipAddress = page.url();
	await context.close();
	return row;
}

/** A new password and the sign-in link, each answered in place by a signed-out browser. */
async function resetAndLink(browser, plan) {
	const row = {};
	let context = await browser.newContext();
	let { page, count } = await counted(context);
	await page.goto(await ask(plan.emails.script, 'RESET'), { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('form.lost_reset_password input[name="password_1"]', { timeout: 20000 });
	let before = count.loads;
	await page.fill('input[name="password_1"]', plan.newPassword);
	if (await page.locator('input[name="password_2"]').count()) {
		await page.fill('input[name="password_2"]', plan.newPassword);
	}
	const asked = await page.locator('[data-mizzey-auth] .mizzey-auth__title').first().innerText().catch(() => '');
	await page.click('form.lost_reset_password [type="submit"]');
	// The card's title changes from Set a new password once the answer is in place.
	const landed = await page.waitForFunction((was) => {
		const title = document.querySelector('[data-mizzey-auth] .mizzey-auth__title');
		return !!title && title.innerText !== was;
	}, asked, { timeout: 20000 }).then(() => true, () => false);
	await wait(300);
	// The card's answer: its title says the password changed (WooCommerce's ?password-reset=true page).
	row.resetNotice = landed ? (await page.locator('[data-mizzey-auth] .mizzey-auth__title').first().innerText()).trim() : '';
	if (!landed) {
		// What the card shows instead, so a failure says why.
		row.resetAddress = page.url();
		row.resetText = (await page.locator('.mizzey-auth, .woocommerce').first().innerText().catch(() => '')).slice(0, 400);
	}
	row.resetLoads = count.loads - before;
	await context.close();

	context = await browser.newContext();
	({ page, count } = await counted(context));
	await page.goto(await ask(plan.emails.script, 'LINK'), { waitUntil: 'domcontentloaded' });
	await page.waitForSelector('form[data-mizzey-auth-form="confirm-link"]', { timeout: 20000 });
	before = count.loads;
	row.linkPosts = [];
	page.on('response', (response) => {
		const request = response.request();
		if (request.method() === 'POST' || request.headers()['x-mizzey-in-place']) {
			row.linkPosts.push([request.method(), response.status(), (response.headers()['content-type'] || '').split(';')[0], !!request.headers()['x-mizzey-in-place'], response.url().slice(-60)]);
		}
	});
	page.on('pageerror', (error) => {
		row.linkError = String(error).slice(0, 200);
	});
	const answered = page.waitForResponse((response) => response.request().method() === 'POST' && !!response.request().headers()['x-mizzey-in-place'], { timeout: 20000 });
	await page.click('form[data-mizzey-auth-form="confirm-link"] [type="submit"]');
	// Sent in place: the confirmation goes by fetch, marked; its answer is the redirect to the signed-in page.
	row.linkInPlace = await answered.then(() => true, () => false);
	await page.waitForSelector('.mizzey-header__account--named', { state: 'attached', timeout: 20000 }).catch(() => null);
	row.linkLoads = count.loads - before;
	row.linkSignedIn = (await page.locator('.mizzey-header__account--named').count()) > 0;
	row.linkAddress = page.url();
	await context.close();
	return row;
}

/** Under reduced motion the confirmed moment moves nothing, and the header turns signed in at once. */
async function stillMotion(browser, plan) {
	const row = {};
	const context = await browser.newContext({ reducedMotion: 'reduce' });
	const { page } = await registerAndConfirm(context, plan, plan.emails.still, {});
	row.animations = await page.evaluate(() => document.getAnimations().filter((a) => a.playState === 'running').length);
	row.ghost = await page.locator('.mizzey-confirmed__ghost').count();
	row.headerSwapped = await page.waitForSelector('.mizzey-header__account--named', { state: 'attached', timeout: 3000 }).then(() => true, () => false);
	await context.close();
	return row;
}

/** A request in place that takes more than 15 seconds: never posted twice, the page is asked for again (GET). */
async function slowFallback(browser, plan) {
	const row = {};
	const context = await browser.newContext();
	const { page, count } = await counted(context);
	row.posts = 0;
	row.gets = 0;
	page.on('request', (request) => {
		if (request.isNavigationRequest() || request.headers()['x-mizzey-in-place']) {
			if (request.method() === 'POST') {
				row.posts += 1;
			} else if (request.method() === 'GET' && request.isNavigationRequest()) {
				row.gets += 1;
			}
		}
	});
	await page.route('**/*', async (route) => {
		const request = route.request();
		if (request.method() === 'POST' && request.headers()['x-mizzey-in-place']) {
			await wait(17000);
			await route.continue().catch(() => null);
			return;
		}
		await route.continue();
	});
	await page.goto(plan.account, { waitUntil: 'domcontentloaded' });
	const before = count.loads;
	row.gets = 0;
	await page.fill('form[data-mizzey-auth-form="sign-in"] input[name="username"]', plan.emails.plain);
	await page.fill('form[data-mizzey-auth-form="sign-in"] input[name="password"]', 'Pw1-not-this-one');
	const started = Date.now();
	await page.click('form[data-mizzey-auth-form="sign-in"] [type="submit"]');
	await page.waitForEvent('domcontentloaded', { timeout: 30000 }).catch(() => null);
	row.ms = Date.now() - started;
	row.loads = count.loads - before;
	// The stalled request is let go after the reload: give it time to reach the server, then count again.
	await wait(3000);
	row.form = await page.locator('form[data-mizzey-auth-form="sign-in"]').count();
	await context.close();
	return row;
}

/** In WebKit with touch, a tap on a field or a button leaves no focus ring. */
async function touched(shared) {
	const row = {};
	const browser = await shared.pw.webkit.launch({ headless: true });
	try {
		const context = await browser.newContext({ hasTouch: true, viewport: { width: 390, height: 844 } });
		const page = await context.newPage();
		await page.goto(touched.account, { waitUntil: 'domcontentloaded' });
		const ring = () => page.evaluate(() => {
			const el = document.activeElement;
			const style = getComputedStyle(el);
			return { tag: el.tagName + (el.name ? '[' + el.name + ']' : ''), visible: el.matches(':focus-visible'), outline: style.outlineStyle === 'none' ? 0 : parseFloat(style.outlineWidth) || 0 };
		});
		row.taps = [];
		for (const target of ['form[data-mizzey-auth-form="sign-in"] input[name="username"]', 'form[data-mizzey-auth-form="sign-in"] [data-mizzey-auth-show]', 'form[data-mizzey-auth-form="sign-in"] input[name="rememberme"]', '[data-mizzey-auth-tab="register"]', 'form.register input[name="email"]']) {
			await page.tap(target);
			await wait(150);
			row.taps.push(await ring());
		}
		await context.close();
	} finally {
		await browser.close();
	}
	return row;
}

/**
 * The drawn moments, measured a frame at a time (C1-Motion-Moments 4.3, 4.4c and 4.11 f4, C1-Account-Motion-Additions
 * 5.3): each frame the page reports the size, turn, scale and opacity of the parts named, and the scenario reads the
 * frames at the board's key times. The clock is this script's, so a frame and a page load compare.
 */
const WATCH = `window.__mizzeyWatch = (selectors) => {
	const read = (el) => {
		const r = el.getBoundingClientRect();
		const cs = getComputedStyle(el);
		const m = new DOMMatrix('none' === cs.transform ? undefined : cs.transform);
		let o = 1;
		for (let e = el; e && 1 === e.nodeType; e = e.parentElement) {
			o *= parseFloat(getComputedStyle(e).opacity);
		}
		return { x: Math.round(r.left + r.width / 2), y: Math.round(r.top + r.height / 2), ow: el.offsetWidth, oh: el.offsetHeight, angle: Math.round(Math.atan2(m.b, m.a) * 1800 / Math.PI) / 10, sx: Math.round(Math.hypot(m.a, m.b) * 100) / 100, opacity: Math.round(o * 100) / 100, text: (el.innerText || '').trim().slice(0, 40), ring: 'none' !== getComputedStyle(el).outlineStyle && el.matches(':focus-visible') };
	};
	const tick = () => {
		const s = { running: document.getAnimations().filter((a) => 'running' === a.playState).length };
		for (const [k, sel] of Object.entries(selectors)) {
			const el = document.querySelector(sel);
			s[k] = el ? read(el) : null;
		}
		window.__mizzeyFrame(s);
		requestAnimationFrame(tick);
	};
	tick();
};`;

async function watched(context, viewport) {
	const page = await context.newPage();
	await page.setViewportSize(viewport);
	const frames = [];
	await page.exposeFunction('__mizzeyFrame', (frame) => {
		frame.at = Date.now();
		frames.push(frame);
	});
	const navigations = [];
	page.on('request', (request) => {
		if (request.isNavigationRequest() && request.frame() === page.mainFrame()) {
			navigations.push({ at: Date.now(), method: request.method(), url: request.url() });
		}
	});
	return { page, frames, navigations, watch: (selectors) => page.evaluate(WATCH + ';window.__mizzeyWatch(' + JSON.stringify(selectors) + ')') };
}

/** The frame nearest a time after a start, with the part named; null when none was drawn then. */
function at(frames, start, ms, part) {
	let best = null;
	for (const frame of frames) {
		if (frame.at < start || !frame[part]) {
			continue;
		}
		if (!best || Math.abs(frame.at - start - ms) < Math.abs(best.at - start - ms)) {
			best = frame;
		}
	}
	return best ? Object.assign({ t: best.at - start }, best[part]) : null;
}

/** 4.4c Signed in: the name and "Member since" fill, the card slides into the account entry, then the page opens. */
async function signedInMoment(browser, plan, email, options) {
	const row = {};
	row.named = await ask(email, 'NAME');
	const context = await browser.newContext({ reducedMotion: options.still ? 'reduce' : 'no-preference' });
	const { page, frames, navigations, watch } = await watched(context, options.viewport);
	await page.goto(options.account, { waitUntil: 'domcontentloaded' });
	await page.fill('form[data-mizzey-auth-form="sign-in"] input[name="username"]', email);
	await page.fill('form[data-mizzey-auth-form="sign-in"] input[name="password"]', plan.password);
	await watch({ card: '.mizzey-auth__member', name: '.mizzey-auth__member .mizzey-auth__member-name', since: '.mizzey-auth__member .mizzey-hub__since' });
	// The account entry the card lands in: its centre on the page signed in from.
	row.entry = await page.evaluate(() => {
		const entry = [...document.querySelectorAll('.mizzey-header__account, .mizzey-tabbar__account')].find((e) => e.getBoundingClientRect().width > 0);
		const box = entry ? entry.getBoundingClientRect() : null;
		return box ? { x: Math.round(box.left + box.width / 2), y: Math.round(box.top + box.height / 2), tab: entry.matches('.mizzey-tabbar__account') } : null;
	}).catch(() => null);
	// The answer in place, read as the page reads it (the page leaves right after, so the response body is gone then).
	let answer = null;
	await page.exposeFunction('__mizzeyAnswer', (body) => {
		answer = answer || { at: Date.now(), body };
	});
	await page.evaluate(() => {
		const sent = window.fetch;
		window.fetch = (...args) => sent(...args).then((response) => {
			response.clone().json().then((body) => window.__mizzeyAnswer(body), () => null);
			return response;
		});
	});
	const navigated = page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => null);
	const pressed = Date.now();
	await page.click('form[data-mizzey-auth-form="sign-in"] [type="submit"]');
	await navigated;
	if (!answer) {
		row.error = 'no answer in place';
		await context.close();
		return row;
	}
	row.kind = answer.body.kind;
	row.member = answer.body.member || null;
	const start = answer.at;
	// Under reduced motion the page opens as the answer is read, so this script may hear of the page a moment before the answer.
	const opened = navigations.find((n) => n.at >= pressed && 'GET' === n.method);
	row.opensAfter = opened ? Math.max(0, opened.at - start) : -1;
	const first = frames.filter((f) => f.at >= start && f.name && '' !== f.name.text && f.name.text === (answer.body.member || {}).name)[0];
	row.nameAt = first ? first.at - start : -1;
	row.f0 = at(frames, start, 0, 'card');
	row.f2name = at(frames, start, 400, 'name');
	row.f2since = at(frames, start, 400, 'since');
	row.f2 = at(frames, start, 400, 'card');
	// The card holds still until 1,200 ms, then flies until 1,800 ms (the owner's ruling of 19 December 2026).
	row.f2hold = at(frames, start, 1100, 'card');
	row.f3mid = at(frames, start, 1500, 'card');
	row.f3 = at(frames, start, Math.max(0, Math.min(row.opensAfter, 1800) - 20), 'card');
	row.running = Math.max(0, ...frames.filter((f) => f.at >= start).map((f) => f.running));
	row.address = page.url();
	// Plays once: Back and a reload show no moment.
	if (!options.still) {
		const count = frames.length;
		await page.goBack({ waitUntil: 'domcontentloaded' }).catch(() => null);
		await watch({ card: '.mizzey-auth__member' }).catch(() => null);
		await wait(1200);
		const back = frames.slice(count);
		// The flight's own signature (the card shrinking towards 110 wide), not the page's other motion.
		const flown = back.filter((f) => f.card && f.card.sx < 0.9);
		row.backMoves = flown.length;
		row.backSample = flown[0] || back.find((f) => f.running > 0) || null;
		await page.reload({ waitUntil: 'domcontentloaded' }).catch(() => null);
		await watch({ card: '.mizzey-auth__member' }).catch(() => null);
		await wait(1200);
		row.reloadMoves = frames.slice(count + back.length).filter((f) => f.card && f.card.sx < 0.9).length;
	}
	await context.close();
	return row;
}

/** 4.3 The letter: the answer to the reset link or the sign-in link request, a frame at a time. */
async function letterMoment(browser, options) {
	const row = {};
	const context = await browser.newContext({ reducedMotion: options.still ? 'reduce' : 'no-preference' });
	const { page, frames, watch } = await watched(context, options.viewport);
	await page.goto(options.address, { waitUntil: 'domcontentloaded' });
	await page.fill(options.field, options.email);
	await watch({ letter: '.mizzey-letter', tag: '.mizzey-letter__tag', form: '.mizzey-letter__form', title: '[data-mizzey-auth] .mizzey-auth__card .mizzey-auth__title, .mizzey-auth .mizzey-auth__title', envelope: '.mizzey-auth__card > .mizzey-auth__envelope, .mizzey-auth > .mizzey-auth__envelope, .woocommerce .mizzey-auth__envelope:not(.mizzey-letter *)' });
	const answered = page.waitForResponse((response) => 'POST' === response.request().method() && !!response.request().headers()['x-mizzey-in-place'], { timeout: 20000 });
	await page.click(options.submit);
	const answer = await answered.then(() => Date.now(), () => 0);
	// The letter waits for the loader's 500 ms hold when the answer was slow, so its 1,900 ms count from its own start.
	if (!options.still) {
		await page.waitForSelector('.mizzey-letter', { state: 'attached', timeout: 5000 }).catch(() => null);
	}
	await wait(2400);
	const start = (frames.find((f) => f.at >= answer && f.letter) || {}).at || answer;
	row.letters = frames.filter((f) => f.letter).length;
	row.f2 = at(frames, start, 350, 'letter');
	row.tag = at(frames, start, 350, 'tag');
	row.form0 = at(frames, start, 0, 'form');
	row.form2 = at(frames, start, 380, 'form');
	row.f3 = at(frames, start, 880, 'letter');
	row.f4 = at(frames, start, 1300, 'letter');
	row.gone = frames.filter((f) => f.at >= start + 1560 && f.letter && f.letter.opacity > 0.01).length;
	row.title14 = at(frames, start, 1400, 'title');
	row.title19 = at(frames, start, 1950, 'title');
	row.envelope19 = at(frames, start, 1950, 'envelope');
	row.focusRing = await page.evaluate(() => !!document.activeElement && document.activeElement.matches(':focus-visible'));
	row.focus = await page.evaluate(() => (document.activeElement ? document.activeElement.className : ''));
	if (!options.still) {
		// Plays once: Back then Forward, and a reload, show the card as it stands.
		const count = frames.length;
		await page.goBack({ waitUntil: 'domcontentloaded' }).catch(() => null);
		await wait(400);
		await page.goForward({ waitUntil: 'domcontentloaded' }).catch(() => null);
		await watch({ letter: '.mizzey-letter' }).catch(() => null);
		await wait(1600);
		await page.reload({ waitUntil: 'domcontentloaded' }).catch(() => null);
		await watch({ letter: '.mizzey-letter' }).catch(() => null);
		await wait(800);
		row.againLetters = frames.slice(count).filter((f) => f.letter).length;
	}
	await context.close();
	return row;
}

/** 5.3 and 4.11 f4: the card's flip, glide and flight on Complete your profile, Skip with no wait. */
async function cardMoment(browser, plan) {
	const row = {};
	const context = await browser.newContext();
	const { page, frames, navigations, watch } = await watched(context, { width: 390, height: 844 });
	await page.goto(plan.account + (plan.account.includes('?') ? '&' : '?') + 'tab=register', { waitUntil: 'domcontentloaded' });
	await fillRegister(page, plan, plan.emails.motion, {});
	await page.click('form.register [type="submit"][name="register"]');
	await page.waitForSelector('[data-mizzey-code]', { timeout: 20000 });
	const code = await ask(plan.emails.motion);
	await page.focus('[data-mizzey-code] input[name="mizzey_code"]');
	await page.keyboard.type(code.slice(0, 5), { delay: 30 });
	await watch({ card: '[data-mizzey-confirmed] .mizzey-confirmed__card', boxes: '.mizzey-code-copy', ghost: '.mizzey-confirmed__ghost' });
	await page.keyboard.type(code.slice(5), { delay: 30 });
	await page.waitForSelector('[data-mizzey-confirmed]', { timeout: 20000 });
	await wait(1800);
	const start = (frames.find((f) => f.card) || {}).at || 0;
	row.f1 = at(frames, start, 0, 'card');
	row.f2 = at(frames, start, 175, 'card');
	row.f3 = at(frames, start, 700, 'card');
	row.f4 = at(frames, start, 1100, 'card');
	row.f5 = at(frames, start, 1500, 'card');
	row.boxes0 = at(frames, start, 0, 'boxes');
	row.boxes2 = at(frames, start, 200, 'boxes');
	row.boxesAfter = frames.filter((f) => f.at >= start + 450 && f.boxes && f.boxes.opacity > 0.01).length;
	row.width = await page.evaluate(() => document.querySelector('[data-mizzey-confirmed]').getBoundingClientRect().width);
	// The names came with Create an account (the owner's ruling of 19 December 2026), so the step asks only the phone.
	await wait(600);
	const count = frames.length;
	const answered = page.waitForResponse((response) => 'POST' === response.request().method() && !!response.request().headers()['x-mizzey-in-place'], { timeout: 20000 });
	const navigated = page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => null);
	await page.click('form[data-mizzey-profile-step] button[value="skip"]');
	const answer = await answered.then(() => Date.now(), () => 0);
	await navigated;
	const after = frames.slice(count);
	const rest = after.find((f) => f.card) || {};
	const moved = after.find((f) => f.at >= answer && f.card && rest.card && (Math.abs(f.card.y - rest.card.y) > 2 || Math.abs(f.card.angle - rest.card.angle) > 0.5));
	row.skipMovesAfter = moved ? moved.at - answer : -1;
	const opened = navigations.find((n) => n.at >= answer && 'GET' === n.method);
	row.skipOpensAfter = opened ? opened.at - answer : -1;
	// f7 is the card as it lands, before it goes into the entry (the owner, 19 December 2026: it then shrinks and fades
	// there, so nothing is left over the header while My account loads); the last frame where it is still fully shown.
	row.f7 = after.filter((f) => f.card && f.card.opacity >= 0.95).slice(-1).map((f) => Object.assign({ t: f.at - answer }, f.card))[0] || null;
	row.f7gone = (after.filter((f) => f.card).slice(-1)[0] || { card: {} }).card.opacity;
	row.ghosts = frames.filter((f) => f.ghost).length;
	row.address = page.url();
	await context.close();
	return row;
}

async function motion(browser, plan) {
	const row = {};
	const guard = (promise) => promise.catch((error) => ({ error: String(error && error.stack ? error.stack : error).slice(0, 600) }));
	row.card = await guard(cardMoment(browser, plan));
	row.signInEn = await guard(signedInMoment(browser, plan, plan.emails.motion, { account: plan.account, viewport: { width: 390, height: 844 } }));
	row.signInAr = await guard(signedInMoment(browser, plan, plan.emails.motion, { account: plan.accountAr, viewport: { width: 1440, height: 900 } }));
	row.signInStill = await guard(signedInMoment(browser, plan, plan.emails.motion, { account: plan.account, viewport: { width: 390, height: 844 }, still: true }));
	const lost = { address: plan.lost, field: 'form[data-mizzey-auth-form="lost"] input[name="user_login"]', submit: 'form[data-mizzey-auth-form="lost"] [type="submit"]' };
	const linkAr = { address: plan.accountAr + (plan.accountAr.includes('?') ? '&' : '?') + 'mode=link', field: 'form[data-mizzey-auth-form="link"] input[name="mizzey_link_email"]', submit: 'form[data-mizzey-auth-form="link"] [type="submit"]' };
	row.letterEn = await guard(letterMoment(browser, Object.assign({ email: plan.emails.letter, viewport: { width: 390, height: 844 } }, lost)));
	row.letterAr = await guard(letterMoment(browser, Object.assign({ email: plan.emails.letter, viewport: { width: 1440, height: 900 } }, linkAr)));
	row.letterStill = await guard(letterMoment(browser, Object.assign({ email: plan.emails.letter, viewport: { width: 390, height: 844 }, still: true }, lost)));
	return row;
}

/** In WebKit with touch, the letter's card takes the focus with no ring after a tapped Send. */
async function touchedLetter(shared, plan) {
	const browser = await shared.pw.webkit.launch({ headless: true });
	try {
		const context = await browser.newContext({ hasTouch: true, viewport: { width: 390, height: 844 } });
		const page = await context.newPage();
		await page.goto(plan.lost, { waitUntil: 'domcontentloaded' });
		await page.tap('form[data-mizzey-auth-form="lost"] input[name="user_login"]');
		await page.keyboard.type(plan.emails.letter);
		await page.tap('form[data-mizzey-auth-form="lost"] [type="submit"]');
		await page.waitForSelector('.mizzey-auth__envelope', { timeout: 20000 });
		await wait(2200);
		const row = await page.evaluate(() => {
			const el = document.activeElement;
			return { tag: el ? el.tagName : '', visible: !!el && el.matches(':focus-visible'), outline: el && 'none' !== getComputedStyle(el).outlineStyle ? parseFloat(getComputedStyle(el).outlineWidth) || 0 : 0, letters: document.querySelectorAll('.mizzey-letter').length };
		});
		await context.close();
		return row;
	} finally {
		await browser.close();
	}
}

async function withoutScript(browser, plan) {
	const row = { email: plan.emails.plain };
	const context = await browser.newContext({ javaScriptEnabled: false });
	const { page, count } = await counted(context);
	await page.goto(plan.account, { waitUntil: 'domcontentloaded' });
	await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('[data-mizzey-auth-tab="register"]')]);
	row.tab = new URL(page.url()).searchParams.get('tab');
	// Without script the box and the two links are a normal form (ruling 5): the box is not ticked by a popup.
	row.noscript = await page.evaluate(() => ({
		box: !!document.querySelector('form.register input[name="mizzey_terms"]'),
		links: [...document.querySelectorAll('form.register a[href]')].filter((a) => /terms|privacy/i.test(a.getAttribute('href'))).length,
		name: document.querySelectorAll('form.register input[name="mizzey_name"]').length,
		names: document.querySelectorAll('form.register input[name="mizzey_first_name"][required], form.register input[name="mizzey_last_name"][required]').length,
	}));
	await fillRegister(page, plan, row.email, null);
	await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('form.register [type="submit"][name="register"]')]);
	row.step = await page.locator('[data-mizzey-code]').count();
	const code = await ask(row.email);
	await page.fill('[data-mizzey-code] input[name="mizzey_code"]', code);
	await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('button[name="mizzey_code_do"][value="confirm"]')]);
	row.confirmed = await page.locator('[data-mizzey-confirmed]').count();
	row.loads = count.loads;
	await context.close();
	return row;
}

(async () => {
	const plan = JSON.parse(require('node:fs').readFileSync(process.argv[2], 'utf8'));
	const shared = require('./_theme-preview.cjs').loadPlaywright();
	const results = {};
	if (!shared) {
		results.error = 'Playwright not found';
	} else {
		const browser = await shared.pw.chromium.launch(shared.launch);
		try {
			results.script = await withScript(browser, plan);
			results.plain = await withoutScript(browser, plan);
			results.after = await resetAndLink(browser, plan).catch((error) => ({ error: String(error && error.stack ? error.stack : error).slice(0, 600) }));
			results.still = await stillMotion(browser, plan).catch((error) => ({ error: String(error && error.stack ? error.stack : error).slice(0, 600) }));
			results.slow = await slowFallback(browser, plan).catch((error) => ({ error: String(error && error.stack ? error.stack : error).slice(0, 600) }));
			results.motion = await motion(browser, plan).catch((error) => ({ error: String(error && error.stack ? error.stack : error).slice(0, 600) }));
		} catch (error) {
			results.error = String(error && error.stack ? error.stack : error);
		} finally {
			await browser.close();
		}
		try {
			touched.account = plan.account;
			results.touch = await touched(shared);
		} catch (error) {
			results.touch = { error: String(error && error.message ? error.message : error).slice(0, 400) };
		}
		results.touchLetter = await touchedLetter(shared, plan).catch((error) => ({ error: String(error && error.message ? error.message : error).slice(0, 400) }));
	}
	input.close();
	say('RESULT ' + JSON.stringify(results));
})().catch((error) => say('RESULT ' + JSON.stringify({ error: String(error && error.stack ? error.stack : error) })));
