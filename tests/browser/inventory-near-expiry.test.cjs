'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('Near Expiry works with search, pagination and existing filters in both themes', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/inventory.blade.php'), 'utf8').replace(/\r\n/g,'\n');
    const between = (start, end) => {
        const a=source.indexOf(start), b=source.indexOf(end,a);
        assert.ok(a>=0 && b>a,start); return source.slice(a,b);
    };
    const php=process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture=JSON.parse(execFileSync(php,['tests/fixtures/inventory-filter.php'],{cwd:root,encoding:'utf8'}));
    const csp=JSON.parse(execFileSync(php,['tests/fixtures/csp-response.php'],{cwd:root,encoding:'utf8'}));
    const script=between('    let activeInventoryActionMenu =', '    function positionInventoryActionMenu()')
        + between('    const inventorySearchInput =','    const highlightedInventoryIndex =')
        + between('    const inventoryMedicineTypeBar =','    const inventoryMedicineTypeItems =')
        + "const inventoryMedicineTypeItems=Array.from(document.querySelectorAll('.inventory-subfilter-pill'));\n"
        + between('    if (inventorySearchInput) {\n        function inventoryRowMatchesFilters', '    if (inventorySearchShell && inventorySearchInput)');
    const {chromium}=require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser=await chromium.launch({headless:true,executablePath:process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light','dark']) for (const [width,height] of [[1366,900],[390,844],[320,640]]) {
            const page=await browser.newPage({viewport:{width,height}}),errors=[];
            page.on('pageerror',error=>errors.push(error.message));
            page.on('console',message=>{if(message.type()==='error') errors.push(message.text());});
            await page.route('http://localhost/**',route=>route.fulfill({contentType:'text/html',headers:{'Content-Security-Policy':csp.policy},body:`
                <!doctype html><html data-theme="${theme}"><head><meta name="viewport" content="width=device-width,initial-scale=1">
                <style nonce="${csp.nonce}">*{box-sizing:border-box}body{margin:0;font-family:Arial,sans-serif} .main{padding:16px;max-width:1200px;margin:auto}${fixture.css}</style>
                </head><body class="admin-inventory-page"><main class="main"><div class="card inventory-summary-card">${fixture.markup}</div></main>
                <script nonce="${csp.nonce}">window.violations=[];addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective));${script}</script></body></html>`}));
            await page.goto('http://localhost/inventory-filter');
            const visible=page.locator('#inventoryTable tbody tr[data-inventory-row]:visible');
            const summary=page.locator('#inventoryPaginationSummary');
            const choose=async value=>{
                await page.locator('#inventoryFilterToggle').click();
                await page.locator(`[data-inventory-filter="${value}"]`).click();
                assert.equal(await page.locator('#inventoryFilterToggle').getAttribute('aria-expanded'),'false');
            };
            assert.equal(await visible.count(),20);
            await page.locator('#inventoryPaginationNext').click();
            await choose('near-expiry');
            assert.equal(await summary.textContent(),'Showing 1 to 20 of 24 records');
            for (const id of [1,2,3]) assert.equal(await page.locator(`#inventory-item-${id}`).isVisible(),true);
            for (const id of [4,5,6,7,8]) assert.equal(await page.locator(`#inventory-item-${id}`).isVisible(),false);
            await page.locator('#inventoryPaginationNext').click();
            assert.equal(await visible.count(),4);
            await page.locator('#inventorySearchInput').fill('Supply');
            assert.equal(await visible.count(),1);
            assert.equal(await summary.textContent(),'Showing 1 to 1 of 1 records');
            await page.locator('#inventorySearchInput').fill('not-present');
            assert.equal(await visible.count(),0);
            assert.equal(await summary.textContent(),'Showing 0 of 0 records');
            assert.equal(await page.locator('#inventoryTablePagination').isVisible(),false);
            await page.locator('#inventorySearchInput').fill('');
            await choose('medicine');
            assert.equal(await page.locator('#inventoryMedicineTypeBar').isVisible(),true);
            await page.locator('[data-medicine-filter="tablet"]').click();
            await choose('near-expiry');
            assert.equal(await page.locator('#inventoryMedicineTypeBar').isVisible(),false);
            await choose('low'); assert.equal(await visible.count(),3);
            await choose('out'); assert.equal(await visible.count(),1);
            await choose('all'); assert.equal(await summary.textContent(),'Showing 1 to 20 of 29 records');
            await choose('near-expiry');
            await page.locator('#inventoryFilterToggle').click();
            const bounds=await page.locator('[data-inventory-filter="near-expiry"]').boundingBox();
            assert.ok(bounds.x>=0 && bounds.x+bounds.width<=width+1 && bounds.y+bounds.height<=height+1,`${theme}/${width}: filter must fit`);
            assert.equal(await page.locator('[data-inventory-filter="near-expiry"]').evaluate(e=>e.classList.contains('is-active')),true);
            await page.screenshot({path:path.join(root,`storage/app/inventory-near-expiry-${theme}-${width}.png`)});
            assert.deepEqual(await page.evaluate(()=>window.violations),[]);
            assert.deepEqual(errors,[]);
            await page.close();
        }
    } finally {await browser.close();}
});
