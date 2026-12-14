document.addEventListener('DOMContentLoaded', function () {
    const exportForm = document.getElementById('break-work-report-export-form');
    const columnManager = document.querySelector('.column-manager[data-report="break_work_report"]');

    if (!columnManager) {
        return;
    }

    const storageKey = 'column_manager_break_work_report';
    const minimumVisibleColumns = 3;

    const getColumnCheckboxes = () => Array.from(columnManager.querySelectorAll('.cm-toggle'));

    const getCheckedColumns = () => getColumnCheckboxes().filter((checkbox) => checkbox.checked);

    const visibleColumnsInput = exportForm?.querySelector('input[name="visible_columns"]');
    const columnOrder = JSON.parse(exportForm?.dataset.columnOrder || 'null')
        || getColumnCheckboxes().map((checkbox) => checkbox.dataset.column).filter(Boolean);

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

    enforceMinimumColumns();
    syncVisibleColumns();
    exportForm?.addEventListener('submit', syncVisibleColumns);
});

document.addEventListener('DOMContentLoaded', function () {
    const dependenciesNode = document.getElementById('break-work-filter-dependencies');
    const teamSelect = document.getElementById('break-work-team-filter');
    const userSelect = document.getElementById('break-work-user-filter');
    const userFilterAppliedInput = document.getElementById('break-work-user-filter-applied');

    if (!dependenciesNode || !teamSelect || !userSelect) {
        return;
    }

    let dependencies = {
        teams: [],
    };

    try {
        dependencies = JSON.parse(dependenciesNode.textContent || '{}');
    } catch (error) {
        return;
    }

    const teams = Array.isArray(dependencies.teams) ? dependencies.teams : [];
    const hasExplicitUserFilter = dependencies.hasExplicitUserFilter === true;
    const hasUserFilterAppliedParameter = dependencies.hasUserFilterAppliedParameter === true;
    let isSyncingUsersFromTeams = false;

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

    const setSelectedValues = (select, values) => {
        const normalizedValues = normalizeValues(values);

        if (select.tomselect) {
            normalizedValues.forEach((value) => {
                if (!select.tomselect.options[value]) {
                    const option = Array.from(select.options).find((item) => item.value === value);

                    if (option) {
                        select.tomselect.addOption({
                            value,
                            text: option.textContent,
                        });
                    }
                }
            });

            select.tomselect.setValue(normalizedValues, true);
            select.tomselect.refreshItems();
            select.tomselect.refreshOptions(false);
        }

        Array.from(select.options).forEach((option) => {
            option.selected = normalizedValues.includes(String(option.value));
        });

        select.dispatchEvent(new Event('change', {
            bubbles: true,
        }));
    };

    const syncUserFilterApplied = () => {
        if (userFilterAppliedInput) {
            userFilterAppliedInput.value = getSelectedValues(userSelect).length ? '1' : '0';
        }
    };

    const ensureUserOptions = (users) => {
        const existingOptions = new Set(Array.from(userSelect.options).map((option) => String(option.value)));

        users.forEach((user) => {
            const value = String(user.id);

            if (!existingOptions.has(value)) {
                const option = document.createElement('option');
                option.value = value;
                option.textContent = user.name;
                userSelect.appendChild(option);
                existingOptions.add(value);
            }

            if (userSelect.tomselect && !userSelect.tomselect.options[value]) {
                userSelect.tomselect.addOption({
                    value,
                    text: user.name,
                });
            }
        });

        userSelect.tomselect?.refreshOptions(false);
    };

    let previousTeamIds = getSelectedValues(teamSelect);
    let savedUserIds = previousTeamIds.length ? [] : getSelectedValues(userSelect);

    const syncUsersFromTeams = () => {
        const selectedTeamIds = getSelectedValues(teamSelect);

        if (!previousTeamIds.length && selectedTeamIds.length) {
            savedUserIds = getSelectedValues(userSelect);
        }

        if (!selectedTeamIds.length) {
            isSyncingUsersFromTeams = true;
            setSelectedValues(userSelect, savedUserIds);
            isSyncingUsersFromTeams = false;
            savedUserIds = getSelectedValues(userSelect);
            previousTeamIds = selectedTeamIds;
            syncUserFilterApplied();
            return;
        }

        const usersById = new Map();

        teams
            .filter((team) => selectedTeamIds.includes(String(team.id)))
            .forEach((team) => {
                (Array.isArray(team.users) ? team.users : []).forEach((user) => {
                    usersById.set(String(user.id), user);
                });
            });

        const users = Array.from(usersById.values()).sort((first, second) => {
            return String(first.name).localeCompare(String(second.name));
        });

        ensureUserOptions(users);
        isSyncingUsersFromTeams = true;
        setSelectedValues(userSelect, users.map((user) => String(user.id)));
        isSyncingUsersFromTeams = false;
        previousTeamIds = selectedTeamIds;
        syncUserFilterApplied();
    };

    teamSelect.addEventListener('change', syncUsersFromTeams);
    userSelect.addEventListener('change', () => {
        if (!isSyncingUsersFromTeams) {
            savedUserIds = getSelectedValues(userSelect);
            syncUserFilterApplied();
        }
    });

    const initializeTeamUserSync = () => {
        if (!hasExplicitUserFilter && !hasUserFilterAppliedParameter && getSelectedValues(teamSelect).length) {
            syncUsersFromTeams();
        }
    };

    document.addEventListener('tomselect:ready', initializeTeamUserSync, {
        once: true,
    });
    window.requestAnimationFrame(initializeTeamUserSync);
    window.requestAnimationFrame(syncUserFilterApplied);
});
