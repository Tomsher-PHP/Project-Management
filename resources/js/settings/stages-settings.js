document.addEventListener('DOMContentLoaded', function () {
    const configEl = document.getElementById('stage-templates-config');
    const panel = document.querySelector('[data-stage-template-panel]');

    if (!configEl || !panel) {
        return;
    }

    let config = {};
    try {
        config = JSON.parse(configEl.textContent || '{}');
    } catch {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const libraryTable = document.querySelector('[data-stage-library-list], [data-stage-library-table]');
    const selectEl = panel.querySelector('[data-stage-template-select]');
    const createBtn = panel.querySelector('[data-stage-template-create]');
    const editBtn = panel.querySelector('[data-stage-template-edit]');
    const deleteBtn = panel.querySelector('[data-stage-template-delete]');
    const titleEl = panel.querySelector('[data-stage-template-title]');
    const descEl = panel.querySelector('[data-stage-template-description]');
    const defaultBadge = panel.querySelector('[data-stage-template-default-badge]');
    const inactiveBadge = panel.querySelector('[data-stage-template-inactive-badge]');
    const dirtyBadge = panel.querySelector('[data-stage-template-dirty-badge]');
    const countEl = panel.querySelector('[data-template-stage-count]');
    const workspace = panel.querySelector('[data-template-stage-workspace]');
    const emptyEl = panel.querySelector('[data-template-stage-empty]');
    const dropzoneEl = panel.querySelector('[data-template-stage-dropzone]');
    const saveBtn = panel.querySelector('[data-template-stage-save]');
    const cardPrototype = document.getElementById('stage-template-card-prototype');

    const modal = document.getElementById('stage-template-modal');
    const modalTitle = modal?.querySelector('[data-stage-template-modal-title]');
    const modalForm = modal?.querySelector('[data-stage-template-form]');
    const modalSubmitBtn = modal?.querySelector('[data-stage-template-submit]');
    const initialStagesWrapper = modal?.querySelector('[data-stage-template-initial-stages-wrapper]');
    const nameInput = modalForm?.querySelector('input[name="name"]');
    const descInput = modalForm?.querySelector('textarea[name="description"]');
    const isActiveInput = modalForm?.querySelector('input[name="is_active"]');
    const isDefaultInput = modalForm?.querySelector('input[name="is_default"]');

    let templates = Array.isArray(config.templates) ? config.templates : [];
    let selectedTemplateId = config.selectedTemplateId ? Number(config.selectedTemplateId) : (templates[0]?.id ?? null);
    let isDirty = false;
    let modalMode = 'create';
    let editingTemplateId = null;

    let draggedLibraryStage = null;
    let draggedWorkspaceCard = null;
    let handleCard = null;

    const notifySuccess = (message) => {
        if (window.Alert?.success) {
            window.Alert.success(message);
        }
    };

    const notifyError = (message) => {
        if (window.Alert?.error) {
            window.Alert.error(message);
        } else {
            window.alert(message);
        }
    };

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const getSelectedTemplate = () => templates.find((t) => Number(t.id) === Number(selectedTemplateId)) || null;

    const setDirty = (dirty) => {
        isDirty = Boolean(dirty);
        if (dirtyBadge) {
            dirtyBadge.classList.toggle('hidden', !isDirty);
        }
        if (saveBtn) {
            const template = getSelectedTemplate();
            const cardCount = workspace?.querySelectorAll('[data-template-stage-card]').length || 0;
            saveBtn.disabled = !template || !isDirty || cardCount < 1;
        }
    };

    const updateUrlTemplateParam = (templateId) => {
        try {
            const url = new URL(window.location.href);
            if (templateId) {
                url.searchParams.set('template_id', String(templateId));
            } else {
                url.searchParams.delete('template_id');
            }
            window.history.replaceState({}, '', url.toString());
        } catch {
            // Ignore history errors
        }
    };

    const buildStageCard = (item, index) => {
        if (!cardPrototype?.content?.firstElementChild) {
            return null;
        }

        const card = cardPrototype.content.firstElementChild.cloneNode(true);
        card.setAttribute('draggable', 'false');
        card.setAttribute('data-stage-id', String(item.project_stage_id));

        const orderEl = card.querySelector('[data-template-stage-order]');
        const colorEl = card.querySelector('[data-template-stage-color]');
        const nameEl = card.querySelector('[data-template-stage-name]');
        const codeEl = card.querySelector('[data-template-stage-code]');
        const trashedBadge = card.querySelector('[data-template-stage-trashed-badge]');
        const inactiveBadge = card.querySelector('[data-template-stage-inactive-badge]');

        if (orderEl) orderEl.textContent = String(index + 1);
        if (colorEl) colorEl.style.backgroundColor = item.color || '#9CA3AF';
        if (nameEl) nameEl.textContent = item.name || '';
        if (codeEl) codeEl.textContent = item.code || '--';
        if (trashedBadge) trashedBadge.classList.toggle('hidden', !item.is_trashed);
        if (inactiveBadge) inactiveBadge.classList.toggle('hidden', Boolean(item.is_trashed || item.is_active));

        return card;
    };

    const syncOrderBadgesAndCounts = () => {
        if (!workspace) {
            return;
        }

        const cards = Array.from(workspace.querySelectorAll('[data-template-stage-card]'));
        cards.forEach((card, idx) => {
            const badge = card.querySelector('[data-template-stage-order]');
            if (badge) {
                badge.textContent = String(idx + 1);
            }
        });

        if (countEl) {
            countEl.textContent = String(cards.length);
        }

        const template = getSelectedTemplate();
        if (emptyEl) {
            emptyEl.classList.toggle('hidden', Boolean(template && cards.length > 0));
            if (template && cards.length === 0) {
                emptyEl.textContent = 'Drag active stages from the left to populate this template.';
            } else if (!template) {
                emptyEl.textContent = 'Select a template or create one to configure its stages.';
            }
        }

        if (dropzoneEl) {
            const showDropzone = Boolean(template && config.canEdit);
            dropzoneEl.classList.toggle('hidden', !showDropzone);
            dropzoneEl.classList.toggle('flex', showDropzone);
        }

        if (saveBtn) {
            saveBtn.disabled = !template || !isDirty || cards.length < 1;
        }
    };

    const renderTemplateSelect = () => {
        if (!selectEl) {
            return;
        }

        selectEl.innerHTML = '';
        if (templates.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'No templates created yet';
            selectEl.appendChild(opt);
            selectEl.disabled = true;

            if (selectEl.tomselect) {
                selectEl.tomselect.clear(true);
                selectEl.tomselect.clearOptions();
                selectEl.tomselect.addOption({ value: '', text: 'No templates created yet' });
                selectEl.tomselect.refreshOptions(false);
                selectEl.tomselect.disable();
            }
            return;
        }

        selectEl.disabled = false;
        const options = [];
        templates.forEach((template) => {
            const opt = document.createElement('option');
            opt.value = String(template.id);
            const suffix = `${template.is_default ? ' (Default)' : ''}${!template.is_active ? ' (Inactive)' : ''}`;
            const label = `${template.name}${suffix}`;
            opt.textContent = label;
            opt.selected = Number(template.id) === Number(selectedTemplateId);
            selectEl.appendChild(opt);
            options.push({ value: String(template.id), text: label });
        });

        if (selectEl.tomselect) {
            selectEl.tomselect.enable();
            selectEl.tomselect.clear(true);
            selectEl.tomselect.clearOptions();
            options.forEach((option) => selectEl.tomselect.addOption(option));
            selectEl.tomselect.refreshOptions(false);
            if (selectedTemplateId) {
                selectEl.tomselect.setValue(String(selectedTemplateId), true);
            }
        }
    };

    const renderWorkspace = () => {
        const template = getSelectedTemplate();

        if (titleEl) {
            titleEl.textContent = template ? template.name : 'No Template Selected';
        }
        if (descEl) {
            descEl.textContent = template
                ? (template.description || 'No description provided.')
                : 'Select or create a template to manage its stage order.';
        }
        if (defaultBadge) {
            defaultBadge.classList.toggle('hidden', !(template && template.is_default));
        }
        if (inactiveBadge) {
            inactiveBadge.classList.toggle('hidden', !(template && !template.is_active));
        }
        if (editBtn) {
            editBtn.classList.toggle('pointer-events-none', !template);
            editBtn.classList.toggle('opacity-50', !template);
        }
        if (deleteBtn) {
            deleteBtn.disabled = !template;
            const deleteForm = deleteBtn.closest('form');
            if (deleteForm) {
                deleteForm.setAttribute('action', template ? template.destroy_url : '#');
            }
        }

        if (workspace) {
            workspace.querySelectorAll('[data-template-stage-card]').forEach((el) => el.remove());

            if (template && typeof template.items_html === 'string' && template.items_html.trim() !== '') {
                const fragmentWrapper = document.createElement('div');
                fragmentWrapper.innerHTML = template.items_html;
                Array.from(fragmentWrapper.children).forEach((card) => {
                    if (dropzoneEl) {
                        workspace.insertBefore(card, dropzoneEl);
                    } else {
                        workspace.appendChild(card);
                    }
                });
            } else if (template && Array.isArray(template.items)) {
                template.items.forEach((item, idx) => {
                    const card = buildStageCard(item, idx);
                    if (!card) return;
                    if (dropzoneEl) {
                        workspace.insertBefore(card, dropzoneEl);
                    } else {
                        workspace.appendChild(card);
                    }
                });
            }
        }

        setDirty(false);
        syncOrderBadgesAndCounts();
    };

    const upsertTemplateInState = (savedTemplate) => {
        if (savedTemplate.is_default) {
            templates = templates.map((t) => ({
                ...t,
                is_default: Number(t.id) === Number(savedTemplate.id),
            }));
        }

        const idx = templates.findIndex((t) => Number(t.id) === Number(savedTemplate.id));
        if (idx >= 0) {
            templates[idx] = savedTemplate;
        } else {
            templates.push(savedTemplate);
        }

        templates.sort((a, b) => {
            if (a.is_default !== b.is_default) return a.is_default ? -1 : 1;
            if (a.is_active !== b.is_active) return a.is_active ? -1 : 1;
            return String(a.name).localeCompare(String(b.name));
        });

        selectedTemplateId = Number(savedTemplate.id);
        updateUrlTemplateParam(selectedTemplateId);
        renderTemplateSelect();
        renderWorkspace();
    };

    const clearModalErrors = () => {
        if (!modalForm) return;
        modalForm.querySelectorAll('[data-stage-template-error]').forEach((el) => {
            el.textContent = '';
            el.classList.add('hidden');
        });
    };

    const applyModalErrors = (errors = {}) => {
        clearModalErrors();
        if (!modalForm) return;
        Object.entries(errors).forEach(([field, messages]) => {
            const key = field.split('.')[0];
            const el = modalForm.querySelector(`[data-stage-template-error="${key}"]`);
            if (el) {
                el.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                el.classList.remove('hidden');
            }
        });
    };

    const syncDefaultCheckboxState = () => {
        if (!isActiveInput || !isDefaultInput) return;
        if (!isActiveInput.checked) {
            isDefaultInput.checked = false;
            isDefaultInput.disabled = true;
        } else {
            isDefaultInput.disabled = false;
        }
    };

    const openModal = (mode, template = null) => {
        if (!modal || !modalForm) return;
        modalMode = mode;
        editingTemplateId = template ? Number(template.id) : null;
        clearModalErrors();
        modalForm.reset();

        if (mode === 'edit' && template) {
            if (modalTitle) modalTitle.textContent = 'Edit Stage Template';
            if (modalSubmitBtn) modalSubmitBtn.textContent = 'Save Changes';
            if (nameInput) nameInput.value = template.name || '';
            if (descInput) descInput.value = template.description || '';
            if (isActiveInput) isActiveInput.checked = Boolean(template.is_active);
            if (isDefaultInput) isDefaultInput.checked = Boolean(template.is_default);
            initialStagesWrapper?.classList.add('hidden');
        } else {
            if (modalTitle) modalTitle.textContent = 'Create Stage Template';
            if (modalSubmitBtn) modalSubmitBtn.textContent = 'Create Template';
            if (isActiveInput) isActiveInput.checked = true;
            if (isDefaultInput) isDefaultInput.checked = false;
            initialStagesWrapper?.classList.remove('hidden');
        }

        syncDefaultCheckboxState();
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    };

    const closeModal = () => {
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        clearModalErrors();
    };

    // Template selection change
    selectEl?.addEventListener('change', function () {
        selectedTemplateId = this.value ? Number(this.value) : null;
        updateUrlTemplateParam(selectedTemplateId);
        renderWorkspace();
    });

    // Modal triggers
    createBtn?.addEventListener('click', () => openModal('create'));
    editBtn?.addEventListener('click', () => {
        const template = getSelectedTemplate();
        if (template) {
            openModal('edit', template);
        }
    });
    modal?.querySelectorAll('[data-stage-template-modal-close]').forEach((btn) => {
        btn.addEventListener('click', closeModal);
    });
    isActiveInput?.addEventListener('change', syncDefaultCheckboxState);

    // Create / Edit template submit
    modalForm?.addEventListener('submit', async function (event) {
        event.preventDefault();
        clearModalErrors();

        const isEdit = modalMode === 'edit' && editingTemplateId;
        const template = isEdit ? templates.find((t) => Number(t.id) === editingTemplateId) : null;
        const url = isEdit ? template?.update_url : config.storeTemplateUrl;
        if (!url) return;

        const payload = {
            name: nameInput?.value.trim() || '',
            description: descInput?.value.trim() || null,
            is_active: Boolean(isActiveInput?.checked),
            is_default: Boolean(isDefaultInput?.checked && isActiveInput?.checked),
        };

        if (!isEdit) {
            payload.stage_ids = Array.from(modalForm.querySelectorAll('input[name="stage_ids[]"]:checked'))
                .map((cb) => Number(cb.value));
        }

        if (modalSubmitBtn) {
            modalSubmitBtn.disabled = true;
        }

        try {
            const response = await fetch(url, {
                method: isEdit ? 'PUT' : 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(payload),
            });

            const json = await response.json().catch(() => ({}));
            if (response.status === 422 && json.errors) {
                applyModalErrors(json.errors);
                return;
            }
            if (!response.ok || !json.status) {
                throw new Error(json.message || 'Unable to save stage template.');
            }

            upsertTemplateInState(json.data);
            closeModal();
            notifySuccess(json.message || 'Stage template saved successfully.');
        } catch (err) {
            notifyError(err.message || 'Unable to save stage template.');
        } finally {
            if (modalSubmitBtn) {
                modalSubmitBtn.disabled = false;
            }
        }
    });

    // Delete template
    deleteBtn?.addEventListener('click', async function (event) {
        event.preventDefault();
        const template = getSelectedTemplate();
        if (!template) return;

        let confirmed = true;
        if (window.Swal?.fire) {
            const result = await window.Swal.fire({
                title: 'Delete Stage Template?',
                text: `Are you sure you want to delete "${template.name}"? Master project stages will not be deleted.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete',
                cancelButtonText: 'Cancel',
            });
            confirmed = Boolean(result.isConfirmed);
        } else {
            confirmed = window.confirm(`Delete stage template "${template.name}"?`);
        }

        if (!confirmed) return;

        deleteBtn.disabled = true;
        try {
            const response = await fetch(template.destroy_url, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok || !json.status) {
                throw new Error(json.message || 'Unable to delete stage template.');
            }

            templates = templates.filter((t) => Number(t.id) !== Number(template.id));
            selectedTemplateId = templates[0]?.id ?? null;
            updateUrlTemplateParam(selectedTemplateId);
            renderTemplateSelect();
            renderWorkspace();
            notifySuccess(json.message || 'Stage template deleted successfully.');
        } catch (err) {
            notifyError(err.message || 'Unable to delete stage template.');
        } finally {
            deleteBtn.disabled = !getSelectedTemplate();
        }
    });

    // Drag from Left (Project Stages Library) -> Right (Template Workspace)
    libraryTable?.addEventListener('dragstart', function (event) {
        const row = event.target.closest('[data-stage-library-item]');
        if (!row || row.dataset.stageActive !== '1') {
            event.preventDefault();
            return;
        }

        draggedLibraryStage = {
            project_stage_id: Number(row.dataset.stageId),
            name: row.dataset.stageName || '',
            code: row.dataset.stageCode || '--',
            color: row.dataset.stageColor || '#9CA3AF',
            is_active: true,
            is_trashed: false,
        };

        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'copy';
            event.dataTransfer.setData('text/plain', String(draggedLibraryStage.project_stage_id));
        }
    });

    libraryTable?.addEventListener('dragend', function () {
        draggedLibraryStage = null;
    });

    // Drag & Reorder within Right (Template Workspace)
    workspace?.addEventListener('mousedown', function (event) {
        const handle = event.target.closest('[data-template-stage-drag-handle]');
        if (!handle) return;

        const card = handle.closest('[data-template-stage-card]');
        if (!card) return;

        handleCard = card;
        card.setAttribute('draggable', 'true');
    });

    workspace?.addEventListener('dragstart', function (event) {
        const card = event.target.closest('[data-template-stage-card]');
        if (!card || handleCard !== card) {
            event.preventDefault();
            return;
        }

        draggedWorkspaceCard = card;
        card.classList.add('opacity-60');

        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', card.dataset.stageId || '');
        }
    });

    workspace?.addEventListener('dragover', function (event) {
        if (draggedLibraryStage || draggedWorkspaceCard) {
            event.preventDefault();
        }

        const targetCard = event.target.closest('[data-template-stage-card]');
        const dropzone = event.target.closest('[data-template-stage-dropzone]');

        if (!draggedWorkspaceCard || !targetCard || targetCard === draggedWorkspaceCard) {
            if (draggedWorkspaceCard && dropzone) {
                workspace.insertBefore(draggedWorkspaceCard, dropzone);
            }
            return;
        }

        const bounds = targetCard.getBoundingClientRect();
        const shouldInsertAfter = event.clientY > bounds.top + (bounds.height / 2);
        if (shouldInsertAfter) {
            workspace.insertBefore(draggedWorkspaceCard, targetCard.nextElementSibling);
        } else {
            workspace.insertBefore(draggedWorkspaceCard, targetCard);
        }
    });

    workspace?.addEventListener('drop', function (event) {
        event.preventDefault();

        if (draggedLibraryStage) {
            const template = getSelectedTemplate();
            if (!template) {
                notifyError('Please select or create a stage template first.');
                draggedLibraryStage = null;
                return;
            }

            const existing = workspace.querySelector(`[data-template-stage-card][data-stage-id="${draggedLibraryStage.project_stage_id}"]`);
            if (existing) {
                notifyError(`"${draggedLibraryStage.name}" is already in this template.`);
                draggedLibraryStage = null;
                return;
            }

            const newCard = buildStageCard(draggedLibraryStage, 0);
            if (!newCard) {
                draggedLibraryStage = null;
                return;
            }
            const targetCard = event.target.closest('[data-template-stage-card]');
            if (targetCard) {
                const bounds = targetCard.getBoundingClientRect();
                const shouldInsertAfter = event.clientY > bounds.top + (bounds.height / 2);
                workspace.insertBefore(newCard, shouldInsertAfter ? targetCard.nextElementSibling : targetCard);
            } else if (dropzoneEl) {
                workspace.insertBefore(newCard, dropzoneEl);
            } else {
                workspace.appendChild(newCard);
            }

            draggedLibraryStage = null;
            setDirty(true);
            syncOrderBadgesAndCounts();
            return;
        }

        if (draggedWorkspaceCard) {
            draggedWorkspaceCard.classList.remove('opacity-60');
            draggedWorkspaceCard.setAttribute('draggable', 'false');
            draggedWorkspaceCard = null;
            handleCard = null;
            setDirty(true);
            syncOrderBadgesAndCounts();
        }
    });

    workspace?.addEventListener('dragend', function () {
        if (draggedWorkspaceCard) {
            draggedWorkspaceCard.classList.remove('opacity-60');
            draggedWorkspaceCard.setAttribute('draggable', 'false');
            draggedWorkspaceCard = null;
        }
        if (handleCard) {
            handleCard.setAttribute('draggable', 'false');
            handleCard = null;
        }
    });

    // Remove stage from template workspace
    workspace?.addEventListener('click', function (event) {
        const removeBtn = event.target.closest('[data-template-stage-remove]');
        if (!removeBtn) return;

        const cards = workspace.querySelectorAll('[data-template-stage-card]');
        if (cards.length <= 1) {
            notifyError('A template must contain at least one stage.');
            return;
        }

        const card = removeBtn.closest('[data-template-stage-card]');
        card?.remove();
        setDirty(true);
        syncOrderBadgesAndCounts();
    });

    // Persist template stages & order
    saveBtn?.addEventListener('click', async function () {
        const template = getSelectedTemplate();
        if (!template || !workspace) return;

        const stageIds = Array.from(workspace.querySelectorAll('[data-template-stage-card]'))
            .map((card) => Number(card.dataset.stageId))
            .filter((id) => Number.isInteger(id) && id > 0);

        if (stageIds.length < 1) {
            notifyError('A template must contain at least one stage.');
            return;
        }

        saveBtn.disabled = true;
        const originalText = saveBtn.textContent;
        saveBtn.textContent = 'Saving...';

        try {
            const response = await fetch(template.sync_items_url, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ stage_ids: stageIds }),
            });

            const json = await response.json().catch(() => ({}));
            if (!response.ok || !json.status) {
                const validationMsg = json.errors ? Object.values(json.errors).flat()[0] : null;
                throw new Error(validationMsg || json.message || 'Unable to save template stages.');
            }

            upsertTemplateInState(json.data);
            notifySuccess(json.message || 'Template stages saved successfully.');
        } catch (err) {
            notifyError(err.message || 'Unable to save template stages.');
        } finally {
            saveBtn.textContent = originalText;
            syncOrderBadgesAndCounts();
        }
    });

    // Initial render
    renderTemplateSelect();
    renderWorkspace();
});
