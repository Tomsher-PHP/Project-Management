@php
    $isDeletedProject = $project->trashed();
    $isProtectedSystemProject = (bool) $project->is_system;
    $canCustomerEndDate = auth()->user()->can('project.customer_end_date');
    $canChangeProjectStatus = !$isDeletedProject && !$isProtectedSystemProject && auth()->user()->can('project.status_change');
    $hasStageRoadmap = $hasStageRoadmap ?? $project->stageRoadmaps->isNotEmpty();
    $hasAssignedStageTemplate = $hasAssignedStageTemplate ?? $project->stage_template_id !== null || $hasStageRoadmap;
    $canChangeProjectStage = !$isDeletedProject && !$isProtectedSystemProject && $hasAssignedStageTemplate && auth()->user()->can('project.edit');
    $canEditProject = !$isDeletedProject && !$isProtectedSystemProject && auth()->user()->can('project.edit');
    $canAddProjectPayment = !$isDeletedProject && !$isProtectedSystemProject && auth()->user()->can('project.add_payment_status');
    $canViewProjectPayment = auth()->user()->can('project.view_payment_status');

    $projectStatusUpdateUrl = route('projects.updateProjectStatus', $project);
    $projectStageUpdateUrl = route('projects.updateProjectStage', $project);
    $projectPaymentUpdateUrl = route('projects.addProjectPaymentStatus', $project);

    $displayTimeline = $project->display_timeline;
    $displayStartDate = $displayTimeline?->start_date ?? $project->start_date;
    $displayEndDate = $displayTimeline?->end_date ?? $project->end_date;
    $displayCustomerEndDate = $displayTimeline?->customer_end_date;

    $projectTimeline = $projectTimeline ?? [
        'percentage' => 0,
        'bar_class' => 'bg-gray-300 dark:bg-darkblack-400',
        'text_class' => 'text-bgray-700 dark:text-bgray-300',
        'display_text' => '0%',
        'tooltip' => '',
        'start_label' => $displayStartDate?->format($globalDateFormat) ?? '--',
        'end_label' => $displayEndDate?->format($globalDateFormat) ?? '--',
    ];
    $customerTimeline = $customerTimeline ?? [
        'percentage' => 0,
        'bar_class' => 'bg-gray-300 dark:bg-darkblack-400',
        'text_class' => 'text-bgray-700 dark:text-bgray-300',
        'display_text' => '0%',
        'tooltip' => '',
        'start_label' => $displayStartDate?->format($globalDateFormat) ?? '--',
        'end_label' => $displayCustomerEndDate?->format($globalDateFormat) ?? '--',
    ];
    $isAgileFlow = $project->project_flow === 'agile';
    $flowLabel = ucfirst($project->project_flow ?? 'linear');
    $setupCompletion = $setupCompletion ?? app(\App\Services\ProjectSetupCompletionService::class)->calculate($project);
    $isSetupComplete = (bool) ($setupCompletion['is_complete'] ?? false);
    $projectStatusColor = $project->projectStatus->color ?? '#6B7280';
    $projectStageColor = $project->projectStage->color ?? '#6B7280';
    $isExpanded = $initialExpanded ?? false;
    $projectBackUrl = $isDeletedProject ? session('projects_restore_return_url', route('projects.restore.index')) : session('projects_return_url', route('projects.index'));
@endphp

<div class="mb-6 rounded-md bg-white p-5 dark:bg-darkblack-600" data-project-header-card data-project-id="{{ $project->id }}" data-initial-expanded="{{ $isExpanded ? 'true' : 'false' }}">
    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-3">
                <div class="shrink-0">
                    <x-back-button :url="$projectBackUrl" />
                </div>
                <div class="h-8 w-1 rounded {{ $priority['bg_class'] ?? 'bg-gray-300' }}"></div>

                <div class="min-w-0">
                    @php
                        $parentProject = $project->parentProject;
                        $parentProjectUrl = $parentProject ? ($parentProject->trashed() ? route('projects.restore.show', $parentProject->id) : route('projects.edit', $parentProject)) : null;
                    @endphp
                    <div class="flex min-w-0 flex-wrap items-center gap-2.5">
                        <div class="flex min-w-0 items-center gap-2">
                            <x-project-flow-icon :flow="$project->project_flow" size="md" />
                            <h2 class="flex min-w-0 flex-wrap items-center gap-2 truncate text-xl font-bold text-bgray-900 dark:text-white" id="project-name-display">
                                <span>{{ $project->name }}</span>
                                <span class="text-base font-semibold text-bgray-700 dark:text-bgray-300">({{ $project->project_code ?? '--' }})</span>
                                @if ($project->is_system)
                                    <span class="inline-flex rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-[0.08em] text-warning-600 dark:bg-warning-900/30 dark:text-warning-200">
                                        System
                                    </span>
                                @endif
                            </h2>
                        </div>
                        @if ($project->serviceTypes && $project->serviceTypes->isNotEmpty())
                            <div class="flex flex-wrap items-center gap-1.5">
                                @foreach ($project->serviceTypes as $serviceType)
                                    @php
                                        $serviceColor = $serviceType->color ?: '#9a9996';
                                    @endphp
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold shadow-xs transition duration-150 hover:opacity-90 dark:bg-darkblack-500" style="background-color: {{ $serviceColor }}18; color: {{ $serviceColor }}; border: 1px solid {{ $serviceColor }}40;" title="{{ ($serviceType->code ? $serviceType->name . ' (' . $serviceType->code . ')' : $serviceType->name) . ($serviceType->trashed() ? ' (deleted)' : '') }}">
                                        <span class="h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $serviceColor }};"></span>
                                        <span class="whitespace-nowrap">{{ $serviceType->name }}</span>
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @if ($parentProject)
                        <p class="text-sm text-bgray-600 dark:text-bgray-300">
                            Rework for:
                            <a href="{{ $parentProjectUrl }}" class="font-semibold text-success-400 hover:underline">
                                {{ $parentProject->name }}
                            </a>
                            @if ($parentProject->trashed())
                                <span class="text-bgray-700">(deleted)</span>
                            @endif
                        </p>
                    @endif
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 xl:justify-end">
            <div class="flex items-center gap-2">
                @if ($canChangeProjectStatus)
                    <div class="relative min-w-[142px] shrink-0 sm:min-w-[154px]" data-project-header-dropdown>
                        <button type="button" class="relative flex h-9 w-[142px] items-center justify-between rounded-md px-3 text-xs font-semibold text-white shadow-sm transition duration-200 sm:w-[154px]" data-project-header-trigger style="border: 1px solid {{ $projectStatusColor }}; background-color: {{ $projectStatusColor }};">
                            <span class="flex min-w-0 items-center gap-1.5">
                                <span class="shrink-0 uppercase tracking-[0.12em] text-[10px]/none text-white/80">Status :</span>
                                <span class="truncate whitespace-nowrap">{{ $project->projectStatus->name ?? 'No Status' }}</span>
                            </span>
                            <span>
                                <svg width="18" height="18" viewBox="0 0 21 21" fill="none" xmlns="http://www.w3.org/2000/svg" class="text-white">
                                    <path d="M5.58203 8.3186L10.582 13.3186L15.582 8.3186" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </span>
                        </button>
                        <div class="absolute right-0 top-14 z-20 hidden w-full overflow-hidden rounded-md bg-white shadow-lg dark:bg-darkblack-500" data-project-header-menu>
                            <ul class="max-h-72 overflow-y-auto">
                                @foreach ($projectStatuses as $statusOption)
                                    <li>
                                        <button type="button" class="flex w-full items-center justify-between px-5 py-2 text-left text-sm font-semibold text-bgray-900 transition hover:bg-bgray-100 dark:text-white hover:dark:bg-darkblack-600" data-project-change-option data-url="{{ $projectStatusUpdateUrl }}" data-field="status_id" data-value="{{ $statusOption->id }}" data-item-name="{{ $statusOption->name }}" data-item-color="{{ $statusOption->color ?: '#9CA3AF' }}" data-current-value="{{ $project->status_id }}" data-modal-title="Change Project Status" data-modal-description="Add the effective date and an optional remark for this change." data-submit-label="Update Status" data-min-date="{{ $statusChangeMinDate ?? '' }}" data-min-date-label="{{ $statusChangeMinDateLabel ?? '' }}">
                                            <span class="flex items-center gap-2 @if ((int) $project->status_id === (int) $statusOption->id) text-success-400 dark:text-success-300 @endif">
                                                <span class="inline-flex h-3 w-3 rounded-md" style="background-color: {{ $statusOption->color ?: '#9CA3AF' }}"></span>
                                                <span>{{ $statusOption->name }}</span>
                                            </span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @else
                    <span class="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-md px-3 text-xs font-semibold text-white" style="border: 1px solid {{ $projectStatusColor }}; background-color: {{ $projectStatusColor }};">
                        <span class="uppercase tracking-[0.12em] text-[10px]/none text-white/80">Status :</span>
                        <span>{{ $project->projectStatus->name ?? 'No Status' }}</span>
                    </span>
                @endif
            </div>

            @if ($hasAssignedStageTemplate || $project->project_stage_id !== null)
                <div class="flex items-center gap-2">
                    @php
                        $headerStageName = $currentStageName ?? ($project->projectStage->name ?? 'Not Started');
                        $headerStageColor = $currentStageColor ?? ($project->projectStage->color ?: '#9CA3AF');
                        $hasStageRoadmap = $hasStageRoadmap ?? false;
                    @endphp
                    @if ($canChangeProjectStage)
                        <div class="relative min-w-[142px] shrink-0 sm:min-w-[154px]" data-project-header-dropdown>
                            <button type="button" class="relative flex h-9 w-[142px] items-center justify-between rounded-md px-3 text-xs font-semibold text-white shadow-sm transition duration-200 sm:w-[154px]" data-project-header-trigger style="border: 1px solid {{ $headerStageColor }}; background-color: {{ $headerStageColor }};">
                                <span class="flex min-w-0 items-center gap-1.5">
                                    <span class="shrink-0 uppercase tracking-[0.12em] text-[10px]/none text-white/80">Stage :</span>
                                    <span class="truncate whitespace-nowrap">{{ $headerStageName }}</span>
                                </span>
                                <span>
                                    <svg width="18" height="18" viewBox="0 0 21 21" fill="none" xmlns="http://www.w3.org/2000/svg" class="text-white">
                                        <path d="M5.58203 8.3186L10.582 13.3186L15.582 8.3186" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </span>
                            </button>
                            <div class="absolute right-0 top-14 z-20 hidden w-full overflow-hidden rounded-md bg-white shadow-lg dark:bg-darkblack-500" data-project-header-menu>
                                <ul class="max-h-72 overflow-y-auto">
                                    @if (!$hasStageRoadmap)
                                        <li>
                                            <button type="button" class="flex w-full items-center justify-between px-5 py-2 text-left text-sm font-semibold text-bgray-900 transition hover:bg-bgray-100 dark:text-white hover:dark:bg-darkblack-600" data-project-change-option data-url="{{ $projectStageUpdateUrl }}" data-field="project_stage_id" data-value="" data-item-name="Not Started" data-item-color="#9CA3AF" data-current-value="{{ $project->project_stage_id ?? '' }}" data-modal-title="Change Project Stage" data-modal-description="Add the effective date and an optional remark for this change." data-submit-label="Update Stage" data-min-date="{{ $stageChangeMinDate ?? '' }}" data-min-date-label="{{ $stageChangeMinDateLabel ?? '' }}">
                                                <span @if (blank($project->project_stage_id)) class="text-success-400 dark:text-success-300" @endif>Not Started</span>
                                            </button>
                                        </li>
                                    @endif
                                    @foreach ($projectStages as $stageOption)
                                        <li>
                                            <button type="button" class="flex w-full items-center justify-between px-5 py-2 text-left text-sm font-semibold text-bgray-900 transition hover:bg-bgray-100 dark:text-white hover:dark:bg-darkblack-600" data-project-change-option data-url="{{ $projectStageUpdateUrl }}" data-field="project_stage_id" data-value="{{ $stageOption->id }}" data-item-name="{{ $stageOption->name }}" data-item-color="{{ $stageOption->color ?: '#9CA3AF' }}" data-current-value="{{ $project->project_stage_id ?? '' }}" data-modal-title="Change Project Stage" data-modal-description="{{ $stageOption->requires_remarks ?? false ? 'Add the effective date and a mandatory remark for this change.' : 'Add the effective date and an optional remark for this change.' }}" data-submit-label="Update Stage" data-min-date="{{ $stageChangeMinDate ?? '' }}" data-min-date-label="{{ $stageChangeMinDateLabel ?? '' }}" data-requires-remarks="{{ $stageOption->requires_remarks ?? false ? '1' : '0' }}" data-warning-message="{{ $stageOption->warning_message ?? '' }}">
                                                <span class="flex items-center gap-2 @if ((int) $project->project_stage_id === (int) $stageOption->id) text-success-400 dark:text-success-300 @endif">
                                                    <span class="inline-flex h-3 w-3 rounded-md" style="background-color: {{ $stageOption->color ?: '#9CA3AF' }}"></span>
                                                    <span>{{ $stageOption->name }}</span>
                                                </span>
                                            </button>

                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @else
                        <span class="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-md px-3 text-xs font-semibold text-white" style="border: 1px solid {{ $headerStageColor }}; background-color: {{ $headerStageColor }};">
                            <span class="uppercase tracking-[0.12em] text-[10px]/none text-white/80">Stage :</span>
                            <span>{{ $headerStageName }}</span>
                        </span>
                    @endif
                </div>
            @endif

            @if ($project->is_linear && ($canAddProjectPayment || $canViewProjectPayment))
                <div class="flex items-center gap-2">
                    @if ($canAddProjectPayment || $canViewProjectPayment)
                        <div class="flex flex-col items-start gap-1 sm:items-end">
                            <span class="inline-flex h-9 max-w-[170px] items-center gap-1.5 whitespace-nowrap rounded-md px-3 text-xs font-semibold text-white" style="border: 1px solid {{ $projectPaymentColor }}; background-color: {{ $projectPaymentColor }};" title="{{ $paymentCoverageText }}">
                                <span class="shrink-0 uppercase tracking-[0.12em] text-[10px]/none text-white/80">Payment :</span>
                                <span class="truncate">{{ $paymentSummary['label'] ?? 'Unpaid' }}</span>
                                @if ($canAddProjectPayment && $paymentMetaText)
                                    <span class="hidden truncate text-[10px] font-medium text-white/80 lg:inline">- {{ $paymentMetaText }}</span>
                                @endif
                            </span>
                        </div>
                    @endif
                    @if ($canAddProjectPayment)
                        <button type="button" class="inline-flex h-9 items-center whitespace-nowrap rounded-md border border-bgray-500 bg-bgray-50 px-3 text-xs font-semibold text-bgray-700 transition duration-200 hover:border-success-300 hover:text-success-400 dark:border-darkblack-300 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:border-success-300 dark:hover:text-success-300" data-project-payment-modal-open data-url="{{ $projectPaymentUpdateUrl }}">
                            + Payment Status
                        </button>
                    @endif
                </div>
            @endif

            <div class="relative shrink-0" data-project-header-dropdown data-project-setup-completion>
                <button
                    type="button"
                    class="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-md border px-2.5 text-xs font-semibold shadow-xs transition duration-200 {{ $isSetupComplete ? 'border-success-300 bg-success-50 text-success-600 hover:border-success-400 dark:border-success-500/40 dark:bg-success-900/20 dark:text-success-300' : 'border-bgray-300 bg-bgray-50 text-bgray-700 hover:border-bgray-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-200 dark:hover:border-darkblack-300' }}"
                    data-project-header-trigger
                    title="Project setup completeness, not actual project work progress."
                    aria-label="Project setup completeness, not actual project work progress."
                >
                    <svg class="h-3.5 w-3.5 shrink-0 {{ $isSetupComplete ? 'text-success-500 dark:text-success-300' : 'text-bgray-500 dark:text-bgray-400' }}" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v8a2 2 0 002 2h6a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h0a2 2 0 002-2M9 5a2 2 0 012-2h0a2 2 0 012 2m-6 6l1.5 1.5L13 9.5" />
                    </svg>
                    <span>Setup: {{ $setupCompletion['percentage'] }}%</span>
                    @if ($isSetupComplete)
                        <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-success-400 dark:bg-success-300" aria-hidden="true"></span>
                    @endif
                </button>

                <div class="absolute right-0 top-11 z-30 hidden w-72 overflow-hidden rounded-lg border border-bgray-200 bg-white shadow-lg dark:border-darkblack-400 dark:bg-darkblack-500 sm:w-80" data-project-header-menu>
                    <div class="flex items-center justify-between border-b border-bgray-200 px-3.5 py-2.5 dark:border-darkblack-400">
                        <div>
                            <p class="text-xs font-bold text-bgray-900 dark:text-white">Project Setup</p>
                            <p class="text-[11px] font-medium text-bgray-600 dark:text-bgray-300">
                                {{ $setupCompletion['completed_count'] }} of {{ $setupCompletion['total_count'] }} configured
                            </p>
                        </div>
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold {{ $isSetupComplete ? 'bg-success-50 text-success-600 dark:bg-success-900/30 dark:text-success-300' : 'bg-bgray-100 text-bgray-700 dark:bg-darkblack-600 dark:text-bgray-200' }}">
                            {{ $setupCompletion['percentage'] }}%
                        </span>
                    </div>

                    <div class="max-h-72 space-y-3 overflow-y-auto p-3.5">
                        @if (!empty($setupCompletion['missing_parameters']))
                            <div>
                                <p class="mb-1.5 text-[10px] font-bold uppercase tracking-[0.1em] text-bgray-500 dark:text-bgray-400">
                                    Missing ({{ $setupCompletion['missing_count'] }})
                                </p>
                                <ul class="space-y-1">
                                    @foreach ($setupCompletion['missing_parameters'] as $parameter)
                                        <li class="flex items-center gap-2 text-xs text-bgray-700 dark:text-bgray-200">
                                            <svg class="h-3.5 w-3.5 shrink-0 text-warning-400 dark:text-warning-300" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true">
                                                <circle cx="10" cy="10" r="7" stroke-width="1.8" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10 6.75v3.5m0 2.5h.01" />
                                            </svg>
                                            <span>{{ $parameter['label'] }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if (!empty($setupCompletion['completed_parameters']))
                            <div>
                                <p class="mb-1.5 text-[10px] font-bold uppercase tracking-[0.1em] text-bgray-500 dark:text-bgray-400">
                                    Configured ({{ $setupCompletion['completed_count'] }})
                                </p>
                                <ul class="space-y-1">
                                    @foreach ($setupCompletion['completed_parameters'] as $parameter)
                                        <li class="flex items-center gap-2 text-xs text-bgray-700 dark:text-bgray-200">
                                            <svg class="h-3.5 w-3.5 shrink-0 text-success-400 dark:text-success-300" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10.5l3 3 7-7" />
                                            </svg>
                                            <span>{{ $parameter['label'] }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2">
                @if ($canEditProject)
                    <x-edit-button class="project-edit-btn" data-project="{{ json_encode($project) }}" title="Edit project" />
                @endif

                <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-bgray-500 bg-bgray-50 text-bgray-600 transition duration-200 hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:border-success-300 dark:hover:text-success-300" data-project-header-collapse-toggle aria-expanded="{{ $isExpanded ? 'true' : 'false' }}" aria-label="{{ $isExpanded ? 'Collapse project header details' : 'Expand project header details' }}">
                    <svg class="h-4 w-4 transition duration-200 {{ $isExpanded ? 'rotate-180' : '' }}" data-project-header-collapse-icon style="{{ $isExpanded ? 'transform: rotate(180deg);' : '' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <div class="mt-5 {{ $isExpanded ? '' : 'hidden' }} space-y-4 border-t border-bgray-200 pt-4 dark:border-darkblack-400" data-project-header-expandable>
        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-start">
            <div class="p-2">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-bgray-700 dark:text-bgray-300">Customer</p>
                        <div class="mt-1 flex min-w-0 items-center gap-1 text-md font-medium text-bgray-900 dark:text-white">
                            @if ($project->customer)
                                <x-profile-grade-badge :grade="$project->customer->profileGrade" size="sm" />
                            @endif
                            @if ($project->customer && !$project->customer->trashed())
                                <a href="{{ route('customers.show', $project->customer) }}" class="truncate transition hover:text-success-400">
                                    {{ $project->customer->name }}
                                </a>
                            @else
                                <span class="truncate">{{ $project->customer->name ?? '--' }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-bgray-700 dark:text-bgray-300">Sales Person</p>
                        <p class="mt-1 truncate text-md font-medium text-bgray-900 dark:text-white">{{ $project->salesPerson->name ?? '--' }}</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-bgray-700 dark:text-bgray-300">Project Flow</p>
                        <div class="mt-1 flex items-center gap-2 text-md font-medium text-bgray-900 dark:text-white">
                            <x-project-flow-icon :flow="$project->project_flow" size="sm" />
                            <span>{{ strtoupper($project->project_flow ?? '--') }}</span>
                        </div>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-bgray-700 dark:text-bgray-300">Start Date</p>
                        <p class="mt-1 text-md font-medium text-bgray-900 dark:text-white">{{ optional($displayStartDate)->format($globalDateFormat) ?? '--' }}</p>
                    </div>
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-bgray-700 dark:text-bgray-300">End Date</p>
                        <p class="mt-1 text-md font-medium text-bgray-900 dark:text-white">{{ optional($displayEndDate)->format($globalDateFormat) ?? '--' }}</p>
                    </div>
                    @if ($canCustomerEndDate)
                        <div class="min-w-0">
                            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-bgray-700 dark:text-bgray-300">Customer End Date</p>
                            <p class="mt-1 text-md font-medium text-bgray-900 dark:text-white">{{ optional($displayCustomerEndDate)->format($globalDateFormat) ?? '--' }}</p>
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex justify-end px-1 py-1">
                <div class="text-right">
                    @php
                        $creatorDisplayName = $projectCreatorName ?? ($project->addedBy->name ?? '--');
                    @endphp
                    <div class="flex items-center justify-end gap-1">
                        <x-user-avatar :user="$project->addedBy" :name="$creatorDisplayName" size="sm" />
                        <p class="text-sm font-semibold text-bgray-900 dark:text-white">
                            {{ $creatorDisplayName }}
                        </p>
                    </div>
                    <p class="mt-1 text-xs text-bgray-700 dark:text-bgray-300">
                        @appDateTime($project->created_at)
                    </p>
                </div>
            </div>
        </div>

        <div class="grid gap-4 {{ $canCustomerEndDate ? 'xl:grid-cols-2' : '' }}">
            <div class="p-2">
                <div title="{{ $projectTimeline['tooltip'] ?? '' }}" tabindex="0" class="focus:outline-none">
                    <div class="mb-2 flex items-center justify-between gap-3">
                        <p class="shrink-0 text-sm font-semibold text-bgray-900 dark:text-white">Project Timeline</p>
                        <span class="truncate text-right text-sm font-bold {{ $projectTimeline['text_class'] }}">
                            {{ $projectTimeline['display_text'] ?? $projectTimeline['percentage'] . '%' }}
                        </span>
                    </div>

                    <div>
                        <div class="h-2.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-darkblack-500">
                            <div class="h-full rounded-full transition-all duration-300 {{ $projectTimeline['bar_class'] }}" style="width: {{ $projectTimeline['percentage'] }}%;"></div>
                        </div>

                        <div class="mt-2 flex items-center justify-between gap-2 text-[11px] font-medium text-bgray-700 dark:text-bgray-300">
                            <span>{{ $projectTimeline['start_label'] }}</span>
                            @if (!empty($projectTimeline['is_completed']) && !empty($projectTimeline['completion_label']))
                                <span class="text-sm sm:text-base font-bold text-success-400 dark:text-success-300">
                                    {{ $projectTimeline['completion_status_name'] ?? ($project->projectStatus->name ?? 'Completed') }} · {{ $projectTimeline['completion_label'] }}
                                </span>
                            @endif
                            <span>{{ $projectTimeline['end_label'] }}</span>
                        </div>
                    </div>
                </div>
            </div>

            @if ($canCustomerEndDate)
                <div class="p-2">
                    <div title="{{ $customerTimeline['tooltip'] ?? '' }}" tabindex="0" class="focus:outline-none">
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <p class="shrink-0 text-sm font-semibold text-bgray-900 dark:text-white">Customer Timeline</p>
                            <span class="truncate text-right text-sm font-bold {{ $customerTimeline['text_class'] }}">
                                {{ $customerTimeline['display_text'] ?? $customerTimeline['percentage'] . '%' }}
                            </span>
                        </div>

                        <div>
                            <div class="h-2.5 w-full overflow-hidden rounded-full bg-gray-200 dark:bg-darkblack-500">
                                <div class="h-full rounded-full transition-all duration-300 {{ $customerTimeline['bar_class'] }}" style="width: {{ $customerTimeline['percentage'] }}%;"></div>
                            </div>

                            <div class="mt-2 flex items-center justify-between gap-2 text-[11px] font-medium text-bgray-700 dark:text-bgray-300">
                                <span>{{ $customerTimeline['start_label'] }}</span>
                                @if (!empty($customerTimeline['is_completed']) && !empty($customerTimeline['completion_label']))
                                    <span class="text-sm sm:text-base font-bold text-success-400 dark:text-success-300">
                                        {{ $customerTimeline['completion_status_name'] ?? ($project->projectStatus->name ?? 'Completed') }} · {{ $customerTimeline['completion_label'] }}
                                    </span>
                                @endif
                                <span>{{ $customerTimeline['end_label'] }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
