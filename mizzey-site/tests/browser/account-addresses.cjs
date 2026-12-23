#!/usr/bin/env node
/** t153 drives real account requests. No mocked saves and no local-site assumptions beyond its supplied plan. */
const fs = require('node:fs');
const assert = require('node:assert/strict');
const path = require('node:path');
const os = require('node:os');
const { loadPlaywright } = require('./_theme-preview.cjs');
const { answer } = require( './_answer.cjs' );
const plan = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const root = '.mizzey-addresses';
const form = `${root} form.mizzey-addresses__form`;
const list = `${root} .mizzey-addresses__list > li`;
const waitForPost = (page) => {
    const answer = page.waitForResponse((r) => r.request().method() === 'POST' && r.request().headers().accept === 'application/json');
    // A step that fails before this answer is awaited must report its own error, not an unhandled rejection.
    answer.catch(() => {});
    return answer;
};
async function innerTitle(page) {
    const heading = page.locator('.mizzey-account__title');
    assert.ok((await page.title()).includes(await heading.textContent()), 'document title follows the in-place view');
    assert.equal(await heading.evaluate((el) => getComputedStyle(el).outlineStyle), 'none', 'a tapped inner title has no ring outside the address root');
}

async function savedNotice(page, body = true) {
    const measured = await page.locator('.mizzey-addresses__notice .mizzey-notice').evaluate((el) => {
        const style = (node) => { const s = getComputedStyle(node); return [parseFloat(s.fontSize), parseFloat(s.lineHeight), s.fontWeight]; };
        const close = el.querySelector('button').getBoundingClientRect();
        const life = getComputedStyle(el.querySelector('.mizzey-notice__life'));
        return { title: style(el.querySelector('strong')), body: el.querySelector('.mizzey-notice__text > span') ? style(el.querySelector('.mizzey-notice__text > span')) : null,
            close: [close.width, close.height], edge: [parseFloat(life.height), life.backgroundColor], height: el.getBoundingClientRect().height };
    });
    assert.deepEqual(measured.title.map((n, i) => i === 1 ? Math.round(n) : n), [13, 20, '700']);
    assert.deepEqual(measured.body?.map((n, i) => i === 1 ? Math.round(n) : n) || null, body ? [13, 20, '400'] : null);
    assert.deepEqual(measured.close.map(Math.round), [44, 44]);
    assert.deepEqual(measured.edge, [3, 'rgb(38, 59, 115)'], 'the life line as C1-Notices draws it');
    assert.ok(Math.abs(measured.height - (body ? 70 : 56)) < 1, JSON.stringify(measured));
    return measured;
}

// The governorate, the city and the district are drawn pickers (owner ruling, 14 December 2026): they are chosen as
// a shopper does, in the picker's text box and list; without script the select itself.
async function pick(field, value) {
    const box = field.locator('xpath=preceding-sibling::input[@role="combobox"]');
    if (!(await box.count())) { await field.selectOption(value); return; }
    if (value === '') { await field.evaluate((el) => { el.value = ''; el.dispatchEvent(new Event('change', { bubbles: true })); }); return; }
    await box.click();
    await field.locator(`xpath=following-sibling::dialog[contains(@class, "mizzey-picker__popup")]//li[@data-value="${value}"]`).click();
    // On a phone the list is a sheet: until it has left, the form behind it takes no focus, so nothing can be typed.
    await field.page().waitForFunction(() => !document.querySelector('.mizzey-picker__popup[open]'));
}

async function dependent(page, key, fallback) {
    const field = page.locator(`${form} [name="${key}"]`);
    const select = await field.evaluate((el) => el.tagName === 'SELECT');
    if (!select) {
        await field.fill(fallback);
        await field.blur();
        return;
    }
    const value = await field.locator('option').evaluateAll((options) => options.find((o) => o.value)?.value);
    assert.ok(value, `${key} has choices from its parent`);
    if (key === 'city') {
        const response = waitForPost(page);
        await pick(field, value);
        await response;
        await page.waitForFunction(() => document.querySelector('[name="district"]')?.options?.length > 1);
    } else { await pick(field, value); }
}

async function scenario(browser, entry, width) {
    const context = await browser.newContext({ viewport: { width, height: 1000 }, hasTouch: width < 1024 });
    const press = (control) => width < 1024 ? control.tap() : control.click();
    await context.addCookies(entry.cookies);
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await page.goto(entry.url);
    await page.locator(root).waitFor();
    await page.evaluate(() => {
        const push = history.pushState.bind(history);
        window.sameAddressPushes = 0;
        history.pushState = (state, unused, url) => {
            if (state?.mizzeyAddresses && !state.mizzeyOverlay && new URL(url, location.href).href === location.href) { window.sameAddressPushes++; }
            return push(state, unused, url);
        };
    });
    let documents = 0;
    page.on('request', (r) => { if (r.resourceType() === 'document' && r.frame() === page.mainFrame()) { documents++; } });
    await audit(page, root);
    const nonce = await page.locator(root + ' [name="_wpnonce"]').first().inputValue();
    for (const attempt of [
        { address_id: plan.foreignId, _wpnonce: nonce, expected: 404 },
        { address_id: 'not-in-book', _wpnonce: 'invalid', expected: 403 },
        { address_id: 'not-in-book', _wpnonce: nonce, expected: 403, headers: { Origin: 'https://foreign.example' } }
    ]) {
        const answer = await context.request.post(entry.url, { headers: { Accept: 'application/json', ...attempt.headers },
            form: { mizzey_address_action: 'delete', address_id: attempt.address_id, _wpnonce: attempt._wpnonce } });
        assert.equal(answer.status(), attempt.expected);
        assert.equal((await answer.text()).includes('FOREIGN BOOK'), false);
    }
    const count = await page.locator(list).count();
    assert.equal(count, 1);
    await press(page.locator(list).first().locator('[data-address-nav]'));
    await page.locator(form).waitFor();
    await innerTitle(page);
    assert.equal(await page.locator(`${form} [name="city"] option:checked`).textContent(), 'Old free text city', 'legacy city survives as an option');
    // A free-text city has no dependent carrier choices to fetch on blur.
    let choices = waitForPost(page);
    await pick(page.locator(`${form} [name="state"]`), 'EG-02');
    await choices;
    const freeCity = page.locator(`${form} input[name="city"]`);
    await freeCity.waitFor();
    let refreshes = 0;
    const countRefresh = (r) => { if (r.method() === 'POST') { refreshes++; } };
    page.on('request', countRefresh);
    await freeCity.fill('Legacy area changed');
    await freeCity.blur();
    await page.locator(`${form} [name="first_name"]`).focus();
    assert.equal(refreshes, 0, 'free-text city does not POST on each edit');
    assert.equal(await page.locator(`${form} input[name="district"]`).isEnabled(), true, 'free-text city enables a usable district locally');
    assert.equal(await page.locator(`${form} [data-field="district"] .mizzey-field__helper`).textContent(), '', 'the dependent hint clears locally with the free-text city');
    page.off('request', countRefresh);
    await press(page.locator(`${form} [data-address-nav]`));
    await page.locator(list).first().waitFor();
    await innerTitle(page);
    await press(page.locator(`${root} > a[data-address-nav]`));
    await page.locator(form).waitFor();
    await innerTitle(page);
    assert.equal(await page.locator(`${form} [name="city"]`).isDisabled(), true);
    assert.equal(await page.locator(`${form} [name="district"]`).isDisabled(), true);
    if (width < 1024) {
        await page.locator(`${form} [name="first_name"]`).tap();
        await page.keyboard.type('Nour');
        assert.equal(await page.locator(`${form} [name="first_name"]`).evaluate((el) => getComputedStyle(el).outlineStyle), 'none', 'typing real keys after a tap keeps the shared field outline off');
    }
    await page.locator(`${form} [name="first_name"]`).focus();
    await page.keyboard.press('Tab');
    await page.locator(`${form} [name="last_name"]`).evaluate((el) => Promise.all(el.getAnimations().map((a) => a.finished)));
    const keyboardField = await page.locator(`${form} [name="last_name"]`).evaluate((el) => ({
        active: el === document.activeElement, border: getComputedStyle(el).borderColor,
        line: getComputedStyle(el.parentElement.querySelector('.mizzey-field__line')).transform
    }));
    assert.equal(keyboardField.active, true);
    assert.equal(keyboardField.border, 'rgb(38, 59, 115)', 'keyboard focus has the sign-in field border');
    assert.notEqual(keyboardField.line, 'matrix(0, 0, 0, 1, 0, 0)', 'keyboard focus has the shared focus line');
    await audit(page, root);
    for (const key of ['first_name', 'last_name', 'address_1', 'building', 'floor', 'apartment', 'landmark']) {
        await page.locator(`${form} [name="${key}"]`).fill(plan.address[key]);
    }
    await page.locator(`${form} [name="place"]`).selectOption('apartment');
    choices = waitForPost(page);
    await pick(page.locator(`${form} [name="state"]`), plan.address.state);
    await choices;
    await page.waitForFunction(() => !document.querySelector('[name="city"]')?.disabled);
    await dependent(page, 'city', plan.address.city);
    await dependent(page, 'district', plan.address.district);
    if (entry.lang === 'ar') {
        assert.equal(await page.locator(`${form} [name="city"] option:checked`).textContent(), 'القاهرة');
        assert.equal(await page.locator(`${form} [name="district"] option:checked`).textContent(), 'مدينة نصر');
        await pick(page.locator(`${form} [name="district"]`), 'Long district');
        const padding = await page.locator(`${form} [data-field="district"] .mizzey-picker__control`).evaluate((el) => parseFloat(getComputedStyle(el).paddingInlineEnd));
        assert.ok(padding >= 56, 'long Arabic district reserves the chevron area at 360');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'the selected long Arabic district stays inside the viewport');
    }
    choices = waitForPost(page);
    await pick(page.locator(`${form} [name="state"]`), 'EG-12');
    await choices;
    await page.locator(`${form} [name="city"] option[value="Sheikh Zayed"]`).waitFor({ state: 'attached' });
    assert.equal(await page.locator(`${form} [name="city"]`).inputValue(), '');
    assert.equal(await page.locator(`${form} [name="district"]`).inputValue(), '');
    assert.equal(await page.locator(`${form} [name="district"]`).isDisabled(), true);
    choices = waitForPost(page);
    await pick(page.locator(`${form} [name="state"]`), plan.address.state);
    await choices;
    await page.locator(`${form} [name="city"] option[value="Cairo"]`).waitFor({ state: 'attached' });
    await dependent(page, 'city', plan.address.city);
    await dependent(page, 'district', plan.address.district);
    // The board's invalid governorate puts its two icons side by side.
    choices = waitForPost(page);
    await pick(page.locator(`${form} [name="state"]`), '');
    await choices;
    let answer = waitForPost(page);
    await page.locator(`${form} [type="submit"]`).click();
    assert.equal((await answer).status(), 200, 'fields to put right are an answer: a refused status prints in the console');
    await page.locator(`${form} [name="phone"][aria-invalid="true"]`).waitFor();
    assert.equal(await page.locator(`${form} [name="phone"]`).evaluate((el) => el === document.activeElement), true);
    assert.equal(await page.locator(`${form} [name="first_name"]`).inputValue(), plan.address.first_name);
    // A picker's native select keeps the field's state but is hidden: the shopper's field is the picker's text box.
    const invalid = await page.locator(`${form} [aria-invalid="true"]:visible`).count();
    assert.equal(await page.locator(`${root} [role="alert"]:visible`).count(), invalid, 'each visible alert is an invalid field; no summary');
    const icons = await page.locator(`${form} [data-field="state"]`).evaluate((el) => {
        const a = el.querySelector('.mizzey-picker__chevron').getBoundingClientRect();
        const b = el.querySelector('.mizzey-field__status').getBoundingClientRect();
        return { gap: Math.max(a.x, b.x) - Math.min(a.right, b.right), padding: parseFloat(getComputedStyle(el.querySelector('.mizzey-picker__control')).paddingInlineEnd) };
    });
    assert.equal(Math.round(icons.gap * 100) / 100, 8, 'the invalid governorate icons have the board gap');
    assert.equal(icons.padding, 88, 'invalid select text reserves both icons and the shared text gap');
    choices = waitForPost(page);
    await pick(page.locator(`${form} [name="state"]`), plan.address.state);
    await choices;
    await page.locator(`${form} [name="city"] option[value="Cairo"]`).waitFor({ state: 'attached' });
    await dependent(page, 'city', plan.address.city);
    await dependent(page, 'district', plan.address.district);
    await page.locator(`${form} [name="phone"]`).fill(plan.address.phone);
    answer = waitForPost(page);
    await page.locator(`${form} [type="submit"]`).click();
    await answer;
    await page.locator(`${root}[data-view=""]`).waitFor();
    assert.equal(await page.locator(list).count(), 2);
    assert.equal(new URL(page.url()).searchParams.has('address_view'), false);
    assert.equal(await page.locator('.mizzey-addresses__saved').count(), 1);
    assert.equal(await page.locator('.mizzey-addresses__notice').evaluate((el) => el === document.activeElement), true);
    assert.equal(await page.locator('h1').count(), 1);
    const notice = await savedNotice(page);
    await page.locator(`${root} > [data-address-nav]`).focus();
    await page.mouse.move(0, 0);
    await page.locator('.mizzey-notice__life').evaluate((el) => {
        // Finish the real CSS clock, so the production animationend handler must dismiss fetched markup.
        for (const animation of el.getAnimations()) { animation.finish(); }
    });
    await page.waitForFunction(() => !document.querySelector('.mizzey-addresses__notice'));
    // Restore the same rendered notice through a real edit, to exercise Close independently of lifetime.
    await page.locator(list).last().locator('[data-address-nav]').click();
    await page.locator(form).waitFor();
    answer = waitForPost(page);
    await page.locator(`${form} [type="submit"]`).click();
    await answer;
    await page.locator('.mizzey-addresses__notice').waitFor();
    await page.locator('.mizzey-addresses__notice .mizzey-notice__close').click();
    assert.equal(await page.locator('.mizzey-addresses__notice').count(), 0, 'close works on fetched HTML');
    const addedId = await page.locator(list).last().getAttribute('data-address-id');
    await page.goBack();
    await page.locator(form).waitFor();
    await page.locator(form + ' [data-address-nav]').click();
    await page.locator(list).first().waitFor();
    await page.locator(list).last().locator('[data-address-nav]').click();
    await page.locator(form).waitFor();
    await page.locator(form + ' [name="use_default"]').check();
    answer = waitForPost(page);
    await page.locator(form + ' [type="submit"]').click();
    await answer;
    await page.waitForFunction((id) => document.querySelector('.mizzey-addresses__list > li')?.dataset.addressId === id, addedId);
    await audit(page, root);
    await savedNotice(page, false);
    const open = async (index) => {
        const control = page.locator(list).nth(index).locator('[data-address-delete]');
        if (width < 1024) { await control.tap(); } else { await control.click(); }
        await page.locator('dialog[open]').waitFor();
        await page.locator('dialog[open]').evaluate((el) => {
            if (el.recordedClose) { return; }
            el.recordedClose = true;
            const close = el.close.bind(el);
            el.close = (...args) => {
                close(...args);
                window.addressReturn = document.activeElement?.getAttribute('data-address-delete');
            };
        });
        // axe reads colour mid-animation as low contrast: audit the settled sheet or dialog.
        await page.locator('dialog[open]').evaluate((el) => Promise.all(el.getAnimations({ subtree: true }).map((a) => a.finished)));
    };
    await open(0);
    assert.equal(await page.locator('dialog[open] [data-default-warning]').count(), 1);
    assert.equal(await page.locator(`dialog[open].mizzey-overlay--${width < 1024 ? 'sheet' : 'dialog'}`).count(), 1);
    if (width < 1024) {
        assert.equal(await page.locator('dialog[open]').evaluate((el) => el.matches(':focus-visible')), false);
    }
    await audit(page, 'dialog[open]');
    await page.keyboard.press('Escape');
    await page.waitForFunction(() => !document.querySelector('dialog[open]'));
    assert.equal(await page.evaluate(() => window.addressReturn), addedId, 'Escape returns focus synchronously inside close(), in every engine');
    assert.equal(await page.locator(list).first().locator('[data-address-delete]').evaluate((el) => el.matches(':focus-visible')), true, 'Escape keeps the keyboard focus visible');
    await open(1);
    assert.equal(await page.locator('dialog[open] [data-default-warning]').count(), 0);
    await page.keyboard.press('Tab');
    assert.equal(await page.locator('dialog[open]').evaluate((el) => el.contains(document.activeElement)), true);
    const keptId = await page.locator(list).nth(1).getAttribute('data-address-id');
    if (width < 1024) { await page.locator('dialog[open] [data-address-keep]').tap(); }
    else { await page.locator('dialog[open] [data-address-keep]').click(); }
    await page.waitForFunction(() => !document.querySelector('dialog[open]'));
    assert.equal(await page.evaluate(() => window.addressReturn), keptId, 'Keep returns focus synchronously inside close()');
    assert.equal(await page.locator(list).nth(1).locator('[data-address-delete]').evaluate((el) => el.matches(':focus-visible')), false, 'tapped Keep has no visible focus');
    await open(0);
    answer = waitForPost(page);
    await page.locator('dialog[open] [type="submit"]').click();
    await answer;
    await page.waitForFunction(() => document.querySelectorAll('.mizzey-addresses__list > li').length === 1);
    assert.equal(await page.locator('.mizzey-addresses__tag').count(), 0, 'deleting the default leaves none through HTTP');
    assert.equal(await page.locator('.mizzey-addresses__notice').count(), 1);
    assert.equal(await page.locator('.mizzey-addresses__notice').evaluate((el) => el === document.activeElement), true);
    await savedNotice(page, false);
    assert.equal(await page.evaluate(() => window.sameAddressPushes), 0, 'deleting never pushes an unchanged address URL');
    assert.equal(await page.locator('[aria-busy="true"], .mizzey-addresses .is-closing').count(), 0);
    // Restore the original fixture for the next viewport by using the real edit form.
    await page.locator(list).first().locator('[data-address-nav]').click();
    await page.locator(form).waitFor();
    await page.locator(form + ' [name="use_default"]').check();
    answer = waitForPost(page);
    await page.locator(form + ' [type="submit"]').click();
    await answer;
    await page.locator('.mizzey-addresses__tag').waitFor();
    assert.equal(await page.locator('.mizzey-addresses__tag').count(), 1);
    // A second tab may already have deleted the open confirmation's address. The real 404 closes and refreshes.
    const create = await context.request.post(entry.url, { headers: { Accept: 'application/json' },
        form: { ...plan.address, mizzey_address_action: 'add', use_default: '', _wpnonce: nonce } });
    // A refused save answers 200 too: the body says whether the address was added.
    assert.equal(create.status(), 200);
    assert.equal((await create.json()).ok, true, 'the address was added');
    await page.locator(`${root} > [data-address-nav]`).click();
    await page.locator(form).waitFor();
    await page.locator(`${form} [data-address-nav]`).click();
    await page.waitForFunction(() => document.querySelectorAll('.mizzey-addresses__list > li').length === 2);
    const staleId = await page.locator(list).last().getAttribute('data-address-id');
    await open(1);
    const remove = await context.request.post(entry.url, { headers: { Accept: 'application/json' },
        form: { mizzey_address_action: 'delete', address_id: staleId, _wpnonce: nonce } });
    assert.equal(remove.status(), 200);
    answer = waitForPost(page);
    await page.locator('dialog[open] [type="submit"]').click();
    assert.equal((await answer).status(), 404);
    await page.waitForFunction(() => !document.querySelector('dialog[open]') && document.querySelectorAll('.mizzey-addresses__list > li').length === 1);
    assert.equal(await page.locator(`${root} > [role="alert"]`).count(), 1, 'a stale delete refreshes the list and explains the 404');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await open(0);
    assert.equal(await page.locator('dialog[open] .mizzey-overlay__panel').evaluate((el) => el.getAnimations().length), 0, 'reduced motion has no panel entrance animation');
    await page.locator('dialog[open] [data-address-keep]').click();
    await page.waitForFunction(() => !document.querySelector('dialog[open]'));
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'long addresses stay inside the page');
    assert.equal(documents, 0, 'add, validation, edit, default, delete and Back never navigate the document');
    assert.deepEqual(errors, []);
    await context.close();
    return { lang: entry.lang, width, documents, notice, icons, ok: true };
}

/** The existing axe installation is test tooling, found the same way as the other storefront scenarios. */
function axePath() {
    if (process.env.AXE_PATH) { return process.env.AXE_PATH; }
    for (const root of [path.join(os.homedir(), 'AppData', 'Local', 'npm-cache', '_npx'), path.join(os.homedir(), '.npm', '_npx')]) {
        for (const dir of fs.existsSync(root) ? fs.readdirSync(root) : []) {
            const file = path.join(root, dir, 'node_modules', 'axe-core', 'axe.min.js');
            if (fs.existsSync(file)) { return file; }
        }
    }
    throw new Error('axe-core is unavailable; set AXE_PATH to the existing test installation.');
}
async function audit(page, selector) {
    if (!await page.evaluate(() => !!window.axe)) { await page.addScriptTag({ path: axePath() }); }
    const violations = await page.evaluate(async (scope) => (await window.axe.run(scope)).violations
        .filter((v) => ['serious', 'critical'].includes(v.impact))
        .map((v) => ({ id: v.id, nodes: v.nodes.map((n) => `${n.target.join(' ')}: ${n.failureSummary}`) })), selector);
    assert.deepEqual(violations.map((v) => v.id), [], JSON.stringify(violations));
}
async function noScript(browser, entry) {
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 1000 } });
    await context.addCookies(entry.cookies);
    const page = await context.newPage();
    await page.goto(entry.url);
    await page.locator(root + ' > [data-address-nav]').click();
    await page.locator(form).waitFor();
    assert.equal(await page.locator(`${form} [type="submit"]`).first().textContent(), entry.lang === 'ar' ? 'حفظ العنوان' : 'Save address', 'Save is the default submit without script');
    for (const key of ['first_name', 'last_name', 'address_1', 'building', 'floor', 'apartment', 'landmark']) {
        await page.locator(form + ' [name="' + key + '"]').fill(plan.address[key]);
    }
    await page.locator(form + ' [name="place"]').selectOption('apartment');
    await page.locator(form + ' [name="state"]').selectOption(plan.address.state);
    const refresh = async () => {
        await Promise.all([page.waitForNavigation(), page.locator('[name="mizzey_address_refresh"]').click()]);
    };
    await refresh();
    const city = page.locator(form + ' [name="city"]');
    if (await city.evaluate((el) => el.tagName === 'SELECT')) {
        await city.selectOption(await city.locator('option').evaluateAll((options) => options.find((o) => o.value).value));
    } else { await city.fill(plan.address.city); }
    await refresh();
    const district = page.locator(form + ' [name="district"]');
    if (await district.evaluate((el) => el.tagName === 'SELECT')) {
        await district.selectOption(await district.locator('option').evaluateAll((options) => options.find((o) => o.value).value));
    } else { await district.fill(plan.address.district); }
    // The same POST validator answers inline even with script disabled.
    await page.locator(`${form} [name="phone"]`).focus();
    await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
    assert.equal(await page.locator(form + ' [name="first_name"]').inputValue(), plan.address.first_name);
    assert.equal(await page.locator(form + ' [name="phone"][aria-invalid="true"]').count(), 1);
    assert.equal(await page.locator(form + ' [aria-invalid="true"]').first().evaluate((el) => el === document.activeElement), true, 'no-script focuses the first error');
    assert.equal(await page.locator(`${root} [role="alert"]:visible`).count(), await page.locator(form + ' [aria-invalid="true"]').count());
    await page.locator(form + ' [name="phone"]').fill(plan.address.phone);
    await Promise.all([page.waitForNavigation(), page.locator(form + ' .mizzey-addresses__form-actions [type="submit"]').click()]);
    assert.equal(await page.locator(list).count(), 2);
    assert.equal(await page.locator('.mizzey-addresses__notice').count(), 1);
    await Promise.all([page.waitForNavigation(), page.locator(list).last().locator('[data-address-delete]').click()]);
    assert.equal(await page.locator(root + '[data-view="delete"]').count(), 1);
    await Promise.all([page.waitForNavigation(), page.locator(root + ' [type="submit"]').click()]);
    assert.equal(await page.locator(list).count(), 1);
    await context.close();
    return { lang: entry.lang, script: false, ok: true };
}

(async () => {
    const runtime = loadPlaywright();
    if (!runtime) { throw new Error('Playwright is unavailable; set PLAYWRIGHT_DIR.'); }
    const rows = [];
    for (const engine of (process.env.MIZZEY_ENGINES || 'chromium,webkit').split(',')) {
        const browser = await runtime.pw[engine].launch(engine === 'chromium' ? runtime.launch : { headless: true });
        try {
            for (const entry of plan.entries.filter((entry) => entry.engine === engine)) {
                rows.push({ engine, ...await (entry.width ? scenario(browser, entry, entry.width) : noScript(browser, entry))
                    .catch((e) => { e.stack = `${engine} ${entry.lang} ${entry.width || 'no-script'}: ${e.stack}`; throw e; }) });
            }
        } finally { await browser.close(); }
    }
    answer({ ok: true, rows });
})().catch((error) => answer({ ok: false, error: error.stack }, 1));
