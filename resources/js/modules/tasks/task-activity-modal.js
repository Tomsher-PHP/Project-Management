(() => {
    let activeRequest = null;
    let lastTrigger = null;

    const getModal = () => {
        return document.getElementById('task-activity-modal');
    };

    const getContent = () => {
        return document.getElementById('task-activity-modal-content');
    };

    const loadingContent = `
        <div class="flex shrink-0 items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
            <h3 class="text-lg font-bold text-bgray-900 dark:text-white">
                Task Activity
            </h3>

            <button
                type="button"
                data-task-activity-close
                aria-label="Close modal"
                class="flex h-8 w-8 items-center justify-center rounded-md text-xl text-bgray-500 hover:bg-bgray-100 dark:hover:bg-darkblack-500"
            >
                &times;
            </button>
        </div>

        <div class="flex min-h-[300px] flex-1 flex-col items-center justify-center gap-3 p-8">

            <div class="h-8 w-8 animate-spin rounded-full border-2 border-bgray-200 border-t-success-400"></div>

            <p class="text-sm text-bgray-500 dark:text-bgray-300">
                Loading task activity...
            </p>

        </div>
    `;

    const errorContent = `
        <div class="flex shrink-0 items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">

            <h3 class="text-lg font-bold text-bgray-900 dark:text-white">
                Task Activity
            </h3>

            <button
                type="button"
                data-task-activity-close
                aria-label="Close modal"
                class="flex h-8 w-8 items-center justify-center rounded-md text-xl text-bgray-500 hover:bg-bgray-100 dark:hover:bg-darkblack-500"
            >
                &times;
            </button>

        </div>

        <div class="flex min-h-[300px] flex-1 items-center justify-center p-8">

            <p class="text-sm font-medium text-red-500">
                Unable to load task activity. Please try again.
            </p>

        </div>
    `;

    /**
     * Open Activity modal.
     */
    async function openActivityModal(url, trigger = null) {
        const modal = getModal();
        const content = getContent();

        if (!modal || !content || !url) {
            return;
        }

        // Cancel any previously running request.
        if (activeRequest) {
            activeRequest.abort();
        }

        const controller = new AbortController();

        activeRequest = controller;
        lastTrigger = trigger;

        // Display loading state.
        content.innerHTML = loadingContent;

        // Open modal.
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        content.querySelector('[data-task-activity-close]')?.focus();

        try {
            const response = await fetch(url, {
                method: 'GET',

                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html, application/json',
                },

                credentials: 'same-origin',
                signal: controller.signal,
            });

            if (!response.ok || response.redirected) {
                throw new Error(
                    `Unable to load activity. Status: ${response.status}`
                );
            }

            const contentType =
                response.headers.get('content-type') || '';

            let html;

            // Support both HTML and JSON responses.
            if (contentType.includes('application/json')) {
                const result = await response.json();

                html = result.html ?? result.content;
            } else {
                html = await response.text();
            }

            if (typeof html !== 'string' || !html.trim()) {
                throw new Error('Invalid activity response.');
            }

            // Prevent old requests from replacing current content.
            if (
                controller.signal.aborted ||
                activeRequest !== controller
            ) {
                return;
            }

            content.innerHTML = html;

            content.querySelector('[data-task-activity-close]')?.focus();

        } catch (error) {
            if (
                error.name === 'AbortError' ||
                activeRequest !== controller
            ) {
                return;
            }

            console.error('Task activity loading failed:', error);

            content.innerHTML = errorContent;

            content.querySelector('[data-task-activity-close]')?.focus();

        } finally {
            if (activeRequest === controller) {
                activeRequest = null;
            }
        }
    }

    /**
     * Close Activity modal.
     */
    function closeActivityModal() {
        const modal = getModal();
        const content = getContent();

        if (!modal) {
            return;
        }

        if (activeRequest) {
            activeRequest.abort();
            activeRequest = null;
        }

        modal.classList.add('hidden');
        modal.classList.remove('flex');

        if (content) {
            content.innerHTML = '';
        }

        if (lastTrigger?.isConnected) {
            lastTrigger.focus();
        }

        lastTrigger = null;
    }

    /**
     * Delegated click events.
     */
    document.addEventListener('click', (event) => {
        const trigger = event.target.closest(
            '[data-task-activity-open]'
        );

        if (trigger) {
            event.preventDefault();

            openActivityModal(
                trigger.dataset.taskActivityUrl,
                trigger
            );

            return;
        }

        const modal = getModal();

        if (!modal || modal.classList.contains('hidden')) {
            return;
        }

        const closeButton = event.target.closest(
            '[data-task-activity-close], [data-task-activity-overlay]'
        );

        if (closeButton && modal.contains(closeButton)) {
            event.preventDefault();

            closeActivityModal();
        }
    });

    /**
     * Close modal using Escape key.
     */
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        const modal = getModal();

        if (modal && !modal.classList.contains('hidden')) {
            closeActivityModal();
        }
    });
})();
