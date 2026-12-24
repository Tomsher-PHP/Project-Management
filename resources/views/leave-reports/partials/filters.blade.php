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
        <select id="leave-balance-period-type" name="period_type" class="tom-select-no-search w-full">
            <option value="current" {{ !$isCustom ? 'selected' : '' }}>Current Leave Period</option>
            <option value="custom" {{ $isCustom ? 'selected' : '' }}>Custom Date Range</option>
        </select>
    </div>

    <!-- CUSTOM DATE RANGE -->
    <div id="leave-balance-custom-date-fields" class="{{ $isCustom ? '' : 'hidden' }}">
        <x-filters.date-range label="Custom Date Range" startName="date_from" endName="date_to" />
    </div>

    <!-- USERS -->
    <x-filters.multi-select name="employee_id" label="Users" :options="$filterOptions['employees'] ?? collect()" id="leave-balance-employee-filter" />

    <!-- TEAM -->
    <x-filters.multi-select name="team_id" label="Team" :options="$filterOptions['teams'] ?? collect()" id="leave-balance-team-filter" />

    <!-- DEPARTMENT -->
    <x-filters.multi-select name="department_id" label="Department" :options="$filterOptions['departments'] ?? collect()" id="leave-balance-department-filter" />

    <!-- LEAVE TYPE -->
    <x-filters.multi-select name="leave_type_id" label="Leave Type" :options="$filterOptions['leave_types'] ?? collect()" id="leave-balance-type-filter" />
</x-filters.drawer>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const periodSelect = document.getElementById('leave-balance-period-type');
            const customDateWrapper = document.getElementById('leave-balance-custom-date-fields');

            if (!periodSelect || !customDateWrapper) {
                return;
            }

            const dateInputs = customDateWrapper.querySelectorAll('input[name="date_from"], input[name="date_to"]');

            const toggleCustomDates = () => {
                const isCustom = periodSelect.value === 'custom';
                customDateWrapper.classList.toggle('hidden', !isCustom);

                dateInputs.forEach((input) => {
                    input.disabled = !isCustom;
                    input.required = isCustom;

                    if (input._flatpickr && input._flatpickr.altInput) {
                        input._flatpickr.altInput.disabled = !isCustom;
                    }
                });
            };

            periodSelect.addEventListener('change', toggleCustomDates);
            toggleCustomDates();
        });
    </script>
@endpush
