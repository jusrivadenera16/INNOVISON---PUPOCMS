(() => {
    'use strict';
    const wrap = document.getElementById('employeeDisabilityTypeWrap');
    if (!wrap) return;
    const select = wrap.querySelector('#disability_type');
    const dropdown = wrap.querySelector('#employeeDisabilitySelect');
    const display = dropdown.querySelector('.clinic-select-display');
    const options = Array.from(dropdown.querySelectorAll('.clinic-select-option'));
    const otherFields = wrap.querySelector('#employeeDisabilityOtherFields');
    const other = wrap.querySelector('#disability_type_other');
    const radios = document.querySelectorAll('input[name="has_disability"]');
    const close = () => {
        dropdown.classList.remove('is-open');
        display.classList.remove('is-open');
        display.setAttribute('aria-expanded', 'false');
    };
    const sync = () => {
        const yes = document.querySelector('input[name="has_disability"]:checked')?.value === '1';
        wrap.classList.toggle('is-hidden', !yes);
        document.getElementById('employeePwdRequirementCard')?.classList.toggle('is-hidden', !yes);
        select.disabled = display.disabled = !yes;
        select.required = yes;
        const needsOther = yes && select.value === '__other__';
        otherFields.hidden = !needsOther;
        other.disabled = !needsOther;
        other.required = needsOther;
        if (!needsOther) other.setCustomValidity('');
        if (!yes) { select.setCustomValidity(''); close(); }
        options.forEach(option => option.setAttribute('aria-selected', String(option.dataset.selectValue === select.value)));
    };
    select.addEventListener('change', sync);
    radios.forEach(radio => radio.addEventListener('change', sync));
    dropdown.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault(); close(); display.focus();
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && dropdown.classList.contains('is-open')) {
            event.preventDefault();
            const index = options.indexOf(document.activeElement);
            const next = event.key === 'ArrowDown' ? (index + 1) % options.length : (index <= 0 ? options.length - 1 : index - 1);
            options[next]?.focus();
        }
    });
    options.forEach(option => option.addEventListener('click', () => {
        queueMicrotask(() => { if (select.value === '__other__') other.focus(); else display.focus(); });
    }));
    wrap.closest('form')?.addEventListener('reset', () => queueMicrotask(() => {
        close(); select.dispatchEvent(new Event('change', {bubbles: true}));
    }));
    sync();
})();
