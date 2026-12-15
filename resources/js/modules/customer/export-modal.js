import Alert from '../../alert';

const initializeCustomerExportModal = () => {
    const modal = document.querySelector('[data-customer-export-modal]');
    const openButtons = document.querySelectorAll('[data-customer-export-open]');

    if (!modal || openButtons.length === 0 || modal.dataset.exportModalInitialized === 'true') {
        return;
    }

    modal.dataset.exportModalInitialized = 'true';

    const dialog = modal.querySelector('[data-customer-export-dialog]');
    const form = modal.querySelector('[data-customer-export-form]');
    const submitButton = form?.querySelector('[data-customer-export-submit]');
    const submitLabel = form?.querySelector('[data-customer-export-submit-label]');
    const selectAllButton = modal.querySelector('[data-customer-export-select-all]');
    const deselectAllButton = modal.querySelector('[data-customer-export-deselect-all]');
    const closeButtons = modal.querySelectorAll('[data-customer-export-close]');
    const optionalCheckboxes = () => Array.from(modal.querySelectorAll('input[type="checkbox"][name="columns[]"]:not([data-mandatory="true"])'));
    const mandatoryCheckboxes = () => Array.from(modal.querySelectorAll('input[type="checkbox"][name="columns[]"][data-mandatory="true"]'));

    let isExporting = false;

    const enforceMandatoryCheckboxes = () => {
        mandatoryCheckboxes().forEach((checkbox) => {
            checkbox.checked = true;
            checkbox.disabled = true;
        });
    };

    const setExportingState = (exporting) => {
        isExporting = exporting;

        if (submitButton) {
            submitButton.disabled = exporting;
        }

        if (submitLabel) {
            submitLabel.textContent = exporting ? 'Exporting...' : 'Export';
        }
    };

    const openModal = () => {
        enforceMandatoryCheckboxes();
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
    };

    const closeModal = () => {
        if (isExporting) {
            return;
        }

        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
    };

    const extractFilename = (contentDisposition) => {
        if (!contentDisposition) {
            return 'customers_export.xlsx';
        }

        const utf8Match = contentDisposition.match(/filename\*=UTF-8''([^;]+)/i);
        if (utf8Match?.[1]) {
            return decodeURIComponent(utf8Match[1]);
        }

        const plainMatch = contentDisposition.match(/filename="?([^"]+)"?/i);
        return plainMatch?.[1] || 'customers_export.xlsx';
    };

    openButtons.forEach((button) => {
        button.addEventListener('click', openModal);
    });

    closeButtons.forEach((button) => {
        button.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', (event) => {
        if (dialog && !dialog.contains(event.target)) {
            closeModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });

    selectAllButton?.addEventListener('click', () => {
        optionalCheckboxes().forEach((checkbox) => {
            checkbox.checked = true;
        });
        enforceMandatoryCheckboxes();
    });

    deselectAllButton?.addEventListener('click', () => {
        optionalCheckboxes().forEach((checkbox) => {
            checkbox.checked = false;
        });
        enforceMandatoryCheckboxes();
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (isExporting) {
            return;
        }

        enforceMandatoryCheckboxes();
        setExportingState(true);

        try {
            const formData = new FormData(form);
            const params = new URLSearchParams();

            for (const [key, value] of formData.entries()) {
                params.append(key, String(value));
            }

            const exportUrl = `${form.action}?${params.toString()}`;
            const response = await fetch(exportUrl, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                let errorMessage = 'Failed to export customers. Please try again.';
                const contentType = response.headers.get('Content-Type') || '';

                if (contentType.includes('application/json')) {
                    const data = await response.json().catch(() => null);
                    if (data?.message) {
                        errorMessage = data.message;
                    }
                }

                throw new Error(errorMessage);
            }

            const blob = await response.blob();
            const filename = extractFilename(response.headers.get('Content-Disposition'));
            const objectUrl = window.URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = objectUrl;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(objectUrl);

            setExportingState(false);
            closeModal();
        } catch (error) {
            setExportingState(false);
            Alert.error('Export Failed', error?.message || 'Failed to export customers.');
        }
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeCustomerExportModal);
} else {
    initializeCustomerExportModal();
}
