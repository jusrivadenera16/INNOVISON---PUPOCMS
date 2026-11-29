'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('inventory reset requires a safe preview and exact typed confirmation in both themes under strict CSP', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture = JSON.parse(execFileSync(php, ['tests/fixtures/inventory-modals.php'], {cwd: root, encoding: 'utf8', maxBuffer: 4 * 1024 * 1024}));
    const csp = JSON.parse(execFileSync(php, ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/inventory.blade.php'), 'utf8');
    const script = source.slice(source.indexOf('    const itemModal ='), source.lastIndexOf('</script>'))
        .replace(/\{\{ url\('\/admin\/inventory\/store'\) \}\}/g, '/admin/inventory/store');
    const picker = fs.readFileSync(path.join(root, 'public/js/inventory-expiration.js'), 'utf8');
    const layout = fs.readFileSync(path.join(root, 'resources/views/layouts/admin.blade.php'), 'utf8');
    const copyStart = layout.indexOf('const resolveActionCopy = function');
    const copyEnd = layout.indexOf('const persistNavigationHandoff', copyStart);
    const submitStart = layout.indexOf("document.addEventListener('submit', function (event) {", layout.indexOf('window.AdminLoading ='));
    const submitEnd = layout.indexOf("window.addEventListener('resize'", submitStart);
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) for (const [width, height] of [[1366, 900], [390, 844], [320, 640]]) {
            const page = await browser.newPage({viewport: {width, height}}), errors = [];
            page.on('pageerror', error => errors.push(error.message));
            let scenario = 'safe', previews = 0;
            await page.route('http://localhost/**', async route => {
                const request = route.request();
                if (request.url().endsWith('/admin/inventory/reset-preview')) {
                    previews++;
                    if (scenario === 'network') return route.fulfill({status: 500, body: 'Synthetic error'});
                    return route.fulfill({contentType: 'application/json', body: JSON.stringify(scenario === 'blocked'
                        ? {item_count: 3, can_clear: false, confirmation_token: null, message: 'A patient issuance has missing details. Nothing was deleted.'}
                        : {item_count: 3, can_clear: true, patient_record_count: 2, confirmation_token: 'synthetic-signed-token', message: 'Safety checks passed.'})});
                }
                return route.fulfill({contentType: 'text/html', headers: {'Content-Security-Policy': csp.policy}, body: `
                    <!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
                    <style nonce="${csp.nonce}">*{box-sizing:border-box}body{margin:0;font-family:Arial,sans-serif}${fixture.css}</style></head>
                    <body class="admin-inventory-page"><main class="main" id="test-content">${fixture.pendingMarkup}</main>
                    <div id="test-content-loader"></div><div id="test-action-loader" aria-hidden="true"><span data-admin-loader-message-text></span><span data-admin-loader-detail></span></div>
                    <script nonce="${csp.nonce}">window.violations=[];addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective));
                    ${picker}${script}
                    const content=document.getElementById('test-content'), contentLoader=document.getElementById('test-content-loader'), actionLoader=document.getElementById('test-action-loader');
                    ${layout.slice(copyStart, copyEnd)}${layout.slice(submitStart, submitEnd)}
                    window.resetSubmissions=[];
                    window.addEventListener('submit', e=>{
                        if(e.target.id!=='inventoryResetForm') return;
                        window.resetSubmissions.push({url:e.target.action,data:Array.from(new FormData(e.target)),loader:document.querySelector('[data-admin-loader-message-text]').textContent});
                        e.preventDefault();
                    });
                    </script></body></html>`});
            });
            await page.goto('http://localhost/inventory-reset-test');
            const open = page.getByRole('button', {name: 'Clear Current Inventory', exact: true});
            const dialog = page.locator('#inventoryResetDialog'), input = page.locator('#inventoryResetConfirmation'), submit = page.locator('#inventoryResetSubmit');
            await open.click();
            await page.waitForFunction(() => !document.getElementById('inventoryResetConfirmation').disabled);
            assert.equal(await dialog.isVisible(), true);
            assert.match(await page.locator('#inventoryResetDescription').textContent(), /manual stock-only issuances/);
            assert.match(await page.locator('#inventoryResetStatus').textContent(), /3 inventory items.*2 linked patient/);
            assert.equal(await submit.isDisabled(), true);
            await input.fill('delete inventory');
            assert.equal(await submit.isDisabled(), true);
            await input.fill('DELETE INVENTORY');
            assert.equal(await submit.isEnabled(), true);
            const bounds = await dialog.boundingBox();
            assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width + 1 && bounds.height <= height - 30);
            await page.screenshot({path: path.join(root, `storage/app/inventory-reset-${theme}-${width}.png`)});
            await dialog.getByRole('button', {name: 'Cancel', exact: true}).click();
            assert.equal(await dialog.isVisible(), false);
            assert.equal(await page.evaluate(() => resetSubmissions.length), 0, 'cancel must never delete inventory');
            scenario = 'blocked';
            await open.click();
            await page.waitForFunction(() => document.getElementById('inventoryResetStatus').textContent.includes('missing details'));
            assert.equal(await input.isDisabled(), true);
            assert.equal(await submit.isDisabled(), true);
            assert.equal(await page.locator('#inventoryResetToken').inputValue(), '');
            await page.keyboard.press('Escape');
            assert.equal(await dialog.isVisible(), false);
            scenario = 'network';
            await open.click();
            await page.waitForFunction(() => document.getElementById('inventoryResetStatus').textContent.includes('could not be loaded'));
            assert.equal(await submit.isDisabled(), true, 'failed safety preview must fail closed');
            await page.keyboard.press('Escape');
            scenario = 'safe';
            await open.click();
            await page.waitForFunction(() => !document.getElementById('inventoryResetConfirmation').disabled);
            assert.equal(await input.inputValue(), '', 'each opening requires a new typed confirmation');
            await input.fill('DELETE INVENTORY');
            assert.deepEqual(await page.evaluate(() => violations), []);
            assert.deepEqual(errors, []);
            await submit.click();
            const posts = await page.evaluate(() => resetSubmissions);
            assert.equal(posts.length, 1);
            posts[0].data = new URLSearchParams(posts[0].data);
            assert.match(posts[0].url, /\/admin\/inventory\/reset$/);
            assert.equal(posts[0].data.get('confirmation'), 'DELETE INVENTORY');
            assert.equal(posts[0].data.get('confirmation_token'), 'synthetic-signed-token');
            assert.ok(posts[0].data.get('_token'), 'the CSRF form token is retained');
            assert.equal(posts[0].loader, 'Clearing current inventory');
            assert.equal(previews, 4);
            await page.close();
        }
    } finally { await browser.close(); }
});
