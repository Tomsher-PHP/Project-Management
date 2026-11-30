@extends('customer-portal.layouts.app')

@section('title', 'Tickets')

@section('breadcrumbs')
    <ol class="flex items-center gap-2">
        <li>
            <a href="{{ route('customer.dashboard') }}" class="transition hover:text-bgray-900 dark:hover:text-white">
                Dashboard
            </a>
        </li>
        <li aria-hidden="true">/</li>
        <li class="font-medium text-bgray-900 dark:text-white">Tickets</li>
    </ol>
@endsection

@section('content')
    <div class="space-y-6" data-cp-tickets-root data-index-url="{{ route('customer.tickets.index') }}" data-create-url="{{ route('customer.tickets.create') }}" data-store-url="{{ route('customer.tickets.store') }}" data-edit-url-template="{{ route('customer.tickets.edit', ['ticket' => '__TICKET__']) }}" data-update-url-template="{{ route('customer.tickets.update', ['ticket' => '__TICKET__']) }}">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h1 class="text-xl font-bold text-bgray-900 dark:text-white">Tickets</h1>

            <button type="button" data-cp-ticket-create-trigger class="inline-flex items-center justify-center gap-2 rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white transition hover:bg-success-400 focus:outline-none focus:ring-2 focus:ring-success-300">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                <span>Create Ticket</span>
            </button>
        </div>

        <div data-cp-tickets-summary-container>
            @include('customer-portal.tickets.partials.summary-cards', [
                'summary' => $summary,
                'filters' => $filters,
            ])
        </div>

        @include('customer-portal.tickets.partials.filters', [
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            'perPageOptions' => $perPageOptions,
        ])

        <div data-cp-tickets-list-container>
            @include('customer-portal.tickets.partials.list', [
                'tickets' => $tickets,
                'hasAnyTickets' => $hasAnyTickets,
                'filters' => $filters,
            ])
        </div>
    </div>

    @include('customer-portal.tickets.partials.ticket-form-modal')
@endsection
