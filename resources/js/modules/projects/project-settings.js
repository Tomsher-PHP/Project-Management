import Alert from '../../alert';

document.addEventListener('DOMContentLoaded', function () {
    // 1. Handle toggle switch clicks using event delegation
    document.body.addEventListener('click', function (e) {
        const switchBtn = e.target.closest('[data-notification-switch]');
        if (!switchBtn || switchBtn.disabled) {
            return;
        }

        e.preventDefault();

        const isChecked = switchBtn.getAttribute('aria-checked') === 'true';
        const newChecked = !isChecked;

        switchBtn.setAttribute('aria-checked', newChecked ? 'true' : 'false');
        switchBtn.classList.toggle('active', newChecked);

        const targetInputId = switchBtn.dataset.targetInput;
        if (targetInputId) {
            const input = document.getElementById(targetInputId);
            if (input) {
                input.value = newChecked ? '1' : '0';
            }
        }
    });

    // 2. Handle Settings Form submit via AJAX with SweetAlert
    document.body.addEventListener('submit', async function (e) {
        const form = e.target;
        if (!form || form.id !== 'project-notification-settings-form') {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        const saveBtn = document.getElementById('save-project-settings-btn');
        const spinner = document.getElementById('save-settings-spinner');
        const btnText = document.getElementById('save-settings-btn-text');

        if (saveBtn) {
            saveBtn.disabled = true;
        }
        if (spinner) {
            spinner.classList.remove('hidden');
        }
        if (btnText) {
            btnText.textContent = 'Saving...';
        }

        try {
            const url = form.getAttribute('action');
            const formData = new FormData(form);
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'Accept': 'application/json',
                },
                body: formData,
            });

            const data = await response.json();

            if (response.ok && data.success) {
                Alert.success(data.message || 'Notification settings updated successfully.');

                // Realtime update in DOM if returned
                if (data.notifications) {
                    Object.entries(data.notifications).forEach(([key, val]) => {
                        const isEnabled = Boolean(val);
                        const input = document.getElementById(`notification_input_${key}`);
                        const switchBtn = form.querySelector(`[data-target-input="notification_input_${key}"]`);

                        if (input) {
                            input.value = isEnabled ? '1' : '0';
                        }
                        if (switchBtn) {
                            switchBtn.setAttribute('aria-checked', isEnabled ? 'true' : 'false');
                            switchBtn.classList.toggle('active', isEnabled);
                        }
                    });
                }

                if (typeof data.is_public !== 'undefined') {
                    const isPublic = Boolean(data.is_public);
                    const publicInput = document.getElementById('project_is_public_input');
                    const publicSwitchBtn = form.querySelector('[data-target-input="project_is_public_input"]');

                    if (publicInput) {
                        publicInput.value = isPublic ? '1' : '0';
                    }
                    if (publicSwitchBtn) {
                        publicSwitchBtn.setAttribute('aria-checked', isPublic ? 'true' : 'false');
                        publicSwitchBtn.classList.toggle('active', isPublic);
                    }
                }
            } else {
                Alert.error(data.message || 'Failed to update notification settings.');
            }
        } catch (err) {
            console.error('Error saving notification settings:', err);
            Alert.error('An unexpected error occurred while saving settings.');
        } finally {
            if (saveBtn) {
                saveBtn.disabled = false;
            }
            if (spinner) {
                spinner.classList.add('hidden');
            }
            if (btnText) {
                btnText.textContent = 'Save Settings';
            }
        }
    });

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const renderSettingsRoadmapPreview = (selectEl) => {
        const section = selectEl.closest('[data-project-stage-template-settings]');
        const configEl = section?.querySelector('#project-settings-stage-templates-config');
        const itemsEl = section?.querySelector('[data-settings-stage-roadmap-items]');
        const emptyEl = section?.querySelector('[data-settings-stage-roadmap-empty]');

        if (!section || !configEl || !itemsEl) {
            return;
        }

        let config = {};
        try {
            config = JSON.parse(configEl.textContent || '{}');
        } catch {
            return;
        }

        const selectedId = String(selectEl.value || '');
        const currentTemplateId = config.currentTemplateId ? String(config.currentTemplateId) : '';
        const currentRoadmap = Array.isArray(config.currentRoadmap) ? config.currentRoadmap : [];
        const templatesMap = config.templates || {};

        const items = (selectedId && selectedId === currentTemplateId && currentRoadmap.length > 0)
            ? currentRoadmap
            : (Array.isArray(templatesMap[selectedId]) ? templatesMap[selectedId] : []);

        itemsEl.innerHTML = '';

        if (items.length === 0) {
            itemsEl.classList.add('hidden');
            emptyEl?.classList.remove('hidden');
            return;
        }

        emptyEl?.classList.add('hidden');
        itemsEl.classList.remove('hidden');

        items.forEach((item, index) => {
            const chip = document.createElement('span');
            chip.className = 'inline-flex items-center gap-2 rounded-full border border-bgray-200 bg-white px-3 py-1.5 text-xs font-semibold text-bgray-800 shadow-xs dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300';
            chip.innerHTML = `
                <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-bgray-100 text-[10px] font-bold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">${index + 1}</span>
                <span class="inline-flex h-2.5 w-2.5 rounded-full border border-bgray-200 dark:border-darkblack-400" style="background-color: ${escapeHtml(item.color || '#9CA3AF')}"></span>
                <span>${escapeHtml(item.name || '')}</span>
            `;
            itemsEl.appendChild(chip);
        });
    };

    // 3. Handle Stage Template selection change in Project Settings tab
    document.body.addEventListener('change', function (e) {
        const selectEl = e.target.closest('#settings_stage_template_id');
        if (!selectEl) {
            return;
        }

        renderSettingsRoadmapPreview(selectEl);
    });

    // 4. Handle Stage Template Settings form submit via AJAX
    document.body.addEventListener('submit', async function (e) {
        const form = e.target;
        if (!form || form.id !== 'project-stage-template-settings-form') {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        const saveBtn = document.getElementById('save-stage-template-btn');
        const spinner = document.getElementById('save-stage-template-spinner');
        const btnText = document.getElementById('save-stage-template-btn-text');
        const errorEl = form.querySelector('[data-stage-template-settings-error]');

        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.add('hidden');
        }
        if (saveBtn) saveBtn.disabled = true;
        if (spinner) spinner.classList.remove('hidden');
        if (btnText) btnText.textContent = 'Saving...';

        try {
            const url = form.getAttribute('action');
            const formData = new FormData(form);
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'Accept': 'application/json',
                },
                body: formData,
            });

            const data = await response.json().catch(() => ({}));

            if (response.status === 422 && data.errors) {
                const firstError = Object.values(data.errors).flat()[0];
                if (errorEl && firstError) {
                    errorEl.textContent = firstError;
                    errorEl.classList.remove('hidden');
                }
                Alert.error(firstError || data.message || 'Please select a valid stage template.');
                return;
            }

            if (!response.ok || !data.success) {
                Alert.error(data.message || 'Failed to update stage template.');
                return;
            }

            Alert.success(data.message || 'Stage template updated successfully.');

            if (data.settings_tab) {
                document.dispatchEvent(new CustomEvent('project-tab:replace', {
                    detail: { tab: 'settings', html: data.settings_tab },
                }));
            }

            document.dispatchEvent(new CustomEvent('project-tab:invalidate', {
                detail: { tab: 'overview' },
            }));
        } catch (err) {
            console.error('Error saving stage template settings:', err);
            Alert.error('An unexpected error occurred while saving stage template settings.');
        } finally {
            if (saveBtn) saveBtn.disabled = false;
            if (spinner) spinner.classList.add('hidden');
            if (btnText) btnText.textContent = 'Save Changes';
        }
    });
});
