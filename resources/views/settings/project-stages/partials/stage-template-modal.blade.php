<!-- Stage Template Create/Edit Modal -->
<div id="stage-template-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
    <div class="w-full max-w-lg rounded-xl bg-white p-6 shadow-xl dark:bg-darkblack-600">
        <div class="mb-4 flex items-center justify-between border-b border-bgray-200 pb-3 dark:border-darkblack-400">
            <h3 class="text-lg font-bold text-bgray-900 dark:text-white" data-stage-template-modal-title>Create Stage Template</h3>
            <button type="button" class="text-bgray-500 hover:text-bgray-900 dark:text-bgray-300 dark:hover:text-white" data-stage-template-modal-close aria-label="Close modal">
                ✕
            </button>
        </div>

        <form data-stage-template-form class="space-y-4">
            <div>
                <label for="stage_template_name" class="mb-1.5 block text-sm font-medium text-bgray-700 dark:text-bgray-50">Template Name <x-red-star /></label>
                <input type="text" id="stage_template_name" name="name" maxlength="150" class="w-full rounded-lg border border-bgray-300 p-2 text-sm focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" required>
                <p class="mt-1 hidden text-xs text-error-300" data-stage-template-error="name"></p>
            </div>

            <div>
                <label for="stage_template_description" class="mb-1.5 block text-sm font-medium text-bgray-700 dark:text-bgray-50">Description</label>
                <textarea id="stage_template_description" name="description" rows="2" class="w-full rounded-lg border border-bgray-300 p-2 text-sm focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"></textarea>
                <p class="mt-1 hidden text-xs text-error-300" data-stage-template-error="description"></p>
            </div>

            <div class="flex flex-wrap items-center gap-6">
                <label for="stage_template_is_active" class="flex cursor-pointer items-center gap-2">
                    <input type="checkbox" id="stage_template_is_active" name="is_active" value="1" checked class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500">
                    <span class="text-sm font-medium text-bgray-700 dark:text-bgray-50">Is Active</span>
                </label>

                <label for="stage_template_is_default" class="flex cursor-pointer items-center gap-2">
                    <input type="checkbox" id="stage_template_is_default" name="is_default" value="1" class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500">
                    <span class="text-sm font-medium text-bgray-700 dark:text-bgray-50">Set as Default Template</span>
                </label>
            </div>
            <p class="hidden text-xs text-error-300" data-stage-template-error="is_default"></p>

            <div data-stage-template-initial-stages-wrapper>
                <label class="mb-1.5 block text-sm font-medium text-bgray-700 dark:text-bgray-50">
                    Initial Stages <x-red-star />
                </label>
                <div class="max-h-48 space-y-1.5 overflow-y-auto rounded-lg border border-bgray-200 p-2.5 dark:border-darkblack-400">
                    @forelse ($activeMasterStages as $masterStage)
                        <label class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 hover:bg-bgray-50 dark:hover:bg-darkblack-500">
                            <input type="checkbox" name="stage_ids[]" value="{{ $masterStage->id }}" @checked($masterStage->is_default) class="h-4 w-4 rounded border-bgray-400 text-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500">
                            <span class="inline-flex h-2.5 w-2.5 rounded-full" style="background-color: {{ $masterStage->color ?: '#9CA3AF' }}"></span>
                            <span class="text-sm text-bgray-900 dark:text-white">{{ $masterStage->name }}</span>
                        </label>
                    @empty
                        <p class="text-xs text-bgray-500 dark:text-bgray-300">No active master stages available.</p>
                    @endforelse
                </div>
                <p class="mt-1 hidden text-xs text-error-300" data-stage-template-error="stage_ids"></p>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" class="rounded-lg border border-bgray-300 bg-white px-4 py-2 text-sm font-medium text-bgray-700 hover:bg-bgray-50 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-200" data-stage-template-modal-close>
                    Cancel
                </button>
                <button type="submit" class="rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white hover:bg-success-400" data-stage-template-submit>
                    Create Template
                </button>
            </div>
        </form>
    </div>
</div>
