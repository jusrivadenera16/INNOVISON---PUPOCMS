'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const {execFileSync} = require('node:child_process');
const test = require('node:test');
const root = path.resolve(__dirname, '../..');

test('conversion copy is universal, follows selected units and never invents a conversion', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture = JSON.parse(execFileSync(php, ['tests/fixtures/inventory-modals.php'], {cwd: root, encoding: 'utf8', maxBuffer: 8 * 1024 * 1024}));
    const csp = JSON.parse(execFileSync(php, ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    // The fixture is rendered separately from the CSP response; give its style blocks the test nonce.
    fixture.markup = fixture.markup.replace(/<style\b[^>]*>/g, `<style nonce="${csp.nonce}">`);
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/inventory.blade.php'), 'utf8');
    const start = source.indexOf('    const itemModal =');
    const script = source.slice(start, source.indexOf('</script>', start)).replace(/\{\{ url\('\/admin\/inventory\/store'\) \}\}/g, '/admin/inventory/store');
    const picker = fs.readFileSync(path.join(root, 'public/js/inventory-expiration.js'), 'utf8');
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    const screenshots = fs.mkdtempSync(path.join(os.tmpdir(), 'inventory-conversion-copy-'));
    try {
        for (const theme of ['light', 'dark']) for (const width of [1366, 390, 320]) {
            const page = await browser.newPage({viewport: {width, height: 900}});
            const errors = []; page.on('pageerror', error => errors.push(error.message));
            await page.route('http://localhost/**', route => route.fulfill({contentType: 'text/html; charset=utf-8', headers: {'Content-Security-Policy': csp.policy}, body: `<!doctype html><html data-theme="${theme}"><meta charset="utf-8"><style nonce="${csp.nonce}">*{box-sizing:border-box}body{margin:0;font-family:Arial}${fixture.css}</style><body class="admin-inventory-page"><main>${fixture.markup}</main><script nonce="${csp.nonce}">window.violations=[];addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective));${picker}${script}</script></body></html>`}));
            await page.goto('http://localhost/conversion-copy');
            await page.evaluate(() => { closeInventoryImportReviewModal(); openModal(); });
            const input = page.locator('#iUnitsPerStockUnit'), equation = page.locator('#iDispensingQuantityEquation'), help = page.locator('#iDispensingQuantityHelp');
            await page.locator('#iCategory').selectOption('Supplies');
            assert.equal(await page.locator('label[for="iUnitsPerStockUnit"]').textContent(), 'Quantity per Stock Unit');
            assert.equal(await input.getAttribute('placeholder'), 'Enter quantity');
            for (const [stock, dispensing, quantity] of [['gallon', 'ml', '4000'], ['box', 'tablet', '12'], ['bottle', 'ml', '100'], ['kit', 'test', '10']]) {
                await page.locator('#iUnit').selectOption(stock);
                await page.locator('#iDispensingUnit').selectOption(dispensing);
                await input.fill('');
                assert.equal(await equation.textContent(), `1 ${stock} = ... ${dispensing}`);
                assert.match(await help.textContent(), /product label/);
                await input.fill(quantity);
                assert.equal(await equation.textContent(), `1 ${stock} = ${quantity} ${dispensing}`);
                assert.equal(await input.getAttribute('placeholder'), 'Enter quantity');
            }
            await page.locator('#iUnit').selectOption('gallon');
            await page.locator('#iDispensingUnit').selectOption('ml');
            await input.fill('4000');
            const field = page.locator('#itemsPerUnitField');
            await field.scrollIntoViewIfNeeded();
            const bounds = await field.boundingBox();
            assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width + 1);
            await page.screenshot({path: path.join(screenshots, `${theme}-${width}-gallon.png`)});
            await page.locator('#iUnit').selectOption('sachet');
            await page.locator('#iDispensingUnit').selectOption('sachet');
            assert.equal(await input.inputValue(), '1');
            assert.equal(await input.evaluate(el => el.readOnly), true);
            assert.equal(await equation.textContent(), '1 sachet = 1 sachet');
            assert.match(await help.textContent(), /Same unit.*1:1/);
            await page.locator('#iDispensingUnit').selectOption('');
            assert.equal(await equation.isVisible(), false);
            assert.match(await help.textContent(), /Select a dispensing unit/);
            await page.evaluate(() => editItem({id: 1, name: 'Synthetic container', category: 'Supplies', unit: 'bottle', dispensing_unit: 'ml', units_per_stock_unit: 250, quantity: 2, consumed: 0, date_added: '2026-12-01'}));
            assert.equal(await input.inputValue(), '250');
            assert.equal(await equation.textContent(), '1 bottle = 250 ml');
            await page.evaluate(() => openModal());
            assert.equal(await input.inputValue(), '');
            assert.equal(await equation.isVisible(), false);
            assert.deepEqual(errors, []);
            assert.deepEqual(await page.evaluate(() => violations), []);
            await page.close();
        }
        console.log('Synthetic conversion-copy screenshots: ' + screenshots);
    } finally { await browser.close(); }
});
