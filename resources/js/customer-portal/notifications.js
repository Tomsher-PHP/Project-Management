const state = {
    initialized: false,
    pollTimer: null,
    isFetchingFeed: false,
    isMarkingAll: false,
    pendingReadIds: new Set(),
    stateVersion: 0,
    lastFeedAt: 0,
    config: null,
};

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function getConfig() {
    const el = document.querySelector('[data-cp-notifications-config]');
    if (!el) {
        return null;
    }

    const feedUrl = el.getAttribute('data-feed-url');
    const markReadUrlTemplate = el.getAttribute('data-mark-read-url-template');
    const markAllUrl = el.getAttribute('data-mark-all-url');
    const pollInterval = Number.parseInt(el.getAttribute('data-poll-interval') || '60000', 10);

    if (!feedUrl || !markReadUrlTemplate || !markAllUrl) {
        return null;
    }

    return {
        feedUrl,
        markReadUrlTemplate,
        markAllUrl,
        pollInterval: Number.isFinite(pollInterval) && pollInterval >= 5000 ? pollInterval : 60000,
    };
}

function buildMarkReadUrl(id) {
    return state.config.markReadUrlTemplate.replace('__ID__', encodeURIComponent(String(id)));
}

function formatBadgeCount(count) {
    return count > 99 ? '99+' : String(Math.max(0, count));
}

function closeAllProfileDropdowns() {
    document.querySelectorAll('[data-cp-profile-wrapper]').forEach((wrapper) => {
        const box = wrapper.querySelector('[data-cp-profile-box]');
        const outside = wrapper.querySelector('[data-cp-profile-outside]');
        const trigger = wrapper.querySelector('[data-cp-profile-trigger]');
        box?.classList.add('hidden');
        box?.classList.remove('block');
        outside?.classList.add('hidden');
        outside?.classList.remove('block');
        trigger?.setAttribute('aria-expanded', 'false');
    });
}

export function closeAllNotificationDropdowns() {
    document.querySelectorAll('[data-cp-notification-wrapper]').forEach((wrapper) => {
        const box = wrapper.querySelector('[data-cp-notification-box]');
        const outside = wrapper.querySelector('[data-cp-notification-outside]');
        const trigger = wrapper.querySelector('[data-cp-notification-trigger]');
        box?.classList.add('hidden');
        box?.classList.remove('block');
        outside?.classList.add('hidden');
        outside?.classList.remove('block');
        trigger?.setAttribute('aria-expanded', 'false');
    });
}

function updateUnreadBadges(unreadCount) {
    const count = Math.max(0, Number.parseInt(unreadCount, 10) || 0);
    const label = formatBadgeCount(count);

    document.querySelectorAll('[data-cp-notification-badge]').forEach((badge) => {
        badge.setAttribute('data-count', String(count));
        badge.textContent = label;
        badge.classList.toggle('hidden', count === 0);
    });

    document.querySelectorAll('[data-cp-notification-dropdown-count]').forEach((pill) => {
        pill.textContent = `${label} unread`;
        pill.classList.toggle('hidden', count === 0);
    });

    document.querySelectorAll('[data-cp-notification-tab-unread]').forEach((tabBadge) => {
        tabBadge.textContent = label;
        tabBadge.classList.toggle('hidden', count === 0);
    });

    document.querySelectorAll('[data-cp-notification-mark-all]').forEach((button) => {
        button.classList.toggle('hidden', count === 0);
    });
}

function createIconSvg(isTicket) {
    const svgNS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('class', 'h-4 w-4');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.8');

    const path = document.createElementNS(svgNS, 'path');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    path.setAttribute(
        'd',
        isTicket
            ? 'M7 8h10M7 12h6m-8 8l4-4h10a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'
            : 'M3 7a2 2 0 012-2h5l2 2h7a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z'
    );

    svg.appendChild(path);
    return svg;
}

function buildDropdownItemElement(item) {
    const isUnread = !item.is_read;
    const isTicket = String(item.type || '').startsWith('ticket.');

    const li = document.createElement('li');
    li.setAttribute('data-cp-notification-dropdown-item', '');
    li.setAttribute('data-notification-id', String(item.id));
    li.setAttribute('data-is-read', isUnread ? '0' : '1');

    const button = document.createElement('button');
    button.type = 'button';
    button.setAttribute('data-cp-notification-item-trigger', '');
    button.setAttribute('data-notification-id', String(item.id));
    button.className = [
        'flex w-full items-start gap-3 px-4 py-3 text-left transition hover:bg-bgray-50 dark:hover:bg-darkblack-500',
        isUnread ? 'bg-success-50/40 dark:bg-darkblack-500/70' : '',
    ]
        .filter(Boolean)
        .join(' ');

    const iconWrap = document.createElement('div');
    iconWrap.className = [
        'mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg',
        isTicket
            ? 'bg-blue-50 text-blue-500 dark:bg-darkblack-400 dark:text-blue-400'
            : 'bg-success-50 text-success-400 dark:bg-darkblack-400 dark:text-success-300',
    ].join(' ');
    iconWrap.appendChild(createIconSvg(isTicket));

    const content = document.createElement('div');
    content.className = 'min-w-0 flex-1';

    const titleRow = document.createElement('div');
    titleRow.className = 'flex items-start justify-between gap-2';

    const title = document.createElement('p');
    title.className = 'truncate text-xs font-semibold text-bgray-900 dark:text-white';
    title.textContent = item.title || '';
    titleRow.appendChild(title);

    if (isUnread) {
        const dot = document.createElement('span');
        dot.setAttribute('data-cp-notification-unread-dot', '');
        dot.setAttribute('aria-label', 'Unread');
        dot.className = 'mt-1 h-2 w-2 shrink-0 rounded-full bg-success-300';
        titleRow.appendChild(dot);
    }

    const message = document.createElement('p');
    message.className = 'mt-0.5 line-clamp-2 text-xs text-bgray-700 dark:text-bgray-300';
    message.textContent = item.message || '';

    const time = document.createElement('p');
    time.className = 'mt-1 text-[11px] text-bgray-500 dark:text-bgray-400';
    time.textContent = item.relative_time || '';

    content.appendChild(titleRow);
    content.appendChild(message);
    content.appendChild(time);

    button.appendChild(iconWrap);
    button.appendChild(content);
    li.appendChild(button);

    return li;
}

function renderDropdownLists(items) {
    document.querySelectorAll('[data-cp-notification-list]').forEach((list) => {
        list.textContent = '';

        if (!Array.isArray(items) || items.length === 0) {
            const emptyLi = document.createElement('li');
            emptyLi.setAttribute('data-cp-notification-empty', '');
            emptyLi.className = 'px-4 py-8 text-center text-xs text-bgray-600 dark:text-bgray-300';
            emptyLi.textContent = "You're all caught up.";
            list.appendChild(emptyLi);
            return;
        }

        items.forEach((item) => {
            list.appendChild(buildDropdownItemElement(item));
        });
    });
}

function markDropdownItemsRead(notificationId = null) {
    document.querySelectorAll('[data-cp-notification-dropdown-item]').forEach((li) => {
        const id = li.getAttribute('data-notification-id');
        if (notificationId !== null && String(notificationId) !== id) {
            return;
        }

        li.setAttribute('data-is-read', '1');
        const button = li.querySelector('[data-cp-notification-item-trigger]');
        button?.classList.remove('bg-success-50/40', 'dark:bg-darkblack-500/70');
        li.querySelector('[data-cp-notification-unread-dot]')?.remove();
    });
}

function syncListingPageAfterRead(notificationId = null, unreadCount = null) {
    const page = document.querySelector('[data-cp-notifications-list-page]');
    if (!page) {
        return;
    }

    const activeFilter = page.getAttribute('data-active-filter') || 'all';
    const itemsContainer = page.querySelector('[data-cp-notifications-page-items]');
    const paginationEl = page.querySelector('[data-cp-notifications-pagination]');
    const items = page.querySelectorAll('[data-cp-notification-item]');

    items.forEach((itemEl) => {
        const id = itemEl.getAttribute('data-notification-id');
        if (notificationId !== null && String(notificationId) !== id) {
            return;
        }

        if (activeFilter === 'unread') {
            itemEl.remove();
            return;
        }

        itemEl.setAttribute('data-is-read', '1');
        itemEl.classList.remove(
            'border-success-300/60',
            'bg-success-50/40',
            'dark:border-success-400/30',
            'dark:bg-darkblack-500'
        );
        itemEl.classList.add('border-bgray-200', 'bg-white', 'dark:border-darkblack-400', 'dark:bg-darkblack-600');

        const badge = itemEl.querySelector('[data-cp-notification-status-badge]');
        if (badge) {
            badge.textContent = 'Read';
            badge.classList.remove('bg-success-300', 'text-white');
            badge.classList.add('bg-bgray-100', 'text-bgray-600', 'dark:bg-darkblack-400', 'dark:text-bgray-300');
        }

        itemEl.querySelector('[data-cp-notification-mark-single]')?.remove();
    });

    if (activeFilter === 'unread' && itemsContainer) {
        const remainingOnPage = itemsContainer.querySelectorAll('[data-cp-notification-item]').length;
        if (remainingOnPage === 0) {
            if (unreadCount !== null && unreadCount > 0) {
                const firstPageUrl = page.getAttribute('data-first-page-url');
                if (firstPageUrl) {
                    window.location.assign(firstPageUrl);
                    return;
                }
            }

            paginationEl?.classList.add('hidden');

            if (!itemsContainer.querySelector('[data-cp-notifications-page-empty]')) {
                const empty = document.createElement('div');
                empty.setAttribute('data-cp-notifications-page-empty', '');
                empty.className =
                    'rounded-xl border border-dashed border-bgray-300 bg-white px-6 py-12 text-center text-sm text-bgray-600 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300';
                empty.textContent = 'No unread notifications.';
                itemsContainer.appendChild(empty);
            }
        }
    }
}

function stopPolling() {
    if (state.pollTimer !== null) {
        window.clearInterval(state.pollTimer);
        state.pollTimer = null;
    }
}

function isSessionExpiredResponse(response) {
    if (response.status === 401 || response.status === 403 || response.status === 419) {
        return true;
    }

    return Boolean(response.redirected && response.url && response.url.includes('/c-portal/login'));
}

async function fetchFeed() {
    if (!state.config || state.isFetchingFeed || document.visibilityState === 'hidden') {
        return;
    }

    state.isFetchingFeed = true;
    const requestVersion = state.stateVersion;

    try {
        const response = await fetch(state.config.feedUrl, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (isSessionExpiredResponse(response)) {
            stopPolling();
            return;
        }

        if (!response.ok) {
            return;
        }

        const payload = await response.json();
        if (!payload?.success || !payload?.data) {
            return;
        }

        // Prevent stale feed responses from overwriting newer local read-state updates.
        if (state.stateVersion !== requestVersion) {
            return;
        }

        state.lastFeedAt = Date.now();
        updateUnreadBadges(payload.data.unread_count);
        renderDropdownLists(payload.data.items);
    } catch {
        // Preserve existing UI state silently during transient polling failures.
    } finally {
        state.isFetchingFeed = false;
    }
}

async function markNotificationAsRead(notificationId, navigate = false) {
    if (!state.config || !notificationId || state.pendingReadIds.has(String(notificationId))) {
        return;
    }

    state.pendingReadIds.add(String(notificationId));

    try {
        const response = await fetch(buildMarkReadUrl(notificationId), {
            method: 'PATCH',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (isSessionExpiredResponse(response)) {
            stopPolling();
            if (navigate) {
                window.location.reload();
            }
            return;
        }

        if (!response.ok) {
            return;
        }

        const payload = await response.json();
        if (!payload?.success || !payload?.data) {
            return;
        }

        state.stateVersion += 1;
        updateUnreadBadges(payload.data.unread_count);
        markDropdownItemsRead(notificationId);
        syncListingPageAfterRead(notificationId, payload.data.unread_count);

        if (navigate && payload.data.action_url) {
            window.location.assign(payload.data.action_url);
        }
    } catch {
        // Keep current state intact if request fails.
    } finally {
        state.pendingReadIds.delete(String(notificationId));
    }
}

async function markAllNotificationsAsRead() {
    if (!state.config || state.isMarkingAll) {
        return;
    }

    state.isMarkingAll = true;
    const buttons = document.querySelectorAll('[data-cp-notification-mark-all]');
    buttons.forEach((btn) => {
        btn.disabled = true;
    });

    try {
        const response = await fetch(state.config.markAllUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (isSessionExpiredResponse(response)) {
            stopPolling();
            return;
        }

        if (!response.ok) {
            return;
        }

        const payload = await response.json();
        if (!payload?.success || !payload?.data) {
            return;
        }

        state.stateVersion += 1;
        updateUnreadBadges(payload.data.unread_count);
        markDropdownItemsRead(null);
        syncListingPageAfterRead(null, payload.data.unread_count);
    } catch {
        // Keep current state intact if request fails.
    } finally {
        state.isMarkingAll = false;
        buttons.forEach((btn) => {
            btn.disabled = false;
        });
    }
}

function startPolling() {
    stopPolling();

    if (!state.config || document.visibilityState === 'hidden') {
        return;
    }

    state.pollTimer = window.setInterval(() => {
        fetchFeed();
    }, state.config.pollInterval);
}

function bindDropdownControls() {
    document.querySelectorAll('[data-cp-notification-wrapper]').forEach((wrapper) => {
        const trigger = wrapper.querySelector('[data-cp-notification-trigger]');
        const box = wrapper.querySelector('[data-cp-notification-box]');
        const outside = wrapper.querySelector('[data-cp-notification-outside]');

        if (!trigger || !box) {
            return;
        }

        const setOpen = (isOpen) => {
            if (isOpen) {
                closeAllProfileDropdowns();
                closeAllNotificationDropdowns();
            }

            box.classList.toggle('hidden', !isOpen);
            box.classList.toggle('block', isOpen);
            outside?.classList.toggle('hidden', !isOpen);
            outside?.classList.toggle('block', isOpen);
            trigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

            if (isOpen) {
                fetchFeed();
            }
        };

        trigger.addEventListener('click', (event) => {
            event.stopPropagation();
            const isCurrentlyHidden = box.classList.contains('hidden');
            setOpen(isCurrentlyHidden);
        });

        outside?.addEventListener('click', () => setOpen(false));
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeAllNotificationDropdowns();
        }
    });
}

function bindDelegatedActions() {
    document.addEventListener('click', (event) => {
        const dropdownItemTrigger = event.target.closest('[data-cp-notification-item-trigger]');
        if (dropdownItemTrigger) {
            const id = dropdownItemTrigger.getAttribute('data-notification-id');
            if (id) {
                markNotificationAsRead(id, true);
            }
            return;
        }

        const markSingleBtn = event.target.closest('[data-cp-notification-mark-single]');
        if (markSingleBtn) {
            const id = markSingleBtn.getAttribute('data-notification-id');
            if (id) {
                markNotificationAsRead(id, false);
            }
            return;
        }

        const openBtn = event.target.closest('[data-cp-notification-open]');
        if (openBtn) {
            const id = openBtn.getAttribute('data-notification-id');
            if (id) {
                markNotificationAsRead(id, true);
            }
            return;
        }

        const markAllBtn = event.target.closest('[data-cp-notification-mark-all]');
        if (markAllBtn) {
            markAllNotificationsAsRead();
        }
    });
}

function handleVisibilityChange() {
    if (document.visibilityState === 'hidden') {
        stopPolling();
        return;
    }

    if (state.config && Date.now() - state.lastFeedAt >= state.config.pollInterval) {
        fetchFeed();
    }
    startPolling();
}

export function initCustomerNotifications() {
    if (state.initialized) {
        return;
    }

    const config = getConfig();
    if (!config) {
        return;
    }

    state.initialized = true;
    state.config = config;
    state.lastFeedAt = Date.now();

    bindDropdownControls();
    bindDelegatedActions();
    document.addEventListener('visibilitychange', handleVisibilityChange);
    startPolling();
}
