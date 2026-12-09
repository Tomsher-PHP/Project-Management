import Alert from '../../alert';
import { initTicketFormModal } from '../ticket/ticket';

function initProjectTicketsTab(panel) {
    const root = panel?.querySelector('[data-project-tickets-root]');
    if (!root || root.dataset.projectTicketsInitialized === 'true') {
        return;
    }

    root.dataset.projectTicketsInitialized = 'true';

    const indexUrl = root.dataset.indexUrl;
    const summaryContainer = root.querySelector('[data-project-tickets-summary-container]');
    const listContainer = root.querySelector('[data-project-tickets-list-container]');
    const filterBar = root.querySelector('[data-project-tickets-filter-bar]');

    if (!indexUrl || !listContainer) {
        return;
    }

    const indexPathname = new URL(indexUrl, window.location.origin).pathname;

    const fixedProject = {
        id: root.dataset.fixedProjectId || '',
        name: root.dataset.fixedProjectName || '',
        projectCode: root.dataset.fixedProjectCode || '—',
        customerName: root.dataset.fixedCustomerName || '—',
    };

    const state = {
        search: '',
        category_id: '',
        status_id: '',
        priority: '',
        assigned_to: '',
        assignment: '',
        read_status: '',
        created_from: '',
        created_to: '',
        summary_group: '',
        sort_by: '',
        sort_dir: '',
        per_page: '',
        page: 1,
    };

    let searchDebounceTimer = null;
    let activeController = null;

    const buildRequestUrl = () => {
        const url = new URL(indexUrl, window.location.origin);

        Object.entries(state).forEach(([key, value]) => {
            if (value !== null && value !== undefined && String(value).trim() !== '') {
                if (key === 'page' && Number(value) <= 1) {
                    return;
                }
                url.searchParams.set(key, String(value).trim());
            }
        });

        return url.toString();
    };

    const bindPerPageSelect = () => {
        const perPageSelect = listContainer.querySelector('select[name="per_page"]');
        if (!perPageSelect) {
            return;
        }

        perPageSelect.removeAttribute('onchange');
        perPageSelect.onchange = null;

        if (perPageSelect.dataset.projectTicketPerPageBound === 'true') {
            return;
        }
        perPageSelect.dataset.projectTicketPerPageBound = 'true';

        perPageSelect.addEventListener('change', () => {
            state.per_page = perPageSelect.value || '';
            state.page = 1;
            fetchTickets();
        });
    };

    const fetchTickets = async () => {
        if (activeController) {
            activeController.abort();
        }
        activeController = new AbortController();

        try {
            const response = await fetch(buildRequestUrl(), {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: activeController.signal,
            });

            if (response.status === 401 || response.status === 419) {
                window.location.href = '/login';
                return;
            }

            const result = await response.json();
            if (!response.ok || !result.status) {
                throw new Error(result.message || 'Unable to load project tickets.');
            }

            const data = result.data || {};
            if (summaryContainer && typeof data.summary_html === 'string') {
                summaryContainer.innerHTML = data.summary_html;
            }
            if (typeof data.list_html === 'string') {
                listContainer.innerHTML = data.list_html;
                bindPerPageSelect();
            }
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }
            Alert.error(error.message || 'Unable to load project tickets.');
        } finally {
            activeController = null;
        }
    };

    const resetFilters = () => {
        Object.keys(state).forEach((key) => {
            state[key] = key === 'page' ? 1 : '';
        });

        if (filterBar) {
            filterBar.querySelectorAll('[data-project-ticket-filter]').forEach((el) => {
                if (el.tomselect) {
                    el.tomselect.setValue('', true);
                } else if (el._flatpickr) {
                    el._flatpickr.clear();
                } else {
                    el.value = '';
                }
            });
        }

        fetchTickets();
    };

    const modalApi = initTicketFormModal(root, () => fetchTickets(), { fixedProject });

    bindPerPageSelect();

    if (filterBar) {
        filterBar.querySelectorAll('[data-project-ticket-filter]').forEach((el) => {
            const key = el.getAttribute('data-project-ticket-filter');
            if (!key) return;

            if (key === 'search') {
                el.addEventListener('input', () => {
                    clearTimeout(searchDebounceTimer);
                    searchDebounceTimer = setTimeout(() => {
                        state.search = el.value.trim();
                        state.page = 1;
                        fetchTickets();
                    }, 300);
                });
                return;
            }

            el.addEventListener('change', () => {
                state[key] = el.value || '';
                if (key === 'status_id' && state.status_id !== '') {
                    state.summary_group = '';
                }
                state.page = 1;
                fetchTickets();
            });
        });
    }

    root.addEventListener('click', (event) => {
        const createBtn = event.target.closest('[data-ticket-create-trigger]');
        if (createBtn) {
            modalApi.openCreateModal();
            return;
        }

        const editBtn = event.target.closest('[data-ticket-edit-trigger]');
        if (editBtn) {
            const ticketId = editBtn.getAttribute('data-ticket-edit-trigger');
            if (ticketId) {
                modalApi.openEditModal(ticketId);
            }
            return;
        }

        const resetBtn = event.target.closest('[data-project-ticket-reset]');
        if (resetBtn) {
            resetFilters();
            return;
        }

        const summaryBtn = event.target.closest('[data-ticket-summary-card]');
        if (summaryBtn) {
            const group = summaryBtn.getAttribute('data-ticket-summary-card');
            state.summary_group = !group || group === 'total' ? '' : group;
            state.status_id = '';
            state.page = 1;

            const statusSelect = filterBar?.querySelector('[data-project-ticket-filter="status_id"]');
            if (statusSelect?.tomselect) {
                statusSelect.tomselect.setValue('', true);
            } else if (statusSelect) {
                statusSelect.value = '';
            }

            fetchTickets();
        }
    });

    listContainer.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link) return;

        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) {
            return;
        }

        const resolvedUrl = new URL(href, window.location.origin);

        if (link.closest('thead')) {
            event.preventDefault();
            state.sort_by = resolvedUrl.searchParams.get('sort_by') || '';
            state.sort_dir = resolvedUrl.searchParams.get('sort_dir') || 'asc';
            state.page = 1;
            fetchTickets();
            return;
        }

        if (resolvedUrl.pathname === indexPathname) {
            event.preventDefault();
            state.page = Number(resolvedUrl.searchParams.get('page') || 1);
            if (resolvedUrl.searchParams.has('per_page')) {
                state.per_page = resolvedUrl.searchParams.get('per_page') || '';
            }
            fetchTickets();
        }
    });
}

document.addEventListener('project-tab:loaded', (event) => {
    if (event.detail?.tab === 'tickets') {
        initProjectTicketsTab(event.detail.panel);
    }
});
