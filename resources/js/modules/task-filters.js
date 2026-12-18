const TASK_FILTER_SCRIPT_ID = 'task-filter-dependencies';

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

    return Array.from(select.selectedOptions).map((option) => String(option.value)).filter(Boolean);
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
    const nextSelectedValues = selectedValues.filter((value) => allowedValues.has(String(value)));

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

const initializeTaskFilters = () => {
    const dataNode = document.getElementById(TASK_FILTER_SCRIPT_ID);

    if (!dataNode || dataNode.dataset.initialized === 'true') {
        return;
    }

    const projectSelect = document.querySelector('select[name="project_ids[]"]') || document.querySelector('select[name="project_id[]"]');
    const milestoneSelect = document.querySelector('select[name="project_milestone_id[]"]');
    const sprintSelect = document.querySelector('select[name="project_sprint_id[]"]');

    if (!projectSelect || !milestoneSelect || !sprintSelect) {
        return;
    }

    let dependencies = { milestones: [], sprints: [] };

    try {
        dependencies = JSON.parse(dataNode.textContent || '{}');
    } catch (error) {
        return;
    }

    const milestonesUrl = typeof dependencies.milestonesUrl === 'string' ? dependencies.milestonesUrl : '';
    const sprintsUrl = typeof dependencies.sprintsUrl === 'string' ? dependencies.sprintsUrl : '';

    if (milestonesUrl && sprintsUrl) {
        let milestoneAbortController = null;
        let sprintAbortController = null;

        const buildUrl = (baseUrl, projectIds, milestoneIds = []) => {
            const url = new URL(baseUrl, window.location.origin);

            projectIds.forEach((id) => url.searchParams.append('project_ids[]', id));
            milestoneIds.forEach((id) => url.searchParams.append('project_milestone_id[]', id));

            return url.toString();
        };

        const loadSprints = async () => {
            if (sprintAbortController) {
                sprintAbortController.abort();
                sprintAbortController = null;
            }

            const selectedProjectIds = getSelectedValues(projectSelect);
            const selectedMilestoneIds = getSelectedValues(milestoneSelect);

            if (!selectedProjectIds.length || !selectedMilestoneIds.length) {
                rebuildSelectOptions(sprintSelect, [], []);
                return;
            }

            const currentSprintIds = getSelectedValues(sprintSelect);
            sprintAbortController = new AbortController();

            try {
                const response = await fetch(buildUrl(sprintsUrl, selectedProjectIds, selectedMilestoneIds), {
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

            if (!selectedProjectIds.length) {
                rebuildSelectOptions(milestoneSelect, [], []);
                rebuildSelectOptions(sprintSelect, [], []);
                return;
            }

            const currentMilestoneIds = getSelectedValues(milestoneSelect);
            milestoneAbortController = new AbortController();

            try {
                const response = await fetch(buildUrl(milestonesUrl, selectedProjectIds), {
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

        const syncInitialCascade = () => {
            const hasProjects = getSelectedValues(projectSelect).length > 0;
            syncCascadingSelectState(milestoneSelect, hasProjects);
            const hasMilestones = hasProjects && getSelectedValues(milestoneSelect).length > 0;
            syncCascadingSelectState(sprintSelect, hasMilestones);
        };

        projectSelect.addEventListener('change', loadMilestones);
        milestoneSelect.addEventListener('change', loadSprints);

        dataNode.dataset.initialized = 'true';
        syncInitialCascade();
        document.addEventListener('tomselect:ready', syncInitialCascade, { once: true });
        window.requestAnimationFrame(syncInitialCascade);
        return;
    }

    const allModules = Array.isArray(dependencies.milestones) ? dependencies.milestones : [];
    const allSprints = Array.isArray(dependencies.sprints) ? dependencies.sprints : [];

    const syncDependentFilters = () => {
        const selectedProjectIds = getSelectedValues(projectSelect);
        const currentMilestoneIds = getSelectedValues(milestoneSelect);
        const currentSprintIds = getSelectedValues(sprintSelect);

        const filteredModules = selectedProjectIds.length
            ? allModules.filter((milestone) => selectedProjectIds.includes(String(milestone.project_id)))
            : allModules;

        const nextMilestoneIds = rebuildSelectOptions(milestoneSelect, filteredModules, currentMilestoneIds);

        const filteredSprints = nextMilestoneIds.length
            ? allSprints.filter((sprint) => nextMilestoneIds.includes(String(sprint.project_milestone_id)))
            : selectedProjectIds.length
                ? allSprints.filter((sprint) => selectedProjectIds.includes(String(sprint.project_id)))
                : allSprints;

        rebuildSelectOptions(sprintSelect, filteredSprints, currentSprintIds);
    };

    projectSelect.addEventListener('change', syncDependentFilters);
    milestoneSelect.addEventListener('change', syncDependentFilters);

    dataNode.dataset.initialized = 'true';
    syncDependentFilters();
};

document.addEventListener('tomselect:ready', initializeTaskFilters);
document.addEventListener('DOMContentLoaded', initializeTaskFilters);
