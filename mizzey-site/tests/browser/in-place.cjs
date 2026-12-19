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

	// Create an account asks no name and no phone (the owner's ruling of 13 December 2026); the card says "Your name".
	row.noNameFields = (await page.locator('form.register input[name="mizzey_name"], form.register input[name="' + plan.phone + '"], [data-mizzey-auth-more]').count());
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
	// C1-Account-Motion-Additions: First name of Complete your profile holds the focus.
	row.focusConfirmed = await page.evaluate(() => !!document.activeElement && document.activeElement.id === 'mizzey_first_name' && !!document.activeElement.closest('[data-mizzey-confirmed]'));
	row.history = await page.evaluate(() => history.length);

	// The header's account link turns signed in once the flight lands.
	row.headerSwapped = await page
		.waitForSelector('.mizzey-header__account--named', { state: 'attached', timeout: 15000 })
		.then(() => true, () => false);
	row.headerLoads = count.loads - before;

	// Complete your profile (ruling 2): name and phone, in place. A phone another account holds is refused with one
	// sentence under the field and the typed name stays; Skip for now saves the name and leads to My account.
	const step = page.locator('form[data-mizzey-profile-step]');
	row.stepShown = await step.isVisible();
	row.stepFields = await page.evaluate(() => [...document.querySelectorAll('form[data-mizzey-profile-step] input:not([type="hidden"])')].map((i) => i.name));
	row.stepReturn = await page.locator('form[data-mizzey-profile-step] input[name="' + plan.profileReturn + '"]').count();
	row.stepSkip = await page.locator('form[data-mizzey-profile-step] button[value="skip"]').count();
	const stepLoads = count.loads;
	// The name is required (the owner's ruling of 14 December 2026, C1-Sign-Up-Flow 4): Save and continue with both
	// names empty is refused in place, one sentence under each name field, the first name taking the focus.
	await page.click('form[data-mizzey-profile-step] button[value="save"]');
	await page.waitForSelector('#mizzey_last_name[aria-invalid="true"]', { timeout: 15000 }).catch(() => null);
	row.namesRefused = await page.evaluate(() => {
		const said = (id) => (document.getElementById(id + '-message') || { innerText: '' }).innerText.trim();
		return {
			first: said('mizzey_first_name'),
			last: said('mizzey_last_name'),
			phoneInvalid: document.getElementById('mizzey_profile_phone').getAttribute('aria-invalid') === 'true',
			focus: document.activeElement ? document.activeElement.id : '',
		};
	});
	row.namesLoads = count.loads - stepLoads;
	await page.fill('#mizzey_first_name', 'Noor');
	await page.fill('#mizzey_last_name', 'Hassan');
	await page.fill('#mizzey_profile_phone', plan.heldPhone);
	// The card prints the name a letter at a time, about 40 ms a letter (board 5.3), so it is read once printed.
	await page.waitForFunction(() => 'Noor' === document.querySelector('[data-mizzey-auth-card-name]').innerText.trim(), null, { timeout: 3000 }).catch(() => null);
	row.cardLive = (await page.locator('[data-mizzey-auth-card-name]').first().innerText()).trim();
	await page.click('form[data-mizzey-profile-step] button[value="save"]');
	await page.waitForSelector('#mizzey_profile_phone[aria-invalid="true"]', { timeout: 15000 }).catch(() => null);
	row.refused = await page.evaluate(() => {
		const phone = document.getElementById('mizzey_profile_phone');
		const field = phone.closest('.mizzey-field');
		const message = field.querySelector('.mizzey-field__message');
		return {
			invalid: phone.getAttribute('aria-invalid') === 'true',
			message: message.innerText.trim(),
			messageColor: getComputedStyle(message.querySelector('.mizzey-field__message-text') || message).color,
			border: getComputedStyle(phone).borderTopColor,
			name: document.getElementById('mizzey_first_name').value,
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
	}
	process.stdout.write('RESULT ' + JSON.stringify(results) + '\n');
	input.close();
})();
