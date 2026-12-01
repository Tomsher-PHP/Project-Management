@if ($ticket['can_edit'])
    <x-edit-button action="javascript:void(0)" data-cp-ticket-edit-trigger="{{ $ticket['id'] }}" title="Edit ticket" aria-label="Edit ticket" />
@endif

@if ($ticket['can_cancel'] ?? false)
    <button type="button" data-cp-ticket-cancel-trigger class="inline-flex items-center gap-1.5 rounded-lg border border-error-200 bg-error-50 px-3 py-1 text-sm font-semibold text-error-300 transition hover:bg-error-50 disabled:cursor-not-allowed disabled:opacity-60">
        Cancel Ticket
    </button>
@endif

@if ($ticket['can_confirm_resolution'] ?? false)
    <button type="button" data-cp-ticket-confirm-resolution-trigger class="inline-flex items-center gap-1.5 rounded-lg bg-success-300 px-3.5 py-1.5 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60">
        Confirm Resolution
    </button>
@endif

@if ($ticket['can_reopen'] ?? false)
    <button type="button" data-cp-ticket-reopen-trigger class="inline-flex items-center gap-1.5 rounded-lg border border-bgray-300 bg-white px-3.5 py-1.5 text-sm font-semibold text-bgray-800 transition hover:bg-bgray-100 disabled:cursor-not-allowed disabled:opacity-60 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300 dark:hover:bg-darkblack-500">
        Reopen Ticket
    </button>
@endif
