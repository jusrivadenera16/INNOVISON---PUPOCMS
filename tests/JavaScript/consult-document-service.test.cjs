const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

test('document service disables hidden clinical controls and restores them on service change', () => {
    const source = fs.readFileSync(path.join(__dirname, '../../resources/views/admin/consult-form.blade.php'), 'utf8');
    const start = source.indexOf('        const syncDocumentServiceFields = function () {');
    const end = source.indexOf('        consultationServiceSelect?.addEventListener', start);
    assert.ok(start >= 0 && end > start);

    const condition = { disabled: false, required: true, dataset: {} };
    const previouslyDisabled = { disabled: true, dataset: {} };
    let hidden = false;
    let covidSyncs = 0;
    let referralSyncs = 0;
    let supplySyncs = 0;
    const context = {
        consultationServiceSelect: { value: 'Clinic Document Services' },
        documentServiceHideFields: [{
            classList: { toggle: (_name, value) => { hidden = value; } },
            querySelectorAll: () => [condition, previouslyDisabled],
        }],
        document: { getElementById: () => condition },
        syncCovidPositiveDate: () => { covidSyncs++; },
        syncReferralDetails: () => { referralSyncs++; },
        syncSupplyPanel: () => { supplySyncs++; },
    };

    vm.runInNewContext(source.slice(start, end) + '\nthis.sync = syncDocumentServiceFields;', context);
    context.sync();
    assert.equal(hidden, true);
    assert.equal(condition.disabled, true);
    assert.equal(condition.required, false);
    assert.equal(previouslyDisabled.disabled, true);

    context.consultationServiceSelect.value = 'General Consultation';
    context.sync();
    assert.equal(hidden, false);
    assert.equal(condition.disabled, false);
    assert.equal(condition.required, true);
    assert.equal(previouslyDisabled.disabled, true);
    assert.equal(covidSyncs, 1);
    assert.equal(referralSyncs, 1);
    assert.equal(supplySyncs, 2);
});
