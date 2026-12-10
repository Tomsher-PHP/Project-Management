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
                                @endif
                                <div class="min-w-0">
                                    <a href="{{ route('tickets.show', $ticket->id) }}" class="text-sm font-semibold text-bgray-900 transition hover:text-success-400 dark:text-white dark:hover:text-success-300">
                                        {{ $ticket->subject }}
                                    </a>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-xs font-medium text-bgray-600 dark:text-bgray-300">
                                        <span>{{ $ticket->ticket_number }}</span>
                                        @if ($ticket->created_by_type === \App\Models\User::class)
                                            @if ($ticket->is_read)
                                                <span class="inline-flex shrink-0 text-success-400 dark:text-success-300" title="Opened by customer" aria-label="Opened by customer">
                                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                    </svg>
                                                </span>
                                            @else
                                                <span class="inline-flex shrink-0 text-bgray-400 dark:text-bgray-500" title="Not opened by customer yet" aria-label="Not opened by customer yet">
                                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                                    </svg>
                                                </span>
                                            @endif
                                        @endif
                                    </div>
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
