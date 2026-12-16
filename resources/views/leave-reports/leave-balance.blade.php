@extends('layouts.master')
@section('main-class', 'w-full px-6 pb-6 pt-[100px] sm:pt-[120px] xl:px-[48px]')

@section('page-content')
    @php
        $formatDays = static function ($value): string {
            $formatted = rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

            return $formatted === '-0' || $formatted === '' ? '0' : $formatted;
        };

        $isCustomPeriod = ($filters['period_type'] ?? 'current') === \App\Services\Reports\LeaveBalanceReportService::PERIOD_CUSTOM;
    @endphp

    <!-- PAGE HEADER & TOP ACTION BAR -->
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-bgray-900 dark:text-white">Leave Balance Report</h1>
            <p class="mt-1 text-sm text-bgray-600 dark:text-bgray-300">
                @if ($isCustomPeriod && !empty($filters['date_from']) && !empty($filters['date_to']))
                    Showing usage for custom range
                    <span class="font-semibold text-bgray-900 dark:text-white">
                        {{ \Illuminate\Support\Carbon::parse($filters['date_from'])->format('d M Y') }}
                        –
                        {{ \Illuminate\Support\Carbon::parse($filters['date_to'])->format('d M Y') }}
                    </span>
                    with current available balances.
                @else
                    Showing each employee's currently active leave period and available balances.
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <!-- FILTER BUTTON -->
            <x-filters.button />

            <!-- EXPORT EXCEL -->
            @if ($canExport === true)
                <form method="GET" action="{{ route('reports.leave_balance.export') }}" class="inline-flex">
                    @foreach (request()->except(['page']) as $key => $value)
                        @if (is_array($value))
                            @foreach ($value as $item)
                                <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
                            @endforeach
                        @else
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach

                    <button
                        type="submit"
                        class="inline-flex items-center gap-2 rounded-lg border border-bgray-500 bg-white px-4 py-2 text-sm font-semibold text-bgray-700 shadow-sm transition duration-200 hover:border-success-300 hover:text-success-400 dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-bgray-50 dark:hover:border-success-300 dark:hover:text-success-300"
                        aria-label="Export Excel"
                    >
                        <span class="inline-flex items-center justify-center text-current">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 20h16" />
                            </svg>
                        </span>
                        <span class="text-sm font-semibold">Export Excel</span>
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- VALIDATION ERRORS -->
    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- PARTIAL OVERLAP NOTICE (CUSTOM DATE RANGE) -->
    @if ($isCustomPeriod && ($summaryStats['total_partial_overlap_requests'] ?? 0) > 0)
        <div class="mb-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800/60 dark:bg-amber-900/20 dark:text-amber-200">
            <svg xmlns="http://www.w3.org/2000/svg" class="mt-0.5 h-5 w-5 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86l-7.4 12.82A1 1 0 003.75 18h16.5a1 1 0 00.86-1.32l-7.4-12.82a1 1 0 00-1.72 0z" />
            </svg>
            <div>
                <span class="font-semibold">{{ $summaryStats['total_partial_overlap_requests'] }} partially overlapping approved leave {{ \Illuminate\Support\Str::plural('request', $summaryStats['total_partial_overlap_requests']) }}</span>
                could not be included in the Used Paid / Used Unpaid totals because the system stores paid/unpaid totals per request rather than per day.
            </div>
        </div>
    @endif

    <!-- SUMMARY CARDS -->
    <div class="custom-scroll mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <!-- ACTIVE EMPLOYEES -->
        <div class="flex items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Active Employees
                </div>
                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ (int) ($summaryStats['total_active_employees'] ?? 0) }}
                </div>
            </div>
        </div>

        <!-- ALLOCATED DAYS -->
        <div class="flex items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Allocated Days
                </div>
                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ $formatDays($summaryStats['total_allocated_days'] ?? 0) }}
                </div>
            </div>
        </div>

        <!-- USED PAID DAYS -->
        <div class="flex items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Used Paid Days
                </div>
                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ $formatDays($summaryStats['total_used_paid_days'] ?? 0) }}
                </div>
            </div>
        </div>

        <!-- USED UNPAID DAYS -->
        <div class="flex items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Used Unpaid Days
                </div>
                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ $formatDays($summaryStats['total_used_unpaid_days'] ?? 0) }}
                </div>
            </div>
        </div>

        <!-- PENDING DAYS -->
        <div class="flex items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Pending Days
                </div>
                <div class="mt-2 text-2xl font-black leading-none text-bgray-900 dark:text-bgray-100">
                    {{ $formatDays($summaryStats['total_pending_days'] ?? 0) }}
                </div>
            </div>
        </div>

        <!-- AVAILABLE BALANCE -->
        <div class="flex items-center rounded-xl border border-gray-300 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-bgray-600 dark:text-bgray-100">
                    Available Balance
                </div>
                <div class="mt-2 text-2xl font-black leading-none text-success-400 dark:text-success-300">
                    {{ $formatDays($summaryStats['total_available_balance'] ?? 0) }}
                </div>
            </div>
        </div>
    </div>

    <!-- REPORT TABLE -->
    @include('leave-reports.partials.table')

    <!-- PAGINATION -->
    <div class="mt-6">
        <x-pagination :paginator="$reports" :per-page="$perPage" />
    </div>

    <!-- FILTER DRAWER -->
    @include('leave-reports.partials.filters')
@endsection
