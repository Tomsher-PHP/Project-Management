@if ($currentLeaveBalances->isNotEmpty())
    @php
        $leavePeriodFrom = $currentLeaveBalances->min('valid_from');
        $leavePeriodTo = $currentLeaveBalances->max('valid_to');
    @endphp
    <div class="mb-6">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-sm font-semibold text-bgray-700 dark:text-bgray-300">
                Leave Summary
            </h3>
            @if ($leavePeriodFrom && $leavePeriodTo)
                <span class="text-xs font-medium text-bgray-800 dark:text-bgray-300">
                    Allocated Period: {{ $leavePeriodFrom->format($globalDateFormat) }} - {{ $leavePeriodTo->format($globalDateFormat) }}
                </span>
            @endif
        </div>

        <div class="flex flex-nowrap gap-3 overflow-x-auto pb-1">
            @foreach ($currentLeaveBalances as $balance)
                @php
                    $leaveType = $balance->leaveType;
                    $titleColor = $leaveType?->color ?: null;
                    $formatLeaveCount = static fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
                    $remainingCount = $formatLeaveCount($balance->effective_remaining_balance ?? $balance->current_balance);
                    $usedCount = $formatLeaveCount($balance->used_balance);
                    $pendingCount = $formatLeaveCount($balance->pending_period_days ?? 0);
                    $monthlyEntitlement = (float) $balance->monthly_entitlement;
                    $monthlyEntitlementCount = $formatLeaveCount($monthlyEntitlement);
                    $monthlyRemainingCount = $formatLeaveCount($balance->monthly_remaining_balance ?? 0);
                @endphp
                <div class="min-w-[200px] flex-1 rounded-xl border border-bgray-200 bg-white p-3.5 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
                    <div class="flex items-start justify-between gap-2">
                        <h4 class="truncate text-sm font-bold text-bgray-900 dark:text-white" @if ($titleColor) style="color: {{ $titleColor }};" @endif title="{{ $leaveType?->name ?? '-' }}">
                            {{ $leaveType?->name ?? '-' }}
                        </h4>
                        @if ($leaveType)
                            <span class="shrink-0 text-[11px] font-medium {{ $leaveType->is_paid ? 'text-success-300 dark:text-success-300' : 'text-error-300 dark:text-error-300' }}">
                                {{ $leaveType->is_paid ? 'Paid' : 'Unpaid' }}
                            </span>
                        @endif
                    </div>

                    <div class="mt-3 flex items-baseline justify-between gap-2">
                        <div>
                            <span class="text-2xl font-bold text-bgray-900 dark:text-white">
                                {{ $remainingCount }}
                            </span>
                            <span class="ml-1 text-xs font-medium text-bgray-700 dark:text-bgray-300">
                                remaining
                            </span>
                        </div>
                        <div class="text-right text-xs text-bgray-700 dark:text-bgray-300">
                            <span>Used: {{ $usedCount }}</span>
                            @if ((float) ($balance->pending_period_days ?? 0) > 0)
                                <span class="ml-1.5 text-warning-300 dark:text-warning-300">Pending: {{ $pendingCount }}</span>
                            @endif
                        </div>
                    </div>

                    <div class="mt-2 border-t border-bgray-100 pt-2 text-[11px] text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
                        @if ($monthlyEntitlement > 0)
                            <div class="flex items-center justify-between gap-2">
                                <span>Monthly Eligible: {{ $monthlyEntitlementCount }}</span>
                                <span class="font-semibold text-bgray-900 dark:text-white">
                                    Remaining: {{ $monthlyRemainingCount }}
                                </span>
                            </div>
                        @else
                            <span>Monthly: 0</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif
