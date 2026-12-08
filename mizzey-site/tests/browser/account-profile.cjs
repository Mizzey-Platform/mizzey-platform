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
            const hubLink = async () => {
                await page.goto(fixture.hub);
                return (await page.locator('[data-mizzey-profile-missing] a').first().textContent()).trim();
            };
            assert.equal(await hubLink(), fixture.labels.both, 'hub notice: both missing');
            let documents = 0;
            page.on('request', (request) => { if (request.isNavigationRequest() && request.frame() === page.mainFrame()) documents++; });
            await page.goto(fixture.url);
            await page.locator('[data-mizzey-code-enhanced]').waitFor();
            await shot('code-default');
            const codeGeometry = await measure('.mizzey-code-step');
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
            });
            await input.fill('111111');
            await page.locator('.mizzey-code.is-checking').waitFor();
            await shot('code-checking');
            await page.locator('[data-mizzey-code-notice="wrong"]').waitFor();
            await shot('code-wrong');
            assert.equal(await page.locator('.mizzey-code__box').count(), 6);
            await page.locator('#mizzey-code-input').fill('493817');
            await page.locator('input[name="account_email"]').waitFor();
            await shot('email-confirmed');
            assert.equal(documents, 1, 'code answers in place');
            assert.equal(await page.locator('form:has(input[name="account_first_name"])').count(), 1);
            assert.equal(await page.locator('button[name="save_account_details"]').count(), 1);
            await page.locator('#account_first_name').fill('Browser Nour');
            await page.locator('#account_last_name').fill('Hassan');
            await page.locator('#account_display_name').fill('Browser Nour');
            await save();
            await page.locator('[data-mizzey-profile-success]').waitFor();
            await shot('details-saved');
            assert.equal(await page.locator('#account_first_name').inputValue(), 'Browser Nour');
            assert.equal(documents, 1, 'save answers in place');
            assert.equal(await page.locator('[name="save_account_details"]').evaluate((button) => getComputedStyle(button).transform), 'none', 'no stuck pressed state');
            assert.equal(await page.locator('[data-mizzey-profile] [aria-live="polite"]').count(), 1, 'one polite live region');
            const focus = await page.evaluate(() => ({ ring: getComputedStyle(document.activeElement).outlineStyle, visible: document.activeElement.matches(':focus-visible') }));
            assert.equal(focus.visible, false, 'tap does not leave a focus ring');
            await page.locator('#password_1').fill('New155Password!');
            assert.equal(await page.locator('.mizzey-strength .is-met').count(), 3, 'shared strength rules tick');
            await page.locator('#password_2').fill('New155Password!');
            await page.locator('#password_current').fill(fixture.password);
            await shot('password-default');
            await page.locator('#password_current').fill('');
            await page.locator('#password_2').fill('Different155Password!');
            await save();
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 2);
            await shot('password-validation');
            await page.locator('#password_2').fill('New155Password!');
            await page.locator('#password_current').fill('wrong');
            await save();
            await page.locator('#password_current[aria-invalid="true"]').waitFor();
            await shot('password-wrong');
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 1);
            assert.equal(await page.locator('#password_current').inputValue(), '');
            assert.equal(await page.locator('#password_1').inputValue(), 'New155Password!');
            assert.equal(await page.locator('#password_2').inputValue(), 'New155Password!');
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
            assert.equal(await page.locator('#password_1').inputValue(), '');
            assert.equal(await page.locator('#password_2').inputValue(), '');
            const currentEmail = await page.locator('#account_email').inputValue();
            await page.locator('#account_first_name').fill('');
            await page.locator('#account_email').fill('not-an-email');
            await save();
            assert.equal(await page.locator('[aria-invalid="true"]').count(), 2);
            await shot('details-validation');
            assert.equal(await page.locator('#account_last_name').inputValue(), 'Hassan');
            assert.equal(await page.locator('#account_email').inputValue(), 'not-an-email');
            assert.ok(currentEmail.includes('@example.invalid'));
            assert.equal(documents, 1, 'password success and validation answer in place, keeping the session');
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
