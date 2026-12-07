@extends('layouts.master')

@section('page-content')
    <div
        data-ticket-detail-root
        data-ticket-id="{{ $ticket['id'] }}"
        data-show-url="{{ route('tickets.show', $ticket['id']) }}"
        data-reply-url="{{ route('tickets.reply', $ticket['id']) }}"
        data-mark-read-url="{{ route('tickets.mark_as_read', $ticket['id']) }}"
        data-edit-url-template="{{ route('tickets.edit', ['ticket' => '__TICKET__']) }}"
        data-update-url-template="{{ route('tickets.update', ['ticket' => '__TICKET__']) }}"
        data-assignment-options-url="{{ route('tickets.assignment.options', $ticket['id']) }}"
        data-assignment-update-url="{{ route('tickets.assignment.update', $ticket['id']) }}"
        data-status-options-url="{{ route('tickets.status.options', $ticket['id']) }}"
        data-status-update-url="{{ route('tickets.status.update', $ticket['id']) }}"
        data-acknowledge-initial="{{ $unread['acknowledge_initial'] ? '1' : '0' }}"
        data-unread-message-ids='@json($unread['message_ids'])'
    >
        <div data-ticket-detail-header-container>
            @include('tickets.partials.detail-header', ['ticket' => $ticket])
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <div data-ticket-info-container>
                    @include('tickets.partials.ticket-information', ['ticket' => $ticket])
                </div>

                <div data-ticket-description-container>
                    @include('tickets.partials.description', ['ticket' => $ticket])
                </div>

                <div data-ticket-conversation-container>
                    @include('tickets.partials.conversation', [
                        'ticket' => $ticket,
                        'messages' => $messages,
                    ])
                </div>

                <div data-ticket-reply-container>
                    @include('tickets.partials.reply-form', ['ticket' => $ticket])
                </div>
            </div>

            <div class="space-y-6">
                <div data-ticket-timeline-container>
                    @include('tickets.partials.activity-timeline', ['activities' => $activities])
                </div>
            </div>
        </div>

        @include('tickets.partials.ticket-form-modal')
        @include('tickets.partials.assignment-modal')
        @include('tickets.partials.status-modal')
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/modules/ticket/ticket.js'])
@endpush
