@extends('layouts.master')

@section('page-content')
    <div
        data-ticket-page-root
        data-index-url="{{ route('tickets.index') }}"
        data-create-url="{{ route('tickets.create') }}"
        data-store-url="{{ route('tickets.store') }}"
        data-edit-url-template="{{ route('tickets.edit', ['ticket' => '__TICKET__']) }}"
        data-update-url-template="{{ route('tickets.update', ['ticket' => '__TICKET__']) }}"
    >
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                @can('ticket.create')
                    <x-button.create-button type="button" data-ticket-create-trigger label="Ticket" />
                @endcan

                <x-filters.button />
                <x-filters.list-search />
            </div>
        </div>

        <div data-ticket-summary-container>
            @include('tickets.partials.summary-cards', ['summary' => $summary, 'filters' => $filters])
        </div>

        <div class="2xl:flex 2xl:space-x-[48px]">
            <section class="mb-6 2xl:mb-0 2xl:flex-1">
                <div class="w-full rounded-lg border border-bgray-200 bg-white px-[24px] py-[20px] shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600" data-ticket-list-container>
                    @include('tickets.partials.list', ['tickets' => $tickets, 'perPage' => $perPage, 'filters' => $filters])
                </div>
            </section>
        </div>

        <x-filters.drawer>
            @include('tickets.partials.filters', ['filterOptions' => $filterOptions])
        </x-filters.drawer>

        @include('tickets.partials.ticket-form-modal')
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/modules/ticket/ticket.js'])
@endpush
