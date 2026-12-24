import { initTomSelect } from '../../components/tom-select';
import { initDatepicker } from '../../components/datepicker';
import { initTimepicker } from '../../components/timepicker';

document.addEventListener('DOMContentLoaded', () => {
    const tabsRoot = document.querySelector('[data-cp-project-tabs]');

    if (!tabsRoot) {
        return;
    }

    const projectId = tabsRoot.dataset.projectId;
    const defaultTab = tabsRoot.dataset.defaultTab || 'overview';
    const forceInitialTab = tabsRoot.dataset.forceInitialTab || null;
    const tabsUrlTemplate = tabsRoot.dataset.tabsUrlTemplate;
    const triggers = Array.from(tabsRoot.querySelectorAll('[data-cp-project-tab-trigger]'));
    const panels = Array.from(tabsRoot.querySelectorAll('[data-cp-project-tab-panel]'));
    const availableTabs = triggers.map((trigger) => trigger.dataset.cpProjectTabTrigger);
    const params = new URLSearchParams(window.location.search);
    let activeRequestTab = null;

    if (!projectId || !tabsUrlTemplate || !triggers.length || !panels.length) {
        return;
    }

    const getPanel = (tab) => tabsRoot.querySelector(`[data-cp-project-tab-panel="${tab}"]`);

    const setActiveStyles = (activeTab) => {
        triggers.forEach((trigger) => {
            const isActive = trigger.dataset.cpProjectTabTrigger === activeTab;
            trigger.classList.toggle('border-success-300', isActive);
            trigger.classList.toggle('text-success-300', isActive);
            trigger.classList.toggle('border-transparent', !isActive);
            trigger.classList.toggle('text-bgray-700', !isActive);
        });
    };

    const showTab = (tab) => {
        panels.forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.cpProjectTabPanel !== tab);
        });

        setActiveStyles(tab);
    };

    const scrollCurrentCpRoadmapStageIntoView = (root = document) => {
        const roadmap = root.querySelector ? root.querySelector('[data-cp-overview-roadmap]') : document.querySelector('[data-cp-overview-roadmap]');
        if (!roadmap) {
            return;
        }

        const scrollContainer = roadmap.querySelector('[data-cp-roadmap-scroll]');
        const currentStage = scrollContainer?.querySelector('[data-cp-roadmap-stage][data-is-current="1"]');
        if (!scrollContainer || !currentStage) {
            return;
        }

        if (scrollContainer.scrollWidth > scrollContainer.clientWidth) {
            currentStage.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        }
    };

    const initializeInjectedContent = (panel) => {
        initTomSelect(panel);
        initDatepicker('.datepicker', {}, panel);
        initTimepicker('.timepicker', {}, panel);
        scrollCurrentCpRoadmapStageIntoView(panel);
    };

    const loadTab = async (tab, { forceReload = false } = {}) => {
        const panel = getPanel(tab);

        if (!panel) {
            return;
        }

        if (panel.dataset.loaded === 'true' && !forceReload) {
            showTab(tab);
            return;
        }

        if (activeRequestTab === tab) {
            return;
        }

        activeRequestTab = tab;
        showTab(tab);
        panel.innerHTML = `
            <div class="flex items-center justify-center rounded-xl border border-dashed border-bgray-300 px-6 py-12 text-sm font-medium text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                Loading ${tab.charAt(0).toUpperCase() + tab.slice(1)}...
            </div>
        `;

        try {
            const requestUrl = new URL(tabsUrlTemplate.replace('__TAB__', tab), window.location.origin);

            const response = await fetch(requestUrl.toString(), {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const result = await response.json();

            if (!response.ok || !result.status) {
                throw new Error(result.message || `Unable to load the ${tab} tab.`);
            }

            panel.innerHTML = result.html;
            panel.dataset.loaded = 'true';
            initializeInjectedContent(panel);
            showTab(tab);
        } catch (error) {
            panel.dataset.loaded = 'false';
            panel.innerHTML = `
                <div class="rounded-xl border border-red-200 bg-red-50 px-6 py-4 text-sm font-medium text-red-700 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-300">
                    ${error.message || `Unable to load the ${tab} tab.`}
                </div>
            `;
        } finally {
            activeRequestTab = null;
        }
    };

    triggers.forEach((trigger) => {
        trigger.addEventListener('click', function () {
            const tab = this.dataset.cpProjectTabTrigger;
            loadTab(tab);
        });
    });

    document.addEventListener('cp:ticket-saved', () => {
        const ticketsPanel = getPanel('tickets');
        if (ticketsPanel && ticketsPanel.dataset.loaded === 'true') {
            loadTab('tickets', { forceReload: true });
        }
    });

    document.addEventListener('click', (event) => {
        const roadmapToggle = event.target.closest('[data-cp-roadmap-toggle]');
        if (!roadmapToggle) {
            return;
        }

        const roadmapSection = roadmapToggle.closest('[data-cp-overview-roadmap]');
        const body = roadmapSection?.querySelector('[data-cp-roadmap-body]');
        const icon = roadmapToggle.querySelector('[data-cp-roadmap-toggle-icon]');
        if (!body) {
            return;
        }

        const isExpanded = roadmapToggle.getAttribute('aria-expanded') === 'true';
        const nextExpanded = !isExpanded;
        roadmapToggle.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
        body.classList.toggle('hidden', !nextExpanded);
        icon?.classList.toggle('rotate-180', !nextExpanded);
    });

    const requestedTab = params.get('tab');
    const initialTab = availableTabs.includes(requestedTab)
        ? requestedTab
        : (forceInitialTab && availableTabs.includes(forceInitialTab)
            ? forceInitialTab
            : defaultTab);

    loadTab(initialTab);
});
