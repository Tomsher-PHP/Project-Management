<div class="rounded-xl border border-bgray-200 bg-white p-3.5 shadow-sm dark:border-darkblack-500 dark:bg-darkblack-600">
    <a href="{{ route('customer.projects.index') }}" class="mb-2.5 flex items-center justify-between rounded-lg border-b border-bgray-100 px-1.5 pb-2 pt-0.5 transition-colors duration-200 hover:bg-bgray-100 dark:border-darkblack-500 dark:hover:bg-darkblack-500">
        <div class="flex items-center gap-2">
            <span class="h-2 w-2 rounded-full bg-blue-500"></span>
            <span class="text-xs font-semibold uppercase tracking-wider text-bgray-600 dark:text-bgray-300">Total Projects</span>
        </div>
        <span class="text-lg font-bold text-bgray-900 dark:text-bgray-300" data-cp-dashboard-count="total_projects">
            <span class="inline-block h-5 w-10 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
        </span>
    </a>
    <div class="grid grid-cols-2 gap-2 text-center sm:grid-cols-4">
        <a href="{{ route('customer.projects.index') }}" class="rounded-lg border border-bgray-100 px-2 py-1.5 transition-colors duration-200 hover:bg-bgray-100 dark:border-darkblack-500 dark:hover:bg-darkblack-500">
            <div class="text-[12px] font-medium text-bgray-600 dark:text-bgray-300">Open</div>
            <div class="text-[15px] font-semibold text-bgray-900 dark:text-bgray-300" data-cp-dashboard-count="open_projects">
                <span class="inline-block h-4 w-8 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
            </div>
        </a>
        <a href="{{ route('customer.projects.index', ['status_group' => 'in_progress']) }}" class="rounded-lg border border-bgray-100 px-2 py-1.5 transition-colors duration-200 hover:bg-blue-100/70 dark:border-darkblack-500 dark:hover:bg-blue-500/15">
            <div class="text-[12px] font-medium text-blue-500 dark:text-blue-400">Progress</div>
            <div class="text-[15px] font-bold text-blue-500 dark:text-blue-400" data-cp-dashboard-count="in_progress_projects">
                <span class="inline-block h-4 w-8 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
            </div>
        </a>
        <a href="{{ route('customer.projects.index') }}" class="rounded-lg border border-bgray-100 px-2 py-1.5 transition-colors duration-200 hover:bg-amber-50/70 dark:border-darkblack-500 dark:hover:bg-amber-500/15">
            <div class="text-[12px] font-medium text-amber-500 dark:text-amber-400">Archived</div>
            <div class="text-[15px] font-bold text-amber-500 dark:text-amber-400" data-cp-dashboard-count="archived_projects">
                <span class="inline-block h-4 w-8 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
            </div>
        </a>
        <a href="{{ route('customer.projects.index', ['status_group' => 'completed']) }}" class="rounded-lg border border-bgray-100 px-2 py-1.5 transition-colors duration-200 hover:bg-emerald-100/70 dark:border-darkblack-500 dark:hover:bg-emerald-500/15">
            <div class="text-[12px] font-medium text-emerald-500 dark:text-emerald-400">Completed</div>
            <div class="text-[15px] font-bold text-emerald-500 dark:text-emerald-400" data-cp-dashboard-count="completed_projects">
                <span class="inline-block h-4 w-8 animate-pulse rounded bg-bgray-200 dark:bg-darkblack-500"></span>
            </div>
        </a>
    </div>
</div>
