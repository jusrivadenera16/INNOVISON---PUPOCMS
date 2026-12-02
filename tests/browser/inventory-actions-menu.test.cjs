'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('Inventory actions escape last-page clipping and scroll in short viewports in both themes', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/inventory.blade.php'), 'utf8').replace(/\r\n/g, '\n');
    const between = (start, end) => {
        const a = source.indexOf(start), b = source.indexOf(end, a);
        assert.ok(a >= 0 && b > a, start);
        return source.slice(a, b);
    };
    const layout = fs.readFileSync(path.join(root, 'resources/views/layouts/admin.blade.php'), 'utf8');
    const css = [...(layout + source).matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)]
        .map(match => match[1].replace(/\{\{[\s\S]*?\}\}/g, '')).join('\n');
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const menu = execFileSync(php, ['tests/fixtures/inventory-actions.php'], {cwd: root, encoding: 'utf8'});
    const viewOnlyMenu = execFileSync(php, ['tests/fixtures/inventory-actions.php', '0', '0', '0'], {cwd: root, encoding: 'utf8'});
    assert.equal((viewOnlyMenu.match(/role="menuitem"/g) || []).length, 1);
    assert.ok(viewOnlyMenu.includes('aria-label="View"'));
    assert.match(source, /class="btn-icon btn-edit inventory-actions-toggle"[^>]*>[\s\S]*?<svg class="inventory-actions-state-icon"[\s\S]*?<\/svg>\s*<span>Actions<\/span>/);
    const stateIcon = between('<svg class="inventory-actions-state-icon"', '</svg>') + '</svg>';
    const script = between('    let activeInventoryActionMenu =', '    const inventoryClickActions =')
        + `const selected=[];
           const openViewItemModal=item=>selected.push(['view',item.id]);
           const openRestockModal=item=>selected.push(['restock',item.id]);
           const openIssueModal=item=>selected.push(['issue',item.id]);
           const editItem=item=>selected.push(['edit',item.id]);
           const closeViewItemModal=()=>{};
           const inventoryClickActions=new Map([['toggle-actions',toggleInventoryActionMenu]]);\n`
        + between('    const inventoryItemActions =', '    document.querySelector(\'[data-inventory-change="medicine-fields"]\')')
        + between("    document.addEventListener('click', function(event) {\n        if (!event.target.closest('.inventory-actions-dropdown", '    if (categoryDisplay && categorySelect)');
    assert.match(source, /function applyInventoryFilters\(resetPage = true\)\s*\{\s*closeInventoryActionMenus\(\);/);

    const { chromium } = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) {
            for (const [width, height, rows] of [[1366, 768, 1], [1366, 768, 4], [390, 844, 1], [320, 150, 1]]) {
                const page = await browser.newPage({viewport: {width, height}});
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                const row = id => `<tr><td>Test item ${id}</td><td><div class="inventory-actions" data-inventory-item='{"id":${id}}'>
                    <div class="inventory-actions-dropdown"><button type="button" class="btn-icon btn-edit inventory-actions-toggle" data-inventory-action="toggle-actions" aria-expanded="false">${stateIcon}<span>Actions</span></button>${menu}</div>
                    </div></td></tr>`;
                await page.setContent(`<!doctype html><html data-theme="${theme}"><head><meta name="viewport" content="width=device-width,initial-scale=1">
                    <style>*{box-sizing:border-box}body{margin:0;font-family:Arial}${css}
                    .fixture{margin:12px;max-width:950px}#inventoryTable{width:100%;min-width:0!important}#inventoryTable td{height:76px}
                    .inventory-table-scroll{border:1px solid gray}#inventoryTablePagination{height:40px}</style></head>
                    <body class="admin-inventory-page"><section class="fixture"><div class="inventory-filter-shell is-open"><button class="inventory-filter-toggle"><span>Filter</span></button></div><div class="inventory-table-scroll"><table id="inventoryTable"><tbody>
                    ${Array.from({length:rows}, (_, i) => row(i + 1)).join('')}</tbody></table></div>
                    <div id="inventoryTablePagination"><div class="inventory-pagination-pages">
                    <button class="inventory-pagination-btn is-active" disabled>1</button><button class="inventory-pagination-btn">2</button>
                    </div></div><button id="outside">Outside</button></section><script>${script}</script></body></html>`);
                const inactive = page.locator('.inventory-pagination-btn:not(.is-active)');
                if (theme === 'dark') {
                    assert.deepEqual(await inactive.evaluate(el => [getComputedStyle(el).color, getComputedStyle(el).webkitTextFillColor]), ['rgb(255, 255, 255)', 'rgb(255, 255, 255)']);
                    assert.deepEqual(await page.locator('.inventory-pagination-btn.is-active').evaluate(el => [getComputedStyle(el).backgroundColor, getComputedStyle(el).color]), ['rgb(159, 29, 45)', 'rgb(255, 255, 255)']);
                }
                const toggle = page.locator('.inventory-actions-toggle').last();
                const iconStroke = () => toggle.locator('.actions-bar-top').evaluate(el => getComputedStyle(el).stroke);
                const restingStroke = theme === 'dark' ? 'rgb(255, 255, 255)' : 'rgb(112, 19, 27)';
                assert.equal(await iconStroke(), restingStroke, `${theme} closed icon`);
                const filter = page.locator('.inventory-filter-toggle');
                await filter.hover();
                await page.waitForFunction(() => {
                    const filter = document.querySelector('.inventory-filter-toggle');
                    return getComputedStyle(filter).backgroundColor === 'rgb(250, 204, 21)'
                        && getComputedStyle(filter.querySelector('span')).color === 'rgb(112, 19, 27)';
                });
                assert.deepEqual(await filter.evaluate(el => [getComputedStyle(el).backgroundColor, getComputedStyle(el.querySelector('span')).color, getComputedStyle(el.querySelector('span')).webkitTextFillColor]), ['rgb(250, 204, 21)', 'rgb(112, 19, 27)', 'rgb(112, 19, 27)']);
                await page.mouse.move(0, 0);
                await filter.focus();
                await page.waitForFunction(() => getComputedStyle(document.querySelector('.inventory-filter-toggle')).color === 'rgb(112, 19, 27)');
                assert.equal(await filter.evaluate(el => getComputedStyle(el).color), 'rgb(112, 19, 27)');
                await filter.evaluate(el => el.parentElement.remove());
                await page.evaluate(() => window.scrollTo(0, 0));
                await toggle.hover();
                await page.waitForFunction(() => getComputedStyle(document.querySelector('.inventory-actions-toggle:hover')).color === 'rgb(112, 19, 27)');
                assert.equal(await iconStroke(), 'rgb(112, 19, 27)', `${theme} hover icon`);
                await toggle.click();
                await page.waitForFunction(() => getComputedStyle(document.querySelector('.inventory-actions-dropdown.is-open .actions-bar-middle')).opacity === '0');
                assert.notEqual(await toggle.locator('.actions-bar-top').evaluate(el => getComputedStyle(el).transform), 'none');
                assert.equal(await iconStroke(), 'rgb(112, 19, 27)', `${theme} open icon`);
                const floating = page.locator('body > .inventory-actions-menu.is-floating');
                assert.equal(await floating.count(), 1);
                assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
                const box = await floating.boundingBox();
                assert.ok(box.x >= 11 && box.y >= 11, JSON.stringify(box));
                assert.ok(box.x + box.width <= width - 11 && box.y + box.height <= height - 11, JSON.stringify(box));
                assert.equal(await floating.locator('svg').count(), 4);
                assert.equal(await floating.locator('[data-inventory-action="issue-item"] path').getAttribute('d'), 'M12 15.75V1.5m0 0L7.5 6M12 1.5 16.5 6M7.5 10H5.25A2.25 2.25 0 0 0 3 12.25v6.5A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75v-6.5A2.25 2.25 0 0 0 18.75 10H16.5');
                assert.equal(await floating.locator('button').evaluateAll(buttons => buttons.every(button => button.textContent.trim() === '')), true);
                if (height === 150) {
                    assert.equal(await floating.evaluate(el => getComputedStyle(el).overflowY), 'auto');
                    // Constrain the horizontal icon row to verify scrolling even when it fits naturally.
                    await floating.evaluate(el => { el.style.maxHeight = '32px'; });
                    assert.equal(await floating.evaluate(el => el.scrollHeight > el.clientHeight), true);
                    await floating.evaluate(el => { el.scrollTop = el.scrollHeight; });
                    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                    assert.equal(await floating.evaluate(el => Math.abs(el.scrollTop + el.clientHeight - el.scrollHeight) <= 1), true);
                    await floating.evaluate(el => { el.style.maxHeight = ''; el.scrollTop = 0; });
                }
                for (const label of ['View', 'Restock', 'Issue Stock', 'Edit']) {
                    const action = floating.getByRole('menuitem', {name: label, exact: true});
                    await action.hover();
                    const tooltip = page.locator('#inventoryActionTooltip');
                    assert.equal(await tooltip.textContent(), label);
                    assert.equal(await tooltip.isVisible(), true, `${theme} ${width}x${height} ${label}`);
                    assert.equal(await action.getAttribute('aria-describedby'), 'inventoryActionTooltip');
                    const tipBox = await tooltip.boundingBox();
                    assert.ok(tipBox.x >= 11 && tipBox.x + tipBox.width <= width - 11);
                    await action.focus();
                    assert.equal(await tooltip.isVisible(), true);
                }
                if (process.env.CSP_SCREENSHOT_DIR && rows === 1) {
                    await page.screenshot({path: path.join(process.env.CSP_SCREENSHOT_DIR, `inventory-actions-${theme}-${width}x${height}.png`)});
                }
                // The final action is clickable even when it must first scroll into view.
                await floating.locator('[data-inventory-action="edit-item"]').click();
                assert.deepEqual(await page.evaluate(() => selected), [['edit', rows]]);
                assert.equal(await page.locator('body > .inventory-actions-menu').count(), 0);
                assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
                await toggle.click();
                await page.keyboard.press('Escape');
                assert.equal(await floating.count(), 0);
                assert.equal(await page.getByRole('tooltip').count(), 0);
                await page.waitForFunction(() => Array.from(document.querySelectorAll('.actions-bar-middle')).every(el => getComputedStyle(el).opacity === '1')
                    && Array.from(document.querySelectorAll('.actions-bar-top')).every(el => getComputedStyle(el).transform === 'none'));
                assert.equal(await toggle.locator('.actions-bar-top').evaluate(el => getComputedStyle(el).transform), 'none');
                await page.emulateMedia({reducedMotion: 'reduce'});
                assert.equal(await toggle.locator('.actions-bar-top').evaluate(el => getComputedStyle(el).transitionDuration), '0s');
                await toggle.click();
                await page.locator('#outside').click();
                assert.equal(await floating.count(), 0);
                await toggle.click();
                await toggle.click();
                assert.equal(await floating.count(), 0);
                assert.deepEqual(errors, []);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});
