'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('Inventory expiry modes, Edit preservation and import help work in both themes', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 180000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture = JSON.parse(execFileSync(php, ['tests/fixtures/inventory-modals.php'], {cwd: root, encoding: 'utf8', maxBuffer: 4 * 1024 * 1024}));
    const csp = JSON.parse(execFileSync(php, ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/inventory.blade.php'), 'utf8');
    const script = source.slice(source.indexOf('    const itemModal ='), source.lastIndexOf('</script>'))
        .replace(/\{\{ url\('\/admin\/inventory\/store'\) \}\}/g, '/admin/inventory/store');
    const picker = fs.readFileSync(path.join(root, 'public/js/inventory-expiration.js'), 'utf8');
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) for (const [width, height] of [[1366, 800], [390, 844], [320, 640]]) {
            const page = await browser.newPage({viewport: {width, height}}), errors = [];
            page.on('pageerror', error => errors.push(error.message));
            let initial = true;
            const posts = [];
            await page.route('http://localhost/**', route => {
                if (route.request().method() === 'POST') {
                    posts.push({url: route.request().url(), data: new URLSearchParams(route.request().postData())});
                    return route.fulfill({status: 303, headers: {Location: 'http://localhost/inventory-modal-test'}});
                }
                const draftId = route.request().url().match(/\/inventory\/import\/drafts\/([^/?]+)/)?.[1];
                const markup = fixture.draftMarkups[draftId] || (initial ? fixture.markup : fixture.pendingMarkup);
                initial = false;
                return route.fulfill({contentType: 'text/html', headers: {'Content-Security-Policy': csp.policy}, body: `
                <!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
                <style nonce="${csp.nonce}">*{box-sizing:border-box}body{margin:0;font-family:Arial,sans-serif}${fixture.css}</style>
                </head><body class="admin-inventory-page"><main class="main">${markup}</main>
                <script nonce="${csp.nonce}">window.violations=[];addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective));${picker}${script}</script></body></html>`});
            });
            await page.goto('http://localhost/inventory-modal-test');
            await page.waitForTimeout(150);
            assert.deepEqual(errors, []);
            const review = page.locator('#inventoryImportReviewModal');
            assert.equal(await review.isVisible(), true);
            assert.equal(await review.getByRole('button', {name: 'Discard Pending', exact: true}).count(), 0);
            assert.equal(await review.locator('input[type="date"]').first().evaluate(el => getComputedStyle(el).colorScheme), theme);
            assert.equal(await review.locator('[data-import-medicine-column]').isVisible(), false, 'medicine type column is hidden when every row is non-medicine');
            const category = review.locator('select[name="import_items[1][category]"]');
            const medicineType = review.locator('select[name="import_items[1][medicine_type]"]');
            await category.selectOption('Medicine');
            assert.equal(await medicineType.isVisible(), true);
            assert.equal(await medicineType.isEnabled(), true);
            assert.equal(await medicineType.getAttribute('required'), null);
            assert.deepEqual(await medicineType.locator('option').allTextContents(), ['Select medicine type (optional)', 'Analgesic', 'Antihistamine']);
            assert.equal(await medicineType.inputValue(), '');
            await medicineType.selectOption('Analgesic');
            assert.equal(await page.evaluate(() => new FormData(document.getElementById('inventoryImportCommitForm')).get('import_items[1][medicine_type]')), 'Analgesic');
            for (const nonMedicine of ['Equipment', 'Supplies']) {
                await category.selectOption(nonMedicine);
                assert.equal(await medicineType.isVisible(), false);
                assert.equal(await medicineType.isDisabled(), true);
                assert.equal(await page.evaluate(() => new FormData(document.getElementById('inventoryImportCommitForm')).has('import_items[1][medicine_type]')), false);
                assert.equal(await review.locator('[data-import-medicine-column]').isVisible(), false);
            }
            assert.equal(await review.locator('thead th').allTextContents().then(labels => labels.includes('Action')), false);
            assert.deepEqual(await review.locator('.inventory-import-row-select').first().evaluate(el =>
                [getComputedStyle(el).width, getComputedStyle(el).height]), ['16px', '16px']);
            const changeCategory = page.getByRole('button', {name: 'Change Category ▼', exact: true});
            await changeCategory.click();
            assert.equal(await page.locator('#inventoryImportCategoryOptions').isVisible(), true);
            await page.locator('#inventoryImportCategoryOptions [data-category="Medicine"]').click();
            assert.equal(await review.locator('[data-import-medicine-column]').isVisible(), true, 'bulk category updates medicine fields too');
            assert.equal(await medicineType.isEnabled(), true);
            await changeCategory.click();
            await page.locator('#inventoryImportCategoryOptions [data-category="Supplies"]').click();
            assert.equal(await review.locator('[data-import-medicine-column]').isVisible(), false);
            assert.equal(await page.locator('#inventoryImportCategoryOptions').isVisible(), false);
            assert.equal(await page.locator('#inventoryImportInfo').isVisible(), false);
            const help = page.locator('#inventoryImportInfoToggle');
            await help.click();
            assert.equal(await page.locator('#inventoryImportInfo').isVisible(), true);
            assert.match(await page.locator('#inventoryImportInfo').textContent(), /Synthetic-inventory.csv/);
            assert.match(await page.locator('#inventoryImportInfo').textContent(), /Only checked rows/);
            const bounds = await page.locator('#inventoryImportInfo').boundingBox();
            assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width + 1 && bounds.y >= 0 && bounds.y + bounds.height <= height);
            await page.keyboard.press('Escape');
            assert.equal(await page.locator('#inventoryImportInfo').isVisible(), false);
            await help.click();
            if (width > 600) await review.locator('.inventory-modal-title').click();
            else await help.click();
            assert.equal(await page.locator('#inventoryImportInfo').isVisible(), false, 'outside click closes the bubble');
            await help.focus(); await page.keyboard.press('Enter');
            assert.equal(await page.locator('#inventoryImportInfo').isVisible(), true);
            await page.screenshot({path: path.join(root, `storage/app/inventory-import-help-${theme}-${width}.png`)});
            await page.locator('[aria-label="Close import details"]').click();
            const footerBg = await review.locator('.modal-actions-row').evaluate(e => getComputedStyle(e).backgroundColor);
            assert.equal(footerBg, theme === 'dark' ? 'rgb(15, 23, 42)' : 'rgb(255, 255, 255)');
            const colors = await review.locator('.inventory-import-status-badge.is-ready').first().evaluate(e => ({bg: getComputedStyle(e).backgroundColor, fg: getComputedStyle(e).color}));
            assert.equal(colors.fg, theme === 'dark' ? 'rgb(167, 243, 195)' : 'rgb(22, 101, 52)');
            const header = review.locator('thead');
            await page.locator('#inventoryImportTableWrap').evaluate(e => {e.scrollTop = 200;});
            await page.waitForFunction(() => document.getElementById('inventoryImportTableWrap').scrollTop >= 199);
            const hb = await header.boundingBox(), tb = await page.locator('#inventoryImportTableWrap').boundingBox();
            assert.ok(Math.abs(hb.y - tb.y) < 3, `table header must stay above scrolling rows: ${JSON.stringify({hb,tb,theme,width})}`);
            await page.locator('#inventoryImportTableWrap').evaluate(e => {e.scrollTop = 0;});
            await page.waitForFunction(() => document.getElementById('inventoryImportTableWrap').scrollTop === 0);
            await page.locator('#inventoryImportToggleSelectBtn').click();
            assert.equal(await review.locator('.inventory-import-row-select:checked').count(), 0);
            await page.locator('#inventoryImportToggleSelectBtn').click();
            assert.equal(await review.locator('.inventory-import-row-select:checked').count(), 30);
            await page.locator('input[name="import_items[0][name]"]').fill('Reviewed item');
            assert.equal(await review.locator('.inventory-import-row-select:checked').count(), 31);
            await page.locator('input[name="import_items[1][selected]"]').uncheck();
            await page.locator('input[name="import_items[1][name]"]').fill('Unchecked edited row');
            assert.equal(await page.locator('input[name="import_items[1][selected]"]').isChecked(), false, 'editing a row must not silently select it');
            await page.screenshot({path: path.join(root, `storage/app/inventory-import-${theme}-${width}.png`)});
            await Promise.all([page.waitForEvent('domcontentloaded'), page.locator('#inventoryImportSavePendingBtn').click()]);
            assert.equal(posts.length, 1);
            assert.match(posts[0].url, /\/inventory\/import\/pending$/);
            assert.equal(posts[0].data.get('import_items[1][name]'), 'Unchecked edited row');
            assert.equal(posts[0].data.has('import_items[1][selected]'), false);
            assert.equal(posts[0].data.has('import_items[1][action]'), false);
            assert.equal(await review.isVisible(), false);
            await page.reload();
            assert.equal(await review.isVisible(), false, 'refresh must not reopen pending imports automatically');
            await page.locator('[data-inventory-action="open-import-manager"]').first().click();
            assert.equal(await page.locator('#inventoryImportManagerModal').isVisible(), true);
            assert.equal(await page.locator('.inventory-import-choice').count(), 2);
            await page.screenshot({path: path.join(root, `storage/app/inventory-import-manager-${theme}-${width}.png`)});
            const importChoice = page.locator('#inventoryImportManagerModal [data-inventory-action="open-import"]');
            const draftsChoice = page.locator('#inventoryPendingImportsButton');
            const choiceColors = choice => choice.evaluate(el => [getComputedStyle(el).backgroundColor,
                getComputedStyle(el.querySelector('strong')).color, getComputedStyle(el.querySelector('small')).color]);
            const highlighted = ['rgb(250, 204, 21)', 'rgb(112, 19, 27)', 'rgb(112, 19, 27)'];
            for (const choice of [importChoice, draftsChoice]) {
                await choice.hover();
                assert.deepEqual(await choiceColors(choice), highlighted, `${theme}: enabled card hover`);
                const motion = await choice.evaluate(async el => {
                    await Promise.all(el.getAnimations().filter(animation => animation.transitionProperty === 'transform').map(animation => animation.finished));
                    return [getComputedStyle(el).transform, getComputedStyle(el, '::before').animationName,
                        getComputedStyle(el, '::before').pointerEvents];
                });
                assert.notEqual(motion[0], 'none', `${theme}: card lifts on hover`);
                assert.equal(motion[1], 'inventory-import-choice-sweep');
                assert.equal(motion[2], 'none', 'light sweep must not intercept clicks');
            }
            await draftsChoice.evaluate(el => {el.disabled = true;});
            assert.notEqual((await choiceColors(draftsChoice))[0], highlighted[0], 'disabled Drafts must not highlight on hover');
            assert.equal(await draftsChoice.evaluate(el => getComputedStyle(el, '::before').animationName), 'none', 'disabled Drafts must not animate');
            await draftsChoice.evaluate(el => {el.disabled = false;});
            await page.mouse.move(0, 0);
            await importChoice.focus();
            await page.keyboard.press('Tab');
            assert.deepEqual(await choiceColors(draftsChoice), highlighted, `${theme}: Drafts keyboard focus`);
            await page.keyboard.press('Shift+Tab');
            assert.deepEqual(await choiceColors(importChoice), highlighted, `${theme}: keyboard focus`);
            await importChoice.hover();
            await page.screenshot({path: path.join(root, `storage/app/inventory-import-hover-${theme}-${width}.png`)});
            await page.emulateMedia({reducedMotion: 'reduce'});
            assert.deepEqual(await importChoice.evaluate(el => [getComputedStyle(el).transform,
                getComputedStyle(el, '::before').animationName]), ['none', 'none'], 'reduced motion disables lift and sweep');
            assert.deepEqual(await choiceColors(importChoice), highlighted, 'reduced motion keeps hover colors');
            await page.emulateMedia({reducedMotion: 'no-preference'});
            await page.locator('#inventoryImportManagerModal [data-inventory-action="open-import"]').click();
            assert.equal(await page.locator('#inventoryImportModal').isVisible(), true);
            assert.equal(await page.locator('#inventoryImportManagerModal').isVisible(), false);
            await page.locator('#inventoryImportModal [data-inventory-action="open-import-manager"]').click();
            await page.locator('#inventoryPendingImportsButton').click();
            const drafts = page.locator('#inventoryImportDraftsModal');
            assert.equal(await drafts.isVisible(), true);
            assert.equal(await drafts.locator('.inventory-import-draft-file').count(), 3);
            assert.equal(await review.count(), 0, 'file contents are not rendered until a file is opened');
            assert.match(await drafts.textContent(), /Synthetic-inventory.csv/);
            assert.match(await drafts.textContent(), /Second-inventory.csv/);
            assert.match(await drafts.textContent(), /Third-inventory.csv/);
            const draftInfoBounds = await drafts.locator('.inventory-import-draft-info').first().boundingBox();
            assert.ok(draftInfoBounds.width >= 140, 'file names must retain readable space on narrow screens');
            await page.screenshot({path: path.join(root, `storage/app/inventory-import-drafts-${theme}-${width}.png`)});
            await Promise.all([page.waitForEvent('domcontentloaded'), drafts.getByRole('link', {name: 'Open Third-inventory.csv', exact: true}).click()]);
            assert.equal(await review.isVisible(), true);
            assert.equal(await review.locator('tbody tr').count(), 2);
            assert.equal(await review.locator('input[name="import_items[0][name]"]').inputValue(), 'Third-inventory.csv item');
            assert.equal(await review.locator('.inventory-import-source-name').textContent(), 'Third-inventory.csv');
            await page.evaluate(() => openInventoryImportManagerModal());
            await page.locator('#inventoryPendingImportsButton').click();
            await Promise.all([page.waitForEvent('domcontentloaded'), drafts.getByRole('link', {name: 'Open Synthetic-inventory.csv', exact: true}).click()]);
            assert.equal(await review.isVisible(), true);
            assert.equal(await review.locator('tbody tr').count(), 31);
            assert.equal(await review.locator('input[name="import_items[1][name]"]').inputValue(), 'Synthetic item 1');
            await page.locator('#inventoryImportCommitBtn').click();
            assert.equal(await page.locator('#inventoryPostConfirmDialog').isVisible(), true);
            assert.match(await page.locator('#inventoryPostConfirmCopy').textContent(), /new item\(s\).*existing item\(s\)/);
            await page.locator('#inventoryPostConfirmCancel').click();
            assert.equal(posts.length, 1, 'cancelled confirmations must not submit');
            await page.evaluate(() => {closeInventoryImportReviewModal(); openModal();});
            assert.equal(await page.locator('#inventoryResetDialog, [data-inventory-action="open-inventory-reset"]').count(), 0);
            assert.equal(await page.locator('#iUnit option[value="gallon"]').count(), 1);
            await page.locator('#inventoryUnitDisplay').click();
            await page.locator('#inventoryUnitSearch').fill('gallon');
            await page.locator('.inventory-unit-option[data-unit-value="gallon"]').click();
            assert.equal(await page.locator('#inventoryUnitDisplay').textContent(), 'Gallon');
            assert.equal(await page.locator('#iUnit').inputValue(), 'gallon');
            assert.equal(await page.evaluate(() => new FormData(document.getElementById('itemForm')).get('unit')), 'gallon');
            assert.equal(await page.locator('[data-expiration-mode="month"]').getAttribute('aria-pressed'), 'true');
            assert.equal(await page.locator('#iExpYear').inputValue(), await page.evaluate(() => String(new Date().getFullYear())));
            await page.locator('#iExpMonth').selectOption('02'); await page.locator('#iExpYear').fill('2028');
            assert.equal(await page.locator('#iExpDate').inputValue(), '2028-02');
            assert.deepEqual(await page.evaluate(() => {const f = new FormData(document.getElementById('itemForm')); return [f.get('expiration_date'), f.get('expiration_precision')];}), ['2028-02', 'month']);
            await page.locator('[data-expiration-mode="date"]').click();
            assert.equal(await page.locator('#iExpExact').inputValue(), '', 'must not invent a day from month/year');
            await page.locator('#iExpExact').fill('2028-02-15');
            assert.equal(await page.locator('#iExpDate').inputValue(), '2028-02-15');
            await page.locator('[data-expiration-mode="not_indicated"]').click();
            assert.equal(await page.locator('#iExpDate').inputValue(), '');
            assert.deepEqual(await page.evaluate(() => {const f = new FormData(document.getElementById('itemForm')); return [f.get('expiration_date'), f.get('expiration_precision')];}), ['', 'not_indicated']);
            assert.equal(await page.locator('#iExpExact').isDisabled(), true);
            assert.match(await page.locator('#iExpHelp').textContent(), /does not mean/);
            for (const [date, mode] of [['2028-02-15', null], ['2028-02-29', 'date'], ['2028-02-29', 'month'], ['', 'not_indicated']]) {
                await page.evaluate(([date, mode]) => editItem({id: 1, name: 'Synthetic item', category: 'Supplies', quantity: 10, unit: 'pcs', date_added: '2026-11-29', expiration_date: date, expiration_precision: mode}), [date, mode]);
                assert.equal(await page.locator('#iExpDate').inputValue(), mode === 'month' ? '2028-02' : date);
                if (mode === 'month') {
                    await page.locator('[data-expiration-mode="date"]').click();
                    assert.equal(await page.locator('#iExpExact').inputValue(), '', 'saved month-only cutoffs are not printed exact dates');
                }
            }
            await page.locator('[data-expiration-mode="month"]').click();
            await page.locator('#iExpMonth').selectOption('04'); await page.locator('#iExpYear').fill('2028');
            await page.screenshot({path: path.join(root, `storage/app/inventory-expiration-${theme}-${width}.png`)});
            await page.evaluate(() => {document.getElementById('iCategory').value = 'Equipment'; toggleMedicineFields();});
            assert.equal(await page.locator('#medicineExpiryField').isVisible(), false);
            assert.equal(await page.locator('#iExpDate').isDisabled(), true);
            await page.evaluate(() => openModal());
            assert.equal(await page.locator('#iExpDate').inputValue(), '', 'Add must not reuse the edited expiry');
            assert.equal(await page.locator('#iExpYear').inputValue(), await page.evaluate(() => String(new Date().getFullYear())));
            assert.deepEqual(await page.evaluate(() => window.violations), []);
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {await browser.close();}
});
