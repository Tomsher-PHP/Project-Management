<div class="fixed inset-0 z-[80] hidden overflow-y-auto" data-cp-reopen-modal aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="cp-reopen-modal-title">
    <div class="fixed inset-0 bg-gray-500/70 dark:bg-bgray-900/70" data-cp-reopen-modal-close></div>

    <div class="relative flex min-h-full items-center justify-center p-4 sm:p-6">
        <div class="relative z-10 w-full max-w-2xl overflow-hidden rounded-[8px] border border-bgray-200 bg-white shadow-2xl dark:border-darkblack-400 dark:bg-darkblack-600">
            <form data-cp-reopen-form method="POST" enctype="multipart/form-data" novalidate>
                @csrf

                <div class="flex items-center justify-between border-b border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                    <div>
                        <h2 id="cp-reopen-modal-title" class="text-xl font-bold text-bgray-900 dark:text-white">Reopen Ticket</h2>
                        <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">Provide a reason for reopening this resolved ticket.</p>
                    </div>
                    <button type="button" data-cp-reopen-modal-close class="rounded-md p-2 text-bgray-600 hover:bg-bgray-100 dark:text-bgray-300 dark:hover:bg-darkblack-400" aria-label="Close modal">✕</button>
                </div>

                <div class="max-h-[72vh] space-y-5 overflow-y-auto px-6 py-5">
                    <div class="hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-300" data-cp-reopen-alert></div>

                    <div class="custom-quill-wrapper">
                        <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                            Reason for Reopening <span class="text-red-500">*</span>
                        </label>
                        <div class="!h-[140px] rounded-lg bg-white text-bgray-900 dark:bg-darkblack-500 dark:text-white" data-cp-reopen-editor></div>
                        <span class="mt-1 hidden text-xs text-red-500 error-text" data-reopen-error-for="reason"></span>
                    </div>

                    <div>
                        <label for="cp_reopen_attachments" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                            Attachments
                        </label>
                        <input id="cp_reopen_attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt" data-cp-reopen-attachments-input class="block w-full rounded-lg border border-bgray-300 bg-white px-4 py-3 text-sm text-bgray-800 file:mr-4 file:rounded-md file:border-0 file:bg-success-50 file:px-4 file:py-2 file:font-medium file:text-success-400 hover:file:bg-success-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" />
                        <p class="mt-2 text-xs text-bgray-600 dark:text-bgray-300">
                            Up to 5 files. Allowed: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt. Max 10 MB each.
                        </p>
                        <div class="mt-3 flex flex-wrap gap-2" data-cp-reopen-selected-files></div>
                        <span class="mt-1 hidden text-xs text-red-500 error-text" data-reopen-error-for="attachments"></span>
                        <span class="mt-1 hidden text-xs text-red-500 error-text" data-reopen-error-for="attachments.0"></span>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-bgray-200 px-6 py-4 dark:border-darkblack-400">
                    <button type="button" data-cp-reopen-modal-close class="rounded-lg border border-bgray-300 px-4 py-2 text-sm font-semibold text-bgray-800 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:text-bgray-300 dark:hover:bg-darkblack-500">
                        Cancel
                    </button>
                    <button type="submit" data-cp-reopen-submit class="rounded-lg bg-success-300 px-5 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
                        <span data-cp-reopen-submit-label>Reopen Ticket</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
