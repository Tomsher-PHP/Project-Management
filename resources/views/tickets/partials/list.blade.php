<div class="flex flex-col space-y-5">
    <div class="table-content w-full overflow-x-auto">
        <table class="w-full">
            <thead>
                <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                    <td class="py-4 pl-4 pr-3 whitespace-nowrap">
                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">#</span>
                    </td>
                    <td class="px-4 py-4 min-w-[260px]">
                        <div class="flex items-center gap-3">
                            <x-sorting.sortable-column column="subject" label="Ticket" />
                            <span class="text-bgray-400 dark:text-bgray-500">/</span>
                            <x-sorting.sortable-column column="ticket_number" label="Number" />
                        </div>
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap min-w-[160px]">
                        <x-sorting.sortable-column column="customer.name" label="Customer" />
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap min-w-[180px]">
                        <x-sorting.sortable-column column="project.name" label="Project" />
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap min-w-[140px]">
                        <x-sorting.sortable-column column="category.name" label="Category" />
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap min-w-[110px]">
                        <x-sorting.sortable-column column="priority" label="Priority" />
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap min-w-[150px]">
                        <x-sorting.sortable-column column="assignee.name" label="Assigned To" />
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap min-w-[150px]">
                        <x-sorting.sortable-column column="status.name" label="Status" />
                    </td>
                    <td class="px-4 py-4 whitespace-nowrap min-w-[155px]">
                        <x-sorting.sortable-column column="last_internal_activity_at" label="Last Updated" />
                    </td>
                    <td class="py-4 pl-4 pr-4 whitespace-nowrap min-w-[90px]">
                        <span class="text-base font-medium text-bgray-600 dark:text-bgray-50">Actions</span>
                    </td>
                </tr>
            </thead>
            <tbody>
                @php
                    $startNumber = ($tickets->currentPage() - 1) * $tickets->perPage();
                @endphp
                @forelse ($tickets as $ticket)
                    @php
                        $isUnread = ($ticket->created_by_type === \App\Models\Customer::class && !$ticket->is_read) || (bool) ($ticket->has_unread_customer_reply ?? false);
                        $priorityMeta = $ticket->priority_meta;
                    @endphp
                    <tr class="border-b border-bgray-300 dark:border-darkblack-400 {{ config('assets.classes.table_row_hover') }}">
                        <td class="py-4 pl-4 pr-3 whitespace-nowrap">
                            <span class="text-sm font-medium text-bgray-600 dark:text-bgray-300">{{ $startNumber + $loop->iteration }}</span>
                        </td>
                        <td class="px-4 py-4 min-w-[260px]">
                            <div class="flex items-start gap-2">
                                @if ($isUnread)
                                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-red-500" title="Unread customer communication" aria-label="Unread"></span>
                                @else
                                    <span class="mt-0.5 inline-flex shrink-0 text-bgray-600 dark:text-bgray-300" title="Read" aria-label="Read">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 19V9a2 2 0 011.06-1.76l7-3.89a2 2 0 011.88 0l7 3.89A2 2 0 0121 9v10a2 2 0 01-2 2H5a2 2 0 01-2-2z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.27 8.5l7.67 4.78a2 2 0 002.12 0L20.73 8.5" />
                                        </svg>
                                    </span>
                                @endif
                                <div class="min-w-0">
                                    <a href="{{ route('tickets.show', $ticket->id) }}" class="text-sm font-semibold text-bgray-900 transition hover:text-success-400 dark:text-white dark:hover:text-success-300">
                                        {{ $ticket->subject }}
                                    </a>
                                    <p class="mt-0.5 text-xs font-medium text-bgray-600 dark:text-bgray-300">{{ $ticket->ticket_number }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap">
                            <span class="text-sm font-medium text-bgray-800 dark:text-bgray-300">{{ $ticket->customer?->name ?? '—' }}</span>
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap">
                            <div>
                                <p class="text-sm font-medium text-bgray-900 dark:text-white">{{ $ticket->project?->name ?? '—' }}</p>
                                <p class="text-xs text-bgray-600 dark:text-bgray-300">{{ $ticket->project?->project_code ?? '—' }}</p>
                            </div>
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap">
                            <span class="text-sm text-bgray-800 dark:text-bgray-300">{{ $ticket->category?->name ?? '—' }}</span>
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $priorityMeta['bg_class'] }} {{ $priorityMeta['bg_text'] }}">
                                {{ $ticket->priority_label }}
                            </span>
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap">
                            <span class="text-sm text-bgray-800 dark:text-bgray-300">{{ $ticket->assignee?->name ?? 'Unassigned' }}</span>
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap">
                            <span class="inline-flex items-center gap-2 rounded-full border border-bgray-200 px-3 py-1 text-xs font-semibold text-bgray-800 dark:border-darkblack-400 dark:text-bgray-300">
                                <span class="h-2 w-2 rounded-full" style="background-color: {{ $ticket->status?->color ?? '#6B7280' }}"></span>
                                {{ $ticket->status?->name ?? '—' }}
                            </span>
                        </td>
                        <td class="px-4 py-4 whitespace-nowrap">
                            <span class="text-sm text-bgray-600 dark:text-bgray-300">
                                {{ \App\Providers\AppServiceProvider::formatAppDateTime($ticket->last_internal_activity_at ?? $ticket->created_at, '—') }}
                            </span>
                        </td>
                        <td class="py-4 pl-4 pr-4 whitespace-nowrap">
                            <div class="flex items-center gap-2">
                                <x-view-button :action="route('tickets.show', $ticket->id)" title="View ticket" aria-label="View ticket" />
                                @can('ticket.edit')
                                    <x-edit-button action="javascript:void(0)" data-ticket-edit-trigger="{{ $ticket->id }}" title="Edit ticket" aria-label="Edit ticket" />
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <x-table-no-data col-span="10" message="No tickets found." />
                @endforelse
            </tbody>
        </table>
    </div>

    <x-pagination :paginator="$tickets" :per-page="$perPage" />
</div>
