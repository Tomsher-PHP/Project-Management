import Alert from '../../alert';
import { initDatepicker } from '../../components/datepicker';

const getProjectHeaderStorageKey = (projectId) => `project-header-expanded:${projectId}`;

const getProjectChangeModal = () => document.getElementById('project-change-modal');
const getProjectPaymentModal = () => document.getElementById('project-payment-modal');

const parseJsonResponse = async (response) => {
    try {
        return await response.json();
    } catch (error) {
        return {};
    }
};

const updateProjectChangeRemarksCount = (modal) => {
    if (!modal) {
        return;
    }

    const remarksField = modal.querySelector('[name="remarks"]');
    const counter = modal.querySelector('[data-project-change-remarks-count]');

    if (!remarksField || !counter) {
        return;
    }

    counter.textContent = String(remarksField.value.length);
};

const clearProjectChangeErrors = (form) => {
    if (!form) {
        return;
    }

    form.querySelectorAll('[data-project-change-error-for]').forEach((node) => {
        node.textContent = '';
        node.classList.add('hidden');
    });

    form.querySelectorAll('input, textarea').forEach((field) => {
        field.classList.remove('border-red-500');
    });
};

const applyProjectChangeErrors = (form, errors = {}) => {
    clearProjectChangeErrors(form);

    Object.entries(errors).forEach(([fieldName, messages]) => {
        const normalizedFieldName = fieldName.split('.')[0];
        const field = form.querySelector(`[name="${normalizedFieldName}"]`);
        const errorNode = form.querySelector(`[data-project-change-error-for="${normalizedFieldName}"]`);

        field?.classList.add('border-red-500');

        if (errorNode) {
            errorNode.textContent = Array.isArray(messages) ? messages[0] : String(messages || '');
            errorNode.classList.remove('hidden');
        }
    });
};

const setProjectChangeDateValue = (input, value) => {
    if (!input) {
        return;
    }

    if (input._flatpickr) {
        input._flatpickr.setDate(value || '', true, 'Y-m-d');
        return;
    }

    input.value = value || '';
};

const setProjectPaymentDateValue = (input, value) => {
    if (!input) {
        return;
    }

    if (input._flatpickr) {
        input._flatpickr.setDate(value || '', true, 'Y-m-d');
        return;
    }

    input.value = value || '';
};

const setProjectChangeMinDate = (modal, minDate = '', minDateLabel = '') => {
    if (!modal) {
        return;
    }

    const form = modal.querySelector('[data-project-change-form]');
    const dateField = modal.querySelector('[name="change_date"]');
    const hint = modal.querySelector('[data-project-change-min-date-hint]');

    if (form) {
        form.dataset.minDate = minDate || '';
    }

    if (!dateField) {
        return;
    }

    if (minDate) {
        dateField.dataset.minDate = minDate;
    } else {
        delete dateField.dataset.minDate;
    }

    dateField.setAttribute('min', minDate || '');

    if (dateField._flatpickr) {
        dateField._flatpickr.set('minDate', minDate || null);
    }

    if (!hint) {
        return;
    }

    if (minDate) {
        hint.textContent = `Date must be on or after ${minDateLabel || minDate}.`;
        hint.classList.remove('hidden');
    } else {
        hint.textContent = '';
        hint.classList.add('hidden');
    }
};

const resetProjectChangeModal = (modal) => {
    if (!modal) {
        return;
    }

    const form = modal.querySelector('[data-project-change-form]');
    const hiddenInput = modal.querySelector('[data-project-change-value]');
    const title = modal.querySelector('[data-project-change-title]');
    const description = modal.querySelector('[data-project-change-description]');
    const selectedName = modal.querySelector('[data-project-change-selected-name]');
    const selectedColor = modal.querySelector('[data-project-change-selected-color]');
    const submitButton = modal.querySelector('[data-project-change-submit]');
    const dateField = modal.querySelector('[name="change_date"]');
    const remarksField = modal.querySelector('[name="remarks"]');
    const warningBanner = modal.querySelector('[data-project-change-warning]');
    const remarksRequiredStar = modal.querySelector('[data-project-change-remarks-required]');

    clearProjectChangeErrors(form);

    if (form) {
        form.reset();
        form.dataset.actionUrl = '';
        form.dataset.fieldName = '';
        form.dataset.submitLabel = '';
    }

    if (hiddenInput) {
        hiddenInput.name = '';
        hiddenInput.value = '';
    }

    if (title) {
        title.textContent = 'Change Project Value';
    }

    if (description) {
        description.textContent = 'Select an option to continue.';
    }

    if (selectedName) {
        selectedName.textContent = 'No Option Selected';
    }

    if (selectedColor) {
        selectedColor.style.backgroundColor = '#9CA3AF';
    }

    setProjectChangeMinDate(modal);
    setProjectChangeDateValue(dateField, modal.dataset.defaultDate || '');

    if (remarksField) {
        remarksField.value = '';
        remarksField.removeAttribute('required');
    }

    if (warningBanner) {
        warningBanner.textContent = '';
        warningBanner.classList.add('hidden');
    }

    if (remarksRequiredStar) {
        remarksRequiredStar.classList.add('hidden');
    }

    if (submitButton) {
        submitButton.disabled = false;
        submitButton.textContent = 'Update';
    }

    updateProjectChangeRemarksCount(modal);
};

const closeProjectChangeModal = () => {
    const modal = getProjectChangeModal();

    if (!modal) {
        return;
    }

    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    resetProjectChangeModal(modal);
};

const clearProjectPaymentErrors = (form) => {
    if (!form) {
        return;
    }

    form.querySelectorAll('[data-project-payment-error-for]').forEach((node) => {
        node.textContent = '';
        node.classList.add('hidden');
    });

    form.querySelectorAll('input, textarea, select').forEach((field) => {
        field.classList.remove('border-red-500');
    });
};

const applyProjectPaymentErrors = (form, errors = {}) => {
    clearProjectPaymentErrors(form);

    Object.entries(errors).forEach(([fieldName, messages]) => {
        const normalizedFieldName = fieldName.split('.')[0];
        const field = form.querySelector(`[name="${normalizedFieldName}"]`);
        const errorNode = form.querySelector(`[data-project-payment-error-for="${normalizedFieldName}"]`);

        field?.classList.add('border-red-500');

        if (errorNode) {
            errorNode.textContent = Array.isArray(messages) ? messages[0] : String(messages || '');
            errorNode.classList.remove('hidden');
        }
    });
};

const resetProjectPaymentModal = (modal) => {
    if (!modal) {
        return;
    }

    const form = modal.querySelector('[data-project-payment-form]');
    const submitButton = modal.querySelector('[data-project-payment-submit]');
    const defaultDate = modal.dataset.defaultDate || '';

    clearProjectPaymentErrors(form);

    if (form) {
        form.reset();
        form.dataset.actionUrl = '';
    }

    setProjectPaymentDateValue(modal.querySelector('[name="paid_date"]'), defaultDate);
    setProjectPaymentDateValue(modal.querySelector('[name="coverage_start_date"]'), defaultDate);
    setProjectPaymentDateValue(modal.querySelector('[name="coverage_end_date"]'), '');

    if (submitButton) {
        submitButton.disabled = false;
        submitButton.textContent = 'Save Payment Status';
    }
};

const closeProjectPaymentModal = () => {
    const modal = getProjectPaymentModal();

    if (!modal) {
        return;
    }

    modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    resetProjectPaymentModal(modal);
};

const openProjectPaymentModal = (trigger) => {
    const modal = getProjectPaymentModal();

    if (!modal || !trigger) {
        return;
    }

    const form = modal.querySelector('[data-project-payment-form]');

    resetProjectPaymentModal(modal);

    if (!form) {
        return;
    }

    form.dataset.actionUrl = trigger.dataset.url || '';
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');

    window.setTimeout(() => {
        modal.querySelector('[name="amount"]')?.focus();
    }, 50);
};

const openProjectChangeModal = (option) => {
    const modal = getProjectChangeModal();

    if (!modal || !option) {
        return;
    }

    const form = modal.querySelector('[data-project-change-form]');
    const hiddenInput = modal.querySelector('[data-project-change-value]');
    const title = modal.querySelector('[data-project-change-title]');
    const description = modal.querySelector('[data-project-change-description]');
    const selectedName = modal.querySelector('[data-project-change-selected-name]');
    const selectedColor = modal.querySelector('[data-project-change-selected-color]');
    const submitButton = modal.querySelector('[data-project-change-submit]');
    const dateField = modal.querySelector('[name="change_date"]');
    const remarksField = modal.querySelector('[name="remarks"]');
    const warningBanner = modal.querySelector('[data-project-change-warning]');
    const remarksRequiredStar = modal.querySelector('[data-project-change-remarks-required]');
    const minDate = option.dataset.minDate || '';
    const defaultDate = modal.dataset.defaultDate || '';
    const initialDate = minDate && (!defaultDate || minDate > defaultDate)
        ? minDate
        : defaultDate;

    resetProjectChangeModal(modal);

    if (!form || !hiddenInput) {
        return;
    }

    form.dataset.actionUrl = option.dataset.url || '';
    form.dataset.fieldName = option.dataset.field || '';
    form.dataset.submitLabel = option.dataset.submitLabel || 'Update';
    hiddenInput.name = option.dataset.field || '';
    hiddenInput.value = option.dataset.value ?? '';

    if (title) {
        title.textContent = option.dataset.modalTitle || 'Change Project Value';
    }

    if (description) {
        description.textContent = option.dataset.modalDescription || 'Select an option to continue.';
    }

    const warningMessage = option.dataset.warningMessage || '';
    const requiresRemarks = option.dataset.requiresRemarks === '1';

    if (warningBanner) {
        if (warningMessage) {
            warningBanner.textContent = warningMessage;
            warningBanner.classList.remove('hidden');
        } else {
            warningBanner.textContent = '';
            warningBanner.classList.add('hidden');
        }
    }

    if (remarksField) {
        if (requiresRemarks) {
            remarksField.setAttribute('required', 'required');
        } else {
            remarksField.removeAttribute('required');
        }
    }

    if (remarksRequiredStar) {
        remarksRequiredStar.classList.toggle('hidden', !requiresRemarks);
    }

    if (selectedName) {
        selectedName.textContent = option.dataset.itemName || 'Selected Option';
    }

    if (selectedColor) {
        selectedColor.style.backgroundColor = option.dataset.itemColor || '#9CA3AF';
    }

    setProjectChangeMinDate(modal, minDate, option.dataset.minDateLabel || '');

    if (submitButton) {
        submitButton.textContent = form.dataset.submitLabel;
    }

    setProjectChangeDateValue(dateField, initialDate);

    if (remarksField) {
        remarksField.value = '';
        remarksField.removeAttribute('required');
    }

    if (warningBanner) {
        warningBanner.textContent = '';
        warningBanner.classList.add('hidden');
    }

    if (remarksRequiredStar) {
        remarksRequiredStar.classList.add('hidden');
    }

    updateProjectChangeRemarksCount(modal);
    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');

    window.setTimeout(() => {
        if (remarksField) {
            remarksField.focus();
            return;
        }

        dateField?.focus();
    }, 50);
};

const applyProjectHeaderExpandedState = (headerCard, isExpanded) => {
    if (!headerCard) {
        return;
    }

    const expandable = headerCard.querySelector('[data-project-header-expandable]');
    const toggle = headerCard.querySelector('[data-project-header-collapse-toggle]');
    const icon = headerCard.querySelector('[data-project-header-collapse-icon]');

    if (expandable) {
        expandable.classList.toggle('hidden', !isExpanded);
    }

    if (toggle) {
        toggle.setAttribute('aria-expanded', isExpanded ? 'true' : 'false');
        toggle.setAttribute('aria-label', isExpanded ? 'Collapse project header details' : 'Expand project header details');
    }

    if (icon) {
        icon.style.transform = isExpanded ? 'rotate(180deg)' : 'rotate(0deg)';
    }
};

const syncProjectHeaderExpandedState = (headerRoot = document.getElementById('project-header')) => {
    const headerCard = headerRoot?.querySelector('[data-project-header-card]');

    if (!headerCard) {
        return;
    }

    const projectId = headerCard.dataset.projectId;
    const forceInitialExpanded = headerCard.dataset.initialExpanded === 'true';
    const savedState = projectId ? window.localStorage.getItem(getProjectHeaderStorageKey(projectId)) : null;
    const isExpanded = savedState !== null ? savedState === 'true' : (forceInitialExpanded || true);

    applyProjectHeaderExpandedState(headerCard, isExpanded);
};

const scrollCurrentRoadmapStageIntoView = (root = document) => {
    const roadmap = root.querySelector ? root.querySelector('[data-project-overview-roadmap]') : document.querySelector('[data-project-overview-roadmap]');
    if (!roadmap) {
        return;
    }

    const scrollContainer = roadmap.querySelector('[data-project-roadmap-scroll]');
    const currentStage = scrollContainer?.querySelector('[data-project-roadmap-stage][data-is-current="1"]');
    if (!scrollContainer || !currentStage) {
        return;
    }

    if (scrollContainer.scrollWidth > scrollContainer.clientWidth) {
        currentStage.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
    }
};

const initializeProjectHeader = () => {
    if (document.body.dataset.projectHeaderInitialized === 'true') {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const modal = getProjectChangeModal();
    const paymentModal = getProjectPaymentModal();

    if (modal) {
        initDatepicker('.datepicker', {}, modal);
        resetProjectChangeModal(modal);
    }

    scrollCurrentRoadmapStageIntoView();

    if (paymentModal) {
        initDatepicker('.datepicker', {}, paymentModal);
        resetProjectPaymentModal(paymentModal);
    }

    const closeAllMenus = (exceptDropdown = null) => {
        document.querySelectorAll('[data-project-header-dropdown]').forEach((dropdown) => {
            if (exceptDropdown && dropdown === exceptDropdown) {
                return;
            }

            dropdown.querySelector('[data-project-header-menu]')?.classList.add('hidden');
        });
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-project-header-trigger]');

        if (trigger) {
            const dropdown = trigger.closest('[data-project-header-dropdown]');
            const menu = dropdown?.querySelector('[data-project-header-menu]');

            if (!dropdown || !menu) {
                return;
            }

            const shouldOpen = menu.classList.contains('hidden');
            closeAllMenus(dropdown);
            menu.classList.toggle('hidden', !shouldOpen);
            return;
        }

        const roadmapToggle = event.target.closest('[data-project-roadmap-toggle]');

        if (roadmapToggle) {
            const roadmapSection = roadmapToggle.closest('[data-project-overview-roadmap]');
            const body = roadmapSection?.querySelector('[data-project-roadmap-body]');
            const icon = roadmapToggle.querySelector('[data-project-roadmap-toggle-icon]');

            if (!body) {
                return;
            }

            const isExpanded = roadmapToggle.getAttribute('aria-expanded') === 'true';
            const nextExpanded = !isExpanded;
            roadmapToggle.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
            body.classList.toggle('hidden', !nextExpanded);
            icon?.classList.toggle('rotate-180', !nextExpanded);
            return;
        }

        const collapseToggle = event.target.closest('[data-project-header-collapse-toggle]');

        if (collapseToggle) {
            const headerCard = collapseToggle.closest('[data-project-header-card]');

            if (!headerCard) {
                return;
            }

            const projectId = headerCard.dataset.projectId;
            const isExpanded = collapseToggle.getAttribute('aria-expanded') === 'true';
            const nextState = !isExpanded;

            applyProjectHeaderExpandedState(headerCard, nextState);

            if (projectId) {
                window.localStorage.setItem(getProjectHeaderStorageKey(projectId), nextState ? 'true' : 'false');
            }

            return;
        }

        const changeOption = event.target.closest('[data-project-change-option]');

        if (changeOption) {
            event.preventDefault();
            closeAllMenus();

            const field = changeOption.dataset.field;
            const url = changeOption.dataset.url;
            const value = changeOption.dataset.value ?? '';
            const currentValue = changeOption.dataset.currentValue ?? '';

            if (!field || !url || value === currentValue) {
                return;
            }

            openProjectChangeModal(changeOption);
            return;
        }

        const paymentModalOpenTrigger = event.target.closest('[data-project-payment-modal-open]');

        if (paymentModalOpenTrigger) {
            event.preventDefault();
            closeAllMenus();
            openProjectPaymentModal(paymentModalOpenTrigger);
            return;
        }

        const modalCloseTrigger = event.target.closest('[data-project-change-modal-close]');

        if (modalCloseTrigger) {
            event.preventDefault();
            closeProjectChangeModal();
            return;
        }

        const paymentModalCloseTrigger = event.target.closest('[data-project-payment-modal-close]');

        if (paymentModalCloseTrigger) {
            event.preventDefault();
            closeProjectPaymentModal();
            return;
        }

        if (!event.target.closest('[data-project-header-dropdown]')) {
            closeAllMenus();
        }
    });

    document.addEventListener('input', (event) => {
        if (event.target.matches('#project_change_remarks')) {
            updateProjectChangeRemarksCount(getProjectChangeModal());
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            if (!getProjectPaymentModal()?.classList.contains('hidden')) {
                closeProjectPaymentModal();
                return;
            }

            if (!getProjectChangeModal()?.classList.contains('hidden')) {
                closeProjectChangeModal();
                return;
            }

            closeAllMenus();
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-project-change-form]');

        if (!form) {
            return;
        }

        event.preventDefault();

        const modalElement = form.closest('#project-change-modal');
        const submitButton = form.querySelector('[data-project-change-submit]');
        const actionUrl = form.dataset.actionUrl || '';
        const fieldName = form.dataset.fieldName || '';
        const submitLabel = form.dataset.submitLabel || 'Update';

        clearProjectChangeErrors(form);

        const remarksField = form.querySelector('[name="remarks"]');
        if (remarksField && remarksField.hasAttribute('required') && !remarksField.value.trim()) {
            applyProjectChangeErrors(form, {
                remarks: ['Remarks are required when skipping stages or moving backward.'],
            });
            Alert.error('Remarks are required when skipping stages or moving backward.');
            return;
        }

        if (!actionUrl || !fieldName) {
            Alert.error('Unable to update this project value.');
            return;
        }

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Updating...';
        }

        try {
            const formData = new FormData(form);
            formData.set('_method', 'PATCH');

            const response = await fetch(actionUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: formData,
            });
            const result = await parseJsonResponse(response);

            if (response.status === 422 && result.errors) {
                applyProjectChangeErrors(form, result.errors);
                throw new Error(result.message || 'Please correct the highlighted fields.');
            }

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to update this project value.');
            }

            const header = document.getElementById('project-header');

            if (header && result.project_header) {
                header.innerHTML = result.project_header;
                syncProjectHeaderExpandedState(header);
            }

            if (result.history_tab) {
                document.dispatchEvent(new CustomEvent('project-tab:replace', {
                    detail: {
                        tab: 'history',
                        html: result.history_tab,
                    },
                }));
            }

            if (typeof result.overview_roadmap === 'string') {
                const currentRoadmapEl = document.querySelector('[data-project-overview-roadmap]');
                const nextRoadmapHtml = result.overview_roadmap.trim();

                if (nextRoadmapHtml !== '') {
                    if (currentRoadmapEl) {
                        currentRoadmapEl.outerHTML = result.overview_roadmap;
                        scrollCurrentRoadmapStageIntoView();
                    } else {
                        const overviewPanel = document.querySelector('[data-project-tab-panel="overview"]');
                        if (overviewPanel?.dataset.loaded === 'true') {
                            document.dispatchEvent(new CustomEvent('project-tab:reload', {
                                detail: { tab: 'overview' },
                            }));
                        }
                    }
                } else if (currentRoadmapEl) {
                    currentRoadmapEl.remove();
                }
            }

            closeProjectChangeModal();
            Alert.success(result.message || 'Project updated successfully.');
        } catch (error) {
            Alert.error(error.message || 'Unable to update this project value.');
        } finally {
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.textContent = submitLabel;
            }

            if (modalElement?.classList.contains('hidden')) {
                resetProjectChangeModal(modalElement);
            }
        }
    });

    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-project-payment-form]');

        if (!form) {
            return;
        }

        event.preventDefault();

        const modalElement = form.closest('#project-payment-modal');
        const submitButton = form.querySelector('[data-project-payment-submit]');
        const actionUrl = form.dataset.actionUrl || '';

        clearProjectPaymentErrors(form);

        if (!actionUrl) {
            Alert.error('Unable to update the project payment status.');
            return;
        }

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = 'Saving...';
        }

        try {
            const formData = new FormData(form);
            formData.set('_method', 'PATCH');

            const response = await fetch(actionUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: formData,
            });
            const result = await parseJsonResponse(response);

            if (response.status === 422 && result.errors) {
                applyProjectPaymentErrors(form, result.errors);
                throw new Error(result.message || 'Please correct the highlighted fields.');
            }

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Unable to update the project payment status.');
            }

            const header = document.getElementById('project-header');
            if (header && result.project_header) {
                header.innerHTML = result.project_header;
                syncProjectHeaderExpandedState(header);
            }

            if (result.payments_tab) {
                document.dispatchEvent(new CustomEvent('project-tab:replace', {
                    detail: {
                        tab: 'payments',
                        html: result.payments_tab,
                    },
                }));
            }

            closeProjectPaymentModal();
            Alert.success(result.message || 'Project payment status updated successfully.');
        } catch (error) {
            Alert.error(error.message || 'Unable to update the project payment status.');
        } finally {
            if (submitButton) {
                submitButton.disabled = false;
                submitButton.textContent = 'Save Payment Status';
            }

            if (modalElement?.classList.contains('hidden')) {
                resetProjectPaymentModal(modalElement);
            }
        }
    });

    document.body.dataset.projectHeaderInitialized = 'true';
};

document.addEventListener('DOMContentLoaded', initializeProjectHeader);
document.addEventListener('DOMContentLoaded', () => syncProjectHeaderExpandedState());
