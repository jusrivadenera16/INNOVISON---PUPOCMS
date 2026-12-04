(() => {
    'use strict';
    const fields = document.getElementById('employeeLatestTravelFields');
    if (!fields) return;
    const radios = document.querySelectorAll('input[name="traveled_abroad"]');
    const country = fields.querySelector('#latest_travel_destination');
    const countryWrap = fields.querySelector('#latestTravelCountrySelect');
    const display = countryWrap.querySelector('.clinic-select-display');
    const search = countryWrap.querySelector('.location-select-search');
    const options = Array.from(countryWrap.querySelectorAll('.clinic-select-option'));
    const otherFields = fields.querySelector('#latestTravelOtherFields');
    const other = fields.querySelector('#latest_travel_other_country');
    const close = () => {
        countryWrap.classList.remove('is-open');
        display.classList.remove('is-open');
        display.setAttribute('aria-expanded', 'false');
        search.value = '';
        filter();
    };
    const filter = () => {
        const query = search.value.trim().toLocaleLowerCase();
        let matches = 0;
        options.forEach(option => {
            const isOther = option.dataset.selectValue === '__other__';
            option.hidden = !isOther && !option.textContent.toLocaleLowerCase().includes(query);
            if (!isOther && !option.hidden) matches++;
        });
        countryWrap.querySelector('.location-select-empty').hidden = matches > 0;
    };
    const sync = () => {
        const yes = document.querySelector('input[name="traveled_abroad"]:checked')?.value === '1';
        fields.hidden = !yes;
        [fields.querySelector('#latest_travel_date'), country].forEach(input => {
            input.disabled = !yes;
            input.required = yes;
            if (!yes) input.setCustomValidity('');
        });
        display.disabled = search.disabled = !yes;
        const needsOther = yes && country.value === '__other__';
        otherFields.hidden = !needsOther;
        other.disabled = !needsOther;
        other.required = needsOther;
        if (!needsOther) other.setCustomValidity('');
        options.forEach(option => option.setAttribute('aria-selected', String(option.dataset.selectValue === country.value)));
        if (!yes) close();
    };
    search.addEventListener('input', filter);
    display.addEventListener('click', () => {
        // The shared clinic-select handler opens the menu; focus after it finishes.
        queueMicrotask(() => { if (countryWrap.classList.contains('is-open')) search.focus(); });
    });
    countryWrap.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault(); close(); display.focus();
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key) && countryWrap.classList.contains('is-open')) {
            event.preventDefault();
            const visible = options.filter(option => !option.hidden);
            const index = visible.indexOf(document.activeElement);
            const next = event.key === 'ArrowDown' ? (index + 1) % visible.length : (index <= 0 ? visible.length - 1 : index - 1);
            visible[next]?.focus();
        } else if (event.key === 'Enter' && event.target === search) {
            event.preventDefault();
            options.find(option => !option.hidden)?.click();
        }
    });
    options.forEach(option => option.addEventListener('click', () => {
        queueMicrotask(() => { if (country.value === '__other__') other.focus(); else display.focus(); });
    }));
    country.addEventListener('change', sync);
    radios.forEach(radio => radio.addEventListener('change', sync));
    fields.closest('form')?.addEventListener('reset', () => queueMicrotask(() => {
        close();
        country.dispatchEvent(new Event('change', {bubbles: true}));
    }));
    sync();
})();
