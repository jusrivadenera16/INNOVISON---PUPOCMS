'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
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
    const menu = between('<div class="inventory-actions-menu" role="menu">', '</div>')
        .replace(/@if\([^\n]+\)|@endif/g, '') + '</div>';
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
            for (const [width, height, rows] of [[1366, 768, 1], [1366, 768, 4], [390, 844, 1], [320, 180, 1]]) {
                const page = await browser.newPage({viewport: {width, height}});
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                const row = id => `<tr><td>Test item ${id}</td><td><div class="inventory-actions" data-inventory-item='{"id":${id}}'>
                    <div class="inventory-actions-dropdown"><button type="button" class="inventory-actions-toggle" data-inventory-action="toggle-actions" aria-expanded="false">Actions</button>${menu}</div>
                    </div></td></tr>`;
                await page.setContent(`<!doctype html><html data-theme="${theme}"><head><meta name="viewport" content="width=device-width,initial-scale=1">
                    <style>*{box-sizing:border-box}body{margin:0;font-family:Arial}${css}
                    .fixture{margin:12px;max-width:950px}#inventoryTable{width:100%;min-width:0!important}#inventoryTable td{height:76px}
                    .inventory-table-scroll{border:1px solid gray}#inventoryTablePagination{height:40px}</style></head>
                    <body class="admin-inventory-page"><section class="fixture"><div class="inventory-table-scroll"><table id="inventoryTable"><tbody>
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
                await toggle.click();
                const floating = page.locator('body > .inventory-actions-menu.is-floating');
                assert.equal(await floating.count(), 1);
                assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
                const box = await floating.boundingBox();
                assert.ok(box.x >= 11 && box.y >= 11, JSON.stringify(box));
                assert.ok(box.x + box.width <= width - 11 && box.y + box.height <= height - 11, JSON.stringify(box));
                if (height === 180) {
                    assert.equal(await floating.evaluate(el => el.scrollHeight > el.clientHeight && getComputedStyle(el).overflowY === 'auto'), true);
                    await floating.evaluate(el => { el.scrollTop = el.scrollHeight; });
                    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                    assert.equal(await floating.evaluate(el => Math.abs(el.scrollTop + el.clientHeight - el.scrollHeight) <= 1), true);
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
