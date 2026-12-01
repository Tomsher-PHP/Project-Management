<div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-lg border border-bgray-200 bg-white px-6 py-4 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <div class="flex min-w-0 flex-1 items-start gap-3">
        <div class="shrink-0 pt-0.5">
            <x-back-button :url="route('tickets.index')" />
        </div>

        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm font-semibold text-bgray-600 dark:text-bgray-300">{{ $ticket['ticket_number'] }}</span>
                <span class="inline-flex items-center gap-2 rounded-full border border-bgray-200 px-3 py-0.5 text-xs font-semibold text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300">
                    <span class="h-2 w-2 rounded-full" style="background-color: {{ $ticket['status']['color'] ?? '#6B7280' }}"></span>
                    {{ $ticket['status']['name'] ?? '—' }}
                </span>
            </div>
            <h1 class="mt-1 text-lg font-bold text-bgray-900 dark:text-white">{{ $ticket['subject'] }}</h1>
        </div>
    </div>

    @if ($ticket['can_edit'])
        <div class="flex flex-wrap items-center gap-2">
            <x-edit-button action="javascript:void(0)" data-ticket-edit-trigger="{{ $ticket['id'] }}" title="Edit ticket" aria-label="Edit ticket" />
        </div>
    @endif
</div>
