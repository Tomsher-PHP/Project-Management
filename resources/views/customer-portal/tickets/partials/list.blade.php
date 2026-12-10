@php
    $hideProjectColumn = (bool) ($hideProjectColumn ?? false);
    $hasAnyTickets = (bool) ($hasAnyTickets ?? $tickets->isNotEmpty());
@endphp

<div class="w-full rounded-lg bg-white px-[24px] py-[20px] dark:bg-darkblack-600">
    <div class="flex flex-col space-y-5">
        @if ($tickets->isEmpty())
            <div class="px-6 py-12 text-center">
                @if (!$hasAnyTickets)
                    <p class="text-base font-semibold text-bgray-900 dark:text-white">
                        No tickets have been created yet.
                    </p>
                    <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">
                        Use Create Ticket to submit a support request for an eligible project.
                    </p>
                @else
                    <p class="text-base font-semibold text-bgray-900 dark:text-white">
                        No tickets match your search or selected filters.
                    </p>
                @endif
            </div>
        @else
            <div class="table-content w-full overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                            <td class="px-6 py-2 xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <x-sorting.sortable-column column="subject" label="Ticket" />
                                </div>
                            </td>
                            @if (!$hideProjectColumn)
                                <td class="px-6 py-2 xl:w-[200px] xl:px-0">
                                    <div class="flex w-full items-center space-x-2.5">
                                        <x-sorting.sortable-column column="project.name" label="Project" />
                                    </div>
                                </td>
                            @endif
                            <td class="px-6 py-2 xl:w-[155px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <x-sorting.sortable-column column="category.name" label="Category" />
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[120px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <x-sorting.sortable-column column="priority" label="Priority" />
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[155px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <x-sorting.sortable-column column="status.name" label="Status" />
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[175px] xl:px-0">
                                <div class="flex w-full items-center space-x-2.5">
                                    <x-sorting.sortable-column column="last_public_activity_at" label="Last Updated" />
                                </div>
                            </td>
                            <td class="px-6 py-2 xl:w-[110px] xl:px-0">
                                <span class="text-base font-medium text-bgray-600 dark:text-bgray-300">Actions</span>
                            </td>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tickets as $ticket)
                            @php
                                $priorityMeta = $ticket['priority']['meta'] ?? ['bg_class' => 'bg-primary', 'bg_text' => 'text-white'];
                            @endphp
                            <tr class="border-b border-bgray-300 dark:border-darkblack-400 {{ config('assets.classes.table_row_hover') }}">
                                <td class="px-6 py-5 xl:px-0">
                                    <div class="flex items-start gap-2.5 pr-4">
                                        @if ($ticket['has_unread'])
                                            <span class="mt-2 h-2 w-2 shrink-0 rounded-full bg-success-300" title="Unread update" aria-label="Unread update"></span>
                                        @else
                                            <span class="mt-1 inline-flex shrink-0 text-bgray-600 dark:text-bgray-300" title="Read" aria-label="Read">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 19V9a2 2 0 011.06-1.76l7-3.89a2 2 0 011.88 0l7 3.89A2 2 0 0121 9v10a2 2 0 01-2 2H5a2 2 0 01-2-2z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.27 8.5l7.67 4.78a2 2 0 002.12 0L20.73 8.5" />
                                                </svg>
                                            </span>
                                        @endif
                                        <div class="min-w-0">
                                            <a href="{{ route('customer.tickets.show', $ticket['id']) }}" class="group inline-block">
                                                <p class="text-base font-semibold text-bgray-900 transition group-hover:text-success-400 dark:text-white dark:group-hover:text-success-300">
                                                    {{ $ticket['subject'] }}
                                                </p>
                                            </a>
                                            <p class="mt-0.5 text-sm text-bgray-600 dark:text-bgray-300">
                                                {{ $ticket['ticket_number'] }}
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                @if (!$hideProjectColumn)
                                    <td class="px-6 py-5 xl:w-[200px] xl:px-0">
                                        <span class="text-sm font-medium text-bgray-800 dark:text-bgray-300">
                                            {{ $ticket['project']['name'] ?? '—' }}
                                        </span>
                                    </td>
                                @endif
                                <td class="px-6 py-5 xl:w-[155px] xl:px-0">
                                    <span class="text-sm text-bgray-800 dark:text-bgray-300">
                                        {{ $ticket['category']['name'] ?? '—' }}
                                    </span>
                                </td>
                                <td class="px-6 py-5 xl:w-[120px] xl:px-0">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $priorityMeta['bg_class'] }} {{ $priorityMeta['bg_text'] }}">
                                        {{ $ticket['priority']['label'] }}
                                    </span>
                                </td>
                                <td class="px-6 py-5 xl:w-[155px] xl:px-0">
                                    <span class="inline-flex w-fit items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300">
                                        <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $ticket['status']['color'] ?? '#CBD5E1' }}"></span>
                                        {{ $ticket['status']['name'] ?? '—' }}
                                    </span>
                                </td>
                                <td class="px-6 py-5 xl:w-[175px] xl:px-0">
                                    <span class="text-sm text-bgray-800 dark:text-bgray-300">
                                        {{ $ticket['last_public_activity_at'] }}
                                    </span>
                                </td>
                                <td class="px-6 py-5 xl:w-[110px] xl:px-0">
                                    <div class="flex items-center gap-2">
                                        <x-view-button :action="route('customer.tickets.show', $ticket['id'])" title="View ticket details" aria-label="View ticket details" />

                                        @if ($ticket['can_edit'])
                                            <x-edit-button action="javascript:void(0)" data-cp-ticket-edit-trigger="{{ $ticket['id'] }}" title="Edit ticket" aria-label="Edit ticket" />
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <x-pagination :paginator="$tickets" :per-page="$filters['per_page'] ?? 10" />
        @endif
    </div>
</div>
