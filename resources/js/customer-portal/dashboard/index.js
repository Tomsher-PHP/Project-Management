document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-cp-dashboard-root]');
    if (!root) {
        return;
    }

    initSummaryCounts(root);
    initProjectsBarChart(root);
    initProjectsByStatusChart(root);
    initProjectsByServiceType(root);
});

function escapeHtml(value) {
    if (value === null || value === undefined) {
        return '';
    }

    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function animateCounter(element, target, duration = 600) {
    if (!element) {
        return;
    }

    const skeleton = element.querySelector('.animate-pulse');
    if (skeleton) {
        element.innerText = '0';
    }

    const start = parseInt((element.innerText || '').replace(/,/g, ''), 10) || 0;
    const targetValue = parseInt(target, 10) || 0;

    if (start === targetValue) {
        element.innerText = targetValue.toLocaleString();
        return;
    }

    const change = targetValue - start;
    const startTime = performance.now();

    const step = (now) => {
        const elapsed = now - startTime;
        const progress = Math.min(elapsed / duration, 1);
        const eased = progress * (2 - progress);
        element.innerText = Math.floor(start + change * eased).toLocaleString();

        if (progress < 1) {
            requestAnimationFrame(step);
        } else {
            element.innerText = targetValue.toLocaleString();
        }
    };

    requestAnimationFrame(step);
}

async function fetchJson(url) {
    const response = await fetch(url, {
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
        },
    });

    if (!response.ok) {
        throw new Error(`Request failed with status ${response.status}`);
    }

    return response.json();
}

async function initSummaryCounts(root) {
    const summaryUrl = root.getAttribute('data-cp-dashboard-summary-url');
    if (!summaryUrl) {
        return;
    }

    try {
        const result = await fetchJson(summaryUrl);
        if (result.success && result.data) {
            Object.entries(result.data).forEach(([key, value]) => {
                root.querySelectorAll(`[data-cp-dashboard-count="${key}"]`).forEach((el) => {
                    animateCounter(el, value);
                });
            });
        }
    } catch (error) {
        console.warn('Customer Portal Dashboard Summary Error:', error);
        root.querySelectorAll('[data-cp-dashboard-count]').forEach((el) => {
            const skeleton = el.querySelector('.animate-pulse');
            if (skeleton) {
                el.innerText = '0';
            }
        });
    }
}

function initProjectsBarChart(root) {
    const cardSection = root.querySelector('[data-cp-projects-count-section]');
    if (!cardSection) {
        return;
    }

    const fetchUrl = cardSection.getAttribute('data-projects-count-url');
    const canvas = cardSection.querySelector('[data-cp-projects-count-chart]');
    const chartWrapper = cardSection.querySelector('[data-cp-projects-count-chart-wrapper]');
    const emptyState = cardSection.querySelector('[data-cp-projects-count-empty-state]');
    const loadingOverlay = cardSection.querySelector('[data-cp-projects-count-loading]');

    const filterToggleBtn = cardSection.querySelector('[data-cp-projects-count-filter-toggle]');
    const filtersWrapper = cardSection.querySelector('[data-cp-projects-count-filters-wrapper]');
    const filterBadge = cardSection.querySelector('[data-cp-projects-count-filter-badge]');

    const monthFilter = document.getElementById('cp-projects-count-month-filter');
    const statusFilter = document.getElementById('cp-projects-count-status-filter');

    if (!canvas || !fetchUrl || typeof window.Chart === 'undefined') {
        return;
    }

    let chartInstance = null;

    if (filterToggleBtn && filtersWrapper) {
        filterToggleBtn.addEventListener('click', () => {
            const isCollapsed = filtersWrapper.classList.contains('max-h-0');
            if (isCollapsed) {
                filtersWrapper.classList.remove('max-h-0', 'opacity-0', 'pointer-events-none', 'mt-0');
                filtersWrapper.classList.add('max-h-[600px]', 'opacity-100', 'mt-4');
                filterToggleBtn.setAttribute('aria-expanded', 'true');
            } else {
                filtersWrapper.classList.remove('max-h-[600px]', 'opacity-100', 'mt-4');
                filtersWrapper.classList.add('max-h-0', 'opacity-0', 'pointer-events-none', 'mt-0');
                filterToggleBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    const getSingleValue = (el) => {
        if (!el) return '';
        if (el.tomselect) return el.tomselect.getValue() || '';
        return el.value || '';
    };

    const getMultipleValues = (el) => {
        if (!el) return [];
        if (el.tomselect) {
            const val = el.tomselect.getValue();
            if (Array.isArray(val)) return val;
            return val ? [val] : [];
        }
        return Array.from(el.selectedOptions).map((opt) => opt.value).filter(Boolean);
    };

    const updateFilterBadge = () => {
        const activeCount = [
            Boolean(getSingleValue(monthFilter)),
            getMultipleValues(statusFilter).length > 0,
        ].filter(Boolean).length;

        if (filterBadge) {
            if (activeCount > 0) {
                filterBadge.textContent = String(activeCount);
                filterBadge.classList.remove('hidden');
            } else {
                filterBadge.textContent = '0';
                filterBadge.classList.add('hidden');
            }
        }

        if (filterToggleBtn) {
            filterToggleBtn.classList.toggle('border-success-300', activeCount > 0);
            filterToggleBtn.classList.toggle('text-success-400', activeCount > 0);
        }
    };

    const destroyChart = () => {
        if (chartInstance) {
            chartInstance.destroy();
            chartInstance = null;
        }
    };

    const renderChart = (labels, dataValues) => {
        destroyChart();

        const hasData =
            Array.isArray(labels) &&
            labels.length > 0 &&
            Array.isArray(dataValues) &&
            dataValues.some((v) => Number(v) > 0);

        if (!hasData) {
            chartWrapper?.classList.add('hidden');
            emptyState?.classList.remove('hidden');
            return;
        }

        chartWrapper?.classList.remove('hidden');
        emptyState?.classList.add('hidden');

        const maxValue = Math.max(...dataValues.map((v) => Number(v) || 0), 1);
        let yStep = 1;
        if (maxValue > 100) yStep = 20;
        else if (maxValue > 50) yStep = 10;
        else if (maxValue > 20) yStep = 5;
        else if (maxValue > 10) yStep = 2;

        const yMax = Math.ceil(maxValue / yStep) * yStep;

        const isDark = document.documentElement.classList.contains('dark');
        const labelColor = isDark ? '#CBD5E1' : '#4A5568';
        const gridColor = isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(148, 163, 184, 0.15)';

        chartInstance = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: labels.map((l) => String(l)),
                datasets: [
                    {
                        label: 'Projects Count',
                        data: dataValues.map((v) => Number(v) || 0),
                        backgroundColor: '#3B82F6',
                        borderColor: '#3B82F6',
                        borderWidth: 0,
                        borderRadius: 4,
                        borderSkipped: false,
                        barThickness: labels.length > 8 ? undefined : 36,
                        maxBarThickness: 48,
                        categoryPercentage: 0.6,
                        barPercentage: 0.9,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: false,
                layout: {
                    padding: { top: 20, right: 20, bottom: 5, left: 5 },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: labelColor, font: { weight: '600' } },
                        title: {
                            display: true,
                            text: 'Year',
                            color: labelColor,
                            font: { weight: '600', size: 12 },
                        },
                    },
                    y: {
                        beginAtZero: true,
                        max: yMax,
                        ticks: { color: labelColor, precision: 0, stepSize: yStep },
                        grid: { color: gridColor },
                        title: {
                            display: true,
                            text: 'Count',
                            color: labelColor,
                            font: { weight: '600', size: 12 },
                        },
                    },
                },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label(context) {
                                return `Projects: ${Number(context.raw) || 0}`;
                            },
                        },
                    },
                },
            },
        });
    };

    const loadChartData = async () => {
        loadingOverlay?.classList.remove('hidden');
        updateFilterBadge();

        try {
            const params = new URLSearchParams();
            const month = getSingleValue(monthFilter);
            if (month) params.append('month', month);

            getMultipleValues(statusFilter).forEach((id) => {
                if (id) params.append('status_id[]', id);
            });

            const requestUrl = `${fetchUrl}${params.toString() ? `?${params.toString()}` : ''}`;
            const result = await fetchJson(requestUrl);

            if (result.success && result.data) {
                renderChart(result.data.labels || [], result.data.data || []);
            } else {
                renderChart([], []);
            }
        } catch (error) {
            console.warn('Customer Portal Projects Bar Chart Error:', error);
            renderChart([], []);
        } finally {
            loadingOverlay?.classList.add('hidden');
        }
    };

    const boundElements = new Set();
    const bindFilter = (el) => {
        if (!el || boundElements.has(el)) return;
        if (el.tomselect) {
            el.tomselect.on('change', loadChartData);
            boundElements.add(el);
        } else {
            el.addEventListener('change', loadChartData);
            boundElements.add(el);
        }
    };

    const bindAllFilters = () => {
        [monthFilter, statusFilter].forEach(bindFilter);
    };

    bindAllFilters();
    document.addEventListener('tomselect:ready', bindAllFilters);
    window.setTimeout(bindAllFilters, 200);

    loadChartData();

    const themeObserver = new MutationObserver(() => {
        if (chartInstance) {
            loadChartData();
        }
    });
    themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
}

async function initProjectsByStatusChart(root) {
    const card = root.querySelector('[data-cp-dashboard-chart="status"]');
    if (!card || typeof window.Chart === 'undefined') {
        return;
    }

    const url = card.getAttribute('data-url');
    if (!url) {
        return;
    }

    const loadingState = card.querySelector('[data-loading-state]');
    const emptyState = card.querySelector('[data-chart-empty-state]');
    const content = card.querySelector('[data-chart-content]');
    const canvas = document.getElementById('cpProjectStatusChart');

    let statusChart = null;

    try {
        const result = await fetchJson(url);
        const data = result.data || {};
        const values = data.values || [];
        const labels = data.labels || [];
        const colors = data.colors || [];
        const totalValue = values.reduce((acc, val) => acc + (Number(val) || 0), 0);
        const hasData = values.some((v) => Number(v) > 0);

        loadingState?.classList.add('hidden');

        if (!hasData || !canvas) {
            emptyState?.classList.remove('hidden');
            content?.classList.add('hidden');
            return;
        }

        emptyState?.classList.add('hidden');
        content?.classList.remove('hidden');

        const totalNode = card.querySelector('[data-chart-total]');
        if (totalNode) {
            totalNode.innerText = totalValue.toLocaleString();
        }

        const legendContainer = card.querySelector('[data-chart-legend]');
        if (legendContainer) {
            legendContainer.innerHTML = labels
                .map((label, idx) => {
                    const val = Number(values[idx]) || 0;
                    const pct = totalValue > 0 ? Math.round((val / totalValue) * 100) : 0;
                    const color = colors[idx] || '#64748B';

                    return `
                        <div class="flex items-center justify-between gap-4 rounded-xl border border-bgray-200 px-4 py-2 dark:border-darkblack-400">
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: ${escapeHtml(color)};"></span>
                                <span class="truncate text-xs font-semibold text-bgray-700 dark:text-bgray-300">${escapeHtml(label)}</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold text-bgray-900 dark:text-bgray-300">${val.toLocaleString()}</span>
                                <span class="text-[11px] font-semibold text-bgray-600 dark:text-bgray-300">${pct}%</span>
                            </div>
                        </div>
                    `;
                })
                .join('');
        }

        if (statusChart) {
            statusChart.destroy();
        }

        statusChart = new window.Chart(canvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels,
                datasets: [
                    {
                        data: values,
                        backgroundColor: colors,
                        borderWidth: 0,
                        hoverOffset: 8,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label(context) {
                                const val = context.raw || 0;
                                const pct = totalValue > 0 ? Math.round((val / totalValue) * 100) : 0;
                                return `${context.label}: ${val.toLocaleString()} (${pct}%)`;
                            },
                        },
                    },
                },
            },
        });
    } catch (error) {
        console.warn('Customer Portal Projects by Status Error:', error);
        loadingState?.classList.add('hidden');
        emptyState?.classList.remove('hidden');
        content?.classList.add('hidden');
    }
}

async function initProjectsByServiceType(root) {
    const card = root.querySelector('[data-cp-dashboard-section="service-type"]');
    if (!card) {
        return;
    }

    const url = card.getAttribute('data-url');
    if (!url) {
        return;
    }

    const loadingState = card.querySelector('[data-loading-state]');
    const emptyState = card.querySelector('[data-empty-state]');
    const content = card.querySelector('[data-content]');
    const listContainer = card.querySelector('[data-service-type-list]');
    const totalCountEl = card.querySelector('[data-service-type-total-count]');

    try {
        const result = await fetchJson(url);
        const data = result.data || {};
        const totalProjects = Number(data.total_projects) || 0;
        const items = data.items || [];
        const hasData = items.some((item) => Number(item.count) > 0);

        if (totalCountEl) {
            totalCountEl.innerText = totalProjects.toLocaleString();
        }

        loadingState?.classList.add('hidden');

        if (!hasData || items.length === 0) {
            emptyState?.classList.remove('hidden');
            content?.classList.add('hidden');
            return;
        }

        emptyState?.classList.add('hidden');
        content?.classList.remove('hidden');

        if (listContainer) {
            listContainer.innerHTML = data.html || '';
        }
    } catch (error) {
        console.warn('Customer Portal Projects by Service Type Error:', error);
        loadingState?.classList.add('hidden');
        emptyState?.classList.remove('hidden');
        content?.classList.add('hidden');
    }
}
