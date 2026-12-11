<div class="overflow-hidden rounded-xl border border-bgray-200 bg-white shadow-sm dark:border-darkblack-500 dark:bg-darkblack-600" data-cp-dashboard-chart="status" data-url="{{ route('customer.dashboard.projects-by-status') }}">
    <div class="flex items-center justify-between border-b border-bgray-200 px-5 py-3.5 dark:border-darkblack-500">
        <div>
            <h4 class="text-sm font-bold text-bgray-900 dark:text-bgray-300">Projects by Status</h4>
            <p class="text-xs text-bgray-600 dark:text-bgray-300">Current lifecycle distribution</p>
        </div>
    </div>
    <div class="flex min-h-[340px] flex-col items-center justify-center p-5">
        <div data-loading-state class="flex h-full w-full flex-col items-center justify-center space-y-4 py-8">
            <div class="h-36 w-36 animate-pulse rounded-full border-8 border-bgray-200 dark:border-darkblack-500"></div>
            <div class="w-full space-y-2">
                <div class="h-8 w-full animate-pulse rounded-xl bg-bgray-200 dark:bg-darkblack-500"></div>
                <div class="h-8 w-full animate-pulse rounded-xl bg-bgray-200 dark:bg-darkblack-500"></div>
            </div>
        </div>

        <div data-chart-empty-state class="hidden flex h-full w-full flex-col items-center justify-center py-6 text-center">
            <div class="mb-3">
                <img src="{{ asset(config('assets.images.chart_no_data')) }}" alt="No data" class="mx-auto h-24 w-auto opacity-80">
            </div>
            <h4 class="text-sm font-semibold text-bgray-900 dark:text-bgray-300">No project status data</h4>
            <p class="mt-1 text-xs text-bgray-600 dark:text-bgray-300">
                No visible projects found.
            </p>
        </div>

        <div data-chart-content class="hidden flex w-full flex-col items-center">
            <div class="relative h-[180px] w-[180px]">
                <canvas id="cpProjectStatusChart"></canvas>
                <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <div class="flex h-[54px] w-[54px] flex-col items-center justify-center rounded-full border border-bgray-100 bg-white text-center dark:border-darkblack-400 dark:bg-darkblack-600">
                        <span class="text-xs font-bold leading-tight text-bgray-900 dark:text-bgray-300" data-chart-total>0</span>
                        <span class="text-[9px] leading-tight text-bgray-600 dark:text-bgray-300">Total</span>
                    </div>
                </div>
            </div>
            <div class="mt-5 max-h-[160px] w-full space-y-2 overflow-y-auto pr-1" data-chart-legend>
                <!-- Populated by JS -->
            </div>
        </div>
    </div>
</div>
