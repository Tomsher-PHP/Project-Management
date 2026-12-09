<div class="rounded-xl border border-bgray-200 bg-white p-5 shadow-sm dark:border-darkblack-500 dark:bg-darkblack-600">
    <div class="mb-5 flex items-center justify-between border-b border-bgray-100 pb-4 dark:border-darkblack-500">
        <div class="flex items-center gap-2">
            <h3 class="text-base font-bold text-bgray-900 dark:text-bgray-300">Urgent Ticket Notifications</h3>
        </div>
        <span class="inline-flex items-center text-xs font-bold text-error-300 dark:text-error-400">
            {{ $urgentTickets->count() }} Urgent
        </span>
    </div>

    <div class="max-h-[620px] space-y-3 overflow-y-auto pr-1">
        @forelse ($urgentTickets as $ticket)
            <a href="{{ $ticket['url'] }}" class="group block rounded-lg border border-bgray-200 p-3 transition-colors duration-200 hover:border-error-300 dark:border-darkblack-500 dark:hover:border-error-400/60">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center text-error-300 dark:text-error-400">
                        <svg class="h-5 w-5 stroke-current" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-bgray-900 group-hover:text-error-300 dark:text-bgray-300 dark:group-hover:text-error-400">
                                {{ $ticket['ticket_number'] }}
                            </span>
                            @if ($ticket['is_unread'])
                                <span class="h-2 w-2 shrink-0 rounded-full bg-error-300" title="Unread update"></span>
                            @endif
                        </div>
                        <p class="truncate text-xs font-semibold text-bgray-800 dark:text-bgray-300">
                            {{ $ticket['subject'] }}
                        </p>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5 text-[11px] text-bgray-600 dark:text-bgray-300">
                            <span class="truncate">
                                {{ $ticket['project_name'] ?? 'General' }} &middot; {{ $ticket['status_name'] }}
                            </span>
                            @if ($ticket['relative_time'])
                                <span class="shrink-0">{{ $ticket['relative_time'] }}</span>
                            @endif
                        </div>
                    </div>
                </div>
            </a>
        @empty
            <div class="flex flex-col items-center justify-center rounded-lg border border-dashed border-bgray-200 px-4 py-10 text-center dark:border-darkblack-500">
                <svg class="mb-2 h-8 w-8 text-bgray-600 dark:text-bgray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <p class="text-sm font-semibold text-bgray-800 dark:text-bgray-300">No urgent tickets</p>
                <p class="mt-1 text-xs text-bgray-600 dark:text-bgray-300">
                    You have no active urgent ticket notifications right now.
                </p>
            </div>
        @endforelse
    </div>

    <div class="mt-4 border-t border-bgray-100 pt-3 dark:border-darkblack-500">
        <a href="{{ route('customer.tickets.index', ['priority' => 'urgent']) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-bgray-700 transition-colors hover:text-bgray-900 dark:text-bgray-300">
            <span>View all urgent tickets</span>
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
            </svg>
        </a>
    </div>
</div>
