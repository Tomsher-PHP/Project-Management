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

@section('breadcrumb-actions')
    <x-button.create-button type="button" data-cp-ticket-create-trigger label="Create Ticket" />
@endsection

@section('content')
    <div class="space-y-6" data-cp-tickets-root data-index-url="{{ route('customer.tickets.index') }}" data-create-url="{{ route('customer.tickets.create') }}" data-store-url="{{ route('customer.tickets.store') }}" data-edit-url-template="{{ route('customer.tickets.edit', ['ticket' => '__TICKET__']) }}" data-update-url-template="{{ route('customer.tickets.update', ['ticket' => '__TICKET__']) }}">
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
