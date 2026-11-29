'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const test = require('node:test');

test('appointment row, View and queue preserve medicines, vitals, supplies and consultation remarks', {
    skip: !process.env.CSP_PLAYWRIGHT_MODULE, timeout: 120000,
}, async () => {
    const root = path.resolve(__dirname, '../..');
    const php = process.env.CSP_PHP_EXECUTABLE || 'C:/xampp/php/php.exe';
    const fixture = JSON.parse(execFileSync(php, ['tests/fixtures/appointment-details.php'], {cwd: root, encoding: 'utf8'}));
    const csp = JSON.parse(execFileSync(php, ['tests/fixtures/csp-response.php'], {cwd: root, encoding: 'utf8'}));
    const source = fs.readFileSync(path.join(root, 'resources/views/admin/appointments.blade.php'), 'utf8');
    const between = (startText, endText) => {
        const start = source.indexOf(startText), end = source.indexOf(endText, start);
        assert.ok(start >= 0 && end > start, startText);
        return source.slice(start, end);
    };
    const script = [
        "const appointmentsBaseUrl='/admin/appointments';",
        between('function safeText(value)', 'function initializeAppointmentReasonDropdown'),
        between('function getNameInitials(value)', 'function formatSchedule'),
        between('function formatDateLong(date)', 'function getRowDataFromElement'),
        between('function openInfoModal(', 'function openAppointmentQueueModal'),
        between('function openAppointmentFromQueue(', 'function initializeAppointmentQueue'),
        between("document.querySelectorAll('[data-appointment-open-info]')", "document.querySelectorAll('[data-appointment-open-from-queue]')"),
        between("document.querySelectorAll('[data-appointment-open-from-queue]')", "document.querySelectorAll('[data-appointment-close-info]')"),
        between("document.querySelectorAll('[data-appointment-close-info]')", "document.querySelectorAll('[data-appointment-close-status]')"),
        between("document.querySelectorAll('[data-appointment-row].appointment-row-clickable')", "document.querySelectorAll('#infoModal [data-copy-target]')"),
    ].join('\n');
    const {chromium} = require(process.env.CSP_PLAYWRIGHT_MODULE);
    const browser = await chromium.launch({headless: true, executablePath: process.env.CSP_BROWSER_EXECUTABLE});
    try {
        for (const theme of ['light', 'dark']) for (const width of [1366, 390]) {
            const page = await browser.newPage({viewport: {width, height: 900}});
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.route('http://localhost/**', route => route.fulfill({contentType: 'text/html',
                headers: {'Content-Security-Policy': csp.policy}, body: `<!doctype html><html data-theme="${theme}">
                <head><meta charset="utf-8"><style nonce="${csp.nonce}">
                *{box-sizing:border-box}body{margin:0;font-family:Arial;background:${theme === 'dark' ? '#101827' : '#fff'}}.modal-overlay{position:fixed;inset:0;display:none;align-items:center;justify-content:center;padding:20px;background:#0006;z-index:50}
                ${fixture.css}</style></head><body>
                <table><tbody><tr data-appointment-row class="appointment-row-clickable"><td id="rowText">Synthetic appointment</td><td><button data-appointment-open-info>View</button></td></tr></tbody></table>
                <button data-appointment-open-from-queue>Queue details</button>${fixture.markup}
                <script nonce="${csp.nonce}">window.violations=[];addEventListener('securitypolicyviolation',e=>violations.push(e.effectiveDirective));${script}</script></body></html>`}));
            await page.goto('http://localhost/appointment-details-test');
            const payload = {
                reason: 'Consultation concern', showVitals: true,
                details: [{label: 'Attending staff', value: 'Saved clinician'}, {label: 'Time In', value: '09:10 AM'}, {label: 'Time Out', value: '09:25 AM'}],
                vitals: [{label: 'Blood pressure', value: '120/80 mmHg'}],
                medicines: ['Saved medicine A - 2 pcs', 'Saved medicine B - 1.5 mL'],
                supplies: ['Saved supply - 1 box'],
                clearances: [{label: 'Type', value: 'Excused Letter'}, {label: 'Details', value: 'Schedule for check up'}],
                referrals: [{label: 'Referral', value: 'Hospital With Nurse'}, {label: 'Details', value: 'Saved referral details'}],
            };
            await page.evaluate(payload => {
                Object.assign(document.querySelector('[data-appointment-row]').dataset, {
                    appointmentId: '20', viewAptId: 'SYNTHETIC-20', viewName: 'Synthetic patient', viewStatus: 'Completed',
                    viewService: 'General Consultation', viewDate: '2026-11-29', viewTime: '09:00:00', viewReason: 'Booking concern',
                    viewRemarks: 'Appointment remarks only', viewClinicalFindings: 'Consultation assessment only',
                    viewConsultation: JSON.stringify(payload),
                });
                Object.assign(document.querySelector('[data-appointment-open-from-queue]').dataset, {
                    name: 'Synthetic patient', status: 'Completed', clinicalFindings: 'Consultation assessment only',
                    consultation: JSON.stringify(payload), reason: 'Booking concern', remarks: 'Appointment remarks only',
                });
            }, payload);
            for (const selector of ['#rowText', '[data-appointment-open-info]', '[data-appointment-open-from-queue]']) {
                await page.locator(selector).click();
                assert.equal(await page.locator('#infoModal').isVisible(), true);
                assert.equal(await page.locator('#mReason').innerText(), 'Consultation concern');
                assert.equal(await page.locator('#mReason').evaluate(value => value.tagName), 'STRONG');
                assert.equal(await page.locator('[data-copy-target="mReason"]').count(), 0);
                assert.equal(await page.locator('[data-copy-target="mAppointmentId"]').count(), 1);
                assert.equal(await page.locator('[data-copy-target="mEmail"]').count(), 1);
                const reasonStyle = await page.locator('#mReason').evaluate(value => {
                    const row = value.closest('.appointment-consultation-row');
                    const referenceRow = document.querySelector('#mConsultationDetails .appointment-consultation-row');
                    const referenceValue = referenceRow.querySelector('strong');
                    const label = row.querySelector('span');
                    const referenceLabel = referenceRow.querySelector('span');
                    const properties = ['color', 'fontSize', 'fontWeight'];
                    return {
                        value: properties.map(property => getComputedStyle(value)[property]),
                        referenceValue: properties.map(property => getComputedStyle(referenceValue)[property]),
                        label: properties.map(property => getComputedStyle(label)[property]),
                        referenceLabel: properties.map(property => getComputedStyle(referenceLabel)[property]),
                        aligned: Math.abs(value.getBoundingClientRect().x - referenceValue.getBoundingClientRect().x) < 1,
                    };
                });
                assert.deepEqual(reasonStyle.value, reasonStyle.referenceValue);
                assert.deepEqual(reasonStyle.label, reasonStyle.referenceLabel);
                assert.equal(reasonStyle.aligned, true);
                assert.equal(await page.locator('#mClinicalFindings').innerText(), 'Consultation assessment only');
                assert.equal(await page.locator('#mRemarks').innerText(), 'Appointment remarks only');
                assert.equal(await page.locator('#mRemarksLabel').textContent(), 'Appointment Remarks');
                assert.match(await page.locator('#appointmentClinicalFindings').innerText(), /Remarks \/ Assessment/i);
                assert.equal(await page.locator('#consultationMedicinesGroup').isVisible(), true);
                assert.equal(await page.locator('#mConsultationMedicines .appointment-consultation-row').count(), 2);
                assert.match(await page.locator('#mConsultationMedicines').innerText(), /Saved medicine B - 1.5 mL/);
                assert.equal(await page.locator('#consultationSuppliesGroup').isVisible(), true);
                assert.equal(await page.locator('#consultationClearancesGroup').isVisible(), true);
                assert.equal(await page.locator('#consultationReferralsGroup').isVisible(), true);
                assert.match(await page.locator('#mConsultationClearances').innerText(), /Excused Letter/);
                assert.match(await page.locator('#mConsultationClearances').innerText(), /Schedule for check up/);
                assert.match(await page.locator('#mConsultationReferrals').innerText(), /Saved referral details/);
                assert.equal(await page.locator('#consultationVitalsGroup').isVisible(), true);
                assert.match(await page.locator('#mConsultationDetails').innerText(), /Saved clinician/);
                await page.locator('[data-appointment-close-info]').first().click();
            }
            await page.locator('#rowText').click();
            await page.locator('#mClinicalFindings').scrollIntoViewIfNeeded();
            await page.screenshot({animations: 'disabled', path: path.join(root, `storage/app/appointment-details-${theme}-${width}.png`)});
            await page.evaluate(() => {closeInfoModal(); document.querySelector('[data-appointment-row]').dataset.viewConsultation = '';});
            await page.locator('#rowText').click();
            assert.equal(await page.locator('#consultationMedicinesGroup').isVisible(), false);
            for (const section of ['Supplies', 'Clearances', 'Referrals']) {
                assert.equal(await page.locator(`#consultation${section}Group`).isVisible(), false);
                assert.equal(await page.locator(`#mConsultation${section}`).textContent(), '');
            }
            assert.equal(await page.locator('#mConsultationMedicines').innerText(), '');
            assert.equal(await page.locator('#mReason').innerText(), 'Booking concern');
            await page.evaluate(() => {
                closeInfoModal();
                const row = document.querySelector('[data-appointment-row]');
                row.dataset.viewConsultation = JSON.stringify({medicines: ['Must stay hidden'], showVitals: true, vitals: [{label: 'Hidden', value: 'Hidden'}]});
                row.dataset.viewStatus = 'Pending';
            });
            await page.locator('#rowText').click();
            assert.equal(await page.locator('#consultationMedicinesGroup').isVisible(), false);
            assert.equal(await page.locator('#appointmentClinicalFindings').isVisible(), false);
            // A new completed document-service entry may have only the optional sections.
            await page.evaluate(payload => {
                closeInfoModal();
                const row = document.querySelector('[data-appointment-row]');
                row.dataset.viewStatus = 'Completed';
                row.dataset.viewService = 'Clinic Document Services';
                row.dataset.viewConsultation = JSON.stringify({clearances: payload.clearances, referrals: payload.referrals, supplies: payload.supplies});
            }, payload);
            await page.locator('#rowText').click();
            for (const section of ['Clearances', 'Referrals', 'Supplies']) assert.equal(await page.locator(`#consultation${section}Group`).isVisible(), true);
            assert.equal(await page.locator('#consultationVitalsGroup').isVisible(), false);
            await page.evaluate(() => {
                closeInfoModal();
                document.querySelector('[data-appointment-row]').dataset.viewConsultation = JSON.stringify({
                    clearances: [{label: 'Type', value: '  '}], referrals: [{label: '', value: ' ' }], supplies: ['  '],
                });
            });
            await page.locator('#rowText').click();
            for (const section of ['Clearances', 'Referrals', 'Supplies']) assert.equal(await page.locator(`#consultation${section}Group`).isVisible(), false);
            assert.deepEqual(errors, []);
            assert.deepEqual(await page.evaluate(() => window.violations), []);
            await page.close();
        }
    } finally {
        await browser.close();
    }
});
