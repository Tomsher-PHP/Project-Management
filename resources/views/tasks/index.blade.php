@extends('layouts.master')
@section('without-main', true)

@section('page-content')
    <main class="w-full px-6 pb-6 pt-[68px] sm:pt-[80px] xl:px-[48px] xl:pb-[48px]" data-task-create-root data-project-tasks-root data-project-task-response-mode="reload">
        <div class="mb-6 flex flex-wrap items-center gap-3">
            @can('task.create')
                <x-button.create-button type="button" data-task-create-open title="Create new task" label="Task" />
            @endcan

            @can('request-task')
                <x-button.create-button type="button" data-task-create-open data-task-create-request-type="self" title="Create new request task for your self" label="Request" />
            @endcan

            <x-filters.button />
            <x-filters.list-search />
            <x-project-flow-indicator class="sm:ml-auto" />
        </div>

        @php
            session(['tasks_return_url' => url()->full()]);

            $typeOptions = collect($taskTypeOptions)->map(
                fn($type) => (object) [
                    'id' => $type->id,
                    'name' => $type->name,
                ],
            );

            $modeOptions = collect($taskModeOptions)->map(
                fn($mode) => (object) [
                    'id' => $mode->id,
                    'name' => $mode->name,
                ],
            );

            $priorityOptions = collect($priorities)->map(
                fn($config, $key) => (object) [
                    'id' => $key,
                    'name' => $config['label'],
                ],
            );
        @endphp

        <section>
            <div class="overflow-hidden rounded-[24px] border border-bgray-200 bg-white shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
                <div class="overflow-x-auto">
                    <table class="min-w-full border-separate border-spacing-0">
                        <thead class="bg-bgray-50/80 dark:bg-darkblack-500">
                            <tr>
                                <th class="border-b border-bgray-200 px-4 py-4 text-left dark:border-b-darkblack-400">
                                    <x-sorting.sortable-column column="name" label="Task" />
                                </th>
                                <th class="border-b border-bgray-200 px-4 py-4 text-left dark:border-b-darkblack-400">
                                    <x-sorting.sortable-column column="project.name" label="Project" />
                                </th>
                                <th class="border-b border-bgray-200 px-4 py-4 text-left dark:border-b-darkblack-400">
                                    <x-sorting.sortable-column column="currentAssignee.name" label="Assignee" />
                                </th>
                                <th class="border-b border-bgray-200 px-4 py-4 text-left dark:border-b-darkblack-400">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Status</span>
                                </th>
                                <th class="border-b border-bgray-200 px-4 py-4 text-left dark:border-b-darkblack-400">
                                    <x-sorting.sortable-column column="estimated_time_seconds" label="Estimate" />
                                </th>
                                <th class="border-b border-bgray-200 px-4 py-4 text-left dark:border-b-darkblack-400">
                                    <x-sorting.sortable-column column="due_date_time" label="Due Date" />
                                </th>
                                <th class="border-b border-bgray-200 px-4 py-4 text-left dark:border-b-darkblack-400">
                                    <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Actions</span>
                                </th>
                            </tr>
                        </thead>

                        <tbody class="bg-white dark:bg-darkblack-600" data-task-subtasks-root>
                            @forelse ($tasks as $task)
                                @include('tasks.partials.table-row', ['task' => $task])

                                @include('tasks.partials.subtask-rows', [
                                    'tasks' => $task->childTasks,
                                    'parentTaskId' => $task->id,
                                    'depth' => 1,
                                ])
                            @empty
                                <x-table-no-data col-span="9" message="No tasks found." sub-message="There are no tasks to display for the current filters." />
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <x-pagination :paginator="$tasks" :per-page="$perPage" />
        </section>

        <div class="modal fixed inset-0 z-[80] hidden overflow-y-auto" data-project-task-detail-modal>
            <div class="fixed inset-0 bg-gray-500/70 dark:bg-bgray-900/70" data-project-task-detail-close></div>

            <div class="relative flex min-h-full items-center justify-center p-4 sm:p-6">
                <div class="relative z-10 w-full max-w-[95vw] 2xl:max-w-[1550px]" data-project-task-detail-content></div>
            </div>
        </div>

        @include('tasks.partials.create-modal')
        @include('projects.partials.modals.task-move', [
            'project' => null,
            'projectTimelines' => collect(),
            'projectMilestones' => collect(),
            'projectSprints' => collect(),
            'isDeletedProjectView' => false,
        ])
        @include('projects.partials.modals.task-logs')
    </main>

    <x-filters.drawer>
        <x-filters.input-search name="search" label="Task" />
        <div class="flex flex-col gap-2">
            <label for="task-list-project-filter" class="text-sm font-medium text-bgray-700 dark:text-bgray-50">
                Project
            </label>
            <select name="project_ids[]" id="task-list-project-filter" class="tom-select-lazy w-full" multiple data-route="{{ route('reports.filters.projects', ['report' => 'tasks']) }}" data-placeholder="Search projects..." data-sort="0">
                @foreach ($selectedProjects as $project)
                    <option value="{{ $project->id }}" selected>
                        {{ $project->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <x-filters.multi-select name="project_milestone_id" label="Milestone" :options="$projectMilestones" />
        <x-filters.multi-select name="project_sprint_id" label="Sprint" :options="$projectSprints" />
        <x-filters.multi-select name="current_assignee_id" label="Assignee" :options="$assignees" />
        <x-filters.multi-select name="status_id" label="Status" :options="$statuses" />
        <x-filters.multi-select name="priority" label="Priority" :options="$priorityOptions" />
        <x-filters.multi-select name="task_type_id" label="Type" :options="$typeOptions" />
        <x-filters.multi-select name="task_mode_id" label="Task Mode" :options="$modeOptions" />
        <x-filters.date-range label="Created Date Range" startName="start_date" endName="end_date" />
        <x-filters.date-range label="Due Date Range" startName="due_date_start" endName="due_date_end" />
    </x-filters.drawer>

    @php
        $taskFilterDependencies = [
            'milestonesUrl' => route('reports.filters.milestones', ['report' => 'tasks']),
            'sprintsUrl' => route('reports.filters.sprints', ['report' => 'tasks']),
        ];
    @endphp

    <script id="task-filter-dependencies" type="application/json">
        @json($taskFilterDependencies)
    </script>

    <script id="task-create-dependencies" type="application/json">
        @json($taskCreateDependencies)
    </script>

    <!-- Request Estimate Change Modal -->
    @include('tasks.partials.extend-time-modal')
@endsection

@push('scripts')
    @vite('resources/js/modules/projects/project-tasks.js')
    @vite('resources/js/modules/task-list-subtasks.js')
    @vite('resources/js/modules/task-list-create.js')
    @vite('resources/js/modules/tasks/extend-task.js')
@endpush
