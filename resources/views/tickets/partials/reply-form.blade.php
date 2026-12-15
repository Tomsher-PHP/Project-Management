@if ($ticket['can_reply'])
    @php
        $defaultType = $ticket['can_public_reply']
            ? \App\Models\TicketMessage::TYPE_STAFF_REPLY
            : \App\Models\TicketMessage::TYPE_INTERNAL_NOTE;
    @endphp

    <div class="rounded-lg border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
        <h2 class="mb-4 text-base font-semibold text-bgray-900 dark:text-white">Reply / Internal Note</h2>

        <form data-ticket-reply-form method="POST" action="{{ route('tickets.reply', $ticket['id']) }}" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="mb-4 hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/40 dark:bg-red-900/20 dark:text-red-300" data-ticket-reply-alert></div>

            <div class="space-y-4">
                <div>
                    <label for="ticket_reply_message_type" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Message Type <span class="text-red-500">*</span>
                    </label>
                    <select id="ticket_reply_message_type" name="message_type" class="tom-select-no-search w-full md:w-72" data-sort="0" data-ticket-reply-type-select>
                        @if ($ticket['can_public_reply'])
                            <option value="{{ \App\Models\TicketMessage::TYPE_STAFF_REPLY }}" @selected($defaultType === \App\Models\TicketMessage::TYPE_STAFF_REPLY)>Public Reply</option>
                        @endif
                        @if ($ticket['can_internal_note'])
                            <option value="{{ \App\Models\TicketMessage::TYPE_INTERNAL_NOTE }}" @selected($defaultType === \App\Models\TicketMessage::TYPE_INTERNAL_NOTE)>Internal Note</option>
                        @endif
                    </select>
                    <p class="mt-1.5 text-xs text-bgray-600 dark:text-bgray-300" data-ticket-reply-visibility-hint>
                        {{ $defaultType === \App\Models\TicketMessage::TYPE_STAFF_REPLY ? 'This reply will be visible to the customer.' : 'This note is visible only to internal employees.' }}
                    </p>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-reply-error-for="message_type"></span>
                </div>

                <div class="custom-quill-wrapper">
                    <label class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Message <span class="text-red-500">*</span>
                    </label>
                    <div class="!h-[140px] rounded-lg bg-white text-bgray-900 dark:bg-darkblack-500 dark:text-white" data-ticket-reply-editor></div>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-reply-error-for="body"></span>
                </div>

                <div>
                    <label for="ticket_reply_attachments" class="mb-2 block text-sm font-semibold text-bgray-900 dark:text-white">
                        Attachments
                    </label>
                    <input id="ticket_reply_attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.txt" data-ticket-reply-attachments-input class="block w-full rounded-lg border border-bgray-300 bg-white px-4 py-3 text-sm text-bgray-800 file:mr-4 file:rounded-md file:border-0 file:bg-success-50 file:px-4 file:py-2 file:font-medium file:text-success-400 hover:file:bg-success-100 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" />
                    <p class="mt-2 text-xs text-bgray-600 dark:text-bgray-300">
                        Up to 5 files. Allowed: jpg, jpeg, png, webp, pdf, doc, docx, xls, xlsx, txt. Max 10 MB each.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2" data-ticket-reply-selected-files></div>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-reply-error-for="attachments"></span>
                    <span class="mt-1 hidden text-xs text-red-500 error-text" data-ticket-reply-error-for="attachments.0"></span>
                </div>

                <div class="flex justify-end">
                    <button type="submit" data-ticket-reply-submit class="rounded-lg bg-success-300 px-5 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
                        <span data-ticket-reply-submit-label>{{ $defaultType === \App\Models\TicketMessage::TYPE_INTERNAL_NOTE ? 'Add Internal Note' : 'Send Reply' }}</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
@else
    <div class="rounded-lg border border-bgray-200 bg-white p-4 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
        <p class="text-sm text-bgray-600 dark:text-bgray-300">
            Replies and internal notes are currently disabled for this ticket.
        </p>
    </div>
@endif
