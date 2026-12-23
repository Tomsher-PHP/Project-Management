@php
    $roadmapProgress = $roadmapProgress ?? ['has_roadmap' => false, 'summary' => [], 'stages' => []];
    $hasRoadmap = (bool) ($roadmapProgress['has_roadmap'] ?? false);
    $summary = $roadmapProgress['summary'] ?? [];
    $stages = $roadmapProgress['stages'] ?? [];
    $roadmapTransitions = $roadmapTransitions ?? [];
    $canChangeProjectStage = $canChangeProjectStage ?? false;
    $projectStageUpdateUrl = $projectStageUpdateUrl ?? route('projects.updateProjectStage', $project);
    $nonSkippedTotal = max(0, (int) ($summary['total_stages'] ?? 0) - (int) ($summary['skipped_count'] ?? 0));
@endphp

@if ($hasRoadmap && !empty($stages))
    <section class="overflow-hidden rounded-[10px] border border-bgray-200 bg-white shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600" data-project-overview-roadmap>
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-bgray-200 bg-bgray-50/70 px-5 py-3 dark:border-darkblack-400 dark:bg-darkblack-500/60">
            <div class="flex flex-wrap items-center gap-2.5">
                <h4 class="text-base font-bold text-bgray-900 dark:text-white">Project Roadmap</h4>
                @if (!empty($summary['template_name']))
                    <span class="inline-flex items-center rounded-full bg-bgray-100 px-2.5 py-0.5 text-xs font-semibold text-bgray-700 dark:bg-darkblack-600 dark:text-bgray-200">
                        {{ $summary['template_name'] }}
                    </span>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full bg-bgray-100 px-2.5 py-1 text-xs font-medium text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-50">
                    {{ $summary['completed_count'] ?? 0 }}/{{ $nonSkippedTotal }} Completed
                </span>

                @if (($summary['skipped_count'] ?? 0) > 0)
                    <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700 dark:bg-amber-900/20 dark:text-amber-300">
                        {{ $summary['skipped_count'] }} Skipped
                    </span>
                @endif

                <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700 dark:bg-blue-900/20 dark:text-blue-300">
                    {{ $summary['completion_percentage'] ?? 0 }}%
                </span>

                <button
                    type="button"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md border border-bgray-200 bg-white text-bgray-700 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200 dark:hover:bg-darkblack-500"
                    data-project-roadmap-toggle
                    aria-expanded="true"
                    title="Collapse or expand roadmap"
                    aria-label="Collapse or expand roadmap"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform duration-200" data-project-roadmap-toggle-icon fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
            </div>
        </div>

        <!-- Body -->
        <div class="px-5 py-4" data-project-roadmap-body>
            <div class="custom-scroll flex items-start justify-between gap-1 overflow-x-auto py-2" data-project-roadmap-scroll>
                @foreach ($stages as $index => $stage)
                    @php
                        $status = $stage['status'] ?? 'upcoming';
                        $isCurrent = (bool) ($stage['is_current'] ?? false);
                        $isLast = $loop->last;
                        $stageId = (int) $stage['project_stage_id'];
                        $transition = $roadmapTransitions[$stageId] ?? null;
                        $isClickable = $canChangeProjectStage && !$isCurrent && $transition !== null;

                        $lineClass = match ($status) {
                            'completed' => 'bg-green-500 dark:bg-green-500',
                            'skipped' => 'bg-amber-400 dark:bg-amber-500',
                            default => 'bg-bgray-200 dark:bg-darkblack-400',
                        };

                        $circleClass = match ($status) {
                            'completed' => 'bg-green-500 text-white shadow-sm ring-2 ring-green-200 dark:bg-green-500 dark:ring-green-900/40',
                            'current' => 'border-2 border-blue-500 bg-white text-blue-600 ring-4 ring-blue-100 font-extrabold dark:bg-darkblack-600 dark:text-blue-400 dark:ring-blue-900/30',
                            'skipped' => 'border-2 border-amber-400 bg-amber-50 text-amber-700 dark:border-amber-500 dark:bg-amber-900/20 dark:text-amber-300',
                            default => 'border border-bgray-300 bg-bgray-100 text-bgray-500 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300',
                        };

                        $titleClass = match ($status) {
                            'completed' => 'text-bgray-900 dark:text-white',
                            'current' => 'text-blue-600 dark:text-blue-400 font-extrabold',
                            'skipped' => 'text-amber-700 dark:text-amber-300',
                            default => 'text-bgray-600 dark:text-bgray-300',
                        };
                    @endphp

                    <div
                        class="relative flex flex-1 flex-col items-center {{ !$isLast ? 'min-w-[130px] sm:min-w-[150px]' : 'min-w-[110px]' }}"
                        data-project-roadmap-stage
                        data-stage-status="{{ $status }}"
                        data-is-current="{{ $isCurrent ? '1' : '0' }}"
                    >
                        @if (!$isLast)
                            <div class="absolute top-4 left-[50%] z-0 h-0.5 w-full transition-colors duration-200 {{ $lineClass }}"></div>
                        @endif

                        @if ($isClickable)
                            <button
                                type="button"
                                class="group relative z-10 flex cursor-pointer flex-col items-center transition-transform duration-150 hover:scale-105 focus:outline-none"
                                data-project-change-option
                                data-url="{{ $projectStageUpdateUrl }}"
                                data-field="project_stage_id"
                                data-value="{{ $stageId }}"
                                data-item-name="{{ $stage['stage_name'] }}"
                                data-item-color="{{ $stage['stage_color'] ?: '#9CA3AF' }}"
                                data-current-value="{{ $project->project_stage_id ?? '' }}"
                                data-modal-title="Change Project Stage"
                                data-modal-description="{{ ($transition['requires_remarks'] ?? false) ? 'Add the effective date and a mandatory remark for this change.' : 'Add the effective date and an optional remark for this change.' }}"
                                data-submit-label="Update Stage"
                                data-min-date="{{ $stageChangeMinDate ?? '' }}"
                                data-min-date-label="{{ $stageChangeMinDateLabel ?? '' }}"
                                data-requires-remarks="{{ ($transition['requires_remarks'] ?? false) ? '1' : '0' }}"
                                data-warning-message="{{ $transition['warning_message'] ?? '' }}"
                                title="Change stage to {{ $stage['stage_name'] }}"
                            >
                                <div class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold transition-all duration-200 group-hover:ring-2 group-hover:ring-blue-300 {{ $circleClass }}">
                                    @if ($status === 'completed')
                                        <svg class="h-4 w-4 stroke-[3]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                        </svg>
                                    @else
                                        {{ $stage['sort_order'] }}
                                    @endif
                                </div>

                                <div class="mt-2.5 w-full px-1 text-center">
                                    <p class="text-xs font-bold leading-tight group-hover:text-blue-600 dark:group-hover:text-blue-400 {{ $titleClass }}">
                                        {{ $stage['stage_name'] }}
                                    </p>
                                    @if (in_array($status, ['completed', 'current'], true) && !empty($stage['latest_entry_at']))
                                        <p class="mt-0.5 text-[10px] font-medium text-bgray-600 dark:text-bgray-300">
                                            @appDate($stage['latest_entry_at'])
                                        </p>
                                    @endif
                                </div>
                            </button>
                        @else
                            <div class="relative z-10 flex flex-col items-center">
                                <div class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold transition-all duration-200 {{ $circleClass }}">
                                    @if ($status === 'completed')
                                        <svg class="h-4 w-4 stroke-[3]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                        </svg>
                                    @else
                                        {{ $stage['sort_order'] }}
                                    @endif

                                    @if ($status === 'current')
                                        <span class="absolute -top-1 -right-1 flex h-2.5 w-2.5">
                                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-75"></span>
                                            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-blue-500"></span>
                                        </span>
                                    @endif
                                </div>

                                <div class="mt-2.5 w-full px-1 text-center">
                                    <p class="text-xs font-bold leading-tight {{ $titleClass }}">
                                        {{ $stage['stage_name'] }}
                                    </p>
                                    @if (in_array($status, ['completed', 'current'], true) && !empty($stage['latest_entry_at']))
                                        <p class="mt-0.5 text-[10px] font-medium text-bgray-600 dark:text-bgray-300">
                                            @appDate($stage['latest_entry_at'])
                                        </p>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <!-- Compact Status Legend -->
            <div class="mt-3 flex flex-wrap items-center justify-end gap-4 border-t border-bgray-100 pt-2.5 text-[11px] font-medium text-bgray-600 dark:border-darkblack-400 dark:text-bgray-300">
                <span class="inline-flex items-center gap-1.5">
                    <span class="inline-block h-2.5 w-2.5 rounded-full bg-green-500"></span>
                    Completed
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="inline-block h-2.5 w-2.5 rounded-full bg-blue-500"></span>
                    Current
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="inline-block h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                    Skipped
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="inline-block h-2.5 w-2.5 rounded-full bg-bgray-300 dark:bg-darkblack-400"></span>
                    Upcoming
                </span>
            </div>
        </div>
    </section>
@endif
