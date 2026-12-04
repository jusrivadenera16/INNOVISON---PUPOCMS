(() => {
    'use strict';
    const quotes = value => String(value ?? '').trim().replace(/[’′]/g, "'").replace(/[“”″]/g, '"');
    const parse = value => {
        const raw = quotes(value);
        const match = raw.match(/^(\d+)\s*(?:'|ft|feet)\s*(\d{1,2})?\s*(?:"|in|inch|inches)?\s*$/i);
        if (match) {
            const inches = Number(match[2] || 0);
            return inches <= 11 ? Number(match[1]) + inches / 12 : null;
        }
        return /^\d+(?:\.\d+)?(?:\s*ft)?$/i.test(raw) ? Number(raw.replace(/\s*ft$/i, '')) : null;
    };
    const format = value => {
        const feet = parse(value);
        if (feet === null || feet < 1 || feet > 10) return quotes(value);
        const inches = Math.round(feet * 12);
        return Math.floor(inches / 12) + "'" + inches % 12;
    };
    const validate = field => {
        const feet = parse(field.value);
        const max = Number(field.dataset.heightMax || 10);
        const valid = field.value.trim() === '' || (feet !== null && feet >= 1 && feet <= max);
        field.setCustomValidity(valid ? '' : `Use feet and inches, e.g. 5'5. Inches must be 0-11; height must be 1'0 to ${max}'0.`);
    };
    const stored = field => { field.value = format(field.value); validate(field); };
    window.ClinicHeight = {parse, format, validate};

    // Capture before the form's own validation/BMI and draft listeners run.
    document.addEventListener('input', event => {
        const field = event.target;
        if (!field.matches?.('[data-height-feet]') || event.isComposing) return;
        if (!event.inputType) { stored(field); return; }
        const before = field.value;
        const position = field.selectionStart;
        let next = quotes(before).replace('.', "'").replace(/'{2,}/g, "'");
        if (!String(event.inputType).startsWith('delete')) {
            if (/^\d$/.test(next)) next += "'";
            else if (/^\d{2,3}$/.test(next)) next = next[0] + "'" + next.slice(1);
        }
        if (next !== before) {
            field.value = next;
            const cursor = Math.max(0, (position ?? next.length) + next.length - before.length);
            field.setSelectionRange(cursor, cursor);
        }
        validate(field);
    }, true);
    document.addEventListener('change', event => { if (event.target.matches?.('[data-height-feet]')) stored(event.target); }, true);
    document.addEventListener('blur', event => { if (event.target.matches?.('[data-height-feet]')) stored(event.target); }, true);
    const initialize = () => document.querySelectorAll('[data-height-feet]').forEach(stored);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
    else initialize();
})();
