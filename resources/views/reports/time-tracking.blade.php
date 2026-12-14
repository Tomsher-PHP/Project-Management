@extends('layouts.master')
@section('main-class', 'w-full px-6 pb-6 pt-[100px] sm:pt-[120px] xl:px-[48px]')

@section('page-content')

    <!-- TOP ACTION BAR -->
    <div class="mb-6 flex flex-wrap items-center gap-3">
        <!-- FILTER BUTTON -->
        <x-filters.button />

        <!-- EXPORT -->
        @if ($canExport)
            <form method="GET" action="{{ route('reports.time_tracking.export') }}" id="time-tracking-report-export-form" data-column-order='@json(array_keys($columns))' class="inline-flex">
                @foreach (request()->except('visible_columns') as $key => $value)
                    @if (is_array($value))
                        @foreach ($value as $item)
                            <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach

                <input type="hidden" name="visible_columns" value="">

                <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-bgray-500 bg-white px-4 py-2 text-sm font-semibold text-bgray-700 shadow-sm transition duration-200 hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-50 dark:hover:border-success-300 dark:hover:text-success-300" aria-label="Export report">
                    <span class="inline-flex items-center justify-center text-current">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4" />

                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 20h16" />
                        </svg>
                    </span>

                    <span class="text-sm font-semibold">
                        Export Excel
                    </span>
                </button>
            </form>
        @endif

        <!-- COLUMN MANAGER -->
        <x-column-manager :columns="$columns" report="time_tracking_report" />
    </div>

    <!-- REPORT STATS -->
    <div class="custom-scroll mb-6 flex items-center gap-3 overflow-x-auto py-0">

        <!-- TOTAL TIME -->
        <div class="flex min-w-[160px] flex-1 shrink-0 items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Total Time
                </div>

                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ $dailyStats['total_hours'] }}
                </div>
            </div>
        </div>

        <!-- TOTAL USERS -->
        <div class="flex min-w-[160px] flex-1 shrink-0 items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Users
                </div>

                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ $dailyStats['active_users'] }}
                </div>
            </div>
        </div>

        <!-- TOTAL PROJECTS -->
        <div class="flex min-w-[160px] flex-1 shrink-0 items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Projects
                </div>

                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ $dailyStats['project_count'] }}
                </div>
            </div>
        </div>

        <!-- TOTAL TASKS -->
        <div class="flex min-w-[160px] flex-1 shrink-0 items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Tasks
                </div>

                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ $dailyStats['task_count'] }}
                </div>
            </div>
        </div>

    </div>

    <!-- TABLE -->
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">

        <div class="overflow-x-auto">
            @php
                $tableColumnCount = count($columns) + 1;
            @endphp

            <table class="daily-report-table w-full min-w-[1615px] table-fixed">

                <!-- HEADER -->
                <thead class="bg-bgray-50/80 dark:bg-darkblack-500">
                    <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                        <th scope="col" class="w-[55px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50">
                            #
                        </th>

                        <th scope="col" class="w-[170px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-user">
                            User
                        </th>

                        <th scope="col" class="w-[190px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-project">
                            Project
                        </th>

                        <th scope="col" class="w-[170px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-milestone">
                            Milestone
                        </th>

                        <th scope="col" class="w-[160px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-sprint">
                            Sprint
                        </th>

                        <th scope="col" class="w-[370px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-task">
                            Task
                        </th>

                        <th scope="col" class="w-[130px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-date">
                            Date
                        </th>

                        <th scope="col" class="w-[125px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-start_time">
                            Start Time
                        </th>

                        <th scope="col" class="w-[125px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-end_time">
                            End Time
                        </th>

                        <th scope="col" class="w-[120px] px-4 py-2 text-left text-sm font-semibold text-bgray-600 dark:text-bgray-50 col-duration">
                            Duration
                        </th>

                    </tr>
                </thead>

                <!-- BODY -->
                <tbody class="divide-y divide-gray-200 dark:divide-darkblack-400">
                    @php
                        $reportNumber = ($reports->currentPage() - 1) * $reports->perPage();
                    @endphp

                    @forelse($displayRows as $row)
                        <!-- BREAK ROW -->
                        @if (($row['type'] ?? null) === 'break')
                            <tr class="border-y border-yellow-200 bg-yellow-50 dark:border-yellow-900/30 dark:bg-yellow-900/20">
                                <td colspan="{{ $tableColumnCount }}" class="px-4 py-1 text-center text-sm font-medium text-black dark:text-bgray-50">
                                    BREAK:
                                    {{ $row['break']['duration_label'] ?? formatSecondsToHMS($row['break']['duration_seconds'] ?? 0) }}
                                </td>
                            </tr>
                            @continue
                        @endif
                        @php
                            $report = $row['report'];
                            $project = $report->task?->project;
                            $milestone = $report->task?->projectMilestone ?? $report->task?->projectSprint?->projectMilestone;
                            $sprint = $report->task?->projectSprint;
                            $projectUrl = $project ? ($project->trashed() ? route('projects.restore.show', $project->id) : route('projects.edit', $project)) : null;
                            $taskUrl = $report->task ? route('tasks.edit', $report->task) : null;
                            $reportNumber++;
                        @endphp

                        <!-- DATA ROW -->
                        <tr class="text-bgray-700 transition dark:text-bgray-50 {{ config('assets.classes.table_row_hover') }}">
                            <td class="px-4 py-2 text-sm text-bgray-600 dark:text-bgray-300">
                                {{ $reportNumber }}
                            </td>

                            <td class="px-4 py-2 text-sm text-bgray-700 dark:text-bgray-300 col-user">
                                {{ $report->user?->name ?? '-' }}
                            </td>

                            <td class="px-4 py-2 text-sm font-medium text-bgray-900 dark:text-bgray-300 col-project">
                                @if ($projectUrl)
                                    <a href="{{ $projectUrl }}" class="transition hover:text-success-300 dark:hover:text-success-300">
                                        {{ $project?->name ?? '-' }}
                                    </a>
                                @else
                                    {{ $project?->name ?? '-' }}
                                @endif
                            </td>

                            <td class="px-4 py-2 text-sm text-bgray-700 dark:text-bgray-300 col-milestone">
                                {{ $milestone?->name ?? '-' }}
                            </td>

                            <td class="px-4 py-2 text-sm text-bgray-700 dark:text-bgray-300 col-sprint">
                                {{ $sprint?->name ?? '-' }}
                            </td>

                            <td class="break-words whitespace-normal px-4 py-2 align-top text-sm text-bgray-700 dark:text-bgray-300 col-task">
                                @php
                                    $taskRequestStatus = $report->task?->request_status;
                                    $statusTextClass = '';
                                    $icon = null;
                                    $tooltip = '';

                                    if ($taskRequestStatus === 'pending') {
                                        $statusTextClass = 'text-warning-300';
                                        $tooltip = 'Pending approval : ' . ($report->task?->name ?? '');
                                        $icon = 'hourglass';
                                    } elseif ($taskRequestStatus === 'rejected') {
                                        $statusTextClass = 'text-error-300 font-medium';
                                        $tooltip = 'Rejected : ' . ($report->task?->name ?? '');
                                        $icon = 'lock';
                                    }
                                @endphp
                                @if ($taskUrl)
                                    <a href="{{ $taskUrl }}" class="inline-flex w-full min-w-0 items-start gap-1 whitespace-normal transition hover:text-success-300 dark:hover:text-success-300 {{ $statusTextClass }}" @if ($tooltip) title="{{ $tooltip }}" @endif>
                                        @if ($icon === 'hourglass')
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                <path d="M7 3H17" stroke-width="2" stroke-linecap="round" />
                                                <path d="M7 21H17" stroke-width="2" stroke-linecap="round" />
                                                <path d="M8 3C8 7 10.5 8.5 12 10C13.5 11.5 16 13 16 17" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                <path d="M16 3C16 7 13.5 8.5 12 10C10.5 11.5 8 13 8 17" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        @elseif ($icon === 'lock')
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                <rect x="5" y="11" width="14" height="10" rx="2" stroke-width="2" />
                                                <path d="M7 11V7a5 5 0 0 1 10 0v4" stroke-width="2" />
                                            </svg>
                                        @endif
                                        <span class="min-w-0 break-words">{{ $report->task?->name ?? '-' }}</span>
                                    </a>
                                @else
                                    <span class="inline-flex w-full min-w-0 items-start gap-1 whitespace-normal {{ $statusTextClass }}" @if ($tooltip) title="{{ $tooltip }}" @endif>
                                        @if ($icon === 'hourglass')
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                <path d="M7 3H17" stroke-width="2" stroke-linecap="round" />
                                                <path d="M7 21H17" stroke-width="2" stroke-linecap="round" />
                                                <path d="M8 3C8 7 10.5 8.5 12 10C13.5 11.5 16 13 16 17" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                                <path d="M16 3C16 7 13.5 8.5 12 10C10.5 11.5 8 13 8 17" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                            </svg>
                                        @elseif ($icon === 'lock')
                                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                <rect x="5" y="11" width="14" height="10" rx="2" stroke-width="2" />
                                                <path d="M7 11V7a5 5 0 0 1 10 0v4" stroke-width="2" />
                                            </svg>
                                        @endif
                                        <span class="min-w-0 break-words">{{ $report->task?->name ?? '-' }}</span>
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 py-2 text-sm text-bgray-700 dark:text-bgray-300 col-date">
                                @appDate($report->started_at)
                            </td>

                            <td class="px-4 py-2 text-sm text-bgray-700 dark:text-bgray-300 col-start_time">
                                @appTime($report->started_at)
                            </td>

                            <td class="px-4 py-2 text-sm text-bgray-700 dark:text-bgray-300 col-end_time">
                                @if ($report->is_running)
                                    <span class="font-semibold text-success-300">Running</span>
                                @else
                                    @appTime($report->ended_at)
                                @endif
                            </td>

                            <td class="px-4 py-2 text-sm font-medium text-bgray-900 dark:text-bgray-300 col-duration">
                                {{ formatSecondsToHMS($report->duration_seconds) }}
                            </td>
                        </tr>
                    @empty
                        <x-table-no-data col-span="{{ $tableColumnCount }}" message="No records found." />
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <!-- PAGINATION -->
    <div class="mt-6">
        <x-pagination :paginator="$reports" :per-page="$perPage" />
    </div>

    @php
        $selectedUserFilterIds = collect(['user_id', 'staff_id', 'users'])
            ->flatMap(function (string $key) {
                $value = request($key, []);

                return is_array($value) ? $value : [$value];
            })
            ->filter(fn($value) => filled($value))
            ->map(fn($value) => (int) $value)
            ->filter(fn(int $value) => $value > 0)
            ->unique()
            ->values();

        $isUserFilterApplied = $selectedUserFilterIds->isNotEmpty();
    @endphp

    <!-- FILTER DRAWER -->
    <x-filters.drawer>
        <x-filters.date-range label="Date Range" startName="start_date" endName="end_date" />
        <x-filters.multi-select name="project_id" label="Project" :options="$projects" />
        <x-filters.multi-select name="project_milestone_id" label="Milestone" :options="$projectMilestones" />
        <x-filters.multi-select name="project_sprint_id" label="Sprint" :options="$projectSprints" />
        <x-filters.multi-select name="teams" label="Teams" :options="$teams" id="time-tracking-team-filter" />
        <input type="hidden" name="user_filter_applied" id="time-tracking-user-filter-applied" value="{{ $isUserFilterApplied ? '1' : '0' }}">
        <x-filters.multi-select name="user_id" label="Users" :options="$users" id="time-tracking-user-filter" />
        <x-filters.select name="request_status" label="Task Request Status" :options="$requestStatuses" />
    </x-filters.drawer>

    @php
        $taskFilterDependencies = [
            'milestones' => $projectMilestones->values(),
            'sprints' => $projectSprints->values(),
            'teams' => $teams->map(fn($team) => [
                'id' => $team->id,
                'name' => $team->name,
                'users' => $team->users->map(fn($user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                ])->values(),
            ])->values(),
            'hasExplicitUserFilter' => $isUserFilterApplied,
            'hasUserFilterAppliedParameter' => request()->has('user_filter_applied'),
        ];
    @endphp

    <script id="task-filter-dependencies" type="application/json">
        @json($taskFilterDependencies)
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const exportForm = document.getElementById('time-tracking-report-export-form');
            const columnManager = document.querySelector('.column-manager[data-report="time_tracking_report"]');

            if (!columnManager) {
                return;
            }

            const visibleColumnsInput = exportForm?.querySelector('input[name="visible_columns"]');
            const columnOrder = JSON.parse(exportForm?.dataset.columnOrder || '@json(array_keys($columns))');
            const storageKey = 'column_manager_time_tracking_report';
            const minimumVisibleColumns = 3;

            const syncVisibleColumns = () => {
                if (!visibleColumnsInput) {
                    return;
                }

                let saved = {};

                try {
                    saved = JSON.parse(localStorage.getItem(storageKey) || '{}') || {};
                } catch (error) {
                    saved = {};
                }

                const visibleColumns = columnOrder.filter((column) => saved[column] !== false);
                visibleColumnsInput.value = visibleColumns.join(',');
            };

            const getColumnCheckboxes = () => Array.from(columnManager.querySelectorAll('.cm-toggle'));

            const getCheckedColumns = () => getColumnCheckboxes().filter((checkbox) => checkbox.checked);

            const toggleColumnVisibility = (column, show) => {
                document.querySelectorAll('.col-' + column).forEach((element) => {
                    element.style.display = show ? '' : 'none';
                });
            };

            const readSavedColumns = () => {
                try {
                    return JSON.parse(localStorage.getItem(storageKey) || '{}') || {};
                } catch (error) {
                    return {};
                }
            };

            const writeSavedColumns = (saved) => {
                localStorage.setItem(storageKey, JSON.stringify(saved));
            };

            const enforceMinimumColumns = () => {
                if (!columnManager) {
                    return;
                }

                const checkboxes = getColumnCheckboxes();
                const checkedColumns = getCheckedColumns();

                if (checkedColumns.length < minimumVisibleColumns) {
                    const saved = readSavedColumns();

                    checkboxes
                        .filter((checkbox) => !checkbox.checked)
                        .slice(0, minimumVisibleColumns - checkedColumns.length)
                        .forEach((checkbox) => {
                            checkbox.checked = true;
                            saved[checkbox.dataset.column] = true;
                            toggleColumnVisibility(checkbox.dataset.column, true);
                        });

                    writeSavedColumns(saved);
                }

                const nextCheckedColumns = getCheckedColumns();
                const shouldLockChecked = nextCheckedColumns.length <= minimumVisibleColumns;

                checkboxes.forEach((checkbox) => {
                    checkbox.disabled = shouldLockChecked && checkbox.checked;
                });

                syncVisibleColumns();
            };

            const checkboxes = getColumnCheckboxes();

            checkboxes.forEach((checkbox) => {
                checkbox.addEventListener('change', function() {
                    if (this.checked) {
                        enforceMinimumColumns();
                        return;
                    }

                    if (getCheckedColumns().length < minimumVisibleColumns) {
                        const saved = readSavedColumns();

                        this.checked = true;
                        saved[this.dataset.column] = true;
                        toggleColumnVisibility(this.dataset.column, true);
                        writeSavedColumns(saved);
                    }

                    enforceMinimumColumns();
                });
            });

            columnManager.querySelector('.cm-select-all')?.addEventListener('click', () => {
                window.requestAnimationFrame(enforceMinimumColumns);
            });

            columnManager.querySelector('.cm-reset')?.addEventListener('click', () => {
                window.requestAnimationFrame(enforceMinimumColumns);
            });

            enforceMinimumColumns();
            syncVisibleColumns();
            exportForm?.addEventListener('submit', syncVisibleColumns);
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const dependenciesNode = document.getElementById('task-filter-dependencies');
            const teamSelect = document.getElementById('time-tracking-team-filter');
            const userSelect = document.getElementById('time-tracking-user-filter');
            const userFilterAppliedInput = document.getElementById('time-tracking-user-filter-applied');

            if (!dependenciesNode || !teamSelect || !userSelect) {
                return;
            }

            let dependencies = {
                teams: []
            };

            try {
                dependencies = JSON.parse(dependenciesNode.textContent || '{}');
            } catch (error) {
                return;
            }

            const teams = Array.isArray(dependencies.teams) ? dependencies.teams : [];
            const hasExplicitUserFilter = dependencies.hasExplicitUserFilter === true;
            const hasUserFilterAppliedParameter = dependencies.hasUserFilterAppliedParameter === true;
            let isSyncingUsersFromTeams = false;

            const normalizeValues = (value) => {
                if (Array.isArray(value)) {
                    return value.map((item) => String(item)).filter(Boolean);
                }

                if (value === null || value === undefined || value === '') {
                    return [];
                }

                return [String(value)];
            };

            const getSelectedValues = (select) => {
                if (select.tomselect) {
                    return normalizeValues(select.tomselect.getValue());
                }

                return Array.from(select.selectedOptions)
                    .map((option) => String(option.value))
                    .filter(Boolean);
            };

            const setSelectedValues = (select, values) => {
                const normalizedValues = normalizeValues(values);

                if (select.tomselect) {
                    normalizedValues.forEach((value) => {
                        if (!select.tomselect.options[value]) {
                            const option = Array.from(select.options).find((item) => item.value === value);

                            if (option) {
                                select.tomselect.addOption({
                                    value,
                                    text: option.textContent
                                });
                            }
                        }
                    });

                    select.tomselect.setValue(normalizedValues, true);
                    select.tomselect.refreshItems();
                    select.tomselect.refreshOptions(false);
                }

                Array.from(select.options).forEach((option) => {
                    option.selected = normalizedValues.includes(String(option.value));
                });

                select.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            };

            const syncUserFilterApplied = () => {
                if (userFilterAppliedInput) {
                    userFilterAppliedInput.value = getSelectedValues(userSelect).length ? '1' : '0';
                }
            };

            const ensureUserOptions = (users) => {
                const existingOptions = new Set(Array.from(userSelect.options).map((option) => String(option.value)));

                users.forEach((user) => {
                    const value = String(user.id);

                    if (!existingOptions.has(value)) {
                        const option = document.createElement('option');
                        option.value = value;
                        option.textContent = user.name;
                        userSelect.appendChild(option);
                        existingOptions.add(value);
                    }

                    if (userSelect.tomselect && !userSelect.tomselect.options[value]) {
                        userSelect.tomselect.addOption({
                            value,
                            text: user.name
                        });
                    }
                });

                userSelect.tomselect?.refreshOptions(false);
            };

            let previousTeamIds = getSelectedValues(teamSelect);
            let savedUserIds = previousTeamIds.length ? [] : getSelectedValues(userSelect);

            const syncUsersFromTeams = () => {
                const selectedTeamIds = getSelectedValues(teamSelect);

                if (!previousTeamIds.length && selectedTeamIds.length) {
                    savedUserIds = getSelectedValues(userSelect);
                }

                if (!selectedTeamIds.length) {
                    isSyncingUsersFromTeams = true;
                    setSelectedValues(userSelect, savedUserIds);
                    isSyncingUsersFromTeams = false;
                    savedUserIds = getSelectedValues(userSelect);
                    previousTeamIds = selectedTeamIds;
                    syncUserFilterApplied();
                    return;
                }

                const usersById = new Map();

                teams
                    .filter((team) => selectedTeamIds.includes(String(team.id)))
                    .forEach((team) => {
                        (Array.isArray(team.users) ? team.users : []).forEach((user) => {
                            usersById.set(String(user.id), user);
                        });
                    });

                const users = Array.from(usersById.values()).sort((first, second) => {
                    return String(first.name).localeCompare(String(second.name));
                });

                ensureUserOptions(users);
                isSyncingUsersFromTeams = true;
                setSelectedValues(userSelect, users.map((user) => String(user.id)));
                isSyncingUsersFromTeams = false;
                previousTeamIds = selectedTeamIds;
                syncUserFilterApplied();
            };

            teamSelect.addEventListener('change', syncUsersFromTeams);
            userSelect.addEventListener('change', () => {
                if (!isSyncingUsersFromTeams) {
                    savedUserIds = getSelectedValues(userSelect);
                    syncUserFilterApplied();
                }
            });

            const initializeTeamUserSync = () => {
                if (!hasExplicitUserFilter && !hasUserFilterAppliedParameter && getSelectedValues(teamSelect).length) {
                    syncUsersFromTeams();
                }
            };

            document.addEventListener('tomselect:ready', initializeTeamUserSync, {
                once: true
            });
            window.requestAnimationFrame(initializeTeamUserSync);
            window.requestAnimationFrame(syncUserFilterApplied);
        });
    </script>

@endsection
