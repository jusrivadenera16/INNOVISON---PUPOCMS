'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const root = path.resolve(__dirname, '../..');
const script = fs.readFileSync(path.join(root, 'public/js/height-feet-inches.js'), 'utf8');

test('height inputs automatically add apostrophe, support 10/11 inches, editing, paste, and legacy prefills', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE,
}, async () => {
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        const page = await browser.newPage();
        await page.setContent(`<form><input id="height" name="height" data-height-feet><input id="old" data-height-feet value="5.50"><input id="student" data-height-feet data-height-max="8"><input name="weight" value="143"></form>`);
        await page.addScriptTag({content: script});
        assert.equal(await page.locator('#old').inputValue(), "5'6");
        const field = page.locator('#height');
        await field.pressSequentially('5');
        assert.equal(await field.inputValue(), "5'");
        await field.pressSequentially('5');
        assert.equal(await field.inputValue(), "5'5");
        assert.equal(await field.evaluate(el => el.validity.valid), true);
        await field.fill(''); await field.pressSequentially('511');
        assert.equal(await field.inputValue(), "5'11");
        await field.press('Backspace'); await field.pressSequentially('0');
        assert.equal(await field.inputValue(), "5'10");
        await field.fill('5.5');
        assert.equal(await field.inputValue(), "5'5");
        await field.fill(''); await field.pressSequentially('5.5');
        assert.equal(await field.inputValue(), "5'5");
        await field.fill(''); await field.pressSequentially("5'5");
        assert.equal(await field.inputValue(), "5'5");
        await field.fill('55');
        assert.equal(await field.inputValue(), "5'5");
        await field.fill('5’5');
        assert.equal(await field.inputValue(), "5'5");
        await field.fill("5'12");
        assert.equal(await field.evaluate(el => el.validity.valid), false);
        await field.fill("10'1");
        assert.equal(await field.evaluate(el => el.validity.valid), false);
        await field.fill("10'0");
        assert.equal(await field.evaluate(el => el.validity.valid), true);
        await field.fill(''); await field.pressSequentially('5'); await field.press('Backspace');
        assert.equal(await field.inputValue(), '5');
        await field.press('Backspace');
        assert.equal(await field.inputValue(), '');
        assert.equal(await field.evaluate(el => el.validity.valid), true);
        await page.locator('#student').fill("8'1");
        assert.equal(await page.locator('#student').evaluate(el => el.validity.valid), false);
        await page.evaluate(() => { const field = document.getElementById('height'); field.value = '5.42'; field.dispatchEvent(new Event('change', {bubbles: true})); });
        assert.equal(await field.inputValue(), "5'5");
        assert.equal(await page.locator('[name=weight]').inputValue(), '143');
        assert.equal(await page.evaluate(() => window.ClinicHeight.parse("5'5")), 5 + 5 / 12);
        assert.equal(await page.evaluate(() => window.ClinicHeight.parse("5'12")), null);
    } finally { await browser.close(); }
});

test('requested Walk-in and consultation inputs opt in to the same formatter', () => {
    const walkin = fs.readFileSync(path.join(root, 'resources/views/admin/walkin.blade.php'), 'utf8');
    const consultation = fs.readFileSync(path.join(root, 'resources/views/admin/consult-form.blade.php'), 'utf8');
    const assessment = fs.readFileSync(path.join(root, 'resources/views/admin/partials/medical-assessment-modal.blade.php'), 'utf8');
    assert.match(walkin, /name="employee_exam_height"[^>]*data-height-feet/);
    assert.match(walkin, /id="applicantHeight"[^>]*data-height-feet/);
    assert.match(consultation, /type="text" id="consultHeight"[^>]*data-height-feet/);
    assert.match(assessment, /data-height-feet[^>]*name="medical_information\[height\]"/);
});
