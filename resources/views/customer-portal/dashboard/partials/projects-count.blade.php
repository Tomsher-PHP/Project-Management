<div class="rounded-xl border border-bgray-200 bg-white p-6 shadow-sm dark:border-darkblack-500 dark:bg-darkblack-600" data-cp-projects-count-section data-projects-count-url="{{ route('customer.dashboard.projects-count') }}">
    <div class="mb-5 border-b border-bgray-100 pb-4 dark:border-darkblack-500">
        <div class="flex items-center justify-between gap-4">
            <h3 class="text-lg font-bold text-bgray-900 dark:text-bgray-300">Projects Bar Chart</h3>

            <button type="button" data-cp-projects-count-filter-toggle aria-label="Toggle filters" aria-expanded="false" class="inline-flex items-center gap-1.5 rounded-[8px] border border-bgray-300 px-2.5 py-1.5 text-sm font-semibold text-bgray-700 transition-colors hover:border-success-300 hover:text-success-300 dark:border-darkblack-400 dark:text-bgray-300 dark:hover:text-success-300">
                <span class="inline-flex items-center justify-center text-current">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 4.5h18l-7 8v5.25a1.5 1.5 0 0 1-.879 1.365l-3 1.364A.75.75 0 0 1 9 19.796V12.5l-6-8Z" />
                    </svg>
                </span>
                <span class="hidden text-xs font-semibold sm:inline">Filter</span>
                <span data-cp-projects-count-filter-badge class="hidden inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-success-300 px-1.5 text-[11px] font-bold text-white">0</span>
            </button>
        </div>

        <div data-cp-projects-count-filters-wrapper class="pointer-events-none mt-0 max-h-0 overflow-hidden opacity-0 transition-all duration-300 ease-in-out">
            <div class="grid grid-cols-1 items-end gap-3 pb-1 pt-1 sm:grid-cols-2">
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="cp-projects-count-month-filter" class="text-xs font-bold text-bgray-700 dark:text-bgray-300">
                        Month
                    </label>
                    <select id="cp-projects-count-month-filter" class="tom-select-no-search w-full" data-placeholder="All Months">
                        <option value="">All Months</option>
                        <option value="1">January</option>
                        <option value="2">February</option>
                        <option value="3">March</option>
                        <option value="4">April</option>
                        <option value="5">May</option>
                        <option value="6">June</option>
                        <option value="7">July</option>
                        <option value="8">August</option>
                        <option value="9">September</option>
                        <option value="10">October</option>
                        <option value="11">November</option>
                        <option value="12">December</option>
                    </select>
                </div>

                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="cp-projects-count-status-filter" class="text-xs font-bold text-bgray-700 dark:text-bgray-300">
                        Project Status
                    </label>
                    <select id="cp-projects-count-status-filter" class="tom-select-multiple w-full" multiple data-placeholder="All Statuses" data-sort="0">
                        @foreach ($projectStatuses as $status)
                            <option value="{{ $status->id }}">{{ $status->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="relative min-h-[300px] w-full">
        <div data-cp-projects-count-loading class="absolute inset-0 z-10 flex items-center justify-center bg-white/70 transition-opacity dark:bg-darkblack-600/70">
            <span class="inline-block animate-pulse text-sm font-semibold text-bgray-600 dark:text-bgray-300">Loading chart...</span>
        </div>

        <div data-cp-projects-count-chart-wrapper class="h-[300px] w-full">
            <canvas data-cp-projects-count-chart aria-label="Projects count by year chart"></canvas>
        </div>

        <div data-cp-projects-count-empty-state class="hidden flex h-[300px] items-center justify-center rounded-xl border border-dashed border-bgray-300 px-6 text-center text-sm text-bgray-700 dark:border-darkblack-400 dark:text-bgray-300">
            No visible projects found matching the selected criteria.
        </div>
    </div>
</div>
