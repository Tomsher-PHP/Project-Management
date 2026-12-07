<form data-cp-ticket-form method="POST" action="{{ route('customer.tickets.store') }}" novalidate>
    @csrf
    <input type="hidden" name="description" value="" data-cp-ticket-description-input>

    <div class="flex items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
        <div>
            <h2 id="cp-ticket-modal-title" class="text-xl font-bold text-bgray-900 dark:text-white" data-cp-ticket-modal-title>Create Ticket</h2>
        </div>
        <button type="button" data-cp-ticket-modal-close class="rounded-md p-2 text-bgray-800 hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400" aria-label="Close modal">✕</button>
    </div>

    <div class="max-h-[72vh] space-y-2 overflow-y-auto px-6 py-2">
        <div class="hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-300" data-cp-ticket-form-alert></div>

        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
            <div>
                <label for="cp_ticket_project_id" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                    Project <span class="text-red-500" data-cp-ticket-project-required>*</span>
                </label>

                <div data-cp-ticket-project-select-wrap>
                    <select id="cp_ticket_project_id" name="project_id" class="tom-select w-full" data-sort="0" required>
                        <option value="">Select project</option>
                    </select>
                </div>

                <div class="hidden rounded-lg border border-bgray-200 bg-bgray-50 px-4 py-2.5 text-sm font-medium text-bgray-800 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" data-cp-ticket-project-readonly></div>

                <span class="mt-1 hidden text-xs text-red-500 error-text" data-error-for="project_id"></span>
            </div>

            <div>
                <label for="cp_ticket_category_id" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                    Category <span class="text-red-500">*</span>
                </label>
                <select id="cp_ticket_category_id" name="category_id" class="tom-select w-full" data-sort="0" required>
                    <option value="">Select category</option>
                </select>
                <span class="mt-1 hidden text-xs text-red-500 error-text" data-error-for="category_id"></span>
            </div>

            <div>
                <label for="cp_ticket_priority" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                    Priority <span class="text-red-500">*</span>
                </label>
                <select id="cp_ticket_priority" name="priority" class="tom-select-no-search w-full" data-sort="0" required>
                </select>
                <span class="mt-1 hidden text-xs text-red-500 error-text" data-error-for="priority"></span>
            </div>

            <div class="md:col-span-2">
                <label for="cp_ticket_subject" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                    Subject <span class="text-red-500">*</span>
                </label>
                <input id="cp_ticket_subject" name="subject" type="text" maxlength="255" class="w-full rounded-lg border border-bgray-300 bg-white px-4 py-2.5 text-sm text-bgray-900 outline-none focus:border-success-300 focus:ring-1 focus:ring-success-300 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" required>
                <span class="mt-1 hidden text-xs text-red-500 error-text" data-error-for="subject"></span>
            </div>

            <div class="md:col-span-2 custom-quill-wrapper">
                <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                    Description <span class="text-red-500">*</span>
                </label>
                <div class="!h-[160px] rounded-lg bg-white text-bgray-900 dark:bg-darkblack-500 dark:text-white" data-cp-ticket-editor></div>
                <span class="mt-1 hidden text-xs text-red-500 error-text" data-error-for="description"></span>
            </div>

            <div class="md:col-span-2">
                <label for="cp_ticket_attachments" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                    Attachments
                </label>
                <input id="cp_ticket_attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt" data-cp-ticket-attachments-input class="block w-full rounded-lg border border-bgray-300 bg-white px-4 py-3 text-sm text-bgray-800 file:mr-4 file:rounded-md file:border-0 file:bg-success-50 file:px-4 file:py-2 file:font-medium file:text-success-400 hover:file:bg-success-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" />
                <p class="mt-2 text-xs text-bgray-600 dark:text-bgray-300">
                    Up to 5 files. Allowed: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt. Max 10 MB each.
                </p>
                <div class="mt-3 flex flex-wrap gap-2" data-cp-ticket-selected-files></div>
                <span class="mt-1 hidden text-xs text-red-500 error-text" data-error-for="attachments"></span>
                <span class="mt-1 hidden text-xs text-red-500 error-text" data-error-for="attachments.0"></span>

                <div class="mt-4 hidden border-t border-bgray-200 pt-3 dark:border-darkblack-400" data-cp-ticket-existing-attachments-wrap>
                    <p class="mb-2 text-xs font-semibold text-bgray-800 dark:text-bgray-300">Existing Attachments</p>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2" data-cp-ticket-existing-attachments></div>
                </div>
            </div>
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-bgray-200 px-6 py-4 dark:border-darkblack-400">
        <button type="button" data-cp-ticket-modal-close class="rounded-lg border border-bgray-300 px-4 py-2 text-sm font-semibold text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300">Cancel</button>
        <button type="submit" data-cp-ticket-submit class="rounded-lg bg-success-300 px-5 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
            <span data-cp-ticket-submit-label>Create Ticket</span>
        </button>
    </div>
</form>
