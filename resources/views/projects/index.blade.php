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
                                                <p class="text-sm text-bgray-700 dark:text-bgray-300">
                                                    Code: {{ $project->project_code ?? '--' }}
                                                </p>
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
                                                    <span>{{ $serviceType->name }}</span>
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
        $categoriesFilter = collect($projectCategories)
            ->map(
                fn($cat) => (object) [
                    'id' => (string) $cat->id,
                    'name' => $cat->name,
                ],
            )
            ->push(
                (object) [
                    'id' => 'others',
                    'name' => 'Others',
                ],
            );
    @endphp
    <x-filters.drawer>
        <x-filters.input-search name="name" label="Name" />
        <x-filters.multi-select name="customer_id" label="Customer" :options="$customers" />
        <x-filters.select name="project_flow" label="Project Flow" :options="$types" />
        <x-filters.multi-select name="service_type_ids" label="Service Type" :options="$serviceTypes" />
        <x-filters.multi-select name="project_category_ids" label="Project Category" :options="$categoriesFilter" />
        <x-filters.multi-select name="priority" label="Priority" :options="$prioritiesFilter" />
        <x-filters.multi-select name="status_id" label="Project Status" :options="$statuses" />
    </x-filters.drawer>
    <!-- Filter drawer end -->

    <!-- Create Project Modal content start -->
    <x-form-modal modalId="multi-step-modal" module="Project" formId="projectForm" action="{{ route('projects.store') }}" button="Create Project">

        <!-- Row 1: Project Name (Full Width) -->
        <div class="md:col-span-2">
            <label for="name" class="mb-2.5 block text-left text-sm text-bgray-600 dark:text-bgray-50">Project Name <x-red-star /></label>
            <input type="text" name="name" id="name" class="w-full rounded-lg border border-gray-300 p-2 focus:border focus:border-success-300 focus:ring-0 dark:bg-darkblack-500 dark:text-white dark:border-darkblack-400" placeholder="Enter project name">
            @error('name')
                <p class="mt-2 text-sm text-error-300">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <!-- Row 2 Left: Customer -->
        <div>
            <label for="customer_id" class="mb-2.5 block text-left text-sm text-bgray-600 dark:text-bgray-50">Customer <x-red-star /></label>
            <select name="customer_id" id="customer_id" class="tom-select w-full">
                <option value="">Select Customer</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}">{{ $customer->name }}</option>
                @endforeach
            </select>
            @error('customer_id')
                <p class="mt-2 text-sm text-error-300">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <!-- Row 2 Right: Project Categories -->
        <div>
            <label for="create_project_category_ids" class="mb-2.5 block text-left text-sm text-bgray-600 dark:text-bgray-50">Project Categories</label>
            <select name="project_category_ids[]" id="create_project_category_ids" multiple class="tom-select-multiple w-full">
                <option value="">Select Project Categories</option>
                @foreach ($projectCategories->where('is_active', true) as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </select>
            @error('project_category_ids')
                <p class="mt-2 text-sm text-error-300">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <!-- Row 3 Left: Project Flow -->
        <div>
            <label for="project_flow" class="mb-2.5 block text-left text-sm text-bgray-600 dark:text-bgray-50">Project Flow <x-red-star /></label>
            <select name="project_flow" id="project_flow" class="tom-select-no-search w-full">
                @php
                    $defaultProjectFlow = old('project_flow', 'agile');
                @endphp
                @foreach ($types as $key => $type)
                    <option value="{{ $key }}" {{ (string) $defaultProjectFlow === (string) $key ? 'selected' : '' }}>{{ $type }}</option>
                @endforeach
            </select>
            @error('project_flow')
                <p class="mt-2 text-sm text-error-300">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <!-- Row 3 Right: Priority -->
        <div>
            <label for="priority" class="mb-2.5 block text-left text-sm text-bgray-600 dark:text-bgray-50">Priority <x-red-star /></label>
            <select name="priority" id="priority" class="tom-select-no-search w-full">
                @php
                    $defaultProjectPriority = old('priority', 'medium');
                @endphp
                @foreach ($priorities as $key => $priority)
                    <option value="{{ $key }}" {{ (string) $defaultProjectPriority === (string) $key ? 'selected' : '' }}>{{ $priority['label'] }}</option>
                @endforeach
            </select>
            @error('priority')
                <p class="mt-2 text-sm text-error-300">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <!-- Row 4 Left: Service Types -->
        <div>
            <label for="create_project_service_type_ids" class="mb-2.5 block text-left text-sm text-bgray-600 dark:text-bgray-50">Service Types</label>
            <select name="service_type_ids[]" id="create_project_service_type_ids" multiple class="tom-select-multiple w-full">
                <option value="">Select Service Types</option>
                @foreach ($serviceTypes as $serviceType)
                    <option value="{{ $serviceType->id }}">{{ $serviceType->name }}</option>
                @endforeach
            </select>
            @error('service_type_ids')
                <p class="mt-2 text-sm text-error-300">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <!-- Row 4 Right: Stage Template -->
        <div>
            <label for="create_project_stage_template_id" class="mb-2.5 block text-left text-sm text-bgray-600 dark:text-bgray-50">Stage Template <x-red-star /></label>
            <select name="stage_template_id" id="create_project_stage_template_id" class="tom-select w-full">
                <option value="">Select Stage Template</option>
                @foreach ($stageTemplates as $stageTemplate)
                    <option value="{{ $stageTemplate->id }}" @selected((int) old('stage_template_id', $defaultStageTemplateId) === (int) $stageTemplate->id)>
                        {{ $stageTemplate->name }}{{ $stageTemplate->is_default ? ' (Default)' : '' }}
                    </option>
                @endforeach
            </select>
            @error('stage_template_id')
                <p class="mt-2 text-sm text-error-300">
                    {{ $message }}
                </p>
            @enderror
        </div>

        <!-- Row 5: Stage Roadmap Preview (Full Width) -->
        <div class="md:col-span-2 rounded-lg border border-bgray-200 bg-bgray-50/70 p-4 dark:border-darkblack-400 dark:bg-darkblack-500/40" data-create-stage-roadmap-preview>
            <div class="mb-2 flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-bgray-700 dark:text-bgray-300">
                    Stage Roadmap Preview
                </span>
                <span class="text-[11px] text-bgray-500 dark:text-bgray-300">
                    Read-only
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-2" data-create-stage-roadmap-items></div>
            <p class="hidden text-xs text-bgray-600 dark:text-bgray-300" data-create-stage-roadmap-empty>
                Select a stage template to preview its ordered stages.
            </p>
        </div>

    </x-form-modal>

    @php
        $createProjectTemplatesConfig = [
            'defaultTemplateId' => $defaultStageTemplateId,
            'templates' => $stageTemplates
                ->mapWithKeys(function ($template) {
                    return [
                        (string) $template->id => $template->items
                            ->sortBy('sort_order')
                            ->values()
                            ->map(function ($item) {
                                return [
                                    'id' => $item->project_stage_id,
                                    'name' => $item->projectStage?->name ?? 'Unknown Stage',
                                    'color' => $item->projectStage?->color ?: '#9CA3AF',
                                ];
                            })
                            ->all(),
                    ];
                })
                ->all(),
        ];
    @endphp
    <script type="application/json" id="create-project-stage-templates-config">
        @json($createProjectTemplatesConfig)
    </script>

    @push('modals')
        <!-- Edit Project Modal -->
        @include('projects.partials.project-edit-modal', ['project' => null])
    @endpush

    @vite('resources/js/modules/projects/project-delete.js')
    @vite('resources/js/modules/projects/project-edit.js')
    @vite('resources/js/modules/projects/project-create.js')
@endsection
