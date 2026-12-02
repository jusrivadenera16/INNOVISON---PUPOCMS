'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

test('Medical updates are labeled Updated for student and employee history', () => {
    const source = fs.readFileSync(path.resolve(__dirname, '../../app/Services/HealthRecordHistoryService.php'), 'utf8');
    assert.equal((source.match(/'Medical Information Updated', 'Updated'/g) || []).length, 2);
    assert.doesNotMatch(source, /'Medical Information Updated', 'Completed'/);
});

test('Submitted, Updated, and Completed badges match Approved in both themes', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 30000,
}, async () => {
    const source = fs.readFileSync(path.resolve(__dirname, '../../resources/views/admin/partials/health-record-history-modal.blade.php'), 'utf8');
    const css = source.match(/<style[^>]*>([\s\S]*?)<\/style>/)[1];
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) {
            const page = await browser.newPage();
            await page.setContent(`<html data-theme="${theme}"><style>${css}</style><body>${['approved', 'submitted', 'updated', 'completed', 'requested', 'needs-correction'].map(status => `<details class="health-record-history-item" data-history-status="${status}" data-history-category="${status === 'updated' ? 'Medical Information' : 'Forms'}"><summary><span class="health-record-history-status">${status}</span></summary></details>`).join('')}</body></html>`);
            const colors = status => page.locator(`[data-history-status="${status}"] .health-record-history-status`).evaluate(el => [getComputedStyle(el).backgroundColor, getComputedStyle(el).color]);
            const approved = await colors('approved');
            assert.deepEqual(approved, ['rgb(223, 245, 228)', 'rgb(18, 99, 43)']);
            for (const status of ['submitted', 'updated', 'completed']) assert.deepEqual(await colors(status), approved, `${theme} ${status}`);
            assert.deepEqual(await colors('requested'), ['rgb(231, 237, 251)', 'rgb(36, 67, 126)']);
            assert.deepEqual(await colors('needs-correction'), ['rgb(255, 240, 194)', 'rgb(141, 67, 0)']);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
