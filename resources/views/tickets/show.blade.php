@extends('layouts.master')

@php
    $canRenderTicketTaskModal = isset($taskCreateFixedProject)
        && $taskCreateFixedProject
        && (auth()->user()?->is_super_admin || auth()->user()?->can('task.create'));
@endphp

@section('page-content')
    <div data-ticket-detail-root @if ($canRenderTicketTaskModal) data-task-create-root data-task-create-success-mode="refresh-ticket-details" @endif data-ticket-id="{{ $ticket['id'] }}" data-show-url="{{ route('tickets.show', $ticket['id']) }}" data-reply-url="{{ route('tickets.reply', $ticket['id']) }}" data-mark-read-url="{{ route('tickets.mark_as_read', $ticket['id']) }}" data-edit-url-template="{{ route('tickets.edit', ['ticket' => '__TICKET__']) }}" data-update-url-template="{{ route('tickets.update', ['ticket' => '__TICKET__']) }}" data-status-update-url="{{ route('tickets.status.update', $ticket['id']) }}" data-acknowledge-initial="{{ $unread['acknowledge_initial'] ? '1' : '0' }}" data-unread-message-ids='@json($unread['message_ids'])'>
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
                <div data-ticket-related-tasks-container>
                    @include('tickets.partials.related-tasks', [
                        'ticket' => $ticket,
                        'relatedTasks' => $related_tasks,
                    ])
                </div>

                <div data-ticket-timeline-container>
                    @include('tickets.partials.activity-timeline', ['activities' => $activities])
                </div>
            </div>
        </div>

        @include('tickets.partials.ticket-form-modal')

        <!-- Status Reason Modal -->
        <div class="modal fixed inset-0 z-[80] hidden overflow-y-auto" data-ticket-status-reason-modal aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="ticket-status-reason-modal-title">
            <div class="fixed inset-0 bg-gray-500/70 dark:bg-bgray-900/70" data-ticket-status-reason-close></div>

            <div class="relative flex min-h-full items-center justify-center p-4 sm:p-6">
                <div class="relative z-10 w-full max-w-lg rounded-[8px] bg-white shadow-2xl dark:bg-darkblack-600">

                    <div class="flex items-center justify-between border-b border-bgray-200 px-5 py-4 dark:border-darkblack-400">
                        <div>
                            <h3 id="ticket-status-reason-modal-title" class="text-lg font-semibold text-bgray-900 dark:text-white" data-ticket-status-reason-title>
                                Change status to Cancelled
                            </h3>

                            <p class="mt-1 text-sm text-bgray-700 dark:text-bgray-300" data-ticket-status-reason-description></p>
                        </div>

                        <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-transparent bg-bgray-100 text-bgray-700 transition duration-200 hover:border-red-200 hover:bg-red-50 hover:text-red-500 dark:bg-darkblack-500 dark:text-bgray-300 dark:hover:border-red-900/40 dark:hover:bg-darkblack-400 dark:hover:text-red-300" data-ticket-status-reason-close aria-label="Close modal">
                            ✕
                        </button>
                    </div>

                    <form method="POST" action="#" class="space-y-4 px-5 py-5" data-ticket-status-reason-form>
                        @csrf

                        <div>
                            <label for="ticket-status-change-reason" class="mb-2 block text-sm font-medium text-bgray-700 dark:text-bgray-300">
                                Description <x-red-star />
                            </label>

                            <textarea id="ticket-status-change-reason" name="reason" rows="4" maxlength="2000" required class="w-full rounded-lg border border-gray-300 p-3 text-sm focus:border-success-300 focus:ring-0 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white" placeholder="Enter internal reason for reopening or cancelling..." data-ticket-status-reason-input></textarea>

                            <p class="mt-1 hidden text-xs text-red-500" data-ticket-status-reason-error>Please enter a reason.</p>
                        </div>

                        <div class="flex justify-end gap-3 border-t border-bgray-100 pt-4 dark:border-darkblack-400">
                            <button type="button" class="rounded-lg border border-bgray-200 bg-white px-4 py-2 text-sm font-medium text-bgray-700 transition hover:border-bgray-300 hover:text-bgray-900 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-300" data-ticket-status-reason-close>
                                Cancel
                            </button>

                            <button type="submit" class="rounded-lg bg-success-300 px-4 py-2 text-sm font-semibold text-white transition hover:bg-success-400 disabled:cursor-not-allowed disabled:opacity-60" data-ticket-status-reason-submit>
                                Update Status
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @if ($canRenderTicketTaskModal)
            @include('tasks.partials.create-modal', ['taskCreateFixedProject' => $taskCreateFixedProject])

            <script id="task-create-dependencies" type="application/json">
                @json($taskCreateDependencies)
            </script>
        @endif
    </div>
@endsection

@push('scripts')
    @vite(['resources/js/modules/ticket/ticket.js'])
    @if ($canRenderTicketTaskModal)
        @vite(['resources/js/modules/task-list-create.js'])
    @endif
@endpush
