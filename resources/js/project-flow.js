document.addEventListener('DOMContentLoaded', function () {
    const flowSelect = document.getElementById('project-flow-filter');
    const projectSelect = document.getElementById('project-filter');

    if (!flowSelect || !projectSelect) {
        return;
    }

    const baseRoute = projectSelect.dataset.baseRoute || projectSelect.dataset.route || '';

    const syncProjectRoute = () => {
        if (!baseRoute) {
            return;
        }

        const selectedFlows = flowSelect.tomselect
            ? [].concat(flowSelect.tomselect.getValue()).filter(Boolean)
            : Array.from(flowSelect.selectedOptions).map((option) => option.value).filter(Boolean);

        const url = new URL(baseRoute, window.location.origin);

        selectedFlows.forEach((flow) => {
            url.searchParams.append('project_flow[]', flow);
        });

        projectSelect.dataset.route = url.toString();
    };

    flowSelect.addEventListener('change', function () {
        syncProjectRoute();

        if (projectSelect.tomselect) {
            projectSelect.tomselect.clear(true);
            projectSelect.tomselect.clearOptions();
            projectSelect.tomselect.refreshOptions(false);
        }
    });

    document.addEventListener('tomselect:ready', syncProjectRoute, { once: true });
    window.requestAnimationFrame(syncProjectRoute);
});
