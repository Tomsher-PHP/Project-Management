import Alert from '../../alert';

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function updateSidebarUnreadBadge(count) {
    document.querySelectorAll('[data-ticket-sidebar-unread-badge]').forEach((badge) => {
        const numeric = Number(count) || 0;
        badge.textContent = numeric > 99 ? '99+' : String(numeric);
        badge.classList.toggle('hidden', numeric <= 0);
    });
}

function renderSelectedFiles(container, files, onRemove) {
    if (!container) return;
    container.innerHTML = '';

    files.forEach((file, index) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-2 rounded-md border border-bgray-200 px-2.5 py-1 text-xs text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300';

        const nameEl = document.createElement('span');
        nameEl.className = 'max-w-[200px] truncate';
        nameEl.textContent = file.name;

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'text-bgray-600 hover:text-red-500 dark:text-bgray-300';
        removeBtn.textContent = '×';
        removeBtn.setAttribute('aria-label', `Remove ${file.name}`);
        removeBtn.addEventListener('click', () => onRemove(index));

        chip.append(nameEl, removeBtn);
        container.appendChild(chip);
    });
}

function setSelectOptions(selectEl, items, selectedValue = '') {
    if (!selectEl) return;

    const ts = selectEl.tomselect;
    if (ts) {
        ts.clear(true);
        ts.clearOptions();
        items.forEach((item) => {
            ts.addOption({ value: String(item.value), text: item.label });
        });
        if (selectedValue !== '' && selectedValue !== null && typeof selectedValue !== 'undefined') {
            ts.setValue(String(selectedValue), true);
        }
        return;
    }

    selectEl.innerHTML = '';
    items.forEach((item) => {
        const opt = document.createElement('option');
        opt.value = String(item.value);
        opt.textContent = item.label;
        if (String(item.value) === String(selectedValue)) {
            opt.selected = true;
        }
        selectEl.appendChild(opt);
    });
}

function initAdministratorTicketsPage() {
    const root = document.querySelector('[data-ticket-page-root]');
    if (!root || root.dataset.ticketPageInitialized === 'true') {
        return;
    }

    root.dataset.ticketPageInitialized = 'true';

    const indexUrl = root.dataset.indexUrl;
    const createUrl = root.dataset.createUrl;
    const storeUrl = root.dataset.storeUrl;
    const editUrlTemplate = root.dataset.editUrlTemplate;
    const updateUrlTemplate = root.dataset.updateUrlTemplate;

    const summaryContainer = root.querySelector('[data-ticket-summary-container]');
    const listContainer = root.querySelector('[data-ticket-list-container]');

    const modal = root.querySelector('[data-ticket-modal]');
    const modalLoading = modal?.querySelector('[data-ticket-modal-loading]');
    const modalContent = modal?.querySelector('[data-ticket-modal-content]');
    const modalTitle = modal?.querySelector('[data-ticket-modal-title]');
    const modalSubtitle = modal?.querySelector('[data-ticket-modal-subtitle]');
    const form = modal?.querySelector('[data-ticket-form]');
    const formAlert = modal?.querySelector('[data-ticket-form-alert]');

    const projectCreateGroup = modal?.querySelector('[data-ticket-project-create-group]');
    const projectSelect = modal?.querySelector('[data-ticket-project-select]');
    const projectReadonlyGroup = modal?.querySelector('[data-ticket-project-readonly-group]');
    const projectReadonlyEl = modal?.querySelector('[data-ticket-project-readonly]');
    const customerDisplayEl = modal?.querySelector('[data-ticket-customer-display]');

    const categorySelect = modal?.querySelector('[data-ticket-category-select]');
    const prioritySelect = modal?.querySelector('[data-ticket-priority-select]');
    const subjectInput = modal?.querySelector('[data-ticket-subject-input]');

    const descriptionCreateGroup = modal?.querySelector('[data-ticket-description-create-group]');
    const descriptionEditorEl = modal?.querySelector('[data-ticket-description-editor]');
    const descriptionReadonlyGroup = modal?.querySelector('[data-ticket-description-readonly-group]');
    const descriptionReadonlyEl = modal?.querySelector('[data-ticket-description-readonly]');

    const attachmentsCreateGroup = modal?.querySelector('[data-ticket-attachments-create-group]');
    const attachmentsInput = modal?.querySelector('[data-ticket-attachments-input]');
    const selectedFilesBox = modal?.querySelector('[data-ticket-selected-files]');
    const attachmentsReadonlyGroup = modal?.querySelector('[data-ticket-attachments-readonly-group]');
    const existingAttachmentsBox = modal?.querySelector('[data-ticket-existing-attachments]');

    const submitBtn = modal?.querySelector('[data-ticket-submit]');
    const submitLabel = modal?.querySelector('[data-ticket-submit-label]');

    let mode = 'create';
    let editingTicketId = null;
    let descriptionQuill = null;
    let selectedFiles = [];
    let isSubmitting = false;

    const ensureDescriptionQuill = () => {
        if (!descriptionEditorEl || descriptionQuill || !window.Quill) {
            return descriptionQuill;
        }

        descriptionQuill = new window.Quill(descriptionEditorEl, {
            theme: 'snow',
            placeholder: 'Describe the issue...',
            modules: {
                table: true,
                toolbar: [
                    [{ header: [1, 2, 3, 4, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ list: 'ordered' }, { list: 'bullet' }],
                    [{ indent: '-1' }, { indent: '+1' }],
                    [{ align: [] }],
                    ['blockquote', 'link', 'table'],
                    ['clean'],
                ],
            },
        });

        return descriptionQuill;
    };

    const clearErrors = () => {
        if (!form) return;
        if (formAlert) {
            formAlert.textContent = '';
            formAlert.classList.add('hidden');
        }
        form.querySelectorAll('[data-ticket-error-for]').forEach((el) => {
            el.textContent = '';
            el.classList.add('hidden');
        });
    };

    const resetModalFields = () => {
        clearErrors();
        editingTicketId = null;
        selectedFiles = [];
        renderSelectedFiles(selectedFilesBox, selectedFiles, () => {});
        if (subjectInput) subjectInput.value = '';
        if (descriptionQuill) descriptionQuill.setContents([]);
        if (descriptionReadonlyEl) descriptionReadonlyEl.innerHTML = '';
        if (existingAttachmentsBox) existingAttachmentsBox.innerHTML = '';
        if (customerDisplayEl) customerDisplayEl.textContent = 'Select a project to derive customer';
        if (projectSelect?.tomselect) {
            projectSelect.tomselect.clear(true);
        } else if (projectSelect) {
            projectSelect.value = '';
        }
    };

    const showModalLoading = () => {
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
        modalLoading?.classList.remove('hidden');
        modalContent?.classList.add('hidden');
    };

    const showModalContent = () => {
        modalLoading?.classList.add('hidden');
        modalContent?.classList.remove('hidden');
    };

    const closeModal = () => {
        if (!modal || isSubmitting) return;
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
        modalLoading?.classList.add('hidden');
        modalContent?.classList.add('hidden');
        resetModalFields();
    };

    const refreshListing = async (targetUrl = window.location.href) => {
        try {
            const response = await fetch(targetUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (response.status === 401 || response.status === 419) {
                window.location.href = '/login';
                return;
            }

            const result = await response.json();
            if (!response.ok || !result.status) return;

            const data = result.data || {};
            if (summaryContainer && typeof data.summary_html === 'string') {
                summaryContainer.innerHTML = data.summary_html;
            }
            if (listContainer && typeof data.list_html === 'string') {
                listContainer.innerHTML = data.list_html;
            }
            if (typeof data.unread_count !== 'undefined') {
                updateSidebarUnreadBadge(data.unread_count);
            }
            if (targetUrl !== window.location.href) {
                window.history.replaceState({}, '', targetUrl);
            }
        } catch (error) {
            console.error(error);
        }
    };

    const openCreateModal = async () => {
        if (!createUrl || !modal) return;
        mode = 'create';
        resetModalFields();
        showModalLoading();

        try {
            const response = await fetch(createUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const result = await response.json();
            if (!response.ok || !result.status) {
                throw new Error(result.message || 'Unable to load ticket form.');
            }

            const data = result.data || {};
            const categories = (data.categories || []).map((c) => ({ value: c.id, label: c.name }));
            const priorities = Object.entries(data.priorities || {}).map(([value, label]) => ({ value, label }));

            setSelectOptions(categorySelect, categories, data.default_category_id || '');
            setSelectOptions(prioritySelect, priorities, data.default_priority || 'medium');

            if (modalTitle) modalTitle.textContent = 'Create Ticket';
            if (modalSubtitle) modalSubtitle.textContent = 'Create a support ticket on behalf of a project customer.';
            if (submitLabel) submitLabel.textContent = 'Create Ticket';

            projectCreateGroup?.classList.remove('hidden');
            projectReadonlyGroup?.classList.add('hidden');
            descriptionCreateGroup?.classList.remove('hidden');
            descriptionReadonlyGroup?.classList.add('hidden');
            attachmentsCreateGroup?.classList.remove('hidden');
            attachmentsReadonlyGroup?.classList.add('hidden');

            showModalContent();
            ensureDescriptionQuill();
        } catch (error) {
            closeModal();
            Alert.error(error.message || 'Unable to load ticket form.');
        }
    };

    const openEditModal = async (ticketId) => {
        if (!editUrlTemplate || !modal) return;
        mode = 'edit';
        resetModalFields();
        editingTicketId = ticketId;
        showModalLoading();

        try {
            const url = editUrlTemplate.replace('__TICKET__', String(ticketId));
            const response = await fetch(url, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const result = await response.json();
            if (!response.ok || !result.status) {
                throw new Error(result.message || 'Unable to load ticket details.');
            }

            const data = result.data || {};
            const ticket = data.ticket || {};
            const categories = (data.categories || []).map((c) => ({ value: c.id, label: c.name }));
            const priorities = Object.entries(data.priorities || {}).map(([value, label]) => ({ value, label }));

            setSelectOptions(categorySelect, categories, ticket.category_id || '');
            setSelectOptions(prioritySelect, priorities, ticket.priority || 'medium');

            if (projectReadonlyEl) {
                projectReadonlyEl.textContent = `${ticket.project_name || '—'} (${ticket.project_code || '—'})`;
            }
            if (customerDisplayEl) {
                customerDisplayEl.textContent = ticket.customer_name || '—';
            }
            if (subjectInput) {
                subjectInput.value = ticket.subject || '';
            }
            if (descriptionReadonlyEl) {
                descriptionReadonlyEl.innerHTML = ticket.description || '';
            }

            if (existingAttachmentsBox) {
                existingAttachmentsBox.innerHTML = '';
                const attachments = ticket.attachments || [];
                if (attachments.length === 0) {
                    const emptyEl = document.createElement('span');
                    emptyEl.className = 'text-xs text-bgray-600 dark:text-bgray-300';
                    emptyEl.textContent = 'No initial attachments.';
                    existingAttachmentsBox.appendChild(emptyEl);
                } else {
                    attachments.forEach((att) => {
                        const link = document.createElement('a');
                        link.href = att.preview_url;
                        link.target = '_blank';
                        link.rel = 'noopener noreferrer';
                        link.className = 'inline-flex items-center gap-1.5 rounded-md border border-bgray-200 px-3 py-1.5 text-xs font-medium text-bgray-800 transition hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:text-bgray-300';
                        link.textContent = att.file_name;
                        existingAttachmentsBox.appendChild(link);
                    });
                }
            }

            if (modalTitle) modalTitle.textContent = `Edit Ticket — ${ticket.ticket_number || ''}`;
            if (modalSubtitle) modalSubtitle.textContent = 'Update ticket subject, category, or priority.';
            if (submitLabel) submitLabel.textContent = 'Save Changes';

            projectCreateGroup?.classList.add('hidden');
            projectReadonlyGroup?.classList.remove('hidden');
            descriptionCreateGroup?.classList.add('hidden');
            descriptionReadonlyGroup?.classList.remove('hidden');
            attachmentsCreateGroup?.classList.add('hidden');
            attachmentsReadonlyGroup?.classList.remove('hidden');

            showModalContent();
        } catch (error) {
            closeModal();
            Alert.error(error.message || 'Unable to load ticket details.');
        }
    };

    if (projectSelect) {
        const syncCustomerFromProject = () => {
            if (mode !== 'create' || !customerDisplayEl) return;
            const val = projectSelect.value;
            if (!val) {
                customerDisplayEl.textContent = 'Select a project to derive customer';
                return;
            }
            const optionData = projectSelect.tomselect?.options?.[val];
            customerDisplayEl.textContent = optionData?.customer_name || 'Customer linked to selected project';
        };

        projectSelect.addEventListener('change', syncCustomerFromProject);
    }

    if (attachmentsInput) {
        const redrawFiles = () => {
            renderSelectedFiles(selectedFilesBox, selectedFiles, (index) => {
                selectedFiles.splice(index, 1);
                redrawFiles();
            });
        };

        attachmentsInput.addEventListener('change', () => {
            const incoming = Array.from(attachmentsInput.files || []);
            if (incoming.length) {
                selectedFiles = selectedFiles.concat(incoming).slice(0, 5);
                redrawFiles();
            }
            attachmentsInput.value = '';
        });
    }

    if (modal) {
        modal.querySelectorAll('[data-ticket-modal-close]').forEach((btn) => {
            btn.addEventListener('click', closeModal);
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });
    }

    if (form) {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (isSubmitting) return;

            clearErrors();

            const targetUrl = mode === 'edit'
                ? updateUrlTemplate.replace('__TICKET__', String(editingTicketId))
                : storeUrl;

            const formData = new FormData();
            if (mode === 'edit') {
                formData.append('_method', 'PUT');
                formData.append('subject', subjectInput?.value?.trim() || '');
                formData.append('category_id', categorySelect?.value || '');
                formData.append('priority', prioritySelect?.value || '');
            } else {
                const htmlDescription = descriptionQuill ? descriptionQuill.root.innerHTML : '';
                const plainDescription = descriptionQuill ? descriptionQuill.getText().trim() : '';

                formData.append('project_id', projectSelect?.value || '');
                formData.append('category_id', categorySelect?.value || '');
                formData.append('priority', prioritySelect?.value || '');
                formData.append('subject', subjectInput?.value?.trim() || '');
                formData.append('description', plainDescription === '' ? '' : htmlDescription);
                selectedFiles.forEach((file) => {
                    formData.append('attachments[]', file);
                });
            }

            isSubmitting = true;
            if (submitBtn) submitBtn.disabled = true;
            if (submitLabel) submitLabel.textContent = mode === 'edit' ? 'Saving...' : 'Creating...';

            try {
                const response = await fetch(targetUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: formData,
                });

                if (response.status === 401 || response.status === 419) {
                    window.location.href = '/login';
                    return;
                }

                const result = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    Object.entries(result.errors || {}).forEach(([field, messages]) => {
                        const normalized = field.startsWith('attachments.') ? 'attachments.0' : field;
                        const errorEl = form.querySelector(`[data-ticket-error-for="${normalized}"]`)
                            || form.querySelector(`[data-ticket-error-for="${field}"]`);
                        if (errorEl) {
                            errorEl.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                            errorEl.classList.remove('hidden');
                        }
                    });
                    if (formAlert && result.message) {
                        formAlert.textContent = result.message;
                        formAlert.classList.remove('hidden');
                    }
                    return;
                }

                if (!response.ok || !result.status) {
                    throw new Error(result.message || 'Unable to save ticket.');
                }

                isSubmitting = false;
                closeModal();
                Alert.success(result.message || 'Ticket saved successfully.');
                await refreshListing(window.location.href);
            } catch (error) {
                Alert.error(error.message || 'Unable to save ticket.');
            } finally {
                isSubmitting = false;
                if (submitBtn) submitBtn.disabled = false;
                if (submitLabel) submitLabel.textContent = mode === 'edit' ? 'Save Changes' : 'Create Ticket';
            }
        });
    }

    root.addEventListener('click', (event) => {
        const createBtn = event.target.closest('[data-ticket-create-trigger]');
        if (createBtn) {
            openCreateModal();
            return;
        }

        const editBtn = event.target.closest('[data-ticket-edit-trigger]');
        if (editBtn) {
            const ticketId = editBtn.getAttribute('data-ticket-edit-trigger');
            if (ticketId) {
                openEditModal(ticketId);
            }
            return;
        }

        const summaryBtn = event.target.closest('[data-ticket-summary-card]');
        if (summaryBtn) {
            const group = summaryBtn.getAttribute('data-ticket-summary-card');
            const url = new URL(window.location.href);
            url.searchParams.delete('page');
            url.searchParams.delete('status_id');
            url.searchParams.delete('status_type');
            if (!group || group === 'total') {
                url.searchParams.delete('summary_group');
            } else {
                url.searchParams.set('summary_group', group);
            }
            refreshListing(url.toString());
        }
    });

    if (listContainer) {
        listContainer.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link) return;
            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
            if (!href.includes(indexUrl) && !href.startsWith('?')) return;
            event.preventDefault();
            refreshListing(href);
        });
    }
}

document.addEventListener('DOMContentLoaded', () => {
    initAdministratorTicketsPage();
});
