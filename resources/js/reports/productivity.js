document.addEventListener('DOMContentLoaded', function () {
    const exportForm = document.getElementById('productivity-report-export-form');
    const columnManager = document.querySelector('.column-manager[data-report="productivity_report"]');

    if (!columnManager) {
        return;
    }

    const storageKey = 'column_manager_productivity_report';
    const minimumVisibleColumns = 3;
    const visibleColumnsInput = exportForm?.querySelector('input[name="visible_columns"]');
    const columnOrder = JSON.parse(exportForm?.dataset.columnOrder || '[]');

    const getColumnCheckboxes = () => Array.from(columnManager.querySelectorAll('.cm-toggle'));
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

    const syncVisibleColumns = () => {
        if (!visibleColumnsInput) {
            return;
        }

        const saved = readSavedColumns();
        const visibleColumns = columnOrder.filter((column) => saved[column] !== false);
        visibleColumnsInput.value = visibleColumns.join(',');
    };

    const enforceMinimumColumns = () => {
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
    };

    const applySavedColumns = () => {
        const saved = readSavedColumns();

        getColumnCheckboxes().forEach((checkbox) => {
            const isVisible = saved[checkbox.dataset.column] !== false;
            checkbox.checked = isVisible;
            toggleColumnVisibility(checkbox.dataset.column, isVisible);
        });

        enforceMinimumColumns();
        syncVisibleColumns();
    };

    getColumnCheckboxes().forEach((checkbox) => {
        checkbox.addEventListener('change', function () {
            const saved = readSavedColumns();
            saved[this.dataset.column] = this.checked;
            writeSavedColumns(saved);
            toggleColumnVisibility(this.dataset.column, this.checked);
            enforceMinimumColumns();
            syncVisibleColumns();
        });
    });

    columnManager.querySelector('.cm-select-all')?.addEventListener('click', () => {
        window.requestAnimationFrame(() => {
            const saved = {};

            getColumnCheckboxes().forEach((checkbox) => {
                checkbox.checked = true;
                saved[checkbox.dataset.column] = true;
                toggleColumnVisibility(checkbox.dataset.column, true);
            });

            writeSavedColumns(saved);
            enforceMinimumColumns();
            syncVisibleColumns();
        });
    });

    columnManager.querySelector('.cm-reset')?.addEventListener('click', () => {
        window.requestAnimationFrame(() => {
            localStorage.removeItem(storageKey);
            applySavedColumns();
            syncVisibleColumns();
        });
    });

    applySavedColumns();
    syncVisibleColumns();
    exportForm?.addEventListener('submit', syncVisibleColumns);
});

document.addEventListener('DOMContentLoaded', function () {
    const dependenciesNode = document.getElementById('productivity-filter-dependencies');
    const teamSelect = document.getElementById('productivity-team-filter');
    const userSelect = document.getElementById('productivity-user-filter');
    const userFilterAppliedInput = document.getElementById('productivity-user-filter-applied');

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
