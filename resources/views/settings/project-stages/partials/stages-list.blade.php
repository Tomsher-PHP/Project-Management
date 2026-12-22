<!-- Left Section: Project Stages -->
<div class="xl:col-span-5 flex flex-col space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-bgray-200 pb-3 dark:border-darkblack-400">
        <div>
            <h3 class="text-base font-bold text-bgray-900 dark:text-white">Project Stages</h3>
            <p class="text-xs text-bgray-600 dark:text-bgray-300">
                Drag active stages into the selected template on the right.
            </p>
        </div>
        <span class="rounded-full bg-bgray-100 px-2.5 py-1 text-xs font-semibold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-200">
            {{ $projectStages->total() }} {{ \Illuminate\Support\Str::plural('stage', $projectStages->total()) }}
        </span>
    </div>

    <div class="space-y-2.5" data-stage-library-list>
        @forelse ($projectStages as $projectStage)
            <article class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-bgray-200 bg-white p-3.5 shadow-xs transition duration-200 dark:border-darkblack-400 dark:bg-darkblack-600 {{ $projectStage->is_active && $canEditStageSettings ? 'cursor-grab hover:border-success-300 hover:shadow-sm' : '' }}" draggable="{{ $projectStage->is_active && $canEditStageSettings ? 'true' : 'false' }}" data-stage-library-item data-stage-id="{{ $projectStage->id }}" data-stage-name="{{ $projectStage->name }}" data-stage-code="{{ $projectStage->code ?: '--' }}" data-stage-color="{{ $projectStage->color ?: '#9CA3AF' }}" data-stage-active="{{ $projectStage->is_active ? '1' : '0' }}">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    @if ($projectStage->is_active && $canEditStageSettings)
                        <span class="shrink-0 text-bgray-900 dark:text-bgray-300" title="Drag stage to template">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 6h.01M8 12h.01M8 18h.01M16 6h.01M16 12h.01M16 18h.01" />
                            </svg>
                        </span>
                    @else
                        <span class="inline-block h-4 w-4 shrink-0"></span>
                    @endif

                    <span class="inline-flex h-3.5 w-3.5 shrink-0 rounded-full border border-bgray-200 dark:border-darkblack-400" style="background-color: {{ $projectStage->color ?: '#E5E7EB' }}"></span>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="truncate text-sm font-semibold text-bgray-900 dark:text-white">
                                {{ $projectStage->name }}
                            </p>
                            @if ($projectStage->is_system)
                                <span class="inline-flex rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-[0.08em] text-warning-600 dark:bg-warning-900/30 dark:text-warning-200">
                                    System
                                </span>
                            @endif
                            @if ($projectStage->is_default)
                                <span class="inline-flex rounded-full bg-success-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-[0.08em] text-success-400 dark:bg-darkblack-500 dark:text-success-300">
                                    Default
                                </span>
                            @endif
                        </div>
                        <div class="mt-0.5 flex flex-wrap items-center gap-3 text-xs text-bgray-600 dark:text-bgray-300">
                            <span>Code: {{ $projectStage->code ?: '--' }}</span>
                            <span>Order: {{ $projectStage->sort_order }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-3">
                    <x-status-toggle :model="$projectStage" route="settings.project_stage.toggleStatus" entity="project_stage" permission="project_settings.edit" />

                    <div class="flex items-center space-x-1.5">
                        @can('project_settings.edit')
                            <x-edit-button action="javascript:void(0)" class="edit-record" data-modal="multi-step-modal" data-url="{{ route('settings.project-stages.update', $projectStage->id) }}" data-name="{{ $projectStage->name }}" data-color="{{ $projectStage->color }}" data-is_default="{{ (int) $projectStage->is_default }}" data-sort_order="{{ $projectStage->sort_order }}" data-method="PUT" data-module="Project Stage" title="Edit Project Stage" />
                        @endcan
                        @can('project_settings.delete')
                            @if (!$projectStage->is_system)
                                <x-delete-form :action="route('settings.project-stages.destroy', $projectStage->id)" />
                            @endif
                        @endcan
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-lg border border-dashed border-bgray-300 px-4 py-8 text-center text-sm text-bgray-600 dark:border-darkblack-400 dark:text-bgray-300">
                No project stages found.
            </div>
        @endforelse
    </div>

    <x-pagination :paginator="$projectStages" :per-page="$perPage" />
</div>
