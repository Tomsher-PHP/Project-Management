document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('ticketStatusForm')
        || document.querySelector('form[action*="ticket-statuses"]');

    if (!form) {
        return;
    }

    const typeSelect = form.querySelector('#ticket_status_type');
    const typeHidden = form.querySelector('[data-ticket-status-type-hidden]');
    const typeHelper = form.querySelector('[data-type-helper]');
    const defaultCheckbox = form.querySelector('#ticket_status_is_default');
    const defaultHidden = form.querySelector('[data-ticket-status-default-hidden]');
    const defaultHelper = form.querySelector('[data-default-helper]');
    const submitBtn = form.querySelector('.submit-btn');
    const defaultSubmitText = submitBtn ? submitBtn.textContent : '';
    const openType = typeSelect?.dataset.openType || 'open';

    let isCurrentDefault = defaultCheckbox ? (defaultCheckbox.checked && defaultCheckbox.disabled) : false;
    let isSystemRecord = false;

    const syncTypeControl = (locked, value = null) => {
        if (!typeSelect) {
            return;
        }

        const nextValue = value ?? typeSelect.value ?? openType;

        if (typeSelect.tomselect) {
            typeSelect.tomselect.setValue(String(nextValue), true);
            if (locked) {
                typeSelect.tomselect.disable();
            } else {
                typeSelect.tomselect.enable();
            }
        } else {
            typeSelect.value = nextValue;
        }

        typeSelect.disabled = locked;

        if (typeHidden) {
            typeHidden.disabled = !locked;
            typeHidden.value = nextValue;
        }

        if (typeHelper) {
            if (locked) {
                typeHelper.textContent = isSystemRecord
                    ? 'System status types cannot be modified.'
                    : 'The type of the current default status cannot be changed away from Open.';
                typeHelper.classList.remove('hidden');
            } else {
                typeHelper.classList.add('hidden');
            }
        }
    };

    const syncDefaultControl = () => {
        if (!defaultCheckbox || !typeSelect) {
            return;
        }

        const currentType = typeSelect.tomselect ? String(typeSelect.tomselect.getValue()) : typeSelect.value;
        const isOpen = currentType === openType;

        if (isCurrentDefault) {
            defaultCheckbox.checked = true;
            defaultCheckbox.disabled = true;
            if (defaultHidden) {
                defaultHidden.disabled = false;
                defaultHidden.value = '1';
            }
            if (defaultHelper) {
                defaultHelper.textContent = 'The current default status cannot be unchecked directly. Select another active Open status as default first.';
                defaultHelper.classList.remove('hidden');
            }
            return;
        }

        if (defaultHidden) {
            defaultHidden.disabled = true;
        }

        if (!isOpen) {
            defaultCheckbox.checked = false;
            defaultCheckbox.disabled = true;
            if (defaultHelper) {
                defaultHelper.textContent = 'Only statuses with the Open type can be selected as the default ticket status.';
                defaultHelper.classList.remove('hidden');
            }
            return;
        }

        defaultCheckbox.disabled = false;
        defaultHelper?.classList.add('hidden');
    };

    typeSelect?.addEventListener('change', function () {
        if (typeHidden && !typeHidden.disabled) {
            typeHidden.value = typeSelect.value;
        }
        syncDefaultControl();
    });

    document.addEventListener('click', function (event) {
        const createTrigger = event.target.closest('.modal-open[data-target="#multi-step-modal"]');
        if (createTrigger) {
            isCurrentDefault = false;
            isSystemRecord = false;
            window.setTimeout(() => {
                syncTypeControl(false, createTrigger.dataset.type || openType);
                syncDefaultControl();
            }, 0);
            return;
        }

        const editTrigger = event.target.closest('.edit-record[data-modal="multi-step-modal"]');
        if (editTrigger) {
            isCurrentDefault = editTrigger.dataset.is_default === '1' || editTrigger.dataset.is_default === 'true';
            isSystemRecord = editTrigger.dataset.is_system === '1' || editTrigger.dataset.is_system === 'true';
            const recordType = editTrigger.dataset.type || openType;

            window.setTimeout(() => {
                syncTypeControl(isSystemRecord || isCurrentDefault, recordType);
                syncDefaultControl();
            }, 0);
            return;
        }

        if (event.target.closest('#multi-step-modal .modal-close')) {
            isCurrentDefault = false;
            isSystemRecord = false;
            window.setTimeout(() => {
                syncTypeControl(false, openType);
                syncDefaultControl();
            }, 0);
        }
    });

    if (window.jQuery && form.classList.contains('ajax-form')) {
        const $form = window.jQuery(form);

        $form.on('submit', function () {
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.dataset.originalText = submitBtn.textContent;
                submitBtn.textContent = 'Saving...';
            }
        });

        window.jQuery(document).ajaxComplete(function (_event, _xhr, settings) {
            if (!settings || settings.url !== $form.attr('action')) {
                return;
            }

            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = submitBtn.dataset.originalText || defaultSubmitText;
            }
        });

        window.jQuery(document).ajaxError(function (_event, xhr, settings) {
            if (!settings || settings.url !== $form.attr('action')) {
                return;
            }

            if (xhr.status === 422) {
                return;
            }

            const message = xhr.status === 403
                ? 'You do not have permission to perform this action.'
                : xhr.status === 404
                    ? 'The requested ticket status was not found.'
                    : (xhr.responseJSON?.message || 'An unexpected error occurred. Please try again.');

            window.Alert?.error?.(message);
        });
    }
});
