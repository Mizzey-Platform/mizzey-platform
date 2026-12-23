/** specs/069 slice 7 (C1-Profile-Reorganised, D-41) and 068 slice 5. Invoked by t155 while its synthetic users exist. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { loadPlaywright } = require('./_theme-preview.cjs');
const { answer, fail } = require( './_answer.cjs' );

(async () => {
    const plan = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
    const { pw, launch } = loadPlaywright();
    const artifacts = path.join(os.tmpdir(), 'mizzey-t155');
    fs.mkdirSync(artifacts, { recursive: true });
    const results = [];
    for (const fixture of plan.pages) {
        const browser = await pw[fixture.engine].launch(fixture.engine === 'chromium' ? launch : { headless: true });
        const context = await browser.newContext({ viewport: { width: fixture.width, height: 960 }, hasTouch: true, reducedMotion: 'no-preference' });
        try {
            const consent = { name: 'mizzey_consent', value: 'denied', url: fixture.cookie.url };
            await context.addCookies([fixture.cookie, consent]);
            const page = await context.newPage();
            const lane = fixture.engine + '-' + fixture.width + '-' + fixture.lang;
            const shot = async (state) => {
                // In-place announcements are inserted after 100/120ms; allow that layout to settle before capture.
                await page.waitForTimeout(250);
                return page.locator('[data-mizzey-profile]').screenshot({ path: path.join(artifacts, lane + '-' + state + '.png'),
                    animations: 'disabled', style: '.mizzey-header, .mizzey-tabbar { visibility: hidden !important; }' });
            };
            const measure = (selector) => page.locator(selector).first().evaluate((element) => {
                const rect = element.getBoundingClientRect(), style = getComputedStyle(element);
                return { width: Math.round(rect.width), height: Math.round(rect.height), padding: style.padding,
                    font: style.fontSize, line: style.lineHeight };
            });
            // 069 slice 7 design fixes (8 December 2026): Concept A, then C1-Account-Phone and -Desktop.
            const en = fixture.lang === 'en', phone = fixture.width < 1024, MUTED = 'rgb(91, 100, 128)';
            const box = (selector, scope = page) => scope.locator(selector).first().evaluate((element) => {
                const rect = element.getBoundingClientRect(), style = getComputedStyle(element);
                return { top: rect.top, bottom: rect.bottom, width: rect.width, height: rect.height, shown: rect.width > 0 && rect.height > 0,
                    radius: style.borderTopLeftRadius, padding: style.padding, shadow: style.boxShadow, background: style.backgroundColor,
                    type: style.fontSize + '/' + Math.round(parseFloat(style.lineHeight)) + 'px ' + style.fontWeight, weight: style.fontWeight, color: style.color,
                    end: parseFloat(getComputedStyle(element).direction === 'rtl' ? style.paddingLeft : style.paddingRight),
                    lines: (() => { const range = document.createRange(); range.selectNodeContents(element);
                        return new Set([...range.getClientRects()].filter((r) => r.width > 1).map((r) => Math.round(r.bottom / 8))).size; })() };
            });
            const gap = (upper, lower) => Math.round(lower.top - upper.bottom);
            // Item 10: the current section's pill stays in view on the phone rail.
            const pillInView = () => page.evaluate(() => {
                const rail = document.querySelector('.mizzey-account-nav__links'), pill = rail && rail.querySelector('[aria-current="page"]');
                if (!rail || !pill) return false;
                const outer = rail.getBoundingClientRect(), inner = pill.getBoundingClientRect();
                return inner.left >= outer.left - 1 && inner.right <= outer.right + 1;
            });
            // Items 1 and 2: one Show per password field, no WooCommerce eye, and the end room for Show (88, 120 with the icon).
            const passwords = async (scope, label) => {
                const fields = await page.locator(scope + ' input[type="password"]').evaluateAll((inputs) => inputs.map((input) => {
                    const style = getComputedStyle(input);
                    return { id: input.id, end: parseFloat(style.direction === 'rtl' ? style.paddingLeft : style.paddingRight),
                        status: input.closest('.mizzey-field').classList.contains('mizzey-field--status') };
                }));
                assert.ok(fields.length > 0, label + ': password fields');
                for (const field of fields) assert.equal(field.end, field.status ? 120 : 88, label + ': end room of ' + field.id);
                assert.equal(await page.locator(scope + ' .show-password-input:visible').count(), 0, label + ': no WooCommerce eye');
                return fields;
            };
            const hubLink = async () => {
                await page.goto(fixture.hub);
                return (await page.locator('[data-mizzey-profile-missing] a').first().textContent()).trim();
            };
            assert.equal(await hubLink(), fixture.labels.both, 'hub notice: both missing');
            // Account fixes 6: one sentence (no bold title), the action at 500, and a link to the phone field (the focus
            // itself is checked in account-unit.cjs: this user's Profile shows the code step). Sign-up review S2 (the
            // C1-Sign-Up-Flow board): the white card takes the width of the hub's column, and each tinted row fills the
            // card inside its padding.
            const note = await page.locator('[data-mizzey-profile-missing]').evaluate((holder) => {
                const row = holder.querySelector('.mizzey-notice'), action = holder.querySelector('.mizzey-notice__action');
                const cs = getComputedStyle(holder), inner = holder.getBoundingClientRect().width - parseFloat(cs.paddingInlineStart) - parseFloat(cs.paddingInlineEnd);
                return { titles: holder.querySelectorAll('strong').length, weight: getComputedStyle(action).fontWeight,
                    card: Math.round(holder.getBoundingClientRect().width), column: Math.round(holder.parentElement.getBoundingClientRect().width),
                    row: Math.round(row.getBoundingClientRect().width), inner: Math.round(inner), hash: new URL(action.href).hash };
            });
            assert.deepEqual([note.titles, note.weight, note.card, note.row, note.hash], [0, '500', note.column, note.inner, '#account_first_name'], 'note card: one sentence, 500, the card at column width, the row inside its padding, the name prompt first');
            let documents = 0;
            page.on('request', (request) => { if (request.isNavigationRequest() && request.frame() === page.mainFrame()) documents++; });
            // Account fixes 1 (13 December 2026): the save is posted to the form's own address, never to the hidden
            // field named "action" ("/edit-account/[object HTMLInputElement]").
            // In Arabic the form's address carries WPML's slug (edit-account-ar) while this page was opened by the
            // English one; both reach the same endpoint.
            const posts = [];
            page.on('request', (request) => { if (request.method() === 'POST') posts.push(new URL(request.url()).pathname); });
            await page.goto(fixture.url);
            await page.locator('[data-mizzey-code-enhanced]').waitFor();
            await shot('code-default');
            const codeGeometry = await measure('.mizzey-code-step');
            // No name yet: the member card shows "Member since" only, never the email (the owner's ruling of 13 December 2026).
            const memberCard = page.locator('.mizzey-auth__member').first();
            assert.equal(await memberCard.locator('.mizzey-auth__member-name').count(), 0, 'member card without a name prints no name line');
            assert.ok(!(await memberCard.textContent()).includes(fixture.email), 'member card never prints the email');
            assert.equal(await memberCard.locator('.mizzey-hub__since').count(), 1, 'member card shows Member since');
            // Items 4, 5, 6 and 9: the eyebrow in the card, no page title above it, the kept-email line, radius 24, one line each.
            const card = await box('.mizzey-code-step'), eyebrow = await box('.mizzey-code-step__eyebrow'), title = await box('.mizzey-code-step__title');
            const stays = await box('.mizzey-code-step__stays');
            assert.equal(card.radius, '24px', 'code card radius 24');
            assert.equal(eyebrow.color, MUTED, 'eyebrow muted'); assert.equal(eyebrow.weight, '500', 'eyebrow 500');
            if (en) assert.equal(eyebrow.type, '13px/20px 500', 'eyebrow 13/20 500');
            assert.ok(eyebrow.top >= card.top && eyebrow.bottom <= title.top, 'eyebrow inside the card, above its title');
            assert.equal(gap(eyebrow, title), 16, 'eyebrow 16 above the title');
            assert.deepEqual(await page.evaluate(() => [...document.querySelectorAll('h1')].filter((h) => h.getBoundingClientRect().height > 0)
                .map((h) => !!h.closest('.mizzey-code-step'))), [true], 'no page title above the code card');
            assert.equal(stays.color, MUTED, 'kept-email line muted'); assert.equal(stays.weight, '400');
            if (en) assert.equal(stays.type, '14px/22px 400', 'kept-email line 14/22');
            // The wait line shows only while a new code is held back (the fixture's step may already be past its wait).
            const waiting = (await page.locator('.mizzey-code__wait').count()) > 0;
            for (const selector of ['.mizzey-code-step__eyebrow', '.mizzey-code-step__title', ...(waiting ? ['.mizzey-code__wait'] : []), '.mizzey-code__cancel']) {
                assert.equal((await box(selector)).lines, 1, selector + ' on one line');
            }
            if (!en) {
                assert.equal((await page.locator('.mizzey-code-step__title').textContent()).trim(), 'تحقّق من بريدك');
                assert.equal((await page.locator('.mizzey-code__cancel').textContent()).trim(), 'استخدام بريد آخر');
                if (waiting) assert.ok((await page.locator('.mizzey-code__wait').textContent()).includes('خلال'), 'wait reads خلال');
            }
            if (phone) assert.equal(await pillInView(), true, 'Profile pill in view on load');
            const boxGeometry = await measure('.mizzey-code__box');
            const ltr = (selector) => page.locator(selector).first().evaluate((element) => getComputedStyle(element).direction);
            assert.equal(await ltr('#mizzey-code-input'), 'ltr', 'code reads left to right');
            if (fixture.width >= 1024) assert.equal(codeGeometry.width, 520, 'desktop code panel 520');
            else assert.equal(codeGeometry.padding.split(' ')[0], '20px', 'phone code card padding 20');
            const input = page.locator('#mizzey-code-input');
            await input.fill('493');
            await shot('code-typing');
            // Hold the response long enough to inspect the busy state, while the request itself is sent only once.
            await page.route('**/edit-account/', async (route) => {
                // A page closed while the answer is held (a failed check above) must not hide that check's own error.
                try {
                    const response = await route.fetch();
                    await new Promise((resolve) => setTimeout(resolve, 500));
                    await route.fulfill({ response });
                } catch (error) { /* the context closed */ }
            }, { times: 1 });
            await input.fill('111111');
            await page.locator('.mizzey-code.is-checking').waitFor();
            await shot('code-checking');
            await page.locator('[data-mizzey-code-notice="wrong"]').waitFor();
            await shot('code-wrong');
            if (phone) assert.equal(await pillInView(), true, 'Profile pill in view after an in-place answer');
            assert.equal(await page.locator('.mizzey-code__box').count(), 6);
            // K-5: the full row's ring is the keyboard's only; a tap on the kept code leaves no ring.
            assert.equal((await input.inputValue()).length, 6, 'the wrong code stays in the row');
            const rowRing = () => page.locator('.mizzey-code__boxes').evaluate((row) => getComputedStyle(row).outlineStyle);
            await input.tap();
            assert.equal(await rowRing(), 'none', 'a tap on the code row gives it no ring');
            await page.keyboard.press('Shift+Tab');
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement.id), 'mizzey-code-input', 'Tab brings the code field back');
            assert.notEqual(await rowRing(), 'none', 'the keyboard rings the code row');
            await input.tap();
            assert.equal(await rowRing(), 'none', 'a tap after the keyboard takes the row ring away');
            await page.locator('#mizzey-code-input').fill('493817');
            await page.locator('input[name="account_email"]').waitFor();
            await shot('email-confirmed');
            // C1-Profile-Reorganised (D-41): four cards, each its own form and its own Save. The page frame is
            // C1-Account-Phone and -Desktop: member card and pills above the title on a phone, gutters 16.
            assert.equal(documents, 1, 'code answers in place');
            const cardOf = (name) => '[data-mizzey-profile-card="' + name + '"]';
            const formOf = (name) => '[data-mizzey-profile-form="' + name + '"]';
            const saveOf = (name) => page.locator(formOf(name) + ' [data-mizzey-profile-save]');
            const isQuiet = async (name) => (await saveOf(name).getAttribute('aria-disabled')) === 'true';
            const send = async (name) => {
                const previous = await page.locator('[data-mizzey-profile]').elementHandle();
                await saveOf(name).tap();
                await page.waitForFunction((old) => !old.isConnected, previous);
            };
            const noRing = async (label) => assert.equal(await page.evaluate(() => document.activeElement.matches(':focus-visible')), false, label + ': no ring after a tap');
            // Board 5.4, per card: the word gives way to a drawn tick and the changed fields take the ring at once, the
            // notice waits 320 ms, and by 1,500 ms the word is back and Save is quiet again.
            const moment = (name) => page.evaluate((name) => new Promise((resolve, reject) => {
                const started = performance.now();
                let at = null, seen = null;
                const step = () => {
                    const now = performance.now();
                    const button = document.querySelector('[data-mizzey-profile-form="' + name + '"] [data-mizzey-profile-save]');
                    if (at === null && button && button.classList.contains('is-saved')) {
                        at = now;
                        const card = button.closest('[data-mizzey-profile-card]'), before = card.previousElementSibling;
                        const notice = card.querySelector('[data-mizzey-profile-success]') || (before && before.matches('[data-mizzey-profile-success]') ? before : null);
                        const fade = notice ? notice.getAnimations().find((animation) => animation.effect.getTiming().delay > 0) : null;
                        seen = { fields: button.form.querySelectorAll('input.is-saved').length, tick: !!button.querySelector('.mizzey-button__tick'),
                            ring: [...button.form.querySelectorAll('input.is-saved')].every((input) => getComputedStyle(input).animationName === 'mizzey-confirmed-saved'),
                            delay: fade ? fade.effect.getTiming().delay : null, opacity: notice ? parseFloat(getComputedStyle(notice).opacity) : null };
                    }
                    if (at !== null && button && !button.classList.contains('is-saved')) {
                        resolve({ ...seen, back: Math.round(now - at), quiet: button.getAttribute('aria-disabled') });
                        return;
                    }
                    if (now - started > 10000) { reject(new Error('no saved moment on ' + name)); return; }
                    requestAnimationFrame(step);
                };
                step();
            }), name);
            const checkMoment = (found, name, fields) => {
                assert.equal(found.tick, true, name + ': the tick replaces the word');
                assert.equal(found.fields, fields, name + ': the changed fields glow');
                assert.equal(found.ring, true, name + ': the glow is mizzey-confirmed-saved');
                assert.equal(found.delay, 320, name + ': the notice arrives from 320 ms');
                assert.ok(found.opacity < 0.2, name + ': the notice is not shown yet as the tick starts (' + found.opacity + ')');
                assert.ok(found.back >= 1400 && found.back <= 2600, name + ': the word is back by about 1,500 ms (' + found.back + ')');
                assert.equal(found.quiet, 'true', name + ': Save quiet again');
            };
            const cards = () => page.evaluate(() => Object.fromEntries([...document.querySelectorAll('[data-mizzey-profile-card]')].map((card) => {
                const rect = card.getBoundingClientRect(), style = getComputedStyle(card);
                return [card.dataset.mizzeyProfileCard, { left: Math.round(rect.left), right: Math.round(rect.right), top: Math.round(rect.top),
                    bottom: Math.round(rect.bottom), width: Math.round(rect.width), height: Math.round(rect.height),
                    padding: style.paddingTop, radius: style.borderTopLeftRadius, background: style.backgroundColor }];
            })));
            const pageTitle = await box('.mizzey-account__title');
            if (phone) {
                const rail = await box('.mizzey-account-nav');
                assert.ok(pageTitle.shown && rail.bottom <= pageTitle.top, 'member card and pills above the title');
                assert.equal(gap(await box('.mizzey-account-nav__links'), pageTitle), 16, 'pills rail 16 above the title');
                if (en) assert.equal(pageTitle.type, '25px/33px 900', 'title 25/33 900 (C1-Profile-Reorganised, phone)');
                assert.equal(await page.locator('.mizzey-account h1').count(), 1, 'one page title');
            } else {
                assert.equal(await page.locator('.mizzey-account__title').isVisible(), true, 'desktop title above the cards');
                if (en) assert.equal(pageTitle.type, '31px/39px 900', 'desktop title 31/39 900');
            }
            assert.equal(await page.locator('[data-mizzey-profile-card]').count(), 4, 'four cards');
            assert.deepEqual(await page.locator('[data-mizzey-profile-form]').evaluateAll((forms) => forms.map((form) => [form.dataset.mizzeyProfileForm,
                !!form.querySelector('[name="save-account-details-nonce"]'), form.querySelector('[name="mizzey_profile_card"]').value])),
                [['details', true, 'details'], ['signin', true, 'signin'], ['news', true, 'news'], ['password', true, 'password']], 'each card posts on its own, with its nonce');
            for (const name of ['details', 'signin', 'password']) assert.equal(await isQuiet(name), true, name + ': Save quiet until the card changes');
            assert.equal(await page.locator('[data-mizzey-profile] [aria-live="polite"]:not(.mizzey-strength__words)').count(), 1, 'one polite live region');
            // Personal details saves alone, in place; what Sign-in holds typed stays typed and unsaved.
            const lanePhone = '100155' + String(plan.pages.indexOf(fixture)).padStart(4, '0');
            await page.locator('#account_first_name').tap();
            await page.locator('#account_first_name').fill('Browser Nour');
            assert.equal(await isQuiet('details'), false, 'Personal Save wakes on a change');
            assert.equal(await isQuiet('signin'), true, 'Sign-in Save stays quiet');
            await page.locator('#account_last_name').fill('Hassan');
            await page.locator('#account_display_name').fill('Browser Nour');
            await page.locator('#billing_phone').fill(lanePhone);
            assert.equal(await isQuiet('signin'), false, 'Sign-in Save wakes on its own change');
            await page.waitForTimeout(400);
            assert.deepEqual(await saveOf('password').evaluate((button) => [getComputedStyle(button).backgroundColor, getComputedStyle(button).color]),
                ['rgb(238, 241, 250)', MUTED], 'quiet Save: the soft fill and muted words');
            const before = posts.length;
            let watching = moment('details');
            await saveOf('details').tap();
            checkMoment(await watching, 'details', 3);
            await shot('details-saved');
            assert.ok(posts.length === before + 1 && posts.slice(before).every((address) => /\/edit-account(-ar)?\/$/.test(address)), 'one post, to the form address: ' + posts.join(', '));
            assert.equal(documents, 1, 'Personal saves in place');
            await noRing('Personal Save');
            assert.equal((await page.locator('#billing_phone').inputValue()).replace(/\s/g, ''), lanePhone, 'the phone typed in Sign-in stays typed');
            assert.equal(await isQuiet('signin'), false, 'and Sign-in still has its change to save');
            assert.equal((await page.locator('.mizzey-auth__member-name').first().textContent()).trim(), 'Browser Nour Hassan', 'the name replaces the email');
            const detailsNotice = await page.locator('[data-mizzey-profile-success="details"]').evaluate((notice) => {
                const card = notice.nextElementSibling, n = notice.getBoundingClientRect(), c = card.getBoundingClientRect(), rtl = getComputedStyle(notice).direction === 'rtl';
                return { card: card.dataset.mizzeyProfileCard, gap: Math.round(c.top - n.bottom), width: Math.round(n.width), height: Math.round(n.height),
                    end: Math.round(rtl ? n.left - c.left : c.right - n.right), weight: getComputedStyle(notice.querySelector('strong')).fontWeight };
            });
            assert.deepEqual([detailsNotice.card, detailsNotice.gap, detailsNotice.end, detailsNotice.weight], ['details', 16, 0, '700'], 'notice 16 above Personal, at the inline end, its title bold');
            if (!phone) assert.equal(detailsNotice.width, 400, 'desktop notice 400');
            if (!phone && en) assert.equal(detailsNotice.height, 56, 'notice 56');
            if (phone) assert.equal(await pillInView(), true, 'Profile pill in view after saving');
            // Sign-in: the phone in the +20 box takes the ten digits after +20 only, and saves alone.
            await page.locator('#billing_phone').fill('12');
            await send('signin');
            await page.locator('#billing_phone[aria-invalid="true"]').waitFor();
            if (en) assert.equal((await page.locator('#billing_phone-message').textContent()).trim(), 'Enter the 10 digits after +20.', 'phone error under the field');
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 1, 'only the phone is marked');
            assert.equal(await page.locator('[data-mizzey-profile-notice]').count(), 0, 'no error summary');
            await shot('signin-validation');
            await page.locator('#billing_phone').fill(lanePhone);
            watching = moment('signin');
            await saveOf('signin').tap();
            checkMoment(await watching, 'signin', 1);
            await page.locator('[data-mizzey-profile-success="signin"] + ' + cardOf('signin')).waitFor();
            assert.equal(documents, 1, 'Sign-in saves in place');
            // The built page against the board, after a fresh load (no notice standing).
            await page.goto(fixture.url);
            await page.locator(cardOf('password')).waitFor();
            let loads = documents;
            await page.waitForTimeout(400);
            const drawn = await cards();
            for (const [name, card] of Object.entries(drawn)) {
                assert.deepEqual([card.padding, card.radius, card.background], [phone ? '24px' : '32px', '24px', 'rgb(255, 255, 255)'], name + ': padding, radius 24, white');
            }
            assert.equal(drawn.details.top - Math.round((await box('.mizzey-account__title')).bottom), phone ? 16 : 24, 'first card under the title');
            assert.equal(drawn.signin.top - drawn.details.bottom, phone ? 16 : 24, 'Sign-in under Personal');
            assert.equal(drawn.news.top - drawn.signin.bottom, phone ? 16 : 24, 'Emails under Sign-in');
            if (phone) {
                for (const name of ['details', 'signin', 'news', 'password']) assert.deepEqual([drawn[name].left, drawn[name].width], [16, 358], name + ': 358 in 16 gutters');
                assert.equal(drawn.password.top - drawn.news.bottom, 16, 'Password after Emails');
                if (en) assert.deepEqual([drawn.details.height, drawn.signin.height, drawn.password.height], [524, 394, 168], 'phone card heights as drawn');
            } else {
                assert.deepEqual([drawn.details.width, drawn.signin.width, drawn.news.width, drawn.password.width], [732, 732, 732, 516], 'desktop columns 732 and 516');
                assert.equal(drawn.password.top, drawn.details.top, 'Password beside Personal');
                assert.equal(en ? drawn.password.left - drawn.details.right : drawn.details.left - drawn.password.right, 24, 'columns 24 apart');
                if (en) assert.deepEqual([drawn.details.height, drawn.signin.height, drawn.news.height, drawn.password.height], [414, 390, 210, 116], 'desktop card heights as drawn');
            }
            const heading = await box(cardOf('details') + ' h2'), line = await box(cardOf('details') + ' .mizzey-profile__text');
            assert.equal(gap(heading, line), 2, 'card line 2 under its title');
            assert.equal(line.color, MUTED, 'card line muted');
            if (en) assert.deepEqual([heading.type, line.type, (await box(cardOf('details') + ' .mizzey-field__label')).type], ['20px/28px 900', '13px/20px 400', '13px/20px 500'], 'card type as drawn');
            for (const [name, last, room] of [['details', '#account_display_name', 44], ['signin', '#billing_phone', 20]]) {
                const save = await box(formOf(name) + ' [data-mizzey-profile-save]');
                assert.deepEqual([Math.round(save.width), Math.round(save.height)], [120, 52], name + ': Save 120 by 52');
                if (en) assert.equal(gap(await box(last), save), room, `${name}: Save ${room} under the last field`);
                assert.equal(Math.round(drawn[name].bottom - save.bottom), phone ? 24 : 32, name + ': Save closes the card');
            }
            const prefix = await box('.mizzey-profile-step__prefix'), phoneBox = await box('#billing_phone');
            assert.deepEqual([Math.round(prefix.width), Math.round(prefix.height), prefix.background], [64, 56, 'rgb(238, 241, 250)'], '+20 box 64 by 56');
            assert.equal(Math.round(phoneBox.width), phone ? 238 : 596, 'phone field beside the +20 box');
            assert.equal(await ltr('#billing_phone'), 'ltr', 'phone reads left to right');
            assert.equal(await ltr('#account_email'), 'ltr', 'email reads left to right');
            assert.equal(Math.round((await box('#account_first_name')).height), 56, 'field 56');
            if (!phone) {
                const first = await box('#account_first_name'), last = await box('#account_last_name');
                assert.deepEqual([Math.round(first.width), Math.round(last.width)], [326, 326], 'names side by side, 326 each');
                assert.equal(first.top, last.top, 'names on one row');
            } else {
                assert.ok((await box('#account_last_name')).top > (await box('#account_first_name')).bottom, 'names stacked on a phone');
            }
            const track = await box('.mizzey-profile__switch .mizzey-switch__track'), row = await box('.mizzey-profile__news');
            assert.deepEqual([Math.round(track.width), Math.round(track.height)], [52, 32], 'switch 52 by 32');
            assert.equal(Math.round(track.top + track.height / 2), Math.round(row.top + row.height / 2), 'switch centred on its row');
            // 44 as drawn in English on desktop; on a phone a long address wraps its "Sent to" line, and Arabic's taller
            // lines grow the row with them.
            if (phone || !en) assert.ok(Math.round(row.height) >= 44, 'news row at least 44'); else assert.equal(Math.round(row.height), 44, 'news row 44');
            assert.equal(gap(row, await box('.mizzey-profile__news-status')), 16, 'news status line 16 under the row');
            const change = await box('[data-mizzey-profile-open]'), dots = await box('.mizzey-profile__dots');
            if (en) assert.deepEqual([Math.round(change.width), Math.round(change.height)], [186, 52], 'Change password 186 by 52');
            if (phone) assert.equal(gap(dots, change), 16, 'Change password 16 under the dots on a phone');
            else assert.equal(Math.round(change.top), Math.round((await box(cardOf('password') + ' h2')).top), 'Change password beside the title on desktop');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'no sideways scroll');
            if (phone) assert.equal(await pillInView(), true, 'Profile pill in view on the cards');
            const geometry = { cards: drawn };
            await shot('cards');
            // Personal details refuses an empty first name, under the field.
            await page.locator('#account_first_name').fill('');
            await send('details');
            await page.locator('#account_first_name[aria-invalid="true"]').waitFor();
            if (en) assert.equal((await page.locator('#account_first_name-message').textContent()).trim(), 'Enter your first name.', 'first name error under the field');
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 1, 'only the first name is marked');
            assert.equal(await page.locator('#account_last_name').inputValue(), 'Hassan');
            await shot('details-validation');
            assert.equal(documents, loads, 'the refusal answers in place');
            // Emails from Mizzey: one switch, saved as it is pressed ("Saving", then "Saved"), kept after a reload.
            const switchOf = page.locator('[data-mizzey-profile-news]');
            assert.equal(await switchOf.getAttribute('aria-checked'), 'false', 'news off to begin with');
            await page.route('**/edit-account*/', async (route) => {
                // A page closed while the answer is held (a failed check above) must not hide that check's own error.
                try {
                    const response = await route.fetch();
                    await new Promise((resolve) => setTimeout(resolve, 500));
                    await route.fulfill({ response });
                } catch (error) { /* the context closed */ }
            }, { times: 1 });
            await switchOf.tap();
            await page.locator('[data-mizzey-profile-news-status].is-waiting').waitFor();
            // UI review 5: "Saving" follows three 5 by 5 Indigo dots (1, .6, .3), 3 apart, 6 before the word.
            const saving = await page.locator('[data-mizzey-profile-news-status]').evaluate((status) => {
                const apart = (a, b) => Math.round(Math.max(a.left, b.left) - Math.min(a.right, b.right));
                const dots = [...status.querySelectorAll('.mizzey-profile__news-dots > *')], word = status.querySelector(':scope > span:not(.mizzey-profile__news-dots)');
                const rects = dots.map((dot) => dot.getBoundingClientRect());
                return { size: rects.map((r) => [Math.round(r.width), Math.round(r.height)]), opacity: dots.map((dot) => getComputedStyle(dot).opacity),
                    colour: dots.map((dot) => getComputedStyle(dot).backgroundColor)[0], apart: rects.slice(1).map((r, i) => apart(rects[i], r)),
                    word: word && rects.length ? apart(word.getBoundingClientRect(), status.querySelector('.mizzey-profile__news-dots').getBoundingClientRect()) : null };
            });
            assert.deepEqual(saving, { size: [[5, 5], [5, 5], [5, 5]], opacity: ['1', '0.6', '0.3'], colour: 'rgb(38, 59, 115)', apart: [3, 3], word: 6 }, 'Saving: three Indigo dots 6 before the word');
            if (en) assert.equal((await page.locator('[data-mizzey-profile-news-status]').textContent()).trim(), 'Saving');
            await page.locator('[data-mizzey-profile-news-status]:not(.is-waiting) .mizzey-profile__news-tick').waitFor();
            if (en) assert.equal((await page.locator('[data-mizzey-profile-news-status]').textContent()).trim(), 'Saved');
            assert.equal(await switchOf.getAttribute('aria-checked'), 'true', 'news on');
            await noRing('news switch');
            await shot('news-saved');
            assert.equal(documents, loads, 'the switch saves in place');
            await page.goto(fixture.url);
            assert.equal(await page.locator('[data-mizzey-profile-news]').getAttribute('aria-checked'), 'true', 'news stays on after a reload');
            await page.locator('[data-mizzey-profile-news]').tap();
            await page.locator('[data-mizzey-profile-news-status] .mizzey-profile__news-tick').waitFor();
            assert.equal(await page.locator('[data-mizzey-profile-news]').getAttribute('aria-checked'), 'false', 'news off again');
            // Review B2: "Saved" only when the answer's card shows the switch as asked and saved. A refused answer (a stale
            // nonce, signed out) puts the switch back and says why, under it, as an alert with the red icon.
            const refusedLine = async (label) => {
                const status = page.locator('[data-mizzey-profile-news-status]');
                await page.locator('[data-mizzey-profile-news-status].is-error').waitFor();
                assert.equal(await page.locator('[data-mizzey-profile-news]').getAttribute('aria-checked'), 'false', label + ': the switch goes back');
                assert.equal(await status.getAttribute('role'), 'alert', label + ': the line is an alert');
                assert.equal(await status.locator('.mizzey-profile__news-tick').count(), 0, label + ': no Saved tick');
                const line = await status.evaluate((element) => {
                    const icon = element.querySelector('svg'), words = element.querySelector('span'), style = words && getComputedStyle(words);
                    return { icon: icon ? [Math.round(icon.getBoundingClientRect().width), Math.round(icon.getBoundingClientRect().height), getComputedStyle(icon).color] : null,
                        text: words ? words.textContent.trim() : '', size: style && style.fontSize, height: style && Math.round(parseFloat(style.lineHeight)) + 'px', weight: style && style.fontWeight, color: style && style.color };
                });
                assert.deepEqual(line.icon && line.icon.slice(0, 2), [16, 16], label + ': the 16 alert icon');
                // Arabic keeps its own label scale (14/22).
                assert.deepEqual([line.size, line.height, line.weight], en ? ['13px', '20px', '400'] : ['14px', '22px', '400'], label + ': the words 13/20 400 (Arabic 14/22)');
                assert.notEqual(line.icon[2], line.color, label + ': the icon red, the words Ink');
                return line.text;
            };
            await page.locator(formOf('news') + ' [name="save-account-details-nonce"]').evaluate((input) => { input.value = 'stale'; });
            await page.locator('[data-mizzey-profile-news]').tap();
            const staleText = await refusedLine('stale nonce');
            assert.ok('' !== staleText && staleText !== fixture.offline, 'stale nonce: the refusal the answer carries');
            const session = await context.cookies();
            await context.clearCookies();
            await page.locator('[data-mizzey-profile-news]').tap();
            assert.equal(await refusedLine('signed out'), fixture.offline, 'signed out: the offline line');
            await context.addCookies(session);
            await page.goto(fixture.url);
            assert.equal(await page.locator('[data-mizzey-profile-news]').getAttribute('aria-checked'), 'false', 'a refused switch saved nothing');
            // Without script a card is an ordinary form: the page answers with the saved notice.
            const plain = await browser.newContext({ viewport: { width: fixture.width, height: 960 }, javaScriptEnabled: false });
            await plain.addCookies(await context.cookies());
            const still = await plain.newPage();
            await still.goto(fixture.url);
            await still.locator('#account_display_name').fill('Nour H');
            await still.locator(formOf('details') + ' [data-mizzey-profile-save]').click();
            await still.locator('[data-mizzey-profile-success="details"]').waitFor();
            assert.equal(await still.locator('#account_display_name').inputValue(), 'Nour H', 'no script: Personal saved by a page load');
            await plain.close();
            // Password: closed as the title and ten dots; "Change password" opens it in place and Cancel closes it.
            await page.goto(fixture.url);
            loads = documents;
            const closedRow = page.locator('[data-mizzey-profile-closed]'), opened = page.locator('[data-mizzey-profile-opened]');
            assert.deepEqual([await closedRow.isVisible(), await opened.isVisible()], [true, false], 'password closed');
            await page.locator('[data-mizzey-profile-open]').tap();
            await opened.waitFor();
            assert.equal(await closedRow.isVisible(), false, 'the row gives way to the fields');
            await noRing('Change password');
            assert.equal(documents, loads, 'Change password opens in place');
            if (!phone && en) assert.deepEqual([(await cards()).password.width, (await cards()).password.height], [516, 554], 'open password card 516 by 554');
            // The meter drawn at rest: four empty segments 8 under the new password, the helper's words 6 under them,
            // the next label 20 under the words; Save 120 and Cancel sized to its word (77 in English), 8 apart.
            const rest = await page.evaluate(() => {
                const box = (s) => document.querySelector(s).getBoundingClientRect();
                const input = box('#password_1'), bar = box('#password_1-strength .mizzey-strength__bar'), hint = box('#password_1-strength .mizzey-strength__hint');
                const next = document.querySelector('#password_2').closest('.mizzey-field').querySelector('.mizzey-field__label').getBoundingClientRect();
                const save = box('[data-mizzey-profile-opened] [data-mizzey-profile-save]'), cancel = box('[data-mizzey-profile-cancel]');
                const helper = document.querySelector('#password_1').closest('.mizzey-field').querySelector('.mizzey-field__helper');
                return { segments: document.querySelectorAll('#password_1-strength .mizzey-strength__segment:not(.is-on)').length, bar: Math.round(bar.top - input.bottom), hint: Math.round(hint.top - bar.bottom), next: Math.round(next.top - hint.bottom), helper: helper ? helper.getBoundingClientRect().height : 0, save: Math.round(save.width), cancel: Math.round(cancel.width), apart: Math.round(Math.abs(cancel.left - save.left) - (rtlSide() ? cancel.width : save.width)) };
                function rtlSide() { return 'rtl' === document.documentElement.dir; }
            });
            assert.deepEqual([rest.segments, rest.bar, rest.hint, rest.next, rest.helper, rest.save, rest.apart], [4, 8, 6, 20, 0, 120, 8], 'meter drawn at rest under the new password');
            if (en) assert.equal(rest.cancel, 77, 'Cancel 77 wide');
            await shot('password-open');
            await page.locator('[data-mizzey-profile-cancel]').tap();
            await closedRow.waitFor();
            assert.equal(await opened.isVisible(), false, 'Cancel closes it');
            assert.equal(documents, loads, 'Cancel closes in place');
            await page.locator('[data-mizzey-profile-open]').tap();
            await opened.waitFor();
            // Review 5: another card's save keeps the password card open, and no password is carried into it, shown or not.
            await page.locator('#password_current').fill('Kept155Password!');
            await page.locator('#password_1').fill('Shown155Password!');
            await page.locator('.mizzey-field:has(#password_1) .mizzey-auth__show').tap();
            assert.equal(await page.locator('#password_1').getAttribute('type'), 'text', 'Show shows the new password');
            await page.locator('#account_display_name').fill('Nour Kept');
            await send('details');
            await page.locator('[data-mizzey-profile-opened]').waitFor();
            assert.equal(await page.locator('[data-mizzey-profile-closed]').isVisible(), false, 'the password card stays open');
            assert.deepEqual([await page.locator('#password_current').inputValue(), await page.locator('#password_1').inputValue()], ['', ''],
                'no password carried into the redrawn card');
            await passwords(cardOf('password'), 'password card');
            await page.locator('#password_current').focus();
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement.matches('.mizzey-auth__show')), true, 'Show follows the field');
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement.id), 'password_1', 'one Show, one tab stop');
            // The four-segment meter (spec 068 FR-013), below the new password's line: Weak, then Good or better.
            await page.locator('#password_1').fill('a');
            await page.locator('#password_1-strength[data-level="weak"]').waitFor();
            assert.ok((await box('#password_1-strength')).top >= (await box('#password_1-message')).bottom, 'meter below the field line');
            await page.locator('#password_1').fill('New155Password!');
            assert.ok(['good', 'strong'].includes(await page.locator('#password_1-strength').getAttribute('data-level')), 'shared password rule met');
            await page.locator('#password_2').fill('Different155Password!');
            await send('password');
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 2, 'empty current and the mismatch marked');
            assert.equal(await page.locator('[data-mizzey-profile-opened]').isVisible(), true, 'the card stays open on a refusal');
            await shot('password-validation');
            await page.locator('#password_1').fill('New155Password!');
            await page.locator('#password_2').fill('New155Password!');
            await page.locator('#password_current').fill('wrong');
            await send('password');
            await page.locator('#password_current[aria-invalid="true"]').waitFor();
            await shot('password-wrong');
            await passwords(cardOf('password'), 'password card with the alert icon');
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 1, 'only the current password is marked');
            assert.equal(await page.locator('#password_current').inputValue(), '');
            assert.equal(await page.locator('#password_1').inputValue(), 'New155Password!');
            assert.equal(await page.locator('#password_2').inputValue(), 'New155Password!');
            for (const id of ['password_current', 'password_1', 'password_2']) {
                assert.equal(await page.locator('#' + id).evaluate((field) => field.defaultValue), '', 'no password in the returned markup');
            }
            assert.ok(['good', 'strong'].includes(await page.locator('#password_1-strength').getAttribute('data-level')), 'strength reflects the restored value');
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement.matches(':focus-visible')), true, 'keyboard has ring');
            assert.notEqual(await page.evaluate(() => getComputedStyle(document.activeElement).outlineStyle), 'none', 'keyboard ring is drawn');
            await page.locator('#password_current').fill(fixture.password);
            await send('password');
            await page.locator(cardOf('password') + ' [data-mizzey-profile-success="password"]').waitFor();
            await shot('password-saved');
            // UI review 10: the notice inside the card, its icon 12 and its title 18 from the top, 70 high on one body line.
            const inside = await page.locator('[data-mizzey-profile-success="password"] .mizzey-notice').evaluate((notice) => {
                const top = notice.getBoundingClientRect().top;
                return { height: Math.round(notice.getBoundingClientRect().height), icon: Math.round(notice.querySelector('.mizzey-notice__icon').getBoundingClientRect().top - top),
                    title: Math.round(notice.querySelector('strong').getBoundingClientRect().top - top) };
            });
            assert.deepEqual([inside.icon, inside.title], [12, 18], 'password notice: icon 12, title 18 from its top');
            if (en && !phone) assert.equal(inside.height, 70, 'password notice 70 high');
            const passwordTitle = await box('[data-mizzey-profile-success="password"] strong'), passwordBody = await box('[data-mizzey-profile-success="password"] .mizzey-notice__text > span');
            assert.equal(passwordBody.weight, '400', 'password notice body 400'); assert.equal(passwordTitle.weight, '700');
            assert.equal(Math.round(passwordBody.top), Math.round(passwordTitle.bottom), 'password notice body directly under its title');
            assert.equal(await closedRow.isVisible(), true, 'the card closes on success');
            assert.equal(gap(await box('[data-mizzey-profile-success="password"]'), await box('[data-mizzey-profile-closed]')), 16, 'the row 16 under the notice');
            assert.equal(documents, loads, 'the password answers in place, keeping the session');
            // The number is taken off again, so the hub names only the phone (below).
            await page.locator('#billing_phone').fill('');
            await send('signin');
            await page.locator('[data-mizzey-profile-success="signin"]').waitFor();
            // UI review 1, 3, 6: quiet Save has no shadow under it; the +20 number starts at its box's left, 16 inside, in
            // both languages; the closed password's dots 3.2 apart.
            const ui = await page.evaluate(() => {
                const save = document.querySelector('[data-mizzey-profile-form="details"] [data-mizzey-profile-save]'), number = getComputedStyle(document.querySelector('#billing_phone'));
                return { quiet: save.getAttribute('aria-disabled'), after: getComputedStyle(save, '::after').content, direction: number.direction,
                    align: ['left', 'start'].includes(number.textAlign) ? 'left' : number.textAlign, inside: number.paddingLeft,
                    dots: getComputedStyle(document.querySelector('.mizzey-profile__dots')).letterSpacing };
            });
            assert.deepEqual(ui, { quiet: 'true', after: 'none', direction: 'ltr', align: 'left', inside: '16px', dots: '3.2px' }, 'quiet Save flat, the number at the left, the dots 3.2 apart');
            // UI review 12: a pressed Profile button scales to .96 (the account token), quiet Save included (it sends nothing).
            // In view and settled first: the mouse presses what is under it (centred, clear of the phone's fixed tab bar).
            await saveOf('details').evaluate((button) => button.scrollIntoView({ block: 'center' }));
            const settled = (selector) => {
                const button = document.querySelector(selector), box = button.getBoundingClientRect(), hit = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
                const moving = document.getAnimations().filter((animation) => 'running' === animation.playState && Infinity !== animation.effect.getComputedTiming().iterations)
                    .map((animation) => (animation.animationName || animation.transitionProperty || 'animation') + '@' + (animation.effect.target ? animation.effect.target.className : ''));
                return { hit: button.contains(hit), at: hit ? hit.tagName + '.' + hit.className : 'none', moving };
            };
            const pressTarget = formOf('details') + ' [data-mizzey-profile-save]';
            await page.waitForFunction((selector) => { const button = document.querySelector(selector), box = button.getBoundingClientRect();
                return button.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2)) && document.getAnimations().every((animation) => 'running' !== animation.playState || Infinity === animation.effect.getComputedTiming().iterations); },
                pressTarget, { timeout: 5000 }).catch(async () => { throw new Error('Save never settled under the mouse: ' + JSON.stringify(await page.evaluate(settled, pressTarget))); });
            const quietBox = await saveOf('details').boundingBox();
            await page.mouse.move(quietBox.x + quietBox.width / 2, quietBox.y + quietBox.height / 2);
            await page.mouse.down();
            await page.waitForTimeout(300);
            const pressed = await saveOf('details').evaluate((button) => getComputedStyle(button).transform);
            await page.mouse.up();
            assert.equal(pressed, 'matrix(0.96, 0, 0, 0.96, 0, 0)', 'pressed at .96');
            // UI review 8, 9: a Save pressed with the mouse keeps its 120 while busy; the loader in it is 22 by 5.2.
            await page.locator('#account_display_name').fill('Nour Busy');
            await page.route('**/edit-account*/', async (route) => {
                // A page closed while the answer is held (a failed check above) must not hide that check's own error.
                try {
                    const response = await route.fetch();
                    await new Promise((resolve) => setTimeout(resolve, 1500));
                    await route.fulfill({ response });
                } catch (error) { /* the context closed */ }
            }, { times: 1 });
            await saveOf('details').evaluate((button) => button.scrollIntoView({ block: 'center' }));
            const busyBox = await saveOf('details').boundingBox(), busyPage = await page.locator('[data-mizzey-profile]').elementHandle();
            await page.mouse.click(busyBox.x + busyBox.width / 2, busyBox.y + busyBox.height / 2);
            await page.locator(formOf('details') + ' [data-mizzey-profile-save][aria-busy="true"]').waitFor();
            await page.waitForTimeout(400);
            const busy = await saveOf('details').evaluate((button) => {
                const tenth = (n) => Math.round(n * 10) / 10, loader = button.querySelector('.mizzey-loader').getBoundingClientRect();
                return { width: tenth(button.getBoundingClientRect().width), loader: [tenth(loader.width), tenth(loader.height)], dot: tenth(parseFloat(getComputedStyle(button.querySelector('.mizzey-loader__dot')).width)) }; // laid out, not mid-pulse
            });
            assert.deepEqual(busy, { width: 120, loader: [22, 5.2], dot: 6 }, 'busy Save keeps 120, its loader 22 by 5.2');
            await page.waitForFunction((old) => !old.isConnected, busyPage);
            // The sign-in card (signed out) keeps the same end room and one Show.
            const guest = await browser.newContext({ viewport: { width: fixture.width, height: 960 }, hasTouch: true });
            const signIn = await guest.newPage();
            await guest.addCookies([consent]);
            await signIn.goto(fixture.hub);
            const signInRoom = await signIn.locator('.mizzey-auth__form #password').evaluate((input) => {
                const style = getComputedStyle(input);
                return parseFloat(style.direction === 'rtl' ? style.paddingLeft : style.paddingRight);
            });
            assert.equal(signInRoom, 88, 'sign-in card end room 88');
            assert.equal(await signIn.locator('.mizzey-auth .show-password-input:visible').count(), 0, 'sign-in: no WooCommerce eye');
            await guest.close();
            assert.equal(await hubLink(), fixture.labels.phone, 'hub notice: only the phone missing names it');
            for (const state of ['expired', 'locked']) {
                await context.clearCookies();
                await context.addCookies([fixture.states[state], consent]);
                await page.goto(fixture.url);
                await page.locator('[data-mizzey-code-state="' + state + '"]').waitFor();
                await shot('code-' + state);
                assert.equal(await page.locator('[value="confirm"]').isDisabled(), true);
                if (state === 'expired') {
                    await page.locator('[value="resend"]').tap();
                    await page.locator('[data-mizzey-code-notice="sent"]').waitFor();
                    assert.equal(await page.locator('[value="resend"]').isHidden(), true, 'resend stays hidden during the wait');
                    assert.equal(await page.locator('.mizzey-code__wait').isVisible(), true);
                    await shot('code-sent');
                    assert.equal(await page.locator('#mizzey-code-input').inputValue(), '');
                } else {
                    assert.equal(await page.locator('[value="resend"]').count(), 0);
                }
            }
            results.push({ engine: fixture.engine, width: fixture.width, lang: fixture.lang, ...geometry, codeGeometry, boxGeometry });
        } finally { await context.close(); await browser.close(); }
    }
    answer({ test: 'account-profile', pass: true, artifacts, lanes: results });
})().catch((error) => fail(error.stack));
