'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const {execFileSync} = require('node:child_process');
const test = require('node:test');
const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'resources/views/admin/inventory.blade.php'), 'utf8');

test('optional appointment lookup supports both themes, selection, reset, keyboard and safe text', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const markup = execFileSync('C:/xampp/php/php.exe', ['tests/fixtures/inventory-appointment-lookup.php'], {cwd: root, encoding: 'utf8'})
        .replace(/data-url="[^"]+"/, 'data-url="http://clinic.test/lookup"');
    const css = [...source.replace(/\{\{[\s\S]*?\}\}/g, '').matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)].map(match => match[1]).join('\n');
    const script = fs.readFileSync(path.join(root, 'public/js/inventory-appointment-lookup.js'), 'utf8');
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    const screenshots = fs.mkdtempSync(path.join(os.tmpdir(), 'inventory-appointment-'));
    try {
        for (const theme of ['light', 'dark']) for (const width of [1100, 390, 320]) {
            const page = await browser.newPage({viewport: {width, height: 850}});
            const errors = []; page.on('pageerror', error => errors.push(error.message));
            let lookupRequests = 0;
            await page.route('http://clinic.test/test', route => route.fulfill({contentType: 'text/html', body: `<html data-theme="${theme}"><style>*{box-sizing:border-box}body{margin:0;font-family:Arial}${css}</style><body class="admin-inventory-page">${markup}<style>#issueModal{display:flex}</style></body></html>`}));
            await page.route('http://clinic.test/lookup*', route => {
                lookupRequests++;
                const q = new URL(route.request().url()).searchParams.get('q');
                const appointment = {id: 20, name: 'Synthetic <patient>', reference: 'OAPT-20', date: '2026-12-04', time: '09:00', service: 'General Consultation', status: 'Approved'};
                const appointments = q === 'missing' ? [] : q === 'many' ? Array.from({length: 20}, (_, index) => ({...appointment, id: index + 1, name: 'Synthetic patient ' + (index + 1)})) : [appointment];
                return route.fulfill({contentType: 'application/json', body: JSON.stringify({appointments, has_more: q === 'many'})});
            });
            await page.goto('http://clinic.test/test');
            await page.addScriptTag({content: script});
            await page.evaluate(() => document.dispatchEvent(new Event('inventory:issue-open')));
            const search = page.locator('#issuePatientSearch');
            await search.focus();
            await search.press('Enter');
            await page.waitForTimeout(300);
            assert.equal(lookupRequests, 0, 'Opening or focusing a blank search must not load patients');
            assert.equal(await page.locator('#issuePatientResults').isVisible(), false);
            assert.equal(await page.locator('#issuePatientStatus').innerText(), '');
            await search.fill('synthetic');
            const option = page.getByRole('option', {name: /Synthetic <patient>/});
            await option.waitFor();
            assert.equal(await option.locator('patient').count(), 0);
            await option.hover();
            assert.equal(await option.evaluate(el => getComputedStyle(el).color), 'rgb(112, 19, 27)');
            assert.equal(await option.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 243, 176)');
            const box = await option.boundingBox();
            assert.ok(box.x >= 0 && box.x + box.width <= width);
            await page.screenshot({path: path.join(screenshots, `${theme}-${width}.png`)});
            await search.press('ArrowDown');
            await option.press('Enter');
            assert.equal(await page.locator('#issueAppointmentId').inputValue(), '20');
            assert.match(await page.locator('#issuePatientSelection').innerText(), /OAPT-20/);
            await page.evaluate(() => { const reason = document.getElementById('issueReason'); reason.value = 'Clinic Usage'; reason.dispatchEvent(new Event('change')); });
            assert.equal(await search.isVisible(), false);
            assert.equal(await page.locator('#issueAppointmentId').inputValue(), '');
            await page.evaluate(() => { const reason = document.getElementById('issueReason'); reason.value = 'Dispensed to Patient'; reason.dispatchEvent(new Event('change')); });
            await search.fill('missing');
            await page.waitForFunction(() => document.getElementById('issuePatientStatus').textContent.includes('No eligible'));
            assert.equal(await page.locator('#issueAppointmentId').inputValue(), '');
            await search.fill('synthetic');
            await option.waitFor();
            await option.click();
            await page.getByRole('button', {name: 'Clear selected appointment'}).click();
            assert.equal(await page.locator('#issueAppointmentId').inputValue(), '');
            assert.equal(await page.locator('#issuePatientResults').isVisible(), false);
            const afterClearRequests = lookupRequests;
            await search.fill('   ');
            await page.waitForTimeout(300);
            assert.equal(lookupRequests, afterClearRequests, 'Whitespace must not load patients');
            await search.fill('synthetic');
            await option.waitFor();
            await search.press('ArrowDown');
            await option.press('Escape');
            assert.equal(await search.getAttribute('aria-expanded'), 'false');
            await search.fill('many');
            await page.waitForFunction(() => document.querySelectorAll('#issuePatientResults [role=option]').length === 20);
            const scrolling = await page.locator('#issuePatientResults').evaluate(el => ({height: el.clientHeight, scrollHeight: el.scrollHeight, overflow: getComputedStyle(el).overflowY}));
            assert.equal(scrolling.overflow, 'auto');
            assert.ok(scrolling.scrollHeight > scrolling.height && scrolling.height <= 205);
            await page.locator('#issuePatientResults [role=option]').last().scrollIntoViewIfNeeded();
            assert.ok(await page.locator('#issuePatientResults').evaluate(el => el.scrollTop > 0));
            await search.fill('');
            assert.equal(await page.locator('#issuePatientResults').isVisible(), false);
            assert.equal(await page.locator('#issuePatientResults [role=option]').count(), 0);
            assert.equal(await page.locator('#issuePatientStatus').innerText(), '');
            await page.evaluate(() => document.dispatchEvent(new Event('inventory:issue-open')));
            assert.equal(await search.inputValue(), '');
            assert.deepEqual(errors, []);
            await page.close();
        }
        console.log('Synthetic UI screenshots: ' + screenshots);
    } finally { await browser.close(); }
});

test('appointment detail renderer includes direct inventory lines for approved and completed only on the selected appointment', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE,
}, async () => {
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/appointments.blade.php'), 'utf8');
    const start = source.indexOf('        const renderRows = (containerId, entries) =>');
    const end = source.indexOf('        const detailActions =', start);
    const renderer = source.slice(start, end);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        const page = await browser.newPage();
        const groups = ['Details', 'Vitals', 'Medicines', 'Supplies', 'Clearances', 'Referrals'];
        await page.setContent(groups.map(key => `<section id="consultation${key}Group"><div id="mConsultation${key}"></div></section>`).join(''));
        for (const completed of [false, true]) {
            await page.evaluate(({renderer, completed}) => {
                const payload = {inventoryDispensing: {medicines: ['Synthetic medicine - 3 tablet'], supplies: ['Synthetic supply - 1 pcs']}};
                const consultation = completed ? {medicines: ['Consultation medicine - 2 tablet']} : null;
                const safeText = value => String(value || '').trim() || '-';
                eval(renderer);
            }, {renderer, completed});
            assert.match(await page.locator('#mConsultationMedicines').innerText(), /Medicine \(Inventory\).*Synthetic medicine/s);
            assert.equal(await page.locator('#mConsultationMedicines > div').count(), completed ? 2 : 1);
            assert.equal(await page.locator('#consultationSuppliesGroup').isVisible(), true);
        }
        await page.evaluate(renderer => { const payload = {}; const consultation = null; const safeText = value => String(value || '').trim() || '-'; eval(renderer); }, renderer);
        assert.equal(await page.locator('#consultationMedicinesGroup').isVisible(), false);
        assert.equal(await page.locator('#consultationSuppliesGroup').isVisible(), false);
    } finally { await browser.close(); }
});
