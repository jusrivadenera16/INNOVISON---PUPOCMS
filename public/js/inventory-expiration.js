(function () {
    'use strict';
    window.InventoryExpirationPicker = {
        create(root) {
            if (!root) return null;
            const value = root.querySelector('#iExpDate');
            const precision = root.querySelector('#iExpPrecision');
            const month = root.querySelector('#iExpMonth');
            const year = root.querySelector('#iExpYear');
            const exact = root.querySelector('#iExpExact');
            const help = root.querySelector('#iExpHelp');
            const buttons = [...root.querySelectorAll('[data-expiration-mode]')];
            let supported = true;
            const messages = {
                month: 'Choose the month and year printed on the label. No day is required.',
                date: 'Choose the complete expiration date printed on the label.',
                not_indicated: 'No expiration date is printed. This does not mean the item never expires.',
            };
            function sync() {
                const mode = precision.value;
                buttons.forEach(button => {
                    button.setAttribute('aria-pressed', String(button.dataset.expirationMode === mode));
                    button.disabled = !supported;
                });
                root.querySelectorAll('[data-expiration-panel]').forEach(panel => {
                    panel.hidden = panel.dataset.expirationPanel !== mode;
                });
                for (const input of [month, year]) {
                    input.disabled = !supported || mode !== 'month';
                    input.required = supported && mode === 'month';
                }
                exact.disabled = !supported || mode !== 'date';
                exact.required = supported && mode === 'date';
                value.disabled = precision.disabled = !supported;
                value.value = !supported || mode === 'not_indicated' ? ''
                    : mode === 'date' ? exact.value
                    : month.value && year.value ? `${year.value}-${month.value}` : '';
                help.textContent = messages[mode];
            }
            buttons.forEach(button => button.addEventListener('click', () => {
                precision.value = button.dataset.expirationMode;
                sync();
            }));
            [month, year, exact].forEach(input => input.addEventListener('input', sync));
            month.addEventListener('change', sync);
            const picker = {
                set(date = '', mode = null) {
                    // Legacy dates are kept complete: never truncate their day on Edit.
                    precision.value = mode || (date ? 'date' : 'month');
                    month.value = date ? date.slice(5, 7) : '';
                    year.value = date ? date.slice(0, 4) : String(new Date().getFullYear());
                    exact.value = date.length === 10 && precision.value === 'date' ? date : '';
                    sync();
                },
                setSupported(next) { supported = next; sync(); },
            };
            picker.set('', 'month');
            return picker;
        },
    };
}());
