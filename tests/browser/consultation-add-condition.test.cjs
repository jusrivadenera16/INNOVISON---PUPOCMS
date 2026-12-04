'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const {execFileSync} = require('node:child_process');
const test = require('node:test');
const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'resources/views/admin/consult-form.blade.php'), 'utf8');
const between = (start, end) => {
    const a = source.indexOf(start), b = source.indexOf(end, a);
    assert.ok(a >= 0 && b > a, start); return source.slice(a, b);
};

test('Add Condition is next to search, uses medical categories and updates the selected alphabetical option without losing consultation input', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const markup = execFileSync(process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe', ['tests/fixtures/consultation-add-condition.php'], {cwd: root, encoding: 'utf8'})
        .replace(/action="[^"]*"/, 'action="http://clinic.test/admin/medical-conditions"');
    const css = [...source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)].map(match => match[1]).join('\n');
    const enhancer = between('        const closeClinicSelects = function', "        certificateSelect?.addEventListener('change'");
    const script = fs.readFileSync(path.join(root, 'public/js/consultation-add-condition.js'), 'utf8');
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    const screenshots = fs.mkdtempSync(path.join(os.tmpdir(), 'clinic-add-condition-'));
    try {
        for (const theme of ['light', 'dark']) for (const width of [1100, 390, 320]) {
            const page = await browser.newPage({viewport: {width, height: 800}});
            const errors = []; page.on('pageerror', error => errors.push(error.message));
            await page.route('http://clinic.test/condition-test', route => route.fulfill({contentType: 'text/html', body: `<html data-theme="${theme}"><style>*{box-sizing:border-box}body{margin:0;font-family:Arial}${css}</style><body>
                <div class="consultation-main" style="padding:20px"><form id="consultationForm"><textarea id="remarks">Keep unsaved assessment</textarea>
                <select id="consultCondition" data-clinic-select><option value="" disabled selected>Select diagnosis / classification</option><option value="1">Abdominal pain</option><option value="2">Fever</option><option value="3">Zoster</option></select></form></div>${markup}</body></html>`}));
            await page.goto('http://clinic.test/condition-test');
            await page.addScriptTag({content: `const certificateSelect=null; const syncPopulatedFieldState=()=>{}; ${enhancer}`});
            await page.addScriptTag({content: script});
            await page.locator('#consultCondition').locator('..').locator('.clinic-select-display').click();
            const add = page.getByRole('button', {name: 'Add Condition', exact: true});
            const search = page.locator('.clinic-select-search');
            await search.fill('missing test');
            assert.equal(await add.isVisible(), true);
            const a = await add.boundingBox(), s = await search.boundingBox();
            assert.ok(a.x >= s.x + s.width && Math.abs(a.y + a.height / 2 - s.y - s.height / 2) < 3);
            await page.screenshot({path: path.join(screenshots, `${theme}-${width}-search.png`)});
            await add.click();
            const modal = page.locator('#consultationConditionModal');
            const category = page.locator('#consultationConditionCategoryTrigger');
            await category.click();
            const choice = page.locator('#consultationConditionCategoryMenu').getByRole('option', {name: 'Category A - Synthetic Medical Category', exact: true});
            const categoryMenu = await page.locator('#consultationConditionCategoryMenu').boundingBox();
            const dialog = await modal.locator('.consultation-mar-dialog').boundingBox();
            assert.ok(categoryMenu.y + categoryMenu.height <= dialog.y + dialog.height);
            await page.mouse.move(0, 0);
            assert.equal(await choice.evaluate(el => getComputedStyle(el).color), theme === 'dark' ? 'rgb(248, 250, 252)' : 'rgb(112, 19, 27)');
            await choice.hover();
            await page.waitForFunction(() => {
                const option = document.querySelector('#consultationConditionCategoryMenu .clinic-select-option:hover');
                return option && getComputedStyle(option).color === 'rgb(112, 19, 27)'
                    && getComputedStyle(option).backgroundColor === 'rgb(255, 243, 176)';
            });
            assert.equal(await choice.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 243, 176)');
            await page.screenshot({path: path.join(screenshots, `${theme}-${width}-category.png`)});
            await choice.click();
            await page.locator('#consultationConditionName').fill('Test condition');
            let requests = 0;
            await page.route('**/admin/medical-conditions', async route => {
                requests++;
                assert.deepEqual(route.request().postDataJSON(), {name: 'Test condition', category_id: '11'});
                await route.fulfill({status: requests === 1 ? 422 : 201, contentType: 'application/json', body: JSON.stringify(requests === 1
                    ? {errors: {name: ['Synthetic duplicate error']}}
                    : {condition: {id: 9, name: 'Test condition', category_id: 11}})});
            });
            await page.getByRole('button', {name: 'Save Condition', exact: true}).click();
            await page.locator('#consultationConditionError').waitFor({state: 'visible'});
            assert.equal(await modal.isVisible(), true);
            assert.equal(await page.locator('#consultationConditionCategorySelect').inputValue(), '11');
            await page.screenshot({path: path.join(screenshots, `${theme}-${width}.png`)});
            await page.getByRole('button', {name: 'Save Condition', exact: true}).click();
            await modal.waitFor({state: 'hidden'});
            assert.equal(await page.locator('#consultCondition').inputValue(), '9');
            assert.deepEqual(await page.locator('#consultCondition option').allTextContents(), ['Select diagnosis / classification', 'Abdominal pain', 'Fever', 'Test condition', 'Zoster']);
            assert.equal(await page.locator('#remarks').inputValue(), 'Keep unsaved assessment');
            assert.equal(await search.inputValue(), '');
            await page.locator('#consultCondition').locator('..').locator('.clinic-select-display').click();
            assert.equal(await page.locator('.clinic-select-menu').getByRole('button', {name: 'Test condition', exact: true}).isVisible(), true);
            await add.click();
            await category.press('ArrowDown');
            await page.keyboard.press('End'); await page.keyboard.press('Enter');
            assert.equal(await page.locator('#consultationConditionCategorySelect').inputValue(), '15');
            await page.keyboard.press('Escape');
            assert.equal(await modal.isVisible(), false);
            assert.deepEqual(errors, []);
            await page.close();
        }
        console.log(`Synthetic Add Condition screenshots: ${screenshots}`);
    } finally { await browser.close(); }
});
