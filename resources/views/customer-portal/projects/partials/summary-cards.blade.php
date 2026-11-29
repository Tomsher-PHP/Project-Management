<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
    <div class="rounded-lg border border-bgray-200 bg-white p-5 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
        <p class="text-xs font-medium uppercase tracking-wider text-bgray-500 dark:text-bgray-300">
            Total Projects
        </p>
        <p class="mt-2 text-2xl font-bold text-bgray-900 dark:text-white">
            {{ $summary['total'] ?? 0 }}
        </p>
    </div>

    <div class="rounded-lg border border-bgray-200 bg-white p-5 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
        <p class="text-xs font-medium uppercase tracking-wider text-bgray-500 dark:text-bgray-300">
            In Progress
        </p>
        <p class="mt-2 text-2xl font-bold text-bgray-900 dark:text-white">
            {{ $summary['in_progress'] ?? 0 }}
        </p>
    </div>

    <div class="rounded-lg border border-bgray-200 bg-white p-5 shadow-sm dark:border-darkblack-400 dark:bg-darkblack-600">
        <p class="text-xs font-medium uppercase tracking-wider text-bgray-500 dark:text-bgray-300">
            Completed
        </p>
        <p class="mt-2 text-2xl font-bold text-success-400 dark:text-success-300">
            {{ $summary['completed'] ?? 0 }}
        </p>
    </div>
</div>
