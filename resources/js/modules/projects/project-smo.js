// Import once in the project details entrypoint. Delegation supports AJAX-loaded tabs.
import { initTomSelect } from '../../components/tom-select';
import { loadSmoCalendar, loadSmoPosts } from './project-smo-calendar';

const configurationForms = '#projectSmoConfigurationCreateForm, #projectSmoConfigurationEditForm';
// const extraForms = '#projectSmoExtraCreateForm, #projectSmoExtraEditForm, #projectSmoExtraCancelForm';
const extraForms = [
    '#projectSmoExtraCreateForm',
    '#projectSmoExtraEditForm',
    '#projectSmoExtraCancelForm',
    '#projectSmoConfigurationDeleteForm'
].join(', ');
const settingsForm = '#projectSmoSettingsForm';
const smoForms = `${configurationForms}, ${settingsForm}`;
const find = (node, selector) => node.querySelector(selector);
const all = (node, selector) => [...node.querySelectorAll(selector)];
const selected = (card, rule) => all(card, `[data-rule="${rule}"]:checked`).map(input => Number(input.value));
const toggle = (el, show) => el.classList.toggle('hidden', !show);

function groupFor(form, platformId) {
    return all(form, '[data-smo-platform-group]').find(group => group.dataset.platformId === String(platformId));
}

function buildGroup(form, platform, editing = false) {
    const template = find(form.closest('[data-smo-configurations]'), '[data-smo-group-template]');
    const group = template.content.firstElementChild.cloneNode(true);
    group.dataset.platformId = platform.value;
    group.dataset.masterActive = platform.dataset.masterActive;
    find(group, '[data-smo-group-name]').textContent = platform.dataset.name;
    toggle(find(group, '[data-smo-add-type]'), !editing);
    find(form, '[data-smo-platform-cards]').append(group);
    return group;
}

function buildCard(form, group, data = {}) {
    const template = find(form.closest('[data-smo-configurations]'), '[data-smo-card-template]');
    const card = template.content.firstElementChild.cloneNode(true);
    const key = Number(form.dataset.nextCardKey || 0);
    form.dataset.nextCardKey = String(key + 1);
    card.dataset.platformId = group.dataset.platformId;
    card.dataset.cardKey = String(key);
    const prefix = `configurations[${key}]`;
    all(card, '[data-field]').forEach(input => { input.name = `${prefix}[${input.dataset.field}]`; });
    all(card, '[data-rule]').forEach(input => {
        const rule = input.dataset.rule;
        input.name = `${prefix}[schedule_rules][${rule === 'last_day_default' ? 'last_day' : rule}]${['days','weekdays','occurrences'].includes(rule) ? '[]' : ''}`;
    });

    find(card, '[data-field="smo_platform_id"]').value = group.dataset.platformId;
    const type = find(card, '[data-field="smo_content_type_id"]');
    type.id = `${form.id}-content-type-${key}`;
    find(card, '[data-smo-type-label]').htmlFor = type.id;
    for (const option of all(type, 'option[data-master-active]')) {
        option.disabled = option.dataset.masterActive !== '1' && option.value !== String(data.content_type_id ?? '');
    }
    type.value = data.content_type_id ?? '';
    find(card, '[data-field="monthly_target"]').value = data.monthly_target ?? 8;
    find(card, '[data-field="schedule_type"]').value = data.schedule_type ?? 'fixed_dates';
    find(card, '[data-field="is_active"]').value = data.is_active === false ? '0' : '1';

    const rules = data.schedule_rules ?? {};
    for (const rule of ['days', 'weekdays', 'occurrences']) {
        const values = (rules[rule] ?? []).map(Number);
        all(card, `[data-rule="${rule}"]`).forEach(input => { input.checked = values.includes(Number(input.value)); });
    }
    find(card, '[data-rule="last_day"]').checked = [true, 1, '1'].includes(rules.last_day);
    if (form.id === 'projectSmoConfigurationEditForm') toggle(find(card, '[data-smo-remove]'), false);

    find(group, '[data-smo-type-cards]').append(card);
    return card;
}

function removeGroup(group) {
    all(group, 'select').forEach(select => select.tomselect?.destroy());
    group.remove();
}

function validate(form) {
    const cards = all(form, '[data-smo-card]');
    const groups = all(form, '[data-smo-platform-group]');
    const existing = JSON.parse(form.closest('[data-smo-configurations]').dataset.existingConfigurations || '[]');
    const seen = new Set();
    const totals = new Map();
    let valid = cards.length > 0 && cards.length <= 100;
    let total = 0;

    for (const card of cards) {
        const type = find(card, '[data-field="smo_content_type_id"]');
        const typeId = type.value;
        const key = card.dataset.platformId + ':' + typeId;
        const active = find(card, '[data-field="is_active"]').value === '1';
        const target = Number(find(card, '[data-field="monthly_target"]').value);
        const fixed = find(card, '[data-field="schedule_type"]').value === 'fixed_dates';
        const fixedSet = find(card, '[data-smo-fixed]');
        const weekdaySet = find(card, '[data-smo-weekdays]');
        toggle(fixedSet, fixed); fixedSet.disabled = !fixed;
        toggle(weekdaySet, !fixed); weekdaySet.disabled = fixed;
        const lastDay = find(card, '[data-rule="last_day"]').checked;
        find(card, '[data-rule="last_day_default"]').disabled = lastDay;
        const dates = selected(card, 'days');
        const count = fixed ? dates.length + Number(lastDay) : selected(card, 'weekdays').length * selected(card, 'occurrences').length;

        let problem = '';
        const targetValid = Number.isInteger(target) && target >= 1 && target <= 28;
        if (!typeId) problem = 'Select a content type.';
        else if (seen.has(key)) problem = 'This platform and content type are already selected.';
        else if (existing.some(row => String(row.id) !== (form.dataset.editId || '') &&
            String(row.platform_id) === card.dataset.platformId && String(row.content_type_id) === typeId)) {
            problem = 'This configuration already exists. Edit or reactivate it from the list instead.';
        } else if (active && (type.selectedOptions[0]?.dataset.masterActive !== '1' ||
            card.closest('[data-smo-platform-group]').dataset.masterActive !== '1')) {
            problem = 'Select active masters or deactivate the existing configuration.';
        } else if (!active && form.dataset.editId && typeId !== form.dataset.originalType) {
            problem = 'Keep the configuration active when changing its content type.';
        } else if (fixed && lastDay && dates.includes(28)) {
            problem = 'The 28th and last day overlap in non-leap-year February.';
        } else if (!targetValid) {
            problem = 'Enter a whole-number target from 1 to 28.';
        } else if (count !== target) {
            problem = `Select exactly ${target} posting days for this platform and content type.`;
        }

        if (typeId) seen.add(key);
        if (targetValid && active) {
            total += target;
            totals.set(card.dataset.platformId, (totals.get(card.dataset.platformId) || 0) + target);
        }
        valid = valid && !problem;
        find(card, '[data-smo-card-name]').textContent = type.selectedOptions[0]?.textContent.trim() || 'Content Schedule';
        find(card, '[data-smo-count]').textContent = `${count} / ${target || 0}`;
        const feedback = find(card, '[data-smo-feedback]');
        feedback.classList.toggle('bg-green-50', !problem);
        feedback.classList.toggle('text-green-700', !problem);
        feedback.classList.toggle('bg-amber-50', Boolean(problem));
        feedback.classList.toggle('text-amber-700', Boolean(problem));
        feedback.textContent = problem || 'Selected days match the monthly target.';
    }

    for (const group of groups) find(group, '[data-smo-group-total]').textContent = totals.get(group.dataset.platformId) || 0;
    toggle(find(form, '[data-smo-empty]'), cards.length === 0);
    find(form, '[data-smo-total]').textContent = total;
    const submit = find(form, 'button[type="submit"], input[type="submit"]');
    if (submit) submit.disabled = !valid || form.dataset.saving === 'true';
    return valid;
}

function selectSmoTab(root, tab) {
    for (const button of all(root, '[data-smo-subtab]')) {
        const active = button.dataset.smoSubtab === tab;
        button.setAttribute('aria-selected', String(active));
        button.classList.toggle('bg-success-300', active);
        button.classList.toggle('text-white', active);
        button.classList.toggle('text-bgray-600', !active);
        button.classList.toggle('dark:text-bgray-300', !active);
    }
    for (const panel of all(root, '[data-smo-subpanel]')) toggle(panel, panel.dataset.smoSubpanel === tab);
    if (tab === 'calendar') loadSmoCalendar(root);
    if (tab === 'posts') loadSmoPosts(root);
    if (tab === 'history') loadHistory(root);
}

async function saveSmo(form, tab, error) {
    if (form.dataset.saving === 'true') return;
    const root = form.closest('[data-project-smo]');
    const submit = find(form, 'button[type="submit"], input[type="submit"]');
    form.dataset.saving = 'true';
    if (submit) submit.disabled = true;
    error.textContent = ''; toggle(error, false);
    try {
        const response = await fetch(form.action, {
            method: 'POST', body: new FormData(form), credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const messages = Object.values(data.errors ?? {}).flat();
            throw new Error(messages.length ? messages.join('\n') : (data.message || `Unable to save (HTTP ${response.status}).`));
        }
        if (typeof data.html !== 'string') throw new Error('Unexpected response. Refresh the project and verify whether the changes were saved.');
        const template = document.createElement('template');
        template.innerHTML = data.html.trim();
        const replacement = find(template.content, '[data-project-smo]');
        if (!replacement) throw new Error('Unable to refresh the SMO tab. Refresh the project.');
        closeSmoModal(form);
        all(root, 'select').forEach(select => select.tomselect?.destroy());
        root.replaceWith(replacement);
        selectSmoTab(replacement, tab);
        // const notice = find(replacement, '[data-smo-notice]');
        // notice.textContent = data.message || 'Saved successfully.';
        // toggle(notice, true);

        await Alert.success(
            data.message || 'Saved successfully.'
        );

    } catch (e) {
        Alert.error(e.message || 'Something went wrong.');
    } finally {
        delete form.dataset.saving;
        if (form.isConnected) {
            if (form.matches(configurationForms)) validate(form);
            else if (submit) submit.disabled = false;
        }
    }
}


const modalByForm = {
    projectSmoExtraCreateForm: 'smo-extra-create-modal',
    projectSmoExtraEditForm: 'smo-extra-edit-modal',
    projectSmoExtraCancelForm: 'smo-extra-cancel-modal',
    projectSmoSettingsForm: 'edit-smo-settings-modal',
    projectSmoConfigurationCreateForm: 'create-smo-configuration-modal',
    projectSmoConfigurationEditForm: 'edit-smo-configuration-modal',
    projectSmoConfigurationDeleteForm: 'delete-smo-configuration-modal',
};

function setFormMethod(form, method) {
    form.method = 'POST';
    // Keep exactly one Laravel method override, even if the shared modal
    // already generated one or its opener inserted another.
    const fields = all(form, 'input[name="_method"]');
    if (method === 'POST') {
        fields.forEach(input => input.remove());
        return;
    }
    const input = fields.shift() || document.createElement('input');
    fields.forEach(extra => extra.remove());
    input.type = 'hidden';
    input.name = '_method';
    input.value = method;
    input.disabled = false;
    if (!input.isConnected) form.append(input);
}

function getModal(form) {
    return document.getElementById(modalByForm[form.id]);
}

// The common .modal-open handler normally opens the component.
// Fallback for a tab inserted through AJAX when the shared handler has not been rebound.
function ensureModalOpen(form) {
    const modal = getModal(form);
    if (!modal) return;
    if (modal.classList.contains('hidden')) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }
    initTomSelect(modal);
}

function closeSmoModal(form) {
    const modal = getModal(form);
    if (!modal) return;
    // Let the common component close handler run if present.
    const close = find(modal, '.modal-close, [data-modal-close], [data-close]');
    if (close) close.click();
    // Also handle AJAX-inserted markup if no common handler is bound.
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.classList.remove('overflow-hidden');
}

function openConfiguration(form, button) {
    const edit = form.id === 'projectSmoConfigurationEditForm';
    const data = edit ? JSON.parse(button.dataset.config) : {};
    all(form, '[data-smo-platform-group]').forEach(removeGroup);
    form.reset();
    form.dataset.nextCardKey = '0';
    form.dataset.editId = edit ? String(data.id) : '';
    form.dataset.originalType = edit ? String(data.content_type_id) : '';
    form.action = edit ? button.dataset.updateUrl : button.dataset.url;
    setFormMethod(form, edit ? 'PATCH' : 'POST');
    const error = find(form, '[data-smo-error]');
    error.textContent = '';
    toggle(error, false);
    find(form, '[data-smo-active]').checked = data.is_active !== false;
    for (const platform of all(form, '[data-smo-platform]')) {
        platform.checked = edit && String(data.platform_id) === platform.value;
        platform.disabled = edit || platform.dataset.masterActive !== '1';
        if (platform.checked) {
            const group = buildGroup(form, platform, true);
            buildCard(form, group, data);
        }
    }

    ensureModalOpen(form);
    if (edit && (!find(form, '[data-smo-card]') || !find(form, '[data-field="smo_content_type_id"]')?.value)) {
        error.textContent = 'The configured platform or content type is missing from the available options.';
        toggle(error, true);
    }
    validate(form);
}

function syncSettings(form) {
    const enabled = find(form, '[data-smo-enabled]').checked;
    find(form, '[data-smo-enabled-value]').value = enabled ? '1' : '0';
    find(form, '[data-smo-enabled-label]').textContent = enabled ? 'Enabled' : 'Disabled';
    find(form, '[data-smo-settings-users]').disabled = !enabled;
    all(form, '[data-smo-user-select]').forEach(select => {
        if (enabled) select.tomselect?.enable();
        else select.tomselect?.disable();
    });
}

function openSettings(form, button) {
    // Restore originally saved values on every open, including after Cancel.
    form.reset();
    form.action = button.dataset.url;
    setFormMethod(form, 'PUT');
    const error = find(form, '[data-smo-settings-error]');
    error.textContent = '';
    toggle(error, false);
    ensureModalOpen(form);
    for (const select of all(form, '[data-smo-user-select]')) {
        const values = (select.dataset.smoInitialUsers || '').split(',').filter(Boolean);
        if (select.tomselect) select.tomselect.setValue(values, true);
        else all(select, 'option').forEach(option => { option.selected = values.includes(option.value); });
    }
    syncSettings(form);
}

function refreshExtra(form) {

    if ([
        'projectSmoExtraCancelForm',
        'projectSmoConfigurationDeleteForm'
    ].includes(form.id)) {
        return true;
    }

    // Keep the remaining existing code unchanged.
    const scope = form.elements.namedItem('scope');
    const month = form.elements.namedItem('month');
    const entire = scope.value === 'entire';
    toggle(find(form,'[data-extra-month]'),!entire);
    month.required = !entire;
    if (entire) month.tomselect?.disable(); else month.tomselect?.enable();
    const days = all(form,'input[name="days[]"]:checked').map(el => Number(el.value));
    const lastDay = form.elements.namedItem('last_day').checked;
    const count = days.length + Number(lastDay);
    find(form,'[data-extra-day-count]').textContent = count + ' selected';
    const period = find(form,'[data-extra-period]').dataset;
    const firstMonth = entire ? period.start.slice(0,7) : month.value;
    const lastMonth = scope.value === 'month' ? firstMonth : period.end.slice(0,7);
    let total = 0;
    if (firstMonth && lastMonth) {
        let cursor = new Date(firstMonth + '-01T00:00:00Z');
        for (let i=0; i<120 && cursor.toISOString().slice(0,7) <= lastMonth; i++) {
            const year=cursor.getUTCFullYear(), m=cursor.getUTCMonth();
            const last=new Date(Date.UTC(year,m+1,0)).getUTCDate();
            for (const day of new Set(lastDay ? [...days,last] : days)) {
                const date=new Date(Date.UTC(year,m,day)).toISOString().slice(0,10);
                if (date >= period.start && date <= period.end) total++;
            }
            cursor = new Date(Date.UTC(year,m+1,1));
        }
    }
    find(form,'[data-extra-total]').textContent = total;
    return count === Number(form.elements.namedItem('monthly_target').value) && count>0 && !(lastDay && days.includes(28));
}

function openExtra(form, button) {
    all(form,'select').forEach(el => el.tomselect?.destroy());
    form.reset();
    form.action = button.dataset.url;
    setFormMethod(form,button.dataset.method || 'POST');
    const error = find(form,'[data-smo-extra-error]');
    error.textContent = ''; toggle(error,false);
    if (button.dataset.extra) {
        const data = JSON.parse(button.dataset.extra);
        for (const name of ['smo_platform_id','smo_content_type_id','monthly_target','scope','month','billing_type']) {
            form.elements.namedItem(name).value = data[name] ?? '';
        }
        all(form,'input[name="days[]"]').forEach(el => { el.checked = (data.days || []).map(Number).includes(Number(el.value)); });
        form.elements.namedItem('last_day').checked = !!data.last_day;
    }
    ensureModalOpen(form);
    refreshExtra(form);
}

// Independent History AJAX panel; no full project reload.
const historyRequests = new WeakMap();
async function loadHistory(root, opts = {}) {
    const host = find(root,'[data-smo-history-host]');
    if (!host?.isConnected) return;
    const previous = historyRequests.get(host);
    previous?.abort();
    const request = new AbortController();
    historyRequests.set(host,request);
    const panel = find(host,'[data-smo-history-content]');
    const form = find(host,'[data-smo-history-filters]');
    const type = opts.type || panel?.dataset.historyType || 'requirements';
    const url = new URL(host.dataset.historyUrl,window.location.href);
    url.searchParams.set('type',type);
    url.searchParams.set('page',String(opts.page || 1));
    if (form) for (const [name,value] of new FormData(form)) {
        if (value && (name !== 'post_reference' || type === 'status')) url.searchParams.set(name,value);
    }
    host.setAttribute('aria-busy','true');
    if (!panel) host.textContent = 'Loading history…';
    try {
        const response = await fetch(url,{signal:request.signal,credentials:'same-origin',headers:{Accept:'text/html','X-Requested-With':'XMLHttpRequest'},cache:'no-store'});
        if (!response.ok) throw new Error('Unable to load history.');
        const template = document.createElement('template');
        template.innerHTML = (await response.text()).trim();
        if (request.signal.aborted || !host.isConnected) return;
        const next = find(template.content,'[data-smo-history-content]');
        if (!next) throw new Error('Invalid history response.');
        all(host,'select').forEach(el => el.tomselect?.destroy());
        host.replaceChildren(next);
        initTomSelect(next);
    } catch (e) {
        if (e.name === 'AbortError' || request.signal.aborted) return;
        all(host,'select').forEach(el => el.tomselect?.destroy());
        host.textContent = e.message + ' Reopen History to retry.';
    } finally {
        if (historyRequests.get(host)===request) host.removeAttribute('aria-busy');
    }
}

// Use the existing modal-open/data-target pattern. Prepare fields after
// the shared click handler has finished setting up/resetting the component.
document.addEventListener('click', event => {
    const button = event.target.closest('[data-smo-settings-open], [data-smo-add], [data-smo-edit], [data-smo-extra-open]');
    if (!button || button.disabled) return;
    const modal = document.querySelector(button.dataset.target);
    const form = modal?.querySelector('form');
    if (!form || !form.matches(smoForms + ', ' + extraForms)) return;
    setTimeout(() => {
        if (!form.isConnected) return;
        if (form.matches(extraForms)) openExtra(form,button);
        else if (form.matches(settingsForm)) openSettings(form, button);
        else openConfiguration(form, button);
    }, 0);
}, true);

document.addEventListener('click', event => {
    const button = event.target.closest('button');
    const root = button?.closest('[data-project-smo]');
    if (!root) return;
    if (button.matches('[data-smo-subtab]')) selectSmoTab(root, button.dataset.smoSubtab);
    if (button.matches('[data-smo-go-calendar]')) selectSmoTab(root, 'calendar');
    if (button.matches('[data-smo-history-type]')) { event.preventDefault(); loadHistory(root,{type:button.dataset.smoHistoryType}); return; }
    if (button.matches('[data-smo-history-page]')) { event.preventDefault(); if (!button.disabled) loadHistory(root,{page:Number(button.dataset.smoHistoryPage)}); return; }
    if (!button.matches('[data-smo-remove], [data-smo-add-type]')) return;
    const form = button.closest(configurationForms);
    if (!form || form.id === 'projectSmoConfigurationEditForm') return;
    const group = button.closest('[data-smo-platform-group]');
    if (!group) return;
    if (button.matches('[data-smo-add-type]')) {
        if (all(form, '[data-smo-card]').length >= 100) {
            const error = find(form, '[data-smo-error]');
            error.textContent = 'A maximum of 100 configurations can be saved at a time.';
            toggle(error, true);
            return;
        }
        const card = buildCard(form, group);
        initTomSelect(card);
    } else {
        const card = button.closest('[data-smo-card]');
        if (!card) return;
        all(card, 'select').forEach(select => select.tomselect?.destroy());
        card.remove();
        if (!find(group, '[data-smo-card]')) {
            const platform = all(form, '[data-smo-platform]').find(input => input.value === group.dataset.platformId);
            if (platform) platform.checked = false;
            removeGroup(group);
        }
    }
    validate(form);
});

document.addEventListener('change', event => {
    const input = event.target;
    if (input.matches('[data-smo-enabled]')) {
        const form = input.closest(settingsForm);
        if (form) syncSettings(form);
        return;
    }
    const form = input.closest(configurationForms);
    if (!form) return;
    if (input.matches('[data-smo-platform]')) {
        const existing = groupFor(form, input.value);
        if (input.checked && !existing) {
            if (all(form, '[data-smo-card]').length >= 100) {
                input.checked = false;
                const error = find(form, '[data-smo-error]');
                error.textContent = 'A maximum of 100 configurations can be saved at a time.';
                toggle(error, true);
                validate(form);
                return;
            }
            const group = buildGroup(form, input);
            const card = buildCard(form, group);
            initTomSelect(card);
        }
        if (!input.checked && existing) removeGroup(existing);
    }
    if (input.matches('[data-smo-active]')) {
        all(form, '[data-field="is_active"]').forEach(field => { field.value = input.checked ? '1' : '0'; });
    }
    validate(form);
});
document.addEventListener('input', event => {
    const form = event.target.closest(configurationForms);
    if (form && event.target.matches('[data-field="monthly_target"]')) validate(form);
});

// The shared component supplies the form, csrf token, method and footer.
// Keep these three forms on the SMO-specific AJAX path, not the generic submission path.
document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.matches(smoForms)) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (form.matches(settingsForm)) {
        syncSettings(form);
        if (!form.reportValidity()) return;
        saveSmo(form, 'settings', find(form, '[data-smo-settings-error]'));
    } else if (validate(form) && form.reportValidity()) {
        saveSmo(form, 'configurations', find(form, '[data-smo-error]'));
    }
}, true);

document.addEventListener('change', event => {
    const form = event.target.closest(extraForms);
    if (form) refreshExtra(form);
});
document.addEventListener('input', event => {
    const form = event.target.closest(extraForms);
    if (form && event.target.name === 'monthly_target') refreshExtra(form);
});
document.addEventListener('submit', event => {
    const form = event.target;
    if (form.matches(extraForms)) {
        event.preventDefault(); event.stopImmediatePropagation();
        const error = find(form,'[data-smo-extra-error]');
        if (!refreshExtra(form)) {
            error.textContent = 'Select exactly the additional monthly target in posting days.';
            toggle(error,true); return;
        }
        if (form.reportValidity()) saveSmo(form,'configurations',error);
    } else if (form.matches('[data-smo-history-filters]')) {
        event.preventDefault(); event.stopImmediatePropagation();
        loadHistory(form.closest('[data-project-smo]'));
    }
},true);
