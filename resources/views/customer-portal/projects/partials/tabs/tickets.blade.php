<div class="space-y-4" data-cp-project-tickets-tab data-project-id="{{ $project['id'] }}" data-create-url="{{ route('customer.tickets.create') }}" data-store-url="{{ route('customer.tickets.store') }}" data-edit-url-template="{{ route('customer.tickets.edit', ['ticket' => '__TICKET__']) }}" data-update-url-template="{{ route('customer.tickets.update', ['ticket' => '__TICKET__']) }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h3 class="text-base font-semibold text-bgray-900 dark:text-white">Project Tickets</h3>

        @if ($canCreateTicket)
            <button type="button" data-cp-ticket-create-trigger data-project-id="{{ $project['id'] }}" class="inline-flex items-center justify-center gap-2 rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white transition hover:bg-success-400 focus:outline-none focus:ring-2 focus:ring-success-300">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Create Ticket</span>
            </button>
        @endif
    </div>

    @include('customer-portal.tickets.partials.list', [
        'tickets' => $tickets,
        'hasAnyTickets' => $tickets->isNotEmpty(),
        'filters' => ['per_page' => $tickets->perPage()],
        'hideProjectColumn' => true,
    ])
</div>
