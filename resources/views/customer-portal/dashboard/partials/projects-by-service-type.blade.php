<div class="overflow-hidden rounded-xl border border-bgray-200 bg-white shadow-sm dark:border-darkblack-500 dark:bg-darkblack-600" data-cp-dashboard-section="service-type" data-url="{{ route('customer.dashboard.projects-by-service-type') }}">
    <div class="flex items-center justify-between border-b border-bgray-200 px-5 py-3.5 dark:border-darkblack-500">
        <div>
            <h4 class="text-sm font-bold text-bgray-900 dark:text-bgray-300">Projects by Service Type</h4>
            <p class="text-xs text-bgray-600 dark:text-bgray-300">Distribution across service types</p>
        </div>
        <div class="text-xs font-semibold text-bgray-600 dark:text-bgray-300">
            Total: <span data-service-type-total-count class="font-bold text-bgray-900 dark:text-bgray-300">—</span>
        </div>
    </div>
    <div class="flex min-h-[340px] flex-col p-5">
        <div data-loading-state class="space-y-4">
            @for ($i = 0; $i < 4; $i++)
                <div class="space-y-2">
                    <div class="flex justify-between">
                        <div class="h-3.5 w-32 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></div>
                        <div class="h-3.5 w-12 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></div>
                    </div>
                    <div class="h-2 w-full animate-pulse rounded-full bg-bgray-200 dark:bg-darkblack-500"></div>
                </div>
            @endfor
        </div>

        <div data-empty-state class="hidden flex h-full flex-1 flex-col items-center justify-center py-8 text-center">
            <div class="mb-3">
                <img src="{{ asset(config('assets.images.chart_no_data')) }}" alt="No data" class="mx-auto h-24 w-auto opacity-80">
            </div>
            <h4 class="text-sm font-semibold text-bgray-900 dark:text-bgray-300">No service type data</h4>
            <p class="mt-1 text-xs text-bgray-600 dark:text-bgray-300">
                No visible projects found.
            </p>
        </div>

        <div data-content class="hidden max-h-[340px] space-y-4 overflow-y-auto pr-1" data-service-type-list>
            <!-- Rendered dynamically by JS -->
        </div>
    </div>
</div>
