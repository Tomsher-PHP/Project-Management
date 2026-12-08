export function initCustomerTicketsListing() {
    const root = document.querySelector('[data-cp-tickets-root]');
    if (!root || root.dataset.cpTicketsInitialized === 'true') {
        return;
    }

    root.dataset.cpTicketsInitialized = 'true';

    const indexUrl = root.dataset.indexUrl;
    const summaryContainer = root.querySelector('[data-cp-tickets-summary-container]');
    const listContainer = root.querySelector('[data-cp-tickets-list-container]');
    const filterForm = root.querySelector('[data-cp-tickets-filter-form]');
    const searchInput = root.querySelector('#cp-ticket-search');
    const clearBtn = root.querySelector('[data-cp-tickets-clear-filters]');
    const statusGroupInput = root.querySelector('[data-cp-filter-status-group]');
    const sortByInput = root.querySelector('[data-cp-filter-sort-by]');
    const sortDirInput = root.querySelector('[data-cp-filter-sort-dir]');
    const statusSelect = root.querySelector('#cp-ticket-filter-status');

    if (!indexUrl || !listContainer || !filterForm) {
        return;
    }

    let searchDebounceTimer = null;

    const updateClearButtonVisibility = () => {
        if (!clearBtn) return;

        const formData = new FormData(filterForm);
        const hasFilters = ['search', 'project_id', 'category_id', 'status_id', 'status_group', 'priority', 'created_from', 'created_to']
            .some((key) => String(formData.get(key) || '').trim() !== '');

        clearBtn.classList.toggle('hidden', !hasFilters);
    };

    const buildQueryUrl = (page = 1) => {
        const url = new URL(indexUrl, window.location.origin);
        const formData = new FormData(filterForm);

        for (const [key, value] of formData.entries()) {
            const trimmed = String(value || '').trim();
            if (trimmed !== '') {
                url.searchParams.set(key, trimmed);
            }
        }

        if (page > 1) {
            url.searchParams.set('page', String(page));
        } else {
            url.searchParams.delete('page');
        }

        return url;
    };

    const updateSidebarUnreadBadge = (count) => {
        document.querySelectorAll('[data-cp-sidebar-unread-badge]').forEach((badge) => {
            const numeric = Number(count) || 0;
            badge.textContent = String(numeric);
            badge.classList.toggle('hidden', numeric <= 0);
        });
    };

    const fetchListing = async (targetUrl, { pushHistory = true } = {}) => {
        listContainer.classList.add('opacity-60', 'pointer-events-none');

        try {
            const response = await fetch(targetUrl.toString(), {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (response.status === 401 || response.status === 419) {
                window.location.href = '/c-portal/login';
                return;
            }

            const result = await response.json();
            if (!response.ok || !result.status) {
                throw new Error(result.message || 'Unable to load tickets.');
            }

            const data = result.data || {};
            if (summaryContainer && typeof data.summary_html === 'string') {
                summaryContainer.innerHTML = data.summary_html;
            }
            if (typeof data.list_html === 'string') {
                listContainer.innerHTML = data.list_html;
            }
            if (typeof data.unread_count !== 'undefined') {
                updateSidebarUnreadBadge(data.unread_count);
            }

            if (pushHistory) {
                window.history.replaceState({}, '', targetUrl.toString());
            }

            updateClearButtonVisibility();
        } catch (error) {
            console.error(error);
        } finally {
            listContainer.classList.remove('opacity-60', 'pointer-events-none');
        }
    };

    filterForm.addEventListener('submit', (event) => {
        event.preventDefault();
        fetchListing(buildQueryUrl(1));
    });

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            window.clearTimeout(searchDebounceTimer);
            searchDebounceTimer = window.setTimeout(() => {
                fetchListing(buildQueryUrl(1));
            }, 350);
        });
    }

    filterForm.querySelectorAll('select, input.datepicker').forEach((el) => {
        el.addEventListener('change', () => {
            if (el === statusSelect && statusGroupInput) {
                statusGroupInput.value = '';
            }
            fetchListing(buildQueryUrl(1));
        });
    });

    clearBtn?.addEventListener('click', () => {
        filterForm.reset();
        if (statusGroupInput) statusGroupInput.value = '';
        if (sortByInput) sortByInput.value = '';
        if (sortDirInput) sortDirInput.value = 'desc';

        filterForm.querySelectorAll('select').forEach((sel) => {
            if (sel.tomselect) {
                sel.tomselect.clear(true);
            }
        });

        fetchListing(buildQueryUrl(1));
    });

    root.addEventListener('click', (event) => {
        const card = event.target.closest('[data-cp-ticket-summary-card]');
        if (card) {
            event.preventDefault();
            if (statusGroupInput) {
                statusGroupInput.value = card.getAttribute('data-cp-ticket-summary-card') || '';
            }
            if (statusSelect) {
                statusSelect.value = '';
                if (statusSelect.tomselect) {
                    statusSelect.tomselect.clear(true);
                }
            }
            fetchListing(buildQueryUrl(1));
            return;
        }

        const sortLink = event.target.closest('thead a[href]');
        if (sortLink && listContainer.contains(sortLink)) {
            const href = sortLink.getAttribute('href');
            if (!href || href === '#') return;
            event.preventDefault();
            const sortUrl = new URL(href, window.location.origin);
            if (sortByInput) {
                sortByInput.value = sortUrl.searchParams.get('sort_by') || '';
            }
            if (sortDirInput) {
                sortDirInput.value = sortUrl.searchParams.get('sort_dir') || 'asc';
            }
            fetchListing(buildQueryUrl(1));
            return;
        }

        const pageLink = event.target.closest('nav a[href], .pagination a[href]');
        if (pageLink && listContainer.contains(pageLink)) {
            const href = pageLink.getAttribute('href');
            if (!href || href === '#') return;
            event.preventDefault();
            const linkUrl = new URL(href, window.location.origin);
            fetchListing(linkUrl);
        }
    });

    listContainer.addEventListener('change', (event) => {
        const perPageSelect = event.target.closest('select[name="per_page"]');
        if (perPageSelect) {
            let hiddenPerPage = filterForm.querySelector('[data-cp-filter-per-page]');
            if (!hiddenPerPage) {
                hiddenPerPage = document.createElement('input');
                hiddenPerPage.type = 'hidden';
                hiddenPerPage.name = 'per_page';
                hiddenPerPage.setAttribute('data-cp-filter-per-page', 'true');
                filterForm.appendChild(hiddenPerPage);
            }
            hiddenPerPage.value = perPageSelect.value;
            fetchListing(buildQueryUrl(1));
        }
    });

    document.addEventListener('cp:ticket-saved', () => {
        const currentUrl = new URL(window.location.href);
        const page = Number(currentUrl.searchParams.get('page') || 1);
        fetchListing(buildQueryUrl(page), { pushHistory: false });
    });
}
