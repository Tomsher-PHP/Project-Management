document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('multi-step-modal');
    const form = document.getElementById('projectForm');
    const templateSelect = document.getElementById('create_project_stage_template_id');
    const previewContainer = document.querySelector('[data-create-stage-roadmap-preview]');
    const previewList = document.querySelector('[data-create-stage-roadmap-items]');
    const previewEmpty = document.querySelector('[data-create-stage-roadmap-empty]');
    const configEl = document.getElementById('create-project-stage-templates-config');

    if (!modal || !form || !templateSelect || !previewContainer || !previewList || !configEl) {
        return;
    }

    let config = {};
    try {
        config = JSON.parse(configEl.textContent || '{}');
    } catch {
        return;
    }

    const templatesMap = config.templates || {};
    const defaultTemplateId = config.defaultTemplateId ? String(config.defaultTemplateId) : '';

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const renderRoadmapPreview = (templateId) => {
        const key = String(templateId || '');
        const items = Array.isArray(templatesMap[key]) ? templatesMap[key] : [];

        previewList.innerHTML = '';

        if (items.length === 0) {
            previewList.classList.add('hidden');
            previewEmpty?.classList.remove('hidden');
            return;
        }

        previewEmpty?.classList.add('hidden');
        previewList.classList.remove('hidden');

        items.forEach((item, index) => {
            const chip = document.createElement('span');
            chip.className = 'inline-flex items-center gap-2 rounded-full border border-bgray-200 bg-white px-3 py-1.5 text-xs font-semibold text-bgray-800 shadow-xs dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300';
            chip.innerHTML = `
                <span class="inline-flex h-4 w-4 items-center justify-center rounded-full bg-bgray-100 text-[10px] font-bold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">${index + 1}</span>
                <span class="inline-flex h-2.5 w-2.5 rounded-full border border-bgray-200 dark:border-darkblack-400" style="background-color: ${escapeHtml(item.color || '#9CA3AF')}"></span>
                <span>${escapeHtml(item.name || '')}</span>
            `;
            previewList.appendChild(chip);
        });
    };

    const resetCreateModalFields = () => {
        const categorySelect = document.getElementById('create_project_category_ids');
        const serviceTypeSelect = document.getElementById('create_project_service_type_ids');

        if (categorySelect?.tomselect) {
            categorySelect.tomselect.clear(true);
        } else if (categorySelect) {
            Array.from(categorySelect.options).forEach((opt) => {
                opt.selected = false;
            });
        }

        if (serviceTypeSelect?.tomselect) {
            serviceTypeSelect.tomselect.clear(true);
        } else if (serviceTypeSelect) {
            Array.from(serviceTypeSelect.options).forEach((opt) => {
                opt.selected = false;
            });
        }

        if (templateSelect.tomselect) {
            if (defaultTemplateId) {
                templateSelect.tomselect.setValue(defaultTemplateId, true);
            } else {
                templateSelect.tomselect.clear(true);
            }
        } else {
            templateSelect.value = defaultTemplateId;
        }

        renderRoadmapPreview(defaultTemplateId);
    };

    templateSelect.addEventListener('change', function () {
        renderRoadmapPreview(this.value);
    });

    document.addEventListener('click', function (event) {
        if (event.target.closest('.modal-open[data-target="#multi-step-modal"]')) {
            window.setTimeout(resetCreateModalFields, 0);
        }
    });

    renderRoadmapPreview(templateSelect.value || defaultTemplateId);
});
