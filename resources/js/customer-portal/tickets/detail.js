import Alert from '../../alert';

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function updateSidebarUnreadBadge(count) {
    document.querySelectorAll('[data-cp-sidebar-unread-badge]').forEach((badge) => {
        const numeric = Number(count) || 0;
        badge.textContent = String(numeric);
        badge.classList.toggle('hidden', numeric <= 0);
    });
}

export function initCustomerTicketDetail() {
    const root = document.querySelector('[data-cp-ticket-detail-root]');
    if (!root || root.dataset.cpTicketDetailInitialized === 'true') {
        return;
    }

    root.dataset.cpTicketDetailInitialized = 'true';

    const showUrl = root.dataset.showUrl;
    const replyUrl = root.dataset.replyUrl;
    const markReadUrl = root.dataset.markReadUrl;

    const infoContainer = root.querySelector('[data-cp-ticket-info-container]');
    const descriptionContainer = root.querySelector('[data-cp-ticket-description-container]');
    const conversationContainer = root.querySelector('[data-cp-ticket-conversation-container]');
    const timelineContainer = root.querySelector('[data-cp-ticket-timeline-container]');

    const replyForm = root.querySelector('[data-cp-ticket-reply-form]');
    const replyEditorEl = root.querySelector('[data-cp-reply-editor]');
    const replyAlert = root.querySelector('[data-cp-reply-alert]');
    const replyAttachmentsInput = root.querySelector('[data-cp-reply-attachments-input]');
    const replySelectedFilesBox = root.querySelector('[data-cp-reply-selected-files]');
    const replySubmitBtn = root.querySelector('[data-cp-reply-submit]');
    const replySubmitLabel = root.querySelector('[data-cp-reply-submit-label]');

    let replyQuill = null;
    let replySelectedFiles = [];
    let isSubmittingReply = false;

    const ensureReplyQuill = () => {
        if (!replyEditorEl || replyQuill || !window.Quill) {
            return replyQuill;
        }

        replyQuill = new window.Quill(replyEditorEl, {
            theme: 'snow',
            placeholder: 'Write your reply...',
            modules: {
                table: true,
                toolbar: [
                    [{ header: [1, 2, 3, 4, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ list: 'ordered' }, { list: 'bullet' }],
                    [{ indent: '-1' }, { indent: '+1' }],
                    [{ align: [] }],
                    ['blockquote', 'link', 'table'],
                    ['clean'],
                ],
            },
        });

        return replyQuill;
    };

    const renderReplySelectedFiles = () => {
        if (!replySelectedFilesBox) return;
        replySelectedFilesBox.innerHTML = '';

        replySelectedFiles.forEach((file, index) => {
            const item = document.createElement('span');
            item.className = 'inline-flex items-center gap-2 rounded-md border border-bgray-200 px-2.5 py-1 text-xs text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300';

            const nameSpan = document.createElement('span');
            nameSpan.className = 'max-w-[200px] truncate';
            nameSpan.textContent = file.name;

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'text-bgray-600 hover:text-red-500 dark:text-bgray-300';
            removeBtn.textContent = '×';
            removeBtn.setAttribute('aria-label', `Remove ${file.name}`);
            removeBtn.addEventListener('click', () => {
                replySelectedFiles.splice(index, 1);
                renderReplySelectedFiles();
            });

            item.append(nameSpan, removeBtn);
            replySelectedFilesBox.appendChild(item);
        });
    };

    const acknowledgeUnread = async (acknowledgeInitial, messageIds) => {
        if (!markReadUrl) return;
        if (!acknowledgeInitial && (!Array.isArray(messageIds) || !messageIds.length)) {
            return;
        }

        try {
            const response = await fetch(markReadUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({
                    acknowledge_initial: Boolean(acknowledgeInitial),
                    message_ids: Array.isArray(messageIds) ? messageIds : [],
                }),
            });

            if (!response.ok) return;

            const result = await response.json().catch(() => ({}));
            if (result.status && result.data && typeof result.data.unread_count !== 'undefined') {
                updateSidebarUnreadBadge(result.data.unread_count);
            }
        } catch {
            // Non-blocking read acknowledgment
        }
    };

    const refreshDetailSections = async (targetUrl = showUrl) => {
        if (!targetUrl) return;

        try {
            const response = await fetch(targetUrl, {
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
            if (!response.ok || !result.status) return;

            const data = result.data || {};
            if (infoContainer && typeof data.info_html === 'string') {
                infoContainer.innerHTML = data.info_html;
            }
            if (descriptionContainer && typeof data.description_html === 'string') {
                descriptionContainer.innerHTML = data.description_html;
            }
            if (conversationContainer && typeof data.conversation_html === 'string') {
                conversationContainer.innerHTML = data.conversation_html;
            }
            if (timelineContainer && typeof data.timeline_html === 'string') {
                timelineContainer.innerHTML = data.timeline_html;
            }

            if (data.unread) {
                acknowledgeUnread(data.unread.acknowledge_initial, data.unread.message_ids);
            }
        } catch (error) {
            console.error(error);
        }
    };

    ensureReplyQuill();

    if (replyAttachmentsInput) {
        replyAttachmentsInput.addEventListener('change', () => {
            const incoming = Array.from(replyAttachmentsInput.files || []);
            if (incoming.length) {
                replySelectedFiles = replySelectedFiles.concat(incoming).slice(0, 5);
                renderReplySelectedFiles();
            }
            replyAttachmentsInput.value = '';
        });
    }

    if (replyForm && replyUrl) {
        replyForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (isSubmittingReply) return;

            if (replyAlert) {
                replyAlert.textContent = '';
                replyAlert.classList.add('hidden');
            }
            replyForm.querySelectorAll('[data-reply-error-for]').forEach((el) => {
                el.textContent = '';
                el.classList.add('hidden');
            });

            const htmlBody = replyQuill ? replyQuill.root.innerHTML : '';
            const plainBody = replyQuill ? replyQuill.getText().trim() : '';

            const formData = new FormData();
            formData.append('body', plainBody === '' ? '' : htmlBody);
            replySelectedFiles.forEach((file) => {
                formData.append('attachments[]', file);
            });

            isSubmittingReply = true;
            if (replySubmitBtn) replySubmitBtn.disabled = true;
            if (replySubmitLabel) replySubmitLabel.textContent = 'Sending...';

            try {
                const response = await fetch(replyUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: formData,
                });

                if (response.status === 401 || response.status === 419) {
                    window.location.href = '/c-portal/login';
                    return;
                }

                const result = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    Object.entries(result.errors || {}).forEach(([field, messages]) => {
                        const normalized = field.startsWith('attachments.') ? 'attachments.0' : field;
                        const errorEl = replyForm.querySelector(`[data-reply-error-for="${normalized}"]`)
                            || replyForm.querySelector(`[data-reply-error-for="${field}"]`);
                        if (errorEl) {
                            errorEl.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                            errorEl.classList.remove('hidden');
                        }
                    });
                    if (replyAlert && result.message) {
                        replyAlert.textContent = result.message;
                        replyAlert.classList.remove('hidden');
                    }
                    return;
                }

                if (!response.ok || !result.status) {
                    throw new Error(result.message || 'Unable to send reply.');
                }

                if (replyQuill) {
                    replyQuill.setContents([]);
                }
                replySelectedFiles = [];
                renderReplySelectedFiles();
                Alert.success(result.message || 'Reply sent successfully.');
                await refreshDetailSections(showUrl);
                const scrollBox = conversationContainer?.querySelector('[data-cp-conversation-scroll]');
                if (scrollBox) {
                    scrollBox.scrollTop = scrollBox.scrollHeight;
                }
            } catch (error) {
                Alert.error(error.message || 'Unable to send reply.');
            } finally {
                isSubmittingReply = false;
                if (replySubmitBtn) replySubmitBtn.disabled = false;
                if (replySubmitLabel) replySubmitLabel.textContent = 'Send Reply';
            }
        });
    }

    if (conversationContainer) {
        conversationContainer.addEventListener('click', (event) => {
            const pageLink = event.target.closest('a[href]');
            if (!pageLink) return;
            const href = pageLink.getAttribute('href');
            if (!href || !href.includes('messages_page=')) return;
            event.preventDefault();
            refreshDetailSections(href);
        });
    }

    document.addEventListener('cp:ticket-saved', () => {
        refreshDetailSections(showUrl);
    });

    // Acknowledge unread communication rendered on initial load
    const initialAck = root.dataset.acknowledgeInitial === '1';
    let initialMessageIds = [];
    try {
        initialMessageIds = JSON.parse(root.dataset.unreadMessageIds || '[]');
    } catch {
        initialMessageIds = [];
    }
    acknowledgeUnread(initialAck, initialMessageIds);
}
