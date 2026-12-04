'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const test = require('node:test');
const root = path.resolve(__dirname, '../..');

test('all report export cards share manual downloads and real numbered progress under strict CSP', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 180000,
}, async () => {
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/reports/partials/export-report-page.blade.php'), 'utf8');
    const modalSource = fs.readFileSync(path.join(root, 'resources/views/admin/reports/partials/health-pdf-download-modal.blade.php'), 'utf8');
    const logbook = fs.readFileSync(path.join(root, 'resources/views/admin/reports/health-forms-logbook.blade.php'), 'utf8');
    const script = fs.readFileSync(path.join(root, 'public/js/health-pdf-direct-download.js'), 'utf8');
    const css = [...(source + modalSource + logbook).replace(/\{\{[\s\S]*?\}\}/g, '').matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)].map(match => match[1]).join('\n');
    const anchorStart = source.indexOf('<a href="{{ $exportUrl }}" class="export-action-card is-export" data-report-export="pdf"');
    const template = source.slice(anchorStart, source.indexOf('</a>', anchorStart) + 4);
    assert.ok(template.includes('data-report-export-card'));
    const csvTemplate = logbook.match(/<a href="\{\{ route\(\$logbookExportRouteName[\s\S]*?<\/a>/)[0];
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    const screenshots = fs.mkdtempSync(path.join(os.tmpdir(), 'report-export-progress-'));
    try {
        for (const theme of ['light', 'dark']) for (const width of [1100, 390, 320]) {
            const role = width === 1100 ? 'admin' : 'assistant';
            const base = `http://clinic.test/${role}/reports`;
            const reports = [
                ['mar', 'MAR', 'pdf'], ['medicines', 'Inventory Medicines', 'pdf'], ['supplies', 'Inventory Supplies', 'pdf'],
                ['appointments', 'Appointments', 'pdf'], ['audit', 'Audit Trail', 'pdf'], ['logbook', 'Logbook', 'csv'],
            ].map(([key, name, format]) => ({key, name, format, url: `${base}/${key === 'logbook' ? 'health-forms-logbook/export' : 'print-reports'}?type=${key}&date_from=2026-12-01&date_to=2026-12-04&inventory_scope=${key}`}));
            const markup = reports.map(report => (report.format === 'csv' ? csvTemplate : template)
                .replace(/href="\{\{[\s\S]*?\}\}"/, `href="${report.url}" data-test-export="${report.key}"`)
                .replace(/\{\{[\s\S]*?\}\}/g, report.name)).join('') + modalSource.slice(modalSource.indexOf('<div id="healthPdfDownloadModal"'));
            const page = await browser.newPage({viewport: {width, height: 820}, acceptDownloads: true});
            const errors = [], jobs = new Map();
            let downloads = 0, popups = 0;
            page.on('pageerror', error => errors.push(error.message));
            page.on('download', () => downloads++); page.on('popup', () => popups++);
            const policy = "default-src 'none'; connect-src 'self'; script-src 'nonce-test'; style-src 'nonce-test'; style-src-attr 'none'; script-src-attr 'none'";
            await page.route(base + '/**', async route => {
                const url = new URL(route.request().url());
                if (url.pathname.endsWith('/fixture')) return route.fulfill({contentType: 'text/html; charset=utf-8', body: `<html data-theme="${theme}"><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="${policy}"><style nonce="test">*{box-sizing:border-box}body{font-family:Arial;margin:0}${css}</style><body><div class="export-page-shell"><div class="export-action-grid">${markup.replace(/<x-outline-icon[^>]*\/>/g, '<svg viewBox="0 0 24 24"><path d="M5 3h12v18H5z"/></svg>')}</div></div><script nonce="test">window.violations=[];addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective));${script}</script></body></html>`});
                const progressId = url.searchParams.get('export_progress_status');
                url.searchParams.delete('export_progress_status');
                const job = jobs.get(url.href);
                if (progressId) {
                    assert.equal(progressId, job?.token);
                    return route.fulfill({contentType: 'application/json', body: JSON.stringify({percent: job?.stage || 0, label: 'Generating report'})});
                }
                assert.ok(job, 'only existing filtered export URLs may be requested');
                job.requests++;
                job.token = route.request().headers()['x-export-progress-id'];
                assert.match(job.token, /^[0-9a-f-]{36}$/);
                await job.pending;
                const report = reports.find(report => report.url === url.href);
                const body = report.format === 'pdf' ? '%PDF-1.4\nSynthetic report fixture' : 'Name,Status\nSynthetic,Approved';
                await route.fulfill({contentType: report.format === 'pdf' ? 'application/pdf' : 'text/csv; charset=UTF-8', headers: {
                    'Content-Length': String(Buffer.byteLength(body)), 'Content-Disposition': `attachment; filename*=UTF-8''${report.key}-test.${report.format}`,
                }, body});
            });
            await page.goto(base + '/fixture');
            const modal = page.locator('#healthPdfDownloadModal'), track = page.locator('#healthPdfProgressTrack');
            for (const report of reports) {
                let release;
                const job = {requests: 0, stage: 35, pending: new Promise(resolve => { release = resolve; })};
                jobs.set(report.url, job);
                const card = page.locator(`[data-test-export="${report.key}"]`);
                await card.click();
                await modal.waitFor({state: 'visible'});
                assert.equal(await track.getAttribute('aria-valuenow'), '0');
                assert.equal(await card.getAttribute('aria-busy'), 'true');
                const spinner = card.locator('.health-export-spinner');
                assert.equal(await spinner.isVisible(), true);
                assert.equal(await spinner.evaluate(el => getComputedStyle(el).animationName), 'healthExportSpin');
                await page.waitForFunction(() => document.getElementById('healthPdfProgressPercent').textContent === '35%');
                assert.equal(await page.locator('#healthPdfProgressFill').evaluate(el => el.value), 35);
                await page.keyboard.press('Escape');
                assert.equal(await modal.isVisible(), false);
                assert.equal(await spinner.isVisible(), true);
                if (report.key === 'mar') {
                    await page.waitForTimeout(1100);
                    assert.equal(await track.getAttribute('aria-valuenow'), '35', 'no timer-driven fake progress');
                    job.stage = 75;
                    await page.waitForFunction(() => document.getElementById('healthPdfProgressPercent').textContent === '75%');
                    await page.locator('[data-test-export="medicines"]').click();
                    assert.equal(await modal.isVisible(), true);
                    assert.equal(jobs.has(reports[1].url), false, 'another card only reopens the active export');
                } else await card.click();
                assert.equal(job.requests, 1, 'reopening does not regenerate');
                const bounds = await modal.locator('[role="dialog"]').boundingBox();
                assert.ok(bounds.width <= 420 && bounds.height < 390 && bounds.x >= 17 && bounds.x + bounds.width <= width - 17);
                if (report.key === 'mar') await page.screenshot({path: path.join(screenshots, `${theme}-${width}-preparing.png`)});
                await page.getByRole('button', {name: 'Close download progress'}).click();
                release();
                await page.waitForFunction(() => document.getElementById('healthPdfProgressPercent').textContent === '100%');
                assert.equal(await modal.isVisible(), false, 'completion must not reopen the modal');
                assert.equal(await spinner.isVisible(), false);
                assert.equal(await card.getAttribute('aria-busy'), null);
                assert.equal(downloads, reports.indexOf(report), 'no auto-download');
                assert.equal(popups, 0);
                await card.click();
                assert.equal(job.requests, 1);
                if (report.key === 'mar') await page.screenshot({path: path.join(screenshots, `${theme}-${width}-ready.png`)});
                const save = page.locator('#healthPdfDirectSave');
                const event = page.waitForEvent('download'); await save.click();
                const download = await event;
                assert.equal(download.suggestedFilename(), `${report.key}-test.${report.format}`);
                assert.equal(await download.failure(), null);
                await page.keyboard.press('Escape');
            }
            assert.deepEqual(errors, []);
            assert.deepEqual(await page.evaluate(() => window.violations), []);
            await page.close();
        }
        console.log('Synthetic report download screenshots: ' + screenshots);
    } finally { await browser.close(); }
});
