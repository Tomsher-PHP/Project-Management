document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('ticketCategoryForm');
    if (!form) {
        return;
    }

    const defaultCheckbox = form.querySelector('#ticket_category_is_default');
    const defaultHidden = form.querySelector('[data-ticket-category-default-hidden]');
    const defaultHelper = form.querySelector('[data-default-helper]');
    const submitBtn = form.querySelector('.submit-btn');
    const defaultSubmitText = submitBtn ? submitBtn.textContent : '';

    const syncDefaultState = (isCurrentDefault) => {
        if (!defaultCheckbox) {
            return;
        }

        if (isCurrentDefault) {
            defaultCheckbox.checked = true;
            defaultCheckbox.disabled = true;
            if (defaultHidden) {
                defaultHidden.disabled = false;
                defaultHidden.value = '1';
            }
            defaultHelper?.classList.remove('hidden');
        } else {
            defaultCheckbox.disabled = false;
            if (defaultHidden) {
                defaultHidden.disabled = true;
            }
            defaultHelper?.classList.add('hidden');
        }
    };

    document.addEventListener('click', function (event) {
        const createTrigger = event.target.closest('.modal-open[data-target="#multi-step-modal"]');
        if (createTrigger) {
            window.setTimeout(() => syncDefaultState(false), 0);
            return;
        }

        const editTrigger = event.target.closest('.edit-record[data-modal="multi-step-modal"]');
        if (editTrigger) {
            const isDefault = editTrigger.dataset.is_default === '1' || editTrigger.dataset.is_default === 'true';
            window.setTimeout(() => syncDefaultState(isDefault), 0);
            return;
        }

        if (event.target.closest('#multi-step-modal .modal-close')) {
            window.setTimeout(() => syncDefaultState(false), 0);
        }
    });

    if (window.jQuery) {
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
                    ? 'The requested ticket category was not found.'
                    : (xhr.responseJSON?.message || 'An unexpected error occurred. Please try again.');

            window.Alert?.error?.(message);
        });
    }
});
