const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../public/js/review-medical-clearance.js'), 'utf8');
const selectSource = fs.readFileSync(path.join(__dirname, '../../public/js/category-bubble-select.js'), 'utf8');
function element() {
    const handlers = {};
    return { hidden: false, checked: false, disabled: false, required: false, value: '', textContent: '', children: [], dataset: {}, attrs: {},
        setAttribute(name, value) { this.attrs[name] = value; }, focus() { this.focused = true; },
        contains(target) { return target === this || this.children.includes(target); },
        addEventListener(name, handler) { handlers[name] = handler; }, emit(name, event = {}) { return handlers[name]?.(event); },
        replaceChildren() { this.children = []; }, append(child) { this.children.push(child); }, reportValidity() { return !this.required || !!this.value; },
    };
}
const info = { today: '2026-11-11', purposes: ['On the Job Training'], default_purpose: 'On the Job Training',
    identity: { name: 'Juan Dela Cruz', age: 22, sex: 'M', birth_date: '2004-01-15' } };
function harness(fetcher = () => ({ ok: true, json: async () => info }), loadSelect = true, preparationOnly = false) {
    const nodes = Object.fromEntries(['issue-choice', 'issue-yes', 'issue-no', 'purpose-fields', 'purpose', 'purpose-trigger', 'purpose-menu', 'other', 'other-label', 'status', 'document'].map(key => [key, element()]));
    nodes['issue-yes'].value = '1'; nodes['issue-no'].value = '0';
    nodes['purpose-trigger'].querySelector = () => nodes.purposeValue;
    nodes.purposeValue = element();
    nodes['purpose-trigger'].hidden = true;
    nodes['purpose-menu'].hidden = true;
    const root = element(); root.dataset = { optionsBase: '/admin/medical-clearances', prepareOnly: preparationOnly ? '1' : '0' };
    root.querySelector = selector => selector === '[name="issue_medical_clearance"]:checked'
        ? (nodes['issue-yes'].checked ? nodes['issue-yes'] : nodes['issue-no'].checked ? nodes['issue-no'] : null)
        : nodes[selector.slice('[data-review-clearance-'.length, -1)];
    const document = element(); let decision = 'approve';
    document.querySelector = selector => selector === '[data-review-clearance]' ? root : { value: decision };
    document.createElement = () => element();
    const calls = [], window = {};
    const loadSelectHelper = () => vm.runInNewContext(selectSource, { window, document });
    if (loadSelect) loadSelectHelper();
    vm.runInNewContext(source, { window, document, crypto: { randomUUID: () => 'review-key' },
        fetch: async (...args) => { calls.push(args); return fetcher(...args); } });
    return { root, nodes, document, calls, loadSelectHelper, api: window.ReviewMedicalClearance,
        chooseIssue(yes) { nodes['issue-yes'].checked = yes; nodes['issue-no'].checked = !yes; (yes ? nodes['issue-yes'] : nodes['issue-no']).emit('change'); },
        setDecision(value) { decision = value; document.emit('change', { target: { name: 'applicant_clearance_decision' } }); } };
}

test('a delayed dropdown helper recovers the custom purpose UI instead of staying native', async () => {
    const h = harness(undefined, false);
    await h.api.configure('employee', 1, true);
    h.chooseIssue(true);
    assert.equal(h.nodes.purpose.hidden, false);
    assert.equal(h.nodes['purpose-trigger'].hidden, true);
    h.loadSelectHelper();
    await h.api.configure('employee', 1, true);
    h.chooseIssue(true);
    assert.equal(h.nodes.purpose.hidden, true);
    assert.equal(h.nodes['purpose-trigger'].hidden, false);
    assert.equal(h.nodes.purposeValue.textContent, 'Select a purpose');
    h.nodes['purpose-trigger'].emit('click');
    assert.equal(h.nodes['purpose-menu'].hidden, false);
    h.nodes['purpose-menu'].children.find(option => option.dataset.value === 'On the Job Training').emit('click');
    assert.equal(h.api.collect(true).medical_clearance.purpose, 'On the Job Training');
    assert.equal(h.nodes['purpose-menu'].hidden, true);
});

test('preparers can resume a pending certificate draft but never select issuance or collect approval', async () => {
    const data = {...info, preparation_only: true, submission_id: 42, requested_purpose_value: 'mapping:12',
        draft_url: '/admin/walkin/medical-certificate-preparations/student/7/draft',
        purpose_options: [{value: 'mapping:12', label: 'On the Job Training'}]};
    const h = harness(() => ({ok: true, json: async () => data}), true, true);
    await h.api.configure('student', 7, true, {certificate_preparation_submission_id: 42, purpose: 'Forged', issue_medical_clearance: true});
    assert.equal(h.api.preparationContext().submission_id, 42);
    assert.equal(h.nodes['issue-choice'].hidden, true);
    assert.equal(h.nodes.purpose.disabled, true);
    assert.equal(h.nodes.purpose.value, 'mapping:12');
    assert.equal(h.api.exportDraft().purpose, 'mapping:12');
    assert.equal(h.api.exportDraft().issue_medical_clearance, null);
    h.chooseIssue(true);
    assert.deepEqual(JSON.parse(JSON.stringify(h.api.collect(true))), {issue_medical_clearance: false});
    h.api.reset(); assert.equal(h.api.preparationContext(), null);
    h.api.configureApproved(data, 'On the Job Training'); assert.equal(h.root.hidden, true);
});

test('failed preparation lookup cannot leave a previous patient draft save context active', async () => {
    let ok = true;
    const h = harness(() => ({ok, json: async () => ok ? {...info, submission_id: 42, draft_url: '/draft'} : {message: 'No certificate request'}}), true, true);
    await h.api.configure('employee', 7, true);
    assert.equal(h.api.preparationContext().submission_id, 42);
    ok = false; await h.api.configure('employee', 8, true);
    assert.equal(h.api.preparationContext(), null);
});

test('ordinary student forms do not open the certificate-only preparation section', async () => {
    const h = harness(undefined, true, true);
    await h.api.configure('student', 7, true, null, false);
    assert.equal(h.root.hidden, true);
    assert.equal(h.calls.length, 0);
    assert.equal(h.api.preparationContext(), null);
});

test('the purpose component supplies its own versioned stylesheet and dropdown scripts', () => {
    const partial = fs.readFileSync(path.join(__dirname, '../../resources/views/admin/partials/review-medical-clearance.blade.php'), 'utf8');
    const dependency = fs.readFileSync(path.join(__dirname, '../../resources/views/admin/partials/category-bubble-select-assets.blade.php'), 'utf8');
    for (const asset of ['css/medical-clearance.css', 'js/review-medical-clearance.js']) {
        assert.ok(partial.includes(`filemtime(public_path('${asset}'))`));
    }
    assert.ok(dependency.includes("filemtime(public_path('js/category-bubble-select.js'))"));
    assert.ok(partial.includes("@once('medical-clearance-styles')"));
    assert.match(partial, /data-review-clearance-issue-yes><span>Yes<\/span>/);
    assert.match(partial, /data-review-clearance-issue-no><span>No<\/span>/);
});
test('purpose is required for pending student and employee approval only', async () => {
    const h=harness();
    for(const type of ['applicant','dependent','guest']) {await h.api.configure(type,1,true); assert.equal(h.root.hidden,true);}
    await h.api.configure('student',1,false); assert.equal(h.calls.length,0);
    await h.api.configure('student',1,true); assert.equal(h.nodes.purpose.required,false);
    assert.equal(h.nodes['purpose-fields'].hidden,true);
    h.chooseIssue(true); assert.equal(h.nodes.purpose.required,true);
    assert.equal(h.nodes.purpose.value,'');
    assert.equal(h.nodes.purposeValue.textContent,'Select a purpose');
    assert.throws(()=>h.api.collect(true),/required/);
    h.nodes.purpose.value='On the Job Training';
    const input=h.api.collect(true);
    assert.equal(input.issue_medical_clearance,true);
    assert.equal(input.medical_clearance.purpose,'On the Job Training');
    assert.equal(input.medical_clearance.issued_on,undefined);
    assert.equal(input.medical_clearance.name,undefined);
    assert.doesNotMatch(source,/node\('enable'\)|node\('patient'\)|node\('date'\)/);
});
test('No skips purpose selection and certificate issuance; a choice is required for approval', async () => {
    const h = harness();
    await h.api.configure('employee', 1, true);
    assert.throws(() => h.api.collect(true), /Choose Yes or No/);
    h.chooseIssue(false);
    assert.equal(h.nodes['purpose-fields'].hidden, true);
    assert.equal(h.nodes.purpose.disabled, true);
    assert.deepEqual(JSON.parse(JSON.stringify(h.api.collect(true))), { issue_medical_clearance: false });
    assert.equal(h.api.exportDraft().issue_medical_clearance, false);
    assert.equal(h.api.exportDraft().purpose, '');
});
test('empty purpose blocks approval; Pending never issues', async () => {
    const h=harness(); await h.api.configure('employee',1,true); h.chooseIssue(true);
    h.nodes.purpose.value=''; assert.throws(()=>h.api.collect(true),/required/);
    h.setDecision('pending'); assert.equal(h.api.collect(false).issue_medical_clearance,false);
    assert.equal(h.nodes.purpose.disabled,true);
    h.setDecision('approve'); h.nodes.purpose.value='__other__'; h.nodes.purpose.emit('change');
    assert.throws(()=>h.api.collect(true),/required/); h.nodes.other.value='Return to Work';
    assert.equal(h.api.collect(true).medical_clearance.other_purpose,'Return to Work');
});
test('another clearance reuses the same purpose section and retry key without a pending-form GET', () => {
    const h=harness(); h.api.configureApproved(info,'On the Job Training');
    assert.equal(h.calls.length,0); assert.equal(h.nodes.purpose.value,'');
    assert.throws(()=>h.api.collect(true),/required/);
    h.nodes.purpose.value='On the Job Training';
    assert.equal(h.api.collect(true).medical_clearance.request_key,h.api.collect(true).medical_clearance.request_key);
});
test('changing records ignores stale option responses', async () => {
    let finish; const h=harness(()=>new Promise(resolve=>{finish=resolve;}));
    const loading=h.api.configure('student',1,true); h.api.reset();
    finish({ok:true,json:async()=>info}); await loading;
    assert.equal(h.root.hidden,true); assert.equal(h.api.collect(true).issue_medical_clearance,false);
});

test('custom purpose menu selects Others, enforces details and disables for Pending', async () => {
    const h = harness(); await h.api.configure('student', 1, true);
    h.chooseIssue(true);
    assert.equal(h.nodes.purpose.hidden, true);
    assert.equal(h.nodes['purpose-trigger'].hidden, false);
    assert.equal(h.nodes.purposeValue.textContent, 'Select a purpose');
    h.nodes['purpose-trigger'].emit('click');
    assert.equal(h.nodes['purpose-menu'].hidden, false);
    h.nodes['purpose-menu'].children.find(button => button.dataset.value === '__other__').emit('click');
    assert.equal(h.nodes.purpose.value, '__other__');
    assert.equal(h.nodes['other-label'].hidden, false);
    assert.equal(h.nodes.other.required, true);
    assert.equal(h.nodes['purpose-menu'].hidden, true);
    assert.throws(() => h.api.collect(true), /required/);
    h.nodes.other.value = 'School requirements';
    assert.equal(h.api.collect(true).medical_clearance.other_purpose, 'School requirements');
    h.setDecision('pending');
    assert.equal(h.nodes['purpose-trigger'].disabled, true);
    h.setDecision('approve');
    assert.equal(h.nodes['purpose-trigger'].disabled, false);
    h.nodes['purpose-menu'].children.find(button => button.dataset.value === '').emit('click');
    assert.throws(() => h.api.collect(true), /required/);
    assert.equal(h.nodes['purpose-trigger'].focused, true);
    h.nodes['purpose-trigger'].emit('click'); h.api.reset();
    assert.equal(h.nodes['purpose-menu'].hidden, true);
});

test('configured purpose IDs are displayed by label and submitted without reverting to form category', () => {
    const h = harness();
    h.api.configureApproved({ ...info, allow_other: false, purpose_options: [
        { value: 'mapping:12', label: 'On the Job Training' },
        { value: 'mapping:13', label: 'Practice Teaching / Internship' },
    ] }, 'On the Job Training');
    assert.equal(h.nodes.purpose.value, '');
    assert.equal(h.nodes.purposeValue.textContent, 'Select a purpose');
    assert.equal(h.nodes['purpose-menu'].children.some(button => button.dataset.value === '__other__'), false);
    h.nodes['purpose-menu'].children.find(button => button.dataset.value === 'mapping:13').emit('click');
    assert.equal(h.nodes.purposeValue.textContent, 'Practice Teaching / Internship');
    assert.equal(h.api.collect(true).medical_clearance.purpose, 'mapping:13');
});

test('missing configuration gives an actionable message and still blocks approval', () => {
    const h = harness();
    h.api.configureApproved({ ...info, purposes: [], purpose_options: [], allow_other: false }, '');
    assert.match(h.nodes.status.textContent, /Medical Configuration/);
    assert.throws(() => h.api.collect(true), /required/);
});

test('draft restores configured purpose, custom text and request identity without issuing', () => {
    const h = harness();
    const key = 'a0a0a0a0-1234-4321-8123-123456789abc';
    h.api.configureApproved({...info, purpose_options:[{value:'mapping:12',label:'On the Job Training'}]}, 'On the Job Training',
        {request_key:key,purpose:'__other__',other_purpose:'School requirements'});
    assert.equal(h.nodes.purpose.value,'__other__');
    assert.equal(h.nodes.other.value,'School requirements');
    assert.equal(h.api.exportDraft().request_key,key);
    assert.equal(h.api.collect(true).medical_clearance.request_key,key);
    assert.equal(h.calls.length,0);
    h.api.restoreDraft({request_key:key,purpose:'mapping:deleted'});
    assert.equal(h.nodes.purpose.value,'');
    assert.throws(()=>h.api.collect(true),/required/);
});

test('fresh student and employee reviews start blank but resume a saved purpose explicitly', async () => {
    const data = {...info,purpose_options:[{value:'mapping:12',label:'On the Job Training'}]};
    const h = harness(()=>({ok:true,json:async()=>data}));
    for (const type of ['student','employee']) {
        await h.api.configure(type,1,true);
        assert.equal(h.nodes.purpose.value,'');
        assert.equal(h.nodes.purposeValue.textContent,'Select a purpose');
        assert.throws(()=>h.api.collect(true),/Choose Yes or No/);
        h.chooseIssue(true);
        await h.api.configure(type,1,true,{purpose:'mapping:12'});
        h.chooseIssue(true);
        assert.equal(h.nodes.purpose.value,'mapping:12');
        assert.equal(h.nodes.purposeValue.textContent,'On the Job Training');
        assert.equal(h.api.collect(true).medical_clearance.purpose,'mapping:12');
        await h.api.configure(type,2,true);
        assert.equal(h.nodes.purpose.value,'');
    }
});

test('a saved certificate request restores its selected type after refresh without a session preference',async()=>{
    const data={...info,requested_purpose_value:'mapping:13',purpose_options:[
        {value:'mapping:12',label:'On the Job Training'},{value:'mapping:13',label:'Practice Teaching'},
    ]};
    const h=harness(()=>({ok:true,json:async()=>data}));
    await h.api.configure('student',7,true); h.chooseIssue(true);
    assert.equal(h.nodes.purpose.value,'mapping:13');
    assert.equal(h.nodes.purposeValue.textContent,'Practice Teaching');
    assert.equal(h.api.collect(true).medical_clearance.purpose,'mapping:13');
    data.requested_purpose_value='mapping:deleted';
    await h.api.configure('student',8,true);
    assert.equal(h.nodes.purpose.value,'');
});

test('a category default and a record-scoped Issue Another choice refresh the visible purpose label', async () => {
    const data = {...info, default_purpose_value: 'mapping:12', purpose_options: [
        {value: 'mapping:12', label: 'On the Job Training'}, {value: 'mapping:13', label: 'Practice Teaching'},
    ]};
    const h = harness(() => ({ok: true, json: async () => data}));
    await h.api.configure('student', 1, true);
    assert.equal(h.nodes.purpose.value, 'mapping:12');
    h.root.dataset.preferredClearance = JSON.stringify({type: 'student', profile_id: 1, purpose: 'mapping:13'});
    await h.api.configure('student', 1, true);
    assert.equal(h.nodes.purpose.value, 'mapping:13');
    assert.equal(h.nodes.purposeValue.textContent, 'Practice Teaching');
    await h.api.configure('student', 2, true);
    assert.equal(h.nodes.purpose.value, 'mapping:12');
    assert.equal(h.nodes.purposeValue.textContent, 'On the Job Training');
});
