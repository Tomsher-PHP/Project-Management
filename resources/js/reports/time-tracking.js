document.addEventListener('DOMContentLoaded', function () {
    const exportForm = document.getElementById('time-tracking-report-export-form');
    const columnManager = document.querySelector('.column-manager[data-report="time_tracking_report"]');

    if (!columnManager) {
        return;
    }

    const visibleColumnsInput = exportForm?.querySelector('input[name="visible_columns"]');
    const columnOrder = JSON.parse(exportForm?.dataset.columnOrder || '[]');
    const storageKey = 'column_manager_time_tracking_report';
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
    const dependenciesNode = document.getElementById('time-tracking-filter-dependencies');
    const projectSelect = document.getElementById('time-tracking-project-filter');
    const milestoneSelect = document.getElementById('time-tracking-milestone-filter');
    const sprintSelect = document.getElementById('time-tracking-sprint-filter');
    const teamSelect = document.getElementById('time-tracking-team-filter');
    const userSelect = document.getElementById('time-tracking-user-filter');
    const userFilterAppliedInput = document.getElementById('time-tracking-user-filter-applied');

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
    const projectsBaseUrl = typeof dependencies.projectsBaseUrl === 'string' ? dependencies.projectsBaseUrl : '';
    const milestonesUrl = typeof dependencies.milestonesUrl === 'string' ? dependencies.milestonesUrl : '';
    const sprintsUrl = typeof dependencies.sprintsUrl === 'string' ? dependencies.sprintsUrl : '';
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
        if (!select) {
            return [];
        }

        if (select.tomselect) {
            return normalizeValues(select.tomselect.getValue());
        }

        return Array.from(select.selectedOptions)
            .map((option) => String(option.value))
            .filter(Boolean);
    };

    const rebuildSelectOptions = (select, options, selectedValues = []) => {
        if (!select) {
            return [];
        }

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

        return nextSelectedValues;
    };

    const syncCascadingSelectState = (select, hasParentSelection) => {
        if (!select) {
            return;
        }

        if (!hasParentSelection) {
            rebuildSelectOptions(select, [], []);
            return;
        }

        const optionCount = Array.from(select.options).filter((option) => String(option.value) !== '').length;
        const shouldDisable = optionCount === 0;

        select.disabled = shouldDisable;

        if (select.tomselect) {
            if (shouldDisable) {
                select.tomselect.disable();
            } else {
                select.tomselect.enable();
            }
        }
    };

    if (projectSelect && milestoneSelect && sprintSelect) {
        const filterForm = projectSelect.closest('form');
        let milestoneAbortController = null;
        let sprintAbortController = null;

        const buildFilterQueryParams = (excludedKeys = []) => {
            const params = new URLSearchParams();
            const excludedSet = new Set(excludedKeys);

            if (filterForm) {
                const formData = new FormData(filterForm);

                for (const [key, value] of formData.entries()) {
                    if (excludedSet.has(key)) {
                        continue;
                    }

                    if (typeof value === 'string' && value !== '') {
                        params.append(key, value);
                    }
                }
            }

            return params;
        };

        const syncProjectSearchRoute = () => {
            if (!projectsBaseUrl) {
                return;
            }

            const params = buildFilterQueryParams([
                'project_ids[]',
                'project_id[]',
                'project_milestone_id[]',
                'project_sprint_id[]',
            ]);
            const queryString = params.toString();
            projectSelect.dataset.route = queryString ? `${projectsBaseUrl}?${queryString}` : projectsBaseUrl;
        };

        const loadSprints = async () => {
            if (sprintAbortController) {
                sprintAbortController.abort();
                sprintAbortController = null;
            }

            const selectedProjectIds = getSelectedValues(projectSelect);
            const selectedMilestoneIds = getSelectedValues(milestoneSelect);

            if (!selectedProjectIds.length || !selectedMilestoneIds.length || !sprintsUrl) {
                rebuildSelectOptions(sprintSelect, [], []);
                return;
            }

            const currentSprintIds = getSelectedValues(sprintSelect);
            sprintAbortController = new AbortController();

            try {
                const response = await fetch(`${sprintsUrl}?${buildFilterQueryParams().toString()}`, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: sprintAbortController.signal,
                });

                if (!response.ok) {
                    return;
                }

                const payload = await response.json();
                const sprints = Array.isArray(payload.sprints) ? payload.sprints : [];
                rebuildSelectOptions(sprintSelect, sprints, currentSprintIds);
            } catch (error) {
                if (error?.name !== 'AbortError') {
                    rebuildSelectOptions(sprintSelect, [], []);
                }
            }
        };

        const loadMilestones = async () => {
            if (milestoneAbortController) {
                milestoneAbortController.abort();
                milestoneAbortController = null;
            }

            if (sprintAbortController) {
                sprintAbortController.abort();
                sprintAbortController = null;
            }

            const selectedProjectIds = getSelectedValues(projectSelect);

            if (!selectedProjectIds.length || !milestonesUrl) {
                rebuildSelectOptions(milestoneSelect, [], []);
                rebuildSelectOptions(sprintSelect, [], []);
                return;
            }

            const currentMilestoneIds = getSelectedValues(milestoneSelect);
            milestoneAbortController = new AbortController();

            try {
                const response = await fetch(`${milestonesUrl}?${buildFilterQueryParams().toString()}`, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    signal: milestoneAbortController.signal,
                });

                if (!response.ok) {
                    return;
                }

                const payload = await response.json();
                const milestones = Array.isArray(payload.milestones) ? payload.milestones : [];
                const nextMilestoneIds = rebuildSelectOptions(milestoneSelect, milestones, currentMilestoneIds);

                if (nextMilestoneIds.length) {
                    await loadSprints();
                } else {
                    rebuildSelectOptions(sprintSelect, [], []);
                }
            } catch (error) {
                if (error?.name !== 'AbortError') {
                    rebuildSelectOptions(milestoneSelect, [], []);
                    rebuildSelectOptions(sprintSelect, [], []);
                }
            }
        };

        const initializeProjectCascade = () => {
            const hasProjects = getSelectedValues(projectSelect).length > 0;
            syncCascadingSelectState(milestoneSelect, hasProjects);
            const hasMilestones = hasProjects && getSelectedValues(milestoneSelect).length > 0;
            syncCascadingSelectState(sprintSelect, hasMilestones);
        };

        projectSelect.addEventListener('change', loadMilestones);
        milestoneSelect.addEventListener('change', loadSprints);
        filterForm?.addEventListener('change', syncProjectSearchRoute);

        document.addEventListener('tomselect:ready', () => {
            syncProjectSearchRoute();
            initializeProjectCascade();
        }, {
            once: true,
        });
        window.requestAnimationFrame(() => {
            syncProjectSearchRoute();
            initializeProjectCascade();
        });
    }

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
