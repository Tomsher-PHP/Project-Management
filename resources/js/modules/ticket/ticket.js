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

function createQuillInstance(editorEl, placeholder) {
    if (!editorEl || !window.Quill) {
        return null;
    }

    return new window.Quill(editorEl, {
        theme: 'snow',
        placeholder,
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

function handleSessionExpired(response) {
    if (response.status === 401 || response.status === 419) {
        window.location.href = '/login';
        return true;
    }
    return false;
}

export function initTicketFormModal(root, onSaved, options = {}) {
    const fixedProject = options.fixedProject || null;
    const createUrl = root.dataset.createUrl;
    const storeUrl = root.dataset.storeUrl;
    const editUrlTemplate = root.dataset.editUrlTemplate;
    const updateUrlTemplate = root.dataset.updateUrlTemplate;

    const modal = root.querySelector('[data-ticket-modal]');
    if (!modal) {
        return { openCreateModal: () => {}, openEditModal: () => {} };
    }

    const modalLoading = modal.querySelector('[data-ticket-modal-loading]');
    const modalContent = modal.querySelector('[data-ticket-modal-content]');
    const modalTitle = modal.querySelector('[data-ticket-modal-title]');
    const modalSubtitle = modal.querySelector('[data-ticket-modal-subtitle]');
    const form = modal.querySelector('[data-ticket-form]');
    const formAlert = modal.querySelector('[data-ticket-form-alert]');

    const projectCreateGroup = modal.querySelector('[data-ticket-project-create-group]');
    const projectSelect = modal.querySelector('[data-ticket-project-select]');
    const projectReadonlyGroup = modal.querySelector('[data-ticket-project-readonly-group]');
    const projectReadonlyEl = modal.querySelector('[data-ticket-project-readonly]');
    const customerDisplayEl = modal.querySelector('[data-ticket-customer-display]');

    const categorySelect = modal.querySelector('[data-ticket-category-select]');
    const prioritySelect = modal.querySelector('[data-ticket-priority-select]');
    const subjectInput = modal.querySelector('[data-ticket-subject-input]');

    const descriptionCreateGroup = modal.querySelector('[data-ticket-description-create-group]');
    const descriptionEditorEl = modal.querySelector('[data-ticket-description-editor]');
    const descriptionReadonlyGroup = modal.querySelector('[data-ticket-description-readonly-group]');
    const descriptionReadonlyEl = modal.querySelector('[data-ticket-description-readonly]');

    const attachmentsCreateGroup = modal.querySelector('[data-ticket-attachments-create-group]');
    const attachmentsInput = modal.querySelector('[data-ticket-attachments-input]');
    const selectedFilesBox = modal.querySelector('[data-ticket-selected-files]');
    const attachmentsReadonlyGroup = modal.querySelector('[data-ticket-attachments-readonly-group]');
    const existingAttachmentsBox = modal.querySelector('[data-ticket-existing-attachments]');

    const submitBtn = modal.querySelector('[data-ticket-submit]');
    const submitLabel = modal.querySelector('[data-ticket-submit-label]');

    let mode = 'create';
    let editingTicketId = null;
    let descriptionQuill = null;
    let selectedFiles = [];
    let isSubmitting = false;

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
        if (isSubmitting) return;
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
        modalLoading?.classList.add('hidden');
        modalContent?.classList.add('hidden');
        resetModalFields();
    };

    const openCreateModal = async () => {
        if (!createUrl) return;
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
            if (handleSessionExpired(response)) return;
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

            if (fixedProject) {
                projectCreateGroup?.classList.add('hidden');
                projectReadonlyGroup?.classList.remove('hidden');
                if (projectReadonlyEl) {
                    projectReadonlyEl.textContent = `${fixedProject.name || '—'} (${fixedProject.projectCode || '—'})`;
                }
                if (customerDisplayEl) {
                    customerDisplayEl.textContent = fixedProject.customerName || '—';
                }
            } else {
                projectCreateGroup?.classList.remove('hidden');
                projectReadonlyGroup?.classList.add('hidden');
            }
            descriptionCreateGroup?.classList.remove('hidden');
            descriptionReadonlyGroup?.classList.add('hidden');
            attachmentsCreateGroup?.classList.remove('hidden');
            attachmentsReadonlyGroup?.classList.add('hidden');

            showModalContent();
            if (!descriptionQuill) {
                descriptionQuill = createQuillInstance(descriptionEditorEl, 'Describe the issue...');
            }
        } catch (error) {
            closeModal();
            Alert.error(error.message || 'Unable to load ticket form.');
        }
    };

    const openEditModal = async (ticketId) => {
        if (!editUrlTemplate) return;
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
            if (handleSessionExpired(response)) return;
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
        projectSelect.addEventListener('change', () => {
            if (mode !== 'create' || !customerDisplayEl) return;
            const val = projectSelect.value;
            if (!val) {
                customerDisplayEl.textContent = 'Select a project to derive customer';
                return;
            }
            const optionData = projectSelect.tomselect?.options?.[val];
            customerDisplayEl.textContent = optionData?.customer_name || 'Customer linked to selected project';
        });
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

    modal.querySelectorAll('[data-ticket-modal-close]').forEach((btn) => {
        btn.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });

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
                const submittedProjectId = fixedProject?.id ? String(fixedProject.id) : (projectSelect?.value || '');

                formData.append('project_id', submittedProjectId);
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

                if (handleSessionExpired(response)) return;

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
                if (typeof onSaved === 'function') {
                    await onSaved();
                }
            } catch (error) {
                Alert.error(error.message || 'Unable to save ticket.');
            } finally {
                isSubmitting = false;
                if (submitBtn) submitBtn.disabled = false;
                if (submitLabel) submitLabel.textContent = mode === 'edit' ? 'Save Changes' : 'Create Ticket';
            }
        });
    }

    return { openCreateModal, openEditModal };
}

function initAdministratorTicketsPage() {
    const root = document.querySelector('[data-ticket-page-root]');
    if (!root || root.dataset.ticketPageInitialized === 'true') {
        return;
    }

    root.dataset.ticketPageInitialized = 'true';

    const indexUrl = root.dataset.indexUrl;
    const summaryContainer = root.querySelector('[data-ticket-summary-container]');
    const listContainer = root.querySelector('[data-ticket-list-container]');

    const refreshListing = async (targetUrl = window.location.href) => {
        try {
            const response = await fetch(targetUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (handleSessionExpired(response)) return;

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

    const modalApi = initTicketFormModal(root, () => refreshListing(window.location.href));

    root.addEventListener('click', (event) => {
        const createBtn = event.target.closest('[data-ticket-create-trigger]');
        if (createBtn) {
            modalApi.openCreateModal();
            return;
        }

        const editBtn = event.target.closest('[data-ticket-edit-trigger]');
        if (editBtn) {
            const ticketId = editBtn.getAttribute('data-ticket-edit-trigger');
            if (ticketId) {
                modalApi.openEditModal(ticketId);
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
        const indexPathname = indexUrl
            ? new URL(indexUrl, window.location.origin).pathname
            : window.location.pathname;

        listContainer.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (!link) return;
            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;

            const resolvedUrl = new URL(href, window.location.href);
            if (resolvedUrl.pathname !== indexPathname) {
                return;
            }

            event.preventDefault();
            refreshListing(resolvedUrl.toString());
        });
    }
}

function initAdministratorTicketDetailPage() {
    const root = document.querySelector('[data-ticket-detail-root]');
    if (!root || root.dataset.ticketDetailInitialized === 'true') {
        return;
    }

    root.dataset.ticketDetailInitialized = 'true';

    const showUrl = root.dataset.showUrl;
    const replyUrl = root.dataset.replyUrl;
    const markReadUrl = root.dataset.markReadUrl;

    const headerContainer = root.querySelector('[data-ticket-detail-header-container]');
    const infoContainer = root.querySelector('[data-ticket-info-container]');
    const descriptionContainer = root.querySelector('[data-ticket-description-container]');
    const conversationContainer = root.querySelector('[data-ticket-conversation-container]');
    const replyContainer = root.querySelector('[data-ticket-reply-container]');
    const timelineContainer = root.querySelector('[data-ticket-timeline-container]');

    let replyQuill = null;
    let replySelectedFiles = [];
    let isSubmittingReply = false;

    const acknowledgeUnread = async (acknowledgeInitial, messageIds) => {
        if (!markReadUrl) return;
        if (!acknowledgeInitial && (!Array.isArray(messageIds) || !messageIds.length)) {
            return;
        }

        try {
            const response = await fetch(markReadUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({
                    acknowledge_initial: Boolean(acknowledgeInitial),
                    message_ids: Array.isArray(messageIds) ? messageIds : [],
                }),
            });

            if (!response.ok) return;

            const result = await response.json().catch(() => ({}));
            if (result.status && result.data && typeof result.data.unread_count !== 'undefined') {
                updateSidebarUnreadBadge(result.data.unread_count);
            }
        } catch {
            // Non-blocking read acknowledgment
        }
    };

    const bindReplyForm = () => {
        if (!replyContainer) return;

        const replyForm = replyContainer.querySelector('[data-ticket-reply-form]');
        const typeSelect = replyContainer.querySelector('[data-ticket-reply-type-select]');
        const visibilityHint = replyContainer.querySelector('[data-ticket-reply-visibility-hint]');
        const replyEditorEl = replyContainer.querySelector('[data-ticket-reply-editor]');
        const replyAlert = replyContainer.querySelector('[data-ticket-reply-alert]');
        const replyAttachmentsInput = replyContainer.querySelector('[data-ticket-reply-attachments-input]');
        const replySelectedFilesBox = replyContainer.querySelector('[data-ticket-reply-selected-files]');
        const replySubmitBtn = replyContainer.querySelector('[data-ticket-reply-submit]');
        const replySubmitLabel = replyContainer.querySelector('[data-ticket-reply-submit-label]');

        replyQuill = createQuillInstance(replyEditorEl, 'Write your reply or internal note...');
        replySelectedFiles = [];

        if (typeSelect && window.TomSelect && !typeSelect.tomselect) {
            new window.TomSelect(typeSelect, {
                create: false,
                controlInput: null,
                allowEmptyOption: false,
            });
        }

        const syncReplyTypeUi = () => {
            if (!typeSelect) return;
            const isInternal = typeSelect.value === 'internal_note';
            if (visibilityHint) {
                visibilityHint.textContent = isInternal
                    ? 'This note is visible only to internal employees.'
                    : 'This reply will be visible to the customer.';
            }
            if (replySubmitLabel && !isSubmittingReply) {
                replySubmitLabel.textContent = isInternal ? 'Add Internal Note' : 'Send Reply';
            }
        };

        if (typeSelect) {
            typeSelect.addEventListener('change', syncReplyTypeUi);
            syncReplyTypeUi();
        }

        if (replyAttachmentsInput) {
            const redrawReplyFiles = () => {
                renderSelectedFiles(replySelectedFilesBox, replySelectedFiles, (index) => {
                    replySelectedFiles.splice(index, 1);
                    redrawReplyFiles();
                });
            };

            replyAttachmentsInput.addEventListener('change', () => {
                const incoming = Array.from(replyAttachmentsInput.files || []);
                if (incoming.length) {
                    replySelectedFiles = replySelectedFiles.concat(incoming).slice(0, 5);
                    redrawReplyFiles();
                }
                replyAttachmentsInput.value = '';
            });
        }

        if (replyForm && replyUrl) {
            replyForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (isSubmittingReply) return;

                if (replyAlert) {
                    replyAlert.textContent = '';
                    replyAlert.classList.add('hidden');
                }
                replyForm.querySelectorAll('[data-ticket-reply-error-for]').forEach((el) => {
                    el.textContent = '';
                    el.classList.add('hidden');
                });

                const messageType = typeSelect?.value || 'staff_reply';
                const htmlBody = replyQuill ? replyQuill.root.innerHTML : '';
                const plainBody = replyQuill ? replyQuill.getText().trim() : '';

                const formData = new FormData();
                formData.append('message_type', messageType);
                formData.append('body', plainBody === '' ? '' : htmlBody);
                replySelectedFiles.forEach((file) => {
                    formData.append('attachments[]', file);
                });

                isSubmittingReply = true;
                if (replySubmitBtn) replySubmitBtn.disabled = true;
                if (replySubmitLabel) replySubmitLabel.textContent = 'Submitting...';

                try {
                    const response = await fetch(replyUrl, {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': getCsrfToken(),
                        },
                        body: formData,
                    });

                    if (handleSessionExpired(response)) return;

                    const result = await response.json().catch(() => ({}));

                    if (response.status === 422) {
                        Object.entries(result.errors || {}).forEach(([field, messages]) => {
                            const normalized = field.startsWith('attachments.') ? 'attachments.0' : field;
                            const errorEl = replyForm.querySelector(`[data-ticket-reply-error-for="${normalized}"]`)
                                || replyForm.querySelector(`[data-ticket-reply-error-for="${field}"]`);
                            if (errorEl) {
                                errorEl.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                                errorEl.classList.remove('hidden');
                            }
                        });
                        if (replyAlert && result.message) {
                            replyAlert.textContent = result.message;
                            replyAlert.classList.remove('hidden');
                        }
                        return;
                    }

                    if (!response.ok || !result.status) {
                        throw new Error(result.message || 'Unable to submit message.');
                    }

                    if (replyQuill) {
                        replyQuill.setContents([]);
                    }
                    replySelectedFiles = [];
                    renderSelectedFiles(replySelectedFilesBox, replySelectedFiles, () => {});
                    Alert.success(result.message || 'Message submitted successfully.');
                    await refreshDetailSections(showUrl, true);
                } catch (error) {
                    Alert.error(error.message || 'Unable to submit message.');
                } finally {
                    isSubmittingReply = false;
                    if (replySubmitBtn) replySubmitBtn.disabled = false;
                    syncReplyTypeUi();
                }
            });
        }
    };

    const refreshDetailSections = async (targetUrl = showUrl, jumpToLastMessagesPage = false) => {
        if (!targetUrl) return;

        try {
            const response = await fetch(targetUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (handleSessionExpired(response)) return;

            const result = await response.json();
            if (!response.ok || !result.status) return;

            const data = result.data || {};
            if (jumpToLastMessagesPage && Number(data.messages_last_page) > 1 && targetUrl === showUrl) {
                const separator = showUrl.includes('?') ? '&' : '?';
                await refreshDetailSections(`${showUrl}${separator}messages_page=${data.messages_last_page}`, false);
                return;
            }

            if (headerContainer && typeof data.header_html === 'string') {
                headerContainer.innerHTML = data.header_html;
            }
            if (infoContainer && typeof data.info_html === 'string') {
                infoContainer.innerHTML = data.info_html;
            }
            if (descriptionContainer && typeof data.description_html === 'string') {
                descriptionContainer.innerHTML = data.description_html;
            }
            if (conversationContainer && typeof data.conversation_html === 'string') {
                conversationContainer.innerHTML = data.conversation_html;
                if (jumpToLastMessagesPage || targetUrl.includes('messages_page=')) {
                    const scrollBox = conversationContainer.querySelector('[data-ticket-conversation-scroll]');
                    if (scrollBox) {
                        scrollBox.scrollTop = scrollBox.scrollHeight;
                    }
                }
            }
            if (replyContainer && typeof data.reply_html === 'string') {
                replyContainer.innerHTML = data.reply_html;
                bindReplyForm();
            }
            if (timelineContainer && typeof data.timeline_html === 'string') {
                timelineContainer.innerHTML = data.timeline_html;
            }

            if (data.unread) {
                acknowledgeUnread(data.unread.acknowledge_initial, data.unread.message_ids);
            }
        } catch (error) {
            console.error(error);
        }
    };

    const modalApi = initTicketFormModal(root, () => refreshDetailSections(showUrl));

    // --- Assignment Modal ---
    const assignmentModal = root.querySelector('[data-ticket-assignment-modal]');
    const assignmentLoading = assignmentModal?.querySelector('[data-ticket-assignment-loading]');
    const assignmentContent = assignmentModal?.querySelector('[data-ticket-assignment-content]');
    const assignmentForm = assignmentModal?.querySelector('[data-ticket-assignment-form]');
    const assignmentAlert = assignmentModal?.querySelector('[data-ticket-assignment-alert]');
    const assignmentIneligibleNote = assignmentModal?.querySelector('[data-ticket-assignment-ineligible-note]');
    const assignmentSelect = assignmentModal?.querySelector('[data-ticket-assignment-select]');
    const assignmentSubmitBtn = assignmentModal?.querySelector('[data-ticket-assignment-submit]');
    const assignmentSubmitLabel = assignmentModal?.querySelector('[data-ticket-assignment-submit-label]');
    let currentAssignedId = null;
    let isSubmittingAssignment = false;

    const closeAssignmentModal = () => {
        if (!assignmentModal || isSubmittingAssignment) return;
        assignmentModal.classList.add('hidden');
        assignmentModal.setAttribute('aria-hidden', 'true');
        assignmentLoading?.classList.add('hidden');
        assignmentContent?.classList.add('hidden');
    };

    const openAssignmentModal = async () => {
        const optionsUrl = root.dataset.assignmentOptionsUrl;
        if (!assignmentModal || !optionsUrl) return;

        if (assignmentAlert) {
            assignmentAlert.textContent = '';
            assignmentAlert.classList.add('hidden');
        }
        if (assignmentIneligibleNote) {
            assignmentIneligibleNote.textContent = '';
            assignmentIneligibleNote.classList.add('hidden');
        }
        assignmentForm?.querySelectorAll('[data-ticket-assignment-error-for]').forEach((el) => {
            el.textContent = '';
            el.classList.add('hidden');
        });

        assignmentModal.classList.remove('hidden');
        assignmentModal.setAttribute('aria-hidden', 'false');
        assignmentLoading?.classList.remove('hidden');
        assignmentContent?.classList.add('hidden');

        try {
            const response = await fetch(optionsUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (handleSessionExpired(response)) return;
            const result = await response.json();
            if (!response.ok || !result.status) {
                throw new Error(result.message || 'Unable to load assignment options.');
            }

            const data = result.data || {};
            const current = data.current_assignee || null;
            currentAssignedId = current ? String(current.id) : '';

            const options = [{ value: '', label: 'Unassigned' }].concat(
                (data.eligible_assignees || []).map((u) => ({
                    value: u.id,
                    label: u.project_role ? `${u.name} (${u.project_role.replace('_', ' ')})` : u.name,
                }))
            );

            setSelectOptions(assignmentSelect, options, current && current.is_eligible ? current.id : '');

            if (current && !current.is_eligible && assignmentIneligibleNote) {
                assignmentIneligibleNote.textContent = `Current assignee "${current.name}" is no longer an active eligible project member. Select an eligible member or Unassigned.`;
                assignmentIneligibleNote.classList.remove('hidden');
            }

            assignmentLoading?.classList.add('hidden');
            assignmentContent?.classList.remove('hidden');
        } catch (error) {
            closeAssignmentModal();
            Alert.error(error.message || 'Unable to load assignment options.');
        }
    };

    if (assignmentModal) {
        assignmentModal.querySelectorAll('[data-ticket-assignment-modal-close]').forEach((btn) => {
            btn.addEventListener('click', closeAssignmentModal);
        });
    }

    if (assignmentForm) {
        assignmentForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (isSubmittingAssignment) return;

            const updateUrl = root.dataset.assignmentUpdateUrl;
            if (!updateUrl) return;

            const selectedVal = assignmentSelect?.value || '';
            if (currentAssignedId && selectedVal === '') {
                const decision = await Alert.confirm({
                    title: 'Remove Assignment',
                    text: 'Are you sure you want to remove the current ticket assignment?',
                    icon: 'warning',
                    confirmText: 'Remove Assignment',
                    cancelText: 'Cancel',
                });
                if (!decision.isConfirmed) return;
            }

            isSubmittingAssignment = true;
            if (assignmentSubmitBtn) assignmentSubmitBtn.disabled = true;
            if (assignmentSubmitLabel) assignmentSubmitLabel.textContent = 'Saving...';

            try {
                const response = await fetch(updateUrl, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify({
                        assigned_to: selectedVal === '' ? null : Number(selectedVal),
                    }),
                });
                if (handleSessionExpired(response)) return;
                const result = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    Object.entries(result.errors || {}).forEach(([field, messages]) => {
                        const errorEl = assignmentForm.querySelector(`[data-ticket-assignment-error-for="${field}"]`);
                        if (errorEl) {
                            errorEl.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                            errorEl.classList.remove('hidden');
                        }
                    });
                    if (assignmentAlert && result.message) {
                        assignmentAlert.textContent = result.message;
                        assignmentAlert.classList.remove('hidden');
                    }
                    return;
                }

                if (!response.ok || !result.status) {
                    throw new Error(result.message || 'Unable to update ticket assignment.');
                }

                isSubmittingAssignment = false;
                closeAssignmentModal();
                Alert.success(result.message || 'Ticket assignment updated.');
                await refreshDetailSections(showUrl);
            } catch (error) {
                Alert.error(error.message || 'Unable to update ticket assignment.');
            } finally {
                isSubmittingAssignment = false;
                if (assignmentSubmitBtn) assignmentSubmitBtn.disabled = false;
                if (assignmentSubmitLabel) assignmentSubmitLabel.textContent = 'Save Assignment';
            }
        });
    }

    // --- Status Modal ---
    const statusModal = root.querySelector('[data-ticket-status-modal]');
    const statusLoading = statusModal?.querySelector('[data-ticket-status-loading]');
    const statusContent = statusModal?.querySelector('[data-ticket-status-content]');
    const statusForm = statusModal?.querySelector('[data-ticket-status-form]');
    const statusAlert = statusModal?.querySelector('[data-ticket-status-alert]');
    const statusCurrentEl = statusModal?.querySelector('[data-ticket-status-current]');
    const statusSelect = statusModal?.querySelector('[data-ticket-status-select]');
    const statusReasonGroup = statusModal?.querySelector('[data-ticket-status-reason-group]');
    const statusReasonInput = statusModal?.querySelector('[data-ticket-status-reason-input]');
    const statusSubmitBtn = statusModal?.querySelector('[data-ticket-status-submit]');
    const statusSubmitLabel = statusModal?.querySelector('[data-ticket-status-submit-label]');
    let statusOptionsMap = {};
    let isSubmittingStatus = false;

    const syncStatusReasonField = () => {
        if (!statusSelect || !statusReasonGroup) return;
        const meta = statusOptionsMap[statusSelect.value];
        const requiresReason = Boolean(meta?.requires_reason);
        statusReasonGroup.classList.toggle('hidden', !requiresReason);
        if (!requiresReason && statusReasonInput) {
            statusReasonInput.value = '';
        }
    };

    const closeStatusModal = () => {
        if (!statusModal || isSubmittingStatus) return;
        statusModal.classList.add('hidden');
        statusModal.setAttribute('aria-hidden', 'true');
        statusLoading?.classList.add('hidden');
        statusContent?.classList.add('hidden');
        if (statusReasonInput) statusReasonInput.value = '';
    };

    const openStatusModal = async (preselectedStatusId = '') => {
        const optionsUrl = root.dataset.statusOptionsUrl;
        if (!statusModal || !optionsUrl) return;

        if (statusAlert) {
            statusAlert.textContent = '';
            statusAlert.classList.add('hidden');
        }
        statusForm?.querySelectorAll('[data-ticket-status-error-for]').forEach((el) => {
            el.textContent = '';
            el.classList.add('hidden');
        });
        if (statusReasonInput) statusReasonInput.value = '';

        statusModal.classList.remove('hidden');
        statusModal.setAttribute('aria-hidden', 'false');
        statusLoading?.classList.remove('hidden');
        statusContent?.classList.add('hidden');

        try {
            const response = await fetch(optionsUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (handleSessionExpired(response)) return;
            const result = await response.json();
            if (!response.ok || !result.status) {
                throw new Error(result.message || 'Unable to load available statuses.');
            }

            const data = result.data || {};
            if (statusCurrentEl) {
                statusCurrentEl.textContent = data.current_status?.name || '—';
            }

            statusOptionsMap = {};
            const options = (data.available_statuses || []).map((s) => {
                statusOptionsMap[String(s.id)] = s;
                return { value: s.id, label: s.name };
            });

            setSelectOptions(statusSelect, [{ value: '', label: 'Select status' }].concat(options), preselectedStatusId || '');
            syncStatusReasonField();

            statusLoading?.classList.add('hidden');
            statusContent?.classList.remove('hidden');
        } catch (error) {
            closeStatusModal();
            Alert.error(error.message || 'Unable to load available statuses.');
        }
    };

    if (statusSelect) {
        statusSelect.addEventListener('change', syncStatusReasonField);
    }

    if (statusModal) {
        statusModal.querySelectorAll('[data-ticket-status-modal-close]').forEach((btn) => {
            btn.addEventListener('click', closeStatusModal);
        });
    }

    if (statusForm) {
        statusForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (isSubmittingStatus) return;

            const updateUrl = root.dataset.statusUpdateUrl;
            if (!updateUrl) return;

            if (statusAlert) {
                statusAlert.textContent = '';
                statusAlert.classList.add('hidden');
            }
            statusForm.querySelectorAll('[data-ticket-status-error-for]').forEach((el) => {
                el.textContent = '';
                el.classList.add('hidden');
            });

            const selectedStatusId = statusSelect?.value || '';
            const selectedMeta = statusOptionsMap[selectedStatusId];
            if (selectedMeta?.requires_confirmation && selectedMeta?.confirmation_message) {
                const decision = await Alert.confirm({
                    title: 'Confirm Status Change',
                    text: selectedMeta.confirmation_message,
                    icon: 'warning',
                    confirmText: 'Confirm',
                    cancelText: 'Cancel',
                });
                if (!decision.isConfirmed) return;
            }

            isSubmittingStatus = true;
            if (statusSubmitBtn) statusSubmitBtn.disabled = true;
            if (statusSubmitLabel) statusSubmitLabel.textContent = 'Updating...';

            try {
                const response = await fetch(updateUrl, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify({
                        status_id: selectedStatusId ? Number(selectedStatusId) : null,
                        reason: statusReasonInput?.value?.trim() || null,
                    }),
                });
                if (handleSessionExpired(response)) return;
                const result = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    Object.entries(result.errors || {}).forEach(([field, messages]) => {
                        const errorEl = statusForm.querySelector(`[data-ticket-status-error-for="${field}"]`);
                        if (errorEl) {
                            errorEl.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                            errorEl.classList.remove('hidden');
                        }
                    });
                    if (statusAlert && result.message) {
                        statusAlert.textContent = result.message;
                        statusAlert.classList.remove('hidden');
                    }
                    return;
                }

                if (!response.ok || !result.status) {
                    await refreshDetailSections(showUrl);
                    throw new Error(result.message || 'Unable to update ticket status.');
                }

                isSubmittingStatus = false;
                closeStatusModal();
                Alert.success(result.message || 'Ticket status updated.');
                await refreshDetailSections(showUrl);
            } catch (error) {
                Alert.error(error.message || 'Unable to update ticket status.');
            } finally {
                isSubmittingStatus = false;
                if (statusSubmitBtn) statusSubmitBtn.disabled = false;
                if (statusSubmitLabel) statusSubmitLabel.textContent = 'Update Status';
            }
        });
    }

    const closeHeaderDropdowns = () => {
        root.querySelectorAll('[data-ticket-header-menu]').forEach((menu) => {
            menu.classList.add('hidden');
        });
    };

    const submitDirectStatusChange = async (statusId) => {
        const updateUrl = root.dataset.statusUpdateUrl;
        if (!updateUrl || isSubmittingStatus) return;

        isSubmittingStatus = true;
        try {
            const response = await fetch(updateUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({
                    status_id: Number(statusId),
                    reason: null,
                }),
            });
            if (handleSessionExpired(response)) return;

            const result = await response.json().catch(() => ({}));
            if (!response.ok || !result.status) {
                await refreshDetailSections(showUrl);
                throw new Error(result.message || 'Unable to update ticket status.');
            }

            Alert.success(result.message || 'Ticket status updated.');
            await refreshDetailSections(showUrl);
        } catch (error) {
            Alert.error(error.message || 'Unable to update ticket status.');
        } finally {
            isSubmittingStatus = false;
        }
    };

    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-ticket-header-dropdown]')) {
            closeHeaderDropdowns();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        closeHeaderDropdowns();
        if (assignmentModal && !assignmentModal.classList.contains('hidden')) {
            closeAssignmentModal();
        }
        if (statusModal && !statusModal.classList.contains('hidden')) {
            closeStatusModal();
        }
    });

    root.addEventListener('click', async (event) => {
        const headerTrigger = event.target.closest('[data-ticket-header-trigger]');
        if (headerTrigger) {
            const dropdown = headerTrigger.closest('[data-ticket-header-dropdown]');
            const menu = dropdown?.querySelector('[data-ticket-header-menu]');
            if (menu) {
                menu.classList.toggle('hidden');
            }
            return;
        }

        const headerStatusOption = event.target.closest('[data-ticket-header-status-option]');
        if (headerStatusOption) {
            closeHeaderDropdowns();
            const statusId = headerStatusOption.getAttribute('data-status-id');
            const requiresReason = headerStatusOption.getAttribute('data-requires-reason') === '1';
            const requiresConfirmation = headerStatusOption.getAttribute('data-requires-confirmation') === '1';
            const confirmationMessage = headerStatusOption.getAttribute('data-confirmation-message') || '';

            if (!statusId) return;

            if (requiresReason) {
                openStatusModal(statusId);
                return;
            }

            if (requiresConfirmation && confirmationMessage) {
                const decision = await Alert.confirm({
                    title: 'Confirm Status Change',
                    text: confirmationMessage,
                    icon: 'warning',
                    confirmText: 'Confirm',
                    cancelText: 'Cancel',
                });
                if (!decision.isConfirmed) return;
            }

            await submitDirectStatusChange(statusId);
            return;
        }

        const editBtn = event.target.closest('[data-ticket-edit-trigger]');
        if (editBtn) {
            const ticketId = editBtn.getAttribute('data-ticket-edit-trigger');
            if (ticketId) {
                modalApi.openEditModal(ticketId);
            }
            return;
        }

        if (event.target.closest('[data-ticket-assignment-trigger]')) {
            openAssignmentModal();
            return;
        }

        if (event.target.closest('[data-ticket-status-trigger]')) {
            openStatusModal();
        }
    });

    if (conversationContainer) {
        conversationContainer.addEventListener('click', (event) => {
            const pageLink = event.target.closest('a[href]');
            if (!pageLink) return;
            const href = pageLink.getAttribute('href');
            if (!href || !href.includes('messages_page=')) return;
            event.preventDefault();
            refreshDetailSections(href);
        });
    }

    bindReplyForm();

    // Acknowledge unread customer communication rendered on initial load
    const initialAck = root.dataset.acknowledgeInitial === '1';
    let initialMessageIds = [];
    try {
        initialMessageIds = JSON.parse(root.dataset.unreadMessageIds || '[]');
    } catch {
        initialMessageIds = [];
    }
    acknowledgeUnread(initialAck, initialMessageIds);
}

document.addEventListener('DOMContentLoaded', () => {
    initAdministratorTicketsPage();
    initAdministratorTicketDetailPage();
});
