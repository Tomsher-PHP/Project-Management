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
                                        @endif
                                        <div class="min-w-0">
                                            <a href="{{ route('customer.tickets.show', $ticket['id']) }}" class="group inline-block">
                                                <p class="text-base font-semibold text-bgray-900 transition group-hover:text-success-400 dark:text-white dark:group-hover:text-success-300">
                                                    {{ $ticket['subject'] }}
                                                </p>
                                            </a>
                                            <div class="mt-0.5 flex items-center gap-1.5 text-sm text-bgray-600 dark:text-bgray-300">
                                                <span>{{ $ticket['ticket_number'] }}</span>
                                                @if (!empty($ticket['created_by_customer']))
                                                    @if (!empty($ticket['is_read']))
                                                        <span class="inline-flex shrink-0 text-success-400 dark:text-success-300" title="Opened by support" aria-label="Opened by support">
                                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                            </svg>
                                                        </span>
                                                    @else
                                                        <span class="inline-flex shrink-0 text-bgray-400 dark:text-bgray-500" title="Not opened by support yet" aria-label="Not opened by support yet">
                                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                                            </svg>
                                                        </span>
                                                    @endif
                                                @endif
                                            </div>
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
