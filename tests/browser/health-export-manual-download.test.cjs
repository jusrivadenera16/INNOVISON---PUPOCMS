'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const test = require('node:test');
const root = path.resolve(__dirname, '../..');

test('PDF and Excel share a compact closable modal and only download after an explicit Download click', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/reports/partials/export-report-page.blade.php'), 'utf8');
    const modalSource = fs.readFileSync(path.join(root, 'resources/views/admin/reports/partials/health-pdf-download-modal.blade.php'), 'utf8');
    const css = [...(source + modalSource).replace(/\{\{[\s\S]*?\}\}/g, '').matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)].map(match => match[1]).join('\n');
    const start = source.indexOf('<details class="export-action-card is-export health-forms-export-card"');
    const cardMarkup = source.slice(start, source.indexOf('</details>', start) + 10)
        .replace(/@foreach\(\$exportLinks as \$link\)[\s\S]*?@endforeach/, '<a href="/file?output=pdf" class="health-forms-export-option" data-health-export-download="pdf">PDF Export</a><a href="/file?output=xlsx" class="health-forms-export-option" data-health-export-download="xlsx">Excel Export</a>')
        .replace(/\{\{[\s\S]*?\}\}/g, 'Health Forms');
    const markup = (cardMarkup + modalSource.slice(modalSource.indexOf('<div id="healthPdfDownloadModal"')))
        .replace(/<x-outline-icon[^>]*\/>/g, '<svg viewBox="0 0 24 24" stroke="currentColor" fill="none"><path d="M6 4h9l3 3v13H6z"/></svg>');
    const script = fs.readFileSync(path.join(root, 'public/js/health-pdf-direct-download.js'), 'utf8');
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    const screenshots = fs.mkdtempSync(path.join(os.tmpdir(), 'health-export-manual-'));
    try {
        for (const theme of ['light', 'dark']) for (const width of [1100, 390, 320]) {
            const page = await browser.newPage({viewport: {width, height: 800}, acceptDownloads: true});
            const errors = []; page.on('pageerror', error => errors.push(error.message));
            let downloads = 0, popups = 0;
            page.on('download', () => downloads++); page.on('popup', () => popups++);
            await page.route('http://clinic.test/export', route => route.fulfill({contentType: 'text/html; charset=utf-8', body: `<html data-theme="${theme}"><meta charset="utf-8"><style>*{box-sizing:border-box}body{margin:0;font-family:Arial}${css}</style><body><main class="export-page-shell"><div class="export-action-grid">${markup}</div></main></body></html>`}));
            await page.goto('http://clinic.test/export');
            await page.addScriptTag({content: script});
            const card = page.locator('#healthFormsExportCard'), summary = card.locator('summary');
            const modal = page.locator('#healthPdfDownloadModal'), progress = page.locator('#healthPdfProgressTrack');
            const spinner = card.locator('.health-export-spinner');
            for (const format of [{key: 'pdf', label: 'PDF', mime: 'application/pdf'}, {key: 'xlsx', label: 'Excel', mime: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'}]) {
                let release, requests = 0;
                const pending = new Promise(resolve => { release = resolve; });
                await page.route(`http://clinic.test/file?output=${format.key}`, async route => {
                    requests++;
                    await pending;
                    await route.fulfill({contentType: format.mime, headers: {'Content-Disposition': `attachment; filename="health-forms-test.${format.key}"`}, body: format.key === 'pdf' ? '%PDF-1.4\nSynthetic UI fixture' : 'PK\x03\x04Synthetic UI fixture'});
                });
                await summary.click();
                await page.getByRole('link', {name: `${format.label} Export`, exact: true}).click();
                await modal.waitFor({state: 'visible'});
                assert.equal(await page.locator('#healthPdfDownloadHeading').textContent(), `${format.label} Export`);
                assert.equal(await page.locator('#healthExportFormatBadge').textContent(), format.key === 'pdf' ? 'PDF' : 'XLS');
                assert.match(await page.locator('#healthPdfDownloadTitle').textContent(), new RegExp(`Preparing your ${format.label}`));
                assert.equal(await progress.getAttribute('aria-valuenow'), '0');
                assert.equal(await page.locator('#healthPdfProgressPercent').textContent(), '0%');
                assert.equal(await summary.getAttribute('aria-busy'), 'true');
                assert.equal(await spinner.isVisible(), true);
                assert.equal(await spinner.evaluate(el => getComputedStyle(el).animationName), 'healthExportSpin');
                const bounds = await modal.locator('[role="dialog"]').boundingBox();
                assert.ok(bounds.width <= 420 && bounds.x >= 17 && bounds.x + bounds.width <= width - 17);
                assert.ok(bounds.height < 380, `compact dialog: ${bounds.height}px`);
                await page.getByRole('button', {name: 'Close download progress'}).click();
                assert.equal(await modal.isVisible(), false);
                assert.equal(await spinner.isVisible(), true);
                await summary.click();
                assert.equal(await modal.isVisible(), true);
                assert.equal(requests, 1, 'reopening progress must not start another request');
                await page.screenshot({path: path.join(screenshots, `${theme}-${width}-${format.key}-preparing.png`)});
                await page.keyboard.press('Escape');
                release();
                await page.waitForFunction(label => document.getElementById('healthPdfDownloadTitle').textContent === `${label} ready`, format.label);
                await page.waitForTimeout(100);
                assert.equal(downloads, format.key === 'pdf' ? 0 : 1, 'completion alone must not download a file');
                assert.equal(popups, 0, 'no automatic PDF or Excel tab');
                assert.equal(await modal.isVisible(), false, 'completion must not reopen a dismissed dialog');
                assert.equal(await spinner.isVisible(), false);
                assert.equal(await progress.getAttribute('aria-valuenow'), '100');
                assert.equal(await page.locator('#healthPdfProgressPercent').textContent(), '100%');
                await summary.click();
                await page.getByRole('link', {name: `${format.label} Export`, exact: true}).click();
                assert.equal(await modal.isVisible(), true);
                assert.equal(requests, 1, 'ready file must not be regenerated');
                assert.equal(await page.locator('#healthPdfDownloadMessage').textContent(), `Click Download ${format.label} below to save your document.`);
                const save = page.getByRole('link', {name: `Download ${format.label}`, exact: true});
                assert.equal(await save.isVisible(), true);
                assert.equal(await save.getAttribute('target'), null);
                await page.screenshot({path: path.join(screenshots, `${theme}-${width}-${format.key}-ready.png`)});
                const downloaded = page.waitForEvent('download');
                await save.click();
                const download = await downloaded;
                assert.equal(download.suggestedFilename(), `health-forms-test.${format.key}`);
                assert.equal(await download.failure(), null);
                await page.getByRole('button', {name: 'Close download progress'}).click();
            }
            await page.route('http://clinic.test/failure', route => route.fulfill({status: 403, contentType: 'application/json', body: JSON.stringify({message: 'Forbidden'})}));
            await page.locator('[data-health-export-download="pdf"]').evaluate(el => { el.href = '/failure'; });
            await summary.click();
            await page.getByRole('link', {name: 'PDF Export', exact: true}).click();
            await page.waitForFunction(() => document.getElementById('healthPdfDownloadTitle').textContent === 'Export needs attention');
            assert.equal(await modal.isVisible(), true);
            assert.match(await page.locator('#healthPdfDownloadMessage').textContent(), /permission/);
            assert.equal(await page.locator('#healthPdfProgressSection').isVisible(), false);
            assert.equal(await page.locator('#healthPdfDirectSave').isVisible(), false);
            assert.equal(downloads, 2);
            assert.equal(popups, 0);
            assert.deepEqual(errors, []);
            await page.emulateMedia({reducedMotion: 'reduce'});
            assert.equal(await spinner.evaluate(el => getComputedStyle(el).animationName), 'none');
            assert.equal(await progress.evaluate(el => getComputedStyle(el, '::before').animationName), 'none');
            await page.close();
        }
        console.log(`Synthetic manual export UI screenshots: ${screenshots}`);
    } finally { await browser.close(); }
});
