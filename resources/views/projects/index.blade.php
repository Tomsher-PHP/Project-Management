@extends('layouts.master')

@section('page-content')
    <!-- Page starts -->
    <div class="mb-6 flex flex-wrap items-center gap-3">

        @can('project.create')
            <x-button.create-button type="button" class="modal-open" data-target="#multi-step-modal" data-module="Project" data-url="{{ route('projects.store') }}" data-method="POST" label="Project" />
        @endcan

        <x-filters.button />

        <x-filters.list-search />

        <div class="flex flex-wrap items-center gap-3 sm:ml-auto">
            @if (app(\App\Services\ProjectImportService::class)->hasAnyAccessibleModule(auth()->user()))
                <x-button.link-button :href="route('projects.import.index')" icon="import" label="Imports" />
            @endif

            @can('project.export')
                <x-button.export-button :action="route('projects.export')" :params="request()->all()" label="Export" button-class="inline-flex items-center gap-2 rounded-md border border-success-300 px-4 py-1.5 text-sm font-semibold text-success-400 transition duration-200 hover:bg-success-300 hover:text-white" />
            @endcan

            @can('project.restore')
                <x-button.link-button :href="route('projects.restore.index')" icon="restore" label="Restore" />
            @endcan
        </div>
    </div>

    <div class="2xl:flex 2xl:space-x-[48px]">
        <section class="mb-6 2xl:mb-0 2xl:flex-1 min-w-0">
            <!-- Project Category Tabs -->
            @include('projects.partials.category-tabs', [
                'projectCategories' => $projectCategories,
            ])

            <!--list table-->
            <div class="w-full rounded-lg bg-white px-[24px] py-[20px] dark:bg-darkblack-600">
                <div class="flex flex-col space-y-5">
                    <div class="table-content w-full overflow-x-auto">
                        <table class="w-full">
                            <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                                <td class="inline-block w-[250px] px-6 py-2 lg:w-auto xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="name" label="Name" />
                                    </div>
                                </td>
                                <td class="px-6 py-2 xl:w-[165px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="customer.name" label="Customer" />
                                    </div>
                                </td>
                                <td class="px-6 py-2 xl:w-[165px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Service Type</span>
                                    </div>
                                </td>
                                <td class="px-6 py-2 xl:w-[220px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Status / Stage</span>
                                    </div>
                                </td>
                                <td class="px-6 py-2 xl:w-[220px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="start_date" label="Date" />
                                    </div>
                                </td>
                                <td class="px-6 py-2 xl:w-[165px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Actions</span>
                                    </div>
                                </td>
                            </tr>
                            @php
                                $startNumber = ($projects->currentPage() - 1) * $projects->perPage();
                            @endphp
                            @forelse ($projects as $key => $project)
                                @php
                                    $displayTimeline = $project->display_timeline;
                                    $displayStartDate = $displayTimeline?->start_date ?? $project->start_date;
                                    $displayEndDate = $displayTimeline?->end_date ?? $project->end_date;

                                    $priority = config('project_constants.project_priorities')[$project->priority] ?? null;
                                    $isAgileFlow = $project->project_flow === 'agile';
                                    $flowLabel = ucfirst($project->project_flow ?? 'linear');
                                    $projectStatusColor = $project->projectStatus->color ?? '#CBD5E1';
                                    $projectStageColor = $project->projectStage->color ?? '#CBD5E1';
                                    $taskProgress = $project->task_progress;
                                    $setupCompletion = $project->setup_completion ?? app(\App\Services\ProjectSetupCompletionService::class)->calculate($project);
                                    $isSetupComplete = (bool) ($setupCompletion['is_complete'] ?? false);
                                    $completedHours = rtrim(rtrim(number_format((float) $taskProgress['completed_hours'], 2, '.', ''), '0'), '.');
                                    $totalHours = rtrim(rtrim(number_format((float) $taskProgress['total_hours'], 2, '.', ''), '0'), '.');
                                @endphp
                                <tr class="border-b border-bgray-300 dark:border-darkblack-400 {{ config('assets.classes.table_row_hover') }}">
                                    <td class="px-6 py-5 xl:px-0">
                                        <div class="flex items-stretch">
                                            <!-- Priority Vertical Line -->
                                            @if (isset($priority))
                                                <div class="w-1 rounded-sm mr-4 {{ $priority['bg_class'] }}" title="{{ 'Priority: ' . ($priority['label'] ?? '--') }}"></div>
                                            @endif

                                            <!-- Content -->
                                            <div class="relative flex-1 pr-8">
                                                <x-project-flow-icon :flow="$project->project_flow" class="absolute right-0 top-0" :title="'Project Flow: ' . $flowLabel" />

                                                <a href="{{ route('projects.edit', $project->id) }}">
                                                    <h4 class="flex flex-wrap items-center gap-2 text-lg font-bold text-bgray-900 dark:text-white">
                                                        <span>{{ $project->name }}</span>
                                                        @if ($project->is_system)
                                                            <span class="inline-flex rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-[0.08em] text-warning-600 dark:bg-warning-900/30 dark:text-warning-200">
                                                                System
                                                            </span>
                                                        @endif
                                                    </h4>
                                                </a>
                                                <div class="mt-0.5 flex flex-wrap items-center gap-2 text-sm text-bgray-700 dark:text-bgray-300">
                                                    <span>Code: {{ $project->project_code ?? '--' }}</span>
                                                    <div class="relative inline-block" data-project-setup-completion x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                                                        <button type="button" @click="open = !open" :aria-expanded="open.toString()" class="inline-flex items-center gap-1 px-1 py-0.5 text-[11px] font-semibold leading-none transition duration-200 {{ $isSetupComplete ? 'text-success-300 hover:text-success-700 dark:text-success-300' : 'text-bgray-700 hover:text-bgray-900 dark:text-bgray-200 dark:hover:text-white' }}" title="Project Setup Completion: {{ $setupCompletion['percentage'] }}%" aria-label="Project Setup Completion: {{ $setupCompletion['percentage'] }}%">
                                                            <svg class="h-3 w-3 shrink-0 {{ $isSetupComplete ? 'text-success-300 dark:text-success-300' : 'text-bgray-700 dark:text-bgray-400' }}" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M10 12.25a2.25 2.25 0 100-4.5 2.25 2.25 0 000 4.5z" />
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M16.12 12.1a1.35 1.35 0 00.27 1.49l.05.05a1.64 1.64 0 11-2.32 2.32l-.05-.05a1.35 1.35 0 00-1.49-.27 1.35 1.35 0 00-.82 1.24v.14a1.64 1.64 0 11-3.28 0v-.07a1.35 1.35 0 00-.88-1.24 1.35 1.35 0 00-1.49.27l-.05.05a1.64 1.64 0 11-2.32-2.32l.05-.05a1.35 1.35 0 00.27-1.49 1.35 1.35 0 00-1.24-.82H3.75a1.64 1.64 0 110-3.28h.07a1.35 1.35 0 001.24-.88 1.35 1.35 0 00-.27-1.49l-.05-.05a1.64 1.64 0 112.32-2.32l.05.05a1.35 1.35 0 001.49.27h.07a1.35 1.35 0 00.82-1.24V3.75a1.64 1.64 0 113.28 0v.07a1.35 1.35 0 00.82 1.24 1.35 1.35 0 001.49-.27l.05-.05a1.64 1.64 0 112.32 2.32l-.05.05a1.35 1.35 0 00-.27 1.49v.07a1.35 1.35 0 001.24.82h.14a1.64 1.64 0 110 3.28h-.07a1.35 1.35 0 00-1.24.82z" />
                                                            </svg>
                                                            <span>{{ $setupCompletion['percentage'] }}%</span>
                                                        </button>

                                                        <div class="absolute left-0 top-full z-30 mt-1.5 hidden w-72 overflow-hidden rounded-lg border border-bgray-200 bg-white text-left shadow-lg dark:border-darkblack-400 dark:bg-darkblack-500 sm:w-80" :class="{ 'hidden': !open }">
                                                            @include('projects.partials.setup-completion-popover', ['setupCompletion' => $setupCompletion])
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="mt-3 w-full">
                                                    <div class="mb-1.5 flex items-center justify-between gap-3">
                                                        <span class="text-xs font-medium text-bgray-700 dark:text-bgray-300">Completion</span>
                                                        <span class="text-xs font-bold text-success-400 dark:text-success-300">{{ $taskProgress['percentage'] }}%</span>
                                                    </div>

                                                    <div class="h-2 w-full overflow-hidden rounded-full bg-bgray-200 dark:bg-darkblack-400">
                                                        <div class="h-full rounded-full bg-success-300 transition-all duration-500" style="width: {{ $taskProgress['percentage'] }}%;"></div>
                                                    </div>

                                                    <p class="mt-1.5 text-[11px] font-medium text-bgray-700 dark:text-bgray-300">
                                                        {{ $completedHours }}h completed / {{ $totalHours }}h estimated
                                                    </p>
                                                </div>
                                            </div>

                                        </div>
                                    </td>
                                    <td class="px-6 py-5 xl:w-[165px] xl:px-0">
                                        <div class="flex w-full items-center">
                                            <span class="inline-flex max-w-full items-center gap-1 rounded-md px-1.5 py-1.5 text-sm font-bold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                @if ($project->customer)
                                                    <x-profile-grade-badge :grade="$project->customer->profileGrade" size="sm" />
                                                @endif
                                                @if ($project->customer && !$project->customer->trashed())
                                                    <a href="{{ route('customers.show', $project->customer) }}" class="break-words transition hover:text-success-400">
                                                        {{ $project->customer->name }}
                                                    </a>
                                                @else
                                                    <span class="break-words">{{ $project->customer->name ?? '--' }}</span>
                                                @endif
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-5 xl:w-[165px] xl:px-0">
                                        <div class="flex w-full flex-wrap gap-1.5">
                                            @forelse ($project->serviceTypes as $serviceType)
                                                <span class="inline-flex w-fit items-center gap-1.5 rounded-full border border-bgray-200 px-2.5 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300" title="{{ $serviceType->code }}">
                                                    <span class="h-2 w-2 rounded-full" style="background-color: {{ $serviceType->color ?: '#9a9996' }}"></span>
                                                    <span>{{ $serviceType->serviceGroup ? $serviceType->serviceGroup->name . ' · ' . $serviceType->name : $serviceType->name }}</span>
                                                </span>
                                            @empty
                                                <span class="text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">--</span>
                                            @endforelse
                                        </div>
                                    </td>
                                    <td class="px-6 py-5 xl:w-[220px] xl:px-0">
                                        <div class="flex w-full flex-col gap-2">
                                            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                                <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $projectStatusColor }}"></span>
                                                {{ $project->projectStatus->name ?? 'No Status' }}
                                            </span>
                                            <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                                                <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $projectStageColor }}"></span>
                                                {{ $project->projectStage->name ?? 'Not Started' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-5 xl:w-[220px] xl:px-0">
                                        <div class="flex w-full items-center">
                                            <span class="block rounded-md px-2 py-1.5 text-sm font-semibold leading-[22px] text-bgray-700 dark:text-bgray-50">
                                                @if ($displayStartDate && $displayEndDate)
                                                    {{ $displayStartDate->format($globalDateFormat) }} to {{ $displayEndDate->format($globalDateFormat) }}
                                                @elseif ($displayStartDate)
                                                    {{ $displayStartDate->format($globalDateFormat) }} to --
                                                @elseif ($displayEndDate)
                                                    -- to {{ $displayEndDate->format($globalDateFormat) }}
                                                @else
                                                    --
                                                @endif
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-5 xl:w-[165px] xl:px-0">
                                        <div class="flex w-full items-center space-x-1">
                                            @if (!$project->is_system)
                                                @can('project.edit')
                                                    <x-edit-button class="project-edit-btn" data-project="{{ json_encode($project) }}" title="Edit project" />
                                                @endcan
                                                @can('project.delete')
                                                    <x-delete-form :action="route('projects.destroy', $project->id)" formClass="project-delete-form" />
                                                @endcan
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <x-table-no-data col-span="6" message="No projects found." />
                            @endforelse
                        </table>
                    </div>
                    <x-pagination :paginator="$projects" :per-page="$perPage" />
                </div>
            </div>
        </section>
    </div>
    <!-- write your code here-->
    <!-- Page ends -->

    <!-- Filter drawer -->
    @php
        $prioritiesFilter = collect($priorities)->map(
            fn($value, $key) => (object) [
                'id' => $key,
                'name' => $value['label'],
            ],
        );
        $serviceTypesFilter = collect($serviceTypes)->map(
            fn($serviceType) => (object) [
                'id' => $serviceType->id,
                'name' => $serviceType->serviceGroup ? $serviceType->serviceGroup->name . ' · ' . $serviceType->name : $serviceType->name,
                'code' => $serviceType->code,
            ],
        );
        $categoriesFilter = collect($projectCategories)
            ->map(
                fn($cat) => (object) [
                    'id' => (string) $cat->id,
                    'name' => $cat->name,
                    'code' => $cat->code,
                ],
            )
            ->push(
                (object) [
                    'id' => 'others',
                    'name' => 'Others',
                    'code' => null,
                ],
            );
    @endphp
    <x-filters.drawer>
        <x-filters.input-search name="name" label="Name" />
        <x-filters.multi-select name="customer_id" label="Customer" :options="$customers" subtype-field="customer_code" />
        <x-filters.select name="project_flow" label="Project Flow" :options="$types" />
        <x-filters.multi-select name="service_type_ids" label="Service Type" :options="$serviceTypesFilter" subtype-field="code" />
        <x-filters.multi-select name="project_category_ids" label="Project Category" :options="$categoriesFilter" subtype-field="code" />
        <x-filters.multi-select name="priority" label="Priority" :options="$prioritiesFilter" />
        <x-filters.multi-select name="status_id" label="Project Status" :options="$statuses" />
    </x-filters.drawer>
    <!-- Filter drawer end -->

    @include('projects.create-modal')

    @push('modals')
        <!-- Edit Project Modal -->
        @include('projects.partials.project-edit-modal', ['project' => null])
    @endpush

    @vite('resources/js/modules/projects/project-delete.js')
    @vite('resources/js/modules/projects/project-edit.js')
    @vite('resources/js/modules/projects/project-create.js')
@endsection
