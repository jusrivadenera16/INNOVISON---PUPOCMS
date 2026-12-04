'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

test('Save Draft shares Cancel styling in both themes without changing its action', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 60000,
}, async () => {
    const source = fs.readFileSync(path.resolve(__dirname, '../../resources/views/admin/consult-form.blade.php'), 'utf8');
    assert.match(source, /type="button" class="btn-cancel btn-draft" id="saveConsultationDraftButton"/);
    assert.match(source, /saveConsultationDraftButton\?\.addEventListener\('click', saveConsultationDraft\)/);
    const css = [...source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)].map(match => match[1]).join('\n');
    const start = source.indexOf('<div class="form-actions">');
    const markup = source.slice(start, source.indexOf('</div>', start) + 6)
        .replace(/\{\{[\s\S]*?\}\}/g, '#')
        .replace(/<x-outline-icon[^>]*\/>/g, '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M6 6l12 12" /></svg>');
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) for (const width of [1100, 390]) {
            const page = await browser.newPage({viewport: {width, height: 800}});
            await page.setContent(`<html data-theme="${theme}"><style>*{box-sizing:border-box}${css}</style><body><main class="consultation-main">${markup}</main></body></html>`);
            const cancel = page.getByRole('link', {name: 'Cancel', exact: true});
            const draft = page.getByRole('button', {name: 'Save Draft', exact: true});
            const appearance = el => {
                const style = getComputedStyle(el), icon = getComputedStyle(el.querySelector('svg'));
                return ['backgroundColor', 'color', 'borderColor', 'borderRadius', 'padding', 'fontFamily', 'fontSize', 'fontWeight', 'boxShadow', 'minHeight'].map(key => style[key]).concat(icon.width, icon.height);
            };
            assert.deepEqual(await draft.evaluate(appearance), await cancel.evaluate(appearance), `${theme} ${width} resting`);
            for (const state of ['hover', 'focus']) {
                await cancel[state]();
                await page.waitForTimeout(250);
                const expected = await cancel.evaluate(appearance);
                await page.mouse.move(0, 790);
                await cancel.evaluate(el => el.blur());
                await draft[state]();
                await page.waitForTimeout(250);
                assert.deepEqual(await draft.evaluate(appearance), expected, `${theme} ${width} ${state}`);
            }
            assert.equal(await draft.getAttribute('type'), 'button');
            await draft.evaluate(el => { el.classList.add('is-saving'); el.disabled = true; });
            assert.equal(await draft.isDisabled(), true);
            assert.equal(await draft.evaluate(el => getComputedStyle(el).pointerEvents), 'none');
            await page.close();
        }
    } finally { await browser.close(); }
});
