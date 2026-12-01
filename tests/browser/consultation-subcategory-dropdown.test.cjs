'use strict';

// Production modal markup, CSS and dropdown handlers; synthetic clearance names only.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const test = require('node:test');
const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'resources/views/admin/consult-form.blade.php'), 'utf8');
const between = (start, end) => {
    const a = source.indexOf(start), b = source.indexOf(end, a);
    assert.ok(a > 0 && b > a, start);
    return source.slice(a, b);
};

test('subcategory parent uses the custom select and preserves a readable dark native fallback', () => {
    assert.match(source, /id="consultationMarParentSelect"[^>]*data-clinic-select/);
    assert.match(source, /#consultationMarSubcategoryModal select option\s*\{[^}]*background: var\(--mar-select-surface\)/);
    assert.match(source, /consultationMarSelectSweep/);
    assert.match(source, /prefers-reduced-motion: reduce/);
});

test('parent dropdown is readable, has yellow sweep hover and works by mouse and keyboard in both themes', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const css = [...source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)].map(match => match[1]).join('\n');
    const markup = between('<div class="consultation-mar-modal"', '@endif')
        .replace(/@foreach\(\$clearanceParentTypes[\s\S]*?@endforeach/, [
            'Excused Letter / MC', 'On the Job Training', 'Annual Medical Clearance', 'Medical Clearance of Freshmen',
            'Medical Clearance of Freshmen with Findings', 'Transfer Students', 'Practice Teaching / Internship', 'Off Campus Fieldtrip',
        ].map((name, index) => `<option value="${index + 1}" data-clearance-type-name="${name}">${name}</option>`).join(''))
        .replace(/<x-outline-icon\b[^>]*\/>/g, '');
    const enhancer = between('        const closeClinicSelects = function', "        certificateSelect?.addEventListener('change'");
    const helpers = between('        function selectedConsultationClearanceOption()', '        function appendConsultationSubcategoryOption(');
    const populated = between('        function syncPopulatedFieldState(field)', '        function collectConsultationDraftFields(');
    const parentChange = between("        marSubcategoryParentSelect?.addEventListener('change'", "        marSubcategoryModal?.addEventListener('click'");
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    const screenshots = fs.mkdtempSync(path.join(os.tmpdir(), 'clinic-subcategory-dropdown-'));
    try {
        for (const theme of ['light', 'dark']) for (const width of [1100, 390, 320]) {
            const page = await browser.newPage({viewport: {width, height: 800}});
            const errors = []; page.on('pageerror', error => errors.push(error.message));
            await page.setContent(`<html data-theme="${theme}"><head><style>*{box-sizing:border-box}body{font-family:Arial;margin:0}${css}</style></head>
                <body><select id="consultCertificate"><option value="none">None</option><option value="existing" data-clearance-type-id="2" data-clearance-type-name="On the Job Training">Existing</option></select>
                <button id="consultAddSubcategoryButton">Add Subcategory</button>${markup}</body></html>`);
            await page.addScriptTag({content: `
                const certificateSelect = document.getElementById('consultCertificate');
                const addSubcategoryButton = document.getElementById('consultAddSubcategoryButton');
                const marSubcategoryModal = document.getElementById('consultationMarSubcategoryModal');
                const marSubcategoryForm = document.getElementById('consultationMarSubcategoryForm');
                const marSubcategoryParentSelect = document.getElementById('consultationMarParentSelect');
                const marSubcategoryParentName = document.getElementById('consultationMarParentName');
                const marSubcategoryNameInput = document.getElementById('consultationMarSubcategoryName');
                const marSubcategoryError = document.getElementById('consultationMarSubcategoryError');
                let lastMarSubcategoryTrigger = null;
                ${populated}\n${enhancer}\n${helpers}\n${parentChange}
                window.openTestModal = openConsultationMarModal; window.closeTestModal = closeConsultationMarModal;
            `});
            await page.evaluate(() => window.openTestModal());
            // Wait for the existing modal's delayed input focus, then interact with its custom trigger.
            await page.locator('#consultationMarSubcategoryName').focus();
            await page.waitForTimeout(100);
            const trigger = page.locator('#consultationMarParentTrigger');
            await trigger.click();
            const menu = page.locator('#consultationMarParentMenu');
            assert.equal(await menu.isVisible(), true);
            const option = menu.getByRole('option', {name: 'Excused Letter / MC', exact: true});
            await page.mouse.move(0, 0);
            const resting = await option.evaluate(node => ({color: getComputedStyle(node).color, background: getComputedStyle(node).backgroundColor}));
            assert.equal(resting.color, theme === 'dark' ? 'rgb(248, 250, 252)' : 'rgb(112, 19, 27)');
            assert.equal(resting.background, theme === 'dark' ? 'rgb(32, 45, 66)' : 'rgb(255, 250, 251)');
            await option.hover();
            // Let inherited color transitions settle before checking the final hover colors.
            await page.waitForTimeout(220);
            const hover = await option.evaluate(node => ({color: getComputedStyle(node).color,
                background: getComputedStyle(node).backgroundColor, animation: getComputedStyle(node, '::after').animationName}));
            assert.equal(hover.color, 'rgb(112, 19, 27)');
            assert.equal(hover.background, 'rgb(255, 243, 176)');
            assert.equal(hover.animation, 'consultationMarSelectSweep');
            const menuBounds = await menu.boundingBox();
            const dialogBounds = await page.locator('.consultation-mar-dialog').boundingBox();
            assert.ok(menuBounds.x >= dialogBounds.x && menuBounds.x + menuBounds.width <= dialogBounds.x + dialogBounds.width + 1);
            assert.ok(menuBounds.y + menuBounds.height <= dialogBounds.y + dialogBounds.height);
            await page.screenshot({path: path.join(screenshots, `${theme}-${width}.png`)});
            await option.click();
            assert.equal(await trigger.textContent(), 'Excused Letter / MC');
            assert.equal(await page.locator('#consultationMarParentName').textContent(), 'Excused Letter / MC');
            assert.equal(await menu.isVisible(), false);
            await trigger.press('ArrowDown');
            await page.keyboard.press('End');
            await page.keyboard.press('Enter');
            assert.equal(await trigger.textContent(), 'Off Campus Fieldtrip');
            await trigger.press('ArrowDown'); await page.keyboard.press('Escape');
            assert.equal(await menu.isVisible(), false);
            assert.equal(await page.locator('#consultationMarSubcategoryModal').isVisible(), true);
            await page.evaluate(() => { window.closeTestModal(); document.getElementById('consultCertificate').value = 'existing'; window.openTestModal(); });
            assert.equal(await trigger.textContent(), 'On the Job Training');
            assert.deepEqual(errors, []);
            await page.close();
        }
        console.log(`Dropdown screenshots: ${screenshots}`);
    } finally {await browser.close();}
});
