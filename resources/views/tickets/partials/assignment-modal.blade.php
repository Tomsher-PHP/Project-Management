<div class="fixed inset-0 z-[80] hidden overflow-y-auto" data-ticket-assignment-modal aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="ticket-assignment-modal-title">
    <div class="fixed inset-0 bg-gray-500/70 dark:bg-bgray-900/70" data-ticket-assignment-modal-close></div>

    <div class="relative flex min-h-full items-center justify-center p-4 sm:p-6">
        <div class="relative z-10 hidden w-full max-w-lg rounded-xl bg-white px-8 py-7 text-center shadow-xl dark:bg-darkblack-600" data-ticket-assignment-loading>
            <p class="text-sm font-medium text-bgray-800 dark:text-bgray-300">Loading eligible project members...</p>
        </div>

        <div class="relative z-10 hidden w-full max-w-lg overflow-hidden rounded-[8px] border border-bgray-200 bg-white shadow-2xl dark:border-darkblack-400 dark:bg-darkblack-600" data-ticket-assignment-content>
            <form data-ticket-assignment-form method="POST" novalidate>
                @csrf

                <div class="flex items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                    <div>
                        <h2 id="ticket-assignment-modal-title" class="text-xl font-bold text-bgray-900 dark:text-white">Manage Ticket Assignment</h2>
                        <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">Assign an eligible project member or remove the current assignment.</p>
                    </div>
                    <button type="button" data-ticket-assignment-modal-close class="rounded-md p-2 text-bgray-600 hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400" aria-label="Close modal">✕</button>
                </div>

                <div class="space-y-4 px-6 py-5">
                    <div class="hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-300" data-ticket-assignment-alert></div>

                    <div class="hidden rounded-lg border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800 dark:border-amber-800/50 dark:bg-amber-900/20 dark:text-amber-300" data-ticket-assignment-ineligible-note></div>

                    <div>
                        <label for="ticket_assigned_to" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                            Assigned Employee
                        </label>
                        <select id="ticket_assigned_to" name="assigned_to" class="tom-select w-full" data-sort="0" data-ticket-assignment-select>
                            <option value="">Unassigned</option>
                        </select>
                        <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-assignment-error-for="assigned_to"></span>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                    <button type="button" data-ticket-assignment-modal-close class="rounded-lg border border-bgray-300 px-4 py-2 text-sm font-semibold text-bgray-800 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:text-bgray-300 dark:hover:bg-darkblack-500">
                        Cancel
                    </button>
                    <button type="submit" data-ticket-assignment-submit class="rounded-lg bg-success-300 px-5 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
                        <span data-ticket-assignment-submit-label>Save Assignment</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
