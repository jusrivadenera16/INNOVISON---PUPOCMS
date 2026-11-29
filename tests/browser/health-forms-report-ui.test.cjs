'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

test('Health Forms report controls match the standard UI in light and dark mode', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE,
    timeout: 120000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/reports/health-forms.blade.php'), 'utf8');
    const styleMatch = source.match(/<style\b(?:"[^"]*"|'[^']*'|[^'">])*>([\s\S]*?)<\/style>/i);
    const scriptMatch = source.match(/<script\b(?:"[^"]*"|'[^']*'|[^'">])*>([\s\S]*?)<\/script>/i);
    assert.ok(styleMatch, 'Health Forms report style block exists');
    assert.ok(scriptMatch, 'Health Forms report script block exists');
    assert.doesNotMatch(source, />Reset<\/a>/, 'filter modal no longer contains Reset');
    assert.match(source, /clipboard-document-list/, 'List action has an icon');

    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) {
            const page = await browser.newPage({viewport: {width: 1100, height: 760}});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
            await page.setContent(`<!doctype html><html data-theme="${theme}"><head>
                <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'nonce-report-ui'; script-src 'nonce-report-ui'; script-src-attr 'none'; style-src-attr 'none'">
                <style nonce="report-ui">*,*::before,*::after{box-sizing:border-box}${styleMatch[1]}</style></head><body>
                <div class="health-forms-head"><div class="health-forms-toolbar-actions">
                    <button type="button" class="health-forms-filter-trigger" data-open-health-forms-filter>
                        <svg class="health-forms-toolbar-icon" viewBox="0 0 24 24"><path d="M3 4h18l-7 8v7l-4 2v-9Z" /></svg><span>Filter</span>
                    </button>
                    <a class="health-forms-action" href="#"><svg class="health-forms-toolbar-icon" viewBox="0 0 24 24"><path d="M5 4h14v16H5Z" /></svg><span>List</span></a>
                </div></div>
                <div class="health-forms-stat-grid">
                    <div class="health-forms-stat-card"><span>Total List</span><strong>10</strong></div>
                    <div class="health-forms-stat-card"><span>Total Issued</span><strong>4</strong></div>
                    <div class="health-forms-stat-card"><span>Total Pending</span><strong>6</strong></div>
                    <div class="health-forms-stat-card"><span>With Conditions</span><strong>2</strong></div>
                </div>
                <div class="health-forms-filter-backdrop" id="healthFormsFilterModal" data-health-forms-filter-backdrop>
                    <aside class="health-forms-panel">
                        <button type="button" class="health-forms-filter-close" data-close-health-forms-filter aria-label="Close filter"><svg viewBox="0 0 24 24"><path d="m6 6 12 12M18 6 6 18" /></svg></button>
                        <h3>Filter Health Forms</h3><p class="health-forms-panel-copy">Filter records.</p>
                        <form class="health-forms-filter-form"><div class="health-forms-field"><label for="healthFormsSearch">User Type</label>
                            <select id="healthFormsSearch"><option value="">All User Types</option><option value="Student">Students</option></select>
                        </div><div class="health-forms-filter-actions"><button class="health-forms-btn" type="button">Apply</button></div></form>
                    </aside>
                </div>
                <script nonce="report-ui">window.cspViolations=[];addEventListener('securitypolicyviolation',event=>cspViolations.push(event.effectiveDirective));${scriptMatch[1]}</script>
                </body></html>`);

            const filter = page.locator('.health-forms-filter-trigger');
            const list = page.locator('.health-forms-action');
            const filterWidth = (await filter.boundingBox()).width;
            const listWidth = (await list.boundingBox()).width;
            assert.ok(filterWidth <= 114 && listWidth <= 114, 'toolbar actions remain compact');
            assert.ok(Math.abs(filterWidth - listWidth) <= 2, 'toolbar actions remain visually balanced');

            const expectedStatStyles = theme === 'dark'
                ? Array(4).fill(['rgb(30, 41, 59)', 'rgb(250, 204, 21)'])
                : [
                    ['rgb(241, 245, 249)', 'rgb(100, 116, 139)'],
                    ['rgb(220, 252, 231)', 'rgb(22, 163, 74)'],
                    ['rgb(254, 243, 199)', 'rgb(217, 119, 6)'],
                    ['rgb(254, 226, 226)', 'rgb(225, 29, 72)'],
                ];
            const statCards = page.locator('.health-forms-stat-card');
            assert.equal(await statCards.count(), 4);
            for (let index = 0; index < expectedStatStyles.length; index += 1) {
                const styles = await statCards.nth(index).evaluate(element => ({
                    iconBackground: getComputedStyle(element, '::before').backgroundColor,
                    iconColor: getComputedStyle(element, '::after').backgroundColor,
                }));
                assert.deepEqual(styles, {
                    iconBackground: expectedStatStyles[index][0],
                    iconColor: expectedStatStyles[index][1],
                }, `${theme}/summary card ${index + 1} icon treatment`);
            }

            for (const control of [filter, list]) {
                await control.hover();
                const controlName = await control.getAttribute('class');
                assert.equal(await control.locator('span').evaluate(element => getComputedStyle(element).color), 'rgb(112, 19, 27)', `${theme}/${controlName} text hover`);
                assert.equal(await control.locator('svg').evaluate(element => getComputedStyle(element).color), 'rgb(112, 19, 27)', `${theme}/${controlName} icon hover`);
            }

            await filter.click();
            assert.equal(await page.locator('#healthFormsFilterModal').evaluate(element => element.classList.contains('is-open')), true);
            const close = page.locator('.health-forms-filter-close');
            await close.hover();
            await page.waitForTimeout(400);
            assert.equal(await close.evaluate(element => getComputedStyle(element).backgroundColor), 'rgb(250, 204, 21)');
            assert.equal(await close.locator('svg').evaluate(element => getComputedStyle(element).color), 'rgb(112, 19, 27)');

            await page.locator('.premium-select-button').click();
            assert.equal(await page.locator('.premium-select-button').evaluate(element => getComputedStyle(element).borderRadius), '8px');
            assert.equal(await page.locator('.premium-select-menu').evaluate(element => getComputedStyle(element).borderRadius), '10px');
            const option = page.locator('.premium-select-option').nth(1);
            assert.equal(await option.evaluate(element => getComputedStyle(element).borderRadius), '6px');
            await option.hover();
            await page.waitForTimeout(400);
            assert.equal(await option.evaluate(element => getComputedStyle(element).backgroundColor), 'rgb(250, 204, 21)');
            assert.equal(await option.evaluate(element => getComputedStyle(element).color), 'rgb(112, 19, 27)');
            assert.equal(await option.evaluate(element => getComputedStyle(element, '::after').animationName), 'healthFormsOptionSweep');
            assert.deepEqual(await page.evaluate(() => window.cspViolations), []);
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
