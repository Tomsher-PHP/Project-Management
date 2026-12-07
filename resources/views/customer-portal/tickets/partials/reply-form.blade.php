@if ($ticket['can_reply'])
    <div class="rounded-lg border border-bgray-200 bg-white p-6 dark:border-darkblack-400 dark:bg-darkblack-600">
        <h2 class="mb-4 text-base font-semibold text-bgray-900 dark:text-white">Reply</h2>

        <form data-cp-ticket-reply-form method="POST" action="{{ route('customer.tickets.reply', $ticket['id']) }}" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-300 mb-4" data-cp-reply-alert></div>

            <div class="space-y-4">
                <div class="custom-quill-wrapper">
                    <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Message <span class="text-red-500">*</span>
                    </label>
                    <div class="!h-[140px] rounded-lg bg-white text-bgray-900 dark:bg-darkblack-500 dark:text-white" data-cp-reply-editor></div>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-reply-error-for="body"></span>
                </div>

                <div>
                    <label for="cp_reply_attachments" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Attachments
                    </label>
                    <input id="cp_reply_attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt" data-cp-reply-attachments-input class="block w-full rounded-lg border border-bgray-300 bg-white px-4 py-3 text-sm text-bgray-800 file:mr-4 file:rounded-md file:border-0 file:bg-success-50 file:px-4 file:py-2 file:font-medium file:text-success-400 hover:file:bg-success-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" />
                    <p class="mt-2 text-xs text-bgray-600 dark:text-bgray-300">
                        Up to 5 files. Allowed: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt. Max 10 MB each.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2" data-cp-reply-selected-files></div>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-reply-error-for="attachments"></span>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-reply-error-for="attachments.0"></span>
                </div>

                <div class="flex justify-end">
                    <button type="submit" data-cp-reply-submit class="rounded-lg bg-success-300 px-5 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
                        <span data-cp-reply-submit-label>Send Reply</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
@else
    <div class="rounded-lg border border-bgray-200 bg-white p-4 dark:border-darkblack-400 dark:bg-darkblack-600">
        <p class="text-sm text-bgray-600 dark:text-bgray-300">
            Replies are currently disabled for this ticket.
        </p>
    </div>
@endif
