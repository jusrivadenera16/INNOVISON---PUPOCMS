'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'resources/views/admin/consult-form.blade.php'), 'utf8');

test('consultation opts out of the shared microphone wrapper without disabling it elsewhere', () => {
    assert.match(source, /@section\('disable_voice_inputs', 'true'\)/);
    const layout = fs.readFileSync(path.join(root, 'resources/views/layouts/admin.blade.php'), 'utf8');
    assert.match(layout, /@hasSection\('disable_voice_inputs'\)\s*@else\s*@include\('partials.student_voice_input_support'\)\s*@endif/);
    assert.doesNotMatch(source, /voice-field-inline-mic|class="[^"]*voice-field-wrap/);
});

test('medical classification options are loaded alphabetically', () => {
    const controller = fs.readFileSync(path.join(root, 'app/Http/Controllers/WalkInController.php'), 'utf8');
    assert.match(controller, /MedicalConditions::with\('category'\)\s*->orderByRaw\('LOWER\(TRIM\(name\)\)'\)\s*->get\(\)/);
});

test('vitals have no inner borders, keep inset values and validation in light/dark mode', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const css = [...source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)].map(match => match[1]).join('\n');
    const start = source.indexOf('<div class="physical-vitals-heading"');
    const end = source.indexOf('<div class="form-group physical-covid-group"', start);
    assert.ok(start > 0 && end > start);
    // Synthetic values only; the field markup, styles and validation come from the actual view.
    const markup = source.slice(start, end)
        .replace(/@error\('[^']+'\)[\s\S]*?@enderror/g, '')
        .replace(/\{\{[\s\S]*?\}\}/g, '');
    const validationStart = source.indexOf('function validateVitalField(input)');
    const validationEnd = source.indexOf('const formatQty =', validationStart);
    assert.ok(validationStart > 0 && validationEnd > validationStart);
    const validation = source.slice(validationStart, validationEnd);
    const csp = JSON.parse(execFileSync(process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe',
        ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) for (const width of [1100, 900, 390, 320]) {
            const page = await browser.newPage({viewport: {width, height: 900}});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('http://localhost/**', route => route.fulfill({contentType: 'text/html',
                headers: {'Content-Security-Policy': csp.policy}, body: `<!doctype html>
                <html data-theme="${theme}"><head><meta charset="utf-8"><style nonce="${csp.nonce}">
                *{box-sizing:border-box}body{margin:0;padding:20px;font-family:Arial;background:${theme === 'dark' ? '#101827' : '#fff'}}
                ${css}</style></head><body><main class="consultation-main"><section class="physical-assessment-card">
                ${markup}</section></main><script nonce="${csp.nonce}">
                window.violations=[];addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective));
                ${validation}</script></body></html>`}));
            await page.goto('http://localhost/consultation-vitals-test');
            const fields = page.locator('input[data-vital]');
            assert.equal(await fields.count(), 6);
            assert.equal(await fields.evaluateAll(inputs => inputs.every(input => !input.required)), true);
            assert.match(await page.locator('.physical-vitals-heading').innerText(), /Optional/);
            const validValues = ['5.6', '143', '36.5', '120/80', '72', '18'];
            for (let index = 0; index < 6; index++) {
                const field = fields.nth(index);
                let emptyHeight;
                for (const value of ['', validValues[index], index === 3 ? 'bad' : '9999']) {
                    await field.fill(value);
                    await field.evaluate(input => {
                        input.classList.toggle('has-value', !!input.value);
                        input.closest('.form-group').classList.toggle('has-value', !!input.value);
                    });
                    await field.hover();
                    const style = await field.evaluate(input => {
                        const style = getComputedStyle(input);
                        const label = input.closest('.form-group').querySelector('label');
                        return {borders: ['Top', 'Right', 'Bottom', 'Left'].map(side => style[`border${side}Width`]),
                            shadow: style.boxShadow, left: style.paddingLeft, right: style.paddingRight,
                            labelLeft: label.getBoundingClientRect().left - input.getBoundingClientRect().left,
                            bounds: input.getBoundingClientRect().toJSON(),
                            unit: getComputedStyle(input.closest('.form-group'), '::after').content};
                    });
                    assert.deepEqual(style.borders, ['0px', '0px', '0px', '0px']);
                    assert.equal(style.shadow, 'none');
                    assert.equal(style.left, '20px');
                    assert.equal(style.labelLeft, 20);
                    assert.equal(style.right, '16px');
                    assert.ok(style.bounds.x >= 0 && style.bounds.right <= width && style.bounds.width > 60);
                    assert.notEqual(style.unit, 'none');
                    const groupHeight = await field.locator('..').evaluate(group => group.getBoundingClientRect().height);
                    if (!value) emptyHeight = groupHeight;
                    if (!value) assert.equal(await field.evaluate(input => input.checkValidity() && !input.classList.contains('is-invalid')), true);
                    if (value) {
                        const valid = value === validValues[index];
                        assert.equal(await field.evaluate(input => input.classList.contains('is-valid')), valid);
                        assert.equal(await field.evaluate(input => input.classList.contains('is-invalid')), !valid);
                        if (!valid) assert.equal(await field.locator('..').locator('.form-error.show').count(), 1);
                        if (valid) assert.equal(groupHeight, emptyHeight, `success must not increase card height: ${theme}, ${width}px, field ${index}`);
                        const message = field.locator('..').locator(valid ? '.form-success.show' : '.form-error.show');
                        assert.equal(await message.locator('..').getAttribute('class'), 'physical-vital-heading');
                        const bounds = await message.boundingBox();
                        assert.ok(bounds.y + bounds.height <= style.bounds.y + 1, 'message belongs in the label row, above the value');
                        assert.ok(bounds.x >= style.bounds.x + 20 && bounds.x + bounds.width <= style.bounds.right + 1);
                    }
                }
                await field.fill(validValues[index]);
            }
            await fields.first().focus();
            assert.equal(await fields.first().locator('..').evaluate(group => getComputedStyle(group).outlineWidth), '2px');
            assert.equal(await page.locator('.voice-field-wrap, .voice-field-inline-mic').count(), 0);
            assert.deepEqual(await page.evaluate(() => window.violations), []);
            assert.deepEqual(errors, []);
            await page.screenshot({path: path.join(root, `storage/app/consultation-vitals-${theme}-${width}.png`)});
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
