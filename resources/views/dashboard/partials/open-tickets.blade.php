<!-- Open Tickets Card -->
<div class="rounded-xl border border-bgray-100 bg-white p-6 xl:p-4 shadow-sm dark:border-darkblack-500 dark:bg-darkblack-600">
    <!-- Header -->
    <div class="mb-4 flex items-center justify-between border-b border-bgray-100 pb-4 dark:border-darkblack-500">
        <div class="flex items-center space-x-2">
            <h3 class="text-lg font-bold text-bgray-900 dark:text-white">Open Tickets</h3>
            <span class="inline-flex min-w-[1.5rem] items-center justify-center rounded-full bg-bgray-100 px-2 py-0.5 text-xs font-semibold text-bgray-700 dark:bg-darkblack-500 dark:text-bgray-300">
                {{ $openTicketsCount ?? 0 }}
            </span>
        </div>
        <a
            href="{{ route('tickets.index', ['status_type' => \App\Models\TicketStatus::TYPE_OPEN]) }}"
            class="text-xs font-semibold text-success-400 transition hover:text-success-300 dark:text-success-300 dark:hover:text-success-200"
        >
            View All
        </a>
    </div>

    <!-- Ticket List (Latest 5 Open Tickets) -->
    @if (($openTickets ?? collect())->isEmpty())
        <p class="py-4 text-center text-xs font-medium text-bgray-500 dark:text-bgray-400">
            No open tickets found.
        </p>
    @else
        <div class="space-y-3">
            @foreach ($openTickets as $ticket)
                @php
                    $priorityMeta = $ticket->priority_meta;
                @endphp
                <a
                    href="{{ route('tickets.show', $ticket->id) }}"
                    class="group block rounded-lg border border-bgray-100 bg-bgray-50/40 p-3 transition-all duration-200 hover:border-success-300 hover:bg-success-50/20 dark:border-darkblack-500 dark:bg-darkblack-500/20 dark:hover:border-success-300/60 dark:hover:bg-darkblack-500/40"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-bgray-700 group-hover:text-success-400 dark:text-bgray-300 dark:group-hover:text-success-300">
                            {{ $ticket->ticket_number }}
                        </span>
                        <span class="inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $priorityMeta['bg_class'] }} {{ $priorityMeta['bg_text'] }}">
                            {{ $ticket->priority_label }}
                        </span>
                    </div>

                    <p class="mt-1 line-clamp-1 text-xs font-semibold text-bgray-900 dark:text-white">
                        {{ $ticket->subject }}
                    </p>

                    <div class="mt-1.5 flex items-center justify-between gap-2 text-[11px] text-bgray-600 dark:text-bgray-300">
                        <span class="truncate">
                            {{ $ticket->project?->name ?? '—' }}
                        </span>
                        <span class="shrink-0">
                            {{ \App\Providers\AppServiceProvider::formatAppDateTime($ticket->created_at, '—') }}
                        </span>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
