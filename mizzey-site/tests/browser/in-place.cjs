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
 * Fills the Create an account form; the scenario's plan names the fields. With script on, the terms and the privacy
 * policy are opened, read to the end and agreed to, which ticks the box (the owner's ruling of 7 December 2026); the
 * row notes whether I agree was disabled before the end. Without script the box is ticked.
 */
async function fillRegister(page, plan, email, row) {
	await page.fill('form.register input[name="email"]', email);
	await openFold(page);
	if (await page.locator('form.register input[name="password"]').count()) {
		await page.fill('form.register input[name="password"]', plan.password);
	}
	if (await page.locator('form.register input[name="' + plan.phone + '"]').count()) {
		await page.fill('form.register input[name="' + plan.phone + '"]', plan.phones[email]);
	}
	if (row) {
		row.policies = [];
		await page.click('form.register a[data-mizzey-policy]');
		for (let i = 0; i < 2; i += 1) {
			const dialog = page.locator('dialog[id^="mizzey-policy-"][open]');
			await dialog.waitFor({ state: 'visible', timeout: 10000 });
			const id = await dialog.getAttribute('id');
			const agree = dialog.locator('[data-mizzey-policy-agree]');
			const before = await agree.isDisabled();
			// I agree is enabled at once when the whole text fits: the shopper is already at its end.
			const overflows = await dialog.locator('[data-mizzey-policy-text]').evaluate((text) => text.scrollHeight - text.clientHeight > 2);
			await dialog.locator('[data-mizzey-policy-text]').evaluate((text) => {
				text.scrollTop = text.scrollHeight;
			});
			await page.waitForFunction((sel) => !document.querySelector(sel).disabled, '#' + id + ' [data-mizzey-policy-agree]', { timeout: 10000 });
			row.policies.push({ id, disabledBefore: before, overflows });
			await agree.click();
			await page.waitForFunction((sel) => !document.querySelector(sel).open, '#' + id, { timeout: 10000 });
		}
		row.boxTicked = await page.locator('form.register input[name="' + plan.terms + '"]').isChecked();
	} else {
		await page.check('form.register input[name="' + plan.terms + '"]');
	}
	// Older than the signup check's minimum age.
	await wait(4000);
}

/** Opens the name and phone row when it is folded (script on); without script the fields are already open. */
async function openFold(page) {
	const toggle = page.locator('form.register .mizzey-auth__more-toggle');
	if ((await toggle.count()) && (await toggle.isVisible()) && 'false' === (await toggle.getAttribute('aria-expanded'))) {
		await toggle.click();
	}
}

/** The rules of the strength list ticked for a password typed. */
async function ticked(page, field, value) {
	await page.fill('#' + field, '');
	await page.type('#' + field, value, { delay: 5 });
	return page.evaluate((id) => {
		const box = document.querySelector('[data-mizzey-strength="' + id + '"]');
		return { met: [...box.querySelectorAll('[data-rule].is-met')].map((item) => item.dataset.rule).sort(), level: box.dataset.level };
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
	await page.goto(plan.account, { waitUntil: 'domcontentloaded' });
	const start = count.loads;

	// The tab: no load, the address says the tab, a reload lands on it.
	await page.click('[data-mizzey-auth-tab="register"]');
	await page.waitForSelector('form.register', { state: 'visible', timeout: 10000 });
	row.tabLoads = count.loads - start;
	row.tabAddress = new URL(page.url()).searchParams.get('tab');

	// The member card shows the name typed on Create an account, and "Your name" on any other tab.
	const cardName = () => page.locator('[data-mizzey-auth-card-name]').first().innerText();
	await openFold(page);
	await page.fill('form.register input[name="mizzey_name"]', 'Noor Hassan');
	row.nameTyped = (await cardName()).trim();
	await page.click('[data-mizzey-auth-tab="sign-in"]');
	row.nameOther = (await cardName()).trim();
	row.nameDefault = await page.locator('[data-mizzey-auth-card-name]').first().getAttribute('data-mizzey-auth-card-name');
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

	// The strength list ticks each rule as it is met.
	row.strengthShort = await ticked(page, 'reg_password', 'qzvkwpj');
	row.strengthLetters = await ticked(page, 'reg_password', 'qzvkwpjx');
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
	row.focusConfirmed = await page.evaluate(() => !!document.activeElement && document.activeElement.hasAttribute('data-mizzey-focus'));
	row.history = await page.evaluate(() => history.length);

	// The header's account link turns signed in once the flight lands.
	row.headerSwapped = await page
		.waitForSelector('a.mizzey-header__account--named', { state: 'attached', timeout: 15000 })
		.then(() => true, () => false);
	row.headerLoads = count.loads - before;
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
	await page.waitForSelector('a.mizzey-header__account--named', { state: 'attached', timeout: 20000 }).catch(() => null);
	row.linkLoads = count.loads - before;
	row.linkSignedIn = (await page.locator('a.mizzey-header__account--named').count()) > 0;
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
	row.headerSwapped = await page.waitForSelector('a.mizzey-header__account--named', { state: 'attached', timeout: 3000 }).then(() => true, () => false);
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
		for (const target of ['form[data-mizzey-auth-form="sign-in"] input[name="username"]', 'form[data-mizzey-auth-form="sign-in"] [data-mizzey-auth-show]', '[data-mizzey-auth-tab="register"]', 'form.register input[name="email"]']) {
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

/** The fold's geometry and state, read in the page. */
function foldState() {
	const form = document.querySelector('form.register');
	const more = form.querySelector('[data-mizzey-auth-more]');
	const rowP = more.querySelector('.mizzey-auth__more-row');
	const toggle = more.querySelector('.mizzey-auth__more-toggle');
	const fields = document.getElementById(toggle.getAttribute('aria-controls'));
	const box = (el) => el.getBoundingClientRect();
	const submit = form.querySelector('[type="submit"][name="register"]');
	const before = more.previousElementSibling;
	const style = getComputedStyle(toggle);
	const field = (id) => document.getElementById(id).closest('.mizzey-field') || document.getElementById(id);
	const state = {
		label: toggle.innerText.trim(),
		expanded: toggle.getAttribute('aria-expanded'),
		fieldsHidden: fields.hidden && box(fields).height === 0,
		rowShown: !rowP.hidden && box(rowP).height > 0,
		linkLook: style.textDecorationLine.includes('underline') && style.backgroundColor === 'rgba(0, 0, 0, 0)',
		toggleHeight: Math.round(box(toggle).height),
		gapAbove: Math.round(box(rowP).top - box(before).bottom),
		gapToSubmit: Math.round(box(submit).top - box(more).bottom),
	};
	if (!fields.hidden) {
		const name = box(field('reg_mizzey_name'));
		const phone = box(field('reg_billing_phone'));
		state.fields = [...fields.querySelectorAll('input:not([type="hidden"])')].map((input) => input.id);
		state.toggleToName = Math.round(name.top - box(rowP).bottom);
		state.nameToPhone = Math.round(phone.top - name.bottom);
		state.phoneToSubmit = Math.round(box(submit).top - phone.bottom);
	}
	return state;
}

/** The focused element and whether it shows a ring. */
function focusState() {
	const el = document.activeElement;
	const style = getComputedStyle(el);
	return {
		active: el.classList.contains('mizzey-auth__more-toggle') ? 'toggle' : el.id || el.tagName,
		activeTag: el.tagName.toLowerCase(),
		expanded: document.querySelector('.mizzey-auth__more-toggle').getAttribute('aria-expanded'),
		ring: el.matches(':focus-visible'),
		outline: style.outlineStyle === 'none' ? 0 : parseFloat(style.outlineWidth) || 0,
	};
}

/** The member card's email line. */
function cardState() {
	const line = document.querySelector('[data-mizzey-auth-card-email]');
	const card = document.querySelector('.mizzey-auth__member');
	if (!line || !card) {
		return { shown: false };
	}
	const style = getComputedStyle(line);
	const box = card.getBoundingClientRect();
	const lineBox = line.getBoundingClientRect();
	const name = document.querySelector('[data-mizzey-auth-card-name]').getBoundingClientRect();
	return {
		shown: box.width > 0 && box.height > 0 && style.display !== 'none',
		email: line.textContent,
		cut: line.scrollWidth > line.clientWidth,
		overflow: style.textOverflow,
		direction: style.direction,
		bidi: style.unicodeBidi,
		size: style.fontSize,
		line: style.lineHeight,
		height: Math.round(lineBox.height),
		nameToEmail: Math.round(lineBox.top - name.bottom),
		card: { width: Math.round(box.width), height: Math.round(box.height) },
	};
}

/**
 * The folded name and phone row (the owner's ruling of 8 December 2026), in Chromium and in WebKit with touch, at 390
 * and 1440, in English and Arabic: closed at first, opened from the keyboard onto Your name, after a click or a tap
 * the focus stays on the row with no ring; the card's email line as typed. Then, in Chromium, a phone in use: the
 * answer keeps the row open on the error.
 */
async function folded(shared, plan) {
	const out = { views: [] };
	const long = 'a.very.long.address.for.the.member.card.' + 'x'.repeat(30) + '@example.test';
	for (const engine of ['chromium', 'webkit']) {
		const browser = 'chromium' === engine ? await shared.pw.chromium.launch(shared.launch) : await shared.pw.webkit.launch({ headless: true });
		try {
			for (const width of [390, 1440]) {
				for (const lang of ['en', 'ar']) {
					const view = { engine, width, lang };
					try {
						const context = await browser.newContext({ hasTouch: 'webkit' === engine, viewport: { width, height: 900 } });
						const page = await context.newPage();
						const base = 'ar' === lang ? plan.accountAr : plan.account;
						await page.goto(base + (base.includes('?') ? '&' : '?') + 'tab=register', { waitUntil: 'domcontentloaded' });
						await page.waitForSelector('form.register .mizzey-auth__more-row:not([hidden])', { timeout: 10000 });
						view.start = await page.evaluate(foldState);
						view.card = await page.evaluate(cardState);
						view.card.empty = view.card.email;
						const toggle = page.locator('form.register .mizzey-auth__more-toggle');
						if ('chromium' === engine) {
							await toggle.focus();
							await page.keyboard.press('Enter');
							await wait(150);
							view.keyboard = await page.evaluate(focusState);
							view.open = await page.evaluate(foldState);
							await toggle.click();
							await toggle.click();
							await wait(150);
							view.click = await page.evaluate(focusState);
						} else {
							await toggle.tap();
							await wait(200);
							view.tap = await page.evaluate(focusState);
							view.open = await page.evaluate(foldState);
						}
						await page.fill('form.register input[name="email"]', long);
						Object.assign(view.card, await page.evaluate(cardState), { empty: view.card.empty, typed: long });
						await page.click('[data-mizzey-auth-tab="sign-in"]');
						await wait(150);
						view.card.otherTab = await page.evaluate(() => getComputedStyle(document.querySelector('[data-mizzey-auth-card-email]')).display);
						await page.click('[data-mizzey-auth-tab="register"]');
						await context.close();
					} catch (error) {
						view.error = String(error && error.message ? error.message : error).slice(0, 300);
					}
					out.views.push(view);
				}
			}
			if ('chromium' === engine) {
				const context = await browser.newContext();
				const page = await context.newPage();
				await page.goto(plan.account + (plan.account.includes('?') ? '&' : '?') + 'tab=register', { waitUntil: 'domcontentloaded' });
				// A value typed then the tab changed: the row stays open.
				await openFold(page);
				await page.fill('form.register input[name="mizzey_name"]', 'Noor');
				await page.click('[data-mizzey-auth-tab="sign-in"]');
				await page.click('[data-mizzey-auth-tab="register"]');
				out.reload = await page.evaluate(focusState);
				// A phone already in use: the answer comes back with the row open on the error.
				const phone = plan.phones[plan.emails.script];
				plan.phones[plan.emails.fold] = phone;
				await fillRegister(page, plan, plan.emails.fold, {});
				const answered = page.waitForResponse((response) => response.request().method() === 'POST', { timeout: 20000 });
				await page.click('form.register [type="submit"][name="register"]');
				await answered;
				await page.waitForSelector('#reg_billing_phone[aria-invalid="true"]', { state: 'attached', timeout: 15000 }).catch(() => null);
				await wait(400);
				out.kept = await page.evaluate(() => ({
					expanded: document.querySelector('.mizzey-auth__more-toggle').getAttribute('aria-expanded'),
					phoneError: document.getElementById('reg_billing_phone').getAttribute('aria-invalid') === 'true' && document.getElementById('reg_billing_phone').getBoundingClientRect().height > 0,
					message: (document.getElementById('reg_billing_phone').closest('.mizzey-field') || document.body).innerText.trim().slice(0, 200),
					attention: [...document.querySelectorAll('[data-mizzey-auth-attention]')].map((n) => n.innerText.trim()).join(''),
					notices: [...document.querySelectorAll('.mizzey-auth__notice-text')].filter((n) => n.innerText.trim() !== '').length,
				}));
				await context.close();
			}
		} finally {
			await browser.close();
		}
	}
	return out;
}

async function withoutScript(browser, plan) {
	const row = { email: plan.emails.plain };
	const context = await browser.newContext({ javaScriptEnabled: false });
	const { page, count } = await counted(context);
	await page.goto(plan.account, { waitUntil: 'domcontentloaded' });
	await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.click('[data-mizzey-auth-tab="register"]')]);
	row.tab = new URL(page.url()).searchParams.get('tab');
	row.fold = await page.evaluate(() => {
		const name = document.getElementById('reg_mizzey_name');
		const phone = document.getElementById('reg_billing_phone');
		const shown = (el) => !!el && el.getBoundingClientRect().height > 0;
		return { rowHidden: !shown(document.querySelector('.mizzey-auth__more-row')), fieldsShown: shown(name) && shown(phone) };
	});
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
	if (shared) {
		results.fold = await folded(shared, plan).catch((error) => ({ error: String(error && error.stack ? error.stack : error).slice(0, 600) }));
	}
	process.stdout.write('RESULT ' + JSON.stringify(results) + '\n');
	input.close();
})();
