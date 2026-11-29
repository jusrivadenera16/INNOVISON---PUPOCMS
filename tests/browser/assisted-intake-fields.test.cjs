'use strict';

// UI fixture coverage using production markup/styles/dropdown handlers, not a live registration.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('Assisted intake has compact health-form fields without changing input behavior', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 180000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture = JSON.parse(execFileSync(php, ['tests/fixtures/assisted-intake-fields.php'], {cwd: root, encoding: 'utf8'}));
    const csp = JSON.parse(execFileSync(php, ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/walkin.blade.php'), 'utf8');
    assert.match(source, /middle_name:\s*\$\('#reg_middle_name'\)\.val\(\)/, 'middle name is included in the registration payload');
    assert.match(source, /suffix_name:\s*\$\('#reg_suffix_name'\)\.val\(\)/, 'suffix is included in the registration payload');
    const between = (start, end) => {
        const a = source.indexOf(start), b = source.indexOf(end, a);
        assert.ok(a >= 0 && b > a, start);
        return source.slice(a, b);
    };
    const script = between('        const assistedRoleSelect =', '        const consultationDraftsUrl =')
        + between('        function syncAssistedRoleDisplay()', '        function getScannerVideoElement()')
        + between('        if (assistedRoleSelect && assistedRoleDisplay && assistedRoleWrap)', "        $('#btnShowManual')")
        + '\nsyncAssistedRoleDisplay();syncAssistedGenderDisplay();';
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) for (const [width, height] of [[1366, 900], [768, 900], [390, 844], [320, 640]]) {
            const page = await browser.newPage({viewport: {width, height}}), errors = [];
            page.on('pageerror', error => errors.push(error.message));
            page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
            await page.route('http://localhost/**', route => route.fulfill({contentType: 'text/html', headers: {'Content-Security-Policy': csp.policy}, body: `
                <!doctype html><html data-theme="${theme}"><head><meta name="viewport" content="width=device-width,initial-scale=1">
                <style nonce="${csp.nonce}">${fixture.css}</style></head><body>
                <header class="admin-header"><div class="header-left"><h1 class="header-title">MEDICAL CLINIC</h1></div></header>
                <div class="admin-layout"><aside class="sidebar"></aside><main class="main">${fixture.markup}</main></div>
                <footer class="system-footer"><div class="system-footer__inner">PUP Medical Clinic</div></footer>
                <script nonce="${csp.nonce}">window.violations=[];addEventListener('securitypolicyviolation',event=>violations.push(event.effectiveDirective));window.SpeechRecognition=class extends EventTarget {start(){}stop(){}};${script}${fixture.voiceScript}</script></body></html>`}));
            await page.goto('http://localhost/assisted-fields');
            await page.evaluate(() => {
                const field = document.createElement('input');
                field.id = 'fixtureVoiceControl';
                field.type = 'text';
                document.body.appendChild(field);
            });
            await page.waitForFunction(() => document.getElementById('fixtureVoiceControl').dataset.voiceMicReady === 'true');
            assert.equal(await page.locator('#fixtureVoiceControl').evaluate(element => element.closest('.voice-field-wrap').querySelectorAll('.voice-field-inline-mic').length), 1, 'voice helper remains active outside assisted intake');
            await page.locator('#fixtureVoiceControl').evaluate(element => element.closest('.voice-field-wrap').remove());
            assert.equal(await page.locator('#registerForm .voice-field-inline-mic, #registerForm .voice-field-wrap').count(), 0, 'assisted intake opts out of microphone injection');
            assert.equal(await page.locator('.assisted-hero-copy p').evaluate(element => getComputedStyle(element).fontSize), '13px');
            const panelSurface = await page.locator('#registerForm .assisted-intake-shell > .assisted-panel').evaluate(element => ({
                backgroundColor: getComputedStyle(element).backgroundColor,
                backgroundImage: getComputedStyle(element).backgroundImage,
            }));
            assert.deepEqual(panelSurface, {
                backgroundColor: theme === 'dark' ? 'rgb(18, 18, 18)' : 'rgb(255, 255, 255)',
                backgroundImage: 'none',
            }, 'assisted intake panel uses one opaque surface while scrolling');
            const fields = page.locator('.assisted-field-control, #assistedRoleDisplay, #assistedGenderDisplay');
            assert.equal(await fields.count(), 10);
            for (const field of await fields.all()) {
                await field.scrollIntoViewIfNeeded();
                const bounds = await field.boundingBox();
                const style = await field.evaluate(element => ({radius: getComputedStyle(element).borderRadius, border: getComputedStyle(element).borderTopWidth}));
                assert.equal(bounds.height, 42, `${theme}/${width}: field height matches health form`);
                assert.deepEqual(style, {radius: '6px', border: '1px'});
                assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width, `${theme}/${width}: fields fit viewport`);
            }
            assert.equal(await page.locator('.assisted-field-icon svg').count(), 10);
            for (const [id, type, required] of [['reg_student_id', 'text', true], ['reg_first_name', 'text', true], ['reg_middle_name', 'text', false], ['reg_last_name', 'text', true], ['reg_suffix_name', 'text', false], ['reg_dob', 'date', false], ['reg_contact_no', 'text', false], ['reg_email', 'email', true]]) {
                const input = page.locator('#' + id);
                assert.equal(await input.getAttribute('type'), type);
                assert.equal(await input.evaluate(element => element.required), required);
                assert.equal(await input.getAttribute('data-voice-skip'), '');
                const innerStyle = await input.evaluate(element => ({radius: getComputedStyle(element).borderRadius, border: getComputedStyle(element).borderTopWidth, background: getComputedStyle(element).backgroundColor}));
                assert.deepEqual(innerStyle, {radius: '0px', border: '0px', background: 'rgba(0, 0, 0, 0)'}, 'no nested input border or curved corner');
                await page.locator(`label[for="${id}"]`).click();
                assert.equal(await input.evaluate(element => element === document.activeElement), true);
            }
            assert.equal(await page.locator('#reg_middle_name').getAttribute('maxlength'), '255');
            assert.equal(await page.locator('#reg_suffix_name').getAttribute('maxlength'), '50');
            for (const role of ['Guest', 'Dependent', 'Student', 'Faculty', 'Admin']) {
                await page.locator('#assistedRoleDisplay').click();
                const option = page.locator(`[data-role-value="${role}"]`);
                assert.equal(await page.locator('#assistedRoleMenu').evaluate(element => getComputedStyle(element).borderRadius), '10px');
                await option.hover();
                await page.waitForFunction(value => {
                    const style = getComputedStyle(document.querySelector(`[data-role-value="${value}"]`));
                    return style.color === 'rgb(112, 19, 27)' && style.backgroundColor === 'rgb(250, 204, 21)';
                }, role);
                assert.equal(await option.evaluate(element => getComputedStyle(element).borderRadius), '8px');
                assert.equal(await option.evaluate(element => getComputedStyle(element, '::after').animationName), 'assistedDropdownSweep');
                if (role === 'Guest') await page.screenshot({path: path.join(root, `storage/app/assisted-role-menu-${theme}-${width}.png`)});
                await option.click();
                assert.equal(await page.locator('#reg_user_type').inputValue(), role);
                assert.equal((await page.locator('#assistedRoleDisplay').textContent()).trim(), role);
                assert.equal(await page.locator('#assistedRoleDisplay').getAttribute('aria-expanded'), 'false');
                assert.equal(await option.evaluate(element => getComputedStyle(element).color), 'rgb(112, 19, 27)', 'selected role remains readable on yellow');
            }
            await page.locator('#assistedGenderDisplay').click();
            assert.equal(await page.locator('#assistedGenderMenu').evaluate(element => getComputedStyle(element).borderRadius), '10px');
            const genderOption = page.locator('[data-gender-value="Female"]');
            await page.keyboard.press('Tab');
            await genderOption.focus();
            await page.waitForFunction(() => {
                const style = getComputedStyle(document.querySelector('[data-gender-value="Female"]'));
                return style.color === 'rgb(112, 19, 27)' && style.backgroundColor === 'rgb(250, 204, 21)';
            });
            assert.equal(await genderOption.evaluate(element => getComputedStyle(element).borderRadius), '8px');
            assert.equal(await genderOption.evaluate(element => getComputedStyle(element, '::after').animationName), 'assistedDropdownSweep');
            await genderOption.click();
            assert.equal(await page.locator('#reg_gender').inputValue(), 'Female');
            assert.equal((await page.locator('#assistedGenderDisplay').textContent()).trim(), 'Female');
            assert.equal(await genderOption.evaluate(element => getComputedStyle(element).color), 'rgb(112, 19, 27)');
            assert.equal(await page.locator('.assisted-field-icon svg').count(), 10, 'selection preserves icons');
            await page.locator('#reg_student_id').fill('2026-00001-TG-0');
            await page.locator('#reg_first_name').fill('Test');
            await page.locator('#reg_middle_name').fill('Middle');
            await page.locator('#reg_last_name').fill('Patient');
            await page.locator('#reg_suffix_name').fill('Jr.');
            await page.locator('#reg_dob').fill('2001-01-01');
            await page.locator('#reg_email').fill('not-an-email');
            assert.equal(await page.locator('#formRegisterStudent').evaluate(element => element.checkValidity()), false);
            await page.locator('#reg_email').fill('test.patient@example.test');
            assert.equal(await page.locator('#formRegisterStudent').evaluate(element => element.checkValidity()), true);
            await page.locator('#confirmBtn').scrollIntoViewIfNeeded();
            assert.equal(await page.locator('#confirmBtn').isEnabled(), true);
            await page.screenshot({path: path.join(root, `storage/app/assisted-fields-${theme}-${width}-bottom.png`)});
            await page.locator('.main').evaluate(element => { element.scrollTop = 0; });
            await page.screenshot({path: path.join(root, `storage/app/assisted-fields-${theme}-${width}.png`)});
            assert.deepEqual(await page.evaluate(() => window.violations), []);
            assert.deepEqual(errors, []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
