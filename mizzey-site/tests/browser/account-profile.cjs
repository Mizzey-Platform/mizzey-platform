/** specs/069 slice 7 and 068 slice 5. Invoked by t155 while its synthetic users exist. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { loadPlaywright } = require('./_theme-preview.cjs');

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
            const save = async () => {
                const previous = await page.locator('[data-mizzey-profile]').elementHandle();
                await page.locator('[name="save_account_details"]').tap();
                await page.waitForFunction((old) => !old.isConnected, previous);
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
                const response = await route.fetch();
                await new Promise((resolve) => setTimeout(resolve, 500));
                await route.fulfill({ response });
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
            // C1-Account-Phone: the 390 frame (radius 24, shadow) is the board's drawing of the phone; inside it the page
            // runs member card, section pills, the 28/34 title, then the form 16 below it, on the white page in 16 gutters.
            const form = await box('.mizzey-profile__form');
            if (phone) {
                const title = await box('.mizzey-account__title'), rail = await box('.mizzey-account-nav');
                assert.ok(title.shown && rail.bottom <= title.top, 'member card and pills above the title');
                assert.equal(gap(await box('.mizzey-account-nav__links'), title), 16, 'pills rail 16 above the title');
                assert.equal(title.weight, '900');
                if (en) assert.equal(title.type, '28px/34px 900', 'title 28/34 900');
                assert.equal(gap(title, form), 16, 'title 16 above the form');
                assert.deepEqual([form.padding, form.shadow, form.background], ['0px', 'none', 'rgba(0, 0, 0, 0)'], 'the form stands on the page, no card and no white slab');
                const gutters = await page.locator('.mizzey-profile__form').evaluate((element) => {
                    const rect = element.getBoundingClientRect();
                    return [Math.round(rect.left), Math.round(document.documentElement.clientWidth - rect.right)];
                });
                assert.deepEqual(gutters, [16, 16], 'page gutters 16');
                assert.equal(await page.locator('.mizzey-account h1').count(), 1, 'one page title');
            } else {
                assert.equal(form.radius, '24px', 'desktop card radius 24');
                assert.equal(await page.locator('.mizzey-account__title').isVisible(), true, 'desktop title above the card');
            }
            assert.equal(documents, 1, 'code answers in place');
            assert.equal(await page.locator('form:has(input[name="account_first_name"])').count(), 1);
            assert.equal(await page.locator('button[name="save_account_details"]').count(), 1);
            await page.locator('#account_first_name').fill('Browser Nour');
            await page.locator('#account_last_name').fill('Hassan');
            await page.locator('#account_display_name').fill('Browser Nour');
            await save();
            await page.locator('[data-mizzey-profile-success]').waitFor();
            await shot('details-saved');
            // Item 7: the saved notice's title in bold, inside the card, 24 above "Your details" (560 wide on desktop).
            const saved = await box('[data-mizzey-profile-success] strong'), notice = await box('[data-mizzey-profile-success] .mizzey-notice');
            assert.equal(saved.weight, '700', 'saved title bold'); if (en) assert.equal(saved.type, '13px/20px 700');
            assert.equal(await page.locator('.mizzey-profile__form [data-mizzey-profile-success]').count(), 1, 'notice inside the card');
            assert.equal(gap(notice, await box('.mizzey-profile__group h2')), 24, 'notice 24 above Your details');
            if (!phone) assert.equal(Math.round(notice.width), 560, 'desktop notice 560');
            if (phone) assert.equal(await pillInView(), true, 'Profile pill in view after saving');
            assert.equal((await page.locator('.mizzey-auth__member-name').first().textContent()).trim(), 'Browser Nour Hassan', 'the name replaces the email');
            assert.equal(await page.locator('#account_first_name').inputValue(), 'Browser Nour');
            assert.equal(documents, 1, 'save answers in place');
            assert.ok(posts.length > 0 && posts.every((address) => /\/edit-account(-ar)?\/$/.test(address)), 'saved to the form address: ' + posts.join(', '));
            assert.equal(await page.locator('[name="save_account_details"]').evaluate((button) => getComputedStyle(button).transform), 'none', 'no stuck pressed state');
            // One polite region for the form's attention count; the password meter's words speak in their own region.
            assert.equal(await page.locator('[data-mizzey-profile] [aria-live="polite"]:not(.mizzey-strength__words)').count(), 1, 'one polite live region');
            const focus = await page.evaluate(() => ({ ring: getComputedStyle(document.activeElement).outlineStyle, visible: document.activeElement.matches(':focus-visible') }));
            assert.equal(focus.visible, false, 'tap does not leave a focus ring');
            // The four-segment meter replaces the rule list (sign-up, 13 December 2026): it starts below the new
            // password's helper line (no overlap), a short password reads Weak, and one the rule accepts reads Good or better.
            await page.locator('#password_1').fill('a');
            await page.locator('#password_1-strength[data-level="weak"]').waitFor();
            const newHelper = await box('#password_1-message'), meter = await box('#password_1-strength');
            assert.ok(meter.top >= newHelper.bottom, 'meter below the helper line: ' + meter.top + ' < ' + newHelper.bottom);
            await page.locator('#password_1').fill('New155Password!');
            assert.ok(['good', 'strong'].includes(await page.locator('#password_1-strength').getAttribute('data-level')), 'shared password rule met');
            await page.locator('#password_2').fill('New155Password!');
            await page.locator('#password_current').fill(fixture.password);
            await shot('password-default');
            await page.locator('#password_current').fill('');
            await page.locator('#password_2').fill('Different155Password!');
            await save();
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 2);
            await shot('password-validation');
            await page.locator('#password_1').fill('New155Password!');
            await page.locator('#password_2').fill('New155Password!');
            await page.locator('#password_current').fill('wrong');
            await save();
            await page.locator('#password_current[aria-invalid="true"]').waitFor();
            await shot('password-wrong');
            await passwords('[data-mizzey-profile]', 'profile with the alert icon');
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 1);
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
            const geometry = await page.locator('[data-mizzey-profile]').evaluate((root) => {
                const form = root.querySelector('form');
                const box = form.getBoundingClientRect();
                const field = form.querySelector('#account_first_name').getBoundingClientRect();
                const label = form.querySelector('label'), heading = form.querySelector('h2');
                return { form: Math.round(box.width), input: Math.round(field.height), fieldWidth: Math.round(field.width),
                    padding: getComputedStyle(form).padding, heading: getComputedStyle(heading).fontSize,
                    label: getComputedStyle(label).fontSize, labelLine: getComputedStyle(label).lineHeight,
                    overflow: document.documentElement.scrollWidth > innerWidth };
            });
            assert.equal(geometry.overflow, false);
            assert.equal(geometry.input, 56, 'field 56');
            if (fixture.width >= 1024) {
                assert.equal(geometry.form, 640, 'desktop panel 640');
                assert.equal(geometry.fieldWidth, 560, 'desktop fields 560');
            }
            assert.equal(await ltr('#account_email'), 'ltr', 'email reads left to right');
            assert.equal(await ltr('#billing_phone'), 'ltr', 'phone reads left to right');
            assert.equal(documents, 1);
            await page.locator('#password_current').fill(fixture.password);
            await save();
            await page.locator('[data-mizzey-profile-success]').waitFor();
            await shot('password-saved');
            const passwordTitle = await box('[data-mizzey-profile-success] strong'), passwordBody = await box('[data-mizzey-profile-success] .mizzey-notice__text > span');
            assert.equal(passwordBody.weight, '400', 'password notice body 400'); assert.equal(passwordTitle.weight, '700');
            assert.equal(Math.round(passwordBody.top), Math.round(passwordTitle.bottom), 'password notice body directly under its title');
            assert.equal(await page.locator('#password_1').inputValue(), '');
            assert.equal(await page.locator('#password_2').inputValue(), '');
            const currentEmail = await page.locator('#account_email').inputValue();
            await page.locator('#account_first_name').fill('');
            await page.locator('#account_email').fill('not-an-email');
            await save();
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 1);
            await shot('details-validation');
            assert.equal(await page.locator('#account_last_name').inputValue(), 'Hassan');
            assert.equal(await page.locator('#account_email').inputValue(), 'not-an-email');
            assert.ok(currentEmail.includes('@example.invalid'));
            assert.equal(documents, 1, 'password success and validation answer in place, keeping the session');
            // The form on a first load (WooCommerce's eye script runs only then): items 1, 2 and 8.
            await page.goto(fixture.url);
            await page.locator('.mizzey-profile__form').waitFor();
            await passwords('[data-mizzey-profile]', 'profile');
            await page.locator('#password_current').focus();
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement.matches('.mizzey-auth__show')), true, 'Show follows the field');
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement.id), 'password_1', 'one Show, one tab stop');
            const groups = page.locator('.mizzey-profile__group');
            const intro = await box('.mizzey-profile__group p'), divider = await box('.mizzey-profile__group--password');
            const helper = await box('#account_email-message'), passwordHeading = await box('.mizzey-profile__group--password h2');
            assert.equal(await groups.count(), 2);
            assert.equal(intro.weight, '400', 'intro 400'); if (en) assert.equal(intro.type, '13px/20px 400', 'intro 13/20 400');
            assert.equal(gap(helper, divider), 24, 'divider 24 below the details');
            assert.equal(Math.round(passwordHeading.top - divider.top), 25, 'divider 1 + 24 above Change password');
            assert.equal(gap(passwordHeading, await box('.mizzey-profile__group--password p')), 4, 'Change password 4 above its line');
            // 48 as drawn; Arabic's taller line box (Tajawal) adds up to 2 in the field's message slot.
            const toSave = gap(await box('#password_2'), await box('[name="save_account_details"]'));
            if (en) assert.equal(toSave, 48, 'last field 48 above Save'); else assert.ok(toSave >= 48 && toSave <= 50, 'last field 48 to 50 above Save in Arabic');
            if (phone) assert.equal(gap(await box('.mizzey-account__title'), await box('.mizzey-profile__group h2')), 16, 'title 16 above Your details');
            if (phone) assert.equal(await pillInView(), true, 'Profile pill in view on the form');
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
    console.log(JSON.stringify({ test: 'account-profile', pass: true, artifacts, lanes: results }));
})().catch((error) => { console.error(error.stack); process.exitCode = 1; });
