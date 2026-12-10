import Alert from '../../alert';
import { initTomSelect } from '../../components/tom-select';

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function handleExpiredSession(response) {
    if (response.status === 401 || response.status === 419) {
        window.location.href = '/c-portal/login';
        return true;
    }

    return false;
}

export function initCustomerTicketModal() {
    const modal = document.querySelector('[data-cp-ticket-modal]');
    if (!modal || modal.dataset.cpTicketModalInitialized === 'true') {
        return;
    }

    modal.dataset.cpTicketModalInitialized = 'true';

    const loadingBox = modal.querySelector('[data-cp-ticket-modal-loading]');
    const contentBox = modal.querySelector('[data-cp-ticket-modal-content]');
    const form = modal.querySelector('[data-cp-ticket-form]');
    const titleEl = modal.querySelector('[data-cp-ticket-modal-title]');
    const alertBox = modal.querySelector('[data-cp-ticket-form-alert]');
    const projectSelectWrap = modal.querySelector('[data-cp-ticket-project-select-wrap]');
    const projectRequiredMark = modal.querySelector('[data-cp-ticket-project-required]');
    const projectReadonly = modal.querySelector('[data-cp-ticket-project-readonly]');
    const projectSelect = modal.querySelector('#cp_ticket_project_id');
    const categorySelect = modal.querySelector('#cp_ticket_category_id');
    const prioritySelect = modal.querySelector('#cp_ticket_priority');
    const subjectInput = modal.querySelector('#cp_ticket_subject');
    const descriptionInput = modal.querySelector('[data-cp-ticket-description-input]');
    const editorEl = modal.querySelector('[data-cp-ticket-editor]');
    const attachmentsInput = modal.querySelector('[data-cp-ticket-attachments-input]');
    const selectedFilesBox = modal.querySelector('[data-cp-ticket-selected-files]');
    const existingAttachmentsWrap = modal.querySelector('[data-cp-ticket-existing-attachments-wrap]');
    const existingAttachmentsBox = modal.querySelector('[data-cp-ticket-existing-attachments]');
    const submitBtn = modal.querySelector('[data-cp-ticket-submit]');
    const submitLabel = modal.querySelector('[data-cp-ticket-submit-label]');

    if (!form || !editorEl || !projectSelect || !categorySelect || !prioritySelect || !subjectInput || !descriptionInput) {
        return;
    }

    let quill = null;
    let currentMode = 'create';
    let currentActionUrl = '';
    let isSubmitting = false;
    let selectedFiles = [];
    let removedAttachmentIds = new Set();

    const ensureQuill = () => {
        if (quill || !window.Quill) {
            return quill;
        }

        quill = new window.Quill(editorEl, {
            theme: 'snow',
            placeholder: 'Describe your issue or request...',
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

        return quill;
    };

    const clearErrors = () => {
        if (alertBox) {
            alertBox.textContent = '';
            alertBox.classList.add('hidden');
        }

        form.querySelectorAll('[data-error-for]').forEach((el) => {
            el.textContent = '';
            el.classList.add('hidden');
        });
    };

    const showAlert = (message) => {
        if (!alertBox) return;
        alertBox.textContent = message;
        alertBox.classList.remove('hidden');
    };

    const showFieldErrors = (errors = {}) => {
        Object.entries(errors).forEach(([field, messages]) => {
            const normalizedField = field.startsWith('attachments.') ? 'attachments.0' : field;
            const errorEl = form.querySelector(`[data-error-for="${normalizedField}"]`)
                || form.querySelector(`[data-error-for="${field}"]`);
            if (errorEl) {
                errorEl.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                errorEl.classList.remove('hidden');
            }
        });
    };

    const renderSelectedFiles = () => {
        if (!selectedFilesBox) return;
        selectedFilesBox.innerHTML = '';

        selectedFiles.forEach((file, index) => {
            const item = document.createElement('span');
            item.className = 'inline-flex items-center gap-2 rounded-md border border-bgray-200 px-2.5 py-1 text-xs text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'max-w-[200px] truncate';
            nameSpan.textContent = file.name;

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'text-bgray-600 hover:text-red-500 dark:text-bgray-300';
            removeBtn.textContent = '×';
            removeBtn.setAttribute('aria-label', `Remove ${file.name}`);
            removeBtn.addEventListener('click', () => {
                selectedFiles.splice(index, 1);
                renderSelectedFiles();
            });

            item.append(nameSpan, removeBtn);
            selectedFilesBox.appendChild(item);
        });
    };

    const renderExistingAttachments = (attachments = []) => {
        if (!existingAttachmentsWrap || !existingAttachmentsBox) return;
        existingAttachmentsBox.innerHTML = '';

        if (!attachments.length) {
            existingAttachmentsWrap.classList.add('hidden');
            return;
        }

        existingAttachmentsWrap.classList.remove('hidden');
        attachments.forEach((att) => {
            const row = document.createElement('div');
            row.className = 'flex items-center justify-between gap-2 rounded-lg border border-bgray-200 px-3 py-2 dark:border-darkblack-400';

            const link = document.createElement('a');
            link.href = att.download_url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.className = 'min-w-0 flex-1 text-xs font-medium text-bgray-900 hover:underline dark:text-white';

            const nameEl = document.createElement('p');
            nameEl.className = 'truncate';
            nameEl.textContent = att.name;

            const sizeEl = document.createElement('p');
            sizeEl.className = 'text-[11px] text-bgray-600 dark:text-bgray-300';
            sizeEl.textContent = att.size_formatted;

            link.append(nameEl, sizeEl);

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'rounded p-1 text-xs text-bgray-600 hover:text-red-500 dark:text-bgray-300';
            removeBtn.textContent = 'Remove';
            removeBtn.addEventListener('click', async () => {
                const confirmed = await Alert.confirm({
                    title: 'Remove Attachment?',
                    text: `Remove "${att.name}" from this ticket?`,
                    confirmText: 'Remove',
                });

                if (confirmed?.isConfirmed) {
                    removedAttachmentIds.add(att.id);
                    row.remove();
                    if (!existingAttachmentsBox.children.length) {
                        existingAttachmentsWrap.classList.add('hidden');
                    }
                }
            });

            row.append(link, removeBtn);
            existingAttachmentsBox.appendChild(row);
        });
    };

    const populateSelect = (selectEl, options, { placeholder = null, selectedValue = null, mapOption }) => {
        if (selectEl.tomselect) {
            selectEl.tomselect.destroy();
        }

        selectEl.innerHTML = '';
        if (placeholder !== null) {
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = placeholder;
            selectEl.appendChild(emptyOpt);
        }

        options.forEach((item) => {
            const mapped = mapOption(item);
            const option = document.createElement('option');
            option.value = String(mapped.value);
            option.textContent = mapped.label;
            if (selectedValue !== null && selectedValue !== undefined && String(selectedValue) === String(mapped.value)) {
                option.selected = true;
            }
            selectEl.appendChild(option);
        });

        initTomSelect(selectEl.parentElement || form);
        if (selectEl.tomselect) {
            if (selectedValue !== null && selectedValue !== undefined && selectedValue !== '') {
                selectEl.tomselect.setValue(String(selectedValue), true);
            } else {
                selectEl.tomselect.clear(true);
            }
        }
    };

    const resetFormState = () => {
        clearErrors();
        form.reset();
        subjectInput.value = '';
        descriptionInput.value = '';
        selectedFiles = [];
        removedAttachmentIds = new Set();
        if (attachmentsInput) {
            attachmentsInput.value = '';
        }
        renderSelectedFiles();
        renderExistingAttachments([]);
        if (quill) {
            quill.setContents([]);
        }
        [projectSelect, categorySelect, prioritySelect].forEach((sel) => {
            if (sel.tomselect) {
                sel.tomselect.clear(true);
            }
        });
        if (submitBtn) {
            submitBtn.disabled = false;
        }
    };

    const openModalShell = () => {
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
        loadingBox?.classList.remove('hidden');
        contentBox?.classList.add('hidden');
    };

    const showModalContent = () => {
        loadingBox?.classList.add('hidden');
        contentBox?.classList.remove('hidden');
        ensureQuill();
    };

    const closeModal = () => {
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
        loadingBox?.classList.add('hidden');
        contentBox?.classList.add('hidden');
        resetFormState();
    };

    const resolveUrls = (triggerEl) => {
        const contextRoot = triggerEl.closest('[data-cp-tickets-root], [data-cp-project-tickets-tab], [data-cp-ticket-detail-root]')
            || document.querySelector('[data-cp-tickets-root], [data-cp-project-tickets-tab], [data-cp-ticket-detail-root]');

        return {
            createUrl: contextRoot?.dataset.createUrl || '/c-portal/tickets/create',
            storeUrl: contextRoot?.dataset.storeUrl || '/c-portal/tickets',
            editUrlTemplate: contextRoot?.dataset.editUrlTemplate || '/c-portal/tickets/__TICKET__/edit',
            updateUrlTemplate: contextRoot?.dataset.updateUrlTemplate || '/c-portal/tickets/__TICKET__',
        };
    };

    if (attachmentsInput) {
        attachmentsInput.addEventListener('change', () => {
            const incoming = Array.from(attachmentsInput.files || []);
            if (incoming.length) {
                selectedFiles = selectedFiles.concat(incoming).slice(0, 5);
                renderSelectedFiles();
            }
            attachmentsInput.value = '';
        });
    }

    const openCreateModal = async (triggerEl) => {
        const urls = resolveUrls(triggerEl);
        const preselectedProjectId = triggerEl.dataset.projectId || '';
        const requestUrl = new URL(urls.createUrl, window.location.origin);
        if (preselectedProjectId) {
            requestUrl.searchParams.set('project_id', preselectedProjectId);
        }

        currentMode = 'create';
        currentActionUrl = urls.storeUrl;
        resetFormState();
        openModalShell();

        try {
            const response = await fetch(requestUrl.toString(), {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (handleExpiredSession(response)) return;

            const result = await response.json();
            if (!response.ok || !result.status) {
                throw new Error(result.message || 'Unable to load ticket form.');
            }

            const data = result.data || {};
            const projects = data.projects || [];
            const categories = data.categories || [];
            const priorities = data.priorities || [];
            const defaults = data.defaults || {};

            if (titleEl) titleEl.textContent = 'Create Ticket';
            if (submitLabel) submitLabel.textContent = 'Create Ticket';

            projectSelectWrap?.classList.remove('hidden');
            projectRequiredMark?.classList.remove('hidden');
            projectReadonly?.classList.add('hidden');
            projectSelect.disabled = false;

            populateSelect(projectSelect, projects, {
                placeholder: projects.length ? 'Select project' : 'No eligible projects available',
                selectedValue: defaults.project_id ?? '',
                mapOption: (p) => ({ value: p.id, label: `${p.name} (${p.project_code})` }),
            });

            populateSelect(categorySelect, categories, {
                placeholder: 'Select category',
                selectedValue: defaults.category_id ?? '',
                mapOption: (c) => ({ value: c.id, label: c.name }),
            });

            populateSelect(prioritySelect, priorities, {
                placeholder: null,
                selectedValue: defaults.priority || 'medium',
                mapOption: (pr) => ({ value: pr.value, label: pr.label }),
            });

            showModalContent();

            if (!projects.length) {
                showAlert('No eligible active projects are available for creating a ticket.');
            } else if (!categories.length) {
                showAlert('No active ticket categories are configured.');
            }

            subjectInput.focus();
        } catch (error) {
            showModalContent();
            showAlert(error.message || 'Unable to load ticket form.');
        }
    };

    const openEditModal = async (triggerEl, ticketId) => {
        const urls = resolveUrls(triggerEl);
        const editUrl = urls.editUrlTemplate.replace('__TICKET__', String(ticketId));

        currentMode = 'edit';
        currentActionUrl = urls.updateUrlTemplate.replace('__TICKET__', String(ticketId));
        resetFormState();
        openModalShell();

        try {
            const response = await fetch(editUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (handleExpiredSession(response)) return;

            const result = await response.json();
            if (!response.ok || !result.status) {
                throw new Error(result.message || 'This ticket can no longer be edited.');
            }

            const data = result.data || {};
            const ticket = data.ticket || {};
            const categories = data.categories || [];
            const priorities = data.priorities || [];

            if (titleEl) titleEl.textContent = `Edit Ticket — ${ticket.ticket_number || ''}`;
            if (submitLabel) submitLabel.textContent = 'Save Changes';

            projectSelectWrap?.classList.add('hidden');
            projectRequiredMark?.classList.add('hidden');
            projectSelect.disabled = true;
            if (projectReadonly) {
                const proj = ticket.project || {};
                projectReadonly.textContent = proj.name ? `${proj.name} (${proj.project_code || ''})` : '—';
                projectReadonly.classList.remove('hidden');
            }

            populateSelect(categorySelect, categories, {
                placeholder: 'Select category',
                selectedValue: ticket.category_id ?? '',
                mapOption: (c) => ({ value: c.id, label: c.name }),
            });

            populateSelect(prioritySelect, priorities, {
                placeholder: null,
                selectedValue: ticket.priority || 'medium',
                mapOption: (pr) => ({ value: pr.value, label: pr.label }),
            });

            subjectInput.value = ticket.subject || '';
            renderExistingAttachments(ticket.attachments || []);

            showModalContent();
            if (quill) {
                quill.setContents([]);
                const delta = quill.clipboard.convert({ html: ticket.description || '' });
                quill.setContents(delta, 'silent');
            }

            subjectInput.focus();
        } catch (error) {
            closeModal();
            Alert.error(error.message || 'This ticket can no longer be edited.');
        }
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (isSubmitting) return;

        clearErrors();

        const htmlContent = quill ? quill.root.innerHTML : '';
        const plainContent = quill ? quill.getText().trim() : '';
        descriptionInput.value = plainContent === '' ? '' : htmlContent;

        const formData = new FormData();
        if (currentMode === 'edit') {
            formData.append('_method', 'PUT');
            removedAttachmentIds.forEach((id) => {
                formData.append('removed_attachment_ids[]', String(id));
            });
        } else if (projectSelect.value) {
            formData.append('project_id', projectSelect.value);
        }

        if (categorySelect.value) {
            formData.append('category_id', categorySelect.value);
        }
        formData.append('subject', subjectInput.value.trim());
        formData.append('description', descriptionInput.value);
        if (prioritySelect.value) {
            formData.append('priority', prioritySelect.value);
        }
        selectedFiles.forEach((file) => {
            formData.append('attachments[]', file);
        });

        isSubmitting = true;
        if (submitBtn) submitBtn.disabled = true;
        if (submitLabel) {
            submitLabel.textContent = currentMode === 'edit' ? 'Saving...' : 'Creating...';
        }

        try {
            const response = await fetch(currentActionUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: formData,
            });

            if (handleExpiredSession(response)) return;

            const result = await response.json().catch(() => ({}));

            if (response.status === 422) {
                showFieldErrors(result.errors || {});
                if (result.message) {
                    showAlert(result.message);
                }
                return;
            }

            if (!response.ok || !result.status) {
                throw new Error(result.message || 'Unable to save ticket.');
            }

            const successMessage = result.message || (currentMode === 'edit' ? 'Ticket updated successfully.' : 'Ticket created successfully.');
            closeModal();
            Alert.success(successMessage);

            document.dispatchEvent(new CustomEvent('cp:ticket-saved', {
                detail: { mode: currentMode, data: result.data || {} },
            }));
        } catch (error) {
            showAlert(error.message || 'Unable to save ticket.');
        } finally {
            isSubmitting = false;
            if (submitBtn) submitBtn.disabled = false;
            if (submitLabel) {
                submitLabel.textContent = currentMode === 'edit' ? 'Save Changes' : 'Create Ticket';
            }
        }
    });

    document.addEventListener('click', (event) => {
        const createBtn = event.target.closest('[data-cp-ticket-create-trigger]');
        if (createBtn) {
            event.preventDefault();
            openCreateModal(createBtn);
            return;
        }

        const editBtn = event.target.closest('[data-cp-ticket-edit-trigger]');
        if (editBtn) {
            event.preventDefault();
            const ticketId = editBtn.getAttribute('data-cp-ticket-edit-trigger');
            if (ticketId) {
                openEditModal(editBtn, ticketId);
            }
            return;
        }

        if (event.target.closest('[data-cp-ticket-modal-close]')) {
            event.preventDefault();
            closeModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });
}
