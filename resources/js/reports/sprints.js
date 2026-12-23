document.addEventListener('DOMContentLoaded', function () {
    const exportForm = document.getElementById('sprint-report-export-form');
    const columnManager = document.querySelector('.column-manager[data-report="sprint_report"]');

    if (!exportForm) {
        return;
    }

    const visibleColumnsInput = exportForm.querySelector('input[name="visible_columns"]');
    const columnOrder = JSON.parse(exportForm.dataset.columnOrder || '[]');
    const storageKey = 'column_manager_sprint_report';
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

document.addEventListener('DOMContentLoaded', function () {
    const projectSelect = document.getElementById('sprint-report-project-filter');
    const milestoneSelect = document.getElementById('sprint-report-milestone-filter');
    const milestonesUrl = milestoneSelect?.dataset.milestonesUrl || '';

    if (!projectSelect || !milestoneSelect || !milestonesUrl) {
        return;
    }

    const normalizeValues = (value) => {
        if (Array.isArray(value)) {
            return value.map((item) => String(item)).filter(Boolean);
        }

        if (value === null || value === undefined || value === '') {
            return [];
        }

        return [String(value)];
    };

    const getSelectedValues = (select) => {
        if (select.tomselect) {
            return normalizeValues(select.tomselect.getValue());
        }

        return Array.from(select.selectedOptions)
            .map((option) => String(option.value))
            .filter(Boolean);
    };

    const rebuildSelectOptions = (select, options, selectedValues = []) => {
        const normalizedOptions = options.map((option) => ({
            value: String(option.id),
            text: option.name,
        }));
        const allowedValues = new Set(normalizedOptions.map((option) => option.value));
        const nextSelectedValues = normalizeValues(selectedValues).filter((value) => allowedValues.has(value));

        if (select.tomselect) {
            select.tomselect.clear(true);
            select.tomselect.clearOptions();
            select.tomselect.addOption(normalizedOptions);
            select.tomselect.refreshOptions(false);

            if (nextSelectedValues.length) {
                select.tomselect.setValue(nextSelectedValues, true);
            }

            if (normalizedOptions.length) {
                select.tomselect.enable();
            } else {
                select.tomselect.disable();
            }
        }

        select.innerHTML = '';

        normalizedOptions.forEach((option) => {
            const optionElement = document.createElement('option');
            optionElement.value = option.value;
            optionElement.textContent = option.text;
            optionElement.selected = nextSelectedValues.includes(option.value);
            select.appendChild(optionElement);
        });

        select.disabled = normalizedOptions.length === 0;
    };

    const syncMilestoneState = () => {
        const hasProjects = getSelectedValues(projectSelect).length > 0;

        if (!hasProjects) {
            rebuildSelectOptions(milestoneSelect, [], []);
            return;
        }

        const optionCount = Array.from(milestoneSelect.options).filter((option) => String(option.value) !== '').length;
        const shouldDisable = optionCount === 0;

        milestoneSelect.disabled = shouldDisable;

        if (milestoneSelect.tomselect) {
            if (shouldDisable) {
                milestoneSelect.tomselect.disable();
            } else {
                milestoneSelect.tomselect.enable();
            }
        }
    };

    let abortController = null;

    const loadMilestones = async () => {
        if (abortController) {
            abortController.abort();
            abortController = null;
        }

        const selectedProjectIds = getSelectedValues(projectSelect);

        if (!selectedProjectIds.length) {
            rebuildSelectOptions(milestoneSelect, [], []);
            return;
        }

        const currentMilestoneIds = getSelectedValues(milestoneSelect);
        const url = new URL(milestonesUrl, window.location.origin);

        selectedProjectIds.forEach((projectId) => {
            url.searchParams.append('project_ids[]', projectId);
        });

        abortController = new AbortController();

        try {
            const response = await fetch(url.toString(), {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: abortController.signal,
            });

            if (!response.ok) {
                return;
            }

            const payload = await response.json();
            const milestones = Array.isArray(payload.milestones) ? payload.milestones : [];
            rebuildSelectOptions(milestoneSelect, milestones, currentMilestoneIds);
        } catch (error) {
            if (error?.name !== 'AbortError') {
                rebuildSelectOptions(milestoneSelect, [], []);
            }
        }
    };

    projectSelect.addEventListener('change', loadMilestones);
    document.addEventListener('tomselect:ready', syncMilestoneState, { once: true });
    window.requestAnimationFrame(syncMilestoneState);
});
