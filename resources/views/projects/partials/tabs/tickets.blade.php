<!-- Project Tickets Tab -->
@can('ticket.view')
    <div
        class="space-y-4"
        data-project-tickets-root
        data-index-url="{{ route('projects.tickets.index', $project) }}"
        data-create-url="{{ route('tickets.create') }}"
        data-store-url="{{ route('projects.tickets.store', $project) }}"
        data-edit-url-template="{{ route('tickets.edit', ['ticket' => '__TICKET__']) }}"
        data-update-url-template="{{ route('tickets.update', ['ticket' => '__TICKET__']) }}"
        data-fixed-project-id="{{ $project->id }}"
        data-fixed-project-name="{{ $project->name }}"
        data-fixed-project-code="{{ $project->project_code ?: '—' }}"
        data-fixed-customer-name="{{ $project->customer?->name ?? '—' }}"
    >
        <!-- Summary Cards -->
        <div data-project-tickets-summary-container>
            @include('projects.partials.tickets.summary-cards', [
                'summary' => $summary,
                'filters' => $filters,
            ])
        </div>

        <!-- Main Tickets Section -->
        <section class="overflow-hidden rounded-[8px] border border-bgray-200 bg-white shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
            <!-- Header -->
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-bgray-200 bg-bgray-50/80 px-5 py-4 dark:border-darkblack-400 dark:bg-darkblack-500/60">
                <div>
                    <h4 class="text-base font-bold text-bgray-900 dark:text-white">
                        Tickets
                    </h4>
                    <p class="text-xs text-bgray-700 dark:text-bgray-300">
                        View and manage support tickets associated with this project.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($canCreateTicket)
                        <button type="button" class="inline-flex items-center gap-2 rounded-lg bg-success-300 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition duration-200 hover:bg-success-400" data-ticket-create-trigger>
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>Create Ticket</span>
                        </button>
                    @endif
                </div>
            </div>

            <!-- Search & Filters Toolbar -->
            @include('projects.partials.tickets.filters', [
                'project' => $project,
                'filterOptions' => $filterOptions,
                'filters' => $filters,
            ])

            <!-- Tickets List & Pagination Container -->
            <div class="relative min-h-[160px] p-5" data-project-tickets-list-container>
                @include('projects.partials.tickets.list', [
                    'project' => $project,
                    'tickets' => $tickets,
                    'perPage' => $perPage,
                    'filters' => $filters,
                ])
            </div>
        </section>

        @if (auth()->user()?->can('ticket.create') || auth()->user()?->can('ticket.edit'))
            @include('tickets.partials.ticket-form-modal')
        @endif
    </div>
@endcan
