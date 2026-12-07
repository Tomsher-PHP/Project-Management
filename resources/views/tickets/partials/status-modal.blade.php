<div class="fixed inset-0 z-[80] hidden overflow-y-auto" data-ticket-status-modal aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="ticket-status-modal-title">
    <div class="fixed inset-0 bg-gray-500/70 dark:bg-bgray-900/70" data-ticket-status-modal-close></div>

    <div class="relative flex min-h-full items-center justify-center p-4 sm:p-6">
        <div class="relative z-10 hidden w-full max-w-lg rounded-xl bg-white px-8 py-7 text-center shadow-xl dark:bg-darkblack-600" data-ticket-status-loading>
            <p class="text-sm font-medium text-bgray-800 dark:text-bgray-300">Loading available statuses...</p>
        </div>

        <div class="relative z-10 hidden w-full max-w-lg overflow-hidden rounded-[8px] border border-bgray-200 bg-white shadow-2xl dark:border-darkblack-400 dark:bg-darkblack-600" data-ticket-status-content>
            <form data-ticket-status-form method="POST" novalidate>
                @csrf

                <div class="flex items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                    <div>
                        <h2 id="ticket-status-modal-title" class="text-xl font-bold text-bgray-900 dark:text-white">Change Ticket Status</h2>
                        <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">Select a permitted target status for this ticket.</p>
                    </div>
                    <button type="button" data-ticket-status-modal-close class="rounded-md p-2 text-bgray-600 hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400" aria-label="Close modal">✕</button>
                </div>

                <div class="space-y-4 px-6 py-5">
                    <div class="hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-300" data-ticket-status-alert></div>

                    <div>
                        <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">Current Status</label>
                        <div class="rounded-lg border border-bgray-200 bg-bgray-50 px-4 py-2.5 text-sm font-medium text-bgray-800 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" data-ticket-status-current>—</div>
                    </div>

                    <div>
                        <label for="ticket_target_status_id" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                            New Status <span class="text-red-500">*</span>
                        </label>
                        <select id="ticket_target_status_id" name="status_id" class="tom-select w-full" data-sort="0" data-ticket-status-select>
                            <option value="">Select status</option>
                        </select>
                        <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-status-error-for="status_id"></span>
                    </div>

                    <div class="hidden" data-ticket-status-reason-group>
                        <label for="ticket_status_reason" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                            Reason <span class="text-red-500">*</span>
                        </label>
                        <textarea id="ticket_status_reason" name="reason" rows="3" maxlength="2000" data-ticket-status-reason-input placeholder="Enter internal reason for reopening or cancelling..." class="w-full rounded-lg border border-bgray-300 bg-white px-4 py-2.5 text-sm text-bgray-900 outline-none focus:border-success-300 focus:ring-1 focus:ring-success-300 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"></textarea>
                        <p class="mt-1 text-xs text-bgray-600 dark:text-bgray-300">This reason is recorded internally and not exposed to the customer.</p>
                        <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-status-error-for="reason"></span>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                    <button type="button" data-ticket-status-modal-close class="rounded-lg border border-bgray-300 px-4 py-2 text-sm font-semibold text-bgray-800 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:text-bgray-300 dark:hover:bg-darkblack-500">
                        Cancel
                    </button>
                    <button type="submit" data-ticket-status-submit class="rounded-lg bg-success-300 px-5 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
                        <span data-ticket-status-submit-label>Update Status</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
