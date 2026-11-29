'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('Announcement composer stays visible and archived close button matches both themes', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 240000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture = JSON.parse(execFileSync(php, ['tests/fixtures/announcement-layout.php'], {cwd: root, encoding: 'utf8'}));
    const csp = JSON.parse(execFileSync(php, ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) {
            for (const [width, height] of [[1366, 900], [1024, 600], [981, 480], [980, 800], [390, 844], [320, 640]]) {
                const page = await browser.newPage({viewport: {width, height}});
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
                await page.route('http://localhost/**', async route => {
                    const file = new URL(route.request().url()).pathname;
                    if (['/images/admin-bg-light.png', '/images/admin-bg-dark.png'].includes(file)) {
                        return route.fulfill({path: path.join(root, 'public', file)});
                    }
                    return route.fulfill({contentType: 'text/html', headers: {'Content-Security-Policy': csp.policy}, body: `
                        <!doctype html><html data-theme="${theme}"><head><meta name="viewport" content="width=device-width,initial-scale=1">
                        <style nonce="${csp.nonce}">${fixture.css}</style>
                        <style nonce="${csp.nonce}" id="announcementComposerSizing"></style></head><body>
                        <header class="admin-header"><div class="header-left"><h1 class="header-title">MEDICAL CLINIC</h1></div></header>
                        <div class="admin-layout"><aside class="sidebar"></aside><main class="main">${fixture.markup}</main></div>
                        <footer class="system-footer"><div class="system-footer__inner">PUP Medical Clinic</div></footer>
                        <script nonce="${csp.nonce}">window.violations=[];addEventListener('securitypolicyviolation',event=>violations.push(event.effectiveDirective));${fixture.script}</script>
                        </body></html>`});
                });
                await page.goto('http://localhost/announcement-layout');
                assert.deepEqual(errors, [], 'production script initializes without errors');
                await page.waitForFunction(() => document.getElementById('announcementComposerSizing').textContent.includes('height'));
                const main = page.locator('.main');
                const composer = page.locator('.announcement-composer');
                const form = composer.locator('form');
                const submit = composer.locator('button[type="submit"]');
                const mainBounds = await main.boundingBox();
                const footerBounds = await page.locator('.system-footer').boundingBox();
                await main.evaluate(element => { element.scrollTop = element.scrollHeight; });
                await page.evaluate(() => new Promise(requestAnimationFrame));
                if (width > 980) {
                    assert.equal(await composer.evaluate(element => getComputedStyle(element).position), 'sticky');
                    const bounds = await composer.boundingBox();
                    await page.screenshot({path: path.join(root, `storage/app/announcement-layout-${theme}-${width}.png`)});
                    assert.ok(bounds.y >= mainBounds.y && bounds.y <= mainBounds.y + 24, `${theme}/${width}: composer pinned to scrollport ${JSON.stringify({bounds, mainBounds, footerBounds})}`);
                    assert.ok(bounds.y + bounds.height <= Math.min(mainBounds.y + mainBounds.height, footerBounds.y), 'composer must not cover footer');
                    assert.ok(await form.evaluate(element => element.scrollHeight > element.clientHeight), 'long form scrolls internally');
                    const topBefore = bounds.y;
                    await form.evaluate(element => { element.scrollTop = element.scrollHeight; });
                    const buttonBounds = await submit.boundingBox();
                    assert.ok(buttonBounds.y >= bounds.y && buttonBounds.y + buttonBounds.height <= bounds.y + bounds.height, 'publish remains reachable');
                    assert.ok(Math.abs((await composer.boundingBox()).y - topBefore) < 1);
                    assert.equal(await page.locator('#fixtureBulletinsEnd').isVisible(), true);
                } else {
                    assert.equal(await composer.evaluate(element => getComputedStyle(element).position), 'relative');
                    assert.equal(await composer.evaluate(element => getComputedStyle(element).maxHeight), 'none');
                    assert.ok(await form.evaluate(element => element.scrollHeight <= element.clientHeight + 1), 'mobile form uses normal page scroll');
                    await submit.scrollIntoViewIfNeeded();
                    const bounds = await submit.boundingBox();
                    assert.ok(bounds.x >= mainBounds.x && bounds.x + bounds.width <= mainBounds.x + mainBounds.width, 'mobile submit fits');
                    await page.screenshot({path: path.join(root, `storage/app/announcement-form-${theme}-${width}.png`)});
                    await page.locator('#fixtureBulletinsEnd').scrollIntoViewIfNeeded();
                    assert.ok((await composer.boundingBox()).y + (await composer.boundingBox()).height <= mainBounds.y, 'mobile composer scrolls out normally');
                }
                await page.screenshot({path: path.join(root, `storage/app/announcement-layout-${theme}-${width}.png`)});

                // Existing controls still work while the composer has its own scroll area.
                await composer.locator('input[name="title"]').fill('Clinic schedule update');
                const priority = composer.locator('.announcement-select-display');
                await priority.click();
                await composer.locator('[data-select-value="warning"]').click();
                assert.equal(await composer.locator('select[name="priority"]').inputValue(), 'warning');
                await composer.locator('[data-announcement-message]').fill('Updated clinic hours.');
                assert.equal(await composer.locator('[data-announcement-counter]').textContent(), '21 / 2000');

                if (width === 1366) {
                    await page.setViewportSize({width, height: 540});
                    await page.waitForFunction(() => {
                        const main = document.querySelector('.main');
                        const composer = document.querySelector('.announcement-composer');
                        return parseInt(getComputedStyle(composer).maxHeight, 10) === main.clientHeight - 24;
                    });
                    await main.evaluate(element => { element.scrollTop = element.scrollHeight; });
                    await form.evaluate(element => { element.scrollTop = element.scrollHeight; });
                    const resized = await submit.boundingBox();
                    const footer = await page.locator('.system-footer').boundingBox();
                    assert.ok(resized.y >= (await main.boundingBox()).y && resized.y + resized.height <= footer.y, 'resize keeps publish above footer');
                    await page.setViewportSize({width, height});
                }

                await page.locator('#openArchivedAnnouncements').click();
                const close = page.locator('#closeArchivedAnnouncements');
                await close.hover();
                const title = await page.locator('#archivedAnnouncementsTitle').boundingBox();
                assert.ok(title.x + title.width <= (await close.boundingBox()).x, 'archive title does not overlap close button');
                const colors = await close.evaluate(element => ({background: getComputedStyle(element).backgroundColor, color: getComputedStyle(element).color, stroke: getComputedStyle(element.querySelector('svg')).stroke}));
                assert.deepEqual(colors, {background: 'rgb(250, 204, 21)', color: 'rgb(112, 19, 27)', stroke: 'rgb(112, 19, 27)'});
                await page.screenshot({path: path.join(root, `storage/app/announcement-archive-hover-${theme}-${width}.png`)});
                await page.mouse.move(0, 0);
                await page.keyboard.press('Tab');
                await close.focus();
                assert.equal(await close.evaluate(element => element.matches(':focus-visible')), true);
                assert.equal(await close.evaluate(element => getComputedStyle(element).backgroundColor), 'rgb(250, 204, 21)');
                await close.click();
                assert.equal(await page.locator('#archivedAnnouncementsModal').getAttribute('aria-hidden'), 'true');
                assert.deepEqual(await page.evaluate(() => window.violations), []);
                assert.deepEqual(errors, []);
                await page.close();
            }
        }
    } finally {
        await browser.close();
    }
});
