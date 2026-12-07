/**
 * 069 slice 5, ACCT-07. Only the disposable local site or synthetic staging, with this branch installed.
 * node mizzey-site/tests/browser/track-order.cjs <plan.json>
 * Plan: { pages: [{ url, orderNumber, billingEmail, statusText, privateText: [item, address, phone, price] }] }
 * Supply English and Arabic URLs and synthetic shipped orders with tracking numbers.
 * Ten submissions per run, within the real network limit. Wait 15 minutes between runs.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { loadPlaywright } = require('./_theme-preview.cjs');

async function fill(page, number, email) {
    await page.locator('#mizzey-track-number').fill(number);
    await page.locator('#mizzey-track-email').fill(email);
}

async function submit(page) {
    const [response] = await Promise.all([
        page.waitForResponse((res) => res.request().method() === 'POST' && res.request().headers()['x-mizzey-tracking'] === '1'),
        page.locator('[data-mizzey-tracking-form] [type="submit"]').click(),
    ]);
    assert.match(response.headers()['cache-control'], /no-store/);
    await page.waitForFunction(() => !document.querySelector('[data-mizzey-tracking] [aria-busy="true"]'));
    return response;
}

async function inPlace(browser, fixture) {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
    try {
        const page = await context.newPage();
        let documents = 0;
        page.on('request', (request) => { if (request.isNavigationRequest() && request.frame() === page.mainFrame()) ++documents; });
        await page.goto(fixture.url, { waitUntil: 'networkidle' });
        const address = page.url();
        const before = documents;
        assert.equal(await page.locator('h1').count(), 1);
        await fill(page, '  #' + fixture.orderNumber + '  ', fixture.billingEmail.toUpperCase());
        await submit(page);
        await page.locator('.mizzey-tracking__found').waitFor();
        assert.equal(documents, before, 'successful lookup must not load a document');
        assert.equal(page.url(), address, 'no lookup data in history');
        assert.ok((await page.locator('.mizzey-status-label').innerText()).includes(fixture.statusText));
        assert.equal(await page.locator('.mizzey-status-timeline').count(), 1);
        assert.equal(await page.locator('.mizzey-order__tracking').count(), 1);
        assert.equal(await page.locator('h1').count(), 1);
        assert.equal(await page.locator('.mizzey-tracking__title').evaluate((el) => el === document.activeElement), true);
        const result = await page.locator('[data-mizzey-tracking-result]').innerText();
        for (const secret of fixture.privateText) assert.equal(result.includes(secret), false, 'private order detail disclosed');
        assert.equal(await page.locator('[data-mizzey-tracking-announcement][aria-live="polite"]').count(), 1);
        for (const width of [360, 390, 1440, 1920]) {
            await page.setViewportSize({ width, height: 1000 });
            assert.equal(await page.locator('.mizzey-tracking').evaluate((el) => el.scrollWidth <= el.clientWidth), true, 'result overflows');
        }
        await page.locator('[data-mizzey-track-another]').click();
        assert.equal(documents, before, 'Track another order returns to the form in place');
        assert.equal(await page.locator('#mizzey-track-number').inputValue(), '');
        await fill(page, '999999999', fixture.billingEmail);
        await submit(page);
        await page.locator('[data-mizzey-tracking-result] [data-mizzey-tracking-failure]').waitFor();
        assert.equal(documents, before, 'failed lookup must not load a document');
        assert.equal(page.url(), address);
        assert.equal(await page.locator('#mizzey-track-number').inputValue(), '999999999');
        assert.equal(await page.locator('#mizzey-track-email').inputValue(), fixture.billingEmail);
        assert.equal(await page.locator('[data-mizzey-tracking-result] [data-mizzey-tracking-failure]').evaluate((el) => el === document.activeElement), true);
        assert.equal(await page.locator('[type="submit"]').isEnabled(), true);
        await fill(page, '', '');
        await submit(page);
        assert.equal(await page.locator('[aria-invalid="true"]').count(), 2);
        assert.equal(await page.locator('#mizzey-track-number').evaluate((el) => el === document.activeElement), true);
        assert.equal(await page.locator('[data-mizzey-tracking-result] [role="alert"]').count(), 0);
    } finally {
        await context.close();
    }
}

async function withoutScript(browser, fixture) {
    const context = await browser.newContext({ javaScriptEnabled: false });
    try {
        const page = await context.newPage();
        await page.goto(fixture.url);
        const address = page.url();
        await fill(page, String(fixture.orderNumber), fixture.billingEmail);
        const [response] = await Promise.all([page.waitForNavigation(), page.locator('[type="submit"]').click()]);
        assert.equal(response.request().method(), 'POST');
        assert.match(response.headers()['cache-control'], /no-store/);
        assert.equal(page.url(), address);
        assert.equal(await page.locator('.mizzey-tracking__found').count(), 1);
        assert.equal(await page.locator('h1').count(), 1);
        await Promise.all([page.waitForNavigation(), page.locator('[data-mizzey-track-another]').click()]);
        await fill(page, '999999999', fixture.billingEmail);
        await Promise.all([page.waitForNavigation(), page.locator('[type="submit"]').click()]);
        assert.equal(await page.locator('#mizzey-track-number').inputValue(), '999999999');
        assert.equal(await page.locator('#mizzey-track-email').inputValue(), fixture.billingEmail);
        assert.equal(await page.locator('[data-mizzey-tracking-result] [data-mizzey-tracking-failure]').count(), 1);
    } finally {
        await context.close();
    }
}

(async () => {
    const plan = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
    assert.equal(plan.pages.length, 2, 'provide the EN and AR synthetic fixtures');
    const shared = loadPlaywright();
    assert.ok(shared, 'Playwright and its browser must be installed locally');
    const browser = await shared.pw.chromium.launch(shared.launch);
    try {
        for (const fixture of plan.pages) {
            assert.ok(Array.isArray(fixture.privateText) && fixture.privateText.length >= 4);
            await inPlace(browser, fixture);
            await withoutScript(browser, fixture);
        }
        console.log(JSON.stringify({ test: 'track-order', pass: true, languages: 2, documentsCounted: true }));
    } finally {
        await browser.close();
    }
})().catch((error) => { console.error(error.stack); process.exitCode = 1; });
