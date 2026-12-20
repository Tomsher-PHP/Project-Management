@php
    $rows = collect($reports->items());
    $groupedEmployees = $rows->groupBy('user_id');
    $leaveTypeColumns = $rows
        ->unique('leave_type_id')
        ->map(
            static fn(object $row): object => (object) [
                'id' => $row->leave_type_id,
                'name' => $row->leave_type_name ?: 'N/A',
                'color' => $row->leave_type_color ?? null,
            ],
        )
        ->values();
    $totalColumns = 3 + $leaveTypeColumns->count();

    $resolveMetricColor = static function (float $value, string $positiveHex): string {
        return $value > 0 ? $positiveHex : '#94A3B8';
    };

    $resolveBalanceMeta = static function (object $record): array {
        $allocated = (float) $record->allocated_days;
        $balance = (float) $record->available_balance;
        $hasBalance = (bool) $record->has_balance_record;

        if (!$hasBalance) {
            return ['color' => '#94A3B8', 'status' => 'Not Allocated'];
        }

        if ($balance > 0) {
            return ['color' => '#059669', 'status' => null];
        }

        if ($balance < 0) {
            return ['color' => '#DC2626', 'status' => null];
        }

        if ($allocated > 0) {
            return ['color' => '#DC2626', 'status' => 'Fully Utilised'];
        }

        return ['color' => '#94A3B8', 'status' => null];
    };
@endphp

<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
    <!-- TABLE HEADER META -->
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-3 dark:border-darkblack-400">
        <div class="text-sm font-medium text-bgray-700 dark:text-bgray-300">
            Total Matching Records:
            <span class="font-bold text-bgray-900 dark:text-bgray-300">{{ $reports->total() }}</span>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full table-auto">
            <thead class="bg-bgray-50/80 dark:bg-darkblack-500">
                <tr class="border-b border-bgray-300 dark:border-darkblack-400">
                    <th scope="col" class="w-[55px] px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        #
                    </th>
                    <th scope="col" class="sticky left-0 z-20 min-w-[200px] border-r border-bgray-200 bg-bgray-50 px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-50">
                        <x-sorting.sortable-column column="user" label="Users" />
                    </th>
                    <th scope="col" class="min-w-[190px] px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                        Leave Period
                    </th>
                    @foreach ($leaveTypeColumns as $leaveTypeCol)
                        <th scope="col" class="min-w-[180px] px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-50">
                            <span class="inline-flex items-center gap-2">
                                @if (!empty($leaveTypeCol->color))
                                    <span class="inline-block h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $leaveTypeCol->color }}"></span>
                                @endif
                                <span>{{ $leaveTypeCol->name }}</span>
                            </span>
                        </th>
                    @endforeach
                </tr>
            </thead>

            <tbody class="divide-y divide-gray-200 dark:divide-darkblack-400">
                @forelse ($groupedEmployees as $employeeRows)
                    @php
                        $firstRow = $employeeRows->first();
                        $employeeName = $firstRow->employee_name ?: 'N/A';
                        $employeeCode = $firstRow->employee_code ?: 'N/A';
                        $leaveTypesById = $employeeRows->keyBy('leave_type_id');
                        $distinctPeriods = $employeeRows->pluck('leave_period_label')->unique()->values();
                        $hasSinglePeriod = $distinctPeriods->count() === 1;
                    @endphp
                    <tr class="text-bgray-700 transition dark:text-bgray-50 {{ config('assets.classes.table_row_hover') }}">
                        <td class="px-4 py-3 align-top text-sm text-bgray-600 dark:text-bgray-300">
                            {{ ($reports->currentPage() - 1) * $reports->perPage() + $loop->iteration }}
                        </td>

                        <td class="sticky left-0 z-10 min-w-[200px] border-r border-gray-200 bg-white px-4 py-3 align-top text-sm shadow-[2px_0_5px_-2px_rgba(0,0,0,0.06)] dark:border-darkblack-400 dark:bg-darkblack-600">
                            <div class="font-medium text-bgray-900 dark:text-white">
                                {{ $employeeName }}
                            </div>
                            <div class="mt-0.5 text-xs text-bgray-600 dark:text-bgray-300">
                                {{ $employeeCode }}
                            </div>
                        </td>

                        <td class="px-4 py-3 align-top text-sm text-bgray-700 dark:text-bgray-300">
                            @if ($hasSinglePeriod)
                                @php
                                    $singlePeriod = $distinctPeriods->first();
                                @endphp
                                @if ($firstRow->has_balance_record && $singlePeriod !== 'N/A')
                                    <span class="whitespace-nowrap">{{ $singlePeriod }}</span>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-bgray-100 px-2 py-0.5 text-xs font-medium text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
                                        N/A
                                    </span>
                                @endif
                            @else
                                <div class="space-y-1.5">
                                    @foreach ($employeeRows as $periodRow)
                                        <div class="whitespace-nowrap text-xs">
                                            <span class="inline-flex items-center gap-1.5 font-medium text-bgray-800 dark:text-bgray-200">
                                                @if (!empty($periodRow->leave_type_color))
                                                    <span class="inline-block h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $periodRow->leave_type_color }}"></span>
                                                @endif
                                                <span>{{ $periodRow->leave_type_name ?: 'N/A' }}:</span>
                                            </span>
                                            @if ($periodRow->has_balance_record && $periodRow->leave_period_label !== 'N/A')
                                                <span class="ml-1 text-bgray-600 dark:text-bgray-300">{{ $periodRow->leave_period_label }}</span>
                                            @else
                                                <span class="ml-1 inline-flex items-center rounded bg-bgray-100 px-1.5 py-0.5 text-[11px] font-medium text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
                                                    N/A
                                                </span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </td>

                        @foreach ($leaveTypeColumns as $leaveTypeCol)
                            @php
                                $cellRecord = $leaveTypesById->get($leaveTypeCol->id);
                            @endphp
                            <td class="px-4 py-3 align-top text-sm text-bgray-700 dark:text-bgray-300">
                                @if ($cellRecord)
                                    @php
                                        $allocatedColor = $resolveMetricColor((float) $cellRecord->allocated_days, '#2563EB');
                                        $usedPaidColor = $resolveMetricColor((float) $cellRecord->used_paid_days, '#7C3AED');
                                        $usedUnpaidColor = $resolveMetricColor((float) $cellRecord->used_unpaid_days, '#DC2626');
                                        $pendingColor = $resolveMetricColor((float) $cellRecord->pending_days, '#D97706');
                                        $balanceMeta = $resolveBalanceMeta($cellRecord);
                                    @endphp
                                    <div class="min-w-[148px] space-y-1 text-xs">
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="text-bgray-600 dark:text-bgray-300">Allocated:</span>
                                            <span class="font-medium tabular-nums" style="color: {{ $allocatedColor }};">{{ $formatDays($cellRecord->allocated_days) }}</span>
                                        </div>
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="text-bgray-600 dark:text-bgray-300">Used Paid:</span>
                                            <span class="inline-flex items-center justify-end gap-1 font-medium tabular-nums" style="color: {{ $usedPaidColor }};">
                                                @if (!empty($cellRecord->has_partial_overlap))
                                                    <span class="inline-flex cursor-help items-center text-amber-500" title="Partially overlapping approved leave requests ({{ $cellRecord->partial_overlap_count }}) are excluded from paid/unpaid totals because their daily paid/unpaid allocation cannot be determined accurately." aria-label="Partial overlap warning">
                                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86l-7.4 12.82A1 1 0 003.75 18h16.5a1 1 0 00.86-1.32l-7.4-12.82a1 1 0 00-1.72 0z" />
                                                        </svg>
                                                    </span>
                                                @endif
                                                <span>{{ $formatDays($cellRecord->used_paid_days) }}</span>
                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="text-bgray-600 dark:text-bgray-300">Used Unpaid:</span>
                                            <span class="font-medium tabular-nums" style="color: {{ $usedUnpaidColor }};">{{ $formatDays($cellRecord->used_unpaid_days) }}</span>
                                        </div>
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="text-bgray-600 dark:text-bgray-300">Pending:</span>
                                            <span class="font-medium tabular-nums" style="color: {{ $pendingColor }};">{{ $formatDays($cellRecord->pending_days) }}</span>
                                        </div>
                                        <div class="flex items-center justify-between gap-3 border-t border-gray-200 pt-1 font-bold text-bgray-900 dark:border-darkblack-400 dark:text-white">
                                            <span>Balance:</span>
                                            <span class="font-bold tabular-nums" style="color: {{ $balanceMeta['color'] }};">{{ $formatDays($cellRecord->available_balance) }}</span>
                                        </div>
                                        @if ($balanceMeta['status'] !== null)
                                            <div class="text-right text-[11px] font-medium" style="color: {{ $balanceMeta['color'] }};">
                                                {{ $balanceMeta['status'] }}
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <span class="inline-flex items-center rounded-md bg-bgray-100 px-2 py-0.5 text-xs font-medium text-bgray-600 dark:bg-darkblack-500 dark:text-bgray-300">
                                        N/A
                                    </span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <x-table-no-data :col-span="$totalColumns" message="No leave balance records found." sub-message="Try adjusting your filters or selected leave period." />
                @endforelse
            </tbody>
        </table>
    </div>
</div>
