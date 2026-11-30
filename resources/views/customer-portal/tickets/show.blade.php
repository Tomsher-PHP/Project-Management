@extends('customer-portal.layouts.app')

@section('title', $ticket['ticket_number'] . ' — ' . $ticket['subject'])

@section('breadcrumbs')
    <ol class="flex flex-wrap items-center gap-2">
        <li>
            <a href="{{ route('customer.dashboard') }}" class="transition hover:text-bgray-900 dark:hover:text-white">
                Dashboard
            </a>
        </li>
        <li aria-hidden="true">/</li>
        <li>
            <a href="{{ route('customer.tickets.index') }}" class="transition hover:text-bgray-900 dark:hover:text-white">
                Tickets
            </a>
        </li>
        <li aria-hidden="true">/</li>
        <li class="font-medium text-bgray-900 dark:text-white">{{ $ticket['ticket_number'] }}</li>
    </ol>
@endsection

@section('breadcrumb-actions')
    <div class="flex items-center gap-2">
        @if ($ticket['can_edit'])
            <x-edit-button action="javascript:void(0)" data-cp-ticket-edit-trigger="{{ $ticket['id'] }}" title="Edit ticket" aria-label="Edit ticket" />
        @endif

        <a href="{{ route('customer.tickets.index') }}" class="inline-flex items-center gap-1.5 rounded-lg border border-bgray-300 bg-white px-3.5 py-2 text-sm font-semibold text-bgray-800 transition hover:bg-bgray-100 dark:border-darkblack-400 dark:bg-darkblack-600 dark:text-bgray-300 dark:hover:bg-darkblack-500">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
            </svg>
            <span>Back to Tickets</span>
        </a>
    </div>
@endsection

@section('content')
    <div
        class="space-y-6"
        data-cp-ticket-detail-root
        data-ticket-id="{{ $ticket['id'] }}"
        data-show-url="{{ route('customer.tickets.show', $ticket['id']) }}"
        data-reply-url="{{ route('customer.tickets.reply', $ticket['id']) }}"
        data-mark-read-url="{{ route('customer.tickets.mark_as_read', $ticket['id']) }}"
        data-edit-url-template="{{ route('customer.tickets.edit', ['ticket' => '__TICKET__']) }}"
        data-update-url-template="{{ route('customer.tickets.update', ['ticket' => '__TICKET__']) }}"
        data-acknowledge-initial="{{ $unread['acknowledge_initial'] ? '1' : '0' }}"
        data-unread-message-ids='@json($unread['message_ids'])'
    >
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <div data-cp-ticket-info-container>
                    @include('customer-portal.tickets.partials.ticket-information', ['ticket' => $ticket])
                </div>

                <div data-cp-ticket-description-container>
                    @include('customer-portal.tickets.partials.description', ['ticket' => $ticket])
                </div>

                <div data-cp-ticket-conversation-container>
                    @include('customer-portal.tickets.partials.conversation', [
                        'ticket' => $ticket,
                        'messages' => $messages,
                    ])
                </div>

                <div data-cp-ticket-reply-container>
                    @include('customer-portal.tickets.partials.reply-form', ['ticket' => $ticket])
                </div>
            </div>

            <div class="space-y-6">
                <div data-cp-ticket-timeline-container>
                    @include('customer-portal.tickets.partials.activity-timeline', ['activities' => $activities])
                </div>
            </div>
        </div>
    </div>

    @include('customer-portal.tickets.partials.ticket-form-modal')
@endsection
