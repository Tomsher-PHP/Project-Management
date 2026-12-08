<div class="space-y-4" data-cp-project-tickets-tab data-project-id="{{ $project['id'] }}" data-create-url="{{ route('customer.tickets.create') }}" data-store-url="{{ route('customer.tickets.store') }}" data-edit-url-template="{{ route('customer.tickets.edit', ['ticket' => '__TICKET__']) }}" data-update-url-template="{{ route('customer.tickets.update', ['ticket' => '__TICKET__']) }}">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h3 class="text-base font-semibold text-bgray-900 dark:text-white">Project Tickets</h3>

        @if ($canCreateTicket)
            <x-button.create-button type="button" data-cp-ticket-create-trigger data-project-id="{{ $project['id'] }}" label="Create Ticket" />
        @endif
    </div>

    @include('customer-portal.tickets.partials.list', [
        'tickets' => $tickets,
        'hasAnyTickets' => $tickets->isNotEmpty(),
        'filters' => ['per_page' => $tickets->perPage()],
        'hideProjectColumn' => true,
    ])
</div>
