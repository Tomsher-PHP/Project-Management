<!-- Right Section: Stage Templates -->
<div class="xl:col-span-5 rounded-xl border border-bgray-200 bg-bgray-50/60 p-4 dark:border-darkblack-400 dark:bg-darkblack-500/40" data-stage-template-panel>
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-bgray-200 pb-3 dark:border-darkblack-400">
        <div>
            <h3 class="text-base font-bold text-bgray-900 dark:text-white">Stage Templates</h3>
            <p class="text-xs text-bgray-600 dark:text-bgray-300">
                Configure reusable stage sequences for projects.
            </p>
        </div>

        @if ($canCreateStageSettings)
            <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-success-300 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-success-400" data-stage-template-create>
                <span>+ New Template</span>
            </button>
        @endif
    </div>

    <!-- Template Selector & Actions -->
    <div class="mt-4 space-y-3">
        <div class="flex flex-wrap items-center gap-2">
            <div class="min-w-[200px] flex-1">
                <select class="w-full rounded-lg border border-bgray-300 bg-white px-3 py-2 text-sm font-medium text-bgray-900 focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-white" data-stage-template-select aria-label="Select Stage Template">
                    @forelse ($stageTemplates as $template)
                        <option value="{{ $template->id }}" @selected($selectedTemplate && $selectedTemplate->id === $template->id)>
                            {{ $template->name }}{{ $template->is_default ? ' (Default)' : '' }}{{ !$template->is_active ? ' (Inactive)' : '' }}
                        </option>
                    @empty
                        <option value="">No templates created yet</option>
                    @endforelse
                </select>
            </div>

            <div class="flex items-center gap-1.5" data-stage-template-actions>
                @if ($canEditStageSettings)
                    <button type="button" class="rounded-lg border border-bgray-300 bg-white px-2.5 py-2 text-xs font-semibold text-bgray-700 transition hover:bg-bgray-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200 dark:hover:bg-darkblack-500" data-stage-template-toggle-status title="Toggle Active Status">
                        Active
                    </button>
                    <button type="button" class="rounded-lg border border-bgray-300 bg-white px-2.5 py-2 text-xs font-semibold text-bgray-700 transition hover:bg-bgray-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-200 dark:hover:bg-darkblack-500" data-stage-template-edit title="Edit Template Details">
                        Edit
                    </button>
                @endif
                @if ($canDeleteStageSettings)
                    <button type="button" class="rounded-lg border border-error-200 bg-white px-2.5 py-2 text-xs font-semibold text-error-300 transition hover:bg-error-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-darkblack-400 dark:bg-darkblack-600 dark:hover:bg-darkblack-500" data-stage-template-delete title="Delete Template">
                        Delete
                    </button>
                @endif
            </div>
        </div>

        <!-- Selected Template Meta -->
        <div class="rounded-lg border border-bgray-200 bg-white p-3 dark:border-darkblack-400 dark:bg-darkblack-600" data-stage-template-meta>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-semibold text-bgray-900 dark:text-white" data-stage-template-title>
                        {{ $selectedTemplate?->name ?? 'No Template Selected' }}
                    </span>
                    <span class="hidden rounded-full bg-success-50 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-success-400 dark:bg-darkblack-500" data-stage-template-default-badge>
                        Default
                    </span>
                    <span class="hidden rounded-full bg-bgray-100 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300" data-stage-template-inactive-badge>
                        Inactive
                    </span>
                </div>
                <span class="hidden rounded-full bg-warning-100 px-2 py-0.5 text-[10px] font-semibold text-warning-600 dark:bg-warning-900/30 dark:text-warning-200" data-stage-template-dirty-badge>
                    Unsaved changes
                </span>
            </div>
            <p class="mt-1 text-xs text-bgray-600 dark:text-bgray-300" data-stage-template-description>
                {{ $selectedTemplate?->description ?: 'Select or create a template to manage its stage order.' }}
            </p>
        </div>
    </div>

    <!-- Template Stages Workspace -->
    <div class="mt-4">
        <div class="mb-2 flex items-center justify-between">
            <span class="text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">
                Template Stages (<span data-template-stage-count>0</span>)
            </span>
            <span class="text-[11px] text-bgray-500 dark:text-bgray-300">
                Drag handle to reorder
            </span>
        </div>

        <div class="min-h-[220px] space-y-2 rounded-lg border border-bgray-200 bg-white p-3 dark:border-darkblack-400 dark:bg-darkblack-600" data-template-stage-workspace>
            <div class="rounded-lg border border-dashed border-bgray-300 px-4 py-6 text-center text-xs text-bgray-500 dark:border-darkblack-400 dark:text-bgray-300" data-template-stage-empty>
                Select a template or create one to configure its stages.
            </div>
            <div class="hidden h-16 items-center justify-center rounded-lg border border-dashed border-bgray-300 bg-bgray-50/60 text-xs text-bgray-500 dark:border-darkblack-400 dark:bg-darkblack-500/30 dark:text-bgray-300" data-template-stage-dropzone>
                Drop active stage here
            </div>
        </div>

        @if ($canEditStageSettings)
            <div class="mt-3 flex items-center justify-end gap-2">
                <button type="button" class="inline-flex items-center rounded-lg bg-success-300 px-4 py-2 text-xs font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-50" data-template-stage-save disabled>
                    Save Template
                </button>
            </div>
        @endif
    </div>
</div>
