'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('Inventory units: 18 choices, Add-only dialog, save, duplicate errors and historical units', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 180000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture = JSON.parse(execFileSync(php, ['tests/fixtures/inventory-modals.php'], {cwd: root, encoding: 'utf8', maxBuffer: 8 * 1024 * 1024}));
    const csp = JSON.parse(execFileSync(php, ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/inventory.blade.php'), 'utf8');
    const script = source.slice(source.indexOf('    const itemModal ='), source.lastIndexOf('</script>'))
        .replace(/\{\{ url\('\/admin\/inventory\/store'\) \}\}/g, '/admin/inventory/store');
    const picker = fs.readFileSync(path.join(root, 'public/js/inventory-expiration.js'), 'utf8');
    const requested = ['nebule', 'respule', 'suppository', 'lozenge', 'patch', 'packet', 'bundle',
        'swab', 'pad', 'cotton ball', 'gauze pad', 'bandage', 'dressing', 'iv bag', 'pre-filled syringe', 'iu', 'test', 'kit'];
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) {
            const page = await browser.newPage({viewport: {width: theme === 'light' ? 1366 : 390, height: 844}});
            const errors = [], posts = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('http://localhost/**', route => {
                if (route.request().method() === 'POST') {
                    assert.match(route.request().url(), /\/admin\/inventory\/(units|medicine-types)$/);
                    const payload = route.request().postDataJSON();
                    posts.push(payload);
                    const medicineType = route.request().url().endsWith('/medicine-types');
                    const duplicate = payload.name === 'Set' || payload.name === 'Existing Type';
                    return route.fulfill({status: duplicate ? 422 : 201, contentType: 'application/json',
                        body: JSON.stringify(duplicate ? {errors: {name: ['This entry already exists.']}} : medicineType ?
                            {medicine_type: {value: '77', label: payload.name}} : {unit: {value: payload.name, label: payload.name}})});
                }
                return route.fulfill({contentType: 'text/html', headers: {'Content-Security-Policy': csp.policy}, body: `
                    <!doctype html><html data-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
                    <style nonce="${csp.nonce}">*{box-sizing:border-box}body{margin:0;font-family:Arial}${fixture.css}</style></head>
                    <body class="admin-inventory-page"><main class="main">${fixture.markup}</main>
                    <script nonce="${csp.nonce}">window.violations=[];addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective));${picker}${script}</script></body></html>`});
            });
            await page.goto('http://localhost/unit-test');
            assert.equal(await page.locator('#inventoryImportReviewModal [data-add-inventory-unit]').count(), 0);
            for (const selector of ['#iUnit', '#iDispensingUnit', '#inventoryImportUnit1']) {
                const values = await page.locator(`${selector} option`).evaluateAll(options => options.map(option => option.value));
                for (const unit of requested) assert.ok(values.includes(unit), `${selector} missing ${unit}`);
            }
            await page.evaluate(() => {closeInventoryImportReviewModal(); openModal();});
            await page.locator('#iName').fill('Unsaved item');
            assert.deepEqual(await page.locator('#iName').evaluate(input => [
                getComputedStyle(input).borderTopWidth,
                getComputedStyle(input).paddingLeft,
                getComputedStyle(input.closest('.form-group')).borderTopWidth,
                input.closest('.inventory-field-control').querySelectorAll('.inventory-field-icon svg:not([hidden])').length,
            ]), ['0px', '12px', '0px', 1]);
            const categoryIconState = () => page.locator('#itemModal [data-inventory-category-icon]').evaluateAll(icons =>
                icons.map(icon => Array.from(icon.querySelectorAll('svg')).filter(svg => getComputedStyle(svg).display !== 'none').map(svg => svg.dataset.inventoryIconCategory)));
            assert.deepEqual(await categoryIconState(), [['Medicine'], ['Medicine'], ['Medicine']]);
            for (const category of ['Supplies', 'Equipment']) {
                await page.locator('#iCategory').selectOption(category);
                assert.deepEqual(await categoryIconState(), [['other'], ['other'], ['other']]);
            }
            await page.locator('#iCategory').selectOption('Medicine');
            for (const selector of ['#medicineFields', '#medicineFields .form-group']) {
                assert.deepEqual(await page.locator(selector).first().evaluate(el => [
                    getComputedStyle(el).backgroundColor, getComputedStyle(el).boxShadow, getComputedStyle(el).borderLeftWidth,
                ]), ['rgba(0, 0, 0, 0)', 'none', '0px']);
            }
            assert.equal(await page.locator('#inventoryUnitWrap > .inventory-field-icon rect').count(), 1);
            assert.equal(await page.locator('#inventoryDispensingUnitWrap > .inventory-field-icon rect').count(), 1);
            assert.equal(await page.locator('#inventoryCategoryDisplay').evaluate(button => getComputedStyle(button).paddingLeft), theme === 'light' ? '58px' : '50px');
            await page.screenshot({path: path.join(root, `storage/app/inventory-item-fields-${theme}.png`)});
            await page.locator('#inventoryUnitDisplay').click();
            const add = page.locator('[data-add-inventory-unit="iUnit"]');
            const searchBounds = await page.locator('#inventoryUnitSearch').boundingBox();
            const addBounds = await add.boundingBox();
            assert.ok(addBounds.x >= searchBounds.x + searchBounds.width, 'Add Unit sits to the right of Search unit');
            await add.hover();
            assert.deepEqual(await add.evaluate(button => [
                getComputedStyle(button, '::before').animationName,
                getComputedStyle(button, '::before').pointerEvents,
            ]), ['inventory-add-unit-sweep', 'none']);
            await page.emulateMedia({reducedMotion: 'reduce'});
            assert.equal(await add.evaluate(button => getComputedStyle(button, '::before').animationName), 'none');
            await page.emulateMedia({reducedMotion: 'no-preference'});
            await add.click();
            const dialog = page.locator('#inventoryUnitDialog');
            assert.equal(await dialog.isVisible(), true);
            assert.equal(await dialog.locator('input:not([type="hidden"])').count(), 1);
            assert.equal(await dialog.locator('header, [aria-label="Close Add Unit"]').count(), 0);
            assert.deepEqual(await page.locator('#inventoryUnitName').evaluate(input => [
                getComputedStyle(input).fontSize, getComputedStyle(input, '::placeholder').fontSize,
            ]), ['13px', '12px']);
            for (const button of [dialog.getByRole('button', {name: 'Cancel', exact: true}), page.locator('#inventoryUnitSave')]) {
                await button.hover();
                assert.equal(await button.evaluate(el => getComputedStyle(el, '::before').animationName), 'inventory-add-unit-sweep');
                await page.mouse.move(0, 0);
            }
            await page.locator('#inventoryUnitName').fill('Set');
            await page.locator('#inventoryUnitSave').click();
            await page.locator('#inventoryUnitError').waitFor({state: 'visible'});
            assert.match(await page.locator('#inventoryUnitError').textContent(), /already exists/);
            assert.equal(await dialog.isVisible(), true);
            await page.locator('#inventoryUnitName').fill('Carton Tray');
            await page.screenshot({path: path.join(root, `storage/app/inventory-add-unit-${theme}.png`)});
            await page.locator('#inventoryUnitSave').click();
            await dialog.waitFor({state: 'hidden'});
            assert.equal(await page.locator('#iUnit').inputValue(), 'Carton Tray');
            assert.equal(await page.locator('#inventoryUnitDisplay').textContent(), 'Carton Tray');
            assert.equal(await page.locator('#iName').inputValue(), 'Unsaved item', 'Saving a unit must not reset the item form');
            assert.equal(await page.locator('#inventoryPostConfirmDialog').isVisible(), false);
            for (const selector of ['#iUnit', '#iDispensingUnit', '#inventoryImportUnit1']) {
                assert.equal(await page.locator(`${selector} option[value="Carton Tray"]`).count(), 1);
            }
            await page.locator('#inventoryUnitDisplay').click();
            await page.locator('#inventoryUnitSearch').fill('Carton Tray');
            await page.locator('.inventory-unit-option[data-unit-value="Carton Tray"]').click();
            assert.equal(await page.locator('#iUnit').inputValue(), 'Carton Tray');
            await page.locator('#inventoryUnitDisplay').click();
            await add.click();
            await page.keyboard.press('Escape');
            assert.equal(await dialog.isVisible(), false);
            assert.equal(posts.length, 2, 'Cancel must not save, and saving a unit must not submit inventory');
            await page.locator('#inventoryMedicineTypeDisplay').click();
            await page.locator('#inventoryMedicineTypeSearch').fill('New Type');
            const addMedicine = page.locator('#inventoryAddMedicineTypeBtn');
            const medicineSearchBounds = await page.locator('#inventoryMedicineTypeSearch').boundingBox();
            assert.ok((await addMedicine.boundingBox()).x >= medicineSearchBounds.x + medicineSearchBounds.width);
            assert.equal(await page.locator('.inventory-medicine-type-option[data-medicine-type-value="__custom__"]').count(), 0);
            assert.equal(await page.locator('#medicineTypeCustomWrap').count(), 0);
            await addMedicine.click();
            const medicineDialog = page.locator('#inventoryMedicineTypeDialog');
            assert.equal(await medicineDialog.isVisible(), true);
            assert.equal(await medicineDialog.locator('header').count(), 0);
            assert.equal(await medicineDialog.locator('input:not([type="hidden"])').count(), 1);
            assert.equal(await page.locator('#inventoryMedicineTypeName').inputValue(), 'New Type');
            await page.locator('#inventoryMedicineTypeName').fill('Existing Type');
            await page.locator('#inventoryMedicineTypeSave').click();
            await page.locator('#inventoryMedicineTypeError').waitFor({state: 'visible'});
            assert.match(await page.locator('#inventoryMedicineTypeError').textContent(), /already exists/);
            await page.locator('#inventoryMedicineTypeName').fill('New Type');
            await page.screenshot({path: path.join(root, `storage/app/inventory-add-medicine-type-${theme}.png`)});
            await page.locator('#inventoryMedicineTypeSave').click();
            await medicineDialog.waitFor({state: 'hidden'});
            assert.equal(await page.locator('#iMedicineType').inputValue(), '77');
            assert.equal(await page.locator('#inventoryMedicineTypeDisplay').textContent(), 'New Type');
            assert.equal(await page.locator('#iName').inputValue(), 'Unsaved item');
            assert.equal(await page.locator('#inventoryPostConfirmDialog').isVisible(), false);
            assert.equal(await page.evaluate(() => new FormData(document.getElementById('itemForm')).get('medicine_type_id')), '77');
            await page.locator('#inventoryMedicineTypeDisplay').click();
            await page.locator('#inventoryMedicineTypeSearch').fill('New Type');
            await page.locator('.inventory-medicine-type-option[data-medicine-type-value="77"]').click();
            assert.equal(await page.locator('#iMedicineType').inputValue(), '77');
            assert.equal(posts.length, 4);
            await page.evaluate(() => editItem({id: 1, name: 'Historical item', category: 'Medicine', quantity: 10,
                unit: 'Legacy crate', dispensing_unit: 'Legacy portion', units_per_stock_unit: 12, date_added: '2026-11-29'}));
            assert.equal(await page.locator('#iUnit').inputValue(), 'Legacy crate');
            assert.equal(await page.locator('#iDispensingUnit').inputValue(), 'Legacy portion');
            assert.equal(await page.locator('#iUnitsPerStockUnit').inputValue(), '12');
            await page.evaluate(() => {closeModal(); openRestockModal({id: 1, name: 'Synthetic stock', quantity: 2, unit: 'box'});});
            await page.locator('#restockQuantity').fill('5');
            assert.equal(await page.locator('#restockPreviewLine').textContent(), '7 box');
            assert.equal(await page.locator('#restockQuantity').evaluate(el => el.closest('.inventory-field-control').querySelectorAll('svg').length), 1);
            assert.deepEqual(await page.locator('#restockQuantity').evaluate(el => [
                getComputedStyle(el).borderBottomWidth, getComputedStyle(el).paddingLeft,
                getComputedStyle(el.closest('.form-group')).borderTopWidth,
            ]), ['0px', '12px', '0px']);
            await page.screenshot({path: path.join(root, `storage/app/inventory-restock-fields-${theme}.png`)});
            await page.evaluate(() => {closeRestockModal(); openIssueModal({id: 1, name: 'Synthetic stock', quantity: 2,
                unit: 'box', dispensing_unit: 'nebule', units_per_stock_unit: 12});});
            await page.locator('#issueQuantity').fill('3');
            assert.match(await page.locator('#issueCurrentStock').textContent(), /24 nebule/);
            assert.match(await page.locator('#issuePreviewLine').textContent(), /21 nebule/);
            await page.evaluate(() => openIssueModal({id: 2, name: 'Sachet stock', quantity: 2,
                unit: 'Sachet', dispensing_unit: 'sachet', units_per_stock_unit: 1}));
            assert.equal(await page.locator('#issueQuantity').isDisabled(), false);
            assert.equal(await page.locator('#issueQuantity').getAttribute('max'), '2');
            await page.locator('#issueQuantity').fill('1');
            assert.match(await page.locator('#issueCurrentStock').textContent(), /2 sachet/i);
            assert.match(await page.locator('#issuePreviewLine').textContent(), /1 sachet/i);
            await page.evaluate(() => {
                for (const [id, value] of [['iCategory', 'Supplies'], ['iUnit', 'sachet'], ['iDispensingUnit', 'sachet']]) {
                    const select = document.getElementById(id);
                    select.value = value;
                    select.dispatchEvent(new Event('change', {bubbles: true}));
                }
            });
            assert.equal(await page.locator('#iUnitsPerStockUnit').inputValue(), '1');
            assert.equal(await page.locator('#iUnitsPerStockUnit').evaluate(input => input.readOnly), true);
            assert.equal(await page.locator('#issueRemarks').evaluate(el => el.closest('.inventory-field-control').querySelectorAll('svg').length), 1);
            await page.locator('#issueReasonDisplay').click();
            await page.locator('[data-issue-reason-value="Clinic Usage"]').click();
            assert.equal(await page.locator('#issueReason').inputValue(), 'Clinic Usage');
            await page.screenshot({path: path.join(root, `storage/app/inventory-issue-fields-${theme}.png`)});
            assert.deepEqual(errors, []);
            assert.deepEqual(await page.evaluate(() => violations), []);
            await page.close();
        }
    } finally {await browser.close();}
});
