document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.project-timeline-toggle').forEach((button) => {
        button.addEventListener('click', function () {
            const projectId = this.dataset.projectId;
            const panel = document.querySelector(`[data-timeline-panel="${projectId}"]`);
            const projectRow = document.querySelector(`[data-project-row="${projectId}"]`);
            const chevron = this.querySelector('[data-timeline-chevron]');

            if (!panel) {
                return;
            }

            const isExpanded = this.getAttribute('aria-expanded') === 'true';
            this.setAttribute('aria-expanded', String(!isExpanded));
            this.setAttribute('aria-label', `${isExpanded ? 'Show' : 'Hide'} timelines`);
            panel.setAttribute('aria-hidden', String(isExpanded));
            panel.classList.toggle('grid-rows-[0fr]', isExpanded);
            panel.classList.toggle('opacity-0', isExpanded);
            panel.classList.toggle('grid-rows-[1fr]', !isExpanded);
            panel.classList.toggle('opacity-100', !isExpanded);
            chevron?.classList.toggle('rotate-90', !isExpanded);
            projectRow?.classList.toggle('bg-blue-50/70', !isExpanded);
            projectRow?.classList.toggle('dark:bg-blue-950/20', !isExpanded);
        });
    });
});

document.addEventListener('DOMContentLoaded', function () {
    const exportForm = document.getElementById('project-report-export-form');
    const columnManager = document.querySelector('.column-manager[data-report="project_report"]');

    if (!exportForm) {
        return;
    }

    const visibleColumnsInput = exportForm.querySelector('input[name="visible_columns"]');
    const columnOrder = JSON.parse(exportForm.dataset.columnOrder || '[]');
    const storageKey = 'column_manager_project_report';
    const minimumVisibleColumns = 3;

    const syncVisibleColumns = () => {
        if (!visibleColumnsInput) {
            return;
        }

        let saved = {};

        try {
            saved = JSON.parse(localStorage.getItem(storageKey) || '{}') || {};
        } catch (error) {
            saved = {};
        }

        const visibleColumns = columnOrder.filter((column) => saved[column] !== false);
        visibleColumnsInput.value = visibleColumns.join(',');
    };

    const getColumnCheckboxes = () => (columnManager
        ? Array.from(columnManager.querySelectorAll('.cm-toggle'))
        : []);

    const getCheckedColumns = () => getColumnCheckboxes().filter((checkbox) => checkbox.checked);

    const toggleColumnVisibility = (column, show) => {
        document.querySelectorAll('.col-' + column).forEach((element) => {
            element.style.display = show ? '' : 'none';
        });
    };

    const readSavedColumns = () => {
        try {
            return JSON.parse(localStorage.getItem(storageKey) || '{}') || {};
        } catch (error) {
            return {};
        }
    };

    const writeSavedColumns = (saved) => {
        localStorage.setItem(storageKey, JSON.stringify(saved));
    };

    const enforceMinimumColumns = () => {
        if (!columnManager) {
            return;
        }

        const checkboxes = getColumnCheckboxes();
        const checkedColumns = getCheckedColumns();

        if (checkedColumns.length < minimumVisibleColumns) {
            const saved = readSavedColumns();

            checkboxes
                .filter((checkbox) => !checkbox.checked)
                .slice(0, minimumVisibleColumns - checkedColumns.length)
                .forEach((checkbox) => {
                    checkbox.checked = true;
                    saved[checkbox.dataset.column] = true;
                    toggleColumnVisibility(checkbox.dataset.column, true);
                });

            writeSavedColumns(saved);
        }

        const nextCheckedColumns = getCheckedColumns();
        const shouldLockChecked = nextCheckedColumns.length <= minimumVisibleColumns;

        checkboxes.forEach((checkbox) => {
            checkbox.disabled = shouldLockChecked && checkbox.checked;
        });

        syncVisibleColumns();
    };

    if (columnManager) {
        const checkboxes = getColumnCheckboxes();

        checkboxes.forEach((checkbox) => {
            checkbox.addEventListener('change', function () {
                if (this.checked) {
                    enforceMinimumColumns();
                    return;
                }

                if (getCheckedColumns().length < minimumVisibleColumns) {
                    const saved = readSavedColumns();

                    this.checked = true;
                    saved[this.dataset.column] = true;
                    toggleColumnVisibility(this.dataset.column, true);
                    writeSavedColumns(saved);
                }

                enforceMinimumColumns();
            });
        });

        columnManager.querySelector('.cm-select-all')?.addEventListener('click', () => {
            window.requestAnimationFrame(enforceMinimumColumns);
        });

        columnManager.querySelector('.cm-reset')?.addEventListener('click', () => {
            window.requestAnimationFrame(enforceMinimumColumns);
        });
    }

    enforceMinimumColumns();
    syncVisibleColumns();
    exportForm.addEventListener('submit', syncVisibleColumns);
});
