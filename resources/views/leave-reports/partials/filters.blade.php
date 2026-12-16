@php
    $selectedPeriodType = old('period_type', $filters['period_type'] ?? 'current');
    $isCustom = $selectedPeriodType === \App\Services\Reports\LeaveBalanceReportService::PERIOD_CUSTOM;
    $dateFromValue = old('date_from', $filters['date_from'] ?? '');
    $dateToValue = old('date_to', $filters['date_to'] ?? '');
@endphp

<x-filters.drawer>
    <!-- LEAVE PERIOD -->
    <div class="flex flex-col gap-2">
        <label for="leave-balance-period-type" class="text-sm font-medium text-bgray-700 dark:text-bgray-50">
            Leave Period
        </label>
        <select
            id="leave-balance-period-type"
            name="period_type"
            class="w-full rounded-lg border border-bgray-300 bg-white px-3 py-2 text-sm text-bgray-900 focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
        >
            <option value="current" {{ ! $isCustom ? 'selected' : '' }}>Current Leave Period</option>
            <option value="custom" {{ $isCustom ? 'selected' : '' }}>Custom Date Range</option>
        </select>
    </div>

    <!-- CUSTOM DATE RANGE -->
    <div id="leave-balance-custom-date-fields" class="grid grid-cols-1 gap-4 sm:grid-cols-2 {{ $isCustom ? '' : 'hidden' }}">
        <div class="flex flex-col gap-2">
            <label for="leave-balance-date-from" class="text-sm font-medium text-bgray-700 dark:text-bgray-50">
                From Date
            </label>
            <input
                type="date"
                id="leave-balance-date-from"
                name="date_from"
                value="{{ $dateFromValue }}"
                {{ $isCustom ? '' : 'disabled' }}
                class="w-full rounded-lg border border-bgray-300 bg-white px-3 py-2 text-sm text-bgray-900 focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
            >
        </div>

        <div class="flex flex-col gap-2">
            <label for="leave-balance-date-to" class="text-sm font-medium text-bgray-700 dark:text-bgray-50">
                To Date
            </label>
            <input
                type="date"
                id="leave-balance-date-to"
                name="date_to"
                value="{{ $dateToValue }}"
                {{ $isCustom ? '' : 'disabled' }}
                class="w-full rounded-lg border border-bgray-300 bg-white px-3 py-2 text-sm text-bgray-900 focus:border-success-300 focus:outline-none dark:border-darkblack-400 dark:bg-darkblack-500 dark:text-white"
            >
        </div>
    </div>

    <!-- EMPLOYEE -->
    <x-filters.multi-select
        name="employee_id"
        label="Employee"
        :options="$filterOptions['employees'] ?? collect()"
        id="leave-balance-employee-filter"
    />

    <!-- TEAM -->
    <x-filters.multi-select
        name="team_id"
        label="Team"
        :options="$filterOptions['teams'] ?? collect()"
        id="leave-balance-team-filter"
    />

    <!-- DEPARTMENT -->
    <x-filters.multi-select
        name="department_id"
        label="Department"
        :options="$filterOptions['departments'] ?? collect()"
        id="leave-balance-department-filter"
    />

    <!-- LEAVE TYPE -->
    <x-filters.multi-select
        name="leave_type_id"
        label="Leave Type"
        :options="$filterOptions['leave_types'] ?? collect()"
        id="leave-balance-type-filter"
    />
</x-filters.drawer>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const periodSelect = document.getElementById('leave-balance-period-type');
            const customDateWrapper = document.getElementById('leave-balance-custom-date-fields');
            const dateFromInput = document.getElementById('leave-balance-date-from');
            const dateToInput = document.getElementById('leave-balance-date-to');

            if (!periodSelect || !customDateWrapper) {
                return;
            }

            const toggleCustomDates = () => {
                const isCustom = periodSelect.value === 'custom';
                customDateWrapper.classList.toggle('hidden', !isCustom);

                if (dateFromInput) {
                    dateFromInput.disabled = !isCustom;
                    dateFromInput.required = isCustom;
                }

                if (dateToInput) {
                    dateToInput.disabled = !isCustom;
                    dateToInput.required = isCustom;
                }
            };

            periodSelect.addEventListener('change', toggleCustomDates);
            toggleCustomDates();
        });
    </script>
@endpush
