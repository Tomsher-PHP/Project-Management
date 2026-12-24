<x-form-modal :modalId="'smo-change-status-modal-'.$project->id" module="Change Post Status"
    :formId="'projectSmoChangeStatusForm-'.$project->id" action="" method="PATCH" button="Update Status" maxWidth="max-w-xl">
    <input type="hidden" name="workflow_version">
    <div class="rounded-lg bg-bgray-100 p-3 dark:bg-darkblack-500" style="grid-column:1/-1">
        <p data-status-post-title class="font-semibold text-bgray-900 dark:text-white"></p>
        <p class="mt-1 text-sm">Current status: <strong data-status-current-label></strong></p>
    </div>
    <div style="grid-column:1/-1">
        <label class="mb-2 block text-sm font-medium">New Status <x-red-star/></label>
        <select name="smo_status_id" required class="tom-select-no-search w-full">
            <option value="">Select status</option>
        </select>
    </div>
    <div style="grid-column:1/-1">
        <label class="mb-2 block text-sm font-medium">Remarks <span data-status-required class="hidden text-red-500">*</span></label>
        <textarea name="remarks" maxlength="2000" rows="3" class="w-full rounded-lg border border-bgray-300 p-2 focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"></textarea>
        <p data-status-error role="alert" class="mt-2 hidden whitespace-pre-line text-sm text-red-600"></p>
    </div>
</x-form-modal>
