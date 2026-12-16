<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <!-- TABLE HEADER META -->
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 dark:border-darkblack-400">
        <div class="text-sm font-medium text-bgray-700 dark:text-bgray-200">
            Total Matching Records:
            <span class="font-bold text-bgray-900 dark:text-white">{{ $reports->total() }}</span>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[1200px] table-auto">
            <thead class="bg-bgray-50/80 dark:bg-darkblack-500">
                <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                    <th scope="col" class="w-[55px] px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        #
                    </th>
                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        <x-sorting.sortable-column column="user" label="Users" />
                    </th>
                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Employee Code
                    </th>
                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Team
                    </th>
                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Department
                    </th>
                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Leave Type
                    </th>
                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Leave Period
                    </th>
                    <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Allocated Days
                    </th>
                    <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Used Paid Days
                    </th>
                    <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Used Unpaid Days
                    </th>
                    <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Pending Days
                    </th>
                    <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Available Balance
                    </th>
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200 dark:divide-darkblack-400">
                @php
                    $rowNumber = ($reports->currentPage() - 1) * $reports->perPage();
                @endphp

                @forelse ($reports as $report)
                    @php
                        $rowNumber++;
                    @endphp
                    <tr class="text-bgray-700 transition dark:text-bgray-50 {{ config('assets.classes.table_row_hover') }}">
                        <td class="px-4 py-3 text-sm text-bgray-600 dark:text-bgray-300">
                            {{ $rowNumber }}
                        </td>

                        <td class="px-4 py-3 text-sm font-medium text-bgray-900 dark:text-white">
                            {{ $report->employee_name ?: 'N/A' }}
                        </td>

                        <td class="px-4 py-3 text-sm text-bgray-700 dark:text-bgray-300">
                            {{ $report->employee_code ?: 'N/A' }}
                        </td>

                        <td class="px-4 py-3 text-sm text-bgray-700 dark:text-bgray-300">
                            {{ $report->team_names ?: 'N/A' }}
                        </td>

                        <td class="px-4 py-3 text-sm text-bgray-700 dark:text-bgray-300">
                            {{ $report->department_name ?: 'N/A' }}
                        </td>

                        <td class="px-4 py-3 text-sm text-bgray-700 dark:text-bgray-300">
                            <span class="inline-flex items-center gap-2">
                                @if (!empty($report->leave_type_color))
                                    <span
                                        class="inline-block h-2.5 w-2.5 shrink-0 rounded-full"
                                        style="background-color: {{ $report->leave_type_color }}"
                                    ></span>
                                @endif
                                <span>{{ $report->leave_type_name ?: 'N/A' }}</span>
                            </span>
                        </td>

                        <td class="whitespace-nowrap px-4 py-3 text-sm text-bgray-700 dark:text-bgray-300">
                            @if ($report->has_balance_record && $report->leave_period_label !== 'N/A')
                                {{ $report->leave_period_label }}
                            @else
                                <span class="inline-flex items-center rounded-md bg-bgray-100 px-2 py-0.5 text-xs font-medium text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
                                    N/A
                                </span>
                            @endif
                        </td>

                        <td class="px-4 py-3 text-right text-sm text-bgray-700 dark:text-bgray-300">
                            {{ $formatDays($report->allocated_days) }}
                        </td>

                        <td class="px-4 py-3 text-right text-sm text-bgray-700 dark:text-bgray-300">
                            <span class="inline-flex items-center justify-end gap-1.5">
                                @if (!empty($report->has_partial_overlap))
                                    <span
                                        class="inline-flex cursor-help items-center text-amber-500"
                                        title="Partially overlapping approved leave requests ({{ $report->partial_overlap_count }}) are excluded from paid/unpaid totals because their daily paid/unpaid allocation cannot be determined accurately."
                                        aria-label="Partial overlap warning"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86l-7.4 12.82A1 1 0 003.75 18h16.5a1 1 0 00.86-1.32l-7.4-12.82a1 1 0 00-1.72 0z" />
                                        </svg>
                                    </span>
                                @endif
                                <span>{{ $formatDays($report->used_paid_days) }}</span>
                            </span>
                        </td>

                        <td class="px-4 py-3 text-right text-sm text-bgray-700 dark:text-bgray-300">
                            {{ $formatDays($report->used_unpaid_days) }}
                        </td>

                        <td class="px-4 py-3 text-right text-sm text-bgray-700 dark:text-bgray-300">
                            {{ $formatDays($report->pending_days) }}
                        </td>

                        <td class="px-4 py-3 text-right text-sm font-semibold text-bgray-900 dark:text-white">
                            {{ $formatDays($report->available_balance) }}
                        </td>
                    </tr>
                @empty
                    <x-table-no-data
                        col-span="12"
                        message="No leave balance records found."
                        sub-message="Try adjusting your filters or selected leave period."
                    />
                @endforelse
            </tbody>
        </table>
    </div>
</div>
