// Import once in project-detail.js after project-smo.js.
import { initTomSelect } from '../../components/tom-select';
import { initDatepicker } from '../../components/datepicker';

const hosts = new WeakMap();
const find = (root, selector) => root?.querySelector(selector);
const all = (root, selector) => [...(root?.querySelectorAll(selector) || [])];
const toggle = (el, show) => el?.classList.toggle('hidden', !show);
const hostOf = node => node?.closest('[data-smo-calendar-host], [data-smo-posts-host]');
const isPosts = host => host?.hasAttribute('data-smo-posts-host');
const postsFilterNames = ['search', 'platform_id', 'content_type_id', 'timeline_id', 'from_date', 'to_date', 'status', 'workflow_status', 'allocation_type', 'billing_type'];
const formSelector = 'form[id^="projectSmoPostForm-"]';
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

const parseJsonResponse = async (response) => {
        const contentType = response.headers.get('content-type') || '';

        if (!contentType.includes('application/json')) {
            throw new Error('Unexpected server response.');
        }

        const data = await response.json();

        if (!response.ok || data.success === false) {
            throw new Error(data.message || 'Something went wrong. Please try again.');
        }

        return data;
    };

const confirmDelete = (title, text, confirmText) => Alert.confirm({
    title,
    text,
    confirmText,
    cancelText: 'Cancel',
    icon: 'warning',
    confirmColor: '#ef4444',
    cancelColor: '#94a3b8',
});

const sendDeleteRequest = async (url, ids = []) => {
        const requestOptions = {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
        };

        if (ids.length > 0) {
            requestOptions.headers['Content-Type'] = 'application/json';
            requestOptions.body = JSON.stringify({ ids });
        }

        const response = await fetch(url, requestOptions);

        return parseJsonResponse(response);
    };

const setButtonLoadingState = (button, isLoading, loadingText = 'Deleting...') => {
    if (!button) {
        return;
    }

    if (isLoading) {
        button.dataset.originalText = button.innerHTML;
        button.disabled = true;
        button.innerHTML = loadingText;
        return;
    }

    if (button.dataset.originalText) {
        button.innerHTML = button.dataset.originalText;
    }

    button.disabled = false;
};

function stateOf(host) {
    if (!hosts.has(host)) hosts.set(host, {month: '', platform_id: '', content_type_id: '', request: null, loaded: false, syncing: false, deleting: false, page: 1, listFilters: {}});
    return hosts.get(host);
}

function notice(host, message = '', type = 'success') {
    if (!message) return;

    if (host && !host.isConnected) return;

    // Support existing boolean parameters
    if (type === true) type = 'error';
    if (type === false) type = 'success';

    switch (type) {
        case 'error':
            return Alert.error(message);

        case 'warning':
            if (typeof Alert.warning === 'function') {
                return Alert.warning(message);
            }

            return Alert.error(message);

        default:
            return Alert.success(message);
    }
}

async function errorFor(response) {
    if (response.status === 419 || response.status === 401) return 'Your session has expired. Refresh the project and try again.';
    if (response.status === 403) return 'You do not have permission to perform this action.';
    if (response.status === 404) return 'This posting allocation is no longer available. Refresh the SMO tab.';
    if (response.status === 409) {
        const data = await response.json().catch(() => ({}));
        return data.message || 'The post has changed. Refresh the SMO tab and try again.';
    }
    if (response.status === 413) return 'The upload exceeds the server request limit. Select smaller files.';
    if (response.status === 422) {
        const data = await response.json().catch(() => ({}));
        return Object.values(data.errors || {}).flat().join('\n') || data.message || 'Check the provided details and try again.';
    }
    return 'Unable to complete the action. Please try again.';
}

function dispose(container) {
    all(container, 'select').forEach(el => el.tomselect?.destroy());
    all(container, '.datepicker').forEach(el => el._flatpickr?.destroy());
}

function filtersFrom(host) {
    const state = stateOf(host);
    const filters = find(host, isPosts(host) ? '[data-posts-filters]' : '[data-calendar-filters]');
    if (filters && isPosts(host)) {
        state.listFilters = Object.fromEntries(postsFilterNames.map(name => [
            name, filters.elements.namedItem(name)?.value || ''
        ]));
    } else if (filters) {
        state.platform_id = filters.elements.namedItem('platform_id')?.value || '';
        state.content_type_id = filters.elements.namedItem('content_type_id')?.value || '';
    }
}

async function load(host, {month, page, applyFilters = false, preserveNotice = false} = {}) {
    if (!host?.isConnected) return false;
    const state = stateOf(host);
    const content = find(host, '[data-calendar-content]');
    if (!preserveNotice) notice(host);
    const list = isPosts(host);
    if (!list || applyFilters) filtersFrom(host);
    if (!list && month !== undefined) state.month = month;
    if (list && page !== undefined) state.page = page;

    state.request?.abort();
    const controller = new AbortController();
    state.request = controller;
    const url = new URL(list ? host.dataset.postsUrl : host.dataset.calendarUrl, window.location.href);
    const params = list
        ? {...state.listFilters, page: state.page}
        : {month: state.month, platform_id: state.platform_id, content_type_id: state.content_type_id};
    for (const [field, value] of Object.entries(params)) {
        if (value) url.searchParams.set(field, value);
    }
    content.setAttribute('aria-busy', 'true');
    content.inert = true;
    if (!state.loaded) content.textContent = list ? 'Loading posts…' : 'Loading content calendar…';

    try {
        const response = await fetch(url, {
            signal: controller.signal,
            credentials: 'same-origin',
            headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'},
            cache: 'no-store',
        });
        if (!response.ok) throw new Error(await errorFor(response));
        const template = document.createElement('template');
        template.innerHTML = (await response.text()).trim();
        if (controller.signal.aborted || state.request !== controller || !host.isConnected) return false;
        const panel = find(template.content, list ? '[data-smo-posts-list]' : '[data-smo-calendar]');
        if (!panel) throw new Error('Unable to load ' + (list ? 'posts' : 'the calendar') + '. Please refresh the project.');
        dispose(content);
        content.replaceChildren(panel);
        if (list) state.page = Number(panel.dataset.page) || 1;
        else state.month = panel.dataset.month;
        state.loaded = true;
        content.inert = false;
        const filters = find(panel, list ? '[data-posts-filters]' : '[data-calendar-filters]');
        if (filters) {
            initTomSelect(filters);
            if (list) initDatepicker('.datepicker', {}, filters);
        }
        return true;
    } catch (error) {
        if (error.name === 'AbortError' || state.request !== controller || !host.isConnected) return false;
        if (!state.loaded) content.textContent = '';
        if (!preserveNotice) {
            notice(host, error.message, 'error');
        }
        return false;
    } finally {
        if (state.request === controller) {
            state.request = null;
            content.removeAttribute('aria-busy');
            content.inert = false;
        }
    }
}

const modalSelector = '[id^="smo-calendar-post-modal-"], [id^="smo-calendar-allocation-modal-"], [id^="smo-change-status-modal-"]';
const allocationFormSelector = 'form[id^="projectSmoCalendarAllocationForm-"]';
const changeStatusFormSelector = 'form[id^="projectSmoChangeStatusForm-"]';

function modalOf(form) {
    const modal = form.closest(modalSelector);
    const id = form.id
        .replace('projectSmoPostForm-', 'smo-calendar-post-modal-')
        .replace('projectSmoCalendarAllocationForm-', 'smo-calendar-allocation-modal-')
        .replace('projectSmoChangeStatusForm-', 'smo-change-status-modal-');
    return modal || document.getElementById(id);
}

function openModal(form) {
    const modal = modalOf(form);
    if (!modal) return;
    if (modal.classList.contains('hidden')) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }
    initTomSelect(modal);
    initDatepicker('.datepicker', {static: true}, modal);
}

function closeModal(form) {
    const modal = modalOf(form);
    if (!modal) return;
    all(modal, '.datepicker').forEach(input => input._flatpickr?.close());
    const close = find(modal, '.modal-close, [data-modal-close], [data-close]');
    close?.click();
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.classList.remove('overflow-hidden');
}

function setValue(form, name, value) {
    const input = form.elements.namedItem(name);
    if (input?._flatpickr) input._flatpickr.setDate(value || '', false, 'Y-m-d');
    else if (input) input.value = value ?? '';
}

function showAttachments(form, post) {
    const list = find(form, '[data-post-existing-files]');
    list.replaceChildren();
    for (const file of post.attachments || []) {
        const row = document.createElement('div');
        row.className = 'flex flex-wrap items-center justify-between gap-2 rounded-lg border border-bgray-200 p-2 text-xs dark:border-darkblack-400';
        const link = document.createElement('a');
        link.href = file.url;
        link.textContent = file.name;
        link.className = 'break-all text-success-400 underline';
        row.appendChild(link);
        if (post.editable) {
            const label = document.createElement('label');
            label.className = 'flex items-center gap-1 text-bgray-600 dark:text-bgray-300';
            const check = document.createElement('input');
            check.type = 'checkbox';
            check.name = 'remove_attachment_ids[]';
            check.value = String(file.id);
            check.className = 'h-4 w-4 rounded border-bgray-400';
            label.append(check, document.createTextNode('Remove'));
            row.appendChild(label);
        }
        list.appendChild(row);
    }
}

function syncPostSaveActions(form) {
    const submit = find(form, 'button[type="submit"], input[type="submit"]');
    const editable = form.dataset.editable === '1';
    if (submit) {
        submit.disabled = !editable || form.dataset.saving === 'true';
        toggle(submit, editable);
    }
    // Hide stale approval-save markup if an older modal has not yet been replaced.
    const secondary = find(form, '[data-post-submit-approval]');
    if (secondary) {
        secondary.disabled = true;
        toggle(secondary, false);
    }
}

function fillPost(form, post) {
    const contentType = form.elements.namedItem('actual_content_type_id');
    const dateField = form.elements.namedItem('scheduled_date');
    contentType?.tomselect?.destroy();
    dateField?._flatpickr?.destroy();
    form.reset();

    if (contentType) {
        for (const option of all(contentType, 'option[data-master-active]')) {
            option.disabled = option.dataset.masterActive !== '1'
                && option.value !== String(post.actual_content_type_id);
        }
        contentType.value = String(post.actual_content_type_id ?? '');
    }

    if (dateField) {
        dateField.dataset.minDate = post.editable ? (post.period_start || '') : '';
        dateField.dataset.maxDate = post.editable ? (post.period_end || '') : '';
        dateField.value = post.scheduled_date;
    }
    form.action = post.url;
    form.method = 'POST';
    form.enctype = 'multipart/form-data';
    form.dataset.editable = post.editable ? '1' : '0';
    form.dataset.workflowCode = post.workflow_code || '';
    const methodFields = all(form, 'input[name="_method"]');
    const method = methodFields.shift() || document.createElement('input');
    methodFields.forEach(el => el.remove());
    method.type = 'hidden';
    method.name = '_method';
    method.value = 'PATCH';
    if (!method.isConnected) form.appendChild(method);

    const error = find(form, '[data-calendar-post-error]');
    error.textContent = ''; toggle(error, false);
    // Include the version even if an older modal does not yet have the hidden field.
    if (post.workflow_version != null) {
        let version = form.elements.namedItem('workflow_version');
        if (!version) {
            version = document.createElement('input');
            version.type = 'hidden';
            version.name = 'workflow_version';
            form.appendChild(version);
        }
        version.value = String(post.workflow_version);
    }
    const workflowLabel = find(form, '[data-post-workflow]');
    if (workflowLabel) {
        workflowLabel.textContent = [post.workflow_status, post.allocation_label].filter(Boolean).join(' · ');
    }
    find(form, '[data-post-platform]').textContent = post.platform;
    find(form, '[data-post-content-type]').textContent = post.content_type;
    find(form, '[data-post-timeline]').textContent = post.timeline || '';
    find(form, '[data-post-allocated-type]').value = post.allocated_content_type || '';
    find(form, '[data-post-mode]').textContent = !post.editable ? 'View Post' : (post.is_prepared ? 'Edit Post' : 'Create Post');
    find(form, '[data-post-allocated]').value = post.allocated_date;
    setValue(form, 'title', post.title);
    setValue(form, 'description', post.description);
    form.elements.namedItem('is_active').checked = post.is_active;
    find(form, '[data-post-active-label]').textContent = post.is_active ? 'Active' : 'Inactive';
    toggle(find(form, '[data-post-readonly]'), !post.editable);

    for (const name of ['title', 'description', 'scheduled_date', 'actual_content_type_id', 'is_active', 'attachments[]']) {
        const field = form.elements.namedItem(name);
        if (field) field.disabled = !post.editable;
    }

    showAttachments(form, post);
    openModal(form);
    syncPostSaveActions(form);
    if (contentType?.tomselect) {
        contentType.tomselect.setValue(String(post.actual_content_type_id ?? ''), true);
        if (post.editable) contentType.tomselect.enable();
        else contentType.tomselect.disable();
    }
    setValue(form, 'scheduled_date', post.scheduled_date);
    // Respect readonly mode on an optional alternate flatpickr input too.
    const date = form.elements.namedItem('scheduled_date');
    if (date?._flatpickr?.altInput) date._flatpickr.altInput.disabled = !post.editable;
    if (!post.editable) date?._flatpickr?.close();
}

async function savePost(form) {
    const host = hostOf(form);
    if (!host || form.dataset.saving === 'true' || form.dataset.editable !== '1') return;
    const error = find(form, '[data-calendar-post-error]');
    error.textContent = ''; toggle(error, false);

    const files = form.elements.namedItem('attachments[]')?.files || [];
    if (files.length > 5 || [...files].some(file => file.size > 50 * 1024 * 1024)) {
        error.textContent = 'Select up to five files, each no larger than 50 MB.';
        toggle(error, true);
        return;
    }

    if (!form.reportValidity()) return;

    const data = new FormData(form);
    data.set('_method', 'PATCH');
    data.set('is_active', form.elements.namedItem('is_active').checked ? '1' : '0');
    form.dataset.saving = 'true';
    syncPostSaveActions(form);
    try {
        const response = await fetch(form.getAttribute('action'), {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        });
        if (!response.ok) throw new Error(await errorFor(response));
        const result = await response.json();
        closeModal(form);
        notice(host, result.message || 'Post saved successfully.');
        // The Posts tab stays on its current filter/page. The calendar still
        // navigates to the updated scheduled month when used from that tab.
        const refreshed = await load(host, {month: result.month, preserveNotice: true});
        if (!refreshed && host.isConnected) notice(host, 'The post was saved, but this tab could not refresh. Open it again.', true);
    } catch (e) {
        error.textContent = e.message;
        toggle(error, true);
    } finally {
        delete form.dataset.saving;
        if (form.isConnected) syncPostSaveActions(form);
    }
}

async function syncCalendar(host, button) {
    const state = stateOf(host);
    if (state.syncing) return;
    state.syncing = true;
    notice(host);
    button.disabled = true;
    try {
        const response = await fetch(host.dataset.calendarSyncUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': host.dataset.csrf,
            },
        });
        if (!response.ok) throw new Error(await errorFor(response));
        const result = await response.json();
        notice(host, result.message || 'Calendar synchronized.');
        const refreshed = await load(host, {preserveNotice: true});
        if (!refreshed && host.isConnected) notice(host, 'Sync completed, but the calendar could not refresh. Open the calendar again.', true);
    } catch (e) {
        notice(host, e.message, true);
    } finally {
        state.syncing = false;
        if (button.isConnected) button.disabled = false;
    }
}

async function deletePost(host, button) {
    const form = button.closest('.smo-post-delete-form');

    if (!form) return;

    const state = stateOf(host);

    if (state.deleting) return;

    state.deleting = true;

    try {
        const result = await confirmDelete(
            'Delete SMO Post?',
            'The post content and attachments will be permanently removed. The original calendar allocation will remain available.',
            'Yes, delete it'
        );

        if (!result.isConfirmed) {
            return;
        }

        setButtonLoadingState(button, true);

        const data = await sendDeleteRequest(form.action);

        await Alert.success(
            data.message || 'SMO post deleted successfully.'
        );

        // Refresh the Posts tab without reloading the project page.
        const refreshed = await load(host, {
            preserveNotice: true,
        });

        if (!refreshed && host.isConnected) {
            notice(
                host,
                'The post was deleted, but the list could not refresh.',
                true
            );
        }

    } catch (error) {
        Alert.error(
            error.message || 'Failed to delete SMO post.'
        );
    } finally {
        state.deleting = false;

        if (button.isConnected) {
            setButtonLoadingState(button, false);
        }
    }
}

function clearPostsFilters(host) {
    const filters = find(host, '[data-posts-filters]');
    if (!filters) return;
    for (const name of postsFilterNames) {
        const field = filters.elements.namedItem(name);
        if (!field) continue;
        if (field.tomselect) field.tomselect.clear(true);
        else if (field._flatpickr) field._flatpickr.clear(false);
        else field.value = '';
    }
    load(host, {page: 1, applyFilters: true});
}

// Both subtabs use the same post editor and are freshly loaded on selection.
export function loadSmoPosts(root) {
    const host = find(root, '[data-smo-posts-host]');
    if (host) return load(host);
}

// Called by the existing SMO subtab selector, after the calendar panel is visible.
export function loadSmoCalendar(root) {
    const host = find(root, '[data-smo-calendar-host]');
    if (host) return load(host);
}

document.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (!button || button.disabled) return;
    const host = hostOf(button);
    if (!host) return;

    if (button.matches('[data-posts-page]') && isPosts(host)) {
        event.preventDefault();
        load(host, {page: Number(button.dataset.postsPage)});
    } else if (button.matches('[data-posts-clear]') && isPosts(host)) {
        event.preventDefault();
        clearPostsFilters(host);
    } else if (button.closest('.smo-post-delete-form') && isPosts(host)) {
        event.preventDefault();
        event.stopImmediatePropagation();

        deletePost(host, button);
    } else if (button.matches('[data-calendar-month]')) {
        event.preventDefault();
        load(host, {month: button.dataset.calendarMonth});
    } else if (button.matches('[data-calendar-sync]')) {
        event.preventDefault();
        syncCalendar(host, button);
    } else if (button.matches('[data-smo-calendar-post]')) {
        event.preventDefault();
        const modal = document.querySelector(button.dataset.target);
        const form = find(modal, formSelector);
        if (!form) return;
        try {
            const post = JSON.parse(button.dataset.post);
            // Run after the existing .modal-open handler has restored its common fields.
            setTimeout(() => {
                if (form.isConnected) fillPost(form, post);
            }, 0);
        } catch {
            notice(host, 'Unable to open this posting allocation. Refresh the calendar.', true);
        }
    } else if (button.matches('.modal-close, [data-modal-close], [data-close]') && button.closest(modalSelector)) {
        // Fallback if the common close handler was not bound to the AJAX partial.
        const modal = button.closest(modalSelector);
        setTimeout(() => {
            all(modal, '.datepicker').forEach(input => input._flatpickr?.close());
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            document.body.classList.remove('overflow-hidden');
        }, 0);
    }
}, true);

document.addEventListener('change', event => {
    const form = event.target.closest(formSelector);
    if (form && event.target.name === 'is_active') {
        find(form, '[data-post-active-label]').textContent = event.target.checked ? 'Active' : 'Inactive';
        syncPostSaveActions(form);
    }
});

document.addEventListener('submit', event => {
    const form = event.target;
    if (form.matches('[data-posts-filters]')) {
        event.preventDefault(); event.stopImmediatePropagation();
        load(hostOf(form), {page: 1, applyFilters: true});
    } else if (form.matches('[data-calendar-filters]')) {
        event.preventDefault(); event.stopImmediatePropagation();
        load(hostOf(form));
    } else if (form.matches(formSelector)) {
        event.preventDefault(); event.stopImmediatePropagation();
        savePost(form);
    }
}, true);

function positionSmoPostMenu(menu) {

    const trigger = document.getElementById(
        menu.dataset.triggerId
    );

    if (!trigger) {
        return;
    }

    const rect = trigger.getBoundingClientRect();

    const gap = 6;
    const margin = 8;

    const width = Math.max(0, Math.min(240, window.innerWidth - (margin * 2)));

    const spaceBelow = window.innerHeight
        - rect.bottom - gap - margin;

    const spaceAbove = rect.top - gap - margin;

    const openAbove = spaceBelow < 240
        && spaceAbove > spaceBelow;

    menu.style.width = `${width}px`;

    menu.style.left = `${Math.max(
        margin,
        Math.min(
            rect.right - width,
            window.innerWidth - width - margin
        )
    )}px`;

    menu.style.right = 'auto';

    if (openAbove) {

        menu.style.top = 'auto';

        menu.style.bottom =
            `${window.innerHeight - rect.top + gap}px`;

        menu.style.maxHeight =
            `${Math.max(0, spaceAbove)}px`;

    } else {

        menu.style.bottom = 'auto';

        menu.style.top = `${rect.bottom + gap}px`;

        menu.style.maxHeight =
            `${Math.max(0, spaceBelow)}px`;
    }
}

// Position before opening.
document.addEventListener('beforetoggle', event => {

    const menu = event.target;

    if (
        !menu.matches?.('[data-smo-post-menu]')
        || event.newState !== 'open'
    ) {
        return;
    }

    positionSmoPostMenu(menu);

}, true);

// Close the menu before opening Edit or Delete confirmation.
window.addEventListener('click', event => {

    const trigger = event.target.closest?.(
        '[data-smo-post-menu] .modal-open, ' +
        '[data-smo-post-menu] .smo-post-delete-form button'
    );

    if (!trigger) {
        return;
    }

    const menu = trigger.closest('[data-smo-post-menu]');

    if (menu?.matches(':popover-open')) {
        menu.hidePopover();
    }

}, true);

// Keep the menu positioned when the page/table scrolls.
window.addEventListener('scroll', event => {

    document.querySelectorAll(
        '[data-smo-post-menu]:popover-open'
    ).forEach(menu => {

        if (
            event.target instanceof Node
            && menu.contains(event.target)
        ) {
            return;
        }

        positionSmoPostMenu(menu);

    });

}, true);


window.addEventListener('resize', () => {

    document.querySelectorAll(
        '[data-smo-post-menu]:popover-open'
    ).forEach(positionSmoPostMenu);

});


// A single-date allocation and manual status update use the shared modal UI.
// Neither operation changes recurring scheduling rules.
function formError(form, selector, message = '') {
    const box = find(form, selector);
    if (box) {
        box.textContent = message;
        toggle(box, Boolean(message));
    }
    if (message && (!box || modalOf(form)?.classList.contains('hidden'))) {
        notice(hostOf(form), message, true);
    }
}

function syncAllocationBilling(form) {
    const billing = form.elements.namedItem('billing_type');
    const additional = form.elements.namedItem('allocation_type')?.value === 'additional';
    toggle(find(form, '[data-single-date-billing]'), additional);
    if (billing) {
        billing.required = additional;
        billing.disabled = !additional;
        if (billing.tomselect) {
            if (additional) billing.tomselect.enable();
            else {
                billing.tomselect.clear(true);
                billing.tomselect.disable();
            }
        } else if (!additional) billing.value = '';
    }
}

function openAllocation(host, date) {
    const form = find(host, allocationFormSelector);
    if (!form || form.dataset.saving === 'true' || form.dataset.saved === '1') return;
    all(form, 'select').forEach(el => el.tomselect?.destroy());
    form.reset();
    form.elements.namedItem('allocated_date').value = date;
    const past = date < find(form, '[data-single-date-today]').value;
    const confirmation = form.elements.namedItem('confirm_past');
    confirmation.checked = false;
    confirmation.required = past;
    toggle(find(form, '[data-single-date-past]'), past);
    formError(form, '[data-single-date-error]');
    openModal(form);
    syncAllocationBilling(form);
}

function syncStatusReason(form) {
    const input = form.elements.namedItem('smo_status_id');
    const codes = JSON.parse(form.dataset.statusCodes || '{}');
    const code = codes[input?.value] || input?.selectedOptions[0]?.dataset.code;
    const required = ['changes_requested', 'rejected', 'cancelled'].includes(code);
    form.elements.namedItem('remarks').required = required;
    toggle(find(form, '[data-status-required]'), required);
}

function openStatus(host, button) {
    const form = find(host, changeStatusFormSelector);
    if (!form || form.dataset.saving === 'true' || form.dataset.saved === '1') return;
    let options;
    try {
        options = JSON.parse(button.dataset.statusOptions || '[]');
    } catch {
        notice(host, 'Unable to load status options. Refresh the Posts tab.', true);
        return;
    }
    if (!Array.isArray(options) || !options.length) return;

    const select = form.elements.namedItem('smo_status_id');
    form.dataset.statusCodes = JSON.stringify(Object.fromEntries(options.map(status => [String(status.id),status.code])));
    select.tomselect?.destroy();
    form.reset();
    select.replaceChildren(new Option('Select status', ''));
    for (const status of options) {
        const option = new Option(status.name, String(status.id));
        option.dataset.code = status.code;
        select.append(option);
    }
    form.setAttribute('action', button.dataset.statusUrl);
    form.elements.namedItem('workflow_version').value = button.dataset.statusVersion;
    find(form, '[data-status-post-title]').textContent = button.dataset.statusTitle;
    find(form, '[data-status-current-label]').textContent = button.dataset.statusCurrent;
    formError(form, '[data-status-error]');
    const menu = button.closest('[data-smo-post-menu]');
    if (menu?.matches(':popover-open')) menu.hidePopover();
    openModal(form);
    syncStatusReason(form);
}

function refreshConfigurationPanel(host, html) {
    const root = host.closest('[data-project-smo]');
    const current = find(root, '[data-smo-subpanel="configurations"]');
    if (!current || typeof html !== 'string') return false;
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    const replacement = find(template.content, '[data-smo-subpanel="configurations"]');
    if (!replacement) return false;
    // Preserve the currently active tab and replace only the configuration panel.
    toggle(replacement, current.classList.contains('hidden'));
    dispose(current);
    current.replaceWith(replacement);
    return true;
}

async function saveManualForm(form, allocation) {
    const host = hostOf(form);
    if (!host || form.dataset.saving === 'true' || form.dataset.saved === '1') return;
    const errorSelector = allocation ? '[data-single-date-error]' : '[data-status-error]';
    formError(form, errorSelector);
    if (allocation) syncAllocationBilling(form);
    else syncStatusReason(form);
    if (!form.reportValidity()) return;
    const remarks = form.elements.namedItem('remarks');
    const reason = form.elements.namedItem('reason');
    if ((remarks?.required && !remarks.value.trim()) || (reason?.required && !reason.value.trim())) {
        formError(form, errorSelector, 'Please enter a reason.');
        return;
    }
    const url = form.getAttribute('action');
    if (!url) {
        formError(form, errorSelector, 'The save URL is missing. Reopen the form.');
        return;
    }

    const data = new FormData(form);
    if (allocation) {
        data.delete('_method');
        if (!data.has('confirm_past')) data.set('confirm_past', '0');
    } else {
        data.set('_method','PATCH');
        data.set('remarks', remarks?.value.trim() || '');
    }

    const submit = find(form, 'button[type="submit"], input[type="submit"]');
    form.dataset.saving = 'true';
    if (submit) submit.disabled = true;
    try {
        const response = await fetch(url, {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        });
        if (!response.ok) throw new Error(await errorFor(response));
        const result = await response.json();
        if (result.success === false || result.status === false) {
            throw new Error(result.message || 'Unable to save.');
        }
        form.dataset.saved = '1';
        closeModal(form);
        let configRefreshed = true;
        if (allocation) {
            try {
                configRefreshed = refreshConfigurationPanel(host, result.html);
            } catch {
                configRefreshed = false;
            }
            // New allocation should be visible even when a previous filter was applied.
            const filters = find(host, '[data-calendar-filters]');
            for (const field of all(filters, 'select')) {
                if (field.tomselect) field.tomselect.clear(true);
                else field.value = '';
            }
        }
        notice(host, result.message || 'Saved successfully.');
        const refreshed = await load(host, {month: result.month, preserveNotice: true});
        if ((!refreshed || !configRefreshed) && host.isConnected) {
            notice(host, 'Saved successfully, but the view could not refresh completely. Refresh the project before continuing.', true);
        }
    } catch (error) {
        formError(form, errorSelector, error.message);
    } finally {
        delete form.dataset.saving;
        if (form.isConnected && submit && form.dataset.saved !== '1') submit.disabled = false;
    }
}

// Capture only the new controls. Existing post buttons and delete alerts use
// their original handlers. Clicking blank cell space opens configuration.
window.addEventListener('click', event => {
    const target = event.target;
    const change = target.closest?.('[data-smo-change-status]');
    if (change) {
        const host = hostOf(change);
        if (!host || change.disabled) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        openStatus(host, change);
        return;
    }

    const trigger = target.closest?.('[data-smo-configure-date]');
    const cell = target.closest?.('[data-smo-calendar-day]');
    if (!trigger && (!cell || target.closest('button, a, input, select, textarea, label'))) return;
    const host = hostOf(trigger || cell);
    if (!host) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    openAllocation(host, trigger?.dataset.smoConfigureDate || cell.dataset.smoCalendarDay);
}, true);

document.addEventListener('change', event => {
    const field = event.target;
    if (field.name === 'allocation_type') {
        const form = field.closest(allocationFormSelector);
        if (form) syncAllocationBilling(form);
    } else if (field.name === 'smo_status_id') {
        const form = field.closest(changeStatusFormSelector);
        if (form) syncStatusReason(form);
    }
});

window.addEventListener('submit', event => {
    const form = event.target;
    const allocation = form.matches?.(allocationFormSelector);
    if (!allocation && !form.matches?.(changeStatusFormSelector)) return;
    if (!hostOf(form)) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    saveManualForm(form, allocation);
}, true);
