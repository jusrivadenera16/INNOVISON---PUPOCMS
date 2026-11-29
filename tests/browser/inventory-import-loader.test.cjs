'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('inventory import actions show distinct loaders only after confirmation under strict CSP', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 60000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture = JSON.parse(execFileSync(php, ['tests/fixtures/inventory-modals.php'], {cwd: root, encoding: 'utf8', maxBuffer: 4 * 1024 * 1024}));
    const csp = JSON.parse(execFileSync(php, ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    const inventory = fs.readFileSync(path.join(root, 'resources/views/admin/inventory.blade.php'), 'utf8');
    const inventoryScript = inventory.slice(inventory.indexOf('    const itemModal ='), inventory.lastIndexOf('</script>'))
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
        for (const theme of ['light', 'dark']) for (const action of [
            {selector: '#inventoryImportAnalyzeBtn', title: 'Analyzing file', detail: /Reading the uploaded file/, confirm: true, upload: true},
            {selector: '#inventoryImportCommitBtn', title: 'Importing inventory', detail: /Saving the selected rows/, confirm: true},
            {selector: '#inventoryImportSavePendingBtn', title: 'Saving as pending', detail: /Saving your import draft/, confirm: false},
        ]) {
            const page = await browser.newPage({viewport: {width: 1366, height: 900}});
            const errors = []; page.on('pageerror', error => errors.push(error.message));
            await page.route('http://localhost/**', route => route.fulfill({contentType: 'text/html', headers: {'Content-Security-Policy': csp.policy}, body: `
                <!doctype html><html data-theme="${theme}"><head><meta charset="utf-8">
                <style nonce="${csp.nonce}">*{box-sizing:border-box}body{margin:0}${fixture.css}</style></head>
                <body class="admin-inventory-page"><main class="main" id="test-content">${fixture.markup}</main>
                <div id="test-content-loader"></div><div id="test-action-loader" aria-hidden="true"><span data-admin-loader-message-text></span><span data-admin-loader-detail></span></div>
                <script nonce="${csp.nonce}">
                window.violations=[];addEventListener('securitypolicyviolation', e=>violations.push(e.effectiveDirective));
                ${picker}${inventoryScript}
                const content=document.getElementById('test-content'), contentLoader=document.getElementById('test-content-loader'), actionLoader=document.getElementById('test-action-loader');
                ${layout.slice(copyStart, copyEnd)}${layout.slice(submitStart, submitEnd)}
                window.addEventListener('submit', e=>{window.submittedPath=new URL(e.submitter?.hasAttribute('formaction') ? e.submitter.formAction : e.target.action).pathname;e.preventDefault();});
                </script></body></html>`}));
            await page.goto('http://localhost/inventory-loader-test');
            if (action.upload) {
                await page.evaluate(() => {closeInventoryImportReviewModal(); openInventoryImportModal();});
                await page.locator('#inventoryImportAnalyzeForm input[type="file"]').setInputFiles({name: 'synthetic.csv', mimeType: 'text/csv', buffer: Buffer.from('name,quantity\nSynthetic item,10\n')});
            }
            await page.locator(action.selector).click();
            if (action.confirm) {
                assert.equal(await page.locator('#inventoryPostConfirmDialog').isVisible(), true);
                assert.equal(await page.locator('#test-action-loader').getAttribute('aria-hidden'), 'true', 'confirmation must not start the loader');
                await page.locator('#inventoryPostConfirmProceed').click();
            }
            assert.equal(await page.locator('#test-action-loader').getAttribute('aria-hidden'), 'false');
            assert.equal(await page.locator('[data-admin-loader-message-text]').textContent(), action.title);
            assert.match(await page.locator('[data-admin-loader-detail]').textContent(), action.detail);
            assert.equal(await page.locator('#test-action-loader').getAttribute('data-skeleton-kind'), 'inventory');
            const endpoint = action.upload ? 'analyze' : action.selector.includes('SavePending') ? 'pending' : 'commit';
            assert.equal(await page.evaluate(() => submittedPath), `/admin/inventory/import/${endpoint}`);
            assert.deepEqual(await page.evaluate(() => violations), []);
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally { await browser.close(); }
});
