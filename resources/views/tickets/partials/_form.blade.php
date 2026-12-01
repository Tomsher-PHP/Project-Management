<div class="overflow-hidden rounded-[8px] border border-bgray-200 bg-white shadow-2xl dark:border-darkblack-400 dark:bg-darkblack-600">
    <form data-ticket-form method="POST" enctype="multipart/form-data" novalidate>
        @csrf

        <div class="flex items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
            <div>
                <h2 id="ticket-modal-title" class="text-xl font-bold text-bgray-900 dark:text-white" data-ticket-modal-title>Create Ticket</h2>
                <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300" data-ticket-modal-subtitle>Create a support ticket on behalf of a project customer.</p>
            </div>
            <button type="button" data-ticket-modal-close class="rounded-md p-2 text-bgray-600 hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400" aria-label="Close modal">✕</button>
        </div>

        <div class="max-h-[72vh] space-y-6 overflow-y-auto px-6 py-5">
            <div class="hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-300" data-ticket-form-alert></div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <div data-ticket-project-create-group>
                    <label for="ticket_project_id" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Project <span class="text-red-500">*</span>
                    </label>
                    <select id="ticket_project_id" name="project_id" class="tom-select-lazy w-full" data-route="{{ route('tickets.projects.search') }}" data-sort="0" data-placeholder="Search project..." data-ticket-project-select>
                        <option value="">Select project</option>
                    </select>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-error-for="project_id"></span>
                </div>

                <div class="hidden" data-ticket-project-readonly-group>
                    <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">Project</label>
                    <div class="rounded-lg border border-bgray-200 bg-bgray-50 px-4 py-2.5 text-sm text-bgray-800 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" data-ticket-project-readonly>—</div>
                </div>

                <div>
                    <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">Customer</label>
                    <div class="rounded-lg border border-bgray-200 bg-bgray-50 px-4 py-2.5 text-sm text-bgray-800 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" data-ticket-customer-display>
                        Select a project to derive customer
                    </div>
                </div>

                <div>
                    <label for="ticket_category_id" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">Category</label>
                    <select id="ticket_category_id" name="category_id" class="tom-select w-full" data-sort="0" data-ticket-category-select>
                        <option value="">Select category</option>
                    </select>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-error-for="category_id"></span>
                </div>

                <div>
                    <label for="ticket_priority" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">Priority</label>
                    <select id="ticket_priority" name="priority" class="tom-select-no-search w-full" data-sort="0" data-ticket-priority-select>
                    </select>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-error-for="priority"></span>
                </div>

                <div class="md:col-span-2">
                    <label for="ticket_subject" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Subject <span class="text-red-500">*</span>
                    </label>
                    <input id="ticket_subject" name="subject" type="text" maxlength="255" data-ticket-subject-input class="w-full rounded-lg border border-bgray-300 bg-white px-4 py-2.5 text-sm text-bgray-900 outline-none focus:border-success-300 focus:ring-1 focus:ring-success-300 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" required />
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-error-for="subject"></span>
                </div>

                <div class="md:col-span-2 custom-quill-wrapper" data-ticket-description-create-group>
                    <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Description <span class="text-red-500">*</span>
                    </label>
                    <div class="!h-[160px] rounded-lg bg-white text-bgray-900 dark:bg-darkblack-500 dark:text-white" data-ticket-description-editor></div>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-error-for="description"></span>
                </div>

                <div class="md:col-span-2 hidden" data-ticket-description-readonly-group>
                    <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">Description</label>
                    <div class="max-h-[220px] overflow-y-auto rounded-lg border border-bgray-200 bg-bgray-50 p-4 dark:border-darkblack-400 dark:bg-darkblack-500">
                        <div class="ql-editor !p-0 text-sm text-bgray-800 dark:text-bgray-300" style="white-space: normal;" data-ticket-description-readonly></div>
                    </div>
                </div>

                <div class="md:col-span-2" data-ticket-attachments-create-group>
                    <label for="ticket_attachments" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Attachments
                    </label>
                    <input id="ticket_attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt" data-ticket-attachments-input class="block w-full rounded-lg border border-bgray-300 bg-white px-4 py-3 text-sm text-bgray-800 file:mr-4 file:rounded-md file:border-0 file:bg-success-50 file:px-4 file:py-2 file:font-medium file:text-success-400 hover:file:bg-success-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" />
                    <p class="mt-2 text-xs text-bgray-600 dark:text-bgray-300">
                        Up to 5 files. Allowed: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt. Max 10 MB each.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2" data-ticket-selected-files></div>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-error-for="attachments"></span>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-error-for="attachments.0"></span>
                </div>

                <div class="md:col-span-2 hidden" data-ticket-attachments-readonly-group>
                    <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">Initial Attachments</label>
                    <div class="flex flex-wrap gap-2" data-ticket-existing-attachments></div>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-bgray-200 px-6 py-4 dark:border-darkblack-400">
            <button type="button" data-ticket-modal-close class="rounded-lg border border-bgray-300 px-4 py-2 text-sm font-semibold text-bgray-800 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:text-bgray-300 dark:hover:bg-darkblack-500">
                Cancel
            </button>
            <button type="submit" data-ticket-submit class="rounded-lg bg-success-300 px-5 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
                <span data-ticket-submit-label>Create Ticket</span>
            </button>
        </div>
    </form>
</div>
