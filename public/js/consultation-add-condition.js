(() => {
    'use strict';
    const modal = document.getElementById('consultationConditionModal');
    const select = document.getElementById('consultCondition');
    const template = document.getElementById('consultationAddConditionButtonTemplate');
    const shell = select?.closest('.clinic-select-shell');
    const menu = shell?.querySelector('.clinic-select-menu');
    const search = menu?.querySelector('.clinic-select-search');
    if (!modal || !template || !search) return;

    const row = document.createElement('div');
    row.className = 'consultation-condition-search-row';
    search.before(row);
    row.append(search, template.content.cloneNode(true));
    const trigger = row.querySelector('#consultAddConditionButton');
    const form = modal.querySelector('form');
    const category = document.getElementById('consultationConditionCategorySelect');
    const name = document.getElementById('consultationConditionName');
    const error = document.getElementById('consultationConditionError');
    const save = document.getElementById('consultationConditionSave');
    let saving = false;
    const showError = message => { error.textContent = message; error.hidden = !message; };
    const closeMenus = () => {
        document.querySelectorAll('.clinic-select-shell.is-open').forEach(node => {
            node.classList.remove('is-open');
            const display = node.querySelector('.clinic-select-display');
            display?.classList.remove('is-open');
            display?.setAttribute('aria-expanded', 'false');
        });
    };
    const close = () => {
        if (saving) return;
        closeMenus();
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        modal.classList.remove('is-open');
        form.reset();
        category.dispatchEvent(new Event('change', {bubbles: true}));
        showError('');
        // The add button belongs to a now-closed dropdown; return to its visible trigger.
        shell.querySelector('.clinic-select-display')?.focus();
    };
    trigger.addEventListener('click', event => {
        event.stopPropagation();
        closeMenus();
        showError('');
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        modal.classList.add('is-open');
        modal.querySelector('.clinic-select-display')?.focus();
    });
    modal.addEventListener('click', event => {
        if (event.target === modal || event.target.closest('[data-close-consultation-condition]')) close();
    });
    category.addEventListener('change', () => {
        if (!modal.hidden) modal.querySelector('.clinic-select-display')?.focus();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !modal.hidden && !event.defaultPrevented) close();
    });
    modal.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            // Let the enhanced category close its own list before closing the dialog.
            if (modal.querySelector('.clinic-select-shell.is-open')) return;
            event.preventDefault();
            close();
        }
        if (event.key === 'Tab') {
            const focusable = [...modal.querySelectorAll('button:not(:disabled), input:not(:disabled), [tabindex="0"]')]
                .filter(node => node.getClientRects().length && node.tabIndex >= 0);
            const first = focusable[0], last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
        }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        name.value = name.value.trim();
        if (!form.reportValidity()) return;
        saving = true;
        save.disabled = true;
        save.textContent = 'Saving...';
        showError('');
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value, 'X-Requested-With': 'XMLHttpRequest'},
                body: JSON.stringify({name: name.value, category_id: category.value}),
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(payload.errors || {}).flat()[0] || payload.message || 'The condition could not be added.');
            const condition = payload.condition;
            if (!condition?.id || !condition.name) throw new Error('The saved condition could not be loaded. Refresh the condition list before retrying.');
            let option = [...select.options].find(node => node.value === String(condition.id));
            if (!option) {
                option = new Option(condition.name, String(condition.id));
                const following = [...select.options].find(node => node.value && node.textContent.trim().localeCompare(condition.name, undefined, {sensitivity: 'base'}) > 0);
                select.insertBefore(option, following || null);
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'clinic-select-option';
                button.dataset.value = String(condition.id);
                button.textContent = condition.name;
                button.addEventListener('click', () => {
                    select.value = String(condition.id);
                    select.dispatchEvent(new Event('change', {bubbles: true}));
                    closeMenus();
                    shell.querySelector('.clinic-select-display')?.focus();
                });
                const next = following ? [...menu.querySelectorAll('.clinic-select-option')].find(node => node.dataset.value === following.value) : null;
                menu.insertBefore(button, next || null);
            }
            search.value = '';
            search.dispatchEvent(new Event('input', {bubbles: true}));
            select.value = String(condition.id);
            select.dispatchEvent(new Event('change', {bubbles: true}));
            saving = false;
            close();
        } catch (failure) {
            showError(failure.message || 'The condition could not be added.');
        } finally {
            saving = false;
            save.disabled = false;
            save.textContent = 'Save Condition';
        }
    });
})();
