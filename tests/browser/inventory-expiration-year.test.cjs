'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

test('Expiration year defaults to the current year without inventing a date or changing saved years', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 60000,
}, async () => {
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        const page = await browser.newPage({timezoneId: 'Asia/Taipei'});
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.clock.setFixedTime(new Date('2032-06-15T12:00:00+08:00'));
        const picker = fs.readFileSync(path.join(__dirname, '../../public/js/inventory-expiration.js'), 'utf8');
        await page.setContent(`<div id="expiry">
            <input id="iExpDate" type="hidden"><input id="iExpPrecision" type="hidden">
            <button data-expiration-mode="month">Month &amp; Year</button>
            <button data-expiration-mode="date">Exact Date</button>
            <button data-expiration-mode="not_indicated">Not Indicated</button>
            <div data-expiration-panel="month"><select id="iExpMonth"><option value="">Choose month</option><option value="02">February</option><option value="03">March</option></select>
            <input id="iExpYear" type="number" min="1900" max="2100" step="1"></div>
            <div data-expiration-panel="date"><input id="iExpExact" type="date"></div><p id="iExpHelp"></p>
            </div><script>${picker};window.picker=InventoryExpirationPicker.create(document.getElementById('expiry'));</script>`);
        const year = page.locator('#iExpYear');
        const value = page.locator('#iExpDate');
        assert.equal(await year.inputValue(), '2032');
        assert.equal(await value.inputValue(), '', 'a default year alone must not create an expiration date');
        await year.focus();
        await page.keyboard.press('ArrowUp');
        assert.equal(await year.inputValue(), '2033', 'spinner should start from the current year, not 1900');
        await page.locator('#iExpMonth').selectOption('03');
        assert.equal(await value.inputValue(), '2033-03');
        await page.evaluate(() => picker.set('2028-02-29', 'month'));
        assert.equal(await year.inputValue(), '2028');
        assert.equal(await value.inputValue(), '2028-02');
        await page.evaluate(() => picker.set('2027-03-15', 'date'));
        assert.equal(await year.inputValue(), '2027');
        assert.equal(await page.locator('#iExpExact').inputValue(), '2027-03-15');
        await page.evaluate(() => picker.set('', 'not_indicated'));
        assert.equal(await value.inputValue(), '');
        assert.equal(await year.isDisabled(), true);
        await page.locator('[data-expiration-mode="month"]').click();
        assert.equal(await year.inputValue(), '2032');
        assert.equal(await value.inputValue(), '');
        await page.clock.setFixedTime(new Date('2033-01-01T00:00:01+08:00'));
        await page.evaluate(() => picker.set('', 'month'));
        assert.equal(await year.inputValue(), '2033', 'default must follow the year, not a hardcoded value');
        assert.equal(await value.inputValue(), '');
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});
