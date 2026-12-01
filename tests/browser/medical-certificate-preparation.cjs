'use strict';

// Real rendered permission gates and production handlers, synthetic test API responses.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '../..');
const read = name => fs.readFileSync(path.join(root, name), 'utf8');
const blade = read('resources/views/admin/walkin.blade.php');
const between = (start, end) => blade.slice(blade.indexOf(start), blade.indexOf(end, blade.indexOf(start)));
const collector = between('        function collectReviewDraftData(', '        function collectEmployeeDraftData(');
const draftHandler = between("        reviewDraftBtn?.addEventListener('click', function () {", "        document.querySelectorAll('#applicantRefModal [name]').forEach(function (field) {");
assert.ok(collector && draftHandler);
(async () => {
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        const page = await browser.newPage();
        const errors = []; page.on('pageerror', error => errors.push(error.message));
        const results = [];
        for (const role of ['admin', 'student_assistant']) {
            const markup = execFileSync(process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe',
                ['tests/fixtures/medical-certificate-preparation.php', role], {cwd: root, encoding: 'utf8'});
            for (const theme of ['light', 'dark']) {
                for (const type of ['student', 'employee']) {
                    await page.goto('about:blank');
                    await page.setContent(`<html class="${theme}"><head><base href="http://clinic.test/"><meta name="csrf-token" content="test-token"><style>${read('public/css/medical-clearance.css')}</style></head><body>${markup}</body></html>`);
                    const base = `/admin/walkin/medical-certificate-preparations/${type}/7`;
                    const posts = [];
                    await page.unrouteAll();
                    await page.route('http://clinic.test/**', route => {
                        const url = new URL(route.request().url());
                        if (route.request().method() === 'POST') {
                            posts.push({url: url.pathname, data: route.request().postDataJSON()});
                            return route.fulfill({json: {success: true, message: 'Assessment draft saved.'}});
                        }
                        const data = {can_issue: false, can_manage_configuration: false, can_start_review: true,
                            start_review_url: `${base}/start`, submission_id: 42, draft_url: `${base}/draft`,
                            preparation_only: true, requested_purpose_value: 'mapping:1',
                            purposes: ['School Certificate'], purpose_options: [{value: 'mapping:1', label: 'School Certificate'}],
                            purpose_categories: [{value: 'mapping:1', category: 'School Form'}],
                            health_form_categories: ['School Form'], default_purpose_value: '', allow_other: false};
                        return route.fulfill({json: data});
                    });
                    await page.evaluate(() => {
                        // about:blank is not a secure app origin; supply the UUID API used on HTTPS/localhost.
                        crypto.randomUUID ||= () => '00000000-0000-4000-8000-000000000001';
                        window.submittedForms = [];
                        HTMLFormElement.prototype.submit = function () {
                            window.submittedForms.push({action: this.action, data: Object.fromEntries(new FormData(this))});
                        };
                    });
                    for (const script of ['category-bubble-select', 'approved-clearance-review', 'review-medical-clearance']) {
                        await page.addScriptTag({content: read(`public/js/${script}.js`)});
                    }
                    await page.evaluate(type => window.ApprovedClearanceReview.configure(type, 7), type);
                    assert.equal(await page.locator('[data-approved-clearance-open]').isVisible(), true);
                    assert.equal(await page.locator('[data-approved-clearance-add-type]').count(), 0);
                    await page.locator('[data-approved-clearance-open]').click();
                    await page.waitForFunction(() => document.querySelector('[data-approved-clearance-type]').options.length === 2);
                    await page.locator('[data-approved-clearance-type-trigger]').click();
                    await page.locator('[data-approved-clearance-type-menu] [data-value="mapping:1"]').click();
                    await page.locator('[data-approved-clearance-continue]').click();
                    const submission = await page.evaluate(() => window.submittedForms[0]);
                    assert.equal(new URL(submission.action).pathname, `${base}/start`);
                    assert.equal(submission.data.clearance_purpose, 'mapping:1');
                    await page.evaluate(type => window.ReviewMedicalClearance.configure(type, 7, true), type);
                    assert.equal(await page.evaluate(() => window.ReviewMedicalClearance.preparationContext()?.submission_id), 42,
                        await page.locator('[data-review-clearance-status]').textContent());
                    assert.equal(await page.locator('[data-review-clearance-issue-choice]').isVisible(), false);
                    assert.equal(await page.locator('[data-review-clearance-purpose]').isDisabled(), true);
                    assert.equal(await page.evaluate(() => window.ReviewMedicalClearance.collect(true).issue_medical_clearance), false);
                    await page.addScriptTag({content: `
                        const reviewDraftBtn = document.getElementById('btnSaveReviewDraft');
                        const currentLookupRef = 'TEST-ID', currentRecordType = ${JSON.stringify(type)}, repeatClearanceReview = null;
                        function isCertificatePreparationMode(){return true;}
                        function setStatus(type, message){window.lastDraftStatus = {type, message};} function closeApplicantsModal(){window.draftClosed = true;}
                        ${collector}\n${draftHandler}`});
                    await page.locator('#btnSaveReviewDraft').click();
                    await page.waitForFunction(() => window.draftClosed === true, null, {timeout: 5000}).catch(async error => {
                        throw new Error(JSON.stringify({errors, posts, status: await page.evaluate(() => window.lastDraftStatus), cause: error.message}));
                    });
                    assert.equal(posts.length, 1);
                    assert.equal(posts[0].url, `${base}/draft`);
                    assert.equal(posts[0].data.certificate_preparation_submission_id, 42);
                    assert.equal(posts[0].data.height, '5.6');
                    results.push({role, theme, type, passed: true});
                }
            }
        }
        assert.deepEqual(errors, []);
        console.log(JSON.stringify({passed: true, checks: results.length, results}, null, 2));
    } finally {await browser.close();}
})().catch(error => {console.error(error); process.exitCode = 1;});
