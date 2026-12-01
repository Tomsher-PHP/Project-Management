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

function createQuillInstance(editorEl, placeholder) {
    if (!editorEl || !window.Quill) {
        return null;
    }

    return new window.Quill(editorEl, {
        theme: 'snow',
        placeholder,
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
}

function renderSelectedFiles(container, files, onRemove) {
    if (!container) return;
    container.innerHTML = '';

    files.forEach((file, index) => {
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
        removeBtn.addEventListener('click', () => onRemove(index));

        item.append(nameSpan, removeBtn);
        container.appendChild(item);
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
    const confirmResolutionUrl = root.dataset.confirmResolutionUrl;
    const reopenUrl = root.dataset.reopenUrl;
    const cancelUrl = root.dataset.cancelUrl;
    const markReadUrl = root.dataset.markReadUrl;

    const actionsContainer = document.querySelector('[data-cp-ticket-actions-container]');
    const infoContainer = root.querySelector('[data-cp-ticket-info-container]');
    const descriptionContainer = root.querySelector('[data-cp-ticket-description-container]');
    const conversationContainer = root.querySelector('[data-cp-ticket-conversation-container]');
    const replyContainer = root.querySelector('[data-cp-ticket-reply-container]');
    const timelineContainer = root.querySelector('[data-cp-ticket-timeline-container]');

    const reopenModal = document.querySelector('[data-cp-reopen-modal]');
    const reopenForm = reopenModal?.querySelector('[data-cp-reopen-form]');
    const reopenEditorEl = reopenModal?.querySelector('[data-cp-reopen-editor]');
    const reopenAlert = reopenModal?.querySelector('[data-cp-reopen-alert]');
    const reopenAttachmentsInput = reopenModal?.querySelector('[data-cp-reopen-attachments-input]');
    const reopenSelectedFilesBox = reopenModal?.querySelector('[data-cp-reopen-selected-files]');
    const reopenSubmitBtn = reopenModal?.querySelector('[data-cp-reopen-submit]');
    const reopenSubmitLabel = reopenModal?.querySelector('[data-cp-reopen-submit-label]');

    let replyQuill = null;
    let replySelectedFiles = [];
    let isSubmittingReply = false;

    let reopenQuill = null;
    let reopenSelectedFiles = [];
    let isSubmittingReopen = false;
    let isPerformingLifecycleAction = false;

    const handleSessionExpired = (response) => {
        if (response.status === 401 || response.status === 419) {
            window.location.href = '/c-portal/login';
            return true;
        }
        return false;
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

    const bindReplyForm = () => {
        if (!replyContainer) return;

        const replyForm = replyContainer.querySelector('[data-cp-ticket-reply-form]');
        const replyEditorEl = replyContainer.querySelector('[data-cp-reply-editor]');
        const replyAlert = replyContainer.querySelector('[data-cp-reply-alert]');
        const replyAttachmentsInput = replyContainer.querySelector('[data-cp-reply-attachments-input]');
        const replySelectedFilesBox = replyContainer.querySelector('[data-cp-reply-selected-files]');
        const replySubmitBtn = replyContainer.querySelector('[data-cp-reply-submit]');
        const replySubmitLabel = replyContainer.querySelector('[data-cp-reply-submit-label]');

        replyQuill = createQuillInstance(replyEditorEl, 'Write your reply...');
        replySelectedFiles = [];

        if (replyAttachmentsInput) {
            const redrawReplyFiles = () => {
                renderSelectedFiles(replySelectedFilesBox, replySelectedFiles, (index) => {
                    replySelectedFiles.splice(index, 1);
                    redrawReplyFiles();
                });
            };

            replyAttachmentsInput.addEventListener('change', () => {
                const incoming = Array.from(replyAttachmentsInput.files || []);
                if (incoming.length) {
                    replySelectedFiles = replySelectedFiles.concat(incoming).slice(0, 5);
                    redrawReplyFiles();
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

                    if (handleSessionExpired(response)) return;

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
                    renderSelectedFiles(replySelectedFilesBox, replySelectedFiles, () => {});
                    Alert.success(result.message || 'Reply sent successfully.');
                    await refreshDetailSections(showUrl, true);
                } catch (error) {
                    Alert.error(error.message || 'Unable to send reply.');
                } finally {
                    isSubmittingReply = false;
                    if (replySubmitBtn) replySubmitBtn.disabled = false;
                    if (replySubmitLabel) replySubmitLabel.textContent = 'Send Reply';
                }
            });
        }
    };

    const refreshDetailSections = async (targetUrl = showUrl, jumpToLastMessagesPage = false) => {
        if (!targetUrl) return;

        try {
            const response = await fetch(targetUrl, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (handleSessionExpired(response)) return;

            const result = await response.json();
            if (!response.ok || !result.status) return;

            const data = result.data || {};
            if (jumpToLastMessagesPage && Number(data.messages_last_page) > 1 && targetUrl === showUrl) {
                const separator = showUrl.includes('?') ? '&' : '?';
                await refreshDetailSections(`${showUrl}${separator}messages_page=${data.messages_last_page}`, false);
                return;
            }

            if (actionsContainer && typeof data.actions_html === 'string') {
                actionsContainer.innerHTML = data.actions_html;
            }
            if (infoContainer && typeof data.info_html === 'string') {
                infoContainer.innerHTML = data.info_html;
            }
            if (descriptionContainer && typeof data.description_html === 'string') {
                descriptionContainer.innerHTML = data.description_html;
            }
            if (conversationContainer && typeof data.conversation_html === 'string') {
                conversationContainer.innerHTML = data.conversation_html;
                if (jumpToLastMessagesPage || targetUrl.includes('messages_page=')) {
                    const scrollBox = conversationContainer.querySelector('[data-cp-conversation-scroll]');
                    if (scrollBox) {
                        scrollBox.scrollTop = scrollBox.scrollHeight;
                    }
                }
            }
            if (replyContainer && typeof data.reply_html === 'string') {
                replyContainer.innerHTML = data.reply_html;
                bindReplyForm();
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

    const performLifecyclePost = async (url, triggerBtn, fallbackErrorMessage) => {
        if (!url || isPerformingLifecycleAction) return;

        isPerformingLifecycleAction = true;
        if (triggerBtn) triggerBtn.disabled = true;

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': getCsrfToken(),
                },
            });

            if (handleSessionExpired(response)) return;

            const result = await response.json().catch(() => ({}));
            if (!response.ok || !result.status) {
                throw new Error(result.message || fallbackErrorMessage);
            }

            Alert.success(result.message || 'Ticket updated successfully.');
            await refreshDetailSections(showUrl);
        } catch (error) {
            Alert.error(error.message || fallbackErrorMessage);
        } finally {
            isPerformingLifecycleAction = false;
            if (triggerBtn) triggerBtn.disabled = false;
        }
    };

    const clearReopenErrors = () => {
        if (!reopenForm) return;
        if (reopenAlert) {
            reopenAlert.textContent = '';
            reopenAlert.classList.add('hidden');
        }
        reopenForm.querySelectorAll('[data-reopen-error-for]').forEach((el) => {
            el.textContent = '';
            el.classList.add('hidden');
        });
    };

    const openReopenModal = () => {
        if (!reopenModal) return;
        clearReopenErrors();
        if (!reopenQuill) {
            reopenQuill = createQuillInstance(reopenEditorEl, 'Explain why this ticket needs to be reopened...');
        } else {
            reopenQuill.setContents([]);
        }
        reopenSelectedFiles = [];
        renderSelectedFiles(reopenSelectedFilesBox, reopenSelectedFiles, () => {});
        reopenModal.classList.remove('hidden');
        reopenModal.setAttribute('aria-hidden', 'false');
    };

    const closeReopenModal = () => {
        if (!reopenModal) return;
        reopenModal.classList.add('hidden');
        reopenModal.setAttribute('aria-hidden', 'true');
    };

    if (reopenModal) {
        reopenModal.querySelectorAll('[data-cp-reopen-modal-close]').forEach((btn) => {
            btn.addEventListener('click', () => {
                if (!isSubmittingReopen) {
                    closeReopenModal();
                }
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !reopenModal.classList.contains('hidden') && !isSubmittingReopen) {
                closeReopenModal();
            }
        });
    }

    if (reopenAttachmentsInput) {
        reopenAttachmentsInput.addEventListener('change', () => {
            const incoming = Array.from(reopenAttachmentsInput.files || []);
            if (incoming.length) {
                reopenSelectedFiles = reopenSelectedFiles.concat(incoming).slice(0, 5);
                const redrawReopenFiles = () => {
                    renderSelectedFiles(reopenSelectedFilesBox, reopenSelectedFiles, (index) => {
                        reopenSelectedFiles.splice(index, 1);
                        redrawReopenFiles();
                    });
                };
                redrawReopenFiles();
            }
            reopenAttachmentsInput.value = '';
        });
    }

    if (reopenForm && reopenUrl) {
        reopenForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (isSubmittingReopen) return;

            clearReopenErrors();

            const htmlReason = reopenQuill ? reopenQuill.root.innerHTML : '';
            const plainReason = reopenQuill ? reopenQuill.getText().trim() : '';

            const formData = new FormData();
            formData.append('reason', plainReason === '' ? '' : htmlReason);
            reopenSelectedFiles.forEach((file) => {
                formData.append('attachments[]', file);
            });

            isSubmittingReopen = true;
            if (reopenSubmitBtn) reopenSubmitBtn.disabled = true;
            if (reopenSubmitLabel) reopenSubmitLabel.textContent = 'Reopening...';

            try {
                const response = await fetch(reopenUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: formData,
                });

                if (handleSessionExpired(response)) return;

                const result = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    Object.entries(result.errors || {}).forEach(([field, messages]) => {
                        const normalized = field.startsWith('attachments.') ? 'attachments.0' : field;
                        const errorEl = reopenForm.querySelector(`[data-reopen-error-for="${normalized}"]`)
                            || reopenForm.querySelector(`[data-reopen-error-for="${field}"]`);
                        if (errorEl) {
                            errorEl.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                            errorEl.classList.remove('hidden');
                        }
                    });
                    if (reopenAlert && result.message) {
                        reopenAlert.textContent = result.message;
                        reopenAlert.classList.remove('hidden');
                    }
                    return;
                }

                if (!response.ok || !result.status) {
                    throw new Error(result.message || 'Unable to reopen ticket.');
                }

                closeReopenModal();
                Alert.success(result.message || 'Ticket reopened successfully.');
                await refreshDetailSections(showUrl, true);
            } catch (error) {
                Alert.error(error.message || 'Unable to reopen ticket.');
            } finally {
                isSubmittingReopen = false;
                if (reopenSubmitBtn) reopenSubmitBtn.disabled = false;
                if (reopenSubmitLabel) reopenSubmitLabel.textContent = 'Reopen Ticket';
            }
        });
    }

    if (actionsContainer) {
        actionsContainer.addEventListener('click', async (event) => {
            const confirmBtn = event.target.closest('[data-cp-ticket-confirm-resolution-trigger]');
            if (confirmBtn) {
                const decision = await Alert.confirm({
                    title: 'Confirm Resolution',
                    text: 'Has your issue been resolved? Confirming will close this ticket.',
                    icon: 'question',
                    confirmText: 'Confirm Resolution',
                    cancelText: 'Cancel',
                });
                if (decision.isConfirmed) {
                    await performLifecyclePost(confirmResolutionUrl, confirmBtn, 'Unable to confirm ticket resolution.');
                }
                return;
            }

            const cancelBtn = event.target.closest('[data-cp-ticket-cancel-trigger]');
            if (cancelBtn) {
                const decision = await Alert.confirm({
                    title: 'Cancel Ticket',
                    text: 'Are you sure you want to cancel this ticket? This action cannot be undone.',
                    icon: 'warning',
                    confirmText: 'Cancel Ticket',
                    cancelText: 'Keep Ticket',
                });
                if (decision.isConfirmed) {
                    await performLifecyclePost(cancelUrl, cancelBtn, 'Unable to cancel ticket.');
                }
                return;
            }

            const reopenBtn = event.target.closest('[data-cp-ticket-reopen-trigger]');
            if (reopenBtn) {
                openReopenModal();
            }
        });
    }

    bindReplyForm();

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
